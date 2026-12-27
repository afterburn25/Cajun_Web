# Recurring software quote and predecessor review

Held validation only. This work starts at ee4fb71b on the 6c38ba5b candidate. It carries the billing and test changes from 5851e9b7, with the installer inventory generated from the resulting source. No change to the beta.2 candidate or main is requested here.

## Why a fresh quote is required

The previous payment review detected a different subscription when using an existing review hash, but a new review could be prepared under the old consent. On a paid recurring predecessor, store the history digest in the exact quote that the primary customer accepts. Include the retained merchant account, gateway subscription, order snapshot, original license, paid-through, receipts and ledger identities. Compare the stored source again at consent and payment admission. The client does not supply merchant or payment history fields. The portal does not need access to private gateway credentials to do this.

Existing legacy journal entries retain their original representation for replay and withdrawal. An old recurring quote without a history digest cannot pass the current consent or payment check. Leave any pending payment in reconciliation. Never recreate a pending payment or cancel a subscription to clear a quote mismatch.

Unassigned reversals and disputes are checked by transaction and paid invoice as well as by original subscription. This applies to recovery of an older unbound account and to recurring plan changes. A changed merchant, missing binding, replaced subscription ID or uncertain receipt requires review. Keep the last verified access and billing terms unchanged.

## Evidence and limitations

Local tests passed 38 contract, 30 replay, 17 transition and 575 native commerce checks. The Windows plan setup run exercised the new refusals before private storage correctly rejected non-POSIX permissions. Hosted Linux evidence is required for the complete setup suite. The independent recovery branch 5851e9b7 has separate Debian UPDATE evidence. Do not transfer that evidence to the combined candidate.

These checks bind stored predecessor evidence only. They do not authenticate a new payment, certify the current live merchant, terminate billing or deliver successor access. Real merchant acceptance, supported cutover, independently verified recovery and owner-approved terms remain mandatory. No provider or payment operation, public release or deployment is authorized by this handoff.
