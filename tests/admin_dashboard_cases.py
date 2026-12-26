"""Installed routed dashboard authorization, responsive and accessibility checks."""
import json
from urllib.parse import urlparse

import requests
from playwright.sync_api import expect

from release_cases import db
from staff_cases import OWNER, STAFF


def dashboard_state():
    state = {
        # Successful sign-in appends auth.login. Dashboard-owned state and
        # passive same-origin reads must remain unchanged.
        'audit': db("SELECT id,action,detail,created_at FROM ci_audit WHERE action<>'auth.login' ORDER BY id"),
        'settings': db('SELECT name,value FROM ci_settings ORDER BY name'),
    }
    for name, query in {
            'payments': 'SELECT environment,revision,validation,validated_at,updated_at FROM ci_payment_gateways ORDER BY environment',
            'provider_checks': 'SELECT id,profile_id,profile_revision,started_epoch FROM ci_provider_checks ORDER BY id',
            'provider_results': 'SELECT id,state,result_code,finished_at,elapsed_ms FROM ci_provider_check_results ORDER BY id',
            'activity_reads': 'SELECT actor_type,actor_id,event_key,read_at FROM ci_activity_reads ORDER BY id',
            'mail_notice_windows': 'SELECT * FROM ci_mail_notice_windows ORDER BY account_id',
            'mail_notice_items': 'SELECT * FROM ci_mail_notice_items ORDER BY handle',
            'mail_notice_states': 'SELECT * FROM ci_mail_notice_states ORDER BY handle,actor_id',
            }.items():
        try:
            state[name] = db(query)
        except Exception:
            state[name] = 'not-prepared'
    return state


def run_browser(env, browser):
    globals().update({key: env[key] for key in ['BASE', 'QA', 'check', 'submit']})
    root = BASE + '/existing/admin/index.php'
    dashboard = root + '?view=dashboard'

    anonymous = requests.get(dashboard, allow_redirects=False, timeout=15)
    check('Anonymous dashboard request is redirected to administrator login',
          anonymous.status_code in (302, 303)
          and 'login' in anonymous.headers.get('Location', ''))

    website = requests.Session()
    submit(website, root + '?view=login', 'login', {
        'email': 'website-staff@example.invalid', 'password': STAFF})
    website_page = website.get(dashboard, timeout=15)
    check('Website-only staff receive the routed dashboard without owner readiness evidence',
          website_page.status_code == 200
          and 'Getting started' in website_page.text
          and 'Email transport' not in website_page.text
          and 'Accepted test retained' not in website_page.text
          and 'Sandbox payment connection tested' not in website_page.text
          and 'Provider connection currently verified' not in website_page.text)

    check('Website staff see neither the installation warning nor an inaccessible health link',
          'The installer is blocked but still exists' not in website_page.text
          and '?view=health' not in website_page.text
          and website.get(root + '?view=health', timeout=15).status_code == 403)

    client = requests.Session()
    submit(client, root + '?view=login', 'login', {
        'email': 'client-staff@example.invalid', 'password': STAFF})
    client_dashboard = client.get(dashboard, allow_redirects=False, timeout=15)
    check('Client-only staff are redirected from the dashboard to their authorized client workspace',
          client_dashboard.status_code in (302, 303)
          and urlparse(client_dashboard.headers.get('Location', '')).query == 'view=studio-clients'
          and 'Email transport test accepted' not in client_dashboard.text)
    client_workspace = client.get(root + '?view=studio-clients', timeout=15)
    check('Client staff do not see owner maintenance guidance in the workspace',
          client_workspace.status_code == 200 and 'The installer is blocked but still exists' not in client_workspace.text
          and '?view=health' not in client_workspace.text)

    owner = requests.Session()
    submit(owner, root + '?view=login', 'login', {
        'email': 'owner@example.invalid', 'password': OWNER})
    before = dashboard_state()
    owner_page = owner.get(dashboard, timeout=15)
    after = dashboard_state()
    check('Owner receives commercial readiness rows through the protected route',
          owner_page.status_code == 200
          and 'Sandbox payment connection tested' in owner_page.text
          and 'Provider connection currently verified' in owner_page.text)
    check('Owner retains the installer warning and health link',
          'The installer is blocked but still exists' in owner_page.text
          and '?view=health' in owner_page.text)
    check('Installed owner dashboard refuses evidence from an earlier email configuration',
          'Configured; test not retained' in owner_page.text
          and 'Accepted test retained' not in owner_page.text)
    check('Dashboard GET leaves retained settings, audit, payment and provider evidence unchanged',
          before == after)

    browser_before = dashboard_state()
    context = browser.new_context(viewport={'width': 1440, 'height': 1000},
                                  reduced_motion='reduce')
    page = context.new_page()
    errors, requests_seen = [], []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.on('request', lambda request: requests_seen.append(request.url))
    page.goto(root + '?view=login')
    page.locator('[name=email]').fill('owner@example.invalid')
    page.locator('[name=password]').fill(OWNER)
    page.locator('form button').click()
    page.wait_for_url('**/admin/index.php?view=dashboard')

    captures = []
    for width, height, label in [
            (1440, 1000, 'Desktop'), (1024, 768, 'Tablet'),
            (390, 844, 'Mobile'), (320, 800, 'Narrow')]:
        page.set_viewport_size({'width': width, 'height': height})
        page.goto(dashboard, wait_until='networkidle')
        check('Dashboard ' + label + ' has no horizontal overflow',
              page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
        check('Dashboard ' + label + ' keeps the footer readable',
              page.locator('.admin-footer').evaluate("""footer => {
                  const style = getComputedStyle(footer);
                  return parseFloat(style.fontSize) >= 12 && style.color === 'rgb(158, 177, 195)'
                      && footer.scrollWidth <= footer.clientWidth
                      && [...footer.children].every(item => item.scrollWidth <= item.clientWidth);
              }"""))
        if width <= 600:
            check('Dashboard ' + label + ' retains the Studio link and full page heading',
                  page.locator('.admin-breadcrumbs').evaluate("""nav => {
                      const link = nav.querySelector('a');
                      const title = nav.querySelector('strong');
                      const heading = document.querySelector('.admin-title h1');
                      return link.clientWidth > 0 && link.scrollWidth <= link.clientWidth
                          && getComputedStyle(title).display === 'none' && heading.clientHeight > 0
                          && heading.textContent.trim() === title.textContent.trim();
                  }"""))
        heights = page.locator('.readiness-row').evaluate_all(
            '(rows) => rows.map((row) => row.getBoundingClientRect().height)')
        check('Dashboard ' + label + ' checklist targets remain at least 44 CSS pixels',
              bool(heights) and min(heights) >= 44)
        check('Dashboard ' + label + ' separates every checklist label from its instructions',
              page.locator('.readiness-row').evaluate_all("""rows => rows.every(row => {
                  const title = row.querySelector('strong').getBoundingClientRect();
                  const guidance = row.querySelector('small').getBoundingClientRect();
                  return title.height > 0 && guidance.height > 0 && guidance.top >= title.bottom + 2;
              })"""))
        check('Dashboard ' + label + ' keeps the emblem clear of the action buttons',
              page.locator('.studio-welcome').evaluate("""panel => {
                  const emblem = panel.querySelector('.studio-emblem').getBoundingClientRect();
                  return !emblem.width || [...panel.querySelectorAll('.btn')].every(button => {
                      const box = button.getBoundingClientRect();
                      return box.right <= emblem.left || box.bottom <= emblem.top || box.top >= emblem.bottom;
                  });
              }"""))
        path = QA / ('Admin-Dashboard-' + label + '.png')
        page.screenshot(path=str(path), full_page=True)
        captures.append(path.name)

    first = page.locator('.readiness-row').first
    expect(first.locator('strong')).to_be_visible()
    expect(first.locator('small')).to_be_visible()
    state = first.locator('.sr-only').inner_text()
    check('Checklist exposes a textual completion state', state in ('Complete', 'Incomplete'))
    progress = page.get_by_role('progressbar', name='Setup checklist progress')
    check('Accessible progress reports the rendered checklist counts',
          int(progress.get_attribute('aria-valuemax')) == page.locator('.readiness-row').count()
          and int(progress.get_attribute('aria-valuenow')) == page.locator('.readiness-row .done').count())
    first.focus()
    page.keyboard.press('Tab')
    check('Keyboard focus advances between checklist actions',
          page.evaluate("document.activeElement?.classList.contains('readiness-row') === true"))
    check('Dashboard browser performs no cross-origin request',
          all(urlparse(url).hostname in ('127.0.0.1', None) for url in requests_seen))
    check('Dashboard browser has no uncaught page error', not errors)
    context.close()
    browser_after = dashboard_state()
    check('JavaScript dashboard and passive same-origin loads leave retained evidence unchanged',
          browser_before == browser_after)
    (QA / 'admin-dashboard-browser-results.json').write_text(json.dumps({
        'passed': not errors,
        'read_only': browser_before == browser_after,
        'requests': requests_seen,
        'captures': captures,
        'viewport_count': 4,
    }, indent=2) + '\n', encoding='utf-8')
