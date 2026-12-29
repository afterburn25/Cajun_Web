# Commercial validation on December 29, 2026

Codex is coordinating [#157](https://github.com/afterburn25/Cajun_Web/issues/157). The held work on recovery/20261229/explicit-20i-client-selection starts from [b4b8218c](https://github.com/afterburn25/Cajun_Web/commit/b4b8218c9bc39271b9d2da2c6edafa289ccd32b1). All results below refer to the named commits. No validation branch should be merged into main.

## Private beta.2

[PR #467](https://github.com/afterburn25/Cajun_Web/pull/467) remains separate. On December 29 at 06:39 UTC the base was f0aadc482bb6eae8480db5075df9822977491962 and head was 6c38ba5b9cac7f4ace9bf23374cf3d6301743d2d. GitHub still reported the same ordered parents on test merge 9a9a34c9195bfa323b7dbb7d3d8fbccad790b025 and tree a54805ec2ccc404f3e3f2534422804f0a56253ed. All 38 PR runs and the diagnostic push passed on attempt 1. No submitted PR review was recorded. The [Application artifact](https://github.com/afterburn25/Cajun_Web/actions/runs/52169035491/artifacts/18011508663) matched SHA-256 9e5ead079d5879b62f1b97aafed1b821e42a49381e792d05066f5228930a95ef.

Keep the merge hold. After authorization, the coordinator must refresh the reviews, merge parents and checks, verify resulting main independently and preserve beta.1. Private staging requires the repository owner's authorized exact-main workflow, draft download verification and encrypted artifact round trip. Nothing here qualifies a beta.3 release.

## [20i inventory and client assignment](https://github.com/afterburn25/Cajun_Web/issues/2)

[Source 9cb6e195](https://github.com/afterburn25/Cajun_Web/commit/9cb6e1950ade0b84b54ec5258f8fc31d26de6bfe) updates site/admin/views/provider_workspace/services.php and site/install/inventory.generated.php. Tests are in tests/provider_assignment_render.php and tests/hosting_purchase_handoff_cases.py. No customer is selected by default. The owner can still see inventory and unlink mappings while the connection is paused.

[Installed run 52464488502](https://github.com/afterburn25/Cajun_Web/actions/runs/52464488502) used a workflow-only child f24aae69. Artifact 18121866340 retained all 97 prior purchase checks and six additional checks. Both forms blocked blank submissions without a POST or state change. Selecting a package customer left the domain selection empty. The install ZIP matched the source build exactly. Only source_commit differed inside the UPDATE manifest. Actual provider provisioning and StackCP acceptance require an approved reseller environment and authorized test resources.

## [Commercial licensing](https://github.com/afterburn25/Cajun_Web/issues/399)

The client and owner plan-switch flows are held after [a1f57bf1](https://github.com/afterburn25/Cajun_Web/commit/a1f57bf16cc7c452173b6974f8f714f970f6c31c). The 19 open PRs numbered #433, #444–460 and #462 form a stack ending at d9cc22e95. Their heads are outside the ancestry of 9cb6e195 and only five of the 29 changed files match the stack tip byte for byte. Review the reconciled files and evidence before retiring any branch.

On 9cb6e195 the PHP contract, replay and transition suites passed 45, 30 and 17 checks respectively. Windows passed the 52 storage checks. The setup suite stopped at the 0600 private-file permissions requirement on Windows. Preserve this guard.

The Windows loopback check used PHP 8.3, disposable MariaDB 11.4 and the installed COMPLETE-UPLOAD ZIP with SHA-256 f7006858de4c50126376fd52737e6d2604446b60bbc31689f266df7fce3a11ff. The CWP issuer fixture from [bcfc000a](https://github.com/afterburn25/Cajun_Web/commit/bcfc000ab1c9739ce1b4b0cc753243fcd6af9d9f) seeded private package relationships to an inert ZIP. For each of six manual grants, the validation endpoint accepted the exact SKU with the registered name and its www variant. It refused all five other SKUs, the legacy identifier, an omitted product and an unregistered domain. After actual UTC expiry four finite grants were denied and both perpetual grants remained authorized. The database retained the expected grant types and deadlines with no orders, charge attempts, charges, subscriptions or receipts.

Local Chromium identified all 24 pricing controls at 320, 390, 768 and 1440 pixels. The six synthetic offers survived a wizard reload and step change at 320 and 1440 pixels. These tests used no owner prices, real installer, payment gateway or customer data.

[Linux commerce run 52466772294](https://github.com/afterburn25/Cajun_Web/actions/runs/52466772294) used the workflow-only child ff75f071d9b6c70068cb3e185ee0e7ead7f19f2e to check out 9cb6e195 directly. Verified [MySQL 8.4.13](https://github.com/afterburn25/Cajun_Web/actions/runs/52466772294/artifacts/18121413651) and [MariaDB 10.11.19](https://github.com/afterburn25/Cajun_Web/actions/runs/52466772294/artifacts/18122112804) digests, tree, 36 source hashes and both local ZIPs. Each passed 473 installed setup, 52 storage, 660 software commerce and 158 product-model checks, including the setup that Windows could not finish. The installed browser exercised tests/subscription_review_browser.py. Neither hosted job made a live charge.

## Next actions

- The coordinator should finish verifying [Application 52462648218](https://github.com/afterburn25/Cajun_Web/actions/runs/52462648218), which covers first-payment guidance on b4b8218c and predates the inventory changes. Keep validation-only workflow commits separate. Requalify the eventual integrated source, including the generated installer inventory and source proof.
- The owner must approve the six private draft prices, terms, edition policies, effective date, proration, overlap, credit and perpetual rights. Supply authorized merchant sandbox and HTTPS issuer access through the private staging environment. Do not put credentials in Git.
- The integration lead must verify the single signed installer on approved Lite and Pro hosts, renewals, cancellation and recovery. Plan-switch sandbox matches remain observations. The payment boundary still requires independently confirmed outcomes, prevention of parallel billing, atomic entitlement changes, retained predecessor rights and verified rollback. Keep #399 and #2 open.
- No merge, customer communication, provider provisioning, publication, deployment or commercial gate closure occurred.
