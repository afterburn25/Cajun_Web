"""Guard collision-free registered-domain native acceptance orchestration."""
from pathlib import Path
import json


ROOT = Path(__file__).resolve().parents[1]
WORKFLOW = ROOT / '.github/workflows/provider-registrar.yml'


def require(condition, message):
    if not condition:
        raise AssertionError(message)


def validate(text):
    checks = []

    def check(name, condition):
        require(condition, name)
        checks.append({'name': name, 'passed': True})

    check('Workflow is one ordinary YAML document', '\t' not in text and '\n---\n' not in text)
    check('Repository access remains read-only', text.count('\npermissions:\n  contents: read\n') == 1)
    check('Acceptance retains the full PHP and database matrix',
          "php: ['8.2', '8.4']" in text
          and text.count("- {image: 'mariadb:10.11', label: 'mariadb-10.11'}") == 1
          and text.count("- {image: 'mysql:8.4', label: 'mysql-8.4'}") == 1
          and 'fail-fast: false' in text)
    check('Every matrix cell uses its assigned collision-free service port',
          text.count("ports: ['3306']") == 1
          and "ports: ['33306:3306']" not in text
          and "CWP_TEST_PORT: '33306'" not in text
          and text.count('CWP_TEST_PORT: ${{ job.services.database.ports[3306] }}') == 1)
    check('Workflow contract changes naturally trigger acceptance and execute before product assertions',
          text.count("'tests/provider_registrar_workflow_contract.py'") == 2
          and text.count('python -B tests/provider_registrar_workflow_contract.py') == 1
          and text.index('mkdir -p qa') < text.index('python -B tests/provider_registrar_workflow_contract.py')
          and text.index('python -B tests/provider_registrar_workflow_contract.py')
          < text.index('php tests/provider_registrar_native.php'))
    check('Every checkout is pinned and discards credentials',
          text.count('actions/checkout@11d5960a326750d5838078e36cf38b85af677262') == 1
          and text.count('persist-credentials: false') == 1)
    check('Native acceptance retains generated inventory, documentation and both database behaviors',
          "build.generated(False)" in text
          and 'python -B tools/check_docs.py' in text
          and "if: matrix.database.label == 'mysql-8.4'" in text
          and 'SET GLOBAL log_bin_trust_function_creators=1' in text
          and 'php tests/twentyi-inventory-reader/registrar.php' in text
          and 'php -n tests/twentyi-inventory-reader/registrar.php' in text
          and text.count('php tests/provider_registrar_native.php') == 2)
    check('Product execution receives only the assigned synthetic database endpoint',
          text.count('-e CWP_TEST_DATABASE -e CWP_TEST_HOST -e CWP_TEST_PORT') == 1
          and text.count('-e CWP_TEST_USER -e CWP_TEST_PASSWORD') == 1
          and '--network host' in text)
    check('Failure evidence remains unconditional and names the exact matrix source',
          text.count('if: always()') == 2
          and 'provider-registrar-${{ matrix.php }}-${{ matrix.database.label }}-${{ github.sha }}' in text
          and 'qa/provider-registrar-workflow-contract.json' in text
          and 'qa/provider-registrar-native-results.json' in text
          and 'qa/registrar-reader-results.json' in text
          and 'qa/registrar-reader-no-ini-results.json' in text)
    check('No live provider, secret or softened-failure channel is introduced',
          all(token not in text for token in (
              'secrets.', 'continue-on-error', '|| true', 'curl ', 'ssh ',
              'api.20i.com', 'authorize.net', 'SMTP_', 'workflow_run:')))
    return checks


def self_test(text):
    checks = validate(text)
    mutations = (
        ('fixed database host port', "ports: ['3306']", "ports: ['33306:3306']"),
        ('fixed database environment port',
         'CWP_TEST_PORT: ${{ job.services.database.ports[3306] }}', "CWP_TEST_PORT: '33306'"),
        ('reduced PHP matrix', "php: ['8.2', '8.4']", "php: ['8.4']"),
        ('lost MariaDB lane',
         "- {image: 'mariadb:10.11', label: 'mariadb-10.11'}", '# MariaDB omitted'),
        ('lost MySQL lane',
         "- {image: 'mysql:8.4', label: 'mysql-8.4'}", '# MySQL omitted'),
        ('write permission', 'contents: read', 'contents: write'),
        ('moving checkout', 'persist-credentials: false', 'persist-credentials: true'),
        ('softened failure', 'python -B tools/check_docs.py', 'python -B tools/check_docs.py || true'),
        ('lost native assertions',
         '              php tests/provider_registrar_native.php',
         '              true # native omitted'),
        ('lost no-INI assertions',
         '              php -n tests/twentyi-inventory-reader/registrar.php',
         '              true # no-INI omitted'),
        ('lost failure evidence', 'if: always()', 'if: success()'),
    )
    for name, old, new in mutations:
        require(old in text, 'Mutation fixture disappeared: ' + name)
        try:
            validate(text.replace(old, new, 1))
        except AssertionError:
            checks.append({'name': 'Regression rejected: ' + name, 'passed': True})
        else:
            raise AssertionError('Regression accepted: ' + name)
    return {
        'passed': True,
        'scope': (__doc__
                  + ' Static workflow contract only; no hosted, native database, provider, customer, '
                    'deployment or live-operation result.'),
        'checks': checks,
    }


if __name__ == '__main__':
    print(json.dumps(self_test(WORKFLOW.read_text()), indent=2))
