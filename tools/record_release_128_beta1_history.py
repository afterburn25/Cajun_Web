"""Record only the strictly verified private 1.28.0-beta.1 staging inventory."""
from pathlib import Path
import argparse
import json
import os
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
    original_identity = history_identity(history_path)
    history_data = history_path.read_bytes()
    if history_identity(history_path) != original_identity:
        raise RuntimeError('Updater history changed while it was read')
    manifest_data = manifest_path.read_bytes()
    files = release.validate_manifest_bytes(manifest_data)
    release.validate_archive_bytes(archive.read_bytes(), files)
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
        history[release.VERSION] = entry
        temporary = history_path.with_name(history_path.name + '.release128beta1.tmp')
        if temporary.exists() or temporary.is_symlink():
            raise RuntimeError('History staging path already exists')
        try:
            with temporary.open('x', encoding='utf-8', newline='\n') as output:
                output.write(json.dumps(history, indent=2) + '\n')
            if (history_identity(history_path) != original_identity
                    or history_path.read_bytes() != history_data):
                raise RuntimeError('Updater history changed before replacement')
            os.replace(temporary, history_path)
        finally:
            temporary.unlink(missing_ok=True)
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
