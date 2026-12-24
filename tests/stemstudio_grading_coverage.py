"""Offline breakdown of ready tasks by grading method. Never changes acceptance."""
import argparse
from collections import Counter
import json
from pathlib import Path
import subprocess
import sys

from stemstudio_strict_acceptance import (claim, machine_response, native_conflicts,
                                         require, responses, strict_acceptance)


def grading_method(task, questions, manual):
    # A shared question may cover several independent tasks. Count only the
    # positions associated with this task, including native written overrides.
    modes = set()
    for j in task['outputs']:
        q = questions[j-1]
        for pos in claim(task, responses(q, expanded=True)):
            modes.add(pos not in manual.get(j, ()) and machine_response(q, pos))
    require(modes, 'Ready task has no responses')
    return 'mixed' if len(modes) == 2 else 'machine' if True in modes else 'teacher'


def coverage(root, **evidence):
    score = strict_acceptance(root, **evidence)
    totals = Counter(machine=0, teacher=0, mixed=0, unproven=0, not_ready=0, extras=0)
    pages = []
    for page in score['pages']:
        number = page['page']
        misses = set(page['misses'])
        counts = Counter(not_ready=len(misses), extras=page['extras'])
        if page['automatic']:
            path = root/f'{number}-primary/0/draft.json'
            questions = json.loads(path.read_text())['questions']
            tasks = json.loads((root/'reviews'/f'{number}.json').read_text())['tasks']
            issues = []
            failed, manual = native_conflicts(path, questions, issues)
            for i, task in enumerate(tasks, 1):
                if i in misses:
                    continue
                require(failed.isdisjoint(task['outputs']), 'Failed native check on ready task')
                method = 'unproven' if issues else grading_method(task, questions, manual)
                counts[method] += 1
        require(sum(counts.values()) == page['tasks'] + page['extras'], 'Incomplete page')
        pages.append(dict(page=number, **counts))
        totals.update(counts)
    ready, denominator = score['metrics']['automatic']
    require(sum(totals.values()) == denominator == ready + totals['not_ready'] + totals['extras'],
            'Inconsistent automatic readiness')
    return dict(ready=ready, denominator=denominator, breakdown=totals, pages=pages,
                diagnostic_only=score['diagnostic_only'], issues=score['issues'],
                false_approvals=score['false_approvals'], strict_pass=score['passes'])


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('root', type=Path)
    parser.add_argument('--audit-dir', type=Path, required=True)
    parser.add_argument('--lock-sha256', required=True)
    parser.add_argument('--attempt-sha256', required=True)
    try:
        report = coverage(**vars(parser.parse_args()))
    except (OSError, ValueError, KeyError, TypeError, AttributeError, IndexError,
            ArithmeticError, subprocess.SubprocessError):
        print('Invalid or incomplete evidence for grading coverage.', file=sys.stderr)
        return 2
    print(json.dumps(report, indent=2))
    return 0 if report['strict_pass'] else 1


if __name__ == '__main__':
    sys.exit(main())
