#!/usr/bin/env python3
"""Prepare exact book sections for private authoring. No approvals, web sessions or databases."""
import argparse
from collections import Counter, defaultdict
from contextlib import contextmanager
import fcntl
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile

if __package__:
    from . import preflight, split
    from .sources import digest, order, signature, SECTION
else:
    import preflight
    import split
    from sources import digest, order, signature, SECTION

TOOLS = Path(__file__).resolve().parent


def private_directory(path):
    path = path.resolve()
    preflight.require(not path.is_relative_to(TOOLS.parents[1]), 'choose a private directory outside the checkout')
    path.mkdir(mode=0o700, parents=True, exist_ok=True)
    stats = path.stat()
    preflight.require(stats.st_uid == os.getuid() and not stats.st_mode & 0o077, f'{path} must be private (0700)')
    return path


@contextmanager
def exclusive(directory):
    """Serialize local conversions without installing a service or leaving lock files."""
    fd = os.open(directory, os.O_DIRECTORY | os.O_RDONLY)
    try:
        try:
            fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError as e:
            raise ValueError(f'another conversion is active in {directory}') from e
        yield
    finally:
        os.close(fd)


def as_json(value):
    return (json.dumps(value, ensure_ascii=False, indent=2) + '\n').encode()


def write_json(path, value):
    data = as_json(value)
    if path.is_file() and not path.is_symlink() and path.read_bytes() == data:
        return
    with tempfile.NamedTemporaryFile(dir=path.parent, delete=False) as temp:
        temp.write(data)
    try:
        os.replace(temp.name, path)
    finally:
        Path(temp.name).unlink(missing_ok=True)


def make_chapter(root, book, chapter, title, credit, license_id, pages, extraction):
    pins = {s: values[0] for s, values in pages.items()}
    identity = preflight.binding(book, pins)
    slug = preflight.chapter_slug(book, chapter)
    inventory, files = extraction
    gate = dict(schema=1, book=book, root=str(root), sections=pins, binding=identity,
                inventory_sha256=digest(as_json(inventory)))
    config = dict(slug=slug, book=title, chapter=split.chapter_id(chapter), attribution=credit,
                  license=license_id, text_gate=gate)
    parent = root / 'banks' / book / 'conversion' / slug
    preflight.require(parent.resolve() == parent, 'unsafe bank output location')
    private_directory(parent)
    work = parent / signature(config)
    with exclusive(parent):
        if not work.exists():
            with tempfile.TemporaryDirectory(dir=parent, prefix='.prepare-') as tmp:
                split.write_split(tmp, config, inventory, files)
                preflight.workspace(tmp, 'plan', preparing=True)
                os.rename(tmp, work)
        preflight.require(work.is_dir() and not work.is_symlink(), 'unsafe chapter workspace')
        preflight.require(preflight.read_json(work / 'book.json') == config, 'book settings changed, preserve this revision')
        preflight.workspace(work, 'plan')
    return work


def prepare(root, book, request, title, credit, license_id=0):
    root = Path(root).resolve(strict=True)
    for desc, value in [('title', title), ('attribution', credit)]:
        preflight.require(isinstance(value, str) and value.strip() and value == ' '.join(value.split())
                          and not re.match(r'^(?:FILL IN|TBD|TODO|unknown|pending)\b', value, re.I),
                          f'provide a plain, single-line {desc}')
    preflight.require(type(license_id) is int and 0 <= license_id <= 5, 'invalid application license ID')
    # Validate the entire request before making the first workspace.
    verified = preflight.verify_sections(root, book, request)
    chapters = defaultdict(dict)
    for section, data in verified.items():
        chapters[preflight.chapter_of(section)][section] = data
    extracted = {chapter: split.extract_signed(book, {s: v[0] for s, v in pages.items()},
                                              {s: v[1] for s, v in pages.items()})
                 for chapter, pages in chapters.items()}
    return [make_chapter(root, book, chapter, title, credit, license_id, pages, extracted[chapter])
            for chapter, pages in chapters.items()]


def audit(root, book, request, output):
    """Metadata only. Never split, write briefs, open banks or use an unlisted source as content."""
    preflight.require(preflight.BOOK.fullmatch(book), 'invalid book ID')
    rows = []
    for section in sorted(request, key=order):
        row = dict(section=section, requested=request[section])
        try:
            pins, _ = preflight.verify_section(root, book, section, request[section])
            row.update(status='evidence_matched', **pins)
        except (ValueError, OSError, TypeError, KeyError) as err:
            row.update(status='held', reason=str(err))
        rows.append(row)
    totals = dict(Counter(r['status'] for r in rows))
    report = dict(book=book, requested=len(rows), totals=totals, sections=rows)
    for reserved in ('checks/text-gate', 'banks'):
        preflight.require(not output.resolve().is_relative_to((Path(root) / reserved).resolve()),
                          'choose a separate private audit area')
    folder = private_directory(output)
    path = folder / (book + '.json')
    data = as_json(report)
    with exclusive(folder):
        if path.exists() or path.is_symlink():
            preflight.require(path.is_file() and not path.is_symlink() and path.read_bytes() == data,
                              'existing report differs, choose a fresh audit output directory')
        else:
            write_json(path, report)
    print(f'{book}: {totals} ({path})')
    return not totals.get('held')


def main():
    os.umask(0o077)
    parser = argparse.ArgumentParser(description=__doc__)
    sub = parser.add_subparsers(dest='command', required=True)
    census = sub.add_parser('survey', help='inventory committed project metadata and current signed evidence')
    census.add_argument('--root', required=True, type=Path)
    census.add_argument('--catalog', required=True, type=Path)
    census.add_argument('--repo', required=True, type=Path)
    census.add_argument('--revision', required=True)
    census.add_argument('--output', required=True, type=Path)
    inspect = sub.add_parser('audit', help='check evidence only, without question production')
    start = sub.add_parser('prepare', help='split named, cleared built pages into a new bound workspace')
    for cmd in (inspect, start):
        cmd.add_argument('--root', required=True, type=Path)
        cmd.add_argument('--book', required=True)
        cmd.add_argument('--section', action='append', required=True, help='exact ID, repeat for additional sections')
        cmd.add_argument('--component', action='append', choices=list(preflight.COMPONENTS))
    inspect.add_argument('--output', required=True, type=Path)
    start.add_argument('--title', required=True)
    start.add_argument('--attribution', required=True)
    start.add_argument('--license', type=int, default=0, help='application license code, defaults to copyrighted')
    args = parser.parse_args()
    try:
        if args.command == 'survey':
            if __package__:
                from . import survey
            else:
                import survey
            folder, summary = survey.run(args.root, args.catalog, args.repo, args.revision, args.output)
            print(f'Metadata only, no questions opened in banks. {folder / "summary.json"}')
            for book in summary['books']:
                print(f"{book['book']}: {book['committed_pages']} committed pages, {book['unbuilt']} unbuilt, "
                      f"{book['unmapped']} unmapped, {book['ambiguous']} ambiguous, "
                      f"{book['matched_components']} signed component(s), {book['signed_items']} reported items")
            return
        request = preflight.selections(args.section, args.component)
        if args.command == 'audit':
            if not audit(args.root, args.book, request, args.output):
                sys.exit(1)
        elif args.command == 'prepare':
            for work in prepare(args.root, args.book, request, args.title, args.attribution, args.license):
                ledger = preflight.read_json(work / 'inventory.json')
                print(f"{work}: {dict(Counter(r['status'] for r in ledger['items']))} (see inventory.json)")
    except (ValueError, OSError, TypeError, KeyError, subprocess.SubprocessError) as error:
        sys.exit(f'HOLD: {error}')


if __name__ == '__main__':
    main()
