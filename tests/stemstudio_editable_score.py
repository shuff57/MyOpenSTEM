"""Require visual acceptance, saved parameters, reproducible PNG and actual mutation."""
import argparse
import json
import re
from pathlib import Path

from stemstudio_phase4 import digest, manifest, records, require, score_page


def changed(d, evidence):
    return (d and d.get('source') and isinstance(d.get('params'), dict) and d['params']
            and evidence.get('source') == d['source'] and evidence.get('id') == d['id']
            and 'error' not in evidence and evidence.get('edited') != d['id']
            and re.fullmatch('studio-[0-9a-f]{64}', evidence.get('edited','')) is not None)


def confirmed_change(diagram, evidence, draft_hash, original_dir, audit_dir):
    """Supplementary replay proof. No source crop, stale receipt or metadata-only PNG change."""
    if (not isinstance(diagram,dict) or not isinstance(diagram.get('id'),str) or
            not re.fullmatch('studio-[0-9a-f]{64}',diagram['id']) or
            not isinstance(evidence.get('edited'),str) or not changed(diagram,evidence) or
            evidence.get('draft')!=draft_hash or
            diagram['source'] not in ('geometry-diagram','coordinate-grid','lab-apparatus','triangle')):
        return False
    if diagram['source']=='geometry-diagram':
        try:
            geometry = json.loads(diagram['params'].get('diagram',''))
        except (TypeError,ValueError):
            return False
        if not isinstance(geometry,dict) or not (geometry.get('labels') or geometry.get('nodes')):
            return False
    edited = audit_dir/(evidence['edited']+'.png')
    if not edited.is_file() or 'studio-'+digest(edited)!=evidence['edited']:
        return False
    # Pillow is only needed for this optional check. It compares decoded
    # pixels, so a new PNG container alone is not evidence of an edit.
    from PIL import Image
    try:
        with Image.open(original_dir/(diagram['id']+'.png')) as a, Image.open(edited) as b:
            if any(img.format!='PNG' or img.width*img.height>16000000 for img in (a,b)):
                return False
            # Premultiply alpha so a different color on a fully transparent
            # pixel cannot by itself turn a crop into a successful replay.
            a.load()
            b.load()
            def pixels(image):
                return image.convert('RGBA').convert('RGBa').tobytes()
            return a.size!=b.size or pixels(a)!=pixels(b)
    except (OSError,ValueError,Image.DecompressionBombError):
        return False


def evaluate(root, audit_dir=None):
    if audit_dir is not None:
        require(audit_dir.is_dir() and audit_dir.resolve()!=root.resolve(), 'Supply a separate replay directory')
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
        draft = folder/'0/draft.json'
        questions = json.loads(draft.read_text())['questions']
        tasks = json.loads((root/f'reviews/{page}.json').read_text())['tasks']
        evidence = {}
        for record in records((audit_dir or root)/f'edit-{page}.jsonl'):
            i = record['output']
            require(record['page']==folder.name and type(i) is int and 1<=i<=len(questions)
                    and i not in evidence, 'Invalid or duplicate replay')
            evidence[i] = record
        verified = {}
        if audit_dir is not None:
            draft_hash = digest(draft)
            for j in {j for i in row['figure_tasks'] for j in tasks[i-1]['outputs']}:
                verified[j] = confirmed_change(questions[j-1].get('diagram'),evidence.get(j,{}),
                                               draft_hash,draft.parent,audit_dir)
        for i in row['figure_tasks']:
            task = tasks[i-1]
            outputs = task['outputs']
            if task['figure'] and outputs and all(
                    verified.get(j,False) if audit_dir is not None else
                    changed(questions[j-1].get('diagram'),evidence.get(j,{})) for j in outputs):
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
