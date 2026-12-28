"""Loopback Chromium follow-up for the retained hosting_payment_native.php partial receipt."""
import hashlib
import json
import os
from pathlib import Path
from urllib.parse import urlsplit

from playwright.sync_api import sync_playwright

BASE = "http://127.0.0.1:8092/hosting-payment/"
PORTAL = BASE + "portal/index.php"
RESULT = PORTAL + "?hosting=checkout&checkout_result=" + format(36, "032x")
CARD = "[data-authorize-net], input[name=payment_token], script[src*='authorize.net']"


def require(condition, reason):
    if not condition:
        raise AssertionError(reason)


def main():
    require(os.getenv("CWP_TEST_HOSTING_PAYMENT") == "1" and os.getenv("CWP_TEST_DATABASE") == "cwp_test",
            "Use the disposable hosting payment fixture only")
    out = Path("qa/partial-receipt")
    out.mkdir(parents=True, exist_ok=False)
    blocked, errors, captures = [], [], {}

    def restrict(route):
        target = urlsplit(route.request.url)
        if target.scheme == "http" and target.netloc == "127.0.0.1:8092" and target.path.startswith("/hosting-payment/"):
            return route.continue_()
        blocked.append(target.scheme)
        route.abort()

    def login(number):
        ctx = browser.new_context(viewport={"width": 1440, "height": 960}, service_workers="block")
        ctx.route("**/*", restrict)
        page = ctx.new_page()
        page.set_default_timeout(120000)
        page.on("pageerror", lambda exc: errors.append(type(exc).__name__))
        require(page.goto(PORTAL).status == 200, "Login page")
        form = page.locator("form:has(input[name=action][value=login])")
        form.locator("[name=email]").fill(f"hosting-payment-client{number}@example.invalid")
        form.locator("[name=password]").fill("Synthetic hosting payment client")
        form.locator("button[type=submit], button:not([type])").click()
        page.wait_for_load_state()
        require("Welcome, " in page.locator("body").inner_text(), "Customer authentication")
        return page

    def capture(locator, name):
        data = locator.screenshot(path=out / (name + ".png"), animations="disabled")
        captures[name] = hashlib.sha256(data).hexdigest()

    with sync_playwright() as pw:
        browser = pw.chromium.launch(headless=True)
        primary = login(1)
        other = login(2)
        invoice = None
        for width in (1440, 390):
            primary.set_viewport_size({"width": width, "height": 920})
            require(primary.goto(RESULT).status == 200, "Checkout result")
            card = primary.locator("section.workspace-card:has([data-hosting-payment-stage])")
            require(card.locator("[data-hosting-payment-stage]").inner_text() == "Payment review required",
                    "Review status after partial receipt")
            require("Do not submit another charge" in card.inner_text() and "fresh token" not in card.inner_text()
                    and primary.locator(CARD).count() == 0, "No full-price retry after partial receipt")
            link = card.get_by_role("link", name="View invoice", exact=True)
            target = link.get_attribute("href")
            require(target.startswith(PORTAL + "?invoice=") and target.split("=")[-1].isdigit()
                    and invoice in (None, target), "One stable statement link")
            invoice = target
            capture(card, f"review-{width}")
            link.click()
            primary.wait_for_url(invoice)
            totals = primary.locator(".ledger-totals strong").all_inner_texts()
            require(totals == ["$25.00 USD", "$5.00 USD", "$20.00 USD"], "Invoice, receipt and balance")
            require(primary.locator(CARD).count() == 0, "No card retry on statement")
            capture(primary.locator(".ledger-document article"), f"statement-{width}")
        require(other.goto(RESULT).status in (200, 403, 404) and invoice not in other.content()
                and other.locator("[data-hosting-payment-stage]").count() == 0, "Cross-account result isolation")
        require(other.goto(invoice).status == 404 and other.locator(".ledger-totals").count() == 0,
                "Direct statement isolation")
        browser.close()
    require(not errors and not blocked, "Browser errors or unexpected network requests")
    report = {"passed": True, "captures": captures, "scope": "Synthetic partial bank receipt on loopback only"}
    (out / "result.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(report))


if __name__ == "__main__":
    main()
