#!/usr/bin/env python3
"""Builds the single file a planner or writer reads, so nothing else needs opening.

    python3 brief.py plan  --work W 2.2          -> W/briefs/plan-2.2.md (one short entry per item)
    python3 brief.py write --work W NAME ID...   -> W/briefs/NAME.md (rules, the guides the plan
                                                   names, the section's definitions and the items)

W/groups.tsv, if present, lists runs of items that become one question: `first<TAB>first,next,...`.
"""
import argparse, json, os, re, shlex, sys
if __package__:
    from . import preflight
else:
    import preflight

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
FIGURE_WORDS = {'stem': r'stem[- ]?(and[- ]leaf|plot)|stemplot', 'histogram': r'histogram', 'bar': r'bar (graph|chart)',
                'pie': r'pie (graph|chart)', 'box': r'box[- ]?(and[- ]whisker|plot)', 'dot': r'dot[- ]?plot'}
INTERACTIONS = {
    'probability': r'venn|probability trees?|tree diagrams?|contingency tables?|two[- ]way tables?',
    'distributions': (r'density|(?:normal|uniform|exponential|[tf])[- ](?:distributions?|curves?)|'
                      r'chi[- ]square|hypothes(?:is|es)|p[- ]values?|'
                      r'(?:one|two|left|right)[- ]tail(?:s|ed)?|tail areas?|tails? of (?:a|the) test|'
                      r'number lines?|z[- ]scores?|shad(?:e|ed|ing)'),
    'scatter': (r'scatter[- ]?(?:plots?|diagrams?)|regression|residuals?|lines? of best fit|least[- ]squares|'
                r're[- ]?fit(?:ting)? (?:a |the )?lines?|line re[- ]?fitting|data-refit'),
}
# Studio uses these same topics for plain-text guidance. Writers also get each guide's question code.
for topic_file in ('stats-topics.json', 'chemistry-topics.json'):
    with open(os.path.join(ROOT, topic_file), encoding='utf-8') as f:
        for name, patterns in json.load(f).items():
            INTERACTIONS[name] = '|'.join(filter(None, [INTERACTIONS.get(name), *patterns]))


def read(path):
    with open(path, encoding='utf-8') as f:
        return f.read()


def guide(name, sections):
    """The named '## ' sections of guides/<name>.md, plus whatever its 'Needs:' line names."""
    if not re.fullmatch(r'(?:types/|figures/)?[a-z0-9-]+', name):
        sys.exit(f'invalid guide: {name}')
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
    known = {}
    for n, line in enumerate(read(f'{work}/manifest.tsv').splitlines(), 1):
        r = line.split('\t', 2)
        if len(r) < 2 or not all(re.fullmatch(r'[a-zA-Z0-9][a-zA-Z0-9_.-]*', t) for t in r[:2]):
            sys.exit(f'manifest.tsv: invalid row {n}')
        if r[0] in known:
            sys.exit(f'manifest.tsv: duplicate ID {r[0]} on row {n}')
        known[r[0]] = r[1]
    return known


LINKED = """# Linked runs

An item below made of several problems is one multipart question. Name its file for the first problem, and
name the whole run in TITLE (`2.3 Problems 5-9: topic`).

- Ask the parts in book order on the same data, so one `$v` fixes the whole run.
- Every problem listed gets at least one part.
- Do not print an earlier part's answer in a later part's text. Set tolerances so a student who carried a
  rounded value is still marked right."""


def groups(work):
    """First item -> every item of its run, from W/groups.tsv."""
    path = f'{work}/groups.tsv'
    if not os.path.exists(path):
        return {}
    known, seen, out = manifest(work), set(), {}
    positions = {name: i for i, name in enumerate(known)}
    for n, line in enumerate(read(path).splitlines(), 1):
        if not line.strip() or line.startswith('#'):
            continue
        if '\t' not in line:
            sys.exit(f'groups.tsv: invalid row {n}')
        head, members = line.split('\t')[:2]
        members = members.split(',')
        bad = [i for i in members if i not in known or i in seen]
        if (head != members[0] or not 2 <= len(members) <= 8 or bad
                or any(positions[m] != positions[head] + i or known[m] != known[head] for i, m in enumerate(members))):
            sys.exit(f'groups.tsv: bad run {head}: {",".join(members)}')
        seen.update(members)
        out[head] = members
    return out


def run_body(work, members):
    """The items of a run, with a shared setup printed once."""
    shared, out = set(), [f'## One question covering {", ".join(members)}']
    for i in members:
        head, sep, problem = read(f'{work}/items/{i}.md').strip().partition('\n## Problem\n')
        if sep:
            title, _, setup = head.partition('\n')
            if setup.strip() not in shared:
                shared.add(setup.strip())
                out.append(setup.strip())
            out.append(f'{title}\n{problem.strip()}')
        else:
            out.append(head)
    return '\n\n'.join(out)


def plan_brief(work, section):
    preflight.workspace(work, 'plan')
    ids = [i for i, s in manifest(work).items() if s == section]
    if not ids:
        sys.exit(f'no items in section {section}')
    out = [read(f'{ROOT}/stages/02-plan/CONTEXT.md'), read(f'{ROOT}/guides/INDEX.md'), '# Items']
    for i in ids:
        body = read(f'{work}/items/{i}.md').split('\n## Book answer\n')[0].split('[Solution]')[0]
        body = re.sub(r'\s+', ' ', body.split('\n', 1)[1]).strip()
        mentions = [f for f, rx in FIGURE_WORDS.items() if re.search(rx, body, re.I)]
        found = ','.join(mentions + interaction_guides(body)) or '-'
        out.append(f'{i} (mentions: {found})\n{body[:320]}')
    return f'plan-{section}', out


def interaction_guides(source):
    source = re.sub(r'\s+', ' ', source)
    return [name for name, words in INTERACTIONS.items() if re.search(rf'\b(?:{words})\b', source, re.I)]


def write_brief(work, writer, ids):
    binding = preflight.workspace(work, 'write')
    if not re.fullmatch(r'[a-z0-9-]+', writer):
        sys.exit('writer name: lower case letters, digits, dashes')
    known = manifest(work)
    if len(set(ids)) != len(ids):
        sys.exit('duplicate writer IDs')
    plan = {}
    for n, line in enumerate(read(f'{work}/plan.tsv').splitlines(), 1):
        if line.strip() and not line.startswith('#'):
            r = (line.rstrip('\n').split('\t') + ['-', '-', ''])[:4]
            if r[0] not in known or r[0] in plan:
                sys.exit(f'plan.tsv: unknown or duplicate ID on row {n}')
            plan[r[0]] = r[1:]
    runs = groups(work)
    inside = [i for members in runs.values() for i in members[1:] if i in ids]
    if inside:
        sys.exit('part of an earlier run, name its first item instead: ' + ' '.join(inside))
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
        for name in map(str.strip, figure.split(',')):
            if name not in ('-', ''):
                figures.append(name if name in INTERACTIONS else f'figures/{name}')
    # Include drawing instructions even when only a later member of a linked run asks for them.
    source = '\n'.join(read(f'{work}/items/{m}.md') for i in ids for m in runs.get(i, [i]))
    if re.search(r'\b(draw|construct|sketch|plot)\b', source, re.I):
        figures.append('build')
    figures += interaction_guides(source)
    scratch = f'{work}/scratch/{writer}'
    os.makedirs(scratch, exist_ok=True)
    sections = list(dict.fromkeys(s for i, s in known.items() if i in ids))
    out = [f'# Writing brief: {writer}\n\nWrite `{work}/q/<ID>.q` for: {" ".join(ids)}\n'
           f'Scratch files go only in `{scratch}/`.\n'
           f'Check: `sh {shlex.quote(ROOT + "/tools/check.sh")} {shlex.quote(str(work))} --dump {" ".join(ids)}`\n'
           'This brief is all you need. Your only actions are: read it, write your question files, run the check, '
           'and write scratch notes.\n'
           'Do not open anything under authoring/, engine or library source, other items or book files, and do '
           'not render or screenshot questions or graphs: the graph calls shown here are already verified.',
           read(f'{ROOT}/stages/03-write/references/format.md')]
    if binding:
        out.insert(0, f'# Check the built text before writing\n\nRun '
                   f'`python3 {shlex.quote(ROOT + "/tools/preflight.py")} --work {shlex.quote(str(work))} --stage write` '
                   'immediately before writing. Stop on failure or a changed binding. '
                   f'Include the following header in each fresh draft. Never reuse a held draft.\n\n    SOURCE: {binding}')
    if any(i in runs for i in ids):
        out.append(LINKED)
    out += guides_for(['writing'] + types + figures)
    for s in sections:
        path = f'{work}/concepts/{s}.md'
        if os.path.exists(path):
            out.append(f'# Book definitions and rules, section {s}\n\n{read(path).strip()}')
    out.append('# Plan\n\n' + '\n'.join(f'{i}: type {plan[i][0]}, figure {plan[i][1]}. {plan[i][2]}' for i in ids))
    items = []
    for i in ids:
        body = run_body(work, runs[i]) if i in runs else read(f'{work}/items/{i}.md').strip()
        if blank_table(body):
            body += ('\n\nNOTE: a table above has empty cells. Use the values given in the text or solution; '
                     'if neither has them, ask students for something else and say so in NOTES.')
        items.append(body)
    out.append('# Items\n\n' + '\n\n'.join(items))
    return writer, out


def main():
    os.umask(0o077)
    p = argparse.ArgumentParser()
    p.add_argument('mode', choices=['plan', 'write'])
    p.add_argument('name')
    p.add_argument('ids', nargs='*')
    p.add_argument('--work', required=True)
    a = p.parse_args()
    work = os.path.abspath(a.work)
    if a.mode == 'write' and not a.ids:
        sys.exit('name the item ids')
    try:
        stamp = preflight.workspace(work, a.mode)
        name, out = plan_brief(work, a.name) if a.mode == 'plan' else write_brief(work, a.name, a.ids)
        if preflight.workspace(work, a.mode) != stamp:
            sys.exit('HOLD: source binding changed during briefing')
    except (ValueError, OSError, TypeError, KeyError) as error:
        sys.exit(f'HOLD: {error}')
    text = '\n\n'.join(s.strip() for s in out) + '\n'
    path = f'{work}/briefs/{name}.md'
    with open(path, 'w', encoding='utf-8') as f:
        f.write(text)
    print(f'{path}: about {len(text.encode()) // 4} tokens')


if __name__ == '__main__':
    main()
