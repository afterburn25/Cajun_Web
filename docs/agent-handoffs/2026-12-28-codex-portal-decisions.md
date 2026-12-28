# Customer plan change decisions

Held follow-up to 37a081fb. The live quote list removes answered offers. My Software now separately replays portal decisions and pre-billing withdrawals for the signed-in primary account. No new schema, provider operation or entitlement change. Keep the customer warning and original payment records separate.

The existing license audit remains intact. A second entry in the same transaction distinguishes verified portal decisions from internal journals. Missing or mismatched entries never authorize disclosure. The history uses the existing client index in reference order. Test both engines, cross-account access, support and contact denials, stale terms, hash mismatch, withdrawal, paging and unchanged billing records. The current branch excludes held hosting work and is separate from PR #467. Repeat combined acceptance before integration.
