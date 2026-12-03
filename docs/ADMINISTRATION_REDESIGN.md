# Cajun Web Pro administration redesign

## Current checkpoint — 2026-12-03

The owner-approved reference keeps CajunWebPro Studio's existing dark navy workspace, gold actions and accents, blue-gray panels, subtle borders, high-contrast text, and grouped left navigation. This work refines the existing application; it does not replace it with a generic administration template.

- Integration base: exact verified main `493eeb7c6b23ee0310d03f14e34f39bea657e41d`.
- Integration branch: `codex/admin-redesign-foundation-20261203`.
- Target: private staging `1.28.0-beta.2` after all redesign milestones are integrated and resulting main is qualified.
- Master queue: issue #157. Coordinator record: PR #340.
- Draft #433 remains separate Gate 1 work. Its licensing transition contract does not authorize a plan-switching user interface.

No live payment, provider operation, customer message, production deployment, public release, or production-data change is authorized by this project.

## Actual administration inventory

The current router recognizes 73 administration views, including nine Studio views. The permission-filtered sidebar exposes only real destinations and keeps detail/action routes behind their existing parent workflows.

| Group | Existing destinations retained |
| --- | --- |
| Overview | Overview, Notifications |
| Clients & Projects | Client workspace, Client support, Support tickets, Website deliveries, Client proposals, Workspace activity, Sales pipeline, Inquiries, Consultations |
| Website Content | Portfolio, Website services, Testimonials, Sales content, Portfolio previews, Content history |
| Hosting & Domains | Hosting offers, Hosting purchases, 20i workspace, 20i operations, Registration drafts |
| Catalog & Licensing | Service catalog, Licenses & software |
| Billing | Service agreements, Recurring billing, Payment requests, Invoice payments, Estimator prices |
| Email | My email accounts, Email notices, Email templates, Email accounts, Email delivery |
| Settings | Website settings, Administrators, Your account, Backups & restore, System health, Version & database, Authorize.net settings |
| Payment Testing | Sandbox trials, Sandbox notifications |

Do not add empty navigation entries for Pages, Media library, DNS, SSL, Refunds, Financial reports, Roles, Audit history, or Diagnostics until corresponding application functionality exists. Provider-specific operations remain inside the existing 20i workspace to avoid duplicate navigation.

Detail routes resolve to their actual parent item for breadcrumbs and active-page highlighting. This includes ticket, proposal, consultation, catalog-invoice, mailbox, template, service-agreement, website-review, and domain-renewal workflows.

## Design-system foundation

Shared administration primitives live in the existing centralized surfaces:

- `site/includes/layout/admin.php`: route/category metadata, permission-filtered navigation, breadcrumbs, page descriptions, and accessible contextual-help markup.
- `site/assets/css/admin.css`: semantic Studio tokens, panels, form sections, summaries, status/help/stepper components, navigation search, responsive behavior, and focus states.
- `site/assets/js/admin.js`: saved disclosure state, mobile focus containment, and client-side filtering of only the destinations already rendered for the current administrator.

Administration search is intentionally limited to navigation pages. It does not query clients, mail, billing records, provider data, or other private application content.

## Milestone status

| Milestone | Implemented | Queued | Blocked / gated |
| --- | --- | --- | --- |
| 1 — design foundation | Central route map, expanded parent aliases, navigation search, breadcrumbs, page descriptions, accessible help and reusable panel/wizard primitives are implemented on the branch | Complete installed desktop/tablet/mobile visual verification, exact-source proof, independent review, hosted acceptance, normal merge and resulting-main verification | No external blocker |
| 2 — software and licensing | Existing secure onboarding, product policy, recurring lifecycle, manual review/issuance, fulfillment and Adult Core six-SKU evidence retained | Add generic family/edition/offering/package-set orchestration, durable five-step product wizard and six-step license wizard without replacing authoritative catalog/products/policies/assets | Schema/auth/billing/provenance remain integration-lead owned; #433 does not supply an activated switch workflow |
| 3 — dashboard and onboarding | Current dashboard uses real database data | Compose additional real operational summaries, setup checklist and help system | Do not invent statistics or mark integrations configured from saved fields alone |
| 4 — clients and projects | Existing routes retained | Standardize list/detail/create flows and contextual help | Begins after Milestone 3 resulting-main verification |
| 5 — catalog and billing | Existing routes retained | Standardize catalog, order, invoice, payment and recurring workflows | Begins after Milestone 4 resulting-main verification |
| 6 — hosting and domains | Existing routes retained | Standardize hosting/domain/provider workflows | Live provider operations remain separately authorized |
| 7 — website content and email | Existing routes retained | Standardize content, media-related, webmail and notification workflows | Customer messages remain separately authorized |
| 8 — settings and system | Existing routes retained | Standardize staff, permissions, integrations, security, backup and update workflows | Destructive and production actions remain separately authorized |
| 9 — administration-wide QA | Existing Application acceptance retained | Complete route sweep, visual comparison, keyboard/screen-reader/contrast/responsive review and diagnostics | Requires exact integrated source |
| 10 — private beta.2 | Existing beta.1 draft and bytes remain immutable | Qualify beta.2, build/sign/verify all three packages, create a separate unpublished draft, fetch-verify it, and retain verified Actions artifacts | Owner-only staging dispatch after resulting-main acceptance |

## Acceptance matrix

Every milestone requires, in proportion to its source changes:

1. PHP lint, JavaScript/Python syntax, focused contracts, canonical build refresh and clean generated inventory.
2. Native database, authorization, CSRF, tenant-isolation and preservation tests for changed behavior.
3. Installed HTTP/Chromium acceptance with blocked external requests and original failure evidence retained. A least-privilege staff navigation/search browser scenario remains queued as post-foundation hardening; the server-rendered non-owner contract remains mandatory in this milestone.
4. Desktop `1440×1000`, tablet `1024×768`, mobile `390×844`, and narrow-mobile `320×800` overflow and interaction checks on representative real pages.
5. Exact source-composition/provenance proof and package/inventory validation.
6. Independent implementation, security/privacy and visual/accessibility review.
7. Normal merge followed by complete resulting-main verification before the next milestone.

The focused software acceptance workflow must be extended to include the finalized shared administration layout/assets. Full Application acceptance already covers all `site/**`, `tests/**`, and `tools/**` changes.

## Beta.2 release work reserved for Milestone 10

The current private staging workflow and release-set tool are intentionally bound to beta.1. Beta.2 must use a new reviewed version-bound successor and must not overwrite the beta.1 draft. The successor must derive the signed asset count, upload the fetched-and-reverified release set as a retained GitHub Actions artifact, and never include the private signing key.
