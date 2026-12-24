"""Regression checks for the exact candidate and the GitHub PR checkout."""
import unittest
from unittest.mock import patch

import recovery_candidate_proof as recovery


class CheckoutSourceTests(unittest.TestCase):
    def setUp(self):
        self.head = '1' * 40
        self.source = '2' * 40
        self.environment = {
            'GITHUB_EVENT_NAME': 'pull_request',
            'GITHUB_SHA': self.head,
            'CWP_SOURCE_SHA': self.source,
            'GITHUB_BASE_REF': 'main',
            'GITHUB_HEAD_REF': recovery.BRANCH,
            'GITHUB_REPOSITORY': recovery.REPOSITORY,
            'GITHUB_REF': 'refs/pull/123/merge',
            'GITHUB_WORKFLOW_REF': f'{recovery.REPOSITORY}/{recovery.APPLICATION}@refs/pull/123/merge',
        }

    def resolve(self, parents, tree='same', environment=None):
        with patch.dict(recovery.os.environ, self.environment if environment is None else environment, clear=True), \
                patch.object(recovery, 'parents', return_value=parents), \
                patch.object(recovery, 'git', return_value=b''), \
                patch.object(recovery, 'sha', side_effect=[tree, 'same']):
            return recovery.checkout_source(None, self.head)

    def test_direct_dispatch(self):
        self.assertEqual(self.resolve([self.source], environment={}), self.head)

    def test_exact_pr(self):
        self.assertEqual(self.resolve([recovery.MAIN, self.source]), self.source)

    def test_consolidation_checkout(self):
        event = self.environment.copy()
        del event['CWP_SOURCE_SHA']
        event['GITHUB_WORKFLOW_REF'] = f'{recovery.REPOSITORY}/{recovery.CONSOLIDATION}@refs/pull/123/merge'
        parents = [recovery.MAIN, self.source]
        self.assertEqual(self.resolve(parents, environment=event), self.source)
        with self.assertRaises(AssertionError):
            self.resolve(parents, tree='different', environment=event)
        with self.assertRaises(AssertionError):
            self.resolve(parents, environment={**event, 'CWP_SOURCE_SHA': self.source})
        with self.assertRaises(AssertionError):
            self.resolve(parents, environment={**event, 'GITHUB_WORKFLOW_REF': 'other'})

    def test_account_checkout(self):
        account = {**self.environment, 'CWP_SOURCE_SHA': self.head,
                   'GITHUB_WORKFLOW_REF': f'{recovery.REPOSITORY}/{recovery.ACCOUNT}@refs/pull/123/merge'}
        self.assertEqual(self.resolve([self.source], environment=account), self.head)
        with self.assertRaises(AssertionError):
            self.resolve([self.source], environment={**account, 'CWP_SOURCE_SHA': self.source})
        with self.assertRaises(AssertionError):
            self.resolve([recovery.MAIN, self.source], environment=account)

    def test_main_checkout(self):
        main = {'GITHUB_EVENT_NAME': 'push', 'GITHUB_SHA': self.head, 'CWP_SOURCE_SHA': self.head,
                'GITHUB_REPOSITORY': recovery.REPOSITORY, 'GITHUB_REF': 'refs/heads/main',
                'GITHUB_WORKFLOW_REF': f'{recovery.REPOSITORY}/{recovery.APPLICATION}@refs/heads/main'}
        parents = [recovery.MAIN, self.source]
        self.assertEqual(self.resolve(parents, environment=main), self.source)
        with self.assertRaises(AssertionError):
            self.resolve([self.source], environment=main)
        for field in main:
            with self.subTest(field=field), self.assertRaises(AssertionError):
                self.resolve(parents, environment={**main, field: 'wrong'})
        with self.assertRaises(AssertionError):
            self.resolve(parents, tree='different', environment=main)

    def test_refuses_wrong_parent_or_event(self):
        for parents in ([self.source], [self.source, recovery.MAIN],
                        ['3' * 40, self.source], [recovery.MAIN, self.source, self.head]):
            with self.subTest(parents=parents), self.assertRaises(AssertionError):
                self.resolve(parents)
        for field in self.environment:
            with self.subTest(field=field), self.assertRaises(AssertionError):
                self.resolve([recovery.MAIN, self.source], environment={**self.environment, field: 'wrong'})

    def test_refuses_tree_drift(self):
        with self.assertRaises(AssertionError):
            self.resolve([recovery.MAIN, self.source], tree='different')


if __name__ == '__main__':
    unittest.main()
