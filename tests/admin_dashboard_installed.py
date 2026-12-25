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


def check_client_permissions(browser):
    root = BASE + '/existing/admin/index.php'
    clients = root + '?view=studio-clients'
    context = browser.new_context(viewport={'width': 1440, 'height': 900})
    try:
        page = context.new_page()
        page.goto(root + '?view=login')
        page.locator('[name=email]').fill('owner@example.invalid')
        page.locator('[name=password]').fill(OWNER)
        page.locator('form button').click()
        page.wait_for_url(root + '?view=dashboard')
        page.goto(clients + '&new_client=1')
        form = page.locator('form:has(input[name=action][value=studio_client])')
        form.locator('[name=name]').fill('River_100% Studio')
        form.locator('[name=email]').fill('river@example.invalid')
        with page.expect_navigation(wait_until='load'):
            form.locator('button[type=submit],button:not([type])').first.click()
        client_id = release_cases.db("SELECT id FROM ci_studio_clients WHERE email='river@example.invalid'")[0]['id']
        page.goto(clients + '&client=' + str(client_id))
        filters = page.locator('[data-client-filters]')
        filters.locator('[name=q]').fill('_100%')
        filters.locator('[name=status]').select_option('active')
        with page.expect_navigation(wait_until='load'):
            filters.locator('button').click()
        check('Client search retains the literal query and status', page.locator('[data-client-card]').count() == 1
              and filters.locator('[name=q]').input_value() == '_100%'
              and filters.locator('[name=status]').input_value() == 'active')
        card = page.locator('[data-client-card]')
        if not card.evaluate('node => node.open'):
            card.locator(':scope > summary').click()
        card.get_by_text('Add a contact for River_100% Studio', exact=True).click()
        group = card.get_by_role('group', name='New contact permissions for River_100% Studio')
        check('New contact permissions start unselected', group.locator('[name="perms[]"]').count() == 3
              and group.locator('input:checked').count() == 0)
        form = card.locator('form:has(input[name=action][value=studio_contact])')
        form.locator('[name=name]').fill('Jordan & Reed')
        form.locator('[name=email]').fill('jordan@example.invalid')
        group.locator('[value=projects]').check()
        with page.expect_navigation(wait_until='load'):
            form.get_by_role('button', name='Create a contact').click()
        rows = release_cases.db("SELECT client_id,permissions FROM ci_studio_contacts WHERE email='jordan@example.invalid'")
        check('Contact save retains only the selected project permission',
              len(rows) == 1 and rows[0]['client_id'] == client_id and json.loads(rows[0]['permissions']) == ['projects'])
        page.goto(clients + '&client=' + str(client_id))
        saved = page.get_by_role('group', name='Permissions for Jordan & Reed')
        check('Stored contact permissions remain scoped after reload',
              saved.locator('[value=projects]').is_checked() and saved.locator('input:checked').count() == 1)
        for width in (1440, 390, 320):
            page.set_viewport_size({'width': width, 'height': 900})
            page.evaluate('''async () => {
                await document.fonts.ready;
                await Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity)
                    .map(a => a.finished.catch(() => {})));
            }''')
            page.screenshot(path=str(QA / f'Clients-{width}.png'), full_page=True)
            bounds = page.evaluate('''() => {
                const region = document.querySelector('[data-client-table]');
                const group = document.querySelector('[data-client-card] fieldset');
                return {
                    width: innerWidth, scroll: document.documentElement.scrollWidth,
                    table: [region.clientWidth, region.scrollWidth],
                    group: [group.clientWidth, group.scrollWidth],
                    offenders: [...document.querySelectorAll('body *')]
                        .filter(node => node.getBoundingClientRect().right > innerWidth + 1)
                        .slice(0, 8).map(node => [node.tagName, node.id, node.className, node.getBoundingClientRect().right])
                };
            }''')
            fits = bounds['scroll'] <= width + 1 and all(
                bounds[key][1] <= bounds[key][0] + 1 for key in ('table', 'group'))
            check(f'Client workspace fits {width}' + ('' if fits else ' ' + str(bounds)), fits)
            if width < 900:
                check(f'Client fields are labelled at {width}', page.locator('[data-client-table]').evaluate('''region => {
                    const headers = [...region.querySelectorAll('thead th')].map(th => th.textContent.trim());
                    const cells = [...region.querySelectorAll('tbody td')];
                    return cells.length > 0 && cells.every((cell, i) => cell.dataset.label === headers[i % headers.length]
                        && getComputedStyle(cell, '::before').content === JSON.stringify(cell.dataset.label));
                }'''))
    finally:
        context.close()


def check_project_workspace(browser):
    root = BASE + '/existing/admin/index.php'
    clients = root + '?view=studio-clients'
    context = browser.new_context(viewport={'width': 1440, 'height': 900})
    try:
        page = context.new_page()
        page.goto(root + '?view=login')
        page.locator('[name=email]').fill('owner@example.invalid')
        page.locator('[name=password]').fill(OWNER)
        page.locator('form button').click()
        page.wait_for_url(root + '?view=dashboard')
        page.goto(clients + '&new_project=1')
        form = page.locator('#add-project form:has(input[name=action][value=studio_job])')
        client_id = release_cases.db("SELECT id FROM ci_studio_clients WHERE email='river@example.invalid'")[0]['id']
        form.locator('[name=client_id]').select_option(str(client_id))
        form.locator('[name=title]').fill('River Studio portfolio')
        form.locator('[name=stage]').select_option('design')
        form.locator('[name=summary]').fill('Review the first design direction.')
        form.locator('[name=milestones]').fill('Initial design review')
        with page.expect_navigation(wait_until='load'):
            form.get_by_role('button', name='Create project').click()
        job = release_cases.db("SELECT id,client_id,stage FROM ci_studio_jobs WHERE title='River Studio portfolio'")[0]
        check('Project retains the selected client and stage', job['client_id'] == client_id and job['stage'] == 'design')
        summary = page.locator('[data-project-summary]')
        check('Project summary matches the stored identity', 'River Studio portfolio' in summary.inner_text()
              and 'River_100% Studio' in summary.inner_text() and 'Design' in summary.inner_text())
        totals = page.get_by_role('group', name='Project record totals')
        check('New project totals are empty', totals.locator('.metric strong').all_text_contents() == ['0'] * 4)
        message = page.locator('[data-project-conversation] form:has(input[name=action][value=studio_message])')
        message.locator('[name=body]').fill('The design review is ready.')
        with page.expect_navigation(wait_until='load'):
            message.locator('button').click()
        check('New project message survives reload and updates its total',
              len(release_cases.db('SELECT id FROM ci_studio_messages WHERE job_id=?', [job['id']])) == 1
              and totals.locator('.metric strong').all_text_contents() == ['0', '1', '0', '0'])
        for width in (1440, 390, 320):
            page.set_viewport_size({'width': width, 'height': 900})
            page.evaluate('''async () => {
                await document.fonts.ready;
                await Promise.all(document.getAnimations().filter(a => a.effect.getTiming().iterations !== Infinity)
                    .map(a => a.finished.catch(() => {})));
                window.scrollTo(0, 0);
            }''')
            page.screenshot(path=str(QA / f'Project-{width}.png'), full_page=True)
            check(f'Project workspace fits {width}', page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
        page.get_by_role('link', name='Back to clients').click()
        check('Client workspace links back to the saved project',
              page.locator('[data-client-card] a[href*="view=studio-job"]').count() == 1)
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
                    check_client_permissions(browser)
                    check_project_workspace(browser)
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
