"""Offline temporary-file regressions for actual CI artifact helpers. No network/DB."""
import argparse
import copy
import hashlib
import importlib.util
import io
import json
import os
import re
import shlex
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import textwrap
from unittest.mock import patch
import zipfile
import combined_source_composition as composition

ROOT = Path(__file__).resolve().parents[1]
PROJECT_PRIVATE_NOTES_BASE = '803705fc76bfce3e0e2dba1125e73267165847a9'
PROJECT_PRIVATE_NOTES_BASE_TREE = '0cf9421972425bd3f54329abba6eece9ecdca917'
PROJECT_PRIVATE_NOTES_SOURCE = '6c6ad4bc0367a048989469b7ae705a4f5fe2e8e6'
PROJECT_PRIVATE_NOTES_SOURCE_TREE = '7d064c6d6410a3c6de8eb92aa42fc369333c12b3'
PROJECT_PRIVATE_NOTES_ARTIFACT_OVERLAYS = frozenset((
    'site/app/settings/database_schemas.php',
    'site/database/schema/base.php',
    'tests/database_schema_registry_policy.php',
    'tests/database_schema_view_policy.php',
))
PROJECT_PRIVATE_NOTES_STATIC_INTAKE_BASE = 'a2fa4a7d98ac7d28852ffc7246c4c32850ff3975'
PROJECT_PRIVATE_NOTES_STATIC_INTAKE_BASE_TREE = 'bacc5f363d3310332c7af5c3857634928295c65b'
PROJECT_PRIVATE_NOTES_STATIC_INTAKE_SOURCE = '171d3174a1a8f4b1369a0829cfcdc8a9c3a508ca'
PROJECT_PRIVATE_NOTES_STATIC_INTAKE_SOURCE_TREE = '0b8f7b33b7579e5841625dab69579e9e5dec7c07'
PROJECT_PRIVATE_NOTES_STATIC_INTAKE_PATH = 'tests/cloud_site_intake_wiring.py'
UX08_STOREFRONT_BASE = '7dd3bbde203603fbda579e0cf1a1a2e24a5e6aab'
UX08_STOREFRONT_BASE_TREE = '3f69190a028d2201e1cb7900434417db1b34ed7d'
UX08_STOREFRONT_SOURCE = 'fa4185d42022b8f6296f358e05976cf2769b4b3c'
UX08_STOREFRONT_SOURCE_TREE = 'b10612dae5e1d8f85d3fee3529b4f3cf9c0d30b3'
UX08_PAYMENT_BASE = 'ebcb7a1e52982c742996e10e2042c69764890fed'
UX08_PAYMENT_BASE_TREE = '7ccd5cd2384b5adecbd66fd98b7719a92a38887e'
UX08_PAYMENT_SOURCE = '7a8537afba765017dbb71d2c2a2f943b2572529a'
UX08_PAYMENT_SOURCE_TREE = '1e5ec17d7d615654ee9537c8f2856f67deedb491'
UX08_PAYMENT_CURRENT_PUBLICATION_BASE = '066f8f5b791acaddadc10a5e2274971c5a11a42f'
UX08_PAYMENT_CURRENT_PUBLICATION_BASE_TREE = '2a49c5e3d0c1f11ce685c5d5b67bb582e03b4ee5'
UX08_PAYMENT_CURRENT_PUBLICATION_SOURCE = '7a9278ecaeb52f8bdedc3abb002ae3db4d02d77f'
UX08_PAYMENT_CURRENT_PUBLICATION_SOURCE_TREE = '8d8c1464167acf31267e413ddba1a43a86eab442'
UX08_PAYMENT_CURRENT_PUBLICATION_PATH = 'tests/hosting_payment_cases.py'
UX08_PAYMENT_FORM_DIAGNOSTIC_BASE = '664ae9caae50d8b3ad90380fb9f19d5359e45aba'
UX08_PAYMENT_FORM_DIAGNOSTIC_BASE_TREE = '6aee69485150129560d5b20f2ad5a51c66409c27'
UX08_PAYMENT_FORM_DIAGNOSTIC_SOURCE = '7924d274d1ac3e34592e2522b8f4679ddc7c5161'
UX08_PAYMENT_FORM_DIAGNOSTIC_SOURCE_TREE = '84322e980292df81182998e1f0ad8a9c521b8434'
UX08_PAYMENT_FORM_DIAGNOSTIC_PATH = 'tests/hosting_payment_cases.py'
UX08_PAYMENT_FORM_LABEL_BASE = 'a561bd7537fc02d8d32968a16b81028b6a7f2571'
UX08_PAYMENT_FORM_LABEL_BASE_TREE = '293611768e9b73902456099efb50c9fe6e266687'
UX08_PAYMENT_FORM_LABEL_SOURCE = '78d37207082ca4d281b718feeca79246a18324a5'
UX08_PAYMENT_FORM_LABEL_SOURCE_TREE = 'f850ffe4438d7cef185a7d1ef4898f9057a9a29a'
UX08_PAYMENT_FORM_LABEL_PATH = 'tests/hosting_payment_cases.py'
UX08_PAYMENT_EXPECTED_DIAGNOSTIC_BASE = '7cf5904d8b8c866921e45853716e2a3164627cf1'
UX08_PAYMENT_EXPECTED_DIAGNOSTIC_BASE_TREE = '7bd3325868715bee98c111e92f58c11bcfb14c66'
UX08_PAYMENT_EXPECTED_DIAGNOSTIC_SOURCE = 'b4f67b6da806e0a4a00934c5aa29235cda68197f'
UX08_PAYMENT_EXPECTED_DIAGNOSTIC_SOURCE_TREE = '7575ca4f7b5802dc69b3cc50db9794432e00703c'
UX08_PAYMENT_EXPECTED_DIAGNOSTIC_PATH = 'tests/hosting_checkout_http_fixture.php'
UX08_PAYMENT_FULFILLMENT_LOCK_BASE = 'deeb28699df09bd3d52c21e3f4c867735b431f54'
UX08_PAYMENT_FULFILLMENT_LOCK_BASE_TREE = '21b2bbf55456c7248360668f68bccdcfca6deb60'
UX08_PAYMENT_FULFILLMENT_LOCK_SOURCE = 'b31974fa6ed2c2993885f6465bedad47898cbf62'
UX08_PAYMENT_FULFILLMENT_LOCK_SOURCE_TREE = '2e83d16b5e6081230bf4107e81a09d6ddd46ff08'
UX08_PAYMENT_FULFILLMENT_LOCK_PATH = 'tests/hosting_checkout_http_fixture.php'
UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_BASE = '3fe8b8375b82640b9f6d2e05260032cc6cbb9b72'
UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_BASE_TREE = '0ce09dc7e16832180eeac4d427d2be6aee9a62c3'
UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_SOURCE = '4a539bdea263e63af30df66f427528c0231022bb'
UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_SOURCE_TREE = 'c069fcd7cf7bb9b4eecdfd94ff4e4abbe54cb98d'
UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_PATH = 'tests/hosting_checkout_http_fixture.php'
UX08_PAYMENT_ARTIFACT_OVERLAYS = frozenset((
    'site/app/settings/database_schemas.php',
    'site/portal/controllers/router.php',
    'tests/database_schema_registry_policy.php',
    'tests/database_schema_view_policy.php',
))
UX08_ARTIFACT_OVERLAYS = frozenset((
    'site/app/clients/public_identity.php',
    'site/app/settings/database_schemas.php',
    'tests/database_schema_registry_policy.php',
    'tests/database_schema_view_policy.php',
    'tests/service_plans_checkout_native.php',
))
spec = importlib.util.spec_from_file_location('acceptance_artifacts', ROOT / 'tools/acceptance_artifacts.py')
a = importlib.util.module_from_spec(spec); spec.loader.exec_module(a)
checks = []


def check(name, condition):
    checks.append({'name': name, 'passed': bool(condition)})
    if not condition: raise AssertionError(name)


def project_private_notes_artifact_predecessor(path, current):
    """Project only the exact reviewed private-note overlays before older source checks."""
    if path not in PROJECT_PRIVATE_NOTES_ARTIFACT_OVERLAYS:
        return current
    source=subprocess.check_output(
        ['git','cat-file','blob',PROJECT_PRIVATE_NOTES_SOURCE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    base=subprocess.check_output(
        ['git','cat-file','blob',PROJECT_PRIVATE_NOTES_BASE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    check('Private project note artifact overlay retains exact commit trees and ancestry '+path,
          subprocess.check_output(['git','rev-parse',PROJECT_PRIVATE_NOTES_BASE+'^{tree}'],cwd=ROOT).decode().strip()
          ==PROJECT_PRIVATE_NOTES_BASE_TREE
          and subprocess.check_output(['git','rev-parse',PROJECT_PRIVATE_NOTES_SOURCE+'^{tree}'],cwd=ROOT).decode().strip()
          ==PROJECT_PRIVATE_NOTES_SOURCE_TREE
          and subprocess.run(['git','merge-base','--is-ancestor',PROJECT_PRIVATE_NOTES_BASE,
                              PROJECT_PRIVATE_NOTES_SOURCE],cwd=ROOT).returncode==0)
    check('Private project note artifact overlay matches its exact reviewed source '+path,current==source)
    return base


def project_mail_reply_forward_artifact_predecessor(path, current):
    """Project exact mail overlays before older acceptance source receipts."""
    return composition.project_mail_reply_forward_source(ROOT, path, current)


def project_private_notes_static_intake_predecessor(path, current):
    """Project only the exact reviewed static-intake proof successor."""
    if path != PROJECT_PRIVATE_NOTES_STATIC_INTAKE_PATH:
        return current
    source=subprocess.check_output(
        ['git','cat-file','blob',PROJECT_PRIVATE_NOTES_STATIC_INTAKE_SOURCE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    base=subprocess.check_output(
        ['git','cat-file','blob',PROJECT_PRIVATE_NOTES_STATIC_INTAKE_BASE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    check('Private project note static-intake overlay retains exact commit trees and ancestry',
          subprocess.check_output(['git','rev-parse',PROJECT_PRIVATE_NOTES_STATIC_INTAKE_BASE+'^{tree}'],cwd=ROOT).decode().strip()
          ==PROJECT_PRIVATE_NOTES_STATIC_INTAKE_BASE_TREE
          and subprocess.check_output(['git','rev-parse',PROJECT_PRIVATE_NOTES_STATIC_INTAKE_SOURCE+'^{tree}'],cwd=ROOT).decode().strip()
          ==PROJECT_PRIVATE_NOTES_STATIC_INTAKE_SOURCE_TREE
          and subprocess.run(['git','merge-base','--is-ancestor',PROJECT_PRIVATE_NOTES_STATIC_INTAKE_BASE,
                              PROJECT_PRIVATE_NOTES_STATIC_INTAKE_SOURCE],cwd=ROOT).returncode==0)
    check('Private project note static-intake overlay matches its exact reviewed source',current==source)
    return base


def ux08_artifact_predecessor(path, current):
    """Project only exact storefront overlays before frozen artifact-source checks."""
    if path in UX08_PAYMENT_ARTIFACT_OVERLAYS:
        source=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_SOURCE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
        base=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_BASE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
        check('UX-08 payment artifact overlay retains exact commit trees and ancestry '+path,
              subprocess.check_output(['git','rev-parse',UX08_PAYMENT_BASE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_BASE_TREE
              and subprocess.check_output(['git','rev-parse',UX08_PAYMENT_SOURCE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_SOURCE_TREE
              and subprocess.run(['git','merge-base','--is-ancestor',UX08_PAYMENT_BASE,UX08_PAYMENT_SOURCE],cwd=ROOT).returncode==0)
        check('UX-08 payment artifact overlay current bytes match exact payment source '+path,current==source)
        current=base
    if path not in UX08_ARTIFACT_OVERLAYS:
        return current
    source=subprocess.check_output(['git','cat-file','blob',UX08_STOREFRONT_SOURCE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    base=subprocess.check_output(['git','cat-file','blob',UX08_STOREFRONT_BASE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    check('UX-08 artifact overlay retains exact commit trees and ancestry '+path,
          subprocess.check_output(['git','rev-parse',UX08_STOREFRONT_BASE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_STOREFRONT_BASE_TREE
          and subprocess.check_output(['git','rev-parse',UX08_STOREFRONT_SOURCE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_STOREFRONT_SOURCE_TREE
          and subprocess.run(['git','merge-base','--is-ancestor',UX08_STOREFRONT_BASE,UX08_STOREFRONT_SOURCE],cwd=ROOT).returncode==0)
    check('UX-08 artifact overlay current bytes match exact storefront source '+path,current==source)
    return base


def ux08_payment_current_publication_predecessor(path, current):
    """Project the reviewed payment-publication overlay before its frozen source check."""
    if path != UX08_PAYMENT_CURRENT_PUBLICATION_PATH:
        return current
    source=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_CURRENT_PUBLICATION_SOURCE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    base=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_CURRENT_PUBLICATION_BASE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    check('UX-08 current payment publication overlay retains exact commit trees and ancestry',
          subprocess.check_output(['git','rev-parse',UX08_PAYMENT_CURRENT_PUBLICATION_BASE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_CURRENT_PUBLICATION_BASE_TREE
          and subprocess.check_output(['git','rev-parse',UX08_PAYMENT_CURRENT_PUBLICATION_SOURCE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_CURRENT_PUBLICATION_SOURCE_TREE
          and subprocess.run(['git','merge-base','--is-ancestor',UX08_PAYMENT_CURRENT_PUBLICATION_BASE,UX08_PAYMENT_CURRENT_PUBLICATION_SOURCE],cwd=ROOT).returncode==0)
    check('UX-08 current payment publication overlay matches its exact reviewed source',current==source)
    return base


def ux08_payment_form_diagnostic_predecessor(path, current):
    """Project precise payment-form diagnostics before older acceptance source checks."""
    if path != UX08_PAYMENT_FORM_DIAGNOSTIC_PATH:
        return current
    source=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_FORM_DIAGNOSTIC_SOURCE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    base=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_FORM_DIAGNOSTIC_BASE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    check('UX-08 payment form diagnostics retain exact commit trees and ancestry',
          subprocess.check_output(['git','rev-parse',UX08_PAYMENT_FORM_DIAGNOSTIC_BASE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_FORM_DIAGNOSTIC_BASE_TREE
          and subprocess.check_output(['git','rev-parse',UX08_PAYMENT_FORM_DIAGNOSTIC_SOURCE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_FORM_DIAGNOSTIC_SOURCE_TREE
          and subprocess.run(['git','merge-base','--is-ancestor',UX08_PAYMENT_FORM_DIAGNOSTIC_BASE,UX08_PAYMENT_FORM_DIAGNOSTIC_SOURCE],cwd=ROOT).returncode==0)
    check('UX-08 payment form diagnostics match their exact reviewed source',current==source)
    return base


def ux08_payment_form_label_predecessor(path, current):
    """Project the unique payment-journey labels before the diagnostic source check."""
    if path != UX08_PAYMENT_FORM_LABEL_PATH:
        return current
    source=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_FORM_LABEL_SOURCE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    base=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_FORM_LABEL_BASE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    check('UX-08 payment form label fix retains exact commit trees and ancestry',
          subprocess.check_output(['git','rev-parse',UX08_PAYMENT_FORM_LABEL_BASE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_FORM_LABEL_BASE_TREE
          and subprocess.check_output(['git','rev-parse',UX08_PAYMENT_FORM_LABEL_SOURCE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_FORM_LABEL_SOURCE_TREE
          and subprocess.run(['git','merge-base','--is-ancestor',UX08_PAYMENT_FORM_LABEL_BASE,UX08_PAYMENT_FORM_LABEL_SOURCE],cwd=ROOT).returncode==0)
    check('UX-08 payment form label fix matches its exact reviewed source',current==source)
    return base


def ux08_payment_expected_diagnostic_predecessor(path, current):
    """Project the exact expected uncertain diagnostic before older source checks."""
    if path != UX08_PAYMENT_EXPECTED_DIAGNOSTIC_PATH:
        return current
    source=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_EXPECTED_DIAGNOSTIC_SOURCE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    base=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_EXPECTED_DIAGNOSTIC_BASE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    check('UX-08 expected payment diagnostic retains exact commit trees and ancestry',
          subprocess.check_output(['git','rev-parse',UX08_PAYMENT_EXPECTED_DIAGNOSTIC_BASE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_EXPECTED_DIAGNOSTIC_BASE_TREE
          and subprocess.check_output(['git','rev-parse',UX08_PAYMENT_EXPECTED_DIAGNOSTIC_SOURCE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_EXPECTED_DIAGNOSTIC_SOURCE_TREE
          and subprocess.run(['git','merge-base','--is-ancestor',UX08_PAYMENT_EXPECTED_DIAGNOSTIC_BASE,UX08_PAYMENT_EXPECTED_DIAGNOSTIC_SOURCE],cwd=ROOT).returncode==0)
    check('UX-08 expected payment diagnostic matches its exact reviewed source',current==source)
    return base


def ux08_payment_fulfillment_lock_predecessor(path, current):
    """Project the exact synthetic-fulfillment lock correction before older source checks."""
    if path != UX08_PAYMENT_FULFILLMENT_LOCK_PATH:
        return current
    source=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_FULFILLMENT_LOCK_SOURCE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    base=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_FULFILLMENT_LOCK_BASE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    check('UX-08 synthetic fulfillment lock fix retains exact commit trees and ancestry',
          subprocess.check_output(['git','rev-parse',UX08_PAYMENT_FULFILLMENT_LOCK_BASE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_FULFILLMENT_LOCK_BASE_TREE
          and subprocess.check_output(['git','rev-parse',UX08_PAYMENT_FULFILLMENT_LOCK_SOURCE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_FULFILLMENT_LOCK_SOURCE_TREE
          and subprocess.run(['git','merge-base','--is-ancestor',UX08_PAYMENT_FULFILLMENT_LOCK_BASE,UX08_PAYMENT_FULFILLMENT_LOCK_SOURCE],cwd=ROOT).returncode==0)
    check('UX-08 synthetic fulfillment lock fix matches its exact reviewed source',current==source)
    return base


def ux08_payment_fulfillment_validation_lock_predecessor(path, current):
    """Project the exact synthetic-fulfillment validation lock before older source checks."""
    if path != UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_PATH:
        return current
    source=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_SOURCE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    base=subprocess.check_output(['git','cat-file','blob',UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_BASE+':'+path],cwd=ROOT).replace(b'\r\n',b'\n')
    check('UX-08 synthetic fulfillment validation lock fix retains exact commit trees and ancestry',
          subprocess.check_output(['git','rev-parse',UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_BASE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_BASE_TREE
          and subprocess.check_output(['git','rev-parse',UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_SOURCE+'^{tree}'],cwd=ROOT).decode().strip()==UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_SOURCE_TREE
          and subprocess.run(['git','merge-base','--is-ancestor',UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_BASE,UX08_PAYMENT_FULFILLMENT_VALIDATION_LOCK_SOURCE],cwd=ROOT).returncode==0)
    check('UX-08 synthetic fulfillment validation lock fix matches its exact reviewed source',current==source)
    return base


def deny(name, callback):
    try: callback()
    except (ValueError, OSError, KeyError, TypeError, zipfile.BadZipFile): check(name, True)
    else: check(name, False)


def blob(path, data=b'public synthetic bytes'):
    path.parent.mkdir(parents=True, exist_ok=True); path.write_bytes(data)


def context():
    return {'schema': 2, 'environment': {'php':'8.3','database':'mariadb-10.11'}, 'repository': 'synthetic/repository', 'run_id': '123', 'attempt': '1',
            'ci_sha': 'a' * 40, 'source_sha': 'b' * 40, 'tree': 'c' * 40,
            'event': {'name': 'pull_request', 'ref': 'refs/pull/7/merge',
                      'pr_head_sha': 'b' * 40, 'pr_merge_sha': 'a' * 40},
            'workflow_sha256': 'd' * 64, 'helper_sha256': 'e' * 64, 'reports_sha256': 'f' * 64, 'contract_sha256': '1' * 64}


def composition_evidence(root, ctx, artifact_id='91'):
    root.mkdir(parents=True, exist_ok=True)
    result = {'passed': True, 'count': 1,
              'checks': [{'name': 'Synthetic unchanged full composition', 'passed': True}]}
    a.write(root / 'combined-source-composition-results.json', result)
    a.write(root / 'composition-source.json', {
        'ci_sha': ctx['ci_sha'], 'source_sha': ctx['source_sha'], 'source_tree': ctx['tree'],
        'run_id': ctx['run_id'], 'run_attempt': ctx['attempt'],
        'event': ctx['event'],
        'workflow_sha256': ctx['workflow_sha256'],
        'helper_sha256': ctx['helper_sha256'],
        'reports_sha256': ctx['reports_sha256'],
        'contract_sha256': ctx['contract_sha256'],
        'command': 'python3 -B tests/combined_source_composition_test.py',
        'result_sha256': a.digest(root / 'combined-source-composition-results.json'),
    })
    return {'result': 'success', 'artifact_id': artifact_id,
            'artifact_digest': '7' * 64}


def synthetic_bootstrap(ctx, artifact_id='90'):
    hash_fields = {
        '.github/workflows/application-tests.yml': 'workflow_sha256',
        'tools/acceptance_artifacts.py': 'helper_sha256',
        'tools/acceptance-reports.json': 'reports_sha256',
        'tools/acceptance-contract.json': 'contract_sha256',
    }
    evidence = {'identity': ctx, 'manifest_sha256': '2' * 64,
                'files': {name: {'size': 1, 'sha256': ctx[field]}
                          for name, field in hash_fields.items()}}
    binding = {'artifact_id': artifact_id, 'artifact_digest': '3' * 64,
               'manifest_sha256': evidence['manifest_sha256']}
    return evidence, binding


def bootstrap_guard_receipt(root, ctx, evidence):
    a.write(root / 'qa/bootstrap-source-guard.json', {
        'complete': True, 'identity': ctx,
        'manifest_sha256': evidence['manifest_sha256'],
        'files': evidence['files'], 'git_guard': True})


def protected_source(root, ctx):
    hash_fields = {
        '.github/workflows/application-tests.yml': 'workflow_sha256',
        'tools/acceptance_artifacts.py': 'helper_sha256',
        'tools/acceptance-reports.json': 'reports_sha256',
        'tools/acceptance-contract.json': 'contract_sha256',
    }
    for name, field in hash_fields.items():
        data = (ROOT / name).read_bytes()
        blob(root / name, data)
        ctx[field] = hashlib.sha256(data).hexdigest()


def partition_binding(result, artifact_id, sha256, **extra):
    return {'result': result, 'artifact_id': artifact_id,
            'artifact_digest': '4' * 64, 'sha256': sha256, **extra}


def workflow_bootstrap_verifier_checks(tmp, bootstrap_dir, ctx, bootstrap_sha):
    """Execute the actual reviewed inline verifier, including hostile artifact trees."""
    workflow = (ROOT / '.github/workflows/application-tests.yml').read_text()
    blocks = re.findall(
        r'          # CWP_BOOTSTRAP_VERIFIER_BEGIN\n(.*?)'
        r'          # CWP_BOOTSTRAP_VERIFIER_END', workflow, re.S)
    check('Both inline authentication phases use one byte-identical verifier body',
          len(blocks) == 2 and blocks[0] == blocks[1])
    first = workflow.split(
        '      - name: Authenticate bootstrap before partition downloads\n', 1)[1].split(
            '      - name: Download exact build evidence\n', 1)[0]
    script = first.split("          /usr/bin/python3 -I -B -S <<'PY'\n", 1)[1].rsplit(
        '\n          PY', 1)[0]
    script = textwrap.dedent(script)
    compile(script, 'application-bootstrap-inline-verifier', 'exec')
    second = workflow.split(
        '      - name: Reauthenticate bootstrap and assemble honest final evidence\n', 1)[1].split(
            '      - name: Preserve final or deliberately limited checkpoint evidence\n', 1)[0]
    second_script = second.split("          /usr/bin/python3 -I -B -S <<'PY'\n", 1)[1].rsplit(
        '\n          PY', 1)[0]
    second_script = textwrap.dedent(second_script)
    compile(second_script, 'application-bootstrap-inline-reauthenticator', 'exec')

    base_environment = {
        **os.environ,
        'GITHUB_REPOSITORY': ctx['repository'],
        'GITHUB_RUN_ID': ctx['run_id'],
        'GITHUB_RUN_ATTEMPT': ctx['attempt'],
        'GITHUB_SHA': ctx['ci_sha'],
        'CWP_SOURCE_SHA': ctx['source_sha'],
        'CWP_PHP_VERSION': ctx['environment']['php'],
        'CWP_DATABASE': ctx['environment']['database'],
        'GITHUB_EVENT_NAME': ctx['event']['name'],
        'GITHUB_REF': ctx['event']['ref'],
        'CWP_BOOTSTRAP_ID': '90',
        'CWP_BOOTSTRAP_ARTIFACT_DIGEST': '3' * 64,
        'CWP_BOOTSTRAP_SHA256': bootstrap_sha,
    }

    counter = 0
    def execute(label, mutate=None, success=False, environment=None):
        nonlocal counter
        counter += 1
        workspace = tmp / ('inline-' + str(counter))
        target = workspace / '.acceptance/bootstrap-download/application-bootstrap'
        target.parent.mkdir(parents=True)
        shutil.copytree(bootstrap_dir, target)
        expected = bootstrap_sha
        if mutate is not None:
            replacement = mutate(target)
            if isinstance(replacement, str):
                expected = replacement
        output = workspace / 'github-output'
        env = {**base_environment, 'GITHUB_WORKSPACE': str(workspace),
               'GITHUB_OUTPUT': str(output), 'CWP_BOOTSTRAP_SHA256': expected,
               **(environment or {})}
        completed = subprocess.run([sys.executable, '-I', '-B', '-S', '-c', script],
                                   env=env, capture_output=True, timeout=30)
        check('Actual inline verifier ' + label,
              (completed.returncode == 0) is success
              and ((output.read_text() == 'verified_manifest_sha256=' + expected + '\n')
                   if success else (workspace / 'qa/bootstrap-verification-failure.json').is_file()))
        return workspace

    execute('accepts the exact five-file bootstrap', success=True)
    execute('refuses a changed helper',
            lambda root: (root / 'tools/acceptance_artifacts.py').write_bytes(b'changed helper'))
    execute('refuses an extra file', lambda root: blob(root / 'extra.txt'))
    execute('refuses a missing file', lambda root: (root / 'tools/acceptance-contract.json').unlink())

    def rewrite_manifest(root, transform, update_expected=False):
        path = root / 'bootstrap.json'
        raw = path.read_bytes()
        replacement = transform(raw)
        path.write_bytes(replacement)
        return hashlib.sha256(replacement).hexdigest() if update_expected else None

    execute('refuses duplicate JSON keys', lambda root: rewrite_manifest(
        root, lambda raw: raw.replace(b'{"files":', b'{"files":{},"files":', 1), True))
    execute('refuses noncanonical JSON', lambda root: rewrite_manifest(
        root, lambda raw: json.dumps(json.loads(raw), indent=2).encode() + b'\n', True))
    execute('refuses a JSON BOM', lambda root: rewrite_manifest(
        root, lambda raw: b'\xef\xbb\xbf' + raw, True))
    execute('refuses trailing JSON bytes', lambda root: rewrite_manifest(
        root, lambda raw: raw + b'\n', True))
    execute('refuses NaN JSON', lambda root: rewrite_manifest(
        root, lambda raw: raw[:-2] + b',"not_finite":NaN}\n', True))
    execute('refuses Infinity JSON', lambda root: rewrite_manifest(
        root, lambda raw: raw[:-2] + b',"not_finite":Infinity}\n', True))

    def wrong_runtime_identity(root):
        path = root / 'bootstrap.json'; value = json.loads(path.read_bytes())
        value['identity']['repository'] = 'foreign/repository'
        path.write_bytes(a.canonical(value))
        return a.digest(path)
    execute('refuses a coherently sealed foreign runtime identity', wrong_runtime_identity)

    def coherent_stale_reseal(root):
        sentinel = root.parent.parent.parent / 'helper-side-effect'
        helper = root / 'tools/acceptance_artifacts.py'
        helper.write_text("from pathlib import Path\nPath(" + repr(str(sentinel)) + ").write_text('executed')\n")
        path = root / 'bootstrap.json'; value = json.loads(path.read_bytes())
        data = helper.read_bytes(); facts = {'size': len(data), 'sha256': hashlib.sha256(data).hexdigest()}
        value['files']['tools/acceptance_artifacts.py'] = facts
        value['identity']['helper_sha256'] = facts['sha256']
        path.write_bytes(a.canonical(value))
    workspace = execute('refuses a coherently resealed stale manifest without executing its helper',
                        coherent_stale_reseal)
    check('Invalid inline bootstrap never executes helper side effects',
          not (workspace / 'helper-side-effect').exists())

    post_workspace = tmp / 'post-download-mutation'
    post_target = post_workspace / '.acceptance/bootstrap-download/application-bootstrap'
    post_target.parent.mkdir(parents=True)
    shutil.copytree(bootstrap_dir, post_target)
    post_sentinel = post_workspace / 'post-download-helper-side-effect'
    (post_target / 'tools/acceptance_artifacts.py').write_text(
        "from pathlib import Path\nPath(" + repr(str(post_sentinel)) + ").write_text('executed')\n")
    post_environment = {
        **base_environment,
        'GITHUB_WORKSPACE': str(post_workspace),
        'CWP_BOOTSTRAP_VERIFIED_SHA256': bootstrap_sha,
    }
    post_completed = subprocess.run(
        [sys.executable, '-I', '-B', '-S', '-c', second_script],
        env=post_environment, capture_output=True, timeout=30)
    post_receipt_path = post_workspace / 'qa/bootstrap-verification-failure.json'
    post_receipt = json.loads(post_receipt_path.read_bytes()) if post_receipt_path.is_file() else {}
    check('Post-download bootstrap mutation fails with bounded reauthentication evidence',
          post_completed.returncode != 0
          and post_receipt.get('complete') is False
          and post_receipt.get('full_partition_checks_passed') is False
          and post_receipt.get('phase') == 'post-download-reauthentication'
          and post_receipt.get('partitions_may_have_downloaded') is True
          and post_receipt.get('helper_execution_started') is False
          and 'helper was not executed' in post_receipt.get('scope', ''))
    check('Post-download bootstrap mutation executes no helper side effects',
          not post_sentinel.exists())

    execute('refuses output injection in an artifact ID', environment={'CWP_BOOTSTRAP_ID': '90\ninjected=yes'})
    for name, value in (
        ('repository', {'GITHUB_REPOSITORY': 'foreign/repository'}),
        ('run', {'GITHUB_RUN_ID': '124'}),
        ('attempt', {'GITHUB_RUN_ATTEMPT': '2'}),
        ('CI SHA', {'GITHUB_SHA': '0' * 40}),
        ('source SHA', {'CWP_SOURCE_SHA': '0' * 40}),
        ('event', {'GITHUB_EVENT_NAME': 'workflow_dispatch'}),
        ('ref', {'GITHUB_REF': 'refs/pull/8/merge'}),
        ('PHP environment', {'CWP_PHP_VERSION': '8.2'}),
        ('database environment', {'CWP_DATABASE': 'mysql-8.4'}),
    ):
        execute('refuses wrong ' + name, environment=value)

    if os.name != 'nt':
        execute('refuses a case-colliding file',
                lambda root: blob(root / 'TOOLS/acceptance_artifacts.py'))
        def leaf_symlink(root):
            path = root / 'tools/acceptance_artifacts.py'; path.unlink()
            path.symlink_to(root / 'tools/acceptance-reports.json')
        execute('refuses a symlink leaf', leaf_symlink)
        def parent_symlink(root):
            original = root / 'real-tools'; (root / 'tools').rename(original)
            (root / 'tools').symlink_to(original, target_is_directory=True)
        execute('refuses a symlink parent', parent_symlink)
        def special_file(root):
            path = root / 'tools/acceptance-contract.json'; path.unlink(); os.mkfifo(path)
        execute('refuses a special file', special_file)
    else:
        check('POSIX inline symlink/special-file mutations remain hosted-Linux coverage', True)

    acceptance_job = workflow.split('  acceptance:\n', 1)[1]
    bootstrap_download = acceptance_job.split(
        '      - name: Authenticate bootstrap before partition downloads\n', 1)[0]
    check('Final Application job has no checkout and downloads bootstrap first by one ID',
          'actions/checkout@' not in acceptance_job
          and 'artifact-ids: ${{ needs.build.outputs.bootstrap_id }}' in bootstrap_download
          and 'merge-multiple:' not in bootstrap_download
          and not any(token in bootstrap_download for token in (
              '\n          repository:', '\n          run-id:', '\n          github-token:',
              '\n          pattern:', '\n          name: application-bootstrap')))
    check('All protected artifact actions use reviewed immutable commit pins',
          'actions/upload-artifact@v4' not in workflow
          and 'actions/download-artifact@v4' not in workflow
          and workflow.count('actions/upload-artifact@ea165f8d65b6e75b540449e92b4886f43607fa02') == 9
          and workflow.count('actions/download-artifact@d3f86a106a0bac45b974a628896c90dbdf5c8093') == 9)
    check('Every protected checkout fetches exact merge, proof, implementation and base depth',
          workflow.count('          fetch-depth: 4\n') == 5
          and workflow.count('          ref: ${{ github.sha }}\n') == 5
          and workflow.count('          persist-credentials: false\n') == 5)
    check('Final bindings are separate scalars and helper bytes execute in the reverify process',
          'CWP_JOB_BINDINGS' not in workflow
          and workflow.count("exec(compile(helper, str(helper_path), 'exec'), namespace, namespace)") == 1
          and workflow.index('      - name: Reauthenticate bootstrap and assemble honest final evidence\n')
              > workflow.index('      - name: Download exact apache evidence\n'))


def packages(root, ctx):
    dist = root / 'dist'; dist.mkdir(parents=True)
    for kind in ['FULL-PROJECT', 'COMPLETE-UPLOAD', 'UPDATE']:
        p = dist / ('CajunWebPro-synthetic-' + kind + '.zip')
        member = 'index.php' if kind == 'COMPLETE-UPLOAD' else 'public/index.php'
        with zipfile.ZipFile(p, 'w') as z: z.writestr(member, b'<?php /* synthetic public */')
        a.write(p.with_suffix('.manifest.json'), {'source_commit': ctx['ci_sha'], 'artifact': p.name,
                'sha256': a.digest(p), 'files': {member: hashlib.sha256(b'<?php /* synthetic public */').hexdigest()}})
        blob(p.with_suffix('.directories.txt'), b'public\n')
    a.write(dist / 'manifest.json', {'source_commit': ctx['ci_sha']})
    blob(dist / 'START-HERE.txt', b'Synthetic package')
    entries = sorted(dist.iterdir())
    blob(dist / 'SHA256SUMS.txt', ''.join(a.digest(p) + '  ' + p.name + '\n' for p in entries).encode())


def named(path, passed=True):
    a.write(path, {'passed': passed, 'checks': [{'name': 'Synthetic exact check', 'passed': passed}]})


def synthetic_baseline():
    # Unit protocol bytes only. Actual upgrade acceptance uses the pinned published asset.
    stream = io.BytesIO()
    with zipfile.ZipFile(stream, 'w') as archive:
        for name, body in {'.htaccess': b'Deny public listing', 'includes/public.php': b'public synthetic bytes'}.items():
            archive.writestr(zipfile.ZipInfo(name, date_time=(2026, 10, 12, 0, 0, 0)), body)
    return stream.getvalue()


def synthetic_baseline_126():
    # Deliberately different bytes from the retained 1.24 synthetic baseline.
    stream = io.BytesIO()
    with zipfile.ZipFile(stream, 'w') as archive:
        for name, body in {'.htaccess': b'Deny public listing', 'includes/public.php': b'public synthetic 1.25 bytes'}.items():
            archive.writestr(zipfile.ZipInfo(name, date_time=(2026, 10, 12, 0, 0, 0)), body)
    return stream.getvalue()



def additional_baseline_checks(tmp, ctx, source, transfer, input_sha):
    obj = a.verify_bundle(transfer, 'inputs', ctx, input_sha)
    a.validate_published_baseline(source, obj['files'])
    a.validate_published_baseline_126(source, obj['files'])
    check('Both independently pinned published baselines validate in one sealed input',
          a.PUBLISHED_BASELINE != a.PUBLISHED_BASELINE_126 and synthetic_baseline() != synthetic_baseline_126())
    check('Additional baseline extends the public fixture set to exactly28 trees',
          len(a.FIXTURES) == 28 and a.VERSIONS[-2:] == ('1.24.0', '1.25.0'))
    check('Only the exact added published archive is admitted',
          a.input_allowed('test-runtime/' + a.PUBLISHED_BASELINE_126))
    for name in ['test-runtime/CajunWebPro-1.26.0-COMPLETE-UPLOAD.zip',
                 'qa/' + a.PUBLISHED_BASELINE_126,
                 'test-runtime/' + a.PUBLISHED_BASELINE_126 + '/extra.php',
                 'test-runtime/private/' + a.PUBLISHED_BASELINE_126]:
        check('Additional baseline cannot broaden the archive path allowlist ' + name, not a.input_allowed(name))
    prefix = 'test-runtime/released-1.25.0/'
    member = prefix + 'includes/public.php'
    for title, mutation in [
        ('missing', lambda f: f.pop(member)),
        ('extra', lambda f: f.update({prefix + 'extra.php': f[member]})),
        ('changed digest', lambda f: f[member].update(sha256='0' * 64)),
        ('changed size', lambda f: f[member].update(size=f[member]['size'] + 1)),
        ('traversal', lambda f: f.update({prefix + '../outside': f.pop(member)})),
    ]:
        facts = copy.deepcopy(obj['files']); mutation(facts)
        deny('Added baseline refuses ' + title + ' member evidence', lambda f=facts: a.validate_published_baseline_126(source, f))
    archive = source / 'test-runtime' / a.PUBLISHED_BASELINE_126
    raw = archive.read_bytes()
    try:
        archive.write_bytes(synthetic_baseline())
        deny('Original1.24 raw archive cannot impersonate the added1.25 baseline', lambda: a.validate_published_baseline_126(source, obj['files']))
        archive.write_bytes(raw[:-1] + bytes([raw[-1] ^ 1]))
        deny('Added baseline refuses mutated original ZIP bytes', lambda: a.validate_published_baseline_126(source, obj['files']))
        archive.unlink()
        deny('Added baseline cannot fall back when its raw original ZIP is absent', lambda: a.validate_published_baseline_126(source, obj['files']))
    finally:
        archive.write_bytes(raw)
    # Correctly re-sealed envelopes still cannot omit either original baseline or new fixture tree.
    for index, omitted in enumerate(['test-runtime/' + a.PUBLISHED_BASELINE,
                                     'test-runtime/' + a.PUBLISHED_BASELINE_126, prefix]):
        facts = {n: f for n, f in obj['files'].items() if n != omitted and not n.startswith(omitted if omitted.endswith('/') else omitted + '/')}
        folder = tmp / ('baseline-omission-' + str(index)); folder.mkdir()
        envelope = dict(obj, files=facts, archive=a.pack(source, facts, folder / 'inputs.zip'))
        a.write(folder / 'inputs.json', envelope)
        deny('Re-sealed input still requires original baseline family ' + omitted,
             lambda d=folder, i=index: a.receive_inputs(d, tmp / ('baseline-receive-' + str(i)), ctx, a.digest(d / 'inputs.json'), 'apache'))
    # Wrong new fixture bytes with coherent outer hashes must fail the immutable inner baseline.
    changed = tmp / 'baseline-member-changed'; shutil.copytree(source, changed)
    blob(changed / member, b'wrong but coherently sealed fixture member')
    facts = copy.deepcopy(obj['files']); facts[member] = a.file_facts(changed / member)
    folder = tmp / 'baseline-coherent-envelope'; folder.mkdir()
    envelope = dict(obj, files=facts, archive=a.pack(changed, facts, folder / 'inputs.zip'))
    a.write(folder / 'inputs.json', envelope)
    deny('Coherent outer input cannot replace an original1.25 member',
         lambda: a.receive_inputs(folder, tmp / 'baseline-coherent-child', ctx, a.digest(folder / 'inputs.json'), 'apache'))



def fixtures(root, ctx):
    packages(root, ctx)
    for n in a.FIXTURES:
        blob(root / 'test-runtime' / n / '.htaccess', b'Deny public listing')
        blob(root / 'test-runtime' / n / 'includes/public.php')
    for n in a.FIXTURE_JSON: a.write(root / 'test-runtime' / n, {'public': True})
    blob(root / 'test-runtime' / a.PUBLISHED_BASELINE, synthetic_baseline())
    blob(root / 'test-runtime' / a.PUBLISHED_BASELINE_126, synthetic_baseline_126())
    blob(root / 'test-runtime/released-1.25.0/includes/public.php', b'public synthetic 1.25 bytes')
    for n in a.BUILD_QA:
        if n.endswith('.json'): named(root / 'qa' / n)
        else: blob(root / 'qa' / n)


def outcomes(lane): return {k: 'success' for k in a.STEP_KEYS[lane]}


def package_source_receipts(root, lane):
    for receipt in a.PACKAGE_SOURCE_QA:
        namespaced = root / 'qa' / (lane + '-' + receipt)
        if namespaced.exists() or namespaced.is_symlink(): namespaced.unlink()
        a.write(root / 'qa' / receipt, {'passed': True, 'lane_fixture': lane,
                                        'receipt': receipt})


def valid_port_context(workflow):
    for job in ('native-and-browser', 'apache'):
        match=re.search(r'^  '+job+r':\n(.*?)(?=^  [a-z][a-z-]*:|\Z)',workflow,re.M|re.S)
        if not match:return False
        body=match.group(1)
        env=body.split('    env:\n',1)[1].split('    steps:\n',1)[0]
        if 'job.services' in env or 'CWP_TEST_PORT:' in env:return False
        setup=body.split('        id: setup\n',1)[1].split('      - name:',1)[0]
        if 'CWP_ASSIGNED_PORT: ${{ job.services.mariadb.ports[3306] }}' not in setup:return False
        if 'printf \'CWP_TEST_PORT=%s\\n\' "$CWP_ASSIGNED_PORT" >> "$GITHUB_ENV"' not in setup:return False
    return True


def orchestration_evidence_checks(tmp, ctx):
    # Execute the workflow's actual reporting command against copied public source,
    # then exercise the real partition sealer. No application or provider runs.
    workflow = (ROOT / '.github/workflows/application-tests.yml').read_text()
    checkout_workflow = (ROOT / '.github/workflows/consolidation-after-backups.yml').read_text()
    apt_mirrors = '          sudo python3 -I .github/scripts/prepare_ubuntu_apt.py prepare-ubuntu\n'
    apt_wrapper = '''          cwp_apt_get() {
            local cwp_apt_attempt
            for cwp_apt_attempt in 1 2 3; do
              if sudo apt-get -o Dir::Etc::sourcelist=/dev/null -o Dir::Etc::sourceparts=/etc/apt/cwp-sources.list.d -o Dir::State::lists=/var/lib/apt/cwp-lists "$@"; then
                return 0
              fi
              if [ "$cwp_apt_attempt" -eq 3 ]; then
                return 1
              fi
              echo "::warning::apt-get attempt ${cwp_apt_attempt}/3 failed; retrying on a fresh connection" >&2
              sleep 5
            done
          }
'''
    check('Application apt calls preserve mirror failover and hard-fail bounded reconnects',
          workflow.count(apt_mirrors) == 4
          and workflow.count(apt_wrapper) == 4
          and workflow.count('cwp_apt_get -o Acquire::Retries=1') == 16
          and 'sudo apt-get -o Acquire::Retries' not in workflow
          and 'Acquire::Retries=5' not in workflow)
    check('Mandatory Application and checkout gates share one fail-closed Ubuntu mirror contract',
          checkout_workflow.count(apt_mirrors) == 1
          and checkout_workflow.count(apt_wrapper) == 1
          and checkout_workflow.count('cwp_apt_get -o Acquire::Retries=1') == 4
          and 'sudo apt-get -o Acquire::Retries' not in checkout_workflow
          and 'Acquire::Retries=5' not in checkout_workflow)
    commands = re.findall(r'^          (python3 -B tests/browser_suite_orchestration_contract\.py[^\n]*)$', workflow, re.M)
    check('Exactly one build orchestration report command exists', len(commands) == 1)
    command = commands[0]
    shell = shutil.which('bash')
    check('Bash is available for the actual workflow reporting regression', shell is not None)
    script = 'python3() { ' + shlex.quote(Path(sys.executable).as_posix()) + ' "$@"; }; set -o pipefail; ' + command
    for failing in (False, True):
        root = tmp / ('orchestration-failure' if failing else 'orchestration-success')
        for name in ('browser_acceptance.py', 'provider_schedule_cases.py',
                     'software_commerce_cases.py', 'browser_suite_orchestration_contract.py'):
            blob(root / 'tests' / name, (ROOT / 'tests' / name).read_bytes())
        if failing:
            with (root / 'tests/provider_schedule_cases.py').open('a') as stream:
                stream.write('\n# software_commerce_cases must not be owned here\n')
        before = b'Preserved synthetic build transcript\n'
        blob(root / 'qa/build-results.txt', before)
        result = subprocess.run([shell, '-c', script], cwd=root, capture_output=True, timeout=60)
        check('Workflow preserves orchestration exit status ' + str(failing), (result.returncode != 0) == failing)
        steps = outcomes('build'); steps['build'] = 'failure' if failing else 'success'
        out = tmp / ('orchestration-sealed-failure' if failing else 'orchestration-sealed-success')
        package_source_receipts(root, 'build')
        digest = a.seal(root, ctx, out, 'build', steps, '')
        envelope = a.verify_bundle(out, 'partition', ctx, digest)
        with zipfile.ZipFile(out / 'partition.zip') as archive:
            transcript = archive.read('qa/build-results.txt')
        check('Sealed build retains original transcript and exact guard output ' + str(failing),
              transcript == before + result.stdout
              and set(envelope['files']) == ({'qa/build-results.txt'}
                                                | a.package_source_evidence_names('build')))
        report = json.loads(transcript[len(before):])
        check('Sealed build truthfully records guard result and step outcome ' + str(failing),
              report['passed'] is (not failing) and report['count'] == 8 and envelope['steps'] == steps)
    forbidden = tmp / 'orchestration-forbidden'
    blob(forbidden / 'qa/browser-suite-orchestration-contract.json', result.stdout)
    package_source_receipts(forbidden, 'build')
    deny('Standalone orchestration report still cannot cross the build boundary',
         lambda: a.seal(forbidden, ctx, tmp / 'orchestration-forbidden-seal', 'build', outcomes('build'), ''))


def software_authority_report_checks(tmp):
    """Package retained SQL evidence as test data; never rerun or invent SQL results."""
    name = 'software-commerce-native-authority.json'
    registry = a.load(ROOT / 'tools/acceptance-reports.json')
    acceptance_contract=a.load(ROOT/'tools/acceptance-contract.json')
    database_reports=set(acceptance_contract.get('database_schema_native_command_extension',{}).get('reports',[]))
    cloud_intake_reports=set(acceptance_contract.get('cloud_site_intake',{}).get('reports',[]))
    identity_reports=set(acceptance_contract.get('client_identity_native_command_extension',{}).get('reports',[]))
    hosting_payment_reports=set(acceptance_contract.get('hosting_payment_acceptance_extension',{}).get('reports',[]))
    project_notes_reports=set(acceptance_contract.get('project_private_notes_native_command_extension',{}).get('reports',[]))
    for mode, count, digest in [
        ('browser', 172, 'fe575824e759ec6cb45237f34dbca9069da2a8dbd137b336b4c9c0e09dbbe57e'),
        ('final', 218, 'de07b604dc35878b3e337314a5559e902f9bdcf41cb43241d143451388c828f7'),
    ]:
        current = registry[mode]
        check('Software authority named report is required exactly once in ' + mode,
              current.count(name) == 1 and len(current) == len(set(current)))
        retained = [item for item in current if item != name and item not in database_reports and item not in cloud_intake_reports and item not in identity_reports and item not in hosting_payment_reports and item not in project_notes_reports]
        check('Software authority inventory retains every original ordered ' + mode + ' report',
              len(retained) == count and hashlib.sha256(json.dumps(retained, separators=(',', ':')).encode()).hexdigest() == digest)
    body = (ROOT / 'docs/evidence/software-client-authority-20261102/corrected01/native.json').read_bytes()
    report = json.loads(body)
    check('Authority packaging fixture retains the exact recorded194 passing SQL assertions',
          hashlib.sha256(body).hexdigest() == 'c82bfe0ca921c4728a83c57fd03ccd7f0a59622bbedbcb96f558cc32ca4e484b'
          and report['passed'] is True and report['original_checks_passed'] == 272
          and len(report['checks']) == len({item['name'] for item in report['checks']}) == 194
          and all(item['passed'] is True for item in report['checks']))
    ctx = context(); ctx['reports_sha256'] = a.digest(ROOT / 'tools/acceptance-reports.json')
    bootstrap, bootstrap_binding = synthetic_bootstrap(ctx)
    expected = {'browser': ['http-results.json', name],
                'final': ['http-results.json', 'structure-results.json', 'apache-results.json', name]}
    check('Authority protocol fixture uses only actual required report names',
          all(set(expected[mode]) <= set(registry[mode]) for mode in expected))
    input_sha = '7' * 64
    for scenario in ('complete', 'missing', 'failed assertion', 'failed summary', 'renamed', 'extra', 'malformed assertion', 'browser failure'):
        case = tmp / scenario.replace(' ', '-'); incoming = case / 'incoming'; bindings = {}
        bindings['bootstrap'] = copy.deepcopy(bootstrap_binding)
        bindings['composition'] = composition_evidence(incoming / 'composition', ctx)
        data = copy.deepcopy(report)
        if scenario == 'failed assertion': data['checks'][0]['passed'] = False
        if scenario == 'failed summary': data['passed'] = False
        if scenario == 'malformed assertion': data['checks'][0]['passed'] = 'true'
        for index, lane in enumerate(a.LANES):
            root = case / lane; root.mkdir(parents=True)
            if lane == 'build':
                packages(root, ctx)
                bootstrap_guard_receipt(root, ctx, bootstrap)
            elif lane == 'native-browser':
                named(root / 'qa/http-results.json', scenario != 'browser failure')
                if scenario != 'missing':
                    filename = name.upper() if scenario == 'renamed' else name
                    blob(root / 'qa' / filename, body if scenario not in ('failed assertion', 'failed summary', 'malformed assertion') else json.dumps(data).encode())
                if scenario == 'extra': named(root / 'qa/software-commerce-native-unreviewed.json')
            elif lane == 'recovery': named(root / 'qa/structure-results.json')
            else: named(root / 'qa/apache-results.json')
            package_source_receipts(root, lane)
            sealed = a.seal(root, ctx, incoming / lane, lane, outcomes(lane), input_sha)
            bindings[lane] = partition_binding(
                'success', str(index + 1), sealed,
                **({'input_sha256': input_sha, 'inputs_id': '8',
                    'inputs_artifact_digest': '5' * 64} if lane == 'build' else {}),
                **({'checkpoint_id': '9', 'checkpoint_digest': '6' * 64}
                   if lane == 'native-browser' else {}))
        for checkpoint in (False, True):
            mode = 'checkpoint' if checkpoint else 'full'; current_bindings = copy.deepcopy(bindings)
            if checkpoint:
                for lane in ('recovery', 'apache'):
                    current_bindings[lane] = {'result': 'skipped', 'artifact_id': '',
                                              'artifact_digest': '', 'sha256': ''}
            target = case / mode
            result = a.aggregate(target, ctx, incoming, current_bindings, expected,
                                 checkpoint, bootstrap)
            check('Authority report ' + scenario + ' retains strict ' + mode + ' acceptance',
                  result['complete'] is (scenario == 'complete') and result['full_partition_checks_passed'] is (scenario == 'complete' and not checkpoint))
            if scenario == 'complete':
                facts = result['reports'][name]
                check('Authority ' + mode + ' preserves all194 named outcomes and exact evidence bytes',
                      facts['passed'] and facts['executions'] == facts['unique_names'] == 194
                      and facts['sha256'] == hashlib.sha256(body).hexdigest() and (target / 'qa' / name).read_bytes() == body)
            elif scenario in ('missing', 'renamed'):
                check('Authority ' + scenario + ' is explicitly missing from ' + mode,
                      'Missing reports: ' + name in result['errors'])
            elif scenario == 'extra':
                check('Authority filename does not admit an unreviewed sibling in ' + mode,
                      'Unexpected reports: software-commerce-native-unreviewed.json' in result['errors'])
            elif scenario in ('failed assertion', 'failed summary', 'browser failure'):
                failed = 'http-results.json' if scenario == 'browser failure' else name
                check('Authority ' + scenario + ' remains a named failure in ' + mode,
                      'One or more named reports failed' in result['errors'] and not result['reports'][failed]['passed'])
            else:
                check('Malformed authority outcome is rejected in ' + mode,
                      any(error.startswith('Report/package validation: Malformed named result') for error in result['errors']))


def run(tmp):
    def remove_partition(path):
        resolved=path.resolve();require_parent=tmp.resolve()
        assert resolved.is_relative_to(require_parent) and resolved.name=='native-browser'
        shutil.rmtree(resolved)
    ctx = context(); source = tmp / 'source'; fixtures(source, ctx); protected_source(source, ctx)
    bootstrap_sha = a.create_bootstrap(source, ctx, tmp / 'bootstrap')
    bootstrap = a.verify_bootstrap(tmp / 'bootstrap', bootstrap_sha, expected_context=ctx)
    bootstrap_binding = {'artifact_id': '90', 'artifact_digest': '3' * 64,
                         'manifest_sha256': bootstrap_sha}
    bootstrap_guard_receipt(source, ctx, bootstrap)
    workflow_bootstrap_verifier_checks(tmp / 'workflow-verifier', tmp / 'bootstrap',
                                       ctx, bootstrap_sha)
    original_secure_read = a.secure_read
    reads = {}
    def racing_read(root, name, limit=a.BOOTSTRAP_FILE_LIMIT):
        data = original_secure_read(root, name, limit)
        reads[name] = reads.get(name, 0) + 1
        return data + b'changed-during-snapshot' if (name == a.BOOTSTRAP_FILES[0]
                                                      and reads[name] > 1) else data
    with patch.object(a, 'secure_read', side_effect=racing_read):
        deny('Bootstrap creation rejects a protected-source race',
             lambda: a.create_bootstrap(source, ctx, tmp / 'racing-bootstrap'))
    software_authority_report_checks(tmp / 'software-authority-report')
    orchestration_evidence_checks(tmp, ctx)
    # Exercise the actual entry points and GitHub output file, including the
    # numeric suffix used by both immutable artifact-manifest outputs.
    cli_root=tmp/'cli-source';fixtures(cli_root,ctx);protected_source(cli_root,ctx);job_output=tmp/'github-output'
    with patch.object(a,'ROOT',cli_root),patch.object(a,'identity',return_value=ctx),patch.dict(a.os.environ,{'GITHUB_OUTPUT':str(job_output),'CWP_STEP_OUTCOMES':json.dumps(outcomes('build')),'CWP_INPUT_SHA256':''}):
        with patch.object(sys,'argv',['acceptance_artifacts.py','create-bootstrap']):a.main()
        expected='sha256='+a.digest(cli_root/'.acceptance/bootstrap/bootstrap.json')+'\n'
        check('Actual create-bootstrap entry point writes its manifest digest to GitHub output',
              job_output.read_text()==expected)
        with patch.object(sys,'argv',['acceptance_artifacts.py','pack-inputs']):a.main()
        expected+='sha256='+a.digest(cli_root/'.acceptance/inputs/inputs.json')+'\n'
        check('Actual pack-inputs entry point writes its sha256 manifest digest to GitHub output',job_output.read_text()==expected)
        package_source_receipts(cli_root, 'build')
        with patch.object(sys,'argv',['acceptance_artifacts.py','seal','--lane','build']):a.main()
        expected+='sha256='+a.digest(cli_root/'.acceptance/partition/partition.json')+'\n'
        check('Actual seal entry point appends its sha256 manifest digest to GitHub output',job_output.read_text()==expected)
        for label,name in [('empty',''),('digit prefix','9sha'),('line break','sha256\ninjected'),('assignment','sha256=x')]:
            deny('Job output refuses '+label+' name',lambda n=name:a.output(n,'a'*64))
        for label,value in [('line feed','a\ninjected=yes'),('carriage return','a\rinjected=yes')]:
            deny('Job output refuses '+label+' injection',lambda v=value:a.output('sha256',v))
        check('Rejected output fields never append to the GitHub output file',job_output.read_text()==expected)
    binding_environment = {
        'CWP_BOOTSTRAP_ID': '90', 'CWP_BOOTSTRAP_ARTIFACT_DIGEST': '3'*64,
        'CWP_BOOTSTRAP_SHA256': bootstrap_sha,
        'CWP_COMPOSITION_RESULT': 'success', 'CWP_COMPOSITION_ID': '91',
        'CWP_COMPOSITION_ARTIFACT_DIGEST': '7'*64,
        'CWP_BUILD_RESULT': 'success', 'CWP_BUILD_ID': '1',
        'CWP_BUILD_ARTIFACT_DIGEST': '4'*64, 'CWP_BUILD_SHA256': '5'*64,
        'CWP_INPUT_SHA256': '6'*64, 'CWP_INPUTS_ID': '8',
        'CWP_INPUTS_ARTIFACT_DIGEST': '9'*64,
        'CWP_NATIVE_RESULT': 'success', 'CWP_NATIVE_ID': '2',
        'CWP_NATIVE_ARTIFACT_DIGEST': 'a'*64, 'CWP_NATIVE_SHA256': 'b'*64,
        'CWP_CHECKPOINT_ID': '9', 'CWP_CHECKPOINT_DIGEST': 'c'*64,
        'CWP_RECOVERY_RESULT': 'success', 'CWP_RECOVERY_ID': '3',
        'CWP_RECOVERY_ARTIFACT_DIGEST': 'd'*64, 'CWP_RECOVERY_SHA256': 'e'*64,
        'CWP_APACHE_RESULT': 'success', 'CWP_APACHE_ID': '4',
        'CWP_APACHE_ARTIFACT_DIGEST': 'f'*64, 'CWP_APACHE_SHA256': '0'*64,
    }
    with patch.dict(a.os.environ, binding_environment, clear=False):
        parsed, binding_errors = a.bindings_from_environment()
    check('Separate scalar job bindings construct one exact bounded object',
          not binding_errors and parsed['bootstrap']['artifact_id']=='90'
          and parsed['native-browser']['checkpoint_id']=='9')
    for name, value, owner, key in (
        ('CWP_BUILD_ID','0','build','artifact_id'),
        ('CWP_BUILD_SHA256','sha256:'+'5'*64,'build','sha256'),
        ('CWP_BUILD_RESULT','successful','build','result'),
        ('CWP_APACHE_ID','4\ninjected=yes','apache','artifact_id')):
        with patch.dict(a.os.environ,{**binding_environment,name:value},clear=False):
            parsed, binding_errors=a.bindings_from_environment()
        check('Separate scalar binding refuses '+name,
              binding_errors and parsed[owner][key]=='')
    transfer = tmp / 'input'; input_sha = a.create_inputs(source, ctx, transfer)
    obj = a.verify_bundle(transfer, 'inputs', ctx, input_sha)
    check('Input binds all27 public fixture trees plus exact package/checksum files', len(a.FIXTURES - {'released-1.25.0'}) == 27 and 'dist/SHA256SUMS.txt' in obj['files'])
    additional_baseline_checks(tmp, ctx, source, transfer, input_sha)
    for lane in a.LANES[1:]:
        target = tmp / ('receive-' + lane); target.mkdir()
        (target / 'qa').mkdir()
        a.receive_inputs(transfer, target, ctx, input_sha, lane)
        check('Exact input materializes safely for ' + lane, (target / 'test-runtime/legacy/.htaccess').read_bytes() == b'Deny public listing')
        check('Both original published archives and distinct1.25 members reach ' + lane,
              (target / 'test-runtime' / a.PUBLISHED_BASELINE).read_bytes() == synthetic_baseline()
              and (target / 'test-runtime' / a.PUBLISHED_BASELINE_126).read_bytes() == synthetic_baseline_126()
              and (target / 'test-runtime/released-1.25.0/includes/public.php').read_bytes() == b'public synthetic 1.25 bytes')
        check('Only native/browser inherits build QA ' + lane, (target / 'qa/build-results.txt').exists() == (lane == 'native-browser'))
        check('Each child saves same-attempt immutable input receipt ' + lane, a.load(target / '.acceptance/input-receipt.json') == {'identity': ctx, 'input_sha256': input_sha, 'lane': lane})
        deny('Input materialization never overwrites an earlier child ' + lane, lambda t=target,l=lane: a.receive_inputs(transfer,t,ctx,input_sha,l))
    for field, value in [('attempt', '2'), ('run_id', '124'), ('ci_sha', '1' * 40), ('source_sha', '2' * 40), ('tree', '3' * 40), ('repository', 'foreign/repo'), ('workflow_sha256', '4' * 64), ('reports_sha256', '5' * 64)]:
        changed = {**ctx, field: value}
        deny('Input refuses mismatched ' + field, lambda c=changed: a.verify_bundle(transfer, 'inputs', c, input_sha))
    for environment in ({'php':'8.2','database':'mariadb-10.11'},{'php':'8.3','database':'mysql-8.4'}):
        changed={**ctx,'environment':environment}
        deny('Input refuses mismatched runtime '+json.dumps(environment,sort_keys=True),lambda c=changed:a.verify_bundle(transfer,'inputs',c,input_sha))
    deny('Input refuses missing expected digest', lambda: a.verify_bundle(transfer, 'inputs', ctx, ''))
    deny('Input refuses changed manifest bytes', lambda: a.verify_bundle(transfer, 'inputs', ctx, '0' * 64))
    broken = tmp / 'broken'; shutil.copytree(transfer, broken)
    archive = broken / 'inputs.zip'; data = archive.read_bytes(); archive.write_bytes(data[:-1] + bytes([data[-1] ^ 1]))
    deny('Input refuses corrupt outer bytes before extraction', lambda: a.verify_bundle(broken, 'inputs', ctx, input_sha))
    duplicate=tmp/'duplicate.json';blob(duplicate,b'{"identity":1,"identity":2}')
    deny('Duplicate JSON keys cannot hide competing identities',lambda:a.load(duplicate))
    bad_source=tmp/'private-source';shutil.copytree(source,bad_source);blob(bad_source/'test-runtime/legacy/config.php',b'private synthetic')
    deny('Actual input packing rejects private configuration inside public tree',lambda:a.create_inputs(bad_source,ctx,tmp/'private-input'))
    changed=tmp/'changed-member';shutil.copytree(transfer,changed)
    p=changed/'inputs.zip'
    with zipfile.ZipFile(p) as z:members={n:z.read(n) for n in z.namelist()}
    members['test-runtime/legacy/.htaccess']=b'altered public member'
    with zipfile.ZipFile(p,'w') as z:
        for n,data in members.items():z.writestr(n,data)
    manifest=a.load(changed/'inputs.json');manifest['archive']=a.file_facts(p);a.write(changed/'inputs.json',manifest)
    deny('Rehashed outer ZIP still refuses member content mismatch',lambda:a.verify_bundle(changed,'inputs',ctx,a.digest(changed/'inputs.json')))
    del members['test-runtime/legacy/.htaccess']
    with zipfile.ZipFile(p,'w') as z:
        for n,data in members.items():z.writestr(n,data)
    manifest['archive']=a.file_facts(p);a.write(changed/'inputs.json',manifest)
    deny('Rehashed ZIP still refuses missing member',lambda:a.verify_bundle(changed,'inputs',ctx,a.digest(changed/'inputs.json')))
    for name in ['../escaped', '/absolute', 'a/../b', 'a\\b', 'C:/outside', 'a//b', './a', 'a/./b', 'a\x00b']:
        deny('Noncanonical member refused ' + repr(name), lambda n=name: a.safe_name(n))
    for name in ['test-runtime/private/key.txt', 'test-runtime/config-fixture.php', 'test-runtime/legacy/config.php', 'test-runtime/legacy/.installed.php', 'test-runtime/legacy/server.key', 'qa/session.php', 'test-runtime/build-guards-private/fake.php']:
        try: allowed = a.input_allowed(name)
        except ValueError: allowed = False
        check('Private/unapproved input refused ' + name, not allowed)
    # Test malformed ZIPs with internally matching outer metadata: member rules must still reject.
    for title, names, mode in [('duplicate', ['same','same'], None), ('case collision', ['Same','same'], None), ('traversal', ['../outside'], None), ('symlink', ['link'], 0o120777)]:
        p = tmp / (title.replace(' ', '-') + '.zip'); files = {}
        import warnings
        with warnings.catch_warnings():
            warnings.simplefilter('ignore', UserWarning)
            with zipfile.ZipFile(p, 'w') as z:
                for n in names:
                    info = zipfile.ZipInfo(n)
                    if mode: info.external_attr = mode << 16
                    z.writestr(info, b'x'); files[n] = {'size': 1, 'sha256': hashlib.sha256(b'x').hexdigest()}
        deny('ZIP refuses ' + title + ' independently of envelope hash', lambda p=p,f=files: a.inspect_archive(p, f))
    # A complete four-partition synthetic run exercises the real seal and aggregate paths.
    incoming = tmp / 'partitions'; bindings = {'bootstrap': bootstrap_binding}; lane_roots = {}
    bindings['composition'] = composition_evidence(incoming / 'composition', ctx)
    for i,lane in enumerate(a.LANES):
        root = tmp / ('job-' + lane); root.mkdir(); lane_roots[lane] = root
        if lane == 'build': shutil.copytree(source / 'dist', root / 'dist'); shutil.copytree(source / 'qa', root / 'qa')
        elif lane == 'native-browser': shutil.copytree(source / 'qa', root / 'qa'); named(root / 'qa/http-results.json'); blob(root / 'qa/actual-view.png', b'exact image bytes')
        elif lane == 'recovery': named(root / 'qa/structure-results.json')
        else: named(root / 'qa/apache-results.json')
        package_source_receipts(root, lane)
        d = a.seal(root,ctx,incoming/lane,lane,outcomes(lane),input_sha)
        bindings[lane] = partition_binding(
            'success', str(i+1), d,
            **({'input_sha256': input_sha, 'inputs_id': '8',
                'inputs_artifact_digest': '5' * 64} if lane == 'build' else {}),
            **({'checkpoint_id': '9', 'checkpoint_digest': '6' * 64}
               if lane == 'native-browser' else {}))
    expected = {'browser':['build-guards-results.json','parallel-helper-tests.json','http-results.json','build-environment-results.json'],
                'final':['build-guards-results.json','parallel-helper-tests.json','http-results.json','structure-results.json','apache-results.json','build-environment-results.json']}
    count = 0
    def combined(b=bindings, inc=incoming, cp=False, exp=expected):
        nonlocal count
        count += 1; root = tmp / ('aggregate-' + str(count)); root.mkdir()
        result = a.aggregate(root,ctx,inc,b,exp,cp,bootstrap)
        return result, root
    result, target = combined()
    check('Complete exact four-partition run assembles all named reports', result['complete'] and result['full_partition_checks_passed'] and set(result['reports']) == set(expected['final']))
    check('Final requires and records exact same-attempt full-composition evidence',
          result['composition_evidence']['artifact_id'] == bindings['composition']['artifact_id']
          and result['composition_evidence']['count'] == 1)
    check('Final carries exact browser screenshot bytes', (target/'qa/actual-view.png').read_bytes()==b'exact image bytes')
    check('Final retains distinct package-source receipts from every acceptance lane',
          all(a.load(target/'qa'/(lane+'-'+receipt))['lane_fixture']==lane
              for lane in a.LANES for receipt in a.PACKAGE_SOURCE_QA))
    check('Checkpoint is the same immutable QA snapshot used by final', all(p.read_bytes()==(target/'qa'/p.name).read_bytes() for p in (lane_roots['native-browser']/'.acceptance/checkpoint/qa').iterdir()))
    check('Final packages remain exact original build', all(a.digest(p)==a.digest(target/'dist'/p.name) for p in (source/'dist').iterdir()))
    check('Final records every immutable partition ID and digest', all(result['partitions'][n]['artifact_id']==bindings[n]['artifact_id'] and result['partitions'][n]['manifest_sha256']==bindings[n]['sha256'] for n in a.LANES))
    b=copy.deepcopy(bindings)
    for lane in ['recovery','apache']:
        b[lane]={'result':'skipped','artifact_id':'','artifact_digest':'','sha256':''}
    result,_=combined(b,cp=True)
    check('Deliberate checkpoint has complete limited evidence, never full acceptance', result['complete'] and not result['full_partition_checks_passed'] and result['mode']=='checkpoint' and result['composition_evidence'])
    b['apache']['result']='cancelled';result,_=combined(b,cp=True)
    check('Checkpoint does not disguise cancellation as intentional skip', not result['complete'])
    for lane in a.LANES:
        for state in ['failure','cancelled','skipped']:
            b=copy.deepcopy(bindings);b[lane]['result']=state;result,root=combined(b)
            check('Non-successful '+lane+' '+state+' remains incomplete with partial evidence', not result['complete'] and (root/'qa/http-results.json').exists())
        b=copy.deepcopy(bindings);b[lane]['artifact_id']='';result,root=combined(b)
        check('Missing '+lane+' artifact cannot become success', not result['complete'] and lane not in result['partitions'])
    for state in ['failure', 'cancelled', 'skipped']:
        b=copy.deepcopy(bindings);b['composition']['result']=state;result,_=combined(b)
        check('Non-successful composition '+state+' remains incomplete',
              not result['complete'] and not result['composition_evidence'])
    b=copy.deepcopy(bindings);b['composition']['artifact_id']='';result,_=combined(b)
    check('Missing composition artifact cannot become success', not result['complete'] and not result['composition_evidence'])
    b=copy.deepcopy(bindings);b['composition']['artifact_digest']='sha256:'+'7'*64;result,_=combined(b)
    check('Malformed composition artifact digest cannot become success', not result['complete'] and not result['composition_evidence'])
    bad_composition=tmp/'bad-composition';shutil.copytree(incoming,bad_composition)
    receipt=a.load(bad_composition/'composition/composition-source.json');receipt['source_sha']='0'*40
    a.write(bad_composition/'composition/composition-source.json',receipt)
    result,_=combined(bindings,bad_composition)
    check('Wrong composition source receipt cannot become success', not result['complete'] and not result['composition_evidence'])
    extra_composition=tmp/'extra-composition';shutil.copytree(incoming,extra_composition)
    blob(extra_composition/'composition/unreviewed.txt')
    result,_=combined(bindings,extra_composition)
    check('Extra composition evidence file cannot become success', not result['complete'] and not result['composition_evidence'])
    b=copy.deepcopy(bindings);b['native-browser']['sha256']='0'*64;result,root=combined(b)
    check('Corrupt partition digest is refused while other evidence survives', not result['complete'] and 'native-browser' not in result['partitions'] and (root/'qa/structure-results.json').exists())
    b=copy.deepcopy(bindings);b['build']['input_sha256']='0'*64;result,_=combined(b)
    check('Different input generation cannot mix into final', not result['complete'] and set(result['partitions'])=={'build'})
    b=copy.deepcopy(bindings);b['apache']['artifact_id']=b['recovery']['artifact_id'];result,_=combined(b)
    check('Duplicate artifact IDs never masquerade as independent jobs', not result['complete'])
    b=copy.deepcopy(bindings);b['composition']['artifact_id']=b['build']['artifact_id'];result,_=combined(b)
    check('Composition artifact ID cannot duplicate a partition artifact', not result['complete'])
    b=copy.deepcopy(bindings);b['bootstrap']['artifact_id']=b['build']['artifact_id'];result,_=combined(b)
    check('Bootstrap artifact ID cannot duplicate a partition artifact', not result['complete'])
    b=copy.deepcopy(bindings);b['build']['inputs_id']=b['bootstrap']['artifact_id'];result,_=combined(b)
    check('Build input artifact ID cannot duplicate bootstrap evidence', not result['complete'])
    b=copy.deepcopy(bindings);b['native-browser']['checkpoint_id']=b['recovery']['artifact_id'];result,_=combined(b)
    check('Browser checkpoint ID cannot duplicate another partition', not result['complete'])
    b=copy.deepcopy(bindings);b['apache']['artifact_digest']='sha256:'+'4'*64;result,_=combined(b)
    check('Malformed partition artifact digest cannot become acceptance',
          not result['complete'] and 'apache' not in result['partitions'])
    changed_context={**ctx,'attempt':'2'}
    first_attempt_root=tmp/'aggregate-attempt-two';first_attempt_root.mkdir()
    first_attempt=a.aggregate(first_attempt_root,changed_context,incoming,bindings,expected,
                              bootstrap_evidence=bootstrap)
    check('Full acceptance explicitly rejects a later workflow attempt',
          'Full acceptance requires first workflow attempt' in first_attempt['errors'])
    b=copy.deepcopy(bindings);b['native-browser']['checkpoint_id']='';result,_=combined(b)
    check('Missing checkpoint upload cannot pass final acceptance', not result['complete'] and 'native-browser' in result['partitions'])
    for title, change in [('cross-attempt',lambda o:o['identity'].update(attempt='2')),('missing steps',lambda o:o.update(steps={})),('wrong lane',lambda o:o.update(lane='build'))]:
        inc=tmp/('changed-'+title);shutil.copytree(incoming,inc);path=inc/'native-browser/partition.json';o=a.load(path);change(o);a.write(path,o)
        b=copy.deepcopy(bindings);b['native-browser']['sha256']=a.digest(path);result,_=combined(b,inc)
        check('Internally hashed '+title+' partition is refused', not result['complete'] and 'native-browser' not in result['partitions'])
    # Re-seal an explicitly failed report; truthful output is preserved rather than discarded.
    failed_root=tmp/'failed-native';shutil.copytree(lane_roots['native-browser'],failed_root);named(failed_root/'qa/http-results.json',False)
    inc=tmp/'failed-partitions';shutil.copytree(incoming,inc);remove_partition(inc/'native-browser')
    # The copied immutable checkpoint is not an input to the new synthetic seal.
    # Use a different snapshot root by omitting the prior metadata tree from copies.
    old=failed_root/'.acceptance/checkpoint'
    if old.exists():
        assert old.resolve().is_relative_to(tmp.resolve());shutil.rmtree(old)
    package_source_receipts(failed_root, 'native-browser')
    b=copy.deepcopy(bindings);b['native-browser']['sha256']=a.seal(failed_root,ctx,inc/'native-browser','native-browser',outcomes('native-browser'),input_sha)
    result,root=combined(b,inc)
    check('Named failure beats successful job labels and remains available', not result['complete'] and result['reports']['http-results.json']['failed_names']==['Synthetic exact check'] and a.load(root/'qa/http-results.json')['passed'] is False)
    exp=copy.deepcopy(expected);exp['final'].append('missing-native-results.json');result,_=combined(exp=exp)
    check('Missing expected named report cannot pass', not result['complete'])
    exp=copy.deepcopy(expected);exp['final'].remove('apache-results.json');result,_=combined(exp=exp)
    check('Unexpected named report forces expectation review', not result['complete'])
    # Shared build facts may repeat only byte-identically in native/browser.
    root=tmp/'collision-native';shutil.copytree(lane_roots['native-browser'],root);blob(root/'qa/build-results.txt',b'changed build')
    package_source_receipts(root, 'native-browser')
    inc=tmp/'collision-parts';shutil.copytree(incoming,inc);remove_partition(inc/'native-browser')
    old=root/'.acceptance/checkpoint'
    if old.exists():
        assert old.resolve().is_relative_to(tmp.resolve());shutil.rmtree(old)
    b=copy.deepcopy(bindings);b['native-browser']['sha256']=a.seal(root,ctx,inc/'native-browser','native-browser',outcomes('native-browser'),input_sha)
    result,_=combined(b,inc)
    check('Changed duplicate build evidence cannot silently overwrite', not result['complete'] and 'native-browser' not in result['partitions'])
    inc=tmp/'case-alias-parts';shutil.copytree(incoming,inc);b=copy.deepcopy(bindings)
    for lane,name in [('native-browser','Apache-error.log'),('apache','apache-error.log')]:
        root=tmp/('case-alias-'+lane);shutil.copytree(lane_roots[lane]/'qa',root/'qa');blob(root/'qa'/name,b'case collision')
        package_source_receipts(root, lane)
        target=inc/lane;assert target.resolve().is_relative_to(tmp.resolve());shutil.rmtree(target)
        b[lane]['sha256']=a.seal(root,ctx,target,lane,outcomes(lane),input_sha)
    result,_=combined(b,inc)
    check('Cross-partition case alias is refused by explicit global ownership before extraction',
          not result['complete'] and 'apache' not in result['partitions'] and 'apache: Case-colliding evidence path' in result['errors'])
    root=tmp/'integer-report';path=root/'qa/counts.json'
    rows=[{'name':'First count','passed':True},{'name':'Second count','passed':True}]
    a.write(path,{'passed':2,'checks':rows,'failed':0})
    check('Existing integer aggregate report accepts exact passing execution count',a.reports(root)['counts.json']['passed'])
    a.write(path,{'passed':1,'checks':rows,'failed':0})
    check('Incorrect integer aggregate count cannot mask named outcomes',not a.reports(root)['counts.json']['passed'])
    a.write(path,{'passed':2,'checks':rows,'error':'synthetic failure'})
    check('Integer aggregate with failure detail remains failed',not a.reports(root)['counts.json']['passed'])
    for lane,name in [('apache','qa/http-results.json'),('recovery','qa/apache-results.json'),('native-browser','qa/structure-results.json'),('build','test-runtime/private/key.txt')]:
        check('Evidence ownership refuses '+lane+' '+name, not a.evidence_allowed(name,lane))
    for lane in a.LANES:
        check('Evidence ownership admits only exact lane-namespaced package-source receipts '+lane,
              all(a.evidence_allowed('qa/'+lane+'-'+name,lane) for name in a.PACKAGE_SOURCE_QA)
              and not a.evidence_allowed('qa/ubuntu-apt-source.json',lane)
              and not a.evidence_allowed('qa/'+lane+'-ubuntu-apt-source.json.bak',lane)
              and not a.evidence_allowed('qa/other-ubuntu-apt-source.json',lane)
              and not a.evidence_allowed('qa/Ubuntu-apt-source.json',lane))
    duplicate_receipt=tmp/'duplicate-package-source';(duplicate_receipt/'qa').mkdir(parents=True)
    a.write(duplicate_receipt/'qa/ubuntu-apt-source.json',{'passed':True})
    a.write(duplicate_receipt/'qa/build-ubuntu-apt-source.json',{'passed':True})
    deny('Package-source sealing refuses any pre-namespaced receipt',
         lambda:a.seal(duplicate_receipt,ctx,tmp/'duplicate-package-source-output','build',outcomes('build'),''))
    missing_receipt=tmp/'missing-package-source';(missing_receipt/'qa').mkdir(parents=True)
    for receipt in sorted(a.PACKAGE_SOURCE_QA)[:-1]:
        a.write(missing_receipt/'qa'/receipt,{'passed':True})
    deny('Successful setup refuses a missing package-source receipt',
         lambda:a.seal(missing_receipt,ctx,tmp/'missing-package-source-output','native-browser',outcomes('native-browser'),input_sha))
    directory_receipt=tmp/'directory-package-source';(directory_receipt/'qa').mkdir(parents=True)
    for receipt in a.PACKAGE_SOURCE_QA:
        a.write(directory_receipt/'qa'/receipt,{'passed':True})
    directory_target=directory_receipt/'qa'/sorted(a.PACKAGE_SOURCE_QA)[0];directory_target.unlink();directory_target.mkdir()
    deny('Package-source sealing refuses a receipt directory',
         lambda:a.seal(directory_receipt,ctx,tmp/'directory-package-source-output','native-browser',outcomes('native-browser'),input_sha))
    symlink_receipt=tmp/'symlink-package-source';(symlink_receipt/'qa').mkdir(parents=True)
    for receipt in a.PACKAGE_SOURCE_QA:
        a.write(symlink_receipt/'qa'/receipt,{'passed':True})
    receipt_names=sorted(a.PACKAGE_SOURCE_QA);symlink_target=symlink_receipt/'qa'/receipt_names[0];symlink_target.unlink()
    try:symlink_target.symlink_to(symlink_receipt/'qa'/receipt_names[1])
    except OSError:pass
    else:
        deny('Package-source sealing refuses a receipt symlink',
             lambda:a.seal(symlink_receipt,ctx,tmp/'symlink-package-source-output','native-browser',outcomes('native-browser'),input_sha))
    partial_receipt=tmp/'partial-package-source';(partial_receipt/'qa').mkdir(parents=True)
    a.write(partial_receipt/'qa/ubuntu-apt-source-preflight.json',{'passed':False,'failure':'synthetic'})
    failed_steps=outcomes('native-browser');failed_steps['setup']='failure'
    partial_digest=a.seal(partial_receipt,ctx,tmp/'partial-package-source-output','native-browser',failed_steps,input_sha)
    partial_manifest=a.verify_bundle(tmp/'partial-package-source-output','partition',ctx,partial_digest)
    check('Failed setup preserves its available receipt without inventing missing evidence',
          set(partial_manifest['files'])=={'qa/native-browser-ubuntu-apt-source-preflight.json'}
          and partial_manifest['steps']['setup']=='failure')
    snapshot_root=tmp/'access-snapshot-report';snapshot_name='stackcp-access-read-snapshot-native-results.json';seed_name='stackcp-access-read-snapshot-seed.json'
    named(snapshot_root/'qa'/snapshot_name);a.write(snapshot_root/'qa'/seed_name,{'passed':True,'scope':'Synthetic metadata, not acceptance','prefix':'sapr_','linked_packages':21,'local_assignments':20})
    check('Finite access snapshot seed stays diagnostic metadata beside its required report',set(a.reports(snapshot_root))=={snapshot_name} and a.evidence_allowed('qa/'+seed_name,'native-browser') and not a.input_allowed('qa/'+seed_name))
    named(snapshot_root/'qa'/snapshot_name,False)
    check('Successful seed cannot mask a failed access snapshot native report',not a.reports(snapshot_root)[snapshot_name]['passed'])
    from delivery_evidence_cases import run as delivery_evidence_cases
    delivery_evidence_cases(a, ROOT, tmp/'delivery-evidence', check, deny, context, fixtures, outcomes,
                            package_source_receipts)
    from acceptance_environment_test import run as environment_checks
    environment_checks(a,check,deny,tmp)
    # Retain reviewed driver bytes and the complete predecessor command sequence.
    from provider_browser_fixture_provenance import source as fixture_predecessor_source
    from standalone_repair_provenance import validate as validate_standalone_repairs
    from combined_repair_provenance import validate as validate_repairs
    provider_validations = (
        (validate_standalone_repairs, ('docs/STANDALONE_ACCEPTANCE_REPAIRS.json',)),
        (validate_repairs, ('docs/COMBINED_ACCEPTANCE_REPAIR_SOURCE.json',
                            'docs/COMBINED_ACCEPTANCE_REMAINING_SOURCE.json')),
    )
    for outcome in composition.provider_browser_artifact_validations(ROOT, provider_validations):
        check(outcome['name'], outcome['passed'])
    contract=a.load(ROOT/'tools/acceptance-contract.json')
    recurring_path='tests/recurring_billing_cases.py'
    check('Recurring browser correction retains its original live source binding',
          hashlib.sha256(fixture_predecessor_source(ROOT,recurring_path)).hexdigest()
          ==contract['release_acceptance_corrections']['source_sha256'][recurring_path])
    from cloud_site_requests_wiring import predecessor_bytes
    software_apache_appendix="""                software=session.get(url+'/portal/index.php?software=1')
                check(label+suffix+' anonymous My Software route resolves safely at installed base path',
                      software.status_code==200 and 'Software & Licenses' not in software.text
                      and ('Sign in' in software.text or 'Client Portal' in software.text))
                download=session.get(url+'/api/software-download.php?id=1&license=1')
                check(label+suffix+' anonymous software download endpoint resolves and denies access',
                      download.status_code==403)
                validation=session.post(url+'/api/validate.php',json={'license_key':'short','domain':'example.com'})
                check(label+suffix+' software validation endpoint resolves with bounded input error',
                      validation.status_code==400 and validation.json()=={'authorized':False,'error':'Invalid license key format'})
                webhook=session.get(url+'/api/software-webhook.php')
                check(label+suffix+' software webhook endpoint resolves and requires POST',
                      webhook.status_code==405)
                for internal in ['app/licenses/software_products.php','app/licenses/software_grants.php',
                                 'app/billing/software_orders.php','database/migrations/software_commerce_migrate.php']:
                    protected=session.get(url+'/'+internal)
                    check(label+suffix+' software internal route protected '+internal,
                          protected.status_code in [403,404] and '<?php' not in protected.text)
"""
    for path,expected_hash in contract['unchanged_test_sha256'].items():
        from backups_acceptance_wiring import predecessor_browser
        retained=predecessor_browser(ROOT,contract).encode() if path=='tests/browser_acceptance.py' else predecessor_bytes(ROOT,path,contract)
        from communication_browser_fixture_provenance import PATHS as communication_paths, predecessor as communication_predecessor
        if path in communication_paths:
            retained=communication_predecessor(ROOT,path,retained)
        from core_browser_fixture_provenance import PATHS as core_browser_paths, predecessor as core_browser_predecessor
        if path in core_browser_paths:
            retained=core_browser_predecessor(ROOT,path,retained)
        if path in ('tests/structure_helpers.py','tests/staff_cases.py'):
            from browser_owner_fixture_provenance import predecessor as browser_owner_predecessor
            retained=browser_owner_predecessor(ROOT,path,retained)
        if path=='tests/stackcp_access_read_snapshot_native.php':
            from standalone_repair_provenance import predecessor as standalone_predecessor
            retained=standalone_predecessor(ROOT,path,retained)
        if path=='tests/apache_acceptance.py':
            from combined_repair_provenance import predecessor as repaired_predecessor
            retained=repaired_predecessor(ROOT,path,retained)
            appendix=software_apache_appendix.encode()
            check('Software Apache acceptance appendix is exact and additive',
                  retained.count(appendix)==1)
            retained=retained.replace(appendix,b'',1)
        check('Original test source retained '+path, hashlib.sha256(retained).hexdigest()==expected_hash)
    workflow=(ROOT/'.github/workflows/application-tests.yml').read_text()
    native=workflow.split('      - name: Native database, upgrade and authorization integration\n        id: native\n        run: |\n',1)[1].split('      - name: Real HTTP',1)[0]
    native_commands=[line.strip() for line in native.splitlines()]
    cloud_intake_additions=contract['cloud_site_intake']['additions']
    project_notes_ext=contract.get('project_private_notes_native_command_extension')
    project_notes_reports=[]
    if project_notes_ext:
        additions=project_notes_ext['additions'];after=project_notes_ext['after']
        check('Private project note commands are one exact additive extension',
              len(native_commands)==project_notes_ext['predecessor_native_count']+len(additions)
              and native_commands==contract['native_commands']
              and all(native_commands.count(command)==1
                      and native_commands.index(after[command])+1==native_commands.index(command)
                      for command in additions))
        retained=[command for command in native_commands if command not in additions]
        check('Private project note additions retain the complete predecessor recipe',
              len(retained)==project_notes_ext['predecessor_native_count']
              and hashlib.sha256(json.dumps(retained,separators=(',',':')).encode()).hexdigest()
              ==project_notes_ext['predecessor_native_sha256'])
        for path,expected_hash in project_notes_ext['source_sha256'].items():
            current=ROOT.joinpath(path).read_bytes().replace(b'\r\n',b'\n')
            check('Private project note acceptance source identity '+path,
                  hashlib.sha256(current).hexdigest()==expected_hash)
        registry=a.load(ROOT/'tools/acceptance-reports.json')
        project_notes_reports=project_notes_ext['reports']
        for mode in ('browser','final'):
            current=registry[mode]
            check('Private project note reports are exact and additive in '+mode,
                  all(current.count(report)==1 for report in project_notes_reports)
                  and len(current)==len(set(current)))
            predecessor=[report for report in current if report not in project_notes_reports]
            expected=project_notes_ext['predecessor_reports'][mode]
            check('Private project note reports retain the exact predecessor inventory in '+mode,
                  len(predecessor)==expected['count']
                  and hashlib.sha256(json.dumps(predecessor,separators=(',',':')).encode()).hexdigest()
                  ==expected['sha256'])
        native_commands=retained;contract={**contract,'native_commands':native_commands}
    payment_ext=contract.get('hosting_payment_acceptance_extension')
    if payment_ext:
        additions=payment_ext['additions'];position=native_commands.index(payment_ext['additions_after'])+1
        check('Hosting checkout and payment commands are one exact additive extension',
              len(native_commands)==payment_ext['predecessor_native_count']+len(additions)
              and native_commands==contract['native_commands']
              and native_commands[position:position+len(additions)]==additions
              and all(native_commands.count(command)==1 for command in additions))
        retained=[command for command in native_commands if command not in additions]
        check('Hosting payment additions retain the complete predecessor recipe',
              len(retained)==payment_ext['predecessor_native_count']
              and hashlib.sha256(json.dumps(retained,separators=(',',':')).encode()).hexdigest()==payment_ext['predecessor_native_sha256'])
        browser=workflow.split('      - name: Real HTTP and Chromium application workflows\n        id: browser\n        run: |\n',1)[1].split('      - name: Verify shipping source after this job, including failure',1)[0]
        browser_commands=[line.strip() for line in browser.splitlines()]
        check('Packaged hosting browser proof is one exact additive application command',
              browser_commands==[payment_ext['browser_addition_after'],payment_ext['browser_addition']])
        for path,expected_hash in payment_ext['source_sha256'].items():
            current=ROOT.joinpath(path).read_bytes().replace(b'\r\n',b'\n')
            current=ux08_payment_fulfillment_validation_lock_predecessor(path,current)
            current=ux08_payment_fulfillment_lock_predecessor(path,current)
            current=ux08_payment_expected_diagnostic_predecessor(path,current)
            current=ux08_payment_form_label_predecessor(path,current)
            current=ux08_payment_form_diagnostic_predecessor(path,current)
            current=ux08_payment_current_publication_predecessor(path,current)
            check('Hosting payment acceptance source identity '+path,
                  hashlib.sha256(current).hexdigest()==expected_hash)
        registry=a.load(ROOT/'tools/acceptance-reports.json')
        for mode in ('browser','final'):
            current=[report for report in registry[mode] if report not in project_notes_reports]
            check('Hosting payment reports are required once in '+mode,
                  all(current.count(report)==1 for report in payment_ext['reports']) and len(current)==len(set(current)))
            predecessor=[report for report in current if report not in payment_ext['reports']]
            expected=payment_ext['predecessor_reports'][mode]
            check('Hosting payment reports retain the exact '+mode+' predecessor inventory',
                  len(predecessor)==expected['count']
                  and hashlib.sha256(json.dumps(predecessor,separators=(',',':')).encode()).hexdigest()==expected['sha256'])
        expected_captures=['Hosting-Payment-'+stage+'-'+size+'.png' for stage in ('Awaiting','Paid-Setup-Pending','Active','VPS-Unavailable') for size in ('Desktop','Mobile')]
        check('Hosting payment extension binds all eight exact installed captures',payment_ext['screenshots']==expected_captures)
        native_commands=retained;contract={**contract,'native_commands':native_commands}
    identity_ext=contract.get('client_identity_native_command_extension')
    if identity_ext:
        additions=identity_ext['additions'];position=native_commands.index(identity_ext['additions_after'])+1
        check('Public client identity commands are one exact additive extension',
              len(native_commands)==identity_ext['predecessor_native_count']+len(additions)
              and native_commands==contract['native_commands']
              and native_commands[position:position+len(additions)]==additions
              and all(native_commands.count(command)==1 for command in additions))
        retained=[command for command in native_commands if command not in additions]
        check('Public client identity additions retain the complete predecessor recipe',
              len(retained)==identity_ext['predecessor_native_count']
              and hashlib.sha256(json.dumps(retained,separators=(',',':')).encode()).hexdigest()==identity_ext['predecessor_native_sha256'])
        for path,expected_hash in identity_ext['source_sha256'].items():
            current=ROOT.joinpath(path).read_bytes().replace(b'\r\n',b'\n')
            current=project_mail_reply_forward_artifact_predecessor(path,current)
            current=project_private_notes_artifact_predecessor(path,current)
            current=ux08_artifact_predecessor(path,current)
            check('Public client identity source identity '+path,
                  hashlib.sha256(current).hexdigest()==expected_hash)
        registry=a.load(ROOT/'tools/acceptance-reports.json')
        for report in identity_ext['reports']:
            check('Public client identity report is required in browser and final evidence '+report,
                  registry['browser'].count(report)==1 and registry['final'].count(report)==1)
        native_commands=retained;contract={**contract,'native_commands':native_commands}
    database_ext=contract.get('database_schema_native_command_extension')
    if database_ext:
        additions=database_ext['additions'];position=native_commands.index(database_ext['additions_after'])+1
        check('Reviewed database commands are one exact additive extension',
              len(native_commands)==database_ext['predecessor_native_count']+len(additions)+len(cloud_intake_additions)
              and native_commands==contract['native_commands']
              and native_commands[position:position+len(additions)]==additions
              and all(native_commands.count(command)==1 for command in additions))
        native_commands=[command for command in native_commands if command not in additions]
        database_predecessor=[command for command in native_commands if command not in cloud_intake_additions]
        check('Reviewed database additions retain the complete predecessor recipe',
              len(database_predecessor)==database_ext['predecessor_native_count']
              and hashlib.sha256(json.dumps(database_predecessor,separators=(',',':')).encode()).hexdigest()==database_ext['predecessor_native_sha256'])
        for path,expected_hash in database_ext['source_sha256'].items():
            retained=ROOT.joinpath(path).read_bytes().replace(b'\r\n',b'\n')
            retained=project_mail_reply_forward_artifact_predecessor(path,retained)
            retained=project_private_notes_artifact_predecessor(path,retained)
            retained=ux08_artifact_predecessor(path,retained)
            check('Reviewed database source identity '+path,
                  hashlib.sha256(retained).hexdigest()==expected_hash)
        registry=a.load(ROOT/'tools/acceptance-reports.json')
        for report in database_ext['reports']:
            check('Reviewed database report is required in browser and final evidence '+report,
                  registry['browser'].count(report)==1 and registry['final'].count(report)==1)
        contract={**contract,'native_commands':native_commands}
    ext=contract.get('non20i_native_command_extension')
    if ext:
        additions=ext['additions']
        check('Backup command is an exact additive extension',len(native_commands)==ext['predecessor_native_count']+len(additions)+len(cloud_intake_additions) and native_commands==contract['native_commands'])
        check('Backup command retains exact predecessor ordering',all(native_commands.count(command)==1 and native_commands.index(ext['after'][command])+1==native_commands.index(command) for command in additions))
        native_commands=[command for command in native_commands if command not in additions]
        backup_predecessor=[command for command in native_commands if command not in cloud_intake_additions]
        check('All previous native commands are retained byte-for-byte',len(backup_predecessor)==ext['predecessor_native_count'] and hashlib.sha256(json.dumps(backup_predecessor,separators=(',',':')).encode()).hexdigest()==ext['predecessor_native_sha256'])
        for path,expected_hash in ext['source_sha256'].items():
            retained=ux08_artifact_predecessor(path,ROOT.joinpath(path).read_bytes().replace(b'\r\n',b'\n'))
            check('Backup fixture identity '+path,hashlib.sha256(retained).hexdigest()==expected_hash)
        contract={**contract,'native_commands':native_commands}
    software_native=contract['software_commerce_native_command']
    software_additions=software_native['additions']
    software_position=native_commands.index(software_native['additions_after'])+1
    check('Software commerce native acceptance command is additive and ordered',
          software_additions==['"$PHP_BINARY" tests/software_commerce_native.php']
          and native_commands[software_position:software_position+1]==software_additions
          and native_commands.count(software_additions[0])==1)
    retained_native=[command for command in native_commands if command not in software_additions]
    software_predecessor=[command for command in retained_native if command not in cloud_intake_additions]
    check('Software commerce native acceptance preserves the exact160-command predecessor recipe',
          len(software_predecessor)==software_native['predecessor_count']==160
          and hashlib.sha256(json.dumps(software_predecessor,separators=(',',':')).encode()).hexdigest()
              ==software_native['predecessor_sha256'])
    native_commands=retained_native
    contract={**contract,'native_commands':native_commands}
    from cloud_site_intake_wiring import verify as cloud_intake_wiring
    native_commands=cloud_intake_wiring(
        ROOT,contract,workflow,native_commands,check,project_private_notes_static_intake_predecessor)
    contract={**contract,'native_commands':native_commands}
    from cloud_site_requests_wiring import verify as cloud_request_wiring
    native_commands=cloud_request_wiring(ROOT,contract,workflow,native_commands,check)
    contract={**contract,'native_commands':native_commands}
    from reset_template_acceptance_contract import predecessor_contract
    contract,native_commands=predecessor_contract(ROOT,contract,native_commands,check)
    import_contract=contract['provider_catalog_import'];import_commands=import_contract['additions']
    check('Import additions retain the complete selected-runtime recipe',len(native_commands)==152 and native_commands==contract['native_commands'])
    import_position=native_commands.index(import_contract['additions_after'])+1
    check('Three import commands occur once after the existing catalog native fixture',len(import_commands)==len(set(import_commands))==3 and native_commands[import_position:import_position+3]==import_commands and all(native_commands.count(command)==1 for command in import_commands))
    native_commands=[command for command in native_commands if command not in import_commands]
    check('Import additions preserve the exact149 predecessor commands',len(native_commands)==import_contract['predecessor_native_count']==149 and hashlib.sha256(json.dumps(native_commands,separators=(',',':')).encode()).hexdigest()==import_contract['predecessor_native_sha256'])
    for path,expected_hash in import_contract['source_sha256'].items():
        retained=ROOT.joinpath(path).read_bytes().replace(b'\r\n',b'\n')
        if path in ('tests/provider_catalog_import_native.php',
                    'tests/provider_catalog_import_cases.py') and composition.beta2_descendant(ROOT):
            # Historical receipt only: authenticate the complete current tree first.
            # Installed native and browser acceptance still execute the strengthened fixtures.
            with composition.beta2_projection(ROOT):
                check('Current import fixture matches authenticated live source '+path,
                      retained==composition.actual_ordinary(ROOT,path))
                retained=composition.beta2_projected_bytes(ROOT,path,retained)
        retained=ux08_artifact_predecessor(path,retained)
        if path in core_browser_paths:
            retained=core_browser_predecessor(ROOT,path,retained)
        check('Import fixture source retained '+path,hashlib.sha256(retained).hexdigest()==expected_hash)
    access_snapshot=contract['stackcp_access_snapshot_native_command_baseline'];access_snapshot_command='"$PHP_BINARY" tests/stackcp_access_read_snapshot_native.php'
    check('All149 native commands equal the exact current selected-runtime recipe',len(native_commands)==149 and native_commands==[command for command in contract['native_commands'] if command not in import_commands])
    access_snapshot_position=native_commands.index(access_snapshot['additions_after'])+1
    check('Access snapshot comparison occurs exactly once after prerequisite snapshot',access_snapshot['additions']==[access_snapshot_command] and native_commands[access_snapshot_position:access_snapshot_position+1]==[access_snapshot_command] and native_commands.count(access_snapshot_command)==1)
    native_commands=[command for command in native_commands if command!=access_snapshot_command]
    check('Access snapshot addition retains exact148 source-bound commands',len(native_commands)==access_snapshot['count']==148 and hashlib.sha256(json.dumps(native_commands,separators=(',',':')).encode()).hexdigest()==access_snapshot['sha256'])
    check('All148 native commands retain exact selected-runtime order and arguments', native_commands==[command for command in contract['native_commands'] if command!=access_snapshot_command and command not in import_commands])
    predecessor=contract['release_environment_predecessor']
    native_commands=['php8.3 '+command[len('"$PHP_BINARY" '):] if command.startswith('"$PHP_BINARY" ') else command for command in native_commands]
    check('Only explicit executable selection changes all148 predecessor commands',len(native_commands)==predecessor['count']==148 and native_commands==predecessor['commands'] and hashlib.sha256(json.dumps(native_commands,separators=(',',':')).encode()).hexdigest()==predecessor['sha256'])
    snapshot=contract['stackcp_snapshot_native_command_baseline'];snapshot_additions=snapshot['additions']
    snapshot_position=native_commands.index(snapshot['additions_after'])+1
    check('Snapshot native comparison is inserted exactly once after StackCP access',
          snapshot_additions==['php8.3 tests/stackcp_read_snapshot_native.php']
          and native_commands[snapshot_position:snapshot_position+1]==snapshot_additions
          and native_commands.count(snapshot_additions[0])==1)
    native_commands=[command for command in native_commands if command not in snapshot_additions]
    check('Snapshot addition retains all147 predecessor native commands exactly',
          len(native_commands)==snapshot['count']==147
          and hashlib.sha256(json.dumps(native_commands,separators=(',',':')).encode()).hexdigest()==snapshot['sha256'])
    cloud=contract['cloud_assignment_native_command_baseline'];cloud_additions=cloud['additions']
    cloud_preserved=[command for command in native_commands if command not in cloud_additions]
    check('All139 pre-cloud-assignment native commands retain exact order and arguments',
          len(cloud_preserved)==cloud['count']==139 and hashlib.sha256(json.dumps(cloud_preserved,separators=(',',':')).encode()).hexdigest()==cloud['sha256'])
    cloud_position=native_commands.index(cloud['additions_after'])+1
    check('Eight cloud assignment commands occur once immediately after cloud confirmation',
          len(cloud_additions)==len(set(cloud_additions))==8 and native_commands[cloud_position:cloud_position+8]==cloud_additions
          and all(native_commands.count(command)==1 for command in cloud_additions))
    access=contract['stackcp_access_command_baseline'];access_additions=access['additions']
    access_preserved=[command for command in cloud_preserved if command not in access_additions]
    check('All131 pre-StackCP-access commands retain exact order and arguments',
          len(access_preserved)==access['count']==131 and hashlib.sha256(json.dumps(access_preserved,separators=(',',':')).encode()).hexdigest()==access['sha256'])
    access_position=native_commands.index(access['additions_after'])+1
    check('Eight StackCP access commands occur once after prerequisite native checks',
          len(access_additions)==len(set(access_additions))==8 and native_commands[access_position:access_position+8]==access_additions
          and all(native_commands.count(command)==1 for command in access_additions))
    registration=contract['registration_draft_command_baseline'];registration_additions=registration['additions']
    registration_preserved=[command for command in access_preserved if command not in registration_additions]
    check('All126 pre-registration-draft commands retain exact order and arguments',
          len(registration_preserved)==registration['count']==126 and hashlib.sha256(json.dumps(registration_preserved,separators=(',',':')).encode()).hexdigest()==registration['sha256'])
    registration_position=native_commands.index(registration['additions_after'])+1
    check('Five registration contract draft pure and native commands occur once after renewal dispatch',
          len(registration_additions)==len(set(registration_additions))==5 and native_commands[registration_position:registration_position+5]==registration_additions
          and all(native_commands.count(command)==1 for command in registration_additions))
    stackcp=contract['stackcp_native_command_baseline'];stackcp_additions=stackcp['additions']
    stackcp_preserved=[command for command in registration_preserved if command not in stackcp_additions]
    check('All119 pre-StackCP native commands retain exact order and arguments',
          len(stackcp_preserved)==stackcp['count']==119 and hashlib.sha256(json.dumps(stackcp_preserved,separators=(',',':')).encode()).hexdigest()==stackcp['sha256'])
    stackcp_position=native_commands.index(stackcp['additions_after'])+1
    check('Seven StackCP reports cover pure handoff prerequisites views and native once',
          len(stackcp_additions)==len(set(stackcp_additions))==7 and native_commands[stackcp_position:stackcp_position+7]==stackcp_additions
          and all(native_commands.count(command)==1 for command in stackcp_additions))
    baseline=contract['native_command_baseline'];additions=baseline['additions']
    directory_baseline=contract['directory_control_command_baseline'];directory_additions=directory_baseline['additions']
    preserved=[command for command in stackcp_preserved if command not in additions and command not in directory_additions]
    check('All105 predecessor native commands retain exact order and arguments',
          len(preserved)==baseline['count']==105 and hashlib.sha256(json.dumps(preserved,separators=(',',':')).encode()).hexdigest()==baseline['sha256'])
    position=native_commands.index(baseline['additions_after'])+1
    check('Six renewal native commands occur once immediately after agreement checks',
          len(additions)==len(set(additions))==6 and native_commands[position:position+6]==additions
          and all(native_commands.count(command)==1 for command in additions))
    directory_position=native_commands.index(directory_baseline['additions_after'])+1
    check('Eight directory control commands occur once immediately after Force SSL controls',
          len(directory_additions)==len(set(directory_additions))==8 and native_commands[directory_position:directory_position+8]==directory_additions
          and all(native_commands.count(command)==1 for command in directory_additions))
    check('Public fixture preparation command remains singular in the build job', workflow.count('python3 tests/prepare_legacy.py')==1)
    fixture=workflow.split('      - name: Prepare only pristine public historical fixtures\n',1)[1].split('      - name: Reverify protected bootstrap source after build\n',1)[0]
    diagnostic=(ROOT/'.github/workflows/diagnostic-tests.yml').read_text()
    diagnostic_fixture=diagnostic.split('      - name: Prepare only pristine public historical fixtures\n',1)[1].split('      - name: Seal exact build and public inputs\n',1)[0]
    check('Application fixture preparation reuses the accepted bounded diagnostic retry',
          fixture==diagnostic_fixture
          and fixture.count('for attempt in 1 2 3; do')==1
          and fixture.count('python3 tests/prepare_legacy.py 2>&1 | tee -a qa/legacy-preparation.txt')==1
          and ': > qa/legacy-preparation.txt' in fixture
          and 'set -o pipefail' in fixture
          and 'if [ "$attempt" -eq 3 ]; then\n              exit 1\n            fi' in fixture
          and 'sleep "$((attempt * 10))"' in fixture)
    check('Only one exact source package build remains', workflow.count('python3 tools/build.py --commit')==1)
    check('Assigned ports use permitted step context and GITHUB_ENV in both DB jobs', valid_port_context(workflow))
    for job in ('native-and-browser','apache'):
        start=workflow.index('  '+job+':\n');pos=workflow.index('      CWP_TEST_HOST: 127.0.0.1\n',start)+len('      CWP_TEST_HOST: 127.0.0.1\n')
        original_bug=workflow[:pos]+'      CWP_TEST_PORT: ${{ job.services.mariadb.ports[3306] }}\n'+workflow[pos:]
        check('Original invalid job-level service context is rejected for '+job, not valid_port_context(original_bug))


def main():
    parser=argparse.ArgumentParser();parser.add_argument('--report',type=Path,required=True);args=parser.parse_args()
    import recovery_candidate_proof
    if recovery_candidate_proof.run(ROOT, recovery_candidate_proof.HELPERS, args.report):
        return
    error=None
    try:
        # Scoped constants describe this suite's two-file synthetic protocol fixture only.
        # The separate published-baseline guards execute with the unchanged production constants.
        check('Production1.24 baseline constants retain exact immutable values',
              a.PUBLISHED_BASELINE == 'CajunWebPro-1.24.0-COMPLETE-UPLOAD.zip'
              and a.PUBLISHED_BASELINE_SHA256 == 'aa7a84b4c0d1201a4eddf2fe68340b90d4860117ceff4d959d165e6feafa731e' and a.PUBLISHED_BASELINE_MEMBERS == 2591)
        check('Production1.25 baseline constants bind the actual published COMPLETE archive',
              a.PUBLISHED_BASELINE_126 == 'CajunWebPro-1.25.0-COMPLETE-UPLOAD.zip'
              and a.PUBLISHED_BASELINE_126_SHA256 == 'bebe9a62e36a7b1898baa95babd4f03b2e438a69b48ab42eedcda0f9dd443e39' and a.PUBLISHED_BASELINE_126_MEMBERS == 2895)
        with patch.object(a, 'PUBLISHED_BASELINE_SHA256', hashlib.sha256(synthetic_baseline()).hexdigest()), patch.object(a, 'PUBLISHED_BASELINE_MEMBERS', 2), patch.object(a, 'PUBLISHED_BASELINE_126_SHA256', hashlib.sha256(synthetic_baseline_126()).hexdigest()), patch.object(a, 'PUBLISHED_BASELINE_126_MEMBERS', 2):
            with tempfile.TemporaryDirectory(prefix='cwp-artifact-tests-') as temp:run(Path(temp))
    except Exception as exc:error=exc
    report={'passed':error is None,'scope':'Offline synthetic temporary files and exact transfer helpers; no application, provider, database or CI execution.', 'checks':checks}
    if error:report['error']=type(error).__name__+': '+str(error)
    a.write(args.report,report)
    print(json.dumps({'passed':report['passed'],'checks':len(checks),'error':report.get('error')}))
    if error:raise error


if __name__=='__main__':main()
