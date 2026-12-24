"""Exercise the composition boundary by mutating real disposable source files."""
from pathlib import Path
import argparse
import ast
import copy
import hashlib
import importlib.util
import io
import json
import os
import py_compile
import re
import subprocess
import sys
import tempfile
import types

import combined_source_composition as proof

ROOT = Path(__file__).resolve().parents[1]


def run(root=ROOT):
    checks = []

    def passed(name):
        checks.append({'name': name, 'passed': True})

    def refuses(name, operation):
        try:
            operation()
        except AssertionError:
            passed(name)
        else:
            raise AssertionError('Accepted unreviewed composition: ' + name)

    # Hosted Application checkout is intentionally depth-limited. Authenticate
    # and hydrate only the immutable current HEAD ancestry before any historical
    # lookup; ensure_history preserves HEAD, refs, index and source bytes.
    proof.ensure_history(root)
    beta2_modified, beta2_additions = proof.beta2_source_paths(ROOT)
    assert (len(beta2_modified) == 144 and len(beta2_additions) == 35
            and not (beta2_modified | beta2_additions)
            & proof.BETA2_PROOF_PATHS
            and proof.BETA2_REPAIR_PATHS
            == frozenset((
                '.github/scripts/prepare_ubuntu_apt.py',
                'tests/account_notification_workflow_contract.py',
                'tools/acceptance-contract.json',
            ))
            and proof.BETA2_RECEIPT_REPAIR_PATHS
            == frozenset((
                '.github/scripts/prepare_ubuntu_apt.py',
                '.github/workflows/application-tests.yml',
                '.github/workflows/consolidation-after-backups.yml',
                '.github/workflows/diagnostic-tests.yml',
                '.github/workflows/software-release-125-upgrade.yml',
                'tests/account_notification_workflow_contract.py',
                'tools/acceptance-contract.json',
            ))
            and proof.BETA2_REPAIR_PATHS <= proof.BETA2_RECEIPT_REPAIR_PATHS
            and not proof.BETA2_RECEIPT_REPAIR_PATHS & proof.BETA2_PROOF_PATHS
            and proof.BETA2_CATALOG_REPAIR_PATHS == frozenset((
                'site/app/billing/catalog.php',
                'site/install/inventory.generated.php',
                'tests/catalog_cases.py',
                'tests/catalog_native.php',
            ))
            and proof.BETA2_PAYMENT_REPAIR_PATHS == frozenset((
                'site/app/billing/payments.php',
                'site/install/inventory.generated.php',
                'tests/payments_native.php',
            ))
            and proof.BETA2_BILLING_REPAIR_PATHS == (proof.BETA2_CATALOG_REPAIR_PATHS
                                                    | proof.BETA2_PAYMENT_REPAIR_PATHS)
            and proof.BETA2_IMPORT_REPAIR_PATHS == frozenset((
                'site/app/providers/catalog_import.php',
                'site/install/inventory.generated.php',
                'tests/provider_catalog_import_native.php',
                'tests/provider_catalog_import_batch_native.php',
            ))
            and proof.BETA2_IMPORT_REPAIR_PATHS & proof.BETA2_BILLING_REPAIR_PATHS
            == {proof.INVENTORY}
            and proof.BETA2_ARTIFACT_PATHS == frozenset(('tests/acceptance_artifacts_test.py',))
            and not proof.BETA2_ARTIFACT_PATHS & (proof.BETA2_BILLING_REPAIR_PATHS | proof.BETA2_IMPORT_REPAIR_PATHS)
            and proof.BETA2_OWNER_DENIAL_PATHS == frozenset((
                'site/app/providers/settings.php', 'site/install/inventory.generated.php',
                'tests/provider_catalog_import_cases.py', 'tests/provider_catalog_import_native.php',
            ))
            and proof.BETA2_OWNER_DENIAL_PATHS & (proof.BETA2_BILLING_REPAIR_PATHS
                    | proof.BETA2_IMPORT_REPAIR_PATHS | proof.BETA2_ARTIFACT_PATHS)
            == {proof.INVENTORY, 'tests/provider_catalog_import_native.php'}
            and proof.BETA2_CURRENT_REPAIR_PATHS == (proof.BETA2_BILLING_REPAIR_PATHS
                                                    | proof.BETA2_IMPORT_REPAIR_PATHS
                                                    | proof.BETA2_ARTIFACT_PATHS
                                                    | proof.BETA2_OWNER_DENIAL_PATHS
                                                    | proof.BETA2_SANDBOX_HTTPS_PATHS
                                                    | proof.BETA2_BILLING_HOLD_PATHS
                                                    | proof.BETA2_BILLING_HOLD_STATUS_PATHS | proof.BETA2_BILLING_ORDER_PATHS | proof.BETA2_BILLING_PORTAL_PATHS | proof.BETA2_BILLING_CANCEL_PATHS | proof.BETA2_RECEIVER_HTTPS_PATHS | proof.BETA2_UPGRADE_RETENTION_PATHS
                                                    | proof.BETA2_NOTIFICATION_MATCH_PATHS
                                                    | proof.BETA2_LEDGER_GUIDANCE_PATHS
                                                    | proof.BETA2_APPOINTMENT_GUIDANCE_PATHS
                                                    | proof.BETA2_PROVIDER_GUIDANCE_PATHS
                                                    | proof.BETA2_PROVIDER_RECOVERY_PATHS
                                                    | proof.BETA2_DOMAIN_GUIDANCE_PATHS
                                                    | proof.BETA2_CLOUD_DUPLICATE_PATHS
                                                    | proof.BETA2_REPLY_GUIDANCE_PATHS
                                                    | proof.BETA2_CLIENT_GUIDANCE_PATHS
                                                    | proof.BETA2_INVENTORY_COOLDOWN_PATHS | proof.BETA2_MOBILE_HEADER_PATHS | proof.BETA2_REVISION_CSS_PIN_PATHS | proof.BETA2_STACKCP_GUIDANCE_PATHS | proof.BETA2_LATE_REFUSAL_GUIDANCE_PATHS | proof.BETA2_PAYOFF_FIXTURE_PATHS)
            and proof.BETA2_BROWSER_ARTIFACT_PATHS == proof.BETA2_ARTIFACT_PATHS
            and proof.BETA2_SANDBOX_HTTPS_PATHS == {
                'site/app/billing/attempts.php', proof.INVENTORY,
            }
            and proof.BETA2_BILLING_HOLD_PATHS == {
                'site/app/billing/software_payment_review.php',
                'site/app/billing/software_subscription_enroll.php',
                'site/app/billing/software_subscription_settle.php',
                'site/app/billing/software_subscriptions.php',
                'site/app/licenses/software_grants.php',
                'site/database/migrations/software_commerce_migrate.php',
                'site/database/schema/software_commerce_schema.php',
                'site/install/inventory.generated.php',
                'tests/software_subscription_event_contract.php',
            }
            and proof.BETA2_BILLING_HOLD_STATUS_PATHS == {
                'site/admin/views/studio/licenses.php',
                'site/app/billing/software_payment_review.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_BILLING_ORDER_PATHS == {
                'site/app/billing/authorize_net_webhooks.php',
                'site/app/billing/software_payment_review.php',
                'site/app/billing/software_subscription_settle.php',
                'site/app/billing/software_subscriptions.php',
                'site/database/migrations/software_commerce_migrate.php',
                'site/database/schema/software_commerce_schema.php',
                'site/install/inventory.generated.php',
                'tests/software_subscription_event_contract.php',
            }
            and proof.BETA2_BILLING_PORTAL_PATHS == {
                'site/install/inventory.generated.php',
                'site/portal/views/software.php',
            }
            and proof.BETA2_BILLING_CANCEL_PATHS == {
                'site/app/billing/software_payment_review.php',
                'site/app/billing/software_subscription_cancel.php',
                'site/app/billing/software_subscription_enroll.php',
                'site/database/migrations/software_commerce_migrate.php',
                'site/database/schema/software_commerce_schema.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_RECEIVER_HTTPS_PATHS == {
                'site/app/billing/notifications.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_UPGRADE_RETENTION_PATHS == {
                'tests/release_127_upgrade_acceptance.py',
                'tests/release_127_upgrade_guards.py',
            }
            and proof.BETA2_NOTIFICATION_MATCH_PATHS == {
                'site/app/billing/notifications.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_LEDGER_GUIDANCE_PATHS == {
                'site/app/billing/attempts.php',
                'site/app/billing/ledger.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_APPOINTMENT_GUIDANCE_PATHS == {
                'site/app/marketing/appointments.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_PROVIDER_GUIDANCE_PATHS == {
                'site/app/providers/checks.php',
                'site/app/providers/cloud_assignment.php',
                'site/app/providers/cloud_links.php',
                'site/app/providers/settings.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_PROVIDER_RECOVERY_PATHS == {
                'site/database/migrations/provider_operations_migrate.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_DOMAIN_GUIDANCE_PATHS == {
                'site/app/providers/domain_search.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_CLOUD_DUPLICATE_PATHS == {
                'site/app/providers/cloud_sites.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_REPLY_GUIDANCE_PATHS == {
                'site/app/mail/replies.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_CLIENT_GUIDANCE_PATHS == {
                'site/app/clients/accounts.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_INVENTORY_COOLDOWN_PATHS == {
                'site/app/providers/inventory.php',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_MOBILE_HEADER_PATHS == {
                'site/assets/css/admin.css',
                'site/install/inventory.generated.php',
            }
            and proof.BETA2_REVISION_CSS_PIN_PATHS == {'tests/revisions/workflow_contract.py'}
            and proof.BETA2_STACKCP_GUIDANCE_PATHS == {
                'site/app/providers/stackcp_assignments.php', 'site/install/inventory.generated.php',
            }
            and proof.BETA2_LATE_REFUSAL_GUIDANCE_PATHS == {
                'site/admin/controllers/provider_stackcp_access.php', 'site/app/licenses/service.php', 'site/install/inventory.generated.php',
            }
            and proof.BETA2_PAYOFF_FIXTURE_PATHS == {'tests/license_paid_off_guard.php'}
            and len(proof.BETA2_CURRENT_REPAIR_PATHS) == 45
            and not proof.BETA2_CURRENT_REPAIR_PATHS & (beta2_additions
                    | proof.BETA2_PROOF_PATHS | proof.BETA2_RECEIPT_REPAIR_PATHS))
    passed('Beta.2 source range and repairs are finite, exact and disjoint from its proof')
    assert (proof.BETA2_SOURCE_PARENT
            == 'f8eb387710a80f0251c5ac88e10d973266dd4db0'
            and proof.BETA2_SOURCE
            == 'd940a8ee4c9314c23654b26c3938f6db3619275a'
            and proof.BETA2_SOURCE_TREE
            == 'ea340eb1fc42c7d8b1286ba3ed725bf698b10333'
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_SOURCE).decode().strip().split()
            == [proof.BETA2_SOURCE_PARENT]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_SOURCE_PARENT,
                          proof.BETA2_SOURCE).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_FAILED_PROOF
            == 'c4ff5076c58e83ed34e0242dd428a123fc9c86eb'
            and proof.BETA2_FAILED_PROOF_TREE
            == '06335be9c493a3f75d1dcba243c9d2618ef155ff'
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_FAILED_PROOF).decode().strip().split()
            == [proof.BETA2_SOURCE]
            and proof.git(root, 'rev-parse',
                          proof.BETA2_FAILED_PROOF + '^{tree}').decode().strip()
            == proof.BETA2_FAILED_PROOF_TREE
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_SOURCE,
                          proof.BETA2_FAILED_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_PREVIOUS_PROOF
            == '3464db84cb41151e2ddfe081c9dacb5715251e30'
            and proof.BETA2_PREVIOUS_PROOF_TREE
            == '54b234ecbecf9f5441a65844c12a19f815e60d14'
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_PREVIOUS_PROOF).decode().strip().split()
            == [proof.BETA2_FAILED_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_FAILED_PROOF,
                          proof.BETA2_PREVIOUS_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_REPAIR_SOURCE
            == '5f0fa16313adf0a7699fa2fc694b8d4427e1030b'
            and proof.BETA2_REPAIR_SOURCE_TREE
            == 'ffa1af7a2edfef43d5095fba8e3683df1233f3e4'
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_REPAIR_SOURCE).decode().strip().split()
            == [proof.BETA2_PREVIOUS_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_PREVIOUS_PROOF,
                          proof.BETA2_REPAIR_SOURCE).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_REPAIR_PATHS)]
            and proof.BETA2_RUNNER_PROOF
            == '75ec9d8275d69eaffb676b3256d3b2c7d3e991b0'
            and proof.BETA2_RUNNER_PROOF_TREE
            == 'df9f0ceab1df651be8e145a149bed3764a171b62'
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_RUNNER_PROOF).decode().strip().split()
            == [proof.BETA2_REPAIR_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_REPAIR_SOURCE,
                          proof.BETA2_RUNNER_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_RECEIPT_REPAIR_SOURCE
            == 'bcd52ff1fc5cf49b1d5b813779cbfd89c9d91029'
            and proof.BETA2_RECEIPT_REPAIR_SOURCE_TREE
            == '30c06a4b5d90871b649db3d2de2458e7de2ea82b'
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_RECEIPT_REPAIR_SOURCE).decode().strip().split()
            == [proof.BETA2_RUNNER_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_RUNNER_PROOF,
                          proof.BETA2_RECEIPT_REPAIR_SOURCE).decode().splitlines()
            == ['M\t' + path for path in sorted(
                proof.BETA2_RECEIPT_REPAIR_PATHS)]
            and proof.BETA2_FIXTURE_FAILED_PROOF
            == 'd42852b912f4db6ef8b6913130fdec8759e8ddbe'
            and proof.BETA2_FIXTURE_FAILED_PROOF_TREE
            == '656a79ba91dd3a6a685ae137b53f237d646dcf5a'
            and proof.git(root, 'rev-parse',
                          proof.BETA2_FIXTURE_FAILED_PROOF + '^{tree}').decode().strip()
            == proof.BETA2_FIXTURE_FAILED_PROOF_TREE
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_FIXTURE_FAILED_PROOF).decode().strip().split()
            == [proof.BETA2_RECEIPT_REPAIR_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_RECEIPT_REPAIR_SOURCE,
                          proof.BETA2_FIXTURE_FAILED_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_CLEANUP_FAILED_PROOF == '3248eb50230790d9cb00da2060ae72d03ee31e9a'
            and proof.BETA2_CLEANUP_FAILED_PROOF_TREE == '5024e01f8be901ea619d09fda98fe05b3f998f55'
            and proof.git(root, 'rev-parse',
                          proof.BETA2_CLEANUP_FAILED_PROOF + '^{tree}').decode().strip()
            == proof.BETA2_CLEANUP_FAILED_PROOF_TREE
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_CLEANUP_FAILED_PROOF).decode().strip().split()
            == [proof.BETA2_FIXTURE_FAILED_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_FIXTURE_FAILED_PROOF,
                          proof.BETA2_CLEANUP_FAILED_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_HTTP_FAILED_PROOF == '910ed48a60aae2298614ccab88da827743360a03'
            and proof.BETA2_HTTP_FAILED_PROOF_TREE == 'b94aed41cfe3dd415b92f3a774c5a297857c8244'
            and proof.git(root, 'rev-parse',
                          proof.BETA2_HTTP_FAILED_PROOF + '^{tree}').decode().strip()
            == proof.BETA2_HTTP_FAILED_PROOF_TREE
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_HTTP_FAILED_PROOF).decode().strip().split()
            == [proof.BETA2_CLEANUP_FAILED_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_CLEANUP_FAILED_PROOF,
                          proof.BETA2_HTTP_FAILED_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_CATALOG_REPAIR_SOURCE == '3f274534d69c156a39021765655f40cba3888e45'
            and proof.BETA2_CATALOG_REPAIR_SOURCE_TREE == '0381b3815db70b67abc949ca79bba13ffe3da671'
            and proof.git(root, 'rev-parse',
                          proof.BETA2_CATALOG_REPAIR_SOURCE + '^{tree}').decode().strip()
            == proof.BETA2_CATALOG_REPAIR_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_CATALOG_REPAIR_SOURCE).decode().strip().split()
            == [proof.BETA2_HTTP_FAILED_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_HTTP_FAILED_PROOF,
                          proof.BETA2_CATALOG_REPAIR_SOURCE).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_CATALOG_REPAIR_PATHS)]
            and proof.BETA2_BILLING_REPAIR_SOURCE == '577337dcca7c438ebb8710e184c7c480cf933f00'
            and proof.BETA2_BILLING_REPAIR_SOURCE_TREE == 'b6dee4ab28b0175098c7e4b7c7b32773979f84db'
            and proof.git(root, 'rev-parse',
                          proof.BETA2_BILLING_REPAIR_SOURCE + '^{tree}').decode().strip()
            == proof.BETA2_BILLING_REPAIR_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_BILLING_REPAIR_SOURCE).decode().strip().split()
            == [proof.BETA2_CATALOG_REPAIR_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_CATALOG_REPAIR_SOURCE,
                          proof.BETA2_BILLING_REPAIR_SOURCE).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PAYMENT_REPAIR_PATHS)]
            and proof.BETA2_BROWSER_RECEIPT_FAILED_PROOF == 'dc060d6b5ee1717d2c97f7a542f1d68d09575dd7'
            and proof.BETA2_BROWSER_RECEIPT_FAILED_PROOF_TREE == '340b7442a7a7ad411f45260fcd7e718ff87c5597'
            and proof.git(root, 'rev-parse',
                          proof.BETA2_BROWSER_RECEIPT_FAILED_PROOF + '^{tree}').decode().strip()
            == proof.BETA2_BROWSER_RECEIPT_FAILED_PROOF_TREE
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_BROWSER_RECEIPT_FAILED_PROOF).decode().strip().split()
            == [proof.BETA2_BILLING_REPAIR_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_BILLING_REPAIR_SOURCE,
                          proof.BETA2_BROWSER_RECEIPT_FAILED_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_CATALOG_COMPARISON_PROOF == 'e59936b8e46529679fa7713f517afddac8d2354b'
            and proof.BETA2_CATALOG_COMPARISON_PROOF_TREE == 'd143dd9ea7d95dd82d38b348d35f28864e1c733f'
            and proof.git(root, 'rev-parse',
                          proof.BETA2_CATALOG_COMPARISON_PROOF + '^{tree}').decode().strip()
            == proof.BETA2_CATALOG_COMPARISON_PROOF_TREE
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_CATALOG_COMPARISON_PROOF).decode().strip().split()
            == [proof.BETA2_BROWSER_RECEIPT_FAILED_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_BROWSER_RECEIPT_FAILED_PROOF,
                          proof.BETA2_CATALOG_COMPARISON_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_CATALOG_DISCLOSURE_SOURCE == '88e55999da2ea3e35921afbf671e2a99e7e515ee'
            and proof.BETA2_CATALOG_DISCLOSURE_SOURCE_TREE == '17444261d6dc9949c10f3ae881f0a3fdcbcbd369'
            and proof.git(root, 'rev-parse',
                          proof.BETA2_CATALOG_DISCLOSURE_SOURCE + '^{tree}').decode().strip()
            == proof.BETA2_CATALOG_DISCLOSURE_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_CATALOG_DISCLOSURE_SOURCE).decode().strip().split()
            == [proof.BETA2_CATALOG_COMPARISON_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_CATALOG_COMPARISON_PROOF,
                          proof.BETA2_CATALOG_DISCLOSURE_SOURCE).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_CATALOG_DISCLOSURE_PATHS)]
            and proof.BETA2_IMPORT_FAILED_PROOF == 'd1056f22cfc244b331cdd5cb24b752ebfc95dec7'
            and proof.BETA2_IMPORT_FAILED_PROOF_TREE == '039e95fb1bf485335fe8be4ca3b2abcae1255541'
            and proof.git(root, 'rev-parse',
                          proof.BETA2_IMPORT_FAILED_PROOF + '^{tree}').decode().strip()
            == proof.BETA2_IMPORT_FAILED_PROOF_TREE
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_IMPORT_FAILED_PROOF).decode().strip().split()
            == [proof.BETA2_CATALOG_DISCLOSURE_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_CATALOG_DISCLOSURE_SOURCE,
                          proof.BETA2_IMPORT_FAILED_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_IMPORT_REPAIR_SOURCE == '2ab3c944ede5b375e89e41e72919aa8cf0ed7202'
            and proof.BETA2_IMPORT_REPAIR_SOURCE_TREE == 'deeda76094d9f51092adcae88c1caa08eba183d8'
            and proof.git(root, 'rev-parse',
                          proof.BETA2_IMPORT_REPAIR_SOURCE + '^{tree}').decode().strip()
            == proof.BETA2_IMPORT_REPAIR_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_IMPORT_REPAIR_SOURCE).decode().strip().split()
            == [proof.BETA2_IMPORT_FAILED_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_IMPORT_FAILED_PROOF,
                          proof.BETA2_IMPORT_REPAIR_SOURCE).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_IMPORT_REPAIR_PATHS)]
            and proof.BETA2_RUNNER_CHECKSUM_FAILED_PROOF == 'f6cc40c2ba88e48dc0e99b78359701848eb5fffb'
            and proof.BETA2_RUNNER_CHECKSUM_FAILED_PROOF_TREE == '3cbccf786cf1da1ccd036a85ede510cb0fd4fd13'
            and proof.git(root, 'rev-parse',
                          proof.BETA2_RUNNER_CHECKSUM_FAILED_PROOF + '^{tree}').decode().strip()
            == proof.BETA2_RUNNER_CHECKSUM_FAILED_PROOF_TREE
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_RUNNER_CHECKSUM_FAILED_PROOF).decode().strip().split()
            == [proof.BETA2_IMPORT_REPAIR_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_IMPORT_REPAIR_SOURCE,
                          proof.BETA2_RUNNER_CHECKSUM_FAILED_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_RUNNER_PROFILE_SOURCE == '33ddb384a6c3a340b832dfeedcdb0e7f64ccbe2d'
            and proof.BETA2_RUNNER_PROFILE_SOURCE_TREE == '2899d74b1d3107e0eb2835f195192b3449fae6a3'
            and proof.BETA2_RUNNER_PROFILE_PATHS == frozenset((
                '.github/scripts/prepare_ubuntu_apt.py',
                'tests/account_notification_workflow_contract.py',
            ))
            and proof.BETA2_RUNNER_PROFILE_PATHS <= proof.BETA2_RECEIPT_REPAIR_PATHS
            and proof.git(root, 'rev-parse',
                          proof.BETA2_RUNNER_PROFILE_SOURCE + '^{tree}').decode().strip()
            == proof.BETA2_RUNNER_PROFILE_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P',
                          proof.BETA2_RUNNER_PROFILE_SOURCE).decode().strip().split()
            == [proof.BETA2_RUNNER_CHECKSUM_FAILED_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_RUNNER_CHECKSUM_FAILED_PROOF,
                          proof.BETA2_RUNNER_PROFILE_SOURCE).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_RUNNER_PROFILE_PATHS)]
            and proof.BETA2_ARTIFACT_FAILED_PROOF == '49b01e9b9d6a9f8901e9c873636e1e4a56f54ebd'
            and proof.BETA2_ARTIFACT_FAILED_PROOF_TREE == '8615af0dd230678b5bf91c0d78ef108568bbac4d'
            and proof.git(root, 'rev-parse', proof.BETA2_ARTIFACT_FAILED_PROOF + '^{tree}').decode().strip()
            == proof.BETA2_ARTIFACT_FAILED_PROOF_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_ARTIFACT_FAILED_PROOF).decode().strip().split()
            == [proof.BETA2_RUNNER_PROFILE_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_RUNNER_PROFILE_SOURCE, proof.BETA2_ARTIFACT_FAILED_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_ARTIFACT_SOURCE == '7f0a019a653f91b144e34226f0af93628c3bae58'
            and proof.BETA2_ARTIFACT_SOURCE_TREE == '4b45c19329265f7b4077b4bd1a34cc5b6d36d518'
            and proof.git(root, 'rev-parse', proof.BETA2_ARTIFACT_SOURCE + '^{tree}').decode().strip()
            == proof.BETA2_ARTIFACT_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_ARTIFACT_SOURCE).decode().strip().split()
            == [proof.BETA2_ARTIFACT_FAILED_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_ARTIFACT_FAILED_PROOF, proof.BETA2_ARTIFACT_SOURCE).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_ARTIFACT_PATHS)]
            and proof.BETA2_OWNER_DENIAL_FAILED_PROOF == 'd943dff96cf0624db08a2e80dae9d6cceaa02e31'
            and proof.BETA2_OWNER_DENIAL_FAILED_PROOF_TREE == 'b4f2e7dbf8528dfeddffbb2ee8ed48cf9b81cbf6'
            and proof.git(root, 'rev-parse', proof.BETA2_OWNER_DENIAL_FAILED_PROOF + '^{tree}').decode().strip()
            == proof.BETA2_OWNER_DENIAL_FAILED_PROOF_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_OWNER_DENIAL_FAILED_PROOF).decode().strip().split()
            == [proof.BETA2_ARTIFACT_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_ARTIFACT_SOURCE, proof.BETA2_OWNER_DENIAL_FAILED_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_OWNER_DENIAL_SOURCE == 'dbb3e6379a78d7f006db93a44db2c97fe7e76bb5'
            and proof.BETA2_OWNER_DENIAL_SOURCE_TREE == 'aa40c2be62790e4a31ccf4a16399b5742c3d0939'
            and proof.git(root, 'rev-parse', proof.BETA2_OWNER_DENIAL_SOURCE + '^{tree}').decode().strip()
            == proof.BETA2_OWNER_DENIAL_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_OWNER_DENIAL_SOURCE).decode().strip().split()
            == [proof.BETA2_OWNER_DENIAL_FAILED_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_OWNER_DENIAL_FAILED_PROOF, proof.BETA2_OWNER_DENIAL_SOURCE).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_OWNER_DENIAL_PATHS)]
            and proof.BETA2_BROWSER_ARTIFACT_FAILED_PROOF == '9ec3041c8ed805e75f36e4b55050f78b917ad56b'
            and proof.BETA2_BROWSER_ARTIFACT_FAILED_PROOF_TREE == '27c976ff3df0c65ea5f9196297e65904c3936227'
            and proof.git(root, 'rev-parse', proof.BETA2_BROWSER_ARTIFACT_FAILED_PROOF + '^{tree}').decode().strip()
            == proof.BETA2_BROWSER_ARTIFACT_FAILED_PROOF_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_BROWSER_ARTIFACT_FAILED_PROOF).decode().strip().split()
            == [proof.BETA2_OWNER_DENIAL_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_OWNER_DENIAL_SOURCE, proof.BETA2_BROWSER_ARTIFACT_FAILED_PROOF).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.BETA2_BROWSER_ARTIFACT_SOURCE == '4ed2c2fb843c843d5550f8b7731488a0fb0a94d8'
            and proof.BETA2_BROWSER_ARTIFACT_SOURCE_TREE == 'a430806185a0c7cfccbbce920f701fce310908ac'
            and proof.git(root, 'rev-parse', proof.BETA2_BROWSER_ARTIFACT_SOURCE + '^{tree}').decode().strip()
            == proof.BETA2_BROWSER_ARTIFACT_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_BROWSER_ARTIFACT_SOURCE).decode().strip().split()
            == [proof.BETA2_BROWSER_ARTIFACT_FAILED_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                          proof.BETA2_BROWSER_ARTIFACT_FAILED_PROOF, proof.BETA2_BROWSER_ARTIFACT_SOURCE).decode().splitlines()
            == ['M\t' + path for path in sorted(proof.BETA2_BROWSER_ARTIFACT_PATHS)]
            and proof.BETA2_SANDBOX_HTTPS_FAILED_PROOF == 'e6b281caebe0291d2f9fd2c2ff4ee1c7c5f67494'
            and proof.BETA2_SANDBOX_HTTPS_FAILED_PROOF_TREE == 'f39907fef60502a500c112a5af68fc6f763f6325'
            and proof.BETA2_SANDBOX_HTTPS_SOURCE == 'e3d2b3c91b46e2842e3a8cc0af71500e31c16ee1'
            and proof.BETA2_SANDBOX_HTTPS_SOURCE_TREE == '9c1bd38461c074e19611a2f69379cae7c6e26336'
            and proof.git(root, 'rev-parse', proof.BETA2_SANDBOX_HTTPS_FAILED_PROOF + '^{tree}')
            .decode().strip() == proof.BETA2_SANDBOX_HTTPS_FAILED_PROOF_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_SANDBOX_HTTPS_FAILED_PROOF)
            .decode().strip().split() == [proof.BETA2_BROWSER_ARTIFACT_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_BROWSER_ARTIFACT_SOURCE, proof.BETA2_SANDBOX_HTTPS_FAILED_PROOF)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_SANDBOX_HTTPS_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_SANDBOX_HTTPS_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_SANDBOX_HTTPS_SOURCE)
            .decode().strip().split() == [proof.BETA2_SANDBOX_HTTPS_FAILED_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_SANDBOX_HTTPS_FAILED_PROOF, proof.BETA2_SANDBOX_HTTPS_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_SANDBOX_HTTPS_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_BILLING_HOLD_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_BILLING_HOLD_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_BILLING_HOLD_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_SANDBOX_HTTPS_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_SANDBOX_HTTPS_SOURCE, proof.BETA2_BILLING_HOLD_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_BILLING_HOLD_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_BILLING_HOLD_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_BILLING_HOLD_SOURCE)
            .decode().strip().split() == [proof.BETA2_BILLING_HOLD_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_BILLING_HOLD_PREDECESSOR, proof.BETA2_BILLING_HOLD_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_BILLING_HOLD_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_BILLING_HOLD_STATUS_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_BILLING_HOLD_STATUS_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_BILLING_HOLD_STATUS_SOURCE)
            .decode().strip().split() == [proof.BETA2_BILLING_HOLD_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_BILLING_HOLD_SOURCE, proof.BETA2_BILLING_HOLD_STATUS_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_BILLING_HOLD_STATUS_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_BILLING_ORDER_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_BILLING_ORDER_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_BILLING_ORDER_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_BILLING_HOLD_STATUS_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_BILLING_HOLD_STATUS_SOURCE, proof.BETA2_BILLING_ORDER_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_BILLING_ORDER_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_BILLING_ORDER_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_BILLING_ORDER_SOURCE)
            .decode().strip().split() == [proof.BETA2_BILLING_ORDER_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_BILLING_ORDER_PREDECESSOR, proof.BETA2_BILLING_ORDER_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_BILLING_ORDER_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_BILLING_PORTAL_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_BILLING_PORTAL_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_BILLING_PORTAL_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_BILLING_ORDER_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_BILLING_ORDER_SOURCE, proof.BETA2_BILLING_PORTAL_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_BILLING_PORTAL_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_BILLING_PORTAL_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_BILLING_PORTAL_SOURCE)
            .decode().strip().split() == [proof.BETA2_BILLING_PORTAL_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_BILLING_PORTAL_PREDECESSOR, proof.BETA2_BILLING_PORTAL_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_BILLING_PORTAL_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_BILLING_CANCEL_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_BILLING_CANCEL_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_BILLING_CANCEL_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_BILLING_PORTAL_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_BILLING_PORTAL_SOURCE, proof.BETA2_BILLING_CANCEL_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_BILLING_CANCEL_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_BILLING_CANCEL_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_BILLING_CANCEL_SOURCE)
            .decode().strip().split() == [proof.BETA2_BILLING_CANCEL_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_BILLING_CANCEL_PREDECESSOR, proof.BETA2_BILLING_CANCEL_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_BILLING_CANCEL_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_RECEIVER_HTTPS_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_RECEIVER_HTTPS_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_RECEIVER_HTTPS_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_BILLING_CANCEL_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_BILLING_CANCEL_SOURCE, proof.BETA2_RECEIVER_HTTPS_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_RECEIVER_HTTPS_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_RECEIVER_HTTPS_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_RECEIVER_HTTPS_SOURCE)
            .decode().strip().split() == [proof.BETA2_RECEIVER_HTTPS_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_RECEIVER_HTTPS_PREDECESSOR, proof.BETA2_RECEIVER_HTTPS_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_RECEIVER_HTTPS_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_UPGRADE_RETENTION_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_UPGRADE_RETENTION_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_UPGRADE_RETENTION_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_RECEIVER_HTTPS_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_RECEIVER_HTTPS_SOURCE, proof.BETA2_UPGRADE_RETENTION_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_UPGRADE_RETENTION_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_UPGRADE_RETENTION_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_UPGRADE_RETENTION_SOURCE)
            .decode().strip().split() == [proof.BETA2_UPGRADE_RETENTION_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_UPGRADE_RETENTION_PREDECESSOR, proof.BETA2_UPGRADE_RETENTION_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_UPGRADE_RETENTION_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_NOTIFICATION_MATCH_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_NOTIFICATION_MATCH_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_NOTIFICATION_MATCH_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_UPGRADE_RETENTION_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_UPGRADE_RETENTION_SOURCE, proof.BETA2_NOTIFICATION_MATCH_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_NOTIFICATION_MATCH_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_NOTIFICATION_MATCH_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_NOTIFICATION_MATCH_SOURCE)
            .decode().strip().split() == [proof.BETA2_NOTIFICATION_MATCH_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_NOTIFICATION_MATCH_PREDECESSOR, proof.BETA2_NOTIFICATION_MATCH_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_NOTIFICATION_MATCH_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_LEDGER_GUIDANCE_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_LEDGER_GUIDANCE_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_LEDGER_GUIDANCE_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_NOTIFICATION_MATCH_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_NOTIFICATION_MATCH_SOURCE, proof.BETA2_LEDGER_GUIDANCE_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_LEDGER_GUIDANCE_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_LEDGER_GUIDANCE_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_LEDGER_GUIDANCE_SOURCE)
            .decode().strip().split() == [proof.BETA2_LEDGER_GUIDANCE_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_LEDGER_GUIDANCE_PREDECESSOR, proof.BETA2_LEDGER_GUIDANCE_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_LEDGER_GUIDANCE_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_APPOINTMENT_GUIDANCE_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_APPOINTMENT_GUIDANCE_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_APPOINTMENT_GUIDANCE_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_LEDGER_GUIDANCE_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_LEDGER_GUIDANCE_SOURCE, proof.BETA2_APPOINTMENT_GUIDANCE_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_APPOINTMENT_GUIDANCE_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_APPOINTMENT_GUIDANCE_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_APPOINTMENT_GUIDANCE_SOURCE)
            .decode().strip().split() == [proof.BETA2_APPOINTMENT_GUIDANCE_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_APPOINTMENT_GUIDANCE_PREDECESSOR, proof.BETA2_APPOINTMENT_GUIDANCE_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_APPOINTMENT_GUIDANCE_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_PROVIDER_GUIDANCE_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_PROVIDER_GUIDANCE_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_PROVIDER_GUIDANCE_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_APPOINTMENT_GUIDANCE_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_APPOINTMENT_GUIDANCE_SOURCE, proof.BETA2_PROVIDER_GUIDANCE_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_PROVIDER_GUIDANCE_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_PROVIDER_GUIDANCE_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_PROVIDER_GUIDANCE_SOURCE)
            .decode().strip().split() == [proof.BETA2_PROVIDER_GUIDANCE_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_PROVIDER_GUIDANCE_PREDECESSOR, proof.BETA2_PROVIDER_GUIDANCE_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROVIDER_GUIDANCE_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_PROVIDER_RECOVERY_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_PROVIDER_RECOVERY_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_PROVIDER_RECOVERY_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_PROVIDER_GUIDANCE_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_PROVIDER_GUIDANCE_SOURCE, proof.BETA2_PROVIDER_RECOVERY_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_PROVIDER_RECOVERY_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_PROVIDER_RECOVERY_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_PROVIDER_RECOVERY_SOURCE)
            .decode().strip().split() == [proof.BETA2_PROVIDER_RECOVERY_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_PROVIDER_RECOVERY_PREDECESSOR, proof.BETA2_PROVIDER_RECOVERY_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROVIDER_RECOVERY_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_DOMAIN_GUIDANCE_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_DOMAIN_GUIDANCE_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_DOMAIN_GUIDANCE_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_PROVIDER_RECOVERY_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_PROVIDER_RECOVERY_SOURCE, proof.BETA2_DOMAIN_GUIDANCE_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_DOMAIN_GUIDANCE_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_DOMAIN_GUIDANCE_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_DOMAIN_GUIDANCE_SOURCE)
            .decode().strip().split() == [proof.BETA2_DOMAIN_GUIDANCE_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_DOMAIN_GUIDANCE_PREDECESSOR, proof.BETA2_DOMAIN_GUIDANCE_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_DOMAIN_GUIDANCE_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_CLOUD_DUPLICATE_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_CLOUD_DUPLICATE_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_CLOUD_DUPLICATE_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_DOMAIN_GUIDANCE_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_DOMAIN_GUIDANCE_SOURCE, proof.BETA2_CLOUD_DUPLICATE_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_CLOUD_DUPLICATE_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_CLOUD_DUPLICATE_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_CLOUD_DUPLICATE_SOURCE)
            .decode().strip().split() == [proof.BETA2_CLOUD_DUPLICATE_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_CLOUD_DUPLICATE_PREDECESSOR, proof.BETA2_CLOUD_DUPLICATE_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_CLOUD_DUPLICATE_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_REPLY_GUIDANCE_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_REPLY_GUIDANCE_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_REPLY_GUIDANCE_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_CLOUD_DUPLICATE_REJECTED_PROOF]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_CLOUD_DUPLICATE_REJECTED_PROOF, proof.BETA2_REPLY_GUIDANCE_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted({proof.RECEIPT, proof.VERIFIER})]
            and proof.git(root, 'rev-parse', proof.BETA2_REPLY_GUIDANCE_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_REPLY_GUIDANCE_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_REPLY_GUIDANCE_SOURCE)
            .decode().strip().split() == [proof.BETA2_REPLY_GUIDANCE_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_REPLY_GUIDANCE_PREDECESSOR, proof.BETA2_REPLY_GUIDANCE_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_REPLY_GUIDANCE_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_CLIENT_GUIDANCE_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_CLIENT_GUIDANCE_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_CLIENT_GUIDANCE_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_REPLY_GUIDANCE_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_REPLY_GUIDANCE_SOURCE, proof.BETA2_CLIENT_GUIDANCE_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_CLIENT_GUIDANCE_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_CLIENT_GUIDANCE_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_CLIENT_GUIDANCE_SOURCE)
            .decode().strip().split() == [proof.BETA2_CLIENT_GUIDANCE_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_CLIENT_GUIDANCE_PREDECESSOR, proof.BETA2_CLIENT_GUIDANCE_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_CLIENT_GUIDANCE_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_INVENTORY_COOLDOWN_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_INVENTORY_COOLDOWN_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_INVENTORY_COOLDOWN_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_CLIENT_GUIDANCE_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_CLIENT_GUIDANCE_SOURCE, proof.BETA2_INVENTORY_COOLDOWN_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_INVENTORY_COOLDOWN_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_INVENTORY_COOLDOWN_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_INVENTORY_COOLDOWN_SOURCE)
            .decode().strip().split() == [proof.BETA2_INVENTORY_COOLDOWN_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_INVENTORY_COOLDOWN_PREDECESSOR, proof.BETA2_INVENTORY_COOLDOWN_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_INVENTORY_COOLDOWN_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_MOBILE_HEADER_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_MOBILE_HEADER_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_MOBILE_HEADER_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_INVENTORY_COOLDOWN_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_INVENTORY_COOLDOWN_SOURCE, proof.BETA2_MOBILE_HEADER_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_MOBILE_HEADER_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_MOBILE_HEADER_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_MOBILE_HEADER_SOURCE)
            .decode().strip().split() == [proof.BETA2_MOBILE_HEADER_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_MOBILE_HEADER_PREDECESSOR, proof.BETA2_MOBILE_HEADER_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_MOBILE_HEADER_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_REVISION_CSS_PIN_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_REVISION_CSS_PIN_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_REVISION_CSS_PIN_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_MOBILE_HEADER_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_MOBILE_HEADER_SOURCE, proof.BETA2_REVISION_CSS_PIN_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_REVISION_CSS_PIN_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_REVISION_CSS_PIN_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_REVISION_CSS_PIN_SOURCE)
            .decode().strip().split() == [proof.BETA2_REVISION_CSS_PIN_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_REVISION_CSS_PIN_PREDECESSOR, proof.BETA2_REVISION_CSS_PIN_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_REVISION_CSS_PIN_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_STACKCP_GUIDANCE_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_STACKCP_GUIDANCE_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_STACKCP_GUIDANCE_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_REVISION_CSS_PIN_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_REVISION_CSS_PIN_SOURCE, proof.BETA2_STACKCP_GUIDANCE_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_STACKCP_GUIDANCE_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_STACKCP_GUIDANCE_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_STACKCP_GUIDANCE_SOURCE)
            .decode().strip().split() == [proof.BETA2_STACKCP_GUIDANCE_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_STACKCP_GUIDANCE_PREDECESSOR, proof.BETA2_STACKCP_GUIDANCE_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_STACKCP_GUIDANCE_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_LATE_REFUSAL_GUIDANCE_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_LATE_REFUSAL_GUIDANCE_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_LATE_REFUSAL_GUIDANCE_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_STACKCP_GUIDANCE_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_STACKCP_GUIDANCE_SOURCE, proof.BETA2_LATE_REFUSAL_GUIDANCE_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_LATE_REFUSAL_GUIDANCE_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_LATE_REFUSAL_GUIDANCE_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_LATE_REFUSAL_GUIDANCE_SOURCE)
            .decode().strip().split() == [proof.BETA2_LATE_REFUSAL_GUIDANCE_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_LATE_REFUSAL_GUIDANCE_PREDECESSOR, proof.BETA2_LATE_REFUSAL_GUIDANCE_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_LATE_REFUSAL_GUIDANCE_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_PAYOFF_FIXTURE_PREDECESSOR + '^{tree}')
            .decode().strip() == proof.BETA2_PAYOFF_FIXTURE_PREDECESSOR_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_PAYOFF_FIXTURE_PREDECESSOR)
            .decode().strip().split() == [proof.BETA2_LATE_REFUSAL_GUIDANCE_SOURCE]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_LATE_REFUSAL_GUIDANCE_SOURCE, proof.BETA2_PAYOFF_FIXTURE_PREDECESSOR)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_PAYOFF_FIXTURE_SOURCE + '^{tree}')
            .decode().strip() == proof.BETA2_PAYOFF_FIXTURE_SOURCE_TREE
            and proof.git(root, 'show', '-s', '--format=%P', proof.BETA2_PAYOFF_FIXTURE_SOURCE)
            .decode().strip().split() == [proof.BETA2_PAYOFF_FIXTURE_PREDECESSOR]
            and proof.git(root, 'diff', '--name-status', '--no-renames',
                    proof.BETA2_PAYOFF_FIXTURE_PREDECESSOR, proof.BETA2_PAYOFF_FIXTURE_SOURCE)
            .decode().splitlines() == ['M\t' + path for path in sorted(proof.BETA2_PAYOFF_FIXTURE_PATHS)]
            and proof.git(
                root, 'diff', '--name-status', '--no-renames',
                proof.BETA2_SOURCE,
                proof.beta2_proof_head(
                    root, proof.git(root, 'rev-parse', 'HEAD').decode().strip()),
            ).decode().splitlines()
            == ['M\t' + path for path in sorted(
                proof.BETA2_REPAIR_PATHS | proof.BETA2_RECEIPT_REPAIR_PATHS
                | proof.BETA2_CURRENT_REPAIR_PATHS | proof.BETA2_PROOF_PATHS)]
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'docs/SOFTWARE-LICENSING-ADMIN-GUIDE-1.28.0-BETA.2.md')
            .decode().strip()
            == 'a632c5661426c4f1a7fe980d5f4d3369d55cdbe4'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/staging_release_set_test.py').decode().strip()
            == 'e175c7de1d5560e654d7e461bd17699d57184981'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/software_commerce_cases.py').decode().strip()
            == '0ef46383f19b8f2bbf8289559006abfbd7a25b40'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'site/admin/controllers/catalog.php').decode().strip()
            == 'bbfab286c80b070837afe9a7a01bc39e44da882b'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'site/admin/views/software_onboarding.php').decode().strip()
            == 'a1045126c1117d0c2ca774aae88a25e5ca52789a'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/software_onboarding_native.php').decode().strip()
            == '73c95deb39b1ae22bd122cb338a29a2b2ced7092'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/software_product_wizard_contract.php').decode().strip()
            == '6bfe0b3711a9a27c23be4a95e96f808c4561a042'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'site/app/billing/attempts.php').decode().strip()
            == '3b27962a7748cc6690ba74ba409db9d6e6041771'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/admin_action_error_boundary.php').decode().strip()
            == 'cd1e45c81e7c16de2a0991533410c0acd8214b58'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'site/app/settings/database_schemas.php').decode().strip()
            == '44cc96d6d3601174c93e66cfb3023c3abefd5d45'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/database_schema_action_policy.php').decode().strip()
            == 'fbae4e7b0321e5436d02fd800b8a8a4f6d98b03e'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tools/acceptance-contract.json').decode().strip()
            == '1ad3b4af17f189759234806a9fe700dbe9c18c23'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/database_update_cases.py').decode().strip()
            == '992f77bf89120564cf3a5253848cc8d458949144'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/release_cases.py').decode().strip()
            == '34a0d9ac91540c42a3a070be2896270243546c60'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/admin_components_contract.php').decode().strip()
            == 'f74db1463c52264fa5decb8629d971cc0ebd89c1'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'site/assets/css/admin-components.css').decode().strip()
            == '58fe1b1675509c27cb07a53607ecbd4828fa237e'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/revisions/workflow_contract.py').decode().strip()
            == '54237aa4c86049485ae179598485693bb2938f8b'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'site/assets/css/admin.css').decode().strip()
            == 'c56231b340939c3cd818b09e224b1c4a2387235b'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'site/app/support/sessions.php').decode().strip()
            == 'd240a071c4ad13485824909c0aa9363bf720885e'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'site/install/inventory.generated.php').decode().strip()
            == '028f4dfa5670c7daddc864e81132c72795c42904'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/build_guards.py').decode().strip()
            == '9881b78675c3684a2226d174eaa3baedb6132dde'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tools/build.py').decode().strip()
            == '5d38e4a23241527740c1b31a9dabbf95508665d8'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/provider_cloud_site_requests_upgrade.py')
            .decode().strip()
            == '2628de4be2cf73024971c45924716d24d147fb16'
            and proof.git(root, 'rev-parse', proof.BETA2_SOURCE + ':'
                          + 'tests/provider_cloud_site_requests_upgrade_test.py')
            .decode().strip()
            == 'a409bc844413c001a8de03e8dd55dbfc2c5582e4')
    passed('Beta.2 source reset retains the reviewed guide, wizard recovery, accessible Linux mobile progress clipping and hosted geometry evidence, safe customer-package exclusions, database-review corrections, and canonical inventory')

    repair_script = proof.git(
        root, 'cat-file', 'blob', proof.BETA2_REPAIR_SOURCE
        + ':.github/scripts/prepare_ubuntu_apt.py')
    repair_test = proof.git(
        root, 'cat-file', 'blob', proof.BETA2_REPAIR_SOURCE
        + ':tests/account_notification_workflow_contract.py')
    receipt_repair_script = proof.git(
        root, 'cat-file', 'blob', proof.BETA2_RECEIPT_REPAIR_SOURCE
        + ':.github/scripts/prepare_ubuntu_apt.py')
    receipt_repair_workflows = {
        path: proof.git(root, 'cat-file', 'blob',
                        proof.BETA2_RECEIPT_REPAIR_SOURCE + ':' + path)
        for path in (
            '.github/workflows/application-tests.yml',
            '.github/workflows/consolidation-after-backups.yml',
            '.github/workflows/diagnostic-tests.yml',
            '.github/workflows/software-release-125-upgrade.yml',
        )
    }
    repair_contract = json.loads(proof.git(
        root, 'cat-file', 'blob', proof.BETA2_RECEIPT_REPAIR_SOURCE
        + ':tools/acceptance-contract.json'))
    base_contract = json.loads(proof.git(
        root, 'cat-file', 'blob', proof.BETA2_BASE
        + ':tools/acceptance-contract.json'))
    assert (repair_script.count(b'410 Client Error: Gone') == 2
            and repair_script.count(
                b'api-version=2021-08-01&extended=true') == 2
            and repair_script.count(
                b'DataSourceAzure [seed=/var/lib/waagent]') == 2
            and repair_test.count(b'rejects a missing Azure 410 stage warning') == 1
            and repair_test.count(b'rejects an extra Azure 410 stage warning') == 1
            and repair_test.count(b'rejects reordered Azure 410 stage warnings') == 1
            and repair_contract['database_schema_native_command_extension']
            ['source_sha256']
            == base_contract['database_schema_native_command_extension']
            ['source_sha256']
            and repair_contract['database_schema_native_command_extension']
            ['source_sha256']['site/app/settings/database_schemas.php']
            == '265bf95b21a5fdb9c91986f12eb884949fb6f820489cfb843aac539be8fefee0'
            and repair_contract['database_schema_native_command_extension']
            ['source_sha256']['tests/database_schema_action_policy.php']
            == 'af06296416c48856b3272ae12bf136812cfced28143a9665de8afa3cb67556bd')
    passed('Beta.2 repairs admit only the exact Azure profile and restore the complete historical database receipt')
    runner_profile_script = proof.git(
        root, 'cat-file', 'blob', proof.BETA2_RUNNER_PROFILE_SOURCE
        + ':.github/scripts/prepare_ubuntu_apt.py')
    runner_profile_test = proof.git(
        root, 'cat-file', 'blob', proof.BETA2_RUNNER_PROFILE_SOURCE
        + ':tests/account_notification_workflow_contract.py')
    assert (hashlib.sha256(runner_profile_script).hexdigest()
            == 'c54253370dbb155d77879e453358db40e7f3b7a15b954bb816d4e4af6d92a797'
            and b'AZURE_IMDS_FIRST_ATTEMPT_SEQUENCE = [AZURE_IMDS_EXTENDED_TRANSIENT_WARNINGS[0]] * 4'
            in runner_profile_script
            and b'rejects mixed four-warning sequences' in runner_profile_test
            and b'rejects four warnings with a hard error' in runner_profile_test)
    passed('Beta.2 runner profile binds the observed four-warning sequence and bounded negative controls')
    assert (receipt_repair_script.count(
                b"PHP_PPA_KEY_FINGERPRINT = 'B8DC7E53946656EFBCE4C1DD71DAEAAB4AD4CAB6'") == 1
            and receipt_repair_script.count(
                b"PHP_PPA_KEY_SHA256 = '46865863bccffcf614bf1c8603492c6a5465dcc8d774f0020e7518378ba53466'") == 1
            and receipt_repair_script.count(
                b"PHP_PPA_MIRROR = 'https://ppa.setup-php.com/ondrej/php/ubuntu/'") == 1
            and b'add-apt-repository' not in receipt_repair_script
            and b'ppa.launchpadcontent.net' not in receipt_repair_script
            and all(b'add-apt-repository' not in source
                    and b'software-properties-common' not in source
                    for source in receipt_repair_workflows.values())
            and receipt_repair_workflows['.github/workflows/application-tests.yml'].count(
                b'prepare-php-ppa') == 4
            and receipt_repair_workflows[
                '.github/workflows/consolidation-after-backups.yml'].count(
                    b'prepare-php-ppa') == 1
            and receipt_repair_workflows['.github/workflows/diagnostic-tests.yml'].count(
                b'prepare-php-ppa-system') == 2
            and receipt_repair_workflows[
                '.github/workflows/software-release-125-upgrade.yml'].count(
                    b'prepare-php-ppa-system') == 1)
    passed('Beta.2 infrastructure repair pins the reviewed signed PPA key and removes every Launchpad API source synthesis')

    beta2_raw_index = proof.raw_current_index_entries(root)
    beta2_repair_entries = proof.entries(root, proof.BETA2_REPAIR_SOURCE)
    beta2_receipt_repair_entries = proof.entries(
        root, proof.BETA2_RUNNER_PROFILE_SOURCE)
    beta2_base_entries = proof.entries(root, proof.BETA2_BASE)
    beta2_billing_entries = proof.entries(root, proof.BETA2_PAYOFF_FIXTURE_SOURCE)
    assert all(beta2_raw_index[path] == beta2_billing_entries[path]
               and proof.actual_ordinary(root, path) == proof.git(
                   root, 'cat-file', 'blob', proof.BETA2_PAYOFF_FIXTURE_SOURCE + ':' + path)
               for path in proof.BETA2_CURRENT_REPAIR_PATHS)
    assert (all(beta2_raw_index[path] == beta2_receipt_repair_entries[path]
                for path in proof.BETA2_RECEIPT_REPAIR_PATHS)
            and all(beta2_raw_index[path] == beta2_repair_entries[path]
                    for path in (proof.BETA2_REPAIR_PATHS
                                 - proof.BETA2_RECEIPT_REPAIR_PATHS)))
    with proof.beta2_projection(root):
        beta2_projected_index = proof.beta2_projected_index_entries(
            root, beta2_raw_index)
        assert all(beta2_projected_index[path] == beta2_base_entries[path]
                   for path in (proof.BETA2_REPAIR_PATHS
                                 | proof.BETA2_RECEIPT_REPAIR_PATHS))
        for path in sorted(proof.BETA2_CURRENT_REPAIR_PATHS):
            assert beta2_projected_index[path] == beta2_base_entries[path]
            assert proof.beta2_projected_bytes(root, path, proof.actual_ordinary(root, path)) == proof.git(
                root, 'cat-file', 'blob', proof.BETA2_BASE + ':' + path)
            changed_billing_index = dict(beta2_raw_index)
            changed_billing_index[path] = (beta2_billing_entries[path][0], '0' * 40)
            refuses('Beta.2 billing projection rejects changed index: ' + path,
                    lambda: proof.beta2_projected_index_entries(root, changed_billing_index))
        import_path = 'tests/provider_catalog_import_native.php'
        import_live = proof.actual_ordinary(root, import_path)
        import_historical = proof.beta2_projected_bytes(root, import_path, import_live)
        assert (hashlib.sha256(import_live).hexdigest()
                == '8d9c05c09bad86e62e5b69442b77f9d0980a617b93375744fa731168f6e5ed0b'
                and hashlib.sha256(import_historical).hexdigest()
                == '09daadc349d961a472eb15e14d07f08364498add25200b580587a9ffcfa9c37e'
                and import_live != import_historical)
        passed('Historical import receipt retains original digest without replacing the live native fixture')
        from core_browser_fixture_provenance import predecessor as core_browser_predecessor
        browser_path = 'tests/provider_catalog_import_cases.py'
        browser_live = proof.actual_ordinary(root, browser_path)
        browser_base = proof.beta2_projected_bytes(root, browser_path, browser_live)
        browser_original = core_browser_predecessor(root, browser_path, browser_base)
        assert (hashlib.sha256(browser_live).hexdigest()
                == '4a773d0523d79477b4ff0512af6b9eb81dc965030d44a0f8e9b09e0326566eac'
                and hashlib.sha256(browser_base).hexdigest()
                == '42788ecb8de795e6d96c8c78d455ea6950b98dc94a5570bb9e585b4a6143bf94'
                and hashlib.sha256(browser_original).hexdigest()
                == '695358b2edeb7aab0a738d700406289939223d504645a34a8168adbd10c440e5'
                and browser_live != browser_base and browser_original != browser_base)
        refuses('Core browser historical receipt rejects direct strengthened live bytes',
                lambda: core_browser_predecessor(root, browser_path, browser_live))
        refuses('Core browser historical receipt rejects changed projected base bytes',
                lambda: core_browser_predecessor(root, browser_path, browser_base + b'\x00'))
        passed('Historical import browser receipt reconstructs the original without changing the installed fixture')
        beta2_changed_repair_index = dict(beta2_raw_index)
        beta2_changed_repair_index['tools/acceptance-contract.json'] = (
            proof.entries(root, proof.BETA2_SOURCE)
            ['tools/acceptance-contract.json'])
        refuses('Beta.2 repair projection rejects its overlapping historical contract index',
                lambda: proof.beta2_projected_index_entries(
                    root, beta2_changed_repair_index))
        assert (proof.CLOUD_INIT_DIAGNOSTIC_PATHS
                & proof.BETA2_REPAIR_PATHS
                == {
                    '.github/scripts/prepare_ubuntu_apt.py',
                    'tests/account_notification_workflow_contract.py',
                })
    passed('Beta.2 catalog, import and artifact repairs retain current exact bytes and project their historical index entries')
    assert proof.account_call(
        root, 'account_notification_fixture_provenance', 'core_input',
        path=browser_path, value=browser_live) == browser_base
    refuses('Core browser import history rejects modified live input',
            lambda: proof.account_call(
                root, 'account_notification_fixture_provenance', 'core_input',
                path=browser_path, value=browser_live + b'\x00'))
    passed('Historical core browser dispatch accepts only exact current provider import fixture bytes')
    passed('Beta.2 repair index projects every exact repair path to qualified main')
    passed('Beta.2 repair projects both cloud-init diagnostic overlaps before historical validation')

    build_tree = ast.parse(proof.git(
        root, 'cat-file', 'blob', proof.BETA2_SOURCE + ':tools/build.py'))
    build_exclusions = None
    for statement in build_tree.body:
        if (isinstance(statement, ast.Assign)
                and any(isinstance(target, ast.Name)
                        and target.id == 'CUSTOMER_PACKAGE_SOURCE_EXCLUSIONS'
                        for target in statement.targets)):
            assert (isinstance(statement.value, ast.Call)
                    and isinstance(statement.value.func, ast.Name)
                    and statement.value.func.id == 'frozenset'
                    and len(statement.value.args) == 1)
            build_exclusions = frozenset(ast.literal_eval(statement.value.args[0]))
    assert (build_exclusions == proof.BETA2_CUSTOMER_PACKAGE_EXCLUSIONS
            and len(build_exclusions) == 17
            and all(any(part.casefold() in {'.github', 'test', 'tests', 'tools'}
                        for part in Path(path).parts)
                    for path in build_exclusions))
    passed('Composition inventory projection binds the exact reviewed customer-package exclusions from the authenticated builder')

    application_oids, application_proof = (
        proof.application_bootstrap_authentication(root))
    assert application_oids and application_proof
    passed('Direct Application authentication projects an exact beta.2 descendant before inherited historical checks')
    application_contract = 'tools/acceptance-contract.json'
    assert (proof.actual_ordinary(root, application_contract)
            == proof.git(root, 'cat-file', 'blob',
                         proof.BETA2_RECEIPT_REPAIR_SOURCE + ':'
                         + application_contract)
            and proof.ordinary(root, application_contract)
            == proof.git(root, 'cat-file', 'blob',
                         proof.APPLICATION_BOOTSTRAP_BASE + ':'
                         + application_contract)
            and not proof.beta2_projection_active(root))
    passed('Direct Application projection restores an overlapping beta.2 path and exits cleanly')
    ux09_direct = proof.validate_ux09_source(root)
    assert ux09_direct['source_commit'] == proof.UX09_SOURCE
    passed('Direct UX-09 authentication projects an exact beta.2 descendant before inherited historical checks')

    project_schema = 'site/app/settings/database_schemas.php'
    project_schema_current = proof.actual_ordinary(root, project_schema)
    assert (project_schema_current
            == proof.git(root, 'cat-file', 'blob',
                         proof.BETA2_SOURCE + ':' + project_schema)
            and project_schema_current
            != proof.git(root, 'cat-file', 'blob',
                         proof.BETA2_BASE + ':' + project_schema))
    project_schema_pre_release = proof.project_release_127_source(
        root, project_schema, project_schema_current)
    assert (project_schema_pre_release
            == proof.git(root, 'cat-file', 'blob',
                         proof.REL127_BASE + ':' + project_schema)
            and not proof.beta2_projection_active(root))
    passed('Direct release projection authenticates the beta.2 project-workflow descendant and exits cleanly')
    project_schema_pre_mail = proof.project_mail_reply_forward_source(
        root, project_schema, project_schema_current)
    assert (project_schema_pre_mail
            == proof.git(root, 'cat-file', 'blob',
                         proof.MAIL_REPLY_FORWARD_BASE + ':' + project_schema)
            and not proof.beta2_projection_active(root))
    passed('Direct Reply/Forward projection restores exact database-schema predecessor bytes and exits cleanly')

    assert proof.validate_admin_nav_state_checkout_history(
        proof.ADMIN_NAV_STATE_SOURCE, [proof.ADMIN_NAV_STATE_REVISION_PROOF],
        proof.ADMIN_NAV_STATE_SOURCE_TREE, proof.ADMIN_NAV_STATE_SOURCE,
        [proof.ADMIN_NAV_STATE_REVISION_PROOF], proof.ADMIN_NAV_STATE_SOURCE_TREE,
    ) == proof.ADMIN_NAV_STATE_SOURCE
    passed('Navigation-state proof preparation admits the exact mobile correction child')
    nav_proof = '5' * 40
    nav_tree = '6' * 40
    assert proof.validate_admin_nav_state_checkout_history(
        nav_proof, [proof.ADMIN_NAV_STATE_SOURCE], nav_tree,
        nav_proof, [proof.ADMIN_NAV_STATE_SOURCE], nav_tree,
    ) == nav_proof
    assert proof.validate_admin_nav_state_checkout_history(
        '7' * 40, [proof.ADMIN_FOUNDATION_BASE, nav_proof], nav_tree,
        nav_proof, [proof.ADMIN_NAV_STATE_SOURCE], nav_tree,
    ) == nav_proof
    refuses('Navigation-state proof refuses an unrelated direct parent',
            lambda: proof.validate_admin_nav_state_checkout_history(
                nav_proof, ['8' * 40], nav_tree,
                nav_proof, ['8' * 40], nav_tree))
    refuses('Navigation-state merge refuses reversed parents',
            lambda: proof.validate_admin_nav_state_checkout_history(
                '7' * 40, [nav_proof, proof.ADMIN_FOUNDATION_BASE], nav_tree,
                nav_proof, [proof.ADMIN_NAV_STATE_SOURCE], nav_tree))
    refuses('Navigation-state merge refuses a nonidentical result tree',
            lambda: proof.validate_admin_nav_state_checkout_history(
                '7' * 40, [proof.ADMIN_FOUNDATION_BASE, nav_proof], '9' * 40,
                nav_proof, [proof.ADMIN_NAV_STATE_SOURCE], nav_tree))
    assert (proof.ADMIN_NAV_STATE_MODIFIED.isdisjoint(
                proof.ADMIN_NAV_STATE_ADDITIONS)
            and proof.ADMIN_NAV_STATE_PATHS
            == proof.ADMIN_NAV_STATE_MODIFIED | proof.ADMIN_NAV_STATE_ADDITIONS
            and set(proof.ADMIN_NAV_STATE_SHA256)
            == proof.ADMIN_NAV_STATE_PATHS
            and proof.ADMIN_NAV_STATE_PROOF_PATHS
            == frozenset((proof.RECEIPT, proof.VERIFIER, proof.REGRESSION)))
    passed('Navigation-state source and proof scopes are finite and disjoint')

    admin_source_parent = proof.ADMIN_FOUNDATION_COMPONENTS[-1][0]
    assert proof.validate_admin_foundation_checkout_history(
        proof.ADMIN_FOUNDATION_SOURCE, [admin_source_parent],
        proof.ADMIN_FOUNDATION_SOURCE_TREE, proof.ADMIN_FOUNDATION_SOURCE,
        [admin_source_parent], proof.ADMIN_FOUNDATION_SOURCE_TREE,
    ) == proof.ADMIN_FOUNDATION_SOURCE
    passed('Administration-foundation proof preparation admits only the exact source checkpoint')
    admin_proof = '7' * 40
    admin_tree = '8' * 40
    assert proof.validate_admin_foundation_checkout_history(
        admin_proof, [proof.ADMIN_FOUNDATION_SOURCE], admin_tree,
        admin_proof, [proof.ADMIN_FOUNDATION_SOURCE], admin_tree,
    ) == admin_proof
    passed('Administration-foundation proof preparation admits one direct proof child')
    refuses('Administration-foundation proof refuses an unrelated parent',
            lambda: proof.validate_admin_foundation_checkout_history(
                admin_proof, ['9' * 40], admin_tree,
                admin_proof, ['9' * 40], admin_tree))
    refuses('Administration-foundation merge refuses a nonidentical result tree',
            lambda: proof.validate_admin_foundation_checkout_history(
                'a' * 40, [proof.ADMIN_FOUNDATION_BASE, admin_proof], 'b' * 40,
                admin_proof, [proof.ADMIN_FOUNDATION_SOURCE], admin_tree))
    assert (proof.ADMIN_FOUNDATION_MODIFIED.isdisjoint(
                proof.ADMIN_FOUNDATION_ADDITIONS)
            and proof.ADMIN_FOUNDATION_PATHS
            == proof.ADMIN_FOUNDATION_MODIFIED | proof.ADMIN_FOUNDATION_ADDITIONS
            and set(proof.ADMIN_FOUNDATION_SHA256)
            == proof.ADMIN_FOUNDATION_PATHS
            and proof.ADMIN_FOUNDATION_PROOF_PATHS
            == frozenset((proof.RECEIPT, proof.VERIFIER, proof.REGRESSION)))
    passed('Administration-foundation source and proof scopes are finite and disjoint')

    source_parent = proof.STAGING_BETA_COMPONENTS[-1][0]
    assert proof.validate_staging_beta_checkout_history(
        proof.STAGING_BETA_SOURCE, [source_parent], proof.STAGING_BETA_SOURCE_TREE,
        proof.STAGING_BETA_SOURCE, [source_parent], proof.STAGING_BETA_SOURCE_TREE,
    ) == proof.STAGING_BETA_SOURCE
    passed('Staging-beta proof preparation admits only the exact implementation checkpoint')
    synthetic_proof = '1' * 40
    synthetic_tree = '2' * 40
    assert proof.validate_staging_beta_checkout_history(
        synthetic_proof, [proof.STAGING_BETA_SOURCE], synthetic_tree,
        synthetic_proof, [proof.STAGING_BETA_SOURCE], synthetic_tree,
    ) == synthetic_proof
    passed('Staging-beta proof preparation admits one direct proof child')
    refuses('Staging-beta proof refuses an unrelated direct parent',
            lambda: proof.validate_staging_beta_checkout_history(
                synthetic_proof, ['3' * 40], synthetic_tree,
                synthetic_proof, ['3' * 40], synthetic_tree))
    refuses('Staging-beta merge refuses a nonidentical result tree',
            lambda: proof.validate_staging_beta_checkout_history(
                '4' * 40, [proof.STAGING_BETA_BASE, synthetic_proof], '5' * 40,
                synthetic_proof, [proof.STAGING_BETA_SOURCE], synthetic_tree))
    assert (proof.STAGING_BETA_MODIFIED.isdisjoint(proof.STAGING_BETA_ADDITIONS)
            and proof.STAGING_BETA_PATHS
            == proof.STAGING_BETA_MODIFIED | proof.STAGING_BETA_ADDITIONS)
    passed('Staging-beta source scope is finite and disjoint')
    assert (proof.STAGING_BETA_COMPONENTS[-1]
            == ('aace5a7a9b54258791605d576dc05284b9b4c72b',
                'e99a9f70cf24fb36609dd57ee7392b3560d17714')
            and proof.STAGING_BETA_SOURCE
            == 'e3bb20c36e475663a2680408cc3df170e88ff468'
            and proof.STAGING_BETA_SOURCE_TREE
            == '3d0a11c521d607b29be6c563d0075b4dbea0f164'
            and 'tests/acceptance_artifacts_test.py'
            in proof.STAGING_BETA_MODIFIED
            and '.github/workflows/software-release-1261-upgrade.yml'
            in proof.STAGING_BETA_MODIFIED
            and 'tests/browser_suite_orchestration_contract.py'
            in proof.STAGING_BETA_MODIFIED
            and 'tests/revisions/workflow_contract.py'
            in proof.STAGING_BETA_MODIFIED
            and 'tests/release_127_upgrade_guards.py'
            in proof.STAGING_BETA_MODIFIED
            and 'tests/release_127_apache_upgrade_acceptance.py'
            in proof.STAGING_BETA_MODIFIED
            and 'tests/release_127_archive.py'
            in proof.STAGING_BETA_MODIFIED
            and 'tests/release_127_upgrade_acceptance.py'
            in proof.STAGING_BETA_MODIFIED
            and 'tests/release_127_upgrade_input_guards.py'
            in proof.STAGING_BETA_MODIFIED
            and 'tests/release_127_upgrade_probe.php'
            in proof.STAGING_BETA_MODIFIED
            and 'tests/software_commerce_cases.py'
            in proof.STAGING_BETA_MODIFIED
            and 'tests/software_commerce_authority.php'
            in proof.STAGING_BETA_MODIFIED
            and 'docs/SOFTWARE-LICENSING-ADMIN-GUIDE-1.28.0-BETA.1.md'
            in proof.STAGING_BETA_ADDITIONS)
    passed('Staging-beta proof binds the exact orchestration-evidence beta successor')
    product_specific = subprocess.run([
        'git', '--no-replace-objects', 'grep', '-l', 'SOFTWARE-ADULT-CORE',
        proof.STAGING_BETA_SOURCE, '--', 'site'], cwd=root, capture_output=True)
    assert (product_specific.returncode == 1
            and not product_specific.stdout and not product_specific.stderr)
    passed('Exact staging implementation contains no Adult Core SKU recognition in production source')

    refuses('Refuses an incomplete provider artifact validation batch',
            lambda: proof.provider_browser_artifact_validations(root, ()))
    retained_failure = []
    proof._extend_provider_artifact_rows(
        retained_failure,
        [[{'name': 'Synthetic exact historical failure', 'passed': False}]])
    assert retained_failure == [
        {'name': 'Synthetic exact historical failure', 'passed': False}]
    passed('Provider artifact batching retains exact named historical failures')
    body = b'exact immutable batch bytes\x00\n'
    object_id = hashlib.sha1(
        b'blob ' + str(len(body)).encode('ascii') + b'\0' + body).hexdigest().encode('ascii')
    expression = '1' * 40 + ':tests/example.bin'

    def batch_process(raw):
        return types.SimpleNamespace(stdin=io.BytesIO(), stdout=io.BytesIO(raw))

    packet = object_id + b' blob ' + str(len(body)).encode('ascii') + b'\n' + body + b'\n'
    process = batch_process(packet)
    assert proof._read_immutable_blob(process, expression) == body
    assert process.stdin.getvalue() == expression.encode('ascii') + b'\n'
    passed('Immutable blob batch verifies exact binary bytes and request framing')
    for label, raw in (
        ('missing object', object_id + b' missing\n'),
        ('non-blob object', object_id + b' tree 1\nx\n'),
        ('noncanonical size', object_id + b' blob 01\nx\n'),
        ('truncated body', object_id + b' blob 3\nab'),
        ('wrong delimiter', object_id + b' blob 3\nabc!'),
        ('corrupt identity', object_id + b' blob 3\nabc\n'),
        ('overlong header', b'a' * 200 + b'\n'),
    ):
        refuses('Immutable blob batch refuses ' + label,
                lambda raw=raw: proof._read_immutable_blob(batch_process(raw), expression))
    refuses('Immutable blob batch refuses request framing injection',
            lambda: proof._read_immutable_blob(batch_process(packet), expression + '\ncontents deadbeef'))
    caller_refused = False
    try:
        with proof.immutable_blob_batch(root):
            refuses('Immutable blob batch refuses a nested reader',
                    lambda: proof.immutable_blob_batch(root).__enter__())
            raise RuntimeError('Synthetic caller refusal')
    except RuntimeError:
        caller_refused = True
    assert caller_refused and not proof._BLOB_BATCHES
    passed('Immutable blob batch reaps its child after a failing caller')
    with tempfile.TemporaryDirectory(prefix='cwp-projection-cache-negative-') as folder:
        fixture_root = Path(folder)
        fixture_path = fixture_root / 'exact.txt'
        fixture_path.write_bytes(b'initial exact bytes')
        second_root = fixture_root / 'second'
        second_root.mkdir()
        (second_root / 'exact.txt').write_bytes(b'initial exact bytes')
        calls = []

        def project_cache_probe(root, path, current):
            calls.append((str(Path(root).resolve()), path, current))
            return proof.ordinary(root, path)

        def project_cache_nested_probe(root, path, current):
            return proof.project_cache_probe(root, path, current)

        proof.project_cache_probe = project_cache_probe
        proof.project_cache_nested_probe = project_cache_nested_probe
        try:
            with proof.verification_projection_cache(fixture_root):
                assert proof.project_cache_nested_probe(
                    fixture_root, 'exact.txt', b'input') == b'initial exact bytes'
                assert proof.project_cache_nested_probe(
                    fixture_root, 'exact.txt', b'input') == b'initial exact bytes'
                assert len(calls) == 1
                fixture_path.write_bytes(b'changed during proof')
                assert proof.project_cache_nested_probe(
                    fixture_root, 'exact.txt', b'input') == b'changed during proof'
                assert len(calls) == 2
                assert proof.project_cache_nested_probe(
                    second_root, 'exact.txt', b'input') == b'initial exact bytes'
                assert len(calls) == 3
        finally:
            del proof.project_cache_nested_probe
            del proof.project_cache_probe
        original_ordinary = proof.ordinary
        reads = []
        stable = []

        def racing_ordinary(root, path):
            if Path(root) == fixture_root and path == 'exact.txt':
                reads.append(path)
                if stable:
                    return b'changed during proof'
                return (b'changed during proof' if len(reads) == 1
                        else b'raced projection bytes')
            return original_ordinary(root, path)

        proof.project_cache_probe = project_cache_probe
        proof.project_cache_nested_probe = project_cache_nested_probe
        proof.ordinary = racing_ordinary
        try:
            with proof.verification_projection_cache(fixture_root):
                refuses('Bound projection cache refuses a mutable-source race',
                        lambda: proof.project_cache_nested_probe(
                            fixture_root, 'exact.txt', b'raced input'))
                stable.append(True)
                assert proof.project_cache_nested_probe(
                    fixture_root, 'exact.txt', b'raced input') == b'changed during proof'
                assert len(calls) == 5
        finally:
            proof.ordinary = original_ordinary
            del proof.project_cache_nested_probe
            del proof.project_cache_probe
        assert reads == ['exact.txt'] * 6
        assert not proof._ACTIVE_ROOT_KEYS

        original_limit = proof._PROJECTION_CACHE_LIMIT
        leaf_calls = []

        def project_cache_leaf(root, path, current):
            leaf_calls.append(current)
            return current

        def project_cache_many(root, path, current):
            for value in (b'a', b'b', b'c', b'a'):
                proof.project_cache_leaf(root, path, value)
            return current

        def project_cache_touch(root, path, current):
            proof.project_cache_leaf(root, path, b'a')
            return current

        def project_cache_refuse(root, path, current):
            for value in (b'a', b'b', b'c'):
                proof.project_cache_leaf(root, path, value)
            raise AssertionError('synthetic bounded transaction refusal')

        def project_cache_interleaved(root, path, current):
            proof.project_cache_leaf(root, path, b'a')
            proof.project_cache_leaf(root, path, b'b')
            return current

        def project_cache_full_interleaved(root, path, current):
            proof.project_cache_leaf(root, path, b'a')
            proof.project_cache_leaf(root, path, b'x')
            return current

        def project_cache_raise(root, path, current):
            raise AssertionError('synthetic nested refusal')

        def project_cache_caught_touch(root, path, current):
            proof.project_cache_leaf(root, path, b'a')
            try:
                proof.project_cache_raise(root, path, b'raise')
            except AssertionError:
                pass
            return current

        def project_cache_cross_root_open(root, path, current):
            proof.project_cache_leaf(root, path, b'a')
            try:
                proof.project_cache_leaf(second_root, 'missing.txt', b'missing')
            except AssertionError:
                pass
            return current

        def project_cache_nested_pending_refuse(root, path, current):
            proof.project_cache_leaf(root, path, b'c')
            proof.project_cache_leaf(root, path, b'd')
            raise AssertionError('synthetic nested pending refusal')

        def project_cache_caught_pending(root, path, current):
            proof.project_cache_leaf(root, path, b'a')
            proof.project_cache_leaf(root, path, b'b')
            try:
                proof.project_cache_nested_pending_refuse(root, path, b'raise')
            except AssertionError:
                pass
            return current

        proof.project_cache_leaf = project_cache_leaf
        proof.project_cache_many = project_cache_many
        proof.project_cache_touch = project_cache_touch
        proof.project_cache_refuse = project_cache_refuse
        proof.project_cache_interleaved = project_cache_interleaved
        proof.project_cache_full_interleaved = project_cache_full_interleaved
        proof.project_cache_raise = project_cache_raise
        proof.project_cache_caught_touch = project_cache_caught_touch
        proof.project_cache_cross_root_open = project_cache_cross_root_open
        proof.project_cache_nested_pending_refuse = project_cache_nested_pending_refuse
        proof.project_cache_caught_pending = project_cache_caught_pending
        proof._PROJECTION_CACHE_LIMIT = 2
        try:
            with proof.verification_projection_cache(fixture_root):
                assert proof.project_cache_many(
                    fixture_root, 'exact.txt', b'outer') == b'outer'
            assert leaf_calls == [b'a', b'b', b'c', b'a']
            assert proof._LAST_PROJECTION_CACHE_MAX == 2

            leaf_calls.clear()
            with proof.verification_projection_cache(fixture_root):
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'a') == b'a'
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'b') == b'b'
                assert proof.project_cache_touch(
                    fixture_root, 'exact.txt', b'c') == b'c'
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'a') == b'a'
            assert leaf_calls == [b'a', b'b']
            assert proof._LAST_PROJECTION_CACHE_MAX == 2

            leaf_calls.clear()
            with proof.verification_projection_cache(fixture_root):
                refuses('Bounded transaction never publishes a refused outer chain',
                        lambda: proof.project_cache_refuse(
                            fixture_root, 'exact.txt', b'refuse'))
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'c') == b'c'
            assert leaf_calls == [b'a', b'b', b'c', b'c']
            assert proof._LAST_PROJECTION_CACHE_MAX == 2

            leaf_calls.clear()
            with proof.verification_projection_cache(fixture_root):
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'b') == b'b'
                assert proof.project_cache_interleaved(
                    fixture_root, 'exact.txt', b'c') == b'c'
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'b') == b'b'
            assert leaf_calls == [b'b', b'a']
            assert proof._LAST_PROJECTION_CACHE_MAX == 2

            leaf_calls.clear()
            with proof.verification_projection_cache(fixture_root):
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'a') == b'a'
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'b') == b'b'
                assert proof.project_cache_caught_touch(
                    fixture_root, 'exact.txt', b'c') == b'c'
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'a') == b'a'
            assert leaf_calls == [b'a', b'b', b'a']

            leaf_calls.clear()
            with proof.verification_projection_cache(fixture_root):
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'a') == b'a'
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'b') == b'b'
                assert proof.project_cache_cross_root_open(
                    fixture_root, 'exact.txt', b'c') == b'c'
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'a') == b'a'
            assert leaf_calls == [b'a', b'b', b'a']

            leaf_calls.clear()
            with proof.verification_projection_cache(fixture_root):
                assert proof.project_cache_caught_pending(
                    fixture_root, 'exact.txt', b'outer') == b'outer'
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'b') == b'b'
            assert leaf_calls == [b'a', b'b', b'c', b'd', b'b']
            assert proof._LAST_PROJECTION_CACHE_MAX == 2

            proof._PROJECTION_CACHE_LIMIT = 3
            leaf_calls.clear()
            with proof.verification_projection_cache(fixture_root):
                for value in (b'x', b'y', b'z'):
                    assert proof.project_cache_leaf(
                        fixture_root, 'exact.txt', value) == value
                assert proof.project_cache_full_interleaved(
                    fixture_root, 'exact.txt', b'c') == b'c'
                assert proof.project_cache_leaf(
                    fixture_root, 'exact.txt', b'x') == b'x'
            assert leaf_calls == [b'x', b'y', b'z', b'a']
            assert proof._LAST_PROJECTION_CACHE_MAX == 3
        finally:
            proof._PROJECTION_CACHE_LIMIT = original_limit
            del proof.project_cache_caught_pending
            del proof.project_cache_nested_pending_refuse
            del proof.project_cache_cross_root_open
            del proof.project_cache_caught_touch
            del proof.project_cache_raise
            del proof.project_cache_full_interleaved
            del proof.project_cache_interleaved
            del proof.project_cache_refuse
            del proof.project_cache_touch
            del proof.project_cache_many
            del proof.project_cache_leaf
        assert not proof._ACTIVE_ROOT_KEYS
        passed('Caught nested refusal resets the bounded transaction overlay')
        passed('Transactional projection staging and committed recency retain the strict LRU bound')
    passed('Bound projection cache preserves fresh reads, invalidation and root isolation')
    proof_drift = (proof.RECEIPT, proof.VERIFIER, proof.REGRESSION)
    assert proof.parse_tracked_source_drift(
        b'\0'.join(path.encode('utf-8') for path in proof_drift) + b'\0') == proof_drift
    for label, raw in (
        ('missing NUL terminator', proof.VERIFIER.encode('utf-8')),
        ('empty path', b'\0'),
        ('duplicate path', proof.VERIFIER.encode('utf-8') + b'\0'
         + proof.VERIFIER.encode('utf-8') + b'\0'),
        ('noncanonical path', b'tests//combined_source_composition.py\0'),
        ('parent traversal', b'../combined_source_composition.py\0'),
        ('non-UTF-8 path', b'tests/\xff.py\0'),
    ):
        refuses('Tracked-source preflight refuses ' + label,
                lambda raw=raw: proof.parse_tracked_source_drift(raw))
    passed('Tracked-source preflight parses only canonical NUL-delimited paths')
    original_component_match = proof.current_component_source_matches
    original_union_index_check = proof.require_component_union_index_unchanged
    union_events = []

    def observed_component_match(*args, **kwargs):
        matched = original_component_match(*args, **kwargs)
        if matched:
            union_events.append('component')
        return matched

    def observed_union_index_check(*args, **kwargs):
        union_events.append('index')
        return original_union_index_check(*args, **kwargs)

    proof.current_component_source_matches = observed_component_match
    proof.require_component_union_index_unchanged = observed_union_index_check
    try:
        current_report = proof.verify_current(root)
    finally:
        proof.current_component_source_matches = original_component_match
        proof.require_component_union_index_unchanged = original_union_index_check
    beta2_report_name = 'Exact beta.2 successor binds 144 modified paths and 35 additions'
    assert ([row['name'] for row in current_report].count(beta2_report_name) == 1
            and current_report[0] == {'name': beta2_report_name, 'passed': True})
    passed('Current acceptance reports the exact beta.2 source path counts')
    assert (union_events.count('component') > 0
            and union_events.count('index') == 3
            and union_events[0] == 'index'
            and union_events[-2:] == ['index', 'index'])
    passed('Actual current combined checkout brackets component traversal with the authenticated index')
    with proof.beta2_projection(root), proof.revision_history_projection(root), proof.cloud_init_diagnostic_projection(root), proof.mail_schema_count_fix_projection(root):
        assert (proof.notification_acceptance_checkout_head(root)
                == proof.COMPONENT_FAST_PATH_BASE)
    passed('Authenticated component proof projects notification history to exact verified main')
    assert (proof.git(root, 'rev-parse', proof.COMPONENT_FAST_PATH_BASE + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_BASE_TREE
            and proof.git(root, 'rev-parse', proof.COMPONENT_FAST_PATH_SOURCE + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_PREDECESSOR_PROOF + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_PREDECESSOR_PROOF_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_CORRECTION_SOURCE + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_CORRECTION_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_REJECTED_PROOF + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_REJECTED_PROOF_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_HANDOFF_SOURCE + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_HANDOFF_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_PREFLIGHT_REJECTED_PROOF + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_PREFLIGHT_REJECTED_PROOF_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_PREFLIGHT_CORRECTION_SOURCE + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_PREFLIGHT_CORRECTION_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_RECOVERY_REJECTED_PROOF + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_RECOVERY_REJECTED_PROOF_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_RECOVERY_CORRECTION_SOURCE + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_RECOVERY_CORRECTION_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_INVENTORY_REJECTED_PROOF + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_INVENTORY_REJECTED_PROOF_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_INVENTORY_CORRECTION_SOURCE + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_INVENTORY_CORRECTION_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_REVIEW_REJECTED_PROOF + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_REVIEW_REJECTED_PROOF_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_REVIEW_CORRECTION_SOURCE + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_REVIEW_CORRECTION_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_SELF_HASH_REJECTED_PROOF + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_SELF_HASH_REJECTED_PROOF_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_SELF_HASH_CORRECTION_SOURCE + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_SELF_HASH_CORRECTION_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.COMPONENT_FAST_PATH_FINAL_REVIEW_REJECTED_PROOF + '^{tree}')
            .decode().strip() == proof.COMPONENT_FAST_PATH_FINAL_REVIEW_REJECTED_PROOF_TREE)
    def validate_component_fast_path_current():
        with proof.beta2_projection(root), proof.revision_history_projection(root), proof.cloud_init_diagnostic_projection(root), proof.mail_schema_count_fix_projection(root):
            with proof.project_workflow_projection(root):
                return proof.validate_component_fast_path_source(root)

    for attribute, label in (
        ('COMPONENT_FAST_PATH_BASE', 'base commit'),
        ('COMPONENT_FAST_PATH_BASE_TREE', 'base tree'),
        ('COMPONENT_FAST_PATH_SOURCE', 'implementation commit'),
        ('COMPONENT_FAST_PATH_SOURCE_TREE', 'implementation tree'),
        ('COMPONENT_FAST_PATH_PREDECESSOR_PROOF', 'predecessor proof commit'),
        ('COMPONENT_FAST_PATH_PREDECESSOR_PROOF_TREE', 'predecessor proof tree'),
        ('COMPONENT_FAST_PATH_CORRECTION_SOURCE', 'review correction commit'),
        ('COMPONENT_FAST_PATH_CORRECTION_SOURCE_TREE', 'review correction tree'),
        ('COMPONENT_FAST_PATH_REJECTED_PROOF', 'rejected proof commit'),
        ('COMPONENT_FAST_PATH_REJECTED_PROOF_TREE', 'rejected proof tree'),
        ('COMPONENT_FAST_PATH_HANDOFF_SOURCE', 'handoff correction commit'),
        ('COMPONENT_FAST_PATH_HANDOFF_SOURCE_TREE', 'handoff correction tree'),
        ('COMPONENT_FAST_PATH_PREFLIGHT_REJECTED_PROOF', 'preflight-rejected proof commit'),
        ('COMPONENT_FAST_PATH_PREFLIGHT_REJECTED_PROOF_TREE', 'preflight-rejected proof tree'),
        ('COMPONENT_FAST_PATH_PREFLIGHT_CORRECTION_SOURCE', 'preflight correction commit'),
        ('COMPONENT_FAST_PATH_PREFLIGHT_CORRECTION_SOURCE_TREE', 'preflight correction tree'),
        ('COMPONENT_FAST_PATH_RECOVERY_REJECTED_PROOF', 'recovery-rejected proof commit'),
        ('COMPONENT_FAST_PATH_RECOVERY_REJECTED_PROOF_TREE', 'recovery-rejected proof tree'),
        ('COMPONENT_FAST_PATH_RECOVERY_CORRECTION_SOURCE', 'recovery correction commit'),
        ('COMPONENT_FAST_PATH_RECOVERY_CORRECTION_SOURCE_TREE', 'recovery correction tree'),
        ('COMPONENT_FAST_PATH_INVENTORY_REJECTED_PROOF', 'inventory-rejected proof commit'),
        ('COMPONENT_FAST_PATH_INVENTORY_REJECTED_PROOF_TREE', 'inventory-rejected proof tree'),
        ('COMPONENT_FAST_PATH_INVENTORY_CORRECTION_SOURCE', 'inventory correction commit'),
        ('COMPONENT_FAST_PATH_INVENTORY_CORRECTION_SOURCE_TREE', 'inventory correction tree'),
        ('COMPONENT_FAST_PATH_REVIEW_REJECTED_PROOF', 'review-rejected proof commit'),
        ('COMPONENT_FAST_PATH_REVIEW_REJECTED_PROOF_TREE', 'review-rejected proof tree'),
        ('COMPONENT_FAST_PATH_REVIEW_CORRECTION_SOURCE', 'final-review correction commit'),
        ('COMPONENT_FAST_PATH_REVIEW_CORRECTION_SOURCE_TREE', 'final-review correction tree'),
        ('COMPONENT_FAST_PATH_SELF_HASH_REJECTED_PROOF', 'self-hash-rejected proof commit'),
        ('COMPONENT_FAST_PATH_SELF_HASH_REJECTED_PROOF_TREE', 'self-hash-rejected proof tree'),
        ('COMPONENT_FAST_PATH_SELF_HASH_CORRECTION_SOURCE', 'self-hash correction commit'),
        ('COMPONENT_FAST_PATH_SELF_HASH_CORRECTION_SOURCE_TREE', 'self-hash correction tree'),
        ('COMPONENT_FAST_PATH_FINAL_REVIEW_REJECTED_PROOF',
         'final-review-rejected proof commit'),
        ('COMPONENT_FAST_PATH_FINAL_REVIEW_REJECTED_PROOF_TREE',
         'final-review-rejected proof tree'),
    ):
        original = getattr(proof, attribute)
        try:
            setattr(proof, attribute, '0' * 40)
            refuses('Refuses substituted component fast-path ' + label,
                    validate_component_fast_path_current)
        finally:
            setattr(proof, attribute, original)
    original_paths = proof.COMPONENT_FAST_PATH_SOURCE_PATHS
    try:
        proof.COMPONENT_FAST_PATH_SOURCE_PATHS = frozenset(
            set(original_paths) | {proof.RECEIPT})
        refuses('Refuses expanded component fast-path implementation path set',
                validate_component_fast_path_current)
    finally:
        proof.COMPONENT_FAST_PATH_SOURCE_PATHS = original_paths
    original_hashes = proof.COMPONENT_FAST_PATH_SOURCE_SHA256
    try:
        proof.COMPONENT_FAST_PATH_SOURCE_SHA256 = {
            **original_hashes,
            proof.REGRESSION: '0' * 64,
        }
        refuses('Refuses substituted component fast-path implementation digest',
                validate_component_fast_path_current)
    finally:
        proof.COMPONENT_FAST_PATH_SOURCE_SHA256 = original_hashes
    for paths_attribute, label in (
        ('COMPONENT_FAST_PATH_PREDECESSOR_PROOF_PATHS', 'predecessor proof'),
        ('COMPONENT_FAST_PATH_CORRECTION_PATHS', 'review correction'),
        ('COMPONENT_FAST_PATH_REJECTED_PROOF_PATHS', 'rejected proof'),
        ('COMPONENT_FAST_PATH_HANDOFF_SOURCE_PATHS', 'handoff correction'),
        ('COMPONENT_FAST_PATH_PREFLIGHT_REJECTED_PROOF_PATHS',
         'preflight-rejected proof'),
        ('COMPONENT_FAST_PATH_PREFLIGHT_CORRECTION_PATHS', 'preflight correction'),
        ('COMPONENT_FAST_PATH_RECOVERY_REJECTED_PROOF_PATHS',
         'recovery-rejected proof'),
        ('COMPONENT_FAST_PATH_RECOVERY_CORRECTION_PATHS', 'recovery correction'),
        ('COMPONENT_FAST_PATH_INVENTORY_REJECTED_PROOF_PATHS',
         'inventory-rejected proof'),
        ('COMPONENT_FAST_PATH_INVENTORY_CORRECTION_PATHS', 'inventory correction'),
        ('COMPONENT_FAST_PATH_REVIEW_REJECTED_PROOF_PATHS', 'review-rejected proof'),
        ('COMPONENT_FAST_PATH_REVIEW_CORRECTION_PATHS', 'final-review correction'),
        ('COMPONENT_FAST_PATH_SELF_HASH_REJECTED_PROOF_PATHS', 'self-hash-rejected proof'),
        ('COMPONENT_FAST_PATH_SELF_HASH_CORRECTION_PATHS', 'self-hash correction'),
        ('COMPONENT_FAST_PATH_FINAL_REVIEW_REJECTED_PROOF_PATHS',
         'final-review-rejected proof'),
        ('COMPONENT_FAST_PATH_PROOF_PATHS', 'final proof'),
    ):
        original_paths = getattr(proof, paths_attribute)
        try:
            setattr(proof, paths_attribute,
                    frozenset(set(original_paths) | {'unexpected.txt'}))
            refuses('Refuses expanded component fast-path ' + label + ' path set',
                    validate_component_fast_path_current)
        finally:
            setattr(proof, paths_attribute, original_paths)
    for hashes_attribute, label in (
        ('COMPONENT_FAST_PATH_PREDECESSOR_PROOF_SHA256', 'predecessor proof'),
        ('COMPONENT_FAST_PATH_CORRECTION_SHA256', 'review correction'),
        ('COMPONENT_FAST_PATH_REJECTED_PROOF_SHA256', 'rejected proof'),
        ('COMPONENT_FAST_PATH_HANDOFF_SOURCE_SHA256', 'handoff correction'),
        ('COMPONENT_FAST_PATH_PREFLIGHT_REJECTED_PROOF_SHA256',
         'preflight-rejected proof'),
        ('COMPONENT_FAST_PATH_PREFLIGHT_CORRECTION_SHA256', 'preflight correction'),
        ('COMPONENT_FAST_PATH_RECOVERY_REJECTED_PROOF_SHA256',
         'recovery-rejected proof'),
        ('COMPONENT_FAST_PATH_RECOVERY_CORRECTION_SHA256', 'recovery correction'),
        ('COMPONENT_FAST_PATH_INVENTORY_REJECTED_PROOF_SHA256',
         'inventory-rejected proof'),
        ('COMPONENT_FAST_PATH_INVENTORY_CORRECTION_SHA256', 'inventory correction'),
        ('COMPONENT_FAST_PATH_REVIEW_REJECTED_PROOF_SHA256', 'review-rejected proof'),
        ('COMPONENT_FAST_PATH_REVIEW_CORRECTION_SHA256', 'final-review correction'),
        ('COMPONENT_FAST_PATH_SELF_HASH_REJECTED_PROOF_SHA256', 'self-hash-rejected proof'),
        ('COMPONENT_FAST_PATH_SELF_HASH_CORRECTION_SHA256', 'self-hash correction'),
        ('COMPONENT_FAST_PATH_FINAL_REVIEW_REJECTED_PROOF_SHA256',
         'final-review-rejected proof'),
    ):
        original_hashes = getattr(proof, hashes_attribute)
        target = next(iter(original_hashes))
        try:
            setattr(proof, hashes_attribute,
                    {**original_hashes, target: '0' * 64})
            refuses('Refuses substituted component fast-path ' + label + ' digest',
                    validate_component_fast_path_current)
        finally:
            setattr(proof, hashes_attribute, original_hashes)
    original_recovery_paths = proof.COMPONENT_FAST_PATH_RECOVERY_PATHS
    try:
        proof.COMPONENT_FAST_PATH_RECOVERY_PATHS = frozenset()
        refuses('Recovery successor refuses missing component fast-path handoff admission',
                lambda: proof.validate_pr391_recovery_successor(root))
        proof.COMPONENT_FAST_PATH_RECOVERY_PATHS = (
            original_recovery_paths | {'unexpected.txt'})
        refuses('Recovery successor refuses expanded component fast-path handoff admission',
                lambda: proof.validate_pr391_recovery_successor(root))
    finally:
        proof.COMPONENT_FAST_PATH_RECOVERY_PATHS = original_recovery_paths
    original_additions = proof.COMPONENT_FAST_PATH_ADDITIONS
    allowed_paths = proof.component_union_allowed_paths(root, {})
    assert proof.COMPONENT_FAST_PATH_HANDOFF in allowed_paths
    try:
        proof.COMPONENT_FAST_PATH_ADDITIONS = frozenset()
        refuses('Composition path inventory refuses missing fast-path handoff admission',
                lambda: proof.require(
                    proof.component_union_allowed_paths(root, {}) == allowed_paths,
                    'Component fast-path handoff admission is missing'))
        proof.COMPONENT_FAST_PATH_ADDITIONS = original_additions | {'unexpected.txt'}
        refuses('Composition path inventory refuses expanded fast-path handoff admission',
                lambda: proof.require(
                    proof.component_union_allowed_paths(root, {}) == allowed_paths,
                    'Component fast-path handoff admission expanded'))
    finally:
        proof.COMPONENT_FAST_PATH_ADDITIONS = original_additions
    direct_head = 'a' * 40
    direct_tree = 'b' * 40
    assert proof.validate_component_fast_path_checkout_history(
        direct_head, [proof.COMPONENT_FAST_PATH_FINAL_REVIEW_REJECTED_PROOF], direct_tree,
        direct_head, [proof.COMPONENT_FAST_PATH_FINAL_REVIEW_REJECTED_PROOF], direct_tree
    ) == direct_head
    assert proof.validate_component_fast_path_checkout_history(
        'c' * 40, [proof.COMPONENT_FAST_PATH_BASE, direct_head], direct_tree,
        direct_head, [proof.COMPONENT_FAST_PATH_FINAL_REVIEW_REJECTED_PROOF], direct_tree
    ) == direct_head
    passed('Component fast path admits direct proof and exact tree-identical merge')
    refuses('Component fast-path proof refuses a non-direct parent',
            lambda: proof.validate_component_fast_path_checkout_history(
                direct_head, [proof.COMPONENT_FAST_PATH_BASE], direct_tree,
                direct_head, [proof.COMPONENT_FAST_PATH_BASE], direct_tree))
    refuses('Component fast-path proof refuses an extra merge parent',
            lambda: proof.validate_component_fast_path_checkout_history(
                'c' * 40,
                [proof.COMPONENT_FAST_PATH_BASE, direct_head, 'd' * 40],
                direct_tree, direct_head,
                [proof.COMPONENT_FAST_PATH_FINAL_REVIEW_REJECTED_PROOF], direct_tree))
    refuses('Component fast-path proof refuses a changed merge base',
            lambda: proof.validate_component_fast_path_checkout_history(
                'c' * 40, ['d' * 40, direct_head], direct_tree,
                direct_head, [proof.COMPONENT_FAST_PATH_FINAL_REVIEW_REJECTED_PROOF], direct_tree))
    refuses('Component fast-path proof refuses a non-direct branch head',
            lambda: proof.validate_component_fast_path_checkout_history(
                'c' * 40, [proof.COMPONENT_FAST_PATH_BASE, direct_head],
                direct_tree, direct_head,
                [proof.COMPONENT_FAST_PATH_BASE], direct_tree))
    refuses('Component fast-path proof refuses a changed merge tree',
            lambda: proof.validate_component_fast_path_checkout_history(
                'c' * 40, [proof.COMPONENT_FAST_PATH_BASE, direct_head],
                'd' * 40, direct_head,
                [proof.COMPONENT_FAST_PATH_FINAL_REVIEW_REJECTED_PROOF], direct_tree))
    original_actual_ordinary = proof.actual_ordinary

    def altered_component_fast_path_handoff(root_value, path):
        value = original_actual_ordinary(root_value, path)
        if path == proof.COMPONENT_FAST_PATH_HANDOFF:
            return value + b'\nUNREVIEWED FINAL HANDOFF CONTENT\n'
        return value

    proof.actual_ordinary = altered_component_fast_path_handoff
    try:
        refuses('Refuses arbitrary final handoff content',
                validate_component_fast_path_current)
    finally:
        proof.actual_ordinary = original_actual_ordinary
    original_final_handoff_hash = proof.COMPONENT_FAST_PATH_FINAL_HANDOFF_SHA256
    try:
        proof.COMPONENT_FAST_PATH_FINAL_HANDOFF_SHA256 = '0' * 64
        refuses('Refuses substituted final handoff digest',
                validate_component_fast_path_current)
    finally:
        proof.COMPONENT_FAST_PATH_FINAL_HANDOFF_SHA256 = original_final_handoff_hash
    assert (proof.git(root, 'rev-parse', proof.NOTIFICATION_ACCEPTANCE_BASE + '^{tree}')
            .decode().strip() == proof.NOTIFICATION_ACCEPTANCE_BASE_TREE
            and proof.git(root, 'rev-parse', proof.NOTIFICATION_ACCEPTANCE_SOURCE + '^{tree}')
            .decode().strip() == proof.NOTIFICATION_ACCEPTANCE_SOURCE_TREE)
    def validate_notification_acceptance_current():
        with proof.beta2_projection(root), proof.revision_history_projection(root), proof.cloud_init_diagnostic_projection(root), proof.mail_schema_count_fix_projection(root):
            with proof.project_workflow_projection(root):
                return proof.validate_notification_acceptance_source(root)

    with proof.beta2_projection(root), proof.revision_history_projection(root), proof.cloud_init_diagnostic_projection(root), proof.mail_schema_count_fix_projection(root):
        with proof.project_workflow_projection(root):
            with proof.notification_acceptance_projection(root):
                for path in proof.NOTIFICATION_ACCEPTANCE_MODIFIED:
                    assert (proof.ordinary(root, path)
                            == proof.git(root, 'cat-file', 'blob',
                                         proof.NOTIFICATION_ACCEPTANCE_BASE + ':' + path))
    passed('Notification acceptance projection restores both exact verified-main paths')
    for attribute, label in (
        ('NOTIFICATION_ACCEPTANCE_BASE_TREE', 'base tree'),
        ('NOTIFICATION_ACCEPTANCE_MERGE', 'merge commit'),
        ('NOTIFICATION_ACCEPTANCE_MERGE_TREE', 'merge tree'),
        ('NOTIFICATION_ACCEPTANCE_BYPASS_FIX', 'bypass-fix commit'),
        ('NOTIFICATION_ACCEPTANCE_BYPASS_FIX_TREE', 'bypass-fix tree'),
        ('NOTIFICATION_ACCEPTANCE_STEP_BINDING', 'step-binding commit'),
        ('NOTIFICATION_ACCEPTANCE_STEP_BINDING_TREE', 'step-binding tree'),
        ('NOTIFICATION_ACCEPTANCE_SOURCE', 'source commit'),
        ('NOTIFICATION_ACCEPTANCE_SOURCE_TREE', 'source tree'),
        ('NOTIFICATION_ACCEPTANCE_REJECTED_PROOF', 'rejected proof commit'),
        ('NOTIFICATION_ACCEPTANCE_REJECTED_PROOF_TREE', 'rejected proof tree'),
        ('NOTIFICATION_ACCEPTANCE_HOSTED_REJECTED_PROOF',
         'hosted-rejected proof commit'),
        ('NOTIFICATION_ACCEPTANCE_HOSTED_REJECTED_PROOF_TREE',
         'hosted-rejected proof tree'),
    ):
        original = getattr(proof, attribute)
        try:
            setattr(proof, attribute, '0' * len(original))
            refuses('Refuses substituted notification acceptance ' + label,
                    validate_notification_acceptance_current)
        finally:
            setattr(proof, attribute, original)
    direct_head = 'f' * 40
    direct_tree = 'd' * 40
    assert proof.validate_notification_acceptance_checkout_history(
        direct_head, [proof.NOTIFICATION_ACCEPTANCE_HOSTED_REJECTED_PROOF],
        direct_tree, direct_head,
        [proof.NOTIFICATION_ACCEPTANCE_HOSTED_REJECTED_PROOF], direct_tree
    ) == direct_head
    assert proof.validate_notification_acceptance_checkout_history(
        'c' * 40, [proof.NOTIFICATION_ACCEPTANCE_BASE, direct_head],
        direct_tree, direct_head,
        [proof.NOTIFICATION_ACCEPTANCE_HOSTED_REJECTED_PROOF], direct_tree
    ) == direct_head
    passed('Notification acceptance admits direct correction and exact tree-identical PR merge')
    refuses('Notification acceptance proof refuses a non-direct parent',
            lambda: proof.validate_notification_acceptance_checkout_history(
                direct_head, [proof.NOTIFICATION_ACCEPTANCE_REJECTED_PROOF],
                direct_tree, direct_head,
                [proof.NOTIFICATION_ACCEPTANCE_REJECTED_PROOF], direct_tree))
    refuses('Notification acceptance proof refuses an extra merge parent',
            lambda: proof.validate_notification_acceptance_checkout_history(
                'c' * 40,
                [proof.NOTIFICATION_ACCEPTANCE_BASE, direct_head, 'e' * 40],
                direct_tree, direct_head,
                [proof.NOTIFICATION_ACCEPTANCE_HOSTED_REJECTED_PROOF], direct_tree))
    refuses('Notification acceptance proof refuses a changed PR base parent',
            lambda: proof.validate_notification_acceptance_checkout_history(
                'c' * 40, ['e' * 40, direct_head], direct_tree,
                direct_head, [proof.NOTIFICATION_ACCEPTANCE_HOSTED_REJECTED_PROOF],
                direct_tree))
    refuses('Notification acceptance proof refuses a non-direct PR branch head',
            lambda: proof.validate_notification_acceptance_checkout_history(
                'c' * 40, [proof.NOTIFICATION_ACCEPTANCE_BASE, direct_head],
                direct_tree, direct_head,
                [proof.NOTIFICATION_ACCEPTANCE_REJECTED_PROOF], direct_tree))
    refuses('Notification acceptance proof refuses a changed PR merge tree',
            lambda: proof.validate_notification_acceptance_checkout_history(
                'c' * 40, [proof.NOTIFICATION_ACCEPTANCE_BASE, direct_head],
                'b' * 40, direct_head,
                [proof.NOTIFICATION_ACCEPTANCE_HOSTED_REJECTED_PROOF], direct_tree))
    assert (proof.git(root, 'rev-parse', proof.CLOUD_INIT_TERMINAL_BASE + '^{tree}')
            .decode().strip() == proof.CLOUD_INIT_TERMINAL_BASE_TREE
            and proof.git(root, 'rev-parse', proof.CLOUD_INIT_TERMINAL_SOURCE + '^{tree}')
            .decode().strip() == proof.CLOUD_INIT_TERMINAL_SOURCE_TREE)
    with proof.beta2_projection(root), proof.revision_history_projection(root), proof.cloud_init_diagnostic_projection(root), proof.mail_schema_count_fix_projection(root):
        with proof.project_workflow_projection(root):
            with proof.notification_acceptance_projection(root):
                repair_path = '.github/scripts/prepare_ubuntu_apt.py'
                repair_oid = proof._BETA2_WORKTREE_OIDS[repair_path]
                try:
                    proof._BETA2_WORKTREE_OIDS[repair_path] = '0' * 40
                    refuses('Cloud-init terminal projection rejects substituted beta.2 repair authority',
                            lambda: proof.validate_cloud_init_terminal_source(root))
                finally:
                    proof._BETA2_WORKTREE_OIDS[repair_path] = repair_oid
                with proof.cloud_init_terminal_projection(root):
                    for path in proof.CLOUD_INIT_TERMINAL_MODIFIED:
                        assert (proof.ordinary(root, path)
                                == proof.git(root, 'cat-file', 'blob',
                                             proof.CLOUD_INIT_TERMINAL_BASE + ':' + path))
    passed('Cloud-init terminal projection restores both exact predecessor paths')
    for attribute, label in (
        ('CLOUD_INIT_TERMINAL_BASE_TREE', 'base tree'),
        ('CLOUD_INIT_TERMINAL_SOURCE_TREE', 'source tree'),
        ('CLOUD_INIT_TERMINAL_SOURCE', 'source commit'),
        ('CLOUD_INIT_TERMINAL_REJECTED_PROOF', 'rejected proof commit'),
        ('CLOUD_INIT_TERMINAL_REJECTED_PROOF_TREE', 'rejected proof tree'),
        ('CLOUD_INIT_TERMINAL_CORRECTION_SOURCE', 'correction source commit'),
        ('CLOUD_INIT_TERMINAL_CORRECTION_SOURCE_TREE', 'correction source tree'),
        ('CLOUD_INIT_TERMINAL_PROOF', 'proof commit'),
        ('CLOUD_INIT_TERMINAL_PROOF_TREE', 'proof tree'),
        ('CLOUD_INIT_DISABLED_STAGE_SOURCE', 'disabled-stage source commit'),
        ('CLOUD_INIT_DISABLED_STAGE_SOURCE_TREE', 'disabled-stage source tree'),
        ('CLOUD_INIT_DISABLED_STAGE_CORRECTION_SOURCE', 'disabled-stage correction commit'),
        ('CLOUD_INIT_DISABLED_STAGE_CORRECTION_SOURCE_TREE', 'disabled-stage correction tree'),
        ('CLOUD_INIT_TERMINAL_SCRIPT_SHA256', 'script identity'),
        ('CLOUD_INIT_TERMINAL_CONTRACT_SHA256', 'contract identity'),
    ):
        original = getattr(proof, attribute)
        try:
            setattr(proof, attribute, '0' * len(original))
            def validate_cloud_init_current():
                with proof.beta2_projection(root), proof.revision_history_projection(root), proof.cloud_init_diagnostic_projection(root), proof.mail_schema_count_fix_projection(root):
                    with proof.project_workflow_projection(root):
                        with proof.notification_acceptance_projection(root):
                            return proof.validate_cloud_init_terminal_source(root)

            refuses('Refuses substituted cloud-init terminal ' + label,
                    validate_cloud_init_current)
        finally:
            setattr(proof, attribute, original)
    assert (proof.git(root, 'rev-parse', proof.PROJECT_PROGRESS_BASE + '^{tree}')
            .decode().strip() == proof.PROJECT_PROGRESS_BASE_TREE
            and proof.git(root, 'rev-parse', proof.PROJECT_PROGRESS_SOURCE + '^{tree}')
            .decode().strip() == proof.PROJECT_PROGRESS_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.PROJECT_PROGRESS_PREDECESSOR_PROOF + '^{tree}')
            .decode().strip() == proof.PROJECT_PROGRESS_PREDECESSOR_PROOF_TREE
            and proof.git(root, 'rev-parse',
                          proof.PROJECT_PROGRESS_CORRECTION_SOURCE + '^{tree}')
            .decode().strip() == proof.PROJECT_PROGRESS_CORRECTION_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.PROJECT_PROGRESS_REVIEW_PREDECESSOR_PROOF + '^{tree}')
            .decode().strip() == proof.PROJECT_PROGRESS_REVIEW_PREDECESSOR_PROOF_TREE
            and proof.git(root, 'rev-parse',
                          proof.PROJECT_PROGRESS_HANDOFF_CORRECTION_SOURCE + '^{tree}')
            .decode().strip() == proof.PROJECT_PROGRESS_HANDOFF_CORRECTION_SOURCE_TREE)
    progress_workflow = (root / '.github/workflows/project-progress.yml').read_text(
        encoding='utf-8')
    progress_inputs = (
        '.github/workflows/project-progress.yml',
        proof.PROJECT_PROGRESS_HANDOFF,
        proof.RECEIPT,
        'foundation/projects/ProjectProgressEvent.php',
        'foundation/projects/ProjectSnapshot.php',
        'site/includes/foundation/projects/ProjectProgressEvent.php',
        'site/includes/foundation/projects/ProjectSnapshot.php',
        proof.INVENTORY,
        proof.VERIFIER,
        proof.REGRESSION,
        'tests/project-progress/**',
    )
    assert all(progress_workflow.count("      - '" + path + "'") == 2
               for path in progress_inputs)
    passed('Focused project-progress workflow admits every application, handoff, and proof input')
    assert (proof.git(root, 'rev-parse', proof.MAIL_SCHEMA_COUNT_FIX_BASE + '^{tree}')
            .decode().strip() == proof.MAIL_SCHEMA_COUNT_FIX_BASE_TREE
            and proof.git(root, 'rev-parse',
                          proof.MAIL_SCHEMA_COUNT_FIX_SOURCE + '^{tree}')
            .decode().strip() == proof.MAIL_SCHEMA_COUNT_FIX_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.PROJECT_PROGRESS_REQUIRE_ONCE_SOURCE + '^{tree}')
            .decode().strip() == proof.PROJECT_PROGRESS_REQUIRE_ONCE_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.ACTIVITY_COLLATION_SOURCE + '^{tree}')
            .decode().strip() == proof.ACTIVITY_COLLATION_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.CURRENT_SOURCE_REJECTED_PROOF + '^{tree}')
            .decode().strip() == proof.CURRENT_SOURCE_REJECTED_PROOF_TREE
            and proof.git(root, 'rev-parse',
                          proof.ACTIVITY_COUNT_SOURCE + '^{tree}')
            .decode().strip() == proof.ACTIVITY_COUNT_SOURCE_TREE
            and proof.git(root, 'rev-parse',
                          proof.CURRENT_SOURCE_PACKAGING_REJECTED_PROOF + '^{tree}')
            .decode().strip() == proof.CURRENT_SOURCE_PACKAGING_REJECTED_PROOF_TREE
            and proof.git(root, 'rev-parse',
                          proof.ACTIVITY_INVENTORY_SOURCE + '^{tree}')
            .decode().strip() == proof.ACTIVITY_INVENTORY_SOURCE_TREE)
    synthetic_proof = 'a' * 40
    synthetic_tree = 'b' * 40
    assert proof.validate_mail_schema_count_fix_checkout_history(
        synthetic_proof, [proof.ACTIVITY_INVENTORY_SOURCE], synthetic_tree,
        synthetic_proof, [proof.ACTIVITY_INVENTORY_SOURCE], synthetic_tree
    ) == synthetic_proof
    assert proof.validate_mail_schema_count_fix_checkout_history(
        'c' * 40, [proof.PROJECT_WORKFLOW_BASE, synthetic_proof], synthetic_tree,
        synthetic_proof, [proof.ACTIVITY_INVENTORY_SOURCE], synthetic_tree
    ) == synthetic_proof
    refuses('Mail schema-count proof refuses a changed direct parent',
            lambda: proof.validate_mail_schema_count_fix_checkout_history(
                synthetic_proof, ['d' * 40], synthetic_tree,
                synthetic_proof, ['d' * 40], synthetic_tree))
    refuses('Mail schema-count proof refuses a changed direct tree',
            lambda: proof.validate_mail_schema_count_fix_checkout_history(
                synthetic_proof, [proof.ACTIVITY_INVENTORY_SOURCE], 'd' * 40,
                synthetic_proof, [proof.ACTIVITY_INVENTORY_SOURCE],
                synthetic_tree))
    refuses('Mail schema-count merge refuses a changed base',
            lambda: proof.validate_mail_schema_count_fix_checkout_history(
                'c' * 40, ['d' * 40, synthetic_proof], synthetic_tree,
                synthetic_proof, [proof.ACTIVITY_INVENTORY_SOURCE],
                synthetic_tree))
    refuses('Mail schema-count merge refuses an extra parent',
            lambda: proof.validate_mail_schema_count_fix_checkout_history(
                'c' * 40,
                [proof.PROJECT_WORKFLOW_BASE, synthetic_proof, 'd' * 40],
                synthetic_tree, synthetic_proof,
                [proof.ACTIVITY_INVENTORY_SOURCE], synthetic_tree))
    refuses('Mail schema-count merge refuses reversed parents',
            lambda: proof.validate_mail_schema_count_fix_checkout_history(
                'c' * 40, [synthetic_proof, proof.PROJECT_WORKFLOW_BASE],
                synthetic_tree, synthetic_proof,
                [proof.ACTIVITY_INVENTORY_SOURCE], synthetic_tree))
    refuses('Mail schema-count merge refuses a changed tree',
            lambda: proof.validate_mail_schema_count_fix_checkout_history(
                'c' * 40, [proof.PROJECT_WORKFLOW_BASE, synthetic_proof], 'd' * 40,
                synthetic_proof, [proof.ACTIVITY_INVENTORY_SOURCE],
                synthetic_tree))
    passed('Current-source history admits only a proof directly after the reviewed inventory correction and its exact tree-identical merge')
    with proof.beta2_projection(root), proof.revision_history_projection(root), proof.cloud_init_diagnostic_projection(root), proof.mail_schema_count_fix_projection(root):
        for path in proof.MAIL_SCHEMA_COUNT_FIX_PATHS:
            predecessor = proof.git(
                root, 'cat-file', 'blob', proof.MAIL_SCHEMA_COUNT_FIX_BASE + ':' + path)
            assert proof.ordinary(root, path) == predecessor
            assert proof.mail_schema_count_fix_projected_bytes(
                root, path, predecessor) == predecessor
        assert (proof.mail_schema_count_fix_project_workflow_head(root)
                == proof.MAIL_SCHEMA_COUNT_FIX_BASE)
        assert (proof.validate_project_workflow_source(root)
                and proof.git(root, 'rev-parse', proof.PROJECT_WORKFLOW_BASE + '^{tree}')
                .decode().strip() == proof.PROJECT_WORKFLOW_BASE_TREE
                and proof.git(root, 'rev-parse', proof.PROJECT_WORKFLOW_INERT + '^{tree}')
                .decode().strip() == proof.PROJECT_WORKFLOW_INERT_TREE
                and proof.git(root, 'rev-parse', proof.PROJECT_WORKFLOW_SOURCE + '^{tree}')
                .decode().strip() == proof.PROJECT_WORKFLOW_SOURCE_TREE
                and proof.git(root, 'rev-parse', proof.PROJECT_WORKFLOW_DOCS + '^{tree}')
                .decode().strip() == proof.PROJECT_WORKFLOW_DOCS_TREE)
    passed('Current-source projection restores all ten failed-head blobs and authenticates both preserved predecessor proofs')
    assert proof.validate_project_workflow_checkout_history(
        synthetic_proof, [proof.PROJECT_WORKFLOW_DOCS], synthetic_tree,
        synthetic_proof, [proof.PROJECT_WORKFLOW_DOCS], synthetic_tree) == synthetic_proof
    assert proof.validate_project_workflow_checkout_history(
        'c' * 40, [proof.PROJECT_WORKFLOW_BASE, synthetic_proof], synthetic_tree,
        synthetic_proof, [proof.PROJECT_WORKFLOW_DOCS], synthetic_tree) == synthetic_proof
    refuses('Project-workflow proof refuses a changed direct parent',
            lambda: proof.validate_project_workflow_checkout_history(
                synthetic_proof, ['d' * 40], synthetic_tree,
                synthetic_proof, ['d' * 40], synthetic_tree))
    refuses('Project-workflow proof refuses a changed direct tree',
            lambda: proof.validate_project_workflow_checkout_history(
                synthetic_proof, [proof.PROJECT_WORKFLOW_DOCS], 'd' * 40,
                synthetic_proof, [proof.PROJECT_WORKFLOW_DOCS], synthetic_tree))
    refuses('Project-workflow merge refuses a changed base',
            lambda: proof.validate_project_workflow_checkout_history(
                'c' * 40, ['d' * 40, synthetic_proof], synthetic_tree,
                synthetic_proof, [proof.PROJECT_WORKFLOW_DOCS], synthetic_tree))
    refuses('Project-workflow merge refuses an extra parent',
            lambda: proof.validate_project_workflow_checkout_history(
                'c' * 40,
                [proof.PROJECT_WORKFLOW_BASE, synthetic_proof, 'd' * 40],
                synthetic_tree, synthetic_proof,
                [proof.PROJECT_WORKFLOW_DOCS], synthetic_tree))
    refuses('Project-workflow merge refuses reversed parents',
            lambda: proof.validate_project_workflow_checkout_history(
                'c' * 40, [synthetic_proof, proof.PROJECT_WORKFLOW_BASE],
                synthetic_tree, synthetic_proof,
                [proof.PROJECT_WORKFLOW_DOCS], synthetic_tree))
    refuses('Project-workflow merge refuses a changed tree',
            lambda: proof.validate_project_workflow_checkout_history(
                'c' * 40, [proof.PROJECT_WORKFLOW_BASE, synthetic_proof], 'd' * 40,
                synthetic_proof, [proof.PROJECT_WORKFLOW_DOCS], synthetic_tree))
    passed('Project-workflow history admits only direct proof and exact tree-identical merge')
    with proof.beta2_projection(root), proof.revision_history_projection(root), proof.cloud_init_diagnostic_projection(root), proof.mail_schema_count_fix_projection(root):
        with proof.project_workflow_projection(root):
            for path in proof.PROJECT_WORKFLOW_MODIFIED - proof.PROJECT_WORKFLOW_DOCS_MODIFIED:
                assert (proof.ordinary(root, path)
                        == proof.git(root, 'cat-file', 'blob',
                                     proof.PROJECT_WORKFLOW_BASE + ':' + path))
            for path in proof.PROJECT_WORKFLOW_DOCS_MODIFIED:
                projected = proof.ordinary(root, path)
                assert (projected
                        == proof.git(root, 'cat-file', 'blob',
                                     proof.PROJECT_WORKFLOW_DOCS + ':' + path)
                        and proof.digest(projected)
                        == proof.REL127_PROOF_SHA256[path])
                if path in proof.STAGING_BETA_MODIFIED:
                    assert (proof.admin_foundation_projected_bytes(
                                root, path, proof.actual_ordinary(root, path))
                            == proof.git(root, 'cat-file', 'blob',
                                         proof.STAGING_BETA_SOURCE + ':' + path))
                else:
                    assert projected == proof.actual_ordinary(root, path)
            assert (proof.canonical_inventory(root)
                    == proof.git(root, 'cat-file', 'blob',
                                 proof.PROJECT_WORKFLOW_BASE + ':' + proof.INVENTORY))
            tracked = set(proof.git(root, 'ls-files', '-z').decode().split('\0')) - {''}
            assert proof.PROJECT_WORKFLOW_ADDITIONS.isdisjoint(
                proof.actual_paths(root, tracked))
            assert (proof.project_workflow_component_checkout_head(root)
                    == proof.PROJECT_WORKFLOW_BASE)
    passed('Project-workflow projection restores exact verified-main runtime and retains bound status documents')
    with proof.beta2_projection(root), proof.revision_history_projection(root), proof.cloud_init_diagnostic_projection(root), proof.mail_schema_count_fix_projection(root):
        with proof.project_workflow_projection(root):
            with proof.project_progress_projection(root):
                for path in proof.PROJECT_PROGRESS_MODIFIED:
                    assert (proof.ordinary(root, path)
                            == proof.git(root, 'cat-file', 'blob',
                                         proof.PROJECT_PROGRESS_BASE + ':' + path))
                tracked = set(proof.git(root, 'ls-files', '-z').decode().split('\0')) - {''}
                assert proof.PROJECT_PROGRESS_ADDITIONS.isdisjoint(
                    proof.actual_paths(root, tracked))
                assert (proof.canonical_inventory(root)
                        == proof.git(root, 'cat-file', 'blob',
                                     proof.PROJECT_PROGRESS_BASE + ':' + proof.INVENTORY))
    passed('Project-progress projection restores the exact qualified-main inventory and removes only its additions')
    assert (proof.git(root, 'rev-parse', proof.REL127_BASE + '^{tree}').decode().strip()
            == proof.REL127_BASE_TREE
            and proof.git(root, 'rev-parse', proof.REL127_SOURCE + '^{tree}').decode().strip()
            == proof.REL127_SOURCE_TREE)
    with proof.beta2_projection(root), proof.revision_history_projection(root), proof.cloud_init_diagnostic_projection(root), proof.mail_schema_count_fix_projection(root):
        with proof.project_workflow_projection(root):
            with proof.project_progress_projection(root):
                with proof.release_127_projection(root):
                    for path in proof.REL127_MODIFIED - proof.REL127_PROOF_PROJECTED:
                        assert (proof.ordinary(root, path)
                                == proof.git(root, 'cat-file', 'blob',
                                             proof.REL127_BASE + ':' + path))
                    for path in proof.REL127_PROOF_PROJECTED:
                        assert (proof.ordinary(root, path)
                                == proof.git(root, 'cat-file', 'blob',
                                             proof.REL127_SOURCE + ':' + path))
                    tracked = set(proof.git(root, 'ls-files', '-z').decode().split('\0')) - {''}
                    assert proof.REL127_ADDITIONS.isdisjoint(proof.actual_paths(root, tracked))
                    for path in proof.BETA2_PROOF_PATHS:
                        assert (proof.ordinary(root, path)
                                == proof.actual_ordinary(root, path))
                    assert (proof.digest(proof.ordinary(root, proof.REGRESSION))
                            == proof.REGRESSION_SHA256)
    passed('REL-01 projection binds every exact modified path, removes only its additions, and leaves self-bound proof bytes current')

    for attribute, label in (
        ('REL127_BASE_TREE', 'base tree'),
        ('REL127_SOURCE_TREE', 'implementation tree'),
        ('REL127_SOURCE', 'implementation commit'),
    ):
        original = getattr(proof, attribute)
        try:
            setattr(proof, attribute, '0' * 40)
            def validate_release_current():
                with proof.beta2_projection(root), proof.revision_history_projection(root), proof.cloud_init_diagnostic_projection(root), proof.mail_schema_count_fix_projection(root):
                    with proof.project_workflow_projection(root):
                        with proof.project_progress_projection(root):
                            return proof.validate_release_127_source(root)

            refuses('Refuses substituted REL-01 ' + label,
                    validate_release_current)
        finally:
            setattr(proof, attribute, original)
    for attribute, label in (
        ('PROJECT_PROGRESS_BASE_TREE', 'base tree'),
        ('PROJECT_PROGRESS_SOURCE_TREE', 'source tree'),
        ('PROJECT_PROGRESS_SOURCE', 'source commit'),
        ('PROJECT_PROGRESS_PREDECESSOR_PROOF', 'predecessor proof commit'),
        ('PROJECT_PROGRESS_PREDECESSOR_PROOF_TREE', 'predecessor proof tree'),
        ('PROJECT_PROGRESS_CORRECTION_SOURCE', 'correction source commit'),
        ('PROJECT_PROGRESS_CORRECTION_SOURCE_TREE', 'correction source tree'),
        ('PROJECT_PROGRESS_REVIEW_PREDECESSOR_PROOF', 'review predecessor proof commit'),
        ('PROJECT_PROGRESS_REVIEW_PREDECESSOR_PROOF_TREE', 'review predecessor proof tree'),
        ('PROJECT_PROGRESS_HANDOFF_CORRECTION_SOURCE', 'handoff correction source commit'),
        ('PROJECT_PROGRESS_HANDOFF_CORRECTION_SOURCE_TREE', 'handoff correction source tree'),
    ):
        original = getattr(proof, attribute)
        try:
            setattr(proof, attribute, '0' * 40)
            def validate_progress_current():
                with proof.beta2_projection(root), proof.revision_history_projection(root), proof.cloud_init_diagnostic_projection(root), proof.mail_schema_count_fix_projection(root):
                    with proof.project_workflow_projection(root):
                        return proof.validate_project_progress_source(root)

            refuses('Refuses substituted project-progress ' + label,
                    validate_progress_current)
        finally:
            setattr(proof, attribute, original)
    assert (0 < proof._LAST_PROJECTION_CACHE_MAX
            <= proof._PROJECTION_CACHE_LIMIT == 32768
            and not proof._ACTIVE_ROOT_KEYS)
    passed('Exact projection memoization is bounded and cleared after each full proof')
    assert len(proof._TREE_ENTRIES) <= proof.TREE_ENTRY_CACHE_LIMIT == 16
    passed('Immutable parsed-tree cache remains bounded after the complete proof')
    verifier_ast = ast.parse((root / proof.VERIFIER).read_text(encoding='utf-8'))
    terminal = next(node for node in verifier_ast.body
                    if isinstance(node, ast.FunctionDef)
                    and node.name == 'project_component_union_source')
    terminal_calls = [node.func.id for node in terminal.body
                      if isinstance(node, (ast.Assign, ast.Return))
                      for call in ([node.value] if isinstance(node, (ast.Assign, ast.Return)) else [])
                      if isinstance(call, ast.Call) and isinstance(call.func, ast.Name)
                      for node in [call]]
    assert terminal_calls == [
        'project_project_workflow_source',
        'project_account_rate_boundary_source',
        'project_ux09_fixture_receipt',
        'project_ux09_identity_snapshot',
        'project_ux09_smtp_rejection',
        'project_ux09_mail_review',
        'project_ux09_cloud_proof',
        'project_ux09_security',
        'project_ux09_ci',
        'project_ux09',
    ]
    passed('Component union applies each terminal projection chain once in exact order')
    with tempfile.TemporaryDirectory(prefix='cwp-component-fast-path-') as folder:
        fixture = Path(folder)
        target = fixture / 'exact.txt'
        target.write_bytes(b'exact component bytes\n')
        subprocess.run(['git', 'init', '--quiet'], cwd=fixture, check=True)
        subprocess.run(['git', 'add', '--', 'exact.txt'], cwd=fixture, check=True)
        current = proof.ordinary(fixture, 'exact.txt')
        oid = hashlib.sha1(
            b'blob ' + str(len(current)).encode('ascii') + b'\0' + current).hexdigest()
        index_entries = proof.current_index_entries(fixture)
        assert proof.current_component_source_matches(
            fixture, 'exact.txt', current, '100644', oid, index_entries['exact.txt'])
        assert not proof.current_component_source_matches(
            fixture, 'exact.txt', current, '100644', '0' * 40,
            index_entries['exact.txt'])
        original_ordinary = proof.ordinary

        def raced_component(root_value, path):
            if Path(root_value) == fixture and path == 'exact.txt':
                return b'raced component bytes\n'
            return original_ordinary(root_value, path)

        proof.ordinary = raced_component
        try:
            refuses('Exact component-blob fast path refuses a mutable-source race',
                    lambda: proof.current_component_source_matches(
                        fixture, 'exact.txt', current, '100644', oid,
                        index_entries['exact.txt']))
        finally:
            proof.ordinary = original_ordinary
        target.write_bytes(b'staged unrelated bytes\n')
        subprocess.run(['git', 'add', '--', 'exact.txt'], cwd=fixture, check=True)
        assert not proof.current_component_source_matches(
            fixture, 'exact.txt', current, '100644', oid,
            proof.current_index_entries(fixture)['exact.txt'])
        refuses('Component union refuses a same-mode staged-blob race',
                lambda: proof.require_component_union_index_unchanged(
                    fixture, index_entries))
        target.write_bytes(current)
        subprocess.run(['git', 'add', '--', 'exact.txt'], cwd=fixture, check=True)
        restored_index = proof.current_index_entries(fixture)
        assert restored_index == index_entries
        subprocess.run(['git', 'update-index', '--chmod=+x', '--', 'exact.txt'],
                       cwd=fixture, check=True)
        assert not proof.current_component_source_matches(
            fixture, 'exact.txt', current, '100644', oid,
            proof.current_index_entries(fixture)['exact.txt'])
        refuses('Component union refuses a staged-mode race',
                lambda: proof.require_component_union_index_unchanged(
                    fixture, restored_index))
    passed('Exact component-blob fast path brackets unchanged bytes and modes')
    mail_projection = next(node for node in verifier_ast.body
                           if isinstance(node, ast.FunctionDef)
                           and node.name == 'project_mail_reply_forward_source')
    first_projection = next(node for node in mail_projection.body
                            if isinstance(node, ast.Assign))
    assert (isinstance(first_projection.value, ast.Call)
            and isinstance(first_projection.value.func, ast.Name)
            and first_projection.value.func.id == 'project_release_127_source')
    passed('Reply/Forward projection removes the exact REL-01 range before every historical adapter')
    with tempfile.TemporaryDirectory(prefix='cwp-composition-negative-') as folder:
        fixture = Path(folder) / 'source'
        subprocess.run(['git', 'clone', '--quiet', '--shared', '--no-checkout', '--local', str(root), str(fixture)], check=True)
        subprocess.run(['git', 'checkout', '--quiet', '--detach', proof.git(root, 'rev-parse', 'HEAD').decode().strip()], cwd=fixture, check=True)
        # The test also runs before the new comparison adapters are committed.
        # Copy only their finite reviewed bytes into the disposable checkout.
        for path in (proof.ADAPTERS | proof.REPAIRS | proof.ADDITIONS | proof.TICKET_ADDITIONS
                     | proof.DIAGNOSTIC_ADDITIONS | proof.DATABASE_WORKFLOW_ADDITIONS
                     | proof.CLOUD_INTAKE_ADDITIONS | proof.BETA2_CURRENT_REPAIR_PATHS | proof.UX09_MODIFIED | proof.UX09_ADDITIONS
                     | proof.UX09_CI_MODIFIED
                     | proof.ONBOARDING_MODIFIED | proof.ONBOARDING_ADDITIONS
                     | proof.NOTIFICATION_ACCEPTANCE_MODIFIED
                     | proof.CLOUD_INIT_TERMINAL_MODIFIED
                     | {proof.VERIFIER, proof.RECEIPT, proof.REGRESSION, proof.INVENTORY,
                        proof.ONBOARDING_SOURCE, proof.UX09_SOURCE_RECEIPT,
                        'tools/acceptance-contract.json'}):
            target = fixture / path
            target.parent.mkdir(parents=True, exist_ok=True)
            # Physical fixtures must retain current authenticated repair bytes,
            # not the historical bytes returned by ordinary() during projection.
            live_application_paths = (proof.APPLICATION_BOOTSTRAP_MODIFIED
                                      | proof.BETA2_RECEIPT_REPAIR_PATHS
                                      | proof.BETA2_CURRENT_REPAIR_PATHS
                                      | {'tests/account_notification_workflow_contract.py'})
            target.write_bytes(proof.actual_ordinary(root, path)
                               if path in live_application_paths
                               else proof.ordinary(root, path))
            target.chmod(0o644)
        fixture_index = proof.raw_current_index_entries(fixture)
        repair_index = proof.entries(root, proof.BETA2_RUNNER_PROFILE_SOURCE)
        for path in sorted(proof.BETA2_RECEIPT_REPAIR_PATHS):
            assert (proof.actual_ordinary(fixture, path)
                    == proof.git(root, 'cat-file', 'blob',
                                 proof.BETA2_RUNNER_PROFILE_SOURCE + ':' + path)
                    and fixture_index[path] == repair_index[path])
        passed('Disposable fixture retains all seven exact beta.2 repair bytes and index entries')
        billing_index = proof.entries(root, proof.BETA2_PAYOFF_FIXTURE_SOURCE)
        for path in sorted(proof.BETA2_CURRENT_REPAIR_PATHS):
            assert (proof.actual_ordinary(fixture, path) == proof.git(
                        root, 'cat-file', 'blob', proof.BETA2_PAYOFF_FIXTURE_SOURCE + ':' + path)
                    and fixture_index[path] == billing_index[path])
        passed('Disposable fixture retains all twenty-eight exact current beta.2 repair paths')
        proof.verify_current(fixture)
        passed('Disposable actual-filesystem fixture begins with the same validated composition')

        def validate_notification_acceptance_fixture():
            with proof.mail_schema_count_fix_projection(fixture):
                with proof.project_workflow_projection(fixture):
                    return proof.validate_notification_acceptance_source(fixture)

        def cloud_init_terminal_tamper(path):
            target = fixture / path
            original = target.read_bytes()
            try:
                target.write_bytes(original + b'\n# unreviewed cloud-init admission\n')
                with proof.mail_schema_count_fix_projection(fixture):
                    with proof.project_workflow_projection(fixture):
                        with proof.notification_acceptance_projection(fixture):
                            proof.validate_cloud_init_terminal_source(fixture)
            finally:
                target.write_bytes(original)

        refuses('Cloud-init terminal binding refuses changed preparation bytes',
                lambda: cloud_init_terminal_tamper(
                    '.github/scripts/prepare_ubuntu_apt.py'))
        refuses('Cloud-init terminal binding refuses changed contract bytes',
                lambda: cloud_init_terminal_tamper(
                    'tests/account_notification_workflow_contract.py'))
        original_cloud_paths = proof.CLOUD_INIT_TERMINAL_MODIFIED
        try:
            proof.CLOUD_INIT_TERMINAL_MODIFIED = original_cloud_paths | {'README.md'}
            def validate_cloud_init_paths():
                with proof.mail_schema_count_fix_projection(fixture):
                    with proof.project_workflow_projection(fixture):
                        with proof.notification_acceptance_projection(fixture):
                            return proof.validate_cloud_init_terminal_source(fixture)

            refuses('Cloud-init terminal binding refuses an altered source path set',
                    validate_cloud_init_paths)
        finally:
            proof.CLOUD_INIT_TERMINAL_MODIFIED = original_cloud_paths

        def notification_acceptance_tamper(path):
            target = fixture / path
            original = target.read_bytes()
            try:
                target.write_bytes(original + b'\n# unreviewed notification acceptance\n')
                validate_notification_acceptance_fixture()
            finally:
                target.write_bytes(original)

        refuses('Notification acceptance binding refuses changed workflow bytes',
                lambda: notification_acceptance_tamper(
                    '.github/workflows/account-notifications-acceptance.yml'))
        refuses('Notification acceptance binding refuses changed contract bytes',
                lambda: notification_acceptance_tamper(
                    'tests/account_notification_workflow_contract.py'))
        original_notification_paths = proof.NOTIFICATION_ACCEPTANCE_MODIFIED
        try:
            proof.NOTIFICATION_ACCEPTANCE_MODIFIED = (
                original_notification_paths | {'README.md'})
            refuses('Notification acceptance binding refuses an altered source path set',
                    validate_notification_acceptance_fixture)
        finally:
            proof.NOTIFICATION_ACCEPTANCE_MODIFIED = original_notification_paths

        def mail_schema_count_source_tamper(path, suffix=b'\n# unreviewed count source\n'):
            target = fixture / path
            original = target.read_bytes()
            try:
                target.write_bytes(original + suffix)
                proof.validate_mail_schema_count_fix_source(fixture)
            finally:
                target.write_bytes(original)

        refuses('Mail schema-count binding refuses changed workflow bytes',
                lambda: mail_schema_count_source_tamper(
                    '.github/workflows/mail-flags-native.yml'))
        refuses('Mail schema-count binding refuses changed contract bytes',
                lambda: mail_schema_count_source_tamper(
                    'tests/mail_flags_native_workflow_contract.py'))
        refuses('Current-source binding refuses changed project loader bytes',
                lambda: mail_schema_count_source_tamper(
                    'tests/project_progress_schema_native.php'))
        refuses('Current-source binding refuses changed activity projection bytes',
                lambda: mail_schema_count_source_tamper(
                    'site/app/activity/events.php'))
        refuses('Current-source binding refuses changed activity regression bytes',
                lambda: mail_schema_count_source_tamper(
                    'tests/project_progress_screen_native_cases.php'))

        def mail_schema_count_weaken_exact_assertion():
            target = fixture / '.github/workflows/mail-flags-native.yml'
            original = target.read_bytes()
            exact = b"len(report['checks'])==count"
            assert original.count(exact) == 1
            try:
                target.write_bytes(original.replace(exact, b"len(report['checks'])>=count"))
                proof.validate_mail_schema_count_fix_source(fixture)
            finally:
                target.write_bytes(original)

        refuses('Mail schema-count binding refuses a weakened minimum-count assertion',
                mail_schema_count_weaken_exact_assertion)

        def mail_schema_count_line_ending_tamper(path):
            target = fixture / path
            original = target.read_bytes()
            assert b'\n' in original and b'\r\n' not in original
            try:
                target.write_bytes(original.replace(b'\n', b'\r\n'))
                proof.validate_mail_schema_count_fix_source(fixture)
            finally:
                target.write_bytes(original)

        refuses('Mail schema-count binding refuses normalized line-ending drift',
                lambda: mail_schema_count_line_ending_tamper(
                    '.github/workflows/mail-folder-native.yml'))
        for attribute, label in (
            ('MAIL_SCHEMA_COUNT_FIX_BASE', 'base commit'),
            ('MAIL_SCHEMA_COUNT_FIX_BASE_TREE', 'base tree'),
            ('MAIL_SCHEMA_COUNT_FIX_SOURCE', 'source commit'),
            ('MAIL_SCHEMA_COUNT_FIX_SOURCE_TREE', 'source tree'),
            ('PROJECT_PROGRESS_REQUIRE_ONCE_SOURCE', 'loader-fix commit'),
            ('PROJECT_PROGRESS_REQUIRE_ONCE_SOURCE_TREE', 'loader-fix tree'),
            ('ACTIVITY_COLLATION_SOURCE', 'activity-fix commit'),
            ('ACTIVITY_COLLATION_SOURCE_TREE', 'activity-fix tree'),
            ('CURRENT_SOURCE_REJECTED_PROOF', 'preserved review-rejected proof commit'),
            ('CURRENT_SOURCE_REJECTED_PROOF_TREE', 'preserved review-rejected proof tree'),
            ('ACTIVITY_COUNT_SOURCE', 'exact-count correction commit'),
            ('ACTIVITY_COUNT_SOURCE_TREE', 'exact-count correction tree'),
            ('CURRENT_SOURCE_PACKAGING_REJECTED_PROOF', 'preserved packaging-rejected proof commit'),
            ('CURRENT_SOURCE_PACKAGING_REJECTED_PROOF_TREE', 'preserved packaging-rejected proof tree'),
            ('ACTIVITY_INVENTORY_SOURCE', 'activity-inventory correction commit'),
            ('ACTIVITY_INVENTORY_SOURCE_TREE', 'activity-inventory correction tree'),
        ):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                refuses('Mail schema-count binding refuses substituted ' + label,
                        lambda: proof.validate_mail_schema_count_fix_source(fixture))
            finally:
                setattr(proof, attribute, original)
        original_mail_paths = proof.MAIL_SCHEMA_COUNT_FIX_MODIFIED
        try:
            proof.MAIL_SCHEMA_COUNT_FIX_MODIFIED = original_mail_paths | {'README.md'}
            refuses('Mail schema-count binding refuses an expanded source path set',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
            proof.MAIL_SCHEMA_COUNT_FIX_MODIFIED = frozenset(
                set(original_mail_paths)
                - {'.github/workflows/mail-flags-native.yml'})
            refuses('Mail schema-count binding refuses a missing source path',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
        finally:
            proof.MAIL_SCHEMA_COUNT_FIX_MODIFIED = original_mail_paths
        original_loader_paths = proof.PROJECT_PROGRESS_REQUIRE_ONCE_MODIFIED
        try:
            proof.PROJECT_PROGRESS_REQUIRE_ONCE_MODIFIED = (
                original_loader_paths | {'README.md'})
            refuses('Current-source binding refuses an expanded loader-fix path set',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
            proof.PROJECT_PROGRESS_REQUIRE_ONCE_MODIFIED = frozenset()
            refuses('Current-source binding refuses a missing loader-fix path',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
        finally:
            proof.PROJECT_PROGRESS_REQUIRE_ONCE_MODIFIED = original_loader_paths
        original_activity_paths = proof.ACTIVITY_COLLATION_MODIFIED
        try:
            proof.ACTIVITY_COLLATION_MODIFIED = original_activity_paths | {'README.md'}
            refuses('Current-source binding refuses an expanded activity-fix path set',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
            proof.ACTIVITY_COLLATION_MODIFIED = frozenset(
                set(original_activity_paths) - {'site/app/activity/events.php'})
            refuses('Current-source binding refuses a missing activity-fix path',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
        finally:
            proof.ACTIVITY_COLLATION_MODIFIED = original_activity_paths
        original_count_paths = proof.ACTIVITY_COUNT_MODIFIED
        try:
            proof.ACTIVITY_COUNT_MODIFIED = original_count_paths | {'README.md'}
            refuses('Current-source binding refuses an expanded exact-count path set',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
            proof.ACTIVITY_COUNT_MODIFIED = frozenset()
            refuses('Current-source binding refuses a missing exact-count path',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
        finally:
            proof.ACTIVITY_COUNT_MODIFIED = original_count_paths
        original_inventory_paths = proof.ACTIVITY_INVENTORY_MODIFIED
        try:
            proof.ACTIVITY_INVENTORY_MODIFIED = original_inventory_paths | {'README.md'}
            refuses('Current-source binding refuses an expanded inventory path set',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
            proof.ACTIVITY_INVENTORY_MODIFIED = frozenset()
            refuses('Current-source binding refuses a missing inventory path',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
        finally:
            proof.ACTIVITY_INVENTORY_MODIFIED = original_inventory_paths
        fragment_path = '.github/workflows/mail-flags-native.yml'
        original_fragment = proof.MAIL_SCHEMA_COUNT_FIX_FRAGMENTS[fragment_path]
        try:
            proof.MAIL_SCHEMA_COUNT_FIX_FRAGMENTS[fragment_path] = (
                original_fragment[0], original_fragment[1].replace(b'410', b'409'))
            refuses('Mail schema-count binding refuses a substituted expected count',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
        finally:
            proof.MAIL_SCHEMA_COUNT_FIX_FRAGMENTS[fragment_path] = original_fragment
        inventory_fragment_path = 'site/install/inventory.generated.php'
        original_inventory_fragment = proof.MAIL_SCHEMA_COUNT_FIX_FRAGMENTS[
            inventory_fragment_path]
        try:
            proof.MAIL_SCHEMA_COUNT_FIX_FRAGMENTS[inventory_fragment_path] = (
                original_inventory_fragment[0],
                original_inventory_fragment[1].replace(b'c9cc1e4d', b'c9cc1e4e'))
            refuses('Current-source binding refuses a substituted activity inventory hash',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
        finally:
            proof.MAIL_SCHEMA_COUNT_FIX_FRAGMENTS[
                inventory_fragment_path] = original_inventory_fragment
        activity_marker_path = 'site/app/activity/events.php'
        original_activity_markers = proof.ACTIVITY_COLLATION_SOURCE_MARKERS[
            activity_marker_path]
        try:
            proof.ACTIVITY_COLLATION_SOURCE_MARKERS[activity_marker_path] = (
                (original_activity_markers[0][0].replace(b'ascii_bin', b'ascii_general_ci'),
                 original_activity_markers[0][1]),
                *original_activity_markers[1:],
            )
            refuses('Current-source binding refuses a weakened activity collation marker',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
        finally:
            proof.ACTIVITY_COLLATION_SOURCE_MARKERS[
                activity_marker_path] = original_activity_markers
        count_marker_path = 'tests/project_progress_screen_native_cases.php'
        original_count_markers = proof.ACTIVITY_COUNT_SOURCE_MARKERS[count_marker_path]
        try:
            proof.ACTIVITY_COUNT_SOURCE_MARKERS[count_marker_path] = (
                (original_count_markers[0][0].replace(b'$nonProgressKeys',
                                                       b'$untrustedProgressKeys'),
                 original_count_markers[0][1]),
                *original_count_markers[1:],
            )
            refuses('Current-source binding refuses a weakened exact-count marker',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
        finally:
            proof.ACTIVITY_COUNT_SOURCE_MARKERS[count_marker_path] = original_count_markers
        original_mail_proof_paths = proof.MAIL_SCHEMA_COUNT_FIX_PROOF_PATHS
        try:
            proof.MAIL_SCHEMA_COUNT_FIX_PROOF_PATHS = (
                original_mail_proof_paths | {'README.md'})
            refuses('Mail schema-count binding refuses an expanded proof path set',
                    lambda: proof.validate_mail_schema_count_fix_source(fixture))
        finally:
            proof.MAIL_SCHEMA_COUNT_FIX_PROOF_PATHS = original_mail_proof_paths

        def mail_schema_count_projection_race(path):
            target = fixture / path
            original = target.read_bytes()
            try:
                with proof.mail_schema_count_fix_projection(fixture):
                    target.write_bytes(original + b'\n# concurrent mail count source\n')
            finally:
                target.write_bytes(original)

        refuses('Mail schema-count projection exit refuses a concurrent file change',
                lambda: mail_schema_count_projection_race(
                    '.github/workflows/mail-copied-draft-native.yml'))

        def mail_schema_count_projection_index_race(path, executable):
            entry = proof.current_index_entries(fixture)[path]
            try:
                with proof.mail_schema_count_fix_projection(fixture):
                    if executable:
                        subprocess.run(
                            ['git', 'update-index', '--chmod=+x', '--', path],
                            cwd=fixture, check=True, capture_output=True)
                    else:
                        result = subprocess.run(
                            ['git', 'hash-object', '-w', '--stdin'], cwd=fixture,
                            input=b'unreviewed staged mail count source\n',
                            capture_output=True, check=True)
                        oid = result.stdout.decode().strip()
                        assert not result.stderr and re.fullmatch(r'[0-9a-f]{40}', oid)
                        subprocess.run(
                            ['git', 'update-index', '--cacheinfo',
                             entry[0] + ',' + oid + ',' + path],
                            cwd=fixture, check=True, capture_output=True)
            finally:
                subprocess.run(
                    ['git', 'update-index', '--add', '--cacheinfo',
                     entry[0] + ',' + entry[1] + ',' + path],
                    cwd=fixture, check=True, capture_output=True)

        refuses('Mail schema-count projection exit refuses a staged-mode race',
                lambda: mail_schema_count_projection_index_race(
                    'tests/mail_folder_native_workflow_contract.py', True))
        refuses('Mail schema-count projection exit refuses a staged-blob race',
                lambda: mail_schema_count_projection_index_race(
                    'tests/mail_folder_native_workflow_contract.py', False))
        assert (proof._MAIL_SCHEMA_COUNT_FIX_PROJECTION_DEPTH == 0
                and not proof._MAIL_SCHEMA_COUNT_FIX_WORKTREE_OIDS)
        passed('Mail schema-count negatives preserve exact history, bytes, modes, index and proof topology')

        def validate_project_workflow_fixture():
            with proof.mail_schema_count_fix_projection(fixture):
                return proof.validate_project_workflow_source(fixture)

        def project_workflow_source_tamper(path, suffix=b'\n# unreviewed project workflow\n'):
            target = fixture / path
            original = target.read_bytes()
            try:
                target.write_bytes(original + suffix)
                validate_project_workflow_fixture()
            finally:
                target.write_bytes(original)

        refuses('Project-workflow binding refuses changed modified bytes',
                lambda: project_workflow_source_tamper(
                    'site/admin/controllers/studio.php'))
        refuses('Project-workflow binding refuses changed addition bytes',
                lambda: project_workflow_source_tamper(
                    'tests/project_progress_integration_policy.py'))
        refuses('Project-workflow binding refuses changed release-status bytes',
                lambda: project_workflow_source_tamper('README.md'))

        def project_workflow_line_ending_tamper(path):
            target = fixture / path
            original = target.read_bytes()
            assert b'\n' in original and b'\r\n' not in original
            try:
                target.write_bytes(original.replace(b'\n', b'\r\n'))
                validate_project_workflow_fixture()
            finally:
                target.write_bytes(original)

        refuses('Project-workflow binding refuses normalized line-ending drift',
                lambda: project_workflow_line_ending_tamper(
                    'site/includes/foundation/projects/ProjectActionItems.php'))
        for attribute, label in (
            ('PROJECT_WORKFLOW_BASE', 'base commit'),
            ('PROJECT_WORKFLOW_BASE_TREE', 'base tree'),
            ('PROJECT_WORKFLOW_INERT', 'inert commit'),
            ('PROJECT_WORKFLOW_INERT_TREE', 'inert tree'),
            ('PROJECT_WORKFLOW_SOURCE', 'implementation commit'),
            ('PROJECT_WORKFLOW_SOURCE_TREE', 'implementation tree'),
            ('PROJECT_WORKFLOW_DOCS', 'documentation commit'),
            ('PROJECT_WORKFLOW_DOCS_TREE', 'documentation tree'),
        ):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                refuses('Project-workflow binding refuses substituted ' + label,
                        validate_project_workflow_fixture)
            finally:
                setattr(proof, attribute, original)
        for attribute, label in (
            ('PROJECT_WORKFLOW_INERT_ADDITIONS', 'inert additions'),
            ('PROJECT_WORKFLOW_SOURCE_MODIFIED', 'implementation modifications'),
            ('PROJECT_WORKFLOW_SOURCE_ADDITIONS', 'implementation additions'),
            ('PROJECT_WORKFLOW_DOCS_MODIFIED', 'documentation modifications'),
            ('PROJECT_WORKFLOW_PROOF_PATHS', 'proof paths'),
        ):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, original | {'unexpected.txt'})
                refuses('Project-workflow binding refuses expanded ' + label,
                        validate_project_workflow_fixture)
            finally:
                setattr(proof, attribute, original)
        original_doc_hash = proof.REL127_PROOF_SHA256['README.md']
        try:
            proof.REL127_PROOF_SHA256['README.md'] = '0' * 64
            refuses('Project-workflow binding refuses a substituted release-document hash',
                    validate_project_workflow_fixture)
        finally:
            proof.REL127_PROOF_SHA256['README.md'] = original_doc_hash

        def project_workflow_projection_race(path):
            target = fixture / path
            original = target.read_bytes()
            try:
                with proof.mail_schema_count_fix_projection(fixture):
                    with proof.project_workflow_projection(fixture):
                        target.write_bytes(original + b'\n# concurrent project workflow\n')
            finally:
                target.write_bytes(original)

        refuses('Project-workflow projection exit refuses a concurrent modified-file change',
                lambda: project_workflow_projection_race(
                    'site/admin/controllers/studio.php'))
        refuses('Project-workflow projection exit refuses a concurrent added-file change',
                lambda: project_workflow_projection_race(
                    'tests/project_progress_integration_policy.py'))

        def project_workflow_projection_mode_race(path):
            entry = proof.current_index_entries(fixture)[path]
            try:
                with proof.mail_schema_count_fix_projection(fixture):
                    with proof.project_workflow_projection(fixture):
                        subprocess.run(
                            ['git', 'update-index', '--chmod=+x', '--', path],
                            cwd=fixture, check=True, capture_output=True)
            finally:
                subprocess.run(
                    ['git', 'update-index', '--add', '--cacheinfo',
                     entry[0] + ',' + entry[1] + ',' + path],
                    cwd=fixture, check=True, capture_output=True)

        refuses('Project-workflow projection exit refuses a concurrent index-mode change',
                lambda: project_workflow_projection_mode_race(
                    'site/admin/controllers/studio.php'))

        def project_workflow_projection_blob_race(path):
            entry = proof.current_index_entries(fixture)[path]
            try:
                with proof.mail_schema_count_fix_projection(fixture):
                    with proof.project_workflow_projection(fixture):
                        result = subprocess.run(
                            ['git', 'hash-object', '-w', '--stdin'], cwd=fixture,
                            input=b'unreviewed staged project-workflow source\n',
                            capture_output=True, check=True)
                        oid = result.stdout.decode().strip()
                        assert not result.stderr and re.fullmatch(r'[0-9a-f]{40}', oid)
                        subprocess.run(
                            ['git', 'update-index', '--cacheinfo',
                             entry[0] + ',' + oid + ',' + path],
                            cwd=fixture, check=True, capture_output=True)
            finally:
                subprocess.run(
                    ['git', 'update-index', '--add', '--cacheinfo',
                     entry[0] + ',' + entry[1] + ',' + path],
                    cwd=fixture, check=True, capture_output=True)

        refuses('Project-workflow projection exit refuses a concurrent staged-blob change',
                lambda: project_workflow_projection_blob_race(
                    'site/admin/controllers/studio.php'))

        def project_workflow_missing_addition(path):
            target = fixture / path
            original = target.read_bytes()
            entry = proof.current_index_entries(fixture)[path]
            try:
                subprocess.run(
                    ['git', 'update-index', '--force-remove', '--', path],
                    cwd=fixture, check=True, capture_output=True)
                target.unlink()
                validate_project_workflow_fixture()
            finally:
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(original)
                subprocess.run(
                    ['git', 'update-index', '--add', '--cacheinfo',
                     entry[0] + ',' + entry[1] + ',' + path],
                    cwd=fixture, check=True, capture_output=True)

        refuses('Project-workflow binding refuses a missing exact addition',
                lambda: project_workflow_missing_addition(
                    'tests/project_progress_integration_policy.py'))
        passed('Project-workflow negative cases preserve exact history, paths, bytes, and hashes')

        def validate_project_progress_fixture():
            with proof.mail_schema_count_fix_projection(fixture):
                with proof.project_workflow_projection(fixture):
                    return proof.validate_project_progress_source(fixture)

        def project_progress_source_tamper(path):
            target = fixture / path
            original = target.read_bytes()
            try:
                target.write_bytes(original + b'\n# unreviewed project-progress source\n')
                validate_project_progress_fixture()
            finally:
                target.write_bytes(original)

        refuses('Project-progress binding refuses modified inventory bytes',
                lambda: project_progress_source_tamper(proof.INVENTORY))
        refuses('Project-progress binding refuses changed added-file bytes',
                lambda: project_progress_source_tamper(
                    'foundation/projects/ProjectProgressEvent.php'))
        refuses('Project-progress binding refuses changed handoff-correction bytes',
                lambda: project_progress_source_tamper(
                    proof.PROJECT_PROGRESS_HANDOFF))

        def project_progress_line_ending_tamper(path):
            target = fixture / path
            original = target.read_bytes()
            assert b'\n' in original and b'\r\n' not in original
            try:
                target.write_bytes(original.replace(b'\n', b'\r\n'))
                validate_project_progress_fixture()
            finally:
                target.write_bytes(original)

        refuses('Project-progress binding refuses normalized mirror line-ending drift',
                lambda: project_progress_line_ending_tamper(
                    'site/includes/foundation/projects/ProjectProgressEvent.php'))

        def project_progress_projection_race(path):
            target = fixture / path
            original = target.read_bytes()
            try:
                with proof.mail_schema_count_fix_projection(fixture):
                    with proof.project_workflow_projection(fixture):
                        with proof.project_progress_projection(fixture):
                            target.write_bytes(
                                original + b'\n# concurrent project-progress source\n')
            finally:
                target.write_bytes(original)

        refuses('Project-progress projection exit refuses a concurrent modified-file change',
                lambda: project_progress_projection_race(proof.INVENTORY))
        refuses('Project-progress projection exit refuses a concurrent added-file change',
                lambda: project_progress_projection_race(
                    'tests/project-progress/records.php'))

        original_project_proof_paths = proof.PROJECT_PROGRESS_PROOF_PATHS
        try:
            proof.PROJECT_PROGRESS_PROOF_PATHS = original_project_proof_paths | {'README.md'}
            def validate_progress_proof_paths():
                return validate_project_progress_fixture()

            refuses('Project-progress binding refuses an altered proof-successor path set',
                    validate_progress_proof_paths)
        finally:
            proof.PROJECT_PROGRESS_PROOF_PATHS = original_project_proof_paths
        for attribute, label in (
            ('PROJECT_PROGRESS_CORRECTION_MODIFIED', 'modified path set'),
            ('PROJECT_PROGRESS_CORRECTION_ADDITIONS', 'addition path set'),
            ('PROJECT_PROGRESS_HANDOFF_CORRECTION_MODIFIED',
             'handoff-correction modified path set'),
        ):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, original | {'README.md'})
                def validate_progress_correction_paths():
                    return validate_project_progress_fixture()

                refuses('Project-progress binding refuses an altered correction ' + label,
                        validate_progress_correction_paths)
            finally:
                setattr(proof, attribute, original)
        passed('Project-progress negative cases restore exact source and proof bytes')

        def validate_release_fixture():
            with proof.mail_schema_count_fix_projection(fixture):
                with proof.project_workflow_projection(fixture):
                    with proof.project_progress_projection(fixture):
                        return proof.validate_release_127_source(fixture)

        def release_source_tamper(path):
            target = fixture / path
            original = target.read_bytes()
            try:
                target.write_bytes(original + b'\n# unreviewed REL-01 source\n')
                validate_release_fixture()
            finally:
                target.write_bytes(original)

        refuses('REL-01 binding refuses modified implementation bytes',
                lambda: release_source_tamper('VERSION'))
        refuses('REL-01 binding refuses added-file bytes that differ from the exact implementation',
                lambda: release_source_tamper('tools/fetch_release_127_baseline.py'))

        def release_source_replace(path, old, new):
            target = fixture / path
            original = target.read_bytes()
            assert original.count(old) == 1
            try:
                target.write_bytes(original.replace(old, new, 1))
                validate_release_fixture()
            finally:
                target.write_bytes(original)

        refuses('REL-01 binding refuses restoration of the wrong mail-messages marker target',
                lambda: release_source_replace(
                    'tests/release_127_upgrade_probe.php',
                    b"'mail_messages_schema_version'=>'2'",
                    b"'mail_messages_schema_version'=>'1'"))
        refuses('REL-01 binding refuses restoration of the blanket version-one marker check',
                lambda: release_source_replace(
                    'tests/release_127_upgrade_probe.php',
                    b'foreach($requiredMarkers as $marker=>$version)if(setting($marker)!==$version)',
                    b"foreach($requiredMarkers as $marker=>$version)if(setting($marker)!=='1')"))
        refuses('REL-01 binding refuses restoration of null-coalescing pending-identity logic',
                lambda: release_source_replace(
                    'tests/release_127_upgrade_probe.php',
                    b"isset($rows['studio_client_registrations'])&&array_key_exists('verified_at',$rows['studio_client_registrations'])&&$rows['studio_client_registrations']['verified_at']===null",
                    b"($rows['studio_client_registrations']['verified_at']??false)===null"))
        refuses('REL-01 binding refuses restoration of the fulfillment-only timeout allowance',
                lambda: release_source_replace(
                    'tests/hosting_checkout_http_browser.py',
                    b"timeout = 360 if operation in ('payment-fulfill', 'payment-activate') else 180",
                    b"timeout = 360 if operation == 'payment-fulfill' else 180"))
        refuses('REL-01 binding refuses destructive re-extraction of the retained update stage',
                lambda: release_source_replace(
                    'tests/release_127_upgrade_acceptance.py',
                    b"check(label + ' recovery retains the exact staged successor for reapply',\n"
                    b'                              retained_snapshot(update_bytes, installed))',
                    b'extract_snapshot(update_bytes, installed)'))

        def release_projection_race(path):
            target = fixture / path
            original = target.read_bytes()
            try:
                with proof.mail_schema_count_fix_projection(fixture):
                    with proof.project_workflow_projection(fixture):
                        with proof.project_progress_projection(fixture):
                            with proof.release_127_projection(fixture):
                                target.write_bytes(
                                    original
                                    + b'\n# concurrent unreviewed REL-01 source\n')
            finally:
                target.write_bytes(original)

        refuses('REL-01 projection exit refuses a concurrent modified-file change',
                lambda: release_projection_race('VERSION'))
        refuses('REL-01 projection exit refuses a concurrent added-file change',
                lambda: release_projection_race('tools/fetch_release_127_baseline.py'))

        def release_projection_mode_race(path):
            try:
                with proof.mail_schema_count_fix_projection(fixture):
                    with proof.project_workflow_projection(fixture):
                        with proof.project_progress_projection(fixture):
                            with proof.release_127_projection(fixture):
                                subprocess.run(
                                    ['git', 'update-index', '--chmod=+x', '--', path],
                                    cwd=fixture, check=True, capture_output=True)
            finally:
                subprocess.run(
                    ['git', 'update-index', '--chmod=-x', '--', path],
                    cwd=fixture, check=True, capture_output=True)

        refuses('REL-01 projection exit refuses a concurrent index-mode change',
                lambda: release_projection_mode_race('VERSION'))

        def release_projection_blob_race(path):
            current_entry = proof.raw_current_index_entries(fixture)[path]
            try:
                with proof.mail_schema_count_fix_projection(fixture):
                    with proof.project_workflow_projection(fixture):
                        with proof.project_progress_projection(fixture):
                            with proof.release_127_projection(fixture):
                                result = subprocess.run(
                                    ['git', 'hash-object', '-w', '--stdin'], cwd=fixture,
                                    input=b'unreviewed staged REL-01 source\n',
                                    capture_output=True, check=True)
                                oid = result.stdout.decode().strip()
                                assert (not result.stderr
                                        and re.fullmatch(r'[0-9a-f]{40}', oid))
                                subprocess.run(
                                    ['git', 'update-index', '--cacheinfo',
                                     current_entry[0] + ',' + oid + ',' + path],
                                    cwd=fixture, check=True, capture_output=True)
            finally:
                subprocess.run(
                    ['git', 'update-index', '--cacheinfo',
                     current_entry[0] + ',' + current_entry[1] + ',' + path],
                    cwd=fixture, check=True, capture_output=True)

        refuses('REL-01 projection exit refuses a concurrent staged-blob change',
                lambda: release_projection_blob_race('VERSION'))
        passed('REL-01 projection brackets every modified and added source path, mode and index blob')

        original_proof_paths = proof.REL127_PROOF_PATHS
        try:
            proof.REL127_PROOF_PATHS = original_proof_paths | {'README.md'}
            refuses('REL-01 binding refuses an altered proof-successor path set',
                    validate_release_fixture)
        finally:
            proof.REL127_PROOF_PATHS = original_proof_paths

        regression = fixture / proof.REGRESSION
        original_regression = regression.read_bytes()
        try:
            regression.write_bytes(original_regression + b'\n# unreviewed proof hash\n')
            refuses('REL-01 receipt refuses an altered proof-successor hash',
                    lambda: proof.current_proof_receipt(fixture))
        finally:
            regression.write_bytes(original_regression)
        passed('REL-01 negative cases restore exact implementation and proof bytes')

        fixture_proof_files = {
            path: proof.ordinary(fixture, path)
            for path in (proof.RECEIPT, proof.VERIFIER, proof.REGRESSION)}
        preflight_paths, preflight_index = proof.tracked_source_preflight(
            fixture, fixture_proof_files)
        assert (set(preflight_paths) <= {proof.RECEIPT, proof.VERIFIER, proof.REGRESSION}
                and preflight_index == proof.current_index_entries(fixture))
        passed('Tracked-source preflight permits only already-validated proof-file drift')

        original_actual_ordinary = proof.actual_ordinary
        receipt_reads = []

        def racing_receipt(root, path):
            value = original_actual_ordinary(root, path)
            if Path(root) == fixture and path == proof.RECEIPT:
                receipt_reads.append(path)
                if len(receipt_reads) > 1:
                    return value + b'\n'
            return value

        proof.actual_ordinary = racing_receipt
        try:
            refuses('Strict receipt loader refuses proof-file change during validation',
                    lambda: proof.current_proof_receipt(fixture))
        finally:
            proof.actual_ordinary = original_actual_ordinary
        assert len(receipt_reads) > 1
        passed('Every current receipt consumer brackets exact proof bytes')

        def altered_diagnostic_artifact_batch_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_artifact_batch_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_ARTIFACT_BATCH_BASE', 'base'),
            ('DIAGNOSTIC_ARTIFACT_BATCH_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_ARTIFACT_BATCH_SOURCE', 'source'),
            ('DIAGNOSTIC_ARTIFACT_BATCH_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic artifact batch ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_artifact_batch_identity(attribute))

        def altered_diagnostic_blob_live_binding_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_blob_live_binding_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_BLOB_LIVE_BINDING_BASE', 'base'),
            ('DIAGNOSTIC_BLOB_LIVE_BINDING_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_BLOB_LIVE_BINDING_SOURCE', 'source'),
            ('DIAGNOSTIC_BLOB_LIVE_BINDING_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic blob live-binding ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_blob_live_binding_identity(attribute))

        def altered_diagnostic_projection_cache_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_projection_cache_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_PROJECTION_CACHE_BASE', 'base'),
            ('DIAGNOSTIC_PROJECTION_CACHE_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_PROJECTION_CACHE_SOURCE', 'source'),
            ('DIAGNOSTIC_PROJECTION_CACHE_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic projection-cache ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_projection_cache_identity(attribute))

        def altered_diagnostic_projection_cache_race_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_projection_cache_race_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_PROJECTION_CACHE_RACE_BASE', 'base'),
            ('DIAGNOSTIC_PROJECTION_CACHE_RACE_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_PROJECTION_CACHE_RACE_SOURCE', 'source'),
            ('DIAGNOSTIC_PROJECTION_CACHE_RACE_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic cache-race ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_projection_cache_race_identity(attribute))

        def altered_diagnostic_tracked_preflight_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_tracked_preflight_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_TRACKED_PREFLIGHT_BASE', 'base'),
            ('DIAGNOSTIC_TRACKED_PREFLIGHT_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_TRACKED_PREFLIGHT_SOURCE', 'source'),
            ('DIAGNOSTIC_TRACKED_PREFLIGHT_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic tracked preflight ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_tracked_preflight_identity(attribute))

        def altered_diagnostic_tracked_preflight_cancellation_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_tracked_preflight_cancellation_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_TRACKED_PREFLIGHT_CANCELLATION_BASE', 'base'),
            ('DIAGNOSTIC_TRACKED_PREFLIGHT_CANCELLATION_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_TRACKED_PREFLIGHT_CANCELLATION_SOURCE', 'source'),
            ('DIAGNOSTIC_TRACKED_PREFLIGHT_CANCELLATION_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic tracked cancellation ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_tracked_preflight_cancellation_identity(attribute))

        def altered_diagnostic_untracked_preflight_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_untracked_preflight_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_UNTRACKED_PREFLIGHT_BASE', 'base'),
            ('DIAGNOSTIC_UNTRACKED_PREFLIGHT_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_UNTRACKED_PREFLIGHT_SOURCE', 'source'),
            ('DIAGNOSTIC_UNTRACKED_PREFLIGHT_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic untracked preflight ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_untracked_preflight_identity(attribute))

        def altered_diagnostic_protected_tree_preflight_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_protected_tree_preflight_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_PROTECTED_TREE_PREFLIGHT_BASE', 'base'),
            ('DIAGNOSTIC_PROTECTED_TREE_PREFLIGHT_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_PROTECTED_TREE_PREFLIGHT_SOURCE', 'source'),
            ('DIAGNOSTIC_PROTECTED_TREE_PREFLIGHT_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic protected-tree preflight ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_protected_tree_preflight_identity(attribute))

        def altered_diagnostic_receipt_content_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_receipt_content_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_RECEIPT_CONTENT_BASE', 'base'),
            ('DIAGNOSTIC_RECEIPT_CONTENT_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_RECEIPT_CONTENT_SOURCE', 'source'),
            ('DIAGNOSTIC_RECEIPT_CONTENT_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic receipt content ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_receipt_content_identity(attribute))

        def altered_diagnostic_strict_receipt_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_strict_receipt_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_STRICT_RECEIPT_BASE', 'base'),
            ('DIAGNOSTIC_STRICT_RECEIPT_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_STRICT_RECEIPT_SOURCE', 'source'),
            ('DIAGNOSTIC_STRICT_RECEIPT_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic strict receipt ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_strict_receipt_identity(attribute))

        def altered_diagnostic_current_receipt_consumer_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_current_receipt_consumer_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_CURRENT_RECEIPT_CONSUMER_BASE', 'base'),
            ('DIAGNOSTIC_CURRENT_RECEIPT_CONSUMER_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_CURRENT_RECEIPT_CONSUMER_SOURCE', 'source'),
            ('DIAGNOSTIC_CURRENT_RECEIPT_CONSUMER_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic current receipt consumer ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_current_receipt_consumer_identity(attribute))

        def altered_diagnostic_projection_chain_bracket_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_projection_chain_bracket_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_PROJECTION_CHAIN_BRACKET_BASE', 'base'),
            ('DIAGNOSTIC_PROJECTION_CHAIN_BRACKET_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_PROJECTION_CHAIN_BRACKET_SOURCE', 'source'),
            ('DIAGNOSTIC_PROJECTION_CHAIN_BRACKET_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic projection chain bracket ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_projection_chain_bracket_identity(attribute))

        def altered_diagnostic_projection_chain_transaction_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_projection_chain_transaction_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_PROJECTION_CHAIN_TRANSACTION_BASE', 'base'),
            ('DIAGNOSTIC_PROJECTION_CHAIN_TRANSACTION_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_PROJECTION_CHAIN_TRANSACTION_SOURCE', 'source'),
            ('DIAGNOSTIC_PROJECTION_CHAIN_TRANSACTION_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic projection chain transaction ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_projection_chain_transaction_identity(attribute))

        def altered_diagnostic_projection_lru_bound_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_projection_lru_bound_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_PROJECTION_LRU_BOUND_BASE', 'base'),
            ('DIAGNOSTIC_PROJECTION_LRU_BOUND_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_PROJECTION_LRU_BOUND_SOURCE', 'source'),
            ('DIAGNOSTIC_PROJECTION_LRU_BOUND_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic projection LRU bound ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_projection_lru_bound_identity(attribute))

        def altered_diagnostic_projection_transaction_order_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_projection_transaction_order_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_PROJECTION_TRANSACTION_ORDER_BASE', 'base'),
            ('DIAGNOSTIC_PROJECTION_TRANSACTION_ORDER_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_PROJECTION_TRANSACTION_ORDER_SOURCE', 'source'),
            ('DIAGNOSTIC_PROJECTION_TRANSACTION_ORDER_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic projection transaction order ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_projection_transaction_order_identity(attribute))

        def altered_diagnostic_projection_refusal_reset_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_diagnostic_projection_refusal_reset_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('DIAGNOSTIC_PROJECTION_REFUSAL_RESET_BASE', 'base'),
            ('DIAGNOSTIC_PROJECTION_REFUSAL_RESET_BASE_TREE', 'base tree'),
            ('DIAGNOSTIC_PROJECTION_REFUSAL_RESET_SOURCE', 'source'),
            ('DIAGNOSTIC_PROJECTION_REFUSAL_RESET_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted diagnostic projection refusal reset ' + label,
                    lambda attribute=attribute:
                    altered_diagnostic_projection_refusal_reset_identity(attribute))

        def altered_hosting_inbox_reload_budget_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_hosting_inbox_reload_budget_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('HOSTING_INBOX_RELOAD_BUDGET_BASE', 'base'),
            ('HOSTING_INBOX_RELOAD_BUDGET_BASE_TREE', 'base tree'),
            ('HOSTING_INBOX_RELOAD_BUDGET_SOURCE', 'source'),
            ('HOSTING_INBOX_RELOAD_BUDGET_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted hosted inbox reload budget ' + label,
                    lambda attribute=attribute:
                    altered_hosting_inbox_reload_budget_identity(attribute))

        def altered_hosting_inbox_reload_completion_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_hosting_inbox_reload_completion_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('HOSTING_INBOX_RELOAD_COMPLETION_BASE', 'base'),
            ('HOSTING_INBOX_RELOAD_COMPLETION_BASE_TREE', 'base tree'),
            ('HOSTING_INBOX_RELOAD_COMPLETION_SOURCE', 'source'),
            ('HOSTING_INBOX_RELOAD_COMPLETION_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted hosted inbox reload completion ' + label,
                    lambda attribute=attribute:
                    altered_hosting_inbox_reload_completion_identity(attribute))

        artifact_helper = fixture / proof.DIAGNOSTIC_ARTIFACT_BATCH_PATH
        artifact_helper_current = artifact_helper.read_bytes()
        artifact_helper_predecessor = proof.git(
            root, 'cat-file', 'blob',
            proof.DIAGNOSTIC_ARTIFACT_BATCH_BASE + ':'
            + proof.DIAGNOSTIC_ARTIFACT_BATCH_PATH)
        try:
            artifact_helper.write_bytes(artifact_helper_predecessor)
            refuses('Refuses exact predecessor diagnostic artifact helper rollback',
                    lambda: proof.validate_diagnostic_artifact_batch_source(fixture))
        finally:
            artifact_helper.write_bytes(artifact_helper_current)

        fixture_head = proof.git(fixture, 'rev-parse', 'HEAD').decode().strip()
        fixture_parent = proof.git(fixture, 'rev-parse', fixture_head + '^').decode().strip()
        root_key = str(fixture.resolve())
        cache_key = (root_key, ('merge-base', '--is-ancestor', fixture_head, fixture_head))
        proof._IMMUTABLE_GIT_RESULTS.pop(cache_key, None)
        subprocess.run(['git', 'checkout', '--quiet', '--detach', fixture_parent],
                       cwd=fixture, check=True)
        try:
            proof.git(fixture, 'merge-base', '--is-ancestor', fixture_head, 'HEAD')
            passed('Pinned HEAD query executes the pinned object ID after the live ref moves')
        finally:
            subprocess.run(['git', 'checkout', '--quiet', '--detach', fixture_head],
                           cwd=fixture, check=True)
        proof.pin_head(fixture)

        version_spec = fixture_head + ':VERSION'
        version_blob = proof.git(fixture, 'rev-parse', version_spec).decode().strip()
        version_bytes = proof.git(fixture, 'cat-file', 'blob', version_spec)
        replacement = subprocess.run(
            ['git', 'hash-object', '-w', '--stdin'], cwd=fixture,
            input=b'9.99.99\n', capture_output=True, check=True).stdout.decode().strip()
        subprocess.run(['git', 'replace', version_blob, replacement], cwd=fixture, check=True)
        try:
            proof._IMMUTABLE_GIT_RESULTS.pop(
                (root_key, ('cat-file', 'blob', version_spec)), None)
            assert proof.git(fixture, 'cat-file', 'blob', version_spec) == version_bytes
            passed('Immutable object queries ignore Git replacement refs')
            refuses('Refuses Git replacement refs during composition verification',
                    lambda: proof.pin_head(fixture))
        finally:
            subprocess.run(['git', 'replace', '-d', version_blob], cwd=fixture,
                           check=True, capture_output=True)
        proof.pin_head(fixture)

        def modified(path, operation):
            target = fixture / path
            original = target.read_bytes()
            permission = target.stat().st_mode & 0o777
            try:
                operation(target)
                proof.verify_current(fixture)
            finally:
                if target.is_symlink():
                    target.unlink()
                target.write_bytes(original)
                target.chmod(permission)

        def executable_mode(path, validation=None):
            validation = validation or (lambda: proof.verify_current(fixture))
            target = fixture / path
            if os.name == 'nt':
                row = subprocess.check_output(
                    ['git', 'ls-files', '--stage', '--', path], cwd=fixture,
                    text=True).rstrip('\n')
                metadata, indexed_path = row.split('\t', 1)
                permission, oid, stage = metadata.split(' ')
                assert indexed_path == path and stage == '0'
                try:
                    subprocess.run(
                        ['git', 'update-index', '--chmod=+x', '--', path],
                        cwd=fixture, check=True, capture_output=True)
                    validation()
                finally:
                    subprocess.run(
                        ['git', 'update-index', '--add', '--cacheinfo',
                         permission + ',' + oid + ',' + indexed_path],
                        cwd=fixture, check=True, capture_output=True)
                return
            permission = target.stat().st_mode & 0o777
            try:
                target.chmod(0o755)
                validation()
            finally:
                target.chmod(permission)

        def cloud_init_diagnostic_validation():
            with proof.revision_history_projection(fixture):
                return proof.validate_cloud_init_diagnostic_source(fixture)

        def altered_cloud_init_diagnostic_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * len(original))
                cloud_init_diagnostic_validation()
            finally:
                setattr(proof, attribute, original)

        revision_validation = lambda: proof.validate_revision_history_source(fixture)

        def altered_revision_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                revision_validation()
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('CLOUD_INIT_DIAGNOSTIC_BASE', 'base'),
            ('CLOUD_INIT_DIAGNOSTIC_BASE_TREE', 'base tree'),
            ('CLOUD_INIT_DIAGNOSTIC_PREDECESSOR', 'predecessor'),
            ('CLOUD_INIT_DIAGNOSTIC_PREDECESSOR_TREE', 'predecessor tree'),
            ('CLOUD_INIT_DIAGNOSTIC_SOURCE', 'source'),
            ('CLOUD_INIT_DIAGNOSTIC_SOURCE_TREE', 'source tree'),
            ('CLOUD_INIT_DIAGNOSTIC_REJECTED_PROOF', 'rejected proof'),
            ('CLOUD_INIT_DIAGNOSTIC_REJECTED_PROOF_TREE', 'rejected proof tree'),
        ):
            refuses('Cloud-init diagnostic proof refuses a substituted ' + label,
                    lambda attribute=attribute:
                    altered_cloud_init_diagnostic_identity(attribute))

        for attribute in (
            'CLOUD_INIT_DIAGNOSTIC_MODIFIED',
            'CLOUD_INIT_DIAGNOSTIC_ADDITIONS',
            'CLOUD_INIT_DIAGNOSTIC_PROOF_PATHS',
        ):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, original | {'README.md'})
                refuses('Cloud-init diagnostic proof refuses expanded ' + attribute,
                        cloud_init_diagnostic_validation)
            finally:
                setattr(proof, attribute, original)

        for path in sorted(proof.CLOUD_INIT_DIAGNOSTIC_PATHS):
            refuses('Cloud-init diagnostic proof refuses changed source ' + path,
                    lambda path=path: modified(
                        path, lambda target: target.write_bytes(
                            target.read_bytes() + b'\nchanged diagnostic source\n')))
        refuses('Cloud-init diagnostic proof refuses executable source mode',
                lambda: executable_mode(
                    '.github/scripts/prepare_ubuntu_apt.py',
                    cloud_init_diagnostic_validation))

        synthetic_proof = 'f' * 40
        synthetic_tree = 'd' * 40
        assert proof.validate_cloud_init_diagnostic_checkout_history(
            synthetic_proof, [proof.CLOUD_INIT_DIAGNOSTIC_REJECTED_PROOF],
            synthetic_tree, synthetic_proof,
            [proof.CLOUD_INIT_DIAGNOSTIC_REJECTED_PROOF],
            synthetic_tree) == synthetic_proof
        assert proof.validate_cloud_init_diagnostic_checkout_history(
            'c' * 40, [proof.CLOUD_INIT_DIAGNOSTIC_BASE, synthetic_proof],
            synthetic_tree, synthetic_proof,
            [proof.CLOUD_INIT_DIAGNOSTIC_REJECTED_PROOF],
            synthetic_tree) == synthetic_proof
        passed('Cloud-init diagnostic proof admits direct child and exact tree-identical merge')
        refuses('Cloud-init diagnostic correction proof refuses the obsolete source parent',
                lambda: proof.validate_cloud_init_diagnostic_checkout_history(
                    synthetic_proof, [proof.CLOUD_INIT_DIAGNOSTIC_SOURCE],
                    synthetic_tree, synthetic_proof,
                    [proof.CLOUD_INIT_DIAGNOSTIC_SOURCE], synthetic_tree))
        refuses('Cloud-init diagnostic proof refuses reversed merge parents',
                lambda: proof.validate_cloud_init_diagnostic_checkout_history(
                    'c' * 40, [synthetic_proof, proof.CLOUD_INIT_DIAGNOSTIC_BASE],
                    synthetic_tree, synthetic_proof,
                    [proof.CLOUD_INIT_DIAGNOSTIC_REJECTED_PROOF], synthetic_tree))
        refuses('Cloud-init diagnostic proof refuses changed merge tree',
                lambda: proof.validate_cloud_init_diagnostic_checkout_history(
                    'c' * 40, [proof.CLOUD_INIT_DIAGNOSTIC_BASE, synthetic_proof],
                    'b' * 40, synthetic_proof,
                    [proof.CLOUD_INIT_DIAGNOSTIC_REJECTED_PROOF], synthetic_tree))

        def nested_cloud_init_diagnostic_projection():
            with proof.revision_history_projection(fixture):
                with proof.cloud_init_diagnostic_projection(fixture):
                    with proof.cloud_init_diagnostic_projection(fixture):
                        pass

        refuses('Cloud-init diagnostic projection refuses nested state',
                nested_cloud_init_diagnostic_projection)
        assert (proof._CLOUD_INIT_DIAGNOSTIC_PROJECTION_DEPTH == 0
                and not proof._CLOUD_INIT_DIAGNOSTIC_WORKTREE_OIDS
                and not proof._CLOUD_INIT_DIAGNOSTIC_PROOF_HEAD
                and not proof._CLOUD_INIT_DIAGNOSTIC_PROJECTION_ROOT_KEY)
        passed('Cloud-init diagnostic projection resets state after refusal')

        with (proof.revision_history_projection(fixture),
              proof.cloud_init_diagnostic_projection(fixture)):
            for path in proof.CLOUD_INIT_DIAGNOSTIC_MODIFIED:
                base = proof.git(fixture, 'cat-file', 'blob',
                                 proof.CLOUD_INIT_DIAGNOSTIC_BASE + ':' + path)
                assert (proof.cloud_init_diagnostic_projected_bytes(
                            fixture, path, proof.actual_ordinary(fixture, path))
                        == base)
                unrelated = b'unrelated authenticated caller bytes\n'
                assert (proof.cloud_init_diagnostic_projected_bytes(
                            fixture, path, unrelated) == unrelated)
                beta2_oid = proof._BETA2_WORKTREE_OIDS[path]
                try:
                    proof._BETA2_WORKTREE_OIDS[path] = '0' * 40
                    refuses(
                        'Cloud-init diagnostic projection rejects substituted beta.2 authority '
                        + path,
                        lambda path=path: proof.cloud_init_diagnostic_projected_bytes(
                            fixture, path, proof.actual_ordinary(fixture, path)))
                finally:
                    proof._BETA2_WORKTREE_OIDS[path] = beta2_oid
                expected = (proof.git(
                    fixture, 'cat-file', 'blob',
                    proof.APPLICATION_BOOTSTRAP_SOURCE + ':' + path)
                    if path == 'tests/account_notification_workflow_contract.py'
                    else base)
                assert proof.ordinary(fixture, path) == expected
            assert (next(iter(proof.CLOUD_INIT_DIAGNOSTIC_ADDITIONS))
                    not in proof.actual_paths(fixture, set()))
        passed('Cloud-init diagnostic projection restores exact base before inherited projections and hides only its handoff')

        consultation_date_validation = (
            lambda: proof.validate_consultation_date_source(fixture))

        def altered_consultation_date_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * len(original))
                consultation_date_validation()
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('CONSULTATION_DATE_BASE', 'base'),
            ('CONSULTATION_DATE_BASE_TREE', 'base tree'),
            ('CONSULTATION_DATE_SOURCE', 'source'),
            ('CONSULTATION_DATE_SOURCE_TREE', 'source tree'),
        ):
            refuses('Consultation-date binding refuses a substituted ' + label,
                    lambda attribute=attribute:
                    altered_consultation_date_identity(attribute))

        original_consultation_path = proof.CONSULTATION_DATE_PATH
        try:
            proof.CONSULTATION_DATE_PATH = 'README.md'
            refuses('Consultation-date binding refuses an expanded source path',
                    consultation_date_validation)
        finally:
            proof.CONSULTATION_DATE_PATH = original_consultation_path
        original_consultation_proof_paths = proof.CONSULTATION_DATE_PROOF_PATHS
        try:
            proof.CONSULTATION_DATE_PROOF_PATHS = (
                original_consultation_proof_paths | {'README.md'})
            refuses('Consultation-date binding refuses expanded proof paths',
                    consultation_date_validation)
        finally:
            proof.CONSULTATION_DATE_PROOF_PATHS = original_consultation_proof_paths

        refuses('Consultation-date binding refuses changed source bytes',
                lambda: modified(
                    proof.CONSULTATION_DATE_PATH,
                    lambda target: target.write_bytes(
                        target.read_bytes() + b'\n# unreviewed date change\n')))
        refuses('Consultation-date binding refuses executable source mode',
                lambda: executable_mode(proof.CONSULTATION_DATE_PATH,
                                        consultation_date_validation))

        def consultation_date_symlink(target):
            target.unlink()
            target.symlink_to('browser_acceptance.py')

        refuses('Consultation-date binding refuses a symlinked source',
                lambda: modified(proof.CONSULTATION_DATE_PATH,
                                 consultation_date_symlink))

        consultation_checkout = (
            proof.STAGING_BETA_BASE
            if proof.staging_beta_descendant(fixture)
            else proof.git(fixture, 'rev-parse', 'HEAD').decode().strip())
        consultation_checkout_parents = proof.git(
            fixture, 'show', '-s', '--format=%P',
            consultation_checkout).decode().strip().split()
        consultation_checkout_tree = proof.git(
            fixture, 'rev-parse',
            consultation_checkout + '^{tree}').decode().strip()
        consultation_proof = (consultation_checkout_parents[1]
                              if len(consultation_checkout_parents) == 2
                              else consultation_checkout)
        consultation_proof_parents = proof.git(
            fixture, 'show', '-s', '--format=%P',
            consultation_proof).decode().strip().split()
        consultation_tree = proof.git(
            fixture, 'rev-parse', consultation_proof + '^{tree}').decode().strip()
        assert proof.validate_consultation_date_checkout_history(
            consultation_checkout, consultation_checkout_parents,
            consultation_checkout_tree, consultation_proof,
            consultation_proof_parents, consultation_tree) == consultation_proof
        assert proof.validate_consultation_date_checkout_history(
            consultation_proof, [proof.CONSULTATION_DATE_SOURCE],
            consultation_tree, consultation_proof,
            [proof.CONSULTATION_DATE_SOURCE], consultation_tree) == consultation_proof
        assert proof.validate_consultation_date_checkout_history(
            'c' * 40, [proof.CONSULTATION_DATE_BASE, consultation_proof],
            consultation_tree, consultation_proof,
            [proof.CONSULTATION_DATE_SOURCE], consultation_tree) == consultation_proof
        passed('Consultation-date proof admits the authenticated checkout, its direct child and exact tree-identical merge')
        refuses('Consultation-date proof refuses a wrong direct parent',
                lambda: proof.validate_consultation_date_checkout_history(
                    consultation_proof, [proof.CONSULTATION_DATE_BASE],
                    consultation_tree, consultation_proof,
                    [proof.CONSULTATION_DATE_BASE], consultation_tree))
        refuses('Consultation-date proof refuses reversed merge parents',
                lambda: proof.validate_consultation_date_checkout_history(
                    'c' * 40, [consultation_proof, proof.CONSULTATION_DATE_BASE],
                    consultation_tree, consultation_proof,
                    [proof.CONSULTATION_DATE_SOURCE], consultation_tree))
        refuses('Consultation-date proof refuses a non-tree-identical merge',
                lambda: proof.validate_consultation_date_checkout_history(
                    'c' * 40, [proof.CONSULTATION_DATE_BASE, consultation_proof],
                    'b' * 40, consultation_proof,
                    [proof.CONSULTATION_DATE_SOURCE], consultation_tree))

        def nested_consultation_date_projection():
            with proof.consultation_date_projection(fixture):
                with proof.consultation_date_projection(fixture):
                    pass

        refuses('Consultation-date projection refuses nested state',
                nested_consultation_date_projection)
        assert (proof._CONSULTATION_DATE_PROJECTION_DEPTH == 0
                and not proof._CONSULTATION_DATE_WORKTREE_OIDS
                and not proof._CONSULTATION_DATE_PROOF_HEAD
                and not proof._CONSULTATION_DATE_PROJECTION_ROOT_KEY)
        passed('Consultation-date projection resets state after nested refusal')

        with proof.consultation_date_projection(fixture):
            date_base = proof.git(
                fixture, 'cat-file', 'blob',
                proof.CONSULTATION_DATE_BASE + ':' + proof.CONSULTATION_DATE_PATH)
            assert proof.ordinary(fixture, proof.CONSULTATION_DATE_PATH) == date_base
            revision_oids, revision_live_proof = (
                proof.validate_revision_history_source(fixture))
            assert (revision_oids and revision_live_proof == consultation_proof
                    and proof.validate_ux08_browser_stability_source(fixture) is None)
        passed('Consultation-date projection restores exact resulting-main bytes while retaining the live proof for inherited validators')

        foreign_consultation_root = fixture.parent / 'foreign-consultation-root'
        subprocess.run(
            ['git', 'clone', '--quiet', '--shared', '--local',
             str(fixture), str(foreign_consultation_root)], check=True)
        with proof.consultation_date_projection(fixture):
            refuses('Consultation-date byte projection refuses a foreign checkout',
                    lambda: proof.consultation_date_projected_bytes(
                        foreign_consultation_root, proof.CONSULTATION_DATE_PATH,
                        proof.actual_ordinary(
                            foreign_consultation_root, proof.CONSULTATION_DATE_PATH)))
            refuses('Consultation-date revision authentication refuses a foreign checkout',
                    lambda: proof.validate_revision_history_source(
                        foreign_consultation_root))
            refuses('Consultation-date inventory projection refuses a foreign checkout',
                    lambda: proof.canonical_inventory(foreign_consultation_root))
            refuses('Consultation-date path admission refuses a foreign checkout',
                    lambda: proof.actual_paths(foreign_consultation_root, set()))
        passed('Consultation-date projection binds inherited authority to its exact checkout root')

        def consultation_date_projection_race(path):
            target = fixture / path
            original = target.read_bytes()
            try:
                with proof.consultation_date_projection(fixture):
                    target.write_bytes(original + b'\n# changed during projection\n')
            finally:
                target.write_bytes(original)

        refuses('Consultation-date projection refuses source drift on exit',
                lambda: consultation_date_projection_race(
                    proof.CONSULTATION_DATE_PATH))
        refuses('Consultation-date projection refuses proof drift on exit',
                lambda: consultation_date_projection_race(proof.RECEIPT))
        assert (proof._CONSULTATION_DATE_PROJECTION_DEPTH == 0
                and not proof._CONSULTATION_DATE_WORKTREE_OIDS
                and not proof._CONSULTATION_DATE_PROOF_HEAD
                and not proof._CONSULTATION_DATE_PROJECTION_ROOT_KEY)

        caller_refused = False
        try:
            with proof.consultation_date_projection(fixture):
                raise RuntimeError('Synthetic consultation-date caller refusal')
        except RuntimeError:
            caller_refused = True
        assert (caller_refused
                and proof._CONSULTATION_DATE_PROJECTION_DEPTH == 0
                and not proof._CONSULTATION_DATE_WORKTREE_OIDS
                and not proof._CONSULTATION_DATE_PROOF_HEAD
                and not proof._CONSULTATION_DATE_PROJECTION_ROOT_KEY)
        passed('Consultation-date projection clears root-bound authority after drift and caller failure')

        for attribute, label in (
            ('REVISION_HISTORY_BASE', 'base'),
            ('REVISION_HISTORY_BASE_TREE', 'base tree'),
            ('REVISION_HISTORY_PREDECESSOR', 'predecessor'),
            ('REVISION_HISTORY_PREDECESSOR_TREE', 'predecessor tree'),
            ('REVISION_HISTORY_TEST_CORRECTION', 'test correction'),
            ('REVISION_HISTORY_TEST_CORRECTION_TREE', 'test correction tree'),
            ('REVISION_HISTORY_SOURCE', 'source'),
            ('REVISION_HISTORY_SOURCE_TREE', 'source tree'),
            ('REVISION_HISTORY_REJECTED_PROOF', 'rejected proof'),
            ('REVISION_HISTORY_REJECTED_PROOF_TREE', 'rejected proof tree'),
            ('REVISION_HISTORY_ORDERING_PROOF', 'ordering proof'),
            ('REVISION_HISTORY_ORDERING_PROOF_TREE', 'ordering proof tree'),
            ('REVISION_HISTORY_APPLICATION_PROOF', 'Application proof'),
            ('REVISION_HISTORY_APPLICATION_PROOF_TREE', 'Application proof tree'),
            ('REVISION_HISTORY_DIRECT_CONSUMER_PROOF', 'direct-consumer proof'),
            ('REVISION_HISTORY_DIRECT_CONSUMER_PROOF_TREE',
             'direct-consumer proof tree'),
            ('REVISION_HISTORY_REGRESSION_IDENTITY_PROOF',
             'regression-identity proof'),
            ('REVISION_HISTORY_REGRESSION_IDENTITY_PROOF_TREE',
             'regression-identity proof tree'),
            ('REVISION_HISTORY_RELEASE_PROJECTION_PROOF',
             'release-projection proof'),
            ('REVISION_HISTORY_RELEASE_PROJECTION_PROOF_TREE',
             'release-projection proof tree'),
            ('REVISION_HISTORY_MAIL_PROJECTION_PROOF',
             'mail-projection proof'),
            ('REVISION_HISTORY_MAIL_PROJECTION_PROOF_TREE',
             'mail-projection proof tree'),
        ):
            refuses('Revision-history binding refuses a substituted ' + label,
                    lambda attribute=attribute: altered_revision_identity(attribute))

        for attribute in ('REVISION_HISTORY_MODIFIED',
                          'REVISION_HISTORY_ADDITIONS',
                          'REVISION_HISTORY_PROOF_PATHS'):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, original | {'README.md'})
                refuses('Revision-history binding refuses expanded ' + attribute,
                        revision_validation)
            finally:
                setattr(proof, attribute, original)

        refuses('Revision-history binding refuses changed modified source',
                lambda: modified('foundation/revisions/RevisionDiff.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes()
                                     + b'\n// unreviewed revision implementation\n')))
        refuses('Revision-history binding refuses changed added source',
                lambda: modified('tests/revisions/integration.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes()
                                     + b'\n// unreviewed revision integration\n')))
        refuses('Revision-history binding refuses changed inventory bytes',
                lambda: modified(proof.INVENTORY,
                                 lambda target: target.write_bytes(
                                     target.read_bytes()
                                     + b'\n// unreviewed revision inventory\n')))
        refuses('Revision-history binding refuses changed deployed mirror bytes',
                lambda: modified('site/includes/foundation/revisions/RevisionDiff.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes().replace(b'\n', b'\r\n'))))
        refuses('Revision-history binding refuses executable added source',
                lambda: executable_mode('tests/revisions/integration.php',
                                        revision_validation))

        def revision_symlink(target):
            target.unlink()
            target.symlink_to('run.php')

        refuses('Revision-history binding refuses a symlinked addition',
                lambda: modified('tests/revisions/integration.php', revision_symlink))

        def revision_projection_race(path):
            target = fixture / path
            original = target.read_bytes()
            try:
                with proof.revision_history_projection(fixture):
                    target.write_bytes(original + b'\n# changed during projection\n')
            finally:
                target.write_bytes(original)

        refuses('Revision-history projection refuses modified-source drift on exit',
                lambda: revision_projection_race('foundation/revisions/RevisionDiff.php'))
        assert (proof._REVISION_HISTORY_PROJECTION_DEPTH == 0
                and not proof._REVISION_HISTORY_WORKTREE_OIDS
                and not proof._REVISION_HISTORY_PROOF_HEAD
                and not proof._REVISION_HISTORY_PROJECTION_ROOT_KEY)
        passed('Revision-history projection resets state after refusal')

        foreign_revision_root = fixture.parent / 'foreign-revision-root'
        subprocess.run(
            ['git', 'clone', '--quiet', '--shared', '--local',
             str(fixture), str(foreign_revision_root)], check=True)
        with proof.revision_history_projection(fixture):
            modified_path = next(iter(sorted(proof.REVISION_HISTORY_MODIFIED)))
            refuses('Revision-history byte projection refuses a foreign checkout',
                    lambda: proof.revision_history_projected_bytes(
                        foreign_revision_root, modified_path,
                        proof.actual_ordinary(foreign_revision_root, modified_path)))
            refuses('Revision-history Application bypass refuses a foreign checkout',
                    lambda: proof.application_bootstrap_authentication(
                        foreign_revision_root))
            refuses('Revision-history proof and live-index substitution refuse a foreign checkout',
                    lambda: proof.validate_cloud_init_diagnostic_source(
                        foreign_revision_root))
            refuses('Revision-history shipping inventory projection refuses a foreign checkout',
                    lambda: proof.canonical_inventory(foreign_revision_root))
            refuses('Revision-history addition admission refuses a foreign checkout',
                    lambda: proof.actual_paths(foreign_revision_root, set()))
            assert (proof._REVISION_HISTORY_PROJECTION_ROOT_KEY
                    == proof.root_key(fixture))
        assert not proof._REVISION_HISTORY_PROJECTION_ROOT_KEY
        passed('Revision-history projection binds every authority consumer to its exact checkout root')

        caller_refused = False
        try:
            with proof.revision_history_projection(fixture):
                raise RuntimeError('Synthetic revision-history caller refusal')
        except RuntimeError:
            caller_refused = True
        assert (caller_refused
                and proof._REVISION_HISTORY_PROJECTION_DEPTH == 0
                and not proof._REVISION_HISTORY_WORKTREE_OIDS
                and not proof._REVISION_HISTORY_PROOF_HEAD
                and not proof._REVISION_HISTORY_PROJECTION_ROOT_KEY)
        passed('Revision-history projection clears root-bound authority after caller failure')

        proof_head = proof.git(fixture, 'rev-parse', 'HEAD').decode().strip()
        proof_tree = proof.git(fixture, 'rev-parse', proof_head + '^{tree}').decode().strip()
        proof_parents = proof.git(
            fixture, 'show', '-s', '--format=%P', proof_head).decode().strip().split()
        refuses('Revision-history checkout refuses reversed merge parents',
                lambda: proof.validate_revision_history_checkout_history(
                    '1' * 40, [proof_head, proof.REVISION_HISTORY_BASE], proof_tree,
                    proof_head, proof_parents, proof_tree))
        refuses('Revision-history checkout refuses a non-tree-identical merge',
                lambda: proof.validate_revision_history_checkout_history(
                    '1' * 40, [proof.REVISION_HISTORY_BASE, proof_head], '2' * 40,
                    proof_head, proof_parents, proof_tree))

        with proof.revision_history_projection(fixture):
            application_oids, application_proof = (
                proof.application_bootstrap_authentication(fixture))
            assert (application_proof
                    and application_oids
                    and proof.application_bootstrap_raw_head(fixture) == proof_head)
            assert proof.ordinary(fixture, proof.INVENTORY) == proof.git(
                fixture, 'cat-file', 'blob',
                proof.REVISION_HISTORY_BASE + ':' + proof.INVENTORY)
            assert proof.canonical_inventory(fixture) == proof.git(
                fixture, 'cat-file', 'blob',
                proof.REVISION_HISTORY_BASE + ':' + proof.INVENTORY)
            assert not (proof.REVISION_HISTORY_ADDITIONS
                        & proof.actual_paths(fixture, set()))
        passed('Revision-history projection authenticates its live proof, reconstructs exact base inventory and hides only authenticated additions')

        def current_application_validation():
            with proof.revision_history_projection(fixture):
                return proof.validate_application_bootstrap_source(fixture)

        def current_application_authentication():
            with proof.revision_history_projection(fixture):
                return proof.application_bootstrap_authentication(fixture)

        current_application_validation()
        passed('Application bootstrap accepts distinct authenticated beta HEAD and projected index identities')

        original_index_projection = proof.staging_beta_projected_index_entries
        application_path = 'tests/acceptance_artifacts_test.py'

        def substitute_raw_head_for_projected_index(root_value, index_entries):
            projected = original_index_projection(root_value, index_entries)
            if proof.staging_beta_projection_active(root_value):
                projected[application_path] = proof.entries(
                    root_value, proof._STAGING_BETA_PROOF_HEAD)[application_path]
            return projected

        proof.staging_beta_projected_index_entries = substitute_raw_head_for_projected_index
        try:
            refuses('Application bootstrap refuses raw beta HEAD substituted for the projected index',
                    current_application_validation)
        finally:
            proof.staging_beta_projected_index_entries = original_index_projection

        def altered_application_bootstrap_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                current_application_validation()
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('APPLICATION_BOOTSTRAP_BASE', 'base'),
            ('APPLICATION_BOOTSTRAP_BASE_TREE', 'base tree'),
            ('APPLICATION_BOOTSTRAP_SOURCE', 'source'),
            ('APPLICATION_BOOTSTRAP_SOURCE_TREE', 'source tree'),
            ('APPLICATION_BOOTSTRAP_PROOF', 'accepted proof'),
            ('APPLICATION_BOOTSTRAP_PROOF_TREE', 'accepted proof tree'),
            ('APPLICATION_BOOTSTRAP_RESULTING_MAIN', 'accepted resulting main'),
            ('APPLICATION_BOOTSTRAP_RESULTING_MAIN_TREE', 'accepted resulting-main tree'),
            ('APPLICATION_BOOTSTRAP_RETENTION_PREDECESSOR', 'retention predecessor'),
            ('APPLICATION_BOOTSTRAP_RETENTION_PREDECESSOR_TREE',
             'retention predecessor tree'),
            ('APPLICATION_BOOTSTRAP_RETENTION_SOURCE', 'retention source'),
            ('APPLICATION_BOOTSTRAP_RETENTION_SOURCE_TREE', 'retention source tree'),
        ):
            refuses('Application bootstrap proof refuses a substituted ' + label,
                    lambda attribute=attribute:
                    altered_application_bootstrap_identity(attribute))

        original_application_paths = proof.APPLICATION_BOOTSTRAP_MODIFIED
        try:
            proof.APPLICATION_BOOTSTRAP_MODIFIED = (
                original_application_paths | {'README.md'})
            refuses('Application bootstrap proof refuses an expanded implementation path set',
                    current_application_validation)
        finally:
            proof.APPLICATION_BOOTSTRAP_MODIFIED = original_application_paths

        original_proof_paths = proof.APPLICATION_BOOTSTRAP_PROOF_PATHS
        try:
            proof.APPLICATION_BOOTSTRAP_PROOF_PATHS = original_proof_paths | {'README.md'}
            refuses('Application bootstrap proof refuses an expanded proof path set',
                    current_application_validation)
        finally:
            proof.APPLICATION_BOOTSTRAP_PROOF_PATHS = original_proof_paths

        for label, path, marker in (
            ('unpinned artifact action', '.github/workflows/application-tests.yml',
             b'actions/upload-artifact@ea165f8d65b6e75b540449e92b4886f43607fa02'),
            ('final checkout', '.github/workflows/application-tests.yml',
             b'      - name: Download exact bootstrap by immutable artifact ID'),
            ('bootstrap name download', '.github/workflows/application-tests.yml',
             b'          artifact-ids: ${{ needs.build.outputs.bootstrap_id }}'),
            ('post-authentication execution boundary', '.github/workflows/application-tests.yml',
             b'          exec(compile(helper, str(helper_path), \'exec\'), namespace, namespace)'),
            ('mandatory composition binding', '.github/workflows/application-tests.yml',
             b'CWP_COMPOSITION_ARTIFACT_DIGEST:'),
            ('full-attempt gate helper', 'tools/acceptance_artifacts.py',
             b"if not checkpoint_only and context.get('attempt') != '1':"),
            ('checkpoint/full distinction', 'tools/acceptance_artifacts.py',
             b"'full_partition_checks_passed': not errors and not checkpoint_only"),
            ('delivery evidence binding', 'tests/delivery_evidence_cases.py',
             b'bootstrap-source-guard.json'),
            ('bootstrap negative suite', 'tests/acceptance_artifacts_test.py',
             b'bootstrap'),
            ('acceptance contract helper identity', 'tools/acceptance-contract.json',
             b'1e5ad571da09b88bc327e1f07704b8a9e31e036d555480d8977028764df2a862'),
            ('workflow-contract proof projection',
             'tests/account_notification_workflow_contract.py',
             b'APPLICATION_BOOTSTRAP_SOURCE'),
            ('bounded Diagnostic checkout ancestry',
             '.github/workflows/diagnostic-tests.yml',
             b'fetch-depth: 6'),
            ('Diagnostic exact bootstrap creation',
             '.github/workflows/diagnostic-tests.yml',
             b'run: python3 tools/acceptance_artifacts.py create-bootstrap'),
            ('Diagnostic atomic bootstrap guard and input seal',
             '.github/workflows/diagnostic-tests.yml',
             b'run: |\n          python3 tools/acceptance_artifacts.py guard-bootstrap\n'
             b'          python3 tools/acceptance_artifacts.py pack-inputs'),
        ):
            refuses('Application bootstrap proof refuses changed ' + label,
                    lambda path=path, marker=marker: modified(
                        path,
                        lambda target, marker=marker: target.write_bytes(
                            target.read_bytes().replace(marker, marker + b'-changed', 1))))

        refuses('Application bootstrap proof refuses executable implementation mode',
                lambda: executable_mode(
                    '.github/workflows/application-tests.yml',
                    current_application_validation))
        refuses('Application bootstrap proof refuses executable workflow-contract mode',
                lambda: executable_mode(
                    'tests/account_notification_workflow_contract.py',
                    current_application_validation))

        proof._APPLICATION_BOOTSTRAP_AUTHORITY_CACHE.clear()
        original_application_validator = proof.validate_application_bootstrap_source
        application_validation_calls = []

        def counted_application_validator(root_value):
            application_validation_calls.append(proof.root_key(root_value))
            return original_application_validator(root_value)

        proof.validate_application_bootstrap_source = counted_application_validator
        try:
            first_authority = current_application_authentication()
            second_authority = current_application_authentication()
        finally:
            proof.validate_application_bootstrap_source = original_application_validator
        assert (first_authority == second_authority
                and len(application_validation_calls) == 1
                and len(proof._APPLICATION_BOOTSTRAP_AUTHORITY_CACHE) == 1)
        passed('Direct Application bootstrap authentication reuses only an exact authenticated signature')

        contract_path = 'tests/account_notification_workflow_contract.py'
        contract_target = fixture / contract_path
        contract_bytes = contract_target.read_bytes()
        try:
            contract_target.write_bytes(contract_bytes + b'\n# synthetic cache mutation\n')
            refuses('Application bootstrap authority cache refuses changed authenticated bytes',
                    current_application_authentication)
        finally:
            contract_target.write_bytes(contract_bytes)
            proof._APPLICATION_BOOTSTRAP_AUTHORITY_CACHE.clear()

        current_application_authentication()
        refuses('Application bootstrap authority cache refuses changed authenticated index mode',
                lambda: executable_mode(
                    contract_path,
                    current_application_authentication))
        proof._APPLICATION_BOOTSTRAP_AUTHORITY_CACHE.clear()

        current_application_authentication()
        original_signature = proof.application_bootstrap_cache_signature
        signature_calls = []

        def raced_application_signature(root_value):
            signature = original_signature(root_value)
            signature_calls.append(signature)
            return signature if len(signature_calls) == 1 else signature + ('raced',)

        proof.application_bootstrap_cache_signature = raced_application_signature
        try:
            refuses('Application bootstrap cached authentication brackets signature races',
                    current_application_authentication)
        finally:
            proof.application_bootstrap_cache_signature = original_signature
            proof._APPLICATION_BOOTSTRAP_AUTHORITY_CACHE.clear()

        original_head = proof.git(fixture, 'rev-parse', 'HEAD').decode().strip()
        workflow = '.github/workflows/diagnostic-tests.yml'
        original_workflow = proof.actual_ordinary(fixture, workflow)
        original_workflow_entry = proof.raw_current_index_entries(fixture)[workflow]
        original_authority = current_application_authentication()
        reviewed_proof_head = proof.application_bootstrap_retention_proof_head(
            fixture, original_head)
        subprocess.run(['git', 'checkout', '--quiet', '--detach',
                        proof.APPLICATION_BOOTSTRAP_RESULTING_MAIN],
                       cwd=fixture, check=True)
        subprocess.run(
            ['git', '-c', 'user.name=Composition Test',
             '-c', 'user.email=composition@example.invalid', 'merge', '--quiet', '--no-ff',
             '-m', 'Synthetic accepted retention merge', reviewed_proof_head],
            cwd=fixture, check=True)
        accepted_merge = subprocess.run(
            ['git', 'rev-parse', 'HEAD'], cwd=fixture, capture_output=True,
            check=True, text=True).stdout.strip()
        subprocess.run(
            ['git', '-c', 'user.name=Composition Test',
             '-c', 'user.email=composition@example.invalid',
             'commit', '--quiet', '--allow-empty', '-m', 'Unrelated later descendant'],
            cwd=fixture, check=True)
        try:
            assert proof.application_bootstrap_authentication(fixture) == original_authority
            passed('Application bootstrap authority admits a later descendant of the exact accepted merge')
            target = fixture / workflow
            target.write_bytes(target.read_bytes() + b'\n# protected HEAD mutation\n')
            subprocess.run(['git', 'add', '--', workflow], cwd=fixture, check=True)
            subprocess.run(
                ['git', '-c', 'user.name=Composition Test',
                 '-c', 'user.email=composition@example.invalid', 'commit', '--quiet',
                 '-m', 'Protected retained path mutation'], cwd=fixture, check=True)
            subprocess.run(['git', 'checkout', accepted_merge, '--', workflow],
                           cwd=fixture, check=True)
            assert (proof.actual_ordinary(fixture, workflow)
                    == proof.git(fixture, 'cat-file', 'blob', accepted_merge + ':' + workflow)
                    and proof.raw_current_index_entries(fixture)[workflow]
                    == proof.entries(fixture, accepted_merge)[workflow]
                    and proof.entries(fixture, proof.git(fixture, 'rev-parse', 'HEAD').decode().strip())[workflow]
                    != proof.entries(fixture, accepted_merge)[workflow])
            refuses('Application bootstrap authority checks HEAD tree even when index and worktree are restored',
                    lambda: proof.application_bootstrap_authentication(fixture))
        finally:
            # This is the disposable fixture only. The negative test deliberately
            # stages the accepted workflow over the synthetic mutated HEAD.
            # Clear only that path before returning to the original beta.2 HEAD.
            subprocess.run(['git', 'restore', '--source=HEAD', '--staged',
                            '--worktree', '--', workflow], cwd=fixture, check=True)
            subprocess.run(['git', 'diff', '--exit-code', '--', workflow],
                           cwd=fixture, check=True)
            subprocess.run(['git', 'diff', '--cached', '--exit-code', '--', workflow],
                           cwd=fixture, check=True)
            subprocess.run(['git', 'checkout', '--quiet', '--detach', original_head],
                           cwd=fixture, check=True)
            proof._APPLICATION_BOOTSTRAP_AUTHORITY_CACHE.clear()
        assert (proof.git(fixture, 'rev-parse', 'HEAD').decode().strip() == original_head
                and proof.actual_ordinary(fixture, workflow) == original_workflow
                and proof.raw_current_index_entries(fixture)[workflow] == original_workflow_entry)
        passed('Synthetic HEAD mutation cleanup restores exact original beta.2 checkout and index')

        for cache_index in range(proof._APPLICATION_BOOTSTRAP_AUTHORITY_CACHE_LIMIT + 2):
            proof.cache_application_bootstrap_authority(
                fixture / ('synthetic-cache-' + str(cache_index)),
                ('signature', cache_index), ({}, 'head-' + str(cache_index)))
        assert (len(proof._APPLICATION_BOOTSTRAP_AUTHORITY_CACHE)
                == proof._APPLICATION_BOOTSTRAP_AUTHORITY_CACHE_LIMIT == 4)
        proof._APPLICATION_BOOTSTRAP_AUTHORITY_CACHE.clear()
        passed('Application bootstrap direct-authentication cache has a strict four-root LRU bound')

        def nested_application_bootstrap_projection():
            with proof.revision_history_projection(fixture):
                with proof.application_bootstrap_projection(fixture):
                    with proof.application_bootstrap_projection(fixture):
                        pass

        refuses('Application bootstrap projection refuses nested projection state',
                nested_application_bootstrap_projection)
        assert (proof._APPLICATION_BOOTSTRAP_PROJECTION_DEPTH == 0
                and not proof._APPLICATION_BOOTSTRAP_WORKTREE_OIDS
                and not proof._APPLICATION_BOOTSTRAP_PROOF_HEAD
                and not proof._APPLICATION_BOOTSTRAP_PROJECTION_ROOT_KEY)
        passed('Application bootstrap projection clears authenticated state after refusal')

        foreign_root = fixture.parent / 'foreign-application-root'
        foreign_root.mkdir()
        with (proof.revision_history_projection(fixture),
              proof.application_bootstrap_projection(fixture)):
            refuses('Application bootstrap projection refuses authority for a foreign root',
                    lambda: proof.application_bootstrap_authentication(foreign_root))
            assert (proof._APPLICATION_BOOTSTRAP_PROJECTION_ROOT_KEY
                    == proof.root_key(fixture))
        assert not proof._APPLICATION_BOOTSTRAP_PROJECTION_ROOT_KEY
        passed('Application bootstrap projection binds and clears its exact root identity')

        retention_path = '.github/workflows/diagnostic-tests.yml'
        retained_source = proof.git(
            fixture, 'cat-file', 'blob',
            proof.APPLICATION_BOOTSTRAP_RETENTION_SOURCE + ':' + retention_path)
        retained_predecessor = proof.git(
            fixture, 'cat-file', 'blob',
            proof.APPLICATION_BOOTSTRAP_RETENTION_PREDECESSOR + ':' + retention_path)
        current_retention = proof.git(
            fixture, 'cat-file', 'blob',
            proof.BETA2_RECEIPT_REPAIR_SOURCE + ':' + retention_path)
        assert (proof.actual_ordinary(fixture, retention_path) == current_retention
                and proof.ordinary(fixture, retention_path) == retained_source)
        with (proof.revision_history_projection(fixture),
              proof.application_bootstrap_projection(fixture)):
            assert (proof.actual_ordinary(fixture, retention_path) == current_retention
                    and proof.beta2_projected_bytes(fixture, retention_path, current_retention)
                    == retained_source
                    and proof.ordinary(fixture, retention_path) == retained_predecessor
                    and proof.digest(proof.diagnostic_delta(fixture, retention_path))
                    == proof.DIAGNOSTIC_ADDITION_SHA256[retention_path]['delta'])
        passed('Application bootstrap projection restores exact predecessor Diagnostic bytes')

        caller_refused = False
        try:
            with (proof.revision_history_projection(fixture),
                  proof.application_bootstrap_projection(fixture)):
                raise RuntimeError('Synthetic Application bootstrap caller refusal')
        except RuntimeError:
            caller_refused = True
        assert (caller_refused
                and proof._APPLICATION_BOOTSTRAP_PROJECTION_DEPTH == 0
                and not proof._APPLICATION_BOOTSTRAP_WORKTREE_OIDS
                and not proof._APPLICATION_BOOTSTRAP_PROOF_HEAD
                and not proof._APPLICATION_BOOTSTRAP_PROJECTION_ROOT_KEY)
        passed('Application bootstrap projection clears authenticated state after caller failure')

        early_path = 'site/app/billing/software_client.php'
        original_validator = proof.validate_application_reply_folder_route
        reached_historical_validation = []

        def unexpected_historical_validation(root):
            reached_historical_validation.append(root)
            raise AssertionError('Historical validation ran before tracked-source refusal')

        proof.validate_application_reply_folder_route = unexpected_historical_validation
        try:
            refuses('Refuses unstaged tracked drift before historical validation',
                    lambda: modified(
                        early_path,
                        lambda target: target.write_bytes(
                            target.read_bytes() + b'\n# preflight mutation\n')))
            assert not reached_historical_validation
        finally:
            proof.validate_application_reply_folder_route = original_validator
        passed('Tracked-source preflight precedes expensive historical validation')

        target = fixture / early_path
        original = target.read_bytes()
        permission = target.stat().st_mode & 0o777
        try:
            target.write_bytes(original + b'\n# staged preflight mutation\n')
            subprocess.run(['git', 'add', '--', early_path], cwd=fixture, check=True)
            refuses('Refuses staged tracked drift before historical projection',
                    lambda: proof.verify_current(fixture))
        finally:
            subprocess.run(['git', 'reset', '--quiet', 'HEAD', '--', early_path],
                           cwd=fixture, check=True)
            target.write_bytes(original)
            target.chmod(permission)

        try:
            target.write_bytes(original + b'\n# staged cancellation mutation\n')
            subprocess.run(['git', 'add', '--', early_path], cwd=fixture, check=True)
            target.write_bytes(original)
            refuses('Refuses offsetting staged and unstaged tracked drift',
                    lambda: proof.verify_current(fixture))
        finally:
            subprocess.run(['git', 'reset', '--quiet', 'HEAD', '--', early_path],
                           cwd=fixture, check=True)
            target.write_bytes(original)
            target.chmod(permission)

        original_preflight = proof.tracked_source_preflight

        def stage_after_authenticated_preflight(root_value, proof_files):
            result = original_preflight(root_value, proof_files)
            if Path(root_value) == fixture:
                target.write_bytes(original + b'\n# post-preflight staged mutation\n')
                subprocess.run(['git', 'add', '--', early_path], cwd=fixture, check=True)
                target.write_bytes(original)
            return result

        proof.tracked_source_preflight = stage_after_authenticated_preflight
        try:
            refuses('Full verification refuses a staged mutation after authenticated preflight',
                    lambda: proof.verify_current(fixture))
        finally:
            proof.tracked_source_preflight = original_preflight
            target.write_bytes(original)
            subprocess.run(['git', 'add', '--', early_path], cwd=fixture, check=True)
            target.chmod(permission)

        proof_target = fixture / proof.RECEIPT
        proof_original = proof_target.read_bytes()
        try:
            proof_target.write_bytes(proof_original + b'\n')
            subprocess.run(['git', 'add', '--', proof.RECEIPT], cwd=fixture, check=True)
            proof_target.write_bytes(proof_original)
            refuses('Refuses staged proof bytes that differ from validated worktree bytes',
                    lambda: proof.verify_current(fixture))
        finally:
            subprocess.run(['git', 'reset', '--quiet', 'HEAD', '--', proof.RECEIPT],
                           cwd=fixture, check=True)
            proof_target.write_bytes(proof_original)

        try:
            subprocess.run(['git', 'update-index', '--chmod=+x', '--', proof.REGRESSION],
                           cwd=fixture, check=True)
            refuses('Refuses a staged executable mode for a proof file',
                    lambda: proof.verify_current(fixture))
        finally:
            subprocess.run(['git', 'reset', '--quiet', 'HEAD', '--', proof.REGRESSION],
                           cwd=fixture, check=True)

        def remove_receipt_inverse(target):
            data = json.loads(target.read_bytes())
            data['adapters']['tests/tickets_integration_contract.py']['edits'].pop()
            target.write_text(json.dumps(data))

        reached_historical_validation.clear()
        proof.validate_application_reply_folder_route = unexpected_historical_validation
        try:
            refuses('Refuses changed canonical receipt content before historical validation',
                    lambda: modified(proof.RECEIPT, remove_receipt_inverse))
            assert not reached_historical_validation
        finally:
            proof.validate_application_reply_folder_route = original_validator
        passed('Canonical receipt content is bound before historical validation')

        def replace_exactly_once(target, before, after):
            value = target.read_bytes()
            assert value.count(before) == 1
            target.write_bytes(value.replace(before, after, 1))

        duplicate_cases = (
            ('top-level duplicate name',
             b'{\n  "format": 6,',
             b'{\n  "format": 999,\n  "format": 6,'),
            ('nested duplicate name',
             b'    "account": {\n      "commit": ',
             b'    "account": {\n      "commit": "' + b'0' * 40
             + b'",\n      "commit": '),
            ('non-finite constant', b'"format": 6', b'"format": NaN'),
        )
        reached_historical_validation.clear()
        proof.validate_application_reply_folder_route = unexpected_historical_validation
        try:
            for label, before, after in duplicate_cases:
                refuses('Refuses composition receipt ' + label,
                        lambda before=before, after=after: modified(
                            proof.RECEIPT,
                            lambda target: replace_exactly_once(
                                target, before, after)))
                assert not reached_historical_validation
        finally:
            proof.validate_application_reply_folder_route = original_validator
        passed('Strict receipt parsing precedes historical validation')

        for name, path in (
            ('current software authority application', 'site/app/billing/software_client.php'),
            ('current finance application', 'site/app/billing/finance_subscription.php'),
            ('current notification application', 'site/app/notifications/outbox.php'),
            ('retained native software assertions', 'tests/software_commerce_native.php'),
            ('standalone software source proof', 'tests/software_authority_provenance.py'),
            ('standalone finance source proof', 'tests/finance_recovery_provenance.py'),
            ('original notification receipt', 'docs/NOTIFICATION_SETTINGS_FRESHNESS_CORRECTION.json'),
            ('protected complete application workflow', '.github/workflows/application-tests.yml'),
            ('current artifact source binding contract', 'tools/acceptance-contract.json'),
            ('bounded buffered SMTP acceptance fixture', 'tests/mail_submission_server.py'),
            ('bounded Sent-copy acceptance fixture', 'tests/mail_submissions_cases.py'),
            ('current canonical installer inventory', proof.INVENTORY),
            ('finite comparison adapter', 'tests/provider_browser_fixture_provenance.py'),
            ('composition verifier', proof.VERIFIER),
            ('actual-filesystem regression suite', proof.REGRESSION),
        ):
            refuses('Refuses altered ' + name, lambda path=path: modified(path, lambda target: target.write_bytes(target.read_bytes() + b'\n# unreviewed source\n')))

        smtp_fixture = 'tests/mail_submission_server.py'
        refuses('Refuses byte-at-a-time SMTP fixture regression',
                lambda: modified(smtp_fixture, lambda target: target.write_bytes(
                    target.read_bytes().replace(b's.recv(65536)', b's.recv(1)', 1))))
        refuses('Refuses reduced SMTP fixture DATA ceiling',
                lambda: modified(smtp_fixture, lambda target: target.write_bytes(
                    target.read_bytes().replace(b"len(attempt['data'])<=1048576",
                                                b"len(attempt['data'])<=65536", 1))))

        sent_copy_fixture = 'tests/mail_submissions_cases.py'
        refuses('Refuses removal of the large Sent-copy APPEND fixture mode',
                lambda: modified(sent_copy_fixture, lambda target: target.write_bytes(
                    target.read_bytes().replace(
                        b"    inbox_server.mode = 'append'\n    r = member.post(attach_copy_page,",
                        b"    r = member.post(attach_copy_page,", 1))))

        reply_fixture = 'tests/mail_reply_cases.py'
        refuses('Refuses removal of the Reply fixture folder identity',
                lambda: modified(reply_fixture, lambda target: target.write_bytes(
                    target.read_bytes().replace(b", 'folder': 'INBOX'}\n", b"}\n", 1))))

        path = 'site/app/billing/software_client.php'
        refuses('Refuses removal of an actual current application file',
                lambda: modified(path, lambda target: target.unlink()))

        original_filesystem_mode = proof.filesystem_mode
        original_index_modes = proof._CURRENT_INDEX_MODES
        try:
            proof.filesystem_mode = lambda root, candidate: (
                '100755' if candidate == path else original_filesystem_mode(root, candidate))
            assert proof.windows_index_mode(path, {path: '100644'}) == '100644'
            assert proof.windows_index_mode(path, {path: '100755'}) == '100755'
            refuses('Windows mode authority refuses a missing tracked index entry',
                    lambda: proof.windows_index_mode(path, {}))
            refuses('Windows mode authority refuses an invalid tracked index mode',
                    lambda: proof.windows_index_mode(path, {path: '100664'}))
            if os.name == 'nt':
                proof._CURRENT_INDEX_MODES = {path: '100644'}
                assert proof.mode(fixture, path) == '100644'
            else:
                assert proof.mode(fixture, path) == '100755'
        finally:
            proof.filesystem_mode = original_filesystem_mode
            proof._CURRENT_INDEX_MODES = original_index_modes
        passed('Tracked mode authority uses exact Windows index modes and POSIX filesystem modes')

        refuses('Refuses an unexpected executable mode on actual application source',
                lambda: executable_mode(path))

        def symlink(target):
            target.unlink()
            target.symlink_to('software_orders.php')

        refuses('Refuses a real symlink replacing current application source', lambda: modified(path, symlink))
        refuses('Navigation-state binding refuses changed disclosure script bytes',
                lambda: modified('site/assets/js/admin.js',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n// unreviewed state source\n')))
        refuses('Navigation-state binding refuses changed mobile-topbar stylesheet bytes',
                lambda: modified('site/assets/css/admin.css',
                                 lambda target: target.write_bytes(
                                     target.read_bytes().replace(
                                         b'.admin-profile{flex-shrink:0}',
                                         b'.admin-profile{flex-shrink:1}', 1))))
        refuses('Navigation-state binding refuses a stale revision inventory expectation',
                lambda: modified('tests/revisions/workflow_contract.py',
                                 lambda target: replace_exactly_once(
                                     target,
                                     b'2897adfc2b61069d4e05be3da414c3dad14c47ed9e6638b58a9cebde81c44b6e',
                                     b'194f1e2a71a2d5b322ad154ecaa3adf2c0e03f6d7b017faffe8d83f343ad0c69')))
        refuses('Navigation-state binding refuses the ambiguous mail-result status locator',
                lambda: modified(
                    'tests/mail_submissions_cases.py',
                    lambda target: target.write_bytes(target.read_bytes().replace(
                        b"submission_status = page.get_by_role('main').get_by_role('status')",
                        b"submission_status = page.locator('[role=status]')", 1))))
        refuses('Navigation-state binding refuses its missing executable contract',
                lambda: modified('tests/admin_navigation_state_contract.js',
                                 lambda target: target.unlink()))
        refuses('Navigation-state binding refuses executable browser evidence',
                lambda: executable_mode('tests/release_cases.py'))
        refuses('Navigation-state binding refuses the stale nonexistent client label',
                lambda: modified(
                    'tests/release_cases.py',
                    lambda target: target.write_bytes(target.read_bytes().replace(
                        b"name='Client workspace',exact=True",
                        b"name='Clients',exact=True", 1))))
        refuses('Navigation-state binding refuses a symlinked contract',
                lambda: modified('tests/admin_navigation_state_contract.js', symlink))

        original_nav_source_tree = proof.ADMIN_NAV_STATE_SOURCE_TREE
        try:
            proof.ADMIN_NAV_STATE_SOURCE_TREE = '0' * 40
            refuses('Navigation-state binding refuses substituted source identity',
                    lambda: proof.validate_admin_nav_state_source(fixture))
        finally:
            proof.ADMIN_NAV_STATE_SOURCE_TREE = original_nav_source_tree

        original_nav_predecessor_tree = proof.ADMIN_NAV_STATE_PREDECESSOR_TREE
        try:
            proof.ADMIN_NAV_STATE_PREDECESSOR_TREE = '0' * 40
            refuses('Navigation-state binding refuses substituted predecessor identity',
                    lambda: proof.validate_admin_nav_state_source(fixture))
        finally:
            proof.ADMIN_NAV_STATE_PREDECESSOR_TREE = original_nav_predecessor_tree

        original_nav_failed_tree = proof.ADMIN_NAV_STATE_FAILED_SOURCE_TREE
        try:
            proof.ADMIN_NAV_STATE_FAILED_SOURCE_TREE = '0' * 40
            refuses('Navigation-state binding refuses substituted failed-source identity',
                    lambda: proof.validate_admin_nav_state_source(fixture))
        finally:
            proof.ADMIN_NAV_STATE_FAILED_SOURCE_TREE = original_nav_failed_tree

        original_nav_revision_tree = proof.ADMIN_NAV_STATE_REVISION_SOURCE_TREE
        try:
            proof.ADMIN_NAV_STATE_REVISION_SOURCE_TREE = '0' * 40
            refuses('Navigation-state binding refuses substituted revision-source identity',
                    lambda: proof.validate_admin_nav_state_source(fixture))
        finally:
            proof.ADMIN_NAV_STATE_REVISION_SOURCE_TREE = original_nav_revision_tree

        original_nav_revision_proof_tree = proof.ADMIN_NAV_STATE_REVISION_PROOF_TREE
        try:
            proof.ADMIN_NAV_STATE_REVISION_PROOF_TREE = '0' * 40
            refuses('Navigation-state binding refuses substituted revision-proof identity',
                    lambda: proof.validate_admin_nav_state_source(fixture))
        finally:
            proof.ADMIN_NAV_STATE_REVISION_PROOF_TREE = original_nav_revision_proof_tree

        nav_beta2_proof = '81cface107b142c05cc87f8579df834e403c2c9d'
        assert (proof.beta2_descendant(fixture)
                and proof.git(fixture, 'show', '-s', '--format=%P',
                              proof.BETA2_BASE).decode().strip().split()
                == [proof.ADMIN_FOUNDATION_BASE, nav_beta2_proof]
                and not proof.beta2_projection_active(fixture)
                and not proof.admin_nav_state_projection_active(fixture))
        with proof.revision_history_projection(fixture):
            assert (proof.beta2_projection_active(fixture)
                    and proof.admin_nav_state_projection_active(fixture)
                    and proof.revision_history_projection_active(fixture)
                    and proof._ADMIN_NAV_STATE_PROOF_HEAD == nav_beta2_proof
                    and all(proof._ADMIN_NAV_STATE_WORKTREE_OIDS[path]
                            == proof.entries(fixture, nav_beta2_proof)[path][1]
                            for path in proof.ADMIN_NAV_STATE_PROOF_PATHS))
        assert (not proof.beta2_projection_active(fixture)
                and not proof.admin_nav_state_projection_active(fixture)
                and not proof.revision_history_projection_active(fixture)
                and not proof._BETA2_WORKTREE_OIDS
                and not proof._BETA2_PROOF_HEAD
                and not proof._ADMIN_NAV_STATE_WORKTREE_OIDS
                and not proof._ADMIN_NAV_STATE_PROOF_HEAD)
        passed('Direct revision projection authenticates and cleanly exits the exact beta.2 navigation proof')

        def changed_direct_navigation_projection():
            target = fixture / 'site/assets/js/admin.js'
            original = target.read_bytes()
            try:
                target.write_bytes(original + b'\n// unreviewed direct navigation mutation\n')
                with proof.admin_nav_state_projection(fixture):
                    pass
            finally:
                target.write_bytes(original)

        refuses('Direct navigation projection refuses a beta.2 descendant mutation',
                changed_direct_navigation_projection)
        assert (not proof.beta2_projection_active(fixture)
                and not proof.admin_nav_state_projection_active(fixture)
                and not proof._BETA2_WORKTREE_OIDS
                and not proof._ADMIN_NAV_STATE_WORKTREE_OIDS)

        with proof.admin_nav_state_projection(fixture):
            assert (proof.beta2_projection_active(fixture)
                    and proof.admin_nav_state_projection_active(fixture)
                    and proof._ADMIN_NAV_STATE_PROOF_HEAD == nav_beta2_proof)
            refuses('Navigation-state projection refuses nesting',
                    lambda: proof.admin_nav_state_projection(fixture).__enter__())
            nav_index = proof.raw_current_index_entries(fixture)
            changed_nav_index = dict(nav_index)
            changed_nav_index['site/assets/js/admin.js'] = ('100644', '0' * 40)
            refuses('Navigation-state projection refuses a changed source index entry',
                    lambda: proof.admin_nav_state_projected_index_entries(
                        fixture, changed_nav_index))
            refuses('Navigation-state projection refuses a changed proof index entry',
                    lambda: proof.admin_nav_state_historical_proof_index_entry(
                        fixture, proof.VERIFIER, ('100644', '0' * 40)))
            for nav_path in proof.ADMIN_NAV_STATE_MODIFIED:
                assert (proof.admin_nav_state_projected_bytes(
                            fixture, nav_path, proof.actual_ordinary(fixture, nav_path))
                        == proof.git(fixture, 'cat-file', 'blob',
                                     proof.ADMIN_NAV_STATE_BASE + ':' + nav_path))
            proof_path = proof.VERIFIER
            assert (proof.admin_nav_state_historical_proof_bytes(
                        fixture, proof_path, proof.actual_ordinary(fixture, proof_path))
                    == proof.git(fixture, 'cat-file', 'blob',
                                 proof.ADMIN_NAV_STATE_BASE + ':' + proof_path))
            tracked = set(proof.git(fixture, 'ls-files', '-z').decode().split('\0')) - {''}
            assert proof.ADMIN_NAV_STATE_ADDITIONS.isdisjoint(
                proof.actual_paths(fixture, tracked))
        assert (not proof.beta2_projection_active(fixture)
                and not proof.admin_nav_state_projection_active(fixture)
                and not proof._BETA2_WORKTREE_OIDS
                and not proof._ADMIN_NAV_STATE_WORKTREE_OIDS)
        passed('Navigation-state projection restores exact failed-head bytes and removes only its addition')

        refuses('Administration-foundation binding refuses changed navigation script bytes',
                lambda: modified('site/assets/js/admin.js',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n// unreviewed navigation source\n')))
        refuses('Administration-foundation binding refuses its missing design document',
                lambda: modified('docs/ADMINISTRATION_REDESIGN.md',
                                 lambda target: target.unlink()))
        refuses('Administration-foundation binding refuses executable layout source',
                lambda: executable_mode('site/includes/layout/admin.php'))
        refuses('Administration-foundation binding refuses a symlinked navigation source',
                lambda: modified('site/assets/js/admin.js', symlink))

        original_admin_source_tree = proof.ADMIN_FOUNDATION_SOURCE_TREE
        try:
            proof.ADMIN_FOUNDATION_SOURCE_TREE = '0' * 40
            refuses('Administration-foundation binding refuses substituted source identity',
                    lambda: proof.validate_admin_foundation_source(fixture))
        finally:
            proof.ADMIN_FOUNDATION_SOURCE_TREE = original_admin_source_tree

        with proof.admin_foundation_projection(fixture):
            proof_path = proof.VERIFIER
            assert proof.ordinary(fixture, proof_path) == proof.actual_ordinary(fixture, proof_path)
            assert proof.admin_foundation_historical_proof_bytes(
                fixture, proof_path, proof.actual_ordinary(fixture, proof_path)) == proof.git(
                    fixture, 'cat-file', 'blob', proof.ADMIN_FOUNDATION_BASE + ':' + proof_path)
            release_path = 'tests/release_cases.py'
            assert proof.ordinary(fixture, release_path) == proof.git(
                fixture, 'cat-file', 'blob', proof.ADMIN_FOUNDATION_BASE + ':' + release_path)
        passed('Administration projection keeps live proof visible and separately restores exact predecessor source')

        def addition(path):
            target = fixture / path
            target.write_bytes(b'<?php /* unreviewed addition */\n')
            try:
                proof.verify_current(fixture)
            finally:
                target.unlink()

        reached_historical_validation.clear()
        proof.validate_application_reply_folder_route = unexpected_historical_validation
        try:
            refuses('Refuses an untracked additional source file',
                    lambda: addition('tests/unreviewed_composition.py'))
            assert not reached_historical_validation
        finally:
            proof.validate_application_reply_folder_route = original_validator
        passed('Untracked-source preflight precedes expensive historical validation')
        refuses('Refuses a hidden additional shipping file', lambda: addition('site/.unreviewed-composition.php'))

        ignored_ops = fixture / 'ops/twentyi-cloud-root/__pycache__/unreviewed_source.py'
        ignored_parent_existed = ignored_ops.parent.exists()
        ignored_ops.parent.mkdir(parents=True, exist_ok=True)
        ignored_ops.write_bytes(b'raise RuntimeError("unreviewed ignored source")\n')
        reached_historical_validation.clear()
        proof.validate_application_reply_folder_route = unexpected_historical_validation
        try:
            assert subprocess.run(
                ['git', 'check-ignore', '--quiet', '--',
                 ignored_ops.relative_to(fixture).as_posix()], cwd=fixture).returncode == 0
            refuses('Refuses ignored source under a tracked operations tree',
                    lambda: proof.verify_current(fixture))
            assert not reached_historical_validation
        finally:
            proof.validate_application_reply_folder_route = original_validator
            ignored_ops.unlink()
            if not ignored_parent_existed:
                ignored_ops.parent.rmdir()
        passed('Ignored operations source is inventoried before historical validation')

        for path in sorted(proof.UX09_ADDITIONS):
            refuses('Refuses altered exact UX-09 addition ' + path,
                    lambda path=path: modified(
                        path, lambda target: target.write_bytes(target.read_bytes() + b'\n# unreviewed UX-09 source\n')))
            refuses('Refuses missing exact UX-09 addition ' + path,
                    lambda path=path: modified(path, lambda target: target.unlink()))
        refuses('Refuses altered exact UX-09 shipping integration',
                lambda: modified('site/app/clients/accounts.php',
                                 lambda target: target.write_bytes(target.read_bytes() + b'\n# unreviewed identity authority\n')))
        refuses('Refuses altered exact UX-09 CI successor',
                lambda: modified('tests/domain_registration_drafts_native.php',
                                 lambda target: target.write_bytes(target.read_bytes() + b'\n// unreviewed fixture change\n')))
        refuses('Refuses altered exact UX-09 security successor',
                lambda: modified('site/app/mail/transport.php',
                                 lambda target: target.write_bytes(target.read_bytes() + b'\n// unreviewed delivery change\n')))
        refuses('Refuses altered exact UX-09 cloud-proof successor',
                lambda: modified('tests/cloud_site_intake_wiring.py',
                                 lambda target: target.write_bytes(target.read_bytes() + b'\n# unreviewed projection change\n')))

        def altered_ux09_receipt(change):
            def rewrite(target):
                data = json.loads(target.read_bytes())
                change(data)
                target.write_text(json.dumps(data))
            modified(proof.UX09_SOURCE_RECEIPT, rewrite)

        refuses('Refuses substituting the UX-09 resulting-main base',
                lambda: altered_ux09_receipt(lambda data: data.__setitem__('base_commit', '0' * 40)))
        refuses('Refuses substituting the UX-09 implementation source',
                lambda: altered_ux09_receipt(lambda data: data.__setitem__('source_commit', '0' * 40)))
        refuses('Refuses omitting an exact UX-09 addition admission',
                lambda: altered_ux09_receipt(lambda data: data['added'].pop('site/app/clients/public_identity.php')))

        for name, path in (
            ('Reply/Forward submission runtime', 'site/app/mail/submissions.php'),
            ('Reply/Forward canonical class', 'foundation/mail-compose/ReplyDraft.php'),
            ('Reply/Forward shipping mirror', 'site/includes/foundation/mail-compose/ReplyDraft.php'),
            ('Reply/Forward shared schema registry', 'site/app/settings/database_schemas.php'),
            ('Reply/Forward shared staff authority', 'site/app/staff/accounts.php'),
            ('Reply/Forward canonical installer inventory', proof.INVENTORY),
        ):
            refuses('Refuses altered exact ' + name,
                    lambda path=path: modified(
                        path, lambda target: target.write_bytes(
                            target.read_bytes() + b'\n# unreviewed Reply/Forward source\n')))
        refuses('Refuses a missing Reply/Forward addition',
                lambda: modified('site/app/mail/replies.php', lambda target: target.unlink()))
        refuses('Refuses an executable mode on a Reply/Forward addition',
                lambda: executable_mode('foundation/mail-compose/ReplyDraft.php'))
        refuses('Refuses an alternate Reply/Forward workflow trigger',
                lambda: modified('.github/workflows/mail-copied-draft-native.yml',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\nworkflow_dispatch:\n')))

        def altered_mail_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_mail_reply_forward_source(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted Reply/Forward source tree',
                lambda: altered_mail_identity('MAIL_REPLY_FORWARD_SOURCE_TREE'))
        refuses('Refuses a substituted Reply/Forward prepared parent',
                lambda: altered_mail_identity('MAIL_REPLY_FORWARD_PREPARED'))

        def altered_mail_workflow_fix_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_mail_reply_forward_workflow_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted Reply/Forward workflow-fix source tree',
                lambda: altered_mail_workflow_fix_identity(
                    'MAIL_REPLY_FORWARD_WORKFLOW_FIX_SOURCE_TREE'))
        refuses('Refuses a substituted Reply/Forward workflow-fix parent',
                lambda: altered_mail_workflow_fix_identity(
                    'MAIL_REPLY_FORWARD_WORKFLOW_FIX_BASE'))

        def altered_mail_thread_header_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_mail_thread_header_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted structured-thread source tree',
                lambda: altered_mail_thread_header_identity(
                    'MAIL_THREAD_HEADER_FIX_SOURCE_TREE'))
        refuses('Refuses a substituted structured-thread direct parent',
                lambda: altered_mail_thread_header_identity(
                    'MAIL_THREAD_HEADER_FIX_BASE'))
        refuses('Refuses altered structured-thread rendering source',
                lambda: modified('foundation/mail-submission/OfflineMailer.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n// unreviewed header rendering\n')))

        def altered_mail_thread_alias_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_mail_thread_alias_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted thread-alias security source tree',
                lambda: altered_mail_thread_alias_identity(
                    'MAIL_THREAD_ALIAS_FIX_SOURCE_TREE'))
        refuses('Refuses a substituted thread-alias security direct parent',
                lambda: altered_mail_thread_alias_identity(
                    'MAIL_THREAD_ALIAS_FIX_BASE'))
        refuses('Refuses altered thread-alias security source',
                lambda: modified('site/includes/foundation/mail-submission/OfflineMailer.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n// unreviewed alias handling\n')))

        def altered_mail_native_fixture_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_mail_native_fixture_policy_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted native fixture-policy source tree',
                lambda: altered_mail_native_fixture_identity(
                    'MAIL_NATIVE_FIXTURE_POLICY_SOURCE_TREE'))
        refuses('Refuses a substituted native fixture-policy direct parent',
                lambda: altered_mail_native_fixture_identity(
                    'MAIL_NATIVE_FIXTURE_POLICY_BASE'))
        refuses('Refuses altered native copied-draft fixture policy',
                lambda: modified('tests/mail_copied_draft_create_native.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n// unreviewed native fixture\n')))

        def altered_mail_mysql_trigger_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_mail_mysql_trigger_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted mail MySQL trigger-fixture source tree',
                lambda: altered_mail_mysql_trigger_identity(
                    'MAIL_MYSQL_TRIGGER_FIX_SOURCE_TREE'))
        refuses('Refuses a substituted mail MySQL trigger-fixture direct parent',
                lambda: altered_mail_mysql_trigger_identity(
                    'MAIL_MYSQL_TRIGGER_FIX_BASE'))
        refuses('Refuses altered mail MySQL trigger-fixture workflow source',
                lambda: modified('.github/workflows/mail-copied-draft-native.yml',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n# unreviewed trigger permission\n')))

        def altered_mail_reply_form_helper_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_mail_reply_form_helper_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted mail reply form-helper source tree',
                lambda: altered_mail_reply_form_helper_identity(
                    'MAIL_REPLY_FORM_HELPER_FIX_SOURCE_TREE'))
        refuses('Refuses a substituted mail reply form-helper direct parent',
                lambda: altered_mail_reply_form_helper_identity(
                    'MAIL_REPLY_FORM_HELPER_FIX_BASE'))
        refuses('Refuses altered mail reply form-helper fixture source',
                lambda: modified('tests/mail_reply_cases.py',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n# unreviewed helper binding\n')))

        def altered_mail_copy_controls_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_mail_copy_controls_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted mail copy-controls source tree',
                lambda: altered_mail_copy_controls_identity(
                    'MAIL_COPY_CONTROLS_FIX_SOURCE_TREE'))
        refuses('Refuses a substituted mail copy-controls direct parent',
                lambda: altered_mail_copy_controls_identity(
                    'MAIL_COPY_CONTROLS_FIX_BASE'))
        refuses('Refuses altered mail copy-controls controller source',
                lambda: modified('site/admin/controllers/mail_message.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n// unreviewed copy authority\n')))
        refuses('Refuses altered mail copy-controls contract source',
                lambda: modified('tests/mail_copied_draft_create_adapter.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n// unreviewed copy contract\n')))

        def altered_mail_consolidated_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * len(original))
                proof._MAIL_CONSOLIDATED_CHANGES.clear()
                proof.validate_mail_consolidated_source(fixture)
            finally:
                setattr(proof, attribute, original)
                proof._MAIL_CONSOLIDATED_CHANGES.clear()

        refuses('Refuses a substituted consolidated mail source tree',
                lambda: altered_mail_consolidated_identity(
                    'MAIL_CONSOLIDATED_SOURCE_TREE'))
        refuses('Refuses a substituted consolidated mail base tree',
                lambda: altered_mail_consolidated_identity(
                    'MAIL_CONSOLIDATED_BASE_TREE'))
        refuses('Refuses a substituted consolidated mail path/status digest',
                lambda: altered_mail_consolidated_identity(
                    'MAIL_CONSOLIDATED_DIFF_SHA256'))
        refuses('Refuses altered consolidated formatted-document source',
                lambda: modified('site/app/mail/document.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n// unreviewed formatted document\n')))
        refuses('Refuses altered consolidated draft migration source',
                lambda: modified('site/database/migrations/mail_drafts_migrate.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n// unreviewed migration\n')))

        def altered_mail_consolidated_review_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * len(original))
                proof.validate_mail_consolidated_review_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted consolidated mail review source tree',
                lambda: altered_mail_consolidated_review_identity(
                    'MAIL_CONSOLIDATED_REVIEW_FIX_SOURCE_TREE'))
        refuses('Refuses a substituted consolidated mail review direct parent',
                lambda: altered_mail_consolidated_review_identity(
                    'MAIL_CONSOLIDATED_REVIEW_FIX_BASE'))
        refuses('Refuses altered consolidated mail review storage bound',
                lambda: modified('foundation/mail-compose/DraftOrigin.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes().replace(b'65535', b'65536', 1))))
        refuses('Refuses altered consolidated mail review readiness marker',
                lambda: modified('site/app/mail/drafts.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes().replace(b"['mail_drafts_html_ready']", b"['mail_drafts_schema_version']", 1))))

        def altered_mail_review_recovery_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * len(original))
                proof.validate_mail_consolidated_review_recovery(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted consolidated mail review-recovery source tree',
                lambda: altered_mail_review_recovery_identity(
                    'MAIL_CONSOLIDATED_REVIEW_RECOVERY_SOURCE_TREE'))
        refuses('Refuses a substituted consolidated mail review-recovery direct parent',
                lambda: altered_mail_review_recovery_identity(
                    'MAIL_CONSOLIDATED_REVIEW_RECOVERY_BASE'))
        refuses('Refuses altered formatted-mail stale-marker invalidation',
                lambda: modified('site/database/migrations/mail_drafts_migrate.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes().replace(b"'html_repair_pending'", b"'setup'", 1))))

        def altered_mail_sent_copy_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * len(original))
                proof.validate_mail_sent_copy_source(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted Sent-copy source tree',
                lambda: altered_mail_sent_copy_identity('MAIL_SENT_COPY_SOURCE_TREE'))
        refuses('Refuses a substituted Sent-copy direct parent',
                lambda: altered_mail_sent_copy_identity('MAIL_SENT_COPY_BASE'))
        refuses('Refuses weakened Sent-copy uncertainty replay protection',
                lambda: modified('tests/mail_submissions_native.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes().replace(
                                         b'Uncertain Sent copy can never be replayed',
                                         b'Uncertain Sent copy may be replayed', 1))))

        def altered_mail_sent_copy_origin_fix_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * len(original))
                proof.validate_mail_sent_copy_origin_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted Sent-copy copied-origin fix tree',
                lambda: altered_mail_sent_copy_origin_fix_identity('MAIL_SENT_COPY_ORIGIN_FIX_SOURCE_TREE'))
        refuses('Refuses a substituted Sent-copy copied-origin fix parent',
                lambda: altered_mail_sent_copy_origin_fix_identity('MAIL_SENT_COPY_ORIGIN_FIX_BASE'))
        refuses('Refuses a removed Sent-copy copied-origin transport recheck',
                lambda: modified('site/app/mail/copies.php',
                                 lambda target: target.write_bytes(
                                     target.read_bytes().replace(
                                         b'mail_submissions_origin($saved,$prepared,$actor);',
                                         b'/* copied-origin check removed */', 1))))

        def altered_mail_reply_session_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_mail_reply_session_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted mail reply session-policy source tree',
                lambda: altered_mail_reply_session_identity(
                    'MAIL_REPLY_SESSION_FIX_SOURCE_TREE'))
        refuses('Refuses a substituted mail reply session-policy direct parent',
                lambda: altered_mail_reply_session_identity(
                    'MAIL_REPLY_SESSION_FIX_BASE'))
        refuses('Refuses altered mail reply session-policy fixture source',
                lambda: modified('tests/mail_reply_cases.py',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n# unreviewed session fixture\n')))
        refuses('Refuses an altered mail backup predecessor projection',
                lambda: modified('tests/backups_acceptance_wiring.py',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n# unreviewed mail projection\n')))

        def altered_mail_backup_projection_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_mail_backup_projection_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted mail backup-projection source tree',
                lambda: altered_mail_backup_projection_identity(
                    'MAIL_BACKUP_PROJECTION_FIX_SOURCE_TREE'))
        refuses('Refuses a substituted mail backup-projection parent',
                lambda: altered_mail_backup_projection_identity(
                    'MAIL_BACKUP_PROJECTION_FIX_BASE'))
        refuses('Refuses an altered mail public-identity artifact projection',
                lambda: modified('tests/acceptance_artifacts_test.py',
                                 lambda target: target.write_bytes(
                                     target.read_bytes() + b'\n# unreviewed identity projection\n')))

        def altered_mail_artifact_projection_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_mail_artifact_projection_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted mail artifact-projection source tree',
                lambda: altered_mail_artifact_projection_identity(
                    'MAIL_ARTIFACT_PROJECTION_FIX_SOURCE_TREE'))
        refuses('Refuses a substituted mail artifact-projection parent',
                lambda: altered_mail_artifact_projection_identity(
                    'MAIL_ARTIFACT_PROJECTION_FIX_BASE'))

        def altered_mail_artifact_overlap_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_mail_artifact_overlap_fix(fixture)
            finally:
                setattr(proof, attribute, original)

        refuses('Refuses a substituted mail artifact-overlap source tree',
                lambda: altered_mail_artifact_overlap_identity(
                    'MAIL_ARTIFACT_OVERLAP_FIX_SOURCE_TREE'))
        refuses('Refuses a substituted mail artifact-overlap parent',
                lambda: altered_mail_artifact_overlap_identity(
                    'MAIL_ARTIFACT_OVERLAP_FIX_BASE'))
        project_source = proof.git(
            fixture, 'cat-file', 'blob',
            proof.PROJECT_PROGRESS_SOURCE + ':' + proof.INVENTORY)
        project_base = proof.git(
            fixture, 'cat-file', 'blob',
            proof.PROJECT_PROGRESS_BASE + ':' + proof.INVENTORY)
        with proof.revision_history_projection(fixture):
            assert (proof.project_project_progress_source(
                        fixture, proof.INVENTORY, project_source) == project_base
                    and proof.project_project_progress_source(
                        fixture, proof.INVENTORY, project_base) == project_base)
            passed('Project-progress direct projection restores exact qualified-main inventory bytes')

            def tampered_project_progress_projection():
                target = fixture / proof.INVENTORY
                original = target.read_bytes()
                try:
                    tampered = original + b'\n# unreviewed direct project-progress source\n'
                    target.write_bytes(tampered)
                    proof.project_project_progress_source(
                        fixture, proof.INVENTORY, tampered)
                finally:
                    target.write_bytes(original)

            refuses('Project-progress direct projection refuses unreviewed live source bytes',
                    tampered_project_progress_projection)
        release_overlap_paths = (
            'site/app/settings/database_schemas.php',
            proof.INVENTORY,
            'tests/database_schema_registry_policy.php',
            'tests/database_schema_view_policy.php',
        )
        assert (proof.REVISION_HISTORY_MODIFIED
                & proof.MAIL_SCHEMA_COUNT_FIX_PATHS
                == {proof.INVENTORY}
                and proof.REL127_MODIFIED
                & proof.REVISION_HISTORY_MODIFIED
                & proof.MAIL_SCHEMA_COUNT_FIX_PATHS
                == {proof.INVENTORY})
        passed('REL-01 inherited revision and mail-schema overlap is exactly the canonical installer inventory')
        for path in release_overlap_paths:
            release_source = proof.git(
                fixture, 'cat-file', 'blob', proof.REL127_SOURCE + ':' + path)
            release_base = proof.git(
                fixture, 'cat-file', 'blob', proof.REL127_BASE + ':' + path)
            assert (proof.project_release_127_source(
                        fixture, path, release_source) == release_base
                    and proof.project_release_127_source(
                        fixture, path, release_base) == release_base
                    and not proof.beta2_projection_active(fixture)
                    and not proof.revision_history_projection_active(fixture))
            passed('REL-01 direct prerequisite projection stack restores exact resulting-main bytes and exits cleanly: ' + path)

        inventory_source = proof.git(
            fixture, 'cat-file', 'blob',
            proof.REL127_SOURCE + ':' + proof.INVENTORY)
        inventory_base = proof.git(
            fixture, 'cat-file', 'blob',
            proof.REL127_BASE + ':' + proof.INVENTORY)
        with proof.beta2_projection(fixture):
            assert (proof.beta2_projection_active(fixture)
                    and not proof.revision_history_projection_active(fixture)
                    and proof.project_release_127_source(
                        fixture, proof.INVENTORY, inventory_source)
                    == inventory_base
                    and proof.beta2_projection_active(fixture)
                    and not proof.revision_history_projection_active(fixture))
        assert (not proof.beta2_projection_active(fixture)
                and not proof.revision_history_projection_active(fixture))
        passed('Already-active beta.2 projection enters and cleans the exact inherited inventory revision layer')

        def tampered_inventory_projection():
            target = fixture / proof.INVENTORY
            original = target.read_bytes()
            try:
                target.write_bytes(
                    original + b'\n# unreviewed direct inventory projection source\n')
                proof.project_release_127_source(
                    fixture, proof.INVENTORY, inventory_source)
            finally:
                target.write_bytes(original)

        refuses('REL-01 direct inventory projection refuses unreviewed live source bytes',
                tampered_inventory_projection)
        assert (not proof.beta2_projection_active(fixture)
                and not proof.revision_history_projection_active(fixture))
        passed('Rejected direct inventory projection leaves prerequisite state clean')

        schema_path = 'site/app/settings/database_schemas.php'
        schema_current = proof.actual_ordinary(fixture, schema_path)
        schema_mail_base = proof.git(
            fixture, 'cat-file', 'blob',
            proof.MAIL_REPLY_FORWARD_BASE + ':' + schema_path)
        assert (proof.project_mail_reply_forward_source(
                    fixture, schema_path, schema_current) == schema_mail_base
                and not proof.beta2_projection_active(fixture)
                and not proof.revision_history_projection_active(fixture))
        passed('Reply/Forward direct prerequisite projection stack restores exact database-schema predecessor bytes and exits cleanly')

        def tampered_release_projection():
            target = fixture / schema_path
            original = target.read_bytes()
            try:
                tampered = original + b'\n# unreviewed direct projection source\n'
                target.write_bytes(tampered)
                proof.project_release_127_source(fixture, schema_path, tampered)
            finally:
                target.write_bytes(original)

        refuses('REL-01 direct projection refuses unreviewed live source bytes before projection',
                tampered_release_projection)
        assert (not proof.beta2_projection_active(fixture)
                and not proof.revision_history_projection_active(fixture))
        passed('Rejected direct REL-01 projection leaves authenticated revision state clean')
        with (proof.revision_history_projection(fixture),
              proof.application_bootstrap_projection(fixture)):
            proof.validate_ux09_source(fixture)
        passed('Direct UX-09 source validation accepts the exact REL-01 successor')

        with proof.revision_history_projection(fixture):
            for path in (
                *release_overlap_paths,
                'site/app/staff/accounts.php',
                'tests/browser_acceptance.py',
            ):
                projected = proof.project_mail_reply_forward_source(
                    fixture, path, proof.ordinary(fixture, path))
                assert projected == proof.git(
                    fixture, 'cat-file', 'blob',
                    proof.MAIL_REPLY_FORWARD_BASE + ':' + path)
                passed('Reply/Forward shared projection restores exact resulting-main bytes: ' + path)

        def altered_receipt(change):
            def rewrite(target):
                data = json.loads(target.read_bytes())
                change(data)
                target.write_text(json.dumps(data))
            modified(proof.RECEIPT, rewrite)

        refuses('Refuses a forged component commit in the actual receipt',
                lambda: altered_receipt(lambda data: data['components']['software'].__setitem__('commit', '0' * 40)))
        refuses('Refuses a missing component in the actual receipt',
                lambda: altered_receipt(lambda data: data['components'].pop('finance')))
        refuses('Refuses an expanded comparison adapter scope',
                lambda: altered_receipt(lambda data: data['adapters'].__setitem__('tests/unreviewed.py', {})))
        refuses('Refuses an omitted reversible adapter edit',
                lambda: altered_receipt(lambda data: data['adapters']['tests/tickets_integration_contract.py']['edits'].pop()))

        def forged_adapter_and_receipt():
            adapter = fixture / 'tests/tickets_integration_contract.py'
            receipt = fixture / proof.RECEIPT
            old_adapter, old_receipt = adapter.read_bytes(), receipt.read_bytes()
            try:
                adapter.write_bytes(old_adapter + b'\n# different comparison logic\n')
                data = json.loads(old_receipt)
                data['adapters']['tests/tickets_integration_contract.py']['current_sha256'] = proof.digest(adapter.read_bytes())
                receipt.write_text(json.dumps(data))
                proof.verify_current(fixture)
            finally:
                adapter.write_bytes(old_adapter)
                receipt.write_bytes(old_receipt)

        refuses('Refuses simultaneous comparison code and receipt-hash substitution', forged_adapter_and_receipt)

        for path in sorted(proof.REPAIRS):
            refuses('Refuses altered exact integration repair ' + path,
                    lambda path=path: modified(path, lambda target: target.write_bytes(target.read_bytes() + b'\n# unreviewed repair\n')))
        refuses('Refuses a changed executable mode on an integration repair',
                lambda: executable_mode('tests/installed_owner_authority.php'))
        for path in ('tests/provider_force_ssl_controls_cases.py', 'tests/provider_directory_listing_controls_cases.py'):
            refuses('Refuses replacing the original recovery actor with the setup owner in ' + path,
                    lambda path=path: modified(path, lambda target: target.write_bytes(
                        target.read_bytes().replace(b'actor_session=owner, actor_id=', b'actor_session=setup, actor_id=', 1))))
        for group in ('browser', 'final'):
            def omit_required(target, group=group):
                inventory = json.loads(target.read_bytes())
                inventory[group].remove('software-commerce-native-authority.json')
                target.write_text(json.dumps(inventory))
            refuses('Refuses dropping required software authority evidence from ' + group,
                    lambda: modified('tools/acceptance-reports.json', omit_required))
        refuses('Refuses substituting the failed acceptance checkpoint',
                lambda: altered_receipt(lambda data: data.__setitem__('repair_base', '0' * 40)))
        refuses('Refuses omitted exact integration repair admission',
                lambda: altered_receipt(lambda data: data['integration_repairs'].pop('tests/installed_owner_authority.php')))
        refuses('Refuses omitted integration repair inverse',
                lambda: altered_receipt(lambda data: data['integration_repairs']['tests/provider_force_ssl_controls_cases.py']['edits'].pop()))
        refuses('Refuses omitted finance-readiness repair admission',
                lambda: altered_receipt(lambda data: data['integration_repairs'].pop('tests/finance_initial_enrollment_native.php')))
        refuses('Refuses omitted finance-readiness repair inverse',
                lambda: altered_receipt(lambda data: data['integration_repairs']['tests/finance_initial_enrollment_native.php']['edits'].pop()))
        refuses('Refuses omitted cloud intake account-proof successor inverse',
                lambda: altered_receipt(lambda data: data['integration_repairs']['tests/account_notification_workflow_contract.py']['edits'].pop()))
        refuses('Refuses omitted cloud intake acceptance-projection successor inverse',
                lambda: altered_receipt(lambda data: data['integration_repairs']['tests/acceptance_artifacts_test.py']['edits'].pop()))
        refuses('Refuses omitted cloud intake browser-fixture successor inverse',
                lambda: altered_receipt(lambda data: data['integration_repairs']['tests/provider_cloud_site_requests_cases.py']['edits'].pop()))
        refuses('Refuses omitted cloud intake fixture-identity successor inverse',
                lambda: altered_receipt(lambda data: data['integration_repairs']['tools/acceptance-contract.json']['edits'].pop()))

        def forged_repair_and_receipt():
            repair = fixture / 'tests/installed_owner_authority.py'
            receipt = fixture / proof.RECEIPT
            old_repair, old_receipt = repair.read_bytes(), receipt.read_bytes()
            try:
                repair.write_bytes(old_repair + b'\n# changed selected actor\n')
                data = json.loads(old_receipt)
                data['integration_repairs']['tests/installed_owner_authority.py']['current_sha256'] = proof.digest(repair.read_bytes())
                receipt.write_text(json.dumps(data))
                proof.verify_current(fixture)
            finally:
                repair.write_bytes(old_repair)
                receipt.write_bytes(old_receipt)
        refuses('Refuses simultaneous runtime fixture code and repair-receipt hash substitution', forged_repair_and_receipt)

        from hosting_billing_options_wiring import (
            PREDECESSORS, RUNNER, BRIDGE, CASES, predecessor_sources, source as billing_source)
        billing_paths = set(PREDECESSORS) | {RUNNER, BRIDGE, CASES}
        billing_before = {path: proof.ordinary(fixture, path) for path in billing_paths}
        predecessors = predecessor_sources(fixture)
        assert set(predecessors) == set(PREDECESSORS)
        for path, expected in PREDECESSORS.items():
            assert predecessors[path] == proof.git(root, 'cat-file', 'blob', proof.REPAIR_BASE + ':' + path)
            assert proof.digest(predecessors[path]) == expected
            assert predecessors[path] != billing_before[path]
            passed('Billing predecessor comparison retains its original fixed bytes: ' + path)
        billing_projected = {
            path: proof.project_ux08_payment(fixture, path, billing_before[path]).replace(b'\r\n', b'\n')
            for path in (RUNNER, BRIDGE, CASES)
        }
        for path, projected in billing_projected.items():
            expected = proof.git(root, 'cat-file', 'blob', proof.UX08_PAYMENT_BASE + ':' + path)
            assert projected == expected.replace(b'\r\n', b'\n')
            assert projected != billing_before[path].replace(b'\r\n', b'\n')
            passed('Billing runtime projection retains its exact payment predecessor: ' + path)
        assert all(billing_source(fixture, path) == billing_before[path].replace(b'\r\n', b'\n')
                   for path in (RUNNER, BRIDGE, CASES))
        passed('Billing source reader retains the actual current runner, bridge and validators')
        assert all(proof.ordinary(fixture, path) == raw for path, raw in billing_before.items())
        passed('Billing historical comparison leaves every current callback and runtime input unchanged')

        def changed_payment_runner():
            runner = fixture / RUNNER
            original = runner.read_bytes()
            try:
                runner.write_bytes(original + b'\n# unreviewed payment runner change\n')
                proof.project_ux08_payment(fixture, RUNNER, proof.ordinary(fixture, RUNNER))
            finally:
                runner.write_bytes(original)
        refuses('Payment predecessor projection refuses a changed current runner', changed_payment_runner)

        from hosting_billing_options_wiring import (
            OLD_CHECKS_SHA256, RESULT_CHECK, portable_check_dump)
        historical_runner = proof.git(root, 'cat-file', 'blob', proof.REPAIR_BASE + ':' + RUNNER)
        assert proof.digest(historical_runner) == '823c245252be66f5286bb59edabfecddcae00f2b38a38088858b08d7d18a25e3'

        def runner_checks(raw):
            return [node for node in ast.walk(ast.parse(raw))
                    if isinstance(node, ast.Call) and isinstance(node.func, ast.Name)
                    and node.func.id == 'check' and not (node.args and isinstance(node.args[0], ast.Constant)
                                                        and node.args[0].value == RESULT_CHECK)]

        old_nodes, current_nodes = runner_checks(historical_runner), runner_checks(billing_projected[RUNNER])
        snapshots = [ast.dump(node, include_attributes=True) for node in current_nodes]
        assert [ast.dump(node, include_attributes=False) for node in old_nodes] == [
            ast.dump(node, include_attributes=False) for node in current_nodes]
        passed('All twelve current runner check bodies and their original traversal order equal the exact retained runner')

        def require_original_runner_checks(nodes):
            values = [portable_check_dump(node) for node in nodes]
            assert len(values) == 12 and proof.digest(json.dumps(values, separators=(',', ':')).encode()) == OLD_CHECKS_SHA256

        require_original_runner_checks(old_nodes)
        require_original_runner_checks(current_nodes)
        assert snapshots == [ast.dump(node, include_attributes=True) for node in current_nodes]
        passed('Portable serialization retains the original fixed checksum and leaves the current runner AST untouched')
        altered = copy.deepcopy(current_nodes)
        altered[0].args[1] = ast.Constant(value=True)
        refuses('Original runner checksum refuses a changed check body', lambda: require_original_runner_checks(altered))
        reordered = list(current_nodes)
        reordered[0], reordered[1] = reordered[1], reordered[0]
        refuses('Original runner checksum refuses reordered checks', lambda: require_original_runner_checks(reordered))
        refuses('Original runner checksum refuses an omitted check', lambda: require_original_runner_checks(current_nodes[:-1]))
        refuses('Original runner checksum refuses a duplicate additional check', lambda: require_original_runner_checks(current_nodes + [current_nodes[-1]]))
        keywords = copy.deepcopy(current_nodes)
        keywords[0].keywords.append(ast.keyword(arg='unreviewed', value=ast.Constant(value=True)))
        refuses('Portable serialization retains and refuses nonempty keyword changes', lambda: require_original_runner_checks(keywords))
        conditions = copy.deepcopy(current_nodes)
        comprehension = next(node for call in conditions for node in ast.walk(call)
                             if isinstance(node, ast.comprehension) and not node.ifs)
        comprehension.ifs.append(ast.Constant(value=True))
        refuses('Portable serialization retains and refuses nonempty comprehension conditions', lambda: require_original_runner_checks(conditions))
        arguments = copy.deepcopy(current_nodes)
        empty_call = next(node for call in arguments for node in ast.walk(call)
                          if isinstance(node, ast.Call) and not node.args)
        empty_call.args.append(ast.Constant(value='unreviewed'))
        refuses('Portable serialization retains and refuses nonempty positional arguments', lambda: require_original_runner_checks(arguments))

        def changed_billing_input(path, operation):
            target = fixture / path
            original = target.read_bytes()
            permission = target.stat().st_mode & 0o777
            try:
                operation(target)
                # Call the real boundary directly: no outer verify_current may
                # mask a missing admission check inside predecessor_sources.
                predecessor_sources(fixture)
            finally:
                target.write_bytes(original)
                target.chmod(permission)

        for path in sorted(billing_paths):
            refuses('Billing comparison refuses altered actual current source: ' + path,
                    lambda path=path: changed_billing_input(
                        path, lambda target: target.write_bytes(target.read_bytes() + b'\n# unreviewed billing source\n')))
        refuses('Billing comparison refuses altered predecessor executable mode',
                lambda: executable_mode(next(iter(PREDECESSORS)),
                                        lambda: predecessor_sources(fixture)))

        def forged_billing_receipt(target):
            data = json.loads(target.read_bytes())
            data['integration_repairs'][next(iter(PREDECESSORS))]['current_sha256'] = '0' * 64
            target.write_text(json.dumps(data))
        refuses('Billing comparison refuses forged current predecessor admission',
                lambda: changed_billing_input(proof.RECEIPT, forged_billing_receipt))

        # Invoke the backup boundary itself after changing real current inputs;
        # do not let modified()'s own verification manufacture a refusal.
        from backups_acceptance_wiring import predecessor_browser as backup_predecessor
        browser_path = 'tests/browser_acceptance.py'
        contract_path = 'tools/acceptance-contract.json'
        before_browser = proof.ordinary(fixture, browser_path)
        before_contract = proof.ordinary(fixture, contract_path)
        current_contract = json.loads(before_contract)
        retained_browser = backup_predecessor(fixture, current_contract).encode()
        backup_hook = current_contract['backups_browser_extension']['hook'].encode()
        contact_hook = b'            from contacts_cases import run_browser as contacts_browser\n            contacts_browser(globals(),browser)\n'
        expected_browser = proof.git(fixture, 'cat-file', 'blob', proof.REPAIR_BASE + ':' + browser_path).replace(backup_hook, b'', 1)
        proof.require(retained_browser == expected_browser
                      and proof.digest(retained_browser) == current_contract['unchanged_test_sha256'][browser_path]
                      and before_browser.count(contact_hook) == 1
                      and proof.ordinary(fixture, browser_path) == before_browser
                      and proof.ordinary(fixture, contract_path) == before_contract,
                      'Backup comparison did not retain the exact predecessor and current runtime inputs')
        passed('Historical backup comparison preserves its exact guards and current contact browser continuation')

        def changed_backup_input(path, transform):
            target = fixture / path
            original = target.read_bytes()
            try:
                target.write_bytes(transform(original))
                backup_predecessor(fixture, json.loads(proof.ordinary(fixture, contract_path)))
            finally:
                target.write_bytes(original)

        refuses('Backup comparison refuses altered actual current browser source',
                lambda: changed_backup_input(browser_path, lambda raw: raw + b'\n# unreviewed browser continuation\n'))
        def wrong_predecessor(raw):
            value = json.loads(raw)
            value['unchanged_test_sha256'][browser_path] = '0' * 64
            return (json.dumps(value, indent=2) + '\n').encode()
        refuses('Backup comparison refuses altered actual current predecessor contract',
                lambda: changed_backup_input(contract_path, wrong_predecessor))
        def missing_backup_guard(raw):
            value = json.loads(raw)
            del value['backups_browser_extension']
            return (json.dumps(value, indent=2) + '\n').encode()
        refuses('Backup comparison refuses removal of its actual current contract guards',
                lambda: changed_backup_input(contract_path, missing_backup_guard))
        forged_contract = json.loads(before_contract)
        forged_contract.pop('backups_browser_extension')
        refuses('Backup comparison refuses a caller contract that omits the retained guards',
                lambda: backup_predecessor(fixture, forged_contract))

        for path in sorted(proof.ADDITIONS):
            refuses('Refuses altered exact contact addition ' + path,
                    lambda path=path: modified(path, lambda target: target.write_bytes(target.read_bytes() + b'\n# unreviewed contact source\n')))
            refuses('Refuses missing exact contact addition ' + path,
                    lambda path=path: modified(path, lambda target: target.unlink()))
        refuses('Refuses an executable mode on a contact addition',
                lambda: executable_mode('site/app/clients/contacts.php'))
        refuses('Refuses a symlink replacing a contact addition',
                lambda: modified('site/app/clients/contacts.php', symlink))
        refuses('Refuses substituting the retained contact source commit',
                lambda: altered_receipt(lambda data: data.__setitem__('addition_source', '0' * 40)))
        refuses('Refuses substituting the retained contact source tree',
                lambda: altered_receipt(lambda data: data.__setitem__('addition_source_tree', '0' * 40)))
        refuses('Refuses an omitted contact addition admission',
                lambda: altered_receipt(lambda data: data['additions'].pop('site/app/clients/contacts.php')))
        refuses('Refuses an expanded contact addition scope',
                lambda: altered_receipt(lambda data: data['additions'].__setitem__('site/unreviewed-contact.php', {})))
        refuses('Refuses an omitted correction inverse for changed contact source',
                lambda: altered_receipt(lambda data: data['additions']['site/app/clients/contacts.php'].__setitem__('edits', [])))
        refuses('Refuses an empty-context contact correction inverse',
                lambda: altered_receipt(lambda data: data['additions']['site/app/clients/contacts.php']['edits'][0].__setitem__(0, '')))

        def forged_addition_and_receipt():
            addition = fixture / 'site/app/clients/contacts.php'
            receipt = fixture / proof.RECEIPT
            old_addition, old_receipt = addition.read_bytes(), receipt.read_bytes()
            try:
                addition.write_bytes(old_addition + b'\n# changed contact authority\n')
                data = json.loads(old_receipt)
                data['additions']['site/app/clients/contacts.php']['current_sha256'] = proof.digest(addition.read_bytes())
                receipt.write_text(json.dumps(data))
                proof.verify_current(fixture)
            finally:
                addition.write_bytes(old_addition)
                receipt.write_bytes(old_receipt)

        refuses('Refuses simultaneous contact source and addition-receipt hash substitution', forged_addition_and_receipt)

        ticket_helper = 'tests/ticket_screenshot.py'
        refuses('Refuses altered exact ticket screenshot addition',
                lambda: modified(ticket_helper, lambda target: target.write_bytes(
                    target.read_bytes() + b'\n# unreviewed ticket capture\n')))
        refuses('Refuses missing exact ticket screenshot addition',
                lambda: modified(ticket_helper, lambda target: target.unlink()))
        refuses('Refuses an executable mode on the ticket screenshot addition',
                lambda: executable_mode(ticket_helper))
        refuses('Refuses a symlink replacing the ticket screenshot addition',
                lambda: modified(ticket_helper, symlink))
        refuses('Refuses substituting the retained ticket source commit',
                lambda: altered_receipt(lambda data: data.__setitem__('ticket_addition_source', '0' * 40)))
        refuses('Refuses substituting the retained ticket source tree',
                lambda: altered_receipt(lambda data: data.__setitem__('ticket_addition_source_tree', '0' * 40)))
        refuses('Refuses an omitted ticket addition admission',
                lambda: altered_receipt(lambda data: data['ticket_additions'].pop(ticket_helper)))
        refuses('Refuses an expanded ticket addition scope',
                lambda: altered_receipt(lambda data: data['ticket_additions'].__setitem__(
                    'tests/unreviewed-ticket-screenshot.py', {'sha256': '0' * 64, 'mode': '100644'})))

        def forged_ticket_addition_and_receipt():
            addition = fixture / ticket_helper
            receipt = fixture / proof.RECEIPT
            old_addition, old_receipt = addition.read_bytes(), receipt.read_bytes()
            try:
                addition.write_bytes(old_addition + b'\n# changed ticket screenshot helper\n')
                data = json.loads(old_receipt)
                data['ticket_additions'][ticket_helper]['sha256'] = proof.digest(addition.read_bytes())
                receipt.write_text(json.dumps(data))
                proof.verify_current(fixture)
            finally:
                addition.write_bytes(old_addition)
                receipt.write_bytes(old_receipt)

        refuses('Refuses simultaneous ticket helper and addition-receipt hash substitution',
                forged_ticket_addition_and_receipt)

        diagnostic_path = 'tests/diagnostic_registry.py'
        for path in sorted(proof.DIAGNOSTIC_ADDITIONS):
            refuses('Refuses changed exact diagnostic addition ' + path,
                    lambda path=path: modified(path, lambda target: target.write_bytes(
                        target.read_bytes() + b'\n# unreviewed diagnostic change\n')))
            refuses('Refuses missing exact diagnostic addition ' + path,
                    lambda path=path: modified(path, lambda target: target.unlink()))
        refuses('Refuses an executable mode on a diagnostic addition',
                lambda: executable_mode(diagnostic_path))
        refuses('Refuses a symlink replacing a diagnostic addition',
                lambda: modified(diagnostic_path, symlink))
        refuses('Refuses substituting the retained diagnostic source commit',
                lambda: altered_receipt(lambda data: data.__setitem__(
                    'diagnostic_addition_source', '0' * 40)))
        refuses('Refuses substituting the retained diagnostic source tree',
                lambda: altered_receipt(lambda data: data.__setitem__(
                    'diagnostic_addition_source_tree', '0' * 40)))
        refuses('Refuses an unknown diagnostic addition',
                lambda: altered_receipt(lambda data: data['diagnostic_additions'].__setitem__(
                    'tests/unreviewed-diagnostic.py', {
                        'source_sha256': '0' * 64, 'current_sha256': '0' * 64,
                        'delta_sha256': '0' * 64, 'mode': '100644'})))

        def overlap_diagnostic_with_repair(data):
            row = data['diagnostic_additions'].pop('.github/workflows/diagnostic-tests.yml')
            data['diagnostic_additions']['.github/workflows/application-tests.yml'] = row
        refuses('Refuses diagnostic addition overlap with an existing repair path',
                lambda: altered_receipt(overlap_diagnostic_with_repair))
        refuses('Refuses a substituted diagnostic delta identity',
                lambda: altered_receipt(lambda data: data['diagnostic_additions'][diagnostic_path].__setitem__(
                    'delta_sha256', '0' * 64)))

        def forged_diagnostic_and_receipt():
            addition = fixture / diagnostic_path
            receipt = fixture / proof.RECEIPT
            old_addition, old_receipt = addition.read_bytes(), receipt.read_bytes()
            try:
                addition.write_bytes(old_addition + b'\n# changed diagnostic registry\n')
                data = json.loads(old_receipt)
                data['diagnostic_additions'][diagnostic_path]['current_sha256'] = proof.digest(addition.read_bytes())
                receipt.write_text(json.dumps(data))
                proof.verify_current(fixture)
            finally:
                addition.write_bytes(old_addition)
                receipt.write_bytes(old_receipt)
        refuses('Refuses simultaneous diagnostic source and current-hash substitution',
                forged_diagnostic_and_receipt)

        def altered_resulting_main_diagnostic_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_resulting_main_diagnostic_mail_reply_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('RESULTING_MAIN_DIAGNOSTIC_MAIL_REPLY_BASE', 'base'),
            ('RESULTING_MAIN_DIAGNOSTIC_MAIL_REPLY_BASE_TREE', 'base tree'),
            ('RESULTING_MAIN_DIAGNOSTIC_MAIL_REPLY_SOURCE', 'source'),
            ('RESULTING_MAIN_DIAGNOSTIC_MAIL_REPLY_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted resulting-main diagnostic ' + label,
                    lambda attribute=attribute: altered_resulting_main_diagnostic_identity(attribute))

        def altered_resulting_main_project_progress_diagnostic_identity(attribute):
            original = getattr(proof, attribute)
            try:
                setattr(proof, attribute, '0' * 40)
                proof.validate_resulting_main_diagnostic_project_progress_source(fixture)
            finally:
                setattr(proof, attribute, original)

        for attribute, label in (
            ('RESULTING_MAIN_DIAGNOSTIC_PROJECT_PROGRESS_BASE', 'base'),
            ('RESULTING_MAIN_DIAGNOSTIC_PROJECT_PROGRESS_BASE_TREE', 'base tree'),
            ('RESULTING_MAIN_DIAGNOSTIC_PROJECT_PROGRESS_SOURCE', 'source'),
            ('RESULTING_MAIN_DIAGNOSTIC_PROJECT_PROGRESS_SOURCE_TREE', 'source tree'),
        ):
            refuses('Refuses a substituted resulting-main project-progress diagnostic ' + label,
                    lambda attribute=attribute:
                    altered_resulting_main_project_progress_diagnostic_identity(attribute))

        database_addition = 'tests/database_schema_registry_policy.php'
        for path in sorted(proof.DATABASE_WORKFLOW_ADDITIONS):
            refuses('Refuses changed exact database workflow addition ' + path,
                    lambda path=path: modified(path, lambda target: target.write_bytes(
                        target.read_bytes() + b'\n# unreviewed database workflow change\n')))
            refuses('Refuses missing exact database workflow addition ' + path,
                    lambda path=path: modified(path, lambda target: target.unlink()))
        refuses('Refuses an executable mode on a database workflow addition',
                lambda: executable_mode(database_addition))
        refuses('Refuses a symlink replacing a database workflow addition',
                lambda: modified(database_addition, symlink))
        refuses('Refuses substituting the exact database workflow base',
                lambda: altered_receipt(lambda data: data.__setitem__(
                    'database_workflow_base', '0' * 40)))
        refuses('Refuses substituting the exact database workflow base tree',
                lambda: altered_receipt(lambda data: data.__setitem__(
                    'database_workflow_base_tree', '0' * 40)))
        refuses('Refuses substituting the exact database workflow source',
                lambda: altered_receipt(lambda data: data.__setitem__(
                    'database_workflow_source', '0' * 40)))
        refuses('Refuses substituting the exact database workflow source tree',
                lambda: altered_receipt(lambda data: data.__setitem__(
                    'database_workflow_source_tree', '0' * 40)))
        refuses('Refuses an omitted database workflow source path',
                lambda: altered_receipt(lambda data: data['database_workflow_source_paths'].remove(
                    database_addition)))
        refuses('Refuses an expanded database workflow source path set',
                lambda: altered_receipt(lambda data: data['database_workflow_source_paths'].append(
                    'tests/unreviewed-database-workflow.php')))
        refuses('Refuses an omitted database workflow addition admission',
                lambda: altered_receipt(lambda data: data['database_workflow_additions'].pop(
                    database_addition)))
        refuses('Refuses a database workflow addition overlapping an integration repair',
                lambda: altered_receipt(lambda data: data['database_workflow_additions'].__setitem__(
                    '.github/workflows/application-tests.yml',
                    {'sha256': proof.digest(proof.ordinary(fixture, '.github/workflows/application-tests.yml')),
                     'mode': '100644'})))
        refuses('Refuses a substituted database workflow addition hash',
                lambda: altered_receipt(lambda data: data['database_workflow_additions'][database_addition].__setitem__(
                    'sha256', '0' * 64)))

        def forged_database_addition_and_receipt():
            addition = fixture / database_addition
            receipt = fixture / proof.RECEIPT
            old_addition, old_receipt = addition.read_bytes(), receipt.read_bytes()
            try:
                addition.write_bytes(old_addition + b'\n# forged database workflow source\n')
                data = json.loads(old_receipt)
                data['database_workflow_additions'][database_addition]['sha256'] = proof.digest(addition.read_bytes())
                receipt.write_text(json.dumps(data))
                proof.verify_current(fixture)
            finally:
                addition.write_bytes(old_addition)
                receipt.write_bytes(old_receipt)

        refuses('Refuses simultaneous database workflow source and receipt-hash substitution',
                forged_database_addition_and_receipt)

        def altered_database_hydration_identity():
            original = proof.DATABASE_WORKFLOW_SOURCE_TREE
            try:
                proof.DATABASE_WORKFLOW_SOURCE_TREE = '0' * 40
                proof.hydration_origin(fixture, proof.git(fixture, 'rev-parse', 'HEAD').decode().strip())
            finally:
                proof.DATABASE_WORKFLOW_SOURCE_TREE = original

        refuses('Refuses altered database workflow identity in the authorized hydration history',
                altered_database_hydration_identity)

        cloud_addition = 'tests/cloud_site_intake_contract.php'
        for path in sorted(proof.CLOUD_INTAKE_ADDITIONS):
            refuses('Refuses changed exact cloud intake addition ' + path,
                    lambda path=path: modified(path, lambda target: target.write_bytes(
                        target.read_bytes() + b'\n# unreviewed cloud intake change\n')))
            refuses('Refuses missing exact cloud intake addition ' + path,
                    lambda path=path: modified(path, lambda target: target.unlink()))
        refuses('Refuses an executable mode on a cloud intake addition',
                lambda: executable_mode(cloud_addition))
        refuses('Refuses a symlink replacing a cloud intake addition',
                lambda: modified(cloud_addition, symlink))
        refuses('Refuses substituting the exact cloud intake base',
                lambda: altered_receipt(lambda data: data.__setitem__('cloud_intake_base', '0' * 40)))
        refuses('Refuses substituting the exact cloud intake base tree',
                lambda: altered_receipt(lambda data: data.__setitem__('cloud_intake_base_tree', '0' * 40)))
        refuses('Refuses substituting the exact cloud intake source',
                lambda: altered_receipt(lambda data: data.__setitem__('cloud_intake_source', '0' * 40)))
        refuses('Refuses substituting the exact cloud intake source tree',
                lambda: altered_receipt(lambda data: data.__setitem__('cloud_intake_source_tree', '0' * 40)))
        refuses('Refuses an omitted cloud intake source path',
                lambda: altered_receipt(lambda data: data['cloud_intake_source_paths'].remove(cloud_addition)))
        refuses('Refuses an expanded cloud intake source path set',
                lambda: altered_receipt(lambda data: data['cloud_intake_source_paths'].append(
                    'tests/unreviewed-cloud-intake.php')))
        refuses('Refuses an omitted cloud intake addition admission',
                lambda: altered_receipt(lambda data: data['cloud_intake_additions'].pop(cloud_addition)))
        refuses('Refuses a cloud intake addition overlapping an integration repair',
                lambda: altered_receipt(lambda data: data['cloud_intake_additions'].__setitem__(
                    '.github/workflows/application-tests.yml',
                    {'sha256': proof.digest(proof.ordinary(fixture, '.github/workflows/application-tests.yml')),
                     'mode': '100644'})))
        refuses('Refuses a substituted cloud intake addition hash',
                lambda: altered_receipt(lambda data: data['cloud_intake_additions'][cloud_addition].__setitem__(
                    'sha256', '0' * 64)))

        def forged_cloud_addition_and_receipt():
            addition = fixture / cloud_addition
            receipt = fixture / proof.RECEIPT
            old_addition, old_receipt = addition.read_bytes(), receipt.read_bytes()
            try:
                addition.write_bytes(old_addition + b'\n# forged cloud intake source\n')
                data = json.loads(old_receipt)
                data['cloud_intake_additions'][cloud_addition]['sha256'] = proof.digest(addition.read_bytes())
                receipt.write_text(json.dumps(data))
                proof.verify_current(fixture)
            finally:
                addition.write_bytes(old_addition)
                receipt.write_bytes(old_receipt)

        refuses('Refuses simultaneous cloud intake source and receipt-hash substitution',
                forged_cloud_addition_and_receipt)

        def altered_cloud_hydration_identity():
            original = proof.CLOUD_INTAKE_SOURCE_TREE
            try:
                proof.CLOUD_INTAKE_SOURCE_TREE = '0' * 40
                proof.hydration_origin(fixture, proof.git(fixture, 'rev-parse', 'HEAD').decode().strip())
            finally:
                proof.CLOUD_INTAKE_SOURCE_TREE = original

        refuses('Refuses altered cloud intake identity in the authorized hydration history',
                altered_cloud_hydration_identity)

        source = fixture / 'tests/software_authority_provenance.py'
        cached = Path(importlib.util.cache_from_source(str(source)))
        py_compile.compile(str(source), cfile=str(cached), doraise=True)
        proof.verify_current(fixture)
        passed('Ordinary generated test cache does not become a Git/source/package input')
        subprocess.run(['git', 'add', '--force', str(cached.relative_to(fixture))], cwd=fixture, check=True)
        try:
            refuses('Tracked bytecode cannot use the generated-cache exclusion', lambda: proof.verify_current(fixture))
        finally:
            subprocess.run(['git', 'rm', '--quiet', '--cached', str(cached.relative_to(fixture))], cwd=fixture, check=True)
        refuses('Retained source drift is refused even when an ordinary generated cache exists',
                lambda: modified('tests/software_authority_provenance.py',
                                 lambda target: target.write_bytes(target.read_bytes() + b'\n# unreviewed source\n')))

        refuses('Historical projection refuses unrelated comparison input', lambda: proof.account_call(
            fixture, 'provider_browser_fixture_provenance', 'predecessor',
            path='tests/release_cases.py', value=b'unreviewed predecessor'))
        refuses('Historical projection cannot dispatch a runtime module', lambda: proof.account_call(
            fixture, 'software_commerce_native', 'run'))
        refuses('Historical projection never returns shipping application bytes', lambda: proof.account_call(
            fixture, 'provider_browser_fixture_provenance', 'source', path='site/app/billing/software_client.php'))
        refuses('The finite report-inventory comparison does not admit other tools', lambda: proof.account_call(
            fixture, 'provider_browser_fixture_provenance', 'source', path='tools/build.py'))
        refuses('The finite report-inventory comparison cannot supply runtime input', lambda: proof.account_call(
            fixture, 'provider_browser_fixture_provenance', 'predecessor', path='tools/acceptance-reports.json',
            value=proof.ordinary(fixture, 'tools/acceptance-reports.json')))
        historical_reports = proof.account_call(fixture, 'provider_browser_fixture_provenance', 'source',
                                               path='tools/acceptance-reports.json')
        assert historical_reports == proof.git(root, 'cat-file', 'blob', proof.REPAIR_BASE + ':tools/acceptance-reports.json')
        assert historical_reports != proof.ordinary(fixture, 'tools/acceptance-reports.json')
        passed('Historical report comparison is exact while runtime retains the new required evidence')
        catalog_path = 'tests/catalog_cases.py'
        current_catalog = proof.actual_ordinary(fixture, catalog_path)
        historical_catalog = proof.account_call(
            fixture, 'account_notification_fixture_provenance', 'core_input',
            path=catalog_path, value=current_catalog)
        assert historical_catalog == proof.git(
            root, 'cat-file', 'blob', proof.BETA2_BASE + ':' + catalog_path)
        assert historical_catalog == proof.git(
            root, 'cat-file', 'blob', proof.COMPONENTS['account']['commit'] + ':' + catalog_path)
        assert (historical_catalog != current_catalog
                and b'Rejected HTTP changed replay preserves exact invoices and snapshots' in current_catalog
                and b'Catalog advanced editor opens through its visible disclosure' in current_catalog
                and proof.actual_ordinary(fixture, catalog_path) == current_catalog)
        passed('Core catalog comparison retains exact historical bytes and live strengthened invoice checks')
        refuses('Core catalog comparison refuses unrelated current catalog input', lambda: proof.account_call(
            fixture, 'account_notification_fixture_provenance', 'core_input',
            path=catalog_path, value=current_catalog + b'\n# unreviewed catalog comparison\n'))
        refuses('Core catalog comparison refuses supplied historical catalog input', lambda: proof.account_call(
            fixture, 'account_notification_fixture_provenance', 'core_input',
            path=catalog_path, value=historical_catalog))
        payment_path = 'tests/payments_cases.py'
        current_payment = proof.ordinary(fixture, payment_path)
        historical_payment = proof.account_call(
            fixture, 'account_notification_fixture_provenance', 'core_input',
            path=payment_path, value=current_payment)
        assert historical_payment == proof.git(root, 'cat-file', 'blob', proof.REPAIR_BASE + ':' + payment_path)
        assert historical_payment == proof.git(root, 'cat-file', 'blob', proof.COMPONENTS['account']['commit'] + ':' + payment_path)
        assert historical_payment != current_payment
        passed('Core browser comparison uses the exact receipted payment predecessor while runtime keeps current privacy checks')
        refuses('Core browser comparison refuses unrelated current payment input', lambda: proof.account_call(
            fixture, 'account_notification_fixture_provenance', 'core_input',
            path=payment_path, value=current_payment + b'\n# unreviewed payment comparison\n'))
        refuses('Historical projection cannot dispatch an arbitrary callback', lambda: proof.projected_validation(
            fixture, lambda root: [], ('docs/STANDALONE_ACCEPTANCE_REPAIRS.json',)))
        proof.verify_current(fixture)
        passed('Restored actual filesystem passes after every rejection case')

    return {'passed': True, 'count': len(checks), 'checks': checks,
            'scope': 'Actual source/receipt/mode/symlink mutation boundaries and ordinary generated cache compatibility. No native SQL or browser execution.'}


def shallow_acceptance(root=ROOT):
    """Use the finite protected-workflow repair in a genuine depth-one clone."""
    checks = []

    def check(name, condition):
        proof.require(condition, name)
        checks.append({'name': name, 'passed': True})

    output = root / 'qa/combined-composition/shallow-corrected'
    output.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(prefix='cwp-composition-shallow-') as directory:
        literal_escape_path = (Path(directory) / 'literal%20-origin').resolve()
        parsed_literal_escape = proof.urlparse(literal_escape_path.as_uri())
        check('Local hydration origin paths decode each literal percent escape exactly once',
              Path(proof.url2pathname(parsed_literal_escape.path)).resolve()
              == literal_escape_path)
        fixture = Path(directory) / 'source'
        subprocess.run(['git', 'clone', '--quiet', '--depth', '1', '--no-tags', root.as_uri(), str(fixture)], check=True)
        for path in (proof.ADAPTERS | proof.REPAIRS | proof.ADDITIONS | proof.TICKET_ADDITIONS
                     | proof.DIAGNOSTIC_ADDITIONS | proof.DATABASE_WORKFLOW_ADDITIONS
                     | proof.CLOUD_INTAKE_ADDITIONS | proof.BETA2_CURRENT_REPAIR_PATHS
                     | {proof.VERIFIER, proof.RECEIPT, proof.REGRESSION, proof.INVENTORY,
                        'tools/acceptance-contract.json'}):
            target = fixture / path
            target.parent.mkdir(parents=True, exist_ok=True)
            # Physical fixtures must retain current authenticated repair bytes,
            # not the historical bytes returned by ordinary() during projection.
            live_application_paths = (proof.APPLICATION_BOOTSTRAP_MODIFIED
                                      | proof.BETA2_RECEIPT_REPAIR_PATHS
                                      | proof.BETA2_CURRENT_REPAIR_PATHS
                                      | {'tests/account_notification_workflow_contract.py'})
            target.write_bytes(proof.actual_ordinary(root, path)
                               if path in live_application_paths
                               else proof.ordinary(root, path))
            target.chmod(0o644)
        fixture_index = proof.raw_current_index_entries(fixture)
        repair_index = proof.entries(root, proof.BETA2_RUNNER_PROFILE_SOURCE)
        check('Shallow fixture retains all seven exact beta.2 repair bytes and index entries',
              all(proof.actual_ordinary(fixture, path)
                  == proof.git(root, 'cat-file', 'blob',
                               proof.BETA2_RUNNER_PROFILE_SOURCE + ':' + path)
                  and fixture_index[path] == repair_index[path]
                  for path in proof.BETA2_RECEIPT_REPAIR_PATHS))
        billing_index = proof.entries(root, proof.BETA2_PAYOFF_FIXTURE_SOURCE)
        check('Shallow fixture retains all twenty-eight exact current beta.2 repair paths',
              all(proof.actual_ordinary(fixture, path) == proof.git(
                      root, 'cat-file', 'blob', proof.BETA2_PAYOFF_FIXTURE_SOURCE + ':' + path)
                  and fixture_index[path] == billing_index[path]
                  for path in proof.BETA2_CURRENT_REPAIR_PATHS))
        before = proof.history_state(fixture)
        check('Fixture is an actual depth-one Git clone before the unchanged helper runs',
              proof.git(fixture, 'rev-parse', '--is-shallow-repository').strip() == b'true')
        missing = subprocess.run(['git', 'cat-file', '-e', proof.BASE + '^{tree}'], cwd=fixture, capture_output=True)
        check('Required historical component ancestry is genuinely absent before hydration', missing.returncode != 0)
        workflow_path = '.github/workflows/application-tests.yml'
        raw_workflow = proof.actual_ordinary(fixture, workflow_path)
        fixture_receipt = proof.actual_ordinary(fixture, proof.RECEIPT)
        receipt, proof_files = proof.current_proof_receipt(root)
        proof.require(fixture_receipt == proof_files[proof.RECEIPT],
                      'Shallow clone receipt differs from the authenticated current proof')
        with proof.verification_projection_cache(root):
            with proof.immutable_blob_batch(root):
                with proof.beta2_projection(root):
                    current_workflow = proof.ordinary(root, workflow_path)
        check('Protected workflow raw bytes retain the exact beta.2 receipt-repair source',
              raw_workflow
              == proof.git(root, 'cat-file', 'blob',
                           proof.BETA2_RECEIPT_REPAIR_SOURCE + ':' + workflow_path))
        check('Historical Application-bootstrap workflow identity remains exact',
              proof.digest(proof.git(root, 'cat-file', 'blob',
                                     proof.APPLICATION_BOOTSTRAP_SOURCE + ':' + workflow_path))
              == proof.APPLICATION_BOOTSTRAP_SOURCE_SHA256[workflow_path])
        check('Protected workflow projection restores the qualified Application base',
              current_workflow
              == proof.git(root, 'cat-file', 'blob',
                           proof.APPLICATION_BOOTSTRAP_BASE + ':' + workflow_path))
        with proof.verification_projection_cache(root):
            with proof.immutable_blob_batch(root):
                with proof.beta2_projection(root):
                    ux09 = proof.validate_ux09_source(root)
                    repair_current = proof.project_component_union_source(
                        root, ux09, workflow_path, current_workflow)
                    predecessor_workflow = proof.reconstruct_repair(
                        receipt, workflow_path, repair_current, root=root)
        check('Protected workflow component projection restores the exact repair-current identity',
              proof.digest(repair_current)
              == receipt['integration_repairs'][workflow_path]['current_sha256']
              == proof.REPAIR_SHA256[workflow_path])
        check('Protected complete application workflow retains its original exact bytes through the finite repair',
              predecessor_workflow
              == proof.git(root, 'cat-file', 'blob', proof.REPAIR_BASE + ':' + workflow_path)
              == proof.git(root, 'cat-file', 'blob', proof.BASE + ':' + workflow_path))
        command = [sys.executable, '-B', 'tests/acceptance_artifacts_test.py', '--report', str(output / 'helpers.json')]
        with (output / 'stdout.log').open('wb') as stdout, (output / 'stderr.log').open('wb') as stderr:
            execution = subprocess.run(command, cwd=fixture, stdout=stdout, stderr=stderr)
        after = proof.history_state(fixture)
        record = {'command': command, 'exit_code': execution.returncode, 'before': before, 'after': after,
                  'protected_workflow_sha256': proof.digest(current_workflow),
                  'protected_workflow_predecessor_sha256': proof.digest(predecessor_workflow)}
        (output / 'execution.json').write_text(json.dumps(record, indent=2) + '\n')
        check('Unchanged maintained acceptance helper succeeds from genuine shallow source', execution.returncode == 0)
        check('The unchanged helper has no source-proof stderr', not (output / 'stderr.log').read_bytes())
        report = json.loads((output / 'helpers.json').read_bytes())
        check('Every retained helper assertion remains passing',
              report['passed'] is True and bool(report['checks']) and all(row['passed'] is True for row in report['checks']))
        check('Only shallow/object metadata changed; HEAD, refs, index and actual source stayed exact', before == after)
        check('Exact current HEAD fetch made the required ancestry available',
              proof.git(fixture, 'rev-parse', '--is-shallow-repository').strip() == b'false')
        for identity in proof.COMPONENTS.values():
            proof.git(fixture, 'merge-base', '--is-ancestor', identity['commit'], 'HEAD')
        check('All four exact component ancestry requirements still execute', True)
        proof.git(fixture, 'merge-base', '--is-ancestor', proof.ADDITION_SOURCE, 'HEAD')
        check('The exact retained contact source is also hydrated as required current ancestry', True)
        proof.git(fixture, 'merge-base', '--is-ancestor', proof.TICKET_ADDITION_SOURCE, 'HEAD')
        check('The exact retained ticket addition source is hydrated as required current ancestry',
              proof.git(fixture, 'rev-parse', proof.TICKET_ADDITION_SOURCE + '^{tree}').decode().strip()
              == proof.TICKET_ADDITION_SOURCE_TREE)
        proof.git(fixture, 'merge-base', '--is-ancestor', proof.DIAGNOSTIC_ADDITION_SOURCE, 'HEAD')
        check('The exact retained diagnostic addition source is hydrated as required current ancestry',
              proof.git(fixture, 'rev-parse', proof.DIAGNOSTIC_ADDITION_SOURCE + '^{tree}').decode().strip()
              == proof.DIAGNOSTIC_ADDITION_SOURCE_TREE)
        proof.git(fixture, 'merge-base', '--is-ancestor', proof.DATABASE_WORKFLOW_BASE,
                  proof.DATABASE_WORKFLOW_SOURCE)
        proof.git(fixture, 'merge-base', '--is-ancestor', proof.DATABASE_WORKFLOW_SOURCE, 'HEAD')
        check('The exact database workflow base and source are hydrated as required current ancestry',
              proof.git(fixture, 'rev-parse', proof.DATABASE_WORKFLOW_BASE + '^{tree}').decode().strip()
              == proof.DATABASE_WORKFLOW_BASE_TREE
              and proof.git(fixture, 'rev-parse', proof.DATABASE_WORKFLOW_SOURCE + '^{tree}').decode().strip()
              == proof.DATABASE_WORKFLOW_SOURCE_TREE)
        proof.git(fixture, 'merge-base', '--is-ancestor', proof.CLOUD_INTAKE_BASE,
                  proof.CLOUD_INTAKE_SOURCE)
        proof.git(fixture, 'merge-base', '--is-ancestor', proof.CLOUD_INTAKE_SOURCE, 'HEAD')
        check('The exact cloud intake base and source are hydrated as required current ancestry',
              proof.git(fixture, 'rev-parse', proof.CLOUD_INTAKE_BASE + '^{tree}').decode().strip()
              == proof.CLOUD_INTAKE_BASE_TREE
              and proof.git(fixture, 'rev-parse', proof.CLOUD_INTAKE_SOURCE + '^{tree}').decode().strip()
              == proof.CLOUD_INTAKE_SOURCE_TREE)
        check('A later source check performs no duplicate history fetch', proof.ensure_history(fixture) == {'performed': False})

        raw_fixture = Path(directory) / 'raw-hydration'
        subprocess.run(['git', 'clone', '--quiet', '--depth', '1', '--no-tags',
                        root.as_uri(), str(raw_fixture)], check=True)
        original_ordinary = proof.ordinary

        def projected_read_forbidden(*_arguments, **_keywords):
            raise AssertionError('Projected source read recursed into raw history hydration')

        proof.ordinary = projected_read_forbidden
        try:
            raw_result = proof.ensure_application_bootstrap_history(raw_fixture)
        finally:
            proof.ordinary = original_ordinary
        check('Application bootstrap history hydration never enters projected source authentication',
              raw_result.get('performed') is True
              and proof.git(raw_fixture, 'rev-parse', '--is-shallow-repository').strip()
              == b'false')

        # A second genuine shallow clone proves the local test transport is not
        # an arbitrary upstream or environment bypass.
        rejected = Path(directory) / 'unreviewed-origin'
        subprocess.run(['git', 'clone', '--quiet', '--depth', '1', '--no-tags', root.as_uri(), str(rejected)], check=True)
        subprocess.run(['git', 'remote', 'set-url', 'origin', 'https://github.com/unreviewed/other.git'], cwd=rejected, check=True)
        refused = False
        try:
            proof.ensure_history(rejected)
        except AssertionError:
            refused = True
        check('An unrelated upstream is refused before any history fetch', refused)
        check('Refusing an unrelated upstream leaves the clone shallow',
              proof.git(rejected, 'rev-parse', '--is-shallow-repository').strip() == b'true')

    return {'passed': True, 'count': len(checks), 'checks': checks,
            'maintained_helper_checks': len(report['checks']),
            'scope': 'Genuine shallow Git and unchanged historical source helper only. No SQL/browser/merchant execution.'}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--shallow', action='store_true', help='Run the unchanged helper from a genuine depth-one clone.')
    arguments = parser.parse_args()
    if not arguments.shallow:
        import recovery_candidate_proof
        if recovery_candidate_proof.run(ROOT, recovery_candidate_proof.COMPOSITION):
            sys.exit(0)
    print(json.dumps(shallow_acceptance() if arguments.shallow else run(), indent=2))
