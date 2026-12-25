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


def check_pipeline_upgrade(page, root):
    upgrade = root + '?view=studio-upgrade'
    marker = 'pipeline_schema_version'
    marker_sql = "SELECT value FROM ci_settings WHERE name='pipeline_schema_version'"
    table_sql = "SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='ci_lead_stage_history'"
    inquiry_sql = 'SELECT id,reference,status,notes FROM ci_leads WHERE id=1'
    original = release_cases.db(inquiry_sql)
    check('Existing inquiry has a private note and no pipeline storage',
          original[0]['notes'] == 'Preserve this existing inquiry note'
          and not release_cases.db(marker_sql) and not release_cases.db(table_sql))
    page.goto(upgrade)
    selection = page.locator('form:has(input[name=action][value=studio_database_plan])')
    option = selection.locator('input[value=pipeline_schema_version]')
    check('Owner must explicitly select the optional pipeline upgrade', not option.is_checked())
    option.check()
    with page.expect_navigation(wait_until='load'):
        selection.locator('button').click()
    review = page.locator('[data-database-review]')
    check('Review binds only the selected migration and leaves storage untouched',
          review.locator('input[name="database_updates[]"]').evaluate_all('rows => rows.map(row => row.value)') == [marker]
          and not release_cases.db(table_sql) and not release_cases.db(marker_sql))
    page.screenshot(path=str(QA / 'Pipeline-upgrade-review.png'), full_page=True)
    review.locator('input[name=confirm]').check()
    with page.expect_navigation(wait_until='load'):
        review.locator('button').click()
    check('Reviewed migration preserves the inquiry', release_cases.db(inquiry_sql) == original)
    check('Reviewed migration creates the history table', len(release_cases.db(table_sql)) == 1)
    check('Reviewed migration reaches the current marker', release_cases.db(marker_sql) == [{'value': '1'}])
    check('Existing inquiries do not acquire fabricated transitions',
          release_cases.db('SELECT id FROM ci_lead_stage_history') == [])
    check('Applied pipeline storage is current and cannot be selected again',
          page.locator('li[data-schema-state=current]').filter(has_text='Pipeline').count() == 1
          and page.locator('input[value=pipeline_schema_version]').count() == 0)
    check('Owner review and completion are recorded',
          [row['action'] for row in release_cases.db(
              "SELECT action FROM ci_audit WHERE action LIKE 'database.update.%' ORDER BY id")]
          == ['database.update.started', 'database.update.completed'])


def check_pipeline_guidance(browser, owner_page, root):
    routes = [root + '?view=studio-pipeline', root + '?view=lead&id=1']
    context = browser.new_context(viewport={'width': 390, 'height': 844})
    try:
        staff = context.new_page()
        staff.goto(root + '?view=login')
        staff.locator('[name=email]').fill('website-staff@example.invalid')
        staff.locator('[name=password]').fill(STAFF)
        staff.locator('form button').click()
        staff.wait_for_url(root + '?view=dashboard')
        for page, role in [(owner_page, 'Owner'), (staff, 'Website staff')]:
            for url in routes:
                page.goto(url)
                notice = page.locator('[data-pipeline-setup]')
                check(role + ' sees guidance on ' + url.split('view=')[-1],
                      notice.is_visible() and 'You can still save notes and follow-up dates.' in notice.inner_text()
                      and ('Version & database' in notice.inner_text()
                           and notice.locator('a').get_attribute('href').endswith('?view=studio-upgrade')
                           if role == 'Owner' else 'Ask an owner' in notice.inner_text()
                           and notice.locator('a').count() == 0))
            page.screenshot(path=str(QA / ('Pipeline-setup-' + role.replace(' ', '-') + '.png')), full_page=True)
        check('Website staff cannot open the database setup route',
              staff.goto(root + '?view=studio-upgrade').status == 403)
    finally:
        context.close()


def check_pipeline(browser):
    root = BASE + '/existing/admin/index.php'
    pipeline = root + '?view=studio-pipeline'
    detail = root + '?view=lead&id=1'
    context = browser.new_context(viewport={'width': 1440, 'height': 900})
    try:
        page = context.new_page()
        page.goto(root + '?view=login')
        page.locator('[name=email]').fill('owner@example.invalid')
        page.locator('[name=password]').fill(OWNER)
        page.locator('form button').click()
        page.wait_for_url(root + '?view=dashboard')
        if os.environ.get('CWP_PIPELINE_SCENARIO') == 'upgrade':
            check_pipeline_guidance(browser, page, root)
            check_pipeline_upgrade(page, root)
        page.goto(pipeline)
        form = page.locator('form:has(input[name=action][value=studio_pipeline])')
        check('The setup prompt disappears after preparation', page.locator('[data-pipeline-setup]').count() == 0)
        check('The new inquiry cannot skip to proposal',
              form.locator('[name=status] option[value=proposal]').count() == 0)
        for stage in ('contacted', 'qualified'):
            form.locator('[name=status]').select_option(stage)
            form.locator('[name=notes]').fill('Review for River Studio')
            form.locator('[name=follow_up]').fill('2030-01-15')
            with page.expect_navigation(wait_until='load'):
                form.locator('button').click()
            check('Pipeline persists the '+stage+' stage',
                  release_cases.db('SELECT status FROM ci_leads WHERE id=1') == [{'status':stage}])
        page.goto(detail)
        editor = page.locator('form:has(input[name=action][value=lead_save])')
        check('Detail retains the follow-up date', editor.locator('[name=follow_up]').input_value() == '2030-01-15')
        editor.locator('[name=status]').select_option('proposal')
        with page.expect_navigation(wait_until='load'):
            editor.locator('button').click()
        expected = [{'from_stage':'new','to_stage':'contacted'}, {'from_stage':'contacted','to_stage':'qualified'},
                    {'from_stage':'qualified','to_stage':'proposal'}]
        check('Both editors retain ordered history and show the actor',
              release_cases.db('SELECT from_stage,to_stage FROM ci_lead_stage_history WHERE lead_id=1 ORDER BY id') == expected
              and 'Stage history' in page.locator('main').inner_text() and 'Dashboard owner' in page.locator('main').inner_text())
        for width in (1440, 390, 320):
            page.set_viewport_size({'width': width, 'height': 900})
            if width < 760:
                sidebar = page.locator('.admin-sidebar')
                sidebar.wait_for(state='hidden')
                check(f'Mobile navigation is offscreen at {width}',
                      sidebar.evaluate('nav => nav.getBoundingClientRect().right <= 1'))
                check(f'Inquiry form is clear of the mobile navigation at {width}',
                      editor.evaluate('form => form.getBoundingClientRect().left > 1'
                                      ' && form.getBoundingClientRect().right <= innerWidth'))
            page.screenshot(path=str(QA / f'Pipeline-{width}.png'), full_page=True)
            check(f'Inquiry detail fits {width}', page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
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
                    check_pipeline(browser)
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
