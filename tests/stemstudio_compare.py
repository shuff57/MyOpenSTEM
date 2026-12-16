"""Compare a fresh worksheet run with reviewed traces and source transcriptions.

Use: python3 tests/stemstudio_compare.py CASES_JSON LIVE_DOCUMENTS REVIEWED_DOCUMENTS OUT_CSV
All inputs and the per-question report remain outside the web root. This is a
triage report. Formatting differences require inspection and are not errors by default.
"""
import csv
import hashlib
import json
import re
import sys
import unicodedata
from collections import Counter
from pathlib import Path


def normalized(text):
    text = unicodedata.normalize('NFKC', text).casefold().replace('−', '-')
    text = re.sub(r'\\(?:left|right|displaystyle|text|mathrm)\b', '', text)
    return re.sub(r'[\s${}]', '', text)


def lookup(root, source, page_index):
    path = root / source / 'store/trace.json'
    if not path.is_file():
        return {}
    pages = json.loads(path.read_text())['pages']
    if page_index >= len(pages):
        return {}
    page = pages[page_index]
    entries = {}
    for item in page.get('items', []):
        index = item.get('question_index')
        if index is None:
            continue
        number = item.get('number') or item.get('label')
        label = re.fullmatch(r'(?:Puzzle|Question|Exercise)\s*#?\s*(\d+)[.)]?', str(number).strip(), re.I)
        if label:
            number = int(label[1])
        entries[str(number)] = page['questions'][index]
    return entries


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else ''


def compare(cases, live, reviewed):
    indices = Counter()
    for case in cases:
        source = case['source_id']
        index = indices[source]
        indices[source] += 1
        before = lookup(reviewed, source, index)
        after = lookup(live, source, index)
        for number in case['question_numbers']:
            ref = case.get('question_expectations', {}).get(str(number), {})
            original = before.get(str(number), {})
            expected = normalized(original.get('stem', '') or ref.get('source_body', ''))
            question = after.get(str(number), {})
            stem = normalized(question.get('stem', ''))
            status = 'compare manually'
            if not question:
                status = 'missing or label mismatch'
            elif expected and (expected == stem or (not original and expected in stem)):
                status = 'matched prompt' if original else 'matched source body'
            image = (question.get('image') or {}).get('file')
            old_image = (original.get('image') or {}).get('file')
            figure = 'none'
            if image:
                figure = 'editable' if question.get('figure') else 'crop'
                if old_image and image == old_image and re.fullmatch(r'media/[a-f0-9]+\.\w+', image):
                    current = digest(live / source / 'store' / image)
                    if current and current == digest(reviewed / source / 'store' / image):
                        figure += ' identical'
            elif number in case['required_figure_numbers']:
                figure = 'missing'
            yield [source, index+1, number, status, figure,
                   'same' if original and original.get('kind') == question.get('kind') else 'check response and key']


if __name__ == '__main__':
    cases, live, reviewed, output = map(Path, sys.argv[1:])
    rows = list(compare(json.loads(cases.read_text())['cases'], live, reviewed))
    with output.open('w', newline='') as file:
        writer = csv.writer(file)
        writer.writerow(['source','page','number','prompt','figure','response'])
        writer.writerows(rows)
    for column in [3,4,5]:
        print(dict(Counter(r[column] for r in rows)))
