"""Fetch and verify the immutable published v1.27.0 baseline and manifest."""
from pathlib import Path
import hashlib
import json
import re
import sys

import fetch_release_127_baseline as common

ARCHIVE_ASSET_ID = 794500881
MANIFEST_ASSET_ID = 794500425
ARCHIVE_NAME = 'CajunWebPro-1.27.0-COMPLETE-UPLOAD.zip'
MANIFEST_NAME = 'CajunWebPro-1.27.0-COMPLETE-UPLOAD.manifest.json'
RELEASE_BASE_URL = 'https://github.com/afterburn25/Cajun_Web/releases/download/v1.27.0/'
ARCHIVE_URL = RELEASE_BASE_URL + ARCHIVE_NAME
MANIFEST_URL = RELEASE_BASE_URL + MANIFEST_NAME
ARCHIVE_SHA256 = '928956f0e9fff29b616c5ceccaac425880a78c3dc80c3a2c55e2511c92f53f5f'
ARCHIVE_BYTES = 17_973_368
MANIFEST_SHA256 = 'f1302e6f90ad334c53127b150a0e07583f5b10724800cacf1e8b0980eadd0460'
MANIFEST_BYTES = 488_674
SOURCE = '7d9c8aa7d934117a494b19a32c58c071c190d56f'
MEMBERS = 3125


def configure_common() -> None:
    for name in ('ARCHIVE_ASSET_ID', 'MANIFEST_ASSET_ID', 'ARCHIVE_NAME', 'MANIFEST_NAME',
                 'RELEASE_BASE_URL', 'ARCHIVE_URL', 'MANIFEST_URL', 'ARCHIVE_SHA256',
                 'ARCHIVE_BYTES', 'MANIFEST_SHA256', 'MANIFEST_BYTES', 'SOURCE', 'MEMBERS'):
        setattr(common, name, globals()[name])


configure_common()
validate_archive_bytes = common.validate_archive_bytes


def validate_manifest_document(manifest) -> dict[str, str]:
    if not isinstance(manifest, dict) or set(manifest) != {
            'version', 'source_commit', 'artifact', 'sha256', 'directories', 'files'}:
        raise RuntimeError('Published manifest has an unknown or missing field')
    if (manifest['version'] != '1.27.0' or manifest['source_commit'] != SOURCE
            or manifest['artifact'] != ARCHIVE_NAME or manifest['sha256'] != ARCHIVE_SHA256):
        raise RuntimeError('Published manifest release identity mismatch')
    files = manifest['files'];directories = manifest['directories']
    if (not isinstance(files, dict) or len(files) != MEMBERS
            or len(files) != len({path.casefold() for path in files})
            or any(not common.safe_file_path(path) for path in files)
            or any(not isinstance(value, str) or re.fullmatch(r'[0-9a-f]{64}', value) is None
                   for value in files.values())):
        raise RuntimeError('Published manifest file inventory is unsafe or malformed')
    if (not isinstance(directories, list) or not all(isinstance(path, str) for path in directories)
            or len(directories) != len(set(directories))
            or len(directories) != len({path.casefold() for path in directories})
            or any(not path.endswith('/') or not common.safe_file_path(path[:-1]) for path in directories)
            or set(directories) != common.expected_directories(files)):
        raise RuntimeError('Published manifest directory inventory is unsafe or incomplete')
    return files


def validate_manifest_bytes(data: bytes) -> dict[str, str]:
    if len(data) != MANIFEST_BYTES or hashlib.sha256(data).hexdigest() != MANIFEST_SHA256:
        raise RuntimeError('Published v1.27.0 manifest identity mismatch')
    return validate_manifest_document(common.load_unique_json(data))


def main(destination: Path) -> None:
    configure_common()
    manifest_destination = destination.with_suffix('.manifest.json')
    if (destination.exists() or destination.is_symlink()
            or manifest_destination.exists() or manifest_destination.is_symlink()):
        raise RuntimeError('Refuse to replace an existing baseline or manifest')
    manifest_data = common.fetch(MANIFEST_URL, MANIFEST_BYTES)
    files = validate_manifest_bytes(manifest_data)
    archive_data = common.fetch(ARCHIVE_URL, ARCHIVE_BYTES)
    validate_archive_bytes(archive_data, files)
    destination.parent.mkdir(parents=True, exist_ok=True)
    created = []
    try:
        with manifest_destination.open('xb') as output:
            created.append(manifest_destination);output.write(manifest_data)
        with destination.open('xb') as output:
            created.append(destination);output.write(archive_data)
    except BaseException:
        for path in created:path.unlink(missing_ok=True)
        raise
    print(json.dumps({
        'verified': True, 'source': SOURCE,
        'archive_asset_id': ARCHIVE_ASSET_ID, 'archive_sha256': ARCHIVE_SHA256,
        'archive_bytes': ARCHIVE_BYTES, 'manifest_asset_id': MANIFEST_ASSET_ID,
        'manifest_sha256': MANIFEST_SHA256, 'manifest_bytes': MANIFEST_BYTES,
        'members': MEMBERS, 'manifest_path': str(manifest_destination),
    }))


if __name__ == '__main__':
    if len(sys.argv) != 2:
        raise SystemExit('usage: fetch_release_128_baseline.py DESTINATION')
    main(Path(sys.argv[1]))
