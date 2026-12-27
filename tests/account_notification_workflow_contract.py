"""Prove current-source admission retains the existing focused acceptance gates.

The source-building workflow retains an immutable historical predecessor. Its
complete acceptance and checkpoint jobs are the command/condition/report
baseline here; the current workflow may add only the exact reviewed UX-09
native commands before being projected back to those predecessor bytes. This
is source and workflow verification, not a hosted SQL or browser result.
"""
from pathlib import Path
import hashlib
import json
import os
import re
import runpy
import shlex
import shutil
import subprocess
import tempfile
import textwrap

ROOT = Path(__file__).resolve().parents[1]
WORKFLOW = '.github/workflows/account-notifications-acceptance.yml'
LEGACY = '.github/workflows/account-notifications-combined.yml'
PROTECTED = '.github/workflows/application-tests.yml'
APPLICATION_BOOTSTRAP_BASE = 'b30a99b85aff649d36358ffb9dcea128c4a873c5'
APPLICATION_BOOTSTRAP_BASE_TREE = 'f596363767c29ea4c7073e00f2b16e5d8b001add'
APPLICATION_BOOTSTRAP_SOURCE = 'f0243a17b37da9aaa8a580a4cc098e4ebcc80948'
APPLICATION_BOOTSTRAP_SOURCE_TREE = '658fa13193ae78ad4f796d1e068466169b0f9620'
APPLICATION_BOOTSTRAP_MODIFIED = (
    '.github/workflows/application-tests.yml',
    'tests/acceptance_artifacts_test.py',
    'tests/delivery_evidence_cases.py',
    'tools/acceptance-contract.json',
    'tools/acceptance_artifacts.py',
)
APPLICATION_BOOTSTRAP_WORKFLOW_SHA256 = 'b3b734fd7725a9942f4956bf4d45ab8e5e86c60c3d0b9c768d592a08149b2082'
APPLICATION_PPA_WORKFLOW_SHA256 = '15d323a74913188287c28abae8bad5f54b18585cc1780bb73f061f1a46d683f4'
APPLICATION_EMAIL_WORKFLOW_SHA256 = '877cea223d26dc8cea83715f74a9c1405e6edaf4e125c07daecea3e164106115'
EMAIL_ANCHOR = '          "$PHP_BINARY" tests/mail_templates_native.php\n'
EMAIL_NATIVE = '          "$PHP_BINARY" tests/admin_email_configuration_native.php\n'
UPLOAD_ARTIFACT_PIN = 'actions/upload-artifact@ea165f8d65b6e75b540449e92b4886f43607fa02'
DOWNLOAD_ARTIFACT_PIN = 'actions/download-artifact@d3f86a106a0bac45b974a628896c90dbdf5c8093'
APT_PREPARATION_SCRIPT = '.github/scripts/prepare_ubuntu_apt.py'
APT_PREPARATION_SHA256 = 'c54253370dbb155d77879e453358db40e7f3b7a15b954bb816d4e4af6d92a797'
LEGACY_SHA256 = '978f1d4d2f6e9ef26436d0b21b5c3136440544fe179c1a890370a144d621cde8'
PROTECTED_SHA256 = 'c3a2cf408833a8dcf5ec661a8e5e89b8201bb49019885cb97ddfeb56dc0da185'
WORKFLOW_SHA256 = '13044f327b3b5f3673ebe227b95db6befb5d151fdb5671012a8947db59d83cb2'
SOURCE_TIMEOUT_SUCCESSOR = ('    # Attempt-1 run 44502124267 passed workflow, fixture, provider, navigation and\n'
                            '    # policy proofs, then reached the exact 180m ceiling before helper verification.\n'
                            '    # Keep every source-proof command and allow one bounded complete admission pass.\n'
                            '    timeout-minutes: 360\n')
PROTECTED_BUILD_TIMEOUT_PREDECESSOR = ('  build:\n'
                                       '    runs-on: ubuntu-24.04\n'
                                       '    timeout-minutes: 45\n')
PROTECTED_BUILD_TIMEOUT_SUCCESSOR = ('  build:\n'
                                     '    runs-on: ubuntu-24.04\n'
                                     '    # Exact-source composition completed in 51m on image 20261111.127.1 but\n'
                                     '    # exceeded 83m on 20261111.370.1 after the package and all build guards\n'
                                     '    # had passed. Run 44385954180 then reached the exact 180m job ceiling after\n'
                                     '    # 2,937 helper checks, the package build and all 94 build guards passed.\n'
                                     '    # Run 44639431573 completed provenance, source, inventory, package, guards\n'
                                     '    # and public fixture preparation at 239m42s, then the exact 240m ceiling\n'
                                     '    # cancelled the evidence seal. Runs 44792670039 and 44803351271 then passed\n'
                                     '    # setup, provenance, package and all 94 build guards before the unchanged\n'
                                     '    # composition suite reached the exact 300m job ceiling on slower allocations.\n'
                                     '    # Keep every assertion and use the hosted-runner maximum as the finite bound.\n'
                                     '    timeout-minutes: 360\n')
PROTECTED_COMPOSITION_SPLIT_OLD_COMMENT = (
    '    # setup, provenance, package and all 94 build guards before the unchanged\n'
    '    # composition suite reached the exact 300m job ceiling on slower allocations.\n'
    '    # Keep every assertion and use the hosted-runner maximum as the finite bound.\n')
PROTECTED_COMPOSITION_SPLIT_NEW_COMMENT = (
    '    # setup, provenance, package and all 94 build guards before the unchanged\n'
    '    # composition suite reached the exact 300m job ceiling on slower allocations.\n'
    "    # Run 44847291464 then reached GitHub-hosted's 360m maximum in the same\n"
    '    # unchanged proof. The full proof now runs as a separate required job.\n')
PROTECTED_ADDITIONS = (
    '          "$PHP_BINARY" tests/client_identity_policy.php > qa/client-identity-policy-results.json\n',
    '          "$PHP_BINARY" tests/client_identity_native.php\n',
)
PROTECTED_ADDITIONS_AFTER = '          "$PHP_BINARY" tests/client_authority_native.php\n'
PROTECTED_PROJECT_NOTE_ADDITIONS = (
    '          "$PHP_BINARY" tests/project-notes/records.php --deployment > qa/project-private-note-records.json\n',
    '          "$PHP_BINARY" tests/project_private_notes_policy.php > qa/project-private-notes-policy.json\n',
    '          "$PHP_BINARY" tests/project_private_notes_view.php > qa/project-private-notes-view.json\n',
    '          "$PHP_BINARY" tests/project_private_notes_native.php\n',
)
PROTECTED_PROJECT_NOTE_BLOCKS = (
    ('          "$PHP_BINARY" tests/estimator_adapter.php\n', PROTECTED_PROJECT_NOTE_ADDITIONS[:3]),
    ('          "$PHP_BINARY" tests/activity_native.php\n', PROTECTED_PROJECT_NOTE_ADDITIONS[3:]),
)
PROTECTED_PAYMENT_ADDITIONS = (
    '          CWP_TEST_HOSTING_CHECKOUT=1 "$PHP_BINARY" -d display_errors=0 -d zend.exception_ignore_args=1 -d allow_url_fopen=0 -d disable_functions=curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,mail,exec,shell_exec,system,passthru,popen,proc_open tests/hosting_checkout_native.php > qa/hosting-checkout-native.stdout.log 2> qa/hosting-checkout-native.stderr.log\n',
    '          test ! -s qa/hosting-checkout-native.stderr.log\n',
    '          CWP_TEST_HOSTING_PAYMENT=1 "$PHP_BINARY" -d display_errors=0 -d zend.exception_ignore_args=1 -d allow_url_fopen=0 -d disable_functions=curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,mail,exec,shell_exec,system,passthru,popen,proc_open tests/hosting_payment_native.php > qa/hosting-payment-native.stdout.log 2> qa/hosting-payment-native.stderr.log\n',
    '          test ! -s qa/hosting-payment-native.stderr.log\n',
)
PROTECTED_PAYMENT_ADDITIONS_AFTER = '          "$PHP_BINARY" tests/software_commerce_native.php\n'
PROTECTED_PAYMENT_ENV_ADDITION = '      CWP_TEST_HOSTING_PAYMENT_FOREIGN_DATABASE: cwp_hpay_foreign\n'
PROTECTED_PAYMENT_ENV_AFTER = '      CWP_TEST_PASSWORD: local-ci-only\n'
PROTECTED_PAYMENT_SETUP_ADDITION = ('          docker exec -e MYSQL_PWD=isolated-ci-root-only ${{ job.services.mariadb.id }} mysql -uroot -e '
                                    '"CREATE DATABASE cwp_hpay_foreign; GRANT SELECT,CREATE,DROP,REFERENCES ON cwp_hpay_foreign.* TO \'cwp_test\'@\'%\';"\n')
PROTECTED_PAYMENT_SETUP_AFTER = ('          if [ "$CWP_DATABASE" = "mysql-8.4" ]; then\n'
                                 "            docker exec -e MYSQL_PWD=isolated-ci-root-only ${{ job.services.mariadb.id }} mysql -uroot -e 'SET GLOBAL log_bin_trust_function_creators=1'\n"
                                 "            docker exec -e MYSQL_PWD=isolated-checkout-root-only ${{ job.services.checkout_mariadb.id }} mysql -uroot -e 'SET GLOBAL log_bin_trust_function_creators=1'\n"
                                 '          fi\n')
PROTECTED_BROWSER_PREDECESSOR = '        run: .ci-venv/bin/python tests/browser_acceptance.py\n'
PROTECTED_BROWSER_SUCCESSOR = ('        run: |\n'
                               '          .ci-venv/bin/python tests/browser_acceptance.py\n'
                               '          .ci-venv/bin/python tests/hosting_checkout_http_browser.py --full-suite\n')
PROTECTED_APT_MIRRORS = '          sudo python3 -I .github/scripts/prepare_ubuntu_apt.py prepare-ubuntu\n'
PROTECTED_APT_MIRRORS_COUNT = 4
PROTECTED_APT_TRIGGER_ADDITION = ", '.github/scripts/**'"
PROTECTED_APT_TRIGGER_ADDITION_COUNT = 2
PROTECTED_APT_WRAPPER = '''          cwp_apt_get() {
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
PROTECTED_APT_WRAPPER_COUNT = 4
PROTECTED_PPA_IMPORT_PREDECESSOR = '          import re, subprocess, tempfile\n'
PROTECTED_PPA_IMPORT_SUCCESSOR = '          import os, re, stat, subprocess, tempfile\n'
PROTECTED_PPA_ISOLATION = r'''          isolated = Path('/etc/apt/cwp-sources.list.d')
          target = isolated / source.name
          metadata = isolated.lstat()
          if (not stat.S_ISDIR(metadata.st_mode) or metadata.st_uid != 0 or metadata.st_gid != 0
                  or stat.S_IMODE(metadata.st_mode) != 0o755 or os.path.lexists(target)):
              raise SystemExit('Expected empty protected APT isolation directory')
          isolated_fd = os.open(isolated, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
          if (os.fstat(isolated_fd).st_dev, os.fstat(isolated_fd).st_ino) != (metadata.st_dev, metadata.st_ino):
              raise SystemExit('APT isolation directory changed while opening')
          descriptor = os.open(target.name, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW,
                               0o644, dir_fd=isolated_fd)
          with os.fdopen(descriptor, 'wb') as stream:
              os.fchown(stream.fileno(), 0, 0)
              os.fchmod(stream.fileno(), 0o644)
              stream.write(changed)
              stream.flush()
              os.fsync(stream.fileno())
          os.fsync(isolated_fd)
          target_descriptor = os.open(target.name, os.O_RDONLY | os.O_NOFOLLOW, dir_fd=isolated_fd)
          with os.fdopen(target_descriptor, 'rb') as target_stream:
              target_metadata = os.fstat(target_stream.fileno())
              target_data = target_stream.read(65537)
          os.close(isolated_fd)
          if (not stat.S_ISREG(target_metadata.st_mode) or target_metadata.st_nlink != 1
                  or (target_metadata.st_uid, target_metadata.st_gid, stat.S_IMODE(target_metadata.st_mode)) != (0, 0, 0o644)
                  or target_data != changed):
              raise SystemExit('Isolated Noble PHP PPA source was not retained')
'''
PROTECTED_APT_ISOLATION_ACTIVATION = r'''          sudo test ! -e /etc/apt/apt.conf.d/zz-cwp-source-isolation
          sudo mv --no-clobber /etc/apt/cwp-source-isolation.conf.pending /etc/apt/apt.conf.d/zz-cwp-source-isolation
          sudo test ! -e /etc/apt/cwp-source-isolation.conf.pending
          test "$(sudo stat -c '%u:%g:%a:%h:%F' /etc/apt/apt.conf.d/zz-cwp-source-isolation)" = '0:0:644:1:regular file'
          printf 'Dir::Etc::sourcelist "/dev/null";\nDir::Etc::sourceparts "/etc/apt/cwp-sources.list.d";\nDir::State::lists "/var/lib/apt/cwp-lists";\n' | sudo cmp -s - /etc/apt/apt.conf.d/zz-cwp-source-isolation
          python3 -I .github/scripts/prepare_ubuntu_apt.py verify-effective
'''
PROTECTED_APT_ISOLATION_COUNT = 4
PROTECTED_PPA_PREDECESSOR = r'''            sudo python3 - <<'CWP_PHP_MIRROR'
          from pathlib import Path
          import re, subprocess, tempfile
          source = Path('/etc/apt/sources.list.d/ondrej-ubuntu-php-noble.sources')
          primary = 'https://ppa.launchpadcontent.net/ondrej/php/ubuntu/'
          mirror = 'https://ppa.setup-php.com/ondrej/php/ubuntu/'
          fingerprint = 'B8DC7E53946656EFBCE4C1DD71DAEAAB4AD4CAB6'
          if source.is_symlink() or not source.is_file() or source.stat().st_size > 65536:
              raise SystemExit('Expected regular Noble PHP PPA source is unavailable')
          original = source.read_bytes()
          text = original.decode('utf-8')
          for field, expected in [('Types', 'deb'), ('URIs', primary), ('Suites', 'noble'), ('Components', 'main')]:
              if re.findall(r'^' + field + r': (.*)$', text, re.M) != [expected]:
                  raise SystemExit('Unexpected Noble PHP PPA source field: ' + field)
          if re.search(r'^(?:Trusted|Allow-Insecure|Allow-Weak|Allow-Downgrade-To-Insecure):', text, re.M | re.I):
              raise SystemExit('Unsafe repository trust override refused')
          keys = re.findall(r'^Signed-By:([^\n]*(?:\n[ \t][^\n]*)*)', text, re.M)
          if len(keys) != 1:
              raise SystemExit('Exactly one publisher Signed-By field is required')
          signed_by = '\n'.join('' if line.strip() == '.' else line.strip() for line in keys[0].splitlines()).strip()
          if signed_by.startswith('-----BEGIN PGP PUBLIC KEY BLOCK-----'):
              key = signed_by.encode('ascii')
          else:
              key_path = Path(signed_by)
              if key_path.parent not in (Path('/usr/share/keyrings'), Path('/etc/apt/keyrings')) or key_path.is_symlink() or not key_path.is_file() or key_path.stat().st_size > 65536:
                  raise SystemExit('Unexpected publisher key file')
              key = key_path.read_bytes()
          with tempfile.TemporaryDirectory(prefix='cwp-public-key-inspection-') as key_home:
              shown = subprocess.run(['gpg', '--batch', '--no-options', '--homedir', key_home, '--no-autostart', '--with-colons', '--show-keys'], input=key, capture_output=True, check=True).stdout.decode('utf-8')
          if len(re.findall(r'^pub:', shown, re.M)) != 1 or re.findall(r'^fpr:::::::::([A-F0-9]{40}):', shown, re.M)[:1] != [fingerprint]:
              raise SystemExit('Unexpected PHP PPA signing identity')
          changed = re.sub(r'^URIs: ' + re.escape(primary) + r'$', 'URIs: ' + mirror, text, count=1, flags=re.M).encode('utf-8')
          if changed.replace(mirror.encode(), primary.encode(), 1) != original or changed == original:
              raise SystemExit('Only the exact repository URI may change')
          source.write_bytes(changed)
          print('Noble PHP PPA mirror selected; original publisher Signed-By retained: ' + fingerprint)
          CWP_PHP_MIRROR
'''
PROTECTED_PPA_SUCCESSOR = '            sudo python3 -I .github/scripts/prepare_ubuntu_apt.py prepare-php-ppa\n'
PROTECTED_PPA_SETUP_PREDECESSOR = (
    '            cwp_apt_get -o Acquire::Retries=1 install -y software-properties-common\n'
    '            sudo add-apt-repository --yes --no-update ppa:ondrej/php\n'
    '            # setup-php f3e473d116dcccaddc5834248c87452386958240 documents this\n'
    "            # fixed mirror. Preserve Launchpad's original scoped publisher key.\n"
    + PROTECTED_PPA_SUCCESSOR
)
PROTECTED_PPA_SETUP_SUCCESSOR = (
    '            cwp_apt_get -o Acquire::Retries=1 install -y gnupg\n'
    '            # setup-php f3e473d116dcccaddc5834248c87452386958240 publishes the\n'
    '            # reviewed mirror/key pair. Install the pinned key and source locally;\n'
    "            # do not depend on Launchpad's API to synthesize the source stanza.\n"
    + PROTECTED_PPA_SUCCESSOR
)
PROTECTED_APT_RELEASES = '          python3 -I .github/scripts/prepare_ubuntu_apt.py verify-releases\n'
PROTECTED_APT_CALL_SUCCESSOR = 'cwp_apt_get -o Acquire::Retries=1'
PROTECTED_APT_CALL_PREDECESSOR = 'sudo apt-get -o Acquire::Retries=5'
PROTECTED_APT_CALL_COUNT = 16
PROTECTED_APT_LIST_CLEANUP = ' -o APT::Get::List-Cleanup=true'
PROTECTED_APT_LIST_CLEANUP_COUNT = 4
IMMUTABLE = '${{ github.event.pull_request.head.sha || github.sha }}'
PARENTS = ('84e1f4c61f5ef2b63cd4f565b0f5daf3683346fd',
           'ebcbbb56336249fee2073c8f02e9d6998740b64e')
DEPENDENCIES = {'site/**', 'foundation/**', 'tests/**', 'tools/**', 'docs/*.json', '.github/scripts/**',
                'VERSION', 'START-HERE.txt', WORKFLOW, LEGACY, PROTECTED}
NOTIFICATION_HEALTH_VIEW_PROOF = (
    '          php tests/notification_health_view_contract.php > '
    'qa/account-notification-source/notification-health-view.log\n',
    '          php -n tests/notification_health_view_contract.php > '
    'qa/account-notification-source/notification-health-view-minimal.log\n',
)
NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK = ''.join(NOTIFICATION_HEALTH_VIEW_PROOF)
SOURCE_PROOF_STEP_SHA256 = '5cf3ab26c7e61ded04a0d0ee56094518fc271329f4e365633b8ad1c20618e419'


def digest(value):
    return hashlib.sha256(value.encode()).hexdigest()


def require(passed, message):
    if not passed:
        raise AssertionError(message)


def signed_release_identity_cases():
    """Exercise the actual pure signed-release allowlist on every supported label."""
    scope = runpy.run_path(str(ROOT / APT_PREPARATION_SCRIPT))
    allowed = scope['release_identity_allowed']
    fields = ('origin', 'label', 'suite', 'codename', 'components')
    ubuntu = [dict(zip(fields, ('Ubuntu', 'Ubuntu', suite, 'noble',
                                'main restricted universe multiverse')))
              for suite in ('noble', 'noble-updates', 'noble-backports', 'noble-security')]
    def ppa(label):
        return dict(zip(fields, ('LP-PPA-ondrej-php', label, 'noble', 'noble', 'main')))
    checks = []
    def check(name, value):
        require(value, name)
        checks.append({'name': name, 'passed': True})
    check('Signed release allowlist accepts the retained PHP PPA label',
          allowed(ubuntu + [ppa('PPA for PHP')], '8.2'))
    check('Signed release allowlist accepts the exact deprecated PHP PPA label',
          allowed(ubuntu + [ppa('PPA for PHP (deprecated)')], '8.4'))
    reordered = {name: ppa('PPA for PHP (deprecated)')[name] for name in reversed(fields)}
    check('Signed release allowlist does not depend on release field order',
          allowed(ubuntu + [reordered], '8.2'))
    check('Signed release allowlist retains distro PHP without a PPA',
          allowed(ubuntu, '8.3'))
    check('Signed release allowlist refuses an unknown PPA label',
          not allowed(ubuntu + [ppa('PPA for PHP replacement')], '8.2'))
    check('Signed release allowlist refuses simultaneous old and new PPA identities',
          not allowed(ubuntu + [ppa('PPA for PHP'), ppa('PPA for PHP (deprecated)')], '8.4'))
    changed = ppa('PPA for PHP (deprecated)'); changed['origin'] = 'Unknown publisher'
    check('Signed release allowlist refuses a changed publisher origin',
          not allowed(ubuntu + [changed], '8.2'))
    check('Signed release allowlist refuses a missing Ubuntu suite',
          not allowed(ubuntu[:-1] + [ppa('PPA for PHP (deprecated)')], '8.4'))
    check('Signed release allowlist refuses an unsupported PHP lane',
          not allowed(ubuntu + [ppa('PPA for PHP (deprecated)')], '8.5'))
    changed = ppa('PPA for PHP (deprecated)'); changed['unexpected'] = 'field'
    check('Signed release allowlist refuses additional identity fields',
          not allowed(ubuntu + [changed], '8.2'))
    return checks


def cloud_init_terminal_state_cases():
    """Exercise the structured cloud-init admission without privileged fixtures."""
    scope = runpy.run_path(str(ROOT / APT_PREPARATION_SCRIPT))
    allowed = scope['cloud_init_state_allowed']
    strict = scope['strict_cloud_init_status']
    azure_warning = scope['AZURE_IMDS_TRANSIENT_WARNING']
    extended_warnings = scope['AZURE_IMDS_EXTENDED_TRANSIENT_WARNINGS']
    extended_sequence = scope['AZURE_IMDS_EXTENDED_TRANSIENT_SEQUENCE']
    done = {'status': 'done', 'extended_status': 'done', 'stage': None,
            'errors': [], 'recoverable_errors': {}}
    disabled = {'status': 'disabled', 'extended_status': 'disabled', 'stage': None,
                'errors': [], 'recoverable_errors': {}}
    disabled_without_stage = {name: value for name, value in disabled.items()
                              if name != 'stage'}
    degraded = {'status': 'done', 'extended_status': 'degraded done', 'stage': None,
                'errors': [], 'recoverable_errors': {'WARNING': [azure_warning]},
                'boot_status_code': 'enabled-by-generator', 'datasource': 'azure',
                'detail': 'DataSourceAzure [seed=/dev/sr0]'}
    extended_degraded = {
        **degraded,
        'recoverable_errors': {'WARNING': extended_sequence},
        'detail': 'DataSourceAzure [seed=/var/lib/waagent]',
    }
    first_attempt_degraded = {
        **extended_degraded,
        'recoverable_errors': {'WARNING': [extended_warnings[0]] * 4},
    }
    cases = (
        ('Structured cloud-init guard accepts exactly four reviewed first-attempt warnings',
         allowed(2, first_attempt_degraded) == {'WARNING': 4}),
        ('Structured cloud-init guard rejects three first-attempt warnings',
         allowed(2, {**first_attempt_degraded,
                     'recoverable_errors': {'WARNING': [extended_warnings[0]] * 3}}) is None),
        ('Structured cloud-init guard rejects five first-attempt warnings',
         allowed(2, {**first_attempt_degraded,
                     'recoverable_errors': {'WARNING': [extended_warnings[0]] * 5}}) is None),
        ('Structured cloud-init guard rejects mixed four-warning sequences',
         allowed(2, {**first_attempt_degraded,
                     'recoverable_errors': {'WARNING': [extended_warnings[0]] * 3
                                            + [extended_warnings[1]]}}) is None),
        ('Structured cloud-init guard rejects four warnings with a hard error',
         allowed(2, {**first_attempt_degraded, 'errors': ['fixture failure']}) is None),
        ('Structured cloud-init guard accepts ordinary terminal completion',
         allowed(0, done) == {}),
        ('Structured cloud-init guard accepts disabled terminal completion',
         allowed(0, disabled) == {}),
        ('Structured cloud-init guard accepts disabled completion before a stage file exists',
         allowed(0, disabled_without_stage) == {}),
        ('Structured cloud-init guard still requires the terminal stage field for completed runs',
         allowed(0, {name: value for name, value in done.items() if name != 'stage'}) is None),
        ('Structured cloud-init guard rejects an active stage on disabled status',
         allowed(0, {**disabled_without_stage, 'stage': 'init'}) is None),
        ('Structured cloud-init guard accepts warning-only terminal degradation',
         allowed(2, degraded) == {'WARNING': 1}),
        ('Structured cloud-init guard accepts the exact repeated Azure 410 terminal profile',
         allowed(2, extended_degraded) == {'WARNING': 8}),
        ('Structured cloud-init guard rejects a missing Azure 410 stage warning',
         allowed(2, {**extended_degraded,
                     'recoverable_errors': {'WARNING': extended_sequence[:-1]}}) is None),
        ('Structured cloud-init guard rejects an extra Azure 410 stage warning',
         allowed(2, {**extended_degraded,
                     'recoverable_errors': {'WARNING': extended_sequence + [extended_warnings[0]]}})
         is None),
        ('Structured cloud-init guard rejects reordered Azure 410 stage warnings',
         allowed(2, {**extended_degraded,
                     'recoverable_errors': {'WARNING': list(reversed(extended_sequence))}})
         is None),
        ('Structured cloud-init guard rejects a changed Azure 410 response',
         allowed(2, {**extended_degraded,
                     'recoverable_errors': {'WARNING': [
                         extended_warnings[0].replace('410 Client Error: Gone',
                                                      '404 Client Error: Not Found'),
                         *extended_sequence[1:],
                     ]}}) is None),
        ('Structured cloud-init guard rejects a changed Azure 410 endpoint',
         allowed(2, {**extended_degraded,
                     'recoverable_errors': {'WARNING': [
                         extended_warnings[0].replace('2021-08-01', '2019-06-01'),
                         *extended_sequence[1:],
                     ]}}) is None),
        ('Structured cloud-init guard rejects a changed cached Azure seed',
         allowed(2, {**extended_degraded,
                     'detail': 'DataSourceAzure [seed=/var/lib/waagent2]'}) is None),
        ('Structured cloud-init guard requires the terminal stage field for degradation',
         allowed(2, {name: value for name, value in degraded.items() if name != 'stage'})
         is None),
        ('Structured cloud-init guard rejects unrelated warning degradation',
         allowed(2, {**degraded,
                     'recoverable_errors': {'WARNING': ['Failed partitioning operation']}})
         is None),
        ('Structured cloud-init guard rejects fallback-datasource degradation',
         allowed(2, {**degraded,
                     'recoverable_errors': {'WARNING': ['Used fallback datasource']}})
         is None),
        ('Structured cloud-init guard rejects invalid-config degradation',
         allowed(2, {**degraded,
                     'recoverable_errors': {'WARNING': ['Invalid cloud-config provided']}})
         is None),
        ('Structured cloud-init guard rejects missing-module degradation',
         allowed(2, {**degraded,
                     'recoverable_errors': {'WARNING': [
                         'Could not find module named cc_security_update']}})
         is None),
        ('Structured cloud-init guard rejects a changed Azure datasource identity',
         allowed(2, {**degraded, 'datasource': 'unknown'}) is None),
        ('Structured cloud-init guard rejects critical recoverable severity',
         allowed(2, {**degraded, 'recoverable_errors': {'CRITICAL': ['fixture']}}) is None),
        ('Structured cloud-init guard rejects unrecoverable errors',
         allowed(1, {**done, 'extended_status': 'error - done',
                     'errors': ['fixture failure']}) is None),
        ('Structured cloud-init guard rejects nonterminal states',
         allowed(0, {**done, 'status': 'running', 'extended_status': 'running',
                     'stage': 'init'}) is None),
        ('Structured cloud-init guard rejects malformed state',
         allowed(0, {'status': 'done'}) is None),
        ('Structured cloud-init guard rejects oversized recoverable diagnostics',
         allowed(2, {**degraded,
                     'recoverable_errors': {'WARNING': ['x' * 2049]}}) is None),
    )
    checks = []
    for name, passed in cases:
        require(passed, name)
        checks.append({'name': name, 'passed': True})
    strict_cases = (
        ('Strict cloud-init parser rejects duplicate top-level names',
         '{"status":"done","status":"running"}'),
        ('Strict cloud-init parser rejects duplicate nested names',
         '{"recoverable_errors":{"WARNING":[],"WARNING":["shadow"]}}'),
        ('Strict cloud-init parser rejects non-finite constants',
         '{"last_update":NaN}'),
    )
    for name, value in strict_cases:
        refused = False
        try:
            strict(value)
        except (json.JSONDecodeError, TypeError, ValueError):
            refused = True
        require(refused, name)
        checks.append({'name': name, 'passed': True})
    summarize = scope['cloud_init_diagnostic_summary']
    stage_free = {name: value for name, value in degraded.items() if name != 'stage'}
    summary = summarize(stage_free)
    require(summary['object'] is True
            and summary['stage_present'] is False
            and summary['stage_is_null'] is True
            and summary['recoverable_severity_count'] == 1
            and summary['errors']['count'] == 0
            and summary['recoverable_severities'][0]['is_warning'] is True
            and summary['recoverable_severities'][0]['messages']['count'] == 1
            and summary['recoverable_severities'][0]['messages']['items'][0]
            ['reviewed_azure_imds_warning'] is True
            and summary['boot_status_code_matches'] is True
            and summary['datasource_matches'] is True
            and summary['detail_matches'] is True
            and azure_warning not in json.dumps(summary, sort_keys=True),
            'Structured cloud-init diagnostics did not retain a bounded secret-free summary')
    checks.append({'name': 'Structured cloud-init diagnostics retain hashes and exact-match counts without raw warnings',
                   'passed': True})
    extended_summary = summarize(extended_degraded)
    require(extended_summary['recoverable_severities'][0]['messages']['count'] == 8
            and all(row['reviewed_azure_imds_warning'] is True
                    for row in extended_summary['recoverable_severities'][0]
                    ['messages']['items'])
            and extended_summary['detail_matches'] is True
            and all(warning not in json.dumps(extended_summary, sort_keys=True)
                    for warning in extended_warnings),
            'Structured cloud-init diagnostics did not bind the repeated Azure 410 profile')
    checks.append({'name': 'Structured cloud-init diagnostics bind the exact repeated Azure 410 profile without raw warnings',
                   'passed': True})
    unknown = {**stage_free, 'recoverable_errors': {'WARNING': ['unknown warning']}}
    unknown_summary = summarize(unknown)
    require(unknown_summary['recoverable_severities'][0]['messages']['items'][0]
            ['reviewed_azure_imds_warning'] is False
            and unknown_summary['recoverable_severities'][0]['messages']['items'][0]
            ['sha256'] != summary['recoverable_severities'][0]['messages']['items'][0]
            ['sha256'],
            'Structured cloud-init diagnostics did not distinguish an unknown warning')
    checks.append({'name': 'Structured cloud-init diagnostics distinguish unknown warning hashes',
                   'passed': True})
    secret = 'secret-marker-never-retained'
    oversized = {
        **stage_free,
        **{secret + str(index): {'nested': [secret] * 100} for index in range(100)},
        'errors': [secret + str(index) for index in range(200)],
        'recoverable_errors': {
            'UNKNOWN-' + secret + str(index): [secret + str(item) for item in range(100)]
            for index in range(100)
        },
    }
    bounded = summarize(oversized)
    encoded = json.dumps(bounded, sort_keys=True, separators=(',', ':'))
    require(len(encoded.encode('ascii')) <= 16384
            and secret not in encoded
            and bounded['unknown_field_count'] == 100
            and bounded['recoverable_severity_count'] == 100
            and bounded['recoverable_severities_omitted'] == 84,
            'Structured cloud-init diagnostics were not bounded or secret-free')
    checks.append({'name': 'Structured cloud-init diagnostics cap unknown fields, severities and messages',
                   'passed': True})
    return checks


def executable_ubuntu_source_guard_fixtures():
    """Execute the actual embedded guard in root-owned disposable POSIX fixtures."""
    azure_warning = runpy.run_path(
        str(ROOT / APT_PREPARATION_SCRIPT))['AZURE_IMDS_TRANSIENT_WARNING']
    if os.name != 'posix' or shutil.which('sudo') is None:
        return []
    sudo = subprocess.run(['sudo', '-n', 'true'], capture_output=True)
    if sudo.returncode != 0:
        return []
    script_source = (ROOT / APT_PREPARATION_SCRIPT).read_text(encoding='utf-8')
    require(hashlib.sha256(script_source.encode()).hexdigest() == APT_PREPARATION_SHA256,
            'Executable APT preparation script identity changed')
    body = script_source.split('\nCOMMANDS = {', 1)[0]
    expected_mirror = (
        'http://azure.archive.ubuntu.com/ubuntu/\tpriority:1\n'
        'https://archive.ubuntu.com/ubuntu/\tpriority:2\n'
        'https://security.ubuntu.com/ubuntu/\tpriority:3\n'
    )
    selected_mirror = (
        'https://archive.ubuntu.com/ubuntu/\tpriority:1\n'
        'https://security.ubuntu.com/ubuntu/\tpriority:2\n'
        'http://azure.archive.ubuntu.com/ubuntu/\tpriority:3\n'
    )
    canonical_source = (
        'Types: deb\nURIs: mirror+file:/etc/apt/apt-mirrors.txt\n'
        'Suites: noble noble-updates noble-backports\n'
        'Components: main universe restricted multiverse\n'
        'Signed-By: /etc/apt/cwp-keyrings/ubuntu-archive-keyring.gpg\n\n'
        'Types: deb\nURIs: mirror+file:/etc/apt/apt-mirrors.txt\n'
        'Suites: noble-security\nComponents: main universe restricted multiverse\n'
        'Signed-By: /etc/apt/cwp-keyrings/ubuntu-archive-keyring.gpg\n'
    )

    def source(archive, security=None):
        security_uri = (('mirror+file:/etc/apt/apt-mirrors.txt' if archive.startswith('mirror+')
                         else 'http://security.ubuntu.com/ubuntu/')
                        if security is None else security)
        return (
            'Types: deb\nURIs: ' + archive + '\n'
            'Suites: noble noble-updates noble-backports\n'
            'Components: main universe restricted multiverse\n'
            'Signed-By: /usr/share/keyrings/ubuntu-archive-keyring.gpg\n\n'
            'Types: deb\nURIs: ' + security_uri + '\n'
            'Suites: noble-security\nComponents: main universe restricted multiverse\n'
            'Signed-By: /usr/share/keyrings/ubuntu-archive-keyring.gpg\n'
        )

    checks = []
    fixture_key = b'fixture Ubuntu archive keyring'
    fixture_key_hash = hashlib.sha256(fixture_key).hexdigest()

    def run_case(name, ubuntu_source, mirror_text, expected_profile=None, extra_source=None,
                 hardlink=False, apt_extra='', keyring_directory_mode=0o777,
                 keyring_mode=0o777, cloud_init_returncode=0, cloud_init_state=None,
                 expected_diagnostic=None):
        with tempfile.TemporaryDirectory(prefix='cwp-ubuntu-apt-guard-') as folder:
            root = Path(folder)
            apt = root / 'etc' / 'apt'
            sources = apt / 'sources.list.d'
            apt_conf = apt / 'apt.conf.d'
            apt_state = root / 'var' / 'lib' / 'apt'
            keyrings = root / 'usr' / 'share' / 'keyrings'
            isolated_keyrings = apt / 'cwp-keyrings'
            qa = root / 'qa'
            sources.mkdir(parents=True)
            apt_conf.mkdir()
            apt_state.mkdir(parents=True)
            keyrings.mkdir(parents=True)
            qa.mkdir()
            mirror = apt / 'apt-mirrors.txt'
            ubuntu = sources / 'ubuntu.sources'
            keyring = keyrings / 'ubuntu-archive-keyring.gpg'
            release = root / 'os-release'
            mirror.write_text(mirror_text, encoding='ascii')
            ubuntu.write_text(ubuntu_source, encoding='ascii')
            keyring.write_bytes(fixture_key)
            release.write_text('ID=ubuntu\nVERSION_ID="24.04"\nVERSION_CODENAME=noble\n', encoding='ascii')
            if extra_source is not None:
                (sources / 'shadow.sources').write_text(extra_source, encoding='ascii')
            if hardlink:
                os.link(ubuntu, sources / 'ubuntu-hardlink.sources')
            script = body
            replacements = {
                "Path('/usr/lib/os-release')": 'Path(' + repr(str(release)) + ')',
                "Path('/etc/apt/apt-mirrors.txt')": 'Path(' + repr(str(mirror)) + ')',
                "Path('/etc/apt/sources.list.d/ubuntu.sources')": 'Path(' + repr(str(ubuntu)) + ')',
                "Path('/usr/share/keyrings/ubuntu-archive-keyring.gpg')": 'Path(' + repr(str(keyring)) + ')',
                "Path('/etc/apt/sources.list')": 'Path(' + repr(str(apt / 'sources.list')) + ')',
                "Path('/etc/apt/sources.list.d')": 'Path(' + repr(str(sources)) + ')',
                "Path('/etc/apt/cwp-sources.list.d')": 'Path(' + repr(str(apt / 'cwp-sources.list.d')) + ')',
                "Path('/etc/apt/cwp-keyrings')": 'Path(' + repr(str(isolated_keyrings)) + ')',
                "Path('/var/lib/apt/cwp-lists')": 'Path(' + repr(str(apt_state / 'cwp-lists')) + ')',
                "Path('/etc/apt/cwp-source-isolation.conf.pending')": 'Path(' + repr(str(apt / 'cwp-source-isolation.conf.pending')) + ')',
                "Path('/etc/apt/apt.conf.d/zz-cwp-source-isolation')": 'Path(' + repr(str(apt_conf / 'zz-cwp-source-isolation')) + ')',
                '80a36b0a6de2f69f49d2df75ef473ccde121e9e190b9ea01d20a4f63778d5c31': fixture_key_hash,
                "keyring, 4096, 'Ubuntu Noble archive keyring', 3607,":
                    "keyring, 4096, 'Ubuntu Noble archive keyring', " + str(len(fixture_key)) + ',',
            }
            for before, after in replacements.items():
                require(before in script, 'Executable guard fixture replacement disappeared: ' + before)
                script = script.replace(before, after)
            if cloud_init_state is None:
                cloud_init_state = {
                    'status': 'done',
                    'extended_status': 'done',
                    'stage': None,
                    'errors': [],
                    'recoverable_errors': {},
                }
            fake = textwrap.dedent('''
                class _FixtureResult:
                    returncode = CLOUD_INIT_RETURNCODE
                    stdout = CLOUD_INIT_STDOUT
                    stderr = ''
                class _FixtureSubprocess:
                    @staticmethod
                    def run(args, **kwargs):
                        if args[:2] != ['cloud-init', 'status']:
                            raise AssertionError('unexpected fixture command: ' + repr(args))
                        return _FixtureResult()
                    @staticmethod
                    def check_output(args, **kwargs):
                        if args == ['dpkg', '--print-architecture']:
                            return 'amd64\\n'
                        if args == ['dpkg', '--print-foreign-architectures']:
                            return ''
                        if args == ['apt-config', 'dump']:
                            return ('Dir::Etc::sourcelist "sources.list";\\n'
                                    'Dir::Etc::sourceparts "sources.list.d";\\n' + APT_EXTRA)
                        raise AssertionError('unexpected fixture command: ' + repr(args))
                subprocess = _FixtureSubprocess()
            ''').replace('APT_EXTRA', repr(apt_extra))
            fake = fake.replace('CLOUD_INIT_RETURNCODE', repr(cloud_init_returncode))
            fake = fake.replace('CLOUD_INIT_STDOUT', repr(json.dumps(cloud_init_state)))
            needle = '    import hashlib, json, os, re, secrets, stat, subprocess, sys\n'
            require(script.count(needle) == 1, 'Executable guard import boundary changed')
            script = script.replace(needle, needle + textwrap.indent(fake, '    '), 1)
            script += '\nprepare_ubuntu()\n'
            runner = root / 'guard.py'
            runner.write_text(script, encoding='utf-8')
            try:
                subprocess.run(['sudo', '-n', 'chown', '-R', '0:0', str(root)], check=True)
                subprocess.run(['sudo', '-n', 'chmod', '755', str(root), str(apt), str(sources), str(apt_conf),
                                str(root / 'var'), str(root / 'var' / 'lib'), str(apt_state), str(qa)], check=True)
                subprocess.run(['sudo', '-n', 'chmod', format(keyring_directory_mode, 'o'), str(keyrings)],
                               check=True)
                for path in (mirror, ubuntu, release, runner):
                    subprocess.run(['sudo', '-n', 'chmod', '644', str(path)], check=True)
                subprocess.run(['sudo', '-n', 'chmod', format(keyring_mode, 'o'), str(keyring)], check=True)
                result = subprocess.run(['sudo', '-n', 'python3', str(runner)], cwd=root,
                                        capture_output=True, text=True)
                if expected_profile is None:
                    require(result.returncode != 0, name + ' unexpectedly passed')
                    receipt = json.loads((qa / 'ubuntu-apt-source-preflight.json').read_text())
                    require(receipt['passed'] is False and receipt.get('failure'),
                            name + ' did not retain a bounded failure receipt')
                    if expected_diagnostic == 'stage-free-reviewed-warning':
                        check = receipt['cloud_init_checks'][0]
                        structured = check['structured_state']
                        serialized = json.dumps(structured, sort_keys=True)
                        require(check['returncode'] == 2
                                and structured['stage_present'] is False
                                and structured['stage_is_null'] is True
                                and structured['errors']['count'] == 0
                                and structured['recoverable_severity_count'] == 1
                                and structured['recoverable_severities'][0]
                                ['messages']['items'][0]
                                ['reviewed_azure_imds_warning'] is True
                                and azure_warning not in serialized,
                                name + ' did not retain the exact sanitized diagnostic')
                else:
                    require(result.returncode == 0, name + ' failed: ' + result.stderr)
                    receipt = json.loads((qa / 'ubuntu-apt-source.json').read_text())
                    require(receipt['passed'] is True and receipt['profile'] == expected_profile,
                            name + ' retained the wrong profile')
                    require(receipt['keyring_input_metadata']['directory_mode']
                            == format(keyring_directory_mode, '04o')
                            and receipt['keyring_input_metadata']['file_mode']
                            == format(keyring_mode, '04o'),
                            name + ' retained the wrong keyring input metadata')
                    require(mirror.read_text(encoding='ascii') == selected_mirror,
                            name + ' did not retain the selected mirror list')
                    require(ubuntu.read_text(encoding='ascii') == canonical_source,
                            name + ' did not retain the canonical source')
                    require((apt / 'cwp-sources.list.d' / 'ubuntu.sources').read_text(encoding='ascii') == canonical_source,
                            name + ' did not retain the isolated Ubuntu source')
                    require((isolated_keyrings / 'ubuntu-archive-keyring.gpg').read_bytes() == fixture_key,
                            name + ' did not retain the verified isolated Ubuntu keyring')
                    require((apt / 'cwp-source-isolation.conf.pending').is_file(),
                            name + ' did not retain the pending isolation config')
            finally:
                subprocess.run(['sudo', '-n', 'chown', '-R', str(os.getuid()) + ':' + str(os.getgid()), str(root)],
                               check=False, capture_output=True)
        checks.append({'name': name, 'passed': True})

    run_case('Executable guard accepts exact .370 mirror profile', source('mirror+file:/etc/apt/apt-mirrors.txt'),
             expected_mirror, 'github-mirror-list')
    run_case('Executable guard accepts warning-only terminal cloud-init degradation',
             source('mirror+file:/etc/apt/apt-mirrors.txt'), expected_mirror, 'github-mirror-list',
             cloud_init_returncode=2,
             cloud_init_state={'status': 'done', 'extended_status': 'degraded done', 'stage': None,
                               'errors': [], 'recoverable_errors': {'WARNING': [
                                   "Polling IMDS failed attempt 1 with exception: UrlError('404 Client Error: Not Found for url: http://169.254.169.254/metadata/reprovisiondata?api-version=2019-06-01')"]},
                               'boot_status_code': 'enabled-by-generator', 'datasource': 'azure',
                               'detail': 'DataSourceAzure [seed=/dev/sr0]'})
    run_case('Executable guard rejects and fingerprints stage-free terminal degradation',
             source('mirror+file:/etc/apt/apt-mirrors.txt'), expected_mirror,
             cloud_init_returncode=2,
             cloud_init_state={'status': 'done', 'extended_status': 'degraded done',
                               'errors': [], 'recoverable_errors': {'WARNING': [
                                   azure_warning]},
                               'boot_status_code': 'enabled-by-generator', 'datasource': 'azure',
                               'detail': 'DataSourceAzure [seed=/dev/sr0]'},
             expected_diagnostic='stage-free-reviewed-warning')
    run_case('Executable guard accepts clean disabled cloud-init before a stage file exists',
             source('mirror+file:/etc/apt/apt-mirrors.txt'), expected_mirror, 'github-mirror-list',
             cloud_init_state={'status': 'disabled', 'extended_status': 'disabled',
                               'errors': [], 'recoverable_errors': {}})
    run_case('Executable guard rejects critical cloud-init degradation',
             source('mirror+file:/etc/apt/apt-mirrors.txt'), expected_mirror,
             cloud_init_returncode=2,
             cloud_init_state={'status': 'done', 'extended_status': 'degraded done', 'stage': None,
                               'errors': [], 'recoverable_errors': {'CRITICAL': ['fixture critical']}})
    run_case('Executable guard rejects unrecoverable cloud-init completion',
             source('mirror+file:/etc/apt/apt-mirrors.txt'), expected_mirror,
             cloud_init_returncode=1,
             cloud_init_state={'status': 'done', 'extended_status': 'error - done', 'stage': None,
                               'errors': ['fixture failure'], 'recoverable_errors': {}})
    run_case('Executable guard rejects nonterminal cloud-init status',
             source('mirror+file:/etc/apt/apt-mirrors.txt'), expected_mirror,
             cloud_init_state={'status': 'running', 'extended_status': 'running', 'stage': 'init',
                               'errors': [], 'recoverable_errors': {}})
    run_case('Executable guard accepts protected conventional keyring metadata',
             source('mirror+file:/etc/apt/apt-mirrors.txt'), expected_mirror, 'github-mirror-list',
             keyring_directory_mode=0o755, keyring_mode=0o644)
    for region in ('us-east-1', 'us-west-2'):
        run_case('Executable guard accepts bounded AWS direct profile ' + region,
                 source('http://' + region + '.ec2.archive.ubuntu.com/ubuntu/'),
                 'http://' + region + '.ec2.archive.ubuntu.com/ubuntu/\tpriority:1\n'
                 'https://archive.ubuntu.com/ubuntu/\tpriority:2\n'
                 'https://security.ubuntu.com/ubuntu/\tpriority:3\n', 'aws-direct')
    run_case('Executable guard accepts exact .127 AWS profile without terminal source slashes',
             source('http://us-east-2.ec2.archive.ubuntu.com/ubuntu',
                    'http://security.ubuntu.com/ubuntu'),
             'http://us-east-2.ec2.archive.ubuntu.com/ubuntu/\tpriority:1\n'
             'https://archive.ubuntu.com/ubuntu/\tpriority:2\n'
             'https://security.ubuntu.com/ubuntu/\tpriority:3\n', 'aws-direct')
    run_case('Executable guard accepts exact .127 AWS mirror-list profile',
             source('mirror+file:/etc/apt/apt-mirrors.txt',
                    'http://security.ubuntu.com/ubuntu'),
             'http://us-east-2.ec2.archive.ubuntu.com/ubuntu/\tpriority:1\n'
             'https://archive.ubuntu.com/ubuntu/\tpriority:2\n'
             'https://security.ubuntu.com/ubuntu/\tpriority:3\n', 'aws-mirror-list')
    run_case('Executable guard accepts exact fully converted AWS mirror-list profile',
             source('mirror+file:/etc/apt/apt-mirrors.txt',
                    'mirror+file:/etc/apt/apt-mirrors.txt'),
             'http://us-east-2.ec2.archive.ubuntu.com/ubuntu/\tpriority:1\n'
             'https://archive.ubuntu.com/ubuntu/\tpriority:2\n'
             'https://security.ubuntu.com/ubuntu/\tpriority:3\n', 'aws-mirror-list')
    run_case('Executable guard rejects an unknown AWS mirror-list archive host',
             source('mirror+file:/etc/apt/apt-mirrors.txt',
                    'http://security.ubuntu.com/ubuntu'),
             'http://eu-west-1.ec2.archive.ubuntu.com/ubuntu/\tpriority:1\n'
             'https://archive.ubuntu.com/ubuntu/\tpriority:2\n'
             'https://security.ubuntu.com/ubuntu/\tpriority:3\n')
    run_case('Executable guard rejects an unknown fully converted AWS mirror-list archive host',
             source('mirror+file:/etc/apt/apt-mirrors.txt',
                    'mirror+file:/etc/apt/apt-mirrors.txt'),
             'http://eu-west-1.ec2.archive.ubuntu.com/ubuntu/\tpriority:1\n'
             'https://archive.ubuntu.com/ubuntu/\tpriority:2\n'
             'https://security.ubuntu.com/ubuntu/\tpriority:3\n')
    run_case('Executable guard rejects an unknown AWS archive host',
             source('http://eu-west-1.ec2.archive.ubuntu.com/ubuntu/'),
             'http://eu-west-1.ec2.archive.ubuntu.com/ubuntu/\n')
    run_case('Executable guard rejects another active mirror-list reference',
             source('http://us-east-1.ec2.archive.ubuntu.com/ubuntu/'),
             'http://us-east-1.ec2.archive.ubuntu.com/ubuntu/\n',
             extra_source='Types: deb\nURIs: mirror+file:/etc/apt/apt-mirrors.txt\nSuites: noble\n')
    run_case('Executable guard rejects a hard-linked Ubuntu source',
             source('mirror+file:/etc/apt/apt-mirrors.txt'), expected_mirror, hardlink=True)
    run_case('Executable guard rejects an insecure effective APT option',
             source('mirror+file:/etc/apt/apt-mirrors.txt'), expected_mirror,
             apt_extra='APT::Get::AllowUnauthenticated "yes";\n')
    run_case('Executable guard rejects unreviewed keyring directory metadata',
             source('mirror+file:/etc/apt/apt-mirrors.txt'), expected_mirror,
             keyring_directory_mode=0o775)
    run_case('Executable guard rejects unreviewed keyring file metadata',
             source('mirror+file:/etc/apt/apt-mirrors.txt'), expected_mirror,
             keyring_mode=0o666)
    return checks


def pinned_php_ppa_cases():
    """Bind the locally retained publisher key and direct signed source contract."""
    import base64
    module = runpy.run_path(str(ROOT / APT_PREPARATION_SCRIPT))
    key = base64.b64decode(module['PHP_PPA_KEY_BASE64'], validate=True)
    checks = []

    def check(name, passed):
        require(passed, name)
        checks.append({'name': name, 'passed': True})

    check('Pinned PHP PPA key has the reviewed exact binary digest and size',
          len(key) == 1154
          and hashlib.sha256(key).hexdigest() == module['PHP_PPA_KEY_SHA256']
          and module['PHP_PPA_KEY_SHA256']
          == '46865863bccffcf614bf1c8603492c6a5465dcc8d774f0020e7518378ba53466')
    require(key[0] & 0xc0 == 0xc0 and key[0] & 0x3f == 6,
            'Pinned PHP PPA key must begin with one public-key packet')
    first_length = key[1]
    if first_length < 192:
        packet_length, body_start = first_length, 2
    elif first_length <= 223:
        packet_length = ((first_length - 192) << 8) + key[2] + 192
        body_start = 3
    elif first_length == 255:
        packet_length = int.from_bytes(key[2:6], 'big')
        body_start = 6
    else:
        raise AssertionError('Partial OpenPGP lengths are refused for the pinned primary key')
    packet = key[body_start:body_start + packet_length]
    require(len(packet) == packet_length and packet[:1] == b'\x04'
            and packet_length <= 65535,
            'Pinned PHP PPA primary key must be one complete version-4 packet')
    derived_fingerprint = hashlib.sha1(
        b'\x99' + packet_length.to_bytes(2, 'big') + packet).hexdigest().upper()
    check('Pinned PHP PPA bytes derive the reviewed publisher fingerprint',
          derived_fingerprint == module['PHP_PPA_KEY_FINGERPRINT']
          == 'B8DC7E53946656EFBCE4C1DD71DAEAAB4AD4CAB6')
    check('Pinned PHP PPA uses only the reviewed setup-php mirror',
          module['PHP_PPA_MIRROR'] == 'https://ppa.setup-php.com/ondrej/php/ubuntu/')
    source = (ROOT / APT_PREPARATION_SCRIPT).read_text(encoding='utf-8')
    check('Pinned PHP PPA preparation has no Launchpad API command or repository URL',
          'add-apt-repository' not in source
          and 'ppa.launchpadcontent.net' not in source
          and 'api.launchpad.net' not in source)
    check('Pinned PHP PPA exposes separate protected and system source commands',
          "'prepare-php-ppa': prepare_php_ppa" in source
          and "'prepare-php-ppa-system': prepare_php_ppa_system" in source
          and "_write_pinned_php_ppa('/etc/apt/cwp-sources.list.d', '/etc/apt/cwp-keyrings', 0o755)" in source
          and "_write_pinned_php_ppa('/etc/apt/sources.list.d', '/etc/apt/keyrings', 0o755)" in source)
    return checks


def jobs(text):
    require(text.count('\njobs:\n') == 1, 'One ordinary jobs mapping is required')
    body = text.split('\njobs:\n', 1)[1]
    entries = list(re.finditer(r'^  ([a-z][a-z0-9-]*):\n', body, re.M))
    names = [item.group(1) for item in entries]
    require(names == ['source', 'acceptance', 'checkpoint'], 'Unexpected workflow job graph')
    return {item.group(1): body[item.start():entries[i + 1].start() if i + 1 < len(entries) else len(body)]
            for i, item in enumerate(entries)}


def flow_list(value):
    require(value.startswith('[') and value.endswith(']'), 'Expected bounded event list')
    values = [item.strip().strip("'\"") for item in value[1:-1].split(',')]
    require(all(re.fullmatch(r'[A-Za-z0-9_./*-]+', item) for item in values)
            and len(values) == len(set(values)), 'Invalid or duplicate event dependency')
    return set(values)


def events(text):
    require(text.count('\non:\n') == 1 and text.count('\npermissions:\n') == 1,
            'Unexpected event or permission mapping')
    body = text.split('\non:\n', 1)[1].split('\npermissions:\n', 1)[0]
    result = {}
    current = None
    for line in body.splitlines():
        heading = re.fullmatch(r'  ([a-z_]+):', line)
        if heading:
            current = heading.group(1)
            require(current not in result, 'Duplicate event')
            result[current] = {}
            continue
        field = re.fullmatch(r'    (branches|paths): (.+)', line)
        require(field is not None and current is not None, 'Unbounded event configuration')
        key, value = field.groups()
        require(key not in result[current], 'Duplicate event field')
        result[current][key] = flow_list(value)
    return result


def proof_commands(source):
    """Compare actual retained test invocations, ignoring only output redirection."""
    commands = []
    for line in source.splitlines():
        command = line.strip().split(' > ', 1)[0]
        if re.match(r'^(python3|php(?: -n)?) tests/', command):
            commands.append(tuple(shlex.split(command)))
    return commands


def project_protected_composition_split(source):
    """Restore the monolithic reviewed Application workflow deterministically."""
    projected, job_count = re.subn(r'  composition:\n.*?(?=  build:\n)', '', source, count=1, flags=re.S)
    require(job_count == 1, 'Application full-composition job boundary changed')
    require(projected.count(PROTECTED_COMPOSITION_SPLIT_NEW_COMMENT) == 1,
            'Application split disposition changed')
    projected = projected.replace(PROTECTED_COMPOSITION_SPLIT_NEW_COMMENT,
                                  PROTECTED_COMPOSITION_SPLIT_OLD_COMMENT, 1)
    current_build = ('          python3 tests/build_guards.py\n'
                     '          python3 -B tests/browser_suite_orchestration_contract.py | tee -a qa/build-results.txt\n')
    previous_build = ('          python3 tests/build_guards.py\n'
                      '          python3 -B tests/combined_source_composition_test.py | tee -a qa/build-results.txt\n'
                      '          python3 -B tests/browser_suite_orchestration_contract.py | tee -a qa/build-results.txt\n')
    require(projected.count(current_build) == 1, 'Application split build boundary changed')
    projected = projected.replace(current_build, previous_build, 1)
    require(projected.count('    needs: [composition, build]\n') == 3,
            'Application split downstream dependency count changed')
    projected = projected.replace('    needs: [composition, build]\n', '    needs: build\n')
    current_acceptance = '    needs: [composition, build, native-and-browser, recovery, apache]\n'
    previous_acceptance = '    needs: [build, native-and-browser, recovery, apache]\n'
    require(projected.count(current_acceptance) == 1,
            'Application split acceptance dependency changed')
    projected = projected.replace(current_acceptance, previous_acceptance, 1)
    projected, evidence_count = re.subn(
        r'      - name: Download exact full-composition evidence\n.*?(?=      - name: Download exact native-browser evidence\n)',
        '', projected, count=1, flags=re.S)
    require(evidence_count == 1, 'Application composition evidence boundary changed')
    binding = ('{"composition": {"result": "${{ needs.composition.result }}", '
               '"artifact_id": "${{ needs.composition.outputs.artifact_id }}", '
               '"artifact_digest": "${{ needs.composition.outputs.artifact_digest }}"}, ')
    require(projected.count(binding) == 1, 'Application composition aggregate binding changed')
    projected = projected.replace(binding, '{', 1)
    return projected


def git_text(*arguments):
    result = subprocess.run(
        ['git', '--no-replace-objects', *arguments], cwd=ROOT,
        capture_output=True, text=True)
    require(result.returncode == 0 and not result.stderr,
            'Could not authenticate Application bootstrap source: '
            + result.stderr[-1000:])
    return result.stdout


def project_application_bootstrap_successor(protected):
    """Authenticate the exact five-path successor and restore qualified main."""
    require(git_text('rev-parse', APPLICATION_BOOTSTRAP_BASE + '^{tree}').strip()
            == APPLICATION_BOOTSTRAP_BASE_TREE
            and git_text('rev-parse', APPLICATION_BOOTSTRAP_SOURCE + '^{tree}').strip()
            == APPLICATION_BOOTSTRAP_SOURCE_TREE,
            'Application bootstrap base or source tree changed')
    require(git_text('show', '-s', '--format=%P', APPLICATION_BOOTSTRAP_SOURCE)
            .strip().split() == [APPLICATION_BOOTSTRAP_BASE],
            'Application bootstrap source parent changed')
    changes = git_text(
        'diff', '--name-status', '--no-renames',
        APPLICATION_BOOTSTRAP_BASE, APPLICATION_BOOTSTRAP_SOURCE).splitlines()
    require(changes == ['M\t' + path for path in sorted(APPLICATION_BOOTSTRAP_MODIFIED)],
            'Application bootstrap changed another path or status set')
    require(digest(protected) == APPLICATION_PPA_WORKFLOW_SHA256
            and protected.count(PROTECTED_PPA_SETUP_SUCCESSOR) == PROTECTED_APT_ISOLATION_COUNT
            and PROTECTED_PPA_SETUP_PREDECESSOR not in protected
            and 'sudo add-apt-repository' not in protected,
            'Application pinned-PPA successor differs from reviewed current bytes')
    projected = protected.replace(PROTECTED_PPA_SETUP_SUCCESSOR, PROTECTED_PPA_SETUP_PREDECESSOR)
    source = git_text('show', APPLICATION_BOOTSTRAP_SOURCE + ':' + PROTECTED)
    require(projected == source
            and digest(projected) == APPLICATION_BOOTSTRAP_WORKFLOW_SHA256,
            'Application bootstrap workflow differs from its exact source commit')
    return git_text('show', APPLICATION_BOOTSTRAP_BASE + ':' + PROTECTED)


def validate_application_bootstrap_workflow(source, check):
    """Prove the final job authenticates before downloads and executes sealed bytes."""
    acceptance = source.split('\n  acceptance:\n', 1)
    check('Application bootstrap source contains one final acceptance job',
          len(acceptance) == 2 and '\n  acceptance:\n' not in acceptance[1])
    final = acceptance[1]
    check('Final Application aggregation has no repository checkout',
          'actions/checkout@' not in final)
    check('Every artifact transfer uses reviewed immutable action commits',
          source.count(UPLOAD_ARTIFACT_PIN) == 9
          and source.count(DOWNLOAD_ARTIFACT_PIN) == 9
          and 'actions/upload-artifact@v4' not in source
          and 'actions/download-artifact@v4' not in source)
    check('Every protected checkout includes the exact bounded proof ancestry depth',
          source.count('          fetch-depth: 4\n') == 5
          and source.count('          ref: ${{ github.sha }}\n') == 5
          and source.count('          persist-credentials: false\n') == 5)
    bootstrap_upload = source.split(
        '      - name: Upload immutable acceptance bootstrap\n', 1)[1].split(
        '      - name: Prepare isolated runtime and evidence directory\n', 1)[0]
    check('Build uploads exactly the fixed hidden bootstrap source set',
          bootstrap_upload.count('          name: application-bootstrap\n') == 1
          and all(bootstrap_upload.count('            ' + path + '\n') == 1 for path in (
              '.acceptance/bootstrap/bootstrap.json',
              '.acceptance/bootstrap/.github/workflows/application-tests.yml',
              '.acceptance/bootstrap/tools/acceptance_artifacts.py',
              '.acceptance/bootstrap/tools/acceptance-reports.json',
              '.acceptance/bootstrap/tools/acceptance-contract.json'))
          and '          include-hidden-files: true\n' in bootstrap_upload
          and '          if-no-files-found: error\n' in bootstrap_upload)
    check('Build authenticates protected source again after package construction',
          source.count('      - name: Reverify protected bootstrap source after build\n') == 1
          and source.count('        run: python3 tools/acceptance_artifacts.py guard-bootstrap\n') == 1
          and source.count('"bootstrap_guard": "${{ steps.bootstrap_guard.outcome }}"') == 1)
    bootstrap_download = final.split(
        '      - name: Download exact bootstrap by immutable artifact ID\n', 1)[1].split(
        '      - name: Authenticate bootstrap before partition downloads\n', 1)[0]
    check('Final aggregation acquires bootstrap only by this run immutable artifact ID',
          '          artifact-ids: ${{ needs.build.outputs.bootstrap_id }}\n' in bootstrap_download
          and '          path: .acceptance/bootstrap-download\n' in bootstrap_download
          and all(('          ' + forbidden + ':') not in bootstrap_download
                  for forbidden in ('name', 'pattern', 'repository', 'run-id', 'github-token',
                                    'merge-multiple')))
    verifier_bodies = re.findall(
        r'          # CWP_BOOTSTRAP_VERIFIER_BEGIN\n(.*?)'
        r'          # CWP_BOOTSTRAP_VERIFIER_END\n', final, re.S)
    check('Pre-download and post-download bootstrap verifiers are byte-identical',
          len(verifier_bodies) == 2 and verifier_bodies[0] == verifier_bodies[1])
    first = final.index('      - name: Authenticate bootstrap before partition downloads\n')
    build = final.index('      - name: Download exact build evidence\n')
    composition = final.index('      - name: Download exact full-composition evidence\n')
    native = final.index('      - name: Download exact native-browser evidence\n')
    recovery = final.index('      - name: Download exact recovery evidence\n')
    apache = final.index('      - name: Download exact apache evidence\n')
    reauthenticate = final.index(
        '      - name: Reauthenticate bootstrap and assemble honest final evidence\n')
    preserve = final.index(
        '      - name: Preserve final or deliberately limited checkpoint evidence\n')
    check('Bootstrap authentication precedes every partition and reauthentication immediately follows them',
          first < build < composition < native < recovery < apache < reauthenticate < preserve
          and '      - name:' not in final[apache + 1:reauthenticate])
    second_step = final[reauthenticate:preserve]
    check('Post-download authentication executes already-hashed helper bytes in one isolated process',
          second_step.count("          /usr/bin/python3 -I -B -S <<'PY'\n") == 1
          and second_step.count("          helper = authority['payloads'][helper_name]\n") == 1
          and second_step.count("          exec(compile(helper, str(helper_path), 'exec'), namespace, namespace)\n") == 1
          and 'python3 tools/acceptance_artifacts.py aggregate' not in second_step)
    check('Partition transfer is conditional on authenticated bootstrap authority',
          final.count("if: always() && steps.bootstrap_verify.outcome == 'success' && needs.") == 5
          and "if: always() && steps.bootstrap_verify.outcome == 'success'\n" in second_step)
    check('Final bindings are separate scalars with artifact IDs and service digests',
          'CWP_JOB_BINDINGS' not in source
          and all(name in second_step for name in (
              'CWP_BOOTSTRAP_VERIFIED_SHA256:', 'CWP_COMPOSITION_ARTIFACT_DIGEST:',
              'CWP_BUILD_ARTIFACT_DIGEST:', 'CWP_INPUTS_ARTIFACT_DIGEST:',
              'CWP_NATIVE_ARTIFACT_DIGEST:', 'CWP_RECOVERY_ARTIFACT_DIGEST:',
              'CWP_APACHE_ARTIFACT_DIGEST:')))
    check('Composition evidence cross-binds event and protected source hashes',
          all(source.count(marker) >= 1 for marker in (
              "'event': event,", "'workflow_sha256':", "'helper_sha256':",
              "'reports_sha256':", "'contract_sha256':",
              "'pr_head_sha': source_sha", "'pr_merge_sha': ci_sha")))
    check('Invalid bootstrap writes bounded truthful evidence and executes no helper',
          final.count("'full_partition_checks_passed': False,") == 2
          and final.count('no partition was downloaded and no helper was executed.') == 1
          and final.count("'reason': str(error)[:240],") == 2
          and second_step.count("'phase': 'post-download-reauthentication',") == 1
          and second_step.count("'partitions_may_have_downloaded': True,") == 1
          and second_step.count("'helper_execution_started': helper_execution_started,") == 1
          and second_step.count('the helper was not executed, and no aggregate was accepted.') == 1)
    check('Full and checkpoint evidence remain explicitly distinct',
          'CWP_CHECKPOINT_ONLY: ${{ inputs.checkpoint_only' in second_step
          and "name: application-${{ inputs.checkpoint_only && 'checkpoint' || 'acceptance' }}" in final)


def validate(workflow, legacy, protected, apt_script):
    checks = []

    def check(name, passed):
        require(passed, name)
        checks.append({'name': name, 'passed': True})

    check('Current-source workflow and its execution context remain byte-identical',
          digest(workflow) == WORKFLOW_SHA256)
    check('Legacy source builder and focused workflow remain byte-identical', digest(legacy) == LEGACY_SHA256)
    script_directory = ROOT / '.github' / 'scripts'
    script_entries = sorted(path.relative_to(ROOT).as_posix() for path in script_directory.iterdir()
                            if path.is_file() or path.is_symlink())
    check('APT preparation directory has exactly one ordinary top-level source',
          script_entries == [APT_PREPARATION_SCRIPT]
          and (ROOT / APT_PREPARATION_SCRIPT).is_file()
          and not (ROOT / APT_PREPARATION_SCRIPT).is_symlink())
    indexed = subprocess.check_output(
        ['git', 'ls-files', '-s', '--', APT_PREPARATION_SCRIPT], cwd=ROOT, text=True).strip().split()
    check('APT preparation script retains ordinary Git mode', len(indexed) >= 4 and indexed[0] == '100644')
    check('Reviewed APT preparation script remains byte-identical',
          digest(apt_script) == APT_PREPARATION_SHA256)
    # Run 52017448086 reached four hours during the final full-suite checkout.
    # Reverse only the native/browser job ceiling before the frozen checks.
    ceiling = 'native-to-browser state.\n    timeout-minutes: 360\n    outputs:\n      artifact_id: '
    check('Application native/browser job has the exact reviewed duration',
          protected.count(ceiling) == 1)
    bootstrap_workflow = protected.replace(ceiling, ceiling.replace('360', '240'), 1)
    validate_application_bootstrap_workflow(bootstrap_workflow, check)
    check('Application retains the exact native email configuration check',
          digest(bootstrap_workflow) == APPLICATION_EMAIL_WORKFLOW_SHA256
          and bootstrap_workflow.count(EMAIL_ANCHOR) == 1
          and bootstrap_workflow.count(EMAIL_NATIVE) == 1
          and bootstrap_workflow.count(EMAIL_ANCHOR + EMAIL_NATIVE) == 1)
    predecessor = bootstrap_workflow.replace(EMAIL_ANCHOR + EMAIL_NATIVE, EMAIL_ANCHOR, 1)
    protected = project_application_bootstrap_successor(predecessor)
    check('Protected Application runs one unchanged full composition proof in a separate required exact-source job',
          protected.count('  composition:\n') == 1
          and protected.count('    timeout-minutes: 360\n') == 2
          and protected.count('          python3 -B tests/combined_source_composition_test.py | tee qa/combined-source-composition-results.json\n') == 1
          and '--shallow' not in protected
          and protected.count('    needs: [composition, build]\n') == 3
          and protected.count('    needs: [composition, build, native-and-browser, recovery, apache]\n') == 1
          and protected.count('"composition": {"result": "${{ needs.composition.result }}", "artifact_id": "${{ needs.composition.outputs.artifact_id }}", "artifact_digest": "${{ needs.composition.outputs.artifact_digest }}"}') == 1
          and protected.count('          merge-multiple: true\n          path: .acceptance/incoming/composition\n') == 1
          and protected.count("              'ci_sha': subprocess.check_output(['git', 'rev-parse', 'HEAD'], text=True).strip(),\n") == 1
          and protected.count("              'source_sha': os.environ['CWP_SOURCE_SHA'],\n") == 1
          and protected.count("              'result_sha256': __import__('hashlib').sha256(result_path.read_bytes()).hexdigest(),\n") == 1
          and 'continue-on-error' not in protected)
    protected_predecessor = project_protected_composition_split(protected)
    check('Protected application build has one bounded timeout successor',
          protected_predecessor.count(PROTECTED_BUILD_TIMEOUT_SUCCESSOR) == 1
          and PROTECTED_BUILD_TIMEOUT_PREDECESSOR not in protected_predecessor)
    protected_predecessor = protected_predecessor.replace(
        PROTECTED_BUILD_TIMEOUT_SUCCESSOR, PROTECTED_BUILD_TIMEOUT_PREDECESSOR, 1)
    for addition in reversed(PROTECTED_PROJECT_NOTE_ADDITIONS):
        check('Reviewed private project note application command is present exactly once',
              protected_predecessor.count(addition) == 1)
        protected_predecessor = protected_predecessor.replace(addition, '', 1)
    for after, additions in PROTECTED_PROJECT_NOTE_BLOCKS:
        check('Reviewed private project note application commands are additive and ordered',
              protected.count(after + ''.join(additions)) == 1)
    for addition in reversed(PROTECTED_ADDITIONS):
        check('Reviewed UX-09 application command is present exactly once',
              protected_predecessor.count(addition) == 1)
        protected_predecessor = protected_predecessor.replace(addition, '', 1)
    protected_block = PROTECTED_ADDITIONS_AFTER + ''.join(PROTECTED_ADDITIONS)
    check('Reviewed UX-09 application commands are additive and ordered',
          protected.count(protected_block) == 1)
    for addition in reversed(PROTECTED_PAYMENT_ADDITIONS):
        check('Reviewed UX-08 application command is present exactly once',
              protected_predecessor.count(addition) == 1)
        protected_predecessor = protected_predecessor.replace(addition, '', 1)
    payment_block = PROTECTED_PAYMENT_ADDITIONS_AFTER + ''.join(PROTECTED_PAYMENT_ADDITIONS)
    check('Reviewed UX-08 native commands are additive and ordered', protected.count(payment_block) == 1)
    for name, addition, after in (
        ('environment declaration', PROTECTED_PAYMENT_ENV_ADDITION, PROTECTED_PAYMENT_ENV_AFTER),
        ('least-privilege foreign fixture bootstrap', PROTECTED_PAYMENT_SETUP_ADDITION, PROTECTED_PAYMENT_SETUP_AFTER),
    ):
        check('Reviewed UX-08 payment '+name+' is present exactly once',
              protected_predecessor.count(addition) == 1)
        check('Reviewed UX-08 payment '+name+' is additive and ordered',
              protected.count(after + addition) == 1)
        protected_predecessor = protected_predecessor.replace(addition, '', 1)
    check('Reviewed UX-08 browser continuation retains the original command first',
          protected_predecessor.count(PROTECTED_BROWSER_SUCCESSOR) == 1)
    protected_predecessor = protected_predecessor.replace(
        PROTECTED_BROWSER_SUCCESSOR, PROTECTED_BROWSER_PREDECESSOR, 1)
    check('Protected application workflow triggers on the reviewed APT script',
          protected_predecessor.count(PROTECTED_APT_TRIGGER_ADDITION)
          == PROTECTED_APT_TRIGGER_ADDITION_COUNT)
    protected_predecessor = protected_predecessor.replace(PROTECTED_APT_TRIGGER_ADDITION, '')
    check('Protected application workflow has every reviewed canonical mirror selection',
          protected_predecessor.count(PROTECTED_APT_MIRRORS) == PROTECTED_APT_MIRRORS_COUNT)
    protected_predecessor = protected_predecessor.replace(PROTECTED_APT_MIRRORS, '')
    check('Protected application workflow has every reviewed bounded reconnect wrapper',
          protected_predecessor.count(PROTECTED_APT_WRAPPER) == PROTECTED_APT_WRAPPER_COUNT)
    protected_predecessor = protected_predecessor.replace(PROTECTED_APT_WRAPPER, '')
    check('Protected application workflow isolates every reviewed PPA source',
          protected_predecessor.count(PROTECTED_PPA_SUCCESSOR) == PROTECTED_APT_ISOLATION_COUNT
          and protected_predecessor.count(PROTECTED_APT_ISOLATION_ACTIVATION) == PROTECTED_APT_ISOLATION_COUNT
          and protected_predecessor.count(PROTECTED_APT_RELEASES) == PROTECTED_APT_ISOLATION_COUNT)
    protected_predecessor = protected_predecessor.replace(PROTECTED_PPA_SUCCESSOR, PROTECTED_PPA_PREDECESSOR)
    protected_predecessor = protected_predecessor.replace(PROTECTED_APT_ISOLATION_ACTIVATION, '')
    protected_predecessor = protected_predecessor.replace(PROTECTED_APT_RELEASES, '')
    check('Protected application workflow cleans every isolated signed index set',
          protected_predecessor.count(PROTECTED_APT_LIST_CLEANUP) == PROTECTED_APT_LIST_CLEANUP_COUNT)
    protected_predecessor = protected_predecessor.replace(PROTECTED_APT_LIST_CLEANUP, '')
    check('Protected application workflow routes every reviewed apt call through bounded reconnects',
          protected_predecessor.count(PROTECTED_APT_CALL_SUCCESSOR) == PROTECTED_APT_CALL_COUNT
          and protected_predecessor.count(PROTECTED_APT_CALL_PREDECESSOR) == 0)
    protected_predecessor = protected_predecessor.replace(
        PROTECTED_APT_CALL_SUCCESSOR, PROTECTED_APT_CALL_PREDECESSOR)
    check('Protected complete application workflow retains its byte-identical predecessor',
          digest(protected_predecessor) == PROTECTED_SHA256)
    check('Workflow has ordinary indentation and no alternate YAML documents',
          '\t' not in workflow and not re.search(r'^(---|\.\.\.)', workflow, re.M))
    actual, historical = jobs(workflow), jobs(legacy)
    check('Every matrix command, browser condition, source binding and report is retained exactly',
          actual['acceptance'] == historical['acceptance'])
    check('The final success checkpoint still depends on source and the whole matrix',
          actual['checkpoint'] == historical['checkpoint'])
    triggers = events(workflow)
    check('Current-source events are bounded push, pull request and manual events',
          set(triggers) == {'push', 'pull_request', 'workflow_dispatch'} and triggers['workflow_dispatch'] == {})
    check('Push admission includes only main and the isolated acceptance branch',
          set(triggers['push']) == {'branches', 'paths'}
          and triggers['push']['branches'] == {'main', 'chatgpt/account-notifications-acceptance-20261101'})
    check('Pull-request admission follows main integration',
          set(triggers['pull_request']) == {'branches', 'paths'}
          and triggers['pull_request']['branches'] == {'main'})
    for event in ('push', 'pull_request'):
        check('All source, receipt and workflow dependencies trigger ' + event,
              triggers[event]['paths'] == DEPENDENCIES)
    check('The entire new workflow has read-only repository permission',
          len(re.findall(r'^\s*permissions:', workflow, re.M)) == 1
          and '\npermissions:\n  contents: read\nconcurrency:\n' in workflow)
    check('Development concurrency is scoped to the pull request or branch',
          '\nconcurrency:\n  group: account-notifications-acceptance-${{ github.event.pull_request.number || github.ref }}\n' in workflow)
    check('Main retains each immutable acceptance run',
          "\n  cancel-in-progress: ${{ github.ref != 'refs/heads/main' }}\njobs:\n" in workflow)
    source = actual['source']
    check('Current source admission has one bounded evidence-derived timeout',
          source.count(SOURCE_TIMEOUT_SUCCESSOR) == 1)
    check('Current source admission cannot silently skip or soften failure',
          '    if:' not in source.split('    steps:\n', 1)[0]
          and 'continue-on-error' not in source and 'set +e' not in source and '|| true' not in source)
    check('Source checkout and evidence identity use the same immutable event commit',
          source.count('      CWP_SOURCE_SHA: ' + IMMUTABLE + '\n') == 1
          and source.count('          ref: ' + IMMUTABLE + '\n') == 1
          and source.count('          fetch-depth: 0\n') == 1
          and source.count('          persist-credentials: false\n') == 1)
    check('Only the pinned checkout and evidence upload actions run during admission',
          re.findall(r'^      - uses: (.+)$', source, re.M) == [
              'actions/checkout@11d5960a326750d5838078e36cf38b85af677262',
              'actions/upload-artifact@ea165f8d65b6e75b540449e92b4886f43607fa02'])
    check('Current-source admission never invokes legacy source reconstruction or credentials',
          'tools/integration/' not in source and 'github.token' not in source
          and 'secrets.' not in source and 'SOURCE_TOKEN' not in source
          and not re.search(r'\bgit\s+(?:push|commit|commit-tree|checkout|reset|update-ref|merge(?!-base))\b', source))
    for parent in PARENTS:
        check('Published parent ancestry is required ' + parent,
              source.count('          git merge-base --is-ancestor ' + parent + ' HEAD\n') == 1)
    current_commands = proof_commands(source)
    for command in proof_commands(historical['source']):
        check('Original source proof still executes ' + ' '.join(command), current_commands.count(command) == 1)
    for script in ('account_notification_workflow_contract.py', 'account_notification_fixture_provenance.py',
                   'provider_browser_fixture_provenance.py', 'notification_integration_contract.py',
                   'tickets_integration_contract.py'):
        check('Current-source proof executes ' + script,
              current_commands.count(('python3', 'tests/' + script)) == 1)
    for lane, command in zip(('normal', 'minimal'), NOTIFICATION_HEALTH_VIEW_PROOF):
        check('Current-source proof executes exact ' + lane + ' notification-health view contract command',
              source.count(command) == 1)
    source_proof_step = source.split(
        '      - name: Verify the exact integrated source and retained proof chains\n', 1)[1].split(
            '      - name: Admit only the immutable checked-out commit\n', 1)[0]
    check('Notification-health proofs are one adjacent block in the byte-identical source-proof step',
          source_proof_step.count(NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK) == 1
          and digest(source_proof_step) == SOURCE_PROOF_STEP_SHA256)
    check('Canonical source is rebuilt and must remain unchanged before admission',
          '          python3 tools/build.py --refresh > qa/account-notification-source/build.log\n' in source
          and '          git diff --exit-code\n' in source
          and source.index('          git diff --exit-code\n') < source.index('        id: record\n'))
    check('Admission binds actual HEAD to the requested SHA and requires clean source',
          '      sha: ${{ steps.record.outputs.sha }}\n' in source
          and '          actual=$(git rev-parse HEAD)\n'
              '          test "$actual" = "$CWP_SOURCE_SHA"\n'
              '          test -z "$(git status --porcelain)"\n'
              '          printf \'sha=%s\\n\' "$actual" >> "$GITHUB_OUTPUT"\n' in source)
    marker = '      - name: Retain exact source and failure evidence\n'
    old_evidence = historical['source'].split(marker, 1)[1]
    expected_evidence = old_evidence.replace('account-notification-source-${{ github.sha }}',
                                            'account-notification-current-source-' + IMMUTABLE)
    check('Exact source, dirty state and failure evidence retain unconditional upload',
          source.count(marker) == 1 and source.split(marker, 1)[1] == expected_evidence)
    return checks


def self_test(root=ROOT):
    workflow = (root / WORKFLOW).read_text()
    legacy = (root / LEGACY).read_text()
    protected = (root / PROTECTED).read_text()
    apt_script = (root / APT_PREPARATION_SCRIPT).read_text()
    checks = validate(workflow, legacy, protected, apt_script)
    checks.extend(signed_release_identity_cases())
    checks.extend(cloud_init_terminal_state_cases())
    checks.extend(pinned_php_ppa_cases())
    checks.extend(executable_ubuntu_source_guard_fixtures())
    changes = (
        ('lost SQL command', '          php tests/account_security_native.php >', '          true # tests/account_security_native.php >'),
        ('reduced PHP matrix', "php: ['8.2','8.4']", "php: ['8.4']"),
        ('replaced database matrix', 'database: [mysql,mariadb]', 'database: [mysql]'),
        ('skipped browser', "        if: matrix.php == '8.4'", '        if: false'),
        ('weakened report gate', "len(r['checks'])>=minimum", "len(r['checks'])>=0"),
        ('moving checkout ref', '          ref: ' + IMMUTABLE, '          ref: main'),
        ('write permission', '  contents: read', '  contents: write'),
        ('legacy reconstruction', '          git diff --exit-code\n', '          python3 tools/integration/owner_navigation_fix.py\n          git diff --exit-code\n'),
        ('missing parent', '          git merge-base --is-ancestor ' + PARENTS[0] + ' HEAD\n', ''),
        ('missing retained policy', '          php -n tests/account_security_policy.php > qa/account-notification-source/account-policy-minimal.json\n', ''),
        ('missing notification-health view proof', NOTIFICATION_HEALTH_VIEW_PROOF[0], ''),
        ('missing minimal notification-health view proof', NOTIFICATION_HEALTH_VIEW_PROOF[1], ''),
        ('conditional notification-health bypass', NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK,
         '          if false; then\n' + NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK + '          fi\n'),
        ('heredoc notification-health bypass', NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK,
         "          cat <<'CWP_IGNORED'\n" + NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK + '          CWP_IGNORED\n'),
        ('early-exit notification-health bypass', NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK,
         '          exit 0\n' + NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK),
        ('short-circuit notification-health bypass', NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK,
         '          : || {\n' + NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK + '          }\n'),
        ('uncalled-function notification-health bypass', NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK,
         '          cwp_ignored() {\n' + NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK + '          }\n'),
        ('php-shadow notification-health bypass', NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK,
         '          php() { :; }\n' + NOTIFICATION_HEALTH_VIEW_PROOF_BLOCK),
        ('job-default-shell notification-health bypass', '    steps:\n',
         "    defaults:\n      run:\n        shell: bash --noprofile --norc -c 'grep -q notification_health_view_contract.php \\\"$1\\\" || bash --noprofile --norc -eo pipefail \\\"$1\\\"' _ {0}\n    steps:\n"),
        ('lost receipt dependency', "'docs/*.json', ", ''),
        ('lost protected workflow dependency', ", '.github/workflows/application-tests.yml'", ''),
        ('unbounded push branches', 'branches: [main, chatgpt/account-notifications-acceptance-20261101]', "branches: ['**']"),
        ('per-commit cancellation group', 'group: account-notifications-acceptance-${{ github.event.pull_request.number || github.ref }}', 'group: account-notifications-acceptance-${{ github.sha }}'),
        ('cancelled main evidence', "cancel-in-progress: ${{ github.ref != 'refs/heads/main' }}", 'cancel-in-progress: true'),
        ('lost bounded current-source timeout', SOURCE_TIMEOUT_SUCCESSOR,
         SOURCE_TIMEOUT_SUCCESSOR.replace('timeout-minutes: 360', 'timeout-minutes: 180')),
        ('unbound source output', '          test "$actual" = "$CWP_SOURCE_SHA"\n', ''),
        ('dirty source admission', '          test -z "$(git status --porcelain)"\n', ''),
        ('lost failure evidence', '      - name: Retain exact source and failure evidence\n        if: always()', '      - name: Retain exact source and failure evidence\n        if: success()'),
    )
    for name, old, new in changes:
        require(old in workflow, 'Mutation fixture disappeared: ' + name)
        changed = workflow.replace(old, new, 1)
        try:
            validate(changed, legacy, protected, apt_script)
        except AssertionError:
            checks.append({'name': 'Regression rejected: ' + name, 'passed': True})
        else:
            raise AssertionError('Regression accepted: ' + name)
    for name, old, full in (('legacy source-builder drift', legacy + '\n', protected),
                            ('protected acceptance drift', legacy, protected + '\n')):
        try:
            validate(workflow, old, full, apt_script)
        except AssertionError:
            checks.append({'name': 'Regression rejected: ' + name, 'passed': True})
        else:
            raise AssertionError('Regression accepted: ' + name)
    try:
        validate(workflow, legacy, protected, apt_script + '\n')
    except AssertionError:
        checks.append({'name': 'Regression rejected: APT preparation script drift', 'passed': True})
    else:
        raise AssertionError('Regression accepted: APT preparation script drift')
    for name, changed in (
        ('obsolete native/browser job ceiling', protected.replace(
            'native-to-browser state.\n    timeout-minutes: 360\n    outputs:\n      artifact_id: ',
            'native-to-browser state.\n    timeout-minutes: 240\n    outputs:\n      artifact_id: ', 1)),
        ('lost full-suite checkout browser', protected.replace(
            '          .ci-venv/bin/python tests/hosting_checkout_http_browser.py --full-suite\n', '', 1)),
        ('lost private project note command', protected.replace(PROTECTED_PROJECT_NOTE_ADDITIONS[0], '', 1)),
        ('changed private project note native command', protected.replace(
            'tests/project_private_notes_native.php', 'tests/project_private_notes_policy.php', 1)),
        ('lost UX-09 policy command', protected.replace(PROTECTED_ADDITIONS[0], '', 1)),
        ('changed UX-09 native command', protected.replace('tests/client_identity_native.php',
                                                            'tests/client_identity_policy.php', 1)),
        ('lost UX-08 payment command', protected.replace(PROTECTED_PAYMENT_ADDITIONS[2], '', 1)),
        ('lost UX-08 payment foreign-schema environment', protected.replace(PROTECTED_PAYMENT_ENV_ADDITION, '', 1)),
        ('lost UX-08 payment foreign-schema bootstrap', protected.replace(PROTECTED_PAYMENT_SETUP_ADDITION, '', 1)),
        ('broadened UX-08 payment foreign-schema grant', protected.replace('GRANT SELECT,CREATE,DROP,REFERENCES', 'GRANT ALL', 1)),
        ('changed UX-08 browser continuation', protected.replace(
            'tests/hosting_checkout_http_browser.py --full-suite',
            'tests/hosting_checkout_http_browser.py', 1)),
        ('lost bounded application build timeout', protected.replace(
            PROTECTED_COMPOSITION_SPLIT_NEW_COMMENT + '    timeout-minutes: 360\n',
            PROTECTED_COMPOSITION_SPLIT_NEW_COMMENT + '    timeout-minutes: 180\n', 1)),
        ('missing email configuration check', protected.replace(EMAIL_NATIVE, '', 1)),
        ('duplicated email configuration check', protected.replace(EMAIL_NATIVE, EMAIL_NATIVE * 2, 1)),
        ('moved email configuration check', protected.replace(EMAIL_ANCHOR + EMAIL_NATIVE, EMAIL_NATIVE + EMAIL_ANCHOR, 1)),
        ('lost canonical application mirror selection', protected.replace(PROTECTED_APT_MIRRORS, '', 1)),
        ('lost APT preparation trigger', protected.replace(PROTECTED_APT_TRIGGER_ADDITION, '', 1)),
        ('lost bounded application reconnect wrapper', protected.replace(PROTECTED_APT_WRAPPER, '', 1)),
        ('lost isolated PPA source command', protected.replace(PROTECTED_PPA_SUCCESSOR, '', 1)),
        ('lost package-source isolation activation', protected.replace(PROTECTED_APT_ISOLATION_ACTIVATION, '', 1)),
        ('lost signed release identity gate', protected.replace(PROTECTED_APT_RELEASES, '', 1)),
        ('lost isolated package-index cleanup', protected.replace(PROTECTED_APT_LIST_CLEANUP, '', 1)),
        ('lost bounded application mirror retry', protected.replace(
            PROTECTED_APT_CALL_SUCCESSOR, PROTECTED_APT_CALL_PREDECESSOR, 1)),
        ('extra bounded application mirror retry', protected + PROTECTED_APT_CALL_SUCCESSOR + '\n'),
        ('unpinned Application artifact upload', protected.replace(
            UPLOAD_ARTIFACT_PIN, 'actions/upload-artifact@v4', 1)),
        ('unpinned Application artifact download', protected.replace(
            DOWNLOAD_ARTIFACT_PIN, 'actions/download-artifact@v4', 1)),
        ('lost bounded Application proof ancestry', protected.replace(
            '          fetch-depth: 4\n', '', 1)),
        ('reintroduced final checkout', protected.replace(
            '      - name: Download exact bootstrap by immutable artifact ID\n',
            '      - uses: actions/checkout@11d5960a326750d5838078e36cf38b85af677262\n'
            '      - name: Download exact bootstrap by immutable artifact ID\n', 1)),
        ('named bootstrap download', protected.replace(
            '          artifact-ids: ${{ needs.build.outputs.bootstrap_id }}\n',
            '          name: application-bootstrap\n', 1)),
        ('intervening post-download action', protected.replace(
            '      - name: Reauthenticate bootstrap and assemble honest final evidence\n',
            '      - name: Unreviewed intervening action\n'
            '        run: true\n'
            '      - name: Reauthenticate bootstrap and assemble honest final evidence\n', 1)),
        ('removed mandatory composition digest', protected.replace(
            '          CWP_COMPOSITION_ARTIFACT_DIGEST: ${{ needs.composition.outputs.artifact_digest }}\n',
            '', 1)),
        ('reintroduced JSON job binding', protected.replace(
            '          CWP_COMPOSITION_RESULT: ${{ needs.composition.result }}\n',
            '          CWP_JOB_BINDINGS: "{}"\n', 1)),
        ('weakened invalid-bootstrap evidence', protected.replace(
            "                  'full_partition_checks_passed': False,\n", '', 1)),
        ('extra protected workflow command', protected.replace(
            PROTECTED_ADDITIONS[1], PROTECTED_ADDITIONS[1] + '          true # unreviewed command\n', 1)),
    ):
        try:
            validate(workflow, legacy, changed, apt_script)
        except AssertionError:
            checks.append({'name': 'Regression rejected: ' + name, 'passed': True})
        else:
            raise AssertionError('Regression accepted: ' + name)
    return {'passed': True, 'scope': __doc__.splitlines()[0] + ' Not hosted or installed acceptance.',
            'workflow_sha256': digest(workflow), 'legacy_sha256': digest(legacy), 'checks': checks}


if __name__ == '__main__':
    print(json.dumps(self_test(), indent=2))
