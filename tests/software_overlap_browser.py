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
            assert cards.filter(has_text='Enrollment paused.').count() == 2
            held = cards.filter(has_text='pending plan change for this site')
            assert held.count() == 1 and 'perpetual-source.example.com' in held.inner_text()
            assert held.locator('form[data-authorize-net]').count() == 0
            held.screenshot(path=str(dest / 'switch-held.png'))
            blocked = cards.filter(has_text='Enrollment paused.').filter(has_text='existing subscription')
            assert blocked.count() == 1 and 'paid.example.com' in blocked.inner_text()
            assert blocked.locator('form[data-authorize-net]').count() == 0
            control = cards.filter(has_text='separate.example.com')
            assert control.locator('form[data-authorize-net]').count() == 1
            blocked.screenshot(path=str(dest / 'overlap-paused.png'))
            form = page.locator(f'form:has(input[name=product_id][value="{int(sys.argv[1])}"])')
            form.locator('[name=domain]').fill('WWW.PAID.EXAMPLE.COM')
            form.locator('[name=subscribe]').check()
            with page.expect_response(lambda r: r.request.method == 'POST') as response:
                form.locator('button').click()
            assert response.value.status in (200, 302, 303)
            page.wait_for_load_state()
            page.get_by_text('Review the existing subscription for this software', exact=False).first.wait_for()
            assert blocked.count() == 1 and control.locator('form[data-authorize-net]').count() == 1
            assert held.count() == 1 and held.locator('form[data-authorize-net]').count() == 0
            browser.close()
        (dest / 'overlap-browser.json').write_text(json.dumps(dict(
            upload=hashlib.sha256(archive.read_bytes()).hexdigest(), blocked_forms=0, held_forms=0,
            separate_site_forms=1, site_quote='declined', duplicate_order='refused', external_network='blocked',
            scope='Disposable customer and synthetic payment settings. No gateway submission.'), indent=2))
    finally:
        server.terminate()
        server.wait(timeout=10)
