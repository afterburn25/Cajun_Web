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
PIPELINE_BASE = '243b37d977b616ef00d64581c8d1bbe91f719911'
PIPELINE_SOURCE = 'edbf04407b5b332aa9530f7ff3697959d727b3a5'
PIPELINE_SOURCE_TREE = 'a19a846ea609a39286c06dfb84a6f73d17b42ca5'
PIPELINE_FIX_HEAD = 'cf5f5387271e68b74313b1ea24df8eececf22fbd'
GUIDANCE_BASE = '8b6a242d7210dd791b4f4f2135005b7c52730650'
GUIDANCE_SEAL = 'tests/recovery_pipeline_guidance.json'
GUIDANCE_VIEW = 'site/admin/views/pipeline_setup.php'
GUIDANCE_FILES = {
    '.github/workflows/recovery-staging-dashboard.yml': 'c3da362422be33ac463db99bcb50bd5746c28072fcc41bb921a24418ef5f2a7b',
    'site/admin/views/lead.php': '91a785ce3725192df4e6d542536e52ef04acc3189bb7c84fd824f343a85bf554',
    'site/admin/views/studio/pipeline.php': 'c85f169e8b36997c513f834cffe14e9d5f0fc0c6337456b261816fe05c3704af',
    'site/admin/views/pipeline_setup.php': '0d4681ad87363e9c746f1a2cad49ae6f109523f7b6e9c4c1076a530ff2cf41e7',
    'site/app/marketing/pipeline.php': '8506dcd55dde62f7d1109e7e039650c5c6af41596515a4be470695035e578bae',
    'site/install/inventory.generated.php': '226b8b4b1ca813f4f223578e6f5cc73033f6a258a05522e8e7a3f435228cff0f',
    'tests/admin_dashboard_installed.py': 'c70f4aa8ab9d9b9687e4cd427a8988fe7a623c159ef452f63a2f62b460853983',
    'tests/release_cases.py': 'e2551580557e1dcbc11a0eaefac4a69c53702e94f1a5c86cc113da89711bd3a1',
}
HTTP_BASE = 'a5485f38632b350b1d77d1465667562a9eef3b46'
HTTP_SEAL = 'tests/recovery_pipeline_http.json'
HTTP_FILES = {
    'tests/release_cases.py': 'a27fb69b481746f0dd6d7c3d99126543e7ae41cfef1ebe98c889765a45a72f7e',
    'tests/staff_cases.py': '92ec87933cd630fac0422c5c2d446787e8489418f070e2a51975d62b285e4804',
}
PACKAGE_BASE = 'dde01945f0225d005663ef234ddb12efe84e8a34'
PACKAGE_SEAL = 'tests/recovery_pipeline_package.json'
PACKAGE_FILES = {
    'tests/release_127_upgrade_acceptance.py': 'd2859d5f4ffbf96b8ae1513e5d42e362ecb7d874b582c337012d9a6709958bb7',
    'tests/release_127_upgrade_probe.php': '89954f07d4e10071330a6917b9b0a28fe05b77ad5b76e32b4f80c67faa296430',
    'tests/release_127_upgrade_guards.py': 'd3956632521dd1fe6d9c325bd727585c5913ce2ab35116d93466db9531e7f5b1',
}
PIPELINE_MATRIX_BASE = 'bdb1699e23e03af845dfec381a695cfa548109fb'
PIPELINE_MATRIX_SEAL = 'tests/recovery_pipeline_matrix.json'
PIPELINE_MATRIX = '.github/workflows/recovery-staging-dashboard.yml'
PIPELINE_MATRIX_DIGEST = 'b439c9409c653a9cb2c55c376e7dd493dcc9616f734a9cc5be41be263a7e53b1'
PIPELINE_MIGRATION_BASE = 'dd0db324c1bfd88282d968cf90ab6bc47d9db024'
PIPELINE_MIGRATION_SEAL = 'tests/recovery_pipeline_migration.json'
PIPELINE_MIGRATION = 'site/database/migrations/pipeline_migrate.php'
PIPELINE_MIGRATION_FILES = {
    '.github/workflows/recovery-staging-dashboard.yml': 'a889b1306b52b45fd540832e06a1994ca061d16e1c635f69d191271740affe24',
    'tests/admin_dashboard_installed.py': '480903871a04afcd4351e00f7b8c86a49273b371e5d1c50624637e03d9961f11',
    'site/database/migrations/pipeline_migrate.php': '7f4ec0cf84b1deb0ef114ad86e2847d051d8a6b07dcd75b81ea9d59fe3d79da9',
    'site/install/inventory.generated.php': '1c0e40183f173afa10b7917e9ebf26bc6f34507d2f579f1f67ee6f03d5bc9636',
}
PIPELINE_UPGRADE_BASE = '004a2f6be6f7e36858317c38c3e08b910be70229'
PIPELINE_UPGRADE_SEAL = 'tests/recovery_pipeline_upgrade.json'
PIPELINE_UPGRADE_FILES = {
    '.github/workflows/recovery-staging-dashboard.yml': 'f44063458238bbb9bf10c0577dcf5f9f6ec03ad9781582946c9a00b6232b3d6e',
    'tests/admin_dashboard_installed.py': '90913eb42147e51e48fdf4a20dc8696474f8a622ca63a069abe82af8467c52b9',
    'tests/admin_dashboard_installed_seed.php': '0bdcf42875379e761c17cca73ffdc61cdb6e12dbd9d758ad09a085668ab4116a',
}
PIPELINE_REGISTRY_BASE = '5e7de277c398d90057df5e93c5fa9ab2557a7559'
PIPELINE_REGISTRY_SEAL = 'tests/recovery_pipeline_registry.json'
PIPELINE_REGISTRY = 'tests/database_schema_view_policy.php'
PIPELINE_REGISTRY_DIGEST = '8f17e64285f832d815307dbd5152e86dcd9d9ffcf695d8bd3c092483059624cd'
PIPELINE_CSP_BASE = 'f92ecce8ad3b259616369f52ed314dea77e3e568'
PIPELINE_CSP_SEAL = 'tests/recovery_pipeline_csp.json'
PIPELINE_CSP_DIGEST = '39d9079d0978cb13fa4412a65fe1bc6431920b3fe435d5bb92d797ebe2e98be8'
PIPELINE_CAPTURE_BASE = '5c3908fc669c4763de0e63e26544e7af1820a00d'
PIPELINE_CAPTURE_SEAL = 'tests/recovery_pipeline_capture.json'
PIPELINE_CAPTURE = 'tests/admin_dashboard_installed.py'
PIPELINE_CAPTURE_DIGEST = '2afcd6e90802c8c24875e83d55a809fc839c7ce40f8ef8c1953688cff2c7b7cf'
PIPELINE_TEST_BASE = '2f2763652462d74f261cef527ab80d57f0a10568'
PIPELINE_TEST_SEAL = 'tests/recovery_pipeline_test.json'
PIPELINE_TEST = 'tests/pipeline_native.php'
PIPELINE_TEST_DIGEST = '23d751a35521f2c588f177ac70f40a4ed09bb41b0361c507dec9dfc736f4de29'
PIPELINE_SOURCE_SEAL = 'tests/recovery_pipeline_source.json'
PIPELINE_PREVIOUS = 'ee6017117b7b28cf2c07bcb1e85ccff7a4d60fa8'
PIPELINE_FIX_SEAL = 'tests/recovery_pipeline_fix.json'
PIPELINE_FIX_FILES = {'site/app/marketing/pipeline.php': '43932a17cf4003afc5eb0a9445ec37ff42a91bb7c6ce3410fb3c981afe06d09d', 'site/app/marketing/reviews.php': '3da919d701a0e1b64d8e9f285b49abf1cd5467d3315d44462c838dc3c17da659', 'site/install/inventory.generated.php': '913bcc342ba9456f519694fd4dc3e2ba761d2a4a7e1c9f00088e541a5e360f54', 'tests/pipeline_native.php': '19bc87ccabefddf6baffa34f75ce3475afdb610fc6178eb438ac5baa657d8864'}
PIPELINE_SEAL = 'tests/recovery_pipeline.json'
PIPELINE_ADDED = {'site/includes/foundation/pipeline/PipelineBoard.php', 'site/includes/foundation/pipeline/LeadRecord.php', 'site/app/marketing/pipeline.php', 'site/database/schema/pipeline_schema.php', 'tests/pipeline_native.php', 'site/database/migrations/pipeline_migrate.php', 'site/includes/foundation/pipeline/PipelineStage.php'}
PIPELINE_FILES = {
    '.github/workflows/recovery-staging-dashboard.yml': 'd1cd61dd72abdda609e42bfa162154ec9dd1dd59d0e3b2db34bdc8b9432b63e9',
    'foundation/pipeline/LeadRecord.php': '171f56c04c041253efff7294f29e900ca4164f526432aca36374b8c17281d58c',
    'site/admin/controllers/inquiries.php': 'b8934d5bab8c7b033a5eb90927b7d22d4cf80a0a965ce7d989cfc019b51e3d60',
    'site/admin/controllers/studio.php': 'cd2b403727f795a618318424e18b698cf97b3b7fcb2d6c8f93e254f365fc8948',
    'site/admin/views/lead.php': '9ef02d35186431ff1720f1cd93681e3b6fb58a76ecf5b2a92d11b7aba864a1ae',
    'site/admin/views/studio/pipeline.php': 'c98b7bbc3e5c814818357b7ae6324b50e269e5ad96b11da139306f6160ee76bb',
    'site/app/marketing/pipeline.php': 'e32c0863fabd50288a7e23eeaea8f1196bf9b78aa966c3492683fd8e3166e0a8',
    'site/app/marketing/reviews.php': '20b5365db2a953852d686e029028d0759440df9b48d6bd38fd9e3d5979ac5b4f',
    'site/app/settings/database_schemas.php': 'f1a52762679174e1dfc39ec1a67252478daa46b7852c0d5c1bf5c59fa53ac3d2',
    'site/database/migrations/pipeline_migrate.php': '5dfb1187076dea2a7d3a552eac90a15ceb459f025acd342f68f5794bb7a6c86b',
    'site/database/schema/base.php': 'fb6b709356c7142c0b7a61ef2b0147f57ca53a5518b44bdd297a0db76bd40740',
    'site/database/schema/pipeline_schema.php': 'd74672a7c000ef3215d5ed38bc2437630b4d5483a5d98de134a15643d7ea5508',
    'site/includes/foundation/pipeline/LeadRecord.php': '171f56c04c041253efff7294f29e900ca4164f526432aca36374b8c17281d58c',
    'site/includes/foundation/pipeline/PipelineBoard.php': 'c5e8191f0dde4809bea366574b1e9cd6b1d42269c044c87ad43096a90ca71608',
    'site/includes/foundation/pipeline/PipelineStage.php': '51f294446e795792fa5279efb05afc6af166980d6c6381ebbb375d8f87b36db3',
    'site/install/actions/deploy.php': '08b12e426ef7a8c277f23a0903056eeb3fbd16ffa4e6b5293fe1cc3e611eb57d',
    'site/install/inventory.generated.php': 'f041129bf132992307c2dc872e5ebb85d810a3dd66d0df3622d4b452442c8263',
    'tests/admin_dashboard_installed.py': '819020e6864b2f511b4ed2493981116ff9eff5f331b8fb387a7f1d3143d11b8f',
    'tests/admin_dashboard_installed_seed.php': '64d5b602def9ca455e9753ab32d7e712a8e32402413b674bc3d33c5d1341bfce',
    'tests/database_schema_registry_policy.php': 'c3593d10de8e1fc8cd176b8ecff0d0be764b0b0db4e5ba8ea02f09bd27d56bf0',
    'tests/pipeline_native.php': 'fecfc87bd453ae2d2e62f15186be70f0d96dee71bd4df7df5d05d66355947860',
    'tests/release_cases.py': 'f4f389e6a664b72e06c205dd325ef49bacf6dca8bc030070909e4181b7b4185c',
    'tests/staff_cases.py': '2d1a4f65bad61230d79f64a194a301c69e667376e926613ded2fc8b43b3a1f8f',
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
    require(target in {ACCESS_HEAD, PIPELINE_SOURCE}, 'Unapproved sibling proof commit')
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
                and (path in RELEASE_FILES or git(root, 'cat-file', 'blob', PIPELINE_BASE + ':' + path) == retained)
                and (path in RELEASE_FILES or path in PIPELINE_FILES or proof.actual_ordinary(root, path) == retained),
                'Dashboard differs from hosted accessibility source: ' + path)
    current_css = proof.digest(git(root, 'cat-file', 'blob', PIPELINE_BASE + ':' + css)).encode()
    for path in (inventory, REVISION_CONTRACT):
        original = git(root, 'cat-file', 'blob', REVISION_HEAD + ':' + path)
        require(original.count(after) == 1 and current_css != after
                and git(root, 'cat-file', 'blob', PIPELINE_BASE + ':' + path) == original.replace(after, current_css, 1),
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
    validate_proof_step(root, PIPELINE_BASE, NAVIGATION_PARENT, NAVIGATION_SEAL,
                        {'M\t' + NAVIGATION_CASE})
    validate_proof_step(root, PIPELINE_PREVIOUS, PIPELINE_BASE, PIPELINE_SEAL,
                        {('A' if path in PIPELINE_ADDED else 'M') + '\t' + path
                         for path in PIPELINE_FILES})
    validate_proof_step(root, PIPELINE_TEST_BASE, PIPELINE_FIX_HEAD, PIPELINE_SOURCE_SEAL, set())
    validate_proof_step(root, PIPELINE_CAPTURE_BASE, PIPELINE_TEST_BASE, PIPELINE_TEST_SEAL, {'M\t' + PIPELINE_TEST})
    validate_proof_step(root, PIPELINE_CSP_BASE, PIPELINE_CAPTURE_BASE, PIPELINE_CAPTURE_SEAL, {'M\t' + PIPELINE_CAPTURE})
    validate_proof_step(root, PIPELINE_REGISTRY_BASE, PIPELINE_CSP_BASE, PIPELINE_CSP_SEAL, {'M\t' + PIPELINE_CAPTURE})
    validate_proof_step(root, PIPELINE_UPGRADE_BASE, PIPELINE_REGISTRY_BASE, PIPELINE_REGISTRY_SEAL, {'M\t' + PIPELINE_REGISTRY})
    validate_proof_step(root, PIPELINE_MIGRATION_BASE, PIPELINE_UPGRADE_BASE, PIPELINE_UPGRADE_SEAL,
                        {'M\t' + path for path in PIPELINE_UPGRADE_FILES})
    validate_proof_step(root, PIPELINE_MATRIX_BASE, PIPELINE_MIGRATION_BASE, PIPELINE_MIGRATION_SEAL,
                        {'M\t' + path for path in PIPELINE_MIGRATION_FILES})
    validate_proof_step(root, PACKAGE_BASE, PIPELINE_MATRIX_BASE, PIPELINE_MATRIX_SEAL, {'M\t' + PIPELINE_MATRIX})
    validate_proof_step(root, HTTP_BASE, PACKAGE_BASE, PACKAGE_SEAL,
                        {'M\t' + path for path in PACKAGE_FILES})
    validate_proof_step(root, GUIDANCE_BASE, HTTP_BASE, HTTP_SEAL, {'M\t' + path for path in HTTP_FILES})
    validate_proof_step(root, source, GUIDANCE_BASE, GUIDANCE_SEAL,
                        {('A\t' if path == GUIDANCE_VIEW else 'M\t') + path for path in GUIDANCE_FILES})
    for path, expected in GUIDANCE_FILES.items():
        require(proof.digest(proof.actual_ordinary(root, path)) == expected,
                'Pipeline setup guidance differs from the reviewed source: ' + path)
    for path, expected in HTTP_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', GUIDANCE_BASE + ':' + path)) == expected,
                'Pipeline HTTP qualification differs from the reviewed source: ' + path)
    for path, expected in PACKAGE_FILES.items():
        require(proof.digest(proof.actual_ordinary(root, path)) == expected,
                'Pipeline package qualification differs from the reviewed source: ' + path)
    require(proof.digest(git(root, 'cat-file', 'blob', GUIDANCE_BASE + ':' + PIPELINE_MATRIX))
            == PIPELINE_MATRIX_DIGEST,
            'Pipeline matrix differs from reviewed workflow')
    for path, expected in PIPELINE_MIGRATION_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', PIPELINE_MATRIX_BASE + ':' + path)) == expected
                and (path == PIPELINE_MATRIX
                     or proof.digest(git(root, 'cat-file', 'blob', GUIDANCE_BASE + ':' + path)) == expected),
                'Pipeline migration correction differs from reviewed source: ' + path)
    for path, expected in PIPELINE_UPGRADE_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', PIPELINE_MIGRATION_BASE + ':' + path)) == expected,
                'Pipeline upgrade evidence differs from reviewed source: ' + path)
    require(proof.digest(proof.actual_ordinary(root, PIPELINE_REGISTRY)) == PIPELINE_REGISTRY_DIGEST,
            'Pipeline registry view policy differs from reviewed source')
    require(proof.digest(git(root, 'cat-file', 'blob', PIPELINE_CSP_BASE + ':' + PIPELINE_CAPTURE))
            == PIPELINE_CAPTURE_DIGEST, 'Previous mobile evidence differs from reviewed source')
    require(proof.digest(git(root, 'cat-file', 'blob', PIPELINE_UPGRADE_BASE + ':' + PIPELINE_CAPTURE)) == PIPELINE_CSP_DIGEST,
            'Pipeline mobile evidence differs from reviewed source')
    require(proof.digest(proof.actual_ordinary(root, PIPELINE_TEST)) == PIPELINE_TEST_DIGEST,
            'Pipeline worker cache test differs from reviewed source')
    ensure_access_history(root, PIPELINE_SOURCE)
    require(sha(root, PIPELINE_SOURCE + '^{tree}') == PIPELINE_SOURCE_TREE,
            'Recovered pipeline source tree differs')
    validate_proof_step(root, PIPELINE_FIX_HEAD, PIPELINE_PREVIOUS, PIPELINE_FIX_SEAL,
                        {'M\t' + path for path in PIPELINE_FIX_FILES})
    for path, expected in PIPELINE_FIX_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', PIPELINE_TEST_BASE + ':' + path)) == expected,
                'Pipeline correction differs from reviewed source: ' + path)
    for path, expected in PIPELINE_FILES.items():
        require(proof.digest(git(root, 'cat-file', 'blob', PIPELINE_PREVIOUS + ':' + path)) == expected,
                'Previous pipeline source differs: ' + path)
        expected = PIPELINE_FIX_FILES.get(path, expected)
        if path == PIPELINE_CAPTURE:
            expected = PIPELINE_CSP_DIGEST
        if path == PIPELINE_TEST:
            expected = PIPELINE_TEST_DIGEST
        require(proof.digest(git(root, 'cat-file', 'blob', PIPELINE_UPGRADE_BASE + ':' + path)) == expected,
                'Pipeline qualification differs from the reviewed source: ' + path)
    inventory = 'site/install/inventory.generated.php'
    original = git(root, 'cat-file', 'blob', PIPELINE_BASE + ':' + inventory)
    for path in sorted(PIPELINE_FILES):
        if not path.startswith('site/') or path == inventory:
            continue
        if path in PIPELINE_ADDED:
            require(git(root, 'cat-file', 'blob', PIPELINE_SOURCE + ':' + path)
                    == git(root, 'cat-file', 'blob', PIPELINE_PREVIOUS + ':' + path), 'Recovered pipeline source differs: ' + path)
            continue
        old = proof.digest(git(root, 'cat-file', 'blob', PIPELINE_BASE + ':' + path)).encode()
        require(original.count(old) == 1, 'Missing original pipeline digest: ' + path)
        original = original.replace(old, PIPELINE_FILES[path].encode(), 1)
    for name in ('LeadRecord.php', 'PipelineStage.php', 'PipelineBoard.php'):
        canonical = 'foundation/pipeline/' + name
        require(proof.actual_ordinary(root, canonical) == proof.actual_ordinary(root, 'site/includes/' + canonical),
                'Pipeline model mirror differs: ' + name)
    require(proof.actual_ordinary(root, inventory).splitlines()[:2] == original.splitlines()[:2],
            'Pipeline installer format differs')
    actual = git(root, 'cat-file', 'blob', PIPELINE_PREVIOUS + ':' + inventory)
    updated = actual
    for path, expected in PIPELINE_FIX_FILES.items():
        if path.startswith('site/') and path != inventory:
            old = PIPELINE_FILES[path].encode()
            require(updated.count(old) == 1, 'Missing previous installer digest: ' + path)
            updated = updated.replace(old, expected.encode(), 1)
    require(updated == git(root, 'cat-file', 'blob', PIPELINE_MIGRATION_BASE + ':' + inventory),
            'Unexpected pipeline correction to installer')
    old = PIPELINE_FILES[PIPELINE_MIGRATION].encode()
    require(updated.count(old) == 1
            and updated.replace(old, PIPELINE_MIGRATION_FILES[PIPELINE_MIGRATION].encode(), 1)
            == git(root, 'cat-file', 'blob', GUIDANCE_BASE + ':' + inventory),
            'Only the migration digest may change in the previous inventory')
    previous_inventory = git(root, 'cat-file', 'blob', GUIDANCE_BASE + ':' + inventory)
    revised = previous_inventory
    for path, expected in GUIDANCE_FILES.items():
        if not path.startswith('site/') or path in {inventory, GUIDANCE_VIEW}:
            continue
        prior = proof.digest(git(root, 'cat-file', 'blob', GUIDANCE_BASE + ':' + path)).encode()
        require(revised.count(prior) == 1, 'Missing previous setup guidance digest: ' + path)
        revised = revised.replace(prior, expected.encode(), 1)
    current_inventory = proof.actual_ordinary(root, inventory)
    new_entry = [line for line in current_inventory.splitlines(keepends=True)
                 if GUIDANCE_VIEW[5:].encode() in line]
    require(len(new_entry) == 1 and GUIDANCE_FILES[GUIDANCE_VIEW].encode() in new_entry[0]
            and current_inventory.replace(new_entry[0], b'', 1) == revised,
            'Unexpected pipeline setup installer changes')
    migration = git(root, 'cat-file', 'blob', PIPELINE_MIGRATION_BASE + ':' + PIPELINE_MIGRATION)
    declaration = b"require_once CWP_CODE_ROOT.'/database/schema/pipeline_schema.php';\n\n"
    corrected = proof.actual_ordinary(root, PIPELINE_MIGRATION)
    require(corrected.count(declaration) == 1 and corrected.replace(declaration, b'', 1) == migration,
            'Migration correction must only load the canonical schema')
    additions = [line for line in actual.splitlines(keepends=True) if line not in original.splitlines(keepends=True)]
    require(len(additions) == len(PIPELINE_ADDED) - 1, 'Unexpected installer additions')
    for path in PIPELINE_ADDED:
        if path.startswith('site/'):
            require(any(path[5:].encode() in line and PIPELINE_FILES[path].encode() in line for line in additions),
                    'Missing new pipeline hash: ' + path)
    require(b''.join(line for line in actual.splitlines(keepends=True) if line not in additions) == original,
            'Only the expected pipeline paths may change in the installer')
    for path, expected in RELEASE_FILES.items():
        retained = git(root, 'cat-file', 'blob', NAVIGATION_PARENT + ':' + path)
        require(proof.digest(retained) == expected,
                'The integrated release parent differs from its reviewed source: ' + path)
        current = NAVIGATION_DIGEST if path == NAVIGATION_CASE else expected
        require(proof.digest(git(root, 'cat-file', 'blob', PIPELINE_BASE + ':' + path)) == current
                and (path in PIPELINE_FILES or proof.digest(proof.actual_ordinary(root, path)) == current),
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
    changed_paths.update(set(PACKAGE_FILES) | {PACKAGE_SEAL})
    changed_paths.add(HTTP_SEAL)
    changed_paths.update(set(GUIDANCE_FILES) | {GUIDANCE_SEAL})
    changed_paths.update({PIPELINE_REGISTRY, PIPELINE_REGISTRY_SEAL, PIPELINE_UPGRADE_SEAL, PIPELINE_MIGRATION_SEAL, PIPELINE_MATRIX_SEAL})
    changed_paths.update(set(PIPELINE_FILES) | {PIPELINE_SEAL, PIPELINE_FIX_SEAL, PIPELINE_SOURCE_SEAL, PIPELINE_TEST_SEAL, PIPELINE_CAPTURE_SEAL, PIPELINE_CSP_SEAL})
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
