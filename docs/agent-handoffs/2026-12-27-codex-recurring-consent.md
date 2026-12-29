# Recurring software quote and predecessor review

Held validation only. This work starts at ee4fb71b on the 6c38ba5b candidate. It carries the billing and test changes from 5851e9b7, with the installer inventory generated from the resulting source. No change to the beta.2 candidate or main is requested here.

## Why a fresh quote is required

The previous payment review detected a different subscription when using an existing review hash, but a new review could be prepared under the old consent. On a paid recurring predecessor, store the history digest in the exact quote that the primary customer accepts. Include the retained merchant account, gateway subscription, order snapshot, original license, paid-through, receipts and ledger identities. Compare the stored source again at consent and payment admission. The client does not supply merchant or payment history fields. The portal does not need access to private gateway credentials to do this.

Existing legacy journal entries retain their original representation for replay and withdrawal. An old recurring quote without a history digest cannot pass the current consent or payment check. Leave any pending payment in reconciliation. Never recreate a pending payment or cancel a subscription to clear a quote mismatch.

Unassigned reversals and disputes are checked by transaction and paid invoice as well as by original subscription. This applies to recovery of an older unbound account and to recurring plan changes. A changed merchant, missing binding, replaced subscription ID or uncertain receipt requires review. Keep the last verified access and billing terms unchanged.

## Evidence and limitations

Local tests passed 38 contract, 30 replay, 17 transition and 575 native commerce checks. The Windows plan setup run exercised the new refusals before private storage correctly rejected non-POSIX permissions. Hosted Linux evidence is required for the complete setup suite. The independent recovery branch 5851e9b7 has separate Debian UPDATE evidence. Do not transfer that evidence to the combined candidate.

These checks bind stored predecessor evidence only. They do not authenticate a new payment, certify the current live merchant, terminate billing or deliver successor access. Real merchant acceptance, supported cutover, independently verified recovery and owner-approved terms remain mandatory. No provider or payment operation, public release or deployment is authorized by this handoff.

## Held payment review

The original reserving owner can select a controlled reason under Invoices awaiting reconciliation and mark one exact held attempt for review. The controller requires confirmation. The transaction verifies the customer, quote, attempt, invoice document, revision, current owner and nonpayable state. Review is a one-way transition to an unknown outcome. Its audit and journal evidence are committed together. It cannot settle or retry a payment, stop billing, issue an entitlement or change the source subscription. Preserve the original invoice, reconcile it with independent merchant records and keep inconclusive or conflicting outcomes on hold.

Merchant reporting checks the exact held record and sandbox configuration again before looking up the transaction after merchant authentication. Revocation or a changed authenticated revision must stop the second call. Reporting remains read-only apart from redacted audit evidence.

A disposable local Chromium check used native setup data through the held invoice step, signed in through the administrator UI and escalated one of two invoices. Its controlled reason survived reload and only the selected action disappeared. Verify the packaged screen and the complete hosted suite independently.

## Primary customer payment status

The Software page shows held plan changes separately from quotes awaiting a decision. It checks the primary customer session in the same transaction as the journal and invoice replay. Each card shows the original amount and quote reference. Later catalog edits cannot substitute a new price. Contact and support sessions cannot read these cards. Owner reasons, gateway details and internal identifiers stay private. The cards never offer payment, retry or activation.

Check the page with two primary clients and an owner in separate sessions. Mark one hold for review and reload both clients. Only the matching account should see the warning. Keep the original invoice on hold. An unpaid resolution must remove that warning without enabling another charge. The setup suite uses a synthetic resolution to verify this final state. Merchant settlement and switching access still require separate acceptance.
