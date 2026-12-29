#!/usr/bin/env python3
"""Compare a reader's independent answers with the exact private packet that they received.

    python3 compare.py <work dir> <answers file>

Copy the Packet line from the student file, then supply ID|version|part|answer rows.
No answers or keys are written to the terminal. Human review remains separate.
"""
import argparse
import json
import math
from pathlib import Path
import re
import subprocess
import sys

if __package__:
    from . import preflight
else:
    import preflight

TOOLS = Path(__file__).resolve().parent
REF = re.compile(r'[A-Za-z0-9][A-Za-z0-9_.-]*\|(?:0|[1-9]\d*)\|[1-9]\d*')


def lines(path, *, keys=False):
    """Allow a reader's prose feedback. Never let a duplicate or partial row win silently."""
    rows, packet = {}, None
    path = Path(path)
    preflight.require(path.is_file() and not path.is_symlink(), f'missing or unsafe {path.name}')
    for n, raw in enumerate(path.read_text(encoding='utf-8-sig').splitlines(), 1):
        line = raw.strip().removeprefix('Answer as:').strip()
        if not line:
            continue
        if not keys and line.startswith('Packet:'):
            token = line[7:].strip()
            preflight.require(packet is None and preflight.HASH.fullmatch(token), f'invalid Packet line {n}')
            packet = token
            continue
        if not keys and '|' not in line:
            continue
        parts = line.split('|', 3)
        ref = '|'.join(parts[:3])
        preflight.require(len(parts) == 4 and REF.fullmatch(ref), f'{path.name}: invalid response row {n}')
        preflight.require(ref not in rows, f'{path.name}: duplicate row {ref}')
        if keys:
            kind, sep, answer = parts[3].partition('|')
            preflight.require(sep and kind and answer.strip(), f'{path.name}: incomplete key {ref}')
            rows[ref] = (kind, answer)
        else:
            rows[ref] = parts[3].strip()
    return packet, rows


def number(text):
    text = text.strip().removeprefix('$').removesuffix('%').strip()
    if re.fullmatch(r'[+-]?\d{1,3}(?:,\d{3})+(?:\.\d+)?', text):
        text = text.replace(',', '')
    try:
        if '/' in text:
            top, bottom = text.split('/')
            value = float(top) / float(bottom)
        else:
            value = float(text)
        return value if math.isfinite(value) else None
    except (ValueError, ZeroDivisionError, OverflowError):
        return None


def same(kind, key, answer):
    """Conservative fallback for historical unmanaged text-only packets without a PHP receipt."""
    if kind in ('choices', 'multans', 'matching'):
        def letters(value):
            tokens = [s.strip().lower() for s in value.split(',')]
            return tokens if all(re.fullmatch('[a-z]', t) for t in tokens) else []
        expected, reply = letters(key), letters(answer)
        return bool(expected) and (sorted(expected) == sorted(reply) if kind == 'multans' else expected == reply)
    if kind == 'string':
        return answer.strip() in [a.strip() for a in re.split(r'\s+(?:or|\*or\*)\s+', key)]
    if kind in ('number', 'calculated'):
        a, b = number(key), number(answer)
        if a is not None and b is not None:
            return math.isclose(a, b, rel_tol=1e-12, abs_tol=1e-12)
    return key.strip() == answer.strip()


def packet_at(work, *, managed=False):
    """Validate the source files, packet, key file and declared item coverage before any comparison."""
    review = work / 'review'
    record = review / 'packet.json'
    if not managed and not record.exists() and not record.is_symlink():
        blind = review / 'blind.txt'
        if blind.exists():
            preflight.require(not blind.is_symlink() and not blind.read_bytes().startswith(b'Packet:'),
                              'missing private packet record')
        return None
    packet = preflight.read_json(record)
    preflight.require(isinstance(packet, dict) and packet.get('schema') == 1 and
                      preflight.HASH.fullmatch(str(packet.get('packet'))), 'no successful current blind packet')
    preflight.require(packet.get('input_sha256') == preflight.input_digest(work), 'stale packet, rerun check.sh --blind')
    for name in ('keys', 'blind'):
        path = review / (name + '.txt')
        preflight.require(path.is_file() and not path.is_symlink() and
                          preflight.digest(path.read_bytes()) == packet.get(name + '_sha256'),
                          f'{name} file does not match this packet')
    header, _, body = (review / 'blind.txt').read_bytes().partition(b'\n')
    preflight.require(preflight.digest(body) == packet.get('body_sha256', packet['packet']) and
                      header == ('Packet: ' + packet['packet']).encode(), 'invalid student packet identity')
    prefixes = packet.get('requested')
    preflight.require(isinstance(prefixes, list) and
                      all(isinstance(p, str) and p and not p.startswith('--') for p in prefixes),
                      'invalid packet selection')
    expected = []
    for row in (work / 'manifest.tsv').read_text(encoding='utf-8').splitlines():
        ident = row.split('\t', 1)[0]
        if (work / 'q' / (ident + '.q')).is_file() and (not prefixes or ident.startswith(tuple(prefixes))):
            expected.append(ident)
    preflight.require(expected and packet.get('ids') == expected, 'packet does not cover its requested questions')
    preflight.require(isinstance(packet.get('teacher'), list) and
                      all(isinstance(r, str) and REF.fullmatch(r) for r in packet['teacher']),
                      'invalid teacher response list')
    return packet


def replay(work, packet, responses):
    """Score the independent entries with the original engine, version, seed and displayed option order."""
    run = subprocess.run(['sh', TOOLS / 'check.sh', work, '--reader', *packet['requested']],
                         input=json.dumps(responses), capture_output=True, text=True)
    data = [line[7:] for line in run.stdout.splitlines() if line.startswith('READER ')]
    preflight.require(run.returncode == 0 and len(data) == 1,
                      'reader scoring failed, rerun the private engine check and inspect its diagnostics')
    actual = json.loads(data[0], object_pairs_hook=preflight.unique_pairs)
    preflight.require(all(actual.get(k) == packet[k] for k in ('packet', 'input_sha256', 'ids', 'requested', 'teacher')),
                      'reader scoring produced a different packet')
    scores = actual.get('scores')
    preflight.require(isinstance(scores, dict) and set(scores) == set(responses), 'incomplete reader scoring')
    return {ref for ref, score in scores.items() if type(score) in (int, float) and abs(score - 1) < 1e-6}


def compare(work, answers):
    work = Path(work).resolve(strict=True)
    managed = bool(preflight.workspace(work, 'compare'))
    packet = packet_at(work, managed=managed)
    token, replies = lines(answers)
    _, keys = lines(work / 'review/keys.txt', keys=True)
    manual = []
    if packet:
        preflight.require(token == packet['packet'], 'reader must return the matching Packet line')
        preflight.require(len(keys) == packet.get('key_count'), 'key count does not match the packet')
        manual = packet['teacher']
        preflight.require(not set(manual).intersection(keys) and
                          {r.split('|')[0] for r in [*manual, *keys]} == set(packet['ids']),
                          'unaccounted item or repeated automatic and teacher reference')
    else:
        preflight.require(token is None, 'the corresponding packet record is missing')
        print('Legacy comparison without a packet receipt. Rerun check.sh --blind for engine scoring.')
    if manual:
        print(f'{len(manual)} response(s) require teacher review.')
    preflight.require(keys or manual, 'empty key file, no independent comparison possible')
    missing = [ref for ref in keys if not replies.get(ref)]
    extra = sorted(set(replies) - keys.keys())
    for ref in missing:
        print(f'{ref}: not answered')
    for ref in extra:
        print(f'{ref}: unexpected response')
    if extra or missing:
        return 1
    if not keys:
        print('Teacher-only packet. There are no automatic answers to compare.')
        return 3
    if packet:
        good = replay(work, packet, replies)
        preflight.require(packet_at(work, managed=managed) == packet, 'packet changed during comparison')
        preflight.workspace(work, 'compare')
    else:
        good = {ref for ref, (kind, key) in keys.items() if same(kind, key, replies[ref])}
    for ref in keys:
        if ref not in good:
            print(f'{ref}: disagreement, inspect the private source and reader response')
    print(f'{len(good)} of {len(keys)} agree')
    return 0 if len(good) == len(keys) else 1


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('answers', type=Path)
    args = parser.parse_args()
    try:
        sys.exit(compare(args.work, args.answers))
    except (ValueError, OSError, TypeError, KeyError) as error:
        print(f'HOLD: {error}', file=sys.stderr)
        sys.exit(2)


if __name__ == '__main__':
    main()
