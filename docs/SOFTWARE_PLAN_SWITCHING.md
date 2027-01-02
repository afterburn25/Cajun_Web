# Software plan changes

## What an owner can do in staging

In Studio, open licensing and find **Software plan changes**. Use an owner session outside support mode. The customer must have an existing eligible license. Use an approved test customer and a distinct published software offer with licensing policy, terms, a positive USD price and zero setup fee.

1. Verify a current backup. Choose **Prepare plan change storage** and confirm. If you need invoice holds, use **Prepare held invoice storage** separately. The general database update screen leaves both steps to the owner.
2. Under **Prepare a new quote**, choose the customer license and target offer. Enter the approved start and overlap in UTC, access decision and amounts in USD cents. Enter zero for an adjustment only when the approved policy specifies none. For a perpetual predecessor leave overlap blank and retain access.
3. Choose **Review plan change**. Compare customer, license, product, cadence, delivery, terms, price, credit, dates and update rights. Confirm **Share reviewed quote** only for the intended customer. Sharing places the quote in My Software without sending a message. Start a fresh review if the offer or authority changes.
4. The primary customer opens **Plan change quotes** in My Software, checks the terms and records a decision. A stale offer may allow only decline. The owner can use **Withdraw quote** for an eligible unpaid quote.
5. For an eligible accepted quote with no proration, select **Review held invoice for** the quote reference. Verify the details and confirm **Place invoice on hold** once. Check **Invoices awaiting reconciliation** before repeating any action after an interrupted request.

Studio checks for a single matching primary customer acceptance receipt when displaying the review action, reviewing a quote, confirming a hold and binding a new sandbox account. An internal acceptance, missing receipt or contradictory portal decision needs review. Preserve the journal and check the original audit records. Do not reconstruct consent manually. Existing holds remain visible for reconciliation and an already bound attempt can still be investigated. Withdrawal rules and previously granted access are unchanged.

**A hold does not collect money or activate the target.** The primary customer can check **Plan change status**. If a pending or uncertain change has no held invoice yet, one warning asks the customer to contact billing before paying again. It omits internal references and amounts. Separately verified invoice cards remain available. Preserve current billing and access until independently verified settlement and an authorized cutover exist.

During reconciliation, compare **Original quote** on the held invoice in Studio and My Software. Both views read the recorded agreement. For a recurring predecessor, check the paid-through and overlap dates in UTC and whether access continues after overlap. For a perpetual predecessor, confirm the retention statement. These are historical terms. Check the current license, renewal and payment records separately before acting. If the records disagree, keep the hold and escalate for review.

## Recovery and reporting

| Observation | Owner action |
| --- | --- |
| Plan changes awaiting invoice verification | Record the customer number, quote reference, revision and reported state. Check original storage and attempt history. Missing invoice storage or a missing match cannot establish whether funds moved. Preserve the records and do not recreate a missing invoice. |
| Invoice present but verification fails | Keep the original hold. Compare the journal, invoice and audit records against the verified backup before any repair. |
| Outcome uncertain | Where available, use **Mark payment for review** with the actual reason. This cannot be undone on this screen. Escalate for independent reconciliation. Never retry on the assumption that an interrupted request failed. |
| Sandbox account or attempt changed | Preserve the original binding. A different merchant account or revision cannot stand in for the original one. |
| Sandbox settlement matches | Retain the redacted audit evidence. No live payment, renewal, cancellation, license grant or account change follows from this observation. |

For authorized sandbox reporting only, use HTTPS. Configure and authenticate an Authorize.net sandbox account in Payments and select sandbox mode for software. The server needs the sandbox API login ID and transaction key in the configured gateway. Never paste credentials into a quote, audit entry or ticket. The original owner must verify the account and attempt before choosing **Bind sandbox account**. This permanently restricts that attempt to sandbox reporting. **Check sandbox settlement** reads reports for an existing sandbox transaction ID. It cannot submit a transaction. Stop and review any mismatch.

## Customer decision history

In **My Software**, the primary customer can review **Plan change decisions** in quote reference order, five per page. The record shows the license, target SKU and UTC decision time. An accepted quote withdrawn before billing also shows when it was withdrawn. Declining a quote leaves the current license in place. These receipts have no payment controls.

The portal records a separate entry with each new verified customer decision. A receipt requires that entry and an intact matching decision history. Internal quotes, unanswered withdrawals, older decisions without this entry and records whose audit evidence has expired stay hidden. A later change to the catalog does not erase a verified decision. Once billing starts, consult **Plan change status** or contact billing before making another payment. Absence of a receipt is never evidence of payment or cancellation.

## Rules for integration

The quote binds the customer and original license, product, SKU, cadence, paid-through time and perpetual rights. It also binds target identity, pricing, currency, policy revision, effective time, overlap, proration, charge, credit, access decision and policy digest. The canonical quote hash is independent of input field order. Reject extra or unknown fields. Preserve the original consent and every attributed transition.

## Safety invariants

- A one-time predecessor is perpetual. It remains retained and cannot acquire an invented paid-through cutoff.
- A recurring predecessor retains at least all already-paid time. Its overlap cannot end before either paid-through or the target effective instant.
- Proration labels and monetary values must agree exactly. No default policy is inferred.
- Only the matching client may accept or decline the exact quote hash.
- Payment cannot begin before exact consent. A paid, refused or unknown result needs a SHA-256 evidence identity and an attributed actor.
- An unknown payment result enters review and cannot silently retry or apply. Independent readback may confirm payment or return the quote to accepted state for a deliberate new attempt.
- Cutover requires verified target payment, execution evidence and the agreed effective instant.
- Every recorded transition is monotonic and append-only in the in-memory history.

These rules describe the transition contract. The owner screen records sandbox observations separately from payment transitions. A matching observation alone never authorizes cutover.

## Commercial Gate 1 remains open

- The owner must approve the effective-date, overlap, proration, credit, cancellation and perpetual-rights policies and their versions.
- Verify durable history and concurrent decisions on the exact integrated installation. Verify both optional setups, upgrades, interrupted requests and recovery.
- Bind actual payment attempts and independent gateway outcomes to the consented quote. Require authorized merchant staging evidence for payment, refusal, uncertainty and reconciliation.
- Verify atomic target entitlement, predecessor preservation, intended renewal changes and rollback. Test owner and primary-customer views of pending, review and terminal outcomes.
- Require independent review, installed browser, database, privacy, security, package, upgrade and hosted acceptance on the final integration source, then verify resulting main.

Retire products without destroying their history. Hard deletion and automated product end-of-support remain separate requirements.

This guide carries forward the [original transition contract](https://github.com/afterburn25/Cajun_Web/blob/d9cc22e95e1362b3aca151d76674b1e99a0f9fca/docs/SOFTWARE_PLAN_SWITCHING.md) and describes the held implementation including the customer warning added after 1ad1e6eb. It does not assert a published release.
