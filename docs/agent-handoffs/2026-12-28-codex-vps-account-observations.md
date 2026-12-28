# HC-10 | Dated VPS reseller account observations

Held successor to db0cdfcc39511e54808cf609308778b03d6b68c6 for issue #2. In Catalog & licensing, open Compare VPS drafts and select a plan. Under Provider account review choose Record a new observation and enter the UTC date of the account check. Record only observed product access, remaining server count and funding method. Blank means unknown. Zero means no remaining servers. A new observation replaces the complete previous observation for this revision, so unknown values stay unknown.

Keep retains the original date. Change SKU, provider reference, billing term or resource configuration only after selecting Clear or entering a fresh observation. Clear removes the note from the current draft and retains earlier history. Staff observations expire as evidence of availability immediately after the check. Verify current account, pricing, capacity and contractual terms before any actual operation.

Two PHP files implement private catalog revision handling and editing. Reuse existing staff authority, optimistic revision checks, transaction, snapshot and audit storage. No new SQL columns or public fields. The legacy snapshot is readable with no recorded review. Installer inventory refreshed. No provider call, checkout, live provisioning, publication or billing change.

The local disposable MariaDB catalog fixture passed 116 checks. Chromium exercised draft creation, recorded zero, refused reusing the observation after changing memory, and verified removal without invoicing. Run the final packaged tests/catalog_vps_browser.py including phone hit testing and tests/catalog_native.php on hosted Linux. Require independent review and integration before release. Actual 20i account and lifecycle verification remain open.
