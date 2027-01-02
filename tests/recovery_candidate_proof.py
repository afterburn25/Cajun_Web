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
LANDED = 'f0aadc482bb6eae8480db5075df9822977491962'
LANDED_TREE = '838c737c7b1e130369a49840589727da0505d4d2'
LANDED_SOURCE = 'c2e7eee2de2cccf305c99d765c391f1c16af83f6'
REPAIR_BRANCH = 'codex/diagnostic-acceptance-beta2-pricing-20261227'
REPAIR_SEAL = 'tests/recovery_main_diagnostic.json'
DIAGNOSTIC = '.github/workflows/diagnostic-tests.yml'
REPAIR_HEAD = 'efc8da6d9968ae289299b54e9029976c649f05fa'
DISPATCH_SEAL = 'tests/recovery_dispatch_proof.json'
DISPATCH_TEST = 'tests/recovery_pr_proof_test.py'
DISPATCH_TEST_SHA256 = 'd4893d5407d6ffe1fc2fa844f4d4ab08d69a9d8fa943b95e8bb6ff8e81e28ccc'
REPAIR_FILES = {
    '.github/workflows/diagnostic-tests.yml': '9fe691446ebfe06a5718213ac98f7ac2a71ca00bb2596bf77ae1843351b92728',
    'site/admin/views/software_onboarding.php': '975d91992a572655439116b1673b993f635929b9f01e2e449dc7090fffe4a9e5',
    'site/assets/css/admin.css': '6f2a01e2aecc0eeabbf9e478c77c938ece55f58115274fb165e664637e7e9850',
    'site/install/inventory.generated.php': '58b27efd23f70b9ac9dcb56693d2f202826a526506282843f31341b87bc4b764',
    'tests/revisions/workflow_contract.py': '78d9873815c845f8f2feae74e9e9565f1182a5a53731af63dbff80328a5b5f9b',
    'tests/software_commerce_cases.py': '2164dd2070ce405f82f9cfe4ffb42636ead474f641159d0491de769441a7f01e',
    'tests/recovery_pr_proof_test.py': '85f6d448c6795377ec6f833fa2fee5dde49866f41f7541f53c758488b3734812',
}
MAIN = '179b52be4fafa617d3717a1a4571e26c138cda6d'
PR_SEAL = 'tests/recovery_pr_proof.json'
PR_HEAD = 'b498135f4173958f59fa4a4892a9367cedb107cf'
INTEGRATION_SEAL = 'tests/recovery_integration_proof.json'
INTEGRATION_HEAD = '0e25f01c4694e2fd9dd656d56c669f90a9c7489b'
REVISION_SEAL = 'tests/recovery_revision_proof.json'
REVISION_CONTRACT = 'tests/revisions/workflow_contract.py'
ACCOUNT = '.github/workflows/account-notifications-acceptance.yml'
BRANCH = 'codex/admin-beta2-resulting-main-integration-20261205'
PR_REF = 'refs/pull/442/merge'
INTEGRATION_BASE = '4e0938fce406630b2c724066f83642b3753b7c54'
INTEGRATION_TREE = '98ece0db5d28c2435e274880bc4286491371bae1'
OFFICIAL_PARENT = 'd42852b912f4db6ef8b6913130fdec8759e8ddbe'
OFFICIAL_SEAL = 'tests/recovery_442_integration.json'
HOLD_BASE = 'ceac81fb579777b5a0a1dc543750472e35876c00'
HOLD_TREE = '3452dcb2404f472e00cef985dcd20658037d6675'
HOLD_SEAL = 'tests/recovery_442_billing_hold.json'
DURATION_BASE = 'c7da6feae10ad068850eef4cb4310f569a2e741d'
DURATION_TREE = '504fde92f4a3871e285d9d9619d465a173f257cb'
DURATION_SEAL = 'tests/recovery_442_native_duration.json'
DURATION_CONTRACT_SHA256 = 'ad8ba4f55575630f71ab8c850881cf0ab196e1895858a7a7654138daf8acb02d'
SUMMARY_BASE = '9c7c894beae38b8fbf277d13e4168ee07dfcfa1d'
SUMMARY_TREE = '1fcfe8508beb1e14e4ba09062b2f19db821f866d'
SUMMARY_SEAL = 'tests/recovery_442_licensing_summary.json'
SUMMARY_FILES = {
    'site/assets/css/admin.css': '69c2f90312bda937a9be5272d9dd33d05b18e3c03e540f04692d2956e3511eda',
    'site/install/inventory.generated.php': 'd3cd4a65617e5b0c436cb1a7d6b76946d12bff96929778360d0d794a3f2271df',
    'tests/revisions/workflow_contract.py': '65eda381d3991f6d29700eee6bf01410108a5bed2fbe388991751897726032cc',
    'tests/software_commerce_cases.py': '00060763d8faab8e8fdc1ed768503ad2f99b31780829013387e73ee1598f287f',
}
WEBHOOK_HOLD_BASE = 'b8c4a4c9a3977c7374ce7dcaf6e4d0292aa606f2'
WEBHOOK_HOLD_TREE = 'c41b28c8fa5ee5e404f417ca0677a0a64404c3e9'
WEBHOOK_HOLD_SEAL = 'tests/recovery_442_webhook_hold.json'
WEBHOOK_HOLD_FILES = {
    'site/app/billing/software_payment_review.php': '481bf6faa62590dab890de4cc0e6d49496510dd3746bd8c31e395c8205e3eef0',
    'site/install/inventory.generated.php': 'bff5362b03aa266e0fd507dc20f084278331150cf2ef0180a00e1b135d60b9aa',
    'tests/software_commerce_native.php': '249e4f708b21da3f24f6c917017607b1ee25b90209119b200c7b9135b485a936',
}
LEGACY_HOLD_BASE = 'c356c9312eddb01a7b5139f758321e4386b4ca6e'
LEGACY_HOLD_TREE = 'b36d233cb57f1ea83fee61f9cce02027538cddd0'
LEGACY_HOLD_SEAL = 'tests/recovery_442_legacy_hold.json'
LEGACY_HOLD_FILES = {
    'site/app/billing/software_subscription_enroll.php': 'bd5e0d1b793be8bf0c11db25e96ca9d85c53be845fc2439296c333d3fce7ecf0',
    'site/install/inventory.generated.php': '31d003bb104ef6b333f4588b4a83af0fb76aec558baa0003605836cc13f46bfe',
    'tests/software_commerce_native.php': 'd9e8f61728a7a58915155a50796985202361b43bfc892cbca9bc12df92cb90f5',
}
ISSUE_BASE = '03fa12b983859ab9f3fd422ae6c75660ca23c894'
ISSUE_TREE = 'f2bd05012e75b56a1cf6285ac9110bc3f5a87263'
ISSUE_SEAL = 'tests/recovery_442_issue_redirect.json'
ISSUE_DIGEST = '5ee90332d55196923e37e84eb816f2a8b6488d0193dedb69cdf4d5b2bdee3375'
READBACK_BASE = 'c431389e99a506016018bff5e4f4152dc35cd0a4'
READBACK_TREE = '15713e5a1ada786f36e3aef0f4a5d3c7cbfb457b'
READBACK_SEAL = 'tests/recovery_442_suspended_enrollment.json'
READBACK_FILES = {
    'site/app/billing/software_subscription_enroll.php': 'f77bafd25f49e3c7fe3bc807258bcebbb94dd0dd9f62aca2faea68293450e013',
    'site/install/inventory.generated.php': 'cfc9ca5bd37910c2fe0eb8b19141fffc27bd57b448643c8d4ac283fc82c28872',
    'tests/software_commerce_native.php': '7b50bc534cad7c59a8ffaa1ea01c9351777407e99ccef691f6addcdf6035a325',
}
HOLD_FILES = {
    'site/admin/controllers/studio.php': '69f9e60a8dfd59e1bb649fcecc76995af97aa703f83fb1c93465e5ae78738e80',
    'site/app/billing/software_subscription_enroll.php': '607c7d18f4c7ec9e247f0c840a7a2d718082db64ed9da2d6c0ed717aeda98fdb',
    'site/app/billing/software_subscription_settle.php': '78649103e685d83b3d7d44469607bd8e0eaf4c21c269f74ed2f868a7b18b2898',
    'site/app/licenses/software_notices.php': '54925d39c709cf79830303c2bc55d32e9a455c6b70cf5f66b2f9ca05ab9400e6',
    'site/install/inventory.generated.php': '388da129dc9472e87d057a374188ba783613bb6313f1d1ee5f1d51ff957f44de',
    'tests/software_commerce_authority_boundaries.php': 'f6f7ee7b4af3c9725370a284bc54a029ed14acf0bf617893f07f2c0f4b055416',
    'tests/software_commerce_native.php': '663fd9f261d0be801f8722f5171d1cf044a1e41fc90811065a00d7ce36551466',
    'tests/software_expected_mail.php': '4ac98f4b94bd4d61ee04afb7541f8a93d63d93834364d0374d77dee0e7c6c427',
}
ACTIONS_BASE = 'a890daf5af69ca859d9ebe7a219f880e502e13df'
ACTIONS_TREE = '32980dcae345228d0bc012e822a7d784116705fc'
ACTIONS_SEAL = 'tests/recovery_licensing_actions.json'
ACTIONS_FILES = {
    'site/assets/css/admin.css': '583cf769af20187caa8678988807456e85fa7567119d451e3df2c6e122c3c7c3',
    'site/install/inventory.generated.php': '9e63cf78801db6e94d3c8a94715eec1bced708b9cb1e32d8d2d38e1a66089722',
    'tests/revisions/workflow_contract.py': 'be505c30358025af009a9e52a4ce66fedb9a5b6908b41991b5dd401705244243',
    'tests/software_commerce_cases.py': '444cad5c00fb85a8fd19ec7537326f7853d385eef4fff58122fa8799c22f8ccf',
}
CORRECTIONS_BASE = '29b14dcb17ca48c46292c6ca675c800ab0ebf95b'
CORRECTIONS_SEAL = 'tests/recovery_beta2_corrections.json'
CORRECTIONS_PROOF_BASE = '79f89d40d37c0b822ac4cb034d7ffbdf2a500e0c'
CORRECTIONS_PROOF_SEAL = 'tests/recovery_beta2_corrections_proof.json'
NOTICE_SOURCE = '6b8fcc0d2b4517eca00f03b64c35e6914f2b5579'
NOTICE_TREE = '48c49b88f8f98c5f5fb6280ae1bafc4ebc845529'
NOTICE_LAYOUT = 'site/includes/layout/admin.php'
CORRECTIONS_FILES = {
    'site/includes/layout/admin.php': '1e026e9ac643351e7045d1602dff92e435edd33654b1994385ff3cea4cae408c',
    'site/install/inventory.generated.php': 'f106f232c97deeec23f8755afb65265549687a65478fe5e0ecb13cd915162d3f',
    'tests/admin_dashboard_cases.py': 'e0555adfb0eb7888e10db51c9ffebd6aff6fa8a82ea3918a7923e0b5a798d7c3',
    'tests/software_commerce_cases.py': 'd50ced87abcb7185d720f0f227e3a5d798f937bb94f08c3fd92a54f9360eade6',
    '.github/workflows/recovery-staging-dashboard.yml': '5f59b22ebb7f849a611c4e9626eb69fe6bb04881006406e0ac23f6caf0e25746',
    '.github/workflows/mail-copied-draft-native.yml': 'eb75502c8606bd2de85ff722a543b0e0aacd381cbc3aa55c5328240d61255437',
    'tests/mail_copied_draft_native_workflow_contract.py': '5c3625858f0004de06a354747a16093549e6fd08685ece67f30931ce44723e3f',
}
MAIL_BASE = '243b37d977b616ef00d64581c8d1bbe91f719911'
MAIL_SEAL = 'tests/recovery_mail_draft_correction.json'
MAIL_REPLY = 'site/app/mail/replies.php'
MAIL_FILES = {
    '.github/workflows/mail-copied-draft-native.yml': 'b611c88b452473fd2f09fbef7281f51f080aac6c2363fb8ab9489288893e07a3',
    'site/app/mail/replies.php': '4bf8e2193efa81443470a003dfcf7932f396bf78500ae94d39cb3b8c804279cb',
    'site/install/inventory.generated.php': '18a13182237bd260596613c6f3539b802529895a8cbd9470535d3582092db8f2',
    'tests/mail_copied_draft_native_workflow_contract.py': '21ea9e8377ae98c4aa68b45442f18ef0baf6234c31419114e870fa23e7065996',
}
NAVIGATION_PARENT = '18467269bd20de99b109292d485737ce99caf3c7'
NAVIGATION_SEAL = 'tests/recovery_license_navigation.json'
NAVIGATION_CASE = 'tests/software_commerce_cases.py'
NAVIGATION_DIGEST = '4e08cbc2fb2b9c7df4eabdcf6144540b366e6c42dc8f76376169f6f8dd58136f'
RELEASE_PARENT = '89959e32bc78472f207cb67b44e3ca154d30a3a0'
RELEASE_SEAL = 'tests/recovery_release_proof.json'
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
    present = subprocess.run(['git', '--no-replace-objects', 'cat-file', '-e', target + '^{commit}'],
                             cwd=root, capture_output=True)
    if present.returncode == 0:
        return
    require(proof.github_origin(git(root, 'remote', 'get-url', 'origin').decode().strip()),
            'Unreviewed accessibility proof origin')
    before = proof.raw_history_state(root)
    result = subprocess.run(
        ['git', '--no-replace-objects', 'fetch', '--no-tags', '--no-write-fetch-head',
         '--no-recurse-submodules', '--no-auto-maintenance', proof.UPSTREAM, target],
        cwd=root, capture_output=True, env={**os.environ, 'GIT_TERMINAL_PROMPT': '0'})
    require(proof.raw_history_state(root) == before,
            'Accessibility fetch changed checkout, refs, index or source')
    require(result.returncode == 0, 'Could not retrieve the exact accessibility proof commit')


def prior_correction(root, path):
    # Compare superseded files with the exact combined candidate, never a mutable ref.
    if path in ACTIONS_FILES:
        return git(root, 'cat-file', 'blob', ACTIONS_BASE + ':' + path)
    return proof.actual_ordinary(root, path)


def validate_licensing_summary(root, source):
    require(sha(root, SUMMARY_BASE + '^{tree}') == SUMMARY_TREE, 'Unexpected webhook hold tree')
    validate_proof_step(root, source, SUMMARY_BASE, SUMMARY_SEAL,
                        {'M\t' + path for path in SUMMARY_FILES})
    for path, expected in SUMMARY_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', source + ':' + path)) == expected,
                'Licensing summary differs from the reviewed correction: ' + path)
    css = 'site/assets/css/admin.css'
    old = ACTIONS_FILES[css].encode()
    new = SUMMARY_FILES[css].encode()
    for path in ('site/install/inventory.generated.php', REVISION_CONTRACT):
        previous = git(root, 'cat-file', 'blob', SUMMARY_BASE + ':' + path)
        require(previous.count(old) == 1 and old != new
                and previous.replace(old, new, 1) == git(root, 'cat-file', 'blob', source + ':' + path),
                'Only the licensing summary stylesheet digest may change: ' + path)


def validate_webhook_hold(root, source):
    require(sha(root, WEBHOOK_HOLD_BASE + '^{tree}') == WEBHOOK_HOLD_TREE, 'Unexpected legacy hold tree')
    validate_proof_step(root, source, WEBHOOK_HOLD_BASE, WEBHOOK_HOLD_SEAL,
                        {'M\t' + path for path in WEBHOOK_HOLD_FILES})
    for path, expected in WEBHOOK_HOLD_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', source + ':' + path)) == expected,
                'Webhook hold differs from the reviewed correction: ' + path)
    inventory = 'site/install/inventory.generated.php'
    previous = git(root, 'cat-file', 'blob', WEBHOOK_HOLD_BASE + ':' + inventory)
    review = 'site/app/billing/software_payment_review.php'
    old = proof.digest(git(root, 'cat-file', 'blob', WEBHOOK_HOLD_BASE + ':' + review)).encode()
    require(previous.count(old) == 1 and old != WEBHOOK_HOLD_FILES[review].encode()
            and previous.replace(old, WEBHOOK_HOLD_FILES[review].encode(), 1)
            == git(root, 'cat-file', 'blob', source + ':' + inventory),
            'Only the payment review digest may change in the installer')


def validate_legacy_hold(root, source):
    require(sha(root, LEGACY_HOLD_BASE + '^{tree}') == LEGACY_HOLD_TREE, 'Unexpected issuance redirect tree')
    validate_proof_step(root, source, LEGACY_HOLD_BASE, LEGACY_HOLD_SEAL,
                        {'M\t' + path for path in LEGACY_HOLD_FILES})
    for path, expected in LEGACY_HOLD_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', source + ':' + path)) == expected,
                'Legacy hold differs from the reviewed correction: ' + path)
    inventory = 'site/install/inventory.generated.php'
    previous = git(root, 'cat-file', 'blob', LEGACY_HOLD_BASE + ':' + inventory)
    enroll = 'site/app/billing/software_subscription_enroll.php'
    old = READBACK_FILES[enroll].encode()
    require(previous.count(old) == 1 and old != LEGACY_HOLD_FILES[enroll].encode()
            and previous.replace(old, LEGACY_HOLD_FILES[enroll].encode(), 1)
            == git(root, 'cat-file', 'blob', source + ':' + inventory),
            'Only the legacy hold enrollment digest may change in the installer')


def validate_suspended_enrollment(root, source):
    require(sha(root, READBACK_BASE + '^{tree}') == READBACK_TREE, 'Unexpected billing hold tree')
    validate_proof_step(root, source, READBACK_BASE, READBACK_SEAL,
                        {'M\t' + path for path in READBACK_FILES})
    for path, expected in READBACK_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', source + ':' + path)) == expected,
                'Suspended enrollment differs from the reviewed correction: ' + path)
    inventory = 'site/install/inventory.generated.php'
    previous = git(root, 'cat-file', 'blob', READBACK_BASE + ':' + inventory)
    enroll = 'site/app/billing/software_subscription_enroll.php'
    old = HOLD_FILES[enroll].encode()
    require(previous.count(old) == 1 and old != READBACK_FILES[enroll].encode()
            and previous.replace(old, READBACK_FILES[enroll].encode(), 1)
            == git(root, 'cat-file', 'blob', source + ':' + inventory),
            'Only the suspended enrollment digest may change in the installer')


def validate_billing_hold(root, source):
    require(sha(root, HOLD_BASE + '^{tree}') == HOLD_TREE, 'Unexpected PR 442 integration tree')
    validate_proof_step(root, source, HOLD_BASE, HOLD_SEAL,
                        {'M\t' + path for path in HOLD_FILES})
    for path, expected in HOLD_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', source + ':' + path)) == expected,
                'Billing hold correction differs from its reviewed source: ' + path)
    inventory = 'site/install/inventory.generated.php'
    previous = git(root, 'cat-file', 'blob', HOLD_BASE + ':' + inventory)
    for path, expected in HOLD_FILES.items():
        if not path.startswith('site/') or path == inventory:
            continue
        old = proof.digest(git(root, 'cat-file', 'blob', HOLD_BASE + ':' + path)).encode()
        require(previous.count(old) == 1 and old != expected.encode(),
                'Unexpected original inventory entry: ' + path)
        previous = previous.replace(old, expected.encode(), 1)
    require(previous == git(root, 'cat-file', 'blob', source + ':' + inventory),
            'Only the four corrected billing and notice files may change in the installer')


def validate_licensing_actions(root, source):
    require(sha(root, ACTIONS_BASE + '^{tree}') == ACTIONS_TREE, 'Unexpected combined beta.2 tree')
    validate_proof_step(root, source, ACTIONS_BASE, ACTIONS_SEAL,
                        {'M\t' + path for path in ACTIONS_FILES})
    for path, expected in ACTIONS_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', source + ':' + path)) == expected,
                'Licensing overview correction differs from the reviewed source: ' + path)
    css = 'site/assets/css/admin.css'
    old = proof.digest(prior_correction(root, css)).encode()
    new = ACTIONS_FILES[css].encode()
    for path in ('site/install/inventory.generated.php', REVISION_CONTRACT):
        previous = prior_correction(root, path)
        require(old != new and previous.count(old) == 1
                and previous.replace(old, new, 1) == git(root, 'cat-file', 'blob', source + ':' + path),
                'Only the licensing overview stylesheet digest may change: ' + path)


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
                and (path in RELEASE_FILES or git(root, 'cat-file', 'blob', CORRECTIONS_BASE + ':' + path) == retained)
                and (path in RELEASE_FILES or path in CORRECTIONS_FILES or prior_correction(root, path) == retained),
                'Dashboard differs from hosted accessibility source: ' + path)
    current_css = proof.digest(prior_correction(root, css)).encode()
    for path in (inventory, REVISION_CONTRACT):
        original = git(root, 'cat-file', 'blob', REVISION_HEAD + ':' + path)
        require(original.count(after) == 1 and current_css != after
                and git(root, 'cat-file', 'blob', MAIL_BASE + ':' + path)
                == original.replace(after, current_css, 1),
                'Only the reviewed stylesheet hash may change: ' + path)


def repair_pr_ref(history, head):
    # Use the runner's immutable event, never an inferred next PR number.
    event = strict_json(Path(os.environ['GITHUB_EVENT_PATH']).read_bytes())
    pr = event['pull_request']
    number = event['number']
    require(type(number) is int and number > 442 and pr['number'] == number
            and pr['base']['ref'] == 'main' and pr['base']['sha'] == LANDED
            and pr['head']['ref'] == REPAIR_BRANCH
            and pr['head']['sha'] == (head if len(history) == 1 else history[-1])
            and all(pr[side]['repo']['full_name'] == REPOSITORY for side in ('base', 'head')),
            'Unexpected repair pull request source')
    return f'refs/pull/{number}/merge'


def checkout_source(root, head, *, repair=False, suite=None):
    """Bind the workflow's checkout to the exact reviewed candidate."""
    history = parents(root, head)
    event = os.environ.get('GITHUB_EVENT_NAME')
    ref = os.environ.get('GITHUB_REF', '')
    base = LANDED if repair else MAIN
    workflow = os.environ.get('GITHUB_WORKFLOW_REF')
    diagnostic = repair and workflow == f'{REPOSITORY}/{DIAGNOSTIC}@{ref}'
    if diagnostic:
        require(suite == HELPERS and os.environ.get('GITHUB_JOB') == 'build'
                and event in {'push', 'workflow_dispatch'}
                and ref in {'refs/heads/main', 'refs/heads/' + REPAIR_BRANCH}
                and os.environ.get('GITHUB_REPOSITORY') == REPOSITORY
                and os.environ.get('GITHUB_SHA') == os.environ.get('CWP_SOURCE_SHA') == head,
                'Unexpected diagnostic helper identity')
    if event == 'pull_request':
        require(os.environ.get('GITHUB_REPOSITORY') == REPOSITORY
                and os.environ.get('GITHUB_BASE_REF') == 'main'
                and os.environ.get('GITHUB_HEAD_REF') == (REPAIR_BRANCH if repair else BRANCH)
                and ref == (repair_pr_ref(history, head) if repair else PR_REF),
                'Unexpected recovery pull-request identity')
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
        if repair and (event or workflow or ref):
            # A manual branch run checks out the sealed head, never the PR merge.
            # Keep workflow and job paired so helper access cannot imply composition access.
            jobs = {
                (f'{REPOSITORY}/{APPLICATION}@{ref}', 'composition'): {COMPOSITION},
                (f'{REPOSITORY}/{APPLICATION}@{ref}', 'build'): {HELPERS},
                (f'{REPOSITORY}/{ACCOUNT}@{ref}', 'source'): ACCOUNT_SCRIPTS | INTEGRATION_SCRIPTS | {HELPERS},
            }
            manual = (event == 'workflow_dispatch' and ref == 'refs/heads/' + REPAIR_BRANCH
                      and os.environ.get('GITHUB_REPOSITORY') == REPOSITORY
                      and os.environ.get('GITHUB_WORKFLOW_SHA') == os.environ.get('GITHUB_SHA')
                      == os.environ.get('CWP_SOURCE_SHA') == head
                      and suite in jobs.get((workflow, os.environ.get('GITHUB_JOB')), ()))
            require(diagnostic or manual, 'Unexpected direct repair checkout')
        return head
    else:
        require(event in {'push', 'workflow_dispatch'}
                and (diagnostic or workflow in {
                    f'{REPOSITORY}/{path}@{ref}' for path in (ACCOUNT, APPLICATION, CONSOLIDATION)})
                and ref == 'refs/heads/main'
                and os.environ.get('GITHUB_REPOSITORY') == REPOSITORY
                and os.environ.get('GITHUB_SHA') == head
                and (os.environ.get('CWP_SOURCE_SHA') == head
                     or (os.environ.get('GITHUB_WORKFLOW_REF') == f'{REPOSITORY}/{CONSOLIDATION}@{ref}'
                         and not os.environ.get('CWP_SOURCE_SHA'))),
                'Unexpected recovery main checkout')
    require(len(history) == 2 and history[0] == base, 'Unexpected recovery parent order')
    source = history[1]
    git(root, 'merge-base', '--is-ancestor', base, source)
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


def validate_repair(root, source):
    require(parents(root, LANDED) == [MAIN, LANDED_SOURCE]
            and sha(root, LANDED + '^{tree}') == sha(root, LANDED_SOURCE + '^{tree}') == LANDED_TREE,
            'Unexpected integrated beta.2 baseline')
    validate_proof_step(root, REPAIR_HEAD, LANDED, REPAIR_SEAL, {'M\t' + path for path in REPAIR_FILES})
    validate_proof_step(root, source, REPAIR_HEAD, DISPATCH_SEAL, {'M\t' + DISPATCH_TEST})
    require(proof.digest(proof.actual_ordinary(root, DISPATCH_TEST)) == DISPATCH_TEST_SHA256,
            'Unexpected dispatch regression checks')
    for path, expected in REPAIR_FILES.items():
        original = git(root, 'cat-file', 'blob', REPAIR_HEAD + ':' + path)
        require(proof.digest(original) == expected
                and (path == DISPATCH_TEST or proof.actual_ordinary(root, path) == original),
                'Unexpected diagnostic or pricing correction: ' + path)
    original = git(root, 'cat-file', 'blob', LANDED + ':' + DIAGNOSTIC)
    old = b'    timeout-minutes: 45\n'
    require(original.count(old) == 1 and proof.actual_ordinary(root, DIAGNOSTIC)
            == original.replace(old, b'    timeout-minutes: 360\n', 1),
            'Only the diagnostic build duration may change')
    for path in ('site/install/inventory.generated.php', REVISION_CONTRACT):
        prior = git(root, 'cat-file', 'blob', LANDED + ':' + path)
        for asset in ('site/assets/css/admin.css', 'site/admin/views/software_onboarding.php'):
            if path == REVISION_CONTRACT and asset.endswith('.php'):
                continue
            old = proof.digest(git(root, 'cat-file', 'blob', LANDED + ':' + asset)).encode()
            require(prior.count(old) == 1, 'Missing prior digest for ' + asset)
            prior = prior.replace(old, REPAIR_FILES[asset].encode(), 1)
        require(prior == proof.actual_ordinary(root, path), 'Unexpected digest changes: ' + path)


# Retain the exact #467 proof, then authenticate the full successor separately.
MERGED = '005780d5171986a0408d68a897e149349a9ad2f2'
HELD = '7dde553e7141185b253a820ccc38e9cfb2ca4d24'
JOIN = '552ff22e7228c05da7ab27d0161cad7334724ded'
SUCCESSOR = 'integration/legacy-binding-005780'
COMMERCE_BASE = '6c38ba5b9cac7f4ace9bf23374cf3d6301743d2d'
COMMERCE_BASE_TREE = 'a54805ec2ccc404f3e3f2534422804f0a56253ed'
COMMERCE_SOURCE = '579aefa73f81ec754f8071bcddab37008d826e3f'
COMMERCE_TREE = 'd94a2e187a55976d1057c3262a9f21402ade2fe3'
COMMERCE_SEAL = 'tests/commerce_application_seal.json'
COMMERCE_TEST = 'tests/commerce_application_test.py'
COMMERCE_HEAD = '66a4f2b9bcb4b38149d55d25661107c94f2af935'
REGISTRY_HEAD = 'eeed772bdc972ce2de9495a7b47b4872228dff63'
REGISTRY_PR_MERGE = '4b21e2510594006a5073a0ec0d8d1ad32b0ddbb9'
EVENT_HEAD = '29e913a3bf64d59372dc648faa56e7a558d649b6'
EVENT_PR_MERGE = '555b5727cc52c0c45ebf99bf2a35f4288dc44434'
CLOUD_BASE = '1fed84f776fe83fd2cdd28ab47aebd8f1238d9b9'
CLOUD_BASE_MERGE = '14516301c3c364d34462c602f73963d983cb05ab'
CLOUD_HEAD = '3e524aa5f402f25660e56d7fcaa40b8fd699d4a3'
CLOUD_PR_MERGE = 'b1acf1d070e67bdd90e93d21a976aee2ff2638b6'
AUTH_PATCH = '64012bba54505c45875d561c6330405ba4c5798c'
AUTH_PATCH_TREE = 'a381fec84797ff3dd124e1e206010c46997ce5ba'
AUTH_PATCH_FILES = {
    'site/admin/controllers/actions.php', 'site/admin/controllers/auth.php',
    'site/admin/controllers/hosting_catalog.php', 'site/app/hosting/catalog_recovery.php',
    'site/install/inventory.generated.php', 'tests/hosting_catalog_plan_setup_views.php',
    'tests/hosting_catalog_recovery_guard.php',
}
AUTH_HEAD = 'faa27ef1e0ec973ae05e9c339f55d79e3ffc6473'
AUTH_PR_MERGE = '112a6335705efbb0db686d40944de6c75685383f'
HEALTH_MODULE_SEAL = 'tests/commerce_health_module_seal.json'
HEALTH_MODULE_TEST = 'tests/notification_health_view_contract.php'
HEALTH_MODULE_DIGEST = '1c68c322932905898e331110483ca993a162edd6c73c8aeca5568bbaa3cd6a4f'
AUTH_PATCH_SEAL = 'tests/commerce_auth_seal.json'
CLOUD_PROOF_SEAL = 'tests/commerce_cloud_seal.json'
CLOUD_FOCUS_TEST = 'tests/twentyi-cloud-assignment/focused-view.php'
CLOUD_FOCUS_DIGEST = '38586c5b29083afb416e13499490387f89f83ff56c285e8db3240c746fa8815c'
COMMERCE_REVISION_SEAL = 'tests/commerce_revision_seal.json'
EVENT_SEAL = 'tests/commerce_event_seal.json'
REGISTRY_SEAL = 'tests/commerce_registry_seal.json'
REGISTRY_PROOFS = {
    '.github/workflows/mail-copied-draft-native.yml': 'd9d69fc72d0841af04a39b10b477586632130a588371e245e0797f0a7e9a850e',
    '.github/workflows/mail-flags-native.yml': 'e3b254b75025ccdbb45c02ae2c0aab4396cd673860f00ffcc69b5e25f6a42bf5',
    '.github/workflows/mail-folder-native.yml': 'f61bca5eac0a14729adf63c24822aa7ca9eb114d34e83482af424407ddeb177a',
    'tests/mail_copied_draft_native_workflow_contract.py': 'ffe98719dc18f3ca9ddf51c7c53b76e40561fd1abf0401f6b9e6eaecf59988d7',
    'tests/mail_flags_native_workflow_contract.py': 'b44c35e42809dcda95cb6298dfafdb45c740fd36b794c7c8b77952406deee35e',
    'tests/mail_folder_native_workflow_contract.py': '3011c39155434f676d635a156495920d27fa4a479d5316ca3e435778cf089af2',
}


CONTACT_BASE = '7e4bfb64591f9ca9fde780e26a855b93c306eee3'
HEALTH_HEAD = '0791b0d15fec79f1f679db0038fa7c0915080794'
CONTACT_TEST = '510d1372911afcd231891cf27560579b15a2aa5a'
CONTACT_RECEIPTS = '5a7e235f21ece29420ad6c37e5a31521f36e3ff0'
CONTACT_BRANCH = 'qualification/merchant-contact-7e4bfb64'
CONTACT_OPEN = 'b92573246fc48a4e84d4d451e907b4e2f8c87620'
CONTACT_OPEN_MERGE = '9df03f1d8f4177b5c9922829469013448f04669c'
CONTACT_SYNC_SEAL = 'tests/merchant_contact_sync_seal.json'
CONTACT_SEAL = 'tests/merchant_contact_seal.json'


CONTACT_HEAD = 'b5b6726b70a0906d778ba03907d98aaabd4b4123'
CONTACT_MERGE = 'b1e5f8644bc8d76d32f5d2ed0b87429c3470e321'
SANDBOX_BASE = 'e838a51ed38b60d6bcbb608b5b82c7f2c78ed4c1'
SANDBOX_BRANCH = 'qualification/sandbox-readback-e838a51e'
SANDBOX_PATCH = '19c300db48c86b488aff8a54147c8a2eb581c263'
SANDBOX_SEAL = 'tests/sandbox_readback_seal.json'


SANDBOX_HEAD = 'c0b01b727e80f733e5d2a1966233819c35004358'
SANDBOX_MERGE = '27e6c48fbb9f6ea7aa3c9265d3fd7d278fd3c009'
CANCEL_BASE = 'aa946689e6bc7091ae1237e2e073a95c2a4df612'
CANCEL_BRANCH = 'integration/cancel-readback-aa946689'
CANCEL_PATCH = '0e4b455114634570cb016c7ad0c1b789bbaac366'
CANCEL_SEAL = 'tests/cancellation_recovery_seal.json'


def cancellation_identity(head, history, suite, env, event):
    return reviewed_identity(head, history, suite, env, event, CANCEL_BASE, CANCEL_BRANCH, 471)


CANCEL_HEAD = 'c1bad06a1955fad60c88d270ca09e60f37a9b01b'
CANCEL_MERGE = '27367d386a6ef62c2ae8493fc17c93f0888924b6'
STANDALONE_BASE = 'a395decd59d38a84cc0ec4c2f7294a01eaef7304'
STANDALONE_BRANCH = 'integration/standalone-overlap-a395decd'
STANDALONE_PATCH = 'c260f1b902cec39570d9924b5e5d2d623579cf1f'
STANDALONE_SEAL = 'tests/standalone_overlap_seal.json'


def standalone_identity(head, history, suite, env, event):
    return reviewed_identity(head, history, suite, env, event, STANDALONE_BASE, STANDALONE_BRANCH, 472)


STANDALONE_HEAD = 'a862bca146444eba98f0dae5b59772f6453972be'
STANDALONE_MERGE = '5111d19246c0faae7fb7df3e3a2f32aa9bf3b287'
LIFECYCLE_BASE = '9d57522211fd258655dd160a750c539626b9ef5e'
LIFECYCLE_BRANCH = 'integration/product-lifecycle-9d575222'
LIFECYCLE_PATCH = '8d929c8705ca78171088badc26921dd88da85f1d'
LIFECYCLE_SEAL = 'tests/software_lifecycle_seal.json'


def lifecycle_identity(head, history, suite, env, event):
    return reviewed_identity(head, history, suite, env, event, LIFECYCLE_BASE, LIFECYCLE_BRANCH, 473)


LIFECYCLE_HEAD = '44943d9b3654e1f136f9aa15dd63da389e405002'
LIFECYCLE_MERGE = '820042b3b341cf97b42e6f1d46e2388126dde413'
ASSIGNMENT_BASE = '7ea18abe1878bd9dda26b04300f8c937b08b7e44'
ASSIGNMENT_BRANCH = 'integration/hosting-assignments-7ea18abe'
ASSIGNMENT_PATCH = '667e334baf9c5fe985b854df20963f18b52782d7'
ASSIGNMENT_SEAL = 'tests/hosting_assignment_seal.json'


def assignment_identity(head, history, suite, env, event):
    return reviewed_identity(head, history, suite, env, event, ASSIGNMENT_BASE, ASSIGNMENT_BRANCH, 474)


ASSIGNMENT_HEAD = 'e5e7b8531b28df9dd986bc9a94279d6d36e05fa0'
ASSIGNMENT_MERGE = 'c1db601f617be5c38e56ca4d9bf8a9ac840fc578'
CONSENT_BASE = '2224a2be33a2f147853ceafb4846dff1c9accfd6'
CONSENT_BRANCH = 'integration/switch-consent-2224a2be'
CONSENT_PATCH = '98f25a75fce6359dbe42c4405c2989216b5a546b'
CONSENT_SEAL = 'tests/switch_consent_seal.json'


def consent_identity(head, history, suite, env, event):
    return reviewed_identity(head, history, suite, env, event, CONSENT_BASE, CONSENT_BRANCH, 475)


CONSENT_HEAD = '9be5ebceb57a57ced97a0e978229d99f50a875e9'
CONSENT_MERGE = 'f79bd24e089220ba221487fb79d3a06acf954eca'
PORTS_BASE = '6bb1117775a0648d709de03ae42cdaef813d7cc1'
PORTS_BRANCH = 'integration/provider-ports-6bb11177'
PORTS_PATCH = '7dc9fab464c0fde86a995ba126ebb9b4c1a932a9'
PORTS_SEAL = 'tests/provider_ports_seal.json'


def ports_identity(head, history, suite, env, event):
    return reviewed_identity(head, history, suite, env, event, PORTS_BASE, PORTS_BRANCH, 476)


def contact_identity(head, history, suite, env, event):
    return reviewed_identity(head, history, suite, env, event, CONTACT_BASE, CONTACT_BRANCH, 469)


def sandbox_identity(head, history, suite, env, event):
    return reviewed_identity(head, history, suite, env, event, SANDBOX_BASE, SANDBOX_BRANCH, 470)


def reviewed_identity(head, history, suite, env, event, base, branch, expected_number):
    path = commerce_lane(suite, env)
    ref, ci, trigger = env['GITHUB_REF'], env['GITHUB_SHA'], env['GITHUB_EVENT_NAME']
    require(env.get('GITHUB_REPOSITORY_ID') == '1416048207'
            and event['repository']['full_name'] == REPOSITORY
            and event['repository']['id'] == 1416048207
            and env.get('GITHUB_ACTIONS') == 'true', 'Unexpected contact repository')
    if trigger == 'pull_request':
        pr = event['pull_request']
        number = event['number']
        source = pr['head']['sha']
        require(path != DIAGNOSTIC and type(number) is int and number == expected_number
                and number == pr['number'] and ref == f'refs/pull/{number}/merge'
                and pr['state'] == 'open' and pr['merged'] is False
                and env.get('GITHUB_HEAD_REF') == pr['head']['ref'] == branch
                and env.get('GITHUB_BASE_REF') == pr['base']['ref'] == 'main'
                and pr['base']['sha'] == base
                and all(pr[side]['repo']['full_name'] == REPOSITORY
                        and pr[side]['repo']['id'] == 1416048207 for side in ('base', 'head'))
                and ci not in (base, source, CONTACT_OPEN, CONTACT_OPEN_MERGE),
                'Unexpected contact PR payload')
        # The webhook snapshot may precede GitHub's merge computation.
        # Authenticate the transition, never use that snapshot for checkout.
        if base in (SANDBOX_BASE, CANCEL_BASE, STANDALONE_BASE, LIFECYCLE_BASE, ASSIGNMENT_BASE, CONSENT_BASE, PORTS_BASE):
            require(event['action'] == 'opened' and env.get('GITHUB_REF_NAME') == f'{expected_number}/merge'
                    and env.get('GITHUB_REF_TYPE') == 'branch'
                    and ci not in (CONTACT_HEAD, CONTACT_MERGE)
                    and (base not in (CANCEL_BASE, STANDALONE_BASE, LIFECYCLE_BASE, ASSIGNMENT_BASE, CONSENT_BASE, PORTS_BASE) or ci not in (SANDBOX_HEAD, SANDBOX_MERGE))
                    and (base not in (STANDALONE_BASE, LIFECYCLE_BASE, ASSIGNMENT_BASE, CONSENT_BASE, PORTS_BASE) or ci not in (CANCEL_HEAD, CANCEL_MERGE))
                    and (base not in (LIFECYCLE_BASE, ASSIGNMENT_BASE, CONSENT_BASE, PORTS_BASE) or ci not in (STANDALONE_HEAD, STANDALONE_MERGE))
                    and (base not in (ASSIGNMENT_BASE, CONSENT_BASE, PORTS_BASE) or ci not in (LIFECYCLE_HEAD, LIFECYCLE_MERGE))
                    and (base not in (CONSENT_BASE, PORTS_BASE) or ci not in (ASSIGNMENT_HEAD, ASSIGNMENT_MERGE))
                    and (base != PORTS_BASE or ci not in (CONSENT_HEAD, CONSENT_MERGE))
                    and pr['merge_commit_sha'] in (None, ci), 'Unexpected sandbox opening event')
        else:
            require(event['action'] == 'synchronize' and event['before'] == CONTACT_OPEN
                    and event['after'] == source and source != CONTACT_OPEN
                    and env.get('GITHUB_REF_NAME') == '469/merge'
                    and env.get('GITHUB_REF_TYPE') == 'branch',
                    'Unexpected contact synchronization source or ref')
            require(pr['merge_commit_sha'] in (None, CONTACT_OPEN_MERGE, ci),
                    'Unexpected contact merge snapshot')
        if path == ACCOUNT:
            require(head == source and len(history) == 1, 'Expected contact PR source')
        else:
            require(head == ci and history == [base, source], 'Expected contact PR merge')
        expected = source
    else:
        require(trigger in ('push', 'workflow_dispatch') and head == ci
                and not env.get('GITHUB_HEAD_REF') and not env.get('GITHUB_BASE_REF')
                and event['ref'] == ref, 'Unexpected contact event')
        if ref == 'refs/heads/main':
            require(len(history) == 2 and history[0] == base, 'Unexpected contact merge')
            source = history[1]
            if trigger == 'push':
                require(event['before'] == base and event['after'] == head
                        and event['forced'] is False, 'Unexpected contact push')
        else:
            require(trigger == 'workflow_dispatch' and ref == 'refs/heads/' + branch
                    and len(history) == 1 and path in (APPLICATION, ACCOUNT, DIAGNOSTIC),
                    'Unexpected contact dispatch')
            source = head
        expected = head
    require((not env.get('CWP_SOURCE_SHA')) if path == CONSOLIDATION
            else env.get('CWP_SOURCE_SHA') == expected, 'Unexpected contact workflow source')
    return source


def commerce_lane(suite, env):
    ref = env.get('GITHUB_REF')
    job = env.get('GITHUB_JOB')
    workflow = env.get('GITHUB_WORKFLOW_REF')
    ci = env.get('GITHUB_SHA', '')
    trigger = env.get('GITHUB_EVENT_NAME')
    lanes = {
        (APPLICATION, 'composition'): {COMPOSITION},
        (APPLICATION, 'build'): {HELPERS},
        (DIAGNOSTIC, 'build'): {HELPERS},
        (ACCOUNT, 'source'): ACCOUNT_SCRIPTS | INTEGRATION_SCRIPTS | {HELPERS},
        (CONSOLIDATION, 'portable'): {HELPERS},
        (CONSOLIDATION, 'checkout-current'): {BILLING},
    }
    matches = [path for (path, name), scripts in lanes.items()
               if job == name and suite in scripts and workflow == f'{REPOSITORY}/{path}@{ref}']
    require(len(matches) == 1 and env.get('GITHUB_REPOSITORY') == REPOSITORY
            and re.fullmatch('[0-9a-f]{40}', ci) and env.get('GITHUB_WORKFLOW_SHA') == ci,
            'Unexpected commerce workflow, job or commit')
    return matches[0]


def commerce_identity(head, history, suite, env, event):
    ref, ci, trigger = env['GITHUB_REF'], env['GITHUB_SHA'], env['GITHUB_EVENT_NAME']
    path = commerce_lane(suite, env)
    if trigger == 'pull_request':
        pr = event['pull_request']
        number = event['number']
        source = pr['head']['sha']
        require(path != DIAGNOSTIC and type(number) is int and number > 467
                and pr['number'] == number and ref == f'refs/pull/{number}/merge'
                and env.get('GITHUB_BASE_REF') == pr['base']['ref'] == 'main'
                and env.get('GITHUB_HEAD_REF') == pr['head']['ref'] == SUCCESSOR
                and pr['base']['sha'] == MERGED
                and all(pr[side]['repo']['full_name'] == REPOSITORY for side in ('head', 'base')),
                'Unexpected commerce PR payload')
        # The synchronize webhook snapshot can precede creation of the new
        # merge. Only the exact transition from the reviewed predecessor
        # can carry its old merge ID or null. Never check out that value.
        snapshot = pr['merge_commit_sha']
        require(ci not in {MERGED, REGISTRY_HEAD, REGISTRY_PR_MERGE, EVENT_HEAD, EVENT_PR_MERGE, CLOUD_BASE, CLOUD_BASE_MERGE, CLOUD_HEAD, CLOUD_PR_MERGE, AUTH_HEAD, AUTH_PR_MERGE, source},
                'Invalid or superseded commerce merge')
        if snapshot != ci or event.get('action') == 'synchronize':
            require(env.get('GITHUB_REPOSITORY_ID') == '1416048207'
                    and event['repository']['full_name'] == REPOSITORY
                    and event['repository']['id'] == pr['base']['repo']['id']
                    == pr['head']['repo']['id'] == 1416048207,
                    'Unexpected commerce synchronize repository')
            require(pr.get('state') == 'open' and pr.get('merged') is False,
                    'Expected an open unmerged commerce PR')
            require(number == 468 and event.get('action') == 'synchronize'
                    and event.get('before') == AUTH_HEAD
                    and event.get('after') == source and source != AUTH_HEAD
                    and (snapshot is None or snapshot in (AUTH_PR_MERGE, ci))
                    and env.get('GITHUB_REF_NAME') == '468/merge'
                    and env.get('GITHUB_REF_TYPE') == 'branch'
                    and env.get('GITHUB_ACTIONS') == 'true',
                    'Unexpected commerce synchronize transition')
        if path == ACCOUNT:
            require(len(history) == 1 and source == head and ci != head, 'Account requires the exact PR head')
        else:
            require(history == [MERGED, source] and ci == head, 'Expected the exact PR merge')
        expected = source
    else:
        require(trigger in {'push', 'workflow_dispatch'} and not env.get('GITHUB_BASE_REF')
                and not env.get('GITHUB_HEAD_REF') and head == ci, 'Unexpected commerce event')
        if ref == 'refs/heads/main':
            require(len(history) == 2 and history[0] == MERGED, 'Unexpected main integration')
            source = history[1]
            if trigger == 'push':
                require(event['before'] == MERGED and event['after'] == head
                        and event['ref'] == ref and not event['forced'], 'Unexpected main push payload')
        else:
            require(trigger == 'workflow_dispatch' and ref == 'refs/heads/' + SUCCESSOR
                    and len(history) == 1 and path in {APPLICATION, ACCOUNT, DIAGNOSTIC},
                    'Unexpected commerce branch dispatch')
            source = head
        expected = head
    require((not env.get('CWP_SOURCE_SHA')) if path == CONSOLIDATION
            else env.get('CWP_SOURCE_SHA') == expected, 'Unexpected commerce workflow source')
    return source


PROVIDER_FIXTURES = (
    'tests/provider_workspace_fixture.php',
    'tests/provider_workspace_browser.py',
    'tests/provider_workspace_render.py',
)


def verify_provider_inputs(base, candidate):
    """Only the three reviewed digest substitutions may differ in the verifier."""
    verifier = 'tests/combined_source_composition.py'
    manifest = 'docs/COMBINED_SOURCE_COMPOSITION_20261102.json'
    historical, current = strict_json(base(manifest)), strict_json(candidate(manifest))
    original, updated = base(verifier), candidate(verifier)
    digest = lambda raw: hashlib.sha256(raw).hexdigest()
    require(current['verifier_sha256'] == digest(updated)
            and historical['verifier_sha256'] == digest(original), 'Unbound composition verifier')
    current['verifier_sha256'] = historical['verifier_sha256']
    for path in PROVIDER_FIXTURES:
        prior = historical['integration_repairs'][path]
        row = current['integration_repairs'][path]
        raw = candidate(path)
        old = base(path)
        require(digest(raw) == row['current_sha256'] and digest(old) == prior['current_sha256']
                and row['edits'][:len(prior['edits'])] == prior['edits'], 'Provider fixture history changed')
        before, after = digest(old).encode(), digest(raw).encode()
        require(before != after and original.count(before) == updated.count(after) == 1,
                'Provider fixture digest is missing or ambiguous')
        updated = updated.replace(after, before)
        text = raw.decode('utf-8')
        for a, b in reversed(row['edits'][len(prior['edits']):]):
            require(text.count(b) == 1, 'Provider fixture edit is ambiguous')
            text = text.replace(b, a)
        require(text.encode('utf-8') == old, 'Provider fixture did not reproduce the anchor')
        row['edits'] = prior['edits']
        row['current_sha256'] = prior['current_sha256']
    require(current == historical and updated == original,
            'Unexpected composition manifest or verifier change')


def commerce_checkout(root, suite):
    proof.pin_head(root)
    head = sha(root, 'HEAD')
    proof.ensure_history(root)
    proof.pin_head(root)
    require(sha(root, COMMERCE_SOURCE + '^{tree}') == COMMERCE_TREE
            and sha(root, COMMERCE_BASE + '^{tree}') == COMMERCE_BASE_TREE,
            'Combined commerce source tree changed')
    source = ports_identity(head, parents(root, head), suite, os.environ,
                               strict_json(Path(os.environ['GITHUB_EVENT_PATH']).read_bytes()))
    if os.environ['GITHUB_EVENT_NAME'] == 'pull_request' and head == source:
        # Account checks out the sealed source. Validate the runner's merge
        # object as well whenever full history includes the synthetic ref.
        ci = os.environ['GITHUB_SHA']
        kind = subprocess.check_output(['git', '--no-replace-objects', 'cat-file', '--batch-check'],
                                       input=(ci + '\n').encode(), cwd=root).decode().strip()
        if kind != ci + ' missing':
            require(kind.startswith(ci + ' commit ') and parents(root, ci) == [PORTS_BASE, source]
                    and sha(root, ci + '^{tree}') == sha(root, source + '^{tree}'),
                    'Unexpected Account merge parents or tree')
    require(sha(root, source + '^{tree}') == sha(root, head + '^{tree}')
            and parents(root, MERGED) == [LANDED, COMMERCE_BASE]
            and sha(root, MERGED + '^{tree}') == COMMERCE_BASE_TREE
            and parents(root, JOIN) == [MERGED, HELD]
            and sha(root, JOIN + '^{tree}') == sha(root, HELD + '^{tree}'),
            'Unexpected integration tree or parent order')
    revision = COMMERCE_SOURCE
    for _ in range(4):
        history = parents(root, revision)
        require(len(history) == 1, 'Unexpected recovery topology')
        revision = history[0]
    require(revision == JOIN, 'Recovery join changed')
    revision = HELD
    for _ in range(69):
        history = parents(root, revision)
        require(len(history) == 1, 'Unexpected combined commerce topology')
        revision = history[0]
    require(revision == COMMERCE_BASE, 'Combined commerce baseline changed')
    validate_proof_step(root, COMMERCE_HEAD, COMMERCE_SOURCE, COMMERCE_SEAL, {'A\t' + COMMERCE_TEST})
    validate_proof_step(root, REGISTRY_HEAD, COMMERCE_HEAD, REGISTRY_SEAL, {'M\t' + path for path in REGISTRY_PROOFS})
    validate_proof_step(root, EVENT_HEAD, REGISTRY_HEAD, EVENT_SEAL, {'M\t' + COMMERCE_TEST})
    validate_proof_step(root, CLOUD_BASE, EVENT_HEAD, COMMERCE_REVISION_SEAL,
                        {'M\t' + COMMERCE_TEST, 'M\t' + REVISION_CONTRACT})
    prior = git(root, 'cat-file', 'blob', EVENT_HEAD + ':' + REVISION_CONTRACT)
    old_css = b'371c53769d097f7ab0aa5a1fb3b7ebde93e01a933ed6cc8031c6cdb1721f8db7'
    new_css = b'c22afb160692b38a5b5489ab49bf336b165577a380e204d623a5170963ffd216'
    require(prior.count(old_css) == 1
            and hashlib.sha256(proof.actual_ordinary(root, 'site/assets/css/admin.css')).hexdigest().encode() == new_css
            and proof.actual_ordinary(root, REVISION_CONTRACT) == prior.replace(old_css, new_css),
            'Expected only the reviewed Studio CSS digest correction')
    validate_proof_step(root, CLOUD_HEAD, CLOUD_BASE, CLOUD_PROOF_SEAL,
                        {'M\t' + COMMERCE_TEST, 'M\t' + CLOUD_FOCUS_TEST})
    require(hashlib.sha256(proof.actual_ordinary(root, CLOUD_FOCUS_TEST)).hexdigest() == CLOUD_FOCUS_DIGEST,
            'Unexpected focused cloud test modification')
    require(parents(root, AUTH_PATCH) == [CLOUD_HEAD]
            and sha(root, AUTH_PATCH + '^{tree}') == AUTH_PATCH_TREE
            and changes(root, CLOUD_HEAD, AUTH_PATCH) == {'M\t' + p for p in AUTH_PATCH_FILES},
            'Unexpected owner authentication patch or parent')
    validate_proof_step(root, AUTH_HEAD, AUTH_PATCH, AUTH_PATCH_SEAL, {'M\t' + COMMERCE_TEST})
    require(parents(root, CONTACT_BASE) == [MERGED, HEALTH_HEAD]
            and sha(root, CONTACT_BASE + '^{tree}') == sha(root, HEALTH_HEAD + '^{tree}')
            == '02482a56b80c3e01aa1227a3109301e9933b6cad'
            and parents(root, CONTACT_TEST) == [CONTACT_BASE]
            and parents(root, CONTACT_RECEIPTS) == [CONTACT_TEST]
            and sha(root, CONTACT_RECEIPTS + '^{tree}') == 'ec6f20b94b856c14006f200846c98f9e48016364'
            and changes(root, CONTACT_BASE, CONTACT_RECEIPTS) == {
                'M\t.github/workflows/software-product-model-native.yml',
                'M\ttests/software_product_model_native.php', 'M\ttests/software_overlap_browser.py'},
            'Unexpected contact regression or predecessor')
    require(parents(root, SANDBOX_BASE) == [CONTACT_BASE, CONTACT_HEAD]
            and sha(root, SANDBOX_BASE + '^{tree}') == sha(root, CONTACT_HEAD + '^{tree}')
            == '7b85ca37a3d1500142081438e7a5e6e324c678e5'
            and parents(root, '5151b922d820f2e4ede163c465c01a92c880c8d4') == [SANDBOX_BASE]
            and parents(root, SANDBOX_PATCH) == ['e6f77d8d2d14d9a7c31671ab2ac3401dc0d6ab9f']
            and parents(root, 'e6f77d8d2d14d9a7c31671ab2ac3401dc0d6ab9f') == ['5151b922d820f2e4ede163c465c01a92c880c8d4']
            and sha(root, SANDBOX_PATCH + '^{tree}') == '9529d8a54dc7ac1f20f875880e7689a5e2f5559e'
            and changes(root, SANDBOX_BASE, SANDBOX_PATCH) == {
                'M\t.github/workflows/software-authorize-sandbox.yml',
                'M\ttests/software_anet_sandbox_acceptance.py', 'M\ttests/anet_sandbox_runtime_contract.py',
                'M\ttests/sandbox_workflow_contract.py'}, 'Unexpected sandbox diagnostic source')
    require(parents(root, CANCEL_BASE) == [SANDBOX_BASE, SANDBOX_HEAD]
            and sha(root, CANCEL_BASE + '^{tree}') == sha(root, SANDBOX_HEAD + '^{tree}')
            == '04871c6cd9444d805d10db2fc14b242077f83e73'
            and parents(root, '410ea205c51308ef5058f85ead57540b5eb820bf') == [CANCEL_BASE]
            and parents(root, '3606e88954dd7049fc99c0ef4685ab3b2b02b98d') == ['410ea205c51308ef5058f85ead57540b5eb820bf']
            and parents(root, CANCEL_PATCH) == ['3606e88954dd7049fc99c0ef4685ab3b2b02b98d']
            and sha(root, CANCEL_PATCH + '^{tree}') == 'bfe997350a4025d18384e4f19440ec0a1ca21e55'
            and changes(root, CANCEL_BASE, CANCEL_PATCH) == {
                'M\t.github/workflows/software-product-model-native.yml',
                'M\tsite/admin/controllers/studio.php',
                'M\tsite/admin/views/studio/licenses.php',
                'M\tsite/admin/views/studio/subscription_lists.php',
                'M\tsite/app/billing/software_subscription_cancel.php',
                'M\tsite/app/billing/software_subscription_original.php',
                'M\tsite/install/inventory.generated.php',
                'M\ttests/software_commerce_authority_boundaries.php',
                'M\ttests/software_commerce_native.php',
                'M\ttests/subscription_review_browser.py',
                'M\ttests/subscription_review_fixture.php'},
            'Unexpected cancellation recovery source or predecessor')
    require(parents(root, STANDALONE_BASE) == [CANCEL_BASE, CANCEL_HEAD]
            and sha(root, STANDALONE_BASE + '^{tree}') == sha(root, CANCEL_HEAD + '^{tree}')
            == '89e0ec6cbaff19cb331584dd9583bbb58d509088'
            and parents(root, '0877fac14a08c43ba30d5bb127d90f868e792955') == [STANDALONE_BASE]
            and parents(root, '80a10a0d9d700260de4ff45bf743503a2371e079') == ['0877fac14a08c43ba30d5bb127d90f868e792955']
            and parents(root, 'e188f68b512e6a9594d8ac4c73f73941b5c1e306') == ['80a10a0d9d700260de4ff45bf743503a2371e079']
            and parents(root, STANDALONE_PATCH) == ['e188f68b512e6a9594d8ac4c73f73941b5c1e306']
            and sha(root, STANDALONE_PATCH + '^{tree}') == '050834fffd2d5ba9d5838e9a25ea1e3cbcb3980c'
            and changes(root, STANDALONE_BASE, STANDALONE_PATCH) == {
                'M\t.github/workflows/software-product-model-native.yml',
                'M\tsite/app/billing/software_charge_guard.php',
                'M\tsite/app/billing/software_orders.php',
                'M\tsite/app/licenses/software_plan_switch_client.php',
                'M\tsite/app/licenses/software_plan_switch_owner.php',
                'M\tsite/install/inventory.generated.php',
                'M\ttests/software_commerce_native.php',
                'M\ttests/software_overlap_browser.py',
                'M\ttests/software_plan_switch_setup_native.php',
                'M\ttests/software_product_model_native.php'},
            'Unexpected standalone overlap source or predecessor')
    require(parents(root, LIFECYCLE_BASE) == [STANDALONE_BASE, STANDALONE_HEAD]
            and sha(root, LIFECYCLE_BASE + '^{tree}') == sha(root, STANDALONE_HEAD + '^{tree}')
            == '352766b82eda2de409b77308cf44fa8a7143a259'
            and parents(root, '00870eb0292042f3ed07dcc4744969acaa9bb468') == [LIFECYCLE_BASE]
            and parents(root, LIFECYCLE_PATCH) == ['00870eb0292042f3ed07dcc4744969acaa9bb468']
            and sha(root, LIFECYCLE_PATCH + '^{tree}') == '2b751073cc64e75fe4a641e156f61ac1cd5e2ccf'
            and changes(root, LIFECYCLE_BASE, LIFECYCLE_PATCH) == {
                'M\t.github/workflows/software-product-model-native.yml',
                'M\tsite/admin/controllers/catalog.php',
                'A\tsite/app/licenses/software_catalog_lifecycle.php',
                'M\tsite/app/licenses/software_onboarding.php',
                'M\tsite/install/inventory.generated.php',
                'M\ttests/software_overlap_browser.py',
                'M\ttests/software_product_model_native.php'},
            'Unexpected software lifecycle source or predecessor')
    require(parents(root, ASSIGNMENT_BASE) == [LIFECYCLE_BASE, LIFECYCLE_HEAD]
            and sha(root, ASSIGNMENT_BASE + '^{tree}') == sha(root, LIFECYCLE_HEAD + '^{tree}')
            == '0675a93da3bc4fad7e9578fb45e7723d3cd1083b'
            and parents(root, '06b165680551b58f583713dc2a4bca7a55e96e7b') == [ASSIGNMENT_BASE]
            and parents(root, '4222a2edb91af0481b040ef6786d3357148e0985') == ['06b165680551b58f583713dc2a4bca7a55e96e7b']
            and parents(root, '79f0bea40b4ccd45eb91691b2fd947b3df57c306') == ['4222a2edb91af0481b040ef6786d3357148e0985']
            and parents(root, ASSIGNMENT_PATCH) == ['79f0bea40b4ccd45eb91691b2fd947b3df57c306']
            and sha(root, ASSIGNMENT_PATCH + '^{tree}') == 'e1d10d32d9e21ed800a3ee74b8fbbb46eb160756'
            and changes(root, ASSIGNMENT_BASE, ASSIGNMENT_PATCH) == {
                'M\t.github/workflows/provider-forwarding.yml',
                'M\t.github/workflows/provider-inventory.yml',
                'M\tsite/admin/views/provider_workspace/services.php',
                'M\tsite/app/providers/inventory.php',
                'M\tsite/install/inventory.generated.php',
                'A\ttests/provider_inventory_assignment_browser.py',
                'M\ttests/provider_inventory_upgrade_native.php'},
            'Unexpected hosting assignment source or predecessor')
    require(parents(root, CONSENT_BASE) == [ASSIGNMENT_BASE, ASSIGNMENT_HEAD]
            and sha(root, CONSENT_BASE + '^{tree}') == sha(root, ASSIGNMENT_HEAD + '^{tree}')
            == '5b65c24d3825d5603cb766963eb49866800d3f70'
            and parents(root, '1cfba843121d832ea770f567faf066ffb941ea51') == [CONSENT_BASE]
            and parents(root, CONSENT_PATCH) == ['1cfba843121d832ea770f567faf066ffb941ea51']
            and sha(root, CONSENT_PATCH + '^{tree}') == 'ca22d4ff7d748a7359fe6a306e213bf3c3ca9d92'
            and changes(root, CONSENT_BASE, CONSENT_PATCH) == {
                'M\tdocs/SOFTWARE_PLAN_SWITCHING.md',
                'M\tsite/admin/views/studio/software_switch.php',
                'M\tsite/app/licenses/software_plan_switch_owner.php',
                'M\tsite/install/inventory.generated.php',
                'M\ttests/software_plan_switch_setup_native.php',
                'M\ttests/subscription_review_browser.py'},
            'Unexpected switch consent source or predecessor')
    require(parents(root, PORTS_BASE) == [CONSENT_BASE, CONSENT_HEAD]
            and sha(root, PORTS_BASE + '^{tree}') == sha(root, CONSENT_HEAD + '^{tree}')
            == '3b5bfb4b0be1450e0fbc0631418457d7803254cd'
            and parents(root, PORTS_PATCH) == [PORTS_BASE]
            and sha(root, PORTS_PATCH + '^{tree}') == '30696408ef7e58023f8489a7226c32743e23c277'
            and changes(root, PORTS_BASE, PORTS_PATCH) == {
                'M\t.github/workflows/provider-cloud-providers.yml',
                'M\t.github/workflows/provider-cloud-sites.yml',
                'M\t.github/workflows/provider-directory-listing-controls.yml',
                'M\t.github/workflows/provider-directory-listing.yml',
                'M\t.github/workflows/provider-domain-search.yml',
                'M\t.github/workflows/provider-operations.yml',
                'M\t.github/workflows/provider-package-force-ssl.yml',
                'M\t.github/workflows/provider-package-php.yml',
                'M\t.github/workflows/provider-package-wordpress-installed.yml',
                'M\t.github/workflows/provider-registration-periods.yml',
                'M\t.github/workflows/provider-schedule.yml'},
            'Unexpected provider service port source or predecessor')
    validate_proof_step(root, source, PORTS_PATCH, PORTS_SEAL, {'M\t' + COMMERCE_TEST})
    validate_proof_step(root, CONSENT_HEAD, CONSENT_PATCH, CONSENT_SEAL, {'M\t' + COMMERCE_TEST})
    validate_proof_step(root, ASSIGNMENT_HEAD, ASSIGNMENT_PATCH, ASSIGNMENT_SEAL, {'M\t' + COMMERCE_TEST})
    validate_proof_step(root, LIFECYCLE_HEAD, LIFECYCLE_PATCH, LIFECYCLE_SEAL, {'M\t' + COMMERCE_TEST})
    validate_proof_step(root, STANDALONE_HEAD, STANDALONE_PATCH, STANDALONE_SEAL, {'M\t' + COMMERCE_TEST})
    validate_proof_step(root, CANCEL_HEAD, CANCEL_PATCH, CANCEL_SEAL, {'M\t' + COMMERCE_TEST})
    validate_proof_step(root, SANDBOX_HEAD, SANDBOX_PATCH, SANDBOX_SEAL, {'M\t' + COMMERCE_TEST})
    validate_proof_step(root, CONTACT_HEAD, CONTACT_OPEN, CONTACT_SYNC_SEAL, {'M\t' + COMMERCE_TEST})
    validate_proof_step(root, CONTACT_OPEN, CONTACT_RECEIPTS, CONTACT_SEAL, {'M\t' + COMMERCE_TEST})
    validate_proof_step(root, HEALTH_HEAD, AUTH_HEAD, HEALTH_MODULE_SEAL,
                        {'M\t' + COMMERCE_TEST, 'M\t' + HEALTH_MODULE_TEST})
    health = proof.actual_ordinary(root, HEALTH_MODULE_TEST)
    original = git(root, 'cat-file', 'blob', AUTH_HEAD + ':' + HEALTH_MODULE_TEST)
    marker = b'function health_contract_function_body('
    require(hashlib.sha256(health).hexdigest() == HEALTH_MODULE_DIGEST
            and original.count(marker) == health.count(marker) == 1
            and health.startswith(original.split(marker)[0])
            and health.split(marker)[1] == original.split(marker)[1],
            'Notification contract must retain every original check')
    for path, digest in REGISTRY_PROOFS.items():
        require(hashlib.sha256(proof.actual_ordinary(root, path)).hexdigest() == digest,
                'Registry acceptance proof changed: ' + path)
    entries = proof.entries(root, head)
    require(proof.raw_current_index_entries(root) == entries
            and proof.actual_paths(root, set(entries)) == set(entries) - proof.NARRATIVES
            and proof.worktree_blob_oids(root, entries) == {p: v[1] for p, v in entries.items()}
            and (os.name == 'nt' or all(proof.mode(root, p) == v[0] for p, v in entries.items())),
            'Combined commerce working source, modes or index changed')
    delta = changes(root, COMMERCE_BASE, COMMERCE_SOURCE)
    require(len(delta) == 222 and sum(row.startswith('A\t') for row in delta) == 109,
            'Combined commerce source delta changed')
    for row in delta | changes(root, COMMERCE_SOURCE, head):
        status, path = row.split('\t')
        require(status in {'A', 'M'} and entries[path][0] == '100644'
                and proof.actual_ordinary(root, path) == git(root, 'cat-file', 'blob', head + ':' + path),
                'Combined commerce file changed: ' + path)
    verify_provider_inputs(lambda path: git(root, 'cat-file', 'blob', COMMERCE_BASE + ':' + path),
                           lambda path: proof.actual_ordinary(root, path))
    for path in (APPLICATION, ACCOUNT, DIAGNOSTIC, CONSOLIDATION, COMPOSITION, HELPERS, DISPATCH_TEST, BILLING, *ACCOUNT_SCRIPTS, *INTEGRATION_SCRIPTS):
        require(proof.actual_ordinary(root, path) == git(root, 'cat-file', 'blob', COMMERCE_BASE + ':' + path),
                'Retained Application input changed: ' + path)
    proof.pin_head(root)
    return head


def application_envelope(root, suite):
    if not (root / COMMERCE_SEAL).exists():
        return validate_envelope(root, suite)
    before = commerce_checkout(root, suite)
    with tempfile.TemporaryDirectory(prefix='cwp-commerce-proof-') as directory:
        anchor = Path(directory).resolve() / 'anchor'
        git(root, '-c', 'core.longpaths=true', '-c', 'core.autocrlf=false',
            'worktree', 'add', '--detach', str(anchor), COMMERCE_BASE)
        try:
            require(validate_envelope(anchor, suite, commerce_root=root) == COMMERCE_BASE,
                    'Historical dispatch source validation failed')
        finally:
            require(anchor.parent == Path(directory).resolve() and anchor.name == 'anchor',
                    'Unexpected historical commerce worktree')
            git(root, '-c', 'core.longpaths=true', 'worktree', 'remove', '--force', str(anchor))
    require(commerce_checkout(root, suite) == before, 'Combined checkout changed during verification')
    return before


def validate_envelope(root, suite=None, *, commerce_root=None):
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
    if commerce_root is None:
        source = checkout_source(root, head, repair=True, suite=suite)
    else:
        commerce_checkout(commerce_root, suite)
        require(root.resolve() != commerce_root.resolve() and head == COMMERCE_BASE
                and sha(root, 'HEAD^{tree}') == COMMERCE_BASE_TREE,
                'Unexpected historical Application checkout')
        source = head
    validate_repair(root, source)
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
    validate_proof_step(root, MAIL_BASE, NAVIGATION_PARENT, NAVIGATION_SEAL,
                        {'M\t' + NAVIGATION_CASE})
    validate_proof_step(root, CORRECTIONS_BASE, MAIL_BASE, MAIL_SEAL, {'M\t' + path for path in MAIL_FILES})
    require(sha(root, INTEGRATION_BASE + '^{tree}') == INTEGRATION_TREE,
            'The integrated candidate must retain the exact reviewed licensing tree')
    git(root, 'merge-base', '--is-ancestor', OFFICIAL_PARENT, INTEGRATION_BASE)
    require(sha(root, ISSUE_BASE + '^{tree}') == ISSUE_TREE, 'Unexpected suspended enrollment tree')
    require(sha(root, DURATION_BASE + '^{tree}') == DURATION_TREE,
            'Unexpected licensing summary tree')
    validate_proof_step(root, LANDED_SOURCE, DURATION_BASE, DURATION_SEAL,
                        {'M\t' + APPLICATION, 'M\t' + ACCOUNT_CONTRACT})
    require(proof.digest(proof.actual_ordinary(root, ACCOUNT_CONTRACT)) == DURATION_CONTRACT_SHA256,
            'Unexpected native/browser duration contract')
    validate_licensing_summary(root, DURATION_BASE)
    validate_webhook_hold(root, SUMMARY_BASE)
    validate_legacy_hold(root, WEBHOOK_HOLD_BASE)
    validate_proof_step(root, LEGACY_HOLD_BASE, ISSUE_BASE, ISSUE_SEAL, {'M\t' + NAVIGATION_CASE})
    require(proof.digest(git(root, 'cat-file', 'blob', SUMMARY_BASE + ':' + NAVIGATION_CASE)) == ISSUE_DIGEST,
            'Issuance redirect check differs from the reviewed source')
    validate_suspended_enrollment(root, ISSUE_BASE)
    validate_billing_hold(root, READBACK_BASE)
    validate_proof_step(root, HOLD_BASE, INTEGRATION_BASE, OFFICIAL_SEAL,
                        {'M\ttests/recovery_pr_proof_test.py'})
    validate_licensing_actions(root, INTEGRATION_BASE)
    validate_proof_step(root, ACTIONS_BASE, CORRECTIONS_PROOF_BASE, CORRECTIONS_PROOF_SEAL, set())
    validate_proof_step(root, CORRECTIONS_PROOF_BASE, CORRECTIONS_BASE, CORRECTIONS_SEAL,
                        {'M\t' + path for path in CORRECTIONS_FILES})
    ensure_access_history(root, NOTICE_SOURCE)
    require(sha(root, NOTICE_SOURCE + '^{tree}') == NOTICE_TREE, 'Unexpected installer notice tree')
    for path, expected in CORRECTIONS_FILES.items():
        require(proof.digest(prior_correction(root, path)) == expected,
                'Combined beta.2 correction differs from the reviewed source: ' + path)
    for path in (NOTICE_LAYOUT, 'tests/admin_dashboard_cases.py', NAVIGATION_CASE):
        require(git(root, 'cat-file', 'blob', NOTICE_SOURCE + ':' + path) == prior_correction(root, path),
                'Installer notice or wizard test differs from the reviewed source: ' + path)
    for path, expected in MAIL_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', CORRECTIONS_BASE + ':' + path)) == expected
                and (path in CORRECTIONS_FILES or proof.digest(prior_correction(root, path)) == expected),
                'Mail draft correction differs from the reviewed source: ' + path)
    original = git(root, 'cat-file', 'blob', MAIL_BASE + ':' + MAIL_REPLY)
    previous = b'This draft request was already used for a different message or sender.'
    replacement = b'This draft belongs to a different message or sender. Reopen the message and start a new draft.'
    require(original.count(previous) == 1
            and original.replace(previous, replacement, 1) == proof.actual_ordinary(root, MAIL_REPLY),
            'Only the draft identity guidance may change')
    inventory = 'site/install/inventory.generated.php'
    previous_inventory = git(root, 'cat-file', 'blob', MAIL_BASE + ':' + inventory)
    prior_digest = proof.digest(original).encode()
    require(previous_inventory.count(prior_digest) == 1
            and previous_inventory.replace(prior_digest, MAIL_FILES[MAIL_REPLY].encode(), 1)
            == git(root, 'cat-file', 'blob', CORRECTIONS_BASE + ':' + inventory),
            'Unexpected mail installer change')
    layout = git(root, 'cat-file', 'blob', CORRECTIONS_BASE + ':' + NOTICE_LAYOUT)
    prior_layout = proof.digest(layout).encode()
    layout_digest = CORRECTIONS_FILES[NOTICE_LAYOUT].encode()
    mail_inventory = git(root, 'cat-file', 'blob', CORRECTIONS_BASE + ':' + inventory)
    require(mail_inventory.count(prior_layout) == 1
            and mail_inventory.replace(prior_layout, layout_digest, 1) == prior_correction(root, inventory),
            'Only the installer notice layout digest can change after the mail correction')
    notice_inventory = git(root, 'cat-file', 'blob', NOTICE_SOURCE + ':' + inventory)
    require(notice_inventory.count(prior_digest) == 1
            and notice_inventory.replace(prior_digest, MAIL_FILES[MAIL_REPLY].encode(), 1)
            == prior_correction(root, inventory), 'The two reviewed installer inventories must agree')
    for path, expected in RELEASE_FILES.items():
        retained = git(root, 'cat-file', 'blob', NAVIGATION_PARENT + ':' + path)
        require(proof.digest(retained) == expected,
                'The integrated release parent differs from its reviewed source: ' + path)
        current = NAVIGATION_DIGEST if path == NAVIGATION_CASE else expected
        require(proof.digest(git(root, 'cat-file', 'blob', MAIL_BASE + ':' + path)) == current,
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
    changed_paths.update(set(CORRECTIONS_FILES) | {CORRECTIONS_SEAL, CORRECTIONS_PROOF_SEAL})
    changed_paths.update(set(ACTIONS_FILES) | {ACTIONS_SEAL, OFFICIAL_SEAL})
    changed_paths.update(set(HOLD_FILES) | {HOLD_SEAL})
    changed_paths.update(set(REPAIR_FILES) | {REPAIR_SEAL, DISPATCH_SEAL})
    changed_paths.update({DURATION_SEAL, APPLICATION})
    changed_paths.update(set(SUMMARY_FILES) | {SUMMARY_SEAL})
    changed_paths.update(set(WEBHOOK_HOLD_FILES) | {WEBHOOK_HOLD_SEAL})
    changed_paths.update(set(LEGACY_HOLD_FILES) | {LEGACY_HOLD_SEAL})
    changed_paths.update(set(READBACK_FILES) | {READBACK_SEAL, ISSUE_SEAL})
    changed_paths.update(set(MAIL_FILES) | {MAIL_SEAL})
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
    candidate = git(root, 'cat-file', 'blob', DURATION_BASE + ':' + APPLICATION)
    require(previous.count(NATIVE_ANCHOR) == 1 and NATIVE_EMAIL not in previous
            and candidate == previous.replace(NATIVE_ANCHOR, NATIVE_ANCHOR + NATIVE_EMAIL, 1),
            'Recovery Application workflow may only add the exact native email test')
    ceiling = b'native-to-browser state.\n    timeout-minutes: 240\n    outputs:\n      artifact_id: '
    require(candidate.count(ceiling) == 1
            and proof.actual_ordinary(root, APPLICATION)
            == candidate.replace(ceiling, ceiling.replace(b'240', b'360'), 1),
            'Only the native/browser job ceiling may change after the licensing summary')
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
    before = application_envelope(root, suite)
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
    require(application_envelope(root, suite) == before, 'Recovery checkout changed during retained proof')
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
    before = application_envelope(root, suite)
    subprocess.run([sys.executable, '-B', 'tests/recovery_pr_proof_test.py'],
                   cwd=root, check=True)
    if (root / COMMERCE_SEAL).exists():
        subprocess.run([sys.executable, '-B', COMMERCE_TEST], cwd=root, check=True)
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
    require(application_envelope(root, suite) == before, 'Recovery checkout changed during the historical proof')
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
