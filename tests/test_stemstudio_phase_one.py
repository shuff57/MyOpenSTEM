import unittest
from stemstudio_phase_one import summarize


class PhaseOne(unittest.TestCase):
    def setUp(self):
        self.rows = [dict(id=i, count=25, response_counts=[1]*25, course='math', figure_tasks=[])
                     for i in range(4)]
        self.score = dict(issues=[], passes=False, false_approvals=0, extras=0,
                          pages=[dict(page=i, tasks=25, extras=0, transcription=25, answers=25,
                                      correct=25, automatic=25) for i in range(4)])
        self.grades = dict(issues=[], breakdown=dict(unproven=0),
                           pages=[dict(page=i, machine=25) for i in range(4)])

    def report(self):
        return summarize(self.rows, self.score, self.grades)

    def test_separate_from_product(self):
        self.assertTrue(self.report()['phase_one_pass'])
        self.assertFalse(self.report()['product_pass'])

    def test_exactly_98_in_one_group_fails_even_at_99_overall(self):
        self.grades['pages'][2]['machine'] -= 1
        self.assertFalse(self.report()['phase_one_pass'])

    def test_evidence_and_errors(self):
        for key, value in [('issues', ['missing native checks']), ('false_approvals', 1), ('extras', 1)]:
            previous = self.score[key]
            self.score[key] = value
            self.assertFalse(self.report()['phase_one_pass'])
            self.score[key] = previous
        self.score['pages'][1]['answers'] -= 1
        self.assertFalse(self.report()['phase_one_pass'])

    def test_ineligible_pages_and_omissions(self):
        self.rows[1]['figure_tasks'] = [1]
        with self.assertRaises(ValueError):
            self.report()
        self.rows.pop(1)
        with self.assertRaises(ValueError):
            self.report()
