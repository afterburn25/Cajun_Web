# Gate 1 generic annual software licensing

## Scope and source

- Branch: `codex/gate1-annual-main0ebe-20261202`
- Verified base: `0ebe5aad92153000dbc22ca910b2301844a059fb`, tree `10123e0c89f1ead087b8fa68aa269c4132c94140`
- Base qualification: 70 terminal checks, 66 success, 4 intentional skips, 0 open/failed; Application `46930965380` passed every partition and final aggregation on attempt 1.
- Adult Core companion commit: `2f7839f9f60fb97598dd3674acdf9332e18af268`
- Commercial scope: all current and future Cajun Web Pro software catalog products may use one-time, monthly or annual billing. No product name, SKU or price is hardcoded.

## Implemented boundary

- A canonical software-product predicate covers first-class software-family records and retained legacy software prefixes.
- Owner-only software creation starts as a private draft and creates a default license policy atomically.
- Software with order, asset or license history cannot change SKU, family or billing cadence. A new cadence uses a new product variant so existing commercial records remain intact.
- Paid grants must match the product cadence. Monthly and annual owner-issued grants must be temporary and have a future paid-through expiration; they do not enroll automatic renewal.
- Invoice-backed creation and trial conversion lock the order and current product, then require exact product ID, SKU and cadence agreement with the immutable purchase snapshot. Historical drift blocks only the missing fulfillment line for owner review; already-issued entitlements are not rewritten or revoked.
- Retired products remain visible for policy/history purposes but are excluded from new customer-license choices. Existing paid fulfillment and entitlements are preserved.
- The policy and license administration lists are capped at 100 rendered results, with bounded title/SKU search so products beyond the first page remain reachable. Retired products appear only in the policy/history result set.
- Customer-consented checkout remains the only automatic-renewal enrollment path. No live payment, provider write, customer message, deployment or release action is performed by this slice.

## Validation and remaining gates

The eight changed PHP files pass syntax checks. The software administration routing/authority contract passes every assertion, and the offline commerce, subscription-period, subscription-gateway, subscription-event and signed-webhook suites pass. Native coverage includes persisted manual annual grants, bounded search beyond 100 products, legacy monthly/annual drift refusal without mutation, and annual order-to-paid-through storage; it still requires execution on hosted MySQL 8.4 and MariaDB 10.11 because Docker is unavailable in the local Windows environment. The canonical package inventory is current for the replayed source. A separate proof-only successor, corrected independent implementation/security review, hosted exact-source acceptance, normal integration and resulting-main verification remain required.

The earlier held branch and commits remain preserved as donor history. This fresh branch begins only after exact main finished its full resulting-main cohort; it must still not merge until its own proof, review and hosted gates qualify.

## Follow-on plan switching

Switching among one-time, monthly and annual products requires a separate reviewed, append-only transition model. A successor must obtain and verify the target payment before changing renewable state, retain predecessor paid-through access, never silently surrender a perpetual entitlement, and route unknown gateway state to owner review. This preparation does not claim that transition workflow as complete.
