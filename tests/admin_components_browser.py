import argparse
import json
import subprocess
import tempfile
import threading
from contextlib import contextmanager
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlparse

from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[1]
VIEWPORTS = ((1440, 1000), (1024, 900), (390, 844), (320, 720))


def deep_link_lifecycle_page(corrective: bool = False) -> str:
    correction = '<input id="corrective-focus" value="Fix this">' if corrective else ''
    return f'''<!doctype html><html><head><meta charset="utf-8"><title>Deep-link lifecycle focus</title></head>
<body tabindex="-1">{correction}<section id="software-existing-package-tools" tabindex="-1" data-admin-deep-link-target>
<h1>Existing software packages</h1></section></body></html>'''


def upload_redirect_page(admin_js: str, review: bool = False) -> str:
    if review:
        body = '<section id="software-existing-package-tools" tabindex="-1" data-admin-deep-link-target><h1>Existing software packages</h1></section>'
    else:
        body = '''<form method="post" action="/upload" data-software-package-upload>
<progress value="0" max="100" hidden data-upload-progress></progress><p data-upload-status>Ready.</p>
<button type="submit">Upload and review</button></form>'''
    return f'<!doctype html><html><head><meta charset="utf-8"><title>XHR redirect focus</title></head><body>{body}<script>{admin_js}</script></body></html>'


@contextmanager
def upload_redirect_server(admin_js: str):
    start = upload_redirect_page(admin_js).encode()
    review = upload_redirect_page(admin_js, review=True).encode()

    class Handler(BaseHTTPRequestHandler):
        def response(self, body: bytes) -> None:
            self.send_response(200)
            self.send_header('Content-Type', 'text/html; charset=utf-8')
            self.send_header('Content-Length', str(len(body)))
            self.end_headers()
            self.wfile.write(body)

        def do_GET(self) -> None:
            path = urlparse(self.path).path
            if path == '/start':
                self.response(start)
            elif path == '/review':
                self.response(review)
            else:
                self.send_error(404)

        def do_POST(self) -> None:
            if urlparse(self.path).path != '/upload':
                self.send_error(404)
                return
            length = int(self.headers.get('Content-Length', '0'))
            if length:
                self.rfile.read(length)
            self.send_response(303)
            self.send_header('Location', '/review?software_upload=accepted#software-existing-package-tools')
            self.end_headers()

        def log_message(self, _format: str, *args) -> None:
            pass

    server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()
    try:
        yield f'http://127.0.0.1:{server.server_port}'
    finally:
        server.shutdown()
        thread.join(timeout=5)
        server.server_close()


def fixture() -> str:
    result = subprocess.run(
        ['php', 'tests/admin_components_browser_fixture.php'],
        cwd=ROOT,
        capture_output=True,
        check=False,
    )
    stdout = result.stdout.decode('utf-8', errors='strict')
    stderr = result.stderr.decode('utf-8', errors='replace')
    if result.returncode != 0 or stderr or '<main class="fixture">' not in stdout:
        raise RuntimeError('Component fixture failed: ' + (stderr or stdout[-1000:]))
    return stdout


def run(output_dir: Path) -> dict:
    html = fixture()
    admin_js = (ROOT / 'site/assets/js/admin.js').read_text(encoding='utf-8')
    checks = []

    def passed(name: str, evidence: dict | None = None) -> None:
        row = {'name': name, 'passed': True}
        if evidence is not None:
            row['evidence'] = evidence
        checks.append(row)

    output_dir.mkdir(parents=True, exist_ok=True)
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(headless=True)
        try:
            page = browser.new_page(viewport={'width': 1440, 'height': 1000})
            page.set_default_timeout(5000)
            page.set_content(html, wait_until='load')
            error_summaries = page.locator('[data-admin-error-summary]')
            assert error_summaries.count() == 2
            assert error_summaries.first.evaluate('(node)=>node===document.activeElement')
            scoped_inputs = page.locator('input[name="software_name"]')
            assert scoped_inputs.count() == 2
            scoped_ids = scoped_inputs.evaluate_all('(nodes)=>nodes.map(node=>node.id)')
            assert len(set(scoped_ids)) == 2 and all(scoped_ids)
            passed('Stable form scopes keep repeated ordinary field names and error targets unique')

            summary = page.locator('.admin-context-help > summary').first
            popover = page.locator('.admin-context-help__popover').first
            summary.hover()
            page.evaluate('()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
            assert page.locator('.admin-context-help').first.get_attribute('open') is not None
            assert popover.evaluate('(node)=>node.getBoundingClientRect().width') > 0
            assert popover.is_visible()
            passed('Pointer hover reveals contextual help without changing private state')

            summary.click()
            assert summary.get_attribute('aria-expanded') == 'true'
            page.keyboard.press('Escape')
            page.wait_for_function('(node)=>node.getAttribute("aria-expanded")==="false"', arg=summary.element_handle())
            assert summary.get_attribute('aria-expanded') == 'false'
            assert summary.evaluate('(node)=>node===document.activeElement')
            passed('Keyboard Escape closes help and restores focus')

            error_summaries.nth(0).locator('a').first.click()
            assert page.locator('form[data-fixture-form="product"] input[name="software_name"]').evaluate('(node)=>node===document.activeElement')
            error_summaries.nth(1).locator('a').first.click()
            assert page.locator('form[data-fixture-form="release"] input[name="software_name"]').evaluate('(node)=>node===document.activeElement')
            passed('Every error summary moves focus to its scoped invalid field while initial focus remains first')

            product_form = page.locator('form[data-fixture-form="product"]')
            product_name = product_form.locator('input[name="software_name"]')
            product_name.fill('Changed product')
            assert product_form.get_attribute('data-unsaved') == 'true'
            product_form.evaluate("node=>node.addEventListener('submit',event=>{new FormData(node);event.preventDefault();},{once:true})")
            product_form.locator('button[type="submit"]').click()
            page.wait_for_timeout(20)
            assert product_form.get_attribute('data-unsaved') == 'true'
            product_form.evaluate("node=>node.addEventListener('reset',event=>event.preventDefault(),{once:true})")
            product_form.locator('button[type="reset"]').click()
            page.wait_for_timeout(20)
            assert product_form.get_attribute('data-unsaved') == 'true'
            product_form.evaluate("node=>node.dispatchEvent(new CustomEvent('admin:form-committed'))")
            assert product_form.get_attribute('data-unsaved') is None
            passed('Canceled FormData submit and reset retain dirty state until an explicit committed hook')

            product_name.fill('Reset through the native form')
            assert product_form.get_attribute('data-unsaved') == 'true'
            product_form.locator('button[type="reset"]').click()
            page.wait_for_timeout(20)
            assert product_form.get_attribute('data-unsaved') is None
            product_name.fill('Ready for an uncanceled submit')
            assert product_form.get_attribute('data-unsaved') == 'true'
            product_form.evaluate("node=>node.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))")
            page.wait_for_timeout(20)
            assert product_form.get_attribute('data-unsaved') is None
            passed('Uncanceled reset and submit clear dirty state after event cancellation is settled')

            for width, height in VIEWPORTS:
                page.set_viewport_size({'width': width, 'height': height})
                page.evaluate('window.scrollTo(0,0)')
                overflow = page.evaluate('document.documentElement.scrollWidth-document.documentElement.clientWidth')
                assert overflow <= 1, f'{width}px fixture overflows by {overflow}px'
                if width <= 390:
                    box = summary.bounding_box()
                    assert box and box['width'] >= 44 and box['height'] >= 44
                page.screenshot(path=output_dir / f'admin-components-{width}.png', full_page=True)
                passed(f'Component fixture fits {width}px viewport')

            lifecycle_context = browser.new_context(viewport={'width': 1024, 'height': 768})
            try:
                lifecycle = lifecycle_context.new_page()
                lifecycle_errors = []
                lifecycle.on('pageerror', lambda error: lifecycle_errors.append(str(error)))
                lifecycle_html = deep_link_lifecycle_page()
                lifecycle.route('http://admin-focus.test/**', lambda route: route.fulfill(
                    status=200,
                    content_type='text/html',
                    body=lifecycle_html,
                ))
                lifecycle.goto(
                    'http://admin-focus.test/review#software-existing-package-tools',
                    wait_until='load',
                )
                lifecycle.add_script_tag(content=admin_js)
                lifecycle.evaluate('()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
                lifecycle.evaluate('''async()=>{
                    window.dispatchEvent(new PageTransitionEvent('pageshow'));
                    document.body.focus();
                    await new Promise(resolve=>requestAnimationFrame(resolve));
                }''')
                assert lifecycle.locator('#software-existing-package-tools').evaluate(
                    '(node)=>node===document.activeElement'
                )
                assert not lifecycle_errors
                lifecycle_active = lifecycle.evaluate('''()=>{
                    const node=document.activeElement;
                    return {tag:node?.tagName||'',id:node?.id||'',name:node?.getAttribute?.('name')||'',type:node?.getAttribute?.('type')||''};
                }''')
                passed('Post-pageshow frame restores the exact administration deep-link focus', lifecycle_active)

                corrective = lifecycle_context.new_page()
                corrective_errors = []
                corrective.on('pageerror', lambda error: corrective_errors.append(str(error)))
                corrective_html = deep_link_lifecycle_page(corrective=True)
                corrective.route('http://admin-corrective.test/**', lambda route: route.fulfill(
                    status=200,
                    content_type='text/html',
                    body=corrective_html,
                ))
                corrective.goto(
                    'http://admin-corrective.test/review#software-existing-package-tools',
                    wait_until='load',
                )
                corrective.add_script_tag(content=admin_js)
                corrective.evaluate('()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
                corrective.evaluate('''async()=>{
                    window.dispatchEvent(new PageTransitionEvent('pageshow'));
                    document.getElementById('corrective-focus').focus();
                    await new Promise(resolve=>requestAnimationFrame(resolve));
                }''')
                assert corrective.locator('#corrective-focus').evaluate(
                    '(node)=>node===document.activeElement'
                )
                assert not corrective_errors
                corrective_active = corrective.evaluate('''()=>{
                    const node=document.activeElement;
                    return {tag:node?.tagName||'',id:node?.id||'',name:node?.getAttribute?.('name')||'',type:node?.getAttribute?.('type')||''};
                }''')
                passed('Post-pageshow frame preserves meaningful corrective focus', corrective_active)

                xhr = lifecycle_context.new_page()
                xhr_errors = []
                xhr.on('pageerror', lambda error: xhr_errors.append(str(error)))
                with upload_redirect_server(admin_js) as origin:
                    xhr.goto(origin + '/start', wait_until='load')
                    xhr.get_by_role('button', name='Upload and review').click()
                    xhr.wait_for_url(origin + '/review?software_upload=accepted#software-existing-package-tools')
                    xhr.evaluate('()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
                assert xhr.locator('#software-existing-package-tools').evaluate(
                    '(node)=>node===document.activeElement'
                )
                assert not xhr_errors
                xhr_active = xhr.evaluate('''()=>{
                    const node=document.activeElement;
                    return {tag:node?.tagName||'',id:node?.id||'',url:location.href};
                }''')
                passed('Fragmentless XHR response restores its fixed review hash and focus', xhr_active)
            finally:
                lifecycle_context.close()

            no_script_context = browser.new_context(java_script_enabled=False, viewport={'width': 320, 'height': 720})
            no_script = no_script_context.new_page()
            try:
                no_script.set_default_timeout(5000)
                no_script.set_content(html, wait_until='load')
                disclosure = no_script.locator('.admin-context-help').first
                assert not disclosure.get_attribute('open')
                no_script.locator('.admin-context-help > summary').first.click()
                assert disclosure.get_attribute('open') is not None
                no_script_popover = no_script.locator('.admin-context-help__popover').first
                assert no_script_popover.evaluate('(node)=>node.getBoundingClientRect().width') > 0
                assert no_script_popover.is_visible()
                overflow = no_script.evaluate('document.documentElement.scrollWidth-document.documentElement.clientWidth')
                assert overflow <= 1, f'320px no-JavaScript fixture overflows by {overflow}px'
                passed('Native contextual-help disclosure remains usable without JavaScript at 320px')
            finally:
                no_script_context.close()

            touch_context = browser.new_context(
                has_touch=True,
                is_mobile=True,
                viewport={'width': 320, 'height': 720},
            )
            touch = touch_context.new_page()
            try:
                touch.set_default_timeout(5000)
                touch.set_content(html, wait_until='load')
                touch_help = touch.locator('.admin-context-help').first
                touch_summary = touch.locator('.admin-context-help > summary').first
                assert touch_help.get_attribute('open') is None
                assert touch_summary.get_attribute('aria-expanded') == 'false'
                box = touch_summary.bounding_box()
                assert box and box['width'] >= 44 and box['height'] >= 44
                touch_summary.tap()
                assert touch_help.get_attribute('open') is not None
                touch.wait_for_function(
                    '(node)=>node.getAttribute("aria-expanded")==="true"',
                    arg=touch_summary.element_handle(),
                )
                touch.locator('h1').tap()
                assert touch_help.get_attribute('open') is None
                touch.wait_for_function(
                    '(node)=>node.getAttribute("aria-expanded")==="false"',
                    arg=touch_summary.element_handle(),
                )
                overflow = touch.evaluate('document.documentElement.scrollWidth-document.documentElement.clientWidth')
                assert overflow <= 1, f'320px touch fixture overflows by {overflow}px'
                passed('Touch-enabled mobile tap opens and dismisses contextual help at 320px')
            finally:
                touch_context.close()
        finally:
            browser.close()
    return {'passed': True, 'checks': checks, 'screenshots': [str(output_dir / f'admin-components-{width}.png') for width, _ in VIEWPORTS]}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--output-dir', type=Path)
    args = parser.parse_args()
    if args.output_dir:
        report = run(args.output_dir.resolve())
    else:
        with tempfile.TemporaryDirectory(prefix='cwp-admin-components-') as temporary:
            report = run(Path(temporary))
            report['screenshots'] = ['generated in temporary test directory']
    print(json.dumps(report, indent=2))
