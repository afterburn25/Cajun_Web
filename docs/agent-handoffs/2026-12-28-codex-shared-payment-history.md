# Shared hosting payment evidence | #2

Hold separately from the beta.2 and full Application candidates. In the customer checkout and owner order review, a paid invoice must agree with the central gateway receipt, charge, current attempt, original processing event and outcome. Another unresolved capture on the invoice blocks setup. The fulfillment authorization repeats this comparison before provider dispatch. The check uses retained merchant identity so a later key rotation does not rewrite the original payment.

When records disagree, stop checkout and setup. Compare the actual merchant readback, gateway transaction, invoice, immutable event details and attempt history in the authorized billing environment. Preserve every attempt for reconciliation. Do not replace evidence, retry a charge or provision a package to resolve the discrepancy.

Run tests/hosting_payment_native.php only in the isolated Linux acceptance environment with its restricted transports. Verify the existing positive Shared setup path after restoring test-only changes. No live provider or merchant evidence is implied.

## Owner reconciliation and signed captures

Recheck invoice, charge, current attempt, merchant revision, processing event and pending balance before owner lookup and again inside the settlement transaction. Review notifications also recheck the locked intent before linking a gateway transaction. An unresolved second attempt or contradictory history requires investigation. Never correct live rows to force a successful outcome.

The isolated native fixture alters the attempt amount before and during readback, checks the whole database for unexpected writes, restores the original fixture and verifies normal reconciliation. These checks do not authorize real gateway operations or provider setup.
