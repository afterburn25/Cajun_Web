# Software plan switching — fail-closed transition contract

## Current scope

`CajunWebPro\Foundation\Software\PlanSwitch` is the policy-neutral state machine for a future customer-visible switch between distinct software catalog variants. It does not select a commercial policy and does not perform a gateway call, database write, recurring-subscription mutation, license change, entitlement cutover, customer message or live operation.

An owner-prepared quote must bind all of the following before customer consent:

- the exact predecessor license, product, SKU, cadence, paid-through instant and perpetual status;
- the exact target product, SKU, cadence, policy revision, price and currency;
- the owner-selected effective instant, overlap, proration mode, charge, credit and policy digest; and
- whether predecessor access is retained.

The quote hash uses a fixed schema order. Reordering PHP input fields cannot change the identity of an otherwise identical quote. Unknown or extra fields are refused.

## Safety invariants

- A one-time predecessor is perpetual. It remains retained and cannot acquire an invented paid-through cutoff.
- A recurring predecessor retains at least all already-paid time. Its overlap cannot end before either paid-through or the target effective instant.
- Proration labels and monetary values must agree exactly; no default policy is inferred.
- Only the matching client may accept or decline the exact quote hash.
- Payment cannot begin before exact consent. A paid, refused or unknown result needs a SHA-256 evidence identity and an attributed actor.
- An unknown payment result enters review and cannot silently retry or apply. Independent readback may confirm payment or return the quote to accepted state for a deliberate new attempt.
- Cutover requires verified target payment, execution evidence and the agreed effective instant.
- Every recorded transition is monotonic and append-only in the in-memory history.

## Persistence replay boundary

The versioned snapshot records the immutable quote, quote hash, event sequence, state and revision (the initial quote is revision one). Restore validates the independently supplied expected identity, client, revision and quote hash, reconstructs state by replaying every permitted transition, and rejects malformed, inconsistent or truncated histories. Consent and evidence projections are derived, not trusted as separate mutable fields. Object key order is immaterial; event order is not.

This is an in-memory persistence contract, not database storage or cryptographic authentication. The expected values must originate in an authorized locked database record. A future repository must use transactional compare-and-swap revision checks and append-only events, enforce one active switch per predecessor, and authenticate gateway evidence independently; callers must never supply their own expected revision or trust an unverified evidence digest. Restore must not call a gateway or change entitlements. No SQL schema, gateway coordinator or UI is included in this slice.

## Required work before activation

This foundation is not an activated switching feature. Gate 1 remains open until all of the following exist and qualify:

1. The owner approves the actual effective-date, overlap, proration and credit policy and its versioning rules.
2. Additive durable storage preserves quotes, consent, attempts, payment/reconciliation evidence and transition history under transaction and concurrency controls.
3. The gateway coordinator binds each payment attempt to the exact quote and implements independent readback for uncertain outcomes.
4. The entitlement coordinator atomically grants the target, preserves all predecessor rights, updates only the intended renewable state and proves rollback/recovery behavior.
5. Owner and client interfaces expose the complete quote and honest pending/review/terminal states without implying completion early.
6. Supported native-database, installed HTTP/browser, package, upgrade, security/privacy and first-attempt hosted acceptance all pass on the exact source, followed by resulting-main verification.

Retirement remains the safe catalog boundary. Hard deletion and automated product-level end-of-support are separate unfinished Gate 1 requirements.
