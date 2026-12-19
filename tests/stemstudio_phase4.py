"""Offline, fail-closed first-upload review of Terra-primary benchmark runs."""
import argparse
from collections import Counter
from hashlib import sha256
import json
from pathlib import Path
from statistics import median

from stemstudio_endpoint import TERRA, MODEL, SONNET
from stemstudio_direct import SOL


def digest(path):
    return sha256(path.read_bytes()).hexdigest()


def require(ok, message):
    if not ok:
        raise ValueError(message)


def manifest(root):
    lock = {}
    for line in (root/'manifest.sha256').read_text().splitlines():
        checksum, name = line.split('  ', 1)
        require(Path(name).name == name and name not in lock, 'Invalid checksum path')
        require(digest(root/name) == checksum, 'Changed input '+name)
        lock[name] = checksum
    require({'manifest.json','protocol.md'} <= lock.keys(), 'Missing protocol or manifest lock')
    rows = json.loads((root/'manifest.json').read_text())
    require(rows and len({r['id'] for r in rows}) == len({r['student'] for r in rows}) ==
            len({r['source'] for r in rows}) == len(rows), 'Repeated source or page')
    for r in rows:
        require(type(r['id']) is int and type(r['count']) is int and r['count'] > 0, 'Invalid task count')
        require(lock.get(str(r['id'])+'.pdf') == r['student'], 'Student digest mismatch')
        figures = r['figure_tasks']
        require(len(set(figures)) == len(figures) and all(type(i) is int and 1 <= i <= r['count']
                for i in figures), 'Invalid figure tasks')
    return rows


def records(path):
    return [json.loads(line) for line in path.read_text().splitlines()] if path.exists() else []


def export(root, destination):
    """Only send source-facing material to the reviewer. No readiness flags or routing logs."""
    rows = manifest(root)
    destination.mkdir(mode=0o700)
    for row in rows:
        page = row['id']
        folder = root/f'{page}-primary/0'
        draft = folder/'draft.json'
        if not draft.exists():
            continue
        questions = json.loads(draft.read_text())['questions']
        fields = 'title prompt type referenceKey number expression equation blankanswer correct correct2 correct3 wrong1 wrong2 wrong3 rubric options'.split()
        fields += 'variables tolerance units sigfigs domainmin domainmax blankalt1 blankalt2 casesensitive points bestOf tableCells'.split()
        fields += 'wave amplitude midline gradeaxes gradebounds'.split()
        fields += [f'{name}{i}' for name in ('item','match') for i in range(1,5)]
        def student(q):
            data = {k:q[k] for k in fields if k in q}
            if q.get('parts') is not None:
                data['parts'] = [student(p) for p in q['parts']]
            if q.get('table') is not None:
                # Reviewers need the givens and private keys but no approval metadata.
                def blind_cell(cell):
                    if not isinstance(cell,dict):
                        return cell
                    return {k:cell[k] for k in ('answer','accept','options','label') if k in cell}
                data['table'] = dict(rows=[[blind_cell(c) for c in r] for r in q['table']['rows']])
            if q.get('diagram'):
                key = q['diagram']['id']
                require(len(key)==71 and key.startswith('studio-') and key[7:].isalnum(), 'Unsafe figure name')
                image = folder/(key+'.png')
                require(digest(image)==key[7:], 'Changed figure')
                (destination/image.name).write_bytes(image.read_bytes())
                data['image'] = image.name
            return data
        (destination/f'{page}.pdf').write_bytes((root/f'{page}.pdf').read_bytes())
        pack = dict(draft=digest(draft), questions=[student(q) for q in questions])
        (destination/f'{page}.json').write_text(json.dumps(pack, indent=2, ensure_ascii=False))


def table_cells(q):
    """Return one-based keyed positions, excluding headers and printed givens."""
    table = q.get('table')
    rows = table.get('rows') if isinstance(table,dict) else None
    require(isinstance(rows,list) and 2<=len(rows)<=41 and isinstance(rows[0],list)
            and 1<=len(rows[0])<=12, 'Invalid graded table')
    keyed = set()
    for r, row in enumerate(rows):
        require(isinstance(row,list) and len(row)==len(rows[0]), 'Invalid table width')
        for c, cell in enumerate(row,1):
            if isinstance(cell,str):
                continue
            require(r>0 and isinstance(cell,dict) and isinstance(cell.get('answer'),str)
                    and 0<len(cell['answer'].strip())<=120, 'Invalid table answer')
            keyed.add((r,c))
    require(1<=len(keyed)<=80, 'Invalid graded cell count')
    return keyed


def claim_output(task, indices, questions, used, remaining):
    """A reviewer can claim a whole output or disjoint native responses within it.

    For one output use parts:[part,...], cells:[row,...] for all keys in
    a data row, or cells:[[row,column],...] for individual keys. All indices
    start at one. Columns include printed givens. The header is row zero.
    """
    if 'cells' not in task and 'parts' not in task:
        require(not used.intersection(indices), 'Invalid output mapping')
        used.update(indices)
        return
    require(len(indices)==1 and not ('cells' in task and 'parts' in task), 'Invalid split mapping')
    j = indices[0]
    require(j not in used or j in remaining, 'Cannot split a whole output')
    q = questions[j-1]
    if 'parts' in task:
        parts, claim = q.get('parts'), task['parts']
        require(q.get('type')=='multipart' and isinstance(parts,list) and parts
                and all(isinstance(p,dict) and p for p in parts), 'Invalid multipart output')
        require(isinstance(claim,list) and claim and all(type(p) is int for p in claim),
                'Invalid part mapping')
        available = remaining.setdefault(j,set(range(1,len(parts)+1)))
        requested = claim
    else:
        cells = task['cells']
        require(q.get('type')=='table' and isinstance(cells,list) and cells, 'Invalid table mapping')
        keyed = table_cells(q)
        available = remaining.setdefault(j,keyed.copy())
        requested = []
        for cell in cells:
            if type(cell) is int:
                row = [pos for pos in keyed if pos[0]==cell]
                require(row, 'Table row has no answers')
                requested.extend(row)
            else:
                require(isinstance(cell,list) and len(cell)==2 and all(type(k) is int for k in cell),
                        'Invalid cell coordinates')
                requested.append(tuple(cell))
    require(len(set(requested))==len(requested) and available.issuperset(requested),
            'Missing or repeated response')
    available.difference_update(requested)
    used.add(j)


def score_page(root, row):
    page, count = row['id'], row['count']
    run = root/f'{page}-primary'
    draft = run/'0/draft.json'
    review = root/'reviews'/f'{page}.json'
    receipts = records(run/'usage.jsonl')
    pending = records(run/'pending.json')
    timing = records(run/'timings.jsonl')
    require(len(timing) <= 1 and all(x['worksheet']==row['student'] for x in receipts+pending+timing),
            'Repeated upload or wrong worksheet')
    for item in receipts+pending:
        require(type(item['reserved_pico']) is int and item['reserved_pico'] >= 0, 'Invalid reservation')
        for field in ('estimate_pico','settled_pico'):
            if field in item:
                require(type(item[field]) is int and item[field] >= 0, 'Invalid cost')
    if timing:
        require(timing[0]['model']==TERRA and type(timing[0]['elapsed_ms']) is int
                and timing[0]['elapsed_ms']>0, 'Invalid timing')
    route = row.get('vision_route','openai')
    require(route in ('openai','cheaper'), 'Unknown route')
    primary = any(r['model']==TERRA and r.get('route')==route and r.get('images',0)>0
                  and r.get('status')==200 for r in receipts)
    reviewer = row.get('review_model',SONNET)
    require(reviewer in (SONNET,SOL), 'Invalid exception reviewer')
    independent = any(r['model'] in (MODEL,reviewer) and r.get('status')==200 for r in receipts)
    route_ok = primary and independent and all(
        (r['model']==MODEL or r['model']==reviewer==SONNET) and r.get('route')!='openai' or
        r['model']==reviewer==SOL and r.get('route')==route and r.get('requested_model')==SONNET
        and r.get('reasoning_effort')=='high' or
        r['model']==TERRA and r.get('reasoning_effort')=='high' and r.get('route')==route
        and r.get('requested_model')==TERRA for r in receipts)
    if route=='cheaper':
        route_ok = route_ok and reviewer==SOL and all(
            r.get('route')=='cheaper' and r.get('zdr') is False for r in receipts)
    completed = draft.exists() and bool(timing)
    questions = json.loads(draft.read_text())['questions'] if draft.exists() else []
    graded = completed and review.exists()
    tasks = []
    if graded:
        grades = json.loads(review.read_text())
        require(grades['draft']==digest(draft), 'Review no longer matches submitted draft')
        tasks = grades['tasks']
        require(len(tasks)==count, 'Incomplete task review')
    used = set()
    remaining = {}
    ambiguous = set(row.get('ambiguous_tasks',[]))
    require(all(type(i) is int and 1<=i<=count for i in ambiguous), 'Invalid ambiguous task list')
    correct = ready = false_ready = editable = preserved = justified = 0
    raw_correct = prompt_correct = answer_correct = 0
    misses = []
    for i, task in enumerate(tasks,1):
        indices = task['outputs']
        require(isinstance(indices,list) and all(type(j) is int and 1<=j<=len(questions) for j in indices)
                and len(set(indices))==len(indices), 'Invalid output mapping')
        claim_output(task,indices,questions,used,remaining)
        require(type(task['correct']) is bool and task['notes'].strip(), 'Missing verdict or evidence')
        selected = [questions[j-1] for j in indices]
        prompt = task.get('prompt_correct',task['correct'])
        answer = task.get('answer_correct',task['correct'])
        require(type(prompt) is bool and type(answer) is bool, 'Invalid review verdict')
        require(not task['correct'] or selected, 'Missing output cannot pass')
        ok = task['correct'] and prompt and answer
        if ok and 'cells' not in task:
            for q in selected:
                if q.get('type')=='table':
                    table_cells(q)
        if i in row['figure_tasks']:
            diagrams = [q['diagram'] for q in selected if q.get('diagram')]
            require(type(task['figure']) is bool and (not task['figure'] or diagrams), 'Missing figure evidence')
            for diagram in diagrams:
                key = diagram['id']
                require(len(key)==71 and key.startswith('studio-') and key[7:].isalnum()
                        and digest(run/'0'/(key+'.png'))==key[7:], 'Figure hash mismatch')
            preserved += task['figure']
            editable += task['figure'] and all(d.get('source') and isinstance(d.get('params'),dict)
                                               and d['params'] for d in diagrams)
            ok = ok and task['figure']
        raw_correct += ok
        if i in ambiguous and selected and not any(q.get('verified') or q.get('approved') for q in selected):
            # Only an actual held output can be excused. Missing tasks still count.
            justified += 1
            continue
        correct += ok
        prompt_correct += bool(selected) and prompt
        answer_correct += bool(selected) and answer
        accepted = ok and all(q.get('verified') is True and not q.get('approved') for q in selected)
        ready += accepted
        wrong_ready = not ok and any(q.get('verified') for q in selected)
        if not accepted:
            misses.append(i)
        if wrong_ready:
            false_ready += 1
    extras = [q for j,q in enumerate(questions,1) if j not in used] if graded else []
    # Split outputs cannot hide unreviewed parts or rows containing unused keys.
    for j, unclaimed in remaining.items():
        q = questions[j-1]
        n = len(unclaimed) if q['type']=='multipart' else len({r for r,c in unclaimed})
        extras.extend([q]*n)
    false_ready += sum(bool(q.get('verified')) for q in extras)
    settled = sum(r.get('settled_pico',0) for r in receipts)
    estimated = sum(r.get('estimate_pico',0) for r in receipts if 'settled_pico' not in r)
    priced = settled + estimated
    holds = sum(r['reserved_pico'] for r in receipts+pending if 'settled_pico' not in r and 'estimate_pico' not in r)
    reserved = sum(r['reserved_pico'] for r in receipts+pending)
    reconciled = route_ok and not pending and all('settled_pico' in r or 'estimate_pico' in r for r in receipts)
    return dict(page=page, tasks=count, completed=completed, reviewed=graded, correct=correct, ready=ready,
                raw_correct=raw_correct, prompt_correct=prompt_correct, answer_correct=answer_correct,
                justified_holds=justified if graded else 0,
                extras=len(extras), false_ready=false_ready, misses=misses if graded else list(range(1,count+1)),
                figures=len(row['figure_tasks']), preserved=preserved, editable=editable,
                seconds=timing[0]['elapsed_ms']/1000 if timing else None, priced_pico=priced,
                settled_pico=settled, estimated_pico=estimated, held_pico=holds,
                reserved_pico=reserved, reconciled=reconciled, calls=dict(Counter(r['model'] for r in receipts)))


def report(root):
    pages = [score_page(root,r) for r in manifest(root)]
    totals = {k:sum(p[k] for p in pages) for k in ('tasks','correct','raw_correct','prompt_correct','answer_correct',
              'ready','extras','false_ready','justified_holds',
              'figures','preserved','editable','priced_pico','reserved_pico','held_pico','settled_pico','estimated_pico','completed','reviewed')}
    task_count = totals['tasks']-totals['justified_holds']
    denominator = task_count+totals['extras']
    times = [p['seconds'] for p in pages if p['seconds'] is not None]
    def percent(n,d):
        return 100*n/d if d else None
    perfect = sum(p['tasks']>p['justified_holds'] and not p['misses'] and not p['extras'] for p in pages)
    return dict(totals, pages=pages, perfect=perfect,
                task_denominator=task_count, gate_denominator=denominator,
                task_correct_percent=percent(totals['correct'],task_count),
                task_ready_percent=percent(totals['ready'],task_count),
                correct_percent=percent(totals['correct'],denominator),
                ready_percent=percent(totals['ready'],denominator), median_seconds=median(times) if times else None,
                passes=totals['ready']*100 > 98*denominator and not totals['false_ready'] and
                all(p['reviewed'] and p['reconciled'] for p in pages))


if __name__=='__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('root', type=Path)
    parser.add_argument('--export', type=Path)
    args = parser.parse_args()
    if args.export:
        export(args.root,args.export)
    else:
        print(json.dumps(report(args.root),indent=2))
