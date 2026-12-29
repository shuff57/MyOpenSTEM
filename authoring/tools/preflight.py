#!/usr/bin/env python3
"""Read-only text preflight for a managed book conversion. Never writes clearance or approvals."""
import argparse
from datetime import datetime
import hashlib
from html.parser import HTMLParser
import json
from pathlib import Path
import re
import sys

if __package__:
    from .sources import SECTION, digest, order, signature
else:
    from sources import SECTION, digest, order, signature

BOOK = re.compile(r'[a-z0-9][a-z0-9-]*')
FIELDS = ('source', 'page', 'build_proof', 'check_proof', 'verification_proof')
HASH = re.compile(r'[0-9a-f]{64}')
COMPONENTS = {'problems': 'p', 'examples': 'ex', 'tins': 'tin', 'chapter_review': 'review'}
IDENTIFIER = re.compile(rf'(?:{SECTION}|review-(?:0|[1-9]\d*))')


class Hold(ValueError):
    """The requested inputs are not eligible for this stage."""


def require(test, reason):
    if not test:
        raise Hold(reason)


def unique_pairs(pairs):
    row = {}
    for name, value in pairs:
        require(name not in row, f'duplicate JSON field {name}')
        row[name] = value
    return row


def read_json(path):
    try:
        require(path.is_file() and not path.is_symlink(), f'missing or unsafe {path.name}')
        return json.loads(path.read_bytes(), object_pairs_hook=unique_pairs)
    except (OSError, UnicodeError, json.JSONDecodeError) as e:
        raise Hold(f'cannot read {path.name}: {e}') from e


def current_bytes(path, label):
    try:
        require(path.is_absolute() and path.is_file() and not path.is_symlink(), f'{label} needs an absolute file path')
        value = path.read_bytes()
    except (OSError, ValueError) as e:
        raise Hold(f'{label}: {e}') from e
    require(value.strip(), f'{label} is empty')
    return value


class PageHeading(HTMLParser):
    """Check the identifier on the built student page, not just the name of its file."""
    def __init__(self):
        super().__init__()
        self.headings = []
        self.inside = False

    def handle_starttag(self, tag, attrs):
        if tag == 'h1':
            self.headings.append('')
            self.inside = True

    def handle_endtag(self, tag):
        if tag == 'h1':
            self.inside = False

    def handle_data(self, data):
        if self.inside:
            self.headings[-1] += data


def chapter_of(section):
    return section.removeprefix('review-').split('.')[0]


def chapter_slug(book, chapter):
    return book + (f'-ch{chapter}' if chapter.isdigit() else f'-appendix-{chapter.lower()}')


def selections(sections, components):
    """Build an explicit product or a per-section list. Never infer 'all'."""
    request = {}
    require(sections, 'name at least one section')
    for value in sections:
        section, sep, names = value.partition(':')
        require(IDENTIFIER.fullmatch(section), f'invalid section ID {section}')
        require(section not in request, f'duplicate request for {section}')
        require(not (sep and components), 'choose either per-section names or --component')
        selected = names.split(',') if sep else components
        require(selected and len(set(selected)) == len(selected), f'{section}: missing or repeated component')
        require(set(selected) <= COMPONENTS.keys(), f'{section}: unknown component')
        if 'chapter_review' in selected:
            require(len(selected) == 1, 'chapter reviews need a separate section')
        else:
            require(not section.startswith('review-'), 'a review section only permits chapter_review')
        request[section] = sorted(selected)
    return request


def page_identity(path, raw, section, review):
    require(path.suffix.lower() in ('.htm', '.html'), 'page must be built HTML')
    named = re.match(rf'({SECTION})(?=[ _.-]|$)', path.name)
    require(not named or named[1] == section, 'page filename disagrees with section')
    parser = PageHeading()
    parser.feed(raw.decode('utf-8-sig'))
    parser.close()
    require(len(parser.headings) == 1, 'page must have one unambiguous section heading')
    title = ' '.join(parser.headings[0].split())
    heading = re.search(rf'(?<![\w.])({SECTION})(?!\w|\.\d)', title)
    chapter = chapter_of(section)
    named_chapters = re.findall(r'\b(?:Chapter|Appendix)\s+(\d+|[A-Z])\b', title, re.I)
    if section.startswith('review-'):
        require(review, 'unnumbered review cannot supply ordinary items')
        require(not heading and named_chapters == [chapter], 'unnumbered review heading disagrees with chapter')
    else:
        require(heading and heading[1] == section and not title[:heading.start()].strip(' #.:-'),
                'built page heading disagrees with section')
    if review:
        require(not named_chapters or named_chapters == [chapter], 'review heading disagrees with chapter')
        label = title[heading.end():].strip(' #.:-–—') if heading else title
        role = 'Chapter' if chapter.isdigit() else 'Appendix'
        dedicated = rf'(?:{role}(?:\s+{chapter})?[\s:–—-]+Review|Review\s+of\s+{role}\s+{chapter})\b'
        require(re.match(dedicated, label, re.I) or label.casefold() == 'review',
                'expected a dedicated built chapter review')
    else:
        # A lesson may review a topic. A review of a chapter, or a page
        # whose only role is "review", cannot supply ordinary section items.
        lesson = title[heading.end():].strip(' #.:-–—')
        topical = re.match(r'Review\s+of\s+(?!(?:Chapter|Appendix)\b)\w', lesson, re.I)
        require(topical or not re.search(r'\breview\b', lesson, re.I), 'review cannot authorize ordinary items')


def positive_rows(root):
    """Only the independent coordinator maintains this file. Evidence is never a substitute."""
    listing = read_json(root / 'checks/text-gate/eligible.json')
    require(isinstance(listing, dict) and listing.get('status') == 'cleared', 'coordinator list is on hold')
    sections = listing.get('sections')
    require(isinstance(sections, list), 'invalid coordinator section list')
    rows = {}
    for row in sections:
        require(isinstance(row, dict), 'invalid coordinator row')
        key = row.get('book'), row.get('section')
        require(isinstance(key[0], str) and BOOK.fullmatch(key[0]) and
                isinstance(key[1], str) and IDENTIFIER.fullmatch(key[1]), 'invalid book or section in positive list')
        require(key not in rows, f'duplicate coordinator row for {key[0]} {key[1]}')
        for field in FIELDS:
            value = row.get(field + '_sha256')
            require(isinstance(value, str) and HASH.fullmatch(value), f'{key[0]} {key[1]}: no valid {field} digest')
        rows[key] = row
    return rows


def checked_signoffs(pin, record, book, section, components, inputs):
    signed = {}
    for name in components:
        target = f'{book} {section} {name}'
        for source in (pin, record):
            require(isinstance(source.get('components'), dict) and isinstance(source['components'].get(name), dict),
                    f'{target}: missing component signoff')
        expected = pin['components'][name]
        actual = record['components'][name]
        require(actual.get('signed_off') is True, f'{target}: worker has not signed off')
        require(expected.get('worker') == actual.get('worker') == f'book-{book}', f'{target}: worker mismatch')
        count = actual.get('count')
        require(type(count) is int and count > 0 and type(expected.get('count')) is int and expected['count'] == count,
                f'{target}: zero, invalid or mismatched count')
        stamp = actual.get('signed_at')
        require(isinstance(stamp, str) and stamp == expected.get('signed_at'), f'{target}: signoff date mismatch')
        try:
            require(datetime.fromisoformat(stamp.replace('Z', '+00:00')).tzinfo is not None,
                    f'{target}: missing time zone')
        except ValueError as e:
            raise Hold(f'{target}: invalid ISO-8601 signoff time') from e
        require(isinstance(actual.get('proof'), str), f'{target}: missing worker proof')
        proof = Path(actual['proof'])
        raw = current_bytes(proof, f'{target} proof')
        require(proof.resolve() not in inputs, f'{target}: an input cannot serve as worker proof')
        observed = digest(raw)
        require(expected.get('proof_sha256') == observed and actual.get('proof_sha256', observed) == observed,
                f'{target}: worker proof SHA-256 differs from clearance')
        signed[name] = dict(count=count, worker=actual['worker'], signed_at=stamp, proof_sha256=observed)
    return signed


def verify_section(root, book, section, components):
    """Return the exact built bytes and revision pins after checking five independent file digests."""
    root = Path(root).resolve()
    require(isinstance(book, str) and BOOK.fullmatch(book), 'invalid book ID')
    require(isinstance(section, str) and IDENTIFIER.fullmatch(section), 'expected an exact section string')
    components = selections([section], components)[section]
    review = 'chapter_review' in components
    target = f'{book} {section}'
    pin = positive_rows(root).get((book, section))
    require(pin is not None, f'{target}: no explicit coordinator clearance')
    report = read_json(root / 'checks/text-gate' / f'{book}.json')
    require(isinstance(report, dict) and isinstance(report.get('sections'), list), f'{target}: invalid evidence list')
    records = [r for r in report['sections'] if isinstance(r, dict) and r.get('section') == section]
    require(len(records) == 1, f'{target}: missing or duplicate evidence')
    record = records[0]
    require(record.get('book', book) == book, f'{target}: evidence book mismatch')
    chapter = chapter_of(section)
    for row in (record, pin):
        require(str(row.get('chapter', None if review else chapter)) == chapter, f'{target}: missing or wrong chapter')
        signed = row.get('components')
        require(isinstance(signed, dict) and signed, f'{target}: missing component signoff')
        require(set(signed) <= COMPONENTS.keys(), f'{target}: unknown component')
        require('chapter_review' not in signed or set(signed) == {'chapter_review'},
                f'{target}: mixed review and section signoffs')
    for flag in ('built', 'passed', 'verified'):
        require(record.get(flag) is True, f'{target}: {flag} is not true')
    require(record.get('unresolved') == [], f'{target}: unresolved or unreported issues')
    scope = record.get('scope')
    require(isinstance(scope, str) and scope.strip(), f'{target}: missing verification scope')
    pins = {}
    paths = {}
    for field in FIELDS:
        value = record.get(field)
        require(isinstance(value, str) and value, f'{target}: missing {field} path')
        path = Path(value)
        raw = current_bytes(path, f'{target} {field}')
        paths[field] = path.resolve()
        key = field + '_sha256'
        observed = digest(raw)
        require(observed == pin[key], f'{target}: {field} SHA-256 differs from clearance')
        if field in ('source', 'page') or key in record:
            require(record.get(key) == observed, f'{target}: {field} SHA-256 differs from evidence')
        pins[key] = observed
        if field == 'page':
            page_identity(path, raw, section, review)
            page = raw
        if field == 'source':
            named = re.match(rf'({SECTION})(?=[ _.-]|$)', path.name)
            require(not named or named[1] == section, f'{target}: source filename disagrees with section')
            review_source = re.match(r'Chapter_(\d+)_Review\b', path.name, re.I)
            require(not review_source or (review and review_source[1] == chapter),
                    f'{target}: wrong chapter review source')
    inputs = {paths['source'], paths['page']}
    require(len(inputs) == 2, f'{target}: source and built page must be separate files')
    require(not inputs.intersection(paths[f] for f in FIELDS[2:]), f'{target}: inputs cannot serve as their own proof')
    pins['components'] = checked_signoffs(pin, record, book, section, components, inputs)
    return pins, page


def verify_sections(root, book, request):
    require(isinstance(request, dict) and request, 'empty section request')
    return {section: verify_section(root, book, section, request[section]) for section in sorted(request, key=order)}


def managed_location(work):
    """The managed directory is authoritative even for legacy work without a binding."""
    work = Path(work).resolve()
    for parent in work.parents:
        if parent.name == 'banks':
            return parent.parent, work.relative_to(parent).parts[0]
    return None


def binding(book, pins):
    return signature({'book': book, 'sections': pins})


def check_native(work, identity):
    ids = {r.split('\t')[0] for r in (work / 'manifest.tsv').read_text(encoding='utf-8').splitlines()}
    for folder in ('q', 'probes'):
        require(not (work / folder).is_symlink(), f'{folder} must be local')
    for path in sorted((work / 'q').glob('*.q')):
        require(path.stem in ids, f'unexpected question {path.stem} outside signed component')
        require(path.is_file() and not path.is_symlink(), 'question file must be local')
        header = path.read_text(encoding='utf-8').split('\n=== ', 1)[0]
        stamps = re.findall(r'^SOURCE:[ \t]*(.*)$', header, re.M)
        require(stamps == [identity], f'{path.stem}: missing or stale SOURCE binding')


def workspace(work, stage='plan', *, preparing=False):
    """All sections are checked, including shared context. No inherited clearance for old banks."""
    work = Path(work).resolve()
    location = managed_location(work)
    settings = work / 'book.json'
    if not location and not settings.exists():
        return None  # ordinary guide examples and unmanaged synthetic fixtures
    config = read_json(settings)
    require(isinstance(config, dict), 'invalid book.json')
    if not location and 'text_gate' not in config:
        return None
    require(location, 'a managed workspace must stay under its original banks directory')
    root, book = location
    gate = config.get('text_gate')
    require(isinstance(gate, dict) and gate.get('schema') == 1, 'unbound or held workspace, prepare from current cleared pages')
    require(gate.get('book') == book and gate.get('root') == str(root), 'wrong book or clearance root')
    pins = gate.get('sections')
    require(isinstance(pins, dict) and pins, 'no bound sections')
    pages = {}
    for section, expected in pins.items():
        chapter = chapter_of(section)
        require(chapter == str(config.get('chapter')), f'{section}: wrong workspace chapter')
        require(isinstance(expected, dict) and isinstance(expected.get('components'), dict), 'unbound component')
        current, pages[section] = verify_section(root, book, section, list(expected['components']))
        require(current == expected, f'{section}: changed clearance, prepare a fresh workspace')
    identity = binding(book, pins)
    require(identity == gate.get('binding'), 'workspace binding mismatch')
    inventory = work / 'inventory.json'
    require(digest(current_bytes(inventory, 'inventory')) == gate.get('inventory_sha256'), 'inventory changed')
    ledger = read_json(inventory)
    require(isinstance(ledger, dict) and ledger.get('binding') == identity, 'inventory binding mismatch')
    # Recreate only the signed families in memory. Even a swapped, self-consistent
    # manifest and inventory must agree with the verified built page bytes.
    if __package__:
        from .split import extract_signed
    else:
        from split import extract_signed
    rebuilt, _ = extract_signed(book, pins, pages)
    require(ledger == rebuilt, 'inventory differs from the signed components on the built pages')
    generated = ledger.get('generated')
    require(isinstance(generated, dict) and 'manifest.tsv' in generated, 'missing manifest identity')
    for rel, expected in generated.items():
        require(re.fullmatch(r'manifest\.tsv|(?:items|concepts)/[A-Za-z0-9_.-]+\.md', rel), 'invalid extraction path')
        path = work / rel
        require(path.resolve().is_relative_to(work) and not path.is_symlink() and path.is_file()
                and digest(path.read_bytes()) == expected, f'changed or missing extraction file {rel}')
    source_map = {s['section']: s['sha256'] for s in ledger.get('sources', [])}
    require(source_map == {s: p['page_sha256'] for s, p in pins.items()}, 'inventory is not derived from pinned built pages')
    for row in (work / 'manifest.tsv').read_text(encoding='utf-8').splitlines():
        fields = row.split('\t', 2)
        require(len(fields) == 3 and f'items/{fields[0]}.md' in generated,
                'unbound manifest item or section')
    slug = chapter_slug(book, str(config['chapter']))
    require(config.get('slug') == slug and work.parent == root / 'banks' / book / 'conversion' / slug,
            'wrong conversion directory or chapter slug')
    require((preparing and work.name.startswith('.prepare-')) or work.name == signature(config),
            'book settings changed, prepare a new revision')
    for folder in ('briefs', 'scratch', 'items', 'concepts', 'review', 'q', 'probes'):
        require(not (work / folder).is_symlink(), f'{folder} must be a local directory')
    for name in ('plan.tsv', 'groups.tsv'):
        require(not (work / name).is_symlink(), f'{name} must be a local file')
    if stage in ('check', 'pack', 'compare', 'seed'):
        check_native(work, identity)
    return identity


def input_digest(work):
    """Content identity shared by PHP, pack receipts and private blind comparisons."""
    work = Path(work)
    files = [work / 'manifest.tsv', *work.glob('q/*.q'), *work.glob('probes/*.json')]
    if (work / 'book.json').exists():
        files.append(work / 'book.json')
    if (work / 'groups.tsv').exists():
        files.append(work / 'groups.tsv')
    payload = hashlib.sha256()
    for path in sorted(files):
        require(not path.is_symlink() and path.is_file(), 'unsafe check input')
        payload.update(f'{path.relative_to(work).as_posix()}\0{digest(path.read_bytes())}\n'.encode())
    return payload.hexdigest()


def receipt(work, stage):
    """Bind the wrapper's successful, live preflight to the exact files mounted in PHP."""
    if workspace(work, stage) is None:
        return 'unmanaged'
    return input_digest(work)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--root', type=Path)
    parser.add_argument('--book')
    parser.add_argument('--section', action='append')
    parser.add_argument('--component', action='append', choices=list(COMPONENTS))
    parser.add_argument('--work', type=Path)
    parser.add_argument('--stage', choices=['plan', 'write', 'check', 'pack', 'compare', 'seed'], default='plan')
    parser.add_argument('--receipt', action='store_true', help=argparse.SUPPRESS)
    args = parser.parse_args()
    try:
        if args.work:
            require(not any([args.root, args.book, args.section, args.component]), 'do not mix workspace and section checks')
            work = args.work.resolve(strict=True)
            if args.receipt:
                print(receipt(work, args.stage))
                return
            identity = workspace(work, args.stage)
            require(identity, 'this is not a bound book workspace')
            print(f'Current text preflight passed for {args.stage}, source binding {identity}')
        else:
            require(args.root and args.book and args.section and not args.receipt, 'supply --root, --book and --section')
            pages = verify_sections(args.root, args.book, selections(args.section, args.component))
            for section, (pins, _) in pages.items():
                print(f"{args.book} {section}: current text evidence matched {pins['page_sha256']}")
    except (ValueError, OSError, KeyError, TypeError) as e:
        sys.exit(f'HOLD: {e}')


if __name__ == '__main__':
    main()
