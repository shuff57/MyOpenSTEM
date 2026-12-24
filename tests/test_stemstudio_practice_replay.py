"""Check that equivalent answer blanks and printed math keep the same task."""
import io
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
from contextlib import redirect_stdout

from stemstudio_practice_replay import CheckError, StudentHTML, check_first, equation, main, printed, line, check_points, read_points


class PracticeDisplayTest(unittest.TestCase):
    def test_variable_numerator(self):
        for text in [r'y = −\frac{x}{2} + 1', 'y = -(x)/(2)+1', 'y = -x/2 + 1']:
            self.assertEqual(equation(text), 'y=-1/2x+1')
        self.assertNotEqual(equation('y=(x+1)/2'), 'y=1/2x+1')

    def test_missing_output_keeps_tasks(self):
        with tempfile.TemporaryDirectory() as folder:
            key = Path(folder) / 'key.json'
            key.write_text(json.dumps({'tasks': [{'number': 1}, {'number': 2}]}))
            output = io.StringIO()
            with patch('sys.argv', ['replay', '--page', folder, str(key)]), redirect_stdout(output):
                self.assertEqual(main(), 2)
            result = json.loads(output.getvalue())
            for field in ('first', 'replay'):
                self.assertEqual(result[field]['incorrect'], 2)
                self.assertEqual(result[field]['randomized_ready'], 0)

    def test_half_unit_and_horizontal(self):
        self.assertEqual(line('y=+7'), (0, 7))
        self.assertEqual(line('y=-5'), (0, -5))
        grid = dict(xmin=-7, xmax=7, ymin=-7, ymax=7, xstep=1, ystep=1)
        check_points(read_points('0,-2;2,3.5'), *line('y=11/4x-2'), grid, True)
        with self.assertRaises(CheckError):
            check_points(read_points('0,-2;2,3'), *line('y=11/4x-2'), grid, True)
        with self.assertRaises(CheckError):
            check_points(read_points('0,-2;1,0.75'), *line('y=11/4x-2'), grid, True)
        with self.assertRaises(CheckError):
            check_points(read_points('0,1;1,1.5'), *line('y=1/2x+1'), grid, True)

    def test_plain_blocks(self):
        html = '<p>Graph the line.<br>y = -2x + 4</p><div>Place two points.</div>'
        self.assertEqual(printed(''.join(StudentHTML(html).text)),
                         ('y=-2x+4', 'Graph the line.', 'Place two points.'))
        html = '<p>Solve each equation.<br>x + 7 = 9<br>x = <input name="qn0"></p>'
        self.assertEqual(printed(''.join(StudentHTML(html).text)),
                         ('x+7=9', 'Solve each equation.', 'x ='))

    def test_first_grid_and_rubric(self):
        grid = dict(xmin=-8, xmax=8, ymin=-8, ymax=8, xstep=1, ystep=1, xlabels=1, ylabels=1)
        params = dict(grid, xnum='Every line', ynum='Every line', show_answers=False, equations='', points='', polygons='')
        task = dict(number=1, equation='y=2x+3', m=2, d=1, b=3, answer='0,3;1,5', requireIntercept=False)
        card = dict(title='Page 1 · 1.', prompt='Graph each line.\ny=2x+3', linePractice=True,
                    lineVersions=dict(requireIntercept=False),
                    diagram=dict(source='coordinate-grid', originalCrop=dict(id='source'), params=params))
        check_first(card, task, {}, grid, {'source'})
        params.update(xmin=-7, xmax=7)
        with self.assertRaisesRegex(CheckError, 'wrong-native-grid'):
            check_first(card, task, {}, grid, {'source'})
        params.update(xmin=-8, xmax=8)
        card['lineVersions']['requireIntercept'] = True
        with self.assertRaisesRegex(CheckError, 'wrong-intercept-requirement'):
            check_first(card, task, {}, grid, {'source'})

    def test_printed_variable(self):
        reference = dict(number=1, prompt='x + 7 = 9', answer='2')
        for ending in ('x = ___', r'\(x = [blank]\)', r'\(x =\) [blank]', 'x = [blank]', r'\(x = [blank]\) [blank]', 'y = ___', 'x = ___ and ___', 'x = 2'):
            card = dict(type='number', title='Page 1 · 1)', number='2',
                        prompt='Solve each equation.\nx + 7 = 9\n' + ending)
            if ending in ('x = ___', r'\(x = [blank]\)', r'\(x =\) [blank]', 'x = [blank]'):
                self.assertEqual(check_first(card, reference, {}, None, {})[0], 'x+7=9')
            else:
                with self.assertRaises(CheckError):
                    check_first(card, reference, {}, None, {})


if __name__ == '__main__':
    unittest.main()
