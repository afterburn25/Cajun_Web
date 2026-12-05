"""Record only the strictly verified private 1.28.0-beta.1 staging inventory."""
from pathlib import Path
import argparse
import hashlib
import json
import ntpath
import os
import re
import secrets
import stat

import fetch_release_128_beta1_baseline as release


ROOT = Path(__file__).resolve().parents[1]
FILE_ATTRIBUTE_REPARSE_POINT = 0x400
WINDOWS_RESERVED_NAME = re.compile(
    r'(?i)^(?:con|prn|aux|nul|conin\$|conout\$|'
    r'com[1-9¹²³]|lpt[1-9¹²³])$')
WINDOWS_FORBIDDEN_CHARACTERS = frozenset('<>:"/\\|?*')


def is_reparse_point(details: os.stat_result) -> bool:
    return bool(getattr(details, 'st_file_attributes', 0)
                & FILE_ATTRIBUTE_REPARSE_POINT)


def history_identity(path: Path) -> tuple[int, int, int, int]:
    try:
        details = path.stat(follow_symlinks=False)
    except (FileNotFoundError, OSError) as error:
        raise RuntimeError('Updater history is unavailable') from error
    if stat.S_ISLNK(details.st_mode) or is_reparse_point(details):
        raise RuntimeError('Updater history must not be a symbolic link or reparse point')
    if not stat.S_ISREG(details.st_mode):
        raise RuntimeError('Updater history must be an ordinary file')
    return details.st_dev, details.st_ino, details.st_size, details.st_mtime_ns


def bound_file(path: Path, label: str) -> tuple[tuple[int, int, int, int], bytes]:
    identity = history_identity(path)
    try:
        data = path.read_bytes()
    except OSError as error:
        raise RuntimeError(label + ' is unavailable') from error
    if history_identity(path) != identity:
        raise RuntimeError(label + ' changed while it was read')
    return identity, data


def revalidate_bound_file(path: Path, identity: tuple[int, int, int, int],
                          data: bytes, label: str) -> None:
    if history_identity(path) != identity:
        raise RuntimeError(label + ' identity changed')
    if label == 'History review candidate' and path.stat(follow_symlinks=False).st_nlink != 1:
        raise RuntimeError('History review candidate must have exactly one directory entry')
    try:
        current = path.read_bytes()
    except OSError as error:
        raise RuntimeError(label + ' is unavailable') from error
    if current != data or history_identity(path) != identity:
        raise RuntimeError(label + ' bytes changed')


def suggested_candidate_path(history_path: Path) -> Path:
    return history_path.with_name(
        history_path.name + '.release128beta1.' + secrets.token_hex(16) + '.candidate')


def validate_windows_component(name: str) -> None:
    if (not name or name in ('.', '..') or name[-1] in (' ', '.')
            or any(ord(character) < 32 or character in WINDOWS_FORBIDDEN_CHARACTERS
                   for character in name)):
        raise RuntimeError('History review candidate has an ambiguous Windows path component')
    device_stem = name.split('.', 1)[0]
    if WINDOWS_RESERVED_NAME.fullmatch(device_stem):
        raise RuntimeError('History review candidate uses a reserved Windows device name')


def directory_identity(path: Path) -> tuple[int, int]:
    absolute = Path(os.path.abspath(path))
    anchor = Path(absolute.anchor)
    current = anchor
    components = absolute.parts[1:] if absolute.anchor else absolute.parts
    for component in components:
        current = current / component
        try:
            details = current.stat(follow_symlinks=False)
        except (FileNotFoundError, OSError) as error:
            raise RuntimeError('Updater-history parent directory is unavailable') from error
        if stat.S_ISLNK(details.st_mode) or is_reparse_point(details):
            raise RuntimeError(
                'Updater-history parent must not contain a symbolic link or reparse point')
        if not stat.S_ISDIR(details.st_mode):
            raise RuntimeError('Updater-history parent path must contain only directories')
    try:
        details = absolute.stat(follow_symlinks=False)
    except (FileNotFoundError, OSError) as error:
        raise RuntimeError('Updater-history parent directory is unavailable') from error
    if (not stat.S_ISDIR(details.st_mode) or stat.S_ISLNK(details.st_mode)
            or is_reparse_point(details)):
        raise RuntimeError('Updater-history parent must be an ordinary directory')
    return details.st_dev, details.st_ino


def revalidate_directory(path: Path, identity: tuple[int, int]) -> None:
    if directory_identity(path) != identity:
        raise RuntimeError('Updater-history parent directory identity changed')


def validate_candidate_path(
        history_path: Path, candidate_path: Path,
        expected_parent_identity: tuple[int, int] | None = None,
) -> tuple[Path, tuple[int, int]]:
    raw_candidate = os.fspath(candidate_path)
    if ('\x00' in raw_candidate or any(part == '..' for part in candidate_path.parts)
            or raw_candidate.startswith(('\\\\?\\', '\\\\.\\', '\\??\\'))):
        raise RuntimeError('History review candidate path is ambiguous')
    validate_windows_component(candidate_path.name)
    if os.name == 'nt':
        drive, tail = ntpath.splitdrive(raw_candidate)
        if ((drive and drive.startswith(('\\\\', '//')))
                or (drive and tail and not tail.startswith(('\\', '/')))
                or (not drive and raw_candidate.startswith(('\\', '/')))):
            raise RuntimeError('History review candidate uses an ambiguous Windows namespace')
        for component in candidate_path.parts:
            if component != candidate_path.anchor:
                validate_windows_component(component)
    history_absolute = Path(os.path.abspath(history_path))
    candidate_absolute = Path(os.path.abspath(candidate_path))
    if candidate_absolute == history_absolute:
        raise RuntimeError('History review candidate must differ from updater history')
    if candidate_absolute.parent != history_absolute.parent:
        raise RuntimeError('History review candidate must be an updater-history sibling')
    parent_identity = directory_identity(history_absolute.parent)
    if (expected_parent_identity is not None
            and parent_identity != expected_parent_identity):
        raise RuntimeError('Updater-history parent directory identity changed')
    if directory_identity(candidate_absolute.parent) != parent_identity:
        raise RuntimeError('History review candidate parent identity differs')
    try:
        candidate_absolute.stat(follow_symlinks=False)
    except FileNotFoundError:
        pass
    except OSError as error:
        raise RuntimeError('History review candidate path is unavailable') from error
    else:
        raise RuntimeError('History review candidate already exists')
    return candidate_absolute, parent_identity


def write_review_candidate(candidate_path: Path, desired_data: bytes,
                           history_path: Path,
                           history_identity_value: tuple[int, int, int, int],
                           history_data: bytes,
                           parent_identity_value: tuple[int, int]
                           ) -> tuple[tuple[int, int, int, int], bytes]:
    """Write review bytes exclusively; never install or race-clean the path."""
    candidate_path, parent_identity = validate_candidate_path(
        history_path, candidate_path, parent_identity_value)
    parent = candidate_path.parent
    revalidate_directory(parent, parent_identity)
    try:
        with candidate_path.open('x+b') as output:
            created = os.fstat(output.fileno())
            created_key = created.st_dev, created.st_ino
            if (not stat.S_ISREG(created.st_mode) or is_reparse_point(created)
                    or created.st_nlink != 1):
                raise RuntimeError('History review candidate must be a new ordinary file')
            revalidate_directory(parent, parent_identity)
            output.write(desired_data)
            output.flush()
            os.fsync(output.fileno())
            output.seek(0)
            if output.read() != desired_data:
                raise RuntimeError('History review candidate bytes differ')
            finished = os.fstat(output.fileno())
            if ((finished.st_dev, finished.st_ino) != created_key
                    or not stat.S_ISREG(finished.st_mode)
                    or is_reparse_point(finished) or finished.st_nlink != 1):
                raise RuntimeError('History review candidate identity changed')

            revalidate_directory(parent, parent_identity)
            candidate_identity, candidate_data = bound_file(
                candidate_path, 'History review candidate')
            if (candidate_identity[:2] != created_key or candidate_data != desired_data
                    or candidate_path.stat(follow_symlinks=False).st_nlink != 1):
                raise RuntimeError('History review candidate differs')

            # These are deliberately the last operations before reporting a
            # prepared candidate. The candidate is never authoritative: its
            # consumer must independently bind and review these exact bytes.
            revalidate_bound_file(
                candidate_path, candidate_identity, desired_data,
                'History review candidate')
            revalidate_directory(parent, parent_identity)
            revalidate_bound_file(
                history_path, history_identity_value, history_data,
                'Updater history')
            revalidate_bound_file(
                candidate_path, candidate_identity, desired_data,
                'History review candidate')
            revalidate_directory(parent, parent_identity)
            return candidate_identity, candidate_data
    except FileExistsError as error:
        raise RuntimeError('History review candidate already exists') from error


def expected_entry(files) -> dict:
    return {
        'archive_sha256': release.ARCHIVE_SHA256,
        'source_kind': 'private-staging-release',
        'source_commit': release.SOURCE,
        'release_id': release.RELEASE_ID,
        'release_tag': release.RELEASE_TAG,
        'release_asset_id': release.ARCHIVE_ASSET_ID,
        'manifest_asset_id': release.MANIFEST_ASSET_ID,
        'manifest_sha256': release.MANIFEST_SHA256,
        'files': files,
    }


def main(archive: Path, manifest_path: Path, history_path: Path,
         candidate_path: Path | None = None) -> None:
    original_identity, history_data = bound_file(history_path, 'Updater history')
    manifest_data = manifest_path.read_bytes()
    files = release.validate_manifest_bytes(manifest_data)
    entry = expected_entry(files)
    history = release.load_unique_json(history_data)
    if not isinstance(history, dict) or not history:
        raise RuntimeError('Updater history is malformed')
    has_existing = release.VERSION in history
    existing = history[release.VERSION] if has_existing else None
    if has_existing and existing != entry:
        raise RuntimeError('Existing 1.28.0-beta.1 updater inventory differs')
    if ((not has_existing and list(history)[-1] != '1.27.0')
            or (has_existing and list(history)[-2:] != ['1.27.0', release.VERSION])):
        raise RuntimeError('Updater history release order differs')
    if not has_existing:
        if candidate_path is None:
            raise RuntimeError('Missing history entry requires an explicit review candidate')
        candidate_absolute, candidate_parent_identity = validate_candidate_path(
            history_path, candidate_path)
        desired = dict(history)
        desired[release.VERSION] = entry
        desired_data = (json.dumps(desired, indent=2, allow_nan=False) + '\n').encode()
    else:
        if candidate_path is not None:
            raise RuntimeError('Exact history replay does not accept a review candidate')
        desired_data = history_data

    # Archive validation can be lengthy. Never trust the destination snapshot
    # taken before it, even for an otherwise byte-identical replay.
    release.validate_archive_bytes(archive.read_bytes(), files)
    revalidate_bound_file(history_path, original_identity, history_data, 'Updater history')

    if not has_existing:
        revalidate_directory(candidate_absolute.parent, candidate_parent_identity)
        candidate_identity, candidate_data = write_review_candidate(
            candidate_path, desired_data, history_path, original_identity, history_data,
            candidate_parent_identity)
        revalidate_bound_file(history_path, original_identity, history_data, 'Updater history')
        revalidate_bound_file(
            candidate_path, candidate_identity, candidate_data,
            'History review candidate')
        revalidate_directory(candidate_absolute.parent, candidate_parent_identity)
    print(json.dumps({
        'recorded': False, 'validated_existing': has_existing,
        'candidate_prepared': not has_existing,
        'candidate': str(candidate_path) if candidate_path is not None else None,
        'history_sha256': hashlib.sha256(history_data).hexdigest(),
        'candidate_sha256': (hashlib.sha256(candidate_data).hexdigest()
                             if not has_existing else None),
        'version': release.VERSION, 'source': release.SOURCE,
        'release_id': release.RELEASE_ID, 'archive_sha256': release.ARCHIVE_SHA256,
        'manifest_sha256': release.MANIFEST_SHA256, 'files': len(files),
    }, allow_nan=False))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('archive', type=Path)
    parser.add_argument('manifest', type=Path)
    parser.add_argument('--history', type=Path,
                        default=ROOT / 'tools/legacy-release-files.json')
    parser.add_argument('--candidate', type=Path,
                        help='exclusive sibling review candidate; required only when appending')
    args = parser.parse_args()
    main(args.archive, args.manifest, args.history, args.candidate)
