# Cajun Web Pro 1.28.0-beta.2 installation and upgrade

Use these instructions only on an owner-controlled staging environment. Keep the website files, database, configured private storage and encryption keys in one recoverable backup set.

## New staging installation

1. Verify the detached staging signature and `SHA256SUMS.txt`.
2. Extract `CajunWebPro-1.28.0-beta.2-COMPLETE-UPLOAD.zip` directly into an empty staging web root.
3. Open `install.php` over HTTPS and complete the one-page installer.
4. Remove the installer only when the installed application instructs you to do so.
5. Confirm administration reports version `1.28.0-beta.2`.

Do not extract FULL-PROJECT into a public web root. It is a development/source archive containing repository documentation, tests, workflows and build tools.

## Existing staging installation

1. Clone the site if the source environment contains production data. Do not test the beta updater against production.
2. Back up the complete website, database, private storage and keys.
3. Verify `CajunWebPro-1.28.0-beta.2-UPDATE.zip`, then extract it into the existing web root. It creates `cwp-update-1.28.0-beta.2/` without overwriting configuration or private storage.
4. In the same-origin signed-in owner browser, open `/cwp-update-1.28.0-beta.2/owner-update.php`.
5. Select **Verify and inspect**. Stop if the starting release is unrecognized or customized files conflict.
6. Confirm the recoverable-backup statement, then apply the update. Use the retained recovery action if the file switch is interrupted.
7. Open **Settings → Version & database** and review/apply only the displayed additive database plan.
8. Verify administration, public pages, customer portal, licensed downloads and the software/license wizards.
9. Remove only the beta.2 updater staging directory after successful verification. Retain protected recovery records with the matching backup.

The file updater does not silently enable payments, imports, provider operations or customer messaging. Database rollback requires a coordinated backup restore; file recovery alone is not database rollback.

The reviewed beta.1-to-beta.2 plan advances software commerce storage from version 3 to version 4 before preparing the generic product model. It adds nullable activation/edition-rule snapshots while preserving existing products, policies, licenses, paid-through entitlements, subscriptions and private package bytes. Do not bypass or manually rewrite that ordered plan.

