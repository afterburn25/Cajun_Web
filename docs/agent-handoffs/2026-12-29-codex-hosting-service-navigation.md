# Confirmed hosting service navigation on December 29, 2026

Codex prepared this [20i issue #2](https://github.com/afterburn25/Cajun_Web/issues/2) follow-up in afterburn25/Cajun_Web on recovery/20261229/hosting-agreement-service. It starts from 6e79384853039e42259533a5dcc991291ae631b8. [Implementation](https://github.com/afterburn25/Cajun_Web/commit/00a63099a04cc4353b0ab4ddd4101e939dea8ba9) and [tested source](https://github.com/afterburn25/Cajun_Web/commit/95c0574e44e9cf088dfb3cb142a827fae3e8bc58) are held for integration review separately from PR #467.

## Installed behavior

Open the original service agreement as the primary client. The hosting progress panel links to the service card when the original active hosting account, accepted order, client assignment, current connection and latest usable inventory match. Without a confirmed assignment the panel preserves the original setup history and directs the client to the studio. A bookmark contains a page fragment derived from the assignment. The Hosting services route independently loads the signed-in client's services. It never grants access from the fragment.

The reader in site/app/hosting/order_link_views.php and helper in site/app/providers/inventory.php serve site/includes/layout/hosting_order_links.php and site/includes/layout/provider_services.php. Refreshed all four hashes in site/install/inventory.generated.php. The change has no provider writes, credentials input, schema changes or automatic account assignment.

## Evidence

[First run](https://github.com/afterburn25/Cajun_Web/actions/runs/52471542045) failed on the active label. Reproduced the CSS uppercase transformation locally in Chromium with the packaged growth.css. The amended test checks both exact DOM text and exact visible uppercase text. The application ZIP stayed identical.

[Run 52472673129](https://github.com/afterburn25/Cajun_Web/actions/runs/52472673129) passed on PHP 8.3 and MariaDB 10.11. The only change from 95c0574e to 953682d4 was the validation workflow. Verified [artifact 18125090782](https://github.com/afterburn25/Cajun_Web/actions/runs/52472673129/artifacts/18125090782), 28 source hashes, both package ZIPs and manifests. The source and validation install ZIPs were identical. Only source_commit differed inside the UPDATE manifest.

- COMPLETE-UPLOAD SHA-256 a36f08524fbea8ea77cb45d226b3e65687d1e0af6be70f97fbce7223b6385edb
- UPDATE SHA-256 98e0fed5520ef9530ab4e176db5686d8400df45f656dc394b4fde32ee4e2c420

The hosting_purchase_handoff_browser.py and hosting_purchase_handoff_cases.py suites under tests/ retained all 103 earlier checks and passed 20 additions. The browser followed both the original and replacement links, verified the removed assignment, checked the previous bookmark and confirmed another client could not see the package. Also passed 115 PHP purchase-view checks, 89 handoff guards, 120 catalog HTTP checks and 108 ledger checks. A separate local disposable MariaDB installation passed 19 checks including disabled, superseded, reassigned and missing packages.

## Outstanding work

The coordinator must reconcile this source with the accepted integration base and verify the resulting installer, upgrade and full Application run. Exclude the validation-only workflow. The browser used an isolated provider history. The reseller administrator must supply an authorized test environment for real provisioning, domain, VPS and StackCP fulfillment. No provider provisioning, commercial gate closure, merge, publication or deployment occurred.
