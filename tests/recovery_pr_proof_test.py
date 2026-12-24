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
            'GITHUB_HEAD_REF': 'qualification/dashboard-pr-proof-20261224',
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
