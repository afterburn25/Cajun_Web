# Software licensing administration — 1.28.0-beta.2

## Add software

Open **Catalog & Licensing → Service catalog**, then choose **Add software**. The guided flow records:

1. Software identity and customer-facing editions.
2. Enabled one-time, monthly and annual offers with independently configurable prices.
3. Installation, activation, update, support, domain and duration rules.
4. One reviewed universal package and release instructions.
5. A final private-draft summary.

The wizard does not publish a product, charge a customer, enroll a subscription, send a message or contact a provider. Existing licenses retain the exact policy captured when issued.

## Adult Core beta.13 six-product staging catalog

This staging guide is compatible with Adult Core source
`5dafcd18338834df111402b6d7475c6cb287b8f3` (version `1.0.0-beta.13`).
Use the owner-only Adult Core private staging release reserved as
`v1.0.0-beta.13-private-staging-5dafcd183388`. Its universal full-install
archive is `adult-core-1.0.0-beta.13.zip`, SHA-256
`4f9125748535985ddcb1ed12ee8f63bf1e83a4ed2dad7b2cc68f60a0c2b1598b`.
Verify that checksum and the Adult Core signed release-set before attaching the
archive to Cajun Web Pro. The upgrade archive is not a separately licensed
product asset.

Run **Add software** once. Set the software name to **Adult Core**, add the
**Lite** and **Pro** editions, enable the one-time, monthly and annual offers
for both editions, and upload the exact universal full-install archive once.
The generic wizard creates one software group, two editions, six catalog
offers and one group-level release automatically shared by every offer. Review
the six generated SKUs before completing that single wizard run:

| Exact SKU | Edition | Billing term | Package |
|---|---|---|---|
| `SOFTWARE-ADULT-CORE-LITE` | Lite | One time | Universal full-install archive |
| `SOFTWARE-ADULT-CORE-LITE-MONTH` | Lite | Monthly | Same universal full-install archive |
| `SOFTWARE-ADULT-CORE-LITE-YEAR` | Lite | Annual | Same universal full-install archive |
| `SOFTWARE-ADULT-CORE-PRO` | Pro | One time | Same universal full-install archive |
| `SOFTWARE-ADULT-CORE-PRO-MONTH` | Pro | Monthly | Same universal full-install archive |
| `SOFTWARE-ADULT-CORE-PRO-YEAR` | Pro | Annual | Same universal full-install archive |

Keep all six products private drafts until their prices, terms, installation
limits, update entitlements and support dates are entered and reviewed. Do not
copy prices from another product, invent prices in code or documentation, or
add Adult Core-specific issuer logic. The wizard creates one owner-private
group release from the uploaded archive; do not upload six archives or create
six release records manually. Confirm every offer resolves to that same
release identity and SHA-256, and that each unique SKU uses the expected
`once`, `month` or `year` term before publication.

For staging acceptance, issue a separate controlled test key for every SKU and
registered disposable domain. Verify that the same archive installs under each
correct grant, refuses a different SKU/domain, preserves Lite/Pro and billing
term identity, and honors expiration, cancellation and restored paid-through
authority. These checks do not authorize live payments, production catalog
publication or customer messages. Automatic switching between existing plans
remains an explicitly unfinished commercial Gate 1 requirement.

## Issue a license

Open **Catalog & Licensing → Licenses & software**, then choose **Create license**.

1. Select the generic software family and edition.
2. Select its one-time, monthly or annual offer.
3. Choose standard, trial, temporary paid-through or owner-only internal staging master.
4. Select an active customer or create one inline. Inline creation makes an active record only; it creates no login or invitation and sends no message.
5. Enter the required domain and expiration, or the controlled master-key purpose.
6. Review the exact current product, customer, policy and approved release before issuing.

Monthly and annual manual customer keys must be temporary and have a finite paid-through expiration. Manual issuance never creates automatic renewal. Customer-authorized checkout is the only automatic-renewal enrollment path.

## Staging and internal master keys

Internal staging masters are owner-only, product-specific controlled-test keys. Record a precise QA purpose and store the key in the approved staging secret location. Never place it in a customer portal, package, email or public document.

## Preservation and retirement

Retire a product to stop new sales while preserving orders, licenses and audit history. Do not delete a used product. Existing customer entitlements, package history and update cutoffs remain attached to their captured policy. Automatic plan switching and automated product-level end-of-support actions are not available in this beta.
