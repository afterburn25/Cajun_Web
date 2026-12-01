# Cloud-init diagnostic successor

## Preserved failure

PR #413 run `46589622575`, attempt 1, failed before product admission on
Ubuntu 24.04 image `20261122.23.1`. `cloud-init status --wait --format=json`
returned code 2 with 2,320 stdout bytes (SHA-256
`f6b473f4f3de7d74e820cef2c9cc7f24ed3b8a074eb395d540259c7284a429c2`)
and empty stderr. Artifact `15458262840` preserves the exact rejected receipt.

The receipt intentionally retained no raw unadmitted status. It therefore does
not prove whether the allocation exposed the previously reviewed Azure IMDS
warning, a missing terminal `stage` field, or an unknown warning. The failed run
must not be retried or treated as acceptance evidence.

## Bounded change

This successor adds diagnostics only. It does not change
`cloud_init_state_allowed()`, mirror selection, APT source normalization,
keyring checks, signed Release verification, package installation, workflow
commands, or product behavior.

For a strictly parsed cloud-init object, the failure receipt records fixed-field
presence, JSON types, counts, UTF-8 lengths, SHA-256 fingerprints, and exact-match
booleans for the already reviewed terminal values. It retains at most 16 error
fingerprints, 16 severity buckets, and 32 recoverable-message fingerprints in
total. Unknown field names and arbitrary values are represented only by bounded
counts and hashes. The serialized structured summary is capped at 16 KiB with a
fixed-size fallback. Raw messages, URLs, unknown field names, VM identifiers,
and arbitrary values are never copied into the receipt.

Diagnostic hashes are evidence only. They are not accepted as authorization,
are not read from a prior receipt, and do not alter the current in-memory
admission decision.

## Local verification

- Python syntax passes for the preparation script and its contract.
- `tests/account_notification_workflow_contract.py` passes 179 checks on
  Windows; root-owned executable fixtures remain mandatory on hosted Linux.
- New negative coverage distinguishes the reviewed warning from an unknown
  warning, caps adversarial unknown fields/severities/messages, refuses the
  stage-free shape, and verifies that the raw warning is absent from the
  diagnostic.

## Remaining gates

Obtain independent implementation and security/privacy/provenance review,
compose an exact source-proof successor, and run a fresh natural attempt-1
hosted cohort. If the state recurs, classify only the newly preserved sanitized
shape and prepare a separate reviewed compatibility decision. Do not accept an
unknown state, weaken signed package verification, or rerun the preserved
failed job.
