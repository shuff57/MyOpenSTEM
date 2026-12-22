"""Synthetic controls for the offline saved-draft comparison."""
from collections import Counter
from hashlib import sha256
import json
import os
from pathlib import Path
import shutil
from tempfile import TemporaryDirectory
import unittest

from stemstudio_recovery_replay import ROOT, ReplayError, changes, compare, drafts, prepare, run, totals


class RecoveryReplay(unittest.TestCase):
    def setUp(self):
        tmp = TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.path = self.root/'confirm-3-extra'/'14-primary'/'0'/'draft.json'
        self.path.parent.mkdir(parents=True)
        self.item = dict(identity='a', body='v1', keys={'p0': 'k'}, figure='id', editable=True, ready=False,
                         approved=False, compiles=False, scored=0, error=False, missingImage=False, unstable=False,
                         missingTableKeys=0, compileError=False, points=1)

    def test_cutoff_and_saved_drafts_only(self):
        self.path.touch()
        for other in ['confirm-30', 'confirm-4', 'invalid', 'confirm-3-x']:
            path = self.root/other/'15-primary'/('1' if other == 'confirm-3-x' else '0')/'draft.json'
            path.parent.mkdir(parents=True)
            path.touch()
        self.assertEqual(list(drafts(self.root, 3)), [self.path])
        with self.assertRaises(ReplayError):
            prepare([], self.root/'images', False)

    def test_dependency_reason_keeps_the_compile_failure(self):
        diagnostics = Counter()
        observed = self.item | dict(compileError=True, dependency=True)
        self.assertEqual(list(compare([1],[[self.item]],[[observed]],diagnostics)),[(1,1,'compile_error')])
        self.assertEqual(diagnostics['question_dependency'],1)

    def test_figure_changed_or_unavailable(self):
        content = b'original'
        figure = 'studio-' + sha256(content).hexdigest()
        self.path.write_text(json.dumps(dict(questions=[dict(parts=[dict(diagram=dict(id=figure))])])))
        png = self.path.with_name(figure+'.png')
        for i, payload in enumerate((None, b'corrupt')):
            if payload:
                png.write_bytes(payload)
            with self.assertRaisesRegex(ReplayError, 'draft #1'):
                prepare([self.path], self.root/f'images{i}', False)
        png.write_bytes(content)
        images = self.root/'valid'
        prepare([self.path], images, False)
        self.assertEqual((images/png.name).read_bytes(), content)

    def test_field_changes_are_compared_by_position(self):
        old = dict(self.item, keys={'1,1': 'a', '1,2': 'b'})
        self.assertIn('key_changed', changes(old, dict(old, keys={'1,1': 'b', '1,2': 'a'})))
        self.assertIn('field_position_lost', changes(old, dict(old, keys={'2,1': 'a', '2,2': 'b'})))
        self.assertIn('keys_lost', changes(old, dict(old, keys={'1,1': 'a', '1,2': None})))
        self.assertIn('fields_lost', changes(old, self.item))
        self.assertIn('split_with_missing_keys', changes(self.item, dict(old, keys={'p0': None, 'p1': 'b'})))
        self.assertFalse(list(changes(self.item, old)))  # a complete, held split
        self.assertIn('private_reference_changed', changes(dict(old, reference='method'), old))
        self.assertIn('private_reference_changed', changes(dict(self.item, reference='method'), old))
        self.assertFalse(list(changes(dict(self.item, reference='k'), self.item)))

    def test_no_lost_questions_or_figures(self):
        self.assertEqual(list(compare([1], [[self.item]], [[]])), [(1, 0, 'question_count')])
        with self.assertRaises(ReplayError):
            list(compare([1], [[self.item]], []))
        for reason, edit in [('question_identity', {'identity': 'b'}),
                             ('missing_student_image', {'missingImage': True}),
                             ('figure_lost_or_replaced', {'figure': 'another'}),
                             ('figure_no_longer_editable', {'editable': False}),
                             ('figure_controls_changed', {'controls': 'different'}),
                             ('render_or_scoring_error', {'error': True}),
                             ('recovery_not_idempotent', {'unstable': True})]:
            self.assertEqual(list(changes(self.item, dict(self.item, **edit))), [reason])
        illustrated = dict(self.item, partImages={'p1': ['diagram', 'controls']})
        self.assertIn('part_figure_lost_or_replaced', changes(illustrated, self.item))
        static = dict(self.item, partImages={'p1': ['diagram', None]})
        self.assertIn('part_figure_controls_changed', changes(illustrated, static))

    def test_approval_transitions(self):
        ready = dict(self.item, ready=True, compiles=True)
        diagnostics = Counter()
        self.assertFalse(list(compare([1], [[ready]], [[self.item]], diagnostics)))
        self.assertEqual(diagnostics['new_review_holds'], 1)
        self.assertIn('new_approval_review', changes(self.item, ready))
        self.assertIn('changed_approved_question', changes(ready, dict(ready, body='v2')))
        self.assertIn('teacher_approval_lost', changes(dict(ready, approved=True), ready))
        self.assertIn('approval_gate_mismatch', changes(self.item, dict(self.item, compiles=True)))
        self.assertIn('approval_blocked_in_draft', changes(ready, dict(ready, nativeReady=False)))
        self.assertIn('unapproved_passed_draft_check', changes(self.item, dict(self.item, nativeAccepted=True)))
        self.assertIn('native_scores_lost', changes(dict(self.item, scored=1), self.item))

    def test_numbered_master_requires_bijective_transfer(self):
        old = dict(self.item, labels=dict(answers={'1': 'a', '2': 'b'}))
        second = dict(self.item, keys={'p0': None}, figure=None)
        first = dict(self.item, labels=dict(number='1', tag='1'), keys={'p0': 'a'})
        last = dict(self.item, labels=dict(number='2', tag='2'), keys={'p0': 'b'})
        diagnostics = Counter()

        def issues(new):
            return list(compare([2], [[old, second]], [[first, new]], diagnostics))

        self.assertFalse(issues(last))
        self.assertEqual(diagnostics['numbered_keys_distributed'], 2)
        for edit in (dict(figure='wrong'), dict(keys={'p0': 'a'}), dict(labels=dict(number='2', tag='1')),
                     dict(labels=dict(number='1', tag='1')), dict(keys={'p0': None})):
            self.assertIn((1, 1, 'key_changed'), issues(dict(last, **edit)))
        self.assertIn((1, 2, 'new_approval_review'), issues(dict(last, ready=True, compiles=True)))

    def test_split_grid_preserves_data_and_reports_holds(self):
        source = dict(native=False, fields=3, rows=['a', 'b', 'c'], header='worked', duplicate=True,
                      examples=1, answers=['1', '2', None])
        old = dict(self.item, grid=source)
        grid = dict(native=True, header='worked', fields=2, rows=['a', 'b'], range=dict(first=2, last=3, examples=1))
        next_grid = dict(grid, fields=1, rows=['c'], range=dict(first=4, last=4, examples=1))
        first = dict(self.item, figure=None, editable=False, grid=grid, keys={'2,1': '1', '3,2': '2'},
                     points=2, identity='table1')
        last = dict(first, grid=next_grid, keys={'2,1': None}, missingTableKeys=1, compileError=True,
                    points=1, identity='table2')
        diagnostics = Counter()

        def issues(*blocks):
            return list(compare([2], [[old, self.item]], [[*blocks, self.item]], diagnostics))

        self.assertEqual(issues(first, last), [(1, 2, 'required_table_keys_missing'), (1, 2, 'compile_error')])
        self.assertEqual(diagnostics['verified_table_mappings'], 2)
        self.assertEqual(diagnostics['duplicate_drawings_retired'], 1)
        self.assertEqual((diagnostics['original_points'], diagnostics['split_points']), (1, 3))
        for bad in (dict(rows=['b']), dict(header='different'), dict(fields=99)):
            self.assertIn((1, 1, 'table_rows_mismatch'), issues(first, dict(last, grid=dict(next_grid, **bad))))
        self.assertIn((1, 1, 'table_rows_mismatch'), issues(first))
        self.assertIn((1, 2, 'table_source_rows'), issues(first, dict(last, grid=dict(next_grid, range=None))))
        self.assertIn((1, 1, 'table_key_changed'), issues(dict(first, keys={'2,1': '2', '3,2': '1'}), last))
        self.assertIn((1, 1, 'table_key_changed'), issues(first, dict(last, keys={'2,1': 'guessed'})))
        source['answers'] = None
        self.assertIn((1, 1, 'table_key_mapping_unverified'), issues(first, last))
        source['duplicate'] = False
        self.assertIn((1, 1, 'figure_lost_or_replaced'), issues(first, last))

    def test_single_card_requires_exact_rows_and_mapped_or_retained_keys(self):
        source = dict(native=False, fields=2, rows=['r1'], header='given', duplicate=False,
                      examples=0, answers=['1', '2'], master='m')
        old = dict(self.item, grid=source)
        grid = dict(native=True, rows=['r1'], header='given', fields=2, range=dict(first=1, last=1, examples=0))
        new = dict(self.item, grid=grid, keys={'1,1': '1', '1,2': '2'})
        diagnostics = Counter()

        def issues(block):
            return list(compare([1], [[old]], [[block]], diagnostics))

        self.assertFalse(issues(new))
        self.assertEqual(diagnostics['single_table_conversions'], 1)
        self.assertNotIn('table_splits', diagnostics)
        self.assertIn((1, 1, 'question_identity'), issues(dict(new, identity='different')))
        self.assertIn((1, 1, 'new_placeholder_table_key'), issues(dict(new, placeholderTableKeys=1)))
        source['answers'] = None
        self.assertIn((1, 1, 'table_key_mapping_unverified'), issues(dict(new, grid=dict(grid, master='m'))))
        held = dict(new, grid=dict(grid, master='m'), keys={'1,1': None, '1,2': None}, missingTableKeys=2,
                    compileError=True)
        self.assertEqual(issues(held), [(1, 1, 'required_table_keys_missing'), (1, 1, 'compile_error')])
        self.assertEqual(diagnostics['unmapped_table_references_retained'], 1)
        self.assertIn((1, 1, 'table_key_mapping_unverified'), issues(dict(held, grid=dict(grid, master='edited'))))

    @unittest.skipUnless(os.getenv('STEMSTUDIO_REPLAY_IMAGE') or shutil.which(os.getenv('PHP_BIN', 'php')),
                         'Set STEMSTUDIO_REPLAY_IMAGE or PHP_BIN for the native rendering probe')
    def test_native_grid_mapping_requires_distinct_rows_and_correct_headers(self):
        source = dict(type='essay', worksheetImport=True, approved=True, points=1,
                      prompt="Supply each value.\nSample | Width | Height\nA | ___ | ___\nB | ___ | ___")
        header = 'Sample | Width | Height'
        lines = ['A | 1 | 2', 'B | 3 | 4']
        keys = [[header, *lines], [header, *reversed(lines)], ['Sample | Height | Width', *lines],
                [header, *lines, lines[0]], [header, lines[1]]]
        draft = dict(questions=[dict(source, referenceKey='\n'.join(key)) for key in keys])
        self.path.write_text(json.dumps(draft))
        images = self.root/'images'
        data, _ = prepare([self.path], images, False)
        page, = run(ROOT, images, data, os.getenv('STEMSTUDIO_REPLAY_IMAGE'))
        answers = [q['grid']['answers'] for q in page]
        self.assertEqual(len(answers[0]), 4)
        self.assertEqual(answers[0], answers[1])
        self.assertEqual(answers[2:], [None, None, None])

    @unittest.skipUnless(os.getenv('STEMSTUDIO_REPLAY_IMAGE') or shutil.which(os.getenv('PHP_BIN', 'php')),
                         'Set STEMSTUDIO_REPLAY_IMAGE or PHP_BIN for the native rendering probe')
    def test_native_cells_and_private_keys(self):
        base = dict(worksheetImport=True, points=1)
        table = dict(base, type='table', prompt='Complete the table.', table=dict(rows=[
            ['Sample', 'Width', 'Height'], ['A', dict(answer='0'), dict(answer='4')], ['B', '1', '8']]))
        shared = dict(base, type='multipart', prompt='Compare.', referenceKey='Private combined text',
                      parts=[dict(type='essay', prompt='Describe.', points=.5),
                             dict(type='essay', prompt='Explain.', points=.5)])
        stamped = dict(base, type='essay', prompt='Give one reason.', referenceKey='Private key',
                       answerCheck='blind', answerSeal='a'*64)
        self.path.write_text(json.dumps(dict(questions=[table, shared, stamped])))
        for simulate in (False, True):
            images = self.root/str(simulate)
            data, counts = prepare([self.path], images, simulate)
            rows = run(ROOT, images, data, os.getenv('STEMSTUDIO_REPLAY_IMAGE'))
            self.assertFalse(list(compare(counts, rows, rows)))
            self.assertNotIn('Private', json.dumps(rows))
            self.assertEqual(len(rows[0][0]['keys']), 2)  # two blanks, no printed givens
            self.assertEqual(rows[0][1]['keys'], {'p0': None, 'p1': None})
            self.assertEqual(rows[0][2]['ready'], simulate)
            summary = totals(rows)
            self.assertEqual((summary['fields'], summary['keyed'], summary['scored']), (5, 3, 2))
            self.assertEqual((summary['nativeReady'], summary['nativeReadyDrafts']), (int(simulate), 0))

    @unittest.skipUnless(os.getenv('STEMSTUDIO_REPLAY_IMAGE') or shutil.which(os.getenv('PHP_BIN', 'php')),
                         'Set STEMSTUDIO_REPLAY_IMAGE or PHP_BIN for the native rendering probe')
    def test_check_original_siblings_before_single_question_scoring(self):
        cards = [dict(worksheetImport=True, type='string', title=f'Page 1 · {n}', points=1,
                      prompt='The structures in this diagram are numbered. Name each structure. ___',
                      blankanswer=f'Private {n}', approved=True,
                      diagram=dict(id='cell-diagram', alt='Numbered structures.')) for n in (1, 2)]
        self.path.write_text(json.dumps(dict(questions=cards)))
        second = self.path.with_name('numbered.json')
        second.write_text(json.dumps(dict(questions=[
            dict(q, prompt=q['prompt'].replace('___', f'Label {i}: ___')) for i, q in enumerate(cards, 1)])))
        images = self.root/'images'
        data, counts = prepare([self.path, second], images, False)
        rows = run(ROOT, images, data, os.getenv('STEMSTUDIO_REPLAY_IMAGE'))
        self.assertNotIn('Private', json.dumps(rows))
        self.assertTrue(all(q['compiles'] and q['scored'] == 1 for page in rows for q in page))
        self.assertEqual([[q['nativeReady'] for q in page] for page in rows], [[False, False], [True, True]])
        summary = totals(rows)
        self.assertEqual((summary['readyDrafts'], summary['nativeReadyDrafts']), (2, 1))
        self.assertEqual((summary['readyBlockedByDraft'], summary['labelContextHold']), (2, 2))
        self.assertEqual((summary['figures'], summary['staticFigures'], summary['editable']), (4, 4, 0))
        self.assertEqual(list(compare(counts, rows, rows)),
                         [(1, i, 'approval_blocked_in_draft') for i in (1, 2)])


if __name__ == '__main__':
    unittest.main()
