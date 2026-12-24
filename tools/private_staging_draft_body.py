#!/usr/bin/env python3
"""Render the private staging draft body from one protected artifact key."""
from __future__ import annotations

import argparse
import os
from pathlib import Path
import re
import stat
from urllib.parse import urlsplit


KEY = re.compile(r"[a-f0-9]{64}\Z")
ARTIFACT_ID = re.compile(r"[1-9][0-9]*\Z")
DIGEST = re.compile(r"[a-f0-9]{64}\Z")


def refuse(condition: bool, message: str) -> None:
    if not condition:
        raise RuntimeError(message)


def render(
    key_file: Path,
    artifact_id: str,
    artifact_digest: str,
    artifact_url: str,
) -> str:
    refuse(key_file.is_absolute(), "Artifact key path must be absolute")
    refuse(key_file.is_file() and not key_file.is_symlink(), "Artifact key must be a regular file")
    if os.name != "nt":
        refuse(stat.S_IMODE(key_file.stat().st_mode) & 0o077 == 0,
               "Artifact key must not be group or world accessible")
    raw = key_file.read_bytes()
    refuse(len(raw) <= 66 and b"\0" not in raw, "Artifact key file is invalid")
    try:
        key = raw.decode("ascii").strip()
    except UnicodeDecodeError as error:
        raise RuntimeError("Artifact key must be ASCII") from error
    refuse(KEY.fullmatch(key) is not None, "Artifact key must be exactly 256 lowercase hexadecimal bits")
    refuse(ARTIFACT_ID.fullmatch(artifact_id) is not None, "Artifact ID is invalid")
    refuse(DIGEST.fullmatch(artifact_digest) is not None, "Artifact digest is invalid")
    parsed_url = urlsplit(artifact_url)
    refuse(
        parsed_url.scheme == "https"
        and bool(parsed_url.netloc)
        and not parsed_url.username
        and not parsed_url.password
        and not parsed_url.query
        and not parsed_url.fragment
        and parsed_url.path.endswith(f"/artifacts/{artifact_id}"),
        "Artifact URL is invalid",
    )
    return (
        "Owner-dispatched unpublished staging draft; visible to authorized repository collaborators, "
        "not the public. Not production-ready or publicly published. Automatic plan switching, hard "
        "product deletion, product-level end-of-support automation and remaining commercial acceptance "
        "are unfinished. Live payments, provider operations, customer messages and deployment are not "
        "authorized.\n\n"
        "## Encrypted Actions artifact\n\n"
        f"Immutable artifact ID: `{artifact_id}`\n\n"
        f"Uploaded artifact SHA-256: `{artifact_digest}`\n\n"
        f"Authenticated artifact URL: {artifact_url}\n\n"
        "The public-repository Actions artifact contains ciphertext only. Its one-time 256-bit "
        "decryption key is:\n\n"
        f"`{key}`\n\n"
        "Download the artifact, verify `ENCRYPTED-SHA256SUMS.txt`, then decrypt with GnuPG using this "
        "key. The unencrypted, signed staging files attached to this draft remain the preferred owner "
        "download.\n"
    )


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--key-file", type=Path, required=True)
    parser.add_argument("--artifact-id", required=True)
    parser.add_argument("--artifact-digest", required=True)
    parser.add_argument("--artifact-url", required=True)
    arguments = parser.parse_args()
    print(
        render(
            arguments.key_file,
            arguments.artifact_id,
            arguments.artifact_digest,
            arguments.artifact_url,
        ),
        end="",
    )


if __name__ == "__main__":
    main()
