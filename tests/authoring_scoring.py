"""Synthetic answer box, blind text and precision regressions against the installed offline PHP image."""
import json
import os
from pathlib import Path
import subprocess
import sys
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

    def compare(self, body, status):
        answers = self.work / 'reply.txt'
        answers.write_text(body, encoding='utf-8')
        result = subprocess.run([sys.executable, TOOLS / 'compare.py', self.work, answers],
                                text=True, capture_output=True)
        self.assertEqual(result.returncode, status, result.stdout + result.stderr)
        return result.stdout + result.stderr

    def test_reader_packet_scope_failure_and_precision(self):
        one = self.fixture('alpha', 'number', '$answer = 12\n$reqdecimals = "=2"')
        self.fixture('beta', 'string', '$answer = "CO or AB|CD"\n$strflags = "ignore_case=0"')
        self.fixture('gamma', 'numfunc', '$answer = "2*x+4"\n$variables = "x"')
        self.check()
        packet = (self.review / 'blind.txt').read_text().splitlines()[0] + '\n'
        self.assertRegex(packet.strip(), r'^Packet: [0-9a-f]{64}$')
        answers = 'alpha|0|1|12.00\nbeta|0|1|AB|CD\ngamma|0|1|2(x+2)\n'
        self.assertIn('3 of 3 agree', self.compare(packet + answers, 0))
        self.assertIn('1 of 3 agree', self.compare(packet + answers.replace('12.00', '12').replace('AB|CD', 'co'), 1))
        self.assertIn('Packet', self.compare(answers, 2))
        self.assertIn('duplicate', self.compare(packet + answers + answers, 2))
        self.assertIn('unexpected', self.compare(packet + answers + 'unknown|0|1|test\n', 1))
        self.assertIn('not answered', self.compare(packet + answers.replace('AB|CD', ''), 1))
        self.check('alpha')
        self.assertIn('Packet', self.compare(packet + answers, 2))
        scoped = (self.review / 'blind.txt').read_text().splitlines()[0] + '\nalpha|0|1|12.00\n'
        self.assertIn('1 of 1 agree', self.compare(scoped, 0))
        for name in ('keys.txt', 'blind.txt'):
            path = self.review / name
            data = path.read_bytes()
            path.write_bytes(b'')
            self.assertIn('does not match', self.compare(scoped, 2))
            path.write_bytes(data)
        previous = one.read_text()
        one.write_text(previous.replace('=== QTEXT', '=== MISSPELLED'))
        self.assertIn('stale', self.compare(scoped, 2))
        self.check('alpha', ok=False)
        one.write_text(previous)
        self.assertIn('no successful current', self.compare(scoped, 2))

    def test_teacher_only_and_legacy_empty_keys(self):
        self.fixture('manual', 'essay', '$answer = ""')
        self.check()
        packet = (self.review / 'blind.txt').read_text().splitlines()[0] + '\n'
        self.assertIn('Teacher-only', self.compare(packet, 3))
        (self.review / 'packet.json').unlink()
        self.assertIn('missing private packet', self.compare(packet, 2))
        (self.review / 'blind.txt').unlink()
        self.assertIn('empty key', self.compare('', 2))
        (self.review / 'keys.txt').write_text('legacy|0|1|string|UP\nlegacy|0|2|number|10000\n')
        self.assertIn('0 of 2 agree', self.compare('legacy|0|1|up\nlegacy|0|2|10001\n', 1))
        self.assertIn('2 of 2 agree', self.compare('legacy|0|1|UP\nlegacy|0|2|10,000\n', 0))

    def test_key_only_change_invalidates_opaque_reader_id(self):
        field = self.fixture('alpha', 'number', '$answer = 4\n$abstolerance = 0.1')
        self.check()
        blind = self.review / 'blind.txt'
        original = blind.read_text()
        self.check()
        self.assertEqual(blind.read_text(), original)
        field.write_text(field.read_text().replace('answer = 4', 'answer = 5'))
        self.check()
        self.assertNotEqual(blind.read_text().splitlines()[0], original.splitlines()[0])
        self.assertEqual(blind.read_text().splitlines()[1:], original.splitlines()[1:])
        self.assertIn('Packet', self.compare(original.splitlines()[0] + '\nalpha|0|1|5\n', 2))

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
                     '<div style="display: none">PRIVATE</div><aside aria-hidden="true">PRIVATE</aside>'
                     '<span style="DISPLAY: /* comment */ none !important">PRIVATE</span>')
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
            ('text-collision', 'string', '$answer = "zzzz or synthetic mismatch 29"'),
            ('formula-collision', 'chemeqn', '$answer = "XeF_6"'),
            ('interval-collision', 'interval', '$answer = "[765431,765432]"'),
        ]:
            self.fixture(name, kind, control)
        report = self.check()
        self.assertEqual(report['checked'], 10)

    def test_equivalent_expression_and_open_closed_endpoints(self):
        path = self.fixture('fields', 'multipart',
                            '$anstypes = array("numfunc","interval","calcinterval")\n'
                            '$variables[0] = "x"\n$answer[0] = "2*x+4"\n'
                            '$answer[1] = "(-oo,-1]U[2,oo)"\n$answer[2] = "(-oo,-1/2]U[2,oo)"\n'
                            '$abstolerance = array(0.00000001,0,0.00000001)\n'
                            '$readerlabel = array("Expression in x","Domain","Solution set")',
                            '<p>Expression in x $answerbox[0]</p><p>Domain in interval notation $answerbox[1]</p>'
                            '<p>Solution set in interval notation $answerbox[2]</p>')
        path.write_text(path.read_text().replace('=== BOOK', '=== SOLUTION\n'
                        '<p>Release marker. Both finite endpoints are included.</p>\n=== BOOK'))
        report = self.check()
        self.assertEqual(len(report['questions']['fields']['tests']), 6)
        student = (self.review / 'blind.txt').read_text()
        self.assertNotIn('Release marker', student)
        self.assertIn('Solution set in interval notation', student)
        packet = student.splitlines()[0] + '\n'
        def responses(formula, domain, interval):
            return packet + f'fields|0|1|{formula}\nfields|0|2|{domain}\nfields|0|3|{interval}\n'
        self.assertIn('3 of 3 agree', self.compare(responses('2*(x+2)', '(-oo,-1]U[2,oo)', '(-oo,-2/4]U[2,oo)'), 0))
        self.assertIn('3 of 3 agree', self.compare(responses('4+2*x', '(-oo,-1]U[2,oo)', '(-oo,-0.5]U[2,oo)'), 0))
        self.assertIn('0 of 3 agree', self.compare(responses('2*(x-2)', '(-oo,-1)U[2,oo)', '(-oo,-1/2]U(2,oo)'), 1))
        self.assertIn('0 of 3 agree', self.compare(responses('3*x+4', '(-oo,-1]U(2,oo)', '(-oo,-1/2)U[2,oo)'), 1))


if __name__ == '__main__':
    os.umask(0o077)
    unittest.main()
