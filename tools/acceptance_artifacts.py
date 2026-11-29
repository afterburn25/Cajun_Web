"""Closed CI input/evidence transfer. No database, provider, credential or network access.

Artifacts are transport, not authority: expected digests/IDs come from this run's
job outputs; every envelope independently binds the exact checkout/run/attempt.
Only public pristine fixtures cross into test jobs. QA evidence is never reused
as application input. Missing partitions always produce incomplete acceptance.
"""
from __future__ import annotations
import argparse
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import re
import shutil
import stat
import subprocess
import sys
import zipfile

ROOT = Path(__file__).resolve().parents[1]
LANES = ('build', 'native-browser', 'recovery', 'apache')
STEP_KEYS = {'build': {'setup', 'helpers', 'build', 'fixtures', 'bootstrap_guard', 'inputs', 'mutation'},
             'native-browser': {'setup', 'input', 'native', 'browser', 'mutation'},
             'recovery': {'setup', 'input', 'test', 'mutation'}, 'apache': {'setup', 'input', 'test', 'mutation'}}
BUILD_QA = {'build-results.txt', 'build-guards-results.json', 'parallel-helper-tests.json', 'legacy-preparation.txt',
            'build-environment-results.json', 'bootstrap-source-guard.json'}
PACKAGE_SOURCE_QA = {'ubuntu-apt-source.json', 'ubuntu-apt-source-preflight.json',
                     'ubuntu-apt-release-metadata.json'}
BOOTSTRAP_FILES = ('.github/workflows/application-tests.yml', 'tools/acceptance_artifacts.py',
                   'tools/acceptance-reports.json', 'tools/acceptance-contract.json')
BOOTSTRAP_FILE_LIMIT = 2 * 1024**2
BOOTSTRAP_TOTAL_LIMIT = 4 * 1024**2
BOOTSTRAP_MANIFEST_LIMIT = 64 * 1024
BOOTSTRAP_AUTHORITY = globals().get('CWP_AUTHENTICATED_BOOTSTRAP')
VERSIONS = ('1.1.0', '1.2.0', '1.3.0', '1.4.0', '1.5.0', '1.6.0', '1.7.0', '1.8.0', '1.9.0', '1.10.0', '1.11.0', '1.11.1', '1.11.2', '1.12.0', '1.13.0', '1.14.0', '1.15.0', '1.16.0', '1.17.0', '1.18.0', '1.19.0', '1.20.0', '1.21.0', '1.22.0', '1.23.0', '1.24.0', '1.25.0')
FIXTURES = {'legacy', *('released-' + v for v in VERSIONS)}
FIXTURE_JSON = {'legacy-schema.json', 'organized-shims.json'}
# One immutable public release archive; this is not a general ZIP input permission.
PUBLISHED_BASELINE = 'CajunWebPro-1.24.0-COMPLETE-UPLOAD.zip'
PUBLISHED_BASELINE_SHA256 = 'aa7a84b4c0d1201a4eddf2fe68340b90d4860117ceff4d959d165e6feafa731e'
PUBLISHED_BASELINE_MEMBERS = 2591
# Additional exact public baseline for 1.26; the original 1.24 contract stays intact.
PUBLISHED_BASELINE_126 = 'CajunWebPro-1.25.0-COMPLETE-UPLOAD.zip'
PUBLISHED_BASELINE_126_SHA256 = 'bebe9a62e36a7b1898baa95babd4f03b2e438a69b48ab42eedcda0f9dd443e39'
PUBLISHED_BASELINE_126_MEMBERS = 2895
MAX_FILES = 500_000
MAX_BYTES = 8 * 1024**3  # Local transfer safeguards, not a provider/application limit.


def require(condition, reason):
    if not condition:
        raise ValueError(reason)


def canonical(value):
    return (json.dumps(value, sort_keys=True, separators=(',', ':'), ensure_ascii=True,
                       allow_nan=False) + '\n').encode()


def digest(path):
    h = hashlib.sha256()
    with Path(path).open('rb') as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b''):
            h.update(chunk)
    return h.hexdigest()


def load(path):
    def unique(pairs):
        out = {}
        for key, value in pairs:
            require(key not in out, 'Duplicate JSON key')
            out[key] = value
        return out
    return json.loads(Path(path).read_bytes(), object_pairs_hook=unique,
                      parse_constant=lambda value: require(False, 'Non-finite JSON value'))


def strict_json_bytes(data, canonical_required=True):
    """Decode bounded JSON without duplicate keys, non-finite values or alternate bytes."""
    require(isinstance(data, bytes) and len(data) <= BOOTSTRAP_MANIFEST_LIMIT,
            'JSON input exceeds bound')
    require(not data.startswith(b'\xef\xbb\xbf'), 'JSON BOM refused')

    def unique(pairs):
        out = {}
        for key, value in pairs:
            require(isinstance(key, str) and key not in out, 'Duplicate or invalid JSON key')
            out[key] = value
        return out

    try:
        value = json.loads(data.decode('utf-8', errors='strict'), object_pairs_hook=unique,
                           parse_constant=lambda item: require(False, 'Non-finite JSON value'))
    except UnicodeDecodeError as exc:
        raise ValueError('Invalid JSON encoding') from exc
    if canonical_required:
        require(canonical(value) == data, 'Noncanonical JSON bytes')
    return value


def write(path, value):
    path = Path(path); path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(canonical(value))


def safe_name(name):
    require(isinstance(name, str) and name and len(name) < 1024, 'Invalid member name')
    p = PurePosixPath(name)
    require(not p.is_absolute() and str(p) == name and all(x not in ('', '.', '..') for x in name.split('/')), 'Noncanonical member path')
    require(not any(x in name for x in ('\\', ':', '\x00')) and all(ord(x) >= 32 for x in name), 'Unsafe member path')
    return p


def file_facts(path):
    require(path.is_file() and not path.is_symlink(), 'Only regular files may transfer')
    return {'size': path.stat().st_size, 'sha256': digest(path)}


def secure_read(root, name, limit=BOOTSTRAP_FILE_LIMIT):
    """Read one ordinary file without following a leaf or parent symlink."""
    root = Path(root)
    relative = safe_name(name)
    require(root.is_dir() and not root.is_symlink(), 'Nonordinary bootstrap root')
    parent_facts = []
    current = root
    for part in relative.parts[:-1]:
        current = current / part
        before = os.lstat(current)
        require(stat.S_ISDIR(before.st_mode) and not stat.S_ISLNK(before.st_mode),
                'Symlink or non-directory bootstrap parent')
        parent_facts.append((current, before.st_dev, before.st_ino,
                             before.st_mtime_ns, before.st_ctime_ns))
    path = root / relative
    leaf = os.lstat(path)
    require(stat.S_ISREG(leaf.st_mode) and not stat.S_ISLNK(leaf.st_mode)
            and leaf.st_nlink == 1 and 0 <= leaf.st_size <= limit,
            'Nonordinary or oversized bootstrap file')
    flags = os.O_RDONLY | getattr(os, 'O_BINARY', 0) | getattr(os, 'O_NOFOLLOW', 0)
    descriptor = os.open(path, flags)
    try:
        before = os.fstat(descriptor)
        require(stat.S_ISREG(before.st_mode) and before.st_nlink == 1
                and (before.st_dev, before.st_ino) == (leaf.st_dev, leaf.st_ino)
                and 0 <= before.st_size <= limit, 'Bootstrap file changed before read')
        chunks = []
        remaining = limit + 1
        while remaining:
            chunk = os.read(descriptor, min(1024 * 1024, remaining))
            if not chunk:
                break
            chunks.append(chunk)
            remaining -= len(chunk)
        data = b''.join(chunks)
        require(len(data) <= limit, 'Bootstrap file exceeds bound')
        after = os.fstat(descriptor)
    finally:
        os.close(descriptor)
    current_leaf = os.lstat(path)
    def fingerprint(item):
        common = (item.st_dev, item.st_ino, item.st_size, item.st_mtime_ns)
        return common if os.name == 'nt' else common + (item.st_mode, item.st_nlink,
                                                        item.st_ctime_ns)
    require(fingerprint(before) == fingerprint(after) == fingerprint(current_leaf)
            and len(data) == after.st_size, 'Bootstrap file changed while reading')
    for parent, device, inode, modified, changed in parent_facts:
        current_parent = os.lstat(parent)
        require(stat.S_ISDIR(current_parent.st_mode) and not stat.S_ISLNK(current_parent.st_mode)
                and (current_parent.st_dev, current_parent.st_ino,
                     current_parent.st_mtime_ns, current_parent.st_ctime_ns)
                == (device, inode, modified, changed),
                'Bootstrap parent changed while reading')
    return data


def exact_bootstrap_tree(root):
    """Return the exact five-file artifact tree and reject extra/special entries."""
    root = Path(root)
    require(root.is_dir() and not root.is_symlink(), 'Missing ordinary bootstrap directory')
    expected_files = {'bootstrap.json', *BOOTSTRAP_FILES}
    expected_dirs = set()
    for name in expected_files:
        parts = PurePosixPath(name).parts[:-1]
        expected_dirs.update('/'.join(parts[:index]) for index in range(1, len(parts) + 1))
    files = set()
    directories = set()
    stack = [(root, '')]
    while stack:
        folder, prefix = stack.pop()
        for entry in os.scandir(folder):
            relative = entry.name if not prefix else prefix + '/' + entry.name
            safe_name(relative)
            metadata = entry.stat(follow_symlinks=False)
            require(not stat.S_ISLNK(metadata.st_mode), 'Bootstrap symlink refused')
            if stat.S_ISDIR(metadata.st_mode):
                directories.add(relative)
                stack.append((Path(entry.path), relative))
            elif stat.S_ISREG(metadata.st_mode):
                files.add(relative)
            else:
                raise ValueError('Bootstrap special file refused')
    require(files == expected_files and directories == expected_dirs,
            'Bootstrap has missing or extra entries')
    require(len(files | directories) == len({name.casefold() for name in files | directories}),
            'Bootstrap has case-colliding entries')
    return files


def write_new_regular(root, name, data):
    """Create one bootstrap file beneath a new ordinary root without overwrite."""
    root = Path(root)
    relative = safe_name(name)
    current = root
    for part in relative.parts[:-1]:
        current = current / part
        if not current.exists():
            current.mkdir()
        metadata = os.lstat(current)
        require(stat.S_ISDIR(metadata.st_mode) and not stat.S_ISLNK(metadata.st_mode),
                'Nonordinary bootstrap output parent')
    path = root / relative
    with path.open('xb') as stream:
        stream.write(data)
        stream.flush()
        os.fsync(stream.fileno())
    metadata = os.lstat(path)
    require(stat.S_ISREG(metadata.st_mode) and not stat.S_ISLNK(metadata.st_mode)
            and metadata.st_nlink == 1 and metadata.st_size == len(data),
            'Bootstrap output is not one ordinary file')


def validate_identity(value):
    """Validate the complete exact-source identity without consulting candidate paths."""
    require(isinstance(value, dict) and set(value) == {
        'schema', 'environment', 'repository', 'run_id', 'attempt', 'ci_sha', 'source_sha',
        'tree', 'event', 'workflow_sha256', 'helper_sha256', 'reports_sha256',
        'contract_sha256'}, 'Unexpected bootstrap identity fields')
    require(value['schema'] == 2 and type(value['schema']) is int, 'Unsupported identity schema')
    environment = value['environment']
    require(isinstance(environment, dict) and set(environment) == {'php', 'database'}
            and environment['php'] in {'8.2', '8.3', '8.4'}
            and environment['database'] in {'mariadb-10.11', 'mysql-8.4'},
            'Unsupported acceptance environment')
    require(isinstance(value['repository'], str)
            and re.fullmatch(r'[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+', value['repository']),
            'Invalid repository identity')
    require(all(isinstance(value[key], str) and re.fullmatch('[1-9][0-9]*', value[key])
                for key in ('run_id', 'attempt')), 'Invalid run identity')
    require(all(isinstance(value[key], str) and re.fullmatch('[0-9a-f]{40}', value[key])
                for key in ('ci_sha', 'source_sha', 'tree')), 'Invalid source identity')
    require(all(isinstance(value[key], str) and re.fullmatch('[0-9a-f]{64}', value[key])
                for key in ('workflow_sha256', 'helper_sha256', 'reports_sha256',
                            'contract_sha256')), 'Invalid protected-file identity')
    event = value['event']
    require(isinstance(event, dict) and set(event) == {
        'name', 'ref', 'pr_head_sha', 'pr_merge_sha'}, 'Unexpected event identity fields')
    require(event['name'] in {'push', 'pull_request', 'workflow_dispatch'}
            and isinstance(event['ref'], str) and len(event['ref']) <= 255
            and re.fullmatch(r'refs/[A-Za-z0-9._/-]+', event['ref'])
            and '..' not in event['ref'] and '//' not in event['ref'], 'Invalid event identity')
    if event['name'] == 'pull_request':
        require(re.fullmatch(r'refs/pull/[1-9][0-9]*/merge', event['ref'])
                and event['pr_head_sha'] == value['source_sha']
                and event['pr_merge_sha'] == value['ci_sha'], 'Invalid pull-request identity')
    else:
        require(event['ref'].startswith('refs/heads/') and event['pr_head_sha'] == ''
                and event['pr_merge_sha'] == '' and value['source_sha'] == value['ci_sha'],
                'Invalid push/dispatch identity')
    return value


def runtime_identity_matches(value):
    validate_identity(value)
    expected = {
        'repository': os.environ.get('GITHUB_REPOSITORY', ''),
        'run_id': os.environ.get('GITHUB_RUN_ID', ''),
        'attempt': os.environ.get('GITHUB_RUN_ATTEMPT', ''),
        'ci_sha': os.environ.get('GITHUB_SHA', ''),
        'source_sha': os.environ.get('CWP_SOURCE_SHA', ''),
        'environment': {'php': os.environ.get('CWP_PHP_VERSION', ''),
                        'database': os.environ.get('CWP_DATABASE', '')},
        'event': {'name': os.environ.get('GITHUB_EVENT_NAME', ''),
                  'ref': os.environ.get('GITHUB_REF', ''),
                  'pr_head_sha': (os.environ.get('CWP_SOURCE_SHA', '')
                                  if os.environ.get('GITHUB_EVENT_NAME') == 'pull_request' else ''),
                  'pr_merge_sha': (os.environ.get('GITHUB_SHA', '')
                                   if os.environ.get('GITHUB_EVENT_NAME') == 'pull_request' else '')},
    }
    require(all(value[key] == fact for key, fact in expected.items()),
            'Bootstrap does not match the current workflow runtime')
    return value


def identity(root=ROOT):
    ci = os.environ.get('GITHUB_SHA', '')
    source = os.environ.get('CWP_SOURCE_SHA', '')
    require(re.fullmatch('[0-9a-f]{40}', ci or '') and re.fullmatch('[0-9a-f]{40}', source or ''), 'Exact source identity required')
    run = os.environ.get('GITHUB_RUN_ID', ''); attempt = os.environ.get('GITHUB_RUN_ATTEMPT', '')
    require(re.fullmatch('[1-9][0-9]*', run) and re.fullmatch('[1-9][0-9]*', attempt), 'Exact run and attempt required')
    git = lambda *args: subprocess.check_output(['git', *args], cwd=root, text=True).strip()
    require(git('rev-parse', 'HEAD') == ci, 'Checkout is not the exact CI commit')
    php=os.environ.get('CWP_PHP_VERSION','8.3');database=os.environ.get('CWP_DATABASE','mariadb-10.11')
    event_name = os.environ.get('GITHUB_EVENT_NAME', '')
    event_ref = os.environ.get('GITHUB_REF', '')
    if event_name == 'pull_request':
        parents = git('show', '-s', '--format=%P', ci).split()
        require(len(parents) == 2 and parents[1] == source,
                'Pull-request merge/head relationship changed')
        event = {'name': event_name, 'ref': event_ref,
                 'pr_head_sha': source, 'pr_merge_sha': ci}
    else:
        require(event_name in {'push', 'workflow_dispatch'} and source == ci,
                'Push/dispatch source identity changed')
        event = {'name': event_name, 'ref': event_ref,
                 'pr_head_sha': '', 'pr_merge_sha': ''}
    result = {'schema': 2, 'environment': {'php':php,'database':database},
              'repository': os.environ['GITHUB_REPOSITORY'], 'run_id': run, 'attempt': attempt,
              'ci_sha': ci, 'source_sha': source, 'tree': git('rev-parse', 'HEAD^{tree}'),
              'event': event,
              'workflow_sha256': digest(root / '.github/workflows/application-tests.yml'),
              'helper_sha256': digest(root / 'tools/acceptance_artifacts.py'),
              'reports_sha256': digest(root / 'tools/acceptance-reports.json'),
              'contract_sha256': digest(root / 'tools/acceptance-contract.json')}
    return validate_identity(result)


def create_bootstrap(root, context, out):
    """Snapshot only the reviewed verifier inputs before any runner package setup."""
    root = Path(root)
    out = Path(out)
    validate_identity(context)
    require(not out.exists() and not out.is_symlink(), 'Bootstrap output already exists')
    out.parent.mkdir(parents=True, exist_ok=True)
    require(out.parent.is_dir() and not out.parent.is_symlink(),
            'Nonordinary bootstrap output root')
    out.mkdir()
    payloads = {}
    for name in BOOTSTRAP_FILES:
        payloads[name] = secure_read(root, name)
        write_new_regular(out, name, payloads[name])
    require(sum(len(data) for data in payloads.values()) <= BOOTSTRAP_TOTAL_LIMIT,
            'Bootstrap source exceeds total bound')
    # A second source read after all copies detects replacement during the snapshot.
    require(all(secure_read(root, name) == data for name, data in payloads.items()),
            'Protected source changed while creating bootstrap')
    files = {name: {'size': len(data), 'sha256': hashlib.sha256(data).hexdigest()}
             for name, data in payloads.items()}
    hash_fields = {
        '.github/workflows/application-tests.yml': 'workflow_sha256',
        'tools/acceptance_artifacts.py': 'helper_sha256',
        'tools/acceptance-reports.json': 'reports_sha256',
        'tools/acceptance-contract.json': 'contract_sha256',
    }
    require(all(files[name]['sha256'] == context[field]
                for name, field in hash_fields.items()), 'Bootstrap identity hash mismatch')
    manifest = canonical({'kind': 'application-acceptance-bootstrap-v1',
                          'identity': context, 'files': files})
    require(len(manifest) <= BOOTSTRAP_MANIFEST_LIMIT, 'Bootstrap manifest exceeds bound')
    write_new_regular(out, 'bootstrap.json', manifest)
    manifest_sha = hashlib.sha256(manifest).hexdigest()
    verified = verify_bootstrap(out, manifest_sha, expected_context=context)
    require(verified['payloads'] == payloads, 'Bootstrap changed after creation')
    return manifest_sha


def verify_bootstrap(folder, expected_digest, expected_context=None, check_runtime=False):
    """Authenticate the exact bootstrap tree without importing or executing its helper."""
    require(isinstance(expected_digest, str)
            and re.fullmatch('[0-9a-f]{64}', expected_digest),
            'Missing or invalid bootstrap manifest digest')
    folder = Path(folder)
    exact_bootstrap_tree(folder)
    manifest_bytes = secure_read(folder, 'bootstrap.json', BOOTSTRAP_MANIFEST_LIMIT)
    require(hashlib.sha256(manifest_bytes).hexdigest() == expected_digest,
            'Bootstrap manifest digest mismatch')
    manifest = strict_json_bytes(manifest_bytes)
    require(isinstance(manifest, dict) and set(manifest) == {'kind', 'identity', 'files'}
            and manifest['kind'] == 'application-acceptance-bootstrap-v1',
            'Unexpected bootstrap envelope')
    context = validate_identity(manifest['identity'])
    if expected_context is not None:
        require(context == expected_context, 'Bootstrap source/run identity changed')
    if check_runtime:
        runtime_identity_matches(context)
    files = manifest['files']
    require(isinstance(files, dict) and set(files) == set(BOOTSTRAP_FILES)
            and len(files) == len({name.casefold() for name in files}),
            'Unexpected bootstrap file manifest')
    payloads = {}
    total = 0
    for name in BOOTSTRAP_FILES:
        facts = files[name]
        require(isinstance(facts, dict) and set(facts) == {'size', 'sha256'}
                and type(facts['size']) is int and 0 <= facts['size'] <= BOOTSTRAP_FILE_LIMIT
                and isinstance(facts['sha256'], str)
                and re.fullmatch('[0-9a-f]{64}', facts['sha256']),
                'Invalid bootstrap file facts')
        data = secure_read(folder, name)
        require(len(data) == facts['size']
                and hashlib.sha256(data).hexdigest() == facts['sha256'],
                'Bootstrap file content changed')
        payloads[name] = data
        total += len(data)
    require(total <= BOOTSTRAP_TOTAL_LIMIT, 'Bootstrap exceeds total bound')
    hash_fields = {
        '.github/workflows/application-tests.yml': 'workflow_sha256',
        'tools/acceptance_artifacts.py': 'helper_sha256',
        'tools/acceptance-reports.json': 'reports_sha256',
        'tools/acceptance-contract.json': 'contract_sha256',
    }
    require(all(files[name]['sha256'] == context[field]
                for name, field in hash_fields.items()),
            'Bootstrap protected-file identity changed')
    return {'identity': context, 'manifest_sha256': expected_digest,
            'files': files, 'payloads': payloads}


def guard_bootstrap_sources(root, context, folder, expected_digest, receipt):
    """Recheck bootstrap originals and Git identity after the expensive build phase."""
    verified = verify_bootstrap(folder, expected_digest, expected_context=context)
    require(identity(root) == context, 'Git identity changed after bootstrap creation')
    require(all(secure_read(root, name) == verified['payloads'][name]
                for name in BOOTSTRAP_FILES), 'Protected source changed after bootstrap creation')
    for arguments in (('diff', '--exit-code', 'HEAD', '--', *BOOTSTRAP_FILES),
                      ('diff', '--cached', '--exit-code', '--', *BOOTSTRAP_FILES)):
        subprocess.run(['git', *arguments], cwd=root, check=True,
                       stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    untracked = subprocess.check_output(
        ['git', 'ls-files', '--others', '--exclude-standard', '--', *BOOTSTRAP_FILES],
        cwd=root, text=True).strip()
    require(not untracked, 'Untracked protected source refused')
    receipt = Path(receipt)
    require(not receipt.exists() and not receipt.is_symlink(),
            'Bootstrap guard receipt already exists')
    write(receipt, {'complete': True, 'identity': context,
                    'manifest_sha256': expected_digest,
                    'files': verified['files'], 'git_guard': True})
    return expected_digest


def no_private_name(name):
    p = safe_name(name)
    require(not any(x in {'.git', '__pycache__', 'node_modules'} for x in p.parts), 'Private/runtime directory refused')
    require(p.name not in {'config.php', '.installed.php', 'proxy-config.php', 'config-fixture.php', 'payment-master.key'}
            and not p.name.startswith('.env') and p.suffix.lower() not in {'.pem', '.key', '.p12', '.sql'}, 'Private file refused')


def input_allowed(name):
    no_private_name(name); parts = PurePosixPath(name).parts
    if len(parts) == 2 and parts[0] == 'dist':
        return True
    if len(parts) == 2 and parts[0] == 'qa' and parts[1] in BUILD_QA:
        return True
    return len(parts) >= 2 and parts[0] == 'test-runtime' and (
        (parts[1] in FIXTURES and len(parts) >= 3) or (parts[1] in FIXTURE_JSON | {PUBLISHED_BASELINE, PUBLISHED_BASELINE_126} and len(parts) == 2))


def collect(root, paths):
    files = {}
    for path in paths:
        require(not path.is_symlink(), 'Symlink root refused')
        items = [path] if path.is_file() else sorted(path.rglob('*'))
        for item in items:
            require(not item.is_symlink(), 'Symlink refused')
            if item.is_dir():
                continue
            name = item.relative_to(root).as_posix(); safe_name(name)
            require(name not in files, 'Duplicate source path')
            files[name] = file_facts(item)
    require(len(files) <= MAX_FILES and sum(x['size'] for x in files.values()) <= MAX_BYTES, 'Transfer bounds exceeded')
    require(len(files) == len({x.casefold() for x in files}), 'Case-colliding source paths')
    return files


def pack(root, files, target):
    target.parent.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(target, 'x', compression=zipfile.ZIP_DEFLATED, compresslevel=6, allowZip64=True) as z:
        for name, facts in sorted(files.items()):
            path = root / name
            require(file_facts(path) == facts, 'Input changed while packing')
            z.write(path, name)
    return file_facts(target)


def inspect_archive(archive, files):
    """Validate the whole archive before any extraction; stream bounded members."""
    with zipfile.ZipFile(archive) as z:
        items = z.infolist()
        require(len(items) == len(files) <= MAX_FILES, 'Missing/extra/duplicate archive member')
        names = [i.filename for i in items]
        require(len(names) == len(set(names)) == len({n.casefold() for n in names}), 'Duplicate/case-colliding archive member')
        require(set(names) == set(files), 'Manifest/member mismatch')
        require(sum(i.file_size for i in items) <= MAX_BYTES, 'Archive exceeds bound')
        for item in items:
            safe_name(item.filename)
            mode = item.external_attr >> 16
            require(not item.is_dir() and stat.S_IFMT(mode) in (0, stat.S_IFREG), 'Nonregular archive member')
            require(not item.flag_bits & 1, 'Encrypted archive member refused')
            facts = files[item.filename]
            require(set(facts) == {'size', 'sha256'} and type(facts['size']) is int and facts['size'] >= 0
                    and re.fullmatch('[0-9a-f]{64}', facts['sha256']), 'Invalid file facts')
            require(item.file_size == facts['size'], 'Member size mismatch')
            h = hashlib.sha256()
            with z.open(item) as stream:
                for chunk in iter(lambda: stream.read(1024 * 1024), b''): h.update(chunk)
            require(h.hexdigest() == facts['sha256'], 'Member digest mismatch')
        require(z.testzip() is None, 'Archive CRC failed')


def extract(archive, files, root, allowed=lambda n: True):
    chosen = [n for n in files if allowed(n)]
    for name in chosen:
        path = root / safe_name(name)
        require(not path.exists(), 'Refuse overwriting existing transfer destination')
        require(all(not p.is_symlink() for p in path.parents if p != root.parent), 'Symlink destination refused')
        require(path.resolve().is_relative_to(root.resolve()), 'Destination escapes workspace')
    with zipfile.ZipFile(archive) as z:
        for name in chosen:
            path = root / name; path.parent.mkdir(parents=True, exist_ok=True)
            with z.open(name) as src, path.open('xb') as dst: shutil.copyfileobj(src, dst)


def dist_valid(root, expected_ci):
    dist = root / 'dist'; checksums = dist / 'SHA256SUMS.txt'
    pairs = [line.split('  ') for line in checksums.read_text().splitlines()]
    require(len(pairs) == 11 and all(len(p) == 2 for p in pairs), 'Exact eleven package checksums required')
    seen = set()
    for expected, name in pairs:
        require(len(safe_name(name).parts) == 1 and name not in seen, 'Unsafe/duplicate package checksum')
        seen.add(name); require(digest(dist / name) == expected, 'Package checksum mismatch')
    require({p.name for p in dist.iterdir()} == seen | {'SHA256SUMS.txt'}, 'Unexpected package output')
    manifest = load(dist / 'manifest.json'); require(manifest['source_commit'] == expected_ci, 'Package source mismatch')
    zips = sorted(dist.glob('*.zip')); require(len(zips) == 3, 'Exact three archives required')
    for archive in zips:
        facts = load(archive.with_suffix('.manifest.json'))
        require(facts['source_commit'] == expected_ci and facts['artifact'] == archive.name, 'Archive source mismatch')
        # Builder manifest owns each ZIP member's size/hash, not just outer bytes.
        require(facts['sha256'] == digest(archive), 'Archive manifest digest mismatch')
        with zipfile.ZipFile(archive) as z:
            members = {n: {'size': z.getinfo(n).file_size, 'sha256': v} for n, v in facts['files'].items()}
        inspect_archive(archive, members)


def validate_published_baseline(root, files):
    path = root / 'test-runtime' / PUBLISHED_BASELINE
    require(path.is_file() and not path.is_symlink(), 'Published baseline must be a regular file')
    require(digest(path) == PUBLISHED_BASELINE_SHA256, 'Published1.24 archive digest mismatch')
    prefix = 'test-runtime/released-1.24.0/'
    expected = {name[len(prefix):]: facts for name, facts in files.items() if name.startswith(prefix)}
    require(len(expected) == PUBLISHED_BASELINE_MEMBERS, 'Published1.24 member set is incomplete')
    # This independently checks canonical paths, modes, unique names, CRC, size and every member hash.
    inspect_archive(path, expected)


def validate_published_baseline_126(root, files):
    archive = root / 'test-runtime' / PUBLISHED_BASELINE_126
    require(archive.is_file() and not archive.is_symlink(), 'Missing original published 1.25 baseline')
    require(digest(archive) == PUBLISHED_BASELINE_126_SHA256, 'Published 1.25 baseline digest mismatch')
    prefix = 'test-runtime/released-1.25.0/'
    expected = {name[len(prefix):]: facts for name, facts in files.items() if name.startswith(prefix)}
    require(len(expected) == PUBLISHED_BASELINE_126_MEMBERS, 'Published 1.25 baseline member count mismatch')
    inspect_archive(archive, expected)


def create_inputs(root, context, out):
    dist_valid(root, context['ci_sha'])
    paths = [root / 'dist'] + [root / 'test-runtime' / n for n in sorted(FIXTURES | FIXTURE_JSON | {PUBLISHED_BASELINE, PUBLISHED_BASELINE_126})]
    paths += [root / 'qa' / n for n in sorted(BUILD_QA)]
    require(all(p.exists() for p in paths), 'Pristine input is missing')
    files = collect(root, paths); require(all(input_allowed(n) for n in files), 'Unapproved pristine input')
    validate_published_baseline(root, files)
    validate_published_baseline_126(root, files)
    archive = out / 'inputs.zip'; facts = pack(root, files, archive)
    inspect_archive(archive, files)
    manifest = {'kind': 'inputs', 'identity': context, 'archive': facts, 'files': files}
    write(out / 'inputs.json', manifest)
    return digest(out / 'inputs.json')


def verify_bundle(folder, kind, context, expected_digest):
    require(re.fullmatch('[0-9a-f]{64}', expected_digest or ''), 'Missing expected manifest digest')
    manifest_path = folder / (kind + '.json'); archive = folder / (kind + '.zip')
    require(digest(manifest_path) == expected_digest, 'Manifest digest mismatch')
    obj = load(manifest_path)
    require(set(obj) == ({'kind', 'identity', 'archive', 'files'} if kind == 'inputs' else {'kind', 'identity', 'archive', 'files', 'lane', 'steps', 'input_sha256'}), 'Unexpected envelope fields')
    require(obj['kind'] == kind and obj['identity'] == context, 'Wrong source/run/attempt identity')
    require(file_facts(archive) == obj['archive'], 'Archive size/digest mismatch')
    inspect_archive(archive, obj['files'])
    return obj


def receive_inputs(folder, root, context, expected_digest, lane):
    require(lane in LANES[1:], 'Unknown input consumer')
    obj = verify_bundle(folder, 'inputs', context, expected_digest)
    require(all(input_allowed(n) for n in obj['files']), 'Unapproved pristine input')
    required = {'test-runtime/' + n for n in FIXTURE_JSON | {PUBLISHED_BASELINE, PUBLISHED_BASELINE_126}}
    require(required <= obj['files'].keys() and all(any(n.startswith('test-runtime/' + f + '/') for n in obj['files']) for f in FIXTURES), 'Missing fixture family')
    extract(folder / 'inputs.zip', obj['files'], root, lambda n: lane == 'native-browser' or not n.startswith('qa/'))
    dist_valid(root, context['ci_sha'])
    validate_published_baseline(root, obj['files'])
    validate_published_baseline_126(root, obj['files'])
    write(root / '.acceptance/input-receipt.json', {'identity': context, 'input_sha256': expected_digest, 'lane': lane})


def evidence_allowed(name, lane):
    no_private_name(name); parts = PurePosixPath(name).parts
    # Exact public outputs of delivery_cases.archive(), retained after local browser opening.
    # No other nested QA path or evidence lane is admitted.
    if lane == 'native-browser' and name in {
            'qa/client-website-extracted/HANDOVER.md',
            'qa/client-website-extracted/LICENSES.md',
            'qa/client-website-extracted/index.html'}: return True
    if lane == 'build' and len(parts) == 2 and parts[0] == 'dist': return True
    if len(parts) != 2 or parts[0] != 'qa': return False
    filename = parts[1]
    if filename in {lane + '-' + item for item in PACKAGE_SOURCE_QA}: return True
    if 'ubuntu-apt-' in filename.casefold(): return False
    environment_owner={'native-environment-results.json':'native-browser','recovery-environment-results.json':'recovery','apache-environment-results.json':'apache'}
    if filename in environment_owner:return lane==environment_owner[filename]
    if lane == 'build': return filename in BUILD_QA
    if lane == 'recovery': return filename == 'structure-results.json'
    if lane == 'apache': return filename.startswith(('apache-', 'organized-'))
    return filename not in {'structure-results.json'} and not filename.startswith(('apache-', 'organized-'))


def package_source_evidence_names(lane):
    return {'qa/' + lane + '-' + filename for filename in PACKAGE_SOURCE_QA}


def namespace_package_source_evidence(root, lane, require_complete):
    """Retain each runner's exact public APT receipts without path collisions."""
    qa = root / 'qa'
    if not (qa.exists() or qa.is_symlink()):
        require(not require_complete, 'Successful setup is missing package-source evidence')
        return
    require(root.is_dir() and not root.is_symlink() and qa.is_dir() and not qa.is_symlink(),
            'Nonordinary package-source evidence directory')
    sources = [qa / filename for filename in PACKAGE_SOURCE_QA]
    targets = [qa / (lane + '-' + filename) for filename in PACKAGE_SOURCE_QA]
    require(not any(target.exists() or target.is_symlink() for target in targets),
            'Pre-namespaced package-source evidence refused')
    present = [source.exists() or source.is_symlink() for source in sources]
    require(not require_complete or all(present),
            'Successful setup is missing package-source evidence')
    for source, target, exists in zip(sources, targets, present):
        if not exists:
            continue
        require(source.is_file() and not source.is_symlink(),
                'Nonordinary package-source evidence refused')
        source.rename(target)


def seal(root, context, out, lane, steps, input_sha):
    require(lane in LANES, 'Unknown evidence lane')
    require(isinstance(steps, dict) and set(steps) == STEP_KEYS[lane] and all(type(v) is str and v in {'success', 'failure', 'skipped', 'cancelled'} for v in steps.values()), 'Invalid step outcomes')
    namespace_package_source_evidence(root, lane, steps['setup'] == 'success')
    paths = [root / 'qa'] if (root / 'qa').exists() else []
    if lane == 'build' and (root / 'dist').exists(): paths.append(root / 'dist')
    files = collect(root, paths)
    require(all(evidence_allowed(n, lane) for n in files), 'Evidence crosses partition/private boundary')
    if steps['setup'] == 'success':
        require(package_source_evidence_names(lane) <= files.keys(),
                'Successful setup package-source evidence is incomplete')
    facts = pack(root, files, out / 'partition.zip')
    inspect_archive(out / 'partition.zip', files)
    write(out / 'partition.json', {'kind': 'partition', 'identity': context, 'archive': facts, 'files': files,
                                'lane': lane, 'steps': steps, 'input_sha256': input_sha})
    if lane == 'native-browser':
        # Upload the same immutable snapshot used by final assembly, never a still
        # writable QA directory. No runtime/application inputs enter this snapshot.
        extract(out / 'partition.zip', files, root / '.acceptance/checkpoint')
    return digest(out / 'partition.json')


def reports(root):
    result = {}
    for path in sorted((root / 'qa').glob('*.json')):
        obj = load(path)
        if not isinstance(obj, dict) or not isinstance(obj.get('checks'), list): continue
        checks = obj['checks']; require(checks, 'Empty named report: ' + path.name)
        names = []; failed = []
        for c in checks:
            require(isinstance(c, dict), 'Malformed named check')
            name = c.get('name', c.get('label')); outcome = c.get('passed', c.get('ok'))
            require(isinstance(name, str) and name and type(outcome) is bool, 'Malformed named result')
            names.append(name)
            if not outcome: failed.append(name)
        verdict = obj.get('passed', obj.get('ok', True))
        passed = not failed and (verdict is True or type(verdict) is int and verdict == len(checks)) and not any(obj.get(k) for k in ('failed', 'failure', 'failures', 'error', 'errors', 'exception'))
        result[path.name] = {'passed': passed, 'executions': len(names), 'unique_names': len(set(names)),
                             'sha256': digest(path), 'failed_names': failed}
    return result


def verify_composition_evidence(incoming, binding, context):
    """Verify the separate unchanged full proof as required same-attempt evidence."""
    require(binding.get('result') == 'success', 'job ' + str(binding.get('result', 'missing')))
    require(re.fullmatch('[1-9][0-9]*', binding.get('artifact_id', '')), 'Missing artifact identity')
    require(re.fullmatch('[0-9a-f]{64}', binding.get('artifact_digest', '')),
            'Missing or invalid artifact digest')
    expected_names = {'combined-source-composition-results.json', 'composition-source.json'}
    require(incoming.is_dir() and not incoming.is_symlink(), 'Missing composition evidence directory')
    entries = list(incoming.iterdir())
    require({entry.name for entry in entries} == expected_names
            and all(entry.is_file() and not entry.is_symlink() for entry in entries),
            'Composition evidence has missing, extra or non-regular files')
    result_path = incoming / 'combined-source-composition-results.json'
    receipt_path = incoming / 'composition-source.json'
    result = load(result_path)
    checks = result.get('checks')
    require(result.get('passed') is True and type(result.get('count')) is int and result['count'] > 0,
            'Full source-composition proof did not pass')
    require(isinstance(checks, list) and len(checks) == result['count']
            and all(isinstance(row, dict) and row.get('passed') is True
                    and isinstance(row.get('name'), str) and row['name'] for row in checks)
            and len({row['name'] for row in checks}) == len(checks),
            'Full source-composition check set is incomplete or ambiguous')
    require(not any(result.get(key) for key in ('failed', 'failure', 'failures', 'error', 'errors', 'exception')),
            'Full source-composition evidence contains failure detail')
    receipt = load(receipt_path)
    expected_receipt = {
        'ci_sha': context['ci_sha'], 'source_sha': context['source_sha'], 'source_tree': context['tree'],
        'run_id': context['run_id'], 'run_attempt': context['attempt'],
        'event': context['event'],
        'workflow_sha256': context['workflow_sha256'],
        'helper_sha256': context['helper_sha256'],
        'reports_sha256': context['reports_sha256'],
        'contract_sha256': context['contract_sha256'],
        'command': 'python3 -B tests/combined_source_composition_test.py',
        'result_sha256': digest(result_path),
    }
    require(receipt == expected_receipt, 'Full source-composition receipt identity changed')
    return {'artifact_id': binding['artifact_id'], 'artifact_digest': binding['artifact_digest'],
            'result_sha256': digest(result_path), 'receipt_sha256': digest(receipt_path),
            'count': result['count']}


def aggregate(root, context, incoming, bindings, expected, checkpoint_only=False,
              bootstrap_evidence=None, binding_errors=()):
    """Always preserve trustworthy partial partitions; no invented passing results."""
    errors = list(binding_errors); accepted = {}; owners = {}; folded_owners = {}
    input_sha = bindings.get('build', {}).get('input_sha256', '')
    required = {'build', 'native-browser'} if checkpoint_only else set(LANES)
    if not checkpoint_only and context.get('attempt') != '1':
        errors.append('Full acceptance requires first workflow attempt')
    ids = []
    for name in ('bootstrap', 'composition', *LANES):
        artifact_id = bindings.get(name, {}).get('artifact_id')
        if artifact_id:
            ids.append(artifact_id)
    for key in ('inputs_id',):
        artifact_id = bindings.get('build', {}).get(key)
        if artifact_id:
            ids.append(artifact_id)
    checkpoint_id = bindings.get('native-browser', {}).get('checkpoint_id')
    if checkpoint_id:
        ids.append(checkpoint_id)
    if len(ids) != len(set(ids)): errors.append('Duplicate acceptance artifact IDs')
    (root / 'qa').mkdir(parents=True, exist_ok=True)
    bootstrap = {}
    try:
        require(isinstance(bootstrap_evidence, dict)
                and set(bootstrap_evidence) >= {'identity', 'manifest_sha256', 'files'},
                'Authenticated bootstrap evidence missing')
        binding = bindings.get('bootstrap', {})
        require(re.fullmatch('[1-9][0-9]*', binding.get('artifact_id', '')),
                'Missing bootstrap artifact identity')
        require(re.fullmatch('[0-9a-f]{64}', binding.get('artifact_digest', '')),
                'Missing or invalid bootstrap artifact digest')
        require(binding.get('manifest_sha256') == bootstrap_evidence['manifest_sha256'],
                'Bootstrap manifest binding changed')
        require(bootstrap_evidence['identity'] == context,
                'Bootstrap context changed before aggregation')
        bootstrap = {'artifact_id': binding['artifact_id'],
                     'artifact_digest': binding['artifact_digest'],
                     'manifest_sha256': bootstrap_evidence['manifest_sha256'],
                     'files': bootstrap_evidence['files']}
    except Exception as exc:
        errors.append('bootstrap: ' + str(exc))
    composition = {}
    try:
        composition = verify_composition_evidence(incoming / 'composition',
                                                  bindings.get('composition', {}), context)
    except Exception as exc:
        errors.append('composition: ' + str(exc))
    for lane in LANES:
        b = bindings.get(lane, {})
        if lane not in required:
            if b.get('result') != 'skipped': errors.append(lane + ': expected explicit checkpoint skip')
            continue
        if b.get('result') != 'success': errors.append(lane + ': job ' + str(b.get('result', 'missing')))
        try:
            require(re.fullmatch('[1-9][0-9]*', b.get('artifact_id', '')), 'Missing artifact identity')
            require(re.fullmatch('[0-9a-f]{64}', b.get('artifact_digest', '')),
                    'Missing or invalid artifact digest')
            obj = verify_bundle(incoming / lane, 'partition', context, b.get('sha256', ''))
            require(obj['lane'] == lane and all(evidence_allowed(n, lane) for n in obj['files']), 'Wrong evidence partition')
            require(lane == 'build' or (input_sha and obj['input_sha256'] == input_sha), 'Wrong or missing build input receipt')
            if lane == 'native-browser':
                if not re.fullmatch('[1-9][0-9]*', b.get('checkpoint_id', '')) or not re.fullmatch('[0-9a-f]{64}', b.get('checkpoint_digest', '')):
                    errors.append('native-browser: checkpoint upload identity is missing')
            require(isinstance(obj['steps'], dict) and set(obj['steps']) == STEP_KEYS[lane], 'Missing/extra step outcome')
            if obj['steps']['setup'] == 'success':
                require(package_source_evidence_names(lane) <= obj['files'].keys(),
                        'Successful setup package-source evidence is incomplete')
            if not all(v == 'success' for v in obj['steps'].values()): errors.append(lane + ': non-successful steps')
            fresh = {}
            for name, facts in obj['files'].items():
                require(folded_owners.get(name.casefold(), name) == name, 'Case-colliding evidence path')
                if name in owners:
                    require(name.startswith('qa/') and name[3:] in BUILD_QA and facts == owners[name][1]
                            and {lane, owners[name][0]} == {'build', 'native-browser'}, 'Evidence path collision')
                else:
                    fresh[name] = facts
            extract(incoming / lane / 'partition.zip', obj['files'], root, lambda n: n in fresh)
            owners.update({n: (lane, f) for n, f in fresh.items()})
            folded_owners.update({n.casefold(): n for n in fresh})
            if lane == 'build' and obj['steps'].get('bootstrap_guard') == 'success':
                guard = load(root / 'qa/bootstrap-source-guard.json')
                require(guard == {'complete': True, 'identity': context,
                                  'manifest_sha256': bootstrap_evidence['manifest_sha256'],
                                  'files': bootstrap_evidence['files'], 'git_guard': True},
                        'Build bootstrap source guard changed')
                require(re.fullmatch('[1-9][0-9]*', b.get('inputs_id', ''))
                        and re.fullmatch('[0-9a-f]{64}', b.get('inputs_artifact_digest', '')),
                        'Build input artifact identity is missing')
            accepted[lane] = {'artifact_id': b['artifact_id'],
                              'artifact_digest': b['artifact_digest'],
                              'manifest_sha256': b['sha256'], 'archive': obj['archive'],
                              'steps': obj['steps'], 'files': obj['files']}
        except Exception as exc:
            errors.append(lane + ': ' + str(exc))
    named = {}
    try:
        named = reports(root)
        want = set(expected['browser' if checkpoint_only else 'final'])
        missing = sorted(want - named.keys()); extra = sorted(named.keys() - want)
        if missing: errors.append('Missing reports: ' + ', '.join(missing))
        if extra: errors.append('Unexpected reports: ' + ', '.join(extra))
        if any(not r['passed'] for r in named.values()): errors.append('One or more named reports failed')
        if 'build' in accepted: dist_valid(root, context['ci_sha'])
    except Exception as exc:
        errors.append('Report/package validation: ' + str(exc))
    result = {'identity': context, 'mode': 'checkpoint' if checkpoint_only else 'full', 'complete': not errors,
              'full_partition_checks_passed': not errors and not checkpoint_only, 'errors': errors,
              'job_bindings': bindings, 'bootstrap_evidence': bootstrap,
              'composition_evidence': composition,
              'partitions': accepted, 'reports': named,
              'scope': 'Exact same-attempt partition assembly. Browser visual/diagnostic review and independent package comparison remain required. Missing/cancelled aggregate is incomplete.'}
    write(root / 'qa/parallel-acceptance.json', result)
    return result


def shipping_guard(root):
    subprocess.run(['git', 'diff', '--exit-code', 'HEAD', '--', 'site/'], cwd=root, check=True)
    require(not subprocess.check_output(['git', 'ls-files', '--others', '--exclude-standard', '--', 'site/'], cwd=root).strip(), 'Untracked shipping file')


def output(name, value):
    require(re.fullmatch('[a-z_][a-z0-9_]*', name) and '\n' not in value and '\r' not in value, 'Invalid job output')
    with open(os.environ['GITHUB_OUTPUT'], 'a', encoding='utf-8') as f: f.write(name + '=' + value + '\n')


def authenticated_bootstrap(authority):
    """Validate the in-memory authority supplied by the workflow's inline verifier."""
    require(isinstance(authority, dict) and set(authority) == {
        'identity', 'manifest_sha256', 'files', 'payloads'},
        'In-memory bootstrap authority missing')
    context = runtime_identity_matches(authority['identity'])
    require(re.fullmatch('[0-9a-f]{64}', authority['manifest_sha256']),
            'Invalid in-memory bootstrap digest')
    require(isinstance(authority['files'], dict)
            and set(authority['files']) == set(BOOTSTRAP_FILES)
            and isinstance(authority['payloads'], dict)
            and set(authority['payloads']) == set(BOOTSTRAP_FILES),
            'Invalid in-memory bootstrap membership')
    total = 0
    for name in BOOTSTRAP_FILES:
        data = authority['payloads'][name]
        facts = authority['files'][name]
        require(isinstance(data, bytes) and isinstance(facts, dict)
                and set(facts) == {'size', 'sha256'} and type(facts['size']) is int
                and facts['size'] == len(data) <= BOOTSTRAP_FILE_LIMIT
                and facts['sha256'] == hashlib.sha256(data).hexdigest(),
                'In-memory bootstrap content changed')
        total += len(data)
    require(total <= BOOTSTRAP_TOTAL_LIMIT, 'In-memory bootstrap exceeds bound')
    hash_fields = {
        '.github/workflows/application-tests.yml': 'workflow_sha256',
        'tools/acceptance_artifacts.py': 'helper_sha256',
        'tools/acceptance-reports.json': 'reports_sha256',
        'tools/acceptance-contract.json': 'contract_sha256',
    }
    require(all(authority['files'][name]['sha256'] == context[field]
                for name, field in hash_fields.items()),
            'In-memory protected-file identity changed')
    return authority


def bindings_from_environment():
    """Construct final bindings from separate bounded scalars, never interpolated JSON."""
    errors = []

    def field(name, pattern, required=False):
        value = os.environ.get(name, '')
        if not isinstance(value, str) or len(value) > 256 or ('\n' in value or '\r' in value):
            errors.append(name + ': invalid scalar')
            return ''
        if not value:
            if required:
                errors.append(name + ': missing scalar')
            return ''
        if re.fullmatch(pattern, value) is None:
            errors.append(name + ': invalid grammar')
            return ''
        return value

    result_pattern = r'success|failure|cancelled|skipped'
    identifier = r'[1-9][0-9]*'
    digest_pattern = r'[0-9a-f]{64}'
    bindings = {
        'bootstrap': {
            'artifact_id': field('CWP_BOOTSTRAP_ID', identifier, True),
            'artifact_digest': field('CWP_BOOTSTRAP_ARTIFACT_DIGEST', digest_pattern, True),
            'manifest_sha256': field('CWP_BOOTSTRAP_SHA256', digest_pattern, True),
        },
        'composition': {
            'result': field('CWP_COMPOSITION_RESULT', result_pattern, True),
            'artifact_id': field('CWP_COMPOSITION_ID', identifier),
            'artifact_digest': field('CWP_COMPOSITION_ARTIFACT_DIGEST', digest_pattern),
        },
        'build': {
            'result': field('CWP_BUILD_RESULT', result_pattern, True),
            'artifact_id': field('CWP_BUILD_ID', identifier),
            'artifact_digest': field('CWP_BUILD_ARTIFACT_DIGEST', digest_pattern),
            'sha256': field('CWP_BUILD_SHA256', digest_pattern),
            'input_sha256': field('CWP_INPUT_SHA256', digest_pattern),
            'inputs_id': field('CWP_INPUTS_ID', identifier),
            'inputs_artifact_digest': field('CWP_INPUTS_ARTIFACT_DIGEST', digest_pattern),
        },
        'native-browser': {
            'result': field('CWP_NATIVE_RESULT', result_pattern, True),
            'artifact_id': field('CWP_NATIVE_ID', identifier),
            'artifact_digest': field('CWP_NATIVE_ARTIFACT_DIGEST', digest_pattern),
            'sha256': field('CWP_NATIVE_SHA256', digest_pattern),
            'checkpoint_id': field('CWP_CHECKPOINT_ID', identifier),
            'checkpoint_digest': field('CWP_CHECKPOINT_DIGEST', digest_pattern),
        },
        'recovery': {
            'result': field('CWP_RECOVERY_RESULT', result_pattern, True),
            'artifact_id': field('CWP_RECOVERY_ID', identifier),
            'artifact_digest': field('CWP_RECOVERY_ARTIFACT_DIGEST', digest_pattern),
            'sha256': field('CWP_RECOVERY_SHA256', digest_pattern),
        },
        'apache': {
            'result': field('CWP_APACHE_RESULT', result_pattern, True),
            'artifact_id': field('CWP_APACHE_ID', identifier),
            'artifact_digest': field('CWP_APACHE_ARTIFACT_DIGEST', digest_pattern),
            'sha256': field('CWP_APACHE_SHA256', digest_pattern),
        },
    }
    return bindings, errors


def main():
    ap = argparse.ArgumentParser(); ap.add_argument('command', choices=[
        'create-bootstrap', 'guard-bootstrap', 'pack-inputs', 'receive', 'seal',
        'aggregate', 'guard'])
    ap.add_argument('--lane', choices=LANES); args = ap.parse_args()
    if args.command == 'guard': shipping_guard(ROOT); return
    if args.command == 'aggregate':
        authority = authenticated_bootstrap(BOOTSTRAP_AUTHORITY)
        workspace = Path(os.environ.get('GITHUB_WORKSPACE', ''))
        require(workspace.is_dir() and not workspace.is_symlink(),
                'Missing ordinary aggregation workspace')
        bindings, binding_errors = bindings_from_environment()
        checkpoint = os.environ.get('CWP_CHECKPOINT_ONLY', '')
        require(checkpoint in {'true', 'false'}, 'Invalid checkpoint selector')
        reports_data = strict_json_bytes(
            authority['payloads']['tools/acceptance-reports.json'], canonical_required=False)
        result = aggregate(workspace, authority['identity'], workspace / '.acceptance/incoming',
                           bindings, reports_data, checkpoint == 'true', authority,
                           binding_errors)
        if not result['complete']:
            raise SystemExit('Acceptance incomplete: ' + '; '.join(result['errors']))
        return
    context = identity()
    if args.command == 'create-bootstrap':
        output('sha256', create_bootstrap(ROOT, context, ROOT / '.acceptance/bootstrap'))
    elif args.command == 'guard-bootstrap':
        guard_bootstrap_sources(ROOT, context, ROOT / '.acceptance/bootstrap',
                                os.environ.get('CWP_BOOTSTRAP_SHA256', ''),
                                ROOT / 'qa/bootstrap-source-guard.json')
    elif args.command == 'pack-inputs': output('sha256', create_inputs(ROOT, context, ROOT / '.acceptance/inputs'))
    elif args.command == 'receive': receive_inputs(ROOT / '.acceptance/download', ROOT, context, os.environ.get('CWP_INPUT_SHA256', ''), args.lane)
    elif args.command == 'seal':
        receipt = ROOT / '.acceptance/input-receipt.json'
        input_sha = os.environ.get('CWP_INPUT_SHA256', '')
        if receipt.exists():
            saved = load(receipt)
            require(saved == {'identity': context, 'input_sha256': input_sha, 'lane': args.lane}, 'Receipt identity mismatch')
        output('sha256', seal(ROOT, context, ROOT / '.acceptance/partition', args.lane, json.loads(os.environ['CWP_STEP_OUTCOMES']), input_sha))


if __name__ == '__main__': main()
