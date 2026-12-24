"""Offline synthetic teacher pilot. Run python3 -B tests/stemstudio_teacher_pilot.py."""
import contextlib
import csv
import io
import json
from pathlib import Path
import stat
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'util'))
import studio_teacher_pilot as pilot


def pair(task, manual, assisted, figures=2):
    # Four questions with a five-cell table, two short answers and a two-part item.
    observed = dict(positions_ok=9, figures_kept=figures, editable_figures=figures,
                    scores_points_ok=1, published=1, reopened=1, disputed=0, incorrect=0, unresolved=0)
    return [dict(observed, task=task, build='manual', seconds=manual, corrected_items=1,
                 items=4, positions=9, figures=figures, edits_required=figures, points=10),
            dict(observed, task=task, build='assisted', seconds=assisted, corrected_items=2)]


class Pilot(unittest.TestCase):
    def setUp(self):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.path = Path(folder.name) / 'private-local-worksheet.csv'

    def run_cli(self, *args, status=0):
        stdout, stderr = io.StringIO(), io.StringIO()
        with patch.object(sys, 'argv', ['studio_teacher_pilot.py', str(self.path), *args]), \
                contextlib.redirect_stdout(stdout), contextlib.redirect_stderr(stderr):
            try:
                code = pilot.main()
            except SystemExit as exc:
                code = exc.code
        self.assertEqual(code, status)
        for output in [stdout.getvalue(), stderr.getvalue()]:
            self.assertNotIn(str(self.path.parent), output)
            self.assertNotIn(self.path.name, output)
            self.assertNotIn('PRIVATE-INPUT', output)
        if status == 2:
            self.assertEqual(stdout.getvalue(), '')
            self.assertTrue(stderr.getvalue())
        return stdout.getvalue()

    def save(self, rows):
        with self.path.open('w', encoding='utf-8-sig', newline='') as stream:
            writer = csv.DictWriter(stream, fieldnames=pilot.HEADER)
            writer.writeheader()
            writer.writerows(rows)

    def test_template_is_private_alternating_and_non_destructive(self):
        self.run_cli('--new', '2')
        before = self.path.read_bytes()
        self.assertEqual(stat.S_IMODE(self.path.stat().st_mode) & 0o077, 0)
        with self.path.open(newline='') as stream:
            rows = list(csv.reader(stream))
        self.assertEqual([row[:2] for row in rows[1:]],
                         [['1', 'manual'], ['1', 'assisted'], ['2', 'assisted'], ['2', 'manual']])
        self.assertTrue(all(not any(row[2:]) for row in rows[1:]))
        self.run_cli('--new', '1', status=2)
        report = json.loads(self.run_cli(status=1))
        self.assertEqual(self.path.read_bytes(), before)
        self.assertEqual(report['tasks_with_gaps'], 2)
        self.assertIsNone(report['fully_checked']['net_seconds_saved'])

    def test_paired_differences_include_slower_and_tied_builds(self):
        # Deliberately shuffle the rows. Do not pair by method order, or
        # subtract the median duration of each method to compare tasks.
        a, b = pair(1, 900, 360)
        c, d = pair(2, 240, 300, figures=0)
        e, f = pair(3, 90, 90)
        self.save([a, d, f, c, b, e])
        report = json.loads(self.run_cli())
        self.assertEqual(report['fully_checked'], dict(pairs=3, manual_seconds=1230, assisted_seconds=750,
            net_seconds_saved=480, median_seconds_saved=0, percent_saved=39.02, faster=1, tied=1, slower=1))
        self.assertEqual(report['planned_complete_workloads'], dict(items=12, positions=27, figures=4, edits_required=4, points=30))
        self.assertEqual(report['builds']['manual']['corrected_items'], dict(count=3, out_of=12))
        assisted = report['builds']['assisted']
        self.assertEqual(assisted['corrected_items'], dict(count=6, out_of=12))
        self.assertEqual(assisted['editable_figures'], dict(count=4, out_of=4))
        self.assertNotIn('passes', report)
        self.assertIn('No first-upload accuracy', report['scope'])

    def test_reference_images_and_required_edits_are_separate(self):
        rows = pair(1, 300, 180) + pair(2, 600, 540)
        rows[0]['edits_required'] = 0
        rows[2]['edits_required'] = 1
        for row in rows:
            row['editable_figures'] = 0 if row['task'] == 1 else 1
        self.save(rows)
        report = json.loads(self.run_cli())
        self.assertEqual(report['fully_checked']['pairs'], 2)
        self.assertEqual(report['builds']['assisted']['editable_figures'], dict(count=1, out_of=1))
        self.assertEqual(report['builds']['assisted']['figures_kept'], dict(count=4, out_of=4))
        rows[2]['edits_required'] = 3
        self.save(rows)
        self.run_cli(status=2)

    def test_fast_incomplete_work_never_inflates_savings(self):
        rows = pair(1, 180, 195, figures=0) + pair(2, 600, 15) + pair(3, 700, 30)
        rows[3].update(positions_ok=6, figures_kept=1, editable_figures=0, scores_points_ok=0,
                       published=0, reopened=0, unresolved=2)
        # Incorrect approval counts even when caught and fixed by the teacher.
        rows[5].update(incorrect=1, disputed=1)
        self.save(rows)
        report = json.loads(self.run_cli(status=1))
        self.assertEqual(report['tasks_with_gaps'], 2)
        self.assertEqual(report['all_timed'], dict(pairs=3, manual_seconds=1480, assisted_seconds=240))
        self.assertEqual(report['fully_checked']['pairs'], 1)
        self.assertEqual(report['fully_checked']['net_seconds_saved'], -15)
        assisted = report['builds']['assisted']
        self.assertEqual(assisted['positions_ok'], dict(count=24, out_of=27))
        self.assertEqual(assisted['editable_figures'], dict(count=2, out_of=4))
        self.assertEqual(assisted['observed']['unresolved'], 2)
        for key in ['scores_points_ok', 'published', 'reopened', 'positions_ok', 'figures_kept',
                    'editable_figures', 'disputed', 'incorrect', 'unresolved']:
            self.assertEqual(assisted['tasks_with_gaps'][key], 1)

    def test_each_hold_blocks_a_pair_on_its_own(self):
        for key, value in dict(incorrect=1, disputed=1, unresolved=1, editable_figures=1, reopened=0,
                               scores_points_ok=0, positions_ok=8, seconds='', corrected_items='').items():
            with self.subTest(key=key):
                rows = pair(1, 900, 15)
                rows[0][key] = value
                self.save(rows)
                report = json.loads(self.run_cli(status=1))
                self.assertEqual(report['fully_checked']['pairs'], 0)
                self.assertIsNone(report['fully_checked']['percent_saved'])
                self.assertIsNone(report['fully_checked']['median_seconds_saved'])

    def test_missing_duration_or_partner_keeps_reported_problems(self):
        rows = pair(1, 900, '') + pair(2, 300, 50)[:1]
        rows[1].update(incorrect=1)
        self.save(rows)
        report = json.loads(self.run_cli(status=1))
        self.assertEqual(report['all_timed']['pairs'], 0)
        self.assertEqual(report['builds']['assisted']['missing']['seconds'], 2)
        self.assertEqual(report['builds']['manual']['observed']['seconds'], 1200)
        self.assertEqual(report['builds']['assisted']['observed']['incorrect'], 1)
        self.assertIsNone(report['fully_checked']['net_seconds_saved'])

    def test_workload_can_be_entered_once_but_must_be_known(self):
        rows = pair(1, 360, 240)
        rows[1]['items'] = rows[0].pop('items')
        rows[1]['points'] = rows[0]['points']
        self.save(rows)
        self.assertEqual(json.loads(self.run_cli())['fully_checked']['net_seconds_saved'], 120)
        del rows[0]['figures']
        self.save(rows)
        report = json.loads(self.run_cli(status=1))
        self.assertEqual(report['missing_workload'], {'figures': 1})
        self.assertEqual(report['all_timed']['pairs'], 1)
        self.assertIsNone(report['fully_checked']['net_seconds_saved'])

    def test_reject_duplicate_mismatched_or_impossible_rows(self):
        rows = pair(1, 100, 120)
        for change in [dict(task=3), dict(build='manual'), dict(seconds=0), dict(positions=7),
                       dict(points=9), dict(corrected_items=5), dict(positions_ok=10), dict(reopened=2),
                       dict(published=0), dict(incorrect=4, disputed=1), dict(figures_kept=1),
                       dict(unresolved=-1), dict(seconds='NaN'), dict(seconds='123456789')]:
            with self.subTest(change=change):
                self.save([rows[0], dict(rows[1], **change)])
                self.run_cli(status=2)

    def test_private_or_malformed_input_is_never_echoed(self):
        self.run_cli(status=2)
        with patch.object(Path, 'open', side_effect=ValueError('PRIVATE-INPUT')):
            self.path.touch()
            self.run_cli(status=2)
        for arg in ['0', '1001', 'PRIVATE-INPUT']:
            self.run_cli('--new', arg, status=2)
        for key in ['task', 'build', 'positions', 'seconds', 'incorrect']:
            rows = pair(1, 500, 120)
            rows[0][key] = '=PRIVATE-INPUT()/worksheet'
            self.save(rows)
            self.run_cli(status=2)
        self.save(pair(1, 500, 120))
        valid = self.path.read_bytes()
        for payload in [b'PRIVATE-INPUT\n' + valid, valid + b'PRIVATE-INPUT,\xff',
                        valid + b'"PRIVATE-INPUT', valid + b'PRIVATE-INPUT,' + b'1' * 1_000_000]:
            self.path.write_bytes(payload)
            self.run_cli(status=2)


if __name__ == '__main__':
    unittest.main()
