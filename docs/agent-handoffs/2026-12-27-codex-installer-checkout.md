# Installer verification before new software payments | #399

Keep this change separate from #467 and the ongoing Application run. Applies to normalized offers using a shared full installer. The portal checks publication, product identity and size. New orders and payment reservations also check SHA-256 under transaction locks. Files must remain in approved private storage. No private path enters the order.

When checkout pauses, inspect the original invoice, product, edition rules, release and full ZIP. Restore only the original approved bytes and publication if appropriate. A different installer or an older normalized invoice without a package snapshot needs a fresh order after billing reconciles the old invoice and confirms no unresolved payment. Never rewrite a saved snapshot to resume checkout. Existing paid licenses, renewals and reconciliation retain their prior paths.

Use tests/software_product_model_native.php and tests/software_commerce_native.php with their respective disposable CI databases. These tests do not prove external gateway, issuer or hosting acceptance.
