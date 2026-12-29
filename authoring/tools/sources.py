"""Identify bookSHelf reader inputs, separate build byproducts and pin source bytes."""
from collections import Counter
import hashlib
import json
from pathlib import Path
import re

CHAPTER = r'(?:[0-9]+|[A-Z])'
SECTION = rf'{CHAPTER}\.[0-9]+'
PAGE = re.compile(rf'({SECTION})(?:[ _-].*)?\.html$')
REVIEW = re.compile(rf'(Chapter|Appendix)_({CHAPTER})_Review\.md$')
# Include credits in revision identity even when they are not embedded in a page.
METADATA = ('book_manifest.yaml', 'source_access.yaml', 'SOURCES.md', 'attribution.md')


def order(value):
    """Chapter zero, other numbers, appendices, then review."""
    if re.fullmatch(r'review-\d+', str(value)):
        return ((0, int(value.split('-')[1])), (2, 0))
    return tuple((0, int(part)) if part.isdigit() else (1, part) for part in str(value).split('.'))


def digest(data):
    return hashlib.sha256(data).hexdigest()


def signature(value):
    return digest(json.dumps(value, sort_keys=True, ensure_ascii=False, separators=(',', ':')).encode())


def source_row(book, path, **fields):
    name = path.relative_to(book).as_posix()
    try:
        if not path.resolve().is_relative_to(book.resolve()) or not path.is_file():
            raise ValueError('not a regular file within the project')
        return dict(path=name, sha256=digest(path.read_bytes()), **fields)
    except (OSError, ValueError) as error:
        return dict(fields, path=name, status='failed', reason=str(error))


def discover(book):
    """Look at direct reader pages only. Do not walk source files, decks or assembled copies."""
    book = Path(book)
    if not book.is_dir():
        raise ValueError(f'no book project directory at {book}')
    rows = []
    for filename in METADATA:
        path = book / filename
        if path.exists():
            rows.append(source_row(book, path, status='metadata'))
    for folder in (book, book / 'appendix'):
        for path in sorted((folder / 'html').glob('*.html')):
            match = PAGE.fullmatch(path.name)
            if not match:
                assembled = re.fullmatch(r'Chapter_(\d+)_assembled\.html', path.name)
                named = re.match(rf'(?:(?:Chapter|Appendix)[ _-])?({CHAPTER})[. _-]', path.name, re.I)
                chapter = dict(chapter=named[1].upper()) if named else {}
                rows.append(source_row(book, path, status='skipped' if assembled else 'ambiguous',
                                       **chapter,
                                       reason='assembled chapter copy' if assembled else 'unrecognized reader filename'))
                continue
            section = match[1]
            attrs = dict(section=section, chapter=section.split('.')[0], status='reader')
            if path.name.endswith('_body.html') and path.with_name(path.name[:-10] + '.html').is_file():
                attrs.update(status='skipped', reason='body fragment with corresponding full reader')
            rows.append(source_row(book, path, **attrs))
        for path in sorted(folder.glob('*_Review.md')):
            match = REVIEW.fullmatch(path.name)
            if not match or (match[1] == 'Chapter') != match[2].isdigit():
                named = re.match(rf'(?:Chapter|Appendix)[ _-]({CHAPTER})[. _-]', path.name, re.I)
                chapter = dict(chapter=named[1].upper()) if named else {}
                rows.append(source_row(book, path, status='ambiguous', **chapter, reason='unrecognized review filename'))
                continue
            rows.append(source_row(book, path, chapter=match[2], section='Review', status='review'))
    # A dedicated appendix has always taken priority over the root fallback.
    appendices = {(r['chapter'], r['section']) for r in rows if r['path'].startswith('appendix/')
                  and r['status'] in ('reader', 'review') and r['chapter'].isalpha()}
    for row in rows:
        if (row.get('chapter'), row.get('section')) in appendices and not row['path'].startswith('appendix/'):
            row.update(status='skipped', reason='fallback copy superseded by dedicated appendix')
    counts = Counter((r['chapter'], r['section']) for r in rows if r['status'] in ('reader', 'review'))
    for row in rows:
        if row['status'] in ('reader', 'review') and counts[row['chapter'], row['section']] > 1:
            row.update(status='ambiguous', reason='multiple source files for the same section')
    return sorted(rows, key=lambda r: (order(r.get('chapter', '')), order(r.get('section', '')), r['path']))


def read_source(book, row):
    data = (Path(book) / row['path']).read_bytes()
    if digest(data) != row['sha256']:
        raise ValueError('source changed during extraction, retry with a stable revision')
    return data.decode('utf-8-sig')
