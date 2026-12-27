"""Finite contract for the revision build mirror and focused hosted workflow.

This validates source admission and offline revision checks only. It performs
no SQL, browser, networked product operation, release, or resulting-main
certification.
"""

from __future__ import annotations

import hashlib
import json
from pathlib import Path
import re


ROOT = Path(__file__).resolve().parents[2]
WORKFLOW = ROOT / ".github/workflows/revisions.yml"
BUILD = ROOT / "tools/build.py"
INVENTORY = ROOT / "site/install/inventory.generated.php"
ERRORS = ROOT / "site/includes/errors.php"
PREDECESSOR_BUILD_SHA256 = "28fac11ae02bb9e5adae108122c956ed4f6e13c78d77206d23724aacb2cc8f78"
EXPECTED_WORKFLOW_SHA256 = "fccca9d9551e9db836c29e7a947fdbdbeeaeb65ec2cc68498aee118d3466cbaf"
AREA_PREDECESSOR = b"'projects','desk','billing-calendar'"
SOFTWARE_AREA_PREDECESSOR = b"'service-plans','hosting'"
SOFTWARE_AREA_SUCCESSOR = b"'service-plans','software','hosting'"
AREA_SUCCESSOR = b"'projects','desk','revisions','billing-calendar'"
PACKAGE_GUARD_PREDECESSOR_DECLARATION = b"CUSTOMER_PACKAGE_FORBIDDEN_AREAS=frozenset({'.github','tests','tools'})\n"
PACKAGE_GUARD_PREDECESSOR_ASSERTION = (
    b"        if PurePosixPath(n).parts[0] in CUSTOMER_PACKAGE_FORBIDDEN_AREAS:"
    b"raise RuntimeError('Development source in customer package: '+n)\n"
)
PACKAGE_GUARD_SUCCESSOR_DECLARATION = b"""CUSTOMER_PACKAGE_FORBIDDEN_SEGMENTS=frozenset({'.github','test','tests','tools'})
CUSTOMER_PACKAGE_SOURCE_EXCLUSIONS=frozenset({
    'includes/foundation/mail-receiving/vendor/symfony/clock/Test/ClockSensitiveTrait.php',
    'includes/foundation/mail-receiving/vendor/symfony/mime/Test/Constraint/EmailAddressContains.php',
    'includes/foundation/mail-receiving/vendor/symfony/mime/Test/Constraint/EmailAttachmentCount.php',
    'includes/foundation/mail-receiving/vendor/symfony/mime/Test/Constraint/EmailHasHeader.php',
    'includes/foundation/mail-receiving/vendor/symfony/mime/Test/Constraint/EmailHeaderSame.php',
    'includes/foundation/mail-receiving/vendor/symfony/mime/Test/Constraint/EmailHtmlBodyContains.php',
    'includes/foundation/mail-receiving/vendor/symfony/mime/Test/Constraint/EmailSubjectContains.php',
    'includes/foundation/mail-receiving/vendor/symfony/mime/Test/Constraint/EmailTextBodyContains.php',
    'includes/foundation/mail-receiving/vendor/symfony/translation-contracts/Test/TranslatorTest.php',
    'includes/foundation/mail-receiving/vendor/symfony/translation/Test/AbstractProviderFactoryTestCase.php',
    'includes/foundation/mail-receiving/vendor/symfony/translation/Test/IncompleteDsnTestTrait.php',
    'includes/foundation/mail-receiving/vendor/symfony/translation/Test/ProviderFactoryTestCase.php',
    'includes/foundation/mail-receiving/vendor/symfony/translation/Test/ProviderTestCase.php',
    'includes/foundation/mail-receiving/vendor/zbateson/mail-mime-parser/.github/FUNDING.yml',
    'includes/foundation/mail-receiving/vendor/zbateson/mail-mime-parser/.github/workflows/tests.yml',
    'includes/foundation/mail-receiving/vendor/zbateson/stream-decorators/.github/FUNDING.yml',
    'includes/foundation/mail-receiving/vendor/zbateson/stream-decorators/.github/workflows/tests.yml',
})
"""
PACKAGE_GUARD_SUCCESSOR_HELPER = b"""def customer_package_development_path(name):
    safe(name)
    return any(part.casefold() in CUSTOMER_PACKAGE_FORBIDDEN_SEGMENTS for part in PurePosixPath(name).parts)
"""
PACKAGE_GUARD_REPLACEMENTS = (
    (PACKAGE_GUARD_SUCCESSOR_DECLARATION, PACKAGE_GUARD_PREDECESSOR_DECLARATION),
    (PACKAGE_GUARD_SUCCESSOR_HELPER, b""),
    (b"    result={};excluded=set()\n", b"    result={}\n"),
    (b"""        if n in CUSTOMER_PACKAGE_SOURCE_EXCLUSIONS:
            excluded.add(n);continue
        if customer_package_development_path(n):raise RuntimeError('Development source in customer package: '+n)
""", PACKAGE_GUARD_PREDECESSOR_ASSERTION),
    (b"    if excluded!=CUSTOMER_PACKAGE_SOURCE_EXCLUSIONS:raise RuntimeError('Reviewed customer-package source exclusions differ from tracked vendor source')\n", b""),
    (b"def inspect_release_archive(path,manifest,expected_commit,expected_version,customer_package=False):\n",
     b"def inspect_release_archive(path,manifest,expected_commit,expected_version):\n"),
    (b"        if customer_package and customer_package_development_path(name):raise RuntimeError('Development source in customer archive: '+name)\n", b""),
    (b"        raw,names=inspect_release_archive(dist/name,manifest,expected_commit,version,not name.endswith('-FULL-PROJECT.zip'))\n",
     b"        raw,names=inspect_release_archive(dist/name,manifest,expected_commit,version)\n"),
    (b"""    tracked_site={n[5:] for n in tracked if n.startswith('site/')}
    if tracked_site!=set(inv)|CUSTOMER_PACKAGE_SOURCE_EXCLUSIONS:raise RuntimeError('Shipping inventory differs from source commit')
""", b"    if {n[5:] for n in tracked if n.startswith('site/')}!=set(inv):raise RuntimeError('Shipping inventory differs from source commit')\n"),
)
REVISION_CONFLICT_PREDECESSOR = b"throw new RuntimeException('Another session changed this content. Reload and review the newer version before saving.');"
REVISION_CONFLICT_SUCCESSOR = b"throw new AdminCorrectiveException('Another session changed this content. Reload and review the newer version before saving.');"
REVISION_APP_PREDECESSOR_SHA256 = "bdc505a685b7bd4267881b220c8c0878951435f3d49514c9d65f09ea29fda1c5"
PHP_IMAGES = (
    "php:8.2-cli@sha256:842748bc4526d4c3c56501fd314e2d75d1005e8a45b7a40f9768ee820df0a6d6",
    "php:8.4-cli@sha256:6b13a8678b38ca38e4e3950be57b664ed8c8706131a0586111f68792aede4c58",
)
PATHS = (
    "foundation/revisions/**",
    "site/includes/foundation/revisions/**",
    "site/includes/errors.php",
    "site/app/settings/revisions.php",
    "site/admin/views/studio/history.php",
    "site/assets/css/admin.css",
    "site/install/inventory.generated.php",
    "docs/agent-handoffs/2026-11-30-codex-revision-history-successor.md",
    "docs/COMBINED_SOURCE_COMPOSITION_20261102.json",
    "tests/revisions/**",
    "tests/combined_source_composition.py",
    "tests/combined_source_composition_test.py",
    "tools/build.py",
    ".github/workflows/revisions.yml",
)
EXPECTED_INVENTORY = {
    "admin/views/studio/history.php": "f1faabb1d8915d57d96a272d9f1510ef7f116bd74cb15edfb882ede5436fa2da",
    "app/settings/revisions.php": "d98b5e50b7d299df4dab2c3ae771bd38c581046cf0b41356b9ca2a16b2f1849f",
    "assets/css/admin.css": "6f2a01e2aecc0eeabbf9e478c77c938ece55f58115274fb165e664637e7e9850",
    "includes/foundation/revisions/ApprovalContext.php": "af34ce558a412986e52b8acd89b431b1e4135d0e48680f7d4bf335ab24281311",
    "includes/foundation/revisions/ContentDocument.php": "077d45494188f902e97f191be3490e735e129dc316b692553dba0bb169df98f3",
    "includes/foundation/revisions/ContentRevision.php": "8a344885e1d040bff0a4c8292b738babc3f76bcbb794c02f76ebec98fa4c2b59",
    "includes/foundation/revisions/RevisionDiff.php": "f97a8670792c502cd3c7bd7b6f8d5a9a1bcd78bcd93edfd3bd26e1000993aa95",
}
PHP_COMMANDS = (
    "php tests/revisions/run.php",
    "php -n tests/revisions/run.php",
    "php tests/revisions/integration.php",
    "php -n tests/revisions/integration.php",
)


class ContractError(AssertionError):
    pass


def require(condition: bool, message: str) -> None:
    if not condition:
        raise ContractError(message)


def workflow_checks(workflow: str) -> list[str]:
    checks: list[str] = []

    def check(name: str, condition: bool) -> None:
        require(condition, name)
        checks.append(name)

    check("The complete reviewed workflow is byte-bound",
          hashlib.sha256(workflow.encode()).hexdigest() == EXPECTED_WORKFLOW_SHA256)
    check("Historical workflow name is retained",
          workflow.startswith("name: Revision-history model checks\n"))
    event_block = workflow.split("on:\n", 1)[1].split("\npermissions:", 1)[0]
    check("Only reviewed workflow events are admitted",
          set(re.findall(r"^  ([a-z_]+):(?:\n|$)", event_block, re.MULTILINE))
          == {"pull_request", "push", "workflow_dispatch"}
          and "pull_request_target" not in event_block)
    for dependency in PATHS:
        check("Both path filters contain " + dependency,
              workflow.count("      - '" + dependency + "'\n") == 2)
    check("Push execution is limited to main and the named successor family",
          workflow.count("    branches: [main, 'codex/revision-history-*']\n") == 1)
    check("Manual diagnostics remain available without becoming acceptance evidence",
          workflow.count("  workflow_dispatch:\n") == 1
          and "Manual dispatch is diagnostic only." in workflow)
    check("Repository permission remains read-only",
          workflow.count("permissions:\n  contents: read\n") == 1
          and "contents: write" not in workflow)
    check("No token or other permission can receive write access",
          not re.search(r"^\s+[a-z-]+:\s*write\s*$", workflow, re.MULTILINE)
          and "id-token:" not in workflow)
    check("Immutable event source is shared by admission and evidence",
          workflow.count("${{ github.event.pull_request.head.sha || github.sha }}") == 3)
    check("Python bytecode cannot dirty exact source",
          workflow.count("  PYTHONDONTWRITEBYTECODE: '1'\n") == 1)
    check("Concurrency is PR-scoped and never cancels main",
          "  group: revisions-${{ github.event.pull_request.number || github.ref }}\n"
          "  cancel-in-progress: ${{ github.ref != 'refs/heads/main' }}\n" in workflow)
    check("PHP 8.2 and 8.4 are the complete pinned matrix",
          all(workflow.count("            image: '" + image + "'\n") == 1 for image in PHP_IMAGES)
          and workflow.count("          - php: '8.2'\n") == 1
          and workflow.count("          - php: '8.4'\n") == 1)
    check("Matrix remains fail-fast false", workflow.count("      fail-fast: false\n") == 1)
    check("Job remains bounded to ten minutes", workflow.count("    timeout-minutes: 10\n") == 1)
    checkout = (
        "        uses: actions/checkout@11d5960a326750d5838078e36cf38b85af677262 # v4\n"
        "        with:\n"
        "          ref: ${{ github.event.pull_request.head.sha || github.sha }}\n"
        "          fetch-depth: 1\n"
        "          persist-credentials: false\n"
    )
    check("Pinned checkout binds the immutable source without credentials",
          workflow.count(checkout) == 1)
    actions = re.findall(r"^\s+uses:\s*(.+)$", workflow, re.MULTILINE)
    check("Only the two reviewed immutable actions may execute", actions == [
        "actions/checkout@11d5960a326750d5838078e36cf38b85af677262 # v4",
        "actions/upload-artifact@ea165f8d65b6e75b540449e92b4886f43607fa02 # v4.6.2",
    ])
    for command in (
        'test "$(git rev-parse HEAD)" = "$CWP_SOURCE_SHA"',
        'test -z "$(git status --porcelain=v1)"',
        "git rev-parse HEAD 'HEAD^{tree}' > qa/revisions/identity.txt",
        "python3 -B tests/revisions/workflow_contract.py > qa/revisions/workflow-contract.json 2>&1",
        "python3 tools/build.py --refresh > qa/revisions/build-refresh.log 2>&1",
    ):
        expected = 3 if command == 'test -z "$(git status --porcelain=v1)"' else 1
        check("Admission retains " + command, workflow.count(command) == expected)
    check("Generated source and post-test source must both remain unchanged",
          workflow.count("          git diff --exit-code\n") == 2)
    check("Identity and dirty-state evidence precede fail-closed admission",
          workflow.index("          mkdir -p qa/revisions")
          < workflow.index("          git rev-parse HEAD 'HEAD^{tree}'")
          < workflow.index("          git status --porcelain=v1 > qa/revisions/dirty-before.txt")
          < workflow.index('          test "$(git rev-parse HEAD)" = "$CWP_SOURCE_SHA"'))
    check("Pinned runtime acquisition is recorded before offline execution",
          workflow.count('docker pull "${{ matrix.image }}"') == 1
          and workflow.count('docker image inspect "${{ matrix.image }}"') == 1
          and workflow.index('docker pull "${{ matrix.image }}"')
          < workflow.index("docker run --rm --pull never --network none"))
    check("Official PHP execution is offline, non-root and source-read-only",
          workflow.count("docker run --rm --pull never --network none --user") == 1
          and workflow.count('-v "$PWD:/workspace:ro"') == 1
          and workflow.count('-v "$PWD/qa/revisions:/evidence"') == 1
          and workflow.count('"${{ matrix.image }}" sh -ec') == 1)
    check("No privileged container or host-network escape is admitted",
          all(token not in workflow for token in
              ("--privileged", "--cap-add", "--device", "--network host", "--network bridge")))
    check("No unpinned runtime or host/container package install is admitted",
          not re.search(r"php:\$\{\{|php:[0-9.]+-cli(?:\s|\")", workflow)
          and not re.search(r"(^|[;&|]\s*)(curl|wget|git\s+clone|pip3?\s+install|apt(?:-get)?\s+|apk\s+add|dnf\s+install|yum\s+install)\b",
                            workflow, re.MULTILINE))
    check("Canonical, deployed, adapter, view and test PHP are linted",
          workflow.count("for source in foundation/revisions/*.php site/includes/foundation/revisions/*.php site/app/settings/revisions.php site/admin/views/studio/history.php tests/revisions/*.php") == 1)
    for command in PHP_COMMANDS:
        check("Matrix runs exactly once: " + command, workflow.count(command) == 1)
    upload = (
        "      - name: Preserve exact-source revision evidence\n"
        "        if: always()\n"
        "        uses: actions/upload-artifact@ea165f8d65b6e75b540449e92b4886f43607fa02 # v4.6.2\n"
        "        with:\n"
        "          name: revision-php${{ matrix.php }}-${{ github.event.pull_request.head.sha || github.sha }}\n"
        "          path: qa/revisions/**\n"
        "          if-no-files-found: error\n"
        "          retention-days: 14\n"
    )
    check("Failure evidence is pinned, exact-source named and retained",
          workflow.count(upload) == 1)
    check("Only the two reviewed always-run evidence steps use conditions",
          re.findall(r"^\s+if:\s*(.+)$", workflow, re.MULTILINE) == ["always()", "always()"])
    check("No mutable action, credential, secret or write grant is admitted",
          "uses: actions/checkout@v" not in workflow
          and "uses: actions/upload-artifact@v" not in workflow
          and "persist-credentials: true" not in workflow
          and "secrets." not in workflow)
    check("No skip, soft-fail or retry construct is admitted",
          all(token not in workflow for token in
              ("continue-on-error", "set +e", "|| true", "retry")))
    return checks


def source_checks() -> list[str]:
    checks: list[str] = []
    build = BUILD.read_bytes()
    require(build.count(AREA_SUCCESSOR) == 1,
            "Revision mirror area is not present exactly once")
    predecessor = build.replace(AREA_SUCCESSOR, AREA_PREDECESSOR, 1)
    require(build.count(SOFTWARE_AREA_SUCCESSOR) == 1,
            "Software mirror area is not present exactly once")
    predecessor = predecessor.replace(
        SOFTWARE_AREA_SUCCESSOR, SOFTWARE_AREA_PREDECESSOR, 1)
    for successor, reviewed_predecessor in PACKAGE_GUARD_REPLACEMENTS:
        require(predecessor.count(successor) == 1,
                "Reviewed customer-package successor token is not present exactly once")
        predecessor = predecessor.replace(successor, reviewed_predecessor, 1)
    require(predecessor.count(PACKAGE_GUARD_PREDECESSOR_DECLARATION) == 1
            and predecessor.count(PACKAGE_GUARD_PREDECESSOR_ASSERTION) == 1,
            "Reviewed customer-package predecessor guards are not present exactly once")
    predecessor = predecessor.replace(PACKAGE_GUARD_PREDECESSOR_DECLARATION, b"", 1)
    predecessor = predecessor.replace(PACKAGE_GUARD_PREDECESSOR_ASSERTION, b"", 1)
    require(hashlib.sha256(predecessor).hexdigest() == PREDECESSOR_BUILD_SHA256,
            "Current build predecessor changed outside the reviewed revisions, software and package-hardening tokens")
    checks.append("Current build mirror automation changes only the reviewed revisions, software and customer-package guard tokens")

    revision_app = (ROOT / "site/app/settings/revisions.php").read_bytes()
    require(revision_app.count(REVISION_CONFLICT_SUCCESSOR) == 1
            and REVISION_CONFLICT_PREDECESSOR not in revision_app,
            "Revision conflict correction is not present exactly once")
    revision_predecessor = revision_app.replace(
        REVISION_CONFLICT_SUCCESSOR, REVISION_CONFLICT_PREDECESSOR, 1)
    require(hashlib.sha256(revision_predecessor).hexdigest()
            == REVISION_APP_PREDECESSOR_SHA256,
            "Revision conflict correction changed outside its reviewed exception token")
    errors = ERRORS.read_bytes()
    require(errors.count(b"final class AdminCorrectiveException extends RuntimeException") == 1,
            "Admin corrective exception no longer preserves RuntimeException compatibility")
    checks.append("Revision conflicts use the reviewed corrective exception with RuntimeException compatibility")

    inventory_text = INVENTORY.read_text(encoding="utf-8")
    inventory = dict(re.findall(r"^    '([^']+)'=>'([0-9a-f]{64})',$",
                                inventory_text, re.MULTILINE))
    for relative, expected in EXPECTED_INVENTORY.items():
        actual = hashlib.sha256((ROOT / "site" / relative).read_bytes()).hexdigest()
        require(actual == expected and inventory.get(relative) == expected,
                "Revision inventory mismatch: " + relative)
    revision_rows = sorted(path for path in inventory
                           if path.startswith("includes/foundation/revisions/"))
    require(revision_rows == sorted(path for path in EXPECTED_INVENTORY
                                    if path.startswith("includes/foundation/revisions/")),
            "Revision mirror inventory is incomplete or overbroad")
    checks.append("Seven exact revision runtime inventory rows match current shipping bytes")

    for name in ("ApprovalContext.php", "ContentDocument.php",
                 "ContentRevision.php", "RevisionDiff.php"):
        canonical = ROOT / "foundation/revisions" / name
        shipping = ROOT / "site/includes/foundation/revisions" / name
        require(canonical.read_bytes() == shipping.read_bytes(),
                "Divergent revision mirror: " + name)
    checks.append("All four deployed revision mirrors equal their canonical sources")
    return checks


def negative_checks(workflow: str) -> list[str]:
    mutations = {
        "missing trigger": workflow.replace("      - 'site/app/settings/revisions.php'\n", "", 1),
        "duplicate trigger": workflow.replace("      - 'site/app/settings/revisions.php'\n", "      - 'site/app/settings/revisions.php'\n      - 'site/app/settings/revisions.php'\n", 1),
        "matrix lane removed": workflow.replace("          - php: '8.2'\n", "", 1),
        "digest removed": workflow.replace("@sha256:842748bc4526d4c3c56501fd314e2d75d1005e8a45b7a40f9768ee820df0a6d6", "", 1),
        "minimal integration removed": workflow.replace("            php -n tests/revisions/integration.php", "            php tests/revisions/integration.php", 1),
        "moving checkout": workflow.replace("ref: ${{ github.event.pull_request.head.sha || github.sha }}", "ref: ${{ github.ref }}", 1),
        "source admission removed": workflow.replace('          test "$(git rev-parse HEAD)" = "$CWP_SOURCE_SHA"\n', "", 1),
        "build refresh removed": workflow.replace("          python3 tools/build.py --refresh > qa/revisions/build-refresh.log 2>&1\n", "", 1),
        "network enabled": workflow.replace("--network none", "--network bridge", 1),
        "source writable": workflow.replace('$PWD:/workspace:ro', '$PWD:/workspace', 1),
        "write permission": workflow.replace("contents: read", "contents: write", 1),
        "mutable checkout": workflow.replace("actions/checkout@11d5960a326750d5838078e36cf38b85af677262", "actions/checkout@v4", 1),
        "mutable upload": workflow.replace("actions/upload-artifact@ea165f8d65b6e75b540449e92b4886f43607fa02", "actions/upload-artifact@v4", 1),
        "artifact not always": workflow.replace("        if: always()\n        uses: actions/upload-artifact", "        uses: actions/upload-artifact", 1),
        "artifact warning": workflow.replace("if-no-files-found: error", "if-no-files-found: warn", 1),
        "short artifact retention": workflow.replace("retention-days: 14", "retention-days: 1", 1),
        "main cancellation": workflow.replace("cancel-in-progress: ${{ github.ref != 'refs/heads/main' }}", "cancel-in-progress: true", 1),
        "soft failure": workflow + "\ncontinue-on-error: true\n",
        "privileged container": workflow.replace("docker run --rm", "docker run --rm --privileged", 1),
        "host network": workflow.replace("--network none", "--network host", 1),
        "host download": workflow + "\njobs:\n  download:\n    runs-on: ubuntu-24.04\n    steps:\n      - run: curl https://example.invalid/payload\n",
        "target event": workflow.replace("  pull_request:\n", "  pull_request_target:\n", 1),
        "job skipped": workflow.replace("  policy:\n", "  policy:\n    if: false\n", 1),
        "arbitrary mutable action": workflow.replace("    steps:\n", "    steps:\n      - uses: example/action@main\n", 1),
        "id token write": workflow.replace("  contents: read\n", "  contents: read\n  id-token: write\n", 1),
    }
    for name, altered in mutations.items():
        require(altered != workflow, "Negative mutation did not change workflow: " + name)
        rejected = False
        try:
            workflow_checks(altered)
        except ContractError:
            rejected = True
        require(rejected, "Regression was not rejected: " + name)
    return ["Regression rejected: " + name for name in mutations]


def main() -> None:
    workflow = WORKFLOW.read_text(encoding="utf-8")
    checks = workflow_checks(workflow) + source_checks() + negative_checks(workflow)
    print(json.dumps({
        "passed": True,
        "count": len(checks),
        "checks": [{"name": name, "passed": True} for name in checks],
        "scope": "Exact source, canonical mirrors, generated inventory and offline hosted revision workflow only; no SQL, browser, live operation, release or resulting-main certification.",
    }, indent=2))


if __name__ == "__main__":
    main()
