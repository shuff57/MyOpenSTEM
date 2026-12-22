"""Offline first-upload gate for a Phase 4 directory. No conversions or edits.

Freeze per-task response_counts in manifest.json before upload (default one
per task). Keep its SHA-256 or the SHA-256 of manifest.sha256 independently.
Immediately after the first attempt, retain this fingerprint outside the run:

  python3 -B tests/stemstudio_strict_acceptance.py RUN --fingerprint

Export a private comparison copy with --export NEW_FOLDER. Retain the
SHA-256 of each exported page JSON as packet_sha256 in its review. Use
the Phase 4 review mapping and stemstudio_editable_replay.php
--audit-dir AUDIT. For a split task, list figure_outputs when only some
outputs need the drawing. For every mapped task record the boolean
accepts_correct after trying legitimate responses and equivalent spellings.
For a multipart illustration compare figure_scope with the printed task.
An owner of zero means shared. A positive owner names the one-based part
that must be included in the task's claim. Pins locate student inputs.
For each machine-graded task, also record rejects_wrong after trying blank,
incorrect and swapped answers. Missing evidence is diagnostic only. Check the visible
problem and all of its response fields as part of the source comparison.

  python3 -B tests/stemstudio_strict_acceptance.py RUN --audit-dir AUDIT \
      --manifest-sha256 MANIFEST_DIGEST --attempt-sha256 FIRST_FINGERPRINT

Without retained evidence this reports diagnostic counts only. Exits 0 on a
qualifying pass, 1 on deficiencies and 2 on invalid evidence. A fingerprint
cannot prove unseen sources, detect changes made before capture or validate
an expired signing secret. Use independent custody and the original worker.
Requires Pillow for edit comparisons and Node for the app's label checks.
"""
import argparse
from collections import Counter
from decimal import Decimal, ROUND_HALF_UP
from hashlib import sha256
import json
import math
from pathlib import Path
import re
import subprocess
import sys

from stemstudio_acceptance import indistinguishable_labels, missing_part_keys
from stemstudio_editable_score import confirmed_change
from stemstudio_first_evidence import attempt_fingerprint, attempt_issues, blind_packet, export, figure_scope
from stemstudio_first_pass import above_target
from stemstudio_phase4 import digest, manifest, records, require, score_page


def text(value):
    return isinstance(value, str) and bool(value.strip())


def number(value):
    if type(value) not in (int, float, str):
        return False
    raw = str(value).strip().replace('−', '-')
    if not re.fullmatch(r'[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?', raw):
        return False
    try:
        return math.isfinite(float(raw))
    except (ValueError, OverflowError):
        return False


# Review-only sentinels used by worksheetfieldkeys.php and worksheetcellgrading.php.
# "Unknown" can still be an intentional choice in a printed dropdown.
PLACEHOLDER = re.compile(
    r'\?+|_{2,}|\[blank\]|\[\]|\[\[\]\]|\{\}|null|(?:answer\s*:\s*)?(?:review|unknown|undetermined|'
    r'unreadable|uncertain|unclear|illegible|ambiguous|unavailable|unresolved|missing|no answer|'
    r'not (?:enough information|visible|legible|clear|given|provided|readable|shown)|'
    r"(?:cannot|can't|unable to) (?:determine|tell|see|read|identify)|"
    r'cannot be (?:determined|read|identified)|insufficient (?:data|information))[.?!]*', re.I)


def integer(value, low, high):
    raw = str(value).strip()
    return bool(re.fullmatch(r'[+-]?(?:[1-9]\d{0,3}|0)', raw)) and low <= int(raw) <= high


def choice(value):
    """The worker serializes numeric option text, including zero."""
    return str(value) if type(value) in (int,float) and number(value) else value


def keyed(part, expanded=False):
    """Only credit fields available in the corresponding review packet."""
    kind = part.get('type')
    if kind == 'number':
        return number(part.get('number'))
    if kind == 'trig':
        return (part.get('wave') in ('sin', 'cos') and integer(part.get('amplitude'),1,5)
                and integer(part.get('midline'),-5,5))
    if kind in ('choices', 'multans'):
        # The legacy packet omits options 4-6 from each group.
        options = {k:choice(v) for k,v in part.items() if re.fullmatch(r'(correct|wrong)\d*', k) and v != ''}
        if not all(text(v) and len(v.strip()) <= 250 for v in options.values()):
            return False
        good = {k for k in options if k.startswith('correct')}
        bad = set(options)-good
        limit = 6 if expanded and kind == 'multans' else 3
        return (good <= {'correct'} | {f'correct{i}' for i in range(2,limit+1)} and
                (len(good) >= 2 if kind == 'multans' else len(good) == 1)
                and (kind == 'multans' or 'correct' in good)
                and bool(bad) and bad <= {f'wrong{i}' for i in range(1,limit+1)}
                and len({v.strip() for v in options.values()}) == len(options))
    if kind == 'matching':
        pairs = [(choice(part.get('item'+str(i))),choice(part.get('match'+str(i)))) for i in range(1,5)]
        pairs = [(a,b) for a,b in pairs if a or b]
        return (len(pairs) >= 2 and all(text(v) and len(v.strip()) <= 250 for pair in pairs for v in pair) and
                all(len(set(v.strip() for v in side)) == len(pairs) for side in zip(*pairs)))
    field = {'essay':'referenceKey', 'numfunc':'expression', 'string':'blankanswer', 'chemeqn':'equation'}.get(kind)
    value = part.get(field)
    if not field or not text(value) or PLACEHOLDER.fullmatch(value.strip()) or 'tableCells' in part:
        return False
    return not (kind == 'essay' and re.match(r'^\s*\[\s*\{', value))


def cell_key(cell):
    value = cell.get('answer')
    if not text(value) or len(value.strip()) > 120:
        return False
    if 'options' in cell:
        opts = cell['options']
        return (isinstance(opts, list) and 2 <= len(opts) <= 6 and all(map(text, opts))
                and value in opts and len(set(opts)) == len(opts))
    if cell.get('grading') == 'text':
        return True
    if cell.get('grading') == 'number':
        return number(value) and nonnegative(cell.get('tolerance'))
    return not PLACEHOLDER.fullmatch(value.strip())


def control_count(q):
    if q.get('type') == 'matching':
        return max(1,sum(any(text(choice(q.get(s+str(i)))) for s in ('item','match')) for i in range(1,5)))
    if q.get('type') == 'trig':
        return 1 + 2*sum(q.get(k) is True or str(q.get(k)).strip() == '1'
                         for k in ('gradeaxes','gradebounds'))
    return 1


def responses(q, expanded=False):
    """Addresses are local to one output. Printed givens are never responses."""
    if q.get('type') == 'table':
        return {(r, c):cell_key(cell) for r, row in enumerate(q['table']['rows']) if r
                for c, cell in enumerate(row, 1) if isinstance(cell, dict)}
    if q.get('type') == 'multipart':
        missing = set(missing_part_keys(q, {}))
        return {i:(i not in missing or part.get('type') in ('matching','multans','choices')) and keyed(part,expanded)
                for i, part in enumerate(q.get('parts') or [], 1)}
    return dict.fromkeys(range(1,control_count(q)+1), keyed(q,expanded))


def machine_response(q, address):
    if q.get('type') == 'table':
        r,c = address
        return q['table']['rows'][r][c-1].get('grading') != 'written'
    if q.get('type') == 'multipart':
        q = q['parts'][address-1]
    return q.get('type') != 'essay'


def claim(task, fields):
    if 'parts' in task:
        addresses = task['parts']
    elif 'cells' in task:
        addresses = []
        for cell in task['cells']:
            if type(cell) is int:
                row = [pos for pos in fields if pos[0] == cell]
                require(row, 'No response in claimed row')
                addresses.extend(row)
            else:
                addresses.append(tuple(cell))
    else:
        return set(fields)
    require(addresses and len(set(addresses)) == len(addresses) and set(addresses) <= fields.keys(),
            'Invalid response claim')
    return set(addresses)


def review_conflicts(questions):
    conflicts = {index for group in indistinguishable_labels(questions) for index in group}
    # Mirror the whole-draft check. Titles are private and cannot distinguish
    # two otherwise identical requests to identify a numbered structure.
    script = """
import {readFileSync} from 'node:fs';
import {labelContextProblems} from './javascript/stemstudio-label-context.js';
import {worksheetQuestion} from './javascript/stemstudio-worksheet-review.js';
const rows = JSON.parse(readFileSync(0,'utf8'));
const labels = labelContextProblems(rows);
const reports = rows.map((q,i) => {
    const report = worksheetQuestion(q,i,{labelIssue:labels.get(i)});
    return report.issues.map(issue=>issue.kind);
});
process.stdout.write(JSON.stringify(reports));
"""
    # Use the same module rules for the inline script and its .js imports.
    # The child's output can include private content. Only expose its status.
    call = subprocess.run(['node', '--experimental-default-type=module', '--input-type=module', '-e', script],
                          cwd=Path(__file__).resolve().parents[1], input=json.dumps(questions).encode('utf-8'),
                          capture_output=True, timeout=20)
    if call.returncode:
        kind = 'signal' if call.returncode < 0 else 'exit'
        raise ValueError(f'Student label check failed (Node {kind} {abs(call.returncode)})')
    try:
        reports = json.loads(call.stdout)
    except (ValueError, RecursionError):
        raise ValueError('Unreadable student label report') from None
    require(isinstance(reports, list) and len(reports) == len(questions)
            and all(isinstance(row, list) and all(isinstance(flag, str) for flag in row)
                    for row in reports), 'Incomplete student label report')
    conflicts.update(i for i, flags in enumerate(reports,1)
                     if {'figure','prompt','description','structure'}.intersection(flags))
    invalid = {i for i, flags in enumerate(reports,1)
               if {'number','options','tolerance'}.intersection(flags)}
    for j, q in enumerate(questions, 1):
        positions = set()
        parts = q.get('parts') or [q]
        for part in parts:
            if 'pin' not in part:
                continue
            pin = part['pin']
            raw = (pin.get('x'), pin.get('y'))
            if not all(number(x) and 0 <= float(str(x).replace('−','-')) <= 100 for x in raw):
                conflicts.add(j)
                continue
            pos = tuple(Decimal(str(x).replace('−','-')).quantize(Decimal('.01'),rounding=ROUND_HALF_UP) for x in raw)
            if (not q.get('diagram') or part.get('type') not in ('number','string','numfunc') or pos in positions
                    or ('width' in pin and (not number(pin['width']) or not 12 <= float(str(pin['width']).replace('−','-')) <= 60))):
                conflicts.add(j)
            positions.add(pos)
        if positions and len(positions) != len(parts) and (q.get('diagram') or {}).get('allowPartialPins') is not True:
            conflicts.add(j)
    return conflicts,invalid


def native_conflicts(draft, questions, issues):
    """An original worker report is required for a release-quality run."""
    source = draft.with_name('native.json')
    if not source.exists():
        issues.append('missing first-pass native checks')
        return set(),{}
    report = json.loads(source.read_text())
    require(report.get('version') == 1 and report.get('draft') == digest(draft) and
            isinstance(report.get('outputs'),list) and len(report['outputs']) == len(questions),
            'Native checks do not match the worker draft')
    failed, manual = set(), {}
    for i,(q,check) in enumerate(zip(questions,report['outputs']),1):
        if not q.get('verified'):
            # Invalid credit prevents approval before the worker gets to
            # rendering. A failed check is still a scored failure, even if
            # the normalizer has already withdrawn the verification flag.
            if check == dict(status='failed'):
                failed.add(i)
                continue
            require(check == dict(status='held'), 'Unexpected native approval')
            continue
        # The scorer counts one weighted group for a matching question even
        # though that group contains several independently editable controls.
        parts = q['parts'] if q.get('type')=='multipart' else [q]
        tested = sum(p.get('type') in ('string','number','numfunc','chemeqn','choices','multans','matching')
                     for p in parts)
        if q.get('type')=='table' and check.get('status')=='ready':
            cells=responses(q)
            places=check['manualCells']
            require(isinstance(places,list) and
                    all(isinstance(p,list) and len(p)==2 and all(type(k) is int for k in p) for p in places),
                    'Invalid list of written cells')
            manual[i]={tuple(p) for p in places}
            require(len(places)==len(manual[i]) and manual[i]<=cells.keys(),'Invalid written cells')
            tested=len(cells)-len(places)
        valid = (check.get('status') == 'ready' and check.get('seeds') == [7,99,4242]
                 and integer(q.get('points'),1,9998) and check.get('points') == int(q['points'])
                 and type(check.get('scoredParts')) is int and check['scoredParts'] == tested)
        if not valid:
            failed.add(i)
    return failed,manual


def nonnegative(value):
    return number(value) and float(str(value).strip().replace('−','-')) >= 0


def valid_grading(q):
    if not integer(q.get('points'),1,9998):
        return False
    if 'bestOf' in q and (q.get('type') != 'multipart' or not integer(q['bestOf'],1,len(q['parts'])-1)):
        return False
    amounts = []
    for part in q.get('parts') or [q]:
        if 'points' in part and part is not q and 'bestOf' not in q:
            if not number(part['points']):
                return False
            value = float(str(part['points']).replace('−','-'))
            if not 0 < value <= 9998 or round(value,2) != value:
                return False
            amounts.append(round(value*100))
        if part.get('tolerance','') != '' and not nonnegative(part['tolerance']):
            return False
        if part.get('sigfigs','') != '' and not integer(part['sigfigs'],1,12):
            return False
        if part.get('units') and not re.fullmatch(r'[a-zA-Z][a-zA-Z0-9 ^*/.\-]{0,59}',part['units'].strip()):
            return False
    if q['type']=='multipart':
        if any(part.get('type')=='trig' for part in q['parts']):
            return False
        if 'bestOf' not in q:
            return len(amounts)==len(q['parts']) and sum(amounts)==int(q['points'])*100
    return True


def automatic(q):
    if not (q.get('verified') is True and q.get('answerVerified') is True
            and q.get('worksheetImport') is True and q.get('approved', False) is False
            and not q.get('sourcePointsReview') and text(q.get('verification'))):
        return False
    if q.get('sourceWarning') or 'sourceCheck' in q:
        proof = q.get('sourceCheck') or {}
        if proof.get('version') != 1 or not re.fullmatch('[a-f0-9]{64}', proof.get('pageHash', '')):
            return False
    if q.get('responseLayout'):
        # Imported writing-space proposals always require placement review.
        parts = q.get('parts') or [q]
        layout = q['responseLayout'].get('fields') if isinstance(q['responseLayout'],dict) else None
        if (not isinstance(layout,list) or len(parts) != len(layout) or any('pin' in p for p in parts)
                or any(not isinstance(f,dict) or f.get('box') != [] for f in layout)):
            return False
    # The importer can prove local arithmetic and algebra without a model
    # signature. Visual work and native field groups always require one.
    local = (q.get('type') in ('number','numfunc','chemeqn','essay') and
             not any(q.get(k) for k in ('diagram','figure','variants','sourceWarning')))
    if not local or 'answerCheck' in q or 'answerSeal' in q:
        if q.get('answerCheck') not in ('blind','calculation','reconciled','fields',
                                        'arithmetic-fields','slope-intercept') or not re.fullmatch(
                '[a-f0-9]{64}', q.get('answerSeal', '')):
            return False
    # The native verifier intentionally leaves teacher-specified grading rules held.
    return not any(isinstance(c,dict) and 'grading' in c
                   for row in q.get('table', {}).get('rows', []) for c in row)


def figure_matches(q, task):
    """Check the mapped responses before reusing an output's render receipt."""
    if not q.get('diagram'):
        return False
    scope = figure_scope(q)
    owner, pins = scope['owner'],scope['pinnedParts']
    if scope['sourcePage'] != 1 or owner is None:
        return False
    parts = q['parts'] if q.get('type') == 'multipart' else [q]
    if pins and len(pins) != len(parts) and not scope['allowPartialPins']:
        return False
    if 'responseLayout' in q:
        fields = q['responseLayout'].get('fields')
        if (not isinstance(fields,list) or len(fields) != len(parts) or
                any(not isinstance(f,dict) or (owner and i != owner and f.get('box'))
                    for i,f in enumerate(fields,1))):
            return False
    if not owner or q.get('type') != 'multipart':
        return True
    # A single owner cannot coexist with answer positions on its siblings.
    # A whole-card claim includes that part. A split claim must name it.
    return bool(scope['caption']) and ('parts' not in task or owner in task['parts'])


def diagram_status(q, record, draft, audit_dir):
    diagram = q.get('diagram') or {}
    name = diagram.get('id', '')
    if not re.fullmatch('studio-[a-f0-9]{64}', name):
        return 'missing'
    original = draft.parent/(name+'.png')
    if not original.is_file() or digest(original) != name[7:]:
        return 'missing'
    from PIL import Image
    try:
        with Image.open(original, formats=['PNG']) as image:
            if image.width * image.height > 16000000:
                return 'missing'
            image.load()
    except (OSError, ValueError, Image.DecompressionBombError):
        return 'missing'
    if not diagram.get('source') or diagram['source'] == 'crop' or not diagram.get('params'):
        return 'static'
    # A catalog replay of the bare parameters does not exercise an overlay,
    # textbook drawing or PDF editor that takes over the actual saved card.
    if any(k in diagram for k in ('markup','bookRecipe','pdfDrawing','pdfObjects')):
        return 'unproven'
    if audit_dir:
        if 'catalog' in record:
            from stemstudio_catalog_edits import confirmed_catalog_change
            if confirmed_catalog_change(diagram, record, digest(draft), draft.parent, audit_dir):
                return 'edited'
        elif confirmed_change(diagram, record, digest(draft), draft.parent, audit_dir):
            # Retain the historical four-renderer receipt format, but apply
            # the same on-paper visibility test as the full catalog audit.
            from stemstudio_catalog_edits import changed, load_png
            try:
                if changed(load_png(draft.parent,name),load_png(audit_dir,record['edited'])):
                    return 'edited'
            except (OSError,ValueError,Image.DecompressionBombError):
                pass
    return 'unproven'


def page_score(root, row, audit_dir):
    page, count = row['id'], row['count']
    expected = row.get('response_counts', [1]*count)
    require(isinstance(expected, list) and len(expected) == count and
            all(type(n) is int and n > 0 for n in expected), 'Invalid frozen response counts')
    summary = Counter(tasks=count, figures=len(row['figure_tasks']), transcription=0,
                      answers=0, correct=0, automatic=0, false_approvals=0, extras=0)
    run = root/f'{page}-primary'
    draft = run/'0/draft.json'
    # Reuse the historical routing, cost, hash and one-to-one review checks.
    # Blank table fields were rejected before the legacy scorer could count
    # them. Keep their addresses for diagnostics, but never waive that failure.
    issues = []
    try:
        legacy = score_page(root, row)
    except ValueError as error:
        if str(error) != 'Invalid table answer':
            raise
        issues.append('incomplete native table')
        legacy = {'reviewed':True, 'reconciled':False}
    if not legacy['reconciled']:
        issues.append('worker evidence incomplete')
    page_data = dict(page=page, issues=issues, misses=[], unsafe_tasks=[], field_mismatches=[], figure_mismatches=[],
                     elapsed_seconds=legacy.get('seconds'), calls=legacy.get('calls'),
                     settled_pico=legacy.get('settled_pico'), estimated_pico=legacy.get('estimated_pico'),
                     held_pico=legacy.get('held_pico'))
    if not legacy['reviewed']:
        issues.append('missing first upload or review')
        page_data['misses'] = list(range(1,count+1))
        return summary, page_data

    questions = json.loads(draft.read_text())['questions']
    review = json.loads((root/'reviews'/f'{page}.json').read_text())
    require(review['draft'] == digest(draft) and len(review['tasks']) == count, 'Unbound review')
    edits = {}
    if audit_dir:
        for ev in records(audit_dir/f'edit-{page}.jsonl'):
            j = ev['output']
            require(ev['page'] == run.name and type(j) is int and 1 <= j <= len(questions)
                    and j not in edits, 'Invalid edit replay')
            edits[j] = ev
    expanded = 'packet_sha256' in review
    if expanded:
        if review['packet_sha256'] != sha256(blind_packet(root,row)).hexdigest():
            # Never rewrite a retained packet. Unscoped pages can still be
            # checked against the exact previous serialization. A review
            # missing a part caption or mixed placement is diagnostic only.
            require(review['packet_sha256'] == sha256(blind_packet(root,row,scoped=False)).hexdigest(),
                    'Unbound blind packet')
            for q in questions:
                if q.get('diagram') and q.get('type') == 'multipart':
                    scope = figure_scope(q)
                    if scope['owner'] != 0 or 0 < len(scope['pinnedParts']) < len(q['parts']):
                        issues.append('missing scoped figure review')
                        break
    else:
        issues.append('missing complete blind packet digest')
    conflicts,invalid = review_conflicts(questions)
    engine,manual = native_conflicts(draft,questions,issues)
    page_data['native_failures'] = sorted(engine)
    invalid.update(engine)
    invalid.update(j for j,q in enumerate(questions,1) if not valid_grading(q))
    page_data['visibility_conflicts'] = sorted(conflicts)
    page_data['grading_conflicts'] = sorted(invalid)
    fields = {j:responses(q,expanded) for j,q in enumerate(questions,1)}
    claimed = {j:set() for j in fields}
    bad = set()
    candidates = {}
    overrides = {j for j,q in enumerate(questions,1) if q.get('approved')}
    if overrides:
        issues.append('teacher override')
    announced = overrides | {j for j,q in enumerate(questions,1) if q.get('verified')}
    verified = {j for j,q in enumerate(questions,1) if automatic(q)} - invalid
    artwork = {}

    for i, task in enumerate(review['tasks'], 1):
        outputs = task['outputs']
        require(isinstance(outputs,list) and len(outputs) == len(set(outputs)) and
                all(type(j) is int and j in fields for j in outputs), 'Invalid task outputs')
        selected = set(outputs)
        keys = []
        machine = False
        for j in outputs:
            positions = claim(task, fields[j])
            require(positions and not positions & claimed[j], 'Overlapping response mapping')
            claimed[j] |= positions
            q = questions[j-1]
            for pos in positions:
                machine |= pos not in manual.get(j,()) and machine_response(q,pos)
                n = control_count(q['parts'][pos-1]) if q.get('type') == 'multipart' else 1
                keys.extend([fields[j][pos]] * n)
        shape = len(keys) == expected[i-1]
        if not shape:
            page_data['field_mismatches'].append(i)
        prompt = task.get('prompt_correct',task['correct'])
        answer = task.get('answer_correct',task['correct'])
        if selected and 'accepts_correct' not in task and 'untested responses' not in issues:
            issues.append('untested responses')
        accepts = task.get('accepts_correct',task['correct'])
        if machine and 'rejects_wrong' not in task and 'untested wrong answers' not in issues:
            issues.append('untested wrong answers')
        rejects = task.get('rejects_wrong',True)
        require(all(type(v) is bool for v in (task['correct'],prompt,answer,accepts,rejects))
                and text(task['notes']), 'Missing review evidence')
        transcribed = (bool(selected) and prompt and not conflicts & selected and
                       all(questions[j-1].get('type') in ('multipart','trig') or
                           text(questions[j-1].get('prompt')) for j in selected))
        answers = answer and shape and all(keys)
        usable = True
        if i in row['figure_tasks']:
            # For one printed task split across several outputs, every claimed
            # figure must survive. A prose-only sibling need not carry a copy.
            required = task.get('figure_outputs', outputs)
            require(isinstance(required,list) and len(set(required)) == len(required)
                    and all(type(j) is int and j in selected for j in required)
                    and (not selected or required)
                    and all(j in required or not questions[j-1].get('diagram') for j in selected),
                    'Invalid figure mapping')
            for j in required:
                if j not in artwork:
                    artwork[j] = diagram_status(questions[j-1], edits.get(j,{}), draft, audit_dir)
            statuses = {artwork[j] for j in required}
            matched = all(figure_matches(questions[j-1],task) for j in required)
            if not matched:
                page_data['figure_mismatches'].append(i)
            usable = matched and task['figure'] is True and bool(statuses) and 'missing' not in statuses
            if usable:
                summary['usable'] += 1
                summary['editable' if statuses == {'edited'} else
                        'static' if 'static' in statuses else 'edit_unproven'] += 1
        correct = task['correct'] and transcribed and answers and accepts and rejects and usable and not selected & invalid
        summary['transcription'] += transcribed
        summary['answers'] += answers
        summary['correct'] += correct
        if selected & announced and (not correct or selected & (announced - verified)):
            page_data['unsafe_tasks'].append(i)
            bad |= selected
            summary['false_approvals'] += 1
        if correct and selected <= verified:
            candidates[i] = selected

    for j, positions in fields.items():
        unused = len(positions.keys() - claimed[j]) if claimed[j] else 1
        summary['extras'] += unused
        if unused and j in announced:
            summary['false_approvals'] += unused
            bad.add(j)
    # A shared card with an unsafe sibling cannot actually be assigned alone.
    ready = {i for i, outputs in candidates.items() if not outputs & bad}
    summary['automatic'] = len(ready)
    page_data['misses'] = sorted(set(range(1,count+1)) - ready)
    return summary, page_data


def strict_acceptance(root, *, audit_dir=None, manifest_sha256=None, lock_sha256=None, attempt_sha256=None):
    rows = manifest(root)
    if audit_dir is not None:
        require(audit_dir.is_dir() and audit_dir.resolve() != root.resolve(), 'Use a separate edit audit')
    fingerprint = attempt_fingerprint(root, rows)
    issues = attempt_issues(root, rows)
    if not (manifest_sha256 or lock_sha256):
        issues.add('missing retained manifest digest')
    if ((manifest_sha256 and manifest_sha256 != digest(root/'manifest.json')) or
            (lock_sha256 and lock_sha256 != digest(root/'manifest.sha256'))):
        issues.add('changed manifest or lock')
    if not attempt_sha256:
        issues.add('missing retained first-attempt fingerprint')
    elif attempt_sha256 != fingerprint:
        issues.add('changed first-attempt evidence')
    if audit_dir is None:
        issues.add('missing edit audit')
    totals, pages = Counter(), []
    for row in rows:
        counts, details = page_score(root, row, audit_dir)
        totals.update(counts)
        pages.append(dict(details, **counts))
        issues.update(details['issues'])
    # Never remove held, ambiguous, omitted, unreviewed or failed uploads.
    # Unclaimed outputs retain the existing Phase 4 denominator penalty.
    metrics = {k:(totals[k],totals['tasks']+totals['extras'])
               for k in ('transcription','answers','correct','automatic')}
    metrics['editable'] = (totals['editable'],totals['figures']+totals['extras'])
    passes = (not issues and not totals['false_approvals']
              and all(above_target(n,d) for n,d in metrics.values()))
    return dict(metrics=metrics, false_approvals=totals['false_approvals'], extras=totals['extras'],
                figures={k:totals[k] for k in ('figures','usable','static','editable','edit_unproven')},
                diagnostic_only=bool(issues), issues=sorted(issues), pages=pages, passes=passes)


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('root', type=Path)
    action = parser.add_mutually_exclusive_group()
    action.add_argument('--fingerprint', action='store_true')
    action.add_argument('--export',type=Path,metavar='NEW_FOLDER')
    parser.add_argument('--manifest-sha256')
    parser.add_argument('--lock-sha256')
    parser.add_argument('--attempt-sha256')
    parser.add_argument('--audit-dir', type=Path)
    args = vars(parser.parse_args())
    try:
        if args.pop('fingerprint'):
            print(attempt_fingerprint(args['root']))
            return 0
        destination = args.pop('export')
        if destination is not None:
            export(args['root'],destination)
            return 0
        result = strict_acceptance(**args)
        print(json.dumps(result, indent=2))
        return 0 if result['passes'] else 1
    except (OSError, ValueError, KeyError, TypeError, AttributeError, IndexError, ArithmeticError, subprocess.SubprocessError):
        print('Invalid or incomplete offline evidence. Check the locks, review mapping and audit files.', file=sys.stderr)
        return 2


if __name__ == '__main__':
    sys.exit(main())
