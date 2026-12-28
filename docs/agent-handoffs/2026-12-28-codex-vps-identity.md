# 20i VPS inventory for issue #2

Held work after bec6307f for HC-10. Keep out of #467. The local owner reference at docs/reference/20i-owner-api-34e713-redacted.txt documents GET /vps and GET /managed_vps. It gives no complete response schema or coverage guarantee.

## Operator steps

Back up the database and private storage together. Sign in as the current owner. Prepare hosting inventory in 20i settings. Open Cloud, then VPS inventory and choose Prepare VPS inventory. This adds provider_observation_vps and an independent version marker. Never reset an existing marker or discard history to bypass recovery. Upgrades preserve prior cloud and hosting observations. Restore matching database and vault backups together if validation fails.

For an authorized staging check only, save and enable a dedicated 20i General API key for the intended profile using private storage outside the web root. Refresh VPS and Managed VPS separately at least 30 seconds apart. Each requests one account list. Compare returned positive numeric IDs with the reseller UI. Only validated IDs and bounded refresh metadata are retained. Partial results and unknown coverage never establish deletion. A changed account revision, failed later request or observation older than 15 minutes makes a list historical. Neither operation can order a server, change power state, open a console or assign a customer.

## Evidence and next steps

Run tests/provider_vps_native.php on fresh disposable Linux SQL and then tests/provider_vps_browser.py against the matching complete upload ZIP. These use synthetic transport and loopback HTTP. Local Windows preparation and fixed URL refusals ran independently. PHP on this workstation cannot attest POSIX 0600 vault permissions. Do not relax the guard. Require both SQL engines, integration review, package acceptance and explicit permission for external reads. Live product, quota, lifecycle, customer ownership and SSH verification remain open.
