# Commercial Gate 1 | Customer visibility after an interrupted payment

Held follow-up to 1ad1e6eb and guide 668de10a. Keep this work separate from PR #467 and full Application validation 8d8717d2. Owner recovery already lists unmatched attempts. Previously the customer view ignored every revision below six and any replay without a held invoice.

My Software now reads pending and review histories for the signed-in primary customer through the original replay and authority checks. One generic notice covers interrupted attempts, without a transaction, quote reference, price, or retry action. Original verified invoice cards remain separate. Corrupt histories still fail closed. No new write, payment, license change or schema.

Local PHP lint, 45 plan contract, 30 replay, 17 transition, catalog overview and wizard contracts passed. The native checks cover both pending and uncertain attempts, a separate verified hold, no database changes and customer isolation. Browser coverage uses two independent sessions on the installed upload ZIP. Inspect the mobile warning and check the unchanged table digests before qualification. No commercial approval, live integration, deployment or release.
