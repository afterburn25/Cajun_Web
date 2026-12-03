# CajunWebPro 1.28.0-beta.1 private staging notes

This is an owner-dispatched, unpublished collaborator-private staging build for
installation and commercial acceptance. Authorized repository collaborators can
see the draft; the public cannot. It is not a public stable release and does not
authorize production deployment, live payments, paid provisioning, provider
mutations or customer messages.

## Included

- Generic software catalog support for one-time, monthly and annual terms for
  current and future software products, without product/SKU/price hardcoding.
- Owner-created monthly and annual paid-through licenses with finite expiry.
  Manual issuance remains nonrenewing because it performs no payment operation.
- Customer checkout remains the only path that enrolls automatic monthly or
  annual renewal. Existing renewal, failure, cancellation, expiry, paid-through
  preservation and verified-payment restoration behavior is retained.
- Exact paid-order, snapshot and current-product cadence binding for new grants
  and upgrades; drift fails closed while preserving historical evidence.
- Published 1.27.0 release-file history for safe beta UPDATE inspection.

## Known limitations

- Automatic switching between one-time, monthly and annual variants is not yet
  implemented. Do not promise exchange, credit, proration or automatic
  predecessor cancellation in this beta.
- Hard deletion and automated product-level end-of-support policy are not
  implemented. Retire an offer instead; existing purchase, license, accounting,
  download and paid-through history remains durable.
- The Adult Core Lite/Pro six-SKU definitions are maintained in Adult Core and
  must be configured as six reviewed CajunWebPro software catalog variants for
  end-to-end staging checkout.
- All commercial Gates 1–10 remain subject to their recorded acceptance status.
- See the signed software licensing administration guide for generic product,
  six-SKU Adult Core and manual staging-license instructions.
- Signatures on staging artifacts authenticate only the explicitly recorded
  externally pinned staging key fingerprint; they do not authorize a public
  stable release. Verify the fingerprint against the authenticated owner-run
  summary rather than trusting only the public key bundled with the artifacts.
