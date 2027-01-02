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

    def test_session_and_legacy_boundaries(self):
        site = Path(__file__).resolve().parents[1] / 'site'
        helper = 'admin_login_credentials_match'
        files = {}
        for path in site.rglob('*.php'):
            data = path.read_bytes()
            if helper.encode() in data:
                files[path.relative_to(site).as_posix()] = data.decode()
        self.assertEqual({k: v.count(helper) for k, v in files.items()}, {
            'admin/controllers/auth.php': 2, 'admin/controllers/hosting_catalog.php': 1,
            'app/hosting/catalog_recovery.php': 1})
        self.assertIn('$verified=admin_login_credentials_match($password,$hash);', files['admin/controllers/auth.php'])
        catalog = ''.join(files['admin/controllers/hosting_catalog.php'].split())
        self.assertIn("if($password!==''&&(!consume_rate(ip_key('hosting-catalog-owner'),10,900)"
                      "||!admin_login_credentials_match($password,$owner['password_hash'])))", catalog)
        recovery = ''.join(files['app/hosting/catalog_recovery.php'].split())
        self.assertLess(recovery.index('returnstaff_locked('), recovery.index('$current=admin_user()'))
        self.assertLess(recovery.index('!admin_session_matches($current)'), recovery.index(helper))
        self.assertIn("||($password!==''&&!admin_login_credentials_match($password,$current['password_hash']))", recovery)

    def test_revision_seals(self):
        self.assertEqual(r.REVISION_SEAL, 'tests/recovery_revision_proof.json')
        self.assertEqual(r.COMMERCE_REVISION_SEAL, 'tests/commerce_revision_seal.json')

    def test_synchronize_transition(self):
        candidate, ci = '3' * 40, '4' * 40
        ref = 'refs/pull/468/merge'
        paths = [(r.APPLICATION, 'composition', r.COMPOSITION), (r.APPLICATION, 'build', r.HELPERS),
                 (r.CONSOLIDATION, 'portable', r.HELPERS), (r.CONSOLIDATION, 'checkout-current', r.BILLING)]
        paths.extend((r.ACCOUNT, 'source', s) for s in r.ACCOUNT_SCRIPTS | r.INTEGRATION_SCRIPTS | {r.HELPERS})
        for path, job, suite in paths:
            head, history = (candidate, ['5' * 40]) if path == r.ACCOUNT else (ci, [r.MERGED, candidate])
            env = dict(GITHUB_REF=ref, GITHUB_REF_NAME='468/merge', GITHUB_REF_TYPE='branch',
                       GITHUB_ACTIONS='true', GITHUB_REPOSITORY_ID='1416048207', GITHUB_JOB=job, GITHUB_EVENT_NAME='pull_request',
                       GITHUB_REPOSITORY=r.REPOSITORY, GITHUB_WORKFLOW_REF=f'{r.REPOSITORY}/{path}@{ref}',
                       GITHUB_BASE_REF='main', GITHUB_HEAD_REF=r.SUCCESSOR, GITHUB_SHA=ci,
                       GITHUB_WORKFLOW_SHA=ci, CWP_SOURCE_SHA='' if path == r.CONSOLIDATION else candidate)
            for snapshot in (None, r.AUTH_PR_MERGE, ci):
                repo = dict(full_name=r.REPOSITORY, id=1416048207)
                pr = dict(number=468, merge_commit_sha=snapshot, state='open', merged=False,
                          base=dict(ref='main', sha=r.MERGED, repo=repo),
                          head=dict(ref=r.SUCCESSOR, sha=candidate, repo=repo))
                event = dict(repository=repo, action='synchronize', before=r.AUTH_HEAD, after=candidate,
                             number=468, pull_request=pr)
                self.assertEqual(r.commerce_identity(head, history, suite, env, event), candidate)
                for key in env:
                    with self.assertRaises(AssertionError):
                        r.commerce_identity(head, history, suite, {**env, key: 'other'}, event)
                for invalid in (dict(pr, state='closed'), dict(pr, merged=True),
                                dict(pr, head=dict(pr['head'], repo=dict(repo, id=1)))):
                    with self.assertRaises(AssertionError):
                        r.commerce_identity(head, history, suite, env, dict(event, pull_request=invalid))
                for key in ('before', 'after', 'number') + (('action',) if snapshot != ci else ()):
                    with self.assertRaises(AssertionError):
                        r.commerce_identity(head, history, suite, env, {**event, key: 'other'})
                for bad in (candidate, r.MERGED, r.CLOUD_PR_MERGE, r.CLOUD_BASE_MERGE, r.REGISTRY_PR_MERGE, r.EVENT_PR_MERGE, '6' * 40, ''):
                    with self.assertRaises(AssertionError):
                        r.commerce_identity(head, history, suite, env,
                                            dict(event, pull_request=dict(pr, merge_commit_sha=bad)))
                with self.assertRaises(AssertionError):
                    r.commerce_identity(head, [candidate, r.MERGED], suite, env, event)
                with self.assertRaises(AssertionError):
                    r.commerce_identity(head, history, suite, dict(env, GITHUB_SHA=r.AUTH_PR_MERGE,
                                        GITHUB_WORKFLOW_SHA=r.AUTH_PR_MERGE), event)

    def test_exact_identity(self):
        self.check_identity(r.commerce_identity, r.MERGED, r.SUCCESSOR)

    def test_contact_identity(self):
        self.check_identity(r.contact_identity, r.CONTACT_BASE, r.CONTACT_BRANCH)

    def test_sandbox_identity(self):
        self.check_identity(r.sandbox_identity, r.SANDBOX_BASE, r.SANDBOX_BRANCH)

    def test_cancellation_identity(self):
        self.check_identity(r.cancellation_identity, r.CANCEL_BASE, r.CANCEL_BRANCH)

    def test_standalone_identity(self):
        self.check_identity(r.standalone_identity, r.STANDALONE_BASE, r.STANDALONE_BRANCH)

    def test_lifecycle_identity(self):
        self.check_identity(r.lifecycle_identity, r.LIFECYCLE_BASE, r.LIFECYCLE_BRANCH)

    def test_assignment_identity(self):
        self.check_identity(r.assignment_identity, r.ASSIGNMENT_BASE, r.ASSIGNMENT_BRANCH)

    def test_consent_identity(self):
        self.check_identity(r.consent_identity, r.CONSENT_BASE, r.CONSENT_BRANCH)

    def test_ports_identity(self):
        self.check_identity(r.ports_identity, r.PORTS_BASE, r.PORTS_BRANCH)

    def check_identity(self, verify, base, branch):
        candidate, merge = '1' * 40, '2' * 40
        paths = [(r.APPLICATION, 'composition', r.COMPOSITION), (r.APPLICATION, 'build', r.HELPERS),
                 (r.CONSOLIDATION, 'portable', r.HELPERS), (r.CONSOLIDATION, 'checkout-current', r.BILLING),
                 (r.DIAGNOSTIC, 'build', r.HELPERS), (r.ACCOUNT, 'source', r.HELPERS)]
        paths.extend((r.ACCOUNT, 'source', s) for s in r.ACCOUNT_SCRIPTS | r.INTEGRATION_SCRIPTS)
        for path, job, suite in paths:
            for trigger in ('pull_request', 'push', 'workflow_dispatch'):
                pr = trigger == 'pull_request'
                direct = trigger == 'workflow_dispatch'
                if (pr and path == r.DIAGNOSTIC) or (direct and path == r.CONSOLIDATION):
                    continue
                number = {r.contact_identity: 469, r.sandbox_identity: 470, r.cancellation_identity: 471, r.standalone_identity: 472, r.lifecycle_identity: 473, r.assignment_identity: 474, r.consent_identity: 475, r.ports_identity: 476}.get(verify, 500)
                ref = f'refs/pull/{number}/merge' if pr else 'refs/heads/' + (branch if direct else 'main')
                ci = candidate if direct else merge
                head = candidate if pr and path == r.ACCOUNT else ci
                parents = ['3' * 40] if head == candidate else [base, candidate]
                payload = dict(before=base, after=ci, forced=False, ref=ref)
                if pr:
                    repo = dict(full_name=r.REPOSITORY)
                    payload = dict(number=number, pull_request=dict(number=number, merge_commit_sha=ci,
                        base=dict(ref='main', sha=base, repo=repo),
                        head=dict(ref=branch, sha=candidate, repo=repo)))
                env = dict(GITHUB_JOB=job, GITHUB_REPOSITORY=r.REPOSITORY,
                           GITHUB_EVENT_NAME=trigger, GITHUB_REF=ref,
                           GITHUB_WORKFLOW_REF=f'{r.REPOSITORY}/{path}@{ref}',
                           GITHUB_BASE_REF='main' if pr else '', GITHUB_HEAD_REF=branch if pr else '',
                           GITHUB_SHA=ci, GITHUB_WORKFLOW_SHA=ci,
                           CWP_SOURCE_SHA='' if path == r.CONSOLIDATION else candidate if pr else ci)
                if verify in (r.contact_identity, r.sandbox_identity, r.cancellation_identity, r.standalone_identity, r.lifecycle_identity, r.assignment_identity, r.consent_identity, r.ports_identity):
                    env.update(GITHUB_ACTIONS='true', GITHUB_REPOSITORY_ID='1416048207')
                    payload['repository'] = dict(full_name=r.REPOSITORY, id=1416048207)
                    if pr:
                        repo.update(id=1416048207)
                        if verify is r.contact_identity:
                            payload.update(action='synchronize', before=r.CONTACT_OPEN, after=candidate)
                        else:
                            payload.update(action='opened')
                        env.update(GITHUB_REF_NAME=f'{number}/merge', GITHUB_REF_TYPE='branch')
                        payload['pull_request'].update(state='open', merged=False)
                with self.subTest(job=job, path=path, suite=suite, trigger=trigger):
                    self.assertEqual(verify(head, parents, suite, env, payload), candidate)
                    for key in env:
                        with self.assertRaises(AssertionError):
                            verify(head, parents, suite, {**env, key: 'other'}, payload)
                    with self.assertRaises(AssertionError):
                        verify(head, [candidate, base], suite, env, payload)
                    with self.assertRaises(AssertionError):
                        verify(head, parents, 'unknown', env, payload)
                    if pr:
                        if verify is r.contact_identity:
                            for change in (dict(merged=True), dict(state='closed'),
                                           dict(merge_commit_sha=r.CONTACT_OPEN), dict(merge_commit_sha=candidate)):
                                with self.assertRaises(AssertionError):
                                    verify(head, parents, suite, env, dict(payload, pull_request={
                                        **payload['pull_request'], **change}))
                            for snapshot in (None, r.CONTACT_OPEN_MERGE, ci):
                                event = dict(payload, pull_request=dict(payload['pull_request'], merge_commit_sha=snapshot))
                                self.assertEqual(verify(head, parents, suite, env, event), candidate)
                                for key in ('action', 'before', 'after'):
                                    with self.assertRaises(AssertionError):
                                        verify(head, parents, suite, env, {**event, key: 'other'})
                            with self.assertRaises(AssertionError):
                                verify(head, parents, suite, dict(env, GITHUB_SHA=r.CONTACT_OPEN_MERGE,
                                       GITHUB_WORKFLOW_SHA=r.CONTACT_OPEN_MERGE), payload)
                        if verify is r.ports_identity:
                            for stale in (r.CONSENT_HEAD, r.CONSENT_MERGE):
                                with self.assertRaises(AssertionError):
                                    verify(head, parents, suite, dict(env, GITHUB_SHA=stale, GITHUB_WORKFLOW_SHA=stale),
                                           dict(payload, pull_request=dict(payload['pull_request'], merge_commit_sha=stale)))
                        if verify in (r.consent_identity, r.ports_identity):
                            for stale in (r.ASSIGNMENT_HEAD, r.ASSIGNMENT_MERGE):
                                with self.assertRaises(AssertionError):
                                    verify(head, parents, suite, dict(env, GITHUB_SHA=stale, GITHUB_WORKFLOW_SHA=stale),
                                           dict(payload, pull_request=dict(payload['pull_request'], merge_commit_sha=stale)))
                        if verify in (r.assignment_identity, r.consent_identity, r.ports_identity):
                            for stale in (r.LIFECYCLE_HEAD, r.LIFECYCLE_MERGE):
                                with self.assertRaises(AssertionError):
                                    verify(head, parents, suite, dict(env, GITHUB_SHA=stale, GITHUB_WORKFLOW_SHA=stale),
                                           dict(payload, pull_request=dict(payload['pull_request'], merge_commit_sha=stale)))
                        if verify in (r.lifecycle_identity, r.assignment_identity, r.consent_identity, r.ports_identity):
                            for stale in (r.STANDALONE_HEAD, r.STANDALONE_MERGE):
                                with self.assertRaises(AssertionError):
                                    verify(head, parents, suite, dict(env, GITHUB_SHA=stale, GITHUB_WORKFLOW_SHA=stale),
                                           dict(payload, pull_request=dict(payload['pull_request'], merge_commit_sha=stale)))
                        if verify in (r.standalone_identity, r.lifecycle_identity, r.assignment_identity, r.consent_identity, r.ports_identity):
                            for stale in (r.CANCEL_HEAD, r.CANCEL_MERGE):
                                with self.assertRaises(AssertionError):
                                    verify(head, parents, suite, dict(env, GITHUB_SHA=stale, GITHUB_WORKFLOW_SHA=stale),
                                           dict(payload, pull_request=dict(payload['pull_request'], merge_commit_sha=stale)))
                        if verify in (r.cancellation_identity, r.standalone_identity, r.lifecycle_identity, r.assignment_identity, r.consent_identity, r.ports_identity):
                            for stale in (r.SANDBOX_HEAD, r.SANDBOX_MERGE):
                                with self.assertRaises(AssertionError):
                                    verify(head, parents, suite, dict(env, GITHUB_SHA=stale, GITHUB_WORKFLOW_SHA=stale),
                                           dict(payload, pull_request=dict(payload['pull_request'], merge_commit_sha=stale)))
                        if verify in (r.sandbox_identity, r.cancellation_identity, r.standalone_identity, r.lifecycle_identity, r.assignment_identity, r.consent_identity, r.ports_identity):
                            for snapshot in (None, ci):
                                event = dict(payload, pull_request=dict(payload['pull_request'], merge_commit_sha=snapshot))
                                self.assertEqual(verify(head, parents, suite, env, event), candidate)
                                for action in ('synchronize', 'reopened', 'closed'):
                                    with self.assertRaises(AssertionError):
                                        verify(head, parents, suite, env, dict(event, action=action))
                            for change in (dict(merged=True), dict(state='closed'),
                                           dict(merge_commit_sha=r.CONTACT_MERGE), dict(merge_commit_sha=candidate)):
                                with self.assertRaises(AssertionError):
                                    verify(head, parents, suite, env, dict(payload, pull_request={
                                        **payload['pull_request'], **change}))
                        for side in ('base', 'head'):
                            for key in ('ref', 'sha', 'repo'):
                                bad = json.loads(json.dumps(payload))
                                bad['pull_request'][side][key] = dict(full_name='other') if key == 'repo' else 'other'
                                with self.assertRaises(AssertionError):
                                    verify(head, parents, suite, env, bad)
                        with self.assertRaises(AssertionError):
                            verify(head, parents, suite, env, dict(payload, number=467))
                    elif not direct:
                        for key in payload:
                            with self.assertRaises(AssertionError):
                                verify(head, parents, suite, env, {**payload, key: dict(full_name='other') if key == 'repository' else 'other'})


if __name__ == '__main__':
    unittest.main()
