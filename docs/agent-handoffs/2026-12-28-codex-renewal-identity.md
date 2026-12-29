# Recurring license settlement | December 28

Held licensing branch based on d50ecefa. No integration or release authorization.

The disposable commerce fixture reproduced a renewal credit after a license owner change.
Settlement now locks the saved order and invoice, checks the historical quote and term,
and matches the original gateway ledger entry and every purchased unit before renewal.
Transaction replay requires the same subscription invoice and amount. Current product
availability and pricing are intentionally excluded from historical checks. Existing
hold, cancellation, review and payment reservation rules remain in force.

Run tests/software_commerce_native.php on disposable fixtures only. Check first payment,
replay and seven renewal mutations for unchanged records, then the successful held
renewal and replay. Also run software_product_model_native.php with browser coverage.
These synthetic gateway tests cannot establish provider or staging acceptance.
Reconcile mismatched receipts against merchant records before retrying settlement.
