# Manual license review integrity | #399 | 2026-12-27

Held licensing branch following 41762a9f. Keep separate from #467 and beta.2 pending coordination under #340.

The Studio controller consumes a confirmed review before revalidation. The licenses view identifies the recipient and package. The grant service rechecks account identity, credential revision, private ZIP size and SHA-256 at review and during issuance. The installer inventory tracks the three runtime changes. Only fixed corrective messages are disclosed for these failures.

Local PHP lint, admin routing, wizard contract (46) and software commerce native (599) passed. Chromium exercised the CWP admin over HTTP with disposable MariaDB. Changes to email, credential revision and same-length ZIP bytes each prevented issuance. Fresh Lite and Pro grants for once, month and year persisted with expected expiry and no automatic billing or notices.

All six entries were synthetic CWP catalog records using a fixture ZIP. No real installer, provider, staging issuance, live customer, release or commercial approval was involved. Still requires isolated issuer and installer validation, owner pricing and terms, integrated acceptance and review.
