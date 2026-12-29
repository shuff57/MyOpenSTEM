"""Revision-specific cross-book metadata inventory. No questions, extraction, writes to banks or authorization."""
from collections import Counter, defaultdict
from contextlib import contextmanager
import os
from pathlib import Path
import re
import subprocess
import tempfile

if __package__:
    from . import preflight
    from .sources import SECTION, PAGE, digest, order, signature
else:
    import preflight
    from sources import SECTION, PAGE, digest, order, signature


def git(repo, *args):
    return subprocess.check_output(['git', '-C', repo, *args],
                                   env=dict(os.environ, GIT_NO_LAZY_FETCH='1', GIT_TERMINAL_PROMPT='0',
                                            GIT_OPTIONAL_LOCKS='0'))


@contextmanager
def committed(repo, revision):
    """Only read the selected Git objects. A checked-out page can be from a different revision."""
    commit = git(repo, 'rev-parse', '--verify', '--end-of-options', revision + '^{commit}').decode().strip()
    tree = git(repo, 'ls-tree', '-rz', commit, '--', 'docs', 'projects')
    objects = {}
    for entry in tree.split(b'\0'):
        if not entry:
            continue
        attr, name = entry.split(b'\t', 1)
        mode, kind, oid = attr.split()
        if mode.startswith(b'100') and kind == b'blob':
            objects[name.decode()] = oid
    del tree
    with subprocess.Popen(['git', '-C', repo, 'cat-file', '--batch'], stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                          env=dict(os.environ, GIT_NO_LAZY_FETCH='1', GIT_OPTIONAL_LOCKS='0',
                                   GIT_TERMINAL_PROMPT='0')) as reader:
        def blob(name):
            oid = objects[name]
            reader.stdin.write(oid + b'\n')
            reader.stdin.flush()
            meta = reader.stdout.readline().split()
            preflight.require(len(meta) == 3 and meta[:2] == [oid, b'blob'], f'missing local object {name}')
            data = reader.stdout.read(int(meta[2]))
            preflight.require(reader.stdout.read(1) == b'\n', f'incomplete object {name}')
            return data
        try:
            yield commit, objects.keys(), blob
        finally:
            reader.stdin.close()


def project_manifest(data, declared, omissions):
    import yaml
    try:
        manifest = yaml.safe_load(data)
    except yaml.YAMLError as exc:
        raise ValueError('malformed project manifest') from exc
    preflight.require(isinstance(manifest, dict) and isinstance(manifest.get('chapters'), list),
                      'project manifest has no chapter list')
    for chapter in manifest['chapters']:
        preflight.require(isinstance(chapter, dict), 'invalid manifest chapter')
        chapter_id = str(chapter.get('n', ''))
        for position, section in enumerate(chapter.get('sections', []), 1):
            sn = section.get('sn') if isinstance(section, dict) else None
            if not isinstance(sn, str) or not re.fullmatch(SECTION, sn):
                omissions.append(dict(chapter=chapter_id, position=position, status='unmapped',
                                      reason='manifest entry has no explicit local section ID'))
                continue
            if preflight.chapter_of(sn) != chapter_id:
                omissions.append(dict(chapter=chapter_id, position=position, section=sn, status='ambiguous',
                                      reason='manifest chapter and section ID disagree'))
                continue
            declared[sn] += 1


def committed_index(entry, names, blob):
    """Keep source candidates, public readers and assembly sidecars separate."""
    title = entry['title']
    slug = entry['slug']
    project = f'projects/{title}/'
    docs = f'docs/{slug}/'
    declared, omissions = Counter(), []
    readers, source = defaultdict(list), defaultdict(list)
    if project + 'book_manifest.yaml' in names:
        project_manifest(blob(project + 'book_manifest.yaml'), declared, omissions)
    for name in names:
        if name.startswith(project):
            relative = name[len(project):]
            numbered = re.fullmatch(rf'(?:appendix/)?remastered/(?:Chapter|Appendix)_\w+_Numbered/({SECTION})(?:_.*)?\.md',
                                    relative)
            if numbered and not re.search(r'_(?:Solutions|MathVerify)\.md$', relative, re.I):
                source[numbered[1]].append(name)
            continue
        if not name.startswith(docs) or not name.endswith('.html'):
            continue
        parts = name[len(docs):].split('/')
        if len(parts) != 2 or not re.match(r'^(?:chapter|appendix)-', parts[0]):
            continue
        filename = parts[-1]
        match = PAGE.fullmatch(filename)
        chapter = re.match(r'(?:chapter|appendix)-(\d+|[a-z])(?:-|$)', parts[0], re.I)
        if match:
            sn = match[1]
        elif chapter and chapter[1].isdigit() and re.fullmatch(
                r'(?:chapter[ _-]?(?:\d+[ _-]?)?)?review(?:[ _-]\d+)?\.html', filename, re.I):
            sn = 'review-' + chapter[1]
        else:
            omissions.append(dict(path=name, status='skipped' if filename == 'index.html' else 'ambiguous',
                                  reason='chapter landing page' if filename == 'index.html' else 'unrecognized reader filename'))
            continue
        row = dict(path=name)
        if not chapter or chapter[1].upper() != preflight.chapter_of(sn):
            row['reason'] = 'reader directory disagrees with its section number'
        page = blob(name)
        row['sha256'] = digest(page)
        try:
            preflight.page_identity(Path(name), page, sn, False)
            row['role'] = 'section'
        except (ValueError, UnicodeError) as ordinary:
            try:
                preflight.page_identity(Path(name), page, sn, True)
                row['role'] = 'chapter_review'
            except (ValueError, UnicodeError):
                row['reason'] = str(ordinary)
        readers[sn].append(row)
    return declared, readers, source, omissions


def scope(root, book, sn, pin, error, baseline):
    """Every signed kind is checked separately so a missing worker report is visible by name."""
    row = dict(section=sn, chapter=preflight.chapter_of(sn))
    if not pin:
        row.update(status='held', reason=error or 'no explicit coordinator clearance')
        return row
    requested = pin.get('components')
    if not isinstance(requested, dict) or not requested:
        row.update(status='held', reason='no signed components listed')
        return row
    rows = []
    for component in sorted(requested):
        item = dict(component=component)
        try:
            pins, _ = preflight.verify_section(root, book, sn, [component])
            current = pins['page_sha256']
            relation = ('additional' if not baseline else 'same' if any(
                r['sha256'] == current for r in baseline) else 'changed')
            item.update(status='metadata_matched', count=pins['components'][component]['count'],
                        page_sha256=current, revision=signature(pins), compared_with_commit=relation)
        except (ValueError, TypeError, KeyError, OSError) as exc:
            item.update(status='held', reason=str(exc))
        rows.append(item)
    matched = sum(item['status'] == 'metadata_matched' for item in rows)
    row.update(components=rows, status='metadata_matched' if len(rows) == matched else 'mixed' if matched else 'held')
    row['unsigned'] = sorted(set(preflight.COMPONENTS) - set(requested))
    if not matched:
        row['reason'] = 'all listed components failed preflight'
    return row


def book_summary(entry, root, names, blob, positive, error):
    book = entry['id']
    declared, readers, sources, omissions = committed_index(entry, names, blob)
    pins = {sn: pin for (ident, sn), pin in positive.items() if ident == book}
    sections = []
    candidates = set(readers) | set(declared) | set(pins) | set(sources)
    for sn in sorted(candidates, key=order):
        baseline = readers.get(sn, [])
        row = scope(root, book, sn, pins.get(sn), error, baseline)
        problems = []
        if declared[sn] > 1:
            problems.append('duplicate manifest section ID')
        if len(baseline) > 1:
            problems.append('multiple committed reader pages')
        if len(sources[sn]) > 1:
            problems.append('multiple numbered Markdown sources')
        problems.extend(reader['reason'] for reader in baseline if 'reason' in reader)
        if problems:
            status = 'ambiguous'
        elif not baseline:
            status = 'unbuilt'
            problems.append('no committed built reader for this section')
        else:
            status = 'reader'
        row['committed'] = dict(status=status, manifest_entries=declared[sn], numbered=sources[sn],
                                pages=baseline, issues=problems)
        sections.append(row)
    counts = dict(committed_pages=sum(len(s) for s in readers.values()),
                  chapter_reviews=sum(r.get('role') == 'chapter_review' for pages in readers.values() for r in pages),
                  manifest_entries=sum(declared.values()) + sum('position' in row for row in omissions),
                  unmapped=sum(row['status'] == 'unmapped' for row in omissions),
                  skipped=sum(row['status'] == 'skipped' for row in omissions),
                  ambiguous=sum(row['committed']['status'] == 'ambiguous' for row in sections) +
                            sum(row['status'] == 'ambiguous' for row in omissions),
                  unbuilt=sum(row['committed']['status'] == 'unbuilt' for row in sections),
                  matched_components=sum(c['status'] == 'metadata_matched' for row in sections for c in row.get('components', [])),
                  signed_items=sum(c.get('count', 0) for row in sections for c in row.get('components', [])))
    counts['sections'] = dict(Counter(r['status'] for r in sections))
    report = dict(book=book, counts=counts, sections=sections, omissions=omissions)
    if not readers:
        report['baseline_issue'] = 'no committed built reader pages for this project'
    return report


def run(root, catalog, repo, revision, output):
    if __package__:
        from .batch import as_json, exclusive, private_directory
    else:
        from batch import as_json, exclusive, private_directory
    entries = preflight.read_json(catalog)
    preflight.require(isinstance(entries, list) and entries, 'expected a list of books')
    for entry in entries:
        preflight.require(isinstance(entry, dict) and all(isinstance(entry.get(k), str) for k in ('id', 'slug', 'title'))
                          and preflight.BOOK.fullmatch(entry['id']) and entry['id'] != 'summary'
                          and preflight.BOOK.fullmatch(entry['slug'])
                          and entry['title'] not in ('.', '..', '') and '/' not in entry['title'], 'invalid catalog entry')
    for field in ('id', 'slug', 'title'):
        preflight.require(len(set(e[field] for e in entries)) == len(entries), f'duplicate catalog {field}')
    root = root.resolve(strict=True)
    for reserved in ('checks/text-gate', 'banks'):
        preflight.require(not output.resolve().is_relative_to((root / reserved).resolve()), 'choose a separate private audit area')
    positive, error = {}, None
    try:
        positive = preflight.positive_rows(root)
    except (ValueError, OSError) as exc:
        error = str(exc)
    reports = []
    with committed(repo, revision) as (commit, names, blob):
        for entry in entries:
            report = book_summary(entry, root, names, blob, positive, error)
            reports.append(dict(commit=commit, **report))
    if error is None:
        preflight.require(positive == preflight.positive_rows(root), 'coordinator list changed during survey, retry')
    summary = dict(schema=1, mode='metadata_only', commit=commit, list_error=error,
                   books=[dict(book=r['book'], **r['counts']) for r in reports])
    bundle = {r['book'] + '.json': as_json(r) for r in reports}
    bundle['summary.json'] = as_json(summary)
    folder = private_directory(output)
    report_path = folder / signature({name: digest(data) for name, data in bundle.items()})
    with exclusive(folder):
        if not report_path.exists():
            with tempfile.TemporaryDirectory(dir=folder, prefix='.survey-') as tmp:
                for name, data in bundle.items():
                    (Path(tmp) / name).write_bytes(data)
                os.rename(tmp, report_path)
        preflight.require(not report_path.is_symlink() and all(
            (report_path / n).is_file() and not (report_path / n).is_symlink() and
            (report_path / n).read_bytes() == data for n, data in bundle.items()), 'existing survey changed')
    return report_path, summary
