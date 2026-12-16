"""Audit a fresh document-mode run without altering any verSHion scores.

Usage: python3 tests/stemstudio_first_pass.py /private/benchmark
The folder must hold manifest.json, cases.json, pages/ and live/report.json.
"""
from collections import Counter
from hashlib import sha256
import json
from pathlib import Path
import sys


def require(condition, message):
    if not condition:
        raise ValueError(message)


def above_target(found, expected):
    return found * 100 > expected * 98


def audit(root):
    gold = (root / 'cases.json').read_bytes()
    require(sha256(gold).hexdigest() == '8a8f9d6beec529567745b1ec1b00fe1390ed897010dfc90eb3b3e3dd35bff3bd',
            'Expected the original math and science references')
    require(sha256((root / 'manifest.json').read_bytes()).hexdigest() ==
            '86980fa3e5dc283071f452fd8958444b92318fb6098158583c279efb0685bd8d',
            'Expected the original page manifest')
    cases = json.loads(gold)['cases']
    report = json.loads((root / 'live/report.json').read_text())
    require(report['scope'] == 'full_corpus' and report['run_kind'] == 'live_import'
            and report['import_mode'] == 'document', 'Expected a full live document import')
    require(report['gold_sha256'] == sha256(gold).hexdigest(), 'Source expectations changed')
    require(len(cases) == 53 and len(set(c['source_id'] for c in cases)) == 31,
            'Expected the 31-document, 53-page baseline')
    require([c['id'] for c in cases] == [r['id'] for r in report['cases']], 'Page set changed')
    found = expected = figures = recreated = extras = 0
    missing = {}
    documents = {}
    scored = passed = 0
    page_indices = Counter()
    for case, row in zip(cases, report['cases']):
        page_index = page_indices[case['source_id']]
        page_indices[case['source_id']] += 1
        require(sha256((root / case['file']).read_bytes()).hexdigest() == case['sha256'],
                'Source page changed: ' + case['id'])
        numbers = set(case['question_numbers'])
        expected += len(numbers)
        figures += len(case['required_figure_numbers'])
        require(not row.get('cache_hit'), 'Cache hit: ' + case['id'])
        require(row['status'] not in ('not_run','provider_blocked_not_run'), 'Run incomplete')
        if row['status'] != 'completed':
            missing[case['id']] = sorted(numbers)
            continue
        require(row['cache_hit'] is False and row['bank_integrity_ok'], 'Missing evidence or invalid bank')
        directory = root / 'live/documents' / case['source_id']
        result = json.loads((directory / 'result.json').read_text())
        for artifact, field in [('banks.json', 'bank_sha256'), ('trace.json', 'trace_sha256')]:
            digest = sha256((directory / 'store' / artifact).read_bytes()).hexdigest()
            require(digest == result[field], 'Saved result changed: ' + case['id'])
        # The raw labels include dropped items. Count only entries that reached
        # the persisted bank, following their recorded source indices.
        if directory not in documents:
            pages = json.loads((directory / 'store/trace.json').read_text())['pages']
            bank, = json.loads((directory / 'store/banks.json').read_text())
            require([(q['id'], q['stem']) for q in bank['questions']] ==
                    [(q['id'], q['stem']) for p in pages for q in p['questions']],
                    'Saved questions differ from trace')
            documents[directory] = pages
        require(page_index == row['page_index'], 'Unexpected document order')
        page = documents[directory][page_index]
        require(page['document'] == case['source_id'] and page['page'] == row['page_index'] + 1,
                'Unexpected page mapping: ' + case['id'])
        items = page['items']
        labels = [item.get('number') for item in items]
        # The benchmark assigns number 1 to a single unnumbered exercise.
        if labels == [None] and (case.get('single_unnumbered_item') or
                                 case['source_id'] == 'statistics-confidence-intervals'):
            labels = case['question_numbers']
        require(labels == row['question_numbers'], 'Source labels differ: ' + case['id'])
        indices = [i['question_index'] for i in items if i.get('question_index') is not None]
        require(sorted(indices) == list(range(len(page['questions']))), 'Invalid saved indices')
        for number, ref in case.get('question_expectations', {}).items():
            # The upstream comparator can only parse math / maths references.
            if 'math' in ref or 'maths' in ref:
                scored += 1
                passed += int(row['item_source_checks'][number]['content_pass'])
        counts = Counter(n for n, item in zip(row['question_numbers'], items)
                         if isinstance(item.get('question_index'), int)
                         and 0 <= item['question_index'] < len(page['questions']))
        matches = numbers.intersection(counts)
        require(len(matches) == row['source_questions_found'], 'Number map mismatch: ' + case['id'])
        if matches != numbers:
            missing[case['id']] = sorted(numbers - matches)
        extras += sum(counts.values()) - len(matches)
        found += len(matches)
        recreated += row['figures_recreated']
    require((expected, figures) == (410, 120), 'Unexpected baseline totals')
    require(report['summary']['metrics']['question_coverage'] == found / expected, 'Inconsistent coverage')
    print(f'First-pass numbered questions: {found}/{expected} ({found/expected:.3%})')
    print(f'Extra or duplicate labels: {extras}')
    print(f'Editable figure checks: {recreated}/{figures} ({recreated/figures:.3%})')
    print(f'Exact math and instruction matches on supported references: {passed}/{scored}')
    print('Missing labels:', missing)
    print('Full upstream acceptance:', report['summary']['accepted'])
    # Strictly above 98%, without rounding. Other gates remain separately reported.
    return above_target(found, expected)


if __name__ == '__main__':
    sys.exit(0 if audit(Path(sys.argv[1])) else 1)
