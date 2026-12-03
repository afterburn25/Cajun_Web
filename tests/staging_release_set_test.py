#!/usr/bin/env python3
"""Hostile end-to-end checks for the private staging release-set signer."""
from pathlib import Path
import hashlib
import importlib.util
import json
import os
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
    with tempfile.TemporaryDirectory(prefix="cwp-staging-set-test-") as folder:
        temp = Path(folder)
        dist = temp / "dist"
        dist.mkdir()
        version = "1.28.0-beta.1"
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
