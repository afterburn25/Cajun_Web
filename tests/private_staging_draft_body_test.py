#!/usr/bin/env python3
"""Hostile checks for the private staging draft-body renderer."""
from __future__ import annotations

import importlib.util
import os
from pathlib import Path
import subprocess
import tempfile


ROOT = Path(__file__).resolve().parents[1]
TOOL = ROOT / "tools/private_staging_draft_body.py"
SPEC = importlib.util.spec_from_file_location("private_staging_draft_body", TOOL)
renderer = importlib.util.module_from_spec(SPEC)
assert SPEC.loader is not None
SPEC.loader.exec_module(renderer)


def run() -> None:
    key = "0123456789abcdef" * 4
    artifact_id = "123456789"
    artifact_digest = "fedcba9876543210" * 4
    artifact_url = f"https://github.com/afterburn25/Cajun_Web/actions/runs/42/artifacts/{artifact_id}"
    with tempfile.TemporaryDirectory(prefix="cwp-private-draft-body-") as folder:
        root = Path(folder)
        key_file = (root / "artifact.key").resolve()
        key_file.write_text(key + "\n", encoding="ascii")
        os.chmod(key_file, 0o600)
        body = renderer.render(key_file, artifact_id, artifact_digest, artifact_url)
        assert body.count(key) == 1
        assert f"`{key}`" in body
        assert f"`{artifact_id}`" in body
        assert f"`{artifact_digest}`" in body
        assert artifact_url in body
        assert "`ENCRYPTED-SHA256SUMS.txt`" in body
        assert "ciphertext only" in body and "preferred owner download" in body
        completed = subprocess.run(
            [
                "python3" if os.name != "nt" else "python", str(TOOL),
                "--key-file", str(key_file),
                "--artifact-id", artifact_id,
                "--artifact-digest", artifact_digest,
                "--artifact-url", artifact_url,
            ],
            check=True, capture_output=True, text=True,
        )
        assert completed.stdout == body and completed.stderr == ""

        invalid = (root / "invalid.key").resolve()
        invalid.write_text("not-a-key\n", encoding="ascii")
        os.chmod(invalid, 0o600)
        try:
            renderer.render(invalid, artifact_id, artifact_digest, artifact_url)
        except RuntimeError:
            pass
        else:
            raise AssertionError("Malformed artifact key was accepted")

        relative_refused = False
        try:
            renderer.render(Path("artifact.key"), artifact_id, artifact_digest, artifact_url)
        except RuntimeError:
            relative_refused = True
        assert relative_refused

        if hasattr(os, "symlink"):
            link = root / "linked.key"
            try:
                link.symlink_to(key_file)
            except OSError:
                pass
            else:
                try:
                    renderer.render(link, artifact_id, artifact_digest, artifact_url)
                except RuntimeError:
                    pass
                else:
                    raise AssertionError("Symlinked artifact key was accepted")

        for values in (
            ("0", artifact_digest, artifact_url),
            (artifact_id, "sha256:" + artifact_digest, artifact_url),
            (artifact_id, artifact_digest, "http://github.com/actions/artifacts/123456789"),
            (artifact_id, artifact_digest, artifact_url + "?key=secret"),
            (artifact_id, artifact_digest, artifact_url.rsplit("/", 1)[0] + "/987654321"),
        ):
            try:
                renderer.render(key_file, *values)
            except RuntimeError:
                pass
            else:
                raise AssertionError("Invalid artifact evidence was accepted")

    workflow = (ROOT / ".github/workflows/private-staging-release.yml").read_text(encoding="utf-8")
    assert "tools/private_staging_draft_body.py" in workflow
    assert "tests/private_staging_draft_body_test.py" in workflow
    assert "draft_body=\"$(cat \"$draft_body_file\")\"" in workflow
    assert "draft_body=\"$(cat <<" not in workflow
    assert '--artifact-id "$CWP_ARTIFACT_ID"' in workflow
    assert '--artifact-digest "$CWP_ARTIFACT_DIGEST"' in workflow
    assert '--artifact-url "$CWP_ARTIFACT_URL"' in workflow
    assert 'expected_draft_body="$(cat "$RUNNER_TEMP/cwp-staging-draft-body.md")"' in workflow
    assert '[[ "$draft_body" != "$expected_draft_body" ]]' in workflow
    draft_step = workflow.partition(
        "      - name: Create an unpublished collaborator-private draft and upload without replacement"
    )[2].partition("      - name: Fetch back and verify every private draft byte")[0]
    assert "umask 077" in draft_step
    cleanup = workflow.partition("      - name: Remove local encryption material")[2]
    for name in (
        "cwp-actions-artifact.passphrase",
        "cwp-staging-private.pem",
        "cwp-staging-draft.json",
        "cwp-staging-draft-body.md",
    ):
        assert name in cleanup
    print("Private staging draft-body contract: PASS")


if __name__ == "__main__":
    run()
