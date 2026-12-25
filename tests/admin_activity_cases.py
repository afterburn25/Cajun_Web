"""Exercise the administration activity view on the disposable installed dashboard."""
import json

from playwright.sync_api import expect

from release_cases import db
from staff_cases import OWNER


def run_activity(env, browser):
    root = env['BASE'] + '/existing/admin/index.php'
    url = root + '?view=activity'
    check = env['check']
    context = browser.new_context(reduced_motion='reduce')
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    try:
        page.goto(root + '?view=login')
        page.locator('[name=email]').fill('owner@example.invalid')
        page.locator('[name=password]').fill(OWNER)
        page.locator('form button').click()
        page.wait_for_url('**/admin/index.php?view=dashboard')
        page.goto(url)
        if page.get_by_role('button', name='Enable workspace activity').count():
            with page.expect_navigation():
                page.get_by_role('button', name='Enable workspace activity').click()
        expect(page.get_by_text('No project updates in this view', exact=True)).to_be_visible()
        db("INSERT INTO ci_studio_clients (name,email,auth_version,created_at) VALUES (?,?,?,UTC_TIMESTAMP())",
           ['Sample client', 'activity@example.invalid', 'a'*32])
        db("INSERT INTO ci_studio_jobs (client_id,title,summary,milestones,created_at,updated_at) "
           "VALUES (1,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())", ['Website <refresh>', 'Design review', 'Launch'])

        def add_message():
            db("INSERT INTO ci_studio_messages (job_id,author_type,author_id,body,created_at) "
               "VALUES (1,'client',1,?,UTC_TIMESTAMP())", ['Private fixture message'])

        add_message()
        add_message()
        page.reload()
        table = page.get_by_role('region', name='Saved project updates in this authorized view')
        expect(table).to_be_visible()
        rows = table.locator('[data-event-key]')
        check('Activity list shows two distinct authorized rows and keeps message bodies private',
              rows.count() == 2 and 'Private fixture message' not in page.content()
              and rows.first.get_by_role('link').inner_text() == 'Website <refresh>')
        keys = [row.get_attribute('data-event-key') for row in rows.all()]
        check('Reading the activity list does not mark events read', not db('SELECT id FROM ci_activity_reads'))
        for width, label in [(1440, 'Desktop'), (390, 'Mobile'), (320, 'Narrow')]:
            page.set_viewport_size({'width': width, 'height': 900})
            check('Activity list fits ' + label, page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
            check('Activity timestamps, titles and read controls fit ' + label,
                  table.evaluate('''region => {
                      const box = region.getBoundingClientRect();
                      return region.scrollWidth <= region.clientWidth + 1 &&
                          [...region.querySelectorAll('caption,td,button')].every(node => {
                              const cell = node.getBoundingClientRect();
                              return cell.width > 0 && cell.left >= box.left - 1 &&
                                  cell.right <= box.right + 1 && node.scrollWidth <= node.clientWidth + 1;
                          });
                  }'''))
            page.screenshot(path=str(env['QA'] / ('Admin-Activity-' + label + '.png')), full_page=True)
        table.focus()
        check('Keyboard users can focus the history region', table.evaluate('e => e === document.activeElement'))
        bulk = page.get_by_role('button', name='Mark visible project updates read')
        check('Bulk action contains exactly the displayed events',
              json.loads(bulk.locator('..').locator('[name=keys]').input_value()) == keys)
        add_message()
        with page.expect_navigation():
            bulk.click()
        saved = db('SELECT event_key FROM ci_activity_reads WHERE actor_type=? AND actor_id=?', ['admin', 1])
        check('Bulk action leaves a new arrival unread', sorted(item['event_key'] for item in saved) == sorted(keys))
        page.get_by_role('link', name='Unread only').click()
        expect(rows).to_have_count(1)
        check('Unread filter shows only the new arrival', rows.first.get_attribute('data-event-key') not in keys)
        with page.expect_navigation():
            rows.first.get_by_role('button', name='Mark read:').click()
        page.get_by_role('link', name='Unread only').click()
        expect(page.get_by_text('No unread project updates in this view', exact=True)).to_be_visible()
        check('Individual read persists without a browser error', len(db('SELECT id FROM ci_activity_reads')) == 3 and not errors)
    finally:
        context.close()
