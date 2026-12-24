#!/usr/bin/env python3
"""Replay frozen worksheet drafts against independent, local answer keys."""
import argparse
import base64
from collections import Counter
from fractions import Fraction
import hashlib
from html.parser import HTMLParser
import json
from pathlib import Path
import re
import shlex
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
MATH = re.compile(r'\\\((.*?)\\\)|\\\[(.*?)\\\]', re.S)
IMAGE = re.compile(r'studio-[0-9a-f]{64}')
COORD = re.compile(r'([+-]?\d+(?:\.5)?)\s*,\s*([+-]?\d+(?:\.5)?)')
GRID_FIELDS = ('xmin', 'xmax', 'ymin', 'ymax', 'xstep', 'ystep', 'xlabels', 'ylabels')
LABELS = {0: 'No numbers', 1: 'Every line', 2: 'Every 2nd line', 5: 'Every 5th line', 10: 'Every 10th line'}


class CheckError(ValueError):
    """A reportable failure without worksheet text."""


def require(condition, code):
    if not condition:
        raise CheckError(code)


def plain(text):
    return ' '.join(text.split())


def equation(text):
    # Normalize only a single variable above an integer denominator.
    # An entire expression in the numerator is a different task.
    text = re.sub(r'\\[dt]?frac\s*{\s*x\s*}\s*{(\d+)}', r'x/\1', text)
    text = re.sub(r'\(x\)\s*/\s*\((\d+)\)', r'x/\1', text)
    text = re.sub(r'(?<=[=−-])\s*x\s*/\s*(\d+)', r'1/\1x', text)
    text = re.sub(r'\\[dt]?frac\s*{(-?\d+)}\s*{(\d+)}', r'\1/\2', text)
    text = re.sub(r'\((-?\d+)\)\s*/\s*\((\d+)\)', r'\1/\2', text)
    text = re.sub(r'\((-?\d+\s*/\s*\d+)\)', r'\1', text)
    return re.sub(r'\s+', '', text.replace('−', '-')).replace('+-', '-')


def answer_label(text):
    # The compiler may move a single printed blank just outside the
    # math span to make space for the student input.
    text = equation(text)
    wrapped = re.fullmatch(r'\\\(([a-z]=)(\[blank\]|_{2,})?\\\)(\[blank\]|_{2,})?', text)
    if wrapped:
        return ''.join(piece or '' for piece in wrapped.groups())
    return text


def printed(prompt):
    for match in MATH.finditer(prompt):
        value = match.group(1) or match.group(2) or ''
        if equation(value) == 'y=mx+b':
            continue
        if '=' in value and '[blank]' not in value and not re.fullmatch(r'[a-z]=_*', equation(value)):
            return equation(value), plain(prompt[:match.start()]), plain(prompt[match.end():])
    # Also accept a plain-text equation on its own line.
    match = re.search(r'^[ \t]*([a-z0-9+−()/ .-]+=[a-z0-9+−()/ .-]+?)[ \t]*$', prompt, re.M)
    require(match, 'missing-printed-equation')
    return equation(match[1].rstrip('.')), plain(prompt[:match.start()]), plain(prompt[match.end():])


def line(eq):
    horizontal = re.fullmatch(r'y=([+-]?\d+)', eq)
    if horizontal:
        return Fraction(0), int(horizontal[1])
    match = re.fullmatch(r'y=([+-]?(?:\d+(?:/\d+)?)?)x([+-]\d+)?', eq)
    require(match, 'unsupported-line-equation')
    slope, intercept = match.groups()
    return Fraction({'': '1', '+': '1', '-': '-1'}.get(slope, slope)), int(intercept or 0)


def integer_solution(eq):
    coefficients = []
    variables = []
    require(eq.count('=') == 1, 'invalid-integer-equation')
    for side in eq.split('='):
        terms = re.findall(r'[+-]?(?:\d*[a-z]|\d+)', side)
        require(terms and ''.join(terms) == side and all(term[0] in '+-' for term in terms[1:]),
                'unsupported-integer-equation')
        factor = constant = 0
        for term in terms:
            if term[-1].isalpha():
                variables.append(term[-1])
                sign = -1 if term[0] == '-' else 1
                factor += sign * int(term[:-1].lstrip('+-') or '1')
            else:
                constant += int(term)
        coefficients.append((factor, constant))
    (a, b), (c, d) = coefficients
    require(len(variables) == 1 and a != c and (d-b) % (a-c) == 0, 'invalid-integer-solution')
    return variables[0], (d-b) // (a-c)


def grid_reference(task, page_grid):
    grid = task.get('grid', page_grid)
    require(isinstance(grid, dict) and all(type(grid.get(field)) is int for field in GRID_FIELDS),
            'missing-independent-grid')
    require(grid['xmin'] < grid['xmax'] and grid['ymin'] < grid['ymax'] and
            grid['xstep'] > 0 and grid['ystep'] > 0 and
            grid['xlabels'] in LABELS and grid['ylabels'] in LABELS, 'invalid-independent-grid')
    return grid


def check_points(pairs, slope, intercept, grid, require_intercept):
    # A steep fractional line can have just one whole intersection.
    scale = 2 if slope.denominator > 1 and abs(slope.numerator) > grid['ymax'] + abs(intercept) else 1
    require(len(set(pairs)) >= 2 and all(grid['xmin'] <= x <= grid['xmax'] and
            grid['ymin'] <= y <= grid['ymax'] and ((x-grid['xmin'])*scale) % grid['xstep'] == 0 and
            ((y-grid['ymin'])*scale) % grid['ystep'] == 0 and y == slope*x + intercept for x, y in pairs),
            'wrong-line-points')
    require(not require_intercept or any(x == 0 for x, _ in pairs), 'missing-intercept')


def read_points(value):
    fields = str(value).split(';')
    require(len(fields) == 2 and all(COORD.fullmatch(field) for field in fields), 'invalid-line-response')
    return [tuple(map(Fraction, COORD.fullmatch(field).groups())) for field in fields]


class StudentHTML(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.text = []
        self.fields = []
        self.ids = set()
        self.hidden = False
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if attrs.get('id'):
            self.ids.add(attrs['id'])
        if tag in ('script', 'style'):
            self.hidden = True
        elif tag in ('input', 'textarea', 'select'):
            if re.fullmatch(r'qn\d+(?:-\d+)?', attrs.get('name') or ''):
                self.fields.append(attrs['name'])
        elif tag in ('br', 'p', 'div'):
            self.text.append('\n')

    def handle_endtag(self, tag):
        if tag in ('script', 'style'):
            self.hidden = False
        if tag in ('p', 'div'):
            self.text.append('\n')

    def handle_data(self, data):
        if not self.hidden:
            self.text.append(data)


def check_native_grid(q, grid, task):
    params = q.get('diagram', {}).get('params', {})
    require(q.get('linePractice') is True and q.get('diagram', {}).get('source') == 'coordinate-grid',
            'missing-native-grid')
    require(all(params.get(field) == grid[field] for field in GRID_FIELDS[:6]) and
            all(params.get(axis+'num') == LABELS[grid[axis+'labels']] for axis in 'xy') and
            params.get('show_answers') is False and all(params.get(t) == '' for t in ('equations', 'points', 'polygons')),
            'wrong-native-grid')
    require(q.get('lineVersions', {}).get('requireIntercept') is task['requireIntercept'],
            'wrong-intercept-requirement')


def check_first(q, task, key, grid, images):
    number = str(task['number'])
    require(re.search(r'(?:^|\s|·)' + re.escape(number) + r'[.)]?$', q.get('title', '')) or
            re.match(r'^\s*' + re.escape(number) + r'[.)]\s', q.get('prompt', '')), 'printed-task-order')
    eq, prefix, suffix = printed(q['prompt'])
    for field in ('heading', 'directions'):
        expected = task.get(field, key.get(field))
        if expected:
            require(plain(expected) in prefix, 'printed-'+field)
    if grid is not None:
        expected = equation(task.get('expected_equation', task['equation']))
        literal = equation(task.get('printed_equation', expected))
        require(eq in (expected, literal), 'printed-graph-equation')
        slope, intercept = line(eq)
        require((slope, intercept) == (Fraction(task['m'], task['d']), task['b']), 'independent-line-key')
        check_points(read_points(task['answer']), slope, intercept, grid, task['requireIntercept'])
        diagram = q.get('diagram', {})
        source = diagram.get('originalCrop', diagram)
        require(source.get('id') in images, 'missing-original-graph-crop')
        if 'crop_sha256' in task:
            require(source['id'] == 'studio-'+task['crop_sha256'], 'wrong-original-graph-crop')
        if q.get('linePractice') is True:
            check_native_grid(q, grid, task)
        if q.get('referenceKey'):
            points = [tuple(map(Fraction, p)) for p in COORD.findall(q['referenceKey'].replace('−', '-'))]
            check_points(points, slope, intercept, grid, task['requireIntercept'])
    else:
        require(eq == equation(task['prompt']), 'printed-integer-equation')
        variable, answer = integer_solution(eq)
        require(answer == int(task['answer']), 'independent-integer-key')
        require(q.get('type') == 'number' and str(q.get('number')).replace('−', '-') == str(answer),
                'wrong-original-integer-answer')
        answer_line = answer_label(suffix)
        require(re.fullmatch(re.escape(variable) + r'=(?:\[blank\]|_{2,})', answer_line), 'printed-answer-line')
    return eq, prefix


def check_replay(source, result, task, grid, original, images):
    q = result['question']
    for field in ('prompt', 'title', 'type', 'number', 'referenceKey', 'points', 'sourcePage', 'worksheetImport'):
        require(q.get(field) == source.get(field), 'original-'+field+'-changed')
    if grid is not None:
        prior = source['diagram']
        prior = prior.get('originalCrop', prior)
        current = q.get('diagram', {})
        require(current.get('originalCrop', current) == prior and prior['id'] in images, 'original-crop-lost')
    if result['status'] in ('unsupported', 'incorrect'):
        return
    if grid is not None:
        check_native_grid(q, grid, task)
        if 'openFrame' in grid:
            require(q['lineVersions'].get('openFrame', False) is grid['openFrame'], 'wrong-grid-extension')
    else:
        require(q.get('numericPractice') is True, 'missing-native-integer-practice')
    seen = set()
    for idx, form in enumerate(result['forms']):
        html = form['html']
        student = StudentHTML(html)
        # Preserve block boundaries so stand-alone plain equations do not
        # absorb the answer label or the graph player's instructions.
        display = ''.join(student.text)
        require(student.fields == ['qn0'], 'wrong-student-response-field')
        require(not any(marker in display for marker in ('{{', '[blank]', 'Example points')), 'student-display-leak')
        eq, prefix, suffix = printed(display)
        require(prefix == original[1], 'changed-student-heading-or-directions')
        require(eq not in seen, 'duplicate-displayed-equation')
        seen.add(eq)
        if grid is not None:
            slope, intercept = line(eq)
            require(re.sub(r'\d+', '#', eq) == re.sub(r'\d+', '#', original[0]) or
                    (idx == 0 and (slope, intercept) == line(original[0])), 'changed-line-exercise-shape')
            if idx == 0:
                require((slope, intercept) == line(original[0]), 'wrong-original-version')
            require(grid['xstep'] == grid['ystep'] == 1 and grid['xmin'] == -grid['xmax'] and
                    grid['ymin'] == -grid['ymax'], 'wrong-interactive-grid-scale')
            setup = form['setup']
            args = [0, grid['xmax'], grid['ymax']]
            args.append(grid['xlabels'])
            halves = slope.denominator > 1 and abs(slope.numerator) > grid['ymax'] + abs(intercept)
            framed = q['lineVersions'].get('openFrame', False)
            require(q['lineVersions'].get('subdivisions', 1) == (2 if halves else 1),
                    'wrong-coordinate-precision')
            if halves or framed:
                args.append(2 if halves else 1)
            if framed:
                args.append(1)
            require(grid['xlabels'] == grid['ylabels'] and setup and setup[0] in student.ids and
                    setup[1:] == args, 'wrong-interactive-grid')
            check_points(read_points(form['answer']), slope, intercept, grid, task['requireIntercept'])
        else:
            variable, solution = integer_solution(eq)
            require(re.sub(r'\d+', '#', eq) == re.sub(r'\d+', '#', original[0]), 'changed-integer-exercise-shape')
            require(answer_label(suffix) == variable+'=', 'wrong-displayed-answer-line')
            require(str(form['answer']) == str(solution), 'wrong-displayed-integer-solution')
            if idx == 0:
                require(eq == original[0] and solution == int(task['answer']), 'wrong-original-version')


def load_page(folder, key_path):
    raw = (folder/'draft.json').read_bytes()
    draft = json.loads(raw)
    native = json.loads((folder/'native.json').read_bytes())
    key = json.loads(key_path.read_bytes())
    require(native['version'] == 1 and native['draft'] == hashlib.sha256(raw).hexdigest(), 'unbound-first-native-report')
    require(len(draft['questions']) == len(native['outputs']) == len(key['tasks']) > 0, 'task-count')
    numbers = [str(task['number']) for task in key['tasks']]
    require(len(set(numbers)) == len(numbers), 'duplicate-reference-task')
    images = {}
    for path in folder.glob('studio-*.png'):
        require(IMAGE.fullmatch(path.stem), 'invalid-crop-name')
        data = path.read_bytes()
        require(path.stem == 'studio-'+hashlib.sha256(data).hexdigest(), 'crop-digest')
        images[path.stem] = base64.b64encode(data).decode('ascii')
    return draft, native['outputs'], key, images


def run_page(folder, key_path, page_grid, command):
    draft, native, key, images = load_page(folder, key_path)
    states, references, receipts = [], [], []
    for q, evidence, task in zip(draft['questions'], native, key['tasks']):
        status = evidence.get('status')
        receipt = (status == 'ready' and q.get('verified') is True and q.get('answerVerified') is True and
                   bool(re.fullmatch(r'[0-9a-f]{64}', q.get('answerSeal') or '')))
        receipts.append(receipt)
        try:
            require(not q.get('approved'), 'input-already-approved')
            grid = grid_reference(task, page_grid or key.get('grid')) if 'm' in task else None
            if grid is not None and 'grid_stroke_extent' in key:
                extent = key['grid_stroke_extent']['units_past_outermost_intersections']
                require(extent in (0, 1), 'invalid-grid-extension')
                grid = dict(grid, openFrame=bool(extent))
            original = check_first(q, task, key, grid, images)
            references.append((grid, original))
            if status == 'held':
                states.append({'status': 'teacher_hold'})
            elif status == 'ready' and evidence.get('scoredParts') == 1:
                has_versions = q.get('numericPractice') is True or q.get('linePractice') is True or bool(q.get('variants'))
                states.append({'status': 'auto_ready', 'randomized': has_versions})
            elif status == 'ready' and evidence.get('scoredParts') == 0:
                states.append({'status': 'unsupported', 'issue': 'manual-only'})
            else:
                states.append({'status': 'incorrect', 'issue': 'first-native-check'})
        except (CheckError, KeyError, ValueError, TypeError, ZeroDivisionError) as error:
            references.append(None)
            states.append({'status': 'incorrect', 'issue': str(error) if isinstance(error, CheckError) else 'invalid-source-or-key'})
    request = json.dumps(dict(draft=draft, receipts=receipts, images=images)).encode()
    run = subprocess.run(command + ['-d', 'allow_url_fopen=0', '-d', 'display_errors=stderr',
                                    'tests/stemstudio_practice_replay.php'],
                         cwd=ROOT, input=request, capture_output=True, timeout=180)
    require(run.returncode == 0 and run.stdout, 'php-worker-failed')
    try:
        response = json.loads(run.stdout)
    except ValueError as error:
        raise CheckError('invalid-worker-response') from error
    require('error' not in response, response.get('error'))
    results = response['results']
    require(len(results) == len(states), 'replay-task-count')
    report = []
    for index, (q, original, first, replay, task) in enumerate(zip(draft['questions'], references, states, results, key['tasks']), 1):
        outcome = {k: replay[k] for k in ('status', 'issue') if k in replay}
        outcome['versions_scored'] = len(replay.get('forms', []))
        if outcome['status'] == 'auto_ready':
            outcome['randomized'] = outcome['versions_scored'] >= 2
        try:
            require(original is not None, 'first-source-check-failed')
            check_replay(q, replay, task, *original, images)
        except (CheckError, KeyError, ValueError, TypeError, ZeroDivisionError) as error:
            outcome.update(status='incorrect', issue=str(error) if isinstance(error, CheckError) else 'invalid-replay')
        report.append(dict(task=index, first=first, replay=outcome))
    return report


def summary(rows, stage):
    counts = Counter(row[stage]['status'] for row in rows)
    totals = {name: counts[name] for name in ('auto_ready', 'teacher_hold', 'unsupported', 'incorrect')}
    randomized = sum(row[stage].get('randomized') is True for row in rows if row[stage]['status'] == 'auto_ready')
    totals.update(fixed_ready=counts['auto_ready'] - randomized, randomized_ready=randomized)
    return totals


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--page', nargs=2, action='append', required=True, metavar=('FIRST_DIR', 'KEY_JSON'))
    parser.add_argument('--grid', nargs=9, type=int, action='append', default=[],
                        metavar=('PAGE', 'XMIN', 'XMAX', 'YMIN', 'YMAX', 'XSTEP', 'YSTEP', 'XLABELS', 'YLABELS'),
                        help='independently read grid for a 1-based --page when its key lacks a structured grid')
    parser.add_argument('--php-command', default='php', help='PHP executable or container command, parsed without a shell')
    args = parser.parse_args()
    grids = {}
    for page, *values in args.grid:
        if page in grids or not 1 <= page <= len(args.page):
            parser.error('--grid needs a unique 1-based --page index')
        grids[page] = dict(zip(GRID_FIELDS, values))
    try:
        command = shlex.split(args.php_command)
        require(command, 'missing-php-command')
    except ValueError:
        parser.error('invalid PHP command')

    pages = []
    for page, (folder, key) in enumerate(args.page, 1):
        try:
            rows = run_page(Path(folder), Path(key), grids.get(page), command)
            pages.append(dict(page=page, tasks=rows))
        except (OSError, subprocess.TimeoutExpired, ValueError, TypeError, KeyError) as error:
            issue = str(error) if isinstance(error, CheckError) else 'unreadable-input-or-worker'
            # Preserve a known page's denominator even when conversion
            # failed completely. The nonzero exit still flags incomplete data.
            try:
                tasks = json.loads(Path(key).read_bytes())['tasks']
                count = len(tasks) if isinstance(tasks, list) else 0
            except (OSError, KeyError, TypeError, ValueError):
                count = 0
            missing = [dict(task=i, first=dict(status='incorrect', issue=issue),
                            replay=dict(status='incorrect', issue=issue, versions_scored=0))
                       for i in range(1, count+1)]
            pages.append(dict(page=page, error=issue, tasks=missing))
    rows = [row for page in pages for row in page.get('tasks', [])]
    first, replay = summary(rows, 'first'), summary(rows, 'replay')
    print(json.dumps(dict(first=first, replay=replay, versions_scored=sum(row['replay']['versions_scored'] for row in rows),
                          pages=pages), indent=2))
    if any('error' in page for page in pages):
        return 2
    return int(first['incorrect'] > 0 or replay['randomized_ready'] != len(rows))


if __name__ == '__main__':
    sys.exit(main())
