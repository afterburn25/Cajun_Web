"""Strict private-beta.1 updater-history guards without release mutation."""
from copy import deepcopy
from contextlib import redirect_stdout
from pathlib import Path
from unittest.mock import patch
import argparse
import hashlib
import io
import json
import os
import shutil
import tempfile
import urllib.request


ROOT = Path(__file__).resolve().parents[1]
TOOLS = ROOT / 'tools'
import sys
sys.path.insert(0, str(TOOLS))
import fetch_release_128_beta1_baseline as release
import record_release_128_beta1_history as record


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


def release_document():
    return {
        'id': release.RELEASE_ID,
        'tag_name': release.RELEASE_TAG,
        'target_commitish': release.SOURCE,
        'draft': True,
        'prerelease': True,
        'assets': [
            {
                'id': release.ARCHIVE_ASSET_ID, 'name': release.ARCHIVE_NAME,
                'size': release.ARCHIVE_BYTES, 'digest': 'sha256:' + release.ARCHIVE_SHA256,
                'state': 'uploaded', 'url': release.ARCHIVE_URL,
            },
            {
                'id': release.MANIFEST_ASSET_ID, 'name': release.MANIFEST_NAME,
                'size': release.MANIFEST_BYTES, 'digest': 'sha256:' + release.MANIFEST_SHA256,
                'state': 'uploaded', 'url': release.MANIFEST_URL,
            },
        ],
    }


def object_bytes(pairs):
    return ('{\n' + ',\n'.join(
        '  ' + json.dumps(key) + ': ' + json.dumps(value, indent=2).replace('\n', '\n  ')
        for key, value in pairs) + '\n}\n').encode()


def emit(report, scope):
    result = {'passed': all(row['passed'] for row in checks), 'checks': checks, 'scope': scope}
    if report is not None:
        report.parent.mkdir(parents=True, exist_ok=True)
        report.write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
    print(json.dumps(result))


def main(archive=None, manifest=None, report=None):
    check('Private beta.1 release source and asset identities are pinned',
          release.RELEASE_ID == 468265097
          and release.RELEASE_TAG == 'v1.28.0-beta.1-private-staging-493eeb7c6b23'
          and release.SOURCE == '493eeb7c6b23ee0310d03f14e34f39bea657e41d'
          and release.ARCHIVE_ASSET_ID == 828773688
          and release.MANIFEST_ASSET_ID == 828773691
          and release.ARCHIVE_BYTES == 18_069_548
          and release.MANIFEST_BYTES == 490_509 and release.MEMBERS == 3140)
    release.validate_release_document(release_document())
    check('Exact private draft prerelease metadata is accepted', True)

    for field, value in (
            ('id', release.RELEASE_ID + 1), ('tag_name', 'v1.28.0-beta.1'),
            ('target_commitish', '0' * 40), ('draft', False), ('prerelease', False)):
        changed = deepcopy(release_document());changed[field] = value
        refuses('Changed release metadata is refused: ' + field,
                lambda value=changed: release.validate_release_document(value))
    for field, value in (
            ('id', release.ARCHIVE_ASSET_ID + 1), ('size', release.ARCHIVE_BYTES + 1),
            ('digest', 'sha256:' + '0' * 64), ('state', 'new'),
            ('url', release.MANIFEST_URL)):
        changed = deepcopy(release_document());changed['assets'][0][field] = value
        refuses('Changed archive asset metadata is refused: ' + field,
                lambda value=changed: release.validate_release_document(value))

    with patch.dict(os.environ, {}, clear=True):
        refuses('Unauthenticated private release access is refused', release.authentication_token)
    with patch.dict(os.environ, {'GH_TOKEN': 'one', 'GITHUB_TOKEN': 'two'}, clear=True):
        refuses('Conflicting private release credentials are refused', release.authentication_token)
    with patch.dict(os.environ, {'GH_TOKEN': ' synthetic-token '}, clear=True):
        refuses('Malformed private release credentials are refused', release.authentication_token)

    redirect = release.TrustedAssetRedirectHandler().redirect_request(
        urllib.request.Request(release.ARCHIVE_URL, headers={'Authorization': 'Bearer secret'}),
        None, 302, 'Found', {}, 'https://release-assets.githubusercontent.com/exact-asset')
    check('Trusted asset redirects strip the private API credential',
          redirect.get_header('Authorization') is None
          and redirect.full_url == 'https://release-assets.githubusercontent.com/exact-asset')
    refuses('Unknown asset redirect targets are refused',
            lambda: release.TrustedAssetRedirectHandler().redirect_request(
                None, None, 302, 'Found', {}, 'https://untrusted.invalid/asset'))
    refuses('Metadata redirects are refused',
            lambda: release.RejectRedirectHandler().redirect_request(
                None, None, 302, 'Found', {}, release.RELEASE_URL))
    proxies = [handler.proxies for handler in release.asset_opener().handlers
               if isinstance(handler, urllib.request.ProxyHandler)]
    check('Private asset transfer ignores ambient proxy configuration', proxies == [])

    if archive is None and manifest is None:
        emit(report, 'Static exact private-draft identity and authenticated-transfer guards; '
             'pass --archive and --manifest for byte and history validation.')
        return
    if archive is None or manifest is None or not archive.is_file() or not manifest.is_file():
        raise RuntimeError('Both exact downloaded private beta.1 inputs are required')
    files = release.validate_manifest_bytes(manifest.read_bytes())
    release.validate_archive_bytes(archive.read_bytes(), files)
    check('Private beta.1 exact archive manifest and all members validate',
          len(files) == release.MEMBERS)
    committed_history = json.loads((TOOLS / 'legacy-release-files.json').read_text(
        encoding='utf-8'))
    check('Committed updater history ends with the exact private beta.1 inventory',
          list(committed_history)[-2:] == ['1.27.0', release.VERSION]
          and committed_history[release.VERSION] == record.expected_entry(files))
    with tempfile.TemporaryDirectory(prefix='cwp-release128-beta1-history-') as name:
        history = Path(name) / 'legacy-release-files.json'
        shutil.copyfile(TOOLS / 'legacy-release-files.json', history)
        before = json.loads(history.read_text(encoding='utf-8'))
        before.pop(release.VERSION, None)
        history.write_text(json.dumps(before, indent=2) + '\n', encoding='utf-8')
        append_bytes = history.read_bytes()
        candidate = Path(name) / 'legacy-release-files.beta1-review.json'
        append_output = io.StringIO()
        with redirect_stdout(append_output):
            record.main(archive, manifest, history, candidate)
        result = json.loads(candidate.read_text(encoding='utf-8'))
        append_report = json.loads(append_output.getvalue())
        check('Recorder prepares the exact private beta.1 inventory after 1.27.0',
              list(result)[-2:] == ['1.27.0', release.VERSION]
              and result[release.VERSION] == record.expected_entry(files))
        check('Candidate preparation leaves authoritative updater history byte-identical',
              history.read_bytes() == append_bytes
              and append_report['recorded'] is False
              and append_report['candidate_prepared'] is True
              and append_report['validated_existing'] is False
              and Path(append_report['candidate']) == candidate
              and append_report['history_sha256'] == hashlib.sha256(append_bytes).hexdigest()
              and append_report['candidate_sha256'] == hashlib.sha256(
                  candidate.read_bytes()).hexdigest())
        retained = candidate.read_bytes()
        history.write_bytes(retained)
        replay_output = io.StringIO()
        with redirect_stdout(replay_output):
            record.main(archive, manifest, history)
        replay_report = json.loads(replay_output.getvalue())
        check('Private beta.1 recorder exact replay is validation-only and byte-identical',
              history.read_bytes() == retained
              and replay_report['recorded'] is False
              and replay_report['candidate_prepared'] is False
              and replay_report['validated_existing'] is True
              and replay_report['candidate'] is None
              and replay_report['history_sha256'] == hashlib.sha256(retained).hexdigest()
              and replay_report['candidate_sha256'] is None)
        replay_mutation = b'{"changed":true}\n'
        validate_archive = release.validate_archive_bytes
        def mutate_replay_destination(data, expected):
            validate_archive(data, expected)
            history.write_bytes(replay_mutation)
        replay_mutation_output = io.StringIO()
        with redirect_stdout(replay_mutation_output), patch.object(
                release, 'validate_archive_bytes', mutate_replay_destination):
            refuses('Replay refuses destination mutation during archive validation',
                    lambda: record.main(archive, manifest, history))
        check('Replay-time destination mutation is never overwritten or reported as success',
              history.read_bytes() == replay_mutation
              and replay_mutation_output.getvalue() == '')
        history.write_bytes(retained)
        changed = json.loads(history.read_text(encoding='utf-8'))
        changed[release.VERSION]['release_id'] += 1
        history.write_text(json.dumps(changed, indent=2) + '\n', encoding='utf-8')
        changed_bytes = history.read_bytes()
        refuses('Conflicting private beta.1 history is refused',
                lambda: record.main(archive, manifest, history))
        check('Conflicting history refusal preserves every byte', history.read_bytes() == changed_bytes)
        predecessor = list(before.items())
        duplicate_predecessor = predecessor[:-1] + [('1.26.1', before['1.26.1'])] + predecessor[-1:]
        history.write_bytes(object_bytes(duplicate_predecessor))
        duplicate_predecessor_bytes = history.read_bytes()
        refuses('Duplicate predecessor history key is refused',
                lambda: record.main(archive, manifest, history))
        check('Duplicate predecessor refusal preserves every byte',
              history.read_bytes() == duplicate_predecessor_bytes)
        duplicate_current = list(result.items()) + [(release.VERSION, result[release.VERSION])]
        history.write_bytes(object_bytes(duplicate_current))
        duplicate_current_bytes = history.read_bytes()
        refuses('Duplicate private beta.1 history key is refused',
                lambda: record.main(archive, manifest, history))
        check('Duplicate private beta.1 refusal preserves every byte',
              history.read_bytes() == duplicate_current_bytes)
        target = Path(name) / 'history-target.json'
        target.write_bytes(object_bytes(predecessor))
        target_bytes = target.read_bytes()
        symlink = Path(name) / 'history-link.json'
        symlink.symlink_to(target)
        refuses('Symbolic-link updater history is refused',
                lambda: record.main(archive, manifest, symlink))
        check('Symbolic-link refusal preserves its target and link identity',
              symlink.is_symlink() and target.read_bytes() == target_bytes)
        directory = Path(name) / 'history-directory'
        directory.mkdir()
        refuses('Non-ordinary updater history is refused',
                lambda: record.main(archive, manifest, directory))
        check('Non-ordinary history refusal preserves the directory',
              directory.is_dir() and list(directory.iterdir()) == [])
        history.write_bytes(object_bytes(predecessor))
        append_bytes = history.read_bytes()
        refuses('Missing entry without explicit review candidate is refused',
                lambda: record.main(archive, manifest, history))
        check('Missing-candidate refusal preserves updater history exactly',
              history.read_bytes() == append_bytes)
        outside_candidate = Path(name).parent / 'outside-history-candidate.json'
        refuses('Review candidate outside updater-history directory is refused',
                lambda: record.main(archive, manifest, history, outside_candidate))
        check('Outside-candidate refusal preserves updater history exactly',
              history.read_bytes() == append_bytes and not outside_candidate.exists())
        fixed_token = 'a' * 32
        with patch.object(record.secrets, 'token_hex', return_value=fixed_token):
            occupied_candidate = record.suggested_candidate_path(history)
            occupied_bytes = b'occupied review-candidate sentinel'
            occupied_candidate.write_bytes(occupied_bytes)
            refuses('Exclusive high-entropy review-candidate path refuses a collision',
                    lambda: record.main(archive, manifest, history, occupied_candidate))
        check('Candidate collision preserves history and occupied path bytes',
              history.read_bytes() == append_bytes
              and occupied_candidate.read_bytes() == occupied_bytes
              and fixed_token in occupied_candidate.name)
        occupied_candidate.unlink()
        revalidate = record.revalidate_bound_file
        candidate_substitution = b'{"substituted":true}\n'
        substituted = False
        candidate_revalidations = 0
        def substitute_candidate(path, identity, data, label):
            nonlocal substituted, candidate_revalidations
            if label == 'History review candidate':
                candidate_revalidations += 1
            if label == 'History review candidate' and candidate_revalidations == 3:
                substituted = True
                path.write_bytes(candidate_substitution)
            return revalidate(path, identity, data, label)
        substituted_candidate = Path(name) / 'substituted-candidate.json'
        candidate_output = io.StringIO()
        with redirect_stdout(candidate_output), patch.object(
                record, 'revalidate_bound_file', substitute_candidate):
            refuses('Final-window review-candidate substitution is refused before success',
                    lambda: record.main(
                        archive, manifest, history, substituted_candidate))
        check('Final-window candidate substitution cannot change updater history',
              substituted and candidate_revalidations == 3
              and history.read_bytes() == append_bytes
              and substituted_candidate.read_bytes() == candidate_substitution
              and candidate_output.getvalue() == '')

        final_history_mutation = b'{"concurrent-history":true}\n'
        history_revalidations = 0
        def mutate_history_at_final_window(path, identity, data, label):
            nonlocal history_revalidations
            if label == 'Updater history':
                history_revalidations += 1
                if history_revalidations == 3:
                    path.write_bytes(final_history_mutation)
            return revalidate(path, identity, data, label)
        final_history_candidate = Path(name) / 'final-history-race-candidate.json'
        final_history_output = io.StringIO()
        with redirect_stdout(final_history_output), patch.object(
                record, 'revalidate_bound_file', mutate_history_at_final_window):
            refuses('Final-window updater-history mutation is refused',
                    lambda: record.main(
                        archive, manifest, history, final_history_candidate))
        check('Final-window history bytes are never overwritten or reported as success',
              history_revalidations == 3
              and history.read_bytes() == final_history_mutation
              and final_history_output.getvalue() == '')
        history.write_bytes(append_bytes)

        replace_called = False
        def forbidden_replace(source, destination):
            nonlocal replace_called
            replace_called = True
            history.write_bytes(b'{"replace-destination-mutation":true}\n')
            Path(source).write_bytes(b'{"replace-source-mutation":true}\n')
            raise AssertionError('Updater history replacement is forbidden')
        no_replace_candidate = Path(name) / 'no-replace-candidate.json'
        no_replace_output = io.StringIO()
        with redirect_stdout(no_replace_output), patch.object(
                record.os, 'replace', forbidden_replace):
            record.main(archive, manifest, history, no_replace_candidate)
        no_replace_report = json.loads(no_replace_output.getvalue())
        check('Append preparation never enters the unsafe os.replace final window',
              not replace_called and history.read_bytes() == append_bytes
              and no_replace_candidate.read_bytes() == retained
              and no_replace_report['recorded'] is False
              and no_replace_report['candidate_prepared'] is True)
        tampered = Path(name) / 'tampered.zip'
        tampered.write_bytes(archive.read_bytes() + b'tamper')
        refuses('Changed private beta.1 archive is refused',
                lambda: record.main(
                    tampered, manifest, history, Path(name) / 'tampered-archive-candidate.json'))
        changed_manifest = bytearray(manifest.read_bytes());changed_manifest[-2] ^= 1
        tampered_manifest = Path(name) / 'tampered.manifest.json'
        tampered_manifest.write_bytes(changed_manifest)
        refuses('Changed private beta.1 manifest is refused',
                lambda: record.main(
                    archive, tampered_manifest, history,
                    Path(name) / 'tampered-manifest-candidate.json'))
    emit(report, 'Exact authenticated private beta.1 release metadata, archive, manifest, '
         'members and retained updater-history validation; no release mutation or publication.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--archive', type=Path)
    parser.add_argument('--manifest', type=Path)
    parser.add_argument('--report', type=Path)
    args = parser.parse_args()
    main(args.archive, args.manifest, args.report)
