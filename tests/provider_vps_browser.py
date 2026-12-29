"""Installed owner views over synthetic VPS observations. Never submit a live read."""
from pathlib import Path
import hashlib, json, os, socket, subprocess, tempfile, time, zipfile
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[1]
if (not __debug__ or os.environ.get('CWP_TEST_DATABASE') != 'cwp_test'
        or os.environ.get('CWP_TEST_HOST') != '127.0.0.1' or os.environ.get('CWP_TEST_USER') != 'cwp_test'):
    raise RuntimeError('Requires a disposable loopback database and enabled assertions')
dest = root / 'qa'
archive, = (root/'dist').glob('*-COMPLETE-UPLOAD.zip')
storage = (root/'test-runtime/provider-vps-private').resolve(strict=True)
report = json.loads((dest/'vps-native.json').read_text())
assert len(report['checks']) >= 35 and all(c['passed'] for c in report['checks'])
with socket.socket() as sock:
    sock.bind(('127.0.0.1',0))
    port = sock.getsockname()[1]
origin = f'http://127.0.0.1:{port}/'
base = origin + 'existing/admin/index.php?view='
with tempfile.TemporaryDirectory(prefix='vps-browser-') as tmp:
    web = Path(tmp)/'web'
    site = web/'existing'
    with zipfile.ZipFile(archive) as z:
        for name in z.namelist():
            assert (site/name).resolve().is_relative_to(site)
            assert z.read(name) == (root/'site'/name).read_bytes()
        z.extractall(site)
    with (site/'config.php').open('x') as f:
        f.write("""<?php return ['site_url'=>'http://127.0.0.1:%d/existing','storage'=>getenv('VPS_TEST_STORAGE'),
            'key'=>str_repeat('synthetic-cloud-providers-',3),'db'=>['host'=>'127.0.0.1','port'=>(int)getenv('CWP_TEST_PORT'),
            'name'=>'cwp_test','user'=>'cwp_test','pass'=>getenv('CWP_TEST_PASSWORD'),'prefix'=>'pvsi_']];""" % port)
    env = dict(os.environ,VPS_TEST_STORAGE=str(storage))
    def snapshot():
        return subprocess.check_output(['php','-r',"""define('CWP_BOOT',true);require 'includes/bootstrap.php';
            $GLOBALS['cwp_config']=require 'config.php';
            foreach(['provider_refreshes','provider_refresh_results','provider_observation_vps','provider_profiles'] as $n)
                echo hash('sha256',serialize(all('SELECT * FROM '.table($n).' ORDER BY id')));"""],cwd=site,env=env)
    before=snapshot()
    assert len(before)==256
    server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(web)],cwd=tmp,env=env,stderr=subprocess.DEVNULL)
    try:
        time.sleep(1)
        assert server.poll() is None
        with sync_playwright() as pw:
            browser=pw.chromium.launch(headless=True)
            def login(num):
                ctx=browser.new_context(viewport={'width':390,'height':844},service_workers='block')
                ctx.route('**/*',lambda r:r.continue_() if r.request.url.startswith(origin) else r.abort())
                page=ctx.new_page()
                page.set_default_timeout(10000)
                assert page.goto(base+'login').status==200
                form=page.locator('form:has(input[value=login])')
                form.locator('[name=email]').fill(f'providers{num}@example.invalid')
                form.locator('[name=password]').fill('Synthetic provider owner passphrase')
                with page.expect_response(lambda r:r.request.method=='POST') as post:
                    form.locator('button').click()
                page.wait_for_load_state()
                assert post.value.status==303 and not form.count()
                return page
            url=base+'provider-settings&section=cloud'
            page=login(1)
            assert page.goto(url).status==200
            panel=page.locator('#vps-inventory')
            assert panel.count()==1
            assert panel.locator('details').count()==2
            for element in panel.locator('summary').all():
                element.click()
            text=panel.inner_text()
            for term in ('317, 678','317, 901','Skipped 2','20i refused access','Historical list'):
                assert term in text,term
            comparison=panel.locator('[data-vps-comparison="managed"]')
            assert comparison.count()==1 and panel.locator('[data-vps-comparison="list"]').count()==0
            assert all(label in comparison.inner_text() for label in (
                'IDs in both lists: 1','Earlier entries skipped: 1','Only in the later list (1)',
                'Only in the earlier list (1)','do not prove creation or deletion'))
            assert comparison.locator('p').filter(has_text='Only in the later').inner_text().strip().endswith('317')
            assert comparison.locator('p').filter(has_text='Only in the earlier').inner_text().strip().endswith('724')
            assert comparison.locator('a,form,button,input').count()==0
            assert 'never-save' not in page.content() and 'SYNTHETIC_' not in page.content()
            for action in ['list','managed']:
                assert panel.locator(f'form:has(input[value="provider_inventory_vps_{action}"])').count()==1
            for width in [390,1360]:
                page.set_viewport_size({'width':width,'height':844})
                page.goto(url+'#vps-inventory')
                page.wait_for_function('''() => {
                    const h=document.querySelector('#vps-inventory h2'), b=h.getBoundingClientRect();
                    return b.top>=0 && b.bottom<=innerHeight && h.contains(document.elementFromPoint(b.left+10,b.top+b.height/2));
                }''')
                assert panel.evaluate('(el)=>el.scrollWidth<=el.clientWidth+1')
                for details in panel.locator('details').all():
                    if not details.evaluate('(el)=>el.open'):
                        details.locator('summary').click()
                assert comparison.evaluate('(el)=>el.scrollWidth<=el.clientWidth+1')
                for button in panel.locator('button').all():
                    button.evaluate("(el)=>el.scrollIntoView({block:'center',behavior:'instant'})")
                    button.click(trial=True)
                page.set_viewport_size({'width':width,'height':int(panel.bounding_box()['height'])+220})
                panel.evaluate("(el)=>el.scrollIntoView({block:'center',behavior:'instant'})")
                panel.screenshot(path=str(dest/f'vps-identities-{width}.png'))
                page.goto(url)
            form=panel.locator('form:has(input[value=provider_inventory_vps_list])')
            assert not form.locator('input[type=password]').count()
            form.locator('[name=csrf]').evaluate("(el)=>el.value='invalid'")
            with page.expect_response(lambda r:r.request.method=='POST') as post:
                form.locator('button').click()
            page.wait_for_load_state()
            assert post.value.status in (200,303,400,403,422)
            limited=login(2)
            assert limited.goto(url).status in (200,403)
            assert not limited.locator('#vps-inventory').count() and '317, 901' not in limited.content()
            assert 'Only in the earlier list' not in limited.content()
            browser.close()
        assert snapshot()==before
        (dest/'vps-browser.json').write_text(json.dumps(dict(upload=hashlib.sha256(archive.read_bytes()).hexdigest(),
            history=True,staff_denied=True,unchanged=True,widths=[390,1360])))
    finally:
        server.terminate()
        server.wait(timeout=10)
