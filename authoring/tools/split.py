#!/usr/bin/env python3
"""Splits one chapter of a bookSHelf book into one small file per exercise.

    python3 split.py <book project dir> <chapter> [--work DIR] [--slug NAME]

Writes items/<ID>.md, concepts/<section>.md (the section's definitions and rules), manifest.tsv and,
if missing, book.json into the work folder."""
import argparse, glob, html, json, os, re, sys
from html.parser import HTMLParser

VOID = {'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'}
SKIP = {'script', 'style', 'svg', 'nav', 'video', 'audio'}
SECTION = r'(?:\d+|[A-Z])\.\d+'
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
    def __init__(self, tag, attrs=(), parent=None):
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
        if tag == 'p' and self.at.tag == 'p':
            self.at = self.at.parent
        node = Node(tag, attrs, self.at)
        self.at.kids.append(node)
        if tag not in VOID:
            self.at = node

    def handle_startendtag(self, tag, attrs):
        self.at.kids.append(Node(tag, attrs, self.at))

    def handle_endtag(self, tag):
        node = self.at
        while node is not self.root and node.tag != tag:
            node = node.parent
        if node is not self.root:
            self.at = node.parent

    def handle_data(self, data):
        self.at.kids.append(data)


def text(node):
    if isinstance(node, str):
        return re.sub(r'\s+', ' ', node)
    # A drawn figure is kept as its description, which holds the values a question may need.
    if node.tag == 'svg' and node.attrs.get('aria-label'):
        return f"\n[FIGURE: {node.attrs['aria-label']}]\n"
    if node.tag in SKIP:
        return ''
    if node.tag == 'img':
        alt = node.attrs.get('alt') or ''
        return f"\n[FIGURE: {alt or os.path.basename(node.attrs.get('src', ''))}]\n"
    inner = ''.join(text(k) for k in node.kids)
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


def clean(s):
    s = re.sub(r'[ \t]+', ' ', s)
    s = re.sub(r' *\n *', '\n', s)
    return re.sub(r'\n{2,}', '\n\n', s).strip()


def table_captions(root):
    """'2.2.1' -> table node, for items that point at a table elsewhere on the page."""
    out = {}
    for n in root.walk():
        if n.tag != 'table':
            continue
        for k in n.kids:
            if isinstance(k, Node) and k.tag == 'caption':
                m = re.search('Table ' + REFERENCE, clean(text(k)))
                if m:
                    out.setdefault(m[1], n)
    return out


def with_references(body, node, tables):
    """Appends tables the item names but does not contain; flags what cannot be attached."""
    inside = {id(n) for n in node.walk()}
    for number in dict.fromkeys(re.findall('Table ' + REFERENCE, body)):
        table = tables.get(number)
        if table is None:
            body += f'\n\n> UNRESOLVED: Table {number} is referenced but not in this chapter.'
        elif id(table) not in inside:
            body += f'\n\n## Table {number} (from elsewhere in the chapter)\n{clean(text(table))}'
    for number in dict.fromkeys(re.findall('Figure ' + REFERENCE, body)):
        body += f'\n\n> NOTE: Figure {number} is referenced. The question must not depend on the picture.'
    return body


def load(path):
    tree = Tree()
    tree.feed(open(path, encoding='utf-8').read())
    return next((n for n in tree.root.walk() if n.tag == 'main'), tree.root)


def page_items(main, section, tables, path):
    items, concepts = [], []
    for node in main.walk():
        if node.tag != 'div':
            continue
        if node.has('example'):
            title = next((clean(text(n)) for n in node.walk() if n.has('example-title')), '')
            m = re.match(rf'(Example|Try It Now)\s+{SECTION}\.(\d+)', title)
            if m:
                kind = 'ex' if m[1] == 'Example' else 'tin'
                items.append((f'{section}-{kind}{int(m[2]):02d}', title,
                              with_references(clean(text(node)), node, tables)))
        elif node.has('definition') or node.has('important-rule'):
            concepts.append(clean(text(node)))
        elif node.has('problem-set'):
            setup = []
            after_problem = False
            for kid in node.kids:
                if not isinstance(kid, Node):
                    continue
                if not kid.has('problem'):
                    if after_problem:
                        setup, after_problem = [], False
                    if clean(text(kid)):
                        setup.append(kid)
                    continue
                after_problem = True
                body = clean(text(kid))
                m = re.search(r'Problem (\d+)\.', body)
                if not m:
                    sys.exit(f'{path}: a problem without a number: {body[:80]}')
                body = with_references(body, kid, tables)
                if setup:
                    shared = '\n\n'.join(clean(text(n)) for n in setup)
                    body = f'## Shared text before this problem (use it only if the problem needs it)\n{shared}\n\n## Problem\n{body}'
                items.append((f'{section}-p{int(m[1]):02d}', f'Problem Set {section}, Problem {int(m[1])}', body))
    return items, concepts


def review_items(path, chapter):
    """Chapter_N_Review.md: **n.** blocks, then an answer key numbered the same way."""
    raw = open(path, encoding='utf-8').read()
    parts = re.split(r'^#+\s*Answer key.*$', raw, maxsplit=1, flags=re.M | re.I)

    def blocks(chunk):
        pieces = re.split(r'^\*\*(\d+)\.\*\*', chunk, flags=re.M)
        return {int(pieces[i]): re.split(r'^(?:---|#)', pieces[i + 1], maxsplit=1, flags=re.M)[0].strip()
                for i in range(1, len(pieces), 2)}

    answers = blocks(parts[1]) if len(parts) > 1 else {}
    label = 'Appendix' if isinstance(chapter, str) else 'Chapter'
    out = []
    for n, body in blocks(parts[0]).items():
        answer = answers.get(n, 'UNRESOLVED: no answer in the key.')
        out.append((f'R-{n:02d}', f'{label} {chapter} Review, Problem {n}', f'{body}\n\n## Book answer\n{answer}'))
    return out


def main():
    p = argparse.ArgumentParser()
    p.add_argument('book')
    p.add_argument('chapter', type=chapter_id, help='chapter number or appendix letter')
    p.add_argument('--work')
    p.add_argument('--slug')
    a = p.parse_args()
    folder = os.path.basename(os.path.normpath(a.book))
    appendix = isinstance(a.chapter, str)
    suffix = f'-appendix-{a.chapter.lower()}' if appendix else f'-ch{a.chapter}'
    slug = a.slug or re.sub(r'[^a-z0-9]+', '-', folder.lower()).strip('-') + suffix
    base = os.environ.get('QUESTION_WORK') or os.path.expanduser('~/question-work')
    work = a.work or os.path.join(base, slug)
    config = f'{work}/book.json'
    title_for_new_bank = None if os.path.exists(config) else book_title(a.book, folder)
    for d in ('items', 'concepts', 'q', 'briefs', 'review', 'scratch'):
        os.makedirs(os.path.join(work, d), exist_ok=True)

    pages = []
    source = a.book
    if appendix and os.path.isdir(os.path.join(a.book, 'appendix', 'html')):
        source = os.path.join(a.book, 'appendix')
    for path in sorted(glob.glob(f'{glob.escape(source)}/html/{a.chapter}.*.html')):
        m = re.match(SECTION, os.path.basename(path))
        if m:
            pages.append((m[0], path, load(path)))
    # One index for the whole chapter: a problem may use a table from an earlier section.
    tables = {}
    for _, _, main_node in pages:
        for number, table in table_captions(main_node).items():
            tables.setdefault(number, table)
    items = []
    for section, path, main_node in pages:
        found, concepts = page_items(main_node, section, tables, path)
        items += [(i, section, t, body) for i, t, body in found]
        open(f'{work}/concepts/{section}.md', 'w', encoding='utf-8').write('\n\n'.join(concepts) + '\n')
    label = 'Appendix' if appendix else 'Chapter'
    review = f'{source}/{label}_{a.chapter}_Review.md'
    if os.path.exists(review):
        items += [(i, 'Review', t, body) for i, t, body in review_items(review, a.chapter)]
    if not items:
        sys.exit('No exercises found. Is this a bookSHelf project folder with that chapter?')
    ids = [i[0] for i in items]
    if len(ids) != len(set(ids)):
        sys.exit('Duplicate ids: ' + ' '.join(sorted({i for i in ids if ids.count(i) > 1})))
    for i, section, title, body in items:
        open(f'{work}/items/{i}.md', 'w', encoding='utf-8').write(f'# {i}: {title}\n\n{body}\n')
    with open(f'{work}/manifest.tsv', 'w', encoding='utf-8') as f:
        f.writelines(f'{i}\t{section}\t{html.unescape(title)}\n' for i, section, title, _ in items)
    if title_for_new_bank is not None:
        with open(config, 'x', encoding='utf-8') as f:
            json.dump({'slug': slug, 'book': title_for_new_bank, 'chapter': a.chapter,
                       'attribution': 'FILL IN: source and licence shown on every question'}, f, indent=2)
    sizes = [len(body) for *_, body in items]
    print(f'{len(items)} items in {work}; average {sum(sizes) // len(sizes) // 4} tokens, largest {max(sizes) // 4}')
    unresolved = [i for i, _, _, body in items if 'UNRESOLVED' in body]
    if unresolved:
        print('unresolved references:', ' '.join(unresolved))


if __name__ == '__main__':
    main()
