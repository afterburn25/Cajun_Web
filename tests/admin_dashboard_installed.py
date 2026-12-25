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


def check_queues(browser):
    root = BASE + '/existing/admin/index.php'
    owner = requests.Session()
    submit(owner, root + '?view=login', 'login', {'email': 'owner@example.invalid', 'password': OWNER})
    submit(owner, root + '?view=tickets', 'tickets_setup', {'confirm': '1'})
    submit(owner, root + '?view=mail-templates', 'mail_templates_setup', {'current_password': OWNER})
    release_cases.chosen_form(owner, root + '?view=studio-clients', 'studio_client', 'id', 0,
                              {'name': 'River Studio', 'email': 'studio@example.invalid'})
    client = release_cases.db("SELECT id FROM ci_studio_clients WHERE email='studio@example.invalid'")[0]['id']
    submit(owner, root + '?view=ticket-new&client=' + str(client), 'tickets_create',
           {'subject': 'Portfolio revision', 'body': 'Please review the new portfolio.'})
    editor = root + '?view=mail-template'
    fields = form_data(soup(owner.get(editor, timeout=15)).select_one('[data-template-editor]'))
    fields.update({'action': 'mail_templates_create', 'name': 'Welcome_100%', 'subject': 'Welcome to the studio',
                   'body': 'Welcome to your project.', 'visibility': 'personal'})
    owner.post(editor, data=fields, timeout=15)
    check('Saved queue and draft persisted', len(release_cases.db('SELECT id FROM ci_support_tickets')) == 1
          and len(release_cases.db("SELECT id FROM ci_mail_templates WHERE status='draft'")) == 1)
    context = browser.new_context(viewport={'width': 1440, 'height': 900})
    try:
        page = context.new_page()
        page.goto(root + '?view=login')
        page.locator('[name=email]').fill('owner@example.invalid')
        page.locator('[name=password]').fill(OWNER)
        page.locator('form button').click()
        page.wait_for_url(root + '?view=dashboard')
        for view, caption, title, status in [
                ('tickets', 'ticket-queue-title', 'Portfolio revision', 'open'),
                ('mail-templates', 'email-template-list-caption', 'Welcome_100%', 'draft')]:
            page.goto(root + '?view=' + view)
            filters = page.locator('form.filter-form')
            filters.locator('[name=status]').select_option(status)
            if view == 'mail-templates':
                filters.locator('[name=search]').fill('_100%')
            filters.locator('button').click()
            table = page.locator('[aria-labelledby="' + caption + '"]')
            check(view + ' shows the matching saved item', table.locator('tbody tr').count() == 1
                  and title in table.inner_text() and filters.locator('[name=status]').input_value() == status)
            for width in (1440, 390, 320):
                page.set_viewport_size({'width': width, 'height': 900})
                page.evaluate('''async () => {
                    await document.fonts.ready;
                    await Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity)
                        .map(a => a.finished.catch(() => {})));
                }''')
                page.screenshot(path=str(QA / f'{view}-{width}.png'), full_page=True)
                check(f'{view} fits {width}', page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
                      and table.evaluate('''region => region.scrollWidth <= region.clientWidth + 1 &&
                          [...region.querySelectorAll('td, a')].every(cell => cell.scrollWidth <= cell.clientWidth + 1)'''))
            table.locator('a.row-link').click()
            check(view + ' opens the saved record', title in page.locator('main').inner_text()
                  or title in page.locator('[name=name]').evaluate_all('fields => fields.map(field => field.value)'))
            page.set_viewport_size({'width': 1440, 'height': 900})
    finally:
        context.close()
        owner.close()


def main():
    QA.mkdir(parents=True, exist_ok=True)
    prepare_installation()
    php = os.environ.get('PHP_BINARY') or shutil.which('php8.3') or shutil.which('php')
    if not php:
        raise RuntimeError('PHP runtime is unavailable.')
    release_cases.ROOT = ROOT
    release_cases.php = php
    release_cases.soup = soup
    release_cases.form_data = form_data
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
                    check_queues(browser)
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
