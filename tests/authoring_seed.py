"""Offline, disposable local integration test of the guarded seed path. Uses no existing service or database."""
import json
import os
from http.client import HTTPConnection
import unittest
from unittest.mock import patch

from authoring_preflight import ENGINE as ENABLED, BOOK, GateFixture, TOOLS, batch, brief, preflight, question
import seed_review
import review_stack


class LocalSeedTest(GateFixture):
    def write_fixtures(self, work):
        identity = preflight.workspace(work, 'write')
        for ident in brief.manifest(work):
            (work / 'q' / (ident + '.q')).write_text(question(ident, guided=True).replace(
                '=== CONTROL', f'SOURCE: {identity}\n=== CONTROL'))
        return identity

    def test_ambiguous_scope_never_starts_an_app(self):
        first = self.selected('10.1:problems')
        other = self.selected('10.1:examples,problems')
        extra = self.selected('10.1:examples')
        for request in [(first, first), (first, other)]:
            with self.assertRaises(preflight.Hold):
                seed_review.selection(request)
        self.assertEqual(seed_review.selection([first, extra]), seed_review.selection([extra, first]))
        self.assertNotEqual(seed_review.selection([first])[1], seed_review.selection([first, extra])[1])
        self.add_review('review-10')
        self.add_review('10.3')
        with self.assertRaisesRegex(preflight.Hold, 'conflicting chapter reviews'):
            seed_review.selection([self.selected('review-10:chapter_review'), self.selected('10.3:chapter_review')])

    def test_same_line_order_comes_from_source_not_workspace(self):
        from pathlib import Path
        page = Path(self.rows[0]['page'])
        page.write_text(page.read_text().replace('\n', ''))
        self.pin()
        example = self.selected('10.1:examples')
        trial = self.selected('10.1:tins')
        for works in ([example, trial], [trial, example]):
            self.assertEqual(seed_review.document_order(works), {'10.1-ex01': 0, '10.1-tin02': 1})

    def test_interactive_review_ends_on_clearance_change(self):
        work = self.selected('10.1:problems')
        self.cleared.clear()
        self.publish_fixture()
        with patch('review_stack.select.select', return_value=([], [], [])):
            with self.assertRaisesRegex(preflight.Hold, 'no explicit'):
                review_stack.interactive_review([work])

    def test_safeguards(self):
        with self.assertRaisesRegex(preflight.Hold, 'REVIEW_APP'):
            seed_review.target('podman', '', 'abc')
        with patch.dict(os.environ, {'CONTAINER_HOST': 'unreachable'}):
            with self.assertRaisesRegex(preflight.Hold, 'remote'):
                seed_review.target('podman', 'demo', 'abc')
        with self.assertRaisesRegex(preflight.Hold, 'local Podman'):
            seed_review.target('docker', 'demo', 'abc')
        ident = 'a' * 64
        for values, expected in [
            (['other'], 'labeled'),
            (['abc', '{"80/tcp":[{"HostIp":"0.0.0.0"}]}'], 'loopback'),
            (['abc', '{}', '{}'], 'internal'),
            (['abc', '{}', '{"test":{}}', 'false'], 'internal'),
        ]:
            with patch('seed_review.subprocess.check_output', side_effect=[ident, *values]):
                with self.assertRaisesRegex(preflight.Hold, expected):
                    seed_review.target('podman', 'demo', 'abc')
        net = 'stem-review-' + '1' * 24
        db = 'b' * 64
        peer = net + '-db'
        dbnet = json.dumps({net: {'Aliases': ['db'], 'IPAddress': '10.89.10.2'}})
        valid = [ident, 'abc', '{}', json.dumps({net: {}}), 'true', net + '-app', db, f'{peer} {peer} abc',
                 dbnet, '{"3306/tcp":null}', 'volume:/var/lib/mysql:' + '3' * 64, 'true',
                 ident + '\n' + db, db, '10.89.10.2']
        for index, replacement, expected in [
                (6, '', 'pinned'), (7, f'{peer} {peer} foreign', 'revision'),
                (8, '{"other":{}}', 'isolated'), (9, '{"3306/tcp":[{}]}', 'publish'),
                (10, 'bind:/var/lib/mysql:', 'anonymous'), (11, 'false', 'anonymous'),
                (12, ident + '\n' + db + '\nthird', 'shared'), (13, db + '\nother', 'shared'),
                (14, '10.89.10.3', 'different database')]:
            values = valid.copy()
            values[index] = replacement
            with self.subTest(index=index), patch('seed_review.subprocess.check_output', side_effect=values):
                with self.assertRaisesRegex(preflight.Hold, expected):
                    seed_review.target('podman', 'demo', 'abc')
        with patch('seed_review.subprocess.check_output', side_effect=valid) as inspect:
            self.assertEqual(seed_review.target('podman', 'demo', 'abc'), (ident, '10.89.10.2', peer))
            self.assertEqual(inspect.call_args_list[0].args[0][-1], 'demo')
            for call in inspect.call_args_list[1:]:
                self.assertNotIn('demo', call.args[0])
                self.assertEqual(call.args[0][1], '--remote=false')

    def launch(self, identity):
        port = os.getenv('REVIEW_TEST_PORT')
        self.app, self.db = self.enterContext(review_stack.disposable(identity, int(port) if port else None))
        if port:
            local = HTTPConnection('127.0.0.1', int(port), timeout=10)
            try:
                local.request('GET', '/index.php')
                self.assertIn(local.getresponse().status, (200, 302, 303))
            finally:
                local.close()

    def query(self, sql, check=True):
        return review_stack.engine('exec', '-i', self.db, 'sh', '-c',
                           'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=tcp -h 127.0.0.1 -u imathas -D imathas -Ns',
                           data=sql + ';\n', check=check).stdout.strip()

    @unittest.skipUnless(ENABLED, 'use --engine and locally available PHP/MySQL images')
    def test_disjoint_samples_reviewed_together(self):
        first = self.selected('10.1:examples,tins,problems')
        second = batch.prepare(self.root, 'demo', {'10.2': ['problems']}, BOOK['book'], 'Section-specific credit', 4)[0]
        self.write_fixtures(first)
        self.write_fixtures(second)
        # Another reader is working on just one item. A full seed must not
        # invalidate their packet or touch the last explicit draft.
        self.invoke('sh', TOOLS / 'check.sh', first, '--blind', '10.1-ex01', ok=True)
        self.invoke('sh', TOOLS / 'pack.sh', first, '--draft', ok=True)
        evidence = {p: (p.stat().st_mtime_ns, p.read_bytes()) for p in (first / 'review').iterdir()}
        works, identity, _ = seed_review.selection([second, first])
        self.launch(identity)
        with patch.dict(os.environ, {'REVIEW_APP': self.app}):
            result = json.loads(self.invoke('sh', TOOLS / 'seed.sh', second, first, ok=True).stdout)
            self.assertEqual(result['assignments'], {'10.1 Examples and Try It Now': 2,
                                                    '10.1 Problem Set': 2, '10.2 Problem Set': 2})
            self.assertEqual(result['questions'], 6)
            self.assertEqual({p: (p.stat().st_mtime_ns, p.read_bytes()) for p in evidence}, evidence)
            self.assertFalse((second / 'review/packet.json').exists())
            self.assertFalse((second / 'review/draft.imas').exists())
            self.assertEqual(self.query("SELECT COUNT(*) FROM imas_questionset WHERE license=4 AND "
                                        "otherattribution='Section-specific credit'"), '2')
            self.assertEqual(self.query("SELECT COUNT(*) FROM imas_questionset WHERE license=0 AND "
                                        "otherattribution LIKE 'Synthetic attribution%'"), '4')
            self.assertTrue(seed_review.password_path(works, identity).is_file())
            self.assertIn('labeled', self.invoke('sh', TOOLS / 'seed.sh', second).stderr)
            self.assertEqual(self.query('SELECT COUNT(*) FROM imas_questions'), '6')
            current = self.query('SELECT itemorder FROM imas_courses WHERE id=' + str(result['cid']))
            # A missing file within a still-current workspace cannot hide a previously visible row.
            target = second / 'q/10.2-p01.q'
            target.rename(self.root / 'removed.q')
            self.assertIn('would hide', self.invoke('sh', TOOLS / 'seed.sh', first, second).stderr)
            self.assertEqual(self.query('SELECT itemorder FROM imas_courses WHERE id=' + str(result['cid'])), current)
            (self.root / 'removed.q').rename(target)
            self.assertEqual(json.loads(self.invoke('sh', TOOLS / 'seed.sh', first, second, ok=True).stdout), result)
            self.assertEqual(self.query("SELECT COUNT(*) FROM imas_questionset WHERE license=4 AND "
                                        "otherattribution='Section-specific credit'"), '2')
            self.cleared.pop()
            self.publish_fixture()
            self.assertIn('no explicit', self.invoke('sh', TOOLS / 'seed.sh', first, second).stderr)
            self.assertTrue(preflight.workspace(first, 'seed'))
            self.assertEqual(self.query('SELECT COUNT(*) FROM imas_questions'), '6')

    @unittest.skipUnless(ENABLED, 'use --engine and locally available PHP/MySQL images')
    def test_isolated_seed_and_repeat(self):
        self.add_review()
        work = self.selected('10.1:problems,examples,tins', 'review-10:chapter_review')
        self.launch(self.write_fixtures(work))

        def seed():
            run = self.invoke('sh', TOOLS / 'seed.sh', work, ok=True)
            return json.loads(run.stdout)

        different = self.selected('10.2:problems')
        self.write_fixtures(different)
        with patch.dict(os.environ, {'REVIEW_APP': self.app, 'ENGINE': 'podman'}):
            first = seed()
            self.assertEqual(first['questions'], 5)
            self.assertEqual(first['assignments'], {'10.1 Examples and Try It Now': 2, '10.1 Problem Set': 2,
                                                    'Chapter 10 Review': 1})
            self.assertEqual(first['keptYourEdits'], [])
            self.assertEqual(self.query('SELECT available FROM imas_courses WHERE id=' + str(first['cid'])), '0')
            self.assertEqual(self.query('SELECT COUNT(*) FROM imas_questionset WHERE license=0 AND '
                                        "otherattribution LIKE 'Synthetic attribution%' AND solutionopts=5"), '5')
            self.assertEqual((work / 'review/reviewer-password').stat().st_mode & 0o777, 0o600)
            with self.subTest('another binding must fail before writing to this course'):
                rejected = self.invoke('sh', TOOLS / 'seed.sh', different)
                self.assertIn('labeled', rejected.stderr)
                self.assertEqual(self.query('SELECT COUNT(*) FROM imas_questions'), '5')
            self.assertEqual(seed(), first)
            self.assertEqual(self.query('SELECT COUNT(*) FROM imas_questions'), '5')
            self.query("UPDATE imas_questionset SET lastmoddate=adddate+20,description='Hand edit' "
                       "WHERE description='Synthetic title 10.1-p01'")
            self.query("UPDATE imas_questionset SET lastmoddate=adddate,description='Same second' "
                       "WHERE description='Synthetic title 10.1-p02'")
            edited = work / 'q/10.1-ex01.q'
            edited.write_text(edited.read_text().replace('TITLE: Synthetic title', 'TITLE: Updated locally'))
            assignment = " WHERE name='10.1 Problem Set'"
            order = self.query('SELECT itemorder FROM imas_assessments' + assignment)
            edited_order = ','.join(reversed(order.split(',')))
            self.query(f"UPDATE imas_assessments SET ptsposs=27,showhints=0,itemorder='{edited_order}'" + assignment)
            self.assertEqual(seed()['keptYourEdits'], ['10.1-p01', '10.1-p02'])
            self.assertEqual(self.query("SELECT COUNT(*) FROM imas_questionset WHERE description='Hand edit'"), '1')
            self.assertEqual(self.query("SELECT COUNT(*) FROM imas_questionset WHERE description='Same second'"), '1')
            self.assertEqual(self.query("SELECT COUNT(*) FROM imas_questionset WHERE description='Updated locally 10.1-ex01'"), '1')
            self.assertEqual(self.query('SELECT itemorder FROM imas_assessments' + assignment), edited_order)
            self.assertEqual(self.query('SELECT ptsposs=27 AND showhints=0 FROM imas_assessments' + assignment), '1')

            # Removing an existing item is a teacher decision, not a new draft to add.
            reduced = edited_order.split(',')[0]
            self.query(f"UPDATE imas_assessments SET itemorder='{reduced}'" + assignment)
            rejected = self.invoke('sh', TOOLS / 'seed.sh', work)
            self.assertIn('HOLD', rejected.stderr)
            self.assertEqual(self.query('SELECT itemorder FROM imas_assessments' + assignment), reduced)
            self.assertEqual(self.query('SELECT ptsposs FROM imas_assessments' + assignment), '27')
            self.query(f"UPDATE imas_assessments SET itemorder='{edited_order}'" + assignment)

            # Simulate evidence revocation after all INSERT/UPDATE statements but before COMMIT.
            path = work / 'q/R-01.q'
            path.write_text(path.read_text().replace('TITLE: Synthetic title', 'TITLE: Must rollback'))
            original = preflight.receipt
            calls = []

            def revoke(*args):
                calls.append(1)
                if len(calls) == 3:
                    self.listing.unlink()
                return original(*args)

            with patch.object(preflight, 'receipt', side_effect=revoke):
                with self.assertRaisesRegex(preflight.Hold, 'eligible.json'):
                    seed_review.seed(work)
            self.assertEqual(self.query("SELECT COUNT(*) FROM imas_questionset WHERE description LIKE 'Must rollback%'"), '0')
            self.assertEqual(self.query("SELECT COUNT(*) FROM imas_questionset WHERE description='Synthetic title R-01'"), '1')


if __name__ == '__main__':
    os.umask(0o077)
    unittest.main()
