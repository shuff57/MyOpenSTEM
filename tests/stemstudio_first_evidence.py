"""Evidence for a single first upload. Only use private local review directories."""
from collections import Counter
from hashlib import sha256
import json
import re

from stemstudio_phase4 import digest, manifest, records, require


def meters(run):
    return sorted((run/'0/usage').glob('*.jsonl'))


def attempt_fingerprint(root, rows=None):
    """Capture omissions and both sides of the worker-to-relay boundary."""
    files = ['manifest.sha256']
    for row in manifest(root) if rows is None else rows:
        run = root/f"{row['id']}-primary"
        files += [f"{run.name}/{name}" for name in
                  ('usage.jsonl', 'timings.jsonl', 'pending.json', '0/draft.json', '0/native.json')]
        files.extend(str(path.relative_to(root)) for path in meters(run))
    snapshot = [(name, digest(root/name) if (root/name).is_file() else None) for name in files]
    return sha256(json.dumps(snapshot, separators=(',', ':')).encode()).hexdigest()


def tokens(usage, worker=False):
    if not isinstance(usage,dict):
        return None
    if worker:
        details = usage.get('prompt_tokens_details') or {}
        prompt,output,cached = usage.get('prompt_tokens'),usage.get('completion_tokens'),details.get('cached_tokens',0)
    else:
        prompt,output,cached = usage.get('prompt'),usage.get('output'),usage.get('cached',0)
    if not all(type(value) is int and value >= 0 for value in (prompt, output, cached)) or cached > prompt:
        return None
    if worker and usage.get('total_tokens',prompt+output) != prompt+output:
        return None
    return prompt,output,cached


def meter_issues(run, usage, replies):
    """A successful relay receipt can arrive after the PHP worker timed out."""
    paths = meters(run)
    if len(paths) != 1 or paths[0].is_symlink() or not paths[0].is_file():
        return {'missing, redirected or duplicate worker meter'}
    events = records(paths[0])
    issues, starts, ends = set(), set(), set()
    inner, identified = Counter(), Counter()
    if (not events or events[0].get('version') != 1 or 'started' not in events[0]
            or 'finished' not in events[-1] or events[-1].get('success') is not True
            or sum('started' in e for e in events) != 1 or sum('finished' in e for e in events) != 1):
        issues.add('incomplete worker run')
    for e in events:
        if (any(e.get(k) for k in ('error','retry','cache_hit','network_stop')) or e.get('success') is False
                or e.get('route') == 'missing-keys'):
            issues.add('worker failure')
        if 'start' in e:
            key = e['start']
            # The renderer numbers calls from zero. PHP uses "php-N".
            valid = (type(key) is int and key >= 0) or (isinstance(key,str) and bool(key))
            if not valid or key in starts or 'end' in e:
                issues.add('invalid worker dispatch')
            starts.add(key)
        if 'end' in e:
            key = e['end']
            if type(key) not in (str,int) or key not in starts or key in ends or e.get('status') != 200:
                issues.add('worker failure')
            ends.add(key)
            quantities = tokens(e.get('usage'),worker=True)
            if quantities is None:
                issues.add('incomplete worker usage')
            inner[quantities] += 1
            # Local php-N request numbers restart on each page. Provider
            # response IDs, when supplied, must remain unique across pages.
            identifier = e.get('id')
            if identifier:
                if identifier in replies:
                    issues.add('duplicate worker response')
                replies.add(identifier)
                identified[quantities] += 1
    outer = Counter(tokens(receipt) for receipt in usage)
    if None in outer or inner != outer:
        issues.add('unmatched worker and relay usage')
    # Identical prices are possible even on independent calls. When full
    # receipts coincide, distinct response IDs must disambiguate them.
    copies = Counter(json.dumps(r,sort_keys=True) for r in usage)
    for receipt in usage:
        key = tokens(receipt)
        if copies[json.dumps(receipt,sort_keys=True)] > 1 and identified[key] < outer[key]:
            issues.add('indistinguishable duplicate receipt')
    if not starts or len(starts) != len(usage) or starts != ends:
        issues.add('unreconciled worker calls')
    # Both logs can lose the same final request and still agree with one
    # another. A local table import records the independent dispatch count
    # at completion. Earlier routes did not emit this field.
    if events and (any(e.get('route') == 'response-table' for e in events) or 'dispatches' in events[-1]):
        sent = events[-1].get('dispatches')
        if type(sent) is not int or sent != len(starts):
            issues.add('worker dispatch count mismatch')
    draft = run/'0/draft.json'
    if events and draft.is_file() and events[-1].get('questions') != len(json.loads(draft.read_text())['questions']):
        issues.add('worker output count mismatch')
    return issues


def attempt_issues(root, rows):
    issues, seen, replies = set(), set(), set()
    allowed = {root/f"{row['id']}-primary" for row in rows}
    for entry in root.iterdir():
        if not entry.is_dir():
            continue
        if entry not in allowed:
            if (re.match(r'^\d+-(?:primary|retry|hybrid|terra)', entry.name)
                    or (entry/'usage.jsonl').exists() or (entry/'0/draft.json').exists()):
                issues.add('additional upload')
            continue
        if (entry.is_symlink() or any(p.name.isdecimal() and p.name != '0' for p in entry.iterdir())
                or any(p != entry/'0/draft.json' for p in entry.rglob('draft.json'))):
            issues.add('additional or redirected attempt')
        for name in ('0', '0/draft.json', '0/native.json', '0/usage', 'usage.jsonl', 'timings.jsonl', 'pending.json'):
            if (entry/name).is_symlink():
                issues.add('redirected worker evidence')
        if (entry/'pending.json').exists():
            issues.add('pending request')
        usage = records(entry/'usage.jsonl')
        issues.update(meter_issues(entry,usage,replies))
        for i,record in enumerate(usage + records(entry/'timings.jsonl')):
            # Billed cached input tokens are normal. A response-cache hit,
            # a rejected call or a repeated unique ID is different evidence.
            if any(record.get(k) for k in ('retry', 'retry_of', 'cache_hit', 'replayed', 'replacement')):
                issues.add('retry or replay')
            if (record.get('status', None if i < len(usage) else 200) != 200
                    or record.get('network_stop') or record.get('error')):
                issues.add('provider failure')
            identity = record.get('request_id')
            if identity:
                if identity in seen:
                    issues.add('duplicate request')
                seen.add(identity)
    return issues


# The original blind export predates the six-option groups, cell-specific
# grading, typed pins and a number of numeric settings. Use an allow-list so
# verification flags, private notes and routing information stay hidden.
FIELDS = ('prompt type referenceKey number expression equation blankanswer correct rubric '
          'variables tolerance units sigfigs domainmin domainmax blankalt1 blankalt2 casesensitive '
          'points bestOf wave amplitude midline gradeaxes gradebounds variants').split()
FIELDS += [f'correct{i}' for i in range(2,7)] + [f'wrong{i}' for i in range(1,7)]
FIELDS += [f'{side}{i}' for side in ('item','match') for i in range(1,5)]


def subset(item, names):
    return {k:item[k] for k in names if k in item}


def figure_scope(q):
    """Public placement only. Zero means shared, positive part numbers start at one."""
    multipart = q.get('type') == 'multipart'
    parts = q['parts'] if multipart else [q]
    pins = [i for i,part in enumerate(parts,1) if 'pin' in part]
    # Phase 4 uploads each student page separately. The local source page
    # is not the manifest ID or the original book's printed page number.
    page = q.get('sourcePage',1)
    layout = q.get('responseLayout',{'owner':0})
    owner = layout.get('owner') if isinstance(layout,dict) else None
    if type(owner) is not int or not 0 <= owner <= len(parts):
        owner = None
    # Mirror the caption in stemStudioFigureHtml. A pin is a response
    # position, not evidence that its part owns a shared illustration.
    caption = ''
    if multipart and q.get('worksheetImport') and owner and (not pins or pins == [owner]):
        caption = f'Figure for Part {owner}'
    return dict(sourcePage=page if type(page) is int else None,owner=owner,
                pinnedParts=pins,allowPartialPins=q['diagram'].get('allowPartialPins') is True,
                caption=caption)


def blind_packet(root, row, destination=None, *, scoped=True):
    """Canonical, private comparison copy. Include every relevant grading field."""
    page = row['id']
    folder = root/f'{page}-primary/0'
    draft = folder/'draft.json'
    questions = json.loads(draft.read_text())['questions']

    def project(q):
        data = subset(q,FIELDS)
        if 'title' in q:
            data['private_title'] = q['title']
        if q.get('pin'):
            data['pin'] = subset(q['pin'], ('x','y','label','width'))
        if q.get('parts') is not None:
            data['parts'] = [project(p) for p in q['parts']]
        if q.get('table') is not None:
            names = ('answer','accept','options','label','grading','tolerance','weight','points')
            data['table'] = dict(rows=[[subset(c,names) if isinstance(c,dict) else c for c in r]
                                       for r in q['table']['rows']])
            data['table'].update(subset(q['table'], ('exact',)))
        if q.get('diagram'):
            diagram = q['diagram']
            key = diagram['id']
            require(re.fullmatch(r'studio-[a-f0-9]{64}',key), 'Invalid drawing name')
            image = folder/(key+'.png')
            require(not image.is_symlink() and digest(image)==key[7:], 'Changed drawing')
            if destination is not None and not (destination/image.name).exists():
                (destination/image.name).write_bytes(image.read_bytes())
            data['image'] = image.name
            data['description'] = diagram.get('alt','')
            if scoped:
                data['figure_scope'] = figure_scope(q)
            if diagram.get('labels'):
                data['word_bank'] = diagram['labels']
        return data

    packet = dict(draft=digest(draft), student=row['student'], questions=[project(q) for q in questions])
    return (json.dumps(packet, sort_keys=True, indent=2, ensure_ascii=False)+'\n').encode('utf-8')


def export(root, destination):
    """Never replace existing packets or put answer keys in a public directory."""
    rows = manifest(root)
    destination.mkdir(mode=0o700)
    for row in rows:
        page = row['id']
        if not (root/f'{page}-primary/0/draft.json').is_file():
            continue
        (destination/f'{page}.json').write_bytes(blind_packet(root,row,destination))
        (destination/f'{page}.pdf').write_bytes((root/f'{page}.pdf').read_bytes())
