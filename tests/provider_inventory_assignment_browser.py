"""Exercise the packaged owner UI against the populated synthetic upgrade database."""
import hashlib
import http.client
import json
import os
from pathlib import Path
import secrets
import subprocess
import tempfile
import time
from urllib.parse import urlsplit
import zipfile

from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[1]
ADMIN = 'http://127.0.0.1:8091/existing/admin/index.php?view='
SERVICES = ADMIN + 'provider-settings&section=services'
OUT = ROOT / 'qa'
checks = []


def check(label, passed):
    if not passed:
        raise AssertionError(label)
    checks.append(label)


def install(dest):
    archive, = (ROOT / 'dist').glob('*-COMPLETE-UPLOAD.zip')
    manifest = json.loads(archive.with_suffix('.manifest.json').read_bytes())
    digest = hashlib.sha256(archive.read_bytes()).hexdigest()
    head = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=ROOT, text=True).strip()
    check('Archive matches checkout and manifest', manifest['source_commit'] == head and
          digest == manifest['sha256'])
    with zipfile.ZipFile(archive) as package:
        for name in package.namelist():
            if ('\\' in name or ':' in name or '..' in name.split('/') or name.startswith('/')
                    or package.read(name) != (ROOT / 'site' / name).read_bytes()):
                raise ValueError('Unexpected upload entry')
        package.extractall(dest)
    (dest / 'config.php').write_text("""<?php
return ['site_url'=>'http://127.0.0.1:8091/existing',
 'storage'=>realpath(dirname(__DIR__,3).'/provider-upgrade-pciu_'),
 'key'=>str_repeat('synthetic-upgrade-',4),
 'db'=>['host'=>'127.0.0.1','port'=>(int)getenv('CWP_TEST_PORT'),'name'=>'cwp_test',
 'user'=>'cwp_test','pass'=>getenv('CWP_TEST_PASSWORD'),'prefix'=>'pciu_']];
""")
    (dest / '.installed.php').write_text('<?php exit; ?>synthetic fixture')
    return {'source': head, 'sha256': digest, 'checks': checks}


def browse(browser, width):
    errors = []
    context = browser.new_context(viewport={'width': width, 'height': 850}, service_workers='block')

    def restrict(route):
        url = urlsplit(route.request.url)
        if url.scheme == 'http' and url.netloc == '127.0.0.1:8091':
            route.continue_()
        else:
            errors.append('offsite')
            route.abort()

    context.route('**/*', restrict)
    page = context.new_page()
    page.set_default_timeout(8000)
    page.set_default_navigation_timeout(30000)
    page.on('pageerror', lambda err: errors.append('javascript'))
    page.on('response', lambda response: errors.append('server') if response.status >= 500 else None)
    check(f'{width} installed login', page.goto(ADMIN + 'login').status == 200)
    form = page.locator('form').filter(has=page.locator('[name="action"][value="login"]'))
    form.locator('[name="email"]').fill('upgrade@example.invalid')
    form.locator('[name="password"]').fill('Synthetic upgrade owner passphrase')
    with page.expect_navigation():
        form.locator('button[type="submit"],button:not([type])').first.click()
    check(f'{width} owner authenticated', 'view=login' not in page.url)
    check(f'{width} provider workspace', page.goto(SERVICES).status == 200)
    package = page.locator('#provider-package-history')
    domain = page.locator('#provider-domain-history')

    def follow(name):
        link = page.get_by_role('link', name=name, exact=True)
        link.focus()
        with page.expect_navigation():
            link.press('Enter')

    for section in (package, domain):
        check(f'{width} bounded history', section.locator('[data-assignment-event]').count() == 20)
    check(f'{width} newest links', 'package #7041' in package.inner_text()
          and 'archive-41.example' in domain.inner_text())
    follow('Older package links')
    follow('Older domain links')
    check(f'{width} independent paging', 'package #7021' in package.inner_text()
          and 'archive-21.example' in domain.inner_text())
    check(f'{width} controls fit', page.locator('[id^="provider-"][id$="-history"] nav a').evaluate_all(
        '(links) => links.length > 0 && links.every(a => a.getBoundingClientRect().right <= innerWidth + 1)'))
    check(f'{width} legible activity', 'Linked package #7021' in package.inner_text()
          and 'Linked archive-21.example' in domain.inner_text())
    older = package.get_by_role('link', name='Older package links')
    older.focus()
    older.evaluate("a => a.scrollIntoView({block: 'center', behavior: 'instant'})")
    page.screenshot(path=OUT / f'provider-assignments-{width}.png')
    follow('Older domain links')
    check(f'{width} final page', 'archive-1.example' in domain.inner_text()
          and 'Older domain links' not in domain.inner_text() and 'package #7021' in package.inner_text())
    follow('Newer domain links')
    follow('Latest package links')
    check(f'{width} return navigation', 'package #7041' in package.inner_text()
          and 'archive-21.example' in domain.inner_text())
    page.goto(SERVICES + '&package_page[]=2&domain_page=99999')
    check(f'{width} invalid or empty pages', 'package #7041' in package.inner_text()
          and 'No assignments on this page.' in domain.inner_text())
    follow('Latest domain links')
    check(f'{width} restored latest', 'archive-41.example' in domain.inner_text())
    check(f'{width} clean diagnostics', not errors)
    context.close()


def run(web):
    token = secrets.token_hex(16)
    (web / 'ready.txt').write_text(token)
    php = ['php', '-d', 'disable_functions=curl_exec,curl_multi_exec,fsockopen,pfsockopen,'
           'stream_socket_client,mail,exec,shell_exec,system,passthru,popen,proc_open',
           '-S', '127.0.0.1:8091', '-t', web.relative_to(ROOT).as_posix()]
    if os.name == 'nt':
        proc = subprocess.Popen(php, cwd=ROOT, stderr=subprocess.DEVNULL)
    else:
        container = subprocess.check_output([
            'docker', 'run', '--rm', '-d', '--network', 'host', '--user', f'{os.getuid()}:{os.getgid()}',
            '-v', f'{ROOT}:/workspace:ro', '-v', f'{ROOT}/test-runtime:/workspace/test-runtime',
            '-e', 'CWP_TEST_PORT', '-e', 'CWP_TEST_PASSWORD', 'cwp-inventory-test', *php
        ], text=True).strip()
    try:
        for _ in range(40):
            conn = http.client.HTTPConnection('127.0.0.1', 8091, timeout=1)
            try:
                conn.request('GET', '/ready.txt')
                if conn.getresponse().read() == token.encode():
                    break
            except OSError:
                pass
            finally:
                conn.close()
            time.sleep(.25)
        else:
            raise RuntimeError('Loopback fixture did not start')
        with sync_playwright() as p:
            browser = p.chromium.launch()
            for width in (1360, 390):
                browse(browser, width)
            browser.close()
    finally:
        if os.name == 'nt':
            proc.terminate()
            proc.wait(timeout=10)
        else:
            subprocess.run(['docker', 'stop', '-t', '2', container], check=True)


if __name__ == '__main__':
    if (os.environ.get('CWP_TEST_HOST') != '127.0.0.1' or os.environ.get('CWP_TEST_DATABASE') != 'cwp_test'
            or os.environ.get('CWP_TEST_USER') != 'cwp_test' or not os.environ.get('CWP_TEST_PASSWORD')
            or not 0 < int(os.environ['CWP_TEST_PORT']) <= 65535
            or not (ROOT / 'test-runtime/provider-upgrade-pciu_').is_dir()):
        raise SystemExit('Requires isolated upgrade fixture')
    with tempfile.TemporaryDirectory(dir=ROOT / 'test-runtime') as workdir:
        webroot = Path(workdir) / 'web'
        evidence = install(webroot / 'existing')
        run(webroot)
        (OUT / 'provider-inventory-assignment-results.json').write_text(json.dumps(evidence, indent=2))
        print(f'PASS: {len(checks)} installed owner checks')
