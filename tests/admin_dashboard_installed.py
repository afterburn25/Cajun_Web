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
from appointments_cases import run_browser as run_appointments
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


def form_for(response, action):
    url = response.url
    form = None
    for candidate in soup(response).select('form'):
        marker = candidate.select_one('input[name=action]')
        if marker and marker.get('value') == action:
            form = candidate
            break
    if form is None:
        raise AssertionError('Form missing ' + action + ' at ' + response.url)
    return form


def token(response):
    field = soup(response).select_one('input[name=csrf],meta[name=csrf-token]')
    return field.get('value', field.get('content'))


def submit(session, url, action, overrides=None, files=None):
    form = form_for(session.get(url, timeout=15), action)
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
    (INSTALLED / '.installed.php').write_text('<?php exit; ?>', encoding='utf-8')
    shutil.copytree(ROOT / 'site', WEB_ROOT / 'fresh')


def install_fresh():
    WEB = WEB_ROOT
    # Fresh installation is a real combined POST using native PDO MySQL and GD.
    fresh=requests.Session();r=fresh.get(BASE+'/fresh/install.php');check('Fresh setup shows one form',len(soup(r).select('#install-form'))==1 and 'Unlock your installation' not in r.text and 'data-back=' not in r.text)
    data=form_data(soup(r).select_one('#install-form'));data.update({'db_host':os.getenv('CWP_TEST_HOST','127.0.0.1'),'db_port':os.getenv('CWP_TEST_PORT','3306'),'db_name':'cwp_test','db_user':os.getenv('CWP_TEST_USER','cwp_test'),'db_password':os.getenv('CWP_TEST_PASSWORD','local-ci-only'),'db_prefix':'fresh_','owner_name':'Fresh owner','owner_email':'fresh@example.invalid','owner_password':'Fresh synthetic passphrase 2026','owner_confirm':'Fresh synthetic passphrase 2026','site_url':BASE+'/fresh','business_email':'','private_parent':'','confirm_install':'1','preview':'1'})
    r=fresh.post(BASE+'/fresh/install.php',data=data,headers={'Accept':'application/json'},timeout=90)
    try:result=r.json()
    except ValueError:raise AssertionError('Fresh install returned non-JSON: '+r.text[:500])
    (QA/'fresh-install-result.json').write_text(json.dumps(result,indent=2))
    check('Native one-request fresh installation succeeds',r.status_code==200 and result.get('ok'))
    check('Fresh configuration exists',(WEB/'fresh/config.php').is_file())
    check('Installer physically removed after successful setup',not (WEB/'fresh/install.php').exists())
    check('Installed homepage loads after cleanup',fresh.get(BASE+'/fresh/').status_code==200)


def check_viewport(page, name, screenshot):
    page.evaluate('''async () => {
        await document.fonts.ready;
        await Promise.all(document.getAnimations()
            .filter(a => a.effect.getTiming().iterations !== Infinity)
            .map(a => a.finished.catch(() => {})));
    }''')
    page.screenshot(path=str(QA / screenshot), full_page=True)
    bounds = page.evaluate('''() => ({
        width: innerWidth, scroll: document.documentElement.scrollWidth,
        offenders: [...document.querySelectorAll('body *')]
            .filter(e => e.getBoundingClientRect().right > innerWidth + 1)
            .slice(0, 10).map(e => [e.tagName, e.id, e.className, e.getBoundingClientRect().right])
    })''')
    fits = bounds['scroll'] <= bounds['width'] + 1
    check(name if fits else name + ' ' + str(bounds), fits)


def check_consultation_views(browser):
    from playwright.sync_api import expect
    from staff_cases import OWNER
    root = BASE + '/existing/admin/index.php'
    context = browser.new_context(reduced_motion='reduce')
    page = context.new_page()
    try:
        page.goto(root + '?view=login')
        page.locator('[name=email]').fill('owner@example.invalid')
        page.locator('[name=password]').fill(OWNER)
        page.locator('form button').click()
        page.wait_for_url('**/admin/index.php?view=dashboard')
        page.goto(root + '?view=consultations')
        table = page.get_by_role('region', name='Consultation appointments')
        expect(table.locator('tbody tr')).to_have_count(1)
        for term in ('%', '_', '='):
            page.locator('[name=q]').fill(term)
            with page.expect_navigation():
                page.get_by_role('button', name='Apply filters').click()
            check('Consultation search treats '+term+' literally',
                  'No appointments match these filters.' in page.content()
                  and page.locator('[name=q]').input_value() == term)
        page.locator('[name=q]').fill('appointment-http@example.invalid')
        page.locator('[name=status]').select_option('cancelled')
        with page.expect_navigation():
            page.get_by_role('button', name='Apply filters').click()
        expect(table.locator('tbody tr')).to_have_count(1)
        check('Consultation filters isolate the cancelled inquiry',
              'appointment-http@example.invalid' in table.inner_text()
              and 'appointment-browser@example.invalid' not in table.inner_text())
        for width, label in [(1440, 'Desktop'), (390, 'Mobile'), (320, 'Narrow')]:
            page.set_viewport_size({'width':width,'height':900})
            check_viewport(page, 'Consultation list fits '+label, 'Consultation-List-'+label+'.png')
            if width < 900:
                check('All appointment fields fit '+label, table.evaluate('''region =>
                    region.scrollWidth <= region.clientWidth + 1 &&
                    [...region.querySelectorAll('td, a')].every(field =>
                        field.scrollWidth <= field.clientWidth + 1)'''))
        table.get_by_role('link', name='Open consultation').click()
        expect(page.get_by_role('heading', name='Cancelled', exact=True)).to_be_visible()
        page.goto(root + '?view=consultation-settings')
        form = page.locator('[data-appointment-settings]')
        check('Availability shows the saved calendar and its exact revision',
              form.locator('[name=revision]').input_value() == '2'
              and form.locator('[name="hours[0][end]"]').input_value() == '24:00')
        for width, label in [(1440, 'Desktop'), (390, 'Mobile'), (320, 'Narrow')]:
            page.set_viewport_size({'width':width,'height':900})
            check_viewport(page, 'Availability fits '+label, 'Consultation-Availability-'+label+'.png')
            if width < 900:
                check('Save panel clears the schedule '+label, form.evaluate('''form => {
                    const panel = form.querySelector('.sticky-save');
                    const sections = [...form.querySelectorAll('section')];
                    return sections.length > 0 && sections.every(section => {
                        section.scrollIntoView({block: 'start'});
                        return panel.getBoundingClientRect().top >= section.getBoundingClientRect().bottom;
                    });
                }'''))
                save = form.get_by_role('button', name='Save Availability')
                save.scroll_into_view_if_needed()
                save.click(trial=True)
                page.evaluate('window.scrollTo(0, 0)')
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
            install_fresh()
            with sync_playwright() as playwright:
                browser = playwright.chromium.launch(headless=True)
                try:
                    env = {
                        'BASE': BASE,
                        'QA': QA,
                        'check': check,
                        'submit': submit,
                    }
                    run_browser(env, browser)
                    env.update(ROOT=ROOT, WEB=WEB_ROOT, php=php, soup=soup, token=token,
                               form_data=form_data, form_for=form_for)
                    run_appointments(env, browser)
                    check_consultation_views(browser)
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
