"""Verify exact-source and shared-admin coverage for focused software acceptance."""
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
WORKFLOW = ROOT / ".github/workflows/software-focused-acceptance.yml"
text = WORKFLOW.read_text(encoding="utf-8")
checks = []


def check(name, value):
    checks.append((name, bool(value)))
    if not value:
        raise AssertionError(name)


push, remainder = text.split("  pull_request:\n", 1)
pull_request, _ = remainder.split("  workflow_dispatch:\n", 1)
shared_sources = (
    "site/includes/layout/admin.php",
    "site/includes/layout/admin_components.php",
    "site/assets/css/admin.css",
    "site/assets/css/admin-components.css",
    "site/assets/js/admin.js",
    "site/assets/js/admin-components.js",
)
for source in shared_sources:
    trigger = f"      - '{source}'"
    check(f"Push watches shared administration source {source}", trigger in push)
    check(f"Pull request watches shared administration source {source}", trigger in pull_request)

state_contracts = (
    "tests/software_upload_unsaved_contract.js",
    "tests/admin_navigation_state_contract.js",
)
for source in state_contracts:
    trigger = f"      - '{source}'"
    check(f"Push watches bounded administration state contract {source}", push.count(trigger) == 1)
    check(f"Pull request watches bounded administration state contract {source}", pull_request.count(trigger) == 1)

inline_customer_source = "site/app/clients/accounts.php"
inline_customer_trigger = f"      - '{inline_customer_source}'"
check("Push watches canonical inline-customer service", push.count(inline_customer_trigger) == 1)
check("Pull request watches canonical inline-customer service", pull_request.count(inline_customer_trigger) == 1)

check(
    "Workflow contract changes trigger focused acceptance",
    text.count("      - 'tests/software_focused_workflow_contract.py'") == 2,
)
check(
    "Checkout uses the reviewed immutable pin",
    text.count("actions/checkout@11d5960a326750d5838078e36cf38b85af677262") == 1
    and "actions/checkout@v4" not in text,
)
check(
    "Evidence upload uses the reviewed immutable pin",
    text.count("actions/upload-artifact@ea165f8d65b6e75b540449e92b4886f43607fa02") == 1
    and "actions/upload-artifact@v4" not in text,
)
check(
    "Checkout binds the exact event revision without credentials",
    "          ref: ${{ github.sha }}\n" in text
    and "          persist-credentials: false\n" in text,
)

required_receipt = (
    ".github/workflows/software-focused-acceptance.yml",
    "site/includes/layout/admin.php",
    "site/assets/css/admin.css",
    "site/assets/js/admin.js",
    "site/app/clients/accounts.php",
    "tests/software_commerce_cases.py",
    "tests/software_commerce_browser_fixture.php",
    "tests/software_upload_unsaved_contract.js",
    "tests/admin_navigation_state_contract.js",
    "tests/browser_acceptance.py",
    "tests/software_focused_workflow_contract.py",
)
optional_receipt = (
    "site/includes/layout/admin_components.php",
    "site/assets/css/admin-components.css",
    "site/assets/js/admin-components.js",
)
required_block = text.split("          required_sources=(\n", 1)[1].split("          )\n", 1)[0]
optional_block = text.split("          optional_shared_sources=(\n", 1)[1].split("          )\n", 1)[0]
check(
    "Required exact-current sources have one finite receipt entry",
    all(required_block.count(source) == 1 for source in required_receipt)
    and not any(source in required_block for source in optional_receipt),
)
check(
    "Optional shared components have one finite receipt entry",
    all(optional_block.count(source) == 1 for source in optional_receipt)
    and not any(source in optional_block for source in required_receipt),
)
check(
    "Required receipt fails closed while optional receipt records absence",
    '          for source in "${required_sources[@]}"; do\n'
    '            test -f "$source"\n' in text
    and '          for source in "${optional_shared_sources[@]}"; do\n'
    '            if [ -f "$source" ]; then\n' in text
    and "              printf 'absent\\t%s\\n' \"$source\" >> qa/software-focused-source/composition.tsv\n" in text,
)
check(
    "Receipt records exact commit tree and present-file hashes",
    "git rev-parse HEAD > qa/software-focused-source/commit.txt" in text
    and "git rev-parse 'HEAD^{tree}' > qa/software-focused-source/tree.txt" in text
    and 'sha256sum -- "$source" >> qa/software-focused-source/files.sha256' in text,
)
check(
    "Post-acceptance guard retains exact identity and clean source checks",
    text.count('test "$(git rev-parse HEAD)" = "$GITHUB_SHA"') == 2
    and "git diff --exit-code\n" in text
    and "git diff --cached --exit-code\n" in text,
)
check(
    "Exact source receipt is preserved as workflow evidence",
    "            qa/software-focused-source/\n" in text,
)
check(
    "Bounded administration state contracts are syntax-checked and executed once",
    all(text.count(f"          node --check {source}\n") == 1 for source in state_contracts)
    and text.count("          node tests/software_upload_unsaved_contract.js | tee qa/software-upload-unsaved-contract.log\n") == 1
    and text.count("          node tests/admin_navigation_state_contract.js | tee qa/admin-navigation-state-contract.json\n") == 1,
)
check(
    "Bounded administration state evidence is preserved",
    text.count("            qa/software-upload-unsaved-contract.log\n") == 1
    and text.count("            qa/admin-navigation-state-contract.json\n") == 1,
)

print(f"PASS: {len(checks)} focused workflow contract checks")
