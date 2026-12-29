# Hosting offer recovery acceptance for issue 217

[Run 52488216988](https://github.com/afterburn25/Cajun_Web/actions/runs/52488216988) passed on Ubuntu, PHP 8.3, MariaDB 10.11 and Chromium. [Artifact 18131201418](https://github.com/afterburn25/Cajun_Web/actions/runs/52488216988/artifacts/18131201418) contains the original reports. Validation commit 7082905530008ba188a885703b442897cb34a74d adds only the focused workflow to [held source 7dde553e](https://github.com/afterburn25/Cajun_Web/commit/7dde553e7141185b253a820ccc38e9cfb2ca4d24). Exclude this validation branch from integration.

## Verified on the held source

| Catalog history | Native checks | HTTP checks | Native refusals with unchanged state hashes |
| --- | ---: | ---: | ---: |
| Absent | 11 | 68 | 2 |
| Empty | 21 | 72 | 11 |
| Published | 7 | 72 | 2 |
| Withdrawn | 5 | 68 | 1 |

The owner recovery flow restored files and server policy for absent and empty catalog history. Publication history prevented file-only recovery even after withdrawal. Both refused HTTP phases preserved the original journal. Each HTTP child returned without console output and the parent database state was checked after each phase. Row comparisons exclude auto-increment allocation gaps.

All 174 recovery guards passed. Verified the four child report digests, source hashes, both ZIPs and their manifests, and all 18 earlier report outcomes and counts from run 52472673129. The hosting catalog fixture, browser and recovery worker use hofc_ separately from hosting operations hoci_. The installation ZIP matched d0543e31 byte for byte. Only the encoded source commit differs in the update manifest between these builds.

## Still open

[Original run 39104617939](https://github.com/afterburn25/Cajun_Web/actions/runs/39104617939) failed when seeding isolated history. Its four database jobs passed. It provides no successful browser recovery evidence. Preserve that result.

The HTTP scenarios used a complete synthetic journal with the same source. The integration lead must verify populated upgrades from supported baselines, interruption and backup restoration, the public empty state without schema, combined Application acceptance and resulting main. The release owner must verify the authorized release downloads. Keep [issue 217](https://github.com/afterburn25/Cajun_Web/issues/217) open until those requirements are documented. Provider operations used controlled transports. No live provisioning was performed.
