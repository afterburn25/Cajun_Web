# Gate 1 | Legacy merchant binding on upgrade

The held licensing source d2013ccc097ef9112e6989bee4c26265c1cedfcb adds a nullable merchant binding. Combined validation 8cd756f836eb8da6ca81dd20f63fc00b4693ec8c with VPS db0cdfcc failed all four private beta.1 populated database jobs in [52241644487](https://github.com/afterburn25/Cajun_Web/actions/runs/52241644487). The other eleven jobs passed. The exact additive retention contract expected only the four pre-existing billing additions.

Only the beta.1 migration comparison in tests/release_127_upgrade_acceptance.py now requires a fifth new field, gateway_account_sha256, with the digest of SQL NULL on every legacy subscription. No pre-existing column may change. The shared comparator, installed application, workflow and baselines are unchanged. Never assign current merchant credentials retroactively.

The previous 74 guards passed locally. The expanded tests/release_127_upgrade_guards.py failed against the stale contract and passed 79 checks with the correction. Negative cases include absent, invented hash, empty string, literal NULL and numeric zero bindings. Revalidate the combined exact source on hosted SQL and Apache before integration. Hold for review. No merge, publication, deployment or payment operation.
