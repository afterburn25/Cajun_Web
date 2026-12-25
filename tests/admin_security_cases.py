"""Installed account security checks against the disposable dashboard fixture."""
from urllib.parse import urlparse

import requests
from playwright.sync_api import expect

from release_cases import db
from staff_cases import OWNER


def run_security(env, browser):
    root = env['BASE'] + '/existing/admin/index.php'
    url = root + '?view=security'
    check = env['check']
    credentials = {'email': 'owner@example.invalid', 'password': OWNER}

    def account():
        return db("SELECT name,email,auth_version FROM ci_users WHERE id=1")[0]

    with requests.Session() as prior:
        env['submit'](prior, root + '?view=login', 'login', credentials)
        check('Existing owner session has access to account security',
              prior.get(url, timeout=15).status_code == 200)
        before = account()
        rejected = env['submit'](prior, url, 'account_save', {
            'csrf': 'invalid', 'name': 'Rejected account change'})
        check('Invalid CSRF cannot update account or rotate its authorization',
              rejected.status_code == 200 and 'Your session expired' in rejected.text
              and account() == before)

        context = browser.new_context(reduced_motion='reduce')
        page = context.new_page()
        errors, requests_seen = [], []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.on('request', lambda request: requests_seen.append(request.url))
        try:
            page.goto(root + '?view=login')
            page.locator('[name=email]').fill(credentials['email'])
            page.locator('[name=password]').fill(OWNER)
            page.locator('form button').click()
            page.wait_for_url('**/admin/index.php?view=dashboard')
            page.goto(url, wait_until='networkidle')
            form = page.get_by_role('form', name='Administrator account')
            expect(form).to_be_visible()
            check('Account form has a CSRF token and no repeated password',
                  bool(form.locator('[name=csrf]').input_value())
                  and form.locator('[name=current_password]').count() == 0)
            for width, height, label in [(1440, 1000, 'Desktop'), (390, 844, 'Mobile'), (320, 800, 'Narrow')]:
                page.set_viewport_size({'width': width, 'height': height})
                check('Account security fits ' + label,
                      page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
                page.screenshot(path=str(env['QA'] / ('Admin-Security-' + label + '.png')), full_page=True)
            help_button = form.locator('summary[aria-label="Help: Change password"]')
            help_button.focus()
            page.keyboard.press('Enter')
            expect(help_button).to_have_attribute('aria-expanded', 'true')
            page.keyboard.press('Escape')
            expect(help_button).to_have_attribute('aria-expanded', 'false')
            check('Keyboard help closes with focus retained', help_button.evaluate('e => e === document.activeElement'))

            name = 'Updated <Owner>'
            form.locator('[name=name]').fill(name)
            form.locator('[name=new_password]').fill('Synthetic rejected passphrase')
            form.locator('[name=confirm_password]').fill('Synthetic different passphrase')
            with page.expect_navigation(wait_until='domcontentloaded'):
                form.get_by_role('button', name='Save Account').click()
            expect(page.get_by_role('alert')).to_contain_text('The new passwords do not match.')
            check('Failed save retains the escaped name and clears both passwords',
                  form.locator('[name=name]').input_value() == name
                  and all(form.locator('[name='+field+']').input_value() == ''
                          for field in ('new_password', 'confirm_password'))
                  and 'Synthetic rejected passphrase' not in page.content()
                  and account() == before)
            with page.expect_navigation(wait_until='domcontentloaded'):
                form.get_by_role('button', name='Save Account').click()
            expect(page.get_by_text('Account saved.', exact=False)).to_be_visible()
            stored = account()
            check('Valid save persists identity and rotates authorization',
                  stored['name'] == name and stored['email'] == before['email']
                  and stored['auth_version'] != before['auth_version'])
            page.reload()
            expect(form.locator('[name=name]')).to_have_value(name)
            stale = prior.get(url, allow_redirects=False, timeout=15)
            check('Prior session is revoked and the saving session stays active',
                  stale.status_code in (302, 303) and 'login' in stale.headers.get('Location', ''))
            check('Account security browser remains local and error free',
                  not errors and all(urlparse(value).hostname in ('127.0.0.1', None) for value in requests_seen))
        finally:
            context.close()
