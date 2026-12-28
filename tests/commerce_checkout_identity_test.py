"""Reject cross-job, cross-branch and mismatched combined Application identities."""
import unittest
import recovery_candidate_proof as r


class CombinedApplication(unittest.TestCase):
    def test_exact_identity(self):
        head = '1' * 40
        ref = 'refs/heads/validation/hosting-proof-' + head
        for suite, job in [(r.BILLING, 'checkout-current')]:
            env = dict(GITHUB_JOB=job, GITHUB_REPOSITORY=r.REPOSITORY,
                       GITHUB_EVENT_NAME='push', GITHUB_RUN_ATTEMPT='1', GITHUB_REF=ref,
                       GITHUB_WORKFLOW_REF=f'{r.REPOSITORY}/{r.CHECKOUT_WORKFLOW}@{ref}',
                       GITHUB_SHA=head, CWP_SOURCE_SHA=head, GITHUB_WORKFLOW_SHA=head)
            r.commerce_identity(head, suite, env)
            for key in env:
                with self.subTest(key=key, job=job), self.assertRaises(AssertionError):
                    r.commerce_identity(head, suite, {**env, key: 'other'})
            for key in ('GITHUB_HEAD_REF', 'GITHUB_BASE_REF'):
                with self.assertRaises(AssertionError):
                    r.commerce_identity(head, suite, {**env, key: 'main'})
            for wrong in (r.COMPOSITION, r.HELPERS):
                with self.assertRaises(AssertionError):
                    r.commerce_identity(head, wrong, env)
            for other in ('refs/heads/main', 'refs/heads/' + r.REPAIR_BRANCH,
                          'refs/heads/validation/hosting-proof-' + '2' * 40, 'refs/pull/467/merge'):
                with self.assertRaises(AssertionError):
                    r.commerce_identity(head, suite, dict(env, GITHUB_REF=other,
                        GITHUB_WORKFLOW_REF=f'{r.REPOSITORY}/{r.CHECKOUT_WORKFLOW}@{other}'))


if __name__ == '__main__':
    unittest.main()
