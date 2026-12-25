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


def check_email_settings(browser):
    root = BASE + '/existing/admin/index.php'
    url = root + '?view=email'
    dashboard = root + '?view=dashboard'
    sql = "SELECT name,value FROM ci_settings WHERE name IN ('email_mode','smtp_host','smtp_user','smtp_password','email_configuration_generation') ORDER BY name"
    audit = "SELECT user_id,action,detail FROM ci_audit WHERE action IN ('email.configure','email.test') ORDER BY id"
    original = release_cases.db(sql)
    history = release_cases.db(audit)
    with requests.Session() as staff:
        response = submit(staff, root + '?view=login', 'login', {
            'email': 'website-staff@example.invalid', 'password': STAFF,
        })
        token = soup(response).select_one('input[name=csrf]')['value']
        denied = staff.post(url, data={'csrf': token, 'action': 'email_save', 'email_mode': 'disabled'}, timeout=15)
        check('Website-only staff cannot change the owner email configuration',
              denied.status_code == 403 and release_cases.db(sql) == original and release_cases.db(audit) == history)
    with requests.Session() as owner:
        submit(owner, root + '?view=login', 'login', {'email': 'owner@example.invalid', 'password': OWNER})
        denied = submit(owner, url, 'email_save', {'csrf': 'invalid', 'email_mode': 'disabled'})
        check('An invalid CSRF token leaves email settings and evidence unchanged',
              'session expired' in denied.text.lower()
              and release_cases.db(sql) == original and release_cases.db(audit) == history)
    context = browser.new_context(viewport={'width': 390, 'height': 844})
    try:
        page = context.new_page()
        page.goto(root + '?view=login')
        page.locator('[name=email]').fill('owner@example.invalid')
        page.locator('[name=password]').fill(OWNER)
        page.locator('form button').click()
        page.wait_for_url(dashboard)
        page.goto(url)
        form = page.locator('form:has(input[name=action][value=email_save])')
        form.locator('[name=email_mode]').select_option('disabled')
        form.locator('[name=smtp_host]').fill('relay.example.invalid')
        form.locator('[name=smtp_user]').fill('studio@example.invalid')
        password = 'Disposable settings fixture password'
        form.locator('[name=smtp_password]').fill(password)
        with page.expect_navigation(wait_until='load'):
            form.locator('button').click()
        saved = {row['name']: row['value'] for row in release_cases.db(sql)}
        generation = saved['email_configuration_generation']
        check('Owner save persists a new configuration and an encrypted password',
              saved['email_mode'] == 'disabled' and saved['smtp_host'] == 'relay.example.invalid'
              and saved['smtp_user'] == 'studio@example.invalid' and saved['smtp_password'] != password
              and bool(saved['smtp_password']) and re.fullmatch('[a-f0-9]{32}', generation) is not None
              and generation != next(row['value'] for row in original if row['name'] == 'email_configuration_generation'))
        check('The saved configuration is bound to the owner and transport without secrets',
              release_cases.db(audit) == history + [{'user_id': 1, 'action': 'email.configure',
                                                     'detail': 'Configuration ' + generation + '; transport disabled'}])
        page.reload()
        check('Reloaded email settings show the saved host without revealing the password',
              form.locator('[name=smtp_password]').input_value() == ''
              and form.locator('[name=smtp_host]').input_value() == 'relay.example.invalid'
              and password not in page.content())
        check('Delivery is disabled before the send-test refusal probe',
              form.locator('[name=email_mode]').input_value() == 'disabled'
              and release_cases.db("SELECT value FROM ci_settings WHERE name='email_mode'") == [{'value': 'disabled'}])
        with page.expect_navigation(wait_until='load'):
            page.locator('form:has(input[name=action][value=email_test]) button').click()
        check('Disabled delivery refuses the test and creates no acceptance evidence',
              'Select and save an email delivery method first.' in page.locator('main').inner_text()
              and release_cases.db(audit)[-1]['action'] == 'email.configure'
              and len(release_cases.db(audit)) == len(history) + 1)
        page.goto(dashboard)
        check('The dashboard does not accept an earlier configuration as current evidence',
              page.locator('.readiness-row').filter(has_text='Email transport test accepted').locator('.done').count() == 0
              and 'Accepted test retained' not in page.locator('.health-list').inner_text())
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
                    check_email_settings(browser)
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
