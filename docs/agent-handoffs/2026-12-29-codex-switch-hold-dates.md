# Held plan change dates on December 29, 2026

Codex prepared this isolated [#399](https://github.com/afterburn25/Cajun_Web/issues/399) follow-up in afterburn25/Cajun_Web on recovery/20261229/plan-switch-held-dates. Starting commit 10ce96ba979aa1783c2745d913a72c2fa2a7ce22. [Tested source e4cc46ce](https://github.com/afterburn25/Cajun_Web/commit/e4cc46ce3efb82a618f508ad88cbd22e5c5280e8) awaits integration review. Keep it separate from [#467](https://github.com/afterburn25/Cajun_Web/pull/467).

## Behavior and limits

The owner and primary customer can see the billing interval, recorded hold time and proposed start in UTC. At the proposed start the unresolved owner record opens for reconciliation and the customer receives a billing warning. The screen reads the invoice verified by the journal and persisted record. It leaves the quote, payment, renewal schedule and license untouched. A proposed start does not authorize cutover.

The projection in site/app/licenses/software_plan_switch_client.php supplies site/admin/views/studio/software_switch.php and site/portal/views/software.php. The build refreshed their three hashes in site/install/inventory.generated.php. The disposable subscription_review_fixture.php and subscription_review_browser.py tests under tests/ exercise all three intervals, a past and future start, restricted accounts, mobile layout and unchanged records across 11 tables.

## Evidence

PHP lint, inventory regeneration and verification, and the beta.2 build passed. A first local run lacked the Chromium path in the child environment. Repeating with PLAYWRIGHT_BROWSERS_PATH passed on Windows, PHP 8.3 and disposable MariaDB 11.4. The mobile test checked 34 entries in each of three billing queues.

[Linux run 52469119147](https://github.com/afterburn25/Cajun_Web/actions/runs/52469119147) used a workflow-only child 5e7ba2b63c4742f044e217256b853ca108266cf4 to check out e4cc46ce. Verified [MySQL 8.4.13](https://github.com/afterburn25/Cajun_Web/actions/runs/52469119147/artifacts/18121729750) and [MariaDB 10.11.19](https://github.com/afterburn25/Cajun_Web/actions/runs/52469119147/artifacts/18123766648) archive digests, source tree, 36 source hashes and both ZIPs. Each passed 158 product-model, 660 commerce, 473 setup and 52 storage checks. The two hosted captures for each role are identical across engines. Windows used different text wrapping.

- COMPLETE-UPLOAD SHA-256 47855e2909805ecd40931f4dd429060c8c8f5dcfb04148f4f3a94e03b8809d84
- UPDATE SHA-256 30effdcd3669689344dfeb78a1580358d61f9714e3b1104f4d9bc39993ed4556

The coordinator must verify the integrated source against full Application and upgrade acceptance. Do not merge the validation workflow. The owner still needs to approve commercial terms and authorize merchant sandbox access. The integration lead must verify payment outcomes, renewal transitions, predecessor retention and rollback with those approved inputs. No live transaction, release, merge, deployment or commercial gate closure occurred.
