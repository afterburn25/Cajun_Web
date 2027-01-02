# Hosting assignment history and client inventory

[PR 474](https://github.com/afterburn25/Cajun_Web/pull/474) merged normally to 2224a2be with parents 7ea18abe and e5e7b853. Its tree matches c1db601f. Two independent reviews and Devin Review cleared the candidate. The opening event ran 48 workflows, with 192 successful checks and four conditional skips. All 58 resulting main workflows passed.

Under the owner hosting workspace, package and domain link history each have their own Latest, Newer and Older links. The client portal checks the newest saved package observation before showing details. A different revision or key hides the details until reapproval. Failed refreshes preserve saved data. Missing inventory does not revoke local assignments. Both provider workflows now bind a runner-assigned database port.

[Main provider evidence](../release-gates/verified-provider-2224a2be.json) covers four PHP and database combinations, each with 157 inventory, 80 populated upgrade, 29 installed browser, 85 forwarding and 15 contract checks. [Mobile](../release-gates/474-assignments-390.png) and [desktop](../release-gates/474-assignments-1360.png) are from installed synthetic history on main. No provider network acceptance, payment, staging refresh, release publication or deployment took place.

[Application](../release-gates/verified-application-2224a2be.json) and [local package comparison](../release-gates/2224a2be-local.json) are separate from the preserved private beta.2 draft. Continue with consented switch reconciliation and preservation of predecessor rights. Never allow sandbox observations to authorize a production entitlement.
