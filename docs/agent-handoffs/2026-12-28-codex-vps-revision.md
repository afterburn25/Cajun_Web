# HC-10 | VPS offer and revision consistency

Held change based on 13dea549. An unchanged revision number allowed the comparison
and editor to pair saved resources and an account observation with a different
price or provider reference after partial restoration. The disposable test reproduced
this when a null price became zero.

Require the saved snapshot, current product and displayed row to agree before
loading resources or carrying account observations into another revision. Distinguish
missing values, null estimates and zero. If the warning persists after a reload,
compare the product and revision against a consistent backup before editing.
Do not change the revision counter or remove historical records to dismiss the warning.

Run tests/catalog_native.php and tests/catalog_vps_browser.py only in their disposable
fixtures. Verify a changed reference blocks a stale submission and hides observations,
and restoring the reference recovers the comparison without rewriting history.
No schema, provider requests, pricing choices, provisioning, publication or billing changes.
