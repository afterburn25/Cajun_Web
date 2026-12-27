#!/usr/bin/env python3
"""Safely extract the exact, ciphertext-only private-staging Actions artifact."""

from __future__ import annotations

import argparse
import os
from pathlib import Path, PurePosixPath
import shutil
import stat
import sys
import zipfile


SUPPORT_FILES = frozenset({"README.txt", "ENCRYPTED-SHA256SUMS.txt"})
MAX_SUPPORT_FILE_BYTES = 8192


def extract(
    archive: Path,
    destination: Path,
    ciphertext_name: str,
    expected_ciphertext_size: int,
) -> None:
    if not archive.is_file() or archive.is_symlink():
        raise ValueError("artifact archive must be a regular file")
    if destination.exists() or destination.is_symlink():
        raise ValueError("artifact destination must not already exist")
    if (
        not ciphertext_name
        or PurePosixPath(ciphertext_name).name != ciphertext_name
        or "\\" in ciphertext_name
        or not ciphertext_name.endswith(".tar.gpg")
    ):
        raise ValueError("ciphertext name must be a root-level .tar.gpg filename")
    if expected_ciphertext_size < 1:
        raise ValueError("expected ciphertext size must be positive")

    expected = SUPPORT_FILES | {ciphertext_name}
    with zipfile.ZipFile(archive, "r") as source:
        infos = source.infolist()
        names = [info.filename for info in infos]
        if len(names) != len(set(names)):
            raise ValueError("artifact archive contains duplicate members")
        if set(names) != expected:
            raise ValueError("artifact archive inventory is not the exact ciphertext set")
        for info in infos:
            posix = PurePosixPath(info.filename)
            mode = info.external_attr >> 16
            if (
                info.is_dir()
                or len(posix.parts) != 1
                or posix.name != info.filename
                or "\\" in info.filename
                or info.flag_bits & 0x1
                or stat.S_ISLNK(mode)
                or not info.file_size
            ):
                raise ValueError("artifact archive contains an unsafe member")
            if info.filename == ciphertext_name and info.file_size != expected_ciphertext_size:
                raise ValueError("artifact ciphertext size differs from the uploaded source")
            if info.filename in SUPPORT_FILES and info.file_size > MAX_SUPPORT_FILE_BYTES:
                raise ValueError("artifact support file is unexpectedly large")

        destination.mkdir(mode=0o700)
        try:
            for info in infos:
                target = destination / info.filename
                with source.open(info, "r") as incoming, target.open("xb") as outgoing:
                    shutil.copyfileobj(incoming, outgoing)
                os.chmod(target, 0o600)
            checksum = (destination / "ENCRYPTED-SHA256SUMS.txt").read_text(encoding="ascii")
            fields = checksum.removesuffix("\n").split("  ")
            if (
                not checksum.endswith("\n")
                or len(fields) != 2
                or len(fields[0]) != 64
                or any(character not in "0123456789abcdef" for character in fields[0])
                or fields[1] != ciphertext_name
            ):
                raise ValueError("encrypted checksum file is not the exact one-file contract")
        except Exception:
            shutil.rmtree(destination, ignore_errors=True)
            raise


def main() -> int:
    parser = argparse.ArgumentParser()
    subparsers = parser.add_subparsers(dest="command", required=True)
    command = subparsers.add_parser("extract")
    command.add_argument("--archive", type=Path, required=True)
    command.add_argument("--destination", type=Path, required=True)
    command.add_argument("--ciphertext-name", required=True)
    command.add_argument("--expected-ciphertext-size", type=int, required=True)
    args = parser.parse_args()
    try:
        extract(
            args.archive,
            args.destination,
            args.ciphertext_name,
            args.expected_ciphertext_size,
        )
    except (OSError, ValueError, zipfile.BadZipFile) as exc:
        print(f"private staging artifact refused: {exc}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
