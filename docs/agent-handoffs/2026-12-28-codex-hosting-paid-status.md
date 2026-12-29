# HC07 / HC09 | Retained paid hosting status

Held follow-up on fbf904d80f9ed8e01d8435140441232ce069f241 for #2. The integration lead owns reconciliation. Separate from PR #467 and the unpublished 1.28.0-beta.2 package.

The paid projection in site/app/hosting/payments.php now checks the original order, invoice, customer, retained association and audit history before reading service activity. Genuine incomplete setup remains pending. No provisioning, credential reads, entitlement grant or payment request is added. Refresh the generated installer inventory when combining this change.

Local PHP lint and 54 purchase guards, 111 rendered view checks and 16 route checks passed. These checks do not establish SQL or provider acceptance.

Run tests/hosting_paid_status_native.php in the isolated Linux checkout job in place of directly invoking the native producer. It runs the entire original 85-check producer first, preserves its report, and adds eight separately reported checks on the retained disposable fixture after the provider profile is disabled. Follow with the packaged checkout HTTP browser suite. Verify both database engines, independent review, combined acceptance and owner-approved staging before closure. No live activity, integration, release or deployment.
