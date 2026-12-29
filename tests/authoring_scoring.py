"""Synthetic answer box, blind text and precision regressions against the installed offline PHP image."""
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

from authoring_pack import BOOK, TOOLS


class ScoreTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.work = Path(tmp.name)
        self.review = self.work / 'review'
        (self.work / 'q').mkdir(mode=0o700)
        (self.work / 'book.json').write_text(json.dumps(BOOK))
        self.manifest = self.work / 'manifest.tsv'

    def fixture(self, name, kind, control, prompt='<p>Synthetic field $answerbox</p>', *, v=0):
        path = self.work / 'q' / (name + '.q')
        if not path.exists():
            with self.manifest.open('a') as rows:
                rows.write(f'{name}\tA.1\tSynthetic {name}\n')
        path.write_text(f'ID: {name}\nTITLE: {name}\nTYPE: {kind}\nFIXED: Synthetic software fixture\n'
                        f'=== CONTROL\n$v = rand(0,{v})\n{control}\n=== QTEXT\n{prompt}\n=== BOOK\nSynthetic\n')
        return path

    def check(self, *args, ok=True):
        run = subprocess.run(['sh', TOOLS / 'check.sh', self.work, '--blind', '--report', *args],
                             text=True, capture_output=True)
        self.assertEqual(run.returncode == 0, ok, run.stdout + run.stderr)
        report = json.loads((self.review / 'check.json').read_text())
        self.assertEqual(report['failed'] == 0, ok)
        if ok:
            for question in report['questions'].values():
                self.assertTrue(question['tests'])
                for check in question['tests']:
                    self.assertEqual(check['blank'], 0)
                    if check['type'] == 'essay':
                        self.assertEqual(check['manual'], -2)
                    else:
                        self.assertEqual(check['keyed'], 1)
                        self.assertTrue(check['wrong'])
                        self.assertEqual(set(check['wrong']), {0})
        return report

    def test_rendered_precision_does_not_strip_measured_zeros(self):
        for label, value, setting in [('integral', '12', 'decimals = "=2"'),
                                      ('trailing', '2.1', 'decimals = "=2"'),
                                      ('grouped', '1234.1', 'decimals = "=2"'),
                                      ('significant', '2.1', 'sigfigs = "=3"'),
                                      ('small', '0.00321', 'sigfigs = "=3"')]:
            self.fixture(label, 'number', '$answer = ' + value + '\n$req' + setting)
        self.fixture('measurement', 'number', '$answer = 12\n$reqdecimals = "=2"',
                     'To two decimal places $answerbox')
        self.fixture('count', 'number', '$answer = 12\n$abstolerance = 0.5')
        self.check()
        keys = (self.review / 'keys.txt').read_text()
        for expected in ['integral|0|1|number|12.00', 'trailing|0|1|number|2.10', 'significant|0|1|number|2.10']:
            self.assertIn(expected, keys)
        self.fixture('conflict', 'number', '$answer = 12\n$reqdecimals = "=2"',
                     'Give one decimal place $answerbox')
        report = self.check('conflict', ok=False)
        self.assertIn('rejects the correctly rounded', report['questions']['conflict']['errors'][0])

    def test_actual_parts_and_hidden_elements(self):
        self.fixture('extended', 'multipart',
                     '$anstypes = array("number","number")\n$anstypes[2] = "essay"\n$answer = array(1,2,"")',
                     '<p>First $answerbox[0] Second $answerbox[1]</p><pre>if (x &lt; 3) {\n  record(x)\n}</pre>'
                     '<p>Notes $answerbox[2]</p><span hidden><strong>PRIVATE</strong></span>'
                     '<div style="display: none">PRIVATE</div><aside aria-hidden="true">PRIVATE</aside>')
        report = self.check()
        tests = report['questions']['extended']['tests']
        self.assertEqual(len(tests), 6)
        self.assertEqual([(row['part'], row['manual']) for row in tests if row['type'] == 'essay'], [(3, -2)] * 2)
        blind = (self.review / 'blind.txt').read_text()
        self.assertIn('if (x < 3) {\n  record(x)\n}', blind)
        self.assertNotIn('PRIVATE', blind)
        self.assertIn('Part 3 needs a written response', blind)
        self.fixture('missing', 'multipart', '$anstypes = array("number","essay")\n$answer = array(1,"")',
                     '<p>Only one $answerbox[0]</p>')
        self.check('missing', ok=False)

    def test_algebra_chemistry_intervals_and_sentinel_collisions(self):
        for name, kind, control in [
            ('function', 'numfunc', '$answer = "2*x+4"\n$variables = "x"'),
            ('equation', 'numfunc', '$answer = "y=2x+4"\n$variables = "x,y"\n$answerformat = "equation"'),
            ('union', 'interval', '$answer = "(-oo,-1]U[2,oo)"'),
            ('calc-union', 'calcinterval', '$answer = "(-oo,-1/2]U[2,oo)"'),
            ('formula', 'chemeqn', '$answer = "CO_2"'),
            ('reaction', 'chemeqn', '$answer = "2H_2 + O_2 -> 2H_2O"\n$answerformat = "reaction"'),
            ('word', 'string', '$answer = "UP or OUT"\n$strflags = "ignore_case=0"'),
            ('text-collision', 'string', '$answer = "zzzz"'),
            ('formula-collision', 'chemeqn', '$answer = "XeF_6"'),
            ('interval-collision', 'interval', '$answer = "[765431,765432]"'),
        ]:
            self.fixture(name, kind, control)
        report = self.check()
        self.assertEqual(report['checked'], 10)


if __name__ == '__main__':
    os.umask(0o077)
    unittest.main()
