# CajunWebPro 1.28.0-beta.1 staging installation and upgrade

## Fresh staging installation

1. Use only `CajunWebPro-1.28.0-beta.1-COMPLETE-UPLOAD.zip`.
2. Verify its SHA-256, package manifest and staging-set signature.
3. Extract directly into a new HTTPS staging document root.
4. Open `install.php` and complete the one-page installer with a disposable
   staging database. Do not point it at production data.
5. Confirm version `1.28.0-beta.1`, private storage, owner authentication and
   the installer-removal health check.

## Upgrade rehearsal from published 1.27.0

1. Clone the complete 1.27.0 site, database, private storage and encryption keys.
2. Verify the clone is isolated from live payment, provider and mail credentials.
3. Verify `CajunWebPro-1.28.0-beta.1-UPDATE.zip`, then extract it into the cloned
   website root. It creates `cwp-update-1.28.0-beta.1/`.
4. Sign in as the staging owner and open
   `/cwp-update-1.28.0-beta.1/owner-update.php` on that same staging origin.
5. Run **Verify and inspect** before **Apply**. Stop on customized/conflicting
   files; never delete configuration, locks, data or private storage to pass.
6. Exercise interruption/recovery/reapply, then confirm version, database plan,
   existing customers, licenses, paid-through dates, subscriptions, receipts,
   domains and private downloads are preserved.
7. Remove only the beta updater staging directory after acceptance evidence is
   retained. File recovery is not database rollback.

## Licensing staging

Create reviewed software products as private drafts, choose `once`, `month` or
`year`, set owner-approved prices/terms, publish exact assets, and use synthetic
checkout fixtures only. Manual monthly/annual licenses require a future expiry
and do not create automatic subscriptions. Follow the signed software licensing
administration guide for the Adult Core six-SKU catalog and staging licenses.
Plan switching, hard deletion and product-level end-of-support automation are
not implemented; use retirement without rewriting historical entitlements.
