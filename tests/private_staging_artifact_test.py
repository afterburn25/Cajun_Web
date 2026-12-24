#!/usr/bin/env python3
"""Hostile contract checks for encrypted Actions-artifact fetch-back."""

from pathlib import Path
import importlib.util
import stat
import tempfile
import warnings
import zipfile


ROOT = Path(__file__).resolve().parents[1]
SPEC = importlib.util.spec_from_file_location(
    "private_staging_artifact", ROOT / "tools/private_staging_artifact.py"
)
artifact = importlib.util.module_from_spec(SPEC)
assert SPEC.loader is not None
SPEC.loader.exec_module(artifact)

CIPHERTEXT = "CajunWebPro-1.28.0-beta.2-private-staging-a" + ("0" * 39) + ".tar.gpg"
VALID = {
    CIPHERTEXT: b"authenticated ciphertext fixture",
    "README.txt": b"ciphertext only\n",
    "ENCRYPTED-SHA256SUMS.txt": b"0" * 64 + b"  " + CIPHERTEXT.encode() + b"\n",
}


def write_zip(path: Path, members: dict[str, bytes]) -> None:
    with zipfile.ZipFile(path, "w", compression=zipfile.ZIP_STORED) as archive:
        for name, content in members.items():
            archive.writestr(name, content)


def refused(
    path: Path,
    destination: Path,
    ciphertext: str = CIPHERTEXT,
    ciphertext_size: int = len(VALID[CIPHERTEXT]),
) -> None:
    try:
        artifact.extract(path, destination, ciphertext, ciphertext_size)
    except (OSError, ValueError, zipfile.BadZipFile):
        assert not destination.exists()
        return
    raise AssertionError("unsafe encrypted Actions artifact was accepted")


def run() -> None:
    workflow = (ROOT / ".github/workflows/private-staging-release.yml").read_text(encoding="utf-8")
    required = (
        "actions: read",
        "id: encrypted_artifact",
        "steps.encrypted_artifact.outputs.artifact-id",
        "steps.encrypted_artifact.outputs.artifact-digest",
        "steps.encrypted_artifact.outputs.artifact-url",
        '[[ "$CWP_ARTIFACT_ID" =~ ^[1-9][0-9]*$ ]]',
        '[[ "$CWP_ARTIFACT_DIGEST" =~ ^[0-9a-f]{64}$ ]]',
        'actions/artifacts/$CWP_ARTIFACT_ID/zip',
        'printf \'%s  %s\\n\' "$CWP_ARTIFACT_DIGEST" "$artifact_zip"',
        "private_staging_artifact.py extract",
        "--expected-ciphertext-size",
        "sha256sum --check --strict ENCRYPTED-SHA256SUMS.txt",
        'cmp "$source" "$received/$(basename "$source")"',
        '--decrypt --output "$downloaded_tar" "$received/$ciphertext_name"',
        'cmp "$RUNNER_TEMP/cwp-private-staging.tar" "$downloaded_tar"',
        'staging_release_set.py verify --dist "$downloaded_dist"',
        'if: always()',
        '"$RUNNER_TEMP/cwp-actions-artifact-fetchback"',
        '"$GITHUB_WORKSPACE/private-artifact"',
        '"$GITHUB_WORKSPACE/dist"',
    )
    assert all(value in workflow for value in required)
    upload_position = workflow.index("id: encrypted_artifact")
    artifact_fetch_position = workflow.index(
        "Fetch back and verify the exact encrypted Actions artifact"
    )
    draft_create_position = workflow.index(
        "Create an unpublished collaborator-private draft and upload without replacement"
    )
    draft_fetch_position = workflow.index("Fetch back and verify every private draft byte")
    cleanup_position = workflow.index("Remove local encryption material")
    assert (
        upload_position
        < artifact_fetch_position
        < draft_create_position
        < draft_fetch_position
        < cleanup_position
    )
    fetchback = workflow.split(
        "      - name: Fetch back and verify the exact encrypted Actions artifact", 1
    )[1].split(
        "      - name: Create an unpublished collaborator-private draft and upload without replacement",
        1,
    )[0]
    assert "cwp-actions-artifact.passphrase" in fetchback
    assert "GITHUB_OUTPUT" not in fetchback
    assert "add-mask" not in fetchback
    assert "sha256:" not in fetchback

    with tempfile.TemporaryDirectory(prefix="cwp-artifact-test-") as folder:
        root = Path(folder)
        valid_zip = root / "valid.zip"
        write_zip(valid_zip, VALID)
        extracted = root / "valid"
        artifact.extract(valid_zip, extracted, CIPHERTEXT, len(VALID[CIPHERTEXT]))
        assert {path.name: path.read_bytes() for path in extracted.iterdir()} == VALID

        extra_zip = root / "extra.zip"
        write_zip(extra_zip, {**VALID, "plaintext.zip": b"must not escape"})
        refused(extra_zip, root / "extra")

        nested_zip = root / "nested.zip"
        nested = dict(VALID)
        nested["nested/README.txt"] = nested.pop("README.txt")
        write_zip(nested_zip, nested)
        refused(nested_zip, root / "nested")

        missing_zip = root / "missing.zip"
        write_zip(missing_zip, {name: value for name, value in VALID.items() if name != "README.txt"})
        refused(missing_zip, root / "missing")

        malformed_checksum_zip = root / "malformed-checksum.zip"
        malformed = dict(VALID)
        malformed["ENCRYPTED-SHA256SUMS.txt"] = b"0" * 64 + b"  ../outside\n"
        write_zip(malformed_checksum_zip, malformed)
        refused(malformed_checksum_zip, root / "malformed-checksum")

        refused(valid_zip, root / "wrong-size", ciphertext_size=len(VALID[CIPHERTEXT]) + 1)

        duplicate_zip = root / "duplicate.zip"
        write_zip(duplicate_zip, VALID)
        with warnings.catch_warnings():
            warnings.simplefilter("ignore", UserWarning)
            with zipfile.ZipFile(duplicate_zip, "a") as duplicate:
                duplicate.writestr("README.txt", b"duplicate")
        refused(duplicate_zip, root / "duplicate")

        symlink_zip = root / "symlink.zip"
        with zipfile.ZipFile(symlink_zip, "w") as archive:
            for name, value in VALID.items():
                info = zipfile.ZipInfo(name)
                info.create_system = 3
                info.external_attr = ((stat.S_IFLNK | 0o777) if name == "README.txt" else 0o600) << 16
                archive.writestr(info, value)
        refused(symlink_zip, root / "symlink")

        existing_zip = root / "existing.zip"
        write_zip(existing_zip, VALID)
        existing = root / "existing"
        existing.mkdir()
        try:
            artifact.extract(existing_zip, existing, CIPHERTEXT, len(VALID[CIPHERTEXT]))
        except ValueError:
            pass
        else:
            raise AssertionError("existing extraction destination was accepted")


if __name__ == "__main__":
    run()
    print("private staging encrypted-artifact fetch-back tests passed")
