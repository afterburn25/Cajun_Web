"""Run in an isolated CWP test workspace with a disposable MariaDB and Chromium."""
from pathlib import Path
import hashlib,json,os,shutil,socket,subprocess,tempfile,time,zipfile
from playwright.sync_api import sync_playwright

root=Path(__file__).resolve().parents[1]
dest=root/'qa'
tag='vps-drafts'
if not __debug__ or os.environ.get('CWP_TEST_DATABASE')!='cwp_test':
    raise RuntimeError('Require isolated cwp_test and enabled assertions')
e=os.environ.copy()
with tempfile.TemporaryDirectory(prefix='cwp-vps-') as tmp:
    temp=Path(tmp)
    web=temp/'web'
    web.mkdir()
    archive,=(root/'dist').glob('*-COMPLETE-UPLOAD.zip')
    with zipfile.ZipFile(archive) as payload:
        for member in payload.namelist():
            path=(temp/'site'/member).resolve()
            assert path.is_relative_to(temp/'site') and (root/'site'/member).read_bytes()==payload.read(member)
        payload.extractall(temp/'site')
    shutil.copyfile(root/'test-runtime/config-fixture.php',temp/'fixture.php')
    shutil.copyfile(root/'tests/catalog_vps_fixture.php',temp/'seed.php')
    subprocess.run(['php','seed.php'],cwd=temp,check=True)
    (temp/'site').rename(web/'existing')
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',8091))
    server=subprocess.Popen(['php','-S','127.0.0.1:8091','-t',str(web)],cwd=temp,stderr=subprocess.DEVNULL)
    try:
        time.sleep(1)
        assert server.poll() is None
        with sync_playwright() as pw:
            b=pw.chromium.launch(headless=True)
            ctx=b.new_context(viewport=dict(width=390,height=920),service_workers='block')
            ctx.route('**/*',lambda route:route.continue_() if route.request.url.startswith('http://127.0.0.1:8091/') else route.abort())
            p=ctx.new_page()
            p.set_default_timeout(12000)
            admin='http://127.0.0.1:8091/existing/admin/index.php?view='
            assert p.goto(admin+'login').status==200
            login=p.locator('form:has(input[name=action][value=login])')
            login.locator('[name=email]').fill('vps-owner@example.invalid')
            login.locator('[name=password]').fill('Synthetic setup only')
            with p.expect_response(lambda r:r.request.method=='POST') as signin:
                login.locator('button').click()
            assert signin.value.status==303 and login.count()==0,signin.value.status
            def sql(stmt):
             prefix="define('CWP_BOOT',true);require 'includes/bootstrap.php';$GLOBALS['cwp_config']=require 'config.php';"
             return subprocess.check_output(['php','-r',prefix+stmt],cwd=web/'existing',env=e).decode()
            catalog=admin+'catalog'
            def data():
             return json.loads(sql("""echo json_encode(all('SELECT p.id,p.revision,p.family,p.status,p.sku,r.snapshot FROM '.table('catalog_products').' p JOIN '.table('catalog_revisions').' r ON p.id=r.product_id AND p.revision=r.revision ORDER BY p.id'));"""))
            def submit(form):
             with p.expect_response(lambda r:r.request.method=='POST') as response:form.locator('button').last.click()
             p.wait_for_load_state()
             result=response.value.status
             if result not in (303,200):print('unexpected result',result)
             return result
            assert p.goto(catalog).status==200
            p.get_by_role('link',name='Compare VPS drafts').click()
            panel=p.locator('#vps-comparison')
            form=p.locator('#product-editor form')
            def field(k):return form.locator('[name='+k+']')
            def new(sku,title):
             panel.get_by_role('link',name='New VPS draft').click()
             assert field('family').input_value()=='vps'
             assert field('status').locator('option').all_text_contents()==['Draft','Retired']
             field('sku').fill(sku)
             field('title').fill(title)
             field('term').select_option('month')
            new('VPS-TEST-A','Studio small')
            form.locator('summary').click()
            field('vps_management').select_option('managed')
            for k,v in dict(vps_transfer='2000',vps_cores='2',vps_ram='4',vps_disk='80',vps_region='Demo West',vps_image='Linux <test>',features='Existing notes',cost='12.30',amount='25.00').items():field(k).fill(v)
            s=submit(form)
            if s!=303:print('first',s,p.locator('[role=alert]').all_inner_texts()[:1])
            assert s==303
            assert field('vps_image').input_value()=='Linux <test>' and field('features').input_value()=='Existing notes'
            assert len(data())==1 and json.loads(data()[0]['snapshot'])['vps_resources']['ram']==4
            assert panel.locator('test').count()==0
            stale=p.url.split("#")[0]
            old=ctx.new_page();old.goto(stale)
            field('vps_ram').fill('8')
            field('vps_review').select_option('record')
            field('vps_observed_date').fill('2025-04-01')
            field('vps_observed_access').select_option('listed')
            field('vps_observed_remaining').fill('0')
            field('vps_observed_funding').select_option('credit')
            assert submit(form)==303
            assert field('vps_ram').input_value()=='8'
            assert field('vps_management').input_value()=='managed' and field('vps_transfer').input_value()=='2000'
            before=data()
            review=json.loads(before[0]['snapshot'])['vps_observation']
            assert review==dict(date='2025-04-01',access='listed',remaining=0,funding='credit')
            assert field('vps_review').input_value()=='keep'
            # Simulate a partially restored catalog row while the editor is open.
            saved_ref=json.loads(before[0]['snapshot'])['provider_ref']
            def set_reference(value):
             sql("query('UPDATE '.table('catalog_products').' SET provider_ref=? WHERE sku=?',["+
                 json.dumps(value)+",'VPS-TEST-A']);")
            assert saved_ref!='fixture-mismatch'
            try:
             set_reference('fixture-mismatch')
             assert submit(form)==200 and data()==before
             assert p.goto(stale).status==200
             assert 'This VPS offer could not be verified' in p.locator('#product-editor').inner_text()
             assert field('vps_review').count()==0
             assert panel.locator('[data-vps-observation]').inner_text()=='Observation unavailable'
             assert 'Servers remaining' not in panel.inner_text()
            finally:
             set_reference(saved_ref)
            assert p.reload().status==200 and data()==before
            assert field('vps_review').input_value()=='keep'
            assert 'Servers remaining: 0' in panel.inner_text()
            field('vps_ram').fill('16')
            assert submit(form)==200 and data()==before
            assert 'clear or replace' in p.locator('body').inner_text().lower()
            assert int(before[0]['revision'])==2
            old.locator('#product-editor button').last.click()
            old.wait_for_load_state()
            assert 'product changed' in old.locator('body').inner_text().lower() and data()==before
            old.close()
            for k,v in [('vps_cores','65'),('status','published')]:
             p.goto(stale)
             assert p.reload().status==200
             field(k).evaluate("(e,v)=>{if(e.tagName==='SELECT')e.add(new Option(v,v));e.value=v;e.form.noValidate=true}",v)
             assert submit(form)==200 and data()==before
            p.goto(stale)
            new('VPS-TEST-B','Studio custom')
            assert submit(form)==303
            rows=data()
            assert len(rows)==2 and all(row['status']=='draft' and row['family']=='vps' for row in rows)
            assert sql("""echo query('SELECT COUNT(*) FROM '.table('catalog_revisions'))->fetchColumn();""")=='3'
            assert sql("""echo query('SELECT COUNT(*) FROM '.table('studio_invoices'))->fetchColumn();""")=='0'
            assert panel.locator('tbody tr').count()==2
            txt=panel.inner_text()
            for msg in ('Studio small','Studio custom','8 GB RAM','Linux <test>','Unknown','$12.30','$25.00'):
             assert msg in txt,(msg,txt[:280])
            new('VPS-TEST-C','Studio expanded')
            field('vps_management').select_option('managed')
            for k,v in dict(vps_transfer='3000',vps_cores='4',vps_ram='8',vps_disk='80',vps_region='Demo West',vps_image='Linux <test>',amount='40.00').items():field(k).fill(v)
            assert submit(form)==303
            expanded=data()
            assert len(expanded)==3 and all(r['status']=='draft' for r in expanded)
            source=panel.locator('tbody tr').filter(has_text='Studio small')
            note=source.locator('[data-vps-observation]').inner_text()
            assert all(x in note for x in ('2025-04-01 UTC','Servers remaining: 0','Listed in account','Prepaid credit'))
            assert panel.get_by_text('No account observation',exact=True).count()==2
            option=source.locator('[data-label="Larger drafts"]')
            for msg in ('VPS-TEST-C','+2 vCPU','+1000 GB transfer/month','+$15.00 per month'):
             assert msg in option.inner_text(),(msg,option.inner_text())
            assert panel.locator('[data-label="Larger drafts"] a').count()==1
            assert 'Fully managed' in source.inner_text()
            p.set_viewport_size(dict(width=390,height=844))
            for link in panel.get_by_role('link').all():
             link.evaluate("(e)=>e.scrollIntoView({block:'center',behavior:'instant'})")
             link.click(trial=True)
             assert link.evaluate("(e)=>{const b=e.getBoundingClientRect();return e.contains(document.elementFromPoint(b.x+b.width/2,b.y+b.height/2))}")
            assert p.evaluate("document.documentElement.scrollWidth<=window.innerWidth")
            for width in (390,1360):
             p.set_viewport_size(dict(width=width,height=2400))
             panel.evaluate("(e)=>e.scrollIntoView({block:'center',behavior:'instant'})")
             panel.screenshot(path=str(dest/(tag+'-compare-'+str(width)+'.png')))
            option.locator('a').click()
            assert field('sku').input_value()=='VPS-TEST-C' and field('vps_transfer').input_value()=='3000'
            field('vps_management').select_option('self')
            assert submit(form)==303 and panel.locator('[data-label="Larger drafts"] a').count()==0
            assert sql("echo query('SELECT COUNT(*) FROM '.table('studio_invoices'))->fetchColumn();")=='0'
            assert int(next(r for r in data() if r['sku']=='VPS-TEST-C')['revision'])==2
            source.get_by_role('link').first.click()
            assert field('sku').input_value()=='VPS-TEST-A'
            field('vps_review').select_option('clear')
            field('vps_ram').fill('16')
            assert submit(form)==303
            assert source.locator('[data-vps-observation]').inner_text()=='No account observation'
            assert 'vps_observation' not in json.loads(next(r for r in data() if r['sku']=='VPS-TEST-A')['snapshot'])
            assert sql("echo query('SELECT COUNT(*) FROM '.table('studio_invoices'))->fetchColumn();")=='0'
            print('PASS comparison and management change, no invoice')
            print('PASS two draft records, three revisions, two denied invalid submissions, stale form denied, no invoice')
            b.close()
            evidence=dict(revision_mismatch_blocked=True,upload=hashlib.sha256(archive.read_bytes()).hexdigest(),fixture=rows,comparison=expanded,after_change=data(),
                          denied=['stale','cores','published','observation-mismatch'],invoices=0,
                          scope='Disposable catalog estimates only. No provider requests.')
            (dest/(tag+'-browser.json')).write_text(json.dumps(evidence,indent=2))
    finally:
        server.terminate()
        server.wait(timeout=10)
