"""Record only the strictly verified private 1.28.0-beta.1 staging inventory."""
from pathlib import Path
import argparse
import hashlib
import json
import os
import secrets
import stat

import fetch_release_128_beta1_baseline as release


ROOT = Path(__file__).resolve().parents[1]


def history_identity(path: Path) -> tuple[int, int, int, int]:
    if path.is_symlink():
        raise RuntimeError('Updater history must not be a symbolic link')
    try:
        details = path.stat(follow_symlinks=False)
    except (FileNotFoundError, OSError) as error:
        raise RuntimeError('Updater history is unavailable') from error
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
    try:
        current = path.read_bytes()
    except OSError as error:
        raise RuntimeError(label + ' is unavailable') from error
    if current != data or history_identity(path) != identity:
        raise RuntimeError(label + ' bytes changed')


def suggested_candidate_path(history_path: Path) -> Path:
    return history_path.with_name(
        history_path.name + '.release128beta1.' + secrets.token_hex(16) + '.candidate')


def validate_candidate_path(history_path: Path, candidate_path: Path) -> None:
    history_absolute = Path(os.path.abspath(history_path))
    candidate_absolute = Path(os.path.abspath(candidate_path))
    if candidate_absolute == history_absolute:
        raise RuntimeError('History review candidate must differ from updater history')
    if candidate_absolute.parent != history_absolute.parent:
        raise RuntimeError('History review candidate must be an updater-history sibling')


def write_review_candidate(candidate_path: Path, desired_data: bytes,
                           history_path: Path,
                           history_identity_value: tuple[int, int, int, int],
                           history_data: bytes) -> tuple[tuple[int, int, int, int], bytes]:
    """Write review bytes exclusively; never install or race-clean the path."""
    validate_candidate_path(history_path, candidate_path)
    try:
        with candidate_path.open('x+b') as output:
            created = os.fstat(output.fileno())
            created_key = created.st_dev, created.st_ino
            output.write(desired_data)
            output.flush()
            os.fsync(output.fileno())
            output.seek(0)
            if output.read() != desired_data:
                raise RuntimeError('History review candidate bytes differ')
            finished = os.fstat(output.fileno())
            if (finished.st_dev, finished.st_ino) != created_key:
                raise RuntimeError('History review candidate identity changed')

            candidate_identity, candidate_data = bound_file(
                candidate_path, 'History review candidate')
            if candidate_identity[:2] != created_key or candidate_data != desired_data:
                raise RuntimeError('History review candidate differs')

            # These are deliberately the last operations before reporting a
            # prepared candidate. The candidate is never authoritative: its
            # consumer must independently bind and review these exact bytes.
            revalidate_bound_file(
                candidate_path, candidate_identity, desired_data,
                'History review candidate')
            revalidate_bound_file(
                history_path, history_identity_value, history_data,
                'Updater history')
            revalidate_bound_file(
                candidate_path, candidate_identity, desired_data,
                'History review candidate')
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
    existing = history.get(release.VERSION)
    if existing is not None and existing != entry:
        raise RuntimeError('Existing 1.28.0-beta.1 updater inventory differs')
    if ((existing is None and list(history)[-1] != '1.27.0')
            or (existing is not None and list(history)[-2:] != ['1.27.0', release.VERSION])):
        raise RuntimeError('Updater history release order differs')
    if existing is None:
        if candidate_path is None:
            raise RuntimeError('Missing history entry requires an explicit review candidate')
        validate_candidate_path(history_path, candidate_path)
        desired = dict(history)
        desired[release.VERSION] = entry
        desired_data = (json.dumps(desired, indent=2) + '\n').encode()
    else:
        if candidate_path is not None:
            raise RuntimeError('Exact history replay does not accept a review candidate')
        desired_data = history_data

    # Archive validation can be lengthy. Never trust the destination snapshot
    # taken before it, even for an otherwise byte-identical replay.
    release.validate_archive_bytes(archive.read_bytes(), files)
    revalidate_bound_file(history_path, original_identity, history_data, 'Updater history')

    if existing is None:
        candidate_identity, candidate_data = write_review_candidate(
            candidate_path, desired_data, history_path, original_identity, history_data)
        revalidate_bound_file(history_path, original_identity, history_data, 'Updater history')
        revalidate_bound_file(
            candidate_path, candidate_identity, candidate_data,
            'History review candidate')
    print(json.dumps({
        'recorded': False, 'validated_existing': existing is not None,
        'candidate_prepared': existing is None,
        'candidate': str(candidate_path) if candidate_path is not None else None,
        'history_sha256': hashlib.sha256(history_data).hexdigest(),
        'candidate_sha256': (hashlib.sha256(candidate_data).hexdigest()
                             if existing is None else None),
        'version': release.VERSION, 'source': release.SOURCE,
        'release_id': release.RELEASE_ID, 'archive_sha256': release.ARCHIVE_SHA256,
        'manifest_sha256': release.MANIFEST_SHA256, 'files': len(files),
    }))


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
