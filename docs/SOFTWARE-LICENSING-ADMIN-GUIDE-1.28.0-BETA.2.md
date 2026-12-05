# Software licensing administration — 1.28.0-beta.2

## Add software

Open **Catalog & Licensing → Service catalog**, then choose **Add software**. The guided flow records:

1. Software identity and customer-facing editions.
2. Enabled one-time, monthly and annual offers with independently configurable prices.
3. Installation, activation, update, support, domain and duration rules.
4. One reviewed universal package and release instructions.
5. A final private-draft summary.

The wizard does not publish a product, charge a customer, enroll a subscription, send a message or contact a provider. Existing licenses retain the exact policy captured when issued.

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

