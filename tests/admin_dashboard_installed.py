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


def check_mail_workspace(browser):
    root = BASE + '/existing/admin/index.php'
    library = root + '?view=mail-accounts'
    account = root + '?view=mail-account'
    with requests.Session() as owner:
        submit(owner, root+'?view=login', 'login', {'email': 'owner@example.invalid', 'password': OWNER})
        for action in ('mail_accounts_setup', 'mail_inbox_setup', 'mail_message_setup'):
            submit(owner, library, action, {'current_password': OWNER})
        submit(owner, root+'?view=mail-drafts', 'mail_drafts_setup')
        form = soup(owner.get(account, timeout=15)).select_one('[data-mail-account-editor]')
        fields = form_data(form)
        fields.update({'label': 'Studio mailbox', 'address': 'studio@example.invalid',
                       'imap_host': 'imap.example.invalid', 'imap_port': '993', 'imap_encryption': 'ssl',
                       'imap_username': 'fixture-incoming', 'smtp_host': 'smtp.example.invalid',
                       'smtp_port': '587', 'smtp_encryption': 'starttls', 'smtp_username': 'fixture-outgoing',
                       'imap_password': 'Synthetic incoming secret', 'smtp_password': 'Synthetic outgoing secret',
                       'enabled': '1', 'current_password': OWNER})
        owner.post(account, data=fields, timeout=15)
        record = release_cases.db("SELECT id,revision FROM ci_mail_accounts WHERE label='Studio mailbox'")[0]
        aid = record['id']
        detail = account + '&account_id=' + aid
        csrf = soup(owner.get(detail, timeout=15)).select_one('input[name=csrf]')['value']
        owner.post(detail, data={'csrf': csrf, 'action': 'mail_accounts_grant', 'account_id': aid,
                  'revision': '0', 'user_id': '1', 'can_read': '1', 'can_send': '1',
                  'enabled': '1', 'days': '0', 'current_password': OWNER}, timeout=15)
        check('Mailbox setup retains only local metadata and the assigned account',
              'Studio mailbox' in owner.get(root+'?view=mailboxes', timeout=15).text
              and not release_cases.db('SELECT * FROM ci_mail_message_reads'))
    context = browser.new_context(viewport={'width': 1440, 'height': 900})
    external = []
    def guard(route):
        if route.request.url.startswith(BASE + '/'):
            route.continue_()
        else:
            external.append(route.request.url)
            route.abort()
    context.route('**/*', guard)
    try:
        page = context.new_page()
        page.goto(root + '?view=login')
        page.locator('[name=email]').fill('owner@example.invalid')
        page.locator('[name=password]').fill(OWNER)
        page.locator('form button').click()
        page.wait_for_url(root + '?view=dashboard')
        page.goto(root + '?view=mail-draft&account_id=' + aid)
        editor = page.locator('[data-mail-draft-editor]')
        editor.locator('[name=to]').fill('review@example.invalid')
        editor.locator('[name=subject]').fill('Project schedule')
        editor.locator('[name=body]').fill('The first review is ready.')
        with page.expect_navigation(wait_until='load'):
            editor.locator('button[value=mail_drafts_save]').click()
        saved = release_cases.db("SELECT id,owner_id,subject FROM ci_mail_drafts")
        check('One private draft persists for the owner', len(saved) == 1 and saved[0]['owner_id'] == 1
              and saved[0]['subject'] == 'Project schedule')
        for view in ('mail-accounts', 'mailboxes', 'mail-drafts', 'mail-message'):
            route = root + '?view=' + view
            if view == 'mail-drafts':
                route += '&account_id=' + aid
            if view == 'mail-message':
                route += '&account_id=' + aid + '&revision=' + str(record['revision']) + '&uidvalidity=1234&uid=82&folder=INBOX'
            page.goto(route)
            check('Mail workspace renders '+view,
                  ('Project schedule' if view == 'mail-drafts' else 'Studio mailbox') in page.locator('main').inner_text()
                  and 'Synthetic incoming secret' not in page.content() and 'Synthetic outgoing secret' not in page.content())
            if view == 'mail-message':
                check('Message form binds the exact route without loading mail',
                      page.locator('[data-message-read] [name=uid]').input_value() == '82'
                      and page.locator('[data-message-read] [name=account_id]').input_value() == aid)
            for width in (1440, 390, 320):
                page.set_viewport_size({'width': width, 'height': 900})
                page.evaluate('''async () => {
                    await document.fonts.ready;
                    await Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity)
                        .map(a => a.finished.catch(() => {})));
                    window.scrollTo(0, 0);
                }''')
                page.screenshot(path=str(QA / f'{view}-{width}.png'), full_page=True)
                bounds = page.evaluate('''() => ({
                    width: innerWidth, scroll: document.documentElement.scrollWidth,
                    tables: [...document.querySelectorAll('main .table-wrap')].map(t => [t.clientWidth, t.scrollWidth]),
                    offenders: [...document.querySelectorAll('body *')]
                        .filter(e => e.getBoundingClientRect().right > innerWidth + 1)
                        .slice(0, 8).map(e => [e.tagName, e.id, e.className, e.getBoundingClientRect().right])
                })''')
                fits = bounds['scroll'] <= width + 1 and all(size <= visible + 1 for visible, size in bounds['tables'])
                check(f'{view} fits {width}' + ('' if fits else ' ' + str(bounds)), fits)
                if width < 900 and view != 'mail-message':
                    check(f'{view} shows mobile field labels at {width}', page.evaluate('''() => {
                        const cells = [...document.querySelectorAll('main .table-wrap tbody td')];
                        return cells.length > 0 && cells.every(cell =>
                            cell.dataset.label && getComputedStyle(cell, '::before').content === JSON.stringify(cell.dataset.label));
                    }'''))
        check('Browsing does not retrieve or send a message', not external
              and not release_cases.db('SELECT * FROM ci_mail_message_reads'))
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
                    check_mail_workspace(browser)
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
