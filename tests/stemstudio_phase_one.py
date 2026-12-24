"""Report a predeclared four-page, single-response math pilot separately.

The first two pages must be integer arithmetic, the last two one-step
equations. Freeze that order in the protocol before conversion. This score
does not qualify editable figures or replace the product acceptance result.
"""
from collections import Counter
import argparse
import json
from pathlib import Path
from stemstudio_first_pass import above_target
from stemstudio_grading_coverage import coverage
from stemstudio_phase4 import manifest, require
from stemstudio_strict_acceptance import strict_acceptance


def summarize(rows, score, grades):
    require(len(rows) == len(score['pages']) == len(grades['pages']) == 4,
            'Expected two arithmetic and two equation pages')
    groups = {'arithmetic': Counter(), 'equations': Counter()}
    metrics = ['transcription', 'answers', 'correct', 'automatic', 'machine']
    for i, (row, page, ready) in enumerate(zip(rows, score['pages'], grades['pages'])):
        require(row['id'] == page['page'] == ready['page'] and row['course'] == 'math'
                and row['count'] == page['tasks'] > 0 and not row['figure_tasks']
                and row['response_counts'] == [1] * row['count'], 'Wrong scope or missing evidence')
        counts = groups['arithmetic' if i < 2 else 'equations']
        counts['denominator'] += page['tasks'] + page['extras']
        for key in metrics[:-1]:
            counts[key] += page[key]
        counts['machine'] += ready.get('machine', 0)
    clean = (not score['issues'] and not grades['issues'] and not score['false_approvals']
             and not score['extras'] and not grades['breakdown']['unproven'])
    passed = clean and all(above_target(c[k], c['denominator']) for c in groups.values() for k in metrics)
    return dict(groups=groups, phase_one_pass=passed, product_pass=score['passes'],
                false_approvals=score['false_approvals'], extras=score['extras'], issues=score['issues'])


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('root', type=Path)
    parser.add_argument('--audit-dir', type=Path, required=True)
    parser.add_argument('--lock-sha256', required=True)
    parser.add_argument('--attempt-sha256', required=True)
    args = parser.parse_args()
    rows = manifest(args.root)
    result = summarize(rows, strict_acceptance(**vars(args)), coverage(**vars(args)))
    print(json.dumps(result, indent=2))
    return 0 if result['phase_one_pass'] else 1


if __name__ == '__main__':
    raise SystemExit(main())
