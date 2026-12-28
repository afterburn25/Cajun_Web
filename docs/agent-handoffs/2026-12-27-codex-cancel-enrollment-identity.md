# Recurring cancellation across gateway reads

Held licensing candidate on recovery/20261227/held-recurring-consent-binding following 0718df30 for #399. Keep this outside #467 and the beta.2 publication tree.

Recheck primary account authority and lock the joined order and enrollment before admitting the cancel request. Release SQL locks before transport. Record confirmed provider outcomes, late errors and concurrent cancellations only against the original enrollment. Drift returns review and leaves the changed row untouched. No entitlement, schema or payment changes.

Isolated MariaDB with synthetic gateway transport passed 582 checks. All 33 closed cancellation cases passed with normal PHP and without ini. Native tests separately cover account disablement and version rotation during lookup, and revocation at mutation dispatch. The latter preserves the confirmed outcome.

Coordinator review, source composition verification, installed acceptance and authorized sandbox evidence remain outstanding. Revocation committed after the final admission transaction cannot recall an in-flight request. Reconcile uncertain outcomes with the merchant before retrying.

## Customer notice after packaged browser verification

With no payment settings, the original primary client saw an administrator setup instruction. The cancellation path now reports the internal exception through the existing error reference and tells the customer renewal may continue. The new 34th closed case verifies the exact notice, zero gateway calls and unchanged state. Recheck the disabled gateway in the packaged portal with separate primary and unrelated sessions. Keep merchant sandbox qualification separate.
