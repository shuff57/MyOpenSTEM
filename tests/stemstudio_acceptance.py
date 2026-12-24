"""Separate acceptance checks for the frozen Phase 4 report and replayed edits."""
import argparse
import json
from pathlib import Path
from stemstudio_phase4 import manifest, report
from stemstudio_editable_score import evaluate


def missing_part_keys(question, task):
    """Do not infer an individual answer from a shared multipart reference."""
    if question.get('type')!='multipart':
        return []
    parts = question.get('parts')
    if not isinstance(parts,list) or not parts:
        return [0]
    fields = {'essay':'referenceKey','number':'number','string':'blankanswer','numfunc':'expression',
              'chemeqn':'equation','choices':'correct','multans':'correct','matching':'match1','trig':'wave'}
    missing = []
    for i in task.get('parts',range(1,len(parts)+1)):
        part = parts[i-1]
        kind = part.get('type') if isinstance(part,dict) else None
        value = part.get(fields[kind]) if kind in fields else None
        if kind=='number' and type(value) in (int,float):
            continue  # Zero is a real key.
        if not isinstance(value,str) or not value.strip():
            missing.append(i)
        elif (kind=='essay' and len(parts)>1 and len(value.strip().splitlines())>1 and
              value.strip()==str(question.get('referenceKey','')).strip()):
            missing.append(i)
    return missing


def indistinguishable_labels(questions):
    """Find visually identical diagram blanks. Titles and alt text can differ
    while a sighted learner sees the exact same unmarked image and prompt.
    Return row numbers only, never private answers or image identifiers.
    """
    groups = {}
    for index, question in enumerate(questions, 1):
        image = (question.get('diagram') or {}).get('id')
        text = ' '.join(question.get('prompt', '').split())
        if (not image or question.get('type') not in ('essay', 'string') or
                question.get('pin') or question.get('parts') or question.get('variants') or
                'label' not in text.lower() or not ('___' in text or '[blank]' in text)):
            continue
        groups.setdefault((image, text), []).append(index)
    return [indices for indices in groups.values() if len(indices)>1]


def supplementary(root, result, audit_dir=None):
    """Apply additional evidence checks without changing the frozen report."""
    answers, ready = result['answer_correct'], result['ready']
    flags = []
    visible = []
    ambiguous = {r['id']:set(r.get('ambiguous_tasks',[])) for r in manifest(root)}
    for page in result['pages']:
        if not page['reviewed']:
            continue
        key = page['page']
        questions = json.loads((root/f'{key}-primary/0/draft.json').read_text())['questions']
        tasks = json.loads((root/f'reviews/{key}.json').read_text())['tasks']
        for indices in indistinguishable_labels(questions):
            visible.append(dict(page=key, outputs=indices,
                                verified=[j for j in indices if questions[j-1].get('verified')]))
        for i, task in enumerate(tasks,1):
            selected = [questions[j-1] for j in task['outputs']]
            if (i in ambiguous[key] and selected and
                    not any(q.get('verified') or q.get('approved') for q in selected)):
                continue
            missing = {j:parts for j in task['outputs'] if (parts:=missing_part_keys(questions[j-1],task))}
            if not missing:
                continue
            # A task mapped to several missing parts loses credit only once.
            was_ready = i not in page['misses']
            answers -= task.get('answer_correct',task['correct'])
            ready -= was_ready
            flags.append(dict(page=key,task=i,missing_part_keys=missing,was_ready=was_ready))
    denominator = result['gate_denominator']
    replay = evaluate(root,audit_dir) if audit_dir is not None else None
    return dict(answers_after_multipart_check=(answers,denominator),
                ready_after_multipart_check=(ready,denominator),multipart_flags=flags,
                indistinguishable_label_groups=visible, draft_bound_editable=replay)


def acceptance(root, *, include_supplementary=False, audit_dir=None):
    result = report(root)
    tasks = result['gate_denominator']
    replay = evaluate(root)
    # Keep the same excluded holds and extra penalties for all task metrics.
    criteria = {'transcription': (result['prompt_correct'], tasks), 'answers': (result['answer_correct'], tasks),
                'automatic': (result['ready'], tasks), 'editable': (replay['passed'], replay['expected']+replay['extras'])}
    passes = result['passes'] and all(100*n > 98*d for n, d in criteria.values())
    output = dict(metrics=criteria, false_approvals=result['false_ready'], justified_holds=result['justified_holds'], passes=passes)
    if include_supplementary or audit_dir is not None:
        output['supplementary'] = supplementary(root,result,audit_dir)
    return output


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('root', type=Path)
    parser.add_argument('--supplementary',action='store_true',help='Audit individual keys and visible labels without changing frozen metrics')
    parser.add_argument('--audit-dir',type=Path,help='Also verify the separate PHP replay receipts and edited PNGs (Pillow)')
    args = parser.parse_args()
    print(json.dumps(acceptance(args.root,include_supplementary=args.supplementary,audit_dir=args.audit_dir), indent=2))
