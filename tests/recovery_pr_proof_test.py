"""Regression checks for the exact candidate and the GitHub PR checkout."""
import unittest
from unittest.mock import patch

import recovery_candidate_proof as recovery


class AccessHistoryTests(unittest.TestCase):
    def test_local_object_needs_no_fetch(self):
        with patch.object(recovery.subprocess, 'run') as run:
            run.return_value.returncode = 0
            recovery.ensure_access_history(None)
            self.assertEqual(run.call_count, 1)

    def test_missing_object_requires_trusted_origin(self):
        with patch.object(recovery.subprocess, 'run') as run, \
                patch.object(recovery, 'git', return_value=b'https://example.invalid/repo'):
            run.return_value.returncode = 1
            with self.assertRaises(AssertionError):
                recovery.ensure_access_history(None)
            self.assertEqual(run.call_count, 1)

    def test_exact_fetch_and_state_guards(self):
        for status, state in ((0, 'unchanged'), (1, 'unchanged'), (0, 'changed')):
            with self.subTest(status=status, state=state), \
                    patch.object(recovery.subprocess, 'run') as run, \
                    patch.object(recovery, 'git', return_value=recovery.proof.UPSTREAM.encode()), \
                    patch.object(recovery.proof, 'raw_history_state', side_effect=['unchanged', state]):
                run.side_effect = [recovery.subprocess.CompletedProcess([], 1),
                                   recovery.subprocess.CompletedProcess([], status)]
                if status or state != 'unchanged':
                    with self.assertRaises(AssertionError):
                        recovery.ensure_access_history(None)
                else:
                    recovery.ensure_access_history(None)
                command = run.call_args.args[0]
                self.assertEqual(command[-2:], [recovery.proof.UPSTREAM, recovery.ACCESS_HEAD])
                self.assertIn('--no-write-fetch-head', command)
                self.assertIn('--no-tags', command)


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
            'GITHUB_REF': 'refs/pull/442/merge',
            'GITHUB_WORKFLOW_REF': f'{recovery.REPOSITORY}/{recovery.APPLICATION}@refs/pull/442/merge',
        }

    def resolve(self, parents, tree='same', environment=None, **options):
        with patch.dict(recovery.os.environ, self.environment if environment is None else environment, clear=True), \
                patch.object(recovery, 'parents', return_value=parents), \
                patch.object(recovery, 'git', return_value=b''), \
                patch.object(recovery, 'sha', side_effect=[tree, 'same']):
            return recovery.checkout_source(None, self.head, **options)

    def test_diagnostic_only_accepts_exact_helper_build(self):
        event = {'GITHUB_EVENT_NAME': 'push', 'GITHUB_SHA': self.head, 'CWP_SOURCE_SHA': self.head,
                 'GITHUB_JOB': 'build', 'GITHUB_REPOSITORY': recovery.REPOSITORY,
                 'GITHUB_REF': 'refs/heads/main',
                 'GITHUB_WORKFLOW_REF': f'{recovery.REPOSITORY}/{recovery.DIAGNOSTIC}@refs/heads/main'}
        args = dict(repair=True, suite=recovery.HELPERS)
        parents = [recovery.LANDED, self.source]
        for name in ('push', 'workflow_dispatch'):
            self.assertEqual(self.resolve(parents, environment={**event, 'GITHUB_EVENT_NAME': name}, **args),
                             self.source)
        for field in event:
            with self.subTest(field=field), self.assertRaises(AssertionError):
                self.resolve(parents, environment={**event, field: 'wrong'}, **args)
        for invalid in ([self.source], [self.source, recovery.LANDED], [recovery.MAIN, self.source]):
            with self.assertRaises(AssertionError):
                self.resolve(invalid, environment=event, **args)
        with self.assertRaises(AssertionError):
            self.resolve(parents, tree='different', environment=event, **args)
        with self.assertRaises(AssertionError):
            self.resolve(parents, environment=event, repair=True, suite=recovery.COMPOSITION)
        ref = 'refs/heads/' + recovery.REPAIR_BRANCH
        branch = {**event, 'GITHUB_REF': ref,
                  'GITHUB_WORKFLOW_REF': f'{recovery.REPOSITORY}/{recovery.DIAGNOSTIC}@{ref}'}
        self.assertEqual(self.resolve([self.source], environment=branch, **args), self.head)
        with self.assertRaises(AssertionError):
            self.resolve(parents, environment=branch, **args)

    def test_repair_event_binds_pr_number_repository_and_both_heads(self):
        import json
        ref = 'refs/pull/9999/merge'
        event = {**self.environment, 'GITHUB_REF': ref, 'GITHUB_HEAD_REF': recovery.REPAIR_BRANCH,
                 'GITHUB_EVENT_PATH': 'test-event.json',
                 'GITHUB_WORKFLOW_REF': f'{recovery.REPOSITORY}/{recovery.APPLICATION}@{ref}'}
        args = dict(repair=True, suite=recovery.COMPOSITION)
        parents = [recovery.LANDED, self.source]
        pr = {'number': 9999,
              'head': {'ref': recovery.REPAIR_BRANCH, 'sha': self.source, 'repo': {'full_name': recovery.REPOSITORY}},
              'base': {'ref': 'main', 'sha': recovery.LANDED, 'repo': {'full_name': recovery.REPOSITORY}}}
        def resolve(payload, number=9999):
            raw = json.dumps({'number': number, 'pull_request': payload}).encode()
            with patch.object(recovery.Path, 'read_bytes', return_value=raw):
                return self.resolve(parents, environment=event, **args)
        self.assertEqual(resolve(pr), self.source)
        with self.assertRaises(AssertionError):
            resolve({**pr, 'number': 9998}, 9998)
        for side in ('head', 'base'):
            for key, val in [('ref', 'other'), ('sha', '0' * 40), ('repo', {'full_name': 'other/repo'})]:
                with self.subTest(side=side, key=key), self.assertRaises(AssertionError):
                    resolve({**pr, side: {**pr[side], key: val}})

    def test_manual_repair_dispatch_is_bound_to_the_exact_source_job(self):
        ref = 'refs/heads/' + recovery.REPAIR_BRANCH
        cases = [
            (recovery.APPLICATION, 'composition', {recovery.COMPOSITION}),
            (recovery.APPLICATION, 'build', {recovery.HELPERS}),
            (recovery.ACCOUNT, 'source', recovery.ACCOUNT_SCRIPTS | recovery.INTEGRATION_SCRIPTS
             | {recovery.HELPERS}),
        ]
        for path, job, allowed in cases:
            event = {'GITHUB_EVENT_NAME': 'workflow_dispatch', 'GITHUB_REF': ref,
                     'GITHUB_SHA': self.head, 'CWP_SOURCE_SHA': self.head,
                     'GITHUB_WORKFLOW_SHA': self.head, 'GITHUB_JOB': job,
                     'GITHUB_REPOSITORY': recovery.REPOSITORY,
                     'GITHUB_WORKFLOW_REF': f'{recovery.REPOSITORY}/{path}@{ref}'}
            for suite in sorted(allowed):
                args = dict(repair=True, suite=suite)
                with self.subTest(job=job, suite=suite):
                    self.assertEqual(self.resolve([self.source], environment=event, **args), self.head)
                    for key in event:
                        wrong = 'push' if key == 'GITHUB_EVENT_NAME' else 'wrong'
                        with self.subTest(key=key), self.assertRaises(AssertionError):
                            self.resolve([self.source], environment={**event, key: wrong}, **args)
                    for other in ('refs/heads/main', 'refs/heads/other', 'refs/tags/test'):
                        with self.assertRaises(AssertionError):
                            self.resolve([self.source], environment={
                                **event, 'GITHUB_REF': other,
                                'GITHUB_WORKFLOW_REF': f'{recovery.REPOSITORY}/{path}@{other}'}, **args)
                    with self.assertRaises(AssertionError):
                        self.resolve([recovery.LANDED, self.source], environment=event, **args)
            for invalid in {recovery.COMPOSITION, recovery.HELPERS, recovery.BILLING, None} - allowed:
                with self.subTest(job=job, suite=invalid), self.assertRaises(AssertionError):
                    self.resolve([self.source], environment=event, repair=True, suite=invalid)

    def test_direct_dispatch(self):
        self.assertEqual(self.resolve([self.source], environment={}), self.head)

    def test_exact_pr(self):
        self.assertEqual(self.resolve([recovery.MAIN, self.source]), self.source)

    def test_refuses_validation_only_pr(self):
        for branch, ref in (
                ('qualification/license-review-navigation-20261225', 'refs/pull/466/merge'),
                (recovery.BRANCH, 'refs/pull/466/merge'),
                ('qualification/license-review-navigation-20261225', 'refs/pull/442/merge')):
            event = {**self.environment, 'GITHUB_HEAD_REF': branch, 'GITHUB_REF': ref,
                     'GITHUB_WORKFLOW_REF': f'{recovery.REPOSITORY}/{recovery.APPLICATION}@{ref}'}
            with self.subTest(branch=branch, ref=ref), self.assertRaises(AssertionError):
                self.resolve([recovery.MAIN, self.source], environment=event)

    def test_consolidation_checkout(self):
        event = self.environment.copy()
        del event['CWP_SOURCE_SHA']
        event['GITHUB_WORKFLOW_REF'] = f'{recovery.REPOSITORY}/{recovery.CONSOLIDATION}@refs/pull/442/merge'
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
                   'GITHUB_WORKFLOW_REF': f'{recovery.REPOSITORY}/{recovery.ACCOUNT}@refs/pull/442/merge'}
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
