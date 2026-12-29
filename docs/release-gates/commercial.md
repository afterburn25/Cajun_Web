# Cajun Web Pro commercial release gates

Evidence checked 2026-12-29T09:25:21 UTC. [Main 005780d5](https://github.com/afterburn25/Cajun_Web/commit/005780d5171986a0408d68a897e149349a9ad2f2) is the 1.28.0-beta.2 candidate. Preserve the existing private beta.1 draft. No publication or deployment is authorized by this record.

## Closed checkpoint

[PR #467](https://github.com/afterburn25/Cajun_Web/pull/467) passed its exact-head review and merged normally. The GitHub merge has ordered parents f0aadc48 and 6c38ba5b, tree a54805ec2ccc404f3e3f2534422804f0a56253ed, identical to test merge 9a9a34c9. All 39 runs passed, with 174 successful checks and four skipped. [Application](https://github.com/afterburn25/Cajun_Web/actions/runs/52169035491) supplied 236 reports and 28 wizard screenshots. The independent provenance and wizard reviewers found no P0–P2 blockers on the exact head. No GitHub review approval was submitted. Screen-reader speech for the hidden wide-screen scroll hint remains unverified.

## Commercial gates

| Scope | Implemented | Tested | Integrated | Verified on main | Released | Externally accepted |
|---|---|---|---|---|---|---|
| #467 wizard access and source binding | Yes | PR passed | 005780d5 | Tree confirmed, hosted checks tracked below | No | No |
| Beta.2 packages | Build and private draft workflow | Local test-key rehearsal and PR upgrades | Base in main | Full hosted verification pending | No | No |
| #399 and #403 licensing | Partial, including six generic offers and manual grants | Installed and loopback checks | Partial, held successor 7dde553e | Open | No full set | No |
| Automatic plan changes and settlement | Quote, consent, held invoice and observation only | Isolated checkout and recovery | Held | No | No | No |
| #2 and #95–97 hosting and assignments | Partial | Controlled transports and browser | Partial | Open | No full set | No |
| #217 offer recovery | Four phases | Native and HTTP passed | Latest work held | Open | No full set | No |
| Merchant lifecycle | Partial | Synthetic outcomes | Partial | Open | No full set | No |

## Integration queue

The [reconciliation inventory](reconciliation.csv) compares 142 open PR heads and 825 live branch heads with main and the cumulative held source 7dde553e. The comparison uses commit ancestry and Git three-way tree results. A distinct result needs content review. A conflict requires reconciliation. A same-tree result adds no file changes. Neither implies merge approval. Do not merge workflow-only validation branches.

26 PR heads are already ancestors of main. 115 produce conflicts. The one distinct clean PR, draft #400, targets the older 1.27.0 diagnostic. Its pinned 1.26.1 source and SHA-256 are covered by release_127_upgrade_acceptance.py, release_127_apache_upgrade_acceptance.py and release_127_upgrade_guards.py. The 1.28.0-beta.2 prerelease version is outside that legacy diagnostic’s numeric-only version contract.

The integration lead must reconcile the #444–462 plan-switch series against 7dde553e, which has newer changes in the same files. Review the full 221-path held delta, including installer inventory, payment and source proof, against accepted main. Retain branch evidence for differences. Do not land the old stack independently over its successor.

## Open requirements and owners

- Integration lead. Verify every required push workflow below. Compare downloaded ZIPs, manifests and evidence with the accepted source. Requalify any new integrated tree. The release owner must authorize the private workflow on the final accepted main and verify draft and encrypted downloads. Local temporary-key signing is only a rehearsal.
- Product owner. Approve each of the six USD prices, descriptions, terms, installation and update policies, proration, overlap, credits, effective dates and perpetual rights in the private project record. Keep recurring setup at zero. [Issue 399](https://github.com/afterburn25/Cajun_Web/issues/399) tracks six products. The earlier four-product list in #403 is incomplete.
- Licensing lead. Verify unused-draft deletion, retirement and restore, support windows and automatic payment cutover with retained rights, no duplicate billing and rollback. Six manual grants survived a local PHP restart with 12 valid and 48 denied checks, four expirations, two perpetual grants and no billing rows. The ZIP was inert. [Installed offer lookup](https://github.com/afterburn25/Cajun_Web/actions/runs/52486478317) covered MySQL and MariaDB. Neither establishes real installer acceptance.
- Merchant owner. Supply verified sandbox API access through the private staging configuration and authorize test transactions. Billing lead must prove customer-consented monthly and annual enrollment, first payment, renewal, refusal, uncertain outcomes, retry reconciliation, cancellation, recovery and switching. No live charges.
- Hosting owner. Supply authorized staging HTTPS issuer and registered domains, a Lite shared host and Pro VPS for universal installer, upgrade and rollback. Supply isolated 20i reseller resources and permitted operations separately. Integration lead must verify checkout, fulfillment, domain registration, transfer, renewal, VPS and cloud lifecycle, StackCP, support access and provider reconciliation.
- Recovery lead. [Hosting evidence](https://github.com/afterburn25/Cajun_Web/actions/runs/52488216988) includes 44 native, 280 HTTP and 174 guard checks with same-source recovery. Complete populated upgrades, interrupted restoration from supported releases, no-schema empty state and resulting-main download acceptance. No live service was provisioned.

## Main acceptance

2 in_progress, 39 queued, 4 success.

| Workflow | Run | Result |
|---|---|---|
| Access policy checks | [52490072114](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072114) | queued |
| Application acceptance | [52490072001](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072001) | queued |
| Combined application and backup consolidation | [52490071949](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071949) | queued |
| Customer account and notification current-source acceptance | [52490072006](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072006) | queued |
| Diagnostic acceptance (multi-failure collection) | [52490072590](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072590) | queued |
| Email-template contract checks | [52490071967](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071967) | queued |
| Estimator checks | [52490071899](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071899) | success |
| Mail copied-draft current-source native acceptance | [52490072201](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072201) | queued |
| Mail draft storage checks | [52490071913](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071913) | queued |
| Mail flags current-source native acceptance | [52490072110](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072110) | queued |
| Mail folder current-source native acceptance | [52490071994](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071994) | queued |
| Native Directory listing change controls | [52490071904](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071904) | queued |
| Native Force SSL change controls | [52490072101](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072101) | queued |
| Native assigned-package Force SSL checks | [52490071896](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071896) | in_progress |
| Native assigned-package PHP version checks | [52490072018](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072018) | queued |
| Native assigned-package WordPress installation checks | [52490072756](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072756) | queued |
| Native assigned-package directory listing checks | [52490072189](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072189) | queued |
| Native assigned-package document roots checks | [52490071837](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071837) | queued |
| Native cloud assignment authority | [52490072076](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072076) | queued |
| Native cloud provider discovery | [52490072633](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072633) | queued |
| Native cloud website checks | [52490071926](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071926) | queued |
| Native domain expiry observation checks | [52490072107](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072107) | queued |
| Native domain renewal agreement checks | [52490071923](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071923) | queued |
| Native domain renewal date checks | [52490072544](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072544) | queued |
| Native domain renewal request checks | [52490071971](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071971) | queued |
| Native domain search checks | [52490072106](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072106) | queued |
| Native forwarding request checks | [52490072180](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072180) | queued |
| Native mailbox creation checks | [52490072198](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072198) | queued |
| Native paid domain renewal dispatch checks | [52490071869](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071869) | queued |
| Native registered domain checks | [52490072035](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072035) | queued |
| Native registration period checks | [52490072190](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072190) | queued |
| Native service observation history checks | [52490072616](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072616) | queued |
| Portfolio catalog checks | [52490072745](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072745) | queued |
| Project progress foundation checks | [52490071855](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071855) | queued |
| Provider contract checks | [52490071954](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071954) | success |
| Published 1.26.1/1.27.0 and private beta.1 to 1.28.0-beta.2 upgrade acceptance | [52490071968](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071968) | queued |
| RC exact-source test package (no live operations) | [52490072046](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072046) | in_progress |
| Repository checks | [52490072621](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072621) | success |
| Review request checks | [52490071885](https://github.com/afterburn25/Cajun_Web/actions/runs/52490071885) | queued |
| Revision-history model checks | [52490072208](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072208) | queued |
| Scheduling checks | [52490072550](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072550) | queued |
| Service-plan contract checks | [52490072060](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072060) | success |
| Software focused installed acceptance | [52490072172](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072172) | queued |
| Staff invitation checks | [52490072588](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072588) | queued |
| Webmail contract checks | [52490072679](https://github.com/afterburn25/Cajun_Web/actions/runs/52490072679) | queued |

## Local resulting-main package rehearsal

The 21-file temporary-key set verified locally. The encrypted archive round trip succeeded and the altered archive was rejected. No key or signed test release is distributed.

- CajunWebPro-1.28.0-beta.2-COMPLETE-UPLOAD.zip `6bf31ea3673efae5686843071bd0dd83e48736a45d1ace7c3c468d71dfdae12c`
- CajunWebPro-1.28.0-beta.2-FULL-PROJECT.zip `659ea7d27d05354622af63d2952952003c0aaa0b85c5e194f1f6a12d4899810f`
- CajunWebPro-1.28.0-beta.2-UPDATE.zip `560a9ee6f5a1c7dc4f275c92f1fdc3945f37876e2d8b2dac3c664546d9d94f8b`
