# Payment review before first collection | #399 | 2026-12-27

Held licensing successor to d9d5758d. Keep separate from #467 and the running combined Application validation. Reconcile into the eventual integration candidate under #340.

The reservation transaction locks the current invoice, job and client and compares them with the order and saved catalog quote. One-time charges and subscription enrollment now refuse mismatched buyer, amount, currency, product, quantity, title, domain, cadence or request fingerprint before transport. Retry also checks the retained charge row. The original obligation remains independent of future list-price changes. Reconciliation and gateway outcomes already in flight retain their existing paths.

The six-field request predates policy snapshots (3512e4ad parent). Accept it only without policy and edition-rule keys. Preserve both current explicit and optional policy-revision request formats. The check validates internal consistency. It does not independently authenticate a database or replace external settlement evidence.

A disposable MariaDB regression failed on the earlier one-cent invoice change. The corrected native suite passed 626 checks, including 20 payment mismatch cases, both legacy paths, decline history, and the 12-month outbound schedule. Gateway transport and credentials were synthetic. Real merchant acceptance and release authorization remain outstanding.
