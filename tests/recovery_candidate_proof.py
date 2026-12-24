"""Admit the reviewed recovery tree without changing the retained beta.2 proof."""
from pathlib import Path
import json
import os
import re
import subprocess
import sys
import tempfile

import combined_source_composition as proof

BASE = '58428d337373e43532d51b2055b7c5c8639883ae'
BASE_TREE = 'a4f2713e7f2af589f981f4ab5aa544e6e6a9b5d9'
CANDIDATE = 'acaab10059ecd0388e734a3d7e2204aaadc8e38a'
CANDIDATE_TREE = '9b81997858c0f249f3f30512c78cc7779d046598'
SEAL = 'tests/recovery_candidate_proof.json'
ORIGINAL_SEAL = '4a7822cdb5730eb8a50b0c5558477df8d58e77c1'
REPORT_SEAL = 'tests/recovery_report_proof.json'
REPORT_HEAD = '74f61904799681bf63742359bdb98ba1c51682de'
LAYOUT = 'e7179b3b7f0ea35a0cb4792cebc953e8b2dbee84'
LAYOUT_TREE = '70dc3a6a9ad360e37bbd69c2ad17c00816653cce'
LAYOUT_SEAL = 'tests/recovery_layout_proof.json'
LAYOUT_HEAD = '00da6e17d56fe4d6798dd15a2843dbb8b2ad0882'
MAIN = '179b52be4fafa617d3717a1a4571e26c138cda6d'
PR_SEAL = 'tests/recovery_pr_proof.json'
PR_HEAD = 'b498135f4173958f59fa4a4892a9367cedb107cf'
INTEGRATION_SEAL = 'tests/recovery_integration_proof.json'
INTEGRATION_HEAD = '0e25f01c4694e2fd9dd656d56c669f90a9c7489b'
REVISION_SEAL = 'tests/recovery_revision_proof.json'
REVISION_CONTRACT = 'tests/revisions/workflow_contract.py'
ACCOUNT = '.github/workflows/account-notifications-acceptance.yml'
BRANCH = 'qualification/dashboard-readiness-20261224'
ACCESS_HEAD = 'cbfa5cdebf315f1aa749a3bc060d7b52e2ed76c1'
READINESS = 'e668d8bb2b17404dedbccbaacafd0295852231d9'
READINESS_TREE = '585906b80375e9be2719c38de69bd699076877a6'
INSTALL_FIX_SEAL = 'tests/recovery_install_fixture.json'
READINESS_SEAL = 'tests/recovery_readiness_proof.json'
NATIVE_DASHBOARD = 'tests/admin_dashboard_native.php'
REVISION_HEAD = '1fd1bac7f2a7e71f7430ea4f7bf543354fd4ef01'
ACCESS = 'feb75d638d7d666c3432bd3052ea2e182deb7940'
ACCESS_TREE = '57608a6967e5264cc049d6ff7dd0e9322ddb0daf'
ACCESS_TESTS = '5fa53900f3f513ce116bf0a0088f36cd1ae3a368'
ACCESS_TESTS_TREE = 'aa35a9b6302fbdf3f6dd8e37d25834571d7196ec'
ACCESS_SEAL = 'tests/recovery_access_proof.json'
CSS = 'site/assets/css/admin.css'
INVENTORY = 'site/install/inventory.generated.php'
FOCUSED = '.github/workflows/recovery-staging-dashboard.yml'
CASES = 'tests/admin_dashboard_cases.py'
REPOSITORY = 'afterburn25/Cajun_Web'
LAYOUT_FILES = {
    '.github/workflows/recovery-staging-dashboard.yml',
    'site/assets/css/admin.css',
    'site/install/inventory.generated.php',
    'tests/admin_dashboard_cases.py',
}
REGISTRY = 'tools/acceptance-reports.json'
EMAIL_REPORT = 'admin-email-configuration-native.json'
COMPOSITION = 'tests/combined_source_composition_test.py'
HELPERS = 'tests/acceptance_artifacts_test.py'
PROOF_CHANGES = {
    'M\t' + COMPOSITION,
    'M\t' + HELPERS,
    'A\ttests/recovery_candidate_proof.py',
}
APPLICATION = '.github/workflows/application-tests.yml'
NATIVE_EMAIL = b'          "$PHP_BINARY" tests/admin_email_configuration_native.php\n'
NATIVE_ANCHOR = b'          "$PHP_BINARY" tests/mail_templates_native.php\n'


def require(test, error):
    if not test:
        raise AssertionError(error)


def git(root, *args):
    return proof.git(root, *args)


def sha(root, expression):
    return git(root, 'rev-parse', '--verify', expression).decode().strip()


def parents(root, ref):
    return git(root, 'show', '-s', '--format=%P', ref).decode().split()


def changes(root, before, after):
    return set(git(root, 'diff', '--name-status', '--no-renames', before, after)
               .decode().splitlines())


def strict_json(data):
    return proof.strict_json_loads(data)


def validate_layout(root, head):
    """Bind the installed layout correction and its sole inventory change."""
    require(parents(root, LAYOUT) == [REPORT_HEAD]
            and sha(root, LAYOUT + '^{tree}') == LAYOUT_TREE
            and changes(root, REPORT_HEAD, LAYOUT) == {'M\t' + path for path in LAYOUT_FILES},
            'Unexpected dashboard source or ancestry')
    seal = strict_json(proof.actual_ordinary(root, LAYOUT_SEAL))
    require(isinstance(seal, dict) and set(seal) == {'implementation', 'tree'}
            and all(isinstance(value, str) and len(value) == 40
                    and all(c in '0123456789abcdef' for c in value) for value in seal.values()),
            'Invalid dashboard proof seal')
    implementation = seal['implementation']
    require(parents(root, head) == [implementation] and parents(root, implementation) == [LAYOUT]
            and sha(root, implementation + '^{tree}') == seal['tree']
            and changes(root, LAYOUT, implementation) == {'M\ttests/recovery_candidate_proof.py'}
            and changes(root, implementation, head) == {'A\t' + LAYOUT_SEAL},
            'Dashboard proof must be a sealed proof-only successor')
    inventory = 'site/install/inventory.generated.php'
    css = 'site/assets/css/admin.css'
    old = git(root, 'cat-file', 'blob', REPORT_HEAD + ':' + inventory)
    before = proof.digest(git(root, 'cat-file', 'blob', REPORT_HEAD + ':' + css)).encode()
    after = proof.digest(git(root, 'cat-file', 'blob', LAYOUT + ':' + css)).encode()
    require(before != after and old.count(before) == 1
            and git(root, 'cat-file', 'blob', LAYOUT + ':' + inventory) == old.replace(before, after, 1),
            'Only the exact admin stylesheet hash may change in the installer')
    require(parents(root, ACCESS) == [REVISION_HEAD]
            and sha(root, ACCESS + '^{tree}') == ACCESS_TREE
            and changes(root, REVISION_HEAD, ACCESS) == {'M\t' + path for path in (CSS, INVENTORY, REVISION_CONTRACT)}
            and parents(root, ACCESS_TESTS) == [ACCESS]
            and sha(root, ACCESS_TESTS + '^{tree}') == ACCESS_TESTS_TREE
            and changes(root, ACCESS, ACCESS_TESTS) == {'M\t' + FOCUSED, 'M\t' + CASES},
            'Unexpected accessibility source or test changes')
    require(parents(root, READINESS) == [ACCESS_HEAD]
            and sha(root, READINESS + '^{tree}') == READINESS_TREE
            and changes(root, ACCESS_HEAD, READINESS) == {'M\t' + FOCUSED, 'M\t' + NATIVE_DASHBOARD},
            'Unexpected dashboard readiness changes')
    for path in LAYOUT_FILES | {REVISION_CONTRACT, NATIVE_DASHBOARD}:
        require(proof.actual_ordinary(root, path) == git(root, 'cat-file', 'blob', strict_json(proof.actual_ordinary(root, INSTALL_FIX_SEAL))['implementation'] + ':' + path),
                'Dashboard source differs from the reviewed readiness candidate: ' + path)
    previous = git(root, 'cat-file', 'blob', ACCESS_HEAD + ':' + FOCUSED)
    branch = b'qualification/dashboard-access-20261224]'
    require(previous.count(branch) == 1 and proof.actual_ordinary(root, FOCUSED)
            == previous.replace(branch, branch[:-1] + b', ' + BRANCH.encode() + b']', 1),
            'The focused workflow may only add the exact readiness branch')
    new_digest = proof.digest(proof.actual_ordinary(root, CSS)).encode()
    for path in (INVENTORY, REVISION_CONTRACT):
        original = git(root, 'cat-file', 'blob', REVISION_HEAD + ':' + path)
        require(original.count(after) == 1 and new_digest != after
                and proof.actual_ordinary(root, path) == original.replace(after, new_digest, 1),
                'Only the exact accessibility stylesheet hash may change: ' + path)


def checkout_source(root, head):
    """Bind the workflow's checkout to the exact reviewed candidate."""
    history = parents(root, head)
    event = os.environ.get('GITHUB_EVENT_NAME')
    ref = os.environ.get('GITHUB_REF', '')
    if event == 'pull_request':
        require(os.environ.get('GITHUB_REPOSITORY') == REPOSITORY
                and os.environ.get('GITHUB_BASE_REF') == 'main'
                and os.environ.get('GITHUB_HEAD_REF') == BRANCH
                and re.fullmatch(r'refs/pull/[1-9][0-9]*/merge', ref),
                'Unexpected recovery pull-request identity')
        workflow = os.environ.get('GITHUB_WORKFLOW_REF')
        if len(history) == 1:
            require(workflow == f'{REPOSITORY}/{ACCOUNT}@{ref}'
                    and os.environ.get('CWP_SOURCE_SHA') == head,
                    'Only account acceptance may check out the PR head directly')
            return head
        require(len(history) == 2 and os.environ.get('CWP_SOURCE_SHA') == history[1]
                and workflow == f'{REPOSITORY}/{APPLICATION}@{ref}'
                and os.environ.get('GITHUB_SHA') == head,
                'Unexpected Application pull-request checkout')
    elif len(history) == 1:
        require(ref != 'refs/heads/main', 'Main requires the exact two-parent integration')
        return head
    else:
        require(event in {'push', 'workflow_dispatch'}
                and os.environ.get('GITHUB_WORKFLOW_REF') in {
                    f'{REPOSITORY}/{path}@{ref}' for path in (ACCOUNT, APPLICATION)}
                and ref == 'refs/heads/main'
                and os.environ.get('GITHUB_REPOSITORY') == REPOSITORY
                and os.environ.get('GITHUB_SHA') == head
                and os.environ.get('CWP_SOURCE_SHA') == head,
                'Unexpected recovery main checkout')
    require(len(history) == 2 and history[0] == MAIN, 'Unexpected recovery parent order')
    source = history[1]
    git(root, 'merge-base', '--is-ancestor', MAIN, source)
    require(sha(root, head + '^{tree}') == sha(root, source + '^{tree}'),
            'Recovery checkout differs from the exact candidate tree')
    return source


def validate_proof_step(root, source, base, path, extra_changes):
    seal = strict_json(proof.actual_ordinary(root, path))
    require(isinstance(seal, dict) and set(seal) == {'implementation', 'tree'}
            and all(isinstance(value, str) and len(value) == 40
                    and all(c in '0123456789abcdef' for c in value) for value in seal.values()),
            'Invalid pull-request proof seal')
    implementation = seal['implementation']
    require(parents(root, source) == [implementation]
            and parents(root, implementation) == [base]
            and sha(root, implementation + '^{tree}') == seal['tree']
            and changes(root, base, implementation) == {'M\ttests/recovery_candidate_proof.py'} | extra_changes
            and changes(root, implementation, source) == {'A\t' + path},
            'Unexpected changes after the sealed dashboard layout')


def validate_envelope(root):
    """Authenticate the exact application tree, proof-only successor and live checkout."""
    proof.ensure_history(root)
    proof.pin_head(root)
    head = sha(root, 'HEAD')
    require(not git(root, 'for-each-ref', '--format=%(refname)', 'refs/replace'),
            'Recovery proof refuses replacement objects')
    require(sha(root, BASE + '^{tree}') == BASE_TREE
            and sha(root, CANDIDATE + '^{tree}') == CANDIDATE_TREE,
            'Recovery anchors differ from their pinned trees')
    lineage = git(root, 'rev-list', '--ancestry-path', '--reverse', BASE + '..' + CANDIDATE)
    predecessor = BASE
    for revision in lineage.decode().splitlines():
        require(parents(root, revision) == [predecessor],
                'Recovery candidate must be a linear successor of the frozen beta.2 proof')
        predecessor = revision
    require(predecessor == CANDIDATE, 'Recovery candidate does not retain the pinned beta.2 proof')

    seal = strict_json(proof.actual_ordinary(root, SEAL))
    require(isinstance(seal, dict) and set(seal) == {'implementation', 'tree'}
            and all(isinstance(v, str) and len(v) == 40
                    and all(c in '0123456789abcdef' for c in v) for v in seal.values()),
            'Recovery proof seal has an invalid schema')
    impl = seal['implementation']
    require(parents(root, ORIGINAL_SEAL) == [impl] and parents(root, impl) == [CANDIDATE]
            and sha(root, impl + '^{tree}') == seal['tree'],
            'Recovery proof requires its exact sealed, consecutive proof-only commits')
    require(changes(root, CANDIDATE, impl) == PROOF_CHANGES
            and changes(root, impl, ORIGINAL_SEAL) == {'A\t' + SEAL},
            'Recovery proof commits contain unrelated source changes')
    report_seal = strict_json(proof.actual_ordinary(root, REPORT_SEAL))
    require(isinstance(report_seal, dict) and set(report_seal) == {'implementation', 'tree'}
            and all(isinstance(v, str) and len(v) == 40
                    and all(c in '0123456789abcdef' for c in v) for v in report_seal.values()),
            'Recovery report seal has an invalid schema')
    correction = report_seal['implementation']
    require(parents(root, REPORT_HEAD) == [correction] and parents(root, correction) == [ORIGINAL_SEAL]
            and sha(root, correction + '^{tree}') == report_seal['tree']
            and changes(root, ORIGINAL_SEAL, correction) == {
                'M\t' + REGISTRY, 'M\ttests/recovery_candidate_proof.py'}
            and changes(root, correction, REPORT_HEAD) == {'A\t' + REPORT_SEAL},
            'Only the sealed native email report correction may follow the original proof')
    registry = strict_json(git(root, 'cat-file', 'blob', ORIGINAL_SEAL + ':' + REGISTRY))
    for lane in ('browser', 'final'):
        require(EMAIL_REPORT not in registry[lane], 'Duplicate native email report')
        registry[lane].insert(1, EMAIL_REPORT)
    require(strict_json(proof.actual_ordinary(root, REGISTRY)) == registry,
            'Recovery must require email evidence in both lanes and preserve every earlier report')
    source = checkout_source(root, head)
    validate_layout(root, LAYOUT_HEAD)
    validate_proof_step(root, PR_HEAD, LAYOUT_HEAD, PR_SEAL, {'A\ttests/recovery_pr_proof_test.py'})
    validate_proof_step(root, INTEGRATION_HEAD, PR_HEAD, INTEGRATION_SEAL, {'M\ttests/recovery_pr_proof_test.py'})
    validate_proof_step(root, REVISION_HEAD, INTEGRATION_HEAD, REVISION_SEAL, {'M\t' + REVISION_CONTRACT})
    validate_proof_step(root, ACCESS_HEAD, ACCESS_TESTS, ACCESS_SEAL, set())
    validate_proof_step(root, source, '9d8e47177b619f02723ef3d9cba38b98bad88e9d', INSTALL_FIX_SEAL, {'M\t' + NATIVE_DASHBOARD})
    validate_proof_step(root, '9d8e47177b619f02723ef3d9cba38b98bad88e9d', READINESS, READINESS_SEAL, set())
    previous = git(root, 'cat-file', 'blob', INTEGRATION_HEAD + ':' + REVISION_CONTRACT)
    old_css = proof.digest(git(root, 'cat-file', 'blob', BASE + ':site/assets/css/admin.css')).encode()
    new_css = proof.digest(git(root, 'cat-file', 'blob', LAYOUT + ':site/assets/css/admin.css')).encode()
    require(previous.count(old_css) == 1 and old_css != new_css
            and git(root, 'cat-file', 'blob', REVISION_HEAD + ':' + REVISION_CONTRACT)
            == previous.replace(old_css, new_css, 1),
            'Revision contract must change only the exact reviewed dashboard stylesheet digest')
    head_entries = proof.entries(root, head)
    candidate_entries = proof.entries(root, CANDIDATE)
    changed_paths = {row.split('\t')[1] for row in PROOF_CHANGES} | {SEAL, REPORT_SEAL, REGISTRY}
    changed_paths.update(LAYOUT_FILES | {LAYOUT_SEAL})
    changed_paths.add(INSTALL_FIX_SEAL)
    changed_paths.update({PR_SEAL, INTEGRATION_SEAL, 'tests/recovery_pr_proof_test.py'})
    changed_paths.update({REVISION_SEAL, REVISION_CONTRACT, ACCESS_SEAL, READINESS_SEAL, NATIVE_DASHBOARD})
    require(all(head_entries.get(path, ('', ''))[0] == '100644' for path in changed_paths)
            and {p: e for p, e in head_entries.items() if p not in changed_paths}
            == {p: e for p, e in candidate_entries.items() if p not in changed_paths},
            'Recovery implementation files or modes differ from the qualified candidate')
    require(proof.raw_current_index_entries(root) == head_entries,
            'Recovery index differs from the exact sealed checkout')
    require(proof.actual_paths(root, set(head_entries)) == set(head_entries) - proof.NARRATIVES,
            'Recovery checkout contains missing, extra or nonordinary source')
    require(proof.worktree_blob_oids(root, head_entries)
            == {p: entry[1] for p, entry in head_entries.items()},
            'Recovery working source differs from the exact sealed checkout')
    require(os.name == 'nt' or all(proof.mode(root, p) == entry[0] for p, entry in head_entries.items()),
            'Recovery checkout executable modes differ from the exact sealed checkout')
    for path in changed_paths | {row.split('\t')[1] for row in changes(root, BASE, CANDIDATE)}:
        require(proof.actual_ordinary(root, path) == git(root, 'cat-file', 'blob', head + ':' + path),
                'Recovery overlay must retain exact raw bytes: ' + path)
    previous = git(root, 'cat-file', 'blob', BASE + ':' + APPLICATION)
    candidate = proof.actual_ordinary(root, APPLICATION)
    require(previous.count(NATIVE_ANCHOR) == 1 and NATIVE_EMAIL not in previous
            and candidate == previous.replace(NATIVE_ANCHOR, NATIVE_ANCHOR + NATIVE_EMAIL, 1),
            'Recovery Application workflow may only add the exact native email test')
    proof.pin_head(root)
    return head


def run(root, suite, report=None):
    """Run each original historical suite and append exact live-candidate evidence."""
    root = Path(root).resolve()
    if not (root / SEAL).exists():
        return False
    require(suite in {COMPOSITION, HELPERS}, 'Unrecognized recovery verification suite')
    require((suite == HELPERS) == (report is not None), 'Invalid recovery result destination')
    before = validate_envelope(root)
    subprocess.run([sys.executable, '-B', 'tests/recovery_pr_proof_test.py'],
                   cwd=root, check=True)
    with tempfile.TemporaryDirectory(prefix='cwp-retained-proof-') as directory:
        anchor = Path(directory).resolve() / 'anchor'
        helper_report = anchor.parent / 'helpers.json'
        git(root, '-c', 'core.longpaths=true', '-c', 'core.autocrlf=false',
            'worktree', 'add', '--detach', str(anchor), BASE)
        try:
            require(sha(anchor, 'HEAD') == BASE and sha(anchor, 'HEAD^{tree}') == BASE_TREE,
                    'Historical proof checkout differs from the frozen beta.2 anchor')
            command = [sys.executable, '-B', suite]
            if suite == HELPERS:
                command.extend(('--report', str(helper_report)))
            execution = subprocess.run(command, cwd=anchor, stdout=subprocess.PIPE, check=True)
            raw = helper_report.read_bytes() if suite == HELPERS else execution.stdout
            result = strict_json(raw)
            checks = result.get('checks')
            require(result.get('passed') is True and isinstance(checks, list) and bool(checks)
                    and all(row.get('passed') is True and isinstance(row.get('name'), str)
                            for row in checks),
                    'An existing retained beta.2 assertion did not pass')
            require(len({row['name'] for row in checks}) == len(checks)
                    and (suite != COMPOSITION or result.get('count') == len(checks)),
                    'Retained beta.2 assertion evidence is incomplete or ambiguous')
        finally:
            require(anchor.parent == Path(directory).resolve() and anchor.name == 'anchor',
                    'Unexpected retained proof checkout path')
            git(root, '-c', 'core.longpaths=true', 'worktree', 'remove', '--force', str(anchor))
    require(validate_envelope(root) == before, 'Recovery checkout changed during the historical proof')
    checks.extend([
        {'name': 'Recovery proof retains the complete unchanged beta.2 suite and frozen proof tree', 'passed': True},
        {'name': 'Recovery live tree, ordinary modes, Git index and executable workflow match the exact sealed candidate', 'passed': True},
    ])
    if 'count' in result or suite == COMPOSITION:
        result['count'] = len(checks)
    result['recovery_source'] = {'head': before, 'implementation': CANDIDATE,
                                 'retained_beta2': BASE, 'dashboard_layout': LAYOUT}
    if report is not None:
        report.write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
        print(json.dumps({'passed': True, 'checks': len(checks), 'recovery_source': before}))
    else:
        print(json.dumps(result, indent=2))
    return True
