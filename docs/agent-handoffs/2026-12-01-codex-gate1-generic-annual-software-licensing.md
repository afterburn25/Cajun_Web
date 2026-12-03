# Gate 1 generic annual software licensing

## Scope and source

- Branch: `codex/gate1-annual-software-licensing-20261201`
- Base: `7a976b93cb09342ac834e45996ebd644c63f33f8`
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

The focused source contracts and pure subscription/checkout contracts pass locally. Native coverage includes persisted manual annual grants, bounded search beyond 100 products, legacy monthly/annual drift refusal without mutation, annual order-to-paid-through storage and pre-commerce catalog compatibility. Draft PR #422 proof `a21e669e` is nonqualifying: five upgrade/Apache jobs found stale 1.26.1 history-tail guards after exact 1.27.0 was appended, and installed-software found premature v3-policy enforcement before owner preparation. The combined correction preserves every pinned release identity, legacy catalog compatibility, prepared-commerce private-draft/default-policy creation and durable software identity. Portable upgrade guards pass 50 checks, exact published-archive input guards pass 36, and the complete disposable MariaDB suite passes 511 locally. A new source commit, rebound finite proof, fresh hosted exact-source acceptance, normal integration and resulting-main verification remain required.

The branch is held independently of the active PR #417 sequence. It must not be merged or used as acceptance evidence until the current coordinator confirms that doing so cannot disturb #417 resulting-main provenance.

## Follow-on plan switching

Switching among one-time, monthly and annual products requires a separate reviewed, append-only transition model. A successor must obtain and verify the target payment before changing renewable state, retain predecessor paid-through access, never silently surrender a perpetual entitlement, and route unknown gateway state to owner review. This preparation does not claim that transition workflow as complete.
