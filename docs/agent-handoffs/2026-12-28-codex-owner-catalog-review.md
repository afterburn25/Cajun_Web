# Issue 399 | Owner software overview

Owners can search for a literal product or edition name in the licensing workspace,
page beyond 100 organized groups and compare enabled offers. Each one-license
total includes a saved one-time setup fee. A recurring setup fee is flagged
for correction. Missing prices stay unknown. Only saved data is displayed.

Keep this projection owner-only. Each populated page uses three bounded reads.
Do not expose SKUs or internal identifiers in this summary or treat it as a
publication decision. Pricing, policies, package links and merchant verification
remain independent prerequisites.

Use tests/license_overview_catalog_contract.php and the isolated installed
tests/subscription_review_browser.py suite. Test amounts and names are synthetic.
The suite checks 101 groups, two editions, all six billing options, literal
search, limited access, mobile and desktop layouts, and unchanged SQL records.
No commercial price, provisioning or checkout decision is made here.
