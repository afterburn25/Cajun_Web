# Issue 399 | Retain the paid-through term on first purchase

Held after 1ee8f305. The earlier paid conversion used the new expiry from the fulfillment date even for an owner-issued temporary grant with prepaid time remaining. The new monthly regression failed against that source on disposable MariaDB.

For a verified purchase on the exact customer, SKU and active domain, retain the key and add the purchased calendar interval to the future expiry. Use the already validated immutable cadence and the same month-end clamp as renewal. Expired temporary licenses still start at fulfillment. Trial, one-time and cross-product behavior stays unchanged. Invalid or unrepresentable dates stop conversion for review. No payment schedule, credit, proration or gateway settings are changed. The entitlement expiry is distinct from the next charge date.

In the portal, the license card shows the paid-through date and order reference for subscriptions. A temporary owner-issued grant alone does not enroll the recipient in automatic renewal. No schema migration or retrospective rewrite of order history. For a historical incident compare the original expiry recorded in the software.upgrade audit event with receipts and actual service dates before authorizing any correction.

Local post-fix native SQL passed 111 checks. Monthly and annual cases test refusal without payment, retained key, issuer, creation date, clamped expiry and update cutoff, exact replay and no duplicate enrollment. Run the additional installed Chromium checks with CWP_TEST_OVERLAP_BROWSER=1 on disposable Linux SQL. The ledger uses synthetic payments. Actual merchant acceptance, independent review, integration and release remain pending.
