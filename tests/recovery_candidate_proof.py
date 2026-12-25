"""Admit the reviewed recovery tree without changing the retained beta.2 proof."""
from pathlib import Path
from contextlib import contextmanager
import hashlib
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
BRANCH = 'qualification/license-review-navigation-20261225'
NAVIGATION_PARENT = '18467269bd20de99b109292d485737ce99caf3c7'
NAVIGATION_SEAL = 'tests/recovery_license_navigation.json'
NAVIGATION_CASE = 'tests/software_commerce_cases.py'
NAVIGATION_DIGEST = '4e08cbc2fb2b9c7df4eabdcf6144540b366e6c42dc8f76376169f6f8dd58136f'
RELEASE_PARENT = '89959e32bc78472f207cb67b44e3ca154d30a3a0'
RELEASE_SEAL = 'tests/recovery_release_proof.json'
OPS_BASE = '243b37d977b616ef00d64581c8d1bbe91f719911'
OPS_SEAL = 'tests/recovery_operations.json'
OPS_SOURCES = {
    'site/admin/views/appointment.php': 'e19483b09e53b3a5277d4bfff2e49f07408cfefc',
    'site/admin/views/appointment_settings.php': 'e19483b09e53b3a5277d4bfff2e49f07408cfefc',
    'site/admin/views/appointments.php': 'e19483b09e53b3a5277d4bfff2e49f07408cfefc',
    'site/admin/views/leads.php': 'f90b0a797f09d7905531cbbaa065aa132aa03e99',
    'site/admin/views/mail_templates.php': '21667211b6d9d3c576300ee5dbd680d2577279d0',
    'site/admin/views/security.php': 'd44c7d02520914bc9a453815ee5031b9deb07523',
    'site/admin/views/tickets.php': '21667211b6d9d3c576300ee5dbd680d2577279d0',
    'site/includes/layout/activity.php': 'd44c7d02520914bc9a453815ee5031b9deb07523',
    'tests/admin_activity_cases.py': 'd44c7d02520914bc9a453815ee5031b9deb07523',
    'tests/admin_activity_history_list_contract.php': 'd44c7d02520914bc9a453815ee5031b9deb07523',
    'tests/admin_appointment_settings_view_contract.php': 'e19483b09e53b3a5277d4bfff2e49f07408cfefc',
    'tests/admin_consultation_detail_view_contract.php': 'e19483b09e53b3a5277d4bfff2e49f07408cfefc',
    'tests/admin_consultations_list_view_contract.php': 'e19483b09e53b3a5277d4bfff2e49f07408cfefc',
    'tests/admin_email_template_list_contract.php': '21667211b6d9d3c576300ee5dbd680d2577279d0',
    'tests/admin_leads_list_view_contract.php': 'f90b0a797f09d7905531cbbaa065aa132aa03e99',
    'tests/admin_security_cases.py': 'd44c7d02520914bc9a453815ee5031b9deb07523',
    'tests/admin_security_view_contract.php': 'd44c7d02520914bc9a453815ee5031b9deb07523',
    'tests/admin_support_tickets_list_view_contract.php': '21667211b6d9d3c576300ee5dbd680d2577279d0',
}
OPS_VIEWS = {path for path in OPS_SOURCES if path.startswith('site/')}
OPS_ADDED = set(OPS_SOURCES) - OPS_VIEWS
OPS_CHECKS = 'fb1270fe7ab6343af5878a50a581d055fddf1974'
OPS_FIX_SEAL = 'tests/recovery_operations_fixture.json'
OPS_BROWSER = 'tests/admin_dashboard_installed.py'
OPS_BROWSER_HASH = '2752735e76fde2cdd35b84eb927d71eeb7f35e846836b53b366eb6d2e3bd29a6'
WIZARD_BASE = 'f37c7dab0e05fbb81f5c39b364d63c2c955db02f'
WIZARD_SEAL = 'tests/recovery_operations_wizard.json'
WIZARD_DIGEST = 'd50ced87abcb7185d720f0f227e3a5d798f937bb94f08c3fd92a54f9360eade6'
HISTORY_BASE = 'c7ee53d1dc6045fb31c090808d95aed462b635d6'
HISTORY_FETCH_SEAL = 'tests/recovery_operations_history.json'
FIELD_BASE = 'f8034f06a1f859dfeac1cfe3196aff5ddcc812da'
FIELD_SEAL = 'tests/recovery_operations_labels.json'
FIELD_FILES = {
    'site/assets/css/admin.css': 'bd83158cf0e6ce062402a5f51f3ac90cd49d8f8f9b4513759815be9428f8251d',
    'site/install/inventory.generated.php': '68fe8b26133e9e4b4732fc324f60a3b11b13bd1cb0c550111277d611a0401bbb',
    'tests/revisions/workflow_contract.py': 'cc5b80e364c128b91e4b858ffceb1cacd99adf107503d94fa08bfab0acc145c2',
    'tests/admin_dashboard_installed.py': 'b156ddbac4afb3e9c2ecdb042308de30c9f2d44cd79a494be22830cd8862b680',
    'site/admin/views/tickets.php': '94363d0fc060da5f2a29d50daac43a8e2b2bf699e9feb1df86f33ed177d7be1a',
    'site/admin/views/appointments.php': '66369ea4313b014a77a111e1038d3b8f47b75db92dcffda1cef125550237f395',
    'site/admin/views/leads.php': '3e1366828852ae175ff970ce7dd060fd28a59f30fa011bf4a2d0a957c400930c',
}
FILTER_BASE = '3d3f5d556089f24f0aa4c70f83813f9d386c1da4'
FILTER_SEAL = 'tests/recovery_operations_filter.json'
FILTER_HASH = 'ec74a1eb80c6f3752c93ce0d0504cb97304b3aa74b8a6da2b7c079991d30bd3c'
CAPTION_BASE = '344f7891ba50d87b0aff66a02dab72178a41e08b'
CAPTION_SEAL = 'tests/recovery_operations_caption.json'
CAPTION_FILES = {
    'site/assets/css/admin.css': 'dd1962183cc78455663dbee36d2dce0c497c3e9e39faafbc3406ed3c6665f059',
    'site/install/inventory.generated.php': '7cbf54ce2d32692fd7a1eff2ce55db118d3f8620a489aa4e72dbcee6ca39e01e',
    'tests/revisions/workflow_contract.py': 'd805f5755ffedf0bdd63b154f7b066d6cc99bb26089f2d5c841db10b13c43c8f',
    'tests/admin_dashboard_installed.py': '362578c582be0bfe1b9f40bc822adb9cb67c357de6aa5b92769b0ae77b50ad9d',
}
OPS_FILES = {
    '.github/workflows/recovery-staging-dashboard.yml': '6d5be06a7ca2f671fd6a9ead4ef495d915707877dc113c414d29734a607da46a',
    'site/admin/views/appointment.php': '4f682939b741b1953f4631992df04ce72643dadfbd3f0f1ee0498488528cbf3d',
    'site/admin/views/appointment_settings.php': 'af9ba71de5f10b8a39d0b99b5c5e0c443cc7630c2f3226f5de6e53590dd951ea',
    'site/admin/views/appointments.php': 'ea6f0f471f4defc3de946d5d5835a0081a0de64be26b2e0e9e22757517dd469f',
    'site/admin/views/leads.php': '67e5b95436b82b1ca9ba4dfefce4123adf7a03fb126f0a9096706ceabe93ab50',
    'site/admin/views/mail_templates.php': '5a6a19142cacf4e53f3ee63eac2bbaae5e43ed72f99e6b582bdfaf48220be123',
    'site/admin/views/security.php': '836ac93abef8dc631c113992d2dc2454b523bd4370eaf11b8ccf22327373addb',
    'site/admin/views/tickets.php': 'bdb0a9e045aeb9cf6006f61ae668e0ffa7e736500a912456d8256f6fd56c8089',
    'site/assets/css/admin.css': '2b697de86f602084dca6c45fa6f87febb0992c42aab62731606f03580e2508de',
    'site/includes/layout/activity.php': '02b27078fb7727886197aea095a721aeae66e928d954652a0a8cc49c655f9eec',
    'site/install/inventory.generated.php': 'd506d27d07efe33950b2a0548287b5a07f54458e87dad6398ece89e78f649625',
    'tests/admin_activity_cases.py': '717e5fb15959b94290f1dad00348f5441f0fa4006421628fed8d326f82c4a812',
    'tests/admin_activity_history_list_contract.php': '0c29608197ecb84575dad9b35af9511a2c7bfdbeab3607f6f6817e963f7492e1',
    'tests/admin_appointment_settings_view_contract.php': 'e0647b5bca393abcaa5f39e564b8319df7fbc4c37e62c0adfc7f418e9ef3aef7',
    'tests/admin_consultation_detail_view_contract.php': '772ac8449717632520dfdc4b4606f037acd4d1cb738ad1aa14921ae45207446c',
    'tests/admin_consultations_list_view_contract.php': '1296a892b5ea496e9cc54e2cb92e35207a1aa2a08d7cdf42402408a23567ffb8',
    'tests/admin_dashboard_installed.py': 'b093b1cb51b57e91b7e42ca59a08d7f4cab25db68b2a591ecf1b1eba36a53533',
    'tests/admin_dashboard_installed_seed.php': 'b6295f68efc98e19bf9dd31cb33eac897bb57725bf5ac67125dcce89f973cc26',
    'tests/admin_email_template_list_contract.php': '30fcd5d2e60c70edfc9b881362438dc2d9bd7f12e95c042305e1ad7d3a5ae5e1',
    'tests/admin_leads_list_view_contract.php': '5a305d61196be50d68ec4132578392f6a05cab6261a07d6494dd3365fa7205e5',
    'tests/admin_security_cases.py': '4612d4b59e88816af5f3df4d8bae25b56533779638715b5bf0717a96cab6ded7',
    'tests/admin_security_view_contract.php': '6358559fa5dd1b0c416b22b31ba8c913023e2787479d9eff17c3ad3a58b9dfb9',
    'tests/admin_support_tickets_list_view_contract.php': 'fa4235dc582263a09e0a6094fbaf27dc41a25547f7ec23c97b425bc50ff71773',
    'tests/revisions/workflow_contract.py': '0c57635f79d7c9bc86ec2ce94082c292743bc19a9934111cae051ecb88bbdfff',
}
RELEASE_FILES = {
    # 6d0bba1b9d83bedffed8073e6b04273e64833694
    'site/assets/css/admin.css': 'af4bbbe2bb55673a473d733cb49957635a748467ab5a442b4d61591e14653a27',
    'site/install/inventory.generated.php': '45229623f5ad874d98be19010892ef031d772e5514856112c295c02f3e418356',
    'tests/revisions/workflow_contract.py': '64e939b1107214ecae4a0a331c6fcb52d7cb0ad2e4e8bf65b81f053f5a5fbc9f',
    'tests/software_commerce_cases.py': '697d7fa044bf1478ff6d315ebc10131797294c76075910f141367ead3aa8e40c',
    # a775c3ca80e643ec06a685883d0c2be8103bfaa7
    'tests/admin_dashboard_native.php': '6d6af3f61507521cb0add961534e77e1d1a579edb0b187e7aa6fd5725919c7a1',
    # 2126efd2924f9048b4969d99b8d7af0c2893f7b7
    'docs/RELEASE_SCOPE_1.28.0-BETA.2.md': '96cca9527ff1b4f3a410e4c49e7ab5500302c75a3b94b56edf14a520aeb8126d',
    'docs/RELEASE_NOTES_1.28.0-BETA.2.md': '1db8ddeb5b0797d859dc196105c8611b0c757ad6f79557d32214c2770994c73f',
}
COMBINED_HEAD = '9552e53b8b8d9cfd4b0adac84ce5b25fe5d4cea9'
PATCH_FORMAT_SEAL = 'tests/recovery_patch_format.json'
HISTORY_SEAL = 'tests/recovery_access_history.json'
BILLING_HEAD = '4ff309a9051843f88d96e29babb5805303bf3e20'
ACCESS_HEAD = 'cbfa5cdebf315f1aa749a3bc060d7b52e2ed76c1'
ACCESS_TREE = '3ea4d7d95eec36310bed88b94d2181c3baeba7e2'
COMBINED = '6c38f3490ac86643883d362f62b2a368ce376ada'
COMBINED_TREE = '4039b315996fc32e25e49bf668de76fcbff630cf'
COMBINED_SEAL = 'tests/recovery_combined_proof.json'
INTEGRATION_HEAD_COMPLETE = '177f25459cd12396b047da5d4c02aa7d2d90ba1b'
BILLING = 'tests/hosting_billing_options_wiring.py'
BILLING_SEAL = 'tests/recovery_billing_proof.json'
CONSOLIDATION = '.github/workflows/consolidation-after-backups.yml'
REVISION_HEAD = '1fd1bac7f2a7e71f7430ea4f7bf543354fd4ef01'
ACCOUNT_HEAD = 'f79b1ddd3dc52e17e8968bb7e3d1e896f65a7db9'
ACCOUNT_TREE = 'de9437feb1395a915a4c7a2757f6aeffe6bb08f2'
ACCOUNT_CONTRACT = 'tests/account_notification_workflow_contract.py'
ACCOUNT_SEAL = 'tests/recovery_account_proof.json'
ACCOUNT_PROOF_HEAD = '5550e36478880c85d95d6265924a597124da1db4'
INTEGRATION_SCRIPT_SEAL = 'tests/recovery_account_integration.json'
INTEGRATION_SCRIPTS = {
    'tests/account_integration_contract.py',
    'tests/notification_integration_contract.py',
    'tests/combined_runtime_repair.py',
}
ACCOUNT_SCRIPTS = {
    'tests/account_notification_fixture_provenance.py',
    'tests/core_browser_fixture_contract.py',
    'tests/provider_browser_fixture_provenance.py',
    'tests/account_notification_contract.py',
    'tests/tickets_integration_contract.py',
}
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


def ensure_access_history(root, target=ACCESS_HEAD):
    """Fetch only the pinned sibling commit when the checkout lacks its objects."""
    require(target in {ACCESS_HEAD, *OPS_SOURCES.values()}, 'Unapproved sibling proof commit')
    present = subprocess.run(['git', '--no-replace-objects', 'cat-file', '-e', target + '^{commit}'],
                             cwd=root, capture_output=True)
    if present.returncode == 0:
        return
    require(proof.github_origin(git(root, 'remote', 'get-url', 'origin').decode().strip()),
            'Unreviewed sibling proof origin')
    before = proof.raw_history_state(root)
    result = subprocess.run(
        ['git', '--no-replace-objects', 'fetch', '--no-tags', '--no-write-fetch-head',
         '--no-recurse-submodules', '--no-auto-maintenance', proof.UPSTREAM, target],
        cwd=root, capture_output=True, env={**os.environ, 'GIT_TERMINAL_PROMPT': '0'})
    require(proof.raw_history_state(root) == before,
            'Sibling fetch changed checkout, refs, index or source')
    require(result.returncode == 0, 'Could not retrieve the exact sibling proof commit')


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
    paths = LAYOUT_FILES | {REVISION_CONTRACT}
    ensure_access_history(root)
    require(sha(root, ACCESS_HEAD + '^{tree}') == ACCESS_TREE
            and parents(root, COMBINED) == [BILLING_HEAD]
            and sha(root, COMBINED + '^{tree}') == COMBINED_TREE
            and changes(root, BILLING_HEAD, COMBINED) == {'M\t' + path for path in paths},
            'Unexpected dashboard accessibility integration')
    for path in paths:
        retained = git(root, 'cat-file', 'blob', COMBINED + ':' + path)
        require(retained == git(root, 'cat-file', 'blob', ACCESS_HEAD + ':' + path)
                and (path in RELEASE_FILES or git(root, 'cat-file', 'blob', OPS_BASE + ':' + path) == retained)
                and (path in RELEASE_FILES or path in OPS_FILES or proof.actual_ordinary(root, path) == retained),
                'Dashboard differs from hosted accessibility source: ' + path)
    current_css = proof.digest(git(root, 'cat-file', 'blob', OPS_BASE + ':' + css)).encode()
    for path in (inventory, REVISION_CONTRACT):
        original = git(root, 'cat-file', 'blob', REVISION_HEAD + ':' + path)
        require(original.count(after) == 1 and current_css != after
                and git(root, 'cat-file', 'blob', OPS_BASE + ':' + path) == original.replace(after, current_css, 1),
                'Only the reviewed stylesheet hash may change: ' + path)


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
        require(len(history) == 2 and (
                    (workflow == f'{REPOSITORY}/{APPLICATION}@{ref}'
                     and os.environ.get('CWP_SOURCE_SHA') == history[1])
                    or (workflow == f'{REPOSITORY}/{CONSOLIDATION}@{ref}'
                        and not os.environ.get('CWP_SOURCE_SHA')))
                and os.environ.get('GITHUB_SHA') == head,
                'Unexpected two-parent pull-request checkout')
    elif len(history) == 1:
        require(ref != 'refs/heads/main', 'Main requires the exact two-parent integration')
        return head
    else:
        require(event in {'push', 'workflow_dispatch'}
                and os.environ.get('GITHUB_WORKFLOW_REF') in {
                    f'{REPOSITORY}/{path}@{ref}' for path in (ACCOUNT, APPLICATION, CONSOLIDATION)}
                and ref == 'refs/heads/main'
                and os.environ.get('GITHUB_REPOSITORY') == REPOSITORY
                and os.environ.get('GITHUB_SHA') == head
                and (os.environ.get('CWP_SOURCE_SHA') == head
                     or (os.environ.get('GITHUB_WORKFLOW_REF') == f'{REPOSITORY}/{CONSOLIDATION}@{ref}'
                         and not os.environ.get('CWP_SOURCE_SHA'))),
                'Unexpected recovery main checkout')
    require(len(history) == 2 and history[0] == MAIN, 'Unexpected recovery parent order')
    source = history[1]
    git(root, 'merge-base', '--is-ancestor', MAIN, source)
    require(sha(root, head + '^{tree}') == sha(root, source + '^{tree}'),
            'Recovery checkout differs from the exact candidate tree')
    return source


def validate_proof_step(root, source, base, path, expected):
    seal = strict_json(proof.actual_ordinary(root, path))
    require(isinstance(seal, dict) and set(seal) == {'implementation', 'tree'}
            and all(isinstance(value, str) and len(value) == 40
                    and all(c in '0123456789abcdef' for c in value) for value in seal.values()),
            'Invalid pull-request proof seal')
    implementation = seal['implementation']
    require(parents(root, source) == [implementation]
            and parents(root, implementation) == [base]
            and sha(root, implementation + '^{tree}') == seal['tree']
            and changes(root, base, implementation) == {'M\ttests/recovery_candidate_proof.py'} | expected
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
    require(parents(root, ACCOUNT_HEAD) == [REVISION_HEAD]
            and sha(root, ACCOUNT_HEAD + '^{tree}') == ACCOUNT_TREE
            and changes(root, REVISION_HEAD, ACCOUNT_HEAD) == {'M\t' + ACCOUNT_CONTRACT},
            'Unexpected account workflow contract correction')
    validate_proof_step(root, ACCOUNT_PROOF_HEAD, ACCOUNT_HEAD, ACCOUNT_SEAL,
                        {'M\t' + path for path in ACCOUNT_SCRIPTS})
    validate_proof_step(root, INTEGRATION_HEAD_COMPLETE, ACCOUNT_PROOF_HEAD, INTEGRATION_SCRIPT_SEAL,
                        {'M\t' + path for path in INTEGRATION_SCRIPTS})
    validate_proof_step(root, BILLING_HEAD, INTEGRATION_HEAD_COMPLETE, BILLING_SEAL,
                        {'M\t' + BILLING, 'M\ttests/recovery_pr_proof_test.py'})
    validate_proof_step(root, COMBINED_HEAD, COMBINED, COMBINED_SEAL, set())
    PATCH_FORMAT = strict_json(proof.actual_ordinary(root, PATCH_FORMAT_SEAL))['implementation']
    PATCH_FORMAT_TREE = strict_json(proof.actual_ordinary(root, PATCH_FORMAT_SEAL))['tree']
    require(parents(root, PATCH_FORMAT) == ['8b65861a91da49929da7ea520f648f88bf08848a']
            and sha(root, PATCH_FORMAT + '^{tree}') == PATCH_FORMAT_TREE
            and changes(root, PATCH_FORMAT + '^', PATCH_FORMAT) == {'M	tests/recovery_candidate_proof.py'},
            'Unexpected follow-up changes')
    validate_proof_step(root, RELEASE_PARENT, sha(root, PATCH_FORMAT + '^'), PATCH_FORMAT_SEAL, set())
    validate_proof_step(root, NAVIGATION_PARENT, RELEASE_PARENT, RELEASE_SEAL,
                        {'M\t' + path for path in RELEASE_FILES})
    validate_proof_step(root, OPS_BASE, NAVIGATION_PARENT, NAVIGATION_SEAL,
                        {'M\t' + NAVIGATION_CASE})
    validate_proof_step(root, OPS_CHECKS, OPS_BASE, OPS_SEAL,
                        {('A' if path in OPS_ADDED else 'M') + '\t' + path
                         for path in OPS_FILES})
    validate_proof_step(root, FILTER_BASE, CAPTION_BASE, CAPTION_SEAL,
                        {'M\t' + path for path in CAPTION_FILES})
    validate_proof_step(root, FIELD_BASE, FILTER_BASE, FILTER_SEAL, {'M\t' + OPS_BROWSER})
    validate_proof_step(root, HISTORY_BASE, FIELD_BASE, FIELD_SEAL, {'M\t' + path for path in FIELD_FILES})
    validate_proof_step(root, WIZARD_BASE, HISTORY_BASE, HISTORY_FETCH_SEAL, set())
    validate_proof_step(root, source, WIZARD_BASE, WIZARD_SEAL, {'M\t' + NAVIGATION_CASE})
    require(proof.digest(proof.actual_ordinary(root, NAVIGATION_CASE)) == WIZARD_DIGEST,
            'License wizard navigation evidence differs from the reviewed source')
    for origin in sorted(set(OPS_SOURCES.values())):
        ensure_access_history(root, origin)
    for path, expected in FIELD_FILES.items():
        require(proof.digest(proof.actual_ordinary(root, path)) == expected,
                'Field labels differ from the reviewed source: ' + path)
    require(proof.digest(git(root, 'cat-file', 'blob', FIELD_BASE + ':' + OPS_BROWSER)) == FILTER_HASH,
            'Filter qualification differs from the reviewed source')
    for path, expected in CAPTION_FILES.items():
        if path == OPS_BROWSER:
            require(proof.digest(git(root, 'cat-file', 'blob', FILTER_BASE + ':' + path)) == expected,
                    'Original caption check differs from the reviewed source')
            continue
        require(proof.digest(git(root, 'cat-file', 'blob', FIELD_BASE + ':' + path)) == expected,
                'Caption qualification differs from the reviewed source: ' + path)
    for path, origin in OPS_SOURCES.items():
        require(git(root, 'cat-file', 'blob', origin + ':' + path) == git(root, 'cat-file', 'blob', FIELD_BASE + ':' + path)
                and (path in FIELD_FILES or git(root, 'cat-file', 'blob', origin + ':' + path) == proof.actual_ordinary(root, path)),
                'Recovered source differs from its exact branch: ' + path)
    validate_proof_step(root, CAPTION_BASE, OPS_CHECKS, OPS_FIX_SEAL, {'M\t' + OPS_BROWSER})
    for path, expected in OPS_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', OPS_CHECKS + ':' + path)) == expected,
                'Original operations qualification differs from the reviewed source: ' + path)
        if path == OPS_BROWSER:
            expected = OPS_BROWSER_HASH
        require(proof.digest(git(root, 'cat-file', 'blob', CAPTION_BASE + ':' + path)) == expected,
                'Operations qualification differs from the reviewed source: ' + path)
    css = 'site/assets/css/admin.css'
    for path in ('site/install/inventory.generated.php', REVISION_CONTRACT):
        original = git(root, 'cat-file', 'blob', OPS_BASE + ':' + path)
        for changed in ([css] if path == REVISION_CONTRACT else [css, *OPS_VIEWS]):
            old = proof.digest(git(root, 'cat-file', 'blob', OPS_BASE + ':' + changed)).encode()
            require(original.count(old) == 1, 'Missing original digest: ' + changed)
            original = original.replace(old, OPS_FILES[changed].encode(), 1)
        require(git(root, 'cat-file', 'blob', CAPTION_BASE + ':' + path) == original,
                'Only approved view and stylesheet digests may change: ' + path)
        old = OPS_FILES[css].encode()
        require(original.count(old) == 1
                and git(root, 'cat-file', 'blob', FIELD_BASE + ':' + path)
                == original.replace(old, CAPTION_FILES[css].encode(), 1),
                'Only the caption stylesheet digest may change: ' + path)
        original = git(root, 'cat-file', 'blob', FIELD_BASE + ':' + path)
        for changed in ([css] if path == REVISION_CONTRACT else [css, *(OPS_VIEWS & FIELD_FILES.keys())]):
            old = proof.digest(git(root, 'cat-file', 'blob', FIELD_BASE + ':' + changed)).encode()
            require(original.count(old) == 1, 'Missing preceding field digest: ' + changed)
            original = original.replace(old, FIELD_FILES[changed].encode(), 1)
        require(proof.actual_ordinary(root, path) == original,
                'Only the labelled views and stylesheet digests may change: ' + path)
    for path, expected in RELEASE_FILES.items():
        retained = git(root, 'cat-file', 'blob', NAVIGATION_PARENT + ':' + path)
        require(proof.digest(retained) == expected,
                'The integrated release parent differs from its reviewed source: ' + path)
        current = NAVIGATION_DIGEST if path == NAVIGATION_CASE else expected
        require(proof.digest(git(root, 'cat-file', 'blob', OPS_BASE + ':' + path)) == current
                and (path in OPS_FILES
                     or proof.digest(git(root, 'cat-file', 'blob', WIZARD_BASE + ':' + path)) == current),
                'Integrated release file differs from its reviewed source: ' + path)
    validate_proof_step(root, sha(root, PATCH_FORMAT + '^'), COMBINED_HEAD, HISTORY_SEAL, {'M\ttests/recovery_pr_proof_test.py'})
    entry = (b"if __name__ == '__main__':\n    from recovery_candidate_proof import run_account\n"
             b"    run_account(__file__)\n\n")
    for path in ACCOUNT_SCRIPTS | INTEGRATION_SCRIPTS | {BILLING}:
        original = git(root, 'cat-file', 'blob', BASE + ':' + path)
        current = proof.actual_ordinary(root, path)
        require(current.count(entry) == 1 and current.replace(entry, b'', 1) == original,
                'Account script must preserve the entire original proof: ' + path)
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
    changed_paths.add(PATCH_FORMAT_SEAL)
    changed_paths.add(WIZARD_SEAL)
    changed_paths.update(set(OPS_FILES) | {OPS_SEAL, OPS_FIX_SEAL, CAPTION_SEAL, FILTER_SEAL, FIELD_SEAL, HISTORY_FETCH_SEAL})
    changed_paths.update(set(RELEASE_FILES) | {RELEASE_SEAL, NAVIGATION_SEAL})
    changed_paths.update({PR_SEAL, INTEGRATION_SEAL, 'tests/recovery_pr_proof_test.py'})
    changed_paths.update({REVISION_SEAL, REVISION_CONTRACT})
    changed_paths.update(ACCOUNT_SCRIPTS | {ACCOUNT_SEAL, ACCOUNT_CONTRACT})
    changed_paths.update(INTEGRATION_SCRIPTS | {INTEGRATION_SCRIPT_SEAL})
    changed_paths.update({BILLING, BILLING_SEAL, COMBINED_SEAL, HISTORY_SEAL})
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


def retained_environment(anchor):
    """Reproduce the reviewed Git patch format independently of pack size."""
    env = os.environ.copy()
    count = int(env.get('GIT_CONFIG_COUNT', '0'))
    require(0 <= count <= 128, 'Unexpected inherited Git configuration count')
    env[f'GIT_CONFIG_KEY_{count}'] = 'core.abbrev'
    env[f'GIT_CONFIG_VALUE_{count}'] = '8'
    env['GIT_CONFIG_COUNT'] = str(count + 1)
    path = '.github/workflows/diagnostic-tests.yml'
    patch = subprocess.check_output([
        'git', '--no-replace-objects', 'diff', '--binary', '--no-ext-diff', '--no-renames',
        proof.DIAGNOSTIC_ADDITION_SOURCE, proof.APPLICATION_BOOTSTRAP_RETENTION_PREDECESSOR,
        '--', path], cwd=anchor, env=env)
    require(hashlib.sha256(patch).hexdigest() == proof.DIAGNOSTIC_ADDITION_SHA256[path]['delta'],
            'The retained diagnostic patch must match its original digest')
    return env


@contextmanager
def retained_checkout(root):
    with tempfile.TemporaryDirectory(prefix='cwp-retained-proof-') as directory:
        anchor = Path(directory).resolve() / 'anchor'
        git(root, '-c', 'core.longpaths=true', '-c', 'core.autocrlf=false',
            'worktree', 'add', '--detach', str(anchor), BASE)
        try:
            require(sha(anchor, 'HEAD') == BASE and sha(anchor, 'HEAD^{tree}') == BASE_TREE,
                    'Historical proof checkout differs from the frozen beta.2 anchor')
            yield anchor
        finally:
            require(anchor.parent == Path(directory).resolve() and anchor.name == 'anchor',
                    'Unexpected retained proof checkout path')
            git(root, '-c', 'core.longpaths=true', 'worktree', 'remove', '--force', str(anchor))


def run_account(script):
    root = Path(script).resolve().parents[1]
    suite = Path(script).resolve().relative_to(root).as_posix()
    require(suite in ACCOUNT_SCRIPTS | INTEGRATION_SCRIPTS | {BILLING}, 'Unreviewed source proof')
    args = sys.argv[1:]
    require(not args or (suite == BILLING and len(args) == 2 and args[0] == '--report'),
            'Unexpected historical proof arguments')
    before = validate_envelope(root)
    with retained_checkout(root) as anchor:
        command = [sys.executable, '-B', suite]
        if args:
            command.extend(['--report', str(anchor.parent / 'billing.json')])
        execution = subprocess.run(command, cwd=anchor, env=retained_environment(anchor),
                                   stdout=subprocess.PIPE, check=True)
        require(execution.stdout.strip(), 'Empty historical source proof')
        if suite == BILLING:
            result = strict_json(execution.stdout)
            require(result.get('passed') is True and result.get('checks')
                    and all(row.get('passed') is True for row in result['checks'])
                    and (not args or (anchor.parent / 'billing.json').read_bytes() == execution.stdout),
                    'Invalid retained billing proof')
        require(sha(anchor, 'HEAD') == BASE and not git(anchor, 'status', '--porcelain'),
                'Historical source checkout changed')
    require(validate_envelope(root) == before, 'Recovery checkout changed during retained proof')
    if args:
        destination = Path(args[1])
        destination.parent.mkdir(parents=True, exist_ok=True)
        with destination.open('xb') as output:
            output.write(execution.stdout)
    sys.stdout.buffer.write(execution.stdout)
    raise SystemExit(0)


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
    with retained_checkout(root) as anchor:
        helper_report = anchor.parent / 'helpers.json'
        command = [sys.executable, '-B', suite]
        if suite == HELPERS:
            command.extend(('--report', str(helper_report)))
        execution = subprocess.run(command, cwd=anchor, env=retained_environment(anchor),
                                   stdout=subprocess.PIPE, check=True)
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
