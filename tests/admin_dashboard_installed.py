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
from staff_cases import OWNER, STAFF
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


def check_populated_dashboard(browser):
    root = BASE + '/existing/admin/index.php'
    for owner, email, password in (
        (True, 'owner@example.invalid', OWNER),
        (False, 'website-staff@example.invalid', STAFF),
    ):
        context = browser.new_context(viewport={'width': 1440, 'height': 1000}, reduced_motion='reduce')
        try:
            page = context.new_page()
            page.goto(root + '?view=login')
            page.locator('[name=email]').fill(email)
            page.locator('[name=password]').fill(password)
            page.locator('form button').click()
            page.wait_for_url(root + '?view=dashboard')
            status = page.locator('.health-list').inner_text()
            if not owner:
                check('Website staff cannot see private client totals or pending reviews',
                      all(label not in status for label in ('Active clients', 'Active projects',
                                                           'Outstanding invoices', 'Pending client invitations'))
                      and page.get_by_text('Pending client reviews', exact=True).count() == 0)
                check('Website staff see exactly the three website setup items and no owner evidence',
                      page.locator('.launch-checklist .readiness-row strong').all_inner_texts()
                      == ['Business contact details', 'Published client work', 'Search indexing']
                      and 'Email transport' not in status and 'Configured; test not retained' not in status)
                continue
            check('Owner website metrics reflect the installed records',
                  page.locator('.metric-grid .metric strong').all_inner_texts() == ['3', '2', '5', '0'])
            check('Owner sees private project counts and pending design work',
                  'Active clients' in status and 'Active projects' in status
                  and page.get_by_text('Pending client reviews', exact=True).is_visible())
            check('Portfolio examples remain design concepts and do not satisfy the launch checklist',
                  page.locator('.admin-project-tile').count() == 3
                  and page.locator('.admin-project-tile').filter(has_text='Design concept').count() == 3
                  and page.locator('.readiness-row.done').filter(has_text='Published client work').count() == 0)
            conversations = page.locator('section').filter(
                has=page.get_by_role('heading', name='Recent conversations', exact=True))
            rows = conversations.locator('.recent-row')
            check('Only the conversation summaries appear on the dashboard',
                  rows.locator('strong').all_inner_texts()
                  == ['Cypress Garden Studio', 'Canal Street Books', 'Reed & Finch']
                  and 'Private planning notes' not in page.locator('main').text_content())
            for width in (1440, 1024, 390, 320):
                page.set_viewport_size({'width': width, 'height': 900})
                page.locator('.admin-project-tile').last.scroll_into_view_if_needed()
                page.locator('.admin-project-tile').first.scroll_into_view_if_needed()
                page.evaluate("() => Promise.all([...document.querySelectorAll('.admin-project-tile img')].map(img => img.decode()))")
                check(f'Populated dashboard fits {width} with three loaded project covers',
                      page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
                      and page.locator('.admin-project-tile img').evaluate_all(
                          'images => images.length === 3 && images.every(img => img.naturalWidth > 0)'))
                page.evaluate('() => window.scrollTo(0, 0)')
                page.screenshot(path=str(QA / f'Populated-{width}.png'), full_page=True)
            with page.expect_navigation(wait_until='load'):
                rows.first.click()
            check('The conversation links to inquiry number three', page.url == root + '?view=lead&id=3')
            check('The newest conversation opens its own saved inquiry',
                  'Cypress Garden Studio' in page.locator('main').inner_text()
                  and page.locator('textarea[name=notes]').input_value() == 'Private planning notes')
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
                    check_populated_dashboard(browser)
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
