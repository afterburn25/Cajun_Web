"""Strict published-1.27 updater-history guards without network mutation."""
from pathlib import Path
import argparse
import importlib.util
import json
import shutil
import tempfile

ROOT = Path(__file__).resolve().parents[1]
TOOLS = ROOT / 'tools'


def load(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


import sys
sys.path.insert(0, str(TOOLS))
release = load('release128_fetch', TOOLS / 'fetch_release_128_baseline.py')
record = load('release127_record', TOOLS / 'record_release_127_history.py')
checks = []


def check(name, value):
    checks.append({'name': name, 'passed': bool(value)})
    if not value:
        raise AssertionError(name)


def refuses(name, work):
    try:
        work()
    except (RuntimeError, ValueError, OSError):
        check(name, True)
    else:
        check(name, False)


def emit(report, scope):
    result = {'passed': all(row['passed'] for row in checks), 'checks': checks, 'scope': scope}
    if report is not None:
        report.parent.mkdir(parents=True, exist_ok=True)
        report.write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
    print(json.dumps(result))


def main(archive=None, manifest=None, report=None):
    check('Published 1.27.0 source and asset identities are pinned',
          release.SOURCE == '7d9c8aa7d934117a494b19a32c58c071c190d56f'
          and release.ARCHIVE_ASSET_ID == 794500881 and release.MANIFEST_ASSET_ID == 794500425
          and release.ARCHIVE_BYTES == 17_973_368 and release.MANIFEST_BYTES == 488_674
          and release.MEMBERS == 3125)
    check('Published 1.27.0 fetch URLs are exact trusted release paths',
          release.ARCHIVE_URL.endswith('/v1.27.0/' + release.ARCHIVE_NAME)
          and release.MANIFEST_URL.endswith('/v1.27.0/' + release.MANIFEST_NAME))
    if archive is None and manifest is None:
        emit(report, 'Static exact published-asset identity; pass --archive and --manifest for byte validation.')
        return
    if archive is None or manifest is None or not archive.is_file() or not manifest.is_file():
        raise RuntimeError('Both exact downloaded published 1.27.0 inputs are required')
    files = release.validate_manifest_bytes(manifest.read_bytes())
    release.validate_archive_bytes(archive.read_bytes(), files)
    check('Published 1.27.0 exact archive and manifest validate', len(files) == release.MEMBERS)
    with tempfile.TemporaryDirectory(prefix='cwp-release127-history-') as name:
        history = Path(name) / 'legacy-release-files.json'
        shutil.copyfile(TOOLS / 'legacy-release-files.json', history)
        predecessor = json.loads(history.read_text(encoding='utf-8'))
        predecessor.pop('1.28.0-beta.1', None)
        history.write_text(json.dumps(predecessor, indent=2) + '\n', encoding='utf-8')
        record.main(archive, manifest, history)
        result = json.loads(history.read_text(encoding='utf-8'))
        check('Recorder appends 1.27.0 after 1.26.1 exactly once',
              list(result)[-2:] == ['1.26.1', '1.27.0'] and result['1.27.0']['files'] == files)
        before = history.read_bytes();record.main(archive, manifest, history)
        check('Recorder replay is byte-identical', history.read_bytes() == before)
        changed = bytearray(manifest.read_bytes());changed[-2] ^= 1
        bad = Path(name) / 'bad.manifest.json';bad.write_bytes(changed)
        refuses('Changed published manifest is refused', lambda: record.main(archive, bad, history))
        changed_archive = Path(name) / 'bad.zip';changed_archive.write_bytes(archive.read_bytes() + b'tamper')
        refuses('Changed published archive is refused', lambda: record.main(changed_archive, manifest, history))
    emit(report, 'Exact published 1.27.0 archive, manifest and retained updater-history validation.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--archive', type=Path)
    parser.add_argument('--manifest', type=Path)
    parser.add_argument('--report', type=Path)
    args = parser.parse_args()
    main(args.archive, args.manifest, args.report)
