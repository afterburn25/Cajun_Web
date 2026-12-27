"""Installed software-commerce HTTP/Chromium acceptance. No external payment or mail traffic."""
import hashlib
import io
import json
import os
import subprocess
import zipfile
from datetime import datetime, timedelta
from urllib.parse import parse_qs, urlparse

import requests
from playwright.sync_api import expect
from release_cases import db, chosen_form
from staff_cases import OWNER
from owner_browser_forms import refuse_owner_action


def _product_data():
    return {
        'sku':'SOFTWARE-HTTP-ACCEPT',
        'title':'Software browser acceptance',
        'family':'software',
        'status':'published',
        'term':'once',
        'currency':'USD',
        'amount':'49.99',
        'setup':'0.00',
        'cost':'0.00',
        'provider_ref':'',
        'summary':'Synthetic installed-browser software purchase.',
        'features':'Private licensed download',
        'terms':'One-time synthetic acceptance purchase. No live payment is performed.',
        'sort_order':'0',
    }


def _onboarding_zip(title, version, sku=None):
    output=io.BytesIO()
    manifest={'title':title,'version':version,'module_key':'installed-browser','require':{'php':'>=8.2'}}
    if sku is not None:manifest['sku']=sku
    with zipfile.ZipFile(output,'w',zipfile.ZIP_DEFLATED) as archive:
        archive.writestr('cajunwebpro.json',json.dumps(manifest,separators=(',',':')))
        archive.writestr('src/plugin.php','<?php // inert installed-browser fixture')
    return output.getvalue()


def _action_form(soup, response, action, *, product_id=None, asset_id=None, invoice_id=None, license_id=None, transition=None):
    for form in soup(response).select('form'):
        marker=form.select_one('input[name=action]')
        if not marker or marker.get('value') != action:
            continue
        if product_id is not None:
            product=form.select_one('input[name=product_id]')
            if not product or product.get('value') != str(product_id):
                continue
        if asset_id is not None:
            asset=form.select_one('input[name=asset_id]')
            if not asset or asset.get('value') != str(asset_id):
                continue
        if invoice_id is not None:
            invoice=form.select_one('input[name=invoice_id]')
            if not invoice or invoice.get('value') != str(invoice_id):
                continue
        if license_id is not None:
            license_input=form.select_one('input[name=license_id], input[name=id]')
            if not license_input or license_input.get('value') != str(license_id):
                continue
        if transition is not None:
            transition_input=form.select_one('input[name=transition]')
            if not transition_input or transition_input.get('value') != transition:
                continue
        return form
    raise AssertionError('Software form missing '+action)


def _license_card(soup, response, license_key):
    cards=[card for card in soup(response).select('article.workspace-card')
           if any(code.get_text(strip=True)==license_key for code in card.select('code'))]
    if len(cards)!=1:
        raise AssertionError('Expected exactly one software card for the owned license')
    return cards[0]


def _inline_customer_side_effect_counts():
    """Snapshot only fixed installed message, payment and entitlement surfaces that exist."""
    names=(
        'studio_messages','notification_feed','notification_deliveries',
        'mail_submissions','mail_submission_dispatches','mail_submission_results',
        'software_notices','software_orders','software_subscriptions','software_charges',
        'website_licenses','software_entitlements',
    )
    counts={}
    for name in names:
        exists=db('SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',[f'ci_{name}'])
        if exists==[{'n':1}]:
            counts[name]=db(f'SELECT COUNT(*) AS n FROM ci_{name}')[0]['n']
    return counts


def run_browser(env, browser):
    root, qa, base, check = (env[k] for k in ['ROOT','QA','BASE','check'])
    soup, token, form_data, submit = (env[k] for k in ['soup','token','form_data','submit'])
    php=env['php']
    installed_guard=env['WEB']/'existing'/'.installed.php'
    if not installed_guard.exists():
        installed_guard.write_bytes(b'<?php exit; ?>synthetic focused software installation guard')
    check('Software browser fixture has an explicit disposable installation guard',
          installed_guard.is_file())
    installed_guard_bytes=installed_guard.read_bytes()
    licenses=base+'/existing/admin/index.php?view=studio-licenses'
    catalog=base+'/existing/admin/index.php?view=catalog'
    portal=base+'/existing/portal/index.php?software=1'

    def fixture(operation, value=0):
        result=subprocess.run(
            [php,str(root/'tests/software_commerce_browser_fixture.php'),operation,str(value)],
            capture_output=True,text=True,timeout=60,
            env={**os.environ,'CWP_TEST_DATABASE':'cwp_test'})
        check('Software browser fixture '+operation+' succeeds',result.returncode==0 and result.stderr=='')
        return json.loads(result.stdout)

    # This suite runs near the end of the complete browser matrix, after the
    # shared bootstrap sessions can legitimately exceed the 30-minute idle
    # timeout. Establish suite-owned identities so full acceptance exercises
    # software commerce instead of depending on an earlier module's cookies.
    admin=requests.Session()
    admin_login=submit(admin,base+'/existing/admin/index.php?view=login','login',{
        'email':'owner@example.invalid','password':OWNER,
    })
    check('Software browser establishes a fresh isolated owner session',
          admin_login.status_code==200 and 'Sales pipeline' in admin_login.text)
    alice=requests.Session()
    alice_login=submit(alice,base+'/existing/portal/index.php','login',{
        'email':'alice@example.invalid','password':'Synthetic client passphrase 2026',
    })
    check('Software browser establishes a fresh isolated buyer session',
          alice_login.status_code==200 and 'Welcome,' in alice_login.text)
    bob=requests.Session()
    bob_login=submit(bob,base+'/existing/portal/index.php','login',{
        'email':'bob@example.invalid','password':'Synthetic client passphrase 2026',
    })
    check('Software browser establishes a fresh isolated foreign-client session',
          bob_login.status_code==200 and 'Welcome,' in bob_login.text)

    # Prepare optional dependencies through their real owner forms so this
    # suite does not depend on another browser module having run first.
    settings=lambda name: db('SELECT value FROM ci_settings WHERE name=?',[name])
    staff=base+'/existing/admin/index.php?view=staff'
    if settings('staff_schema_version') != [{'value':'1'}]:
        response=submit(admin,staff,'staff_migrate',{'owner_id':'1','confirm':'1'})
        check('Software browser prepares owner/staff authority through real admin form',
              response.status_code==200 and settings('staff_schema_version')==[{'value':'1'}]
              and 'Administrator access is enabled' in response.text)
    if settings('license_schema_version') != [{'value':'3'}]:
        response=submit(admin,licenses,'studio_license_setup',{})
        check('Software browser prepares website licensing through owner form',
              response.status_code==200 and settings('license_schema_version')==[{'value':'3'}])
    if settings('catalog_schema_version') != [{'value':'1'}]:
        response=submit(admin,catalog,'catalog_migrate',{'confirm':'1'})
        check('Software browser prepares catalog through owner form',
              response.status_code==200 and settings('catalog_schema_version')==[{'value':'1'}])
    payments=base+'/existing/admin/index.php?view=payments'
    if settings('payments_schema_version') != [{'value':'2'}]:
        response=submit(admin,payments,'payments_migrate',{'confirm':'1'})
        check('Software browser prepares payment settings through owner form',
              response.status_code==200 and settings('payments_schema_version')==[{'value':'2'}])
    ledger=base+'/existing/admin/index.php?view=invoice-payments'
    if settings('invoice_ledger_schema_version') != [{'value':'1'}]:
        response=submit(admin,ledger,'payments_ledger_setup',{'confirm':'1'})
        check('Software browser prepares invoice ledger through owner form',
              response.status_code==200 and settings('invoice_ledger_schema_version')==[{'value':'1'}])

    legacy_pre_v3=None
    if settings('software_commerce_version') != [{'value':'4'}]:
        pre_v3=_product_data()
        pre_v3.update({
            'sku':'SOFTWARE-PRE-V3',
            'title':'Pre-v3 software issuance guard',
            'summary':'Synthetic pre-commerce issuance guard.',
            'status':'draft',
        })
        created_pre_v3=submit(admin,catalog,'catalog_save',pre_v3)
        check('Current administration cannot create software before advanced licensing is enabled',
              created_pre_v3.status_code==200
              and 'Enable software commerce before creating or converting a software product' in created_pre_v3.text
              and db("SELECT id FROM ci_catalog_products WHERE sku='SOFTWARE-PRE-V3'")==[])
        legacy_pre_v3=fixture('legacy-software-product')
        check('Retained pre-v3 software history remains available without inventing a policy',
              legacy_pre_v3['sku']=='SOFTWARE-PRE-V3'
              and db("SELECT id,revision,status FROM ci_catalog_products WHERE sku='SOFTWARE-PRE-V3'")
                  ==[{'id':legacy_pre_v3['product_id'],'revision':1,'status':'published'}]
              and db('SELECT product_id,revision FROM ci_catalog_revisions WHERE product_id=?',
                     [legacy_pre_v3['product_id']])==[{'product_id':legacy_pre_v3['product_id'],'revision':1}])
        pre_migration_public=requests.get(base+'/existing/index.php?page=products',timeout=25)
        check('Pre-v3 software is not advertised before policy storage exists',
              'Pre-v3 software issuance guard' not in pre_migration_public.text
              and pre_migration_public.status_code==200)
        pre_license_page=admin.get(licenses,timeout=25)
        check('Pre-v3 software SKU is hidden from the legacy license selector',
              not any(option.get('value')=='SOFTWARE-PRE-V3'
                      for option in soup(pre_license_page).select('select[name=product_id] option')))
        forged_pre_v3={
            'csrf':token(pre_license_page),
            'action':'studio_license_create',
            'customer_id':'1',
            'product_id':'SOFTWARE-PRE-V3',
        }
        refused_pre_v3=admin.post(licenses,data=forged_pre_v3,timeout=25)
        check('Forged pre-v3 legacy issuance cannot create an orphan software key',
              'Enable advanced software licensing before issuing this software product' in refused_pre_v3.text
              and db("SELECT COUNT(*) AS n FROM ci_website_licenses WHERE product_id='SOFTWARE-PRE-V3'")==[{'n':0}])

    before=admin.get(licenses,timeout=25)
    if settings('software_commerce_version') != [{'value':'4'}]:
        setup=_action_form(soup,before,'software_commerce_setup')
        check('Software commerce owner setup is explicit before use',True)
        data=form_data(setup)
        response=admin.post(licenses,data=data,timeout=40)
        check('Software commerce owner preparation succeeds through actual admin form',
              response.status_code==200
              and settings('software_commerce_version')==[{'value':'4'}]
              and 'Software license and purchase storage is prepared' in response.text)
    else:
        check('Software commerce storage is already prepared for installed acceptance',True)

    if legacy_pre_v3 is not None:
        retained_page=admin.get(licenses,timeout=25)
        retained_policy_forms=[form for form in soup(retained_page).select('form')
                               if form.select_one('input[name=action][value="software_product_policy"]')
                               and form.select_one('input[name=product_id][value="'+str(legacy_pre_v3['product_id'])+'"]')]
        retained_license_options=[option.get('value') for option in soup(retained_page).select(
            'form select[name=product_id] option')]
        check('Retained pre-v3 software requires owner policy review before new issuance',
              len(retained_policy_forms)==1 and 'SOFTWARE-PRE-V3' not in retained_license_options)
        retained_portal=alice.get(portal,timeout=25)
        check('Retained pre-v3 software without a policy is not offered for customer purchase',
              'SOFTWARE-PRE-V3' not in retained_portal.text)
        retained_public=requests.get(base+'/existing/index.php?page=products',timeout=25)
        check('Retained pre-v3 software without a policy is not advertised publicly',
              'SOFTWARE-PRE-V3' not in retained_public.text)

    onboarding_page=admin.get(catalog,timeout=25)
    if settings('software_onboarding_version') != [{'value':'1'}]:
        onboarding_setup=_action_form(soup,onboarding_page,'catalog_software_prepare')
        setup_data=form_data(onboarding_setup);setup_data['confirm']='1'
        onboarding_page=admin.post(catalog,data=setup_data,timeout=25)
        check('Owner explicitly prepares additive guided software upload storage',
              onboarding_page.status_code==200 and settings('software_onboarding_version')==[{'value':'1'}])
    else:
        check('Guided software upload storage is already prepared for installed acceptance',True)
    upload_form=_action_form(soup,onboarding_page,'catalog_software_upload')
    upload_data=form_data(upload_form)
    reviewed=admin.post(catalog,data=upload_data,
                        files={'package':('installed-onboarding.zip',_onboarding_zip('Installed Onboarding','3.4.5','SOFTWARE-INSTALLED-ONBOARD'),'application/zip')},
                        timeout=40)
    save_form=_action_form(soup,reviewed,'catalog_software_save')
    check('Direct installed browser upload reaches the honest metadata review step',
          reviewed.status_code==200 and 'Stored securely.' in reviewed.text
          and save_form.select_one('input[name=title]').get('value')=='Installed Onboarding'
          and save_form.select_one('input[name=version]').get('value')=='3.4.5'
          and 'php &gt;=8.2' in reviewed.text and 'No package code was executed' in reviewed.text)
    save_data=form_data(save_form);save_data.update({'product_id':'0','title':'Installed Onboarding','version':'3.4.5'})
    onboarding_saved=admin.post(catalog,data=save_data,timeout=40)
    onboarding_product=db("SELECT id,sku,status,amount_cents,terms FROM ci_catalog_products WHERE sku='SOFTWARE-INSTALLED-ONBOARD'")
    onboarding_asset=db("SELECT id,file_path,is_published,released_at FROM ci_software_assets WHERE sku='SOFTWARE-INSTALLED-ONBOARD' AND version='3.4.5'")
    check('Installed guided save creates one draft and one owner-private relative asset',
          len(onboarding_product)==len(onboarding_asset)==1
          and onboarding_product[0]['status']=='draft' and onboarding_product[0]['amount_cents'] is None and onboarding_product[0]['terms']==''
          and onboarding_asset[0]['is_published']==0 and onboarding_asset[0]['released_at'] is None
          and not onboarding_asset[0]['file_path'].startswith(('/', '\\')) and ':' not in onboarding_asset[0]['file_path'])
    check('Installed success state links to licensing versioning and publication review without performing them',
          onboarding_saved.status_code==200 and 'Issue a license' in onboarding_saved.text
          and 'Add another version' in onboarding_saved.text and 'Review price and publication' in onboarding_saved.text)
    check('Guided onboarding preserves the installed-site guard byte for byte',
          installed_guard.read_bytes()==installed_guard_bytes)

    legacy_page=admin.get(licenses,timeout=25)
    legacy_form=None
    for form in soup(legacy_page).select('form'):
        action=form.select_one('input[name=action]')
        if not action or action.get('value')!='studio_license_create':
            continue
        if form.select_one('[name=license_type]') is not None:
            continue
        if any(option.get('value')=='restaurant' for option in form.select('select[name=product_id] option')):
            legacy_form=form;break
    check('Advanced software setup preserves separate legacy website license form',legacy_form is not None)
    legacy_data=form_data(legacy_form)
    legacy_data.update({'customer_id':'1','product_id':'restaurant'})
    legacy_created=admin.post(licenses,data=legacy_data,timeout=25)
    legacy_rows=db("SELECT id,product_id FROM ci_website_licenses WHERE customer_id=1 AND product_id='restaurant' ORDER BY id")
    check('Legacy restaurant website key can still be created after software commerce is enabled',
          legacy_created.status_code==200 and len(legacy_rows)==1
          and db('SELECT COUNT(*) AS n FROM ci_software_entitlements WHERE license_id=?',[legacy_rows[0]['id']])==[{'n':0}])

    gateway_page=admin.get(licenses,timeout=25)
    gateway_doc=soup(gateway_page)
    check('Owner payment panel exposes exact installed webhook URL and keeps production unavailable',
          (base+'/existing/api/software-webhook.php') in gateway_page.text
          and 'Code gate locked' in gateway_page.text
          and gateway_doc.select_one('select[name=gateway_mode] option[value=production]') is None)
    gateway_form=_action_form(soup,gateway_page,'software_gateway_select')
    forged_gateway=form_data(gateway_form)
    forged_gateway.update({'gateway_mode':'production'})
    refused=admin.post(licenses,data=forged_gateway,timeout=25)
    check('Forged production software gateway activation is refused server-side',
          'Live payments remain gated' in refused.text
          and db("SELECT value FROM ci_settings WHERE name='software_gateway_mode' AND value='production'")==[])

    review_page=admin.get(licenses,timeout=25)
    review_form=_action_form(soup,review_page,'software_gateway_production_review')
    review_data=form_data(review_form)
    review_data.update({'confirm':'1'})
    review_refused=admin.post(licenses,data=review_data,timeout=25)
    check('Software production review cannot be recorded while the code gate is locked',
          'code-level software production-payment gate is still locked' in review_refused.text
          and db("SELECT value FROM ci_settings WHERE name='software_gateway_production_reviewed' AND value='1'")==[])

    # Synthetic encrypted sandbox credentials render the real payment page only;
    # requests does not execute Accept.js and the fixture is switched off immediately.
    fixture('sandbox-on')
    sandbox=alice.get(portal,timeout=25)
    policy=sandbox.headers.get('Content-Security-Policy','')
    doc=soup(sandbox)
    accept=doc.select_one('script[src="https://jstest.authorize.net/v1/Accept.js"]')
    local=doc.select_one('script[src$="assets/js/authorize-net-checkout.js"]')
    check('Sandbox My Software response scopes CSP to exact Authorize.net hosts',
          sandbox.status_code==200
          and 'https://jstest.authorize.net' in policy
          and 'https://apitest.authorize.net' in policy
          and '*.authorize.net' not in policy)
    check('Sandbox checkout scripts carry the response nonce',
          accept is not None and local is not None
          and bool(accept.get('nonce')) and accept.get('nonce')==local.get('nonce'))
    fixture('sandbox-off')
    disabled=alice.get(portal,timeout=25)
    check('Disabling software gateway removes external checkout script',
          'jstest.authorize.net/v1/Accept.js' not in disabled.text)

    # Advanced software starts private, receives its default policy atomically,
    # and is published only through a later reviewed owner edit.
    offer_data=_product_data();offer_data['status']='draft'
    response=submit(admin,catalog,'catalog_save',offer_data)
    product=db("SELECT id,revision,status,amount_cents,term FROM ci_catalog_products WHERE sku='SOFTWARE-HTTP-ACCEPT'")
    check('Software catalog offer starts as a private draft through actual owner form',
          response.status_code==200 and len(product)==1 and product[0]['status']=='draft'
          and product[0]['revision']==1 and product[0]['amount_cents']==4999 and product[0]['term']=='once')
    pid=product[0]['id'];revision=product[0]['revision']
    default_policy=db('SELECT module_key,dependencies,update_months,max_installations,revision FROM ci_software_product_policies WHERE product_id=?',[pid])
    check('Draft creation attaches the default software policy atomically',
          default_policy==[{'module_key':'','dependencies':'[]','update_months':0,'max_installations':2,'revision':1}])

    policy_page=admin.get(licenses,timeout=25)
    policy_form=_action_form(soup,policy_page,'software_product_policy',product_id=pid)
    policy_data=form_data(policy_form)
    policy_data.update({
        'module_key':'browser-acceptance',
        'dependencies':'',
        'update_months':'6',
        'max_installations':'2',
    })
    policy_response=admin.post(licenses,data=policy_data,timeout=25)
    policy_rows=db('SELECT module_key,update_months,max_installations,revision FROM ci_software_product_policies WHERE product_id=?',[pid])
    check('Owner saves software update and installation policy through actual form',
          policy_response.status_code==200
          and policy_rows==[{'module_key':'browser-acceptance','update_months':6,'max_installations':2,'revision':2}])

    published=submit(admin,catalog+'&id='+str(pid),'catalog_save',_product_data())
    product=db("SELECT id,revision,status,amount_cents,term FROM ci_catalog_products WHERE id=?",[pid])
    check('Software catalog offer is published through actual owner form',
          published.status_code==200 and len(product)==1 and product[0]['status']=='published'
          and product[0]['revision']==2 and product[0]['amount_cents']==4999 and product[0]['term']=='once')
    revision=product[0]['revision']
    public_products=requests.get(base+'/existing/index.php?page=products',timeout=25)
    public_doc=soup(public_products)
    software_cta=next((a for a in public_doc.select('a[href]') if a.get_text(' ',strip=True)=='Open My Software →'),None)
    check('Public Products page routes software buyers into the same authenticated portal',
          public_products.status_code==200
          and 'SOFTWARE LICENSING' in public_products.text
          and software_cta is not None
          and software_cta.get('href','').endswith('/existing/portal/index.php?software=1'))

    orphan=fixture('orphan-license',pid)
    validate=base+'/existing/api/validate.php'
    response=requests.post(validate,json={
        'license_key':orphan['license_key'],
        'domain':'orphan-software.example'
    },timeout=25)
    check('Inconsistent software entitlement history is inconclusive over public validation API',
          response.status_code==500
          and response.headers.get('Content-Type','').startswith('application/json')
          and response.json()=={'authorized':False,'error':'Internal server error'})
    orphan_page=alice.get(portal,timeout=25)
    orphan_add={
        'csrf':token(orphan_page),'action':'license_domain_add',
        'license_id':str(orphan['license_id']),'domain':'orphan-second.example'
    }
    orphan_add_result=alice.post(portal,data=orphan_add,timeout=25)
    check('Orphan software entitlement cannot mutate through generic add-install action',
          'entitlement history is incomplete' in orphan_add_result.text.lower()
          and db('SELECT COUNT(*) AS n FROM ci_license_domains WHERE license_id=?',[orphan['license_id']])==[{'n':1}])
    orphan_page=alice.get(portal,timeout=25)
    orphan_deactivate={
        'csrf':token(orphan_page),'action':'license_domain_deactivate',
        'license_id':str(orphan['license_id']),'domain':'orphan-software.example'
    }
    orphan_deactivate_result=alice.post(portal,data=orphan_deactivate,timeout=25)
    check('Orphan software entitlement cannot mutate through generic deactivate action',
          'entitlement history is incomplete' in orphan_deactivate_result.text.lower()
          and db('SELECT domain FROM ci_license_domains WHERE license_id=? AND is_active=1',[orphan['license_id']])
              ==[{'domain':'orphan-software.example'}])

    expired=fixture('expired-trial',pid)
    expired_response=requests.post(validate,json={
        'license_key':expired['license_key'],
        'domain':'expired-trial.example',
        'product_id':expired['sku'],
    },timeout=25)
    check('Expired trial is definitively denied by installed validation API',
          expired_response.status_code==200
          and expired_response.json()=={
              'authorized':False,
              'error':'License expired, over its installation limit, or not authorized'
          })

    active_trial=fixture('active-trial',pid)
    page=alice.get(portal,timeout=25)
    check('Active trial shows remaining days in My Software',
          'Synthetic Active Trial' in page.text and 'Trial: 5 days remaining' in page.text)
    form=_action_form(soup,page,'software_order_buy',product_id=pid)
    order=form_data(form)
    order.update({'domain':'software-http.example','quantity':'1'})
    starting=db('SELECT COUNT(*) AS n FROM ci_software_orders')[0]['n']

    bad=dict(order,csrf='invalid')
    denied=alice.post(portal,data=bad,timeout=25)
    check('Software order rejects bad CSRF without invoice or order',
          'session expired' in denied.text.lower()
          and db('SELECT COUNT(*) AS n FROM ci_software_orders')[0]['n']==starting)

    wrong=dict(order,subscribe='1')
    denied=alice.post(portal,data=wrong,timeout=25)
    check('One-time software refuses forged recurring consent',
          'does not use recurring billing consent' in denied.text
          and db('SELECT COUNT(*) AS n FROM ci_software_orders')[0]['n']==starting)

    fresh_policy=_action_form(soup,admin.get(licenses,timeout=25),'software_product_policy',product_id=pid)
    revised_policy=form_data(fresh_policy)
    revised_policy.update({
        'module_key':'browser-acceptance-v2',
        'dependencies':'',
        'update_months':'6',
        'max_installations':'2',
    })
    revised=admin.post(licenses,data=revised_policy,timeout=25)
    check('Owner can revise software policy while an unsubmitted customer form is open',
          revised.status_code==200
          and db('SELECT revision FROM ci_software_product_policies WHERE product_id=?',[pid])==[{'revision':3}])
    stale=alice.post(portal,data=order,timeout=25)
    check('Customer must reload after disclosed software policy changes',
          'licensing policy changed' in stale.text
          and db('SELECT COUNT(*) AS n FROM ci_software_orders')[0]['n']==starting)

    page=alice.get(portal,timeout=25)
    form=_action_form(soup,page,'software_order_buy',product_id=pid)
    order=form_data(form)
    order.update({'domain':'software-http.example','quantity':'1'})
    check('Reloaded software order form carries the current policy revision',order.get('policy_revision')=='3')

    live_trial=fixture('live-trial',pid)
    trial_before=db('SELECT l.license_key,l.created_at,e.created_at AS entitlement_created,e.issued_by,e.license_type,e.invoice_id FROM ci_website_licenses l JOIN ci_software_entitlements e ON e.license_id=l.id WHERE l.id=?',[live_trial['license_id']])[0]
    check('Installed paid-upgrade fixture begins as an unlinked trial',
          trial_before['license_key']==live_trial['license_key']
          and trial_before['license_type']=='trial' and trial_before['invoice_id'] is None)

    created=alice.post(portal,data=order,timeout=30)
    rows=db("SELECT o.*,i.reference,i.status,i.amount_cents FROM ci_software_orders o JOIN ci_studio_invoices i ON i.id=o.invoice_id WHERE o.product_id=? ORDER BY o.id",[pid])
    check('Software order creates one exact issued invoice through client portal',
          len(rows)==1 and rows[0]['status']=='issued' and rows[0]['amount_cents']==4999
          and rows[0]['domain']=='software-http.example' and rows[0]['quantity']==1
          and 'Your software invoice was created' in created.text)
    invoice=rows[0]['invoice_id'];reference=rows[0]['reference']

    replay=alice.post(portal,data=order,timeout=30)
    check('Exact repeated software order reuses one invoice',
          replay.status_code==200
          and db('SELECT COUNT(*) AS n FROM ci_software_orders WHERE product_id=?',[pid])[0]['n']==1)

    alice_page=alice.get(portal,timeout=25)
    bob_page=bob.get(portal,timeout=25)
    check('Software invoice is tenant-isolated in My Software',
          reference in alice_page.text and reference not in bob_page.text)
    storefront=requests.get(base+'/existing/index.php?page=products',timeout=25)
    storefront_doc=soup(storefront)
    software_card=next((card for card in storefront_doc.select('.catalog-products .growth-card')
                        if 'Software browser acceptance' in card.get_text(' ',strip=True)),None)
    software_cta=software_card.select_one('a.btn.gold') if software_card else None
    check('Published software card links buyers directly into authenticated My Software',
          storefront.status_code==200 and software_cta is not None
          and 'portal/index.php?software=1' in software_cta.get('href','')
          and 'Review & purchase software' in software_cta.get_text(' ',strip=True))
    guest=requests.Session()
    anonymous=guest.get(portal,timeout=25)
    login_form=_action_form(soup,anonymous,'login')
    login_data=form_data(login_form)
    login_data.update({'email':'alice@example.invalid','password':'Synthetic client passphrase 2026'})
    signed=guest.post(portal,data=login_data,timeout=25)
    check('Anonymous software buyer signs in on target and returns directly to My Software',
          anonymous.status_code==200 and 'Sign in' in anonymous.text
          and 'Software & Licenses' in signed.text and 'software=1' in signed.url)

    uncertain_page=alice.get(portal,timeout=25)
    uncertain_form=_action_form(soup,uncertain_page,'software_order_buy',product_id=pid)
    uncertain_order=form_data(uncertain_form)
    uncertain_order.update({'domain':'uncertain-http.example','quantity':'1'})
    uncertain_response=alice.post(portal,data=uncertain_order,timeout=30)
    uncertain_rows=db('SELECT o.invoice_id,i.status FROM ci_software_orders o JOIN ci_studio_invoices i ON i.id=o.invoice_id WHERE o.product_id=? AND o.domain=?',
        [pid,'uncertain-http.example'])
    check('Second one-time software order is available for local reconciliation acceptance',
          uncertain_response.status_code==200 and len(uncertain_rows)==1 and uncertain_rows[0]['status']=='issued')
    uncertain_invoice=uncertain_rows[0]['invoice_id']
    uncertain_fixture=fixture('reconcile-review',uncertain_invoice)
    charge_review=admin.get(licenses,timeout=25)
    charge_form=_action_form(soup,charge_review,'software_charge_reconcile',invoice_id=uncertain_invoice)
    charge_data=form_data(charge_form)
    check('Owner UI exposes uncertain one-time charge reconciliation without gateway traffic',
          charge_data.get('transaction_id')==uncertain_fixture['transaction_id']
          and 'Uncertain one-time charge reconciliation' in charge_review.text)

    recurring_data=_product_data()
    recurring_data.update({
        'sku':'SOFTWARE-HTTP-MONTHLY',
        'title':'Software browser monthly acceptance',
        'status':'draft',
        'term':'month',
        'amount':'19.99',
        'summary':'Synthetic recurring reconciliation acceptance.',
        'terms':'Monthly synthetic acceptance subscription. No live payment is performed.',
    })
    recurring_created=submit(admin,catalog,'catalog_save',recurring_data)
    recurring_product=db("SELECT id,revision,status FROM ci_catalog_products WHERE sku='SOFTWARE-HTTP-MONTHLY'")
    check('Recurring software offer begins as a private draft with a default policy',
          recurring_created.status_code==200
          and len(recurring_product)==1
          and recurring_product[0]['revision']==1 and recurring_product[0]['status']=='draft'
          and db('SELECT revision FROM ci_software_product_policies WHERE product_id=?',[recurring_product[0]['id']])==[{'revision':1}])
    recurring_pid=recurring_product[0]['id']
    recurring_publish=dict(recurring_data,status='published')
    recurring_published=submit(admin,catalog+'&id='+str(recurring_pid),'catalog_save',recurring_publish)
    recurring_product=db("SELECT id,revision,status FROM ci_catalog_products WHERE sku='SOFTWARE-HTTP-MONTHLY'")
    check('Reviewed recurring software offer is published through actual owner form',
          recurring_published.status_code==200
          and recurring_product==[{'id':recurring_pid,'revision':2,'status':'published'}])
    recurring_page=alice.get(portal,timeout=25)
    recurring_form=_action_form(soup,recurring_page,'software_order_buy',product_id=recurring_pid)
    recurring_order=form_data(recurring_form)
    recurring_order.update({'domain':'subscription-review.example','quantity':'1','subscribe':'1'})
    recurring_response=alice.post(portal,data=recurring_order,timeout=30)
    recurring_rows=db('SELECT o.invoice_id,i.status FROM ci_software_orders o JOIN ci_studio_invoices i ON i.id=o.invoice_id WHERE o.product_id=? AND o.domain=?',
        [recurring_pid,'subscription-review.example'])
    check('Recurring software order is created without external enrollment',
          recurring_response.status_code==200 and len(recurring_rows)==1 and recurring_rows[0]['status']=='issued')
    recurring_invoice=recurring_rows[0]['invoice_id']
    fixture('subscription-review',recurring_invoice)
    subscription_review=admin.get(licenses,timeout=25)
    subscription_form=_action_form(soup,subscription_review,'software_subscription_reconcile',invoice_id=recurring_invoice)
    check('Owner UI exposes interrupted ARB enrollment reconciliation without gateway traffic',
          subscription_form.select_one('input[name=gateway_subscription_id]') is not None
          and 'Subscription payment review' in subscription_review.text)
    recurring_client_review=alice.get(portal,timeout=25)
    check('Unpaid recurring billing review never implies paid software access',
          'Subscription: Billing review · software remains locked until payment is reconciled' in recurring_client_review.text
          and 'SOFTWARE-HTTP-MONTHLY' in recurring_client_review.text)

    linked_subscription=fixture('subscription-charge-review',recurring_invoice)
    recurring_charge_review=admin.get(licenses,timeout=25)
    recurring_charge_form=_action_form(
        soup,recurring_charge_review,'software_subscription_charge_reconcile',invoice_id=recurring_invoice)
    recurring_charge_data=form_data(recurring_charge_form)
    check('Owner UI exposes missed recurring transaction reconciliation after ARB identity is linked',
          linked_subscription['gateway_subscription_id'] in recurring_charge_review.text
          and recurring_charge_data.get('transaction_id','')==''
          and 'Recurring transaction reconciliation' in recurring_charge_review.text)
    recurring_pending=alice.get(portal,timeout=25)
    check('Pending first recurring payment is clearly locked in client portal',
          'Subscription: Awaiting first verified payment · software remains locked' in recurring_pending.text)

    # Test-only transition to the state *after* an independently verified payment.
    paid=fixture('fulfill-asset',invoice)
    asset_id=paid['asset_id'];license_id=paid['license_id']
    trial_after=db('SELECT l.license_key,l.created_at,e.created_at AS entitlement_created,e.issued_by,e.license_type,e.invoice_id,e.unit_number FROM ci_website_licenses l JOIN ci_software_entitlements e ON e.license_id=l.id WHERE l.id=?',[live_trial['license_id']])[0]
    check('Installed verified payment upgrades the existing trial key in place',
          license_id==live_trial['license_id'] and paid['license_key']==live_trial['license_key']
          and trial_after['license_key']==trial_before['license_key']
          and trial_after['created_at']==trial_before['created_at']
          and trial_after['entitlement_created']==trial_before['entitlement_created']
          and trial_after['issued_by']==trial_before['issued_by']
          and trial_after['license_type']=='standard'
          and trial_after['invoice_id']==invoice and trial_after['unit_number']==1)
    check('Installed paid-upgrade replay leaves exactly one entitlement on the purchased unit',
          db('SELECT COUNT(*) AS n FROM ci_software_entitlements WHERE invoice_id=? AND unit_number=1',[invoice])==[{'n':1}])

    fixture('mail-off')
    notice_page=admin.get(licenses,timeout=25)
    notice_form=_action_form(soup,notice_page,'software_notice_retry',invoice_id=invoice)
    notice_data=form_data(notice_form)
    notice_response=admin.post(licenses,data=notice_data,timeout=25)
    notice=db('SELECT status,attempts,sent_at,last_error FROM ci_software_notices WHERE invoice_id=?',[invoice])[0]
    check('Owner delivery retry keeps unaccepted disabled-mail notice retryable',
          'was not sent' in notice_response.text.lower()
          and notice['status']=='pending' and notice['attempts']==1 and notice['sent_at'] is None
          and bool(notice['last_error']))
    db('UPDATE ci_software_notices SET attempts=10,last_attempt=? WHERE invoice_id=?',
       [datetime.utcnow().strftime('%Y-%m-%d %H:%M:%S'),invoice])
    def notice_reset_form(response, action):
        forms=[form for form in soup(response).select('form')
               if form.select_one('input[name=action][value="'+action+'"]')
               and form.select_one('input[name=invoice_id]')
               and form.select_one('input[name=invoice_id]').get('value')==str(invoice)]
        if len(forms)!=1:raise AssertionError('Expected one exact exhausted software notice reset form')
        return forms[0]
    refuse_owner_action({**env,'form_for':notice_reset_form},admin,licenses,'software_notice_reset',{})
    denied_notice=db('SELECT status,attempts,last_attempt,last_error FROM ci_software_notices WHERE invoice_id=?',[invoice])[0]
    check('Delivery retry reset preserves exhausted budget without owner authority',
          denied_notice['attempts']==10
          and db("SELECT COUNT(*) AS n FROM ci_audit WHERE action='license.software.notice.reset' AND detail LIKE ?",
                 ['Software delivery retry budget reset for invoice '+str(invoice)+'%'])==[{'n':0}])
    exhausted_page=admin.get(licenses,timeout=25)
    reset_form=_action_form(soup,exhausted_page,'software_notice_reset',invoice_id=invoice)
    reset_data=form_data(reset_form)
    reset_response=admin.post(licenses,data=reset_data,timeout=25)
    reset_notice=db('SELECT status,attempts,last_attempt,last_error FROM ci_software_notices WHERE invoice_id=?',[invoice])[0]
    check('Owner can recover an exhausted software delivery retry budget through UI',
          'retry budget reset' in reset_response.text.lower()
          and reset_notice['status']=='pending' and reset_notice['attempts']==0
          and reset_notice['last_attempt'] is None
          and 'owner mail-configuration review' in reset_notice['last_error'].lower())
    check('Delivery retry-budget reset is retained in immutable owner audit',
          db("SELECT COUNT(*) AS n FROM ci_audit WHERE action='license.software.notice.reset' AND detail LIKE ?",
             ['Software delivery retry budget reset for invoice '+str(invoice)+'%'])==[{'n':1}])

    review=fixture('payment-review',invoice)
    review_page=admin.get(licenses,timeout=25)
    check('Verified refund is visible in owner payment reversal review',
          review['reversal_transaction_id'] in review_page.text
          and review['original_transaction_id'] in review_page.text
          and '$5.00' in review_page.text)
    dispute_form=_action_form(soup,review_page,'software_dispute_record')
    dispute_data=form_data(dispute_form)
    dispute_data.update({
        'original_transaction_id':review['original_transaction_id'],
        'case_reference':'MSP-BROWSER-001',
        'evidence':'Verified synthetic browser dispute evidence for owner review',
    })
    dispute_response=admin.post(licenses,data=dispute_data,timeout=25)
    check('Owner records merchant dispute through actual review form',
          'Merchant dispute recorded for owner review' in dispute_response.text
          and db('SELECT original_transaction_id,evidence FROM ci_software_payment_disputes WHERE case_reference=?',
                 ['MSP-BROWSER-001'])==[{
                     'original_transaction_id':review['original_transaction_id'],
                     'evidence':'Verified synthetic browser dispute evidence for owner review'
                 }])
    check('Refund and dispute review do not revoke the paid software entitlement',
          db('SELECT is_active FROM ci_website_licenses WHERE id=?',[license_id])==[{'is_active':1}])

    valid=requests.post(validate,json={
        'license_key':paid['license_key'],
        'domain':'software-http.example',
        'product_id':'SOFTWARE-HTTP-ACCEPT',
        'version':paid['version'],
    },timeout=25)
    check('Version-aware validation authorizes the purchased product and entitled release',
          valid.status_code==200 and valid.json()=={'authorized':True,'error':None})
    missing_product=requests.post(validate,json={
        'license_key':paid['license_key'],
        'domain':'software-http.example',
        'version':paid['version'],
    },timeout=25)
    check('Software validation cannot omit product identity and reuse a key across products',
          missing_product.status_code==200 and missing_product.json()=={
              'authorized':False,
              'error':'Product identifier is required for this software license'
          })
    wrong_product=requests.post(validate,json={
        'license_key':paid['license_key'],
        'domain':'software-http.example',
        'product_id':'SOFTWARE-WRONG',
        'version':paid['version'],
    },timeout=25)
    check('Version-aware validation definitively rejects product mismatch',
          wrong_product.status_code==200 and wrong_product.json()['authorized'] is False
          and 'not authorized for this product' in wrong_product.json()['error'])
    unknown_version=requests.post(validate,json={
        'license_key':paid['license_key'],
        'domain':'software-http.example',
        'product_id':'SOFTWARE-HTTP-ACCEPT',
        'version':'9.9.9-unknown',
    },timeout=25)
    check('Unknown client version is inconclusive rather than taking a valid license offline',
          unknown_version.status_code==400 and unknown_version.json()=={'authorized':False,'error':'Unknown software version'})
    check('License heartbeat requests do not create permanent raw-IP audit analytics',
          db("SELECT COUNT(*) AS n FROM ci_audit WHERE action='license.validate'")==[{'n':0}])

    owned=alice.get(portal,timeout=25)
    owned_card=_license_card(soup,owned,paid['license_key']).get_text(' ',strip=True)
    check('Paid software portal exposes owned license and approved download',
          'SOFTWARE-HTTP-ACCEPT' in owned.text
          and 'Synthetic browser acceptance download' in owned.text
          and 'software-http.example' in owned_card
          and 'Installations: 1 / 2' in owned_card
          and 'Add installation domain' in owned_card
          and 'Updates: through ' in owned_card)
    download_links=[a for a in soup(owned).select('a[href*="api/software-download.php"]') if 'Synthetic browser acceptance download' in a.get_text(' ',strip=True)]
    check('My Software shows one verified release link with exact purchase unit source',
          len(download_links)==1
          and ('license='+str(license_id)) in download_links[0].get('href','')
          and ('purchase #'+str(invoice)+' · unit 1') in download_links[0].parent.get_text(' ',strip=True))
    add_install={'csrf':token(owned),'action':'license_domain_add','license_id':str(license_id),'domain':'second-http.example'}
    added=alice.post(portal,data=add_install,timeout=25)
    check('My Software can add a second purchased installation',
          'Installation domain registered' in added.text
          and db('SELECT domain FROM ci_license_domains WHERE license_id=? AND is_active=1 ORDER BY domain',[license_id])
              ==[{'domain':'second-http.example'},{'domain':'software-http.example'}])
    full=alice.get(portal,timeout=25)
    full_card=_license_card(soup,full,paid['license_key'])
    check('My Software hides add-install control at purchased seat limit',
          'Installations: 2 / 2' in full_card.get_text(' ',strip=True)
          and not full_card.select('input[name=action][value=license_domain_add]'))
    other_card=_license_card(soup,full,active_trial['license_key'])
    check('Another eligible license keeps its independent add-install control',
          'Installations: 1 / 2' in other_card.get_text(' ',strip=True)
          and _action_form(soup,full,'license_domain_add',license_id=active_trial['license_id']) is not None)
    third={'csrf':token(full),'action':'license_domain_add','license_id':str(license_id),'domain':'third-http.example'}
    denied_install=alice.post(portal,data=third,timeout=25)
    check('Generic client domain action cannot bypass software installation cap',
          'already has 2 active installations' in denied_install.text
          and db('SELECT domain FROM ci_license_domains WHERE license_id=? AND is_active=1 ORDER BY domain',[license_id])
              ==[{'domain':'second-http.example'},{'domain':'software-http.example'}])
    full=alice.get(portal,timeout=25)
    deactivate={
        'csrf':token(full),'action':'license_domain_deactivate',
        'license_id':str(license_id),'domain':'second-http.example'
    }
    deactivated=alice.post(portal,data=deactivate,timeout=25)
    reopened_card=_license_card(soup,deactivated,paid['license_key']).get_text(' ',strip=True)
    check('My Software can deactivate an installation and reopen the purchased seat',
          'Installation deactivated' in deactivated.text
          and 'Installations: 1 / 2' in reopened_card
          and 'Add installation domain' in reopened_card
          and db('SELECT domain FROM ci_license_domains WHERE license_id=? AND is_active=1',[license_id])
              ==[{'domain':'software-http.example'}])
    bypass={
        'csrf':token(deactivated),'action':'license_domain_add',
        'license_id':str(license_id),'domain':'cooldown-bypass.example'
    }
    bypass_result=alice.post(portal,data=bypass,timeout=25)
    check('Deactivate then add a different domain cannot bypass software replacement cooldown',
          'recently changed installations' in bypass_result.text.lower()
          and db('SELECT domain FROM ci_license_domains WHERE license_id=? AND is_active=1',[license_id])
              ==[{'domain':'software-http.example'}])
    single=alice.get(portal,timeout=25)
    deactivate_last={
        'csrf':token(single),'action':'license_domain_deactivate',
        'license_id':str(license_id),'domain':'software-http.example'
    }
    pending=alice.post(portal,data=deactivate_last,timeout=25)
    pending_card=_license_card(soup,pending,paid['license_key']).get_text(' ',strip=True)
    check('License with no active installation is shown as Pending deployment',
          'Pending deployment' in pending_card and 'Installations: 0 / 2' in pending_card
          and db('SELECT COUNT(*) AS n FROM ci_license_domains WHERE license_id=? AND is_active=1',[license_id])==[{'n':0}])
    add_again={
        'csrf':token(pending),'action':'license_domain_add',
        'license_id':str(license_id),'domain':'software-http.example'
    }
    active_again=alice.post(portal,data=add_again,timeout=25)
    check('Customer can redeploy an owned license without repurchase',
          'Installation domain registered' in active_again.text
          and 'Standard · Active' in _license_card(soup,active_again,paid['license_key']).get_text(' ',strip=True)
          and db('SELECT domain FROM ci_license_domains WHERE license_id=? AND is_active=1',[license_id])
              ==[{'domain':'software-http.example'}])
    chained_replace={
        'csrf':token(active_again),'action':'license_domain_replace',
        'license_id':str(license_id),'old_domain':'software-http.example',
        'new_domain':'cooldown-reset-bypass.example'
    }
    chained_result=alice.post(portal,data=chained_replace,timeout=25)
    check('Deactivate-reactivate cannot reset the software replacement cooldown',
          'recently changed installations' in chained_result.text.lower()
          and db('SELECT domain FROM ci_license_domains WHERE license_id=? AND is_active=1',[license_id])
              ==[{'domain':'software-http.example'}])
    cooldown_page=admin.get(licenses,timeout=25)
    cooldown_form=_action_form(soup,cooldown_page,'software_domain_policy')
    cooldown_data=form_data(cooldown_form)
    cooldown_data.update({'domain_cooldown_hours':'0'})
    cooldown_response=admin.post(licenses,data=cooldown_data,timeout=25)
    check('Owner can disable customer domain-move cooldown through actual policy form',
          'cooldown updated' in cooldown_response.text.lower()
          and db("SELECT value FROM ci_settings WHERE name='software_domain_change_cooldown_hours'")==[{'value':'0'}])
    check('Another customer cannot see the paid license or asset',
          'Synthetic browser acceptance download' not in bob.get(portal,timeout=25).text)
    owner_register=admin.get(licenses,timeout=25)
    check('Owner register exposes software issuance source, entitled versions and observed validation evidence',
          ('Verified invoice #'+str(invoice)) in owner_register.text
          and '1 active domain' in owner_register.text
          and 'Eligible customer releases' in owner_register.text
          and ('v'+paid['version']) in owner_register.text
          and 'License history' in owner_register.text
          and 'license.software.upgrade' in owner_register.text
          and 'Last successful validation' in owner_register.text
          and 'software-http.example' in owner_register.text
          and 'bucketed check' in owner_register.text)

    download=base+'/existing/api/software-download.php?id='+str(asset_id)+'&license='+str(license_id)
    good=alice.get(download,timeout=25)
    check('Owned software download returns exact verified private ZIP',
          good.status_code==200 and len(good.content)==paid['bytes']
          and hashlib.sha256(good.content).hexdigest()==paid['sha256']
          and good.headers.get('Content-Type')=='application/zip'
          and good.headers.get('Cache-Control')=='private, no-store')
    download_audit=db("SELECT detail FROM ci_audit WHERE action='software.download' ORDER BY id DESC LIMIT 1")
    check('Software download audit binds asset license invoice unit and package context',
          download_audit==[{'detail':'Asset '+str(asset_id)+' license '+str(license_id)
              +' invoice '+str(invoice)+' unit 1 package full group 0 downloaded'}])
    check('Foreign customer cannot download another tenant software ZIP',
          bob.get(download,timeout=25).status_code==404)
    wrong_entitlement=base+'/existing/api/software-download.php?id='+str(asset_id)+'&license='+str(orphan['license_id'])
    check('Owned product asset cannot be downloaded through a different incomplete entitlement',
          alice.get(wrong_entitlement,timeout=25).status_code==404)
    check('Ambiguous asset-only software download URL is refused',
          alice.get(base+'/existing/api/software-download.php?id='+str(asset_id),timeout=25).status_code==404)
    check('Anonymous software ZIP request is refused',
          requests.get(download,timeout=25).status_code==403)

    legacy_bundle=fixture('legacy-bundle',invoice)
    legacy_url=base+'/existing/api/bundle-download.php?id='+str(legacy_bundle['bundle_id'])
    check('Stale legacy website bundle record cannot expose software entitlement',
          alice.get(legacy_url,timeout=25).status_code==404)
    workspace=alice.get(base+'/existing/portal/index.php',timeout=25)
    check('Legacy Website licenses panel excludes software entitlements',
          paid['license_key'] not in workspace.text
          and 'Stale legacy software bundle' not in workspace.text)
    admin_register=admin.get(licenses,timeout=25)
    software_bundle_forms=[
        form for form in soup(admin_register).select('form')
        if (form.select_one('input[name=action]') is not None
            and form.select_one('input[name=action]').get('value')=='studio_license_bundle'
            and form.select_one('input[name=id]') is not None
            and form.select_one('input[name=id]').get('value')==str(license_id))
    ]
    check('Owner register hides legacy website bundle controls for software entitlement',
          not software_bundle_forms
          and 'legacy Website Core bundles are intentionally unavailable for this entitlement' in admin_register.text)

    support_admin=base+'/existing/admin/index.php?view=support'
    if (db("SELECT value FROM ci_settings WHERE name='support_schema_version'") != [{'value':'1'}]
            or db("SELECT value FROM ci_settings WHERE name='support_policy_confirmed'") != [{'value':'1'}]):
        response=submit(admin,support_admin,'support_migrate',{'confirm':'1'})
        check('Software support acceptance prepares support storage when needed',
              response.status_code==200
              and 'Owner account review is ready. Staff support access remains restricted until approved.' in response.text
              and soup(response).select_one('[name=action][value=support_migrate]') is None
              and db("SELECT name,value FROM ci_settings WHERE name IN ('support_schema_version','support_policy_confirmed') ORDER BY name")==[{'name':'support_policy_confirmed','value':'1'},{'name':'support_schema_version','value':'1'}])
    allowed=db('SELECT allowed FROM ci_support_clients WHERE client_id=1')
    if allowed != [{'allowed':1}]:
        chosen_form(admin,support_admin,'support_policy','client_id',1,{'allowed':'1'})
    started=chosen_form(admin,support_admin,'support_start','client_id',1,{})
    support_id=parse_qs(urlparse(started.url).query).get('support',[''])[0]
    check('Software support acceptance opens audited client context',
          len(support_id)==32 and 'Support session' in started.text)
    support_root=base+'/existing/portal/index.php?support='+support_id
    support_software=support_root+'&software=1'
    software_views_before=db(
        "SELECT COUNT(*) AS total FROM ci_support_events WHERE support_id=? AND actor_id=1 AND client_id=1 "
        "AND action='software.view' AND outcome='allowed'",[support_id])[0]['total']
    blocked=admin.get(support_software,timeout=25)
    blocked_page=soup(blocked)
    software_views_after=db(
        "SELECT COUNT(*) AS total FROM ci_support_events WHERE support_id=? AND actor_id=1 AND client_id=1 "
        "AND action='software.view' AND outcome='allowed'",[support_id])[0]['total']
    check('My Software is audited and read-only during administrator support context',
          blocked.status_code==200
          and 'Administrator review is read-only.' in blocked.text
          and software_views_after==software_views_before+1
          and blocked_page.select_one('[name=action][value=software_order_buy]') is None
          and blocked_page.select_one('[name=action][value^=license_domain_]') is None
          and blocked_page.select_one('[data-authorize-net]') is None
          and blocked_page.select_one('a[href*="api/software-download.php"]') is None)
    support_home=admin.get(support_root,timeout=25)
    forged_support={
        'csrf':token(support_home),
        'action':'license_domain_replace',
        'license_id':str(license_id),
        'old_domain':'software-http.example',
        'new_domain':'support-forged.example'
    }
    denied_before=db(
        "SELECT COUNT(*) AS total FROM ci_support_events WHERE support_id=? AND actor_id=1 AND client_id=1 "
        "AND action='action.blocked' AND outcome='denied'",[support_id])[0]['total']
    rejected=admin.post(support_root,data=forged_support,timeout=25)
    denied_after=db(
        "SELECT COUNT(*) AS total FROM ci_support_events WHERE support_id=? AND actor_id=1 AND client_id=1 "
        "AND action='action.blocked' AND outcome='denied'",[support_id])[0]['total']
    check('Support context cannot mutate customer software domain',
          rejected.status_code==200 and 'action is blocked during support' in rejected.text.lower()
          and denied_after==denied_before+1
          and db('SELECT domain FROM ci_license_domains WHERE license_id=? AND is_active=1',[license_id])
              ==[{'domain':'software-http.example'}])
    check('Support browser context cannot retrieve customer software ZIP',
          admin.get(download+'&support='+support_id,timeout=25).status_code==403)
    submit(admin,support_root,'support_end')

    visibility_page=admin.get(licenses,timeout=25)
    visibility_form=_action_form(soup,visibility_page,'software_asset_visibility',asset_id=asset_id)
    visibility=form_data(visibility_form)
    hidden=admin.post(licenses,data=visibility,timeout=25)
    check('Owner can make an immutable release owner-private through actual admin form',
          hidden.status_code==200
          and db('SELECT is_published FROM ci_software_assets WHERE id=?',[asset_id])==[{'is_published':0}])
    check('Owner-private release disappears from customer portal and direct download',
          'Synthetic browser acceptance download' not in alice.get(portal,timeout=25).text
          and alice.get(download,timeout=25).status_code==404)
    private_validation=requests.post(validate,json={
        'license_key':paid['license_key'],
        'domain':'software-http.example',
        'product_id':'SOFTWARE-HTTP-ACCEPT',
        'version':paid['version'],
    },timeout=25)
    check('Owner-private release is inconclusive for installed version validation, not a license revocation',
          private_validation.status_code==400
          and private_validation.json()=={'authorized':False,'error':'Unknown software version'})
    restore_page=admin.get(licenses,timeout=25)
    restore_form=_action_form(soup,restore_page,'software_asset_visibility',asset_id=asset_id)
    restore=form_data(restore_form)
    restored=admin.post(licenses,data=restore,timeout=25)
    restored_asset=db('SELECT is_published,released_at,created_at FROM ci_software_assets WHERE id=?',[asset_id])[0]
    check('Owner can restore customer visibility without changing immutable release identity or first release time',
          restored.status_code==200
          and restored_asset['is_published']==1
          and restored_asset['released_at']==paid['asset_released_at']
          and restored_asset['created_at']==paid['asset_created_at']
          and alice.get(download,timeout=25).status_code==200)

    entitlement=db('SELECT updates_until FROM ci_software_entitlements WHERE license_id=?',[license_id])[0]
    cutoff=datetime.strptime(entitlement['updates_until'],'%Y-%m-%d %H:%M:%S')
    future_release=(cutoff+timedelta(days=1)).strftime('%Y-%m-%d %H:%M:%S')
    db('UPDATE ci_software_assets SET released_at=? WHERE id=?',[future_release,asset_id])
    staged=db('SELECT created_at,released_at FROM ci_software_assets WHERE id=?',[asset_id])[0]
    check('Test fixture keeps private staging time inside entitlement while moving first release after cutoff',
          staged['created_at']==paid['asset_created_at'] and staged['released_at']==future_release)
    outside=requests.post(validate,json={
        'license_key':paid['license_key'],
        'domain':'software-http.example',
        'product_id':'SOFTWARE-HTTP-ACCEPT',
        'version':paid['version'],
    },timeout=25)
    check('Validation denies a release first made customer-visible after the update entitlement',
          outside.status_code==200 and outside.json()=={
              'authorized':False,
              'error':'Software version is outside this license update entitlement'
          })
    check('Direct download also denies a post-cutoff release even when staged earlier',
          alice.get(download,timeout=25).status_code==404)
    db('UPDATE ci_software_assets SET released_at=? WHERE id=?',[paid['asset_released_at'],asset_id])
    check('Restoring original first customer-release timestamp restores authorized download',
          alice.get(download,timeout=25).status_code==200)

    # Real domain-replacement action and cross-tenant denial.
    own=alice.get(portal,timeout=25)
    replace=_action_form(soup,own,'license_domain_replace',license_id=license_id)
    replace_data=form_data(replace);replace_data['new_domain']='software-moved.example'
    moved=alice.post(portal,data=replace_data,timeout=25)
    active=db('SELECT domain FROM ci_license_domains WHERE license_id=? AND is_active=1 ORDER BY domain',[license_id])
    check('Owner client can move its software installation domain through portal',
          active==[{'domain':'software-moved.example'}]
          and 'Domain replaced' in moved.text)

    foreign=bob.get(portal,timeout=25)
    forged={'csrf':token(foreign),'action':'license_domain_replace','license_id':str(license_id),
            'old_domain':'software-moved.example','new_domain':'foreign.example'}
    denied=bob.post(portal,data=forged,timeout=25)
    check('Foreign customer cannot move another tenant software license',
          'License not found' in denied.text
          and db('SELECT domain FROM ci_license_domains WHERE license_id=? AND is_active=1 ORDER BY domain',[license_id])
              ==[{'domain':'software-moved.example'}])
    owner_history=admin.get(licenses,timeout=25)
    check('Owner register retains software domain transfer history',
          'Registered domain history' in owner_history.text
          and 'software-http.example' in owner_history.text
          and 'deactivated' in owner_history.text
          and 'software-moved.example' in owner_history.text)

    # Chromium: real packaged My Software page renders without JS errors or overflow.
    context=browser.new_context(viewport={'width':1440,'height':1000},reduced_motion='reduce',has_touch=True)
    context.add_cookies([{'name':c.name,'value':c.value,'url':base+'/existing/'} for c in alice.cookies])
    p=context.new_page();errors=[];p.on('pageerror',lambda e:errors.append(str(e)))
    p.goto(portal);expect(p.get_by_role('heading',name='Software & Licenses')).to_be_visible()
    expect(p.get_by_text('SOFTWARE-HTTP-ACCEPT',exact=False).first).to_be_visible()
    p.screenshot(path=str(qa/'Software-Commerce-Desktop.png'),full_page=True)
    check('Software commerce desktop fits viewport',p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
    p.set_viewport_size({'width':390,'height':844})
    p.screenshot(path=str(qa/'Software-Commerce-Mobile.png'),full_page=True)
    check('Software commerce mobile fits viewport',p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
    check('Software commerce browser has no uncaught script errors',not errors)
    context.close()

    onboarding_zip=qa/'Software-Onboarding-Browser.zip'
    onboarding_zip.write_bytes(_onboarding_zip('Installed Browser Capture','4.0.0','SOFTWARE-INSTALLED-CAPTURE'))
    context=browser.new_context(viewport={'width':1440,'height':1000},reduced_motion='reduce')
    context.add_cookies([{'name':c.name,'value':c.value,'url':base+'/existing/'} for c in admin.cookies])
    p=context.new_page();onboarding_errors=[];p.on('pageerror',lambda e:onboarding_errors.append(str(e)))
    def expect_focus_with_evidence(locator,label):
        def active_element():
            return p.evaluate("""()=>{const node=document.activeElement;return {tag:node?.tagName||'',id:node?.id||'',name:node?.getAttribute?.('name')||'',type:node?.getAttribute?.('type')||''}}""")
        try:expect(locator).to_be_focused()
        except AssertionError as error:raise AssertionError(label+'; active_element='+json.dumps(active_element(),sort_keys=True)) from error
        active=active_element();check(label+' active element evidence '+json.dumps(active,sort_keys=True),active['id']==locator.get_attribute('id'))
    def submit_license_review(button, *, redirected):
        # Large installed histories can take longer to render than the default locator timeout.
        with p.expect_navigation(wait_until='domcontentloaded', timeout=40000) as navigation:
            button.click()
        response=navigation.value
        expected=licenses+'&license_review=1' if redirected else licenses
        check('License review completes the expected '+('redirect' if redirected else 'validation response'),
              response is not None and response.status==200 and response.url==expected
              and response.request.method==('GET' if redirected else 'POST'))

    def submit_license_redirect(button, destination, label):
        # A completed click can precede the redirected document on populated sites.
        action=button.inner_text().strip()
        with p.expect_navigation(wait_until='domcontentloaded', timeout=40000) as navigation:
            button.click()
        response=navigation.value
        previous=response.request.redirected_from if response is not None else None
        redirect=previous.response() if previous is not None else None
        check(f'{label} through the exact admin redirect after {action}',
              response is not None and response.status==200 and response.request.method=='GET'
              and response.url.split('#',1)[0]==destination
              and previous is not None and previous.method=='POST'
              and redirect is not None and redirect.status==303)

    def submit_license_step(button, step):
        submit_license_redirect(button, licenses+f'&license_wizard={step}', f'License wizard reaches step {step}')
        expect(license_wizard.get_by_role('heading',name=f'Step {step} of 6',exact=False)).to_be_visible()

    def advanced_quick_issue():
        details=p.locator('#license-create > details').filter(has_text='Advanced quick issue for experienced administrators')
        expect(details).to_have_count(1)
        return details
    def guided_license_form(step):
        root=p.locator('#license-create')
        if step<6:
            form=root.locator('form').filter(
                has=p.locator('input[name=action][value="software_license_wizard"]')).filter(
                has=p.locator(f'input[name=wizard_step][value="{step}"]')).filter(
                has=p.locator('button[name=wizard_move][value="next"]'))
        else:
            form=root.locator('form').filter(
                has=p.locator('input[name=action][value="software_license_review"]')).filter(
                has=p.get_by_role('button',name='Continue to exact policy review',exact=True))
        expect(form).to_have_count(1)
        return form
    p.goto(catalog);expect(p.get_by_role('heading',name='Add software',exact=True)).to_be_visible()
    onboarding=p.locator('#software-existing-package-tools')
    legacy_tools=onboarding.locator('details').first
    legacy_tools.locator('summary').click()
    expect(legacy_tools).to_have_js_property('open',True)
    check('Installed onboarding exposes browser upload progress and no server-path input',
          legacy_tools.locator('form[data-software-package-upload] progress[data-upload-progress]').count()==1
          and legacy_tools.locator('input[name=path], input[name=file_path]').count()==0)
    invalid_zip=qa/'Software-Onboarding-Invalid.zip';invalid_zip.write_bytes(b'not a ZIP package; retained only for the rejected browser upload')
    legacy_tools.locator('input[type=file][name=package]').set_input_files(str(invalid_zip))
    legacy_tools.get_by_role('button',name='Upload and review').click()
    expect(legacy_tools.locator('[data-upload-status]')).to_contain_text('Archive is not a readable ZIP.',timeout=40000)
    check('Rejected XHR upload keeps a recoverable form without replacing the document',
          p.locator('form[data-software-package-upload]').count()==1 and 'software_upload=' not in p.url)
    legacy_tools.locator('input[type=file][name=package]').set_input_files(str(onboarding_zip))
    legacy_tools.get_by_role('button',name='Upload and review').click()
    expect(p.get_by_text('Stored securely.',exact=False)).to_be_visible(timeout=40000)
    onboarding=p.locator('#software-existing-package-tools')
    legacy_tools=onboarding.locator('details').first
    expect_focus_with_evidence(onboarding,'Legacy upload review receives explicit application focus')
    expect(onboarding.locator('input[name=title]')).to_have_value('Installed Browser Capture')
    expect(onboarding.locator('input[name=version]')).to_have_value('4.0.0')
    check('Legacy upload success targets and opens the existing-package review section',
          urlparse(p.url).fragment=='software-existing-package-tools'
          and legacy_tools.evaluate('element => element.open'))
    review_url=p.url
    p.reload();expect(p.get_by_text('Stored securely.',exact=False)).to_be_visible(timeout=40000)
    check('XHR onboarding keeps its durable review URL across refresh',
          'software_upload=' in review_url and p.url==review_url
          and onboarding.locator('input[name=title]').input_value()=='Installed Browser Capture')
    p.screenshot(path=str(qa/'Software-Onboarding-Review-Desktop.png'),full_page=True)
    check('Software onboarding review desktop fits viewport',p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
    p.set_viewport_size({'width':390,'height':844})
    p.screenshot(path=str(qa/'Software-Onboarding-Review-Mobile.png'),full_page=True)
    check('Software onboarding review mobile fits viewport',p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
    p.set_viewport_size({'width':1440,'height':1000})
    p.get_by_role('button',name='Save draft product').click()
    expect(p.get_by_text('Draft software product saved.',exact=False)).to_be_visible(timeout=40000)
    onboarding=p.locator('#software-existing-package-tools');legacy_tools=onboarding.locator('details').first
    expect_focus_with_evidence(onboarding,'Legacy save review receives explicit application focus')
    check('Legacy save success keeps the advanced existing-product section visibly open',
          urlparse(p.url).fragment=='software-existing-package-tools'
          and 'software_product' in parse_qs(urlparse(p.url).query)
          and legacy_tools.evaluate('element => element.open'))
    check('Installed onboarding browser creates the exact reviewed draft product',
          db("SELECT status FROM ci_catalog_products WHERE sku='SOFTWARE-INSTALLED-CAPTURE'")==[{'status':'draft'}])
    check('Installed onboarding browser retains the reviewed package owner-private',
          db("SELECT is_published FROM ci_software_assets WHERE sku='SOFTWARE-INSTALLED-CAPTURE' AND version='4.0.0'")==[{'is_published':0}])
    p.goto(licenses+'#license-create')
    no_release_quick=advanced_quick_issue()
    no_release_quick.get_by_text('Advanced quick issue for experienced administrators',exact=True).click()
    no_release_quick.locator('[name=product_id]').select_option('SOFTWARE-INSTALLED-CAPTURE')
    no_release_quick.locator('[name=customer_id]').select_option('1')
    no_release_quick.locator('[name=domain]').fill('no-release.example')
    submit_license_review(no_release_quick.get_by_role('button',name='Review customer license'), redirected=True)
    expect(p.get_by_text('License issuance is unavailable until a customer release is approved.')).to_be_visible()
    p.get_by_role('link',name='Add another version').click()
    onboarding=p.locator('#software-existing-package-tools');legacy_tools=onboarding.locator('details').first
    expect(onboarding.get_by_role('heading',name='Existing software packages')).to_be_visible()
    expect_focus_with_evidence(onboarding,'Add another version receives explicit application focus')
    check('License review Add another version deep link opens the existing-product upload controls',
          urlparse(p.url).fragment=='software-existing-package-tools'
          and 'software_product' in parse_qs(urlparse(p.url).query)
          and legacy_tools.evaluate('element => element.open'))
    if onboarding_errors:
        raise AssertionError('Installed onboarding browser errors: '+repr(onboarding_errors))
    check('Installed onboarding browser saves without uncaught script errors',True)
    onboarding_zip.unlink();invalid_zip.unlink()

    wizard_visual_evidence=[]

    def capture_admin_wizard(label, slug):
        for size, width, height in (('Desktop',1440,1000),('Mobile',320,800)):
            target=qa/(slug+'-'+size+'.png')
            check(label+' '+size.lower()+' capture target is new',not target.exists())
            p.set_viewport_size({'width':width,'height':height})
            p.evaluate('async () => { if (document.fonts) await document.fonts.ready; }')
            check(label+' '+size.lower()+' uses the exact review viewport',
                  p.evaluate('innerWidth')==width and p.evaluate('innerHeight')==height)
            if label=='Product wizard step 5':
                rules=p.locator('.software-onboarding-layout > div > h4 + .table-wrap').first
                check('Product review '+size.lower()+' retains all six licensing columns',
                      rules.locator('th').count()==6 and rules.locator('th').last.text_content()=='Staging / development')
                if size=='Desktop':
                    check('Product review desktop shows every licensing column without horizontal scrolling',
                          rules.evaluate('''region => {
                            const box=region.getBoundingClientRect();
                            return region.clientWidth>0 && region.scrollWidth<=region.clientWidth+1
                              && [...region.querySelectorAll('th,td')].every(cell => {
                                const rect=cell.getBoundingClientRect();
                                return rect.left>=box.left-1 && rect.right<=box.right+1
                                  && cell.scrollWidth<=cell.clientWidth+1;
                              });
                          }'''))
            if label=='Product wizard step 2' and size=='Mobile':
                pricing_containment=p.evaluate('''() => {
                  const region=document.querySelector('.software-pricing-table');
                  const pane=region.closest('.software-onboarding-layout > div');
                  const form=region.closest('form');
                  const grid=region.closest('.software-onboarding-layout');
                  const compact=node=>{const box=node.getBoundingClientRect();return {left:box.left,right:box.right,width:box.width};};
                  const identify=node=>node.tagName.toLowerCase()
                    +(node.id?'#'+node.id:'')
                    +([...node.classList].slice(0,3).map(value=>'.'+value).join(''));
                  const clippedLocally=node=>{
                    const closed=node.closest('details:not([open])');
                    if(closed){
                      const summary=closed.querySelector(':scope > summary');
                      if(!summary||!summary.contains(node))return true;
                    }
                    const box=node.getBoundingClientRect();
                    for(let ancestor=node.parentElement;ancestor&&ancestor!==document.body;ancestor=ancestor.parentElement){
                      const overflowX=getComputedStyle(ancestor).overflowX;
                      if(!['auto','scroll','hidden','clip'].includes(overflowX))continue;
                      const boundary=ancestor.getBoundingClientRect();
                      if(box.left<boundary.left-1||box.right>boundary.right+1)return true;
                    }
                    return false;
                  };
                  const offenders=[...document.body.querySelectorAll('*')]
                    .filter(node=>node!==region&&!region.contains(node))
                    .map(node=>({element:node,node:identify(node),...compact(node)}))
                    .filter(item=>item.width>0&&item.right>innerWidth+1)
                    .filter(item=>!clippedLocally(item.element))
                    .map(({element,...item})=>item)
                    .slice(0,12);
                  const active=document.activeElement,activeStyle=active?getComputedStyle(active):null;
                  const activeRect=active?compact(active):null;
                  document.documentElement.scrollLeft=0;document.body.scrollLeft=0;region.scrollLeft=0;
                  const documentScrollStart=document.documentElement.scrollLeft;
                  const regionScrollStart=region.scrollLeft;
                  region.scrollLeft=Math.min(48,region.scrollWidth-region.clientWidth);
                  const documentScrollEnd=document.documentElement.scrollLeft;
                  const regionScrollEnd=region.scrollLeft;
                  region.scrollLeft=0;
                  const style=getComputedStyle(region);
                  return {innerWidth,documentWidth:document.documentElement.scrollWidth,
                    bodyWidth:document.body.scrollWidth,grid:compact(grid),pane:compact(pane),
                    form:compact(form),region:compact(region),regionClient:region.clientWidth,
                    regionScroll:region.scrollWidth,overflowX:style.overflowX,
                    activeName:active&&active.getAttribute('name'),activeInside:region.contains(active),
                    activeRect,activeOutlineWidth:activeStyle&&activeStyle.outlineWidth,
                    activeOutlineOffset:activeStyle&&activeStyle.outlineOffset,
                    documentScrollStart,documentScrollEnd,regionScrollStart,regionScrollEnd,offenders};
                }''')
                check('Product wizard step 2 mobile populated focused containment '+json.dumps(
                    pricing_containment,sort_keys=True,separators=(',',':')),
                    pricing_containment['innerWidth']==320
                    and pricing_containment['documentWidth']<=321
                    and pricing_containment['bodyWidth']<=321
                    and pricing_containment['grid']['left']>=-1
                    and pricing_containment['grid']['right']<=321
                    and pricing_containment['pane']['left']>=pricing_containment['grid']['left']-1
                    and pricing_containment['pane']['right']<=pricing_containment['grid']['right']+1
                    and pricing_containment['form']['left']>=pricing_containment['pane']['left']-1
                    and pricing_containment['form']['right']<=pricing_containment['pane']['right']+1
                    and pricing_containment['region']['left']>=pricing_containment['form']['left']-1
                    and pricing_containment['region']['right']<=pricing_containment['form']['right']+1
                    and pricing_containment['regionClient']>0
                    and pricing_containment['regionScroll']>pricing_containment['regionClient']
                    and pricing_containment['overflowX'] in ('auto','scroll')
                    and pricing_containment['activeName']=='price_1_year'
                    and pricing_containment['activeInside']
                    and pricing_containment['documentScrollStart']==0
                    and pricing_containment['documentScrollEnd']==0
                    and pricing_containment['regionScrollStart']==0
                    and pricing_containment['regionScrollEnd']>0
                    and pricing_containment['offenders']==[])
            if size=='Mobile':
                progress_containment=p.evaluate('''() => {
                  const region=document.querySelector('.admin-wizard-progress > ol');
                  const boundary=region&&region.parentElement;
                  const compact=node=>{const box=node.getBoundingClientRect();return {
                    left:box.left,right:box.right,width:box.width};};
                  if(!region||!boundary)return {missing:true};
                  const boundaryStyle=getComputedStyle(boundary);
                  const regionStyle=getComputedStyle(region);
                  const describe=node=>{const box=node.getBoundingClientRect(),style=getComputedStyle(node);return {
                    tag:node.tagName.toLowerCase(),id:node.id,className:typeof node.className==='string'?node.className:'',
                    name:node.getAttribute('name'),left:box.left,right:box.right,width:box.width,
                    clientWidth:node.clientWidth,scrollWidth:node.scrollWidth,minWidth:style.minWidth,maxWidth:style.maxWidth,
                    overflowX:style.overflowX,whiteSpace:style.whiteSpace};};
                  const locallyContained=node=>{const box=node.getBoundingClientRect();
                    for(let ancestor=node.parentElement;ancestor&&ancestor!==document.body;ancestor=ancestor.parentElement){
                      if(region===ancestor||region.contains(node))return true;
                      const overflowX=getComputedStyle(ancestor).overflowX;
                      if(!['auto','scroll','hidden','clip'].includes(overflowX))continue;
                      const edge=ancestor.getBoundingClientRect();
                      if(box.left<edge.left-1||box.right>edge.right+1)return true;
                    }return false;};
                  const nodes=[...document.body.querySelectorAll('*')];
                  const rightOffenders=nodes.filter(node=>node.getBoundingClientRect().right>innerWidth+1&&!locallyContained(node)).slice(0,20).map(describe);
                  const leftOffenders=nodes.filter(node=>node.getBoundingClientRect().left < -1&&!locallyContained(node)).slice(0,8).map(describe);
                  document.documentElement.scrollLeft=0;document.body.scrollLeft=0;region.scrollLeft=0;
                  const documentScrollStart=document.documentElement.scrollLeft;
                  const bodyScrollStart=document.body.scrollLeft;
                  const regionScrollStart=region.scrollLeft;
                  region.scrollLeft=region.scrollWidth-region.clientWidth;
                  const documentScrollEnd=document.documentElement.scrollLeft;
                  const bodyScrollEnd=document.body.scrollLeft;
                  const regionScrollEnd=region.scrollLeft;
                  region.scrollLeft=0;
                  return {missing:false,innerWidth,documentWidth:document.documentElement.scrollWidth,
                    bodyWidth:document.body.scrollWidth,boundary:compact(boundary),region:compact(region),
                    boundaryClient:boundary.clientWidth,boundaryScroll:boundary.scrollWidth,
                    boundaryOverflowX:boundaryStyle.overflowX,
                    boundaryOverflowClipMargin:boundaryStyle.overflowClipMargin,
                    regionClient:region.clientWidth,regionScroll:region.scrollWidth,
                    regionOverflowX:regionStyle.overflowX,regionContain:regionStyle.contain,
                    documentScrollStart,documentScrollEnd,bodyScrollStart,bodyScrollEnd,
                    regionScrollStart,regionScrollEnd,steps:region.children.length,rightOffenders,leftOffenders};
                }''')
                check(label+' mobile progress containment '+json.dumps(
                    progress_containment,sort_keys=True,separators=(',',':')),
                    not progress_containment.get('missing')
                    and progress_containment['innerWidth']==320
                    and progress_containment['documentWidth']<=321
                    and progress_containment['bodyWidth']<=321
                    and progress_containment['boundary']['left']>=-1
                    and progress_containment['boundary']['right']<=321
                    and progress_containment['region']['left']>=progress_containment['boundary']['left']-1
                    and progress_containment['region']['right']<=progress_containment['boundary']['right']+1
                    and progress_containment['boundaryClient']>0
                    and progress_containment['regionClient']>0
                    and progress_containment['regionScroll']>progress_containment['regionClient']
                    and progress_containment['boundaryOverflowX'] in ('hidden','clip')
                    and progress_containment['regionOverflowX'] in ('auto','scroll')
                    and 'inline-size' in progress_containment['regionContain']
                    and progress_containment['documentScrollStart']==0
                    and progress_containment['documentScrollEnd']==0
                    and progress_containment['bodyScrollStart']==0
                    and progress_containment['bodyScrollEnd']==0
                    and progress_containment['regionScrollStart']==0
                    and progress_containment['regionScrollEnd']>0
                    and progress_containment['steps'] in (5,6))
            check(label+' '+size.lower()+' fits viewport',
                  p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
            if size=='Mobile':
                check(label+' mobile uses the collapsed navigation chrome',
                      not p.locator('.admin-sidebar').is_visible()
                      and p.locator('.sidebar-toggle').is_visible())
            else:
                check(label+' desktop retains the primary navigation chrome',
                      p.locator('.admin-sidebar').is_visible())
            image=p.screenshot(full_page=True,animations='disabled')
            target.write_bytes(image)
            digest=hashlib.sha256(image).hexdigest()
            check(label+' '+size.lower()+' capture is a nonempty PNG',
                  len(image)>8 and image.startswith(b'\x89PNG\r\n\x1a\n'))
            wizard_visual_evidence.append({
                'file':target.name,
                'label':label,
                'viewport':{'width':width,'height':height},
                'bytes':len(image),
                'sha256':digest,
            })
        p.set_viewport_size({'width':1440,'height':1000})

    # The ordinary five-step product flow stays compact, preserves its draft,
    # and reaches exact package review without exposing legacy SKU tools.
    guided_zip=qa/'Software-Product-Wizard.zip'
    guided_zip.write_bytes(_onboarding_zip('Installed Guided Product','5.0.0'))
    p.goto(catalog)
    navigation=p.locator('[data-admin-navigation]')
    navigation_search=p.locator('[data-admin-nav-search]')
    navigation_status=p.locator('[data-admin-nav-search-status]')
    catalog_group=navigation.locator('[data-nav-group="catalog"]')
    clients_group=navigation.locator('[data-nav-group="clients"]')
    expect(navigation_search).to_be_visible()
    expect(catalog_group).to_have_attribute('open','')
    expect(catalog_group).to_have_attribute('data-active','true')
    clients_group.locator('summary').click()
    expect(clients_group).to_have_attribute('open','')
    navigation_search.fill('license')
    expect(navigation_status).to_have_text('1 administration page found')
    visible_navigation=navigation.locator('a[data-nav-item]:visible')
    check('Installed administration search narrows organized navigation to the matching page',
          visible_navigation.count()==1
          and visible_navigation.first.inner_text().strip()=='Licenses & software')
    navigation_search.press('Escape')
    expect(navigation_search).to_have_value('')
    expect(navigation_status).to_have_text('')
    expect(clients_group).to_have_attribute('open','')
    check('Installed administration search restores the disclosure state captured before filtering',
          catalog_group.get_attribute('open') is not None
          and clients_group.get_attribute('open') is not None)
    clients_group.locator('summary').click()
    expect(clients_group).not_to_have_attribute('open','')
    p.set_viewport_size({'width':320,'height':800})
    navigation_toggle=p.locator('.sidebar-toggle')
    expect(navigation_toggle).to_be_visible()
    navigation_toggle.click()
    expect(navigation_toggle).to_have_attribute('aria-expanded','true')
    expect(p.locator('.admin-sidebar')).to_be_visible()
    check('Installed administration mobile drawer opens without horizontal overflow',
          p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'))
    p.keyboard.press('Escape')
    expect(navigation_toggle).to_have_attribute('aria-expanded','false')
    check('Installed administration mobile drawer Escape restores toggle focus',
          navigation_toggle.evaluate('(node)=>node===document.activeElement'))
    p.set_viewport_size({'width':1440,'height':1000})
    add_software=p.locator('a.catalog-primary-action').filter(has_text='Add software')
    add_software.click()
    wizard=p.locator('#software-onboarding')
    expect(wizard.get_by_role('heading',name='Create software product')).to_be_visible()
    expect(wizard).to_be_focused()
    check('Ordinary Add software CTA opens only the guided wizard',
          parse_qs(urlparse(p.url).query).get('software_wizard_step')==['1']
          and urlparse(p.url).fragment=='software-onboarding'
          and not p.locator('#catalog-advanced-tools').evaluate('element => element.open'))
    check('Installed product wizard starts with one edition instead of five empty cards',
          wizard.locator('[data-software-edition]:visible').count()==1
          and wizard.locator('[data-software-edition]').count()==6
          and not p.locator('#software-existing-package-tools details').first.evaluate('element => element.open'))
    help_toggle=wizard.locator('.admin-context-help > summary').first
    help_toggle.focus();p.keyboard.press('Enter')
    expect(help_toggle.locator('..')).to_have_attribute('open','')
    p.keyboard.press('Enter')
    add_edition=wizard.locator('[data-software-edition-add]')
    add_edition.focus();p.keyboard.press('Enter')
    expect(wizard.locator('[data-software-edition="1"]')).to_be_visible()
    check('Installed product wizard add-edition control moves keyboard focus to the new name',
          p.evaluate('document.activeElement && document.activeElement.name')=='edition_name_1')
    check('Installed product wizard binds two visible editions before validation',
          wizard.locator('[data-software-edition-count]').input_value()=='2'
          and wizard.locator('[data-software-edition]:visible').count()==2)
    wizard.locator('[name=software_name]').fill('Installed Guided Product')
    wizard.locator('[name=software_description]').fill('Generic installed-browser wizard acceptance product.')
    wizard.locator('[name=edition_name_0]').fill('Lite')
    wizard.locator('[name=edition_description_0]').fill('Entry edition')
    wizard.locator('[name=edition_name_1]').fill('Lite')
    wizard.locator('[name=edition_description_1]').fill('Professional edition')
    wizard.locator('button[name=wizard_target][value="1"]').click()
    duplicate_alerts=p.get_by_role('alert')
    expect(duplicate_alerts).to_have_count(1)
    expect(wizard.get_by_role('alert')).to_contain_text('Each edition needs a different name.')
    check('Installed product validation recovers the posted software name',
          wizard.locator('[name=software_name]').input_value()=='Installed Guided Product')
    check('Installed product validation recovers the posted first edition name',
          wizard.locator('[name=edition_name_0]').input_value()=='Lite')
    check('Installed product validation recovers the posted duplicate edition name',
          wizard.locator('[name=edition_name_1]').input_value()=='Lite')
    check('Installed product validation recovers the authenticated edition count',
          wizard.locator('[data-software-edition-count]').input_value()=='2')
    check('Installed product validation server-renders exactly the recovered edition cards',
          wizard.locator('[data-software-edition]:visible').count()==2)
    wizard.locator('[name=edition_name_1]').fill('Professional Edition for Independent Agencies')
    wizard.locator('button[name=wizard_target][value="1"]').click()
    expect(wizard.locator('[name=software_name]')).to_have_value('Installed Guided Product')
    saved_drafts=db("SELECT request_key,state,revision,SHA2(document,256) AS document_sha256,JSON_UNQUOTE(JSON_EXTRACT(document,'$.name')) AS name,JSON_UNQUOTE(JSON_EXTRACT(document,'$.description')) AS description FROM ci_software_product_drafts WHERE actor_id=1 AND state='editing' ORDER BY updated_at DESC LIMIT 1")
    p.goto(licenses);p.goto(catalog)
    p.locator('a.catalog-primary-action').filter(has_text='Add software').click()
    wizard=p.locator('#software-onboarding');expect(wizard).to_be_focused()
    check('Installed product wizard resumes its durable saved draft after leaving the page',
          len(saved_drafts)==1 and saved_drafts[0]['state']=='editing'
          and saved_drafts[0]['name']=='Installed Guided Product'
          and wizard.locator('[data-software-edition]:visible').count()==2
          and wizard.locator('[name=edition_name_1]').input_value()=='Professional Edition for Independent Agencies')
    alternate=fixture('wizard-draft',1);p.reload();wizard=p.locator('#software-onboarding')
    stale_save=context.new_page();stale_save.goto(p.url);stale_discard=context.new_page();stale_discard.goto(p.url)
    resume_details=wizard.locator('details').filter(has_text='Resume another saved draft')
    resume_details.locator('summary').click()
    resume_form=resume_details.locator('form').filter(
        has=p.locator(f'[name="draft_key"][value="{alternate["request_key"]}"]'))
    resume_form.get_by_role('button',name='Resume Browser alternate draft 1',exact=False).click()
    expect(wizard.get_by_role('heading',name='Pricing and billing')).to_be_visible()
    resumed_choices=wizard.locator('details').filter(has_text='Resume another saved draft')
    resumed_choices.locator('summary').click()
    expect(resumed_choices.get_by_role(
        'button',name='Resume Browser alternate draft 1',exact=False)).to_have_count(0)
    expect(resumed_choices.get_by_role(
        'button',name='Resume Installed Guided Product',exact=False)).to_be_visible()
    check('Installed product wizard resumes the alternate draft at its next saved step',
          parse_qs(urlparse(p.url).query).get('software_wizard_step')==['2'])
    stale_step=stale_save.locator('form').filter(
        has=stale_save.locator('[name=action][value="catalog_software_wizard_step"]')).first
    stale_step.locator('[name=software_description]').fill('A stale tab must not overwrite the resumed draft.')
    stale_step.locator('button[name=wizard_target][value="1"]').click()
    stale_recovery=stale_save.locator('#software-onboarding')
    expect(stale_save.get_by_role('alert')).to_have_count(1)
    expect(stale_recovery.get_by_role('alert')).to_contain_text('This software wizard form is stale.')
    expect(stale_recovery.get_by_role('heading',name='Product information')).to_be_visible()
    authoritative_step=stale_recovery.locator('form').filter(
        has=stale_save.locator('[name=action][value="catalog_software_wizard_step"]')).first
    expect(authoritative_step.locator('[name=wizard_draft_key]')).to_have_value(alternate['request_key'])
    expect(authoritative_step.locator('[name=software_name]')).to_have_value('Browser alternate draft 1')
    expect(authoritative_step.locator('[name=software_description]')).to_have_value(
        'Synthetic same-session resume and stale-form acceptance fixture.')
    original_after_stale=db("SELECT request_key,state,revision,SHA2(document,256) AS document_sha256,JSON_UNQUOTE(JSON_EXTRACT(document,'$.name')) AS name,JSON_UNQUOTE(JSON_EXTRACT(document,'$.description')) AS description FROM ci_software_product_drafts WHERE request_key=?",[saved_drafts[0]['request_key']])
    check('Stale wizard save preserves the exact original draft document and revision',
          original_after_stale==saved_drafts)
    authoritative_after_stale=db("SELECT state,JSON_UNQUOTE(JSON_EXTRACT(document,'$.name')) AS name,JSON_UNQUOTE(JSON_EXTRACT(document,'$.description')) AS description FROM ci_software_product_drafts WHERE request_key=?",[alternate['request_key']])
    check('Stale wizard response renders authoritative resumed-draft values',
          len(authoritative_after_stale)==1
          and authoritative_after_stale[0]['state']=='editing'
          and authoritative_after_stale[0]['name']=='Browser alternate draft 1'
          and authoritative_after_stale[0]['description']=='Synthetic same-session resume and stale-form acceptance fixture.')
    authoritative_step.locator('button[name=wizard_target][value="1"]').click()
    expect(stale_save.get_by_role('alert')).to_have_count(0)
    expect(stale_recovery.get_by_role('heading',name='Product information')).to_be_visible()
    authoritative_step=stale_recovery.locator('form').filter(
        has=stale_save.locator('[name=action][value="catalog_software_wizard_step"]')).first
    expect(authoritative_step.locator('[name=wizard_draft_key]')).to_have_value(alternate['request_key'])
    authoritative_after_fresh_save=db("SELECT state,revision,JSON_UNQUOTE(JSON_EXTRACT(document,'$.name')) AS name,JSON_UNQUOTE(JSON_EXTRACT(document,'$.description')) AS description FROM ci_software_product_drafts WHERE request_key=?",[alternate['request_key']])
    check('Fresh authoritative Step 1 save advances only the resumed draft revision',
          len(authoritative_after_fresh_save)==1
          and authoritative_after_fresh_save[0]['state']=='editing'
          and int(authoritative_after_fresh_save[0]['revision'])==int(alternate['revision'])+1
          and authoritative_after_fresh_save[0]['name']=='Browser alternate draft 1'
          and authoritative_after_fresh_save[0]['description']=='Synthetic same-session resume and stale-form acceptance fixture.')
    stale_discard_form=stale_discard.locator('form').filter(
        has=stale_discard.locator('[name=action][value="catalog_software_wizard_discard"]'))
    stale_discard_form.locator('[name=confirm]').check();stale_discard_form.get_by_role('button',name='Discard draft').click()
    expect(stale_discard.get_by_role('alert')).to_have_count(1)
    stale_discard_recovery=stale_discard.locator('#software-onboarding')
    expect(stale_discard_recovery.get_by_role('alert')).to_contain_text('This software wizard form is stale.')
    expect(stale_discard_recovery.get_by_role('heading',name='Product information')).to_be_visible()
    expect(stale_discard_recovery.locator('form').filter(
        has=stale_discard.locator('[name=action][value="catalog_software_wizard_step"]')).first
        .locator('[name=wizard_draft_key]')).to_have_value(alternate['request_key'])
    retained_two_tabs=db("SELECT request_key,state,JSON_UNQUOTE(JSON_EXTRACT(document,'$.name')) AS name FROM ci_software_product_drafts WHERE request_key IN (?,?) ORDER BY request_key",
                         [saved_drafts[0]['request_key'],alternate['request_key']])
    check('Installed two-tab wizard refuses stale save and discard after exact resume',
          len(retained_two_tabs)==2 and all(row['state']=='editing' for row in retained_two_tabs)
          and sorted(row['name'] for row in retained_two_tabs)==['Browser alternate draft 1','Installed Guided Product'])
    p.reload();wizard=p.locator('#software-onboarding')
    current_details=wizard.locator('details').filter(has_text='Resume another saved draft');current_details.locator('summary').click()
    current_form=current_details.locator('form').filter(
        has=p.locator(f'[name="draft_key"][value="{saved_drafts[0]["request_key"]}"]'))
    current_form.get_by_role('button',name='Resume Installed Guided Product',exact=False).click()
    expect(wizard.get_by_role('heading',name='Pricing and billing')).to_be_visible()
    expect(wizard.locator('form').filter(
        has=p.locator('[name=action][value="catalog_software_wizard_step"]')).first
        .locator('[name=wizard_draft_key]')).to_have_value(saved_drafts[0]['request_key'])
    wizard.get_by_role('link',name='Previous').click()
    expect(wizard.get_by_role('heading',name='Product information')).to_be_visible()
    expect(wizard.locator('[name=software_name]')).to_have_value('Installed Guided Product')
    stale_save.close();stale_discard.close()
    capture_admin_wizard('Product wizard step 1','Software-Product-Wizard-Step-1')
    wizard.locator('button[name=wizard_target][value="2"]').click()
    expect(wizard.get_by_role('heading',name='Pricing and billing')).to_be_visible()
    for edition in range(2):
        for term, price in [('once','49.00'),('month','9.00'),('year','90.00')]:
            wizard.locator(f'[name="offer_{edition}_{term}"]').check()
            wizard.locator(f'[name="price_{edition}_{term}"]').fill(price)
    capture_admin_wizard('Product wizard step 2','Software-Product-Wizard-Step-2')
    p.set_viewport_size({'width':320,'height':800})
    check('Product wizard step 2 containment probe uses the exact mobile viewport',
          p.evaluate('innerWidth')==320 and p.evaluate('innerHeight')==800)
    pricing_region=wizard.get_by_role('region',name='Edition pricing and billing options',exact=True)
    check('Product wizard step 2 exposes one exact pricing region',pricing_region.count()==1)
    pricing_geometry=pricing_region.evaluate('''element => {
      const box=element.getBoundingClientRect(),pane=element.closest('.software-onboarding-layout > div').getBoundingClientRect(),grid=element.closest('.software-onboarding-layout').getBoundingClientRect(),style=getComputedStyle(element);
      element.scrollLeft=0;const scrollStart=element.scrollLeft;
      element.scrollLeft=Math.min(48,element.scrollWidth-element.clientWidth);const scrollEnd=element.scrollLeft;
      element.scrollLeft=0;element.focus();
      return {left:box.left,right:box.right,client:element.clientWidth,scroll:element.scrollWidth,tabIndex:element.tabIndex,paneLeft:pane.left,paneRight:pane.right,gridLeft:grid.left,gridRight:grid.right,overflowX:style.overflowX,scrollStart,scrollEnd,focused:document.activeElement===element};
    }''')
    check('Product wizard step 2 mobile contains the pricing matrix in a keyboard-reachable local scroller',
          p.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
          and pricing_geometry['gridLeft']>=-1 and pricing_geometry['gridRight']<=p.evaluate('innerWidth')+1
          and pricing_geometry['paneLeft']>=pricing_geometry['gridLeft']-1
          and pricing_geometry['paneRight']<=pricing_geometry['gridRight']+1
          and pricing_geometry['left']>=pricing_geometry['paneLeft']-1
          and pricing_geometry['right']<=pricing_geometry['paneRight']+1
          and pricing_geometry['overflowX'] in ('auto','scroll')
          and pricing_geometry['scroll']>pricing_geometry['client']
          and pricing_geometry['scrollStart']==0 and pricing_geometry['scrollEnd']>0
          and pricing_geometry['tabIndex']==0 and pricing_geometry['focused'])
    for width in (320, 390, 768, 1440):
        p.set_viewport_size({'width':width,'height':800})
        pricing_region.evaluate('r => { r.scrollLeft = 0; r.focus(); }')
        check(f'Pricing starts with a readable offer and edition names at {width}px',
              pricing_region.evaluate('''r => {
                const box=r.getBoundingClientRect(),field=r.querySelector('[name=price_0_once]').getBoundingClientRect();
                const hint=document.getElementById(r.getAttribute('aria-describedby'));
                return field.width>=92 && field.left>=box.left-1 && field.right<=box.right+1
                    && [...r.querySelectorAll('tbody th')].every(th=>th.scrollWidth<=th.clientWidth+1)
                    && (r.scrollWidth<=r.clientWidth || (hint && hint.offsetHeight && hint.textContent.includes('Tab')));
              }'''))
        visible=[]
        for index in range(24):
            p.keyboard.press('Tab')
            # Responsive reflow can start a smooth scroll. Observe focus without moving it.
            p.wait_for_function('''() => {
                const el=document.activeElement, a=el.getBoundingClientRect();
                return document.elementFromPoint(a.x+a.width/2,a.y+a.height/2)===el;
            }''',timeout=3000)
            visible.append(pricing_region.evaluate('''r => {
                const el=document.activeElement, a=el.getBoundingClientRect(), b=r.getBoundingClientRect();
                return r.contains(el) && a.left>=b.left-1 && a.right<=b.right+1
                    && document.elementFromPoint(a.x+a.width/2,a.y+a.height/2)===el && el.name;
            }'''))
        check(f'Keyboard reaches every visible price and trial control at {width}px',
              visible==[f'{field}_{i}_{term}' for i in range(2) for term in ('once','month','year')
                        for field in ('offer','price','trial','trial_days')])
    p.set_viewport_size({'width':1440,'height':1000})
    wizard.locator('button[name=wizard_target][value="3"]').click()
    expect(wizard.get_by_role('heading',name='Licensing rules')).to_be_visible()
    first_rules=wizard.locator('fieldset.workspace-card').first
    rule_help_topics=['Maximum lifetime activations','Support entitlement','Staging domains',
                      'Development domains','Domain restriction','License duration']
    check('Installed licensing step exposes both edition rule sets without internal SKU input',
          wizard.locator('fieldset.workspace-card').count()==2
          and wizard.locator('input[name=sku],input[name^="product_id"]').count()==0)
    check('Installed licensing step provides accessible help for every advanced edition rule',
          all(first_rules.locator(f'.admin-context-help > summary[aria-label="Help: {topic}"]').count()==1
              for topic in rule_help_topics))
    duration_help=first_rules.locator('.admin-context-help > summary[aria-label="Help: License duration"]')
    # A stationary pointer can land on this control during the step transition.
    p.mouse.move(0,0)
    expect(duration_help.locator('..')).not_to_have_attribute('open','')
    duration_help.focus();p.keyboard.press('Enter')
    expect(duration_help.locator('..')).to_have_attribute('open','')
    expect(duration_help.locator('..')).to_contain_text('cannot be combined with a recurring offer')
    capture_admin_wizard('Product wizard step 3 contextual help','Software-Product-Wizard-Step-3-Help')
    p.keyboard.press('Enter')
    capture_admin_wizard('Product wizard step 3','Software-Product-Wizard-Step-3')
    wizard.locator('button[name=wizard_target][value="4"]').click()
    expect(wizard.get_by_role('heading',name='Packages and releases')).to_be_visible()
    wizard.locator('[name=version]').fill('5.0.0')
    wizard.locator('[name=release_notes]').fill('Installed product wizard acceptance release.')
    wizard.locator('[name=installation_instructions]').fill('Install the shared package through an approved private channel.')
    wizard.locator('input[type=file][name=package]').set_input_files(str(guided_zip))
    capture_admin_wizard('Product wizard step 4','Software-Product-Wizard-Step-4')
    wizard.get_by_role('button',name='Validate package and continue').click()
    expect(wizard.get_by_role('heading',name='Review and create')).to_be_visible(timeout=40000)
    check('Installed product wizard review keeps legacy compatibility and explicit-SKU tools collapsed',
          'software_wizard_upload=' in p.url
          and not p.locator('#software-existing-package-tools details').first.evaluate('element => element.open')
          and not p.locator('#catalog-advanced-tools').evaluate('element => element.open'))
    capture_admin_wizard('Product wizard step 5','Software-Product-Wizard-Step-5')
    wizard.get_by_role('button',name='Create 6 draft offering(s)').click()
    expect(p.get_by_text('6 private draft offering(s) created',exact=False)).to_be_visible(timeout=40000)
    created_offers=db("SELECT sku,status,term FROM ci_catalog_products WHERE sku LIKE 'SOFTWARE-INSTALLED-GUIDED-PRODUCT-%' ORDER BY sku")
    check('Installed final create consumes its reviewed binding and retains a private generic six-offer graph',
          len(created_offers)==6 and all(row['status']=='draft' for row in created_offers)
          and sorted(row['term'] for row in created_offers)==['month','month','once','once','year','year'])
    guided_zip.unlink()

    # The six-step license flow uses the already approved synthetic software
    # product and finishes through the real one-time key confirmation screen.
    p.goto(licenses+'#license-create')
    license_wizard=p.locator('#license-create')
    expect(license_wizard.get_by_role('heading',name='Step 1 of 6',exact=False)).to_be_visible()
    actions=p.locator('#licensing-overview .admin-page-actions > a')
    for width in (320, 390):
        p.set_viewport_size({'width':width,'height':800})
        summary=p.locator('section[aria-labelledby="software-overview-title"]')
        check(f'Licensing summary and product names keep whole words at {width}px',
              summary.locator('.card-header').count() >= 2
              and summary.evaluate(r'''section => [...section.querySelectorAll('.card-header')].every(header => {
                  const title = header.querySelector('h3, h4');
                  const badge = header.lastElementChild;
                  const box = header.getBoundingClientRect();
                  const label = badge.getBoundingClientRect();
                  if (!title || !title.firstChild || label.left < box.left || label.right > box.right) return false;
                  const text = title.firstChild;
                  return [...text.data.matchAll(/\S+/g)].every(word => {
                      const range = document.createRange();
                      range.setStart(text, word.index);
                      range.setEnd(text, word.index + word[0].length);
                      return range.getClientRects().length === 1;
                  });
              })'''))
        check(f'All edition offers and statuses remain visible at {width}px',
              summary.locator('tbody tr').count() >= 2
              and summary.evaluate(r'''section => [...section.querySelectorAll('.table-wrap')].every(region =>
                  region.scrollWidth <= region.clientWidth + 1 &&
                  [...region.querySelectorAll('tbody th, tbody td, .chip, .status-badge')].every(cell => {
                      const box = cell.getBoundingClientRect();
                      const bounds = region.getBoundingClientRect();
                      return box.width > 0 && cell.scrollWidth <= cell.clientWidth + 1
                          && box.left >= bounds.left - 1 && box.right <= bounds.right + 1;
                  }))'''))
        check(f'Licensing overview actions have readable labels and full touch targets at {width}px',
              actions.all_text_contents()==['Add software','Create license']
              and actions.evaluate_all('''links => links.every(link => {
                  const box = link.getBoundingClientRect();
                  const text = document.createRange();
                  text.selectNodeContents(link);
                  const lines = text.getClientRects();
                  return box.left >= 0 && box.right <= innerWidth && box.height >= 44
                      && lines.length === 1 && lines[0].width > 0
                      && lines[0].left >= box.left && lines[0].right <= box.right;
              })'''))
    p.set_viewport_size({'width':1440,'height':1000})
    quick_issue=advanced_quick_issue()
    check('Installed license wizard keeps the experienced quick-issue form collapsed',
          not quick_issue.evaluate('element => element.open'))
    quick_issue.get_by_text('Advanced quick issue for experienced administrators',exact=True).click();expect(quick_issue).to_have_js_property('open',True)
    quick_issue.locator('[name=product_id]').select_option('SOFTWARE-HTTP-ACCEPT')
    quick_issue.locator('[name=customer_id]').select_option('1')
    quick_issue.locator('[name=domain]').fill('invalid domain')
    submit_license_review(quick_issue.get_by_role('button',name='Review customer license'), redirected=False)
    license_wizard=p.locator('#license-create');quick_issue=advanced_quick_issue()
    expect(p.get_by_role('alert')).to_contain_text('Invalid installation domain.')
    check('Quick-issue validation overrides the stale stored review and reopens current corrective values',
          quick_issue.evaluate('element => element.open')
          and quick_issue.locator('[name=product_id]').input_value()=='SOFTWARE-HTTP-ACCEPT'
          and quick_issue.locator('[name=customer_id]').input_value()=='1'
          and quick_issue.locator('[name=domain]').input_value()=='invalid domain')
    p.goto(licenses+'#license-create');license_wizard=p.locator('#license-create')
    capture_admin_wizard('License wizard step 1','Software-License-Wizard-Step-1')
    license_form=guided_license_form(1)
    license_form.locator('[name=catalog_sku]').fill('SOFTWARE-HTTP-ACCEPT')
    submit_license_step(license_form.get_by_role('button',name='Continue to edition'), 2)
    expect(license_wizard.get_by_text('Normalized catalog relationships group billing options',exact=False)).to_be_visible()
    capture_admin_wizard('License wizard step 2','Software-License-Wizard-Step-2')
    license_form=guided_license_form(2)
    license_form.locator('[name=edition_key]').select_option(index=1)
    submit_license_step(license_form.get_by_role('button',name='Continue to license type'), 3)
    license_form=guided_license_form(3)
    license_form.locator('[name=product_id]').select_option('SOFTWARE-HTTP-ACCEPT')
    license_form.locator('[name=license_type]').select_option('standard')
    billing_help=license_wizard.locator('.admin-context-help > summary[aria-label="Help: Billing option"]')
    billing_help.focus();p.keyboard.press('Enter')
    expect(billing_help.locator('..')).to_have_attribute('open','')
    expect(billing_help.locator('..')).to_contain_text('only customer-authorized checkout can enroll automatic renewal')
    capture_admin_wizard('License wizard step 3 contextual help','Software-License-Wizard-Step-3-Help')
    p.keyboard.press('Enter')
    capture_admin_wizard('License wizard step 3','Software-License-Wizard-Step-3')
    submit_license_step(license_form.get_by_role('button',name='Continue to customer'), 4)
    license_form=guided_license_form(4)
    inline_name='Wizard Inline Customer'
    inline_email='wizard-inline-customer@example.invalid'
    before_inline={
        'clients':db('SELECT COUNT(*) AS n FROM ci_studio_clients')[0]['n'],
        'audit':db("SELECT COUNT(*) AS n FROM ci_audit WHERE action='studio_client'")[0]['n'],
    }
    side_effects_before=_inline_customer_side_effect_counts()
    stale=context.new_page();stale.goto(p.url)
    stale_wizard=stale.locator('#license-create')
    expect(stale_wizard.get_by_role('heading',name='Step 4 of 6',exact=False)).to_be_visible()
    stale_create=stale_wizard.locator('form').filter(
        has=stale.locator('input[name=action][value="software_license_customer_create"]'))
    stale_create.locator('[name=new_customer_name]').fill('Rejected stale customer')
    stale_create.locator('[name=new_customer_email]').fill('rejected-stale@example.invalid')
    inline_create=license_wizard.locator('form').filter(
        has=p.locator('input[name=action][value="software_license_customer_create"]'))
    inline_create.locator('[name=new_customer_name]').fill(inline_name)
    inline_create.locator('[name=new_customer_email]').fill(inline_email)
    submit_license_step(inline_create.get_by_role('button',name='Create and select customer'), 4)
    expect(p.get_by_text('Active customer created and selected.',exact=False)).to_be_visible()
    created_customer=db('SELECT id,name,email,active,password_hash,invite_hash,invite_expires FROM ci_studio_clients WHERE email=?',[inline_email])
    created_customer_id=int(created_customer[0]['id']) if len(created_customer)==1 else 0
    check('Installed license wizard creates and selects one inactive-credential customer without messaging',
          len(created_customer)==1 and created_customer[0]['name']==inline_name
          and int(created_customer[0]['active'])==1 and created_customer[0]['password_hash']==''
          and created_customer[0]['invite_hash'] is None and created_customer[0]['invite_expires'] is None
          and license_form.locator('[name=customer_id]').input_value()==str(created_customer_id)
          and license_form.locator('[name=licensee_name]').input_value()==inline_name
          and db('SELECT COUNT(*) AS n FROM ci_studio_clients')[0]['n']==before_inline['clients']+1
          and db("SELECT COUNT(*) AS n FROM ci_audit WHERE action='studio_client' AND detail=?",[f'Client {created_customer_id}'])==[{'n':1}]
          and _inline_customer_side_effect_counts()==side_effects_before)
    stale_create.get_by_role('button',name='Create and select customer').click()
    expect(stale.get_by_role('alert')).to_contain_text('changed in another tab')
    check('Stale license-wizard tab cannot create another customer or audit record',
          db('SELECT COUNT(*) AS n FROM ci_studio_clients')[0]['n']==before_inline['clients']+1
          and db("SELECT COUNT(*) AS n FROM ci_audit WHERE action='studio_client'")[0]['n']==before_inline['audit']+1
          and db('SELECT COUNT(*) AS n FROM ci_studio_clients WHERE email=?',['rejected-stale@example.invalid'])==[{'n':0}]
          and _inline_customer_side_effect_counts()==side_effects_before)
    stale.close()
    inline_create=license_wizard.locator('form').filter(
        has=p.locator('input[name=action][value="software_license_customer_create"]'))
    inline_create.locator('[name=new_customer_name]').fill('Duplicate rejected customer')
    inline_create.locator('[name=new_customer_email]').fill(inline_email)
    inline_create.get_by_role('button',name='Create and select customer').click()
    expect(p.get_by_role('alert')).to_contain_text('could not be saved')
    check('Duplicate inline customer fails atomically and retains current license selection',
          db('SELECT COUNT(*) AS n FROM ci_studio_clients')[0]['n']==before_inline['clients']+1
          and db("SELECT COUNT(*) AS n FROM ci_audit WHERE action='studio_client'")[0]['n']==before_inline['audit']+1
          and license_form.locator('[name=customer_id]').input_value()==str(created_customer_id)
          and license_form.locator('[name=licensee_name]').input_value()==inline_name
          and inline_create.locator('[name=new_customer_name]').input_value()=='Duplicate rejected customer'
          and inline_create.locator('[name=new_customer_email]').input_value()==inline_email
          and _inline_customer_side_effect_counts()==side_effects_before)
    capture_admin_wizard('License wizard step 4','Software-License-Wizard-Step-4')
    submit_license_step(license_form.get_by_role('button',name='Continue to restrictions'), 5)
    license_form=guided_license_form(5)
    license_form.locator('[name=domain]').fill('wizard-acceptance.example')
    capture_admin_wizard('License wizard step 5','Software-License-Wizard-Step-5')
    submit_license_step(license_form.get_by_role('button',name='Continue to review'), 6)
    expect(license_wizard.get_by_text('wizard-acceptance.example',exact=True)).to_be_visible()
    capture_admin_wizard('License wizard step 6','Software-License-Wizard-Step-6')
    submit_license_review(guided_license_form(6).get_by_role('button',name='Continue to exact policy review'), redirected=True)
    issue=license_wizard.locator('form').filter(has=p.locator('input[name=action][value="software_license_issue"]'))
    expect(issue.get_by_role('button',name='5. Issue reviewed license')).to_be_visible()
    issue.locator('[name=confirm]').check()
    submit_license_redirect(issue.get_by_role('button',name='5. Issue reviewed license'), licenses,
                            'License wizard reaches the one-time key confirmation')
    confirmation=p.locator('#license-created')
    expect(confirmation.get_by_role('heading',name='License created')).to_be_visible()
    expect(confirmation.locator('#created-license-key')).not_to_have_value('')
    confirmation.locator('[data-copy-license-key]').click()
    expect(confirmation.locator('#license-copy-status')).not_to_have_text('Copy this key now and store it through an approved private channel.')
    check('Installed license wizard creates one reviewed key without payment, renewal, message or provider action',
          confirmation.get_by_text('No payment, automatic renewal, customer message, or provider operation was performed.').count()==1
          and db('SELECT COUNT(*) AS n FROM ci_website_licenses l JOIN ci_license_domains d ON d.license_id=l.id AND d.is_active=1 WHERE l.customer_id=? AND l.product_id=? AND d.domain=?',
                 [created_customer_id,'SOFTWARE-HTTP-ACCEPT','wizard-acceptance.example'])==[{'n':1}])
    capture_admin_wizard('License wizard confirmation','Software-License-Wizard-Confirmation')
    visual_manifest=qa/'software-wizard-visual-evidence.json'
    check('Software wizard visual manifest target is new',not visual_manifest.exists())
    expected_visual_files=(5+6+1+2)*2
    check('Software wizard visual evidence covers every product, license and confirmation state',
          len(wizard_visual_evidence)==expected_visual_files
          and len({item['file'] for item in wizard_visual_evidence})==expected_visual_files
          and all(item['viewport']['width'] in (320,1440) for item in wizard_visual_evidence))
    source_commit=subprocess.run(['git','rev-parse','HEAD'],cwd=root,capture_output=True,text=True,check=True).stdout.strip()
    source_tree=subprocess.run(['git','rev-parse','HEAD^{tree}'],cwd=root,capture_output=True,text=True,check=True).stdout.strip()
    visual_manifest.write_text(json.dumps({
        'schema':1,
        'scope':'Installed administration product and license wizard visual evidence; synthetic data and no live operation.',
        'source_commit':source_commit,
        'source_tree':source_tree,
        'captures':wizard_visual_evidence,
    },indent=2,sort_keys=True)+'\n',encoding='utf-8')
    check('Software wizard visual manifest records exact nonempty capture hashes',
          visual_manifest.stat().st_size>0
          and len(source_commit)==40 and len(source_tree)==40
          and all(len(item['sha256'])==64 and item['bytes']>8 for item in wizard_visual_evidence))
    if onboarding_errors:
        raise AssertionError('Installed administration wizard errors: '+repr(onboarding_errors))
    check('Installed product and license wizards complete without uncaught script errors',True)
    context.close()

    register=admin.get(licenses,timeout=25)
    legacy_deactivate={
        'csrf':token(register),'action':'studio_license_deactivate','id':str(license_id),
    }
    legacy_refused=admin.post(licenses,data=legacy_deactivate,timeout=25)
    check('Legacy owner action cannot bypass explicit software lifecycle controls',
          'explicit software suspend/revoke controls' in legacy_refused.text
          and db('SELECT is_active FROM ci_website_licenses WHERE id=?',[license_id])==[{'is_active':1}])
    register=admin.get(licenses,timeout=25)
    suspend_form=_action_form(soup,register,'software_license_lifecycle',
                             license_id=license_id,transition='suspend')
    suspend_data=form_data(suspend_form)
    suspend_data['reason']='Installed software suspension acceptance'
    suspended=admin.post(licenses,data=suspend_data,timeout=25)
    suspended_client=alice.get(portal,timeout=25)
    check('Owner suspension is shown distinctly and blocks private software download',
          suspended.status_code==200
          and 'Standard · Suspended' in suspended_client.text
          and alice.get(download,timeout=25).status_code==404
          and db('SELECT is_active FROM ci_website_licenses WHERE id=?',[license_id])==[{'is_active':0}])
    register=admin.get(licenses,timeout=25)
    reactivate_form=_action_form(soup,register,'software_license_lifecycle',
                                license_id=license_id,transition='resume')
    reactivate_data=form_data(reactivate_form)
    reactivate_data['reason']='Installed software resumption acceptance'
    reactivated=admin.post(licenses,data=reactivate_data,timeout=25)
    reactivated_client=alice.get(portal,timeout=25)
    check('Owner reactivation restores the same software entitlement without repurchase',
          reactivated.status_code==200
          and 'Standard · Active' in reactivated_client.text
          and paid['license_key'] in reactivated_client.text
          and alice.get(download,timeout=25).status_code==200
          and db('SELECT is_active FROM ci_website_licenses WHERE id=?',[license_id])==[{'is_active':1}])
    admin.close();alice.close();bob.close()
