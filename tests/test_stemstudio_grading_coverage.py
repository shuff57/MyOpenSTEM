"""Synthetic review mappings and original worker reports. No model calls."""
import json
import unittest

from stemstudio_grading_coverage import coverage, grading_method
import test_stemstudio_strict_acceptance as fixtures


class GradingCoverage(unittest.TestCase):
    def test_only_claimed_responses_contribute(self):
        questions = [
            dict(type='multipart', parts=[dict(type='number', number=0), dict(type='essay')]),
            dict(type='table', table=dict(rows=[['A','B'], [dict(answer='0'),dict(answer='label')],
                                                [dict(answer='1'),dict(answer='why', grading='written')]]))
        ]
        manual = {2: {(1,2)}}
        for expected, task in [
            ('machine', dict(outputs=[1], parts=[1])),
            ('teacher', dict(outputs=[1], parts=[2])),
            ('machine', dict(outputs=[2], cells=[[1,1],[2,1]])),
            ('teacher', dict(outputs=[2], cells=[[1,2],[2,2]])),
            ('mixed', dict(outputs=[2], cells=[1])),
            ('mixed', dict(outputs=[1,2]))
        ]:
            with self.subTest(task=task):
                self.assertEqual(grading_method(task, questions, manual), expected)
        with self.assertRaises(ValueError):
            grading_method(dict(outputs=[]), questions, manual)

    def test_evidence_required_and_no_credit_for_held_tasks(self):
        f = fixtures.StrictAcceptance()
        f.setUp()
        self.addCleanup(f.doCleanups)
        result = coverage(f.root, **f.evidence)
        self.assertTrue(result['strict_pass'])
        self.assertEqual(result['breakdown']['machine'], 1)
        native = json.loads(f.engine.read_text())
        native['outputs'][0]['scoredParts'] = 0
        f.engine.write_text(json.dumps(native))
        result = coverage(f.root, **f.evidence)
        self.assertEqual(result['breakdown']['not_ready'], 1)
        self.assertEqual(result['ready'], 0)
        self.assertFalse(result['strict_pass'])
        f.engine.unlink()
        result = coverage(f.root, **f.evidence)
        self.assertTrue(result['diagnostic_only'])
        self.assertEqual(result['breakdown']['unproven'], 1)
        self.assertEqual(result['breakdown']['machine'], 0)

    def test_extras_remain_in_denominator(self):
        f = fixtures.StrictAcceptance()
        f.setUp()
        self.addCleanup(f.doCleanups)
        f.prepare([fixtures.item('essay',referenceKey='Justify the choice.'),fixtures.item()],
                  [fixtures.task(1)])
        result = coverage(f.root, **f.evidence)
        self.assertEqual(result['denominator'], 2)
        self.assertEqual(result['breakdown']['teacher'], 1)
        self.assertEqual(result['breakdown']['extras'], 1)
        self.assertEqual(result['false_approvals'], 1)
        self.assertFalse(result['strict_pass'])
