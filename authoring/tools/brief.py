#!/usr/bin/env python3
"""Builds the single file a planner or writer reads, so nothing else needs opening.

    python3 brief.py plan  --work W 2.2          -> W/briefs/plan-2.2.md (one short entry per item)
    python3 brief.py write --work W NAME ID...   -> W/briefs/NAME.md (rules, the guides the plan
                                                   names, the section's definitions and the items)
"""
import argparse, os, re, sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
FIGURE_WORDS = {'stem': r'stem[- ]?(and[- ]leaf|plot)|stemplot', 'histogram': r'histogram', 'bar': r'bar (graph|chart)',
                'pie': r'pie (graph|chart)', 'box': r'box[- ]?(and[- ]whisker|plot)', 'dot': r'dot[- ]?plot'}


def read(path):
    with open(path, encoding='utf-8') as f:
        return f.read()


def guide(name, sections):
    """The named '## ' sections of guides/<name>.md, plus whatever its 'Needs:' line names."""
    path = os.path.join(ROOT, 'guides', name + '.md')
    if not os.path.exists(path):
        sys.exit(f'no guide: {name}')
    body = read(path)
    needs = re.search(r'^Needs: (.+)$', body, re.M)
    parts = re.split(r'^## (.+)$', body, flags=re.M)
    wanted = [f'### {parts[i]}\n{parts[i + 1].strip()}' for i in range(1, len(parts), 2) if parts[i] in sections]
    title = re.search(r'^# (.+)$', body, re.M)
    out = [f"## {title[1] if title else name}" + "\n\n" + "\n\n".join(wanted)]
    return out, [n.strip() for n in needs[1].split(',')] if needs else []


def guides_for(names, sections=('Rules', 'Question code')):
    done, out, queue = set(), [], list(names)
    while queue:
        name = queue.pop(0)
        if name in done:
            continue
        done.add(name)
        text, needs = guide(name, sections)
        out += text
        queue += needs
    return out


def blank_table(text):
    """True when a pipe-table row has no value in any cell after its first."""
    rows = [l.strip().strip('|').split('|') for l in text.splitlines() if l.strip().startswith('|')]
    return any(len(r) > 1 and not any(c.strip(' -:_') for c in r[1:]) for r in rows
               if not all(set(c.strip()) <= set('-:') for c in r))


def manifest(work):
    rows = (line.rstrip('\n').split('\t') for line in open(f'{work}/manifest.tsv', encoding='utf-8'))
    return {r[0]: r[1] for r in rows}


def plan_brief(work, section):
    ids = [i for i, s in manifest(work).items() if s == section]
    if not ids:
        sys.exit(f'no items in section {section}')
    out = [read(f'{ROOT}/stages/02-plan/CONTEXT.md'), read(f'{ROOT}/guides/INDEX.md'), '# Items']
    for i in ids:
        body = read(f'{work}/items/{i}.md').split('[Solution]')[0]
        body = re.sub(r'\s+', ' ', body.split('\n', 1)[1]).strip()
        found = ','.join(f for f, rx in FIGURE_WORDS.items() if re.search(rx, body, re.I)) or '-'
        out.append(f'{i} (mentions: {found})\n{body[:320]}')
    return f'plan-{section}', out


def write_brief(work, writer, ids):
    if not re.fullmatch(r'[a-z0-9-]+', writer):
        sys.exit('writer name: lower case letters, digits, dashes')
    plan = {}
    for line in open(f'{work}/plan.tsv', encoding='utf-8'):
        if line.strip() and not line.startswith('#'):
            r = (line.rstrip('\n').split('\t') + ['-', '-', ''])[:4]
            plan[r[0]] = r[1:]
    missing = [i for i in ids if i not in plan]
    if missing:
        sys.exit('not in plan.tsv: ' + ' '.join(missing))
    types, figures = [], []
    for i in ids:
        kind, figure, _ = plan[i]
        base, _, parts = kind.partition(':')
        for t in [base] + [p for p in parts.split(',') if p]:
            t = 'types/' + ('number' if t == 'calculated' else t)
            if t not in types:
                types.append(t)
        figures += [f'figures/{f}' for f in figure.split(',') if f not in ('-', '') and f'figures/{f}' not in figures]
    scratch = f'{work}/scratch/{writer}'
    os.makedirs(scratch, exist_ok=True)
    sections = sorted({manifest(work)[i] for i in ids})
    out = [f'# Writing brief: {writer}\n\nWrite `{work}/q/<ID>.q` for: {" ".join(ids)}\n'
           f'Scratch files go only in `{scratch}/`.\n'
           f'Check: `sh {ROOT}/tools/check.sh {work} --dump {" ".join(ids)}`\n'
           'This brief is all you need. Your only actions are: read it, write your question files, run the check, '
           'and write scratch notes.\n'
           'Do not open anything under authoring/, engine or library source, other items or book files, and do '
           'not render or screenshot questions or graphs: the graph calls shown here are already verified.',
           read(f'{ROOT}/stages/03-write/references/format.md')]
    out += guides_for(['writing'] + types + figures)
    for s in sections:
        path = f'{work}/concepts/{s}.md'
        if os.path.exists(path):
            out.append(f'# Book definitions and rules, section {s}\n\n{read(path).strip()}')
    out.append('# Plan\n\n' + '\n'.join(f'{i}: type {plan[i][0]}, figure {plan[i][1]}. {plan[i][2]}' for i in ids))
    items = []
    for i in ids:
        body = read(f'{work}/items/{i}.md').strip()
        if blank_table(body):
            body += ('\n\nNOTE: a table above has empty cells. Use the values given in the text or solution; '
                     'if neither has them, ask students for something else and say so in NOTES.')
        items.append(body)
    out.append('# Items\n\n' + '\n\n'.join(items))
    return writer, out


def main():
    p = argparse.ArgumentParser()
    p.add_argument('mode', choices=['plan', 'write'])
    p.add_argument('name')
    p.add_argument('ids', nargs='*')
    p.add_argument('--work', required=True)
    a = p.parse_args()
    work = os.path.abspath(a.work)
    if a.mode == 'write' and not a.ids:
        sys.exit('name the item ids')
    name, out = plan_brief(work, a.name) if a.mode == 'plan' else write_brief(work, a.name, a.ids)
    text = '\n\n'.join(s.strip() for s in out) + '\n'
    path = f'{work}/briefs/{name}.md'
    with open(path, 'w', encoding='utf-8') as f:
        f.write(text)
    print(f'{path}: about {len(text.encode()) // 4} tokens')


if __name__ == '__main__':
    main()
