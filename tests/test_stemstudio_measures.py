"""Independent arithmetic and ambiguity tests for printed observations."""
from collections import Counter
from fractions import Fraction
import json
import os
from pathlib import Path
from random import Random
import statistics
import subprocess
import unittest

ROOT = Path(__file__).resolve().parent.parent
PHP = r"""
require 'includes/stemstudioverify.php';
$results=[];
foreach (json_decode(stream_get_contents(STDIN),true,8,JSON_THROW_ON_ERROR) as $prompt) {
    $requested=stemStudioMeasureRequest($prompt);
    $value=$requested ? (stemStudioMeasureFacts($prompt)['requested result']??null) : false;
    $results[]=$value;
}
echo json_encode($results,JSON_THROW_ON_ERROR);
"""


def evaluate(prompts):
    run = subprocess.run([os.environ.get('PHP_BIN', 'php'), '-r', PHP], cwd=ROOT,
                         input=json.dumps(prompts), capture_output=True, text=True, check=True)
    if run.stderr:
        raise AssertionError(run.stderr[:300])
    return json.loads(run.stdout)


def unique_mode(values):
    first, *rest = Counter(values).most_common(2)
    return first[0] if not rest or first[1] > rest[0][1] else None


class MeasuresTest(unittest.TestCase):
    def test_exact_values_with_repeated_readings(self):
        rng = Random(70119)
        cases = []
        for i in range(180):
            size = rng.randint(2, 50)
            values = [rng.randrange(-12, 13) for _ in range(size)]
            if i % 3 == 0:
                values[::2] = [values[0]] * len(values[::2])
            places = rng.randrange(5)
            written = [f'{x / 10**places:+.{places + (j % 2)}f}' for j, x in enumerate(values)]
            data = list(map(Fraction, written))
            for name, value in [('mean', statistics.mean(data)), ('median', statistics.median(data)),
                                ('mode', unique_mode(data)), ('range', max(data) - min(data))]:
                cases.append((f'The {size} readings are {", ".join(written)}. Find the {name}.', value))
        answers = evaluate([prompt for prompt, _ in cases])
        self.assertEqual(len(answers), len(cases))
        for (prompt, value), result in zip(cases, answers):
            self.assertIsNot(result, False, prompt)
            self.assertEqual(Fraction(result) if result is not None else None, value, prompt)

    def test_statistic_is_the_request(self):
        unrelated = [
            'What does conservation of momentum mean?',
            'Mean radius is 4,500 km. Calculate the force on a probe.',
            'Calculate average acceleration: ___ m/s²',
            'What is the average speed and average velocity?',
            'Calculate the average atomic mass from the given abundances.',
            'Find the range of the function y = x + 3.',
            'Find the range of f(x) = 1/x.',
            'Find the median of the triangle ABC.',
            'What is the range of a projectile in meters?',
            'Explain why the mode switch changes the reading.',
        ]
        self.assertEqual(evaluate(unrelated), [False] * len(unrelated))
        ambiguous = [
            'Find the mode of 0, 1, 2.',
            'Find all modes of -3, -2, -3, -2.',
            'The measurements are 2, 2, 3.5 and 4. Find the mean without the outlier.',
            'The three counts are 3 and 5. What is the median?',
            'Find the median of 10, 11. Round to the nearest integer.',
            'Find the median of 1,25, 1,50, 2,50.',
            'Two students scored 3, five players scored 2. Find the mean.',
            'The first three readings are 1, 2, 3. With a fifth reading of 5 included, find the mean.',
            'The results were 7, 8, 7. Replace 7 by 9 and find the new range.',
            'For the values 7, 7, 3, discard the highest value. Find the mean of the remaining values.',
            'The observations are 3, 7 and 4, 12. Calculate the mean.',
            'The measurements are 8 cm, 2 cm, 6 mm. Find the range.',
            'Calculate the median of these values: 1,000, 2,500, 8,000.',
            'What is the geometric mean of 1, 4, 16?',
        ]
        self.assertEqual(evaluate(ambiguous), [None] * len(ambiguous))

    def test_revised_lists_and_frequency_counts(self):
        checks = {
            'The scores were 3, 2 and 5. Replace 5 with 0 and find the new median.': '2',
            'The first three results were 1, 3, 5. With a fourth score of 11 included, find the mean.': '5',
            'For the values -1, 2, 2, remove the lowest value. Find the mean of the remaining values.': '2',
            'Two students scored 1, four students scored 5 and two students scored 9. Find the mean.': '5',
            'The three counts were 1,750, 1,625 and 2,300. Find the median.': '1750',
            'The four values are -6.00, 11, −6, and 2.5. What is the most frequent value?': '-6',
            'The heights are 1.02 m, 3.8 m, 1.05 m. Calculate the mean. Round to the nearest tenth.': '2',
            'Find the mean of -5, 2, 1. Round to 2 decimal places.': '-0.67',
            'The 3 readings are 3, 0, 2. What is the mean?': '5/3',
        }
        self.assertEqual(evaluate(list(checks)), list(checks.values()))


if __name__ == '__main__':
    unittest.main()
