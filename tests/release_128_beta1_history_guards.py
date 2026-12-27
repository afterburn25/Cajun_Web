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
import subprocess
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
    result = {
        'passed': all(row['passed'] for row in checks), 'checks': checks, 'scope': scope,
        'identity': {
            'release_id': release.RELEASE_ID, 'tag': release.RELEASE_TAG,
            'source_commit': release.SOURCE,
            'archive_asset_id': release.ARCHIVE_ASSET_ID,
            'archive_name': release.ARCHIVE_NAME,
            'archive_sha256': release.ARCHIVE_SHA256,
            'manifest_asset_id': release.MANIFEST_ASSET_ID,
            'manifest_name': release.MANIFEST_NAME,
            'manifest_sha256': release.MANIFEST_SHA256,
        },
    }
    if report is not None:
        report.parent.mkdir(parents=True, exist_ok=True)
        report.write_text(
            json.dumps(result, indent=2, allow_nan=False) + '\n', encoding='utf-8')
    print(json.dumps(result, allow_nan=False))


def main(archive=None, manifest=None, report=None):
    check('Private beta.1 release source and asset identities are pinned',
          release.RELEASE_ID == 468265097
          and release.RELEASE_TAG == 'v1.28.0-beta.1-private-staging-493eeb7c6b23'
          and release.SOURCE == '493eeb7c6b23ee0310d03f14e34f39bea657e41d'
          and release.ARCHIVE_ASSET_ID == 828773688
          and release.ARCHIVE_NAME == 'CajunWebPro-1.28.0-beta.1-COMPLETE-UPLOAD.zip'
          and release.ARCHIVE_SHA256 == 'de57fd62815109aa822d4a915a79a74dc52922c1ee18ea21b8e8d14d665c923a'
          and release.MANIFEST_ASSET_ID == 828773691
          and release.MANIFEST_NAME == 'CajunWebPro-1.28.0-beta.1-COMPLETE-UPLOAD.manifest.json'
          and release.MANIFEST_SHA256 == 'd218a2803e18bcfbe8009bc668c3802f114c18554f931584aa5905b558865494'
          and release.ARCHIVE_BYTES == 18_069_548
          and release.MANIFEST_BYTES == 490_509 and release.MEMBERS == 3140)
    release.validate_release_document(release_document())
    check('Exact private draft prerelease metadata is accepted', True)
    for constant in ('NaN', 'Infinity', '-Infinity'):
        refuses('Shared strict JSON loader refuses ' + constant,
                lambda constant=constant: release.load_unique_json(
                    ('{"value":' + constant + '}').encode()))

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
        raise RuntimeError('Both exact private beta.1 archive and manifest inputs are required')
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
        for label, value in (
                ('NaN', float('nan')), ('Infinity', float('inf')),
                ('-Infinity', float('-inf'))):
            nonfinite = predecessor[:-1] + [('nonfinite', value)] + predecessor[-1:]
            history.write_bytes(object_bytes(nonfinite))
            nonfinite_bytes = history.read_bytes()
            nonfinite_candidate = Path(name) / ('nonfinite-' + label + '.candidate')
            refuses('Recorder history refuses non-finite JSON constant ' + label,
                    lambda candidate_path=nonfinite_candidate: record.main(
                        archive, manifest, history, candidate_path))
            check('Non-finite history refusal preserves bytes and creates no candidate: ' + label,
                  history.read_bytes() == nonfinite_bytes
                  and not nonfinite_candidate.exists())
        history.write_bytes(object_bytes(predecessor))
        unsafe_entry = record.expected_entry(files)
        unsafe_entry['release_id'] = float('nan')
        unsafe_candidate = Path(name) / 'unsafe-serialization.candidate'
        with patch.object(record, 'expected_entry', return_value=unsafe_entry):
            refuses('Candidate serialization refuses a non-finite value',
                    lambda: record.main(archive, manifest, history, unsafe_candidate))
        check('Non-finite serialization refusal creates no candidate or history mutation',
              history.read_bytes() == object_bytes(predecessor)
              and not unsafe_candidate.exists())
        null_collision = predecessor[:-1] + [(release.VERSION, None)] + predecessor[-1:]
        history.write_bytes(object_bytes(null_collision))
        null_collision_bytes = history.read_bytes()
        null_candidate = Path(name) / 'null-collision.candidate'
        refuses('Existing null private beta.1 key is a collision, never a missing entry',
                lambda: record.main(archive, manifest, history, null_candidate))
        check('Null collision preserves exact bytes, key order, and candidate absence',
              history.read_bytes() == null_collision_bytes
              and list(release.load_unique_json(null_collision_bytes))[-2:]
              == [release.VERSION, '1.27.0']
              and not null_candidate.exists())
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
        linked_candidate_target = Path(name) / 'linked-candidate-target.json'
        linked_candidate_target.write_bytes(b'linked candidate target sentinel\n')
        preexisting_candidate_link = Path(name) / 'preexisting-candidate-link.json'
        preexisting_candidate_link.symlink_to(linked_candidate_target)
        refuses('Preexisting symbolic-link candidate entry is refused before open',
                lambda: record.main(
                    archive, manifest, history, preexisting_candidate_link))
        check('Symbolic-link candidate refusal preserves link, target, and history',
              preexisting_candidate_link.is_symlink()
              and linked_candidate_target.read_bytes()
              == b'linked candidate target sentinel\n'
              and history.read_bytes() == append_bytes)

        actual_parent = Path(name) / 'actual-history-parent'
        actual_parent.mkdir()
        parent_history = actual_parent / 'legacy-release-files.json'
        parent_history.write_bytes(append_bytes)
        parent_alias = Path(name) / 'history-parent-alias'
        try:
            parent_alias.symlink_to(actual_parent, target_is_directory=True)
        except OSError:
            pass
        else:
            aliased_history = parent_alias / parent_history.name
            aliased_candidate = parent_alias / 'parent-alias.candidate'
            refuses('Candidate parent symbolic link or reparse point is refused',
                    lambda: record.main(
                        archive, manifest, aliased_history, aliased_candidate))
            check('Parent reparse refusal preserves history and creates no candidate',
                  parent_history.read_bytes() == append_bytes
                  and parent_alias.is_symlink() and not aliased_candidate.exists())
        for ambiguous_name in ('existing-sibling.json:review', 'CON', 'trailing.', 'trailing '):
            ambiguous_candidate = Path(name) / ambiguous_name
            refuses('Ambiguous Windows review-candidate name is refused: ' + ambiguous_name,
                    lambda candidate_path=ambiguous_candidate: record.main(
                        archive, manifest, history, candidate_path))
            check('Ambiguous candidate refusal preserves authoritative history: '
                  + ambiguous_name, history.read_bytes() == append_bytes)
        if os.name == 'nt':
            existing_sibling = Path(name) / 'existing-sibling.json'
            existing_sibling.write_bytes(b'existing sibling sentinel\n')
            existing_identity = record.history_identity(existing_sibling)
            existing_details = existing_sibling.stat(follow_symlinks=False)
            ads_candidate = Path(str(existing_sibling) + ':review')
            cli = subprocess.run([
                sys.executable, str(TOOLS / 'record_release_128_beta1_history.py'),
                str(archive), str(manifest), '--history', str(history),
                '--candidate', str(ads_candidate),
            ], capture_output=True, text=True, check=False)
            check('Windows full CLI refuses an existing-sibling NTFS ADS candidate',
                  cli.returncode != 0 and 'candidate_prepared' not in cli.stdout)
            check('Windows ADS refusal creates no stream or sibling metadata mutation',
                  history.read_bytes() == append_bytes
                  and existing_sibling.read_bytes() == b'existing sibling sentinel\n'
                  and record.history_identity(existing_sibling) == existing_identity
                  and existing_sibling.stat(follow_symlinks=False).st_ctime_ns
                  == existing_details.st_ctime_ns
                  and not ads_candidate.exists())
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
        original_candidate_identity = None
        substituted_identity = None
        candidate_revalidations = 0
        def substitute_candidate(path, identity, data, label):
            nonlocal substituted, original_candidate_identity, substituted_identity
            nonlocal candidate_revalidations
            if label == 'History review candidate':
                candidate_revalidations += 1
                original_candidate_identity = identity
            if label == 'History review candidate' and candidate_revalidations == 3:
                substituted = True
                path.unlink()
                path.write_bytes(candidate_substitution)
                substituted_identity = record.history_identity(path)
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
              and substituted_identity != original_candidate_identity
              and history.read_bytes() == append_bytes
              and substituted_candidate.read_bytes() == candidate_substitution
              and candidate_output.getvalue() == '')

        final_history_mutation = b'{"concurrent-history":true}\n'
        history_revalidations = 0
        original_history_identity = record.history_identity(history)
        replaced_history_identity = None
        def mutate_history_at_final_window(path, identity, data, label):
            nonlocal history_revalidations, replaced_history_identity
            if label == 'Updater history':
                history_revalidations += 1
                if history_revalidations == 3:
                    path.unlink()
                    path.write_bytes(final_history_mutation)
                    replaced_history_identity = record.history_identity(path)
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
              and replaced_history_identity != original_history_identity
              and history.read_bytes() == final_history_mutation
              and final_history_output.getvalue() == '')
        history.write_bytes(append_bytes)

        link_methods = []
        link_probe_target = Path(name) / 'link-probe-target'
        link_probe_target.write_bytes(b'probe')
        hardlink_probe = Path(name) / 'link-probe-hardlink'
        try:
            os.link(link_probe_target, hardlink_probe)
        except OSError:
            pass
        else:
            link_methods.append(('hardlink', os.link))
            hardlink_probe.unlink()
        symlink_probe = Path(name) / 'link-probe-symlink'
        try:
            symlink_probe.symlink_to(link_probe_target)
        except OSError:
            pass
        else:
            link_methods.append(('symlink', lambda source, destination: Path(
                destination).symlink_to(source)))
            symlink_probe.unlink()
        link_probe_target.unlink()
        check('Filesystem supports a link-based namespace-substitution regression',
              bool(link_methods))

        for link_label, create_link in link_methods:
            history.write_bytes(append_bytes)
            linked_candidate_target = Path(name) / ('candidate-' + link_label + '-target')
            linked_candidate_target.write_bytes(candidate_substitution)
            linked_candidate = Path(name) / ('candidate-' + link_label + '-substitution.json')
            linked_candidate_revalidations = 0
            def substitute_candidate_with_link(path, identity, data, label,
                                               create=create_link):
                nonlocal linked_candidate_revalidations
                if label == 'History review candidate':
                    linked_candidate_revalidations += 1
                    if linked_candidate_revalidations == 3:
                        path.unlink()
                        create(linked_candidate_target, path)
                return revalidate(path, identity, data, label)
            linked_candidate_output = io.StringIO()
            with redirect_stdout(linked_candidate_output), patch.object(
                    record, 'revalidate_bound_file', substitute_candidate_with_link):
                refuses('Final-window candidate ' + link_label + ' substitution is refused',
                        lambda candidate_path=linked_candidate: record.main(
                            archive, manifest, history, candidate_path))
            check('Candidate ' + link_label + ' substitution has exact failure state',
                  linked_candidate_revalidations == 3
                  and history.read_bytes() == append_bytes
                  and linked_candidate.read_bytes() == candidate_substitution
                  and os.path.samefile(linked_candidate, linked_candidate_target)
                  and linked_candidate_output.getvalue() == '')

            history.write_bytes(append_bytes)
            linked_history_target = Path(name) / ('history-' + link_label + '-target')
            linked_history_target.write_bytes(final_history_mutation)
            linked_history_candidate = Path(name) / (
                'history-' + link_label + '-substitution.candidate')
            linked_history_revalidations = 0
            def substitute_history_with_link(path, identity, data, label,
                                             create=create_link):
                nonlocal linked_history_revalidations
                if label == 'Updater history':
                    linked_history_revalidations += 1
                    if linked_history_revalidations == 3:
                        path.unlink()
                        create(linked_history_target, path)
                return revalidate(path, identity, data, label)
            linked_history_output = io.StringIO()
            with redirect_stdout(linked_history_output), patch.object(
                    record, 'revalidate_bound_file', substitute_history_with_link):
                refuses('Final-window updater-history ' + link_label
                        + ' substitution is refused',
                        lambda candidate_path=linked_history_candidate: record.main(
                            archive, manifest, history, candidate_path))
            check('Updater-history ' + link_label + ' substitution has exact failure state',
                  linked_history_revalidations == 3
                  and history.read_bytes() == final_history_mutation
                  and os.path.samefile(history, linked_history_target)
                  and linked_history_candidate.is_file()
                  and linked_history_output.getvalue() == '')
            history.unlink()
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
    emit(report, 'Pinned private beta.1 release identity, exact reproduced archive, manifest, '
         'members and retained updater-history validation; no release mutation or publication.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--archive', type=Path)
    parser.add_argument('--manifest', type=Path)
    parser.add_argument('--report', type=Path)
    args = parser.parse_args()
    main(args.archive, args.manifest, args.report)
