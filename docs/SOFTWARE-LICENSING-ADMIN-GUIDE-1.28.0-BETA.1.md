# CajunWebPro 1.28.0-beta.1 software licensing administration

This guide is for an isolated staging installation. It does not authorize live
payments, production customer changes, provider operations, customer messages
or deployment. Back up the staging database, private storage and encryption
keys before changing catalog or license records.

## Generic software product setup

1. Sign in as the owner and prepare the software-licensing database from the
   licensing administration page if it is not already prepared.
2. Create each software offer as a **Software** product. New software products,
   including products converted from another family, must begin as private
   drafts and receive a default licensing policy in the same transaction.
3. Choose the immutable billing cadence: **One time** (`once`), **Monthly**
   (`month`) or **Annual** (`year`). Use a separate SKU for every cadence.
4. Enter the owner-approved price, public terms and other catalog details. The
   application has no hardcoded software price, product name or SKU.
5. Review the generated policy and configure update-entitlement months,
   installation limit and any dependency SKU. Publish only after package,
   policy, price and terms have been reviewed.
6. Upload and inspect one canonical ZIP, then publish immutable asset records
   for the appropriate product SKUs. Multiple variants may reference identical
   package bytes, version, SHA-256 and size; customer authorization remains
   bound to the exact purchased SKU.

Once a product has commercial history, its SKU, software identity and billing
cadence cannot be rewritten. Retire it and create a new variant instead.
Retirement blocks new sales and new customer manual/direct grants while retaining
paid orders, accounting, licenses, installations, subscriptions, releases,
downloads and paid-through renewal evidence. An owner-only, product-bound,
purpose-recorded internal master remains available for controlled recovery and
staging; it is not a customer entitlement or sale. Hard deletion and
product-level end-of-support automation are not available in this beta.

## Adult Core 1.0.0-beta.1 six-product staging catalog

Create exactly these six generic software products; do not seed or infer prices:

| SKU | Cadence | Package |
|---|---|---|
| `SOFTWARE-ADULT-CORE-LITE` | One time | Universal Adult Core full-install ZIP |
| `SOFTWARE-ADULT-CORE-LITE-MONTH` | Monthly | Same universal full-install ZIP |
| `SOFTWARE-ADULT-CORE-LITE-YEAR` | Annual | Same universal full-install ZIP |
| `SOFTWARE-ADULT-CORE-PRO` | One time | Same universal full-install ZIP |
| `SOFTWARE-ADULT-CORE-PRO-MONTH` | Monthly | Same universal full-install ZIP |
| `SOFTWARE-ADULT-CORE-PRO-YEAR` | Annual | Same universal full-install ZIP |

The Adult Core source qualified for this coordinated staging release is exact
commit `0ec191a5e000bf64c9d8f61022ecfc16412d834b`. Obtain the universal package
from its verified unpublished `1.0.0-beta.1` release, verify its signed release
set and SHA-256, and use that same exact package identity for all six asset rows.
Do not create six installation packages and do not add Adult Core-specific
issuer code.

Before checkout testing, verify that all six asset rows have identical version,
path, SHA-256 and byte size. Then verify that each staging license can obtain its
own exact-SKU asset and that a key for another SKU, customer or domain is denied.

## Issuing staging licenses

- **Standard:** use for a non-expiring one-time entitlement after owner review.
- **Trial:** supply the permitted trial domain and finite expiry.
- **Temporary:** supply a future paid-through expiry. Manual monthly and annual
  licenses must use this finite form.
- **Internal master:** owner-only, product-bound and purpose-recorded; use only
  for controlled internal staging, never as a substitute for customer evidence.

Select the customer and exact product SKU, set the licensed domain and review
the installation/update policy before saving. Manual issuance performs no
charge and creates no automatic-renewal agreement. Automatic monthly or annual
renewal is created only by the customer-consented checkout path and becomes an
entitlement only after exact verified payment and fulfillment evidence.

Exercise checkout with synthetic/sandbox fixtures only. Verify initial payment,
renewal, expiry, payment failure/suspension, cancellation, paid-through access
and restoration without using a real merchant transaction. Preserve every
failure and receipt for commercial acceptance.

## Unfinished Gate 1 behavior

Automatic switching among one-time, monthly and annual products is deliberately
unavailable. A safe switch still requires an owner-approved policy for effective
date, overlap, proration and credit plus separately reviewed transactional and
gateway implementation. This beta must not promise a switch, surrender a
perpetual entitlement, cancel a predecessor, or rewrite paid-through history.

Hard deletion is also unavailable because revision, audit, purchase, policy,
license and accounting history must remain durable. Use retirement. Automated
product-level end-of-support is not implemented; existing per-license
`updates_until` entitlements must not be shortened retroactively.
