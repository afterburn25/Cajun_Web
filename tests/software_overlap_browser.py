"""Exercise the packaged portal from the running disposable product-model test."""
from pathlib import Path
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
import zipfile

from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[1]
if not __debug__ or os.environ.get('CWP_TEST_DATABASE') != 'cwp_product_model_test':
    raise RuntimeError('Requires the isolated product-model fixture and enabled assertions')
dest = root / 'qa'
dest.mkdir(exist_ok=True)
archive, = (root / 'dist').glob('*-COMPLETE-UPLOAD.zip')
url = 'http://127.0.0.1:8091/existing/portal/index.php?software=1'
with tempfile.TemporaryDirectory(prefix='cwp-overlap-') as tmp:
    web = Path(tmp) / 'web'
    site = web / 'existing'
    with zipfile.ZipFile(archive) as package:
        for member in package.namelist():
            assert (site / member).resolve().is_relative_to(site)
            assert (root / 'site' / member).read_bytes() == package.read(member)
        package.extractall(site)
    prefix = sys.argv[2]
    assert re.fullmatch('spmn_[a-f0-9]{12}_', prefix)
    shutil.copyfile(root / 'test-runtime/config-fixture.php', Path(tmp) / 'fixture.php')
    with (site / 'config.php').open('x') as config:
        config.write("<?php $cfg=require dirname(__DIR__,2).'/fixture.php';"
                     f"$cfg['db']['prefix']='{prefix}';return $cfg;")
    server = subprocess.Popen(['php', '-S', '127.0.0.1:8091', '-t', str(web)], cwd=tmp)
    try:
        time.sleep(1)
        assert server.poll() is None
        with sync_playwright() as pw:
            browser = pw.chromium.launch(headless=True)
            context = browser.new_context(viewport={'width': 390, 'height': 920}, service_workers='block')
            context.route('**/*', lambda route: route.continue_()
                          if route.request.url.startswith('http://127.0.0.1:8091/') else route.abort())
            page = context.new_page()
            page.set_default_timeout(10000)
            assert page.goto(url).status == 200
            login = page.locator('form:has(input[value=login])')
            login.locator('[name=email]').fill('normalized-customer@example.invalid')
            login.locator('[name=password]').fill('Synthetic customer')
            with page.expect_response(lambda r: r.request.method == 'POST'):
                login.locator('button').click()
            page.wait_for_load_state()
            assert page.goto(url).status == 200
            license_cards=page.locator('[data-software-licenses] article')
            annual_invoice,monthly_invoice=map(int,sys.argv[4:6])
            assert annual_invoice>0 and monthly_invoice>0 and annual_invoice!=monthly_invoice
            for months,expected in zip((1,12),sys.argv[8:],strict=True):
                card=license_cards.filter(has_text=f'manual-{months}.example.com')
                assert card.count()==1 and f'Paid through {expected} UTC.' in card.inner_text()
                assert f'Updates: through {expected} UTC' in card.inner_text()
                assert 'Owner-issued license.' not in card.inner_text()
                assert f'Subscription: Cancelled on {sys.argv[3]} UTC' in card.inner_text()
                assert ('Payment hold blocks access.' in card.inner_text()) == (months == 1)
                assert ('Payment suspended' in card.inner_text()) == (months == 1)
                assert ('Automatic renewal is off.' in card.inner_text()) == (months == 12)
            manual=license_cards.filter(has_text='nonrenewing.example.com')
            assert manual.count()==1 and 'does not enroll you in automatic renewal' in manual.inner_text()
            assert 'Paid through ' not in manual.inner_text()
            (dest/'conversion-browser.json').write_text(json.dumps(dict(
                dates=sys.argv[8:],nonrenewing=True,upload=hashlib.sha256(archive.read_bytes()).hexdigest())))
            quote = page.locator('article.card:has(input[name=switch_id][value="site-review-001"])')
            assert quote.count() == 1 and 'Registered sites for this change: review.example.com.' in quote.inner_text()
            assert quote.locator('[name=choice][value=accept]').count() == 1
            quote.locator('[name=choice][value=decline]').check()
            quote.locator('[name=confirm]').check()
            quote.screenshot(path=str(dest / 'site-quote.png'))
            with page.expect_response(lambda r: r.request.method == 'POST'):
                quote.locator('button').click()
            page.wait_for_load_state()
            page.get_by_text('Quote declined. No payment was taken.', exact=False).first.wait_for()
            assert quote.count() == 0
            cards = page.locator('article.workspace-card')
            def follow(label):
                page.get_by_role('link',name=label,exact=True).click()
                page.wait_for_load_state()
                assert 'OTHER-PRIVATE-RENEWAL' not in page.locator('body').inner_text()
            def purchases():
                return [int(x) for x in re.findall(r'purchase-(\d+)\.example\.com',page.locator('body').inner_text())]
            assert purchases()==list(range(101,76,-1))
            follow('Older orders')
            assert purchases()==list(range(76,51,-1))
            follow('Newer orders')
            assert purchases()==list(range(101,76,-1))
            seen=purchases()
            for _ in range(4):
                follow('Older orders')
                seen+=purchases()
            assert seen==list(range(101,0,-1))
            cancel=page.get_by_role('button',name='Cancel future renewal payments',exact=True)
            assert cancel.count()==1
            follow('Recurring orders')
            assert not purchases() and cancel.count()==1
            same_site=cards.filter(has_text='Domain: paid.example.com')
            assert same_site.count()==2
            cancel_form='form:has(input[value="software_subscription_cancel"])'
            cancellable=same_site.filter(has=page.locator(
                f'{cancel_form} input[name="invoice_id"][value="{annual_invoice}"]'))
            assert page.locator(f'{cancel_form} input[name="invoice_id"][value="{monthly_invoice}"]').count()==0
            assert cancellable.count()==1 and cancellable.locator('input[value="software_subscription_cancel"]').count()==1
            assert not cancellable.locator('[data-cancellation-review]').count()
            # A real billing contact submits the primary account's form with its own valid CSRF token.
            copied = cancellable.locator(cancel_form).evaluate('f => Object.fromEntries(new FormData(f))')
            assert copied['action'] == 'software_subscription_cancel' and int(copied['invoice_id']) == annual_invoice
            billing = browser.new_context(service_workers='block')
            billing.route('**/*', lambda route: route.continue_()
                          if route.request.url.startswith('http://127.0.0.1:8091/') else route.abort())
            contact = billing.new_page()
            assert contact.goto(url).status == 200
            form = contact.locator('form:has(input[value=login])')
            form.locator('[name=email]').fill('billing-contact@example.invalid')
            form.locator('[name=password]').fill('Synthetic billing contact')
            with contact.expect_response(lambda r: r.request.method == 'POST'):
                form.locator('button').click()
            contact.wait_for_load_state()
            assert contact.goto(url).status == 200
            assert 'managed by the primary client account' in contact.locator('body').inner_text()
            assert not contact.locator(cancel_form).count()
            csrf = contact.locator('input[name=csrf]').first.input_value()
            assert csrf and csrf != copied['csrf']
            copied['csrf'] = csrf
            response = billing.request.post(url, form=copied, max_redirects=0)
            assert 'Sign in as the selected primary client outside support access.' in response.text(), response.status
            assert response.status == 200
            billing.close()
            assert '85710123' not in page.content()
            for months in (1,12):
                order=cards.filter(has_text=f'Domain: manual-{months}.example.com')
                assert order.count()==1 and f'Subscription: Cancelled on {sys.argv[3]} UTC' in order.inner_text()
                assert ('Payment hold blocks access.' in order.inner_text()) == (months == 1)
                assert ('Automatic renewal is off.' in order.inner_text()) == (months == 12)
                assert 'paid-through access remains' not in order.inner_text()
                assert order.locator('input[value="software_subscription_cancel"]').count()==0
                order.screenshot(path=str(dest/f'cancelled-{months}.png'),animations='disabled')
            def renewals():
                return [int(x) for x in re.findall(r'RENEW-(\d+)',page.locator('body').inner_text())]
            history=renewals()
            for _ in range(3):
                follow('Older renewals')
                history+=renewals()
            assert history==list(range(38,0,-1)) and cancel.count()==1
            assert 'sw_history=recurring' in page.url
            cancel.scroll_into_view_if_needed()
            page.screenshot(path=str(dest/'older-renewals.png'),animations='disabled')
            follow('Newer renewals')
            assert renewals()==list(range(14,2,-1))
            follow('Latest renewals')
            assert renewals()==list(range(38,26,-1))
            for invalid in ('sw_after=0','sw_before[]=2','sw_before=1&sw_after=2','sw_invoice=6',
                            'sw_history=invalid','sw_newer=1','sw_before=18446744073709551616'):
                assert page.request.get(url+'&'+invalid).status==400
            assert cards.filter(has_text='Enrollment paused.').count() == 3
            held = cards.filter(has_text='pending plan change for this site')
            assert held.count() == 1 and 'perpetual-source.example.com' in held.inner_text()
            assert held.locator('form[data-authorize-net]').count() == 0
            held.screenshot(path=str(dest / 'switch-held.png'))
            conflicts = cards.filter(has_text='Enrollment paused.').filter(has_text='existing subscription')
            assert conflicts.count()==2
            standalone = conflicts.filter(has_text='Domain: standalone.example.com')
            assert standalone.count()==1 and standalone.locator('form[data-authorize-net]').count()==0
            assert cards.filter(has_text='Domain: standalone-free.example.com').locator('form[data-authorize-net]').count()==1
            standalone.screenshot(path=str(dest/'standalone-overlap.png'))
            blocked = conflicts.filter(has_text='Domain: paid.example.com')
            assert blocked.count() == 1 and 'paid.example.com' in blocked.inner_text()
            assert blocked.locator('form[data-authorize-net]').count() == 0
            control = cards.filter(has_text='separate.example.com')
            assert control.locator('form[data-authorize-net]').count() == 1
            blocked.screenshot(path=str(dest / 'overlap-paused.png'))
            separate = cards.filter(has_text='Domain: standalone.example.com').filter(
                has=page.locator(f'form[data-authorize-net] input[name="invoice_id"][value="{int(sys.argv[6])}"]'))
            assert separate.count()==1
            assert separate.locator('form[data-authorize-net]').count()==1
            independent = cards.filter(has=page.get_by_role('heading',name='Independent annual license',exact=True)).locator('form:has(input[name=product_id])')
            refusal=page.get_by_text('Review the existing subscription for this software and domain with billing before enrolling again.',exact=True)
            assert refusal.count()==0
            assert independent.count()==1
            independent.locator('[name=domain]').fill('WWW.STANDALONE.EXAMPLE.COM')
            independent.locator('[name=subscribe]').check()
            with page.expect_response(lambda r: r.request.method=='POST') as duplicate:
                independent.locator('button').click()
            assert duplicate.value.status in (200,302,303)
            page.wait_for_load_state()
            refusal.wait_for()
            assert standalone.count()==1 and separate.locator('form[data-authorize-net]').count()==1
            # Leave the POST and its fragment before requiring a fresh HTTP response.
            assert page.goto(url).status==200
            recurring=page.goto(url+'&sw_history=recurring')
            assert recurring.status==200 and recurring.request.method=='GET'
            assert standalone.count()==1 and separate.count()==1
            assert refusal.count()==0
            form = page.locator(f'form:has(input[name=product_id][value="{int(sys.argv[1])}"])')
            form.locator('[name=domain]').fill('WWW.PAID.EXAMPLE.COM')
            form.locator('[name=subscribe]').check()
            with page.expect_response(lambda r: r.request.method == 'POST') as response:
                form.locator('button').click()
            assert response.value.status in (200, 302, 303)
            page.wait_for_load_state()
            refusal.wait_for()
            assert blocked.count() == 1 and control.locator('form[data-authorize-net]').count() == 1
            assert held.count() == 1 and held.locator('form[data-authorize-net]').count() == 0
            # Simulate an incomplete restore only on the disposable product-model schema.
            def marker(old,new):
                php = """define('CWP_BOOT',true);require 'includes/bootstrap.php';
                $cfg=require 'config.php';$GLOBALS['cwp_config']=$cfg;
                if($cfg['db']['name']!=='cwp_product_model_test'||$cfg['db']['host']!=='127.0.0.1'
                    ||$cfg['db']['prefix']!==$argv[1]||$cfg['db']['user']!=='cwp_test')exit(2);
                $stmt=query('UPDATE '.table('settings').' SET value=? WHERE name=? AND value=?',
                    [$argv[3],'software_plan_switch_version',$argv[2]]);
                if($stmt->rowCount()!==1)exit(3);"""
                subprocess.run(['php','-r',php,prefix,old,new],cwd=site,check=True)
            marker('1','')
            try:
                assert page.goto(url+'&sw_history=recurring').status==200
                notice=page.get_by_text('Plan change status and quotes are temporarily unavailable.',exact=False)
                assert notice.count()==1 and notice.is_visible()
                paused=cards.filter(has_text='Domain: perpetual-source.example.com')
                assert paused.count()==1 and 'Checkout paused.' in paused.inner_text()
                assert paused.locator('form[data-authorize-net]').count()==0
                assert control.count()==1 and control.locator('form[data-authorize-net]').count()==0
                assert cancel.count()==1
                notice.screenshot(path=str(dest/'switch-restore.png'))
            finally:
                marker('','1')
            assert page.goto(url+'&sw_history=recurring').status==200
            assert held.count()==1 and held.locator('form[data-authorize-net]').count()==0
            assert control.locator('form[data-authorize-net]').count()==1 and notice.count()==0
            owner=browser.new_context(viewport={'width':1360,'height':950},service_workers='block')
            owner.route('**/*',lambda route:route.continue_()
                        if route.request.url.startswith('http://127.0.0.1:8091/') else route.abort())
            admin=owner.new_page()
            admin.set_default_timeout(10000)
            base='http://127.0.0.1:8091/existing/admin/index.php?view='
            assert admin.goto(base+'login').status==200
            admin.locator('[name=email]').fill('product-model@example.invalid')
            admin.locator('[name=password]').fill('Synthetic product model owner')
            admin.locator('form button').first.click()
            admin.wait_for_url(base+'dashboard')
            assert admin.goto(base+'catalog').status==200
            admin.locator('a.catalog-primary-action').filter(has_text='Add software').click()
            wizard=admin.locator('#software-onboarding')
            wizard.locator('[data-software-edition-add]').click()
            for field,value in dict(software_name='Studio',software_description='Studio license plans',
                    edition_name_0='Lite',edition_description_0='Standard edition',
                    edition_name_1='Pro',edition_description_1='Professional edition').items():
                wizard.locator('[name='+field+']').fill(value)
            wizard.locator('button[name=wizard_target][value="2"]').click()
            pricing=wizard.get_by_role('region',name='Edition pricing and billing options',exact=True)
            pricing.wait_for()
            labels={}
            for i,edition in enumerate(('Lite','Pro')):
                for term,period in [('once','One-time'),('month','Monthly'),('year','Annual')]:
                    for field,role,title in [('offer','checkbox',f'Enable {period} for {edition}'),
                            ('trial','checkbox',f'Trial for {edition} {period}'),
                            ('price','textbox',f'{edition} {period} price'),
                            ('trial_days','spinbutton',f'{edition} {period} trial days')]:
                        labels[f'{field}_{i}_{term}']=(role,title)
            assert len(set(labels.values()))==24
            for width in (320,390,768,1440):
                admin.set_viewport_size({'width':width,'height':900})
                pricing.focus()
                assert pricing.locator('input').count()==24
                for field,(role,title) in labels.items():
                    control=pricing.get_by_role(role,name=title,exact=True)
                    assert control.count()==1 and control.get_attribute('name')==field,(width,field)
                hint=wizard.locator('#pricing-scroll-help')
                assert hint.inner_text().startswith('If any prices are out of view,')
                if pricing.evaluate('e=>e.scrollWidth>e.clientWidth'):
                    assert hint.is_visible()
            (dest/'pricing-labels.json').write_text(json.dumps(labels,sort_keys=True))
            admin.set_viewport_size({'width':1360,'height':950})
            edit_url=base+'catalog&id='+str(int(sys.argv[1]))
            assert admin.goto(edit_url).status==200
            editor=admin.locator('#product-editor form')
            revision=editor.locator('[name=revision]').input_value()
            assert editor.locator('[name=term]').input_value()=='month'
            assert editor.locator('[name=status]').input_value()=='published'
            assert 'Use a zero setup fee' in editor.inner_text()
            editor.locator('[name=terms]').fill('Monthly fixture. Cancel at any time.')
            editor.locator('[name=setup]').fill('1.25')
            with admin.expect_response(lambda r:r.request.method=='POST'):
                editor.get_by_role('button',name='Save product',exact=True).click()
            admin.wait_for_load_state()
            error=admin.get_by_text('Recurring software offers must have no one-time setup fee.',exact=False).first
            error.wait_for()
            error.screenshot(path=str(dest/'recurring-publication.png'))
            assert admin.goto(edit_url).status==200
            assert editor.locator('[name=revision]').input_value()==revision
            assert float(editor.locator('[name=setup]').input_value())==0
            sku=editor.locator('[name=sku]').input_value()
            assert 'Software linked to an edition' in editor.inner_text()
            editor.locator('[name=terms]').fill('Monthly fixture. Cancel at any time.')
            editor.locator('[name=sku]').fill('SOFTWARE-RENAME-REFUSED')
            with admin.expect_response(lambda r:r.request.method=='POST' and 'view=catalog' in r.url) as refusal:
                editor.get_by_role('button',name='Save product',exact=True).click()
            assert refusal.value.status==200
            admin.wait_for_load_state()
            identity=admin.get_by_text('Software SKU, family and billing term are immutable',exact=False).first
            identity.wait_for()
            assert 'Retire this product and create a new SKU' in identity.inner_text()
            identity.screenshot(path=str(dest/'software-identity.png'))
            assert admin.goto(edit_url).status==200
            assert editor.locator('[name=sku]').input_value()==sku
            assert editor.locator('[name=revision]').input_value()==revision
            assert editor.locator('[name=term]').input_value()=='month'
            # Use the owner's real catalog forms at a narrow viewport. Verify fresh requests and deletion.
            admin.set_viewport_size({'width':390,'height':900})
            lifecycle=admin.locator('#software-lifecycle')
            browser_sku='SOFTWARE-LIFECYCLE-WEB'
            draft_url=base+'catalog&id='+str(int(sys.argv[7]))
            assert admin.goto(draft_url).status==200
            assert browser_sku in lifecycle.inner_text() and 'Draft' in lifecycle.inner_text()
            def change_availability(label,expected):
                confirm=lifecycle.get_by_role('checkbox')
                confirm.focus()
                confirm.press('Space')
                assert confirm.is_checked()
                confirm.press('Tab')
                submit=lifecycle.get_by_role('button',name=label,exact=True)
                assert submit.evaluate('e => document.activeElement === e')
                with admin.expect_response(lambda r:r.request.method=='POST') as operation:
                    submit.press('Enter')
                assert operation.value.status in (302,303)
                admin.wait_for_load_state()
                assert admin.reload().status==200 and expected in lifecycle.inner_text()
                assert lifecycle.evaluate('e => e.scrollWidth <= e.clientWidth+1')
            change_availability('Retire product','Retired')
            assert lifecycle.locator('[name=confirm_sku]').count()==0
            change_availability('Restore as draft','Draft')
            assert editor.locator('[name=status]').input_value()=='draft'
            lifecycle.locator('summary').click()
            lifecycle.locator('[name=confirm_sku]').fill('WRONG')
            with admin.expect_response(lambda r:r.request.method=='POST') as refused:
                lifecycle.get_by_role('button',name='Delete draft permanently').click()
            assert refused.value.status==200
            admin.get_by_text('Enter the exact SKU of the unused private draft',exact=False).first.wait_for()
            assert admin.goto(draft_url).status==200
            lifecycle.locator('summary').click()
            lifecycle.locator('[name=confirm_sku]').fill(browser_sku)
            lifecycle.screenshot(path=str(dest/'software-lifecycle.png'))
            with admin.expect_response(lambda r:r.request.method=='POST') as deleted:
                lifecycle.get_by_role('button',name='Delete draft permanently').click()
            assert deleted.value.status in (302,303)
            admin.wait_for_load_state()
            missing=admin.goto(draft_url)
            assert missing.status==404, missing.status
            assert admin.get_by_text('Product not found.',exact=True).count()==1
            assert lifecycle.count()==0 and editor.count()==0
            owner.close()
            # Change only this disposable schema. A saved order must survive an invalid fee on a later offer.
            def set_fee(old,new):
                php = '''define('CWP_BOOT',true);require 'includes/bootstrap.php';
                $cfg=require 'config.php';$GLOBALS['cwp_config']=$cfg;
                if($cfg['db']['name']!=='cwp_product_model_test'||$cfg['db']['host']!=='127.0.0.1'
                    ||$cfg['db']['prefix']!==$argv[1]||$cfg['db']['user']!=='cwp_test')exit(2);
                db()->beginTransaction();
                foreach(['month','once'] as $term){
                    $id=$term==='month'?(int)$argv[4]:(int)$argv[5];
                    $stmt=query('UPDATE '.table('catalog_products').' SET setup_cents=? WHERE id=? AND term=? AND setup_cents=?',
                        [(int)$argv[3],$id,$term,(int)$argv[2]]);
                    if($stmt->rowCount()!==1)exit(3);
                }
                db()->commit();'''
                subprocess.run(['php','-r',php,prefix,str(old),str(new),sys.argv[1],once_id],cwd=site,check=True)
            once=page.locator('form:has(input[value="software_order_buy"]):not(:has([name=subscribe]))').first
            once_id=once.locator('[name=product_id]').input_value()
            assert once_id.isdigit() and form.count()==1
            set_fee(0,125)
            try:
                assert page.goto(url).status==200
                assert form.count()==0
                card=page.locator(f'article:has(form input[name=product_id][value="{once_id}"])')
                assert card.count()==1 and 'One-time setup fee per order: $1.25' in card.inner_text()
                assert 'per license' in card.inner_text()
                card.screenshot(path=str(dest/'software-setup-fee.png'))
            finally:
                set_fee(125,0)
            assert page.goto(url).status==200 and form.count()==1
            assert 'One-time setup fee per order: $1.25' not in card.inner_text()
            browser.close()
        (dest / 'overlap-browser.json').write_text(json.dumps(dict(
            upload=hashlib.sha256(archive.read_bytes()).hexdigest(), blocked_forms=0, held_forms=0,
            separate_site_forms=1, site_quote='declined', billing_contact_cancellation='denied', history_orders=len(seen), renewals=len(history), duplicate_order='refused', standalone_duplicate='refused', draft_lifecycle='retired-restored-deleted', external_network='blocked',
            scope='Disposable customer and synthetic payment settings. No gateway submission.'), indent=2))
    finally:
        server.terminate()
        server.wait(timeout=10)
