#!/usr/bin/env python3
"""Hostile end-to-end checks for the private staging release-set signer."""
from pathlib import Path
import hashlib
import importlib.util
import json
import os
import re
import subprocess
import tempfile
import zipfile


ROOT = Path(__file__).resolve().parents[1]
SPEC = importlib.util.spec_from_file_location("staging_release_set", ROOT / "tools/staging_release_set.py")
release = importlib.util.module_from_spec(SPEC)
assert SPEC.loader is not None
SPEC.loader.exec_module(release)


def sha(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def run() -> list[dict]:
    checks = []
    passed = lambda name: checks.append({"name": name, "passed": True})
    licensing_guide = (
        ROOT / "docs/SOFTWARE-LICENSING-ADMIN-GUIDE-1.28.0-BETA.2.md"
    ).read_text(encoding="utf-8")
    adult_core_section = licensing_guide.split(
        "## Adult Core beta.13 six-product staging catalog\n", 1
    )[1].split("\n## Issue a license\n", 1)[0]
    adult_core_rows = (
        "| `SOFTWARE-ADULT-CORE-LITE` | Lite | One time | Universal full-install archive |",
        "| `SOFTWARE-ADULT-CORE-LITE-MONTH` | Lite | Monthly | Same universal full-install archive |",
        "| `SOFTWARE-ADULT-CORE-LITE-YEAR` | Lite | Annual | Same universal full-install archive |",
        "| `SOFTWARE-ADULT-CORE-PRO` | Pro | One time | Same universal full-install archive |",
        "| `SOFTWARE-ADULT-CORE-PRO-MONTH` | Pro | Monthly | Same universal full-install archive |",
        "| `SOFTWARE-ADULT-CORE-PRO-YEAR` | Pro | Annual | Same universal full-install archive |",
    )
    actual_rows = tuple(
        line for line in adult_core_section.splitlines()
        if line.startswith("| `SOFTWARE-ADULT-CORE-")
    )
    assert actual_rows == adult_core_rows
    assert "| Exact SKU | Edition | Billing term | Package |" in adult_core_section
    assert "5dafcd18338834df111402b6d7475c6cb287b8f3" in adult_core_section
    assert "adult-core-1.0.0-beta.13.zip" in adult_core_section
    assert "4f9125748535985ddcb1ed12ee8f63bf1e83a4ed2dad7b2cc68f60a0c2b1598b" in adult_core_section
    assert "Do not\ncopy prices" in adult_core_section
    assert "Adult Core-specific issuer logic" in adult_core_section
    assert "Run **Add software** once" in adult_core_section
    assert "one software group, two editions, six catalog\noffers" in adult_core_section
    assert "one group-level release automatically shared by every offer" in adult_core_section
    assert "do not upload six archives or create\nsix release records manually" in adult_core_section
    assert re.search(r"(?:[$€£]\s*\d|\bUSD\s+\d|\b\d+(?:\.\d{2})?\s+USD\b)", adult_core_section) is None
    passed("Signed beta.2 guide binds current Adult Core source, six SKUs and one package without prices")
    workflow = (ROOT / ".github/workflows/private-staging-release.yml").read_text(encoding="utf-8")
    required_workflow_controls = (
        "github.ref == 'refs/heads/main'",
        "github.actor == github.repository_owner",
        "github.triggering_actor == github.repository_owner",
        "inputs.exact_main_commit == github.sha",
        "ref: ${{ inputs.exact_main_commit }}",
        "CWP_STAGING_PUBLIC_KEY_SHA256",
        "884429d270ded015e32080a34adf012c17ea1976be2e9548a410c67cff7c9a8a",
        'tag="v1.28.0-beta.2-private-staging-${GITHUB_SHA:0:12}"',
        "-F draft=true -F prerelease=true",
        "gh release download",
        "jq '.files | length + 3'",
        'cmp "$source" "$received/$name"',
        'staging_release_set.py verify --dist "$received"',
        'rm -- "$RUNNER_TEMP/cwp-staging-private.pem"',
        'openssl rand -hex 32 > "$key"',
        'echo "::add-mask::$artifact_passphrase"',
        '--symmetric --cipher-algo AES256 --s2k-mode 3 --s2k-digest-algo SHA512',
        "Tampered encrypted staging artifact was accepted.",
        'expected_draft_body="$(cat "$RUNNER_TEMP/cwp-staging-draft-body.md")"',
        '[[ "$draft_body" != "$expected_draft_body" ]]',
    )
    assert all(control in workflow for control in required_workflow_controls)
    assert "expected_assets=21" not in workflow and "-eq 21" not in workflow
    artifact_block = workflow.partition(
        "      - name: Retain ciphertext-only staging packages as a downloadable Actions artifact")[2].partition(
            "      - name: Fetch back and verify the exact encrypted Actions artifact")[0]
    assert (
        "path: private-artifact/*" in artifact_block
        and "path: dist" not in artifact_block
        and "cwp-staging-private.pem" not in artifact_block
        and "cwp-actions-artifact.passphrase" not in artifact_block
        and "path: dist/*" not in workflow
        and "Retain verified staging packages as a downloadable Actions artifact" not in workflow
    )
    passed("Owner-only exact-main draft keeps plaintext private and exposes only authenticated ciphertext as an Actions artifact")
    with tempfile.TemporaryDirectory(prefix="cwp-staging-set-test-") as folder:
        temp = Path(folder)
        dist = temp / "dist"
        dist.mkdir()
        version = "1.28.0-beta.2"
        commit = subprocess.check_output(["git", "rev-parse", "HEAD"], cwd=ROOT, text=True).strip()
        reports = []
        for kind in ("FULL-PROJECT", "COMPLETE-UPLOAD", "UPDATE"):
            name = f"CajunWebPro-{version}-{kind}.zip"
            path = dist / name
            member = (kind.lower() + " exact bytes\n").encode()
            with zipfile.ZipFile(path, "w", compression=zipfile.ZIP_STORED) as archive:
                archive.writestr("exact.txt", member)
            report = {
                "version": version, "source_commit": commit, "artifact": name,
                "sha256": sha(path.read_bytes()), "directories": [], "files": {"exact.txt": sha(member)},
            }
            (dist / (name[:-4] + ".manifest.json")).write_text(json.dumps(report, indent=2) + "\n")
            (dist / (name[:-4] + ".directories.txt")).write_text("\n")
            reports.append({key: value for key, value in report.items() if key != "files"})
        (dist / "manifest.json").write_text(json.dumps({
            "version": version, "source_commit": commit, "layout": "organized",
            "files": {"exact.txt": sha(b"unused")}, "artifacts": reports,
        }, indent=2) + "\n")
        (dist / "START-HERE.txt").write_text("private staging fixture\n")
        checksum_names = sorted(p.name for p in dist.iterdir())
        (dist / "SHA256SUMS.txt").write_text("".join(
            sha((dist / name).read_bytes()) + "  " + name + "\n" for name in checksum_names))
        key = temp / "staging-private.pem"
        weak_key = temp / "weak-staging-private.pem"
        subprocess.run([release.openssl_binary(), "genpkey", "-algorithm", "RSA",
                        "-pkeyopt", "rsa_keygen_bits:2048", "-out", str(weak_key)],
                       check=True, capture_output=True)
        weak_public = release.openssl("pkey", "-in", str(weak_key), "-pubout")
        try:
            release.validate_public_key(
                weak_public, release.public_key_fingerprint(weak_public))
            raise AssertionError("weak staging key accepted")
        except RuntimeError:
            passed("RSA staging keys below 3072 bits are refused")
        subprocess.run([release.openssl_binary(), "genpkey", "-algorithm", "RSA",
                        "-pkeyopt", "rsa_keygen_bits:3072", "-out", str(key)],
                       check=True, capture_output=True)
        if os.name != "nt":
            key.chmod(0o600)

        original_root = release.ROOT
        original_documents = release.DOCUMENTS
        try:
            release.ROOT = ROOT
            release.DOCUMENTS = {
                name: target for name, target in original_documents.items()
            }
            # The real recorded docs are used; only the artifact fixture is synthetic.
            release.BUILD.validate_release_outputs(dist, commit)
            public = release.openssl("pkey", "-in", str(key), "-pubout")
            fingerprint = release.public_key_fingerprint(public)
            release.validate_public_key(public, fingerprint)
            release.write_new(dist / release.PUBLIC_KEY, public)
            for source, target in release.DOCUMENTS.items():
                release.write_new(dist / target, (ROOT / source).read_bytes())
            files = release.signed_files(version)
            rows = [{"filename": name, "sha256": release.digest(dist / name),
                     "bytes": (dist / name).stat().st_size} for name in sorted(files)]
            checksums = "".join(row["sha256"] + "  " + row["filename"] + "\n" for row in rows).encode()
            release.write_new(dist / release.CHECKSUMS, checksums)
            manifest = {
                "format": "cajunwebpro-private-staging-release-set-v1", "version": version,
                "source_commit": commit,
                "source_tree": subprocess.check_output(["git", "rev-parse", commit + "^{tree}"], cwd=ROOT, text=True).strip(),
                "purpose": "owner-controlled private staging installation and commercial acceptance evidence",
                "staging_only": True, "production_authorized": False,
                "public_stable_publication_authorized": False, "live_payments_authorized": False,
                "live_provider_operations_authorized": False, "customer_messages_authorized": False,
                "staging_public_key_sha256": release.public_key_fingerprint(public), "files": rows,
                "checksums": {"filename": release.CHECKSUMS, "sha256": release.digest(dist / release.CHECKSUMS)},
                "known_limitations": list(release.KNOWN_LIMITATIONS),
            }
            manifest_bytes = (json.dumps(manifest, indent=2, sort_keys=True) + "\n").encode()
            release.write_new(dist / release.SET_MANIFEST, manifest_bytes)
            release.write_new(dist / release.SET_SIGNATURE,
                              release.openssl("dgst", "-sha256", "-sign", str(key), input_bytes=manifest_bytes))
            release.verify(dist, commit, fingerprint)
            passed("Exact package, documentation, checksums, source and staging key verify together")

            manifest_path = dist / release.SET_MANIFEST
            signature_path = dist / release.SET_SIGNATURE
            original_manifest = manifest_path.read_bytes()
            original_signature = signature_path.read_bytes()
            weakened = json.loads(original_manifest)
            weakened["known_limitations"][1] = "Hard product deletion is available."
            weakened_bytes = (json.dumps(weakened, indent=2, sort_keys=True) + "\n").encode()
            manifest_path.write_bytes(weakened_bytes)
            signature_path.write_bytes(release.openssl(
                "dgst", "-sha256", "-sign", str(key), input_bytes=weakened_bytes))
            try:
                release.verify(dist, commit, fingerprint)
                raise AssertionError("signed weakened staging limitation accepted")
            except RuntimeError:
                passed("Even a valid signature cannot weaken the fixed staging limitations")
            manifest_path.write_bytes(original_manifest)
            signature_path.write_bytes(original_signature)

            try:
                release.verify(dist, commit, "0" * 64)
                raise AssertionError("untrusted key fingerprint accepted")
            except RuntimeError:
                passed("A bundled staging key without the independent fingerprint pin is refused")

            note = dist / next(iter(release.DOCUMENTS.values()))
            original = note.read_bytes()
            note.write_bytes(original + b"tamper")
            try:
                release.verify(dist, commit, fingerprint)
                raise AssertionError("tampered documentation accepted")
            except RuntimeError:
                passed("Signed beta documentation tampering is refused")
            note.write_bytes(original)

            signature = dist / release.SET_SIGNATURE
            original_signature = signature.read_bytes()
            signature.write_bytes(original_signature[:-1] + bytes([original_signature[-1] ^ 1]))
            try:
                release.verify(dist, commit, fingerprint)
                raise AssertionError("forged signature accepted")
            except RuntimeError:
                passed("Forged staging signature is refused")
            signature.write_bytes(original_signature)

            extra = dist / "unexpected.txt"
            extra.write_text("not signed\n")
            try:
                release.verify(dist, commit, fingerprint)
                raise AssertionError("unsigned extra file accepted")
            except RuntimeError:
                passed("Unsigned extra release file is refused")
            extra.unlink()
            release.verify(dist, commit, fingerprint)
            passed("Release set verifies again after hostile cases are restored")
        finally:
            release.ROOT = original_root
            release.DOCUMENTS = original_documents
    return checks


if __name__ == "__main__":
    result = run()
    print(json.dumps({"passed": True, "count": len(result), "checks": result}, indent=2))
