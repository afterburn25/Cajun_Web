# Customer checkout visibility | #399

Held work following 5c40792a. Keep separate from the running Application candidate and #467. The portal joins each invoice to the current customer's project before displaying order or renewal details. The server repeats the same payment checks with locks on POST. The portal suppresses payment forms when stored details no longer match. Gateway response handling, cancellation and existing entitlements are unchanged.

Run the packaged tests/software_obligation_browser.py in an isolated Linux workspace with the disposable cwp_test configuration, private storage, PHP, Chromium and Playwright. The fixture uses an empty obligationci_ namespace and synthetic settings. Never substitute live credentials. The browser blocks external requests and enters no card data. Native tests separately check database preservation and payment attempts with synthetic transport.

Real merchant, staging and integrated acceptance remain open.
