#!/usr/bin/env python3
"""Splits one chapter of a bookSHelf book into one small file per exercise.

    python3 split.py <book project dir> <chapter> [--work DIR] [--slug NAME]

Writes items/<ID>.md, concepts/<section>.md (the section's definitions and rules), manifest.tsv and,
if missing, book.json into the work folder."""
import argparse
from collections import Counter, defaultdict
from html.parser import HTMLParser
import json
import os
from pathlib import Path
import re
import sys

if __package__:
    from .preflight import COMPONENTS, binding, chapter_of, managed_location, require
    from .sources import SECTION, digest, discover, order, read_source
else:
    from preflight import COMPONENTS, binding, chapter_of, managed_location, require
    from sources import SECTION, digest, discover, order, read_source

VOID = {'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'}
SKIP = {'script', 'style', 'svg', 'nav', 'video', 'audio'}
REFERENCE = rf'({SECTION}(?:\.\d+)*)'


def chapter_id(value):
    """Keep numeric book.json chapter IDs intact. A single letter identifies an appendix."""
    if re.fullmatch(r'[0-9]+', value):
        return int(value)
    if re.fullmatch(r'[A-Za-z]', value):
        return value.upper()
    raise argparse.ArgumentTypeError('expected a chapter number or an appendix letter')


def book_title(folder, fallback):
    """Use the title readers see even when the project folder is a course code."""
    path = os.path.join(folder, 'book_manifest.yaml')
    if not os.path.isfile(path):
        return fallback
    try:
        import yaml
    except ImportError:
        sys.exit('Reading book_manifest.yaml requires PyYAML from the bookSHelf requirements.')
    try:
        with open(path, encoding='utf-8') as f:
            manifest = yaml.safe_load(f)
    except yaml.YAMLError:
        sys.exit(f'Could not read the book title. Check the YAML in {path}.')
    if manifest is None:
        return fallback
    if not isinstance(manifest, dict):
        sys.exit(f'Expected book settings in {path}.')
    for key in ('reader_title', 'title'):
        title = manifest.get(key)
        if isinstance(title, str) and title.strip():
            # The library name and package description each occupy a single line.
            return ' '.join(title.split())
    return fallback


class Node:
    def __init__(self, tag, attrs=(), parent=None, line=0):
        self.line = line
        self.tag, self.attrs, self.parent, self.kids = tag, dict(attrs), parent, []

    def has(self, cls):
        return cls in (self.attrs.get('class') or '').split()

    def walk(self):
        yield self
        for k in self.kids:
            if isinstance(k, Node):
                yield from k.walk()


class Tree(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.root = Node('root')
        self.at: Node = self.root

    def handle_starttag(self, tag, attrs):
        # Match the browser's implicit end of a paragraph. In particular, a
        # cluster heading may follow an empty unclosed paragraph.
        if self.at.tag == 'p' and tag in ('p', 'div', 'h1', 'h2', 'h3', 'h4', 'table', 'ul', 'ol', 'section', 'details'):
            self.at = self.at.parent
        node = Node(tag, attrs, self.at, self.getpos()[0])
        self.at.kids.append(node)
        if tag not in VOID:
            self.at = node

    def handle_startendtag(self, tag, attrs):
        self.at.kids.append(Node(tag, attrs, self.at, self.getpos()[0]))

    def handle_endtag(self, tag):
        node = self.at
        while node is not self.root and node.tag != tag:
            node = node.parent
        if node is not self.root:
            self.at = node.parent

    def handle_data(self, data):
        self.at.kids.append(data)


def as_nodes(node):
    return [kid for kid in node.kids if isinstance(kid, Node)]


def ancestors(node):
    while node.parent:
        node = node.parent
        yield node


def solution(node):
    return node.has('solution') or node.has('cluster-solution') or node.has('solution-content')


def exercise(node):
    return any(node.has(c) for c in ('example', 'try-it-now', 'problem', 'problem-set', 'problems',
                                     'inv-panel', 'collaborative-exercise'))


def hidden(node):
    style = re.sub(r'/\*.*?\*/', '', node.attrs.get('style') or '', flags=re.S)
    return ('hidden' in node.attrs or node.has('hidden') or
            (node.attrs.get('aria-hidden') or '').strip().lower() == 'true' or
            re.search(r'(?:^|;)\s*(?:display\s*:\s*none\b|visibility\s*:\s*(?:hidden|collapse)\b|'
                      r'opacity\s*:\s*(?:0+(?:\.0*)?|\.0+)%?\s*(?:!important\s*)?(?:;|$))', style, re.I))


def answer_heading(node):
    return node.tag in ('h1', 'h2', 'h3', 'h4', 'h5', 'h6') and re.match(
        r'^(?:(?:chapter\s+\d+\s+)?(?:review\s+)?answer(?:s|\s+key)|solutions)\b', line(text(node)), re.I)


def prompt_nodes(root):
    """Prune non-content subtrees before interpreting headings or exercise boundaries."""
    if root.tag in SKIP or hidden(root) or solution(root):
        return
    yield root
    for child in as_nodes(root):
        yield from prompt_nodes(child)


def visible_material(root):
    """A review key may be ordinary paragraphs and tables following a heading."""
    for node in prompt_nodes(root):
        if answer_heading(node) and not any(exercise(p) for p in ancestors(node)):
            break
        yield node


def plain(node):
    if isinstance(node, str):
        return node
    if hidden(node):
        return ''
    return ''.join(plain(kid) for kid in node.kids)


def text(node, hide_answers=False):
    if isinstance(node, str):
        return re.sub(r'\s+', ' ', node)
    if (hide_answers and solution(node)) or (hidden(node) and not solution(node)):
        return ''
    if node.has('katex'):
        # KaTeX includes both an accessible MathML representation and an HTML
        # drawing. Keep the single original formula, including grouping and powers.
        labels = [plain(k).strip() for k in node.walk()
                  if k.tag == 'annotation' and k.attrs.get('encoding') == 'application/x-tex']
        if len(labels) == 1 and labels[0]:
            return r'\(' + labels[0] + r'\)'
        return '[UNRESOLVED: missing or ambiguous formula annotation]'
    if node.has('cs-run'):
        # bookSHelf embeds editable source, a highlighting copy, UI controls and output.
        source = next((n for n in node.walk() if n.tag == 'textarea' and n.has('cs-input')), None)
        return text(source) if source else '\n[UNRESOLVED: code editor has no source]\n'
    if node.tag in ('pre', 'textarea'):
        body = plain(node).strip('\r\n')
        fence = '~' * max([3] + [len(m) + 1 for m in re.findall(r'~{3,}', body)])
        return f'\n{fence}\n{body}\n{fence}\n'
    if node.tag in ('img', 'svg'):
        alt = node.attrs.get('alt') or node.attrs.get('aria-label')
        if not alt and node.tag == 'svg':
            alt = ' '.join(dict.fromkeys(plain(k).strip() for k in as_nodes(node)
                                        if k.tag in ('title', 'desc') and plain(k).strip()))
        if not alt:
            alt = 'UNRESOLVED: missing figure description'
        return f'\n[FIGURE: {alt}]\n'
    if node.tag in SKIP or node.tag in ('button', 'iframe'):
        return ''
    inner = ''.join(text(k, hide_answers) for k in node.kids)
    if node.tag in ('td', 'th'):
        return f'| {inner.strip()} '
    if node.tag == 'tr':
        return inner + '|\n'
    if node.tag == 'li':
        return f'\n- {inner.strip()}'
    if node.tag == 'summary':
        return f'\n[{inner.strip()}]\n'
    if node.tag == 'br':
        return '\n'
    if node.tag in ('sup', 'sub'):
        return ('^' if node.tag == 'sup' else '_') + inner
    if node.tag in ('p', 'div', 'table', 'caption', 'ul', 'ol', 'details', 'figure', 'h1', 'h2', 'h3', 'h4'):
        return f'\n{inner}\n'
    return inner


def clean(value):
    """Normalize prose without changing indentation, newlines or double spaces in code."""
    chunks = re.split(r'(?ms)(^(~{3,})\n.*?^\2$)', value)
    for i in range(0, len(chunks), 3):
        s = re.sub(r'[ \t]+', ' ', chunks[i])
        s = re.sub(r' *\n *', '\n', s)
        chunks[i] = re.sub(r'\n{2,}', '\n\n', s)
    return ''.join(c for i, c in enumerate(chunks) if i % 3 != 2).strip()


def line(value):
    return ' '.join(value.split())


def load(source):
    tree = Tree()
    tree.feed(source)
    tree.close()
    return next((n for n in tree.root.walk() if n.tag == 'main'), tree.root)


def reference_index(pages):
    """Only index visible material. Never borrow a table from a solution as a given."""
    index = defaultdict(list)
    for row, root in pages:
        for n in visible_material(root):
            if n.tag not in ('table', 'figure', 'figcaption') and not n.has('def-figure'):
                continue
            if (hidden(n) or any(hidden(p) for p in ancestors(n)) or
                    any(solution(p) or ('components' in row and exercise(p)) for p in (*ancestors(n), *n.walk()))):
                continue
            if n.tag == 'table':
                caption = next((kid for kid in as_nodes(n) if kid.tag == 'caption'), None)
                label = line(text(caption)) if caption else (n.attrs.get('aria-label') or '')
                m = re.match(r'Table\s+' + REFERENCE, label, re.I)
                if m:
                    index['Table', m[1]].append((row, n))
            elif n.tag in ('figure', 'figcaption') or n.has('def-figure'):
                if n.tag == 'figcaption' and n.parent.tag == 'figure':
                    continue
                label = next((text(k) for k in as_nodes(n) if k.tag == 'figcaption'), text(n))
                m = re.search(r'\bFigure\s+' + REFERENCE, line(label), re.I)
                if m:
                    index['Figure', m[1]].append((row, n))
    return index


def references(body, nodes, index, issues):
    contained = {n for node in nodes for n in node.walk()}
    links = []
    for kind in ('Table', 'Figure'):
        for number in dict.fromkeys(re.findall(rf'\b{kind}\s+' + REFERENCE, body, re.I)):
            label = f'{kind} {number}'
            refs = index.get((kind, number), [])
            if any(node in contained for _, node in refs):
                continue
            if len(refs) == 1:
                row, node = refs[0]
                body += f'\n\n## {label} (from elsewhere in the chapter)\n{clean(text(node, True))}'
                links.append(dict(label=label, path=row['path'], line=node.line))
                nodes.append(node)
            else:
                reason = 'multiple visible matches' if refs else 'no matching caption in this chapter'
                issues.append(f'{label}: {reason}')
                if kind == 'Table':
                    body += f'\n\n> UNRESOLVED: {label} ({reason}).'
            if kind == 'Figure':
                body += f'\n\n> NOTE: {label} is referenced. Verify a complete accessible rendition.'
    return body, links


def assets(nodes, *, answer=False):
    found = []
    for n in dict.fromkeys(n for node in nodes for n in node.walk()):
        if n.tag not in ('img', 'svg'):
            continue
        if hidden(n) or any(hidden(p) or p.has('katex') for p in ancestors(n)):
            continue
        item = dict(line=n.line, kind=n.tag, role='answer' if answer or any(solution(a) for a in ancestors(n)) else 'prompt',
                    description='UNRESOLVED:' not in text(n))
        if n.tag == 'img':
            item['src'] = n.attrs.get('src') or ''
        else:
            item['id'] = n.attrs.get('id') or ''
        found.append(item)
    return found


def entry(row, node, kind, **extra):
    return dict(path=row['path'], section=row['section'], line=node.line, kind=kind, **extra)


def ambiguous(row, node, kind, reason):
    return entry(row, node, kind, status='ambiguous', reason=reason)


def make_item(row, nodes, kind, number, title, index, *, setup=(), answers=(), issues=()):
    """Keep the private answer separate from the prompt, including inline and shared solutions."""
    nodes = list(nodes)
    if 'components' in row:
        for node in (*setup, *nodes):
            nested = [n for n in node.walk() if n is not node and exercise(n)]
            require(not nested and (node not in setup or not exercise(node)),
                    f"{row['section']}, line {node.line}: nested exercise or mixed component in prompt")
    problems = [n for node in nodes for n in node.walk() if solution(n)
                and not any(solution(p) for p in ancestors(n))]
    parts = [clean(text(n)) for n in problems] + [clean(text(n)) for n in answers]
    prompt = clean(''.join(text(n, True) for n in nodes))
    shared = clean(''.join(text(n, True) for n in setup))
    issues = list(issues)
    if not prompt:
        return ambiguous(row, nodes[0], kind, 'empty prompt after removing solutions')
    if ('components' in row and kind == 'p' and
            re.fullmatch(rf'(?:(?:Problem|Practice)\s+)?(?:{SECTION}\.)?\d+[.:)]?', line(prompt), re.I)):
        return ambiguous(row, nodes[0], kind, 'only a problem number remains after removing solutions')
    if shared:
        prompt = f'## Shared text before this problem (use it only if the problem needs it)\n{shared}\n\n## Problem\n{prompt}'
    all_nodes = [*setup, *nodes]
    prompt, links = references(prompt, all_nodes, index, issues)
    for obj, label in re.findall(r'\b(Table|Figure)\s+' + REFERENCE, '\n'.join(parts), re.I):
        if (obj.title(), label) not in index and f'{obj} {label}' not in prompt:
            issues.append(f'{obj.title()} {label}: verify solution-only reference')
    figures = assets(all_nodes) + assets(answers, answer=True)
    if any(obj['role'] == 'prompt' for obj in figures):
        issues.append('verify the student figure and its text alternative')
    if any(not obj['description'] for obj in figures):
        issues.append('missing figure description')
    if 'UNRESOLVED: code editor' in prompt:
        issues.append('code editor has no source')
    if any('UNRESOLVED: missing or ambiguous formula' in s for s in (prompt, *parts)):
        issues.append('missing or ambiguous formula annotation')
    if re.search(r'\b(?:preceding|previous|above|below|from (?:problem|exercise)|in (?:problem|exercise) \d+)\b',
                 prompt, re.I):
        issues.append('verify dependent context and givens')
    if not any(parts):
        issues.append('no explicit solution in source')
    body = prompt
    if any(parts):
        body += '\n\n## Book answer\n' + '\n\n'.join(parts)
    identifier = f"{row['section']}-{kind}{number:02d}"
    return entry(row, nodes[0], kind, id=identifier, title=line(title), status='extracted', issues=issues,
                 references=links, figures=figures, solutions=len(parts), body=body)


def problem_label(source, section, *, heading=False):
    """Return the terminal item number. Never fall back to a chapter or section number."""
    named = re.match(r'Problem\s+', source, re.I)
    value = source[named.end():] if named else source
    if not named and (heading or not re.match(rf'{SECTION}\.\d', value)):
        return None
    # Read the complete numeric token before deciding whether it is a plain
    # item or a qualified one. A partial prefix such as 2.1 in 2.10 must fail.
    token = re.match(r'(?:[A-Z]\.)?\d+(?:\.\d+)*', value)
    if not token:
        return None
    end = value[token.end():]
    if not (re.fullmatch(r'[.:]?', end) if heading else re.match(r'(?:[.:)](?!\.)|\s|$)', end)):
        raise ValueError('ambiguous problem label')
    prefix, dot, number = token[0].rpartition('.')
    if dot and prefix != section:
        raise ValueError('problem label disagrees with section')
    return int(number)


def cluster_answers(problem_set, row, records):
    answers = defaultdict(list)
    for block in as_nodes(problem_set):
        if not block.has('cluster-solution'):
            continue
        headings = [n for n in block.walk() if n.has('cluster-solution-heading')]
        if not headings:
            records.append(ambiguous(row, block, 'solution', 'cluster has no numbered headings'))
        for heading in headings:
            try:
                number = problem_label(line(text(heading)), row['section'], heading=True)
            except ValueError as error:
                records.append(ambiguous(row, heading, 'solution', str(error)))
                continue
            if number is None:
                records.append(ambiguous(row, heading, 'solution', 'unrecognized cluster heading'))
                continue
            answer = Node('div', line=heading.line)
            siblings = heading.parent.kids
            for child in siblings[siblings.index(heading) + 1:]:
                if isinstance(child, Node) and child.has('cluster-solution-heading'):
                    break
                answer.kids.append(child)
            if clean(text(answer)):
                answers[number].append(answer)
            else:
                records.append(ambiguous(row, heading, 'solution', 'empty cluster answer'))
    return answers


def problem_number(node, section):
    number = problem_label(line(text(node, True)), section)
    anchor = re.fullmatch(r'problem-\d+-(\d+|[A-Z])-(\d+)-(\d+)', node.attrs.get('id') or '')
    if anchor and (f'{anchor[1]}.{anchor[2]}' != section or int(anchor[3]) != number):
        raise ValueError('problem label disagrees with section or item ID')
    return number


def problem_items(group, row, index, records):
    section = row['section']
    answers = cluster_answers(group, row, records)
    children = as_nodes(group)
    setup, prior, ranges = [], False, []
    i = 0
    while i < len(children):
        node = children[i]
        i += 1
        if node.has('cluster-solution'):
            continue
        try:
            number = problem_number(node, section) if node.has('problem') or node.tag == 'p' else None
        except ValueError as error:
            records.append(ambiguous(row, node, 'problem', str(error)))
            continue
        if number is None:
            if node.has('problem') or solution(node) or any(n.has('problem') for n in node.walk()):
                reason = 'problem has no recognized number' if node.has('problem') else 'unassociated answer or nested problems'
                records.append(ambiguous(row, node, 'problem', reason))
                continue
            if prior:
                setup, prior = [], False
            if clean(text(node)):
                setup.append(node)
            continue
        prior = True
        nodes = [node]
        if not node.has('problem'):
            # An unwrapped paragraph may have starter code, choices and continuation text before its answer.
            while i < len(children):
                kid = children[i]
                try:
                    if kid.has('problem') or kid.has('cluster-solution') or (kid.tag == 'p' and problem_number(kid, section) is not None):
                        break
                except ValueError:
                    # Leave the conflicting paragraph for the outer loop to report.
                    break
                i += 1
                nodes.append(kid)
                if solution(kid):
                    break
        shared = list(setup)
        issues = []
        for first, last, content in ranges:
            if first <= number <= last:
                shared.extend(content)
                issues.append('verify shared setup embedded in an earlier problem')
        # Some problem sets introduce a run inside a previous .problem element.
        for j, kid in enumerate(as_nodes(node)):
            span = re.search(rf'\b(?:problems|exercises)\s+(?:{SECTION}\.)?(\d+)\s*(?:to|through|and|[-–—])\s*(?:{SECTION}\.)?(\d+)\b',
                             line(text(kid, True)), re.I)
            if span:
                first, last = int(span[1]), int(span[2])
                if first >= number and last > number:
                    content = [el for el in as_nodes(node)[j:] if not solution(el)]
                    ranges.append((max(first, number + 1), last, content))
        extra = answers.pop(number, [])
        if len(extra) > 1 or (extra and any(solution(k) for n in nodes for k in n.walk())):
            records.append(ambiguous(row, node, 'problem', f'multiple answers for problem {number}'))
            continue
        records.append(make_item(row, nodes, 'p', number, f'Problem Set {section}, Problem {number}', index,
                                 setup=shared, answers=extra, issues=issues))
    for number, blocks in answers.items():
        for block in blocks:
            records.append(ambiguous(row, block, 'solution', f'cluster answer for unknown problem {number}'))


def supplemental(main, row, index, records, serials):
    """Collect self-contained supplemental tasks and flag uncertain boundaries for a person."""
    nodes = as_nodes(main)
    labels = [line(text(n)) for n in nodes if n.tag in ('h1', 'h2')]
    lab = any(re.search(r'\b(?:Stats Lab|Lab \d+:|Collect the Data|Discussion Questions)\b', s, re.I)
              for s in labels) and not any('What to Record' in s for s in labels)
    attached = set()
    for i, n in enumerate(nodes):
        if n.tag not in ('h2', 'h3'):
            continue
        label = re.sub(rf'^{SECTION}\.\d+\s+', '', line(text(n)))
        if re.match(r'^Challenge\b', label):
            kind = 'challenge'
        elif re.match(r'^(?:What to Record|The Requirements|The Five Parts)$', label, re.I):
            kind = 'lab' if label.lower() == 'what to record' else 'project'
        elif lab and n.tag == 'h2' and re.match(rf'^{SECTION}\.\d+\s+', line(text(n))):
            kind = 'lab'
        else:
            continue
        group = [n]
        for kid in nodes[i + 1:]:
            if kid.tag in ('h1', 'h2') or (kid.tag == 'h3' and n.tag == 'h3') or kid.has('problem-set'):
                break
            if not any(kid.has(c) for c in ('example', 'inv-panel', 'collaborative-exercise')):
                group.append(kid)
                attached.add(kid)
        if len(group) > 1 and not re.match(r'Student Learning Outcomes?|Supplies$', label, re.I):
            serials[kind] += 1
            records.append(make_item(row, group, kind, serials[kind], line(text(n)), index,
                                     issues=['supplemental activity: verify boundaries, evidence and scoring']))
        else:
            records.append(entry(row, n, kind, status='skipped', reason='context heading without a standalone task'))
    for i, n in enumerate(nodes):
        if not n.has('solution') or n in attached:
            continue
        prev = nodes[i - 1] if i else None
        if prev is None or prev.tag not in ('p', 'ul', 'ol') or prev.has('def-figure') or prev in attached:
            records.append(ambiguous(row, n, 'solution', 'standalone solution needs prompt association'))
        else:
            serials['check'] += 1
            records.append(make_item(row, [prev, n], 'check', serials['check'], 'Inline check', index,
                                     issues=['verify inline prompt boundary and shared context']))


def article_problems(group, row, index, records):
    """The newer reader gives the group and each practice article a full, explicit number."""
    section = row['section']
    block = as_nodes(group)
    if (group.tag != 'section' or group.has('problem-set') or
            any(isinstance(k, str) and k.strip() for k in group.kids) or
            len(block) < 2 or block[0].tag != 'h2' or
            not re.fullmatch(rf'Problem Set\s+{re.escape(section)}[.:]?', line(text(block[0])), re.I)):
        records.append(ambiguous(row, group, 'problem', 'expected a single matching problem set heading'))
        return
    for node in block[1:]:
        kids = as_nodes(node)
        if (node.tag != 'article' or not node.has('problem') or hidden(node) or not kids or
                kids[0].tag != 'h3' or not kids[0].has('eyebrow') or sum(k.has('eyebrow') for k in kids) != 1):
            records.append(ambiguous(row, node, 'problem', 'expected a numbered practice article'))
            continue
        match = re.fullmatch(rf'Practice\s+{re.escape(section)}\.([1-9]\d*)[.:]?', line(text(kids[0])), re.I)
        if not match or (node.attrs.get('id', '').startswith('problem-') and node.attrs['id'] != 'problem-' + match[1]):
            records.append(ambiguous(row, node, 'problem', 'practice heading disagrees with section or article ID'))
            continue
        if not any(clean(text(k, True)) for k in kids[1:]):
            records.append(ambiguous(row, node, 'problem', 'practice article has no visible prompt'))
            continue
        if sum(solution(k) for k in kids[1:]) > 1:
            records.append(ambiguous(row, node, 'problem', 'multiple solutions in a single practice article'))
            continue
        number = int(match[1])
        records.append(make_item(row, [node], 'p', number, f'Problem Set {section}, Problem {number}', index))


def page_items(main, row, index):
    records, concepts, serials = [], [], Counter()
    section = row['section']
    allowed = {COMPONENTS[c] for c in row.get('components', ())}
    for n in visible_material(main) if allowed else main.walk():
        if n.tag in SKIP or hidden(n) or any(solution(a) or hidden(a) or a.tag in SKIP for a in ancestors(n)):
            continue
        if n.has('example') or n.has('try-it-now'):
            if allowed and not allowed.intersection(('ex', 'tin')):
                continue
            separate = n.has('try-it-now')
            if separate and allowed and 'tin' not in allowed:
                continue
            titles = [k for k in n.walk() if k.has('example-title') or k.has('try-it-now-title')]
            title = line(text(titles[0])) if len(titles) == 1 else ''
            m = re.match(rf'(Example|Try It Now)\s+({SECTION})\.(\d+)\b(?!\.\d)', title, re.I)
            if separate and (n.tag != 'section' or not m or m[1].lower() != 'try it now'
                             or not titles[0].has('try-it-now-title') or titles[0].parent is not n
                             or titles[0].has('example-title') != n.has('example') or titles[0].tag != 'h3'):
                records.append(ambiguous(row, n, 'tin', 'missing or inconsistent Try It Now heading'))
                continue
            if m and m[2] == section:
                kind = 'ex' if m[1].lower() == 'example' else 'tin'
                if not allowed or kind in allowed:
                    require(not allowed or not any(exercise(p) for p in ancestors(n)),
                            f'{section}, line {n.line}: example inside a different exercise')
                    if ((n.tag == 'section' and titles[0].parent is not n) or
                            ((allowed or n.tag == 'section') and not line(text(n, True)).replace(title, '', 1).strip())):
                        records.append(ambiguous(row, n, kind, 'missing prompt or nested example heading'))
                        continue
                    records.append(make_item(row, [n], kind, int(m[3]), title, index))
            elif title.startswith('Concepts in Practice'):
                if allowed:
                    continue
                # Each solution terminates one scenario, not the entire callout.
                block = []
                for kid in as_nodes(n):
                    if kid.has('example-title'):
                        continue
                    block.append(kid)
                    if kid.has('solution'):
                        serials['cp'] += 1
                        records.append(make_item(row, block, 'cp', serials['cp'], title, index,
                                                 issues=['verify scenario boundaries and shared context']))
                        block = []
                if block:
                    records.append(ambiguous(row, block[0], 'cp', 'practice text without a matching solution'))
            else:
                reason = 'example label disagrees with section' if m else 'unrecognized example title'
                records.append(ambiguous(row, n, 'example', reason))
        elif n.has('definition') or n.has('important-rule') or n.has('theorem'):
            if not any(solution(k) or (allowed and exercise(k)) for k in ancestors(n)) and not (
                    allowed and any(exercise(k) for k in n.walk())):
                concepts.append(clean(text(n, True)))
        elif n.has('problem-set') or n.has('problems'):
            if not allowed or 'p' in allowed:
                if allowed and (any(exercise(p) for p in ancestors(n)) or
                                any(k.has('example') or k.has('try-it-now') or k.has('inv-panel') or k.has('collaborative-exercise')
                                    for k in n.walk())):
                    raise ValueError(f'{section}: mixed exercise families inside problem set')
                if n.has('problems'):
                    article_problems(n, row, index, records)
                else:
                    problem_items(n, row, index, records)
        elif n.has('problem') and not any(p.has('problem-set') or p.has('problems') for p in ancestors(n)):
            if not allowed or 'p' in allowed:
                records.append(ambiguous(row, n, 'problem', 'problem outside a problem set'))
        elif allowed:
            continue
        elif n.has('inv-panel') or n.has('collaborative-exercise'):
            kind = 'inv' if n.has('inv-panel') else 'co'
            serials[kind] += 1
            title = next((line(text(k)) for k in as_nodes(n) if k.tag in ('h2', 'h3')), '')
            records.append(make_item(row, [n], kind, serials[kind], title or 'Collaborative exercise', index,
                                     issues=['supplemental activity: verify boundaries, evidence and scoring']))
        elif n.has('sim-inline'):
            records.append(entry(row, n, 'simulation', status='skipped', reason='embedded simulation requires manual adaptation'))
    if not allowed:
        supplemental(main, row, index, records, serials)
    return sorted(records, key=lambda r: r['line']), concepts


def review_number(node):
    children = as_nodes(node)
    first = children[0] if children and node.tag == 'p' else None
    return (re.fullmatch(r'(\d+)[.)]', line(text(first)))
            if first and first.tag in ('strong', 'b') else None)


REVIEW_BREAKS = {
    'address', 'article', 'aside', 'blockquote', 'br', 'caption', 'dd', 'details', 'dialog', 'div', 'dl', 'dt',
    'fieldset', 'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hgroup',
    'hr', 'legend', 'li', 'main', 'menu', 'ol', 'p', 'section', 'summary', 'table', 'td', 'th', 'tr', 'ul',
}


def review_column_title(node):
    """A row of column names is context. A row label next to data may declare a task."""
    if node.tag != 'th' or not node.parent or node.parent.tag != 'tr':
        return False
    if ((node.attrs.get('scope') or '').strip().lower() not in ('', 'col', 'colgroup')
            or (node.attrs.get('role') or '').strip().lower() not in ('', 'columnheader')):
        return False
    if not re.fullmatch(rf'(?:Problem|Exercise|Practice)\s+(?:{SECTION}\.)?\d+',
                        line(''.join(text(k, True) for k in node.kids)), re.I):
        return False
    return all(k.tag == 'th' or (k.tag == 'td' and not line(''.join(text(c) for c in k.kids)))
               for k in as_nodes(node.parent))


def review_fragments(node, title_parent=None):
    """Keep HTML block boundaries for label checks without changing exported item text."""
    if isinstance(node, str):
        yield re.sub(r'\s+', ' ', node)
    elif not (solution(node) or hidden(node) or node.tag in SKIP):
        if node.tag in ('pre', 'textarea') or node.has('cs-run'):
            yield '\n\ufffc\n'
        elif node.has('katex') or node.tag in ('math', 'code', 'img'):
            yield '\ufffc'  # Opaque inline object, never part of a label.
        elif review_column_title(node):
            yield '\n\ufffc\n'
        else:
            if node.tag in REVIEW_BREAKS:
                yield '\n'
            # A subsection title can start with its own number. Still check
            # following lines and headings nested inside actual exercises.
            if (title_parent is not None and node.parent is title_parent
                    and node.tag in ('h1', 'h2', 'h3', 'h4', 'h5', 'h6')
                    and re.match(rf'^{SECTION}\.\d+\s+\S', line(text(node, True)))):
                yield '\ufffc'
            for child in node.kids:
                yield from review_fragments(child, title_parent)
            if node.tag in REVIEW_BREAKS:
                yield '\n'


def review_block_has_label(node, section, *, first=False, numbered=False, title_parent=None):
    """Flag named problems anywhere. Plain numbered steps can be subparts inside a recognized task."""
    if any(review_number(k) for k in prompt_nodes(node) if not first or k is not node):
        return True
    lines = (line(s) for s in ''.join(review_fragments(node, title_parent)).splitlines() if s.strip())
    if first:
        next(lines, None)
    for value in lines:
        if problem_label(value, section) is not None:
            return True
        if re.match(r'^(?:Practice|Exercise)\s+(?:[A-Z]\.)?(?:\d+\.)*\d+[.:)]\s+\S', value, re.I):
            return True
        if numbered and re.match(r'^\d+[.)]\s+\S', value):
            return True
    return False


def check_review_blocks(main, visible, sets, section):
    """Inspect both the recognized prompts and anything the item assembler could skip."""
    containers = {main}
    for group in sets:
        containers.update((group, *ancestors(group)))
    included = set(visible)
    for parent in visible:
        if parent not in containers:
            continue
        # Keep adjacent text and inline formatting together. The normal item
        # parser reads only element children, so raw text also needs a check.
        loose = Node('div', line=parent.line)
        for child in parent.kids:
            if isinstance(child, str):
                loose.kids.append(child)
                continue
            if parent is main and not hidden(child) and not solution(child) and answer_heading(child):
                break
            if child in containers or solution(child):
                loose.kids.append(Node('br'))
                continue
            if child not in included:
                continue
            first = ((parent is main and review_number(child)) or
                     (parent.has('problem-set') and (child.has('problem') or
                      (child.tag == 'p' and problem_number(child, section) is not None))))
            if first:
                require(not review_block_has_label(child, section, first=True),
                        f'{section}, line {child.line}: another task inside review block')
                loose.kids.append(Node('br'))
            else:
                loose.kids.append(child)
        # The main page and structural wrappers can introduce a subsection.
        # A heading inside a problem set or a choice gets no such exemption.
        title_parent = None if parent.has('problem-set') else parent
        require(not review_block_has_label(loose, section, numbered=bool(sets), title_parent=title_parent),
                f'{section}, line {parent.line}: unassociated task in review block')


def built_review(main, row, index):
    """A separate built review can contain problem sets or numbered Markdown paragraphs.

    A link to a PDF or a source file with no tasks on the page never becomes a review.
    """
    records, visible = [], []
    in_answers = False
    for n in prompt_nodes(main):
        if answer_heading(n):
            require(n.parent is main, f"{row['section']}, line {n.line}: nested review answer key")
            in_answers = True
        if in_answers:
            continue
        visible.append(n)
        # Lettered choices can follow a numbered paragraph in a problem set.
        # A nested numeric list in the prompt may instead be additional tasks.
        if n.tag == 'ol':
            options = n.attrs.get('type') in ('a', 'A') and any(p.has('problem-set') for p in ancestors(n))
            require(options or any(p.has('problem') for p in ancestors(n)),
                    f"{row['section']}, line {n.line}: numbered list needs explicit review boundaries")
        if n.tag in ('ol', 'ul'):
            require(not any(solution(k) or exercise(k) for k in n.walk())
                    and not review_block_has_label(n, row['section'], numbered=True),
                    f"{row['section']}, line {n.line}: another task or solution inside review list")
    sets = [n for n in visible if n.has('problem-set')]
    for node in visible:
        require(not (node.has('example') or node.has('try-it-now') or node.has('problems') or
                     node.has('inv-panel') or node.has('collaborative-exercise')),
                f"{row['section']}, line {node.line}: mixed exercise families in chapter review")
        in_group = any(p.has('problem-set') for p in ancestors(node))
        if node.has('problem') and not in_group:
            raise ValueError(f"{row['section']}, line {node.line}: review problem outside a problem set")
        if review_number(node) and not in_group and (sets or node.parent is not main):
            raise ValueError(f"{row['section']}, line {node.line}: mixed or nested numbered review layout")
    check_review_blocks(main, visible, sets, row['section'])
    if sets:
        require(not in_answers,
                f"{row['section']}: separate answer key with problem sets needs explicit association")
        for group in sets:
            problem_items(group, row, index, records)
    else:
        # Keep paragraph and table boundaries. Numbered subparts without a bold
        # leading number stay with their question, as in the source review.
        parts = defaultdict(list)
        answers = defaultdict(list)
        shared = {}
        setup, active = [], []
        destination = parts
        current = None
        for node in as_nodes(main):
            if node.tag == 'nav' or (hidden(node) and not solution(node)):
                continue
            if node.tag in ('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr'):
                if answer_heading(node):
                    destination = answers
                current, active, setup = None, [], []
                continue
            match = review_number(node)
            if match:
                number = int(match[1])
                require(number not in destination, f"{row['section']}: duplicate built review number {number}")
                current = destination[number]
                if destination is parts:
                    if setup:
                        active, setup = setup, []
                    shared[number] = active
            if current is not None:
                current.append(node)
            elif destination is answers and clean(text(node)):
                raise ValueError(f"{row['section']}, line {node.line}: unnumbered review answer")
            elif destination is parts and not solution(node):
                setup.append(node)
        require(not set(answers).difference(parts), f"{row['section']}: unmatched built review answer")
        for number, nodes in parts.items():
            require(not answers[number] or not any(solution(k) for node in nodes for k in node.walk()),
                    f"{row['section']}: multiple answers for review problem {number}")
            records.append(make_item(row, nodes, 'p', number, 'Review', index,
                                     setup=shared[number], answers=answers[number]))
    for record in records:
        if record['status'] != 'extracted':
            continue
        number = int(record['id'].split('-p')[-1])
        record.update(kind='review', id=f'R-{number:02d}', section='Review', source_section=row['section'],
                      title=f"Chapter {row['chapter']} Review, Problem {number}")
    return records, []


def review_items(raw, row):
    """Parse numbered review blocks without overwriting duplicate answers or losing part introductions."""
    chapter = row['chapter']
    label = 'Chapter' if chapter.isdigit() else 'Appendix'
    records = []
    prompts, answers = [], defaultdict(list)
    in_key = False
    current = None
    setup, active = [], []
    for lineno, value in enumerate(raw.splitlines(), 1):
        node = Node('line', line=lineno)
        if re.match(r'^#+\s*Answer key\b', value, re.I):
            in_key, current = True, None
            continue
        if re.match(r'^(?:---+\s*$|#+\s+)', value):
            current, setup, active = None, [], []
            continue
        m = re.match(r'^\*\*(\d+)\.\*\*\s*(.*)', value)
        if m:
            number, current = int(m[1]), [m[2]]
            if in_key:
                answers[number].append((node, current))
            else:
                if any(setup):
                    active = setup
                setup = []
                prompts.append((node, number, current, active))
        elif re.match(r'^\*\*\d+[.)]\s+', value) or (current is None and re.match(r'^\d+[.)]\s+', value)):
            records.append(ambiguous(row, node, 'review', 'unrecognized review numbering, verify block boundaries'))
            if current is not None:
                current.append(value)
        elif current is not None:
            current.append(value)
        elif not in_key:
            setup.append(value)
    known = set()
    for node, number, lines, shared in prompts:
        known.add(number)
        if len(answers[number]) > 1:
            records.append(ambiguous(row, node, 'review', f'duplicate review answer {number}'))
            continue
        body = '\n'.join(lines).strip()
        if not body:
            records.append(ambiguous(row, node, 'review', f'empty review problem {number}'))
            continue
        setup = '\n'.join(shared).strip()
        if setup:
            body = f'## Shared text before this problem\n{setup}\n\n## Problem\n{body}'
        answer = '\n'.join(answers[number][0][1]).strip() if answers[number] else ''
        issues = [] if answer else ['no answer in the review key']
        body += '\n\n## Book answer\n' + (answer or 'UNRESOLVED: no answer in the key.')
        records.append(entry(row, node, 'review', id=f'R-{number:02d}', status='extracted', body=body,
                             title=f'{label} {chapter} Review, Problem {number}', issues=issues, solutions=int(bool(answer))))
    for number in set(answers) - known:
        for node, _ in answers[number]:
            records.append(ambiguous(row, node, 'solution', f'answer for missing review problem {number}'))
    if not prompts:
        records.append(ambiguous(row, Node('line', line=1), 'review', 'no recognized review problems'))
    return sorted(records, key=lambda r: r['line'])


def extract(book, sources, *, verified_pages=None):
    """Return a deterministic ledger plus private files. Ambiguities stay in the ledger, never in the ID map."""
    pages, reviews, records, files = [], [], [], {}
    sources = [dict(r) for r in sources]
    for row in sources:
        try:
            if row['status'] == 'reader':
                if verified_pages is None:
                    source = read_source(book, row)
                else:
                    # Never discover sibling files in a managed conversion.
                    data = verified_pages[row['section']]
                    if digest(data) != row['sha256']:
                        raise ValueError('reader changed after preflight')
                    source = data.decode('utf-8-sig')
                pages.append((row, load(source)))
            elif row['status'] == 'review':
                if verified_pages is not None:
                    raise ValueError('only built reader bytes are eligible')
                reviews.append((row, read_source(book, row)))
        except (ValueError, OSError, RecursionError) as error:
            row.update(status='failed', reason=str(error))
    index = reference_index(pages)
    for row, root in pages:
        if 'chapter_review' in row.get('components', []):
            found, concepts = built_review(root, row, index)
        else:
            found, concepts = page_items(root, row, index)
        files[f"concepts/{row['section']}.md"] = '\n\n'.join(concepts) + '\n'
        records.extend(found)
        if not found:
            row.update(status='skipped', reason='no recognized exercise markup in reader')
    for row, raw in reviews:
        records.extend(review_items(raw, row))
    counts = Counter(rec['id'] for rec in records if 'id' in rec)
    manifest = []
    for rec in records:
        body = rec.pop('body', None)
        title = rec.pop('title', None)
        if body is None:
            continue
        identifier = rec['id']
        if counts[identifier] > 1:
            rec.update(status='ambiguous', reason=f'duplicate item ID {identifier}')
            continue
        files[f'items/{identifier}.md'] = f'# {identifier}: {title}\n\n{body}\n'
        manifest.append(f"{identifier}\t{rec['section']}\t{title}\n")
    files['manifest.tsv'] = ''.join(manifest)
    ledger = {'sources': sources, 'items': records,
              'generated': {key: digest(value.encode()) for key, value in files.items()}}
    return ledger, files


def extract_signed(book, pins, pages):
    """Isolate signed components and reconcile counts before producing any writer files."""
    rows = []
    expected = {}
    for section, pin in pins.items():
        selection = pin['components']
        for name, decision in selection.items():
            expected[section, COMPONENTS[name]] = decision['count']
        rows.append(dict(path=f'{section}.html', section=section, chapter=chapter_of(section), status='reader',
                         sha256=pin['page_sha256'], components=sorted(selection)))
    rows.sort(key=lambda r: ('chapter_review' in r['components'], order(r['section'])))
    require(sum('chapter_review' in r['components'] for r in rows) <= 1, 'conflicting chapter reviews')
    ledger, files = extract(None, rows, verified_pages=pages)
    ledger['binding'] = binding(book, pins)
    for row in ledger['sources']:
        require(row['status'] == 'reader', f"{row['path']}: {row.get('reason', 'failed to read')}")
    observed = Counter()
    for item in ledger['items']:
        section = item.get('source_section', item['section'])
        require(item['status'] == 'extracted',
                f"{section}, line {item['line']}: {item.get('reason', 'unresolved item')}")
        kind = item['kind']
        require((section, kind) in expected, f'{section}: unexpected {kind} item')
        prefix = 'R-' if kind == 'review' else f'{section}-{kind}'
        require(re.fullmatch(re.escape(prefix) + r'\d+', item['id']), f"{section}: unexpected item ID")
        observed[section, kind] += 1
    for key, count in expected.items():
        require(observed[key] == count, f'{key[0]} {key[1]}: signed count {count}, extracted {observed[key]}')
    return ledger, files


def write_split(work, config, ledger, files):
    """Refuse conflicting output. A writer may already have amended any of these files."""
    work = Path(work)
    if work.resolve().is_relative_to(Path(__file__).resolve().parents[2]):
        raise ValueError('Choose an authoring workspace outside the repository')
    book = work / 'book.json'
    if book.exists():
        settings = json.loads(book.read_text(encoding='utf-8'))
        if str(settings.get('chapter')) != str(config['chapter']) or settings.get('slug') != config['slug']:
            raise ValueError('The chapter or slug changed. Choose a fresh workspace.')
    files = dict(files, **{'inventory.json': json.dumps(ledger, ensure_ascii=False, indent=2) + '\n'})
    for filename, body in files.items():
        path = work / filename
        if not path.resolve().is_relative_to(work.resolve()):
            raise ValueError(f'{filename} points outside the workspace')
        if path.exists() and path.read_bytes() != body.encode():
            raise ValueError(f'{filename} differs. Keep the existing workspace and select a fresh --work directory.')
    for folder in ('items', 'concepts', 'q', 'briefs', 'review', 'scratch'):
        (work / folder).mkdir(parents=True, exist_ok=True, mode=0o700)
    if not book.exists():
        files['book.json'] = json.dumps(config, ensure_ascii=False, indent=2) + '\n'
    for filename, body in files.items():
        path = work / filename
        if not path.exists():
            with path.open('x', encoding='utf-8') as stream:
                stream.write(body)


def main():
    os.umask(0o077)
    p = argparse.ArgumentParser()
    p.add_argument('book', type=Path)
    p.add_argument('chapter', type=chapter_id, help='chapter number or appendix letter')
    p.add_argument('--work', type=Path)
    p.add_argument('--slug')
    a = p.parse_args()
    folder = a.book.resolve().name
    suffix = f'-appendix-{a.chapter.lower()}' if isinstance(a.chapter, str) else f'-ch{a.chapter}'
    slug = a.slug or re.sub(r'[^a-z0-9]+', '-', folder.lower()).strip('-') + suffix
    base = os.environ.get('QUESTION_WORK') or os.path.expanduser('~/question-work')
    work = a.work or Path(base) / slug
    if managed_location(work):
        sys.exit('HOLD: use batch.py prepare with explicit cleared section IDs for a managed bank')
    try:
        sources = [r for r in discover(a.book) if r.get('chapter') == str(a.chapter)]
        ledger, files = extract(a.book, sources)
        if (work / 'book.json').is_file():
            old = json.loads((work / 'book.json').read_text(encoding='utf-8'))
            title = old['book']
            slug = a.slug or old['slug']
        else:
            title = book_title(a.book, folder)
        config = dict(slug=slug, book=title, chapter=a.chapter,
                      attribution='FILL IN: source and licence shown on every question')
        write_split(work, config, ledger, files)
    except (ValueError, OSError) as error:
        sys.exit(str(error))
    sizes = [len(data) for filename, data in files.items() if filename.startswith('items/')]
    if not sizes:
        sys.exit(f'No exercises found. See {work}/inventory.json for coverage and source issues.')
    print(f'{len(sizes)} items in {work}; average {sum(sizes) // len(sizes) // 4} tokens, largest {max(sizes) // 4}')
    unresolved = [r['id'] for r in ledger['items'] if r['status'] == 'extracted' and
                  ('UNRESOLVED' in files[f"items/{r['id']}.md"] or any('Figure ' in s for s in r['issues']))]
    if unresolved:
        print('unresolved references:', ' '.join(unresolved))
    for status in ('ambiguous', 'skipped', 'failed'):
        count = sum(r['status'] == status for r in ledger['sources'] + ledger['items'])
        if count:
            print(f'{status}: {count} (see inventory.json)')
    if any(r['status'] in ('ambiguous', 'failed') for r in ledger['sources'] + ledger['items']):
        sys.exit(1)


if __name__ == '__main__':
    main()
