"""Fetch and verify the exact private 1.28.0-beta.1 staging baseline."""
from pathlib import Path, PurePosixPath
from urllib.parse import urlsplit
import hashlib
import io
import json
import os
import re
import sys
import urllib.request
import zipfile


REPOSITORY = 'afterburn25/Cajun_Web'
RELEASE_ID = 468265097
RELEASE_TAG = 'v1.28.0-beta.1-private-staging-493eeb7c6b23'
SOURCE = '493eeb7c6b23ee0310d03f14e34f39bea657e41d'
VERSION = '1.28.0-beta.1'
ARCHIVE_ASSET_ID = 828773688
MANIFEST_ASSET_ID = 828773691
ARCHIVE_NAME = 'CajunWebPro-1.28.0-beta.1-COMPLETE-UPLOAD.zip'
MANIFEST_NAME = 'CajunWebPro-1.28.0-beta.1-COMPLETE-UPLOAD.manifest.json'
ARCHIVE_SHA256 = 'de57fd62815109aa822d4a915a79a74dc52922c1ee18ea21b8e8d14d665c923a'
ARCHIVE_BYTES = 18_069_548
MANIFEST_SHA256 = 'd218a2803e18bcfbe8009bc668c3802f114c18554f931584aa5905b558865494'
MANIFEST_BYTES = 490_509
MEMBERS = 3140
API_ORIGIN = 'https://api.github.com'
RELEASE_URL = f'{API_ORIGIN}/repos/{REPOSITORY}/releases/{RELEASE_ID}'
ARCHIVE_URL = f'{API_ORIGIN}/repos/{REPOSITORY}/releases/assets/{ARCHIVE_ASSET_ID}'
MANIFEST_URL = f'{API_ORIGIN}/repos/{REPOSITORY}/releases/assets/{MANIFEST_ASSET_ID}'
SIGNED_ASSET_HOSTS = {'release-assets.githubusercontent.com', 'objects.githubusercontent.com'}


class RejectRedirectHandler(urllib.request.HTTPRedirectHandler):
    """Metadata identity must come from the exact GitHub API endpoint."""

    def redirect_request(self, request, file_pointer, code, message, headers, new_url):
        raise RuntimeError('Private release metadata attempted an unexpected redirect')


class TrustedAssetRedirectHandler(urllib.request.HTTPRedirectHandler):
    """Follow only GitHub's signed asset redirect and never forward the API token."""

    def redirect_request(self, request, file_pointer, code, message, headers, new_url):
        parsed = urlsplit(new_url)
        if parsed.scheme != 'https' or parsed.hostname not in SIGNED_ASSET_HOSTS:
            raise RuntimeError('Private release asset attempted an untrusted redirect')
        return urllib.request.Request(new_url, headers={
            'Accept': 'application/octet-stream',
            'User-Agent': 'CajunWebPro-private-beta1-upgrade-baseline',
        }, method='GET')


def metadata_opener():
    return urllib.request.build_opener(urllib.request.ProxyHandler({}), RejectRedirectHandler())


def asset_opener():
    return urllib.request.build_opener(
        urllib.request.ProxyHandler({}), TrustedAssetRedirectHandler())


def strict_object(pairs):
    result = {}
    for key, value in pairs:
        if not isinstance(key, str) or key in result:
            raise RuntimeError('GitHub response contains a duplicate or invalid object key')
        result[key] = value
    return result


def reject_json_constant(value):
    raise ValueError('Non-finite JSON number is forbidden: ' + value)


def load_unique_json(data: bytes):
    try:
        text = data.decode('utf-8')
    except UnicodeDecodeError as error:
        raise RuntimeError('GitHub response is not UTF-8') from error
    try:
        return json.loads(
            text, object_pairs_hook=strict_object,
            parse_constant=reject_json_constant)
    except (json.JSONDecodeError, ValueError) as error:
        raise RuntimeError('GitHub response is not strict JSON') from error


def authentication_token() -> str:
    values = [value for name in ('GH_TOKEN', 'GITHUB_TOKEN')
              if (value := os.environ.get(name))]
    if not values:
        raise RuntimeError('Authenticated private release access requires GH_TOKEN or GITHUB_TOKEN')
    if len(set(values)) != 1:
        raise RuntimeError('GH_TOKEN and GITHUB_TOKEN disagree')
    token = values[0]
    if token != token.strip() or any(ord(character) < 33 for character in token):
        raise RuntimeError('GitHub authentication token is malformed')
    return token


def api_headers(token: str, accept: str) -> dict[str, str]:
    return {
        'Accept': accept,
        'Authorization': 'Bearer ' + token,
        'X-GitHub-Api-Version': '2022-11-28',
        'User-Agent': 'CajunWebPro-private-beta1-upgrade-baseline',
    }


def validate_release_document(release) -> dict[int, dict]:
    if not isinstance(release, dict):
        raise RuntimeError('Private release metadata is malformed')
    if (release.get('id') != RELEASE_ID or release.get('tag_name') != RELEASE_TAG
            or release.get('target_commitish') != SOURCE
            or release.get('draft') is not True or release.get('prerelease') is not True):
        raise RuntimeError('Private release identity or disposition mismatch')
    assets = release.get('assets')
    if not isinstance(assets, list):
        raise RuntimeError('Private release assets are malformed')
    expected = {
        ARCHIVE_ASSET_ID: (ARCHIVE_NAME, ARCHIVE_BYTES, ARCHIVE_SHA256, ARCHIVE_URL),
        MANIFEST_ASSET_ID: (MANIFEST_NAME, MANIFEST_BYTES, MANIFEST_SHA256, MANIFEST_URL),
    }
    selected = {}
    for asset in assets:
        if not isinstance(asset, dict):
            raise RuntimeError('Private release asset metadata is malformed')
        asset_id = asset.get('id')
        name = asset.get('name')
        if asset_id in expected or name in {row[0] for row in expected.values()}:
            if asset_id not in expected or asset_id in selected:
                raise RuntimeError('Private release asset identity is duplicated or substituted')
            wanted_name, wanted_bytes, wanted_digest, wanted_url = expected[asset_id]
            if (name != wanted_name or asset.get('size') != wanted_bytes
                    or asset.get('digest') != 'sha256:' + wanted_digest
                    or asset.get('state') != 'uploaded' or asset.get('url') != wanted_url):
                raise RuntimeError('Private release asset metadata mismatch: ' + wanted_name)
            selected[asset_id] = asset
    if set(selected) != set(expected):
        raise RuntimeError('Private release is missing an exact baseline asset')
    return selected


def fetch_release_metadata(token: str):
    request = urllib.request.Request(RELEASE_URL, headers=api_headers(
        token, 'application/vnd.github+json'), method='GET')
    with metadata_opener().open(request, timeout=90) as response:
        if response.url != RELEASE_URL:
            raise RuntimeError('Private release metadata endpoint changed')
        data = response.read(2_000_001)
    if len(data) > 2_000_000:
        raise RuntimeError('Private release metadata exceeds its bound')
    release = load_unique_json(data)
    validate_release_document(release)
    return release


def fetch_asset(url: str, token: str, limit: int) -> bytes:
    if url not in {ARCHIVE_URL, MANIFEST_URL}:
        raise RuntimeError('Private release asset API URL is not pinned')
    request = urllib.request.Request(url, headers=api_headers(
        token, 'application/octet-stream'), method='GET')
    with asset_opener().open(request, timeout=120) as response:
        parsed = urlsplit(response.url)
        if (response.url != url
                and (parsed.scheme != 'https' or parsed.hostname not in SIGNED_ASSET_HOSTS)):
            raise RuntimeError('Private release asset resolved to an untrusted endpoint')
        data = response.read(limit + 1)
    if len(data) > limit:
        raise RuntimeError('Private release asset exceeds its exact bounded size')
    return data


def safe_file_path(path: str) -> bool:
    if not isinstance(path, str):
        return False
    parsed = PurePosixPath(path)
    return (bool(path) and not parsed.is_absolute() and parsed.as_posix() == path
            and all(part not in ('', '.', '..') for part in path.split('/'))
            and '\\' not in path and ':' not in path and '\x00' not in path)


def expected_directories(files) -> set[str]:
    result = set()
    for path in files:
        parts = path.split('/')
        result.update('/'.join(parts[:position]) + '/' for position in range(1, len(parts)))
    return result


def validate_manifest_document(manifest) -> dict[str, str]:
    if not isinstance(manifest, dict) or set(manifest) != {
            'version', 'source_commit', 'artifact', 'sha256', 'directories', 'files'}:
        raise RuntimeError('Private staging manifest has an unknown or missing field')
    if (manifest['version'] != VERSION or manifest['source_commit'] != SOURCE
            or manifest['artifact'] != ARCHIVE_NAME or manifest['sha256'] != ARCHIVE_SHA256):
        raise RuntimeError('Private staging manifest release identity mismatch')
    files = manifest['files']
    directories = manifest['directories']
    if (not isinstance(files, dict) or len(files) != MEMBERS
            or len(files) != len({path.casefold() for path in files})
            or any(not safe_file_path(path) for path in files)
            or any(not isinstance(value, str) or re.fullmatch(r'[0-9a-f]{64}', value) is None
                   for value in files.values())):
        raise RuntimeError('Private staging manifest file inventory is unsafe or malformed')
    if (not isinstance(directories, list) or not all(isinstance(path, str) for path in directories)
            or len(directories) != len(set(directories))
            or len(directories) != len({path.casefold() for path in directories})
            or any(not path.endswith('/') or not safe_file_path(path[:-1]) for path in directories)
            or set(directories) != expected_directories(files)):
        raise RuntimeError('Private staging manifest directory inventory is unsafe or incomplete')
    return files


def validate_manifest_bytes(data: bytes) -> dict[str, str]:
    if len(data) != MANIFEST_BYTES or hashlib.sha256(data).hexdigest() != MANIFEST_SHA256:
        raise RuntimeError('Private 1.28.0-beta.1 manifest identity mismatch')
    return validate_manifest_document(load_unique_json(data))


def validate_archive_bytes(data: bytes, files) -> None:
    if len(data) != ARCHIVE_BYTES or hashlib.sha256(data).hexdigest() != ARCHIVE_SHA256:
        raise RuntimeError('Private 1.28.0-beta.1 baseline identity mismatch')
    try:
        with zipfile.ZipFile(io.BytesIO(data)) as archive:
            names = archive.namelist()
            if (len(names) != len(set(names)) or len(names) != len({name.casefold() for name in names})
                    or len(names) != MEMBERS or archive.testzip() is not None or set(names) != set(files)):
                raise RuntimeError('Private staging baseline archive inventory mismatch')
            for item in archive.infolist():
                mode = (item.external_attr >> 16) & 0o177777
                if (item.is_dir() or not safe_file_path(item.filename) or mode != 0o100644
                        or hashlib.sha256(archive.read(item)).hexdigest() != files[item.filename]):
                    raise RuntimeError('Private staging baseline member identity mismatch: '
                                       + item.filename)
    except zipfile.BadZipFile as error:
        raise RuntimeError('Private staging baseline is not a valid ZIP') from error


def main(destination: Path) -> None:
    manifest_destination = destination.with_suffix('.manifest.json')
    if (destination.exists() or destination.is_symlink()
            or manifest_destination.exists() or manifest_destination.is_symlink()):
        raise RuntimeError('Refuse to replace an existing baseline or manifest')
    token = authentication_token()
    fetch_release_metadata(token)
    manifest_data = fetch_asset(MANIFEST_URL, token, MANIFEST_BYTES)
    files = validate_manifest_bytes(manifest_data)
    archive_data = fetch_asset(ARCHIVE_URL, token, ARCHIVE_BYTES)
    validate_archive_bytes(archive_data, files)
    destination.parent.mkdir(parents=True, exist_ok=True)
    created = []
    try:
        with manifest_destination.open('xb') as output:
            created.append(manifest_destination)
            output.write(manifest_data)
        with destination.open('xb') as output:
            created.append(destination)
            output.write(archive_data)
    except BaseException:
        for path in created:
            path.unlink(missing_ok=True)
        raise
    print(json.dumps({
        'verified': True, 'private_draft': True, 'prerelease': True,
        'release_id': RELEASE_ID, 'tag': RELEASE_TAG, 'source': SOURCE,
        'archive_asset_id': ARCHIVE_ASSET_ID, 'archive_sha256': ARCHIVE_SHA256,
        'archive_bytes': ARCHIVE_BYTES, 'manifest_asset_id': MANIFEST_ASSET_ID,
        'manifest_sha256': MANIFEST_SHA256, 'manifest_bytes': MANIFEST_BYTES,
        'members': MEMBERS, 'manifest_path': str(manifest_destination),
    }, allow_nan=False))


if __name__ == '__main__':
    if len(sys.argv) != 2:
        raise SystemExit('usage: fetch_release_128_beta1_baseline.py DESTINATION')
    main(Path(sys.argv[1]))
