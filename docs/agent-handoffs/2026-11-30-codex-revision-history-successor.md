# Revision-history successor handoff — 2026-11-30

## Source and queue position

- Integration lead: Codex under issue #157 and coordinator PR #340.
- Exact verified base: `564c3d0396143ecf6faff9da694fb575e9e1a416`, tree `8228f9b749d2815c7f3ba8239c671063c0ad49b8`.
- Branch: `codex/revision-history-main564c-20261130`.
- Reviewed ten-path application donor: `9452c67f0118329f30204deb380d14dfd0cb1609`, tree `ea3d9cd9956f24ba5577cf28e7acdaeaddbc0ee7`.
- PRs #179 and #338 remain obsolete cumulative history and must not be merged or cherry-picked.
- This is the first held slice after verified UX-09, accepted UX-08, notification health, project workflow, mail, and immutable v1.27.0. Corrected manual-software policy, comparison registry, and lead pipeline remain later sequential work.

## Bounded implementation

The existing `studio_revisions` persistence, authorization, CSRF, current-hash fencing, append-only save/restore behavior, and schema remain unchanged. No migration is required.

This successor:

- replaces set-based line comparison with strict occurrence counting while preserving candidate order;
- distinguishes byte-identical content from reorder-only changes;
- retains duplicate, empty, numeric-looking, Unicode, and active-HTML bytes without PHP array-key coercion;
- adds byte-identical deployed mirrors for the canonical revision models;
- adapts persisted rows to the reviewed immutable model;
- renders concise escaped additions/removals while retaining escaped full before/after values and optimistic restore fencing;
- registers canonical mirror generation in the existing package builder and refreshes the exact installer inventory;
- qualifies both model and offline adapter/view suites on pinned PHP 8.2/8.4 images in default and no-INI modes.

The focused workflow uses an exact immutable checkout, read-only permissions, no persisted credentials, digest-pinned official PHP images, an offline non-root container with read-only source, exact build/inventory refresh, failure-preserving artifacts, and a finite mutation-tested workflow contract. A manual dispatch remains diagnostic only and is not acceptance evidence.

## Local evidence

- Touched PHP lint: pass under PHP 8.3.36.
- Revision model: 35/35 default and 35/35 no-INI, including empty-line multiplicity and Unicode bytes.
- Offline adapter/mirror/view integration: 16/16 default and 16/16 no-INI, including persisted empty-line and Unicode cases.
- Focused workflow/build/inventory contract: 72/72, including 25 negative mutations.
- Canonical refresh: 40 locked packages; 2,188 exact dependency/license files; 2,207 receiving runtime files; six pinned PHPMailer and 15 submission files.
- All ten application/test paths are byte-identical to the reviewed donor; build, inventory, workflow, handoff, and composition proof are recomposed from current main.

## Remaining gates

Before normal merge, preserve an implementation commit and add a direct proof-only successor that binds the exact base, implementation source/tree, changed paths/modes/bytes, and only the allowed proof files. Obtain independent implementation and security/provenance reviews of the exact implementation and proof. Then require fresh first-attempt exact-source hosted focused, Application, package/inventory, repository, security/privacy, and review gates. Existing native save/conflict/rollback/restore and packaged installed restore/browser coverage remain mandatory parts of Application acceptance. After normal merge, verify the resulting main before advancing the next queue slice.

No live payment, provider write, customer message, production deployment, release publication, destructive operation, SSH/support access, or live-system test is authorized by this work.
