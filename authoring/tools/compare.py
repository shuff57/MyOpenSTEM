#!/usr/bin/env python3
"""Compares an independent reader's answers with the keys check.sh --blind wrote.

    python3 compare.py <work dir> <answers file>

The answers file holds the reader's 'ID|version|part|answer' lines."""
import re, sys
if __package__:
    from . import preflight
else:
    import preflight


def lines(path):
    out = {}
    for line in open(path, encoding='utf-8'):
        line = line.strip().removeprefix('Answer as:').strip()
        if line.count('|') >= 3:
            f = line.split('|')
            out[tuple(f[:3])] = f[3:]
    return out


def number(s):
    try:
        s = s.strip().replace(',', '').replace('$', '').rstrip('%')
        if '/' in s:
            top, bottom = s.split('/')
            return float(top) / float(bottom)
        return float(s)
    except (ValueError, ZeroDivisionError):
        return None


def same(kind, key, answer):
    if kind in ('choices', 'multans', 'matching'):
        tidy = lambda s: re.sub(r'[^a-z,]', '', s.lower())
        if kind == 'multans':
            return sorted(tidy(key).split(',')) == sorted(tidy(answer).split(','))
        return tidy(key) == tidy(answer)
    if kind == 'string':
        return answer.strip().lower() in [a.strip().lower() for a in re.split(r'\s+or\s+', key)]
    a, b = number(key), number(answer)
    if a is None or b is None:
        return key.strip().lower() == answer.strip().lower()
    return abs(a - b) <= max(0.006, abs(a) * 0.002)


def main():
    work = sys.argv[1]
    try:
        preflight.workspace(work, 'compare')
    except (ValueError, OSError, TypeError, KeyError) as error:
        sys.exit(f'HOLD: {error}')
    answers = lines(sys.argv[2])
    keys = lines(f'{work}/review/keys.txt')
    bad = []
    for ref, (kind, *key) in keys.items():
        got = answers.get(ref)
        if not got or not got[-1].strip():
            bad.append(f'{"|".join(ref)}: not answered (key {"|".join(key)})')
        elif not same(kind, '|'.join(key), got[-1]):
            bad.append(f'{"|".join(ref)}: key {"|".join(key)}  reader {got[-1].strip()}')
    print('\n'.join(bad))
    print(f'{len(keys) - len(bad)} of {len(keys)} agree')
    sys.exit(1 if bad else 0)


if __name__ == '__main__':
    main()
