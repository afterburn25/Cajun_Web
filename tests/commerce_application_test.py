"""Reject cross-job, cross-branch and mismatched combined Application identities."""
import unittest
import hashlib
import json
from pathlib import Path
import recovery_candidate_proof as r


class CombinedApplication(unittest.TestCase):
    def test_provider_provenance(self):
        root = Path(__file__).resolve().parents[1]
        verifier = 'tests/combined_source_composition.py'
        manifest = 'docs/COMBINED_SOURCE_COMPOSITION_20261102.json'
        names = (*r.PROVIDER_FIXTURES, verifier, manifest)
        anchor = {p: r.git(root, 'cat-file', 'blob', r.COMMERCE_BASE + ':' + p) for p in names}
        candidate = {p: (root / p).read_bytes() for p in names}
        r.verify_provider_inputs(anchor.__getitem__, candidate.__getitem__)
        for path in names:
            changed = dict(candidate)
            record = json.loads(candidate[manifest])
            if path == manifest:
                record['base_tree'] = '0' * 40
            else:
                changed[path] += b'# drift\n'
                digest = hashlib.sha256(changed[path]).hexdigest()
                if path == verifier:
                    record['verifier_sha256'] = digest
                else:
                    row = record['integration_repairs'][path]
                    changed[verifier] = candidate[verifier].replace(row['current_sha256'].encode(), digest.encode())
                    record['verifier_sha256'] = hashlib.sha256(changed[verifier]).hexdigest()
                    row['current_sha256'] = digest
            changed[manifest] = json.dumps(record).encode()
            with self.subTest(path=path), self.assertRaises(AssertionError):
                r.verify_provider_inputs(anchor.__getitem__, changed.__getitem__)

    def test_exact_identity(self):
        head = '1' * 40
        ref = 'refs/heads/validation/application-' + head
        for suite, job in [(r.COMPOSITION, 'composition'), (r.HELPERS, 'build')]:
            env = dict(GITHUB_JOB=job, GITHUB_REPOSITORY=r.REPOSITORY,
                       GITHUB_EVENT_NAME='workflow_dispatch', GITHUB_REF=ref,
                       GITHUB_WORKFLOW_REF=f'{r.REPOSITORY}/{r.APPLICATION}@{ref}',
                       GITHUB_SHA=head, CWP_SOURCE_SHA=head, GITHUB_WORKFLOW_SHA=head)
            r.commerce_identity(head, suite, env)
            for key in env:
                with self.subTest(key=key, job=job), self.assertRaises(AssertionError):
                    r.commerce_identity(head, suite, {**env, key: 'other'})
            for key in ('GITHUB_HEAD_REF', 'GITHUB_BASE_REF'):
                with self.assertRaises(AssertionError):
                    r.commerce_identity(head, suite, {**env, key: 'main'})
            for wrong in (r.BILLING, r.HELPERS if suite == r.COMPOSITION else r.COMPOSITION):
                with self.assertRaises(AssertionError):
                    r.commerce_identity(head, wrong, env)
            for other in ('refs/heads/main', 'refs/heads/' + r.REPAIR_BRANCH,
                          'refs/heads/validation/application-' + '2' * 40, 'refs/pull/467/merge'):
                with self.assertRaises(AssertionError):
                    r.commerce_identity(head, suite, dict(env, GITHUB_REF=other,
                        GITHUB_WORKFLOW_REF=f'{r.REPOSITORY}/{r.APPLICATION}@{other}'))


if __name__ == '__main__':
    unittest.main()
