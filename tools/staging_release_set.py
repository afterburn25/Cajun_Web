#!/usr/bin/env python3
"""Create and verify a staging-only signed CajunWebPro release set.

The signature authenticates every requested package, its package manifest and
directory inventory, the builder's checksum/aggregate records, and the beta
operator documentation.  It never records production or publication approval.
"""
from __future__ import annotations

import argparse
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys


ROOT = Path(__file__).resolve().parents[1]
BUILD_SPEC = importlib.util.spec_from_file_location("cwp_release_build", ROOT / "tools/build.py")
BUILD = importlib.util.module_from_spec(BUILD_SPEC)
assert BUILD_SPEC.loader is not None
BUILD_SPEC.loader.exec_module(BUILD)

DOCUMENTS = {
    "docs/RELEASE_NOTES_1.28.0-BETA.2.md": "CajunWebPro-1.28.0-beta.2-RELEASE-NOTES.md",
    "docs/MIGRATION-INSTRUCTIONS-1.28.0-BETA.2.md": "CajunWebPro-1.28.0-beta.2-INSTALL-UPGRADE.md",
    "docs/RELEASE_SCOPE_1.28.0-BETA.2.md": "CajunWebPro-1.28.0-beta.2-RELEASE-SCOPE.md",
    "docs/TEST_REPORT_1.28.0-BETA.2.md": "CajunWebPro-1.28.0-beta.2-TEST-REPORT.md",
    "docs/SOFTWARE-LICENSING-ADMIN-GUIDE-1.28.0-BETA.2.md": "CajunWebPro-1.28.0-beta.2-SOFTWARE-LICENSING-ADMIN-GUIDE.md",
}
PUBLIC_KEY = "CajunWebPro-1.28.0-beta.2-STAGING-PUBLIC-KEY.pem"
CHECKSUMS = "CajunWebPro-1.28.0-beta.2-STAGING-SHA256SUMS.txt"
SET_MANIFEST = "CajunWebPro-1.28.0-beta.2-STAGING-RELEASE-SET.json"
SET_SIGNATURE = "CajunWebPro-1.28.0-beta.2-STAGING-RELEASE-SET.sig"
SAFE_NAME = re.compile(r"[A-Za-z0-9][A-Za-z0-9._-]{0,180}\Z")
FINGERPRINT = re.compile(r"[a-f0-9]{64}\Z")
MINIMUM_RSA_BITS = 3072
KNOWN_LIMITATIONS = (
    "Automatic switching among one-time, monthly and annual plans remains unfinished.",
    "Hard product deletion remains unavailable; retirement preserves durable history.",
    "Automated product-level end-of-support policy remains unfinished.",
    "External commercial acceptance and remaining release gates remain open.",
)


def refuse(condition: bool, message: str) -> None:
    if not condition:
        raise RuntimeError(message)


def digest(path: Path) -> str:
    refuse(path.is_file() and not path.is_symlink(), "Release-set input is missing or unsafe: " + path.name)
    value = hashlib.sha256()
    with path.open("rb") as handle:
        for block in iter(lambda: handle.read(1024 * 1024), b""):
            value.update(block)
    return value.hexdigest()


def load_json(path: Path) -> dict:
    refuse(path.is_file() and not path.is_symlink() and path.stat().st_size <= 4 * 1024 * 1024,
           "Release-set JSON is missing or oversized: " + path.name)
    value = json.loads(path.read_text(encoding="utf-8"))
    refuse(isinstance(value, dict), "Release-set JSON object required: " + path.name)
    return value


def git(*arguments: str) -> str:
    return subprocess.check_output(["git", *arguments], cwd=ROOT, text=True).strip()


def exact_source(commit: str) -> None:
    refuse(re.fullmatch(r"[a-f0-9]{40}", commit) is not None, "Exact lowercase source commit required")
    refuse(git("rev-parse", "HEAD") == commit, "Staging source does not match HEAD")
    subprocess.run(["git", "diff", "--exit-code"], cwd=ROOT, check=True)
    subprocess.run(["git", "diff", "--cached", "--exit-code"], cwd=ROOT, check=True)
    for source in DOCUMENTS:
        tracked = subprocess.check_output(["git", "cat-file", "blob", commit + ":" + source], cwd=ROOT)
        refuse((ROOT / source).read_bytes() == tracked, "Staging document differs from recorded source: " + source)


def expected_builder_files(version: str) -> set[str]:
    files = {"manifest.json", "START-HERE.txt", "SHA256SUMS.txt"}
    for kind in ("FULL-PROJECT", "COMPLETE-UPLOAD", "UPDATE"):
        prefix = f"CajunWebPro-{version}-{kind}"
        files.update({prefix + ".zip", prefix + ".manifest.json", prefix + ".directories.txt"})
    return files


def openssl_binary() -> str:
    configured = os.environ.get("OPENSSL_BINARY")
    if configured:
        return configured
    located = shutil.which("openssl")
    if located:
        return located
    windows_git = Path(r"C:\Program Files\Git\usr\bin\openssl.exe")
    if windows_git.is_file():
        return str(windows_git)
    raise RuntimeError("OpenSSL executable is unavailable")


def openssl(*arguments: str, input_bytes: bytes | None = None) -> bytes:
    command = openssl_binary()
    result = subprocess.run([command, *arguments], input=input_bytes, capture_output=True)
    if result.returncode != 0:
        raise RuntimeError("OpenSSL operation refused: " + result.stderr.decode("utf-8", "replace")[-1000:])
    return result.stdout


def private_key_boundary(path: Path) -> Path:
    refuse(path.is_absolute() and path.is_file() and not path.is_symlink(),
           "Signing key must be an absolute regular file")
    resolved = path.resolve()
    refuse(not resolved.is_relative_to(ROOT.resolve()), "Signing key must remain outside the source tree")
    size = resolved.stat().st_size
    refuse(0 < size <= 32768, "Signing key has an invalid size")
    if os.name != "nt":
        mode = stat.S_IMODE(resolved.stat().st_mode)
        refuse(mode & 0o077 == 0, "Signing key must be owner-only (chmod 600)")
    return resolved


def write_new(path: Path, data: bytes) -> None:
    refuse(path.parent.is_dir() and not path.exists() and not path.is_symlink(),
           "Release-set output already exists or has an unsafe parent: " + path.name)
    with path.open("xb") as handle:
        handle.write(data)


def public_key_fingerprint(public_pem: bytes) -> str:
    der = openssl("pkey", "-pubin", "-outform", "DER", input_bytes=public_pem)
    refuse(bool(der), "Could not canonicalize staging public key")
    return hashlib.sha256(der).hexdigest()


def validate_public_key(public_pem: bytes, expected_fingerprint: str) -> str:
    """Require a strong RSA staging key and an external exact fingerprint pin."""
    refuse(isinstance(expected_fingerprint, str)
           and FINGERPRINT.fullmatch(expected_fingerprint) is not None,
           "Exact lowercase staging public-key fingerprint is required")
    details = openssl("pkey", "-pubin", "-text", "-noout", input_bytes=public_pem)
    match = re.search(rb"Public-Key: \((\d+) bit\)", details)
    refuse(match is not None and int(match.group(1)) >= MINIMUM_RSA_BITS,
           f"Staging signing key must be RSA with at least {MINIMUM_RSA_BITS} bits")
    actual = public_key_fingerprint(public_pem)
    refuse(actual == expected_fingerprint,
           "Staging public-key fingerprint does not match the independent pin")
    return actual


def signed_files(version: str) -> set[str]:
    refuse(version == "1.28.0-beta.2", "This bounded staging contract is only for 1.28.0-beta.2")
    return expected_builder_files(version) | set(DOCUMENTS.values()) | {PUBLIC_KEY}


def assemble(dist: Path, commit: str, private_key: Path, expected_fingerprint: str) -> dict:
    dist = dist.resolve()
    refuse(dist.is_dir() and not dist.is_symlink() and dist.parent == ROOT.resolve(),
           "Staging dist must be the repository-root dist directory")
    exact_source(commit)
    version, _ = BUILD.validate_release_outputs(dist, commit)
    refuse(version == "1.28.0-beta.2", "Unexpected staging version")
    refuse({p.name for p in dist.iterdir()} == expected_builder_files(version),
           "Unexpected files exist before release-set assembly")

    key = private_key_boundary(private_key)
    public_pem = openssl("pkey", "-in", str(key), "-pubout")
    refuse(public_pem.startswith(b"-----BEGIN PUBLIC KEY-----\n") and public_pem.endswith(b"-----END PUBLIC KEY-----\n"),
           "Signing key did not produce a canonical public key")
    fingerprint = validate_public_key(public_pem, expected_fingerprint)
    write_new(dist / PUBLIC_KEY, public_pem)
    for source, target in DOCUMENTS.items():
        write_new(dist / target, (ROOT / source).read_bytes())

    files = signed_files(version)
    records = [{"filename": name, "sha256": digest(dist / name), "bytes": (dist / name).stat().st_size}
               for name in sorted(files)]
    checksum_bytes = "".join(row["sha256"] + "  " + row["filename"] + "\n" for row in records).encode("ascii")
    write_new(dist / CHECKSUMS, checksum_bytes)
    manifest = {
        "format": "cajunwebpro-private-staging-release-set-v1",
        "version": version,
        "source_commit": commit,
        "source_tree": git("rev-parse", commit + "^{tree}"),
        "purpose": "owner-controlled private staging installation and commercial acceptance evidence",
        "staging_only": True,
        "production_authorized": False,
        "public_stable_publication_authorized": False,
        "live_payments_authorized": False,
        "live_provider_operations_authorized": False,
        "customer_messages_authorized": False,
        "staging_public_key_sha256": fingerprint,
        "files": records,
        "checksums": {"filename": CHECKSUMS, "sha256": digest(dist / CHECKSUMS)},
        "known_limitations": list(KNOWN_LIMITATIONS),
    }
    manifest_bytes = (json.dumps(manifest, indent=2, sort_keys=True) + "\n").encode("utf-8")
    write_new(dist / SET_MANIFEST, manifest_bytes)
    signature = openssl("dgst", "-sha256", "-sign", str(key), input_bytes=manifest_bytes)
    refuse(384 <= len(signature) <= 1024, "Unexpected detached signature size")
    write_new(dist / SET_SIGNATURE, signature)
    verify(dist, commit, expected_fingerprint)
    return manifest


def verify(dist: Path, commit: str, expected_fingerprint: str) -> dict:
    dist = dist.resolve()
    refuse(dist.is_dir() and not dist.is_symlink(), "Staging dist is missing or unsafe")
    manifest = load_json(dist / SET_MANIFEST)
    refuse(set(manifest) == {
        "format", "version", "source_commit", "source_tree", "purpose", "staging_only",
        "production_authorized", "public_stable_publication_authorized", "live_payments_authorized",
        "live_provider_operations_authorized", "customer_messages_authorized", "staging_public_key_sha256",
        "files", "checksums", "known_limitations",
    }, "Unexpected staging release-set fields")
    version = manifest["version"]
    refuse(manifest["format"] == "cajunwebpro-private-staging-release-set-v1"
           and version == "1.28.0-beta.2" and manifest["source_commit"] == commit
           and re.fullmatch(r"[a-f0-9]{40}", commit) is not None,
           "Staging release-set identity mismatch")
    refuse(manifest["staging_only"] is True
           and all(manifest[name] is False for name in (
               "production_authorized", "public_stable_publication_authorized", "live_payments_authorized",
               "live_provider_operations_authorized", "customer_messages_authorized")),
           "Staging release-set must fail closed on authorization")
    refuse(manifest["known_limitations"] == list(KNOWN_LIMITATIONS),
           "Known staging limitations are incomplete")
    files = signed_files(version)
    rows = manifest["files"]
    refuse(isinstance(rows, list) and len(rows) == len(files), "Incomplete signed staging inventory")
    by_name = {}
    for row in rows:
        refuse(isinstance(row, dict) and set(row) == {"filename", "sha256", "bytes"},
               "Malformed signed staging inventory")
        name = row["filename"]
        refuse(isinstance(name, str) and SAFE_NAME.fullmatch(name) is not None and name in files and name not in by_name,
               "Unsafe or duplicate signed staging filename")
        refuse(isinstance(row["sha256"], str) and re.fullmatch(r"[a-f0-9]{64}", row["sha256"])
               and isinstance(row["bytes"], int) and 0 < row["bytes"] <= 1024 * 1024 * 1024,
               "Malformed signed staging file identity")
        path = dist / name
        refuse(path.stat().st_size == row["bytes"] and digest(path) == row["sha256"],
               "Signed staging file changed: " + name)
        by_name[name] = row
    refuse(set(by_name) == files, "Signed staging file set mismatch")
    checks = manifest["checksums"]
    refuse(isinstance(checks, dict) and set(checks) == {"filename", "sha256"}
           and checks["filename"] == CHECKSUMS and digest(dist / CHECKSUMS) == checks["sha256"],
           "Staging checksum record mismatch")
    expected_checksums = "".join(by_name[name]["sha256"] + "  " + name + "\n" for name in sorted(by_name))
    refuse((dist / CHECKSUMS).read_text(encoding="ascii") == expected_checksums,
           "Staging checksum contents mismatch")
    public_pem = (dist / PUBLIC_KEY).read_bytes()
    fingerprint = validate_public_key(public_pem, expected_fingerprint)
    refuse(fingerprint == manifest["staging_public_key_sha256"],
           "Staging public-key fingerprint mismatch")
    refuse(manifest["source_tree"] == subprocess.check_output(
        ["git", "rev-parse", commit + "^{tree}"], cwd=ROOT, text=True).strip(),
        "Staging source tree mismatch")
    signature = dist / SET_SIGNATURE
    refuse(signature.is_file() and not signature.is_symlink() and 384 <= signature.stat().st_size <= 1024,
           "Detached staging signature is missing or invalid")
    result = subprocess.run([
        openssl_binary(), "dgst", "-sha256", "-verify", str(dist / PUBLIC_KEY),
        "-signature", str(signature), str(dist / SET_MANIFEST),
    ], capture_output=True)
    refuse(result.returncode == 0 and result.stdout.strip() == b"Verified OK",
           "Detached staging signature is not trusted")
    expected_all = files | {CHECKSUMS, SET_MANIFEST, SET_SIGNATURE}
    refuse({p.name for p in dist.iterdir()} == expected_all,
           "Unexpected file exists in the signed staging release directory")
    return manifest


def main() -> int:
    parser = argparse.ArgumentParser()
    sub = parser.add_subparsers(dest="command", required=True)
    create = sub.add_parser("assemble")
    create.add_argument("--dist", type=Path, required=True)
    create.add_argument("--commit", required=True)
    create.add_argument("--private-key", type=Path, required=True)
    create.add_argument("--expected-public-key-sha256", required=True)
    check = sub.add_parser("verify")
    check.add_argument("--dist", type=Path, required=True)
    check.add_argument("--commit", required=True)
    check.add_argument("--expected-public-key-sha256", required=True)
    args = parser.parse_args()
    try:
        manifest = (assemble(args.dist, args.commit, args.private_key,
                             args.expected_public_key_sha256)
                    if args.command == "assemble" else
                    verify(args.dist, args.commit, args.expected_public_key_sha256))
        print(json.dumps({
            "verified": True,
            "version": manifest["version"],
            "source_commit": manifest["source_commit"],
            "staging_public_key_sha256": manifest["staging_public_key_sha256"],
            "production_authorized": False,
            "public_stable_publication_authorized": False,
        }, indent=2))
        return 0
    except Exception as error:
        print("Staging release-set refused: " + str(error), file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
