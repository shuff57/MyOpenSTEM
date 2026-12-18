"""Separate acceptance checks for the frozen Phase 4 report and replayed edits."""
import argparse
import json
from pathlib import Path
from stemstudio_phase4 import report
from stemstudio_editable_score import evaluate


def acceptance(root):
    result = report(root)
    tasks = result['tasks'] - result['justified_holds'] + result['extras']
    replay = evaluate(root)
    prompt = answer = 0
    for page in result['pages']:
        if not page['reviewed']:
            continue
        key = str(page['page'])
        review = json.loads((root / 'reviews' / (key + '.json')).read_text())
        for row in review['tasks']:
            if not row['outputs']:
                continue
            prompt += row.get('prompt_correct', row['correct']) is True
            answer += row.get('answer_correct', row['correct']) is True
    criteria = {'transcription': (prompt, tasks), 'answers': (answer, tasks),
                'automatic': (result['ready'], tasks), 'editable': (replay['passed'], replay['expected']+replay['extras'])}
    passes = result['passes'] and all(100*n > 98*d for n, d in criteria.values())
    return dict(metrics=criteria, false_approvals=result['false_ready'], justified_holds=result['justified_holds'], passes=passes)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('root', type=Path)
    print(json.dumps(acceptance(parser.parse_args().root), indent=2))
