# Standalone recurring orders and site-bound switches

[PR 472](https://github.com/afterburn25/Cajun_Web/pull/472) merged to 9d575222 from a862bca1 on a395decd. The merge tree matches 5111d192. Both independent reviewers cleared the final source. Devin Review passed with no open threads. The initial browser fixture attempted same-document navigation. c260f1b9 now requires a fresh recurring-history GET between refusals.

Checkout and payment reservation recheck the standalone product and domain. Switch review records registered sites, checks them at consent and reservation, and excludes only the current attempt. Existing grouped checks, legacy history and paid rights remain. [All 25 PR](../release-gates/pr-472-runs.json) and [35 main](../release-gates/main-9d575222-runs.json) workflows passed. [Installed matrix](../release-gates/verified-matrix-53040565853.json), [Application](../release-gates/verified-application-9d575222.json) and [ZIP comparison](../release-gates/9d575222-local.json) verified.

The automatic cutover still needs atomic entitlement delivery, payment reconciliation and separate owner authorizations. The private signed release stays on 7e4bfb64. No credentials, provider actions or live commerce were used. Continue with unused software drafts and explicit retirement and restore safeguards on 9d575222. Retain the exact source chain for the next proof.
