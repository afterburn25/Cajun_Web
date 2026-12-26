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

Next run the unchanged diagnostic in a private Linux environment. Owner-approved catalog terms, staging HTTPS authority, Lite cPanel, Pro VPS and actual subscription sandbox acceptance are separate gates. No provider operation, payment, production deployment, external messaging or publication was performed. Status is tested locally with installation blocked, independent review pending.
