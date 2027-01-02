"""Installed owner queues on disposable SQL with no merchant requests."""
from pathlib import Path
import hashlib, json, os, re, shutil, socket, subprocess, tempfile, time, zipfile
from playwright.sync_api import sync_playwright

if not __debug__ or os.environ.get('CWP_TEST_DATABASE') != 'cwp_product_model_test':
    raise RuntimeError('Requires disposable product model database and assertions')
root = Path(__file__).resolve().parents[1]
dest = root / 'qa'
dest.mkdir(exist_ok=True)
archive, = (root / 'dist').glob('*-COMPLETE-UPLOAD.zip')
# The customer portal suite also runs in this job. Never reuse its server or port.
with socket.socket() as listener:
    listener.bind(('127.0.0.1',0))
    port = listener.getsockname()[1]
    assert 1024 <= port <= 65535 and port != 8091
origin = f'http://127.0.0.1:{port}/'
base = origin+'existing/admin/index.php?view='
url = base + 'studio-licenses'
with tempfile.TemporaryDirectory(prefix='cwp-review-') as tmp:
    temp = Path(tmp)
    web = temp / 'web'
    web.mkdir()
    with zipfile.ZipFile(archive) as z:
        for member in z.namelist():
            assert (temp / 'site' / member).resolve().is_relative_to(temp / 'site')
            assert (root / 'site' / member).read_bytes() == z.read(member)
        z.extractall(temp / 'site')
    shutil.copyfile(root / 'test-runtime/config-fixture.php', temp / 'fixture.php')
    shutil.copyfile(root / 'tests/subscription_review_fixture.php', temp / 'seed.php')
    (temp/'private').mkdir()
    original = temp/'private/original.zip'
    with zipfile.ZipFile(original,'w') as package:
        package.writestr('hello.txt','Historical release')
    import secrets
    other_password=secrets.token_hex(16)
    subprocess.run(['php','seed.php',str(port)], cwd=temp, check=True,input=other_password.encode('ascii'))
    (temp / 'site').rename(web / 'existing')

    def state():
        code = """define('CWP_BOOT',true);require 'includes/bootstrap.php';$GLOBALS['cwp_config']=require 'config.php';
        foreach(['software_subscriptions','software_subscription_receipts','studio_invoices','software_orders','website_licenses','software_product_groups','software_product_editions','software_product_offers','catalog_products'] as $name){
            echo hash('sha256',serialize(all('SELECT * FROM '.table($name).' ORDER BY id')));
        }
        foreach(['software_plan_switches','software_plan_switch_invoices'] as $name){
            echo hash('sha256',serialize(all('SELECT * FROM '.table($name).' ORDER BY switch_id')));
        }"""
        return subprocess.check_output(['php','-r',code],cwd=web / 'existing')

    before = state()
    assert len(before) == 704
    server = subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(web)],cwd=temp,stderr=subprocess.DEVNULL)
    try:
        time.sleep(1)
        assert server.poll() is None
        with sync_playwright() as pw:
            browser = pw.chromium.launch(headless=True)
            def login(role):
                ctx = browser.new_context(viewport={'width':390,'height':844},service_workers='block')
                ctx.route('**/*',lambda route: route.continue_()
                          if route.request.url.startswith(origin) else route.abort())
                page = ctx.new_page()
                page.set_default_timeout(10000)
                assert page.goto(base+'login').status == 200
                form = page.locator('form:has(input[value=login])')
                form.locator('[name=email]').fill(role+'@example.invalid')
                form.locator('[name=password]').fill('Synthetic review only')
                with page.expect_response(lambda r:r.request.method=='POST') as post:
                    form.locator('button').click()
                page.wait_for_load_state()
                assert post.value.status == 303 and form.count() == 0
                return page

            p = login('owner')
            writes = []
            p.on('request',lambda request: writes.append(request.method) if request.method!='GET' else None)
            assert p.goto(url).status == 200
            def verify_schedule(view, owner):
                assert view.locator('[data-switch-schedule]').count()==3
                for term,label,year in [('year','Annual','2020'),('month','Monthly','2099'),('once','One-time','2099')]:
                    row=view.locator('#plan-changes details' if owner else '#plan-change-status article').filter(
                        has_text=f'Quote {"reference " if not owner else ""}schedule-{term}')
                    assert row.count()==1
                    if owner:
                        assert row.evaluate('(el) => el.open')==(term=='year')
                        if term!='year':
                            row.locator('summary').first.click()
                    else:
                        assert row.locator('a,button,input,form').count()==0
                        assert 'Do not pay again.' in row.inner_text()
                    receipt=row.locator('[data-consent-review]')
                    if owner:
                        assert receipt.is_visible() and 'Keep the invoice on hold' in receipt.inner_text()
                        assert 'Check customer acceptance' in row.locator('summary').first.inner_text()
                        assert row.locator('[value=software_switch_flag_payment]').count()==1
                    else:
                        assert receipt.count()==0 and 'Check customer acceptance' not in row.inner_text()
                    schedule=row.locator('[data-switch-schedule]')
                    assert schedule.is_visible() and schedule.evaluate('(el) => el.scrollWidth <= el.clientWidth')
                    text=schedule.inner_text()
                    assert label+' plan' in text and 'Hold recorded 2020-01-03 00:00:03 UTC' in text
                    assert f'Proposed start {year}-01-15 00:00:00 UTC' in text
                    assert ('The proposed start has passed.' in text)==(term=='year')
                    rights=schedule.locator('[data-quoted-rights]')
                    assert rights.is_visible()
                    expected=('The existing perpetual license is retained.' if term=='year' else
                              'Paid through 2099-01-20 12:30:00 UTC. Overlap through 2099-02-02 14:45:00 UTC. '
                              + ('Existing access continues after overlap.' if term=='month' else 'Existing access ends after overlap.'))
                    assert rights.inner_text()=='Original quote \u00b7 '+expected
                    if term=='year':
                        row.screenshot(path=str(dest/('owner-schedule-390.png' if owner else 'client-schedule-390.png')))
                    elif owner:
                        row.locator('summary').first.click()
                assert state()==before
            verify_schedule(p,True)
            recovery=p.locator('[aria-labelledby=switch-recovery-title]')
            assert recovery.is_visible() and recovery.locator('li').count()==1
            assert all(label in recovery.inner_text() for label in ('Customer #2','review-interrupted-01','Revision 4','Review required'))
            assert recovery.locator('form,button,a,input').count()==0
            assert recovery.locator('p').count()==2
            assert recovery.locator('p').last.inner_text().startswith('Preserve the original records.')
            assert recovery.evaluate('(node) => node.scrollWidth <= node.clientWidth')
            recovery.screenshot(path=str(dest/'switch-recovery-390.png'))
            p.evaluate('window.scrollTo(0,0)')
            overview=p.locator('[aria-labelledby=software-overview-title]')
            assert 'Studio archive' not in overview.inner_text()
            def overview_navigation(control,key,value):
                from urllib.parse import urlsplit,parse_qs
                with p.expect_response(lambda r:r.request.is_navigation_request() and r.request.method=='GET') as response:
                    control.click()
                assert response.value.status==200,response.value.status
                p.wait_for_url(response.value.url.split('#')[0]+'#software-overview-title',wait_until='load')
                assert parse_qs(urlsplit(p.url).query)[key]==[value],p.url
                assert overview.get_by_role('searchbox').is_visible(),overview.inner_text()[:500]
            overview_navigation(overview.get_by_role('link',name='Older products'),'overview_page','2')
            assert 'Studio archive' in overview.inner_text(),overview.inner_text()[:500]
            assert 'SOFTWARE-ARCHIVE' not in overview.inner_html()
            for label in ('One-time','Monthly','Annual'):
                assert overview.inner_text().count(label)==2
            for label in ('$25.25 total','$35.25 total','Recurring setup must be zero'):
                assert label in overview.inner_text()
            overview_navigation(overview.get_by_role('link',name='Newer products'),'overview_page','1')
            assert 'Studio archive' not in overview.inner_text()
            for name in ('Professional','Studio archive','%','_'):
                overview.get_by_role('searchbox').fill(name)
                overview_navigation(overview.get_by_role('button',name='Find software'),'overview_search',name)
                if name in ('%','_'):
                    assert 'No matching software' in overview.inner_text()
                else:
                    assert 'Studio archive' in overview.inner_text() and 'Studio collection' not in overview.inner_text()
            for edition in ('Starter','Professional'):
                for term,label in [('once','One-time'),('month','Monthly'),('year','Annual')]:
                    code=f'software-archive-{edition.lower()}-{term}'
                    overview.get_by_role('searchbox').fill(code)
                    overview_navigation(overview.get_by_role('button',name='Find software'),'overview_search',code)
                    hit=overview.locator('.overview-offer:has([data-offer-match])')
                    assert hit.count()==1 and hit.is_visible() and label in hit.inner_text()
                    heading=hit.locator('xpath=ancestor::tr').locator('th[scope=row]')
                    assert heading.is_visible() and heading.text_content()==edition
                    assert heading.inner_text()==edition.upper()
                    assert 'SOFTWARE-ARCHIVE' not in overview.inner_html()
                    if edition=='Professional' and term=='year':
                        assert 'Recurring setup must be zero' in hit.inner_text()
                        hit.screenshot(path=str(dest/'offer-code-match.png'))
            for partial in ('SOFTWARE-ARCHIVE-PROFESSIONAL-YEA','SOFTWARE-ARCHIVE-STARTER-MONTHLY'):
                overview.get_by_role('searchbox').fill(partial)
                overview_navigation(overview.get_by_role('button',name='Find software'),'overview_search',partial)
                assert 'No matching software' in overview.inner_text() and not overview.locator('[data-offer-match]').count()
            assert p.goto(url+'&overview_search=Professional').status==200
            for width in (390,1360):
                p.set_viewport_size(dict(width=width,height=900))
                assert p.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                p.locator('#software-overview-title').evaluate("e=>{document.activeElement.blur();e.scrollIntoView({block:'start',behavior:'instant'})}")
                assert p.locator('#software-overview-title').evaluate('''e=>{
                    const r=e.getBoundingClientRect()
                    return r.top>=0 && e.contains(document.elementFromPoint(r.left+12,r.top+r.height/2))
                }''')
                p.screenshot(path=str(dest/f'catalog-overview-{width}.png'))
            p.set_viewport_size(dict(width=390,height=844))
            assert p.goto(url+'&overview_page[]=2').status==200
            assert 'Studio collection 101' in overview.inner_text()
            assert p.goto(url).status==200
            area = p.locator('#subscription-review')
            items = area.locator('[data-merchant-review]')
            assert items.count()==1, p.locator('body').inner_text()[:250]
            for label in ('Payment failed','Original receipt recorded','Missing subscription reference','Access on hold','Check first receipt against invoice','No receipt recorded'):
                assert label in items.inner_text(), label
            assert '9910' not in area.inner_html() and '7700' not in area.inner_html()
            for confirm in ('confirm_original','review_enrollment'):
                form=area.locator('details').filter(has=p.locator('[name='+confirm+']'))
                form.locator('summary').click()
                for name in ('invoice_id','transaction_id','gateway_subscription_id'):
                    field=form.locator('[name='+name+']')
                    assert field.input_value()==''
                    assert field.evaluate('(e)=>e.required')==(name!='transaction_id' or confirm=='confirm_original')
                check=form.locator('[name='+confirm+']')
                assert check.is_visible() and not check.is_checked() and check.evaluate('(e)=>e.required')
                form.locator('summary').click()
            for width in (390,1360):
                p.set_viewport_size(dict(width=width,height=1900))
                area.evaluate("(e)=>e.scrollIntoView({block:'center',behavior:'instant'})")
                area.screenshot(path=str(dest/f'review-{width}.png'))
            p.set_viewport_size(dict(width=390,height=844))

            def scan(section,label,expected):
                seen = []
                while True:
                    if section=='subscription-review':
                        ids = [int(n) for n in re.findall(r'Invoice #([0-9]+)',items.inner_text())]
                    else:
                        ids = [int(f.input_value()) for f in p.locator('#'+section+' [name=invoice_id]').all()]
                    assert ids and not set(ids).intersection(seen)
                    seen.extend(ids)
                    older = p.get_by_role('link',name='Older '+label,exact=True)
                    if not older.count():
                        break
                    older.click()
                    p.wait_for_load_state()
                    assert p.url.endswith('#'+section)
                assert seen==expected,(label,seen)
                p.get_by_role('link',name='Newest '+label,exact=True).click()
                p.wait_for_load_state()
                return len(seen)

            unbound=scan('subscription-review','unverified invoices',[i for i in range(5035,5000,-1) if i!=5033])
            transactions=scan('subscription-transactions','recurring transactions',[i for i in range(5035,5000,-1) if i!=5034])
            payments=scan('subscription-payments','payment reviews',list(range(5034,5000,-1)))
            for raw in ('0','-1','01','1e3','18446744073709551616','%5B%5D=2'):
                query = raw if raw.startswith('%') else '='+raw
                assert p.goto(url+'&before_merchant'+query).status==200
                assert 'Invalid page reference' in area.inner_text() and 'Invoice #5035' in items.inner_text()
            assert p.goto(url+'&before_merchant=1').status==200
            assert 'No further invoices' in area.inner_text() and items.locator('li').count()==0
            p.get_by_role('link',name='Newest unverified invoices',exact=True).click()
            p.wait_for_load_state()
            assert 'Invoice #5035' in items.inner_text()
            assert p.goto(url+'&support=fixture').status==403
            assert p.locator('[data-merchant-review],#subscription-payments,#subscription-transactions').count()==0
            assert not writes
            limited=login('assistant')
            assert limited.goto(url).status in (200,403)
            assert 'review-interrupted-01' not in limited.content()
            assert limited.locator('[data-switch-schedule]').count()==0 and 'schedule-year' not in limited.content()
            assert limited.locator('#switch-recovery-title').count()==0
            assert limited.locator('[data-merchant-review],#subscription-payments,#subscription-transactions,[value=software_subscription_verify_original]').count()==0
            assert '99105035' not in limited.content()
            assert limited.goto(url+'&overview_search=Professional').status in (200,403)
            assert 'Studio archive' not in limited.content() and 'SOFTWARE-ARCHIVE' not in limited.content()
            assert limited.goto(url+'&overview_search=software-archive-professional-year').status in (200,403)
            assert not limited.locator('[data-offer-match]').count() and 'Studio archive' not in limited.content()
            (dest/'catalog-overview.json').write_text(json.dumps(dict(groups=101,editions=2,options=6,
                literal_search=True,limited_denied=True,upload=hashlib.sha256(archive.read_bytes()).hexdigest())))
            client=browser.new_context(viewport={'width':390,'height':844},service_workers='block')
            client.route('**/*',lambda route: route.continue_() if route.request.url.startswith(origin) else route.abort())
            page=client.new_page()
            page.set_default_timeout(10000)
            portal=origin+'existing/portal/index.php?software=1'
            assert page.goto(portal).status==200
            form=page.locator('form:has(input[value=login])')
            form.locator('[name=email]').fill('review-client@example.invalid')
            form.locator('[name=password]').fill('Synthetic review only')
            with page.expect_response(lambda r:r.request.method=='POST'):
                form.locator('button').click()
            page.wait_for_load_state()
            assert page.goto(portal).status==200 and page.locator('[data-software-licenses]').count()==1
            # The configured portal has neither a usable merchant nor a verified
            # reference for order 34. Do not offer a cancellation that cannot run.
            for number in (34,33,35):
                order=page.locator('article.workspace-card').filter(has_text=f'Domain: site{number}.example.com')
                assert order.count()==1 and order.locator('[value="software_subscription_cancel"]').count()==0
                notice=order.locator('[data-cancellation-review]')
                assert notice.is_visible() and 'Renewals may continue.' in notice.inner_text()
                assert f'include invoice REVIEW-{number}.' in notice.inner_text()
                assert notice.evaluate('(node) => node.scrollWidth <= node.clientWidth')
            assert '99100033' not in page.content() and '99100035' not in page.content()
            order.screenshot(path=str(dest/'cancellation-review-390.png'))
            # Exercise both stages on disposable, unpaid monthly orders. Restore
            # the failed-payment rows before continuing the unchanged history checks.
            def transition(invoice, prior, target):
                code="""define('CWP_BOOT',true);require 'includes/bootstrap.php';
                $GLOBALS['cwp_config']=require 'config.php';
                $row=query('UPDATE '.table('software_subscriptions').' SET status=? WHERE invoice_id=? AND client_id=1 AND status=?',
                           [$argv[3],$argv[1],$argv[2]]);
                if($row->rowCount()!==1)exit(2);"""
                subprocess.run(['php','-r',code,str(invoice),prior,target],cwd=web/'existing',check=True)
            # #5032 is held and unbound. #5033 has a retained account but no gateway configuration.
            owner=login('owner')
            for invoice,message in [
                (5032,'Verify the original merchant account before checking cancellation. Keep the existing subscription on hold.'),
                (5033,'Cancellation verification requires the original payment gateway configuration. Renewals may continue.'),
            ]:
                transition(invoice,'payment_failed','cancelling')
                try:
                    changed=state()
                    assert owner.goto(url).status==200
                    recovery=owner.locator('#subscription-payments form:has([name=verify_cancellation])')
                    assert recovery.count()==1 and recovery.locator('[name=invoice_id]').input_value()==str(invoice)
                    sid=recovery.locator('[name=gateway_subscription_id]')
                    assert sid.input_value()==str(99100000+invoice-5000)
                    button=recovery.get_by_role('button',name=f'Verify cancellation for invoice {invoice}',exact=True)
                    assert button.is_visible() and button.evaluate('(b) => b.scrollWidth <= b.clientWidth')
                    if invoice==5033:
                        recovery.locator('..').screenshot(path=str(dest/'verify-cancellation-390.png'))
                    for invalid in (True,False):
                        if invalid:
                            sid.evaluate("(el) => el.value='0'")
                        expected='Select the original subscription and invoice.' if invalid else message
                        with owner.expect_response(lambda r:r.request.method=='POST') as result:
                            button.click()
                        owner.wait_for_load_state()
                        assert result.value.status==200 and expected in owner.locator('body').inner_text(), (invoice,result.value.status,expected)
                        assert owner.goto(url).status==200 and recovery.count()==1 and state()==changed
                finally:
                    transition(invoice,'cancelling','payment_failed')
                assert state()==before
            owner.context.close()
            for number,status,expected in [
                (34,'review','Subscription: Billing review \u00b7 software remains locked until payment is reconciled'),
                (33,'pending_first_payment','Subscription: Awaiting first verified payment \u00b7 software remains locked'),
            ]:
                transition(5000+number,'payment_failed',status)
                try:
                    changed=state()
                    assert changed!=before
                    response=page.goto(portal)
                    assert response.status==200 and expected in response.text()
                    order=page.locator('article.workspace-card').filter(has_text=f'Domain: site{number}.example.com')
                    assert order.count()==1 and expected in order.inner_text()
                    assert 'This invoice is not marked paid.' in order.inner_text()
                    assert order.locator('form').count()==0 and state()==changed
                    order.screenshot(path=str(dest/f'unpaid-{status}-390.png'))
                finally:
                    transition(5000+number,status,'payment_failed')
                assert state()==before
            assert page.goto(portal).status==200
            assert page.locator('[data-plan-change-interrupted]').count()==0
            assert page.locator('[data-switch-schedule]').count()==0 and 'schedule-year' not in page.content()
            assert page.locator('#software-decisions').count()==0 and 'decision-review-' not in page.content()
            other=browser.new_context(viewport={'width':390,'height':844},service_workers='block')
            other.route('**/*',lambda route: route.continue_() if route.request.url.startswith(origin) else route.abort())
            second=other.new_page()
            second.set_default_timeout(10000)
            assert second.goto(portal).status==200
            sign_in=second.locator('form:has(input[value=login])')
            sign_in.locator('[name=email]').fill('foreign@example.invalid')
            sign_in.locator('[name=password]').fill(other_password)
            with second.expect_response(lambda r:r.request.method=='POST'):
                sign_in.locator('button').click()
            second.wait_for_load_state()
            assert second.goto(portal).status==200
            assert 'include invoice REVIEW-34.' not in second.content()
            verify_schedule(second,False)
            warning=second.locator('[data-plan-change-interrupted]')
            assert warning.count()==1 and warning.is_visible()
            assert 'Do not pay again.' in warning.inner_text() and 'Contact billing' in warning.inner_text()
            assert 'review-interrupted-01' not in second.content() and 'gateway:synthetic' not in second.content()
            assert warning.locator('a,form,button,input').count()==0
            assert warning.evaluate('(node) => node.scrollWidth <= node.clientWidth')
            warning.screenshot(path=str(dest/'client-switch-recovery-390.png'))
            # Break one disposable checkpoint at a time, preserving a valid payment warning
            # when only a separate quote failed. Never render an unverified payment history.
            def checkpoint(switch_id, value):
                code="""define('CWP_BOOT',true);require 'includes/bootstrap.php';$GLOBALS['cwp_config']=require 'config.php';
                if(config()['db']['name']!=='cwp_product_model_test'||config()['db']['host']!=='127.0.0.1'
                    ||!preg_match('/^srq_[a-f0-9]{12}_$/D',config()['db']['prefix'])
                    ||!in_array($argv[1],['review-unanswered-01','review-interrupted-01'],true))exit(2);
                $prior=one('SELECT history_hash FROM '.table('software_plan_switches').' WHERE client_id=2 AND switch_id=?',[$argv[1]]);
                if(!$prior||!preg_match('/^[0-9a-f]{64}$/D',$argv[2]))exit(3);
                $changed=query('UPDATE '.table('software_plan_switches').' SET history_hash=? WHERE client_id=2 AND switch_id=? AND history_hash=?',
                    [$argv[2],$argv[1],$prior['history_hash']]);
                if($changed->rowCount()!==1)exit(4);echo $prior['history_hash'];"""
                return subprocess.check_output(['php','-r',code,switch_id,value],cwd=web/'existing').decode()
            for switch_id in ('review-unanswered-01','review-interrupted-01'):
                prior=checkpoint(switch_id,'0'*64)
                try:
                    changed=state()
                    assert changed!=before and second.goto(portal).status==200
                    assert second.locator('input[value=software_switch_decision]').count()==0
                    assert all(x not in second.content() for x in ('review-unanswered-01','review-interrupted-01',prior))
                    if switch_id=='review-unanswered-01':
                        assert warning.count()==1 and 'Do not pay again.' in warning.inner_text()
                        assert second.get_by_text('Plan change quotes are temporarily unavailable.',exact=False).is_visible()
                        assert warning.locator('button,a,input,form').count()==0
                        warning.screenshot(path=str(dest/'verified-hold-390.png'))
                    else:
                        assert second.locator('#plan-change-status').count()==0
                        assert second.get_by_text('Plan change status and quotes are temporarily unavailable.',exact=False).is_visible()
                    assert page.goto(portal).status==200 and page.locator('#plan-change-status').count()==0
                    assert state()==changed
                finally:
                    assert checkpoint(switch_id,prior)=='0'*64
                assert before==state()
            assert second.goto(portal).status==200 and warning.is_visible()
            decisions=second.locator('#software-decisions')
            assert decisions.locator('article').count()==5
            assert all(label in decisions.inner_text() for label in ('Quote accepted','Quote declined','Withdrawn after acceptance','2027-01-03T00:00:00Z'))
            assert 'decision-review-06' not in decisions.inner_text() and 'decision-review-07' not in decisions.inner_text()
            assert decisions.locator('input,form,button').count()==0
            assert decisions.evaluate('(node) => node.scrollWidth <= node.clientWidth')
            decisions.screenshot(path=str(dest/'decision-history-390.png'))
            decisions.get_by_role('link',name='Next decisions').click()
            second.wait_for_load_state()
            assert decisions.locator('article').count()==1 and 'decision-review-06' in decisions.inner_text()
            assert 'decision-review-07' not in second.content() and warning.is_visible()
            decisions.get_by_role('link',name='Previous decisions').click()
            second.wait_for_load_state()
            assert decisions.locator('article').count()==5
            for query in ('sw_decisions[]=1','sw_decisions=0','sw_decisions=9999999','sw_decisions=01'):
                assert second.goto(portal+'&'+query).status==400
            other.close()
            def follow(label):
                page.get_by_role('link',name=label,exact=True).click()
                page.wait_for_load_state()
            def entries():
                return [int(i) for i in re.findall(r'History fixture (\d+)',page.locator('[data-software-licenses]').inner_text())]
            downloads=page.locator('a[href*="software-download.php"]')
            for query in ('sw_release_before=2','sw_release_for[]=1','sw_license_before=1&sw_license_after=2','sw_license_after=01'):
                assert page.goto(portal+'&'+query).status==400
            for lid in (101,102,103):
                assert page.goto(portal+'&sw_release_for='+str(lid)).status==200
                assert not downloads.count() and 'Archive ' not in page.locator('body').inner_text()
            assert page.goto(portal+'&sw_license_before=1').status==200 and entries()==[]
            follow('Latest licenses')
            assert page.goto(portal+'&sw_history=recurring&sw_before=20').status==200
            licenses=entries()
            assert len(licenses)==20
            while page.get_by_role('link',name='Older licenses',exact=True).count():
                follow('Older licenses')
                licenses.extend(entries())
            assert licenses==list(range(101,0,-1))
            follow('Newer licenses')
            assert entries()==list(range(21,1,-1))
            follow('Older licenses')
            assert entries()==[1] and 'history1.example.com' in page.locator('[data-software-licenses]').inner_text()
            follow('Browse releases for license #1')
            versions=[]
            while True:
                assert 'sw_history=recurring' in page.url and 'sw_before=20' in page.url
                assert 0<downloads.count()<=20
                versions.extend(int(re.match(r'Archive (\d+)',title)[1]) for title in downloads.all_inner_texts())
                if not page.get_by_role('link',name='Older releases',exact=True).count():
                    break
                follow('Older releases')
            assert versions==list(range(251,0,-1))
            link=downloads.last.get_attribute('href')
            assert link.startswith(origin) and link.endswith('id=1&license=1')
            response=client.request.get(link)
            assert response.status==200 and response.body()==original.read_bytes()
            for lid in (2,101,102,103):
                assert client.request.get(link[:-1]+str(lid)).status==404
            assert client.request.get(link.replace('?id=1','?id=252')).status==404
            follow('Latest releases')
            assert downloads.count()==20
            follow('Download overview')
            assert 'sw_release_for' not in page.url and entries()==[1]
            browser.close()
        assert before == state()
        (dest/'license-history.json').write_text(json.dumps(dict(licenses=len(licenses),releases=len(versions),
            mismatches_denied=4,unpublished_denied=True,oldest_zip=True,unchanged=True,
            upload=hashlib.sha256(archive.read_bytes()).hexdigest())))
        (dest/'review-queues.json').write_text(json.dumps(dict(unbound=unbound,transactions=transactions,
            payments=payments,invalid=6,unchanged=True,limited_denied=True,upload=hashlib.sha256(archive.read_bytes()).hexdigest())))
        print('PASS subscription review queues',unbound,transactions,payments)
    finally:
        server.terminate()
        server.wait(timeout=10)
