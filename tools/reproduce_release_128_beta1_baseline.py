"""Reproduce and verify the exact private beta.1 baseline without API access."""
from contextlib import contextmanager
from pathlib import Path
import hashlib
import json
import os
import shutil
import subprocess
import sys
import tempfile


ROOT = Path(__file__).resolve().parents[1]
TOOLS = ROOT / 'tools'
sys.path.insert(0, str(TOOLS))
import fetch_release_128_beta1_baseline as release


SOURCE = '493eeb7c6b23ee0310d03f14e34f39bea657e41d'
SOURCE_TREE = '556c409764b8ff8f2ff60af997e94e05446c1b8a'
SOURCE_PARENTS = (
    '0ebe5aad92153000dbc22ca910b2301844a059fb',
    '6099eff51f180ef5b2db8b17457622c24f085f8c',
)
REQUIRED_EXECUTABLES = ('git', 'php', 'node')
SENSITIVE_ENV_FRAGMENTS = ('TOKEN', 'SECRET', 'PASSWORD', 'CREDENTIAL', 'AUTHORIZATION', 'COOKIE')


def offline_environment() -> dict[str, str]:
    environment = {
        name: value for name, value in os.environ.items()
        if not any(fragment in name.upper() for fragment in SENSITIVE_ENV_FRAGMENTS)
        and name.upper() not in {'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY'}
    }
    environment.update({
        'PYTHONDONTWRITEBYTECODE': '1',
        'NO_PROXY': '*',
        'no_proxy': '*',
    })
    return environment


def run(command, *, cwd=ROOT, text=True, offline=False):
    result = subprocess.run(
        command, cwd=cwd, capture_output=True, text=text,
        env=(offline_environment() if offline
             else {**os.environ, 'PYTHONDONTWRITEBYTECODE': '1'}),
    )
    if result.returncode != 0:
        stderr = result.stderr if text else result.stderr.decode('utf-8', 'replace')
        raise RuntimeError('Exact-source reproduction command failed: '
                           + ' '.join(map(str, command)) + '\n' + stderr[-4000:])
    return result


def git(*arguments, cwd=ROOT) -> str:
    return run(['git', '--no-replace-objects', *arguments], cwd=cwd).stdout.strip()


def validate_repository_source(root=ROOT) -> dict:
    candidate = Path(root)
    if not candidate.is_dir() or candidate.is_symlink():
        raise RuntimeError('Exact-source repository root must be an ordinary directory')
    root = candidate.resolve()
    resolved = git('rev-parse', '--verify', SOURCE + '^{commit}', cwd=root)
    tree = git('rev-parse', '--verify', SOURCE + '^{tree}', cwd=root)
    parents = tuple(git('show', '-s', '--format=%P', SOURCE, cwd=root).split())
    if resolved != SOURCE or tree != SOURCE_TREE or parents != SOURCE_PARENTS:
        raise RuntimeError('Private beta.1 source commit, tree or parent identity changed')
    return {'source_commit': resolved, 'source_tree': tree,
            'source_parents': list(parents)}


def require_runtimes() -> None:
    missing = [name for name in REQUIRED_EXECUTABLES if shutil.which(name) is None]
    if missing:
        raise RuntimeError('Exact-source reproduction runtime is missing: ' + ', '.join(missing))


def validate_destination(destination: Path) -> Path:
    destination = Path(destination)
    manifest = destination.with_suffix('.manifest.json')
    if (destination.exists() or destination.is_symlink()
            or manifest.exists() or manifest.is_symlink()):
        raise RuntimeError('Refuse to replace an existing baseline or manifest')
    parent = destination.parent
    resolved_parent = parent.resolve()
    expected_parent = (ROOT / 'test-runtime').resolve()
    expected_destination = expected_parent / release.ARCHIVE_NAME
    if (destination.resolve(strict=False) != expected_destination
            or resolved_parent != expected_parent or not parent.is_dir() or parent.is_symlink()
            or any(ancestor.is_symlink() for ancestor in parent.parents)):
        raise RuntimeError('Baseline destination must use the ordinary owned test-runtime directory')
    if destination.name != release.ARCHIVE_NAME:
        raise RuntimeError('Baseline destination must retain the exact archive name')
    return manifest


@contextmanager
def historical_worktree(root: Path):
    with tempfile.TemporaryDirectory(prefix='cwp-beta1-reproduction-') as temporary:
        owner = Path(temporary).resolve()
        checkout = owner / 'source'
        added = False
        try:
            run(['git', '--no-replace-objects', 'worktree', 'add', '--detach',
                 str(checkout), SOURCE], cwd=root)
            added = True
            if checkout.resolve().parent != owner or checkout.is_symlink():
                raise RuntimeError('Historical build worktree escaped its owned temporary directory')
            yield checkout
        finally:
            if added:
                run(['git', '--no-replace-objects', 'worktree', 'remove', '--force',
                     '--', str(checkout)], cwd=root)


def build_exact_pair(root=ROOT) -> tuple[bytes, bytes, dict]:
    root = Path(root).resolve()
    identity = validate_repository_source(root)
    require_runtimes()
    with historical_worktree(root) as checkout:
        if (git('rev-parse', 'HEAD', cwd=checkout) != SOURCE
                or git('rev-parse', 'HEAD^{tree}', cwd=checkout) != SOURCE_TREE
                or tuple(git('show', '-s', '--format=%P', 'HEAD', cwd=checkout).split())
                != SOURCE_PARENTS):
            raise RuntimeError('Historical build checkout identity changed')
        build = run([sys.executable, 'tools/build.py', '--commit', SOURCE],
                    cwd=checkout, offline=True)
        archive = checkout / 'dist' / release.ARCHIVE_NAME
        manifest = checkout / 'dist' / release.MANIFEST_NAME
        if (not archive.is_file() or archive.is_symlink()
                or not manifest.is_file() or manifest.is_symlink()):
            raise RuntimeError('Historical build did not create both exact baseline files')
        manifest_data = manifest.read_bytes()
        archive_data = archive.read_bytes()
        files = release.validate_manifest_bytes(manifest_data)
        release.validate_archive_bytes(archive_data, files)
        if (git('diff', '--exit-code', cwd=checkout)
                or git('diff', '--cached', '--exit-code', cwd=checkout)):
            raise RuntimeError('Historical build mutated tracked source')
        status = git('status', '--porcelain', '--untracked-files=all', cwd=checkout).splitlines()
        if status:
            raise RuntimeError('Historical build created unignored output or mutated source')
        identity['build_stdout_sha256'] = hashlib.sha256(
            build.stdout.encode('utf-8')).hexdigest()
        identity['members'] = len(files)
        return archive_data, manifest_data, identity


def write_exact_pair(destination: Path, archive_data: bytes,
                     manifest_data: bytes) -> Path:
    manifest = validate_destination(destination)
    created = []
    try:
        with manifest.open('xb') as output:
            created.append(manifest)
            output.write(manifest_data)
        with destination.open('xb') as output:
            created.append(destination)
            output.write(archive_data)
    except BaseException:
        for path in created:
            path.unlink(missing_ok=True)
        raise
    return manifest


def main(destination: Path) -> None:
    destination = Path(destination)
    expected = (ROOT / 'test-runtime' / release.ARCHIVE_NAME).resolve(strict=False)
    if destination.resolve(strict=False) != expected:
        raise RuntimeError('Baseline destination path is not the exact owned test-runtime file')
    (ROOT / 'test-runtime').mkdir(exist_ok=True)
    validate_destination(destination)
    archive_data, manifest_data, identity = build_exact_pair(ROOT)
    manifest = write_exact_pair(destination, archive_data, manifest_data)
    print(json.dumps({
        'verified': True,
        'source_kind': 'exact-source-reproduction',
        **identity,
        'matched_private_release_id': release.RELEASE_ID,
        'matched_archive_asset_id': release.ARCHIVE_ASSET_ID,
        'archive_sha256': release.ARCHIVE_SHA256,
        'archive_bytes': release.ARCHIVE_BYTES,
        'matched_manifest_asset_id': release.MANIFEST_ASSET_ID,
        'manifest_sha256': release.MANIFEST_SHA256,
        'manifest_bytes': release.MANIFEST_BYTES,
        'manifest_path': str(manifest),
    }, allow_nan=False))


if __name__ == '__main__':
    if len(sys.argv) != 2:
        raise SystemExit('usage: reproduce_release_128_beta1_baseline.py DESTINATION')
    main(Path(sys.argv[1]))
