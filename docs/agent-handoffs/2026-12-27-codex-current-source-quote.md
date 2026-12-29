# Plan switch consent after a license change

Held licensing branch after 1d26c411. Keep separate from #467 and the combined payment validation branches. No activation, payment or account transition is authorized here.

When rendering an unexpired shared quote with current offer terms, check the same retained source used by POST, including recurring receipt and merchant history. Reuse it only per license in this transaction. Check dependencies for each target. Hide acceptance and stale access promises if eligibility changed. Allow an explicit decline. A database error still aborts the transaction. POST retains all independent authority, hash, expiry, status, eligibility, lock and history checks.

Regression coverage includes a deactivated source with two offers, a stale POST, later recovery, changed recurring gateway identity, decline persistence and customer isolation. Recheck hosted setup, installed buyer interaction and package inventory before integration. No real merchant acceptance implied.
