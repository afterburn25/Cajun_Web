"""Portable refusal and workflow guards for offline beta.1 reproduction."""
from pathlib import Path
import argparse
import ast
import importlib.util
import json
from unittest.mock import patch


ROOT = Path(__file__).resolve().parents[1]
TOOL_PATH = ROOT / 'tools/reproduce_release_128_beta1_baseline.py'


def load_tool():
    spec = importlib.util.spec_from_file_location('release128_beta1_reproduce', TOOL_PATH)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def main(report=None):
    tool = load_tool()
    source = TOOL_PATH.read_text(encoding='utf-8')
    tree = ast.parse(source)
    workflow = (ROOT / '.github/workflows/software-release-1261-upgrade.yml').read_text(
        encoding='utf-8')
    native = (ROOT / 'tests/release_127_upgrade_acceptance.py').read_text(encoding='utf-8')
    apache = (ROOT / 'tests/release_127_apache_upgrade_acceptance.py').read_text(
        encoding='utf-8')
    checks = []

    def check(name, value):
        checks.append({'name': name, 'passed': bool(value)})
        if not value:
            raise AssertionError(name)

    def refuses(name, callback):
        try:
            callback()
        except (RuntimeError, OSError, ValueError):
            check(name, True)
        else:
            check(name, False)

    identity = tool.validate_repository_source(ROOT)
    check('Exact beta.1 commit tree and ordered merge parents are authenticated',
          identity == {
              'source_commit': '493eeb7c6b23ee0310d03f14e34f39bea657e41d',
              'source_tree': '556c409764b8ff8f2ff60af997e94e05446c1b8a',
              'source_parents': [
                  '0ebe5aad92153000dbc22ca910b2301844a059fb',
                  '6099eff51f180ef5b2db8b17457622c24f085f8c',
              ],
          })
    original_tree = tool.SOURCE_TREE
    try:
        tool.SOURCE_TREE = '0' * 40
        refuses('Changed historical source tree is refused',
                lambda: tool.validate_repository_source(ROOT))
    finally:
        tool.SOURCE_TREE = original_tree

    check('Reproduction has no HTTP client import or token input',
          not any(isinstance(node, (ast.Import, ast.ImportFrom))
                  and any(alias.name.split('.')[0] in {'urllib', 'requests', 'socket'}
                          for alias in node.names)
                  for node in ast.walk(tree))
          and not any(token in source for token in (
              'http://', 'https://', 'GH_TOKEN', 'GITHUB_TOKEN', 'Authorization')))
    with patch.dict(tool.os.environ, {
            'EXAMPLE_TOKEN': 'secret', 'CWP_TEST_PASSWORD': 'secret',
            'HTTPS_PROXY': 'https://proxy.invalid'}, clear=False):
        environment = tool.offline_environment()
    check('Historical build environment strips credentials and ambient proxies',
          'EXAMPLE_TOKEN' not in environment
          and 'CWP_TEST_PASSWORD' not in environment
          and 'HTTPS_PROXY' not in environment
          and environment['NO_PROXY'] == environment['no_proxy'] == '*'
          and 'offline=True' in source)
    check('Only a detached exact-source worktree is built and force removal is scoped to it',
          "'worktree', 'add', '--detach'" in source
          and "'worktree', 'remove', '--force'" in source
          and "checkout.resolve().parent != owner" in source
          and "if status:" in source
          and "Historical build created unignored output or mutated source" in source)
    check('Historical output is revalidated by the existing exact manifest and member guards',
          'release.validate_manifest_bytes(manifest_data)' in source
          and 'release.validate_archive_bytes(archive_data, files)' in source
          and "with manifest.open('xb')" in source
          and "with destination.open('xb')" in source)
    (ROOT / 'test-runtime').mkdir(exist_ok=True)
    refuses('Substituted beta.1 archive names are refused',
            lambda: tool.validate_destination(ROOT / 'test-runtime/substitute.zip'))
    refuses('Destinations outside the owned test-runtime directory are refused',
            lambda: tool.validate_destination(ROOT / 'substitute.zip'))
    exact_destination = ROOT / 'test-runtime' / tool.release.ARCHIVE_NAME
    exact_manifest = exact_destination.with_suffix('.manifest.json')
    created_collision = not any((exact_destination.exists(), exact_destination.is_symlink(),
                                 exact_manifest.exists(), exact_manifest.is_symlink()))
    if created_collision:
        exact_destination.write_bytes(b'occupied-by-refusal-test')
    try:
        refuses('Existing exact baseline destinations are never replaced',
                lambda: tool.validate_destination(exact_destination))
    finally:
        if created_collision:
            exact_destination.unlink()

    command = ('tools/reproduce_release_128_beta1_baseline.py '
               'test-runtime/CajunWebPro-1.28.0-beta.1-COMPLETE-UPLOAD.zip')
    check('Both hosted upgrade lanes use offline reproduction and never the draft fetcher',
          workflow.count(command) == 2
          and ('tools/fetch_release_128_beta1_baseline.py '
               'test-runtime/CajunWebPro-1.28.0-beta.1-COMPLETE-UPLOAD.zip') not in workflow)
    provenance_tokens = (
        "'source_kind': 'exact-source-reproduction'",
        "'source_tree': '556c409764b8ff8f2ff60af997e94e05446c1b8a'",
        "'matched_release_id': 468265097",
        "'matched_archive_asset_id': 828773688",
        "'matched_manifest_asset_id': 828773691",
        "'manifest_sha256': 'd218a2803e18bcfbe8009bc668c3802f114c18554f931584aa5905b558865494'",
    )
    check('Native and Apache reports describe reproduced bytes and matched draft identities honestly',
          all(token in native and token in apache for token in provenance_tokens)
          and native.count("'source_parents': [") == 1
          and apache.count("'source_parents': [") == 1)
    check('Workflow keeps read-only repository permission and exact first-attempt evidence',
          'permissions:\n  contents: read\n' in workflow
          and 'contents: write' not in workflow
          and 'GH_TOKEN' not in workflow and 'GITHUB_TOKEN' not in workflow
          and 'github.token' not in workflow
          and workflow.count("os.environ['CWP_RUN_ATTEMPT']=='1'") == 2)

    result = {
        'passed': all(row['passed'] for row in checks),
        'count': len(checks),
        'checks': checks,
        'scope': ('Offline exact-source baseline reproduction, refusal, provenance and workflow '
                  'wiring only; no SQL, live operation, release mutation or deployment.'),
    }
    if report is not None:
        report.parent.mkdir(parents=True, exist_ok=True)
        report.write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
    print(json.dumps(result, indent=2))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--report', type=Path)
    arguments = parser.parse_args()
    main(arguments.report)
