"""Check the PHP calculations against independent rational sample variances."""
import json
import math
import os
from pathlib import Path
from random import Random
import statistics
import subprocess
import unittest
from fractions import Fraction

ROOT = Path(__file__).resolve().parent.parent
PHP = r"""
require 'includes/stemstudioverify.php';
$out = [];
foreach (json_decode(stream_get_contents(STDIN),true,8,JSON_THROW_ON_ERROR) as $question) {
    $facts=stemStudioDeviationFacts($question);
    $out[]=$facts ? ($facts['requested result'] ?? null) : false;
}
echo json_encode($out,JSON_THROW_ON_ERROR);
"""


def evaluate(questions):
    res = subprocess.run([os.environ.get('PHP_BIN', 'php'), '-r', PHP], cwd=ROOT,
                         input=json.dumps(questions), capture_output=True, text=True, check=True)
    if res.stderr:
        raise AssertionError(res.stderr[:600])
    return json.loads(res.stdout)


def expected(values, mode, places):
    variance = (statistics.variance if mode == 'sample' else statistics.pvariance)(values)
    scale = 10 ** (places if places is not None else 8)
    scaled = variance * scale ** 2
    lower = math.isqrt(math.floor(scaled))
    if places is None:
        return Fraction(lower, scale) if lower ** 2 == scaled else None
    midpoint = Fraction(2 * lower + 1, 2) ** 2
    if midpoint == scaled:
        return None
    return Fraction(lower + (scaled > midpoint), scale)


class DeviationTest(unittest.TestCase):
    def test_conventions_translations_precision(self):
        rng = Random(365222)
        cases = []
        answers = []
        # Directly compute each unrounded variance on rational measurements.
        # The PHP implementation instead uses scaled integers and raw moments.
        for _ in range(96):
            size = rng.randrange(2, 19)
            digits = rng.randrange(5)
            v = [rng.randrange(-180, 181) for _ in range(size)]
            for offset in (0, -907):
                literals = [f'{(x + offset) / 10**digits:.{digits}f}' for x in v]
                data = [Fraction(x) for x in literals]
                for mode in ('sample', 'population'):
                    prompt = 'Find the ' + mode + ' standard deviation of ' + ', '.join(literals) + '.'
                    for places in (None, 0, 1, 2, 3, 4):
                        cases.append(prompt + ('' if places is None else f' Round to {places} decimal places.'))
                        answers.append(expected(data, mode, places))
        actual = evaluate(cases)
        self.assertEqual(len(actual), len(cases))
        for question, want, got in zip(cases, answers, actual):
            self.assertIsNot(got, False, question)
            self.assertEqual(None if got is None else Fraction(got), want, question)

    def test_limits_and_unsupported_claims(self):
        pop = 'Find the population standard deviation of '
        sample = 'Find the sample standard deviation of '
        extremes = ', '.join(['30000000', '-30000000'] * 25)
        cases = {
            pop + extremes: '30000000',
            pop + ', '.join(['30000000'] * 50): '0',
            pop + extremes + ', 0': False,
            pop + '-30000001, 30000001.': False,
            pop + '-30000000, 30000000. Round to 4 decimal places.': None,
            pop + '0, 1. Round to 0 decimal places.': None,
            pop + '0, .1. Round to the nearest tenth.': None,
            pop + '0, .099999. Round to the nearest tenth.': '0',
            pop + '0, .100001. Round to the nearest tenth.': '0.1',
            pop + '0, .000001.': '0.0000005',
            sample + '.000001, .000002, .000003.': '0.000001',
            sample + '−3 cm, +2 cm, 7 cm.': '5',
            sample + '2, 3.': None,
            sample + '2, 3. Round your answer to the nearest hundredth.': '0.71',
            sample + '1,200, 1,400, 1,600.': False,
            sample + '0,5, 1,5, 2,5.': False,
            sample + '0, .0000001, .0000002.': False,
            sample + '1 cm, 2, 3 cm.': False,
            sample + '1 cm, 2 cm, 3 cm. Use n.': False,
            'Exclude the outlier of 12 cm. ' + sample + '-2 cm, 2 cm, 12 cm, 6 cm.': '4',
            'Exclude the outlier of 12 cm. ' + sample + '-2 cm, 2 cm, 12 cm, 12 cm.': False,
            'Exclude the outlier of 12 m. ' + sample + '-2 cm, 2 cm, 12 cm, 6 cm.': False,
            'Use the population formula. ' + sample + '5, 5, 5.': False,
            'The 0 lengths are 3 cm, 6 cm, 9 cm. Calculate the sample SD.': False,
            'Use the sample formula. The readings are 1, 1, 1. Find the std. dev.': '0',
        }
        self.assertEqual(evaluate(list(cases)), list(cases.values()))


if __name__ == '__main__':
    unittest.main()
