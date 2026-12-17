"""Require visual acceptance, saved parameters, reproducible PNG and actual mutation."""
import argparse
import json
import re
from pathlib import Path

from stemstudio_phase4 import manifest, records, require, score_page


def changed(d, evidence):
    return (d and d.get('source') and isinstance(d.get('params'), dict) and d['params']
            and evidence.get('source') == d['source'] and evidence.get('id') == d['id']
            and 'error' not in evidence and evidence.get('edited') != d['id']
            and re.fullmatch('studio-[0-9a-f]{64}', evidence.get('edited','')) is not None)


def evaluate(root):
    count = good = extras = 0
    failures = []
    for row in manifest(root):
        result = score_page(root, row)
        page = row['id']
        count += len(row['figure_tasks'])
        extras += result['extras']
        if not result['reviewed'] or not result['reconciled']:
            failures.append(dict(page=page, reason='unreviewed or incomplete'))
            continue
        folder = root/f'{page}-primary'
        questions = json.loads((folder/'0/draft.json').read_text())['questions']
        tasks = json.loads((root/f'reviews/{page}.json').read_text())['tasks']
        evidence = {}
        for record in records(root/f'edit-{page}.jsonl'):
            i = record['output']
            require(record['page']==folder.name and type(i) is int and 1<=i<=len(questions)
                    and i not in evidence, 'Invalid or duplicate replay')
            evidence[i] = record
        for i in row['figure_tasks']:
            task = tasks[i-1]
            outputs = task['outputs']
            if task['figure'] and outputs and all(changed(questions[j-1].get('diagram'),evidence.get(j,{}))
                                                   for j in outputs):
                good += 1
            else:
                failures.append(dict(page=page,task=i))
    total = count + extras
    return dict(expected=count,extras=extras,passed=good,failures=failures,
                percent=100*good/total if total else 0,above_target=100*good>98*total)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('root',type=Path)
    print(json.dumps(evaluate(parser.parse_args().root),indent=2))
