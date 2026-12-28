# Shared hosting payment evidence | #2

Hold separately from the beta.2 and full Application candidates. In the customer checkout and owner order review, a paid invoice must agree with the central gateway receipt, charge, current attempt, original processing event and outcome. Another unresolved capture on the invoice blocks setup. The fulfillment authorization repeats this comparison before provider dispatch. The check uses retained merchant identity so a later key rotation does not rewrite the original payment.

When records disagree, stop checkout and setup. Compare the actual merchant readback, gateway transaction, invoice, immutable event details and attempt history in the authorized billing environment. Preserve every attempt for reconciliation. Do not replace evidence, retry a charge or provision a package to resolve the discrepancy.

Run tests/hosting_payment_native.php only in the isolated Linux acceptance environment with its restricted transports. Verify the existing positive Shared setup path after restoring test-only changes. No live provider or merchant evidence is implied.
