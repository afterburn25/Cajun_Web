#!/usr/bin/env python3
"""Real installed HTTP and Chromium acceptance for the administration dashboard."""
import json
import os
import re
import shutil
import subprocess
import time
from pathlib import Path
from urllib.parse import urljoin

import requests
from bs4 import BeautifulSoup
from playwright.sync_api import sync_playwright

from admin_dashboard_cases import run_browser
from staff_cases import OWNER
import release_cases

ROOT = Path(__file__).resolve().parents[1]
BASE = 'http://127.0.0.1:8091'
WEB_ROOT = (ROOT / 'test-runtime' / 'web').resolve()
INSTALLED = (WEB_ROOT / 'existing').resolve()
QA = ROOT / 'qa' / 'admin-dashboard-installed'
CHECKS = []


def check(name, condition):
    passed = bool(condition)
    CHECKS.append({'name': name, 'passed': passed})
    if not passed:
        raise AssertionError(name)


def soup(response):
    return BeautifulSoup(response.text, 'html.parser')


def form_data(form):
    data = {}
    for node in form.select('input[name],textarea[name],select[name]'):
        if node.get('type') in ('file', 'submit', 'button'):
            continue
        if node.get('type') in ('checkbox', 'radio') and not node.has_attr('checked'):
            continue
        if node.name == 'textarea':
            value = node.text
        elif node.name == 'select':
            option = node.select_one('option[selected]') or node.select_one('option')
            value = option.get('value', option.text) if option else ''
        else:
            value = node.get('value', '')
        data[node['name']] = value
    return data


def submit(session, url, action, overrides=None, files=None):
    response = session.get(url, timeout=15)
    form = None
    for candidate in soup(response).select('form'):
        marker = candidate.select_one('input[name=action]')
        if marker and marker.get('value') == action:
            form = candidate
            break
    if form is None:
        raise AssertionError('Form missing ' + action + ' at ' + response.url)
    data = form_data(form)
    data.update(overrides or {})
    return session.post(urljoin(url, form.get('action') or url), data=data, files=files, timeout=25)


def prepare_installation():
    if INSTALLED.parent != WEB_ROOT:
        raise RuntimeError('Refusing unsafe dashboard fixture path.')
    if INSTALLED.exists():
        shutil.rmtree(INSTALLED)
    WEB_ROOT.mkdir(parents=True, exist_ok=True)
    shutil.copytree(ROOT / 'site', INSTALLED)
    shutil.copyfile(ROOT / 'test-runtime' / 'config-fixture.php', INSTALLED / 'config.php')


def check_content_history(browser):
    root = BASE + '/existing/admin/index.php'
    content = root + '?view=studio-content'
    history = root + '?view=studio-history'
    context = browser.new_context(viewport={'width': 1440, 'height': 900})
    try:
        page = context.new_page()
        page.goto(root + '?view=login')
        page.locator('[name=email]').fill('owner@example.invalid')
        page.locator('[name=password]').fill(OWNER)
        page.locator('form button').click()
        page.wait_for_url(root + '?view=dashboard')
        page.goto(content)
        table = page.locator('[aria-labelledby="content-sections-title"][role=region]')
        check('Three content sections link to their editors', table.locator('tbody tr').count() == 3
              and table.locator('a.row-link').count() == 3)
        table.get_by_role('link', name='Open editor: Homepage introduction').click()
        check('Content link reaches its own editor', page.url.endswith('#content-growth-intro'))
        form = page.locator('#content-growth-intro form')
        value = form.locator('[name=value]')
        intro = 'Welcome to River Studio.'
        changed = 'New work from River Studio.'
        for text in (intro, changed):
            value.fill(text)
            with page.expect_navigation(wait_until='load'):
                form.get_by_role('button', name='Save this section').click()
            check('Saved introduction persists '+text, value.input_value() == text
                  and release_cases.db("SELECT value FROM ci_settings WHERE name='growth_intro'")[0]['value'] == text)
        for width in (1440, 390, 320):
            page.set_viewport_size({'width': width, 'height': 900})
            page.evaluate('''async () => {
                await document.fonts.ready;
                await Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity)
                    .map(a => a.finished.catch(() => {})));
                window.scrollTo(0, 0);
            }''')
            page.screenshot(path=str(QA / f'Content-{width}.png'), full_page=True)
            check(f'All section links fit {width}', table.evaluate('''region => {
                const box = region.getBoundingClientRect();
                return region.scrollWidth <= region.clientWidth + 1 &&
                    [...region.querySelectorAll('a.row-link')].every(link => {
                        const rect = link.getBoundingClientRect();
                        return rect.width > 0 && rect.left >= box.left - 1 && rect.right <= box.right + 1;
                    });
            }'''))
            check(f'Content editor fits {width}', page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
        page.goto(history)
        revisions = page.locator('article.workspace-card')
        check('History shows both saved revisions', revisions.count() == 2)
        restore = revisions.first.locator('form')
        check('Restore requires an unchecked confirmation', not restore.locator('[name=confirm]').is_checked())
        for width in (1440, 390, 320):
            page.set_viewport_size({'width': width, 'height': 900})
            page.screenshot(path=str(QA / f'History-{width}.png'), full_page=True)
            check(f'Content history fits {width}', page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
        restore.locator('[name=confirm]').check()
        with page.expect_navigation(wait_until='load'):
            restore.locator('button[type=submit]').click()
        records = release_cases.db("SELECT old_value,new_value FROM ci_studio_revisions WHERE setting_name='growth_intro' ORDER BY id")
        check('Confirmed restore appends a revision and retains both originals', len(records) == 3
              and [row['new_value'] for row in records] == [intro, changed, intro]
              and records[-1]['old_value'] == changed and revisions.count() == 3)
        page.goto(content)
        check('Restored content survives reload', value.input_value() == intro)
    finally:
        context.close()


def main():
    QA.mkdir(parents=True, exist_ok=True)
    prepare_installation()
    php = os.environ.get('PHP_BINARY') or shutil.which('php8.3') or shutil.which('php')
    if not php:
        raise RuntimeError('PHP runtime is unavailable.')
    release_cases.ROOT = ROOT
    release_cases.php = php
    log_path = QA / 'http-server.log'
    error = None
    with log_path.open('w', encoding='utf-8') as log:
        process = subprocess.Popen(
            [php, '-S', '127.0.0.1:8091', '-t', str(WEB_ROOT)],
            cwd=ROOT,
            stdout=log,
            stderr=log,
        )
        try:
            for _ in range(60):
                try:
                    if requests.get(BASE + '/existing/', timeout=1).status_code:
                        break
                except requests.RequestException:
                    time.sleep(0.2)
            else:
                raise RuntimeError('Installed dashboard server did not become ready.')
            with sync_playwright() as playwright:
                browser = playwright.chromium.launch(headless=True)
                try:
                    run_browser({
                        'BASE': BASE,
                        'QA': QA,
                        'check': check,
                        'submit': submit,
                    }, browser)
                    check_content_history(browser)
                finally:
                    browser.close()
        except Exception as exception:
            error = repr(exception)
        finally:
            process.terminate()
            process.wait(timeout=10)
    diagnostics = re.findall(
        r'^.*PHP (?:Warning|Fatal error|Parse error|Deprecated|Notice):.*$',
        log_path.read_text(encoding='utf-8', errors='replace'),
        re.MULTILINE,
    )
    (QA / 'php-diagnostics.json').write_text(json.dumps(diagnostics, indent=2) + '\n', encoding='utf-8')
    diagnostics_ok = not diagnostics
    CHECKS.append({
        'name': 'Installed dashboard server has no PHP runtime diagnostics',
        'passed': diagnostics_ok,
    })
    if error is None and not diagnostics_ok:
        error = 'Installed dashboard server emitted PHP diagnostics.'
    report = {
        'transport': 'real loopback HTTP, exact installed application source, native database, Chromium',
        'passed': error is None and not diagnostics,
        'failure': error,
        'checks': CHECKS,
    }
    (QA / 'installed-results.json').write_text(json.dumps(report, indent=2) + '\n', encoding='utf-8')
    for item in CHECKS:
        print(('PASS ' if item['passed'] else 'FAIL ') + item['name'])
    if error:
        raise SystemExit(error)
    print('Installed dashboard checks:', len(CHECKS), 'passed')


if __name__ == '__main__':
    main()
