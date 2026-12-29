# Held invoice reconciliation for original license rights

[Source 57636664](https://github.com/afterburn25/Cajun_Web/commit/576366641bb1eb1af737021fff8cf8a9bcd21bbc) follows bfb36dd9. It shows the original access terms in Studio and My Software using the same replayed plan change. No schema, charge, renewal, entitlement or cutover behavior changed.

[Hosted acceptance 52477454837](https://github.com/afterburn25/Cajun_Web/actions/runs/52477454837) used workflow-only child 0f626cb8 with checkout pinned to 57636664. Keep the validation branch separate. Verified artifacts 18127350150 (MySQL 8.4.13) and 18126209205 (MariaDB 10.11.19) against 36 source hashes including every changed file and both package hashes. Each engine passed 158 product checks, 660 commerce checks, 473 preparation checks and 52 storage checks. Installed browser tests covered both roles and three policies, including distinct paid-through and overlap dates. See owner-schedule-390.png and client-schedule-390.png inside each artifact.

The 1.28.0-beta.2 installation ZIP SHA-256 was 519fa31b4c6fa390796559595a719c3548b7a50e3d3d1e23b0d33192e9f732ab. This source follows the upgrade matrix on bfb36dd9 and the validation branch for Application run 52475661460. Requalify the integrated source before release.

Keep #399 open. The owner must approve policies and supply authorized sandbox access. The integration lead must independently verify settlement, prevent concurrent billing, demonstrate entitlement cutover and rollback, and verify the signed installer on approved hosts. Displaying the accepted terms provides no authority to execute them.
