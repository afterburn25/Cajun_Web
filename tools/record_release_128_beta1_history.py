"""Record only the strictly verified private 1.28.0-beta.1 staging inventory."""
from pathlib import Path
import argparse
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


def staging_path(history_path: Path) -> Path:
    return history_path.with_name(
        '.' + history_path.name + '.release128beta1.' + secrets.token_hex(16) + '.tmp')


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


def main(archive: Path, manifest_path: Path, history_path: Path) -> None:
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
        desired = dict(history)
        desired[release.VERSION] = entry
        desired_data = (json.dumps(desired, indent=2) + '\n').encode()
    else:
        desired_data = history_data

    # Archive validation can be lengthy. Never trust the destination snapshot
    # taken before it, even for an otherwise byte-identical replay.
    release.validate_archive_bytes(archive.read_bytes(), files)
    revalidate_bound_file(history_path, original_identity, history_data, 'Updater history')

    if existing is None:
        temporary = staging_path(history_path)
        temporary_identity = None
        temporary_key = None
        try:
            with temporary.open('xb') as output:
                created = os.fstat(output.fileno())
                temporary_key = (created.st_dev, created.st_ino)
                output.write(desired_data)
                output.flush()
                os.fsync(output.fileno())
            temporary_identity, temporary_data = bound_file(temporary, 'History staging file')
            if temporary_data != desired_data:
                raise RuntimeError('History staging bytes differ')
            revalidate_bound_file(history_path, original_identity, history_data, 'Updater history')
            revalidate_bound_file(
                temporary, temporary_identity, desired_data, 'History staging file')
            os.replace(temporary, history_path)
            revalidate_bound_file(
                history_path, temporary_identity, desired_data, 'Recorded updater history')
        finally:
            if temporary_key is not None:
                try:
                    if history_identity(temporary)[:2] == temporary_key:
                        temporary.unlink()
                except RuntimeError:
                    pass
    print(json.dumps({
        'recorded': True, 'version': release.VERSION, 'source': release.SOURCE,
        'release_id': release.RELEASE_ID, 'archive_sha256': release.ARCHIVE_SHA256,
        'manifest_sha256': release.MANIFEST_SHA256, 'files': len(files),
    }))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('archive', type=Path)
    parser.add_argument('manifest', type=Path)
    parser.add_argument('--history', type=Path,
                        default=ROOT / 'tools/legacy-release-files.json')
    args = parser.parse_args()
    main(args.archive, args.manifest, args.history)
