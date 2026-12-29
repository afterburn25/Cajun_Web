"""Run in an isolated CWP test workspace with a disposable MariaDB and Chromium."""
from pathlib import Path
import hashlib,json,os,shutil,socket,subprocess,tempfile,time,zipfile
from playwright.sync_api import sync_playwright

root=Path(__file__).resolve().parents[1]
dest=root/'qa'
tag='software-obligation'
if not __debug__ or os.environ.get('CWP_TEST_DATABASE')!='cwp_test':
    raise RuntimeError('Require isolated cwp_test and enabled assertions')
e=os.environ.copy()
with tempfile.TemporaryDirectory(prefix='cwp-obligation-') as tmp:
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
    shutil.copyfile(root/'tests/software_obligation_fixture.php',temp/'seed.php')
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
            url='http://127.0.0.1:8091/existing/portal/index.php?software=1'
            def customer(cid):
                ctx=b.new_context(viewport=dict(width=390,height=920),service_workers='block')
                ctx.route('**/*',lambda route:route.continue_() if route.request.url.startswith('http://127.0.0.1:8091/') else route.abort())
                p=ctx.new_page()
                p.set_default_timeout(10000)
                assert p.goto(url).status==200
                form=p.locator('form:has(input[name=action][value=login])')
                form.locator('[name=email]').fill(f'ps-decision-{cid}@example.invalid')
                form.locator('[name=password]').fill('Synthetic test only')
                form.locator('button').click()
                assert p.goto(url).status==200
                return p
            primary=customer(1)
            other=customer(2)
            def sql(stmt):
             prefix="define('CWP_BOOT',true);require 'includes/bootstrap.php';$GLOBALS['cwp_config']=require 'config.php';"
             return subprocess.check_output(['php','-r',prefix+stmt],cwd=web/'existing',env=e).decode()
            def formcount(pg):
             return pg.locator('form[data-authorize-net]').count()
            def bodytext(pg):
             return pg.locator('body').inner_text()
            print('Checkout form counts',formcount(primary),formcount(other),flush=True)
            assert formcount(primary)==2 and formcount(other)==1
            assert 'unrelated-invoice' not in bodytext(primary) and 'buyer-single' not in bodytext(other)
            sql("""query("UPDATE ".table('studio_invoices')." SET amount_cents=amount_cents+1 WHERE reference='buyer-single'");
              query("UPDATE ".table('software_orders')." SET quantity=2 WHERE domain='buyer-recurring.example'");""")
            assert primary.reload().status==200
            assert formcount(primary)==0 and bodytext(primary).count('Checkout paused.')==2
            primary.locator('article.workspace-card').filter(has_text='buyer-single').first.screenshot(path=str(dest/(tag+'-pause.png')))
            sql("""query("UPDATE ".table('studio_invoices')." SET amount_cents=amount_cents-1 WHERE reference='buyer-single'");
             query("UPDATE ".table('software_orders')." SET quantity=1 WHERE domain='buyer-recurring.example'");
             query("UPDATE ".table('software_orders')." SET client_id=1 WHERE domain='unrelated-invoice.example'");""")
            assert primary.reload().status==200 and other.reload().status==200
            assert formcount(primary)==2 and 'unrelated-invoice' not in bodytext(primary) and formcount(other)==0
            assert sql("""foreach(['invoice_payments','software_charges','software_charge_attempts','software_subscriptions'] as $t)echo query('SELECT COUNT(*) FROM '.table($t))->fetchColumn();""")=='0000'
            print('PASS invoice ownership, cross-client renewal, stale price and quantity, recovery, no payment or enrollment')
            (dest/(tag+'-browser.json')).write_text(json.dumps(dict(upload=hashlib.sha256(archive.read_bytes()).hexdigest(),denied=['renewal ownership','order ownership','price','quantity'],valid_forms=2,recovered=2,billing_rows=0,external_network='blocked',scope='synthetic local gateway settings; no card data or gateway requests'),indent=2))
            b.close()
    finally:
        server.terminate()
        server.wait(timeout=10)
