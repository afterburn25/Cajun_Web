"""Unified owner-reviewed database update HTTP and browser acceptance."""
import json
from urllib.parse import parse_qs, urlparse

import requests
from playwright.sync_api import expect
from staff_cases import OWNER
from database_update_forms import database_apply, database_plan, form_pairs


def run_browser(env,browser):
    from release_cases import db
    globals().update({key:env[key] for key in ['BASE','QA','check','soup','token','form_for','submit']})
    admin=BASE+'/existing/admin/index.php';upgrade=admin+'?view=studio-upgrade'

    def marker():return db("SELECT value FROM ci_settings WHERE name='contacts_schema_version'")
    def contacts_tables():return db("SHOW TABLES LIKE 'ci_studio_contacts'")
    def login_owner():
        session=requests.Session();submit(session,admin+'?view=login','login',{'email':'owner@example.invalid','password':OWNER});return session

    owner=login_owner();before_marker=marker();before_tables=contacts_tables();before_audit=db("SELECT COUNT(*) AS n FROM ci_audit WHERE action LIKE 'database.update.%'")[0]['n']
    page=owner.get(upgrade)
    check('Database overview GET is read-only and complete',page.status_code==200 and 'Check database updates' in page.text and 'Registered feature schemas' in page.text and 'Database update history' in page.text and marker()==before_marker and contacts_tables()==before_tables and db("SELECT COUNT(*) AS n FROM ci_audit WHERE action LIKE 'database.update.%'")[0]['n']==before_audit)

    csrf=token(page)
    for action in ['studio_migrate','studio_contacts_setup']:
        response=owner.post(upgrade,data={'csrf':csrf,'action':action,'confirm':'1'})
        check('Legacy database action is refused: '+action,'Use Version &amp; database' in response.text and marker()==before_marker and contacts_tables()==before_tables)

    planned,location,review=database_plan(owner,upgrade,['contacts_schema_version'],soup,form_for)
    review_hash=parse_qs(urlparse(location).query).get('database_review',[''])[0]
    apply_form=form_for(review,'studio_database_apply')
    check('Contacts review is exact, non-mutating and passwordless',planned.status_code==303 and len(review_hash)==64 and marker()==before_marker and contacts_tables()==before_tables and apply_form.select_one('[name="database_updates[]"][value="contacts_schema_version"]') is not None and apply_form.select_one('[name=review_hash][value="'+review_hash+'"]') is not None and apply_form.select_one('[name=confirm]') is not None and not apply_form.select('[name=current_password],[name=owner_password]'))
    response=database_apply(owner,location,review,form_for,True,{'csrf':'invalid'})
    check('Database apply rejects invalid CSRF without mutation','expired' in response.text.lower() and marker()==before_marker and contacts_tables()==before_tables)
    response=database_apply(owner,location,review,form_for,False)
    check('Database apply requires exact backup confirmation','reviewed the exact ordered database plan' in response.text and marker()==before_marker and contacts_tables()==before_tables)

    db("INSERT INTO ci_settings (name,value) VALUES ('contacts_schema_version','bogus') ON DUPLICATE KEY UPDATE value='bogus'")
    response=database_apply(owner,location,review,form_for,True)
    check('Changed database state expires review before migration',('changed' in response.text.lower() or 'unsupported' in response.text.lower()) and not contacts_tables())
    db("DELETE FROM ci_settings WHERE name='contacts_schema_version'")

    changed=login_owner();_,changed_location,changed_review=database_plan(changed,upgrade,['contacts_schema_version'],soup,form_for)
    old_auth=db("SELECT auth_version FROM ci_users WHERE email='owner@example.invalid'")[0]['auth_version'];db("UPDATE ci_users SET auth_version=? WHERE email='owner@example.invalid'",['b'*32])
    response=database_apply(changed,changed_location,changed_review,form_for,True)
    check('Changed owner session refuses reviewed apply',('Sign in' in response.text or 'login' in response.url) and not marker() and not contacts_tables())
    db("UPDATE ci_users SET auth_version=? WHERE email='owner@example.invalid'",[old_auth]);changed.close()

    delegated=login_owner();_,delegated_location,delegated_review=database_plan(delegated,upgrade,['contacts_schema_version'],soup,form_for)
    owner_id=db("SELECT id FROM ci_users WHERE email='owner@example.invalid'")[0]['id'];profile=db('SELECT role,permissions FROM ci_staff_profiles WHERE user_id=?',[owner_id])[0]
    delegated_permissions=json.dumps(['mail.read','mail.send','mail.templates.manage','payments.manage','catalog.manage','website.manage','clients.manage','support.tickets','support.login','support.write','support.download'],separators=(',',':'))
    delegated_audit=db("SELECT COUNT(*) AS n FROM ci_audit WHERE action LIKE 'database.update.%'")[0]['n']
    db("UPDATE ci_staff_profiles SET role='administrator',permissions=? WHERE user_id=?",[delegated_permissions,owner_id])
    response=database_apply(delegated,delegated_location,delegated_review,form_for,True)
    check('Fully delegated administrator cannot apply owner-reviewed database updates',response.status_code==403 and 'access to this section' in response.text and not marker() and not contacts_tables() and db("SELECT COUNT(*) AS n FROM ci_audit WHERE action LIKE 'database.update.%'")[0]['n']==delegated_audit)
    db('UPDATE ci_staff_profiles SET role=?,permissions=? WHERE user_id=?',[profile['role'],profile['permissions'],owner_id]);delegated.close()

    malformed=login_owner();_,malformed_location,malformed_review=database_plan(malformed,upgrade,['contacts_schema_version'],soup,form_for)
    malformed_audit=db("SELECT COUNT(*) AS n FROM ci_audit WHERE action LIKE 'database.update.%'")[0]['n']
    db("UPDATE ci_staff_profiles SET role='administrator',permissions='[\"staff.manage\"]' WHERE user_id=?",[owner_id])
    response=database_apply(malformed,malformed_location,malformed_review,form_for,True)
    check('Malformed delegated management profile fails closed before database apply',response.status_code==200 and 'Sign in' in response.text and 'view=login' in response.url and not marker() and not contacts_tables() and db("SELECT COUNT(*) AS n FROM ci_audit WHERE action LIKE 'database.update.%'")[0]['n']==malformed_audit)
    db('UPDATE ci_staff_profiles SET role=?,permissions=? WHERE user_id=?',[profile['role'],profile['permissions'],owner_id]);malformed.close()

    support=login_owner();support_page=support.get(admin+'?view=support');support_form=None
    for candidate in soup(support_page).select('form'):
        action=candidate.select_one('[name=action][value=support_start]');client=candidate.select_one('[name=client_id][value="1"]')
        if action and client:support_form=candidate;break
    if support_form is None:raise AssertionError('Missing owner support-start form')
    support.post(admin+'?view=support',data=form_pairs(support_form),timeout=30)
    plan_page=support.get(upgrade);plan_form=form_for(plan_page,'studio_database_plan');plan_data=[pair for pair in form_pairs(plan_form) if pair[0]!='database_updates[]']+[('database_updates[]','contacts_schema_version')]
    response=support.post(upgrade,data=plan_data,timeout=30)
    check('Bound support review cannot plan a database mutation','End client review' in response.text and not marker() and not contacts_tables())
    support.close()

    planned,location,review=database_plan(owner,upgrade,['contacts_schema_version'],soup,form_for)
    response=database_apply(owner,location,review,form_for,True)
    history=db("SELECT action,detail FROM ci_audit WHERE action IN ('database.update.started','database.update.completed') ORDER BY id")
    decoded=[(entry['action'],json.loads(entry['detail'])['marker']) for entry in history]
    check('Unified owner apply prepares contacts and records ordered outcomes','Database updates completed: Contacts' in response.text and marker()==[{'value':'1'}] and bool(contacts_tables()) and decoded[-2:]==[('database.update.started','contacts_schema_version'),('database.update.completed','contacts_schema_version')])
    replay_state={'marker':marker(),'tables':contacts_tables(),'audit':db("SELECT action,detail FROM ci_audit WHERE action LIKE 'database.update.%' ORDER BY id")}
    replay=database_apply(owner,location,review,form_for,True)
    check('Completed reviewed plan replay returns an exact safe correction',replay.status_code==200 and 'Reload and review the exact database update plan before applying it.' in replay.text and 'Contact support with reference:' not in replay.text and 'Database updates completed:' not in replay.text and soup(replay).select_one('[name=action][value="studio_database_apply"]') is None)
    check('Completed reviewed plan replay cannot mutate marker tables or audit',marker()==replay_state['marker'] and contacts_tables()==replay_state['tables'] and db("SELECT action,detail FROM ci_audit WHERE action LIKE 'database.update.%' ORDER BY id")==replay_state['audit'])
    current=owner.get(upgrade)
    check('Completed feature rechecks current and is no longer selectable','Contacts</strong> — Current' in current.text and soup(current).select_one('[name="database_updates[]"][value="contacts_schema_version"]') is None)

    identity_marker=lambda:db("SELECT value FROM ci_settings WHERE name='client_identity_schema_version'")
    identity_tables=lambda:db("SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND TABLE_NAME IN ('ci_studio_client_registrations','ci_studio_client_tokens') ORDER BY TABLE_NAME")
    check('Published existing installation begins without public identity adoption',identity_marker()==[] and identity_tables()==[])
    retained_client=db('SELECT id FROM ci_studio_clients ORDER BY id LIMIT 1')[0]['id']
    db("INSERT INTO ci_studio_contacts (client_id,name,email,password_hash,auth_version,permissions,enabled,created_at) VALUES (?,?,?,?,?,'[]',0,?)",[retained_client,'Migration Retained Contact','migration-retained-contact@example.invalid','','d'*32,'2026-11-10 00:00:00'])
    identity_clients_before=db('SELECT * FROM ci_studio_clients ORDER BY id')
    identity_contacts_before=db('SELECT * FROM ci_studio_contacts ORDER BY id')
    planned,identity_location,identity_review=database_plan(owner,upgrade,['client_identity_schema_version'],soup,form_for)
    identity_form=form_for(identity_review,'studio_database_apply')
    check('Public identity review closes over current contacts without another hidden step',planned.status_code==303 and identity_form.select_one('[name="database_updates[]"][value="client_identity_schema_version"]') is not None and identity_form.select_one('[name="database_updates[]"][value="contacts_schema_version"]') is None and identity_marker()==[] and identity_tables()==[])
    response=database_apply(owner,identity_location,identity_review,form_for,True)
    identity_history=db("SELECT action,detail FROM ci_audit WHERE action IN ('database.update.started','database.update.completed') ORDER BY id DESC LIMIT 2")
    identity_outcomes=[(entry['action'],json.loads(entry['detail'])['marker']) for entry in reversed(identity_history)]
    check('Owner-reviewed migration enables isolated public identity storage','Database updates completed: Client Identity' in response.text and identity_marker()==[{'value':'1'}] and len(identity_tables())==2 and identity_outcomes==[('database.update.started','client_identity_schema_version'),('database.update.completed','client_identity_schema_version')])
    check('Migration preserves every established client and contact identity',len(identity_clients_before)>=2 and bool(identity_contacts_before) and db('SELECT * FROM ci_studio_clients ORDER BY id')==identity_clients_before and db('SELECT * FROM ci_studio_contacts ORDER BY id')==identity_contacts_before and db('SELECT * FROM ci_studio_client_registrations')==[] and db('SELECT * FROM ci_studio_client_tokens')==[])

    context=browser.new_context(viewport={'width':1440,'height':1000},reduced_motion='reduce');browser_page=context.new_page();errors=[];browser_page.on('pageerror',lambda error:errors.append(str(error)))
    browser_page.goto(admin+'?view=login');browser_page.locator('[name=email]').fill('owner@example.invalid');browser_page.locator('[name=password]').fill(OWNER);browser_page.locator('button[type=submit],button:not([type])').first.click();browser_page.wait_for_url('**/admin/index.php?view=dashboard')
    browser_page.goto(upgrade,wait_until='networkidle');browser_page.locator('[name="database_updates[]"][value="notification_feed_version"]').check();browser_page.get_by_role('button',name='Review selected updates').click();browser_page.wait_for_url('**database_review=*')
    expect(browser_page.locator('[data-database-review]')).to_be_visible();expect(browser_page.locator('[data-database-history]')).to_contain_text('Contacts')
    browser_page.screenshot(path=str(QA/'Database-Updates-Desktop.png'),full_page=True);check('Database review desktop fits viewport',browser_page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
    browser_page.set_viewport_size({'width':390,'height':844});browser_page.screenshot(path=str(QA/'Database-Updates-Mobile.png'),full_page=True);check('Database review mobile fits viewport',browser_page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1') and not errors)
    context.close();owner.close()
