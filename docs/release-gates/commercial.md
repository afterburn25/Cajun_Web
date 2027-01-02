# Cajun Web Pro commercial release gates

Evidence checked 2027-01-02T16:34:23 UTC. [Main 7e4bfb64](https://github.com/afterburn25/Cajun_Web/commit/7e4bfb64591f9ca9fde780e26a855b93c306eee3) is the signed private 1.28.0-beta.2 source. Preserve the existing private beta.1 draft. No publication or deployment is authorized by this record.

## Current verified main

[PR #475](https://github.com/afterburn25/Cajun_Web/pull/475) merged normally into [6bb11177](https://github.com/afterburn25/Cajun_Web/commit/6bb1117775a0648d709de03ae42cdaef813d7cc1) from 9be5ebce on 2224a2be. The tested merge f79bd24e and main share the same tree. Both independent reviewers and Devin Review cleared the final source with no unresolved threads. [46 PR workflows](pr-475-runs.json) passed, with 184 successful checks and four conditional skips. [54 main workflows](main-6bb11177-runs.json) passed.

**Closed implementation checkpoint** — Studio requires one matching portal acceptance before preparing an invoice hold or binding a new sandbox account. A changed receipt removes stale confirmation and preserves existing invoices, reconciliation and customer rights. No automatic collection or entitlement change is authorized by the receipt.

| Scope | Implemented | Tested | Integrated | Verified on main | Released | Externally accepted |
|---|---|---|---|---|---|---|
| #475 Portal acceptance before billing holds | Yes | [PR commerce](verified-commerce-9be5ebce.json) and [installed matrix](verified-matrix-9be5ebce.json) | 6bb11177 | [Commerce](verified-commerce-6bb11177.json), [installed matrix](verified-matrix-6bb11177.json) and [accounts](verified-account-6bb11177.json) | No | Synthetic only |

[PR Application](verified-application-f79bd24e.json) and [main Application](verified-application-6bb11177.json) each verified 885 partition entries, 236 reports, 4,715 HTTP checks and 11 browser diagnostics. Each 716-file browser checkpoint matched its final archive. Windows refused the disposable merchant fixture because it could not enforce Unix mode 0600. Linux executed all 514 installed switch checks without relaxing private file requirements. [First PHP version attempt](https://github.com/afterburn25/Cajun_Web/actions/runs/53283982345/job/165012930700) failed to bind port 33306 before setup. [Only the failed job was retried](https://github.com/afterburn25/Cajun_Web/actions/runs/53283982345/job/165020662225) and passed. Give the PHP version workflow a runner-assigned database port.

[Unsigned verification ZIPs](6bb11177-local.json) match the PR build except for the update manifest source commit. The private beta.2 draft remains at 7e4bfb64. Neither #475 nor the other later merges are in that draft.

**Gate 1 remains open.** Engineering must bind verified payment evidence to the exact consented attempt and apply the target grant and renewal changes together with rollback and duplicate protection. Preserve perpetual ownership and paid-through access. The owner must approve prices, proration, credits and overlap rules, and authorize merchant staging before external acceptance. Hosting still requires authorized provider and installer environments.

## Previous verified main 2224a2be

[#474](https://github.com/afterburn25/Cajun_Web/pull/474) merged normally to [2224a2be](https://github.com/afterburn25/Cajun_Web/commit/2224a2be33a2f147853ceafb4846dff1c9accfd6). Two independent reviewers and Devin Review cleared the source. The [tested merge](verified-application-c1db601f.json) and resulting main share a tree. All [48 PR workflows](pr-474-runs.json) and [58 main workflows](main-2224a2be-runs.json) passed. [Application](verified-application-2224a2be.json) includes 4,715 HTTP checks and 11 browser diagnostics. [Account evidence](verified-account-2224a2be.json) and [ZIP comparison](2224a2be-local.json) verified.

| Scope | Implemented | Tested | Integrated | Main verified | Released | External acceptance |
|---|---|---|---|---|---|---|
| Owner assignment history and current client context | Yes | [Synthetic](verified-provider-e5e7b853.json) | #474 | [Four PHP and SQL combinations](verified-provider-2224a2be.json) | No | Open |

The installed [desktop](474-assignments-1360.png) and [phone](474-assignments-390.png) views show keyboard navigation and separate history controls. Assigned database ports replace the fixed forwarding and inventory ports. The 20i gate remains open pending provider acceptance. The next licensing priority is payment reconciliation and atomic entitlement cutover.

## Earlier verified work

[#473](https://github.com/afterburn25/Cajun_Web/pull/473) merged normally to [7ea18abe](https://github.com/afterburn25/Cajun_Web/commit/7ea18abe1878bd9dda26b04300f8c937b08b7e44) with parents 9d575222 and 44943d9b. Its tree matches the [tested merge](verified-application-820042b3.json). Two independent reviews cleared the final source. Devin Review passed with no unresolved threads. [All 47 PR workflows](pr-473-runs.json) passed with 185 successful checks and four conditional skips. [Account](verified-account-44943d9b.json) and [installed browser](verified-matrix-53083914249.json) evidence verified.
Closed the owner retirement, private restoration and unused-draft deletion implementation and main verification checkpoint. [All 54 workflows](main-7ea18abe-runs.json) passed. [Forwarding](https://github.com/afterburn25/Cajun_Web/actions/runs/53118502398) required a fresh runner after host port 33306 was occupied. [Application](https://github.com/afterburn25/Cajun_Web/actions/runs/53118502170) verified [885 partition entries, 236 reports, 4,715 HTTP checks and 11 clean browser diagnostics](verified-application-7ea18abe.json). Verified [Account](verified-account-7ea18abe.json), [15 upgrade jobs](https://github.com/afterburn25/Cajun_Web/actions/runs/53118502449), [718 commerce and 484 switch checks](https://github.com/afterburn25/Cajun_Web/actions/runs/53118502260), [four installed jobs with 210 checks each](verified-matrix-53118502472.json) and [mobile owner interface](473-lifecycle.png). [Local unsigned ZIP comparison](7ea18abe-local.json) found only the expected UPDATE source_commit difference. Unreleased. No provider or merchant acceptance claimed. [Handoff](../agent-handoffs/2027-01-01-codex-product-lifecycle.md).

## Previous verified main 9d575222

[#472](https://github.com/afterburn25/Cajun_Web/pull/472) merged normally to [9d575222](https://github.com/afterburn25/Cajun_Web/commit/9d57522211fd258655dd160a750c539626b9ef5e) with ordered parents a395decd and a862bca1. Its tree matches the [tested merge](verified-application-5111d192.json). Both independent reviewers cleared the final head. Devin Review passed. [All 25 PR workflows](pr-472-runs.json) passed with 97 successful checks and four conditional skips. [PR Account](verified-account-a862bca1.json) and [installed matrix](verified-matrix-52995029344.json) verified.
Closed the standalone subscription overlap implementation and main verification checkpoint. [All 35 resulting-main workflows](main-9d575222-runs.json) passed. [Application](https://github.com/afterburn25/Cajun_Web/actions/runs/53040566029) verified [885 partition entries, 236 reports, 4,715 HTTP checks and 11 clean browser diagnostics](verified-application-9d575222.json). [Account](verified-account-9d575222.json), [15 upgrades](https://github.com/afterburn25/Cajun_Web/actions/runs/53040565827), [718 commerce and 484 plan switch setup checks](https://github.com/afterburn25/Cajun_Web/actions/runs/53040565825) and [all four installed jobs with 185 checks each](verified-matrix-53040565853.json) passed. [Local ZIPs](9d575222-local.json) match except for UPDATE source_commit. Unreleased, simulated payment settings only. No entitlement cutover or external acceptance claimed. [Handoff](../agent-handoffs/2027-01-01-codex-standalone-overlap.md).

## Reconciliation on a395decd

[GitHub heads and PRs](reconciliation-a395decd.csv) compared with main using ancestry and Git merge trees. Of 835 branches, 371 were ancestors, 366 conflicted and 98 combined cleanly, including 30 with no tree change. Of 142 open PRs, 26 were ancestors, 115 conflicted and [#400](https://github.com/afterburn25/Cajun_Web/pull/400) alone combined cleanly. Its historical upgrade input still requires independent qualification. A clean tree alone confers no approval. Only the overlap candidate and two unrelated pipeline and notification branches combined cleanly with site or foundation changes.

## Previous verified main a395decd

[#471](https://github.com/afterburn25/Cajun_Web/pull/471) merged normally into [a395decd](https://github.com/afterburn25/Cajun_Web/commit/a395decd59d38a84cc0ec4c2f7294a01eaef7304) with ordered parents aa946689 and c1bad06a. Its tree matches 27367d38. Both independent reviewers cleared the change. Devin Review passed and there were no unresolved threads. [All 48 PR workflows](pr-471-runs.json) passed with 189 successful checks and four conditional skips. [PR Application](verified-application-27367d38.json), [Account](verified-account-c1bad06a.json) and [installed matrix](verified-matrix-52880214761.json) verified. [Native commerce](https://github.com/afterburn25/Cajun_Web/actions/runs/52880214734) recorded 713 checks, 45 switch contracts and 30 history checks.
Closed the interrupted cancellation implementation and main verification checkpoint. [All 55 main workflows](main-a395decd-runs.json) passed. [Application](https://github.com/afterburn25/Cajun_Web/actions/runs/52921046177) passed all six jobs with [885 partition entries, 236 reports and 4,715 HTTP checks](verified-application-a395decd.json). [Account](verified-account-a395decd.json) had five verified archives. [Upgrade](https://github.com/afterburn25/Cajun_Web/actions/runs/52921045767) passed all 15 jobs. The [installed matrix](verified-matrix-52921046290.json) verified all four runs, including [mobile refusal](471-verify-cancellation.png). Successful readback used synthetic responses. [Diagnostics](https://github.com/afterburn25/Cajun_Web/actions/runs/52921045987) reported 90 passed units, 46 skipped units and zero failed assertions across 6,859 checks.
The [unsigned local main packages](a395decd-local.json) reproduced [the tested merge](471-local.json) for FULL-PROJECT and COMPLETE-UPLOAD. Only source_commit changed in the UPDATE manifest. The private signed draft remains on 7e4bfb64. [Handoff](../agent-handoffs/2026-12-30-codex-cancel-recovery.md).

## Previous verified main aa946689

[Validation #466](https://github.com/afterburn25/Cajun_Web/pull/466) on 243b37d9 passed [all 59 PR runs and one focused dispatch](validation-466.json), including [Application](https://github.com/afterburn25/Cajun_Web/actions/runs/51727552177) and [installed software](https://github.com/afterburn25/Cajun_Web/actions/runs/51727552500). The source is an ancestor of the [#442 integration](https://github.com/afterburn25/Cajun_Web/pull/442) head, its normal merge f0aadc482 and verified main aa946689.
[PR #470](https://github.com/afterburn25/Cajun_Web/pull/470) merged normally to [aa946689](https://github.com/afterburn25/Cajun_Web/commit/aa946689e6bc7091ae1237e2e073a95c2a4df612) with ordered parents e838a51e and c0b01b72. Tree 04871c6cd9444d805d10db2fc14b242077f83e73 matches the tested merge 27e6c48f. Nine PR workflows passed with 34 successful checks, five conditional skips and Devin Review success. Two independent reviewers cleared the final change. [PR Application](verified-application-27e6c48f.json) and [PR Account](verified-account-c0b01b72.json) verified.
[All 18 resulting-main workflows](main-aa946689-runs.json) passed. [Application](https://github.com/afterburn25/Cajun_Web/actions/runs/52822543111) passed [236 reports and 4,715 HTTP checks](verified-application-aa946689.json). [Account](verified-account-aa946689.json) and [upgrade](https://github.com/afterburn25/Cajun_Web/actions/runs/52822543236) passed. [Diagnostic collection](https://github.com/afterburn25/Cajun_Web/actions/runs/52822543161) passed 90 units, skipped 46 and reported no failed assertions. The rebuilt COMPLETE-UPLOAD still matches the private staging ZIP. No staged assets were changed.
[Workflow isolation](https://github.com/afterburn25/Cajun_Web/actions/runs/52822543242) and 94 offline runtime checks cover distinct payment tokens, monthly and annual enrollment readback, exact cancellation, stopping on an unconfirmed void, and sanitized failure evidence. Diagnostic acceptance covers synthetic inputs only. No sandbox transactions ran. Approval must cover the USD 1.23 test capture, void, negative control and monthly and annual subscription creation and cancellation. The diagnostic does not prove actual first renewal, payment failure, webhook reconciliation or production suitability.

## Previous verified main

[Main e838a51e](https://github.com/afterburn25/Cajun_Web/commit/e838a51ed38b60d6bcbb608b5b82c7f2c78ed4c1) verified after #469 with [all 18 workflows passing](main-e838a51e-runs.json). Parent order 7e4bfb64 and b5b6726b, identical tree to b1e5f864. [PR Application](verified-application-b1e5f864.json) and [main Application](https://github.com/afterburn25/Cajun_Web/actions/runs/52704873251) each passed [236 reports, 4,715 HTTP checks and 885 partition entries](verified-application-e838a51e.json). [PR Account](verified-account-b5b6726b.json) and [main Account](verified-account-e838a51e.json) each had five verified archives. [Upgrades](https://github.com/afterburn25/Cajun_Web/actions/runs/52704873521) passed all 15 jobs. The [four installed reports](contact-52704873283.json) close the copied cancellation coverage gap on main. COMPLETE-UPLOAD matches the staged bytes. The full project and update digests differ. No new release or deployment.

[Pre-merge inventory](reconcile-aa946689.csv) on aa946689 covers 142 open PRs and 833 branch tips. Of the PRs, 26 are ancestors, 115 conflict and #400 adds a historical upgrade diagnostic. Of the branch tips, 370 are ancestors, 366 conflict, 30 produce the existing tree and 67 produce a distinct tree. These results measure integration topology only.
In a detached main worktree the annual sandbox readback from 0dad3a9a passed the offline isolation contract and 54 runtime checks. The issuer probes from bcfc000a passed Python compilation and PHP lint. The annual diagnostic was reconciled in #470. The issuer probe branch remains separate. Signed installer acceptance and merchant transactions remain open.

## Gate 1 follow-up

[#469](https://github.com/afterburn25/Cajun_Web/pull/469) at b5b6726b merged normally into e838a51e after seven successful workflows, independent reviews and Devin Review. The [installed product-model matrix](https://github.com/afterburn25/Cajun_Web/actions/runs/52660999297) passed [all four environments](contact-52660999297.json). Each had 158 checks and a real billing-contact session submitting a merchant-bound primary form with its own valid token. The exact refusal and unchanged histories were verified. Merchant settings are synthetic. [Upgrade checks](https://github.com/afterburn25/Cajun_Web/actions/runs/52660999405) passed. The prior opening event was rejected at b9257324. The successor binds the exact synchronization from that reviewed head. Both independent reviewers cleared the source. No beta.2 draft files changed.

## Integrated work

[#468](https://github.com/afterburn25/Cajun_Web/pull/468) merged normally into 7e4bfb64 after 61 successful workflows, 222 passing jobs, five conditional skips, a successful Devin Review status and no unresolved review threads. Verified ordered parents 005780d5 and 0791b0d1. The tree matches b3a40430 exactly. [Full PR Application](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198427) passed. Artifact 18181540591 SHA256 7ce217e33865a587a6c6afa8fc8bcde9a61888f9cc54841e6152ebb72a6e877f matched 885 partition entries and 236 reports with 11 clean browser diagnostic files.
HTTP comparison with #467 found one conditional entry absent among 4,715 passing checks. An unbound merchant fixture suppresses the cancellation form. Both reviewers confirmed the denial boundary. Native tests rejected both contact markers without dispatch or writes and the installed Chromium test confirmed the support notice. PR #469 subsequently covered the merchant-bound primary cancellation form with billing-contact HTTP denial.

[PR #467](https://github.com/afterburn25/Cajun_Web/pull/467) passed its exact-head review and merged normally. The GitHub merge has ordered parents f0aadc48 and 6c38ba5b, tree a54805ec2ccc404f3e3f2534422804f0a56253ed, identical to test merge 9a9a34c9. All 39 runs passed, with 174 successful checks and four skipped. [Application](https://github.com/afterburn25/Cajun_Web/actions/runs/52169035491) supplied 236 reports and 28 wizard screenshots. The independent provenance and wizard reviewers found no P0–P2 blockers on the exact head. No GitHub review approval was submitted. Screen-reader speech for the hidden wide-screen scroll hint remains unverified.

## Commercial gates

| Scope | Implemented | Tested | Integrated | Verified on main | Released | Externally accepted |
|---|---|---|---|---|---|---|
| #467 wizard access and source binding | Yes | PR passed | 005780d5 | Verified on 005780d5 including full Application and checkout recovery | No | No |
| #471 interrupted cancellation | Owner readback and legacy linkage | 713 native and four installed environments | a395decd | Verified | No | Synthetic only |
| #469 copied cancellation | Yes | Installed on four SQL and PHP combinations | e838a51e | Yes | No | Synthetic only |
| Beta.2 packages | Build and private draft workflow | Local test-key rehearsal and PR upgrades | Base in main | Verified on 7e4bfb64 and privately staged | No | No |
| #399 and #403 licensing | Partial, including six generic offers and manual grants | Installed and loopback checks | Partial, 7e4bfb64 | Hosted internal checks passed | No full set | No |
| Product retirement, restore to draft and safe deletion | Yes | [Installed](verified-matrix-53118502472.json) | #473 | 7ea18abe | No | No |
| Duplicate schedule prevention | Yes | [Application](verified-application-9d575222.json) | #472 | 9d575222 | No | No |
| Automatic plan changes and settlement | Quote, verified portal consent, held invoice and observation | Isolated checkout and recovery | 6bb11177 | Partial | No | No |
| #2 and #95–97 hosting and assignments | Partial | Controlled transports and browser | Partial | Open | No full set | No |
| #217 offer recovery | Four phases | Native and HTTP passed | 7e4bfb64 | Hosted internal checks passed | No full set | No |
| #470 sandbox diagnostic | Monthly and annual readbacks with cleanup | Offline | aa946689 | Passed | No | Awaiting authorized run |
| Merchant lifecycle | Partial | Synthetic outcomes | Partial | Open | No full set | No |
| Legacy enrollment recovery | Retained reference only | 675 native checks, packaged browser on e39784e3 | 7e4bfb64 | Hosted internal checks passed | No | No |
| Hosting association recovery | Warning and retry suppression | 117 view checks and 69 hosted checks on 33933204 | 7e4bfb64 | Hosted internal checks passed | No | No |

## Private staging source acceptance on 7e4bfb64

Closed checkpoints include resulting main verification (68 of 68) and private staging. [Full Application](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341155) passed six jobs. All nine artifacts were verified, with [885 partition entries, 236 reports and 4,715 HTTP checks](verified-application-7e4bfb64.json) matching PR HTTP check names after normalizing generated ticket IDs. [Account](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341065) passed six jobs with [five verified archives](verified-account-7e4bfb64.json). [Diagnostics](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340909) reported 90 passed units, 46 skipped and zero failed assertions in 6,859 checks.
[Private beta.2 staging](https://github.com/afterburn25/Cajun_Web/actions/runs/52658111821) succeeded on the same SHA. All 21 downloaded assets passed signed-set verification against the pinned staging public key. The twelve build files including three ZIPs matched main byte for byte. Encrypted Actions artifact 18202801230 passed independent archive and ciphertext checksum checks. The workflow verified decryption and tamper rejection. Beta.1 and beta.2 remain unpublished. No commercial gate has closed.

[Upgrades](https://github.com/afterburn25/Cajun_Web/actions/runs/52609344286) passed [15 jobs and 1,203 checks](upgrade-7e4bfb64.json) on main. All 15 downloaded UPDATE files matched the local main build. [Checkout](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340841) passed [four matrix jobs](verified-checkout-7e4bfb64.json) with 85 native, 69 payment and 565 browser checks each. [Hosted main software](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341239) passed fresh installation and 561 HTTP checks. [Verified receipts](verified-main-7e4bfb64-evidence.json) include 28 screenshot hashes and the [test package](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341059) matching 3,146 uploaded files plus the test notice.

Local push-envelope preflight and all three archive checks passed. FULL-PROJECT (8,355 files) and COMPLETE-UPLOAD (3,146 files) match the PR bytes. UPDATE (3,133 files) differs only by source_commit. Resulting-main SHA256 digests follow in the same order.
- 88ae793f366aa244bf40e49f0abfbfe975b3dd14b59ddcc371264e0f64621cc4
- 22a7dae42c92704671ab40afc8b300a82ff8608fb8d762b7233e5250d19668e0
- e4be515d7bfe85298755ba343d13c85e31486f62ed65b5bf13a89991e3b00987

69 success

| Workflow | Run | Result |
|---|---|---|
| 20i inventory reader checks | [52609340995](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340995) | success |
| 20i probe checks | [52609341374](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341374) | success |
| 20i write-boundary checks | [52609344085](https://github.com/afterburn25/Cajun_Web/actions/runs/52609344085) | success |
| Access policy checks | [52609340861](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340861) | success |
| Application acceptance | [52609341155](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341155) | success |
| Backup/restore contract checks | [52609340940](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340940) | success |
| Client authority checks | [52609340889](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340889) | success |
| Combined application and backup consolidation | [52609340841](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340841) | success |
| Customer account and notification current-source acceptance | [52609341065](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341065) | success |
| Diagnostic acceptance (multi-failure collection) | [52609340909](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340909) | success |
| Email-template contract checks | [52609340856](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340856) | success |
| Estimator checks | [52609340882](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340882) | success |
| Hosting operation storage checks | [52609340881](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340881) | success |
| Hosting record storage checks | [52609340951](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340951) | success |
| Mail copied-draft current-source native acceptance | [52609340982](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340982) | success |
| Mail draft storage checks | [52609340921](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340921) | success |
| Mail flags current-source native acceptance | [52609341410](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341410) | success |
| Mail folder current-source native acceptance | [52609341074](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341074) | success |
| Mail notice storage checks | [52609340947](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340947) | success |
| Mail submission storage checks | [52609340915](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340915) | success |
| Native Directory listing change controls | [52609341256](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341256) | success |
| Native Force SSL change controls | [52609340900](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340900) | success |
| Native StackCP access observations | [52609344200](https://github.com/afterburn25/Cajun_Web/actions/runs/52609344200) | success |
| Native StackCP setup prerequisites | [52609341371](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341371) | success |
| Native assigned-package Force SSL checks | [52609341405](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341405) | success |
| Native assigned-package PHP version checks | [52609341282](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341282) | success |
| Native assigned-package WordPress installation checks | [52609340851](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340851) | success |
| Native assigned-package directory listing checks | [52609340941](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340941) | success |
| Native assigned-package document roots checks | [52609341270](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341270) | success |
| Native cloud assignment authority | [52609340954](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340954) | success |
| Native cloud provider discovery | [52609341344](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341344) | success |
| Native cloud website checks | [52609341300](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341300) | success |
| Native domain expiry observation checks | [52609341354](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341354) | success |
| Native domain renewal agreement checks | [52609341274](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341274) | success |
| Native domain renewal date checks | [52609341307](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341307) | success |
| Native domain renewal request checks | [52609340960](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340960) | success |
| Native domain search checks | [52609341169](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341169) | success |
| Native forwarding request checks | [52609340868](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340868) | success |
| Native mailbox creation checks | [52609341375](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341375) | success |
| Native paid domain renewal dispatch checks | [52609341024](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341024) | success |
| Native private registration drafts | [52609340973](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340973) | success |
| Native recurring agreement and period invoice checks | [52609340888](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340888) | success |
| Native registered domain checks | [52609341482](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341482) | success |
| Native registration period checks | [52609341068](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341068) | success |
| Native service observation history checks | [52609341333](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341333) | success |
| Native software domain cooldown checks | [52609340892](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340892) | success |
| Portfolio catalog checks | [52609341010](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341010) | success |
| Private staging release | [52658111821](https://github.com/afterburn25/Cajun_Web/actions/runs/52658111821) | success |
| Project progress foundation checks | [52609341417](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341417) | success |
| Provider contract checks | [52609340846](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340846) | success |
| Provider inventory checks | [52609341432](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341432) | success |
| Provider operation ledger checks | [52609340972](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340972) | success |
| Provider settings storage checks | [52609341297](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341297) | success |
| Published 1.26.1/1.27.0 and private beta.1 to 1.28.0-beta.2 upgrade acceptance | [52609344286](https://github.com/afterburn25/Cajun_Web/actions/runs/52609344286) | success |
| RC exact-source test package (no live operations) | [52609341059](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341059) | success |
| Repository checks | [52609341228](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341228) | success |
| Review request checks | [52609341139](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341139) | success |
| Revision-history model checks | [52609340969](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340969) | success |
| Scheduled provider refresh checks | [52609341329](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341329) | success |
| Scheduling checks | [52609341540](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341540) | success |
| Service-plan contract checks | [52609340886](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340886) | success |
| Service-plan storage and client agreement checks | [52609340929](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340929) | success |
| Software and financing webhook isolation | [52609341387](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341387) | success |
| Software commerce fast native database checks | [52609341381](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341381) | success |
| Software focused installed acceptance | [52609341239](https://github.com/afterburn25/Cajun_Web/actions/runs/52609341239) | success |
| Software product model native database acceptance | [52609340849](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340849) | success |
| Software webhook contract | [52609340887](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340887) | success |
| Staff invitation checks | [52609344145](https://github.com/afterburn25/Cajun_Web/actions/runs/52609344145) | success |
| Webmail contract checks | [52609340965](https://github.com/afterburn25/Cajun_Web/actions/runs/52609340965) | success |

## Recovery and package evidence

- [Main RC 52490072046](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072046) passed. Downloaded artifact 18130808848 matched the local 3,131 shipping files and 3,130 inventory hashes plus the RC notice. The full acceptance, staged downloads and signing decisions remain separate.
- [Merchant recovery](https://github.com/afterburn25/Cajun_Web/commit/e39784e32cf8eaf6f725d6a07ebce110bdf8b7cd) joins the held source with main. The local packaged MariaDB suite passed 672 checks, up from 660. Both runs produced the same four expected cancellation and session rejection logs. The browser traversed three queues of 34 records and checked both forms. [Dual engine workflow](https://github.com/afterburn25/Cajun_Web/actions/runs/52492658716) uses synthetic merchant responses. Uncertain attempts require the retained reference and a verified first settled payment. Missing references require verified historical records. No automatic cutover or external acceptance is claimed.
- [Hosting recovery](https://github.com/afterburn25/Cajun_Web/commit/339332042e609827b10a064dec1ac766b9f3fdcd) distinguishes damaged order-link metadata from first setup. [Linux MariaDB validation](https://github.com/afterburn25/Cajun_Web/actions/runs/52493205780) uses synthetic payment and provider callbacks. VPS publication remains excluded. Existing customer assignments still need upgrade evidence.

## Sealed integration candidate

[66a4f2b9](https://github.com/afterburn25/Cajun_Web/commit/66a4f2b9bcb4b38149d55d25661107c94f2af935) retains main and the cumulative 7dde553e source in order. [579aefa7](https://github.com/afterburn25/Cajun_Web/commit/579aefa73f81ec754f8071bcddab37008d826e3f) is the application source. The last two commits contain proof machinery and its seal only. Two independent reviews confirmed the retained-record P1 and ordered-label P2 corrections. All 14 historical and two new proof tests passed locally, including the provider provenance and event checks. The local branch preflight exercised the full envelope. Hosted acceptance is tracked separately.

- [Commerce and hosting checks](https://github.com/afterburn25/Cajun_Web/actions/runs/52494118177) cover 579aefa7. The local packaged MariaDB rerun passed 675 commerce checks. Failed and suspended first-payment records must retain the hold plus matching audit history or exact first-settlement evidence. Missing IDs or damaged holds remain manual.
- [Hosted recovery](https://github.com/afterburn25/Cajun_Web/actions/runs/52493205780) passed 69 native and 117 renderer checks on 33933204. Artifact 18131739639 matched its GitHub digest, commit, tree and file hashes. PHP 8.3.6 and MariaDB 10.11.19 ran with zero live calls. The successor uses separate literal assertion names to preserve the consolidation evidence contract.
- [Full Application](https://github.com/afterburn25/Cajun_Web/actions/runs/52494771524) and [VPS inventory and paid-status checks](https://github.com/afterburn25/Cajun_Web/actions/runs/52494931269) target 66a4f2b9. Acceptance requires the completed reports, followed by verification on the actual PR merge and resulting main.

Local unsigned packages passed ZIP integrity and all member hashes. The upload matched 3,146 shipping files and 3,145 installer entries. The update excludes the installer. These files have no release approval.

- CajunWebPro-1.28.0-beta.2-COMPLETE-UPLOAD.zip `d527a9869c4fe9047005b3b2bacd0a0eb6c5ee64a89ab0c20220e7a41b3acdc1`
- CajunWebPro-1.28.0-beta.2-FULL-PROJECT.zip `22ce4aef5ff81237cdd5daee4a5da5189c71cc60a5bea880362f06d5e12d9280`
- CajunWebPro-1.28.0-beta.2-UPDATE.zip `e195a29affafa1f2576ad3d0dc840e1c55d2113231e5711809b75ebd268bd9ab`

## Verified results and failures

- [Catalog evidence](catalog-lifecycle-66a4f2b9.json) on the sealed upload. With disposable MariaDB, the owner saved a new monthly SKU, published, retired and explicitly republished it via Chromium. All four saves returned 303. One policy and four revisions remained. The listing and offer predicates were false, true, false and true, respectively. Other catalog rows and the ten retained subscription, invoice, licensing and plan tables matched their initial snapshots. This was an unmapped catalog item. Its eligibility does not prove a universal installer or authorize billing. A catalog save always creates revision and audit history, which [#403](https://github.com/afterburn25/Cajun_Web/issues/403) requires retaining. No product was hard deleted.

- [Main upgrade matrix](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071968) passed all 15 jobs. All 15 downloaded artifacts reproduced the same UPDATE bytes and 74 guard checks. The three supported baselines yielded 36 scopes across PHP 8.2 and 8.4, MySQL and MariaDB, plus Apache rewrite and direct entry. The results carry 1,203 checks. See [artifact and scope evidence](upgrade-005780d5.json).
- [Earlier commerce evidence](https://github.com/afterburn25/Cajun_Web/actions/runs/52492658716) matched 672 checks on both engines. [Successor commerce and hosting](https://github.com/afterburn25/Cajun_Web/actions/runs/52494118177) passed with artifacts 18134031627 and 18134562409. Each included 675 commerce checks, 473 plan preparation checks, 52 storage checks, 69 hosting assertions and 117 renderer checks. The product history check exercised 101 licenses and 251 releases. The upload hash is identical to the sealed upload. No live services were contacted.
- [Sealed hosting checks](https://github.com/afterburn25/Cajun_Web/actions/runs/52494931269) passed on MySQL 8.4.13 and MariaDB 10.11.19. Artifacts 18133439280 and 18134118368 each contained 943 checks across nine reports plus installed browser observations. Three offers remained drafts with no invoices. Provider operations are still unaccepted.
- [Sealed candidate upgrades](https://github.com/afterburn25/Cajun_Web/actions/runs/52495590935) have an infrastructure blocker. [Apache from 1.26.1](https://github.com/afterburn25/Cajun_Web/actions/runs/52495590935/job/162404324844) stopped before installation. Artifact 18134026624 recorded cloud-init return code 2 with 16 warnings outside the approved profiles. Keep the guard and the failed evidence. A clean isolated runner must pass the full matrix on the proposed merge before qualification.

## Integration queue

The [switch series comparison](switch-series.csv) covers 89 PR path changes over 19 files from #444 through #462. No original named PHP function is missing on 66a4f2b9. Semantic review remains required for the modified lines. The [reconciliation inventory](reconciliation.csv) compares 142 open PR heads and 825 branch heads at the merge checkpoint with main and the cumulative held source 7dde553e. The comparison uses commit ancestry and Git three-way tree results. A distinct result needs content review. A conflict requires reconciliation. A same-tree result adds no file changes. Neither implies merge approval. Do not merge workflow-only validation branches.

26 PR heads are already ancestors of main. 115 produce conflicts. The one distinct clean PR, draft #400, targets the older 1.27.0 diagnostic. Its pinned 1.26.1 source and SHA-256 are covered by release_127_upgrade_acceptance.py, release_127_apache_upgrade_acceptance.py and release_127_upgrade_guards.py. The 1.28.0-beta.2 prerelease version is outside that legacy diagnostic’s numeric-only version contract.

The integration lead must reconcile the #444–462 plan-switch series against 7dde553e, which has newer changes in the same files. Review the full 221-path held delta, including installer inventory, payment and source proof, against accepted main. Retain branch evidence for differences. Do not land the old stack independently over its successor.

Recovery e7def1c7 changes only two fixture arguments to staff_owner. The current function verifies the session and capability and does not consume that argument. Keep the branch for history without importing a cosmetic change.

## Open requirements and owners

- Integration lead. Preserve the verified private beta.2 draft. Requalify future source changes independently. A separate decision is required before publication or deployment.
- Product owner. Approve each of the six USD prices, descriptions, terms, installation and update policies, proration, overlap, credits, effective dates and perpetual rights in the private project record. Keep recurring setup at zero. [Issue 399](https://github.com/afterburn25/Cajun_Web/issues/399) tracks six products. The earlier four-product list in #403 is incomplete.
- Licensing lead. Verify support windows and automatic payment cutover with retained rights, no duplicate billing and rollback. Six manual grants survived a local PHP restart with 12 valid and 48 denied checks, four expirations, two perpetual grants and no billing rows. The ZIP was inert. [Installed offer lookup](https://github.com/afterburn25/Cajun_Web/actions/runs/52486478317) covered MySQL and MariaDB. Neither establishes real installer acceptance.
- Merchant owner. All three secret names are present in the authorize-net-sandbox environment. Confirm account readiness and authorize the test operations. Credential values were not inspected. Billing lead must prove customer-consented monthly and annual enrollment, first payment, renewal, refusal, uncertain outcomes, retry reconciliation, cancellation, recovery and switching. No live charges.
- Hosting owner. Supply authorized staging HTTPS issuer and registered domains, a Lite shared host and Pro VPS for universal installer, upgrade and rollback. The TWENTYI_API_KEY name is present. Supply isolated 20i reseller resources and permitted operations separately. Integration lead must verify checkout, fulfillment, domain registration, transfer, renewal, VPS and cloud lifecycle, StackCP, support access and provider reconciliation.
- Recovery lead. [Hosting evidence](https://github.com/afterburn25/Cajun_Web/actions/runs/52488216988) includes 44 native, 280 HTTP and 174 guard checks with same-source recovery. Complete populated upgrades, interrupted restoration from supported releases, no-schema empty state and resulting-main download acceptance. No live service was provisioned.

## PR 468 acceptance

[Main provider and software evidence](verified-provider-005780d5.json) covers 90 successful jobs in 24 workflows. All 88 downloaded ZIPs matched the GitHub digest and passed integrity checks. The 686 provider, service and domain reports contain 64,963 passing check entries including repeats across environments. These are hosted tests with no live 20i acceptance.
[Installed software on main](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072172) passed fresh installation, 561 HTTP checks and zero PHP diagnostics. All 28 wizard capture hashes match the main source manifest. Visual approval remains separate.
Local merge 4b21e251 passed the full source envelope and 3,145 installer hashes. FULL-PROJECT and COMPLETE-UPLOAD match the corrected branch. All 3,133 UPDATE entries match except the source_commit in the decoded manifest. The merge UPDATE SHA256 is f8f8a6883f58d3a4a31079d8f3e008b97a0401dff4d48592046a31b280346604.
[Selected PR evidence](verified-pr-4b21e251.json) covers seven hosted workflows and eight downloaded archives. [Installed software](https://github.com/afterburn25/Cajun_Web/actions/runs/52499359821) passed fresh installation and 561 HTTP checks with zero PHP diagnostics and 28 verified screenshot hashes on merge 4b21e251. The [RC test archive](https://github.com/afterburn25/Cajun_Web/actions/runs/52499360117) exactly matches the 3,146 local upload files plus its test notice. [Commerce](https://github.com/afterburn25/Cajun_Web/actions/runs/52499360378) and [onboarding](https://github.com/afterburn25/Cajun_Web/actions/runs/52499360086) identify the PR head and same tree. Reader and hosting results are isolated checks.
[Previous PR #468](https://github.com/afterburn25/Cajun_Web/pull/468) is at [29e913a3](https://github.com/afterburn25/Cajun_Web/commit/29e913a3bf64d59372dc648faa56e7a558d649b6). The test merge 555b5727cc52c0c45ebf99bf2a35f4288dc44434 joins 005780d5 and 29e913a3 in that order and matches tree 1a59195db1c70da184fd3de8b7425d7088b00302. [Previous Account run](https://github.com/afterburn25/Cajun_Web/actions/runs/52499360183) rejected the PR payload before browser tests. The log did not isolate the failing field. The new proof binds a synchronization event to the reviewed predecessor, repository ID, open PR, sealed source, runner identity and workflow. Two independent reviews, 17 local tests and a local Account proof passed. [Account](https://github.com/afterburn25/Cajun_Web/actions/runs/52504311829) belongs to the superseded head.
Full local merge proof passed on 555b5727. ZIP integrity verified for FULL-PROJECT (8,351 files, SHA256 c1d7eeaa3e35ac4e1883b9053fa5247a79fb6086ca51f7cc18f4ec6d53b5e2ad), COMPLETE-UPLOAD (3,146 files, SHA256 d527a9869c4fe9047005b3b2bacd0a0eb6c5ee64a89ab0c20220e7a41b3acdc1) and UPDATE (3,133 files, SHA256 0ecd2217bc7e402cd4f9cfa3ba4e60db72b459bf4b0013751a5668b507667ebc). Compared with 4b21e251, only three proof files changed in FULL-PROJECT and the source_commit field in UPDATE.
[Earlier PR #468](https://github.com/afterburn25/Cajun_Web/pull/468) is at [1fed84f7](https://github.com/afterburn25/Cajun_Web/commit/1fed84f776fe83fd2cdd28ab47aebd8f1238d9b9). Test merge 14516301c3c364d34462c602f73963d983cb05ab joins 005780d5 and 1fed84f7 in that order and matches tree 103213004df2597440b398893cfca81d019e1516. [Revision checks on 29e913a3](https://github.com/afterburn25/Cajun_Web/actions/runs/52504311786) found an obsolete Studio stylesheet digest on PHP 8.2 and 8.4. The correction proves the exact single substitution, keeps seven inventory rows, and retains distinct historical and commerce seals. A local seal name collision was caught and corrected before push. Both reviewers cleared the replacement. Local Account envelope, 18 proof tests, 78 revision controls and 35 model and 16 integration checks with and without PHP configuration passed.
The full local source envelope passed on 14516301. ZIP integrity verified for FULL-PROJECT (8,352 files, SHA256 d17c1673224f6005a340799fde778445e81285fb0183d3cc3a977ebd3c8e498c), COMPLETE-UPLOAD (3,146 files, SHA256 d527a9869c4fe9047005b3b2bacd0a0eb6c5ee64a89ab0c20220e7a41b3acdc1) and UPDATE (3,133 files, SHA256 907b904412b35e6c6da4430507814bf159968a5d860b8956dd38e310d9a74b10). Compared with 4b21e251, changes were limited to five test files in FULL-PROJECT and source_commit in UPDATE.
[Earlier PR evidence](verified-pr-14516301.json) covers 15 jobs and 14 digest-checked archives. [Revision history](https://github.com/afterburn25/Cajun_Web/actions/runs/52506478991) passed all 78 controls and 35 model and 16 adapter checks with and without PHP configuration on both versions. [Installed software](https://github.com/afterburn25/Cajun_Web/actions/runs/52506478607) passed fresh installation and 561 HTTP checks. All 28 screenshot hashes matched. All 3,146 files in the [RC payload](https://github.com/afterburn25/Cajun_Web/actions/runs/52506479365) matched local bytes plus a separate test notice. [Webhook isolation](https://github.com/afterburn25/Cajun_Web/actions/runs/52506479437) passed 274 checks per runtime, [20i reads](https://github.com/afterburn25/Cajun_Web/actions/runs/52506479874) 782 and [20i operation boundaries](https://github.com/afterburn25/Cajun_Web/actions/runs/52506478084) 746. These include repeated configurations and no external transactions.
[Previous PR #468](https://github.com/afterburn25/Cajun_Web/pull/468) was at [3e524aa5](https://github.com/afterburn25/Cajun_Web/commit/3e524aa5f402f25660e56d7fcaa40b8fd699d4a3). Test merge b1acf1d070e67bdd90e93d21a976aee2ff2638b6 joins 005780d5 and 3e524aa5 in order and matches tree 3120a862fd12a903ee12688d09a24f1b3a16d1a4. The [previous cloud matrix](https://github.com/afterburn25/Cajun_Web/actions/runs/52506479616) found a missing fixture function when testing ordinary views. An exact-focus guard now rejects unrelated connection lookups and requires the expected saved profile and revision for ordinary requests. Only tests and seals changed. Both reviewers cleared the fix. Local checks passed in both PHP modes, three altered views were rejected and the full Account proof passed. [Hosted cloud verification](https://github.com/afterburn25/Cajun_Web/actions/runs/52518694464) is tracked below.
Local source proof and ZIP integrity passed on b1acf1d0. FULL-PROJECT (8,353 files) SHA256 3a37b60079dc9163c964c2ef46acd2f54003ac1d8ddcbc510030dfcf13683103. COMPLETE-UPLOAD (3,146 files) SHA256 d527a9869c4fe9047005b3b2bacd0a0eb6c5ee64a89ab0c20220e7a41b3acdc1. UPDATE (3,133 files) SHA256 73c5b8dc38ec6eab432ca70f80185da1692c91b95cfc849683648ee6798106e3. The upload matches 4b21e251 exactly and only the manifest source commit differs in UPDATE.
[Upgrade acceptance](https://github.com/afterburn25/Cajun_Web/actions/runs/52518693826) passed [all 15 jobs](upgrade-3e524aa5.json) with 1,203 checks across the three baselines. Each downloaded UPDATE matches head 3e524aa5, SHA256 130da51b37f635211e9720d10d08006b3b864adbd1c78abfb7f1bc59e8dace5e. [Cloud and mail evidence](verified-cloud-b1acf1d0.json) includes four sets of 15 focused checks and 19 sets of 432 unique registry checks. [Installed software](https://github.com/afterburn25/Cajun_Web/actions/runs/52518694304) passed 561 HTTP checks and fresh installation. The [downloaded reports](verified-pr-b1acf1d0.json) include 28 verified screenshot hashes and a [test upload](https://github.com/afterburn25/Cajun_Web/actions/runs/52518694835) matching the 3,146 local files plus the test notice.
[Previous PR #468](https://github.com/afterburn25/Cajun_Web/pull/468) targeted 005780d5 with [faa27ef1](https://github.com/afterburn25/Cajun_Web/commit/faa27ef1e0ec973ae05e9c339f55d79e3ffc6473). Test merge 112a6335705efbb0db686d40944de6c75685383f has those ordered parents and tree 74492d35e95e24f2b70bf0c9a689e37efff21e09. [Earlier Account failure](https://github.com/afterburn25/Cajun_Web/actions/runs/52518694347) artifact 18149321706 pinpointed direct password verification in two hosting paths. [64012bba](https://github.com/afterburn25/Cajun_Web/commit/64012bba54505c45875d561c6330405ba4c5798c) centralizes credential handling while retaining rate limits, session checks and locked recovery. A companion test limits callers and enforces the two nonempty legacy conditions. The session policy is unchanged. Two reviewers cleared the changes. Local checks passed for session (35), recovery (174), plan setup (76), source proof (19 tests and full Account envelope). [Packaged Chromium and MariaDB lifecycle](catalog-lifecycle-faa27ef1.json) retained four revisions and one automatic policy. Earlier package receipts refer to different bytes.
The full local proof passed on 112a6335. Integrity verified for FULL-PROJECT (8,354 files, SHA256 9d0f04be48a6267d552ec19f10d11817f87ad60b239e7a65bfc118ce51cf64c1), COMPLETE-UPLOAD (3,146 files, SHA256 22a7dae42c92704671ab40afc8b300a82ff8608fb8d762b7233e5250d19668e0) and UPDATE (3,133 files, SHA256 129a753e567f903d573bc131a0f0de62cf59582f8001776f94e98a22622899f8). The first two match the branch archives. UPDATE differs only in its source commit.
[Current PR #468](https://github.com/afterburn25/Cajun_Web/pull/468) is at [0791b0d1](https://github.com/afterburn25/Cajun_Web/commit/0791b0d15fec79f1f679db0038fa7c0915080794). Test merge b3a404302726396b7e1cdf111a5996d596c39ed0 has parents 005780d5 and 0791b0d1 with tree 02482a56b80c3e01aa1227a3109301e9933b6cad. [Previous Account](https://github.com/afterburn25/Cajun_Web/actions/runs/52532438537) artifact 18152747505 confirmed administrator policy success then a missing tokenizer extension under minimal PHP on Ubuntu. Both reviewers verified that the correction retains every original assertion and leaves the workflow intact. Local Account preflight, 204 workflow controls, 19 proof tests and both sets of 35 health checks passed. The [previous hosted installation](verified-pr-112a6335.json) verified all 3,146 upload files, 561 HTTP checks and 28 screenshot hashes. [Current Account](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198515) is required for Linux verification.
Local source envelope and package integrity passed on b3a40430. FULL-PROJECT (8,355 files) SHA256 88ae793f366aa244bf40e49f0abfbfe975b3dd14b59ddcc371264e0f64621cc4. COMPLETE-UPLOAD (3,146 files) SHA256 22a7dae42c92704671ab40afc8b300a82ff8608fb8d762b7233e5250d19668e0. UPDATE (3,133 files) SHA256 62346c582b868ce9757b9223dced4e282c5c0139c32cf586185d3fc373391a5c. The first two match branch bytes. UPDATE differs only in source_commit.
[Upgrade acceptance](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198458) passed [15 jobs and 1,203 checks](upgrade-0791b0d1.json) on 0791b0d1. Each downloaded UPDATE matched SHA256 eaea2fbdc0d82af14a2abfd655f5c94a77c312e92790c90c6c2ba77f1195ccf3. [Mail and cloud reports](verified-cloud-b3a40430.json) verify 19 sets of 432 registry assertions and four sets of 15 focused checks. [Hosted installation and commerce](verified-pr-b3a40430.json) includes 561 HTTP checks, 28 screenshot digests and a [test upload](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198772) matching all 3,146 local files plus the test notice. [Application](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198427) inputs and 21-file build partition verified on b3a40430.
[Account](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198515) passed all 35 notification health assertions on minimal Linux PHP, along with [account and notification checks](verified-account-0791b0d1.json). [Checkout](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197846) passed [all four combinations](verified-checkout-b3a40430.json) with 85 native, 69 payment and 565 installed browser checks and 40 captures each. All uploads matched local bytes. No live merchant or provider calls. The Application composition report passed 1,053 checks.
[Main Account](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072006) passed. [Downloaded evidence](verified-account-005780d5.json) includes 47 account and 95 notification checks on each combination and 54 browser checks in each PHP 8.4 job. [Main diagnostic collection](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072590) had 90 units passing, 46 skipped and no failed assertions over 6,860 checks. These diagnostics confer no release approval.
[Main Application](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072001) bootstrap, 25,601 inputs and build partition verified. All 1,053 source composition checks passed in the downloaded report. The 143-file Apache and five-file recovery partitions passed integrity checks. [Final verification](verified-application-005780d5.json) passed on 005780d5. All nine artifacts were digest checked. The final archive matched 885 partition entries and 236 reports, with 4,716 HTTP checks and 11 clean diagnostics files. The #467 resulting-main checkpoint is closed. The initial checkout cancellation remains recorded beside the separate passing matrix.
[Main checkout push](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071949) passed three matrix jobs. PHP 8.4 on MariaDB hit the 65-minute job timeout after checkout took 48m39s. Its payment and browser steps were skipped. [Explicit main checkout](https://github.com/afterburn25/Cajun_Web/actions/runs/52503524893) is separate evidence on the same SHA using the required first attempt. The original cancellation remains recorded. [Downloaded dispatch evidence](verified-checkout-005780d5.json) confirms all four PHP 8.2 and 8.4 by MySQL 8.4 and MariaDB 10.11 combinations passed with byte-identical local uploads. Each completed 85 native checkout checks, 44 payment checks, 565 installed browser entries and 40 capture files. No live gateway or provider calls. Automated checkout checkpoint closed on 005780d5.
[Superseded head of PR #468](https://github.com/afterburn25/Cajun_Web/pull/468) targets 005780d5 at [eeed772b](https://github.com/afterburn25/Cajun_Web/commit/eeed772bdc972ce2de9495a7b47b4872228dff63). GitHub merge 4b21e2510594006a5073a0ec0d8d1ad32b0ddbb9 has those ordered parents and reproduces tree 13c63114023fc347e783473d54cd597b3c72f9d6. Hold for full PR evidence, review requirements and prior main verification.
[Previous mail flags failure](https://github.com/afterburn25/Cajun_Web/actions/runs/52497900865) found a stale 416-entry expectation against 432 passing registry entries. The correction pins all 432 and their digest in three workflows with matching contracts and a second proof seal. Both reviewers cleared it. All 134 local mail contracts and 16 source tests passed. COMPLETE-UPLOAD remains identical to 66a4f2b9. The new branch FULL-PROJECT SHA256 is 573d5cfe114b8633d6c11976480053babee89728a7480fbcdcaa2aa286ce12c4 and UPDATE is 0520417d69e76e98d59fdf5b23e8586ba26855b54a4367baae04e0b8e574a322.
[Previous upgrade run](https://github.com/afterburn25/Cajun_Web/actions/runs/52495590935) rejected an unrecognized degraded cloud-init profile before Apache installation. The guard remains in force.

| Workflow | Run | Result |
|---|---|---|
| 20i inventory reader checks | [52543198667](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198667) | success |
| 20i probe checks | [52543198477](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198477) | success |
| 20i write-boundary checks | [52543197674](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197674) | success |
| Application acceptance | [52543198427](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198427) | success |
| Backup/restore contract checks | [52543197566](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197566) | success |
| Client authority checks | [52543198910](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198910) | success |
| Combined application and backup consolidation | [52543197846](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197846) | success |
| Customer account and notification current-source acceptance | [52543198515](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198515) | success |
| Hosting operation storage checks | [52543198734](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198734) | success |
| Hosting record storage checks | [52543197775](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197775) | success |
| Mail copied-draft current-source native acceptance | [52543197670](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197670) | success |
| Mail draft storage checks | [52543198572](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198572) | success |
| Mail flags current-source native acceptance | [52543198359](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198359) | success |
| Mail folder current-source native acceptance | [52543198380](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198380) | success |
| Mail notice storage checks | [52543198600](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198600) | success |
| Mail submission storage checks | [52543198655](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198655) | success |
| Native Directory listing change controls | [52543198732](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198732) | success |
| Native Force SSL change controls | [52543198411](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198411) | success |
| Native StackCP access observations | [52543198596](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198596) | success |
| Native StackCP setup prerequisites | [52543198103](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198103) | success |
| Native assigned-package Force SSL checks | [52543197748](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197748) | success |
| Native assigned-package PHP version checks | [52543198563](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198563) | success |
| Native assigned-package WordPress installation checks | [52543198751](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198751) | success |
| Native assigned-package directory listing checks | [52543198434](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198434) | success |
| Native assigned-package document roots checks | [52543197860](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197860) | success |
| Native cloud assignment authority | [52543197848](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197848) | success |
| Native cloud provider discovery | [52543197550](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197550) | success |
| Native cloud website checks | [52543197992](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197992) | success |
| Native domain expiry observation checks | [52543198528](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198528) | success |
| Native domain renewal agreement checks | [52543198118](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198118) | success |
| Native domain renewal date checks | [52543198449](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198449) | success |
| Native domain renewal request checks | [52543197693](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197693) | success |
| Native domain search checks | [52543197673](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197673) | success |
| Native forwarding request checks | [52543198320](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198320) | success |
| Native mailbox creation checks | [52543198757](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198757) | success |
| Native paid domain renewal dispatch checks | [52543197894](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197894) | success |
| Native private registration drafts | [52543198402](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198402) | success |
| Native recurring agreement and period invoice checks | [52543197732](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197732) | success |
| Native registered domain checks | [52543198740](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198740) | success |
| Native registration period checks | [52543198461](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198461) | success |
| Native service observation history checks | [52543197504](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197504) | success |
| Native software domain cooldown checks | [52543197812](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197812) | success |
| Private staging release | [52543197606](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197606) | success |
| Project progress foundation checks | [52543198414](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198414) | success |
| Provider inventory checks | [52543198462](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198462) | success |
| Provider operation ledger checks | [52543197432](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197432) | success |
| Provider settings storage checks | [52543197844](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197844) | success |
| Published 1.26.1/1.27.0 and private beta.1 to 1.28.0-beta.2 upgrade acceptance | [52543198458](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198458) | success |
| RC exact-source test package (no live operations) | [52543198772](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198772) | success |
| Repository checks | [52543197637](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197637) | success |
| Revision-history model checks | [52543197501](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197501) | success |
| Scheduled provider refresh checks | [52543197751](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197751) | success |
| Service-plan contract checks | [52543197701](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197701) | success |
| Service-plan storage and client agreement checks | [52543197825](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197825) | success |
| Software and financing webhook isolation | [52543197811](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197811) | success |
| Software commerce fast native database checks | [52543197950](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197950) | success |
| Software focused installed acceptance | [52543198366](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198366) | success |
| Software onboarding native checks | [52543197914](https://github.com/afterburn25/Cajun_Web/actions/runs/52543197914) | success |
| Software product model native database acceptance | [52543198422](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198422) | success |
| Software published v1.25 upgrade gate | [52543198341](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198341) | success |
| Software webhook contract | [52543198355](https://github.com/afterburn25/Cajun_Web/actions/runs/52543198355) | success |

## Earlier main acceptance on 005780d5

1 cancelled, 45 success.

| Workflow | Run | Result |
|---|---|---|
| Access policy checks | [52490072114](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072114) | success |
| Application acceptance | [52490072001](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072001) | success |
| Combined application and backup consolidation | [52503524893](https://github.com/afterburn25/Cajun_Web/actions/runs/52503524893) | success |
| Combined application and backup consolidation | [52490071949](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071949) | cancelled |
| Customer account and notification current-source acceptance | [52490072006](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072006) | success |
| Diagnostic acceptance (multi-failure collection) | [52490072590](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072590) | success |
| Email-template contract checks | [52490071967](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071967) | success |
| Estimator checks | [52490071899](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071899) | success |
| Mail copied-draft current-source native acceptance | [52490072201](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072201) | success |
| Mail draft storage checks | [52490071913](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071913) | success |
| Mail flags current-source native acceptance | [52490072110](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072110) | success |
| Mail folder current-source native acceptance | [52490071994](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071994) | success |
| Native Directory listing change controls | [52490071904](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071904) | success |
| Native Force SSL change controls | [52490072101](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072101) | success |
| Native assigned-package Force SSL checks | [52490071896](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071896) | success |
| Native assigned-package PHP version checks | [52490072018](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072018) | success |
| Native assigned-package WordPress installation checks | [52490072756](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072756) | success |
| Native assigned-package directory listing checks | [52490072189](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072189) | success |
| Native assigned-package document roots checks | [52490071837](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071837) | success |
| Native cloud assignment authority | [52490072076](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072076) | success |
| Native cloud provider discovery | [52490072633](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072633) | success |
| Native cloud website checks | [52490071926](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071926) | success |
| Native domain expiry observation checks | [52490072107](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072107) | success |
| Native domain renewal agreement checks | [52490071923](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071923) | success |
| Native domain renewal date checks | [52490072544](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072544) | success |
| Native domain renewal request checks | [52490071971](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071971) | success |
| Native domain search checks | [52490072106](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072106) | success |
| Native forwarding request checks | [52490072180](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072180) | success |
| Native mailbox creation checks | [52490072198](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072198) | success |
| Native paid domain renewal dispatch checks | [52490071869](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071869) | success |
| Native registered domain checks | [52490072035](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072035) | success |
| Native registration period checks | [52490072190](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072190) | success |
| Native service observation history checks | [52490072616](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072616) | success |
| Portfolio catalog checks | [52490072745](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072745) | success |
| Project progress foundation checks | [52490071855](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071855) | success |
| Provider contract checks | [52490071954](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071954) | success |
| Published 1.26.1/1.27.0 and private beta.1 to 1.28.0-beta.2 upgrade acceptance | [52490071968](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071968) | success |
| RC exact-source test package (no live operations) | [52490072046](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072046) | success |
| Repository checks | [52490072621](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072621) | success |
| Review request checks | [52490071885](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071885) | success |
| Revision-history model checks | [52490072208](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072208) | success |
| Scheduling checks | [52490072550](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072550) | success |
| Service-plan contract checks | [52490072060](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072060) | success |
| Software focused installed acceptance | [52490072172](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072172) | success |
| Staff invitation checks | [52490072588](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072588) | success |
| Webmail contract checks | [52490072679](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072679) | success |

## Local 005780d5 package rehearsal

The 21-file temporary-key set verified locally. The encrypted archive round trip succeeded and the altered archive was rejected. No key or signed test release is distributed.

- CajunWebPro-1.28.0-beta.2-COMPLETE-UPLOAD.zip `6bf31ea3673efae5686843071bd0dd83e48736a45d1ace7c3c468d71dfdae12c`
- CajunWebPro-1.28.0-beta.2-FULL-PROJECT.zip `659ea7d27d05354622af63d2952952003c0aaa0b85c5e194f1f6a12d4899810f`
- CajunWebPro-1.28.0-beta.2-UPDATE.zip `560a9ee6f5a1c7dc4f275c92f1fdc3945f37876e2d8b2dac3c664546d9d94f8b`
