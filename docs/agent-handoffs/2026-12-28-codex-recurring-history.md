# Issue 399 | Saved recurring purchase and ledger history

Held follow-up to a09a3247. Recurring switch quotes and original merchant recovery
revalidate the retained purchase against the first invoice. Renewal checks the
original gateway ledger invoice hash before inserting a new invoice. These checks
use the original purchase terms and preserve existing payment review and hold rules.

Before correction, a changed request hash could be quoted and altered invoice
instructions did not stop renewal. The disposable switch setup and commerce suites
exercise those cases, unit price and domain changes, changed ledger evidence and
refused merchant linking. Run the complete suites on isolated Linux databases.
Windows cannot complete the existing 0600 private storage check. Preserve that guard.

These checks do not authorize plan cutover, new collections, merchant reassignment
or external operations. Reconcile inconsistent records against retained order,
invoice and merchant evidence before retrying. Do not regenerate historic hashes.
