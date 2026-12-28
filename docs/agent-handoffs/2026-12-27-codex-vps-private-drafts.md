# HC-10 | Private VPS planning | #2 and #340

Hold separately from #467, beta.2 release work and the active Application validation. Parent 1457a219 is a combined validation branch. Reconcile the five shipping files and tests under the integration coordinator. Never merge validation branches into main.

In Catalog & licensing, choose Compare VPS drafts, then New VPS draft. Enter an internal SKU and plan name, select the service period and enter only known resource figures. Choose a region and OS image based on the intended plan. The price is the unit amount for that period. Enter estimated cost in Internal product information. Leave unknown amounts empty. Save the draft, then choose its name to revise it. Filter by SKU or title to narrow the comparison. Retire an obsolete plan from its editor.

Resource data lives in the private catalog revision snapshot. Existing rows without this data show unknown values. No schema migration or public product fields are needed. A revision mismatch prevents mixing an old estimate with newer resources. Use a separate product for another family. Neither these estimates nor existing cloud inventory establish provider availability. No VPS publication, quoting, billing, provisioning or lifecycle mutation is enabled.

Run tests/catalog_native.php against isolated cwp_test, then tests/catalog_vps_browser.py with the disposable test config and the built COMPLETE-UPLOAD ZIP. The browser fixture uses a fresh vpsdraftci_ namespace and a temporary site. Synthetic data only. Keep real API verification, approved pricing, provider operations, fulfillment authorization and checkout acceptance open.
