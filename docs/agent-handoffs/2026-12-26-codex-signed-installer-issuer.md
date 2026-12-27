# Signed Adult Core installer and Cajun Web Pro issuer, 26 December 2026

Branch codex/gate1-signed-installer-issuer-20261226 is isolated from the reviewed [integration PR #442](https://github.com/afterburn25/Cajun_Web/pull/442) at c356c9312eddb01a7b5139f758321e4386b4ca6e. This [Gate 1](https://github.com/afterburn25/Cajun_Web/issues/399) diagnostic is for a disposable private test workstation. Never use an existing database or a public Actions job for the private draft.

## What it verifies

The Python driver stages only regular files read from the recorded Git blobs. It compares every installer member to that same source, avoiding ignored files and untracked links. It verifies the exact Adult Core beta.13 sources, trusted public-key fingerprint and signed release set from [private staging run 47671695638](https://github.com/afterburn25/Adult_Core/actions/runs/47671695638). It compares the supplied CWP COMPLETE-UPLOAD package to the reviewed source and its exact vendor exclusions. It creates a fresh loopback MariaDB instance with separate databases and a temporary PHP server. Six unpriced draft offers and one shared signed package are seeded as a private fixture. Actual owner review and issue forms create six independent keys. Their confirmation disappears on reload. Four recurring grants must be finite and no subscriptions may exist.

The PHP driver uses the signed package's actual installer and resolver with a loopback HTTP transport to the installed CWP validation handler. It checks the six distinct product results and a wrong domain. It respects the real rate limit by spacing grants. A successful installation must persist the right edition, term, SQL state, signed configuration and installation cleanup. The diagnostic records a storage rejection separately from the issuer result and exits unsuccessfully if even one installation fails.

## Private execution

Use an unprivileged Linux account, Python with requests and Beautiful Soup, PHP 8.3 with cURL, ZIP, PDO MySQL, OpenSSL, Fileinfo and mbstring, MariaDB 10.11 tools and FFmpeg for the local Pro demo. Ports 8091 and 8787 must be free on loopback. Use a clean checkout of Adult Core 5dafcd18338834df111402b6d7475c6cb287b8f3 and the complete, owner-authorized private draft saved outside public directories. Prepare the CWP package from the exact source under test using its ordinary builder. Verify its digest separately.

```text
python3 -B tests/adult_core_issuer_acceptance.py --adult-source AC_CHECKOUT --draft PRIVATE_DRAFT --mariadb-bin MARIADB_BIN --cwp-package COMPLETE_UPLOAD_ZIP --issuer-commit CWP_COMMIT --issuer-package-sha256 CWP_ARCHIVE_SHA256
```

Supply the actual paths and reviewed digests locally. Do not upload release assets, synthetic keys or generated configuration. The tool creates and disposes of its own databases. Its Pro demo is a local capability fixture.

## Evidence and next actions

On Windows PHP 8.3.36 and disposable MariaDB 10.11.19, the local CWP COMPLETE-UPLOAD package SHA-256 57cfd5989afb8126dc30fa5cdebafb14ba5dc1f77f72d75b77d728dcdeb7b2d1 and the signed Adult Core archive SHA-256 4f9125748535985ddcb1ed12ee8f63bf1e83a4ed2dad7b2cc68f60a0c2b1598b yielded six correct grants and 36 denials. The private file protection guard stopped installation before table creation on all six. The diagnostic therefore failed overall.

The original diagnostic was subsequently repeated on Debian as recorded below. Owner-approved catalog terms, staging HTTPS authority, Lite cPanel, Pro VPS and actual subscription sandbox acceptance are separate gates. No provider operation, payment, production deployment, external messaging or publication was performed. The initial Windows test did not establish the cause of the rejection.

## Manual grant expiry follow-up, 27 December 2026

This branch carries the private diagnostic only. For the [PR #467](https://github.com/afterburn25/Cajun_Web/pull/467) run, start with a clean disposable CWP worktree at efc8da6d9968ae289299b54e9029976c649f05fa. Copy only tests/adult_core_issuer_acceptance.py and tests/adult_core_issuer_probe.php from this branch into that worktree. Run the private command above there with the same exact issuer commit and its independently verified COMPLETE-UPLOAD digest. The issuer on this test branch predates that package. Never substitute it for the selected revision.

The driver issues four temporary keys with a common UTC deadline nine to ten minutes ahead and two standard keys. Allow at least ten minutes after issuance. It checks distinct keys, the exact saved UTC timestamps and unlinked non-master grants. After real time passes, it requires an explicit HTTP 200 denial on each temporary key and continued authorization on both perpetual keys. Neither the clock nor the stored expirations are changed. It checks for zero orders, charges, charge attempts, subscriptions and subscription receipts at issuance and after revalidation. An unavailable issuer or rate limit fails the test.

The installed loopback issuer passed all six SKU lookups, 36 negative controls, four post-expiry denials and two perpetual rechecks. No software billing rows appeared. All six private-file checks on Windows prevented installation with zero tables created. The overall test returned failure as required. Gate 1 remains open pending actual hosting, approved catalog and sandbox acceptance. No private artifacts belong in this public repository.

## Debian comparison, 27 December 2026

Use the same PR #467 checkout procedure above. The unsigned CWP test upload SHA-256 was 6bf31ea3673efae5686843071bd0dd83e48736a45d1ace7c3c468d71dfdae12c. Both trials used the same signed beta.13 ZIP on isolated Debian 13 with PHP 8.4.29 and MariaDB 11.8.9.

The unmodified 0a435d9a driver reproduced the failure on Linux. All six extracted sites lacked storage/ and created zero tables. The installer returned HTTP 200 but displayed no setup form. Creating only the missing private directory enabled the form. The original rejection cannot be attributed solely to Windows. The updated probe distinguishes the missing lock directory from other permissions failures. Always record the default fresh extraction result separately.

For the operator-prepared trial append `--prepare-storage --expiry-minutes 20`. This optional mode requires a non-root POSIX user and creates a new 0700 storage directory inside each disposable extraction. Existing paths and symlinks fail. The default stays unprepared with a ten-minute window. The configurable 10-30 minute window accommodates emulated hosts without bypassing wall-clock expiration or request throttling.

The signed beta.14 fresh extraction also displayed no wizard in Chromium. [Adult Core PR #411](https://github.com/afterburn25/Adult_Core/pull/411) supplies an explicit browser action for a future build. Its local browser test reached setup after the action and after reload. Neither draft was changed.

The prepared Debian trial passed. The six distinct Lite and Pro grants installed from one archive with five tables per site and 36 negative controls. An independent local database reopen verified each administrator password hash, site name, edition and two migration rows. All six license and installation-state files were mode 0600. The fresh and prepared trials each denied four expired temporary grants and retained both perpetual authorizations without billing rows. Existing directories and symlinks failed the preparation check.

This is local evidence using a loopback issuer and a demo Pro service. The fresh signed archives still require operator preparation. Gate 1 remains open for approved prices and terms, real staging TLS, hosting, renewal, cancellation, plan switching and independent review.
