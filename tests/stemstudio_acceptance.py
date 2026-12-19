"""Separate acceptance checks for the frozen Phase 4 report and replayed edits."""
import argparse
import json
from pathlib import Path
from stemstudio_phase4 import report
from stemstudio_editable_score import evaluate


def acceptance(root):
    result = report(root)
    tasks = result['gate_denominator']
    replay = evaluate(root)
    # Keep the same excluded holds and extra penalties for all task metrics.
    criteria = {'transcription': (result['prompt_correct'], tasks), 'answers': (result['answer_correct'], tasks),
                'automatic': (result['ready'], tasks), 'editable': (replay['passed'], replay['expected']+replay['extras'])}
    passes = result['passes'] and all(100*n > 98*d for n, d in criteria.values())
    return dict(metrics=criteria, false_approvals=result['false_ready'], justified_holds=result['justified_holds'], passes=passes)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('root', type=Path)
    print(json.dumps(acceptance(parser.parse_args().root), indent=2))
