"""Exercise the real JS exporters and PHP reader with structural test markers.

Run PHP_BIN=php python3 tests/stemworksheet_browser.py with Playwright Chromium
and Poppler's pdftotext.
No web server, database, account, or student material is used. Every browser
request is intercepted. Set CHROME_BIN to use an installed Chromium browser.
"""
import base64
from copy import deepcopy
import hashlib
from io import BytesIO
import json
import mimetypes
import os
from pathlib import Path
import re
import subprocess
from urllib.parse import urlsplit
from xml.etree import ElementTree
import zipfile

from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[1]
URL = 'http://127.0.0.1:4873'
PRIVATE = 'PRIVATE_FIXTURE_MARKER'
PHP = """<?php
$imasroot = '';
require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require 'includes/vendor/vershion/worksheet-package.php';
$data = json_decode(base64_decode('%s'), true, 512, JSON_THROW_ON_ERROR);
try {
    $sheet = isset($data['format']) ? vershionWorksheet($data) : stemStudioValidateWorksheet($data);
    $result = [];
    foreach (['print', 'docx', 'vershion', 'key', 'json'] as $format) {
        $result[$format] = stemWorksheetCheck($sheet, ['output' => $format, 'reviewPictureChoices' => %s, 'version' => %d]);
    }
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $ex) {
    echo json_encode(['error' => $ex->getMessage()]);
}
"""


def project(data, *, review_pictures=True, version=0):
    encoded = base64.b64encode(json.dumps(data).encode()).decode()
    script = PHP % (encoded, json.dumps(review_pictures), version)
    output = subprocess.check_output([os.getenv('PHP_BIN', 'php')], cwd=ROOT, input=script.encode())
    return json.loads(output)


def intercept(route):
    url = urlsplit(route.request.url)
    if url.netloc != urlsplit(URL).netloc:
        return route.abort()
    if url.path == '/':
        return route.fulfill(content_type='text/html', body='<!doctype html><script src="/katex/katex.min.js"></script>')
    file = (ROOT / url.path.lstrip('/')).resolve()
    if file.is_file() and file.parent == ROOT / 'javascript/mathjax4/sre/mathmaps' and file.suffix == '.json':
        return route.fulfill(path=file, content_type='application/json')
    if (not file.is_relative_to(ROOT) or not file.is_file() or
            not (url.path.startswith(('/javascript/', '/katex/', '/course/stemworksheet-', '/img/')) or
                 url.path in {'/course/stemstudio.css', '/course/stemworksheet.css', '/assessment/libs/figuretarget.js'}) or
            file.suffix not in {'.js', '.wasm', '.css', '.woff', '.woff2', '.ttf', '.png', '.svg'}):
        return route.abort()
    return route.fulfill(path=file, content_type=mimetypes.guess_type(str(file))[0])


def worksheet(*questions):
    return {'title': 'Fixture', 'questions': [
        dict({'id': f'{i:016x}', 'points': 1, 'title': PRIVATE}, **q) for i, q in enumerate(questions, 1)
    ]}


def fixture():
    # Structural labels exercise engine HTML shapes without authored questions.
    picture = '<img src="/img/studio/box-plot.png" alt="' + PRIVATE + '">'
    select = '<div role="group"><p>GROUP_MARK</p><ol type="A"><li>{}</li><li>{}</li></ol></div>'
    return worksheet(
        {'html': r'<table><tr><th>H1</th><th>H2</th></tr><tr><td>\(\left|x\right|\)</td>'
                 r'<td>\(||x||\)</td></tr><tr><td>\(P(A|B)\)</td><td>Z</td></tr></table>',
         'points': 2, 'parts': [1, 1], 'key': 'Part 1. K1\nPart 2. K2'},
        {'html': select.format(r'\(x\) , \(y\)', r'\(z\) %<br>u'), 'key': 'A: \\(x\\), \\(y\\)\nB: \\(z\\)% u',
         'pageBreak': True, 'space': 'grid', 'lines': 7},
        {'html': select.format(picture, picture + 'BB'), 'key': 'A:\nB: BB'},
        {'html': '<p>PAIR_MARK</p><div role="group"><div class="match"><p>LEFT_MARK</p>'
                 '<ol><li>___ L1</li><li>___ L2</li></ol></div><div class="match"><p>RIGHT_MARK</p>'
                 '<ul class="matchans"><li><span class="matchletter">a.</span> R1</li>'
                 '<li><span class="matchletter">b.</span> R2</li></ul></div></div>', 'key': 'b a'},
        {'html': '<u>US$/kg to CA$/kg</u> *Z*<ol type="a" start="2"><li>AA</li><li>BB</li></ol>'
                 '<ol type="I"><li>II</li></ol><pre>CODE_MARK\n    CODE_INDENT</pre>',
         'heading': '$H$ *X*', 'key': '    K0\n\n    K1 & <K> $X$'},
        {'html': select.format('AA', 'BB'), 'key': 'A: XX\nB: YY'},
        {'html': '<p>FIRST_MARK ____</p><table><tr><td>____</td><td>X<br>Y</td></tr></table>', 'key': 'K0'},
        {'html': '<div class="question"><strong>Part 1</strong><p>P1</p><strong>Part 2</strong><p>P2</p></div>',
         'parts': [1, 2], 'points': 3, 'key': 'Part 1. K1\nPart 2. K2'},
        {'html': 'BLANK_MARK ____', 'key': 'K1'},
        {'html': '<p>CONTEXT_ITEM ____</p>', 'context': '<p>NAME_MARK ____</p>', 'key': 'K2'},
    )


def literal_choice():
    html = fixture()['questions'][5]['html'].replace('</ol>', '<li><em>or</em></li></ol>')
    return {'html': html, 'key': 'Part 1. A: AA\nC: or\nB: BB', 'choiceSets': [['ACB']]}


def legacy_picture_choice(caption='BB'):
    item = fixture()['questions'][2]
    return {'html': item['html'].replace('BB', caption).replace('</ol>', '<li>AA</li></ol>'),
            'key': item['key'].replace('BB', caption) + '\nC: AA'}


def exchange(page, data, interactive=False):
    return page.evaluate("""async ([sheet, interactive]) => {
        const {resolveMedia} = await import('/javascript/stemworksheet-media.js');
        const {vershionPackage} = await import('/javascript/stemstudio-vershion.js');
        try {
            const ask = interactive ? message => window.confirm(message) : undefined;
            return await vershionPackage(await resolveMedia(sheet, true, true), undefined, ask);
        } catch (error) {
            return {error: error.message};
        }
    }""", [data, interactive])


def assert_choice_reopen(page, package):
    # Move the literal "or" between two other correct options. Repeat as
    # part two after a written response to exercise a sparse list of keys.
    choice = package['questionBanks'][0]['record']['bank']['questions'][0]
    options = choice['choices']
    options[1], options[2] = options[2], options[1]
    mixed = exchange(page, project(worksheet(fixture()['questions'][7]))['vershion'])['file']
    second = mixed['questionBanks'][0]['record']['bank']['questions'][0]['parts'][1]
    second.update(type=choice['type'], choices=options, allowMultiple=True)
    second.pop('suggestedAnswer')
    for file, expected in [(package, [['ABC']]), (mixed, {'1': ['ABC']})]:
        reopened = project(file)
        assert reopened['vershion']['questions'][0]['choiceSets'] == expected
        assert 'B: or' in reopened['key']['questions'][0]['key']
        assert all('choiceSets' not in reopened[kind]['questions'][0] for kind in ('print', 'docx'))
        again = exchange(page, reopened['vershion'])['file']['questionBanks'][0]['record']['bank']['questions'][0]
        if file is mixed:
            assert again['parts'][0]['type'] == 'short-answer'
            again = again['parts'][1]
        assert again['allowMultiple'] and all(c['correct'] for c in again['choices'])
    # A written response can contain exactly the same lines as a select-all
    # key. A group in a different part must never cause it to be rewritten.
    parts = mixed['questionBanks'][0]['record']['bank']['questions'][0]['parts']
    lines = literal_choice()['key'].removeprefix('Part 1. ').splitlines()
    parts[0]['suggestedAnswer']['content'] = [
        {'type': 'paragraph', 'content': [{'type': 'text', 'text': text}]} for text in lines]
    for written in (0, 1):
        if written:
            parts.reverse()
        opened = project(mixed)
        for kind in ('key', 'vershion'):
            key = opened[kind]['questions'][0]['key']
            assert 'Teacher review' not in key and all(line in key for line in lines)
        exported = exchange(page, opened['vershion'])['file']['questionBanks'][0]['record']['bank']['questions'][0]
        assert exported['parts'][1 - written]['allowMultiple']
        answer = exported['parts'][written]['suggestedAnswer']
        assert all(line in json.dumps(answer) for line in lines)
    # Indented quotations in prose belong to the first part, even when
    # the next part really has an ambiguous old select-all key.
    legacy = fixture()['questions'][7]
    legacy['html'] = legacy['html'].replace('<p>P2</p>', literal_choice()['html'])
    prose = 'Part 1. K1\n    Part 2. GROUP_MARK\n' + '\n'.join(lines)
    legacy['key'] = prose + '\nPart 2. ' + '\n'.join(lines)
    forms = project(worksheet(legacy))
    for kind in ('key', 'vershion'):
        assert forms[kind]['questions'][0]['key'] == prose + '\nPart 2. Teacher review'
    # Scored parts 1 and 2 cannot be delimited by headings numbered 1
    # and 3. A quoted third heading belongs to the written reply.
    legacy['html'] = fixture()['questions'][7]['html'].replace('<p>P1</p>', literal_choice()['html'])
    written = '\n'.join(lines) + '\nPart 3. GROUP_MARK'
    for indent in ('', '  ', '\t'):
        legacy['key'] = 'Part 1. A: AA\n' + indent + 'Part 2. ' + written
        forms = project(worksheet(legacy))
        for kind in ('key', 'vershion'):
            assert forms[kind]['questions'][0]['key'] == legacy['key']
        data = exchange(page, forms['vershion'])['file']
        first, second = data['questionBanks'][0]['record']['bank']['questions'][0]['parts']
        assert [first['points'], second['points']] == [1, 2] and first['allowMultiple']
        assert all(line in json.dumps(second['suggestedAnswer']) for line in written.splitlines())
    # A copied heading can follow a blank line containing non-ASCII spaces.
    # Exercise every whitespace class accepted by JavaScript trim().
    spaces = '\t\v\f \u00a0\u1680' + ''.join(chr(i) for i in range(0x2000, 0x200b)) + '\u2028\u2029\u202f\u205f\u3000\ufeff'
    keys = [prefix + '\n' + literal_choice()['key'] + '\nPart 2. K2' for prefix in spaces]
    legacy.pop('id')  # Have worksheet() number each fixture copy independently.
    copied = project(worksheet(*[{**legacy, 'key': key} for key in keys]))
    for kind in ('key', 'vershion'):
        assert all(row['key'] == 'Part 1. Teacher review\nPart 2. K2' for row in copied[kind]['questions'])
    for kind in ('print', 'docx'):
        assert all('key' not in row and 'choiceSets' not in row for row in copied[kind]['questions'])
    # Even an old server response that skipped the warning must not let
    # the client infer an explicit correct choice from a legacy separator.
    for row, raw in zip(copied['vershion']['questions'], keys):
        row['key'] = raw
    reviewed = exchange(page, copied['vershion'])
    assert 'could not be paired' in ' '.join(reviewed['notes'])
    for row in reviewed['file']['questionBanks'][0]['record']['bank']['questions']:
        assert row['parts'][0]['type'] == 'short-answer'
        assert [part['points'] for part in row['parts']] == [1, 2]
    # An old response carries no locale. The same word could be an
    # alternative separator or a selected option in a structured file.
    sheet = copied['vershion']
    original = sheet['questions'][spaces.index('\u00a0')]
    for word in ('ou', 'oder'):
        row = {**original, 'html': original['html'].replace('>or<', f'>{word}<'),
               'key': original['key'].replace('C: or', 'C: ' + word)}
        for verified in (False, True):
            if verified:
                row['choiceSets'] = literal_choice()['choiceSets']
            result = exchange(page, {**sheet, 'questions': [row]})
            first, second = result['file']['questionBanks'][0]['record']['bank']['questions'][0]['parts']
            assert [first['points'], second['points']] == [1, 2] and 'K2' in json.dumps(second['suggestedAnswer'])
            if verified:
                assert first['allowMultiple'] and all(c['correct'] for c in first['choices'])
            else:
                assert 'could not be paired' in ' '.join(result['notes'])
                assert first['type'] == 'short-answer'
                for label in ('AA', 'BB', word):
                    assert f'"{label}"' in json.dumps(first['stem'])
                    assert ': ' + label in json.dumps(first['suggestedAnswer'])


def assert_exchange(page):
    sheet = project(fixture())['vershion']
    sheet['label'] = 'B'
    sheet['endingHtml'] = '<p>END_MARK</p>'
    for _ in range(2):
        result = exchange(page, sheet)
        assert 'file' in result, result.get('error')
        payload = result['file']
        assert PRIVATE not in json.dumps(payload)
        items = payload['questionBanks'][0]['record']['bank']['questions']
        assert [q['type'] for q in items] == ['short-answer', 'multiple-choice', 'multiple-choice',
            'matching', 'short-answer', 'short-answer', 'short-answer', 'multipart', 'fill-in-the-blank', 'short-answer']
        assert [q['points'] for q in items[7]['parts']] == [1, 2]
        for q in items[1:3]:
            assert all(c['correct'] and c['locked'] for c in q['choices'])
            assert 'GROUP_MARK' in json.dumps(q['stem'])
        assert all('block-image' in json.dumps(c) for c in items[2]['choices'])
        assert all(title in json.dumps(items[3]['stem']) for title in ('LEFT_MARK', 'RIGHT_MARK'))
        assert '|' not in json.dumps(items[0]['stem'])
        notes = ' '.join(result['notes'])
        assert 'Question 5 has underlined' in notes and 'Question 7 uses line breaks' in notes
        assert 'before its choices' in notes
        assert 'matching directions' in notes and 'answer order' in notes
        assert 'Question 2 uses line breaks' not in notes
        if sheet.get('label'):
            assert 'only version B' in notes and 'Question 6 has a choice' in notes
        opened = project(payload)
        sheet = opened['vershion']
        assert not sheet['directionsHtml'] and sheet['endingHtml'].count('END_MARK') == 1
        q = sheet['questions']
        assert q[0]['parts'] == [1, 1] and q[0]['key'] == 'Part 1. K1\nPart 2. K2'
        assert 'Part 1' not in q[0]['html']
        assert all(token in q[0]['html'] for token in (r'\left\vert{}x\right\vert', r'\Vert{}x\Vert', r'A\vert{}B'))
        assert q[1]['pageBreak'] and q[1]['lines'] == 7 and q[1]['space'] == 'grid'
        assert q[2]['key'] == 'A: [Figure]\nB: [Figure] BB'
        assert q[3]['key'] == 'b a'
        assert '__________ L1' in q[3]['html'] and 'a.</span> R1' in q[3]['html']
        assert q[4]['heading'] == '$H$ *X*' and q[4]['key'] == '    K0\n\n    K1 & <K> $X$'
        assert all(token in q[4]['html'] for token in ('US$/kg to CA$/kg', '*Z*', 'type="a"', 'start="2"',
                                                       'type="I"', '    CODE_INDENT'))
        assert q[5]['key'] == 'A: XX\nB: YY'
        assert q[7]['parts'] == [1, 2] and q[7]['key'] == 'Part 1. K1\nPart 2. K2'
        assert q[8]['key'] == 'K1'
    # An answer-only image must never become a student asset or disappear silently.
    items[0]['suggestedAnswer'] = items[2]['choices'][0]['content']
    assert 'answer contains a picture' in project(payload)['error']
    for cell, warning in [('<code>||</code>', 'vertical bar'), ('<pre>A\nB</pre>', 'multiline code'),
                          (r'\(\begin{array}{r|l}X\end{array}\)', 'vertical bar')]:
        data = worksheet({'html': '<table><tr><td>' + cell + '</td></tr></table>'})
        assert warning in exchange(page, project(data)['vershion'])['error']
    data = worksheet({'html': '<table><tr><td rowspan="2">AA</td><td>BB</td></tr><tr><td>CC</td></tr></table>'})
    merged = project(data)
    assert 'rowspan="2"' in merged['print']['questions'][0]['html']
    assert 'Question 1 has merged' in exchange(page, merged['vershion'])['error']
    nested = '<table><tr><td><table><tr><td>MARK</td></tr></table></td></tr></table>'
    assert 'nested table' in exchange(page, project(worksheet({'html': nested}))['vershion'])['error']
    other = exchange(page, project(worksheet({'html': '<p>MARK</p>'}))['vershion'])['file']
    other['questionBanks'][0]['record'].pop('generator')
    other['exams'][0]['positions'][0]['space'] = 'another-format'
    assert project(other)['print']['questions'][0]['space'] == 'lines'
    partial = worksheet({'html': '<div role="group"><ol type="A"><li><img src="/img/studio/box-plot.png">'
                                 '</li><li>CC</li><li>DD</li></ol></div>', 'key': 'CC'})
    partial = exchange(page, project(partial)['vershion'])
    assert 'nested picture' in partial['error']
    repeated = fixture()['questions'][3]
    repeated['html'] = repeated['html'].replace('R2', 'R1')
    fallback = exchange(page, project(worksheet(repeated))['vershion'])
    assert fallback['file']['questionBanks'][0]['record']['bank']['questions'][0]['type'] == 'short-answer'
    assert 'could not be paired' in ' '.join(fallback['notes'])
    # A native checkbox label can itself look like the key for another option.
    labels = fixture()['questions'][5]['html'].replace('BB', 'A: AA')
    for key, legacy in [('Part 1. B: A: AA', False), ('Part 1. A: AA', True)]:
        choice = exchange(page, project(worksheet({'html': labels, 'key': key}))['vershion'])
        item = choice['file']['questionBanks'][0]['record']['bank']['questions'][0]
        if legacy:
            assert item['type'] == 'short-answer' and 'could not be paired' in ' '.join(choice['notes'])
        else:
            assert item['allowMultiple'] and [option['correct'] for option in item['choices']] == [False, True]
    for last in ('CC', 'or'):
        choices = fixture()['questions'][5]['html'].replace('</ol>', '<li>' + last + '</li></ol>')
        for separator in ('— or —', 'or'):
            key = 'Part 1. A: AA\n' + separator + '\nB: BB'
            output = exchange(page, project(worksheet({'html': choices, 'key': key}))['vershion'])
            item = output['file']['questionBanks'][0]['record']['bank']['questions'][0]
            assert item['type'] == 'short-answer' and 'could not be paired' in ' '.join(output['notes'])
            assert all(token in json.dumps(item['suggestedAnswer']) for token in ('A: AA', 'or', 'B: BB'))
    # An old exporter could write the separator itself as a lettered choice.
    # Native indices distinguish the same visible key for a literal option.
    literal = literal_choice()
    for metadata in ({}, {'choiceSets': [['ACB']]}, {'choiceSets': [['A', 'B']]}):
        forms = project(worksheet({'html': literal['html'], 'key': literal['key'], **metadata}))
        assert all('choiceSets' not in forms[kind]['questions'][0] for kind in ('print', 'docx'))
        output = exchange(page, forms['vershion'])
        item = output['file']['questionBanks'][0]['record']['bank']['questions'][0]
        if metadata.get('choiceSets') == [['ACB']]:
            assert item['allowMultiple'] and all(option['correct'] for option in item['choices'])
            assert_choice_reopen(page, output['file'])
        else:
            assert item['type'] == 'short-answer' and 'could not be paired' in ' '.join(output['notes'])
            if not metadata:
                assert forms['key']['questions'][0]['key'] == 'Teacher review'
                assert 'Teacher review' in json.dumps(item['suggestedAnswer'])
    unique = fixture()['questions'][5]['html'].replace('BB', 'A: ZZ')
    output = exchange(page, project(worksheet({'html': unique, 'key': 'A: ZZ'}))['vershion'])
    item = output['file']['questionBanks'][0]['record']['bank']['questions'][0]
    assert [option['correct'] for option in item['choices']] == [False, True]
    for body, warning in [('<pre>A || B\nB || C</pre>', 'adjacent lines'),
                          ('<ol><li>X|Y</li><li>A|B</li></ol>', 'adjacent lines'),
                          ('\\[x %A\ny\\]', 'TeX comment')]:
        assert warning in exchange(page, project(worksheet({'html': body}))['vershion'])['error']
    rich = worksheet({'html': r'<ol><li>AA<ol type="a"><li>\(|x|\)</li><li>\(|y|\)</li></ol></li></ol>'
                      '<p>\\[x+\ny\\]</p>'
                      '<table><tr><td><div>AA</div><div>BB</div></td><td>CC</td></tr></table>'})
    rich = exchange(page, project(rich)['vershion'])
    assert 'uses line breaks' in ' '.join(rich['notes'])
    blocks = rich['file']['questionBanks'][0]['record']['bank']['questions'][0]['stem']['content']
    assert blocks[0]['content'][0]['content'][1]['type'] == 'ordered-list'
    assert blocks[1]['content'][0]['source'] == 'x+ y'
    assert '|' not in json.dumps(blocks)
    choice = '<div role="group"><ol type="A"><li>A|B</li><li>C|D</li></ol></div>'
    # A bare caption in a legacy key can itself be a translated separator.
    # Do not silently confirm a selection or move both images to one stem.
    for caption in ('or', 'ou', 'oder', 'BB'):
        legacy = project(worksheet(legacy_picture_choice(caption)))['vershion']
        assert 'pictures verSHion cannot keep' in exchange(page, legacy)['error']
    # Explicit picture markers and structured selections need no inference.
    for caption in ('BB', 'or', 'ou'):
        row = legacy_picture_choice(caption)
        for verified in ({'key': row['key'].replace('B: ', 'B: [Figure] ')},
                         {'key': row['key'].replace('\nC:', ' [Figure]\nC:')}, {'choiceSets': [['ABC']]}):
            legacy = project(worksheet({**row, **verified}))['vershion']
            assert 'file' in exchange(page, legacy)
    # Keep each choice separate when the teacher confirms the pictured
    # choices, or when the middle line is a mathematical expression.
    bars = {'html': choice.replace('</ol>', '<li>AA</li></ol>'), 'key': 'A|B\nC|D\nAA'}
    for row in (legacy_picture_choice(), legacy_picture_choice('or'), legacy_picture_choice('ou'), bars):
        forms = project(worksheet(row))
        if 'B: or' in row['key']:
            older = project(worksheet(row), review_pictures=False)
            assert older['vershion']['questions'][0]['key'] == forms['key']['questions'][0]['key'] == 'Teacher review'
            assert forms['vershion']['questions'][0]['key'] == row['key']
        for kind in ('print', 'docx'):
            assert 'key' not in forms[kind]['questions'][0] and 'choiceSets' not in forms[kind]['questions'][0]
        if row is not bars:
            page.once('dialog', lambda dialog: dialog.accept() if dialog.type == 'confirm' else dialog.dismiss())
        output = exchange(page, forms['vershion'], interactive=True)
        assert 'file' in output, output.get('error')
        item = output['file']['questionBanks'][0]['record']['bank']['questions'][0]
        assert item['type'] == 'multiple-choice' and item['allowMultiple']
        assert len(item['choices']) == 3 and all(c['correct'] for c in item['choices'])
        assert 'Check the selected choices' in ' '.join(output['notes'])
        if row is bars:
            assert all(label in json.dumps(c) for label, c in zip(('A|B', 'C|D', 'AA'), item['choices']))
        else:
            assert all('block-image' in json.dumps(c) for c in item['choices'][:2])
        reopened = project(output['file'])
        assert reopened['vershion']['questions'][0]['choiceSets'] == [['ABC']]
        for kind in ('print', 'docx'):
            assert 'choiceSets' not in reopened[kind]['questions'][0]
    # Pictures elsewhere in the list do not verify a plain-text separator.
    # A written response cannot hold both images. Refuse to drop either one.
    pictures = fixture()['questions'][2]
    mixed = worksheet({'html': pictures['html'].replace('</ol>', '<li>ou</li></ol>'),
                       'key': pictures['key'].replace('\n', '\nC: ou\n')})
    assert 'pictures verSHion cannot keep' in exchange(page, project(mixed)['vershion'])['error']
    units = r'\(|v|=3\text{ m/s}\) \(P(\text{A}|\text{B})\)'
    cases = worksheet({'html': units, 'key': units}, {'html': choice, 'key': 'A|B\n\nC|D'},
                      {'html': '<table><tr><td><ol><li>AA</li><li>BB</li></ol></td></tr></table>'},
                      {'html': '<table><tr><td><blockquote>AA<br>BB</blockquote></td></tr></table>'},
                      {'html': '<ul><li>A<ol type="a" start="3"><li>B</li></ol></li></ul>'})
    result = exchange(page, project(cases)['vershion'])
    assert 'file' in result, result.get('error')
    items = result['file']['questionBanks'][0]['record']['bank']['questions']
    assert '|' not in json.dumps(items[0]) and items[1]['type'] == 'multiple-choice'
    notes = ' '.join(result['notes'])
    assert all('Question ' + n + ' uses line breaks' in notes for n in ['3', '4'])
    assert 'Question 5 has a nested list' in notes
    for body in ['<blockquote><p>A|B</p><p>C|D</p></blockquote>',
                 '<ol><li>A|B<ol type="a"><li>C|D</li></ol></li></ol>']:
        assert 'adjacent lines' in exchange(page, project(worksheet({'html': body}))['vershion'])['error']
    part = worksheet({'html': '<div class="question"><strong>Part 1</strong><p>X|Y</p>' + choice +
                      '<strong>Part 2</strong><p>P2</p></div>', 'parts': [1, 1], 'points': 2,
                      'key': 'Part 1. A|B\nPart 2. K2'})
    assert 'adjacent lines' in exchange(page, project(part)['vershion'])['error']
    rows = [r'\begin{aligned}|x|&=3\\|y|&=4\end{aligned}', r'\begin{cases}|x|\\|y|\end{cases}',
            r'\begin{cases}|x|\\\|y\|\end{cases}', r'\begin{cases}|x|\\||y||\end{cases}']
    source = worksheet(*[{'html': r'\[' + row + r'\]', 'key': r'\[' + row + r'\]'} for row in rows])
    result = exchange(page, project(source)['vershion'])
    items = result['file']['questionBanks'][0]['record']['bank']['questions']
    expect_rows = [r'\\\vert{}y\vert', r'\\\vert{}y\vert', r'\\\Vert{}y\Vert', r'\\\Vert{}y\Vert']
    for item, expected in zip(items, expect_rows):
        for field in ['stem', 'suggestedAnswer']:
            node = item[field]['content'][0]['content'][0]
            assert expected in node['source'] and '|' not in node['source']
            assert page.evaluate("s => !!katex.renderToString(s, {displayMode:true, throwOnError:true})", node['source'])
    for unsafe in [r'\begin{darray}{c|c}x&y\end{darray}', r'\hbox{X|Y}']:
        assert 'vertical bar' in exchange(page, project(worksheet({'html': r'\[' + unsafe + r'\]'}))['vershion'])['error']
    table = '<table><tr><td>X</td><td>Y</td></tr><tr><td>Z</td><td>W</td></tr></table>'
    joined = '<div class="question">{}<strong>Part 1</strong>{}<strong>Part 2</strong>{}</div>'
    for body in [joined.format('', 'A|B', 'C|D'), joined.format('A|B', 'C|D', 'Z'),
                 joined.format('', table + choice.replace('C|D', 'CD'), 'Z'),
                 '<ul><li>A|B<ul></ul></li><li>C|D</li></ul>',
                 '<ol><li>A|B<ol></ol></li><li>C|D</li></ol>',
                 '<blockquote><ol type="A"><li>A|B</li><li>C|D</li></ol></blockquote>',
                 '<blockquote><pre>A|B\n\nC|D</pre></blockquote>', '<ol><li>' + table + '</li><li>' + table + '</li></ol>']:
        data = project(worksheet({'html': body, 'key': 'Part 1. A|B\nPart 2. K2'}))['vershion']
        assert 'adjacent lines' in exchange(page, data).get('error', ''), body
    separated = worksheet({'html': joined.format('', 'A|B', 'C|D'), 'parts': [1, 1], 'points': 2},
                          {'html': '<ol><li>' + table + '</li></ol>'})
    result = exchange(page, project(separated)['vershion'])
    assert 'file' in result and 'Question 2 uses line breaks' in ' '.join(result['notes'])
    partial = '<pre>A|B\n</pre>'
    one_cell = '<table><tr><td></td></tr></table>'
    for field, points in [(partial + choice.replace('C|D', 'EE'), [1, 1]), (partial, []),
                          ('A|B<blockquote></blockquote>', []), ('A|B' + one_cell, [])]:
        case = worksheet({'html': joined.format('', field, 'C|D'), 'parts': points,
                          'key': 'Part 1. A|B\nPart 2. K2'})
        assert 'adjacent lines' in exchange(page, project(case)['vershion']).get('error', ''), field
    quote = '<blockquote><p>A|B</p>{}<p>C|D</p></blockquote>'
    edge_rows = []
    for content in ['', '<hr>', '<hr><hr>', '---', '::: next']:
        divider = one_cell.replace('<td>', '<td>' + content)
        edge_rows.extend([{'html': quote.format(divider)},
                          {'html': joined.format('', 'A|B' + divider, 'C|D'), 'key': 'Part 1. K1\nPart 2. K2'}])
    batch = project(worksheet(*edge_rows))['vershion']
    for item in batch['questions']:
        result = exchange(page, {**batch, 'questions': [item]})
        assert 'adjacent lines' in result.get('error', ''), (item['html'], result.get('notes'))
    retained = one_cell.replace('<td>', '<td><hr>MARK')
    result = exchange(page, project(worksheet({'html': quote.format(retained)}))['vershion'])
    assert 'file' in result and 'divider' in ' '.join(result['notes'])
    assert 'file' in exchange(page, project(worksheet({'html': quote.format('<hr>')}))['vershion'])


def assert_choice_instructions(page):
    # Desktop draws a lettered list for both kinds of choice. In particular
    # it cannot infer "select all" from the number of correct choices.
    group = '<div role="group"><ol type="A"><li>AA</li><li>BB</li></ol></div>'
    single = group.replace('"group"', '"radiogroup"')
    split = '<div class="question"><strong>Part 1</strong>' + group + '<strong>Part 2</strong>' + single + '</div>'
    data = project(worksheet(
        {'html': 'ONE_MARK' + single, 'key': 'A: AA'},
        {'html': 'ALL_MARK' + group, 'key': 'B: BB', 'choiceSets': [['B']]},
        {'html': 'ALT_MARK' + group, 'key': 'A: AA\nor\nB: BB', 'choiceSets': [['A', 'B']]},
        {'html': split, 'key': 'Part 1. A: AA\nB: BB\nPart 2. B: BB', 'parts': [1, 2], 'points': 3},
        {'html': 'UNPAIRED_MARK' + single.replace('AA', '<p>AA</p><p>CONTINUED</p>'), 'key': PRIVATE},
    ))
    one, many = 'Circle one.', 'Circle all that apply.'
    for _ in range(2):
        package = exchange(page, data['vershion'])['file']
        records = package['questionBanks'][0]['record']['bank']['questions']
        choices = [*records[:3], *records[3]['parts'], records[4]]
        assert len(choices) == 6
        for item, hint in zip(choices, [one, many, many, many, one, one]):
            assert json.dumps(item['stem']).count(hint) == 1
        assert records[1]['allowMultiple'] and [c['correct'] for c in records[1]['choices']] == [False, True]
        assert records[2]['type'] == 'short-answer'
        assert records[4]['type'] == 'short-answer' and PRIVATE in json.dumps(records[4]['suggestedAnswer'])
        written = json.dumps(records[4]['stem'])
        assert 'ordered-list' not in written and all(label in written for label in ('A. ', 'CONTINUED', 'B. '))
        data = project(package)
        assert data['key']['questions'][2]['key'] == 'A: AA\nor\nB: BB'
        with word_archive(page, data['docx']) as archive:
            doc = archive.read('word/document.xml')
            assert doc.count(one.encode()) == 3 and doc.count(many.encode()) == 3
            assert b'A: AA' not in doc and b'B: BB' not in doc and PRIVATE.encode() not in doc
    # The current control wins over either stock hint left in an edited file.
    records[0]['allowMultiple'] = True
    records[1]['allowMultiple'] = False
    updated = project(package)
    changed = exchange(page, updated['vershion'])['file']['questionBanks'][0]['record']['bank']['questions']
    for original, current, stale in ((changed[0], many, one), (changed[1], one, many)):
        text = json.dumps(original['stem'])
        assert text.count(current) == 1 and stale not in text
    # Keep edited wording even if an editor leaves the generated tag in place.
    hint = next(p for p in records[0]['stem']['content'] if p.get('worksheetChoiceHint'))
    hint['content'][0]['text'] = 'TEACHER_WORDING'
    assert 'TEACHER_WORDING' in project(package)['print']['questions'][0]['html']


def assert_artwork(page):
    entries = json.loads((ROOT / 'img/studio/catalog.json').read_text())['figures']
    result = page.evaluate("""async ([entry, guides]) => {
        const {checkWorksheetFigures, WorksheetFigureWarning, figureActions, unverifiedPictures} = await import('/javascript/stemworksheet-figures.js');
        const {studentEdits} = await import('/javascript/stemstudio-figure-preview.js');
        const {nativeIllustration} = await import('/javascript/stemstudio-native.js');
        const alias = 'vs-' + 'b'.repeat(64);
        const catalog = {figures: {'periodic-table': entry}, figureImages: {'periodic-table': alias}};
        const tools = {load: async () => catalog, studentEdits};
        const stock = '<img src="/img/studio/' + alias + '.png">';
        const html = '<img src="#stem-worksheet-figure-' + 'a'.repeat(64) + '">';
        const visible = {include:true, html, diagram:{source:'periodic-table', params:{}}};
        const hidden = {include:true, html, diagram:{source:'periodic-table', params:{show_answers:false}}};
        async function inspect(item, copy = false, version = 0, extra = {}) {
            try {
                await checkWorksheetFigures(tools, {questions:[item], ...extra}, version, copy);
                return '';
            } catch (error) {
                if (!(error instanceof WorksheetFigureWarning)) throw error;
                return error.message;
            }
        }
        const cases = await Promise.all([
            inspect(visible), inspect(visible, true), inspect(hidden), inspect({...hidden, html:stock}),
            inspect({...visible, include:false}), inspect({...hidden, versions:[visible]}, false, 1),
            inspect({...hidden, versions:[visible]}), inspect(hidden, false, 0, {directionsHtml:stock}),
            inspect({...hidden, context:stock}), inspect({include:true, html:stock+stock}, true),
            inspect({include:true, html:stock, diagram:{source:alias, params:{}}}, true),
            inspect({include:true, html}, false, 0, {figures:{['a'.repeat(64)]:{stock:alias}}}),
        ]);
        const legacy = unverifiedPictures({questions:[{include:true, html}]}).map(picture => picture.where);
        const upload = label => '<img src="/assessment/qimages/studio-' + label.repeat(64) + '.png">';
        const local = unverifiedPictures({directionsHtml:upload('a'), endingHtml:upload('b'), versionCount:2,
            questions:[{include:true, html:upload('a'), diagram:{alt:'MARK'}, versions:[{html:upload('b')}]},
                {include:false, html:upload('c')}]});
        const known = unverifiedPictures({questions:[{include:true, html}], figures:{['a'.repeat(64)]:{stock:alias}}}, catalog);
        for (const source of ['periodic-table', 'native-wave']) {
            const named = {include:true, html, diagram:{source, alt:'Catalog title'}};
            if (unverifiedPictures({questions:[named]}, catalog).length)
                throw new Error('A trusted figure with a default title needs no extra confirmation');
        }
        const superseded = 'vs-' + 'd'.repeat(64);
        const retained = unverifiedPictures({versionCount:2, questions:[{include:true,
            html:stock.replace(alias,superseded), diagram:{source:superseded}, versions:[{html}]}],
            figures:{['a'.repeat(64)]:{stock:superseded}}}, catalog);
        const pinned = '<div>' + html + '<span class="studio-answer-pin" style="left:25%;top:20%">1 __________</span></div>';
        let conflict = '';
        try {
            await checkWorksheetFigures(tools, {directionsHtml:'<img src="/img/quickscience/waves.png">',
                questions:[{include:true,html:pinned,diagram:{source:'native-wave'}}]}, 0);
        } catch (error) { conflict = error.message; }
        // Use the real detached dialog with a local renderer callback. Sending
        // this to the online draft or picking a file is never necessary.
        const node = (tag,text,parent) => {
            const element = document.createElement(tag);
            element.textContent = text || '';
            parent?.append(element);
            return element;
        };
        const button = (text,parent,action) => {
            const btn = node('button',text,parent);
            btn.onclick = action;
            return btn;
        };
        const root = node('section', '', document.body);
        const data = {html:'<img src="/img/quickscience/waves.png">',diagram:{source:'native-wave',params:{}}};
        let apply, prepare, result;
        tools.illustrationEditor = (id,copy,details,img,review,item,save,layout) => {
            copy.params.amplitude = 2;
            apply = save;
            prepare = layout;
        };
        figureActions({root,tools,node,button,parent:root,data,update:async changes => {
            result = changes;
            return true;
        }});
        const edit = root.querySelector('button');
        edit.click();
        root.querySelector('dialog').close();
        const params = {amplitude:2};
        const svg = new DOMParser().parseFromString(nativeIllustration('native-wave', params), 'image/svg+xml').documentElement;
        prepare(svg);
        const ticks = [svg.querySelectorAll('text[y="284"]').length, svg.querySelectorAll('text[y="521"]').length];
        const src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(svg));
        const save = () => apply(src, params, {clear() {}});
        await save();
        const cancelled = !result && !Object.keys(data.diagram.params).length;
        edit.click();
        await save();
        root.remove();
        const board = node('section','',document.body);
        let movement;
        tools.answerPositions = (parent,img,fields) => {fields[0].pin.x=80};
        const restored = {html:pinned.replace(html,'<img src="/img/quickscience/waves.png">')};
        figureActions({root:board,tools,node,button,parent:board,data:restored,run:(_,action)=>action(),
            update:async changes => {movement=changes; return true;}});
        board.querySelector('button').click();
        await board.querySelector('.studio-primary').onclick();
        board.remove();
        const panel = node('section', '', document.body);
        panel.dataset.engine = '1';
        const source = 'titration-curve';
        catalog.figures[source] = guides;
        tools.previewImage = async () => src;
        let applied;
        const ready = new Promise(resolve => {tools.parameterEditor = (id,copy,details,img,action) => resolve(action)});
        figureActions({root:panel,tools,node,button,parent:panel,run:(_,action)=>action(),
            data:{html:'<img src="/img/studio/titration-curve.png">',diagram:{source,params:{answer:false},alt:'OLD_MARK'}},
            update:async changes => {applied=changes; return true;}});
        panel.querySelector('button').click();
        await (await ready).applyToCopy({answer:false,equiv:'Not marked'}, {clear() {}});
        panel.remove();
        return {cases, legacy, local, known, retained, conflict, movement, cancelled, ticks, cleared:applied.diagram.alt === '',
            edited:result.diagram.params.amplitude, mime:result.figure.mimeType,
            embedded:result.html.includes('#stem-worksheet-figure-' + result.id), original:data.html};
    }""", [entries['periodic-table'], entries['titration-curve']])
    assert result['cleared']
    assert [bool(value) for value in result['cases']] == [True, False, False, True, False, True, False, True, True, False, False, True]
    assert result['legacy'] == ['question 1'] and not result['known']
    assert [item['where'] for item in result['retained']] == ['question 1 A', 'question 1 B']
    assert [item['where'] for item in result['local']] == ['introduction', 'question 1 A', 'question 1 B', 'closing section']
    assert result['local'][1]['src'] != result['local'][2]['src']
    assert result['local'][1]['description'] == 'MARK'
    assert 'different answer positions' in result['conflict']
    assert result['movement']['masks'] == [{'x': 25, 'y': 20}] and '80%' in result['movement']['html']
    assert 'version B' in result['cases'][5] and 'Hide answers' in result['cases'][0]
    assert result['ticks'] == [0, 9] and result['cancelled'] and result['edited'] == 2
    assert result['embedded'] and result['mime'] == 'image/png' and '/img/quickscience/waves.png' in result['original']


def assert_draft_description(page):
    # The existing Studio test shell provides the real draft editor with an
    # in-memory item. No rendered image or draft ever leaves this page.
    from stemstudio_figure_browser import HTML, PNG

    def render(route):
        if route.request.post_data_json.get('preview'):
            return route.fulfill(json={'png': base64.b64encode(PNG).decode()})
        return route.fulfill(json={'id': 'studio-' + 'd' * 64})

    page.route('**/draft-test', lambda r: r.fulfill(content_type='text/html', body=HTML))
    page.route('**/img/studio/catalog.json*', lambda r: r.fulfill(path=ROOT / 'img/studio/catalog.json'))
    page.route('**/renderFigure', render)
    page.route('**/studio-' + 'd' * 64 + '.png', lambda r: r.fulfill(content_type='image/png', body=PNG))
    page.goto(URL + '/draft-test')
    page.set_default_timeout(6000)
    page.get_by_text('Edit figure parameters', exact=True).click()
    description = page.get_by_label('Image description for students', exact=True)
    description.fill(PRIVATE)
    page.get_by_role('button', name='Hide answers', exact=True).click()
    page.get_by_role('button', name='Apply figure changes', exact=True).click()
    page.wait_for_function("item.diagram.params?.show_answers === false")
    assert not page.evaluate("item.diagram.alt") and not description.input_value()
    assert PRIVATE not in page.evaluate('JSON.stringify(item)')
    description.fill('STUDENT_DESCRIPTION')
    assert page.evaluate('item.diagram.alt') == 'STUDENT_DESCRIPTION'
    # These optional guides are independent of the answer-key switch. Exercise
    # both the original selector and the new catalog shortcut where available.
    page.evaluate("""marker => {
        item.diagram={id:'titration-curve',source:'titration-curve',alt:marker,params:{answer:false}};
        startMultipart();
    }""", PRIVATE)
    page.get_by_text('Edit figure parameters', exact=True).click()
    button = page.get_by_role('button', name='Hide marked points', exact=True)
    if button.is_visible():
        button.click()
    else:
        page.locator('select:has(option[value="Not marked"])').first.select_option('Not marked')
    page.get_by_role('button', name='Apply figure changes', exact=True).click()
    page.wait_for_function("item.diagram.params?.equiv === 'Not marked'")
    assert not description.input_value() and PRIVATE not in page.evaluate('JSON.stringify(item)')
    levels = page.evaluate("""async () => {
        const {hiddenFigureDetails} = await import('/javascript/stemstudio-figure-description.js');
        const {studentEdits} = await import('/javascript/stemstudio-figure-preview.js');
        const source='titration-curve';
        const defs=(await (await fetch('/img/studio/catalog.json')).json()).figures[source][3];
        const hidden=(from,to)=>hiddenFigureDetails(studentEdits,source,defs,from,to);
        return [hidden({half:true},{half:false}), hidden({}, {equiv:'Dot'}),
                hidden({}, {equiv:defs.equiv[3]}), hidden({half:false}, {half:true})];
    }""")
    assert levels == [True, True, False, False]


def assert_pins(page):
    def position(n, x):
        return (f'<span class="studio-answer-pin" style="left:{x}%;top:50%">'
                f'<strong>{n}</strong> __________</span>')

    def data(x):
        return project(worksheet({'html': '<div class="studio-diagram">MARK<div>'
                                  '<img src="/img/quickscience/punnett-square.png">' +
                                  position(1, 46) + position(2, x) + '</div></div>'}))

    item = data(79)
    images = page.evaluate("""async sheet => {
        const {resolveMedia} = await import('/javascript/stemworksheet-media.js');
        const saved = await resolveMedia(structuredClone(sheet), true);
        const printed = await resolveMedia(structuredClone(saved));
        const transfer = await resolveMedia(structuredClone(saved), true, true);
        return {html: saved.questions[0].html, output: printed.questions[0].html,
            raw: Object.keys(saved.figures), files: Object.keys(transfer.figures),
            publicData: Object.values(transfer.figures)[0].data};
    }""", item['print'])
    assert images['html'].count('studio-answer-pin') == 2
    assert len(images['files']) == 1 and images['files'] != images['raw']
    assert 'studio-answer-pin' not in images['output'] and images['publicData'] in images['output']
    assert '79% across' in images['output']
    assert 'capital T' not in images['output'] and 'lowercase t' not in images['output']
    cues = page.evaluate("""async html => {
        const {formatPrompt} = await import('/javascript/stemworksheet-pages.js');
        const {spaceVariable, pinDescription} = await import('/javascript/stemworksheet-pins.js');
        const div=document.createElement('div');
        div.innerHTML=html;
        formatPrompt(div, {parts:[1,1]});
        const symbol = spaceVariable('1. Find x.');
        return [div.querySelector('.sheet-part-points').textContent, symbol,
            pinDescription([{x:50,y:25}], symbol), spaceVariable('1. Find x + y.'),
            spaceVariable('1. Find x and y.'), spaceVariable('2. Find x.')];
    }""", images['output'])
    assert cues[:2] == ['2 spaces · 1 pt each', 'x'] and '1 for x at 50%' in cues[2]
    assert cues[3:] == ['', '', '']
    # A normal Studio restore can precede the first server validation. Delete
    # all the protected fields from an old prompt without moving any of them.
    restored = page.evaluate("""async html => {
        const {restoreWorksheetCovers} = await import('/javascript/stemworksheet-figures.js');
        const {editableContent, editedHtml} = await import('/javascript/stemworksheet-media.js');
        const item={html, versions:[{html, masks:[{x:12, y:20}]},{html},{html:html.replace('46%', 'bad')}]};
        restoreWorksheetCovers({questions:[item]});
        const div=document.createElement('div');
        editableContent(div, item.html);
        div.querySelectorAll('.studio-answer-pin').forEach(el=>el.remove());
        item.html=editedHtml(div);
        return item;
    }""", item['print']['questions'][0]['html'])
    versions = restored.pop('versions')
    assert restored['masks'] == versions[1]['masks'] == [{'x': 46, 'y': 50}, {'x': 79, 'y': 50}]
    assert versions[0]['masks'] == [{'x': 12, 'y': 20}] and versions[2]['issue'] == 'figure'
    removed = project(worksheet(restored))
    for mode in ['print', 'docx', 'vershion']:
        blocked = page.evaluate("""async ([sheet, transfer]) => {
            const {resolveMedia} = await import('/javascript/stemworksheet-media.js');
            try { await resolveMedia(sheet, transfer, transfer); return ''; }
            catch (e) { return e.message; }
        }""", [removed[mode], mode == 'vershion'])
        assert 'original numbered spaces' in blocked
    assert 'overlap' in exchange(page, data(47)['vershion'])['error']
    disclosed = item['vershion']
    disclosed['directionsHtml'] = '<img src="/img/quickscience/punnett-square.png">'
    assert 'different answer positions' in exchange(page, disclosed)['error']
    # Moving a field must never uncover a previously concealed mark. Inspect
    # actual pixels in the flattened picture, not just its reference or size.
    marked = worksheet({'html': '<div><img src="/img/quickscience/waves.png">' + position(1, 75) + '</div>',
                        'masks': [{'x': 25, 'y': 50, 'text': PRIVATE}]})
    form = project(marked)['print']
    assert form['questions'][0]['masks'] == [{'x': 25, 'y': 50}]
    proof = page.evaluate("""async sheet => {
        const {resolveMedia, mediaId} = await import('/javascript/stemworksheet-media.js');
        const canvas = document.createElement('canvas');
        canvas.width=canvas.height=500;
        const ctx=canvas.getContext('2d');
        ctx.fillRect(0,0,500,500);
        const source={mimeType:'image/png',data:canvas.toDataURL().split(',')[1]};
        const hash=await mediaId(source);
        sheet.figures={[hash]:source};
        sheet.questions[0].html=sheet.questions[0].html.replace('/img/quickscience/waves.png','#stem-worksheet-figure-'+hash);
        const printed = await resolveMedia(sheet);
        const field = printed.questions[0];
        const div=document.createElement('div');
        div.innerHTML=field.html;
        const img=div.querySelector('img');
        await img.decode();
        ctx.drawImage(img,0,0,500,500);
        const sample=x=>[...ctx.getImageData(x,250,1,1).data];
        return {old:sample(125), now:sample(375), outside:sample(250), leaked:'masks' in field ||
            JSON.stringify(printed).includes(source.data) || !!div.querySelector('.studio-answer-pin')};
    }""", form)
    assert proof['old'] == proof['now'] == [255, 255, 255, 255] and proof['outside'] == [0, 0, 0, 255]
    assert not proof['leaked']
    marked['questions'][0]['masks'][0]['x'] = -2
    assert 'position' in project(marked)['error']


def assert_picture_reopen(page):
    # Two references to the same pixels can have different descriptions.
    # Only the explicitly public field may cross the package boundary.
    def image(doc):
        return next(b for b in doc['content'] if b['type'] == 'block-image')

    picture = '<img src="/img/studio/box-plot.png" alt="' + PRIVATE + '">'
    alt = 'A segment on [2, 4] & a mark at "X".'
    option_alt = 'An option with a short horizontal line.'
    pins = ''.join(f'<span class="studio-answer-pin" style="left:{x}%;top:50%">{i} __________</span>'
                   for i, x in enumerate((46, 79), 1))
    source = worksheet(
        {'html': 'ART_MARK' + picture, 'diagram': {'source': 'box-plot', 'params': {}, 'alt': alt}},
        {'html': 'SECOND_MARK' + picture},
        {'html': '<div class="studio-diagram">FIELD_MARK<div><img src="/img/quickscience/punnett-square.png">' +
                 pins + '</div></div>', 'diagram': {'source': 'native-punnett', 'alt': PRIVATE},
         'parts': [1, 1], 'points': 2, 'key': 'Part 1. K1\nPart 2. K2', 'lines': 2, 'pageBreak': True},
        {'html': '<div role="radiogroup"><ol type="A"><li>' + picture + '</li><li>BB</li></ol></div>',
         'key': 'B: BB', 'diagram': {'alt': option_alt}})
    data = project(source)
    for _ in range(2):
        package = exchange(page, data['vershion'])['file']
        bank = package['questionBanks'][0]['record']
        assert PRIVATE not in json.dumps(package)
        assert len(bank['media']) == 2
        questions = bank['bank']['questions']
        first, second, diagram = (image(q['stem']) for q in questions[:3])
        assert image(questions[3]['choices'][0]['content'])['alt'] == option_alt
        assert first['asset'] == second['asset'] and first['alt'] == alt and second['alt'] == 'Figure'
        assert '79% across' in diagram['alt'] and 'capital T' not in diagram['alt']
        data = project(package)
        assert 'error' not in data, data.get('error')
        with word_archive(page, data['docx']) as archive:
            doc = archive.read('word/document.xml')
            descriptions = [n.get('descr') for n in ElementTree.fromstring(doc).iterfind('.//{*}docPr')]
            assert descriptions == [alt, 'Figure', diagram['alt'], option_alt]
            assert doc.count(b'For keyboard entry') == 1 and b'1. __________' in doc and b'2. __________' in doc
            assert doc.count(b'<w:pageBreakBefore') == 1 and doc.count(b'<w:pBdr>') == 2
            assert PRIVATE.encode() not in doc and b'K1' not in doc
        result = page.evaluate("""async sheet => {
            const {resolveMedia} = await import('/javascript/stemworksheet-media.js');
            const {renderPages} = await import('/javascript/stemworksheet-pages.js');
            await renderPages(document, [await resolveMedia(sheet)], location.origin);
            return {alt:[...document.images].map(img=>img.alt), text:document.body.innerText};
        }""", data['print'])
        assert result['alt'] == descriptions and '2 spaces · 1 pt each' in result['text']
        assert result['text'].count('On paper, write in the numbered spaces.') == 1
    # Ordinary file metadata can contain answers. It is never the public
    # worksheet description, including in older exports from MyOpenSTEM.
    first['alt'] = PRIVATE
    safe = json.dumps(project(package)['print'])
    assert PRIVATE not in safe and '[2, 4]' in safe
    first.pop('worksheetStudentAlt')
    assert PRIVATE not in json.dumps(project(package)['print'])
    generator = bank.pop('generator')
    assert option_alt not in json.dumps(project(package)['print'])
    bank['generator'] = generator
    for invalid in (0, '2', 101):
        diagram['worksheetAnswerSpaces'] = invalid
        assert 'answer spaces' in project(package)['error']
    diagram['worksheetAnswerSpaces'] = 2
    del bank['media'][0]
    assert 'missing' in project(package)['error']

    # Built-in descriptions come from the worksheet renderer. A reader can
    # use the same public field without ever accepting raw image metadata.
    drawings = {'plane': 'stem-worksheet-coordinates.svg', 'grid': 'stem-worksheet-grid.svg',
                'wave': 'quickscience/waves.png', 'heating': 'quickscience/heating-curve.png',
                'punnett': 'quickscience/punnett-square.png'}
    data = project(worksheet(*({'html': f'<img src="/img/{path}" alt="{PRIVATE}">'} for path in drawings.values())))
    for _ in range(2):
        package = exchange(page, data['vershion'])['file']
        questions = package['questionBanks'][0]['record']['bank']['questions']
        pictures = [image(q['stem']) for q in questions]
        assert [p['worksheetKind'] for p in pictures] == ['worksheet-' + kind for kind in drawings]
        assert all(p.get('worksheetStudentAlt') == p['alt'] and p['alt'] != 'Figure' for p in pictures)
        assert PRIVATE not in json.dumps(package)
        data = project(package)
        with word_archive(page, data['docx']) as archive:
            document = ElementTree.fromstring(archive.read('word/document.xml'))
            assert [n.get('descr') for n in document.iterfind('.//{*}docPr')] == [p['alt'] for p in pictures]
    # An edited public description wins over the automatic wave samples.
    pictures[2].update(worksheetStudentAlt='EDITED_WAVE', alt=PRIVATE)
    edited = project(package)
    assert PRIVATE not in json.dumps(edited['print'])
    with word_archive(page, edited['docx']) as archive:
        assert b'EDITED_WAVE' in archive.read('word/document.xml')
    again = exchange(page, edited['vershion'])['file']['questionBanks'][0]['record']['bank']['questions']
    assert image(again[2]['stem'])['worksheetStudentAlt'] == 'EDITED_WAVE'


WORKSHEET_EDITOR = """
        const {worksheetStudio} = await import('/javascript/stemworksheet.js');
        const {unverifiedPictures} = await import('/javascript/stemworksheet-figures.js');
        const node = (tag, text, parent) => {
            const el = document.createElement(tag);
            if (text) el.textContent = text;
            parent?.append(el);
            return el;
        };
        const root = node('main', '', document.body);
        const elements = {};
        const byId = id => elements[id] ??= node('div', '', node('div', '', root));
        const button = (label, parent, click) => {
            const el = node('button', label, parent);
            el.onclick = click;
            return el;
        };
        const field = (parent, label, value, set) => {
            const input = node(label === 'Answer for this version' ? 'textarea' : 'input', '', node('label', label, parent));
            input.value = value;
            input.oninput = () => set(input.value);
            return input;
        };
"""


def edit_pictures(page, sheet, index=None, action=None, answer_text=None, source=None):
    # Exercise the worksheet editor with a local document. Keep its preview
    # panel hidden so the test can inspect the exact state sent to PHP.
    return page.evaluate("""async ([sheet, index, actions, answerText, source]) => {""" + WORKSHEET_EDITOR + """
        let attempted = false;
        const api = async (name, body) => {
            if (name === 'worksheetSource' && source) {
                if (body.drawings !== 1 || body.checkPlotLabels !== true || body.blankPlots !== true) throw new Error('Missing plot capability');
                return structuredClone(source);
            }
            if (name === 'checkWorksheet' && source) {
                if (body.output !== 'json' || !Object.keys(body.worksheet.figures).length) throw new Error('Missing drawing');
                attempted = true;
                if (answerText === 'reject') throw new Error('Could not validate replacement');
                if (answerText === 'large') body.worksheet.questions[0].html = 'A'.repeat(2500001);
                return {worksheet:body.worksheet};
            }
            if (name !== 'saveWorksheet') throw new Error(name);
            sheet = structuredClone(body.worksheet);
            return {saved:{document:sheet, revision:2}};
        };
        byId('worksheet').hidden = true;
        let task;
        const editor = worksheetStudio({root, byId, node, field, button, api, run:(label, fn)=>task=fn()});
        if (source) {
            byId('sheet-source').value = 'assignment';
            byId('version-count').value = '2';
            byId('load-sheet').click();
            await task;
            if (!attempted) throw new Error('Did not validate the painted copy');
            await byId('save-sheet').onclick();
        } else editor.restore({document:sheet, revision:1});
        for (const title of root.querySelectorAll('.ws-item-name')) title.click();
        for (const action of actions) {
            if (action === 'undo') {
                byId('undo').onclick();
                await byId('save-sheet').onclick();
                continue;
            }
            const el = typeof index === 'number' ? root.querySelectorAll('[aria-label="Question text"]')[index]
                : root.querySelector('[aria-label="' + index + '"]');
            const [first, second] = el.querySelectorAll('img');
            const [a, b, c, d] = el.querySelectorAll('li');
            if (Array.isArray(action)) el.querySelectorAll('li')[action[0]].querySelector('p').textContent = action[1];
            if (action === 'describe') {
                const field = [...el.parentElement.querySelectorAll('label')].find(x =>
                    x.textContent.startsWith('Student description for this picture')).querySelector('input,textarea');
                field.value = answerText;
                field.dispatchEvent(new InputEvent('input'));
                continue;
            }
            if (action === 'remove' || action === 'exclude') first.remove();
            if (action === 'removeLast') second.remove();
            if (action === 'swap') {
                first.remove();
                second.remove();
                a.prepend(second);
                b.prepend(first);
            }
            if (action === 'move') b.after(a);
            if (action === 'moveEnds') {
                a.before(d);
                c.after(a);
            }
            if (action === 'caption') a.querySelector('p').textContent = 'ZZ';
            if (action === 'text') c.querySelector('p').textContent = 'FF';
            if (action === 'distractor') a.append('NEW DISTRACTOR');
            if (action === 'swapCaptions' || action === 'duplicate') a.querySelector('p').textContent = 'BB';
            if (action === 'swapCaptions' || action === 'finishSwap') b.querySelector('p').textContent = 'AA';
            if (action === 'prompt') el.prepend('EDITED ');
            if (action === 'fill') el.querySelector('li:last-child').textContent = 'REPLACEMENT';
            el.dispatchEvent(new InputEvent('input', {bubbles:true}));
            if (action === 'exclude') byId('sheet-items').children[index].querySelector('input[type=checkbox]').click();
            if (action === 'confirm') {
                const answer = el.parentElement.querySelector('details');
                const input = answer.querySelector('textarea');
                if (!answer.open || answer.querySelector('button').parentElement.hidden) throw new Error('Missing key review');
                input.value = answerText;
                input.dispatchEvent(new InputEvent('input'));
                answer.querySelector('button').click();
            }
        }
        const text = [...root.querySelectorAll('p')].map(p=>p.textContent).filter(t=>t.startsWith('Student description'));
        root.remove();
        return {sheet, text, checks:unverifiedPictures(sheet).length, reviews:unverifiedPictures(sheet),
            labels:[...root.querySelectorAll('label')].map(el=>el.textContent),
            keys:[...root.querySelectorAll('details textarea')].map(el=>el.value)};
    }""", [sheet, index, [action] if isinstance(action, str) else action or [], answer_text, source])


def assert_point_plot(page):
    response = json.loads(subprocess.check_output(
        [os.getenv('PHP_BIN', 'php'), 'tests/stemworksheet_scoring.php', '--point-plot'], cwd=ROOT))
    held = response['worksheet']
    assert 'error' in project(held)
    assert 'PRIVATE_FIXTURE_MARKER' not in json.dumps(response['drawings'])
    painted = page.evaluate("""async ({worksheet, drawings}) => {
        const {paintWorksheetDrawings, picture} = await import('/javascript/stemworksheet-media.js');
        const {unverifiedPictures} = await import('/javascript/stemworksheet-figures.js');
        const first = drawings[0];
        const svg = first.pointPlot;
        const original = await picture(new Blob([svg], {type:'image/svg+xml'}));
        const result = await paintWorksheetDrawings(worksheet, drawings);
        if (result === worksheet || Object.values(result.figures)[0]?.data !== original.data)
            throw new Error('Expected the unchanged point plot');
        if (unverifiedPictures(result, {}).length !== 2) throw new Error('Descriptions still needed on both versions');
        const covered = svg.replace('cx="52"', 'cx="36"');
        const dark = svg.replace('fill="#fff"', 'fill="black"');
        const under = svg.replace('<text x="52"', '<circle cx="36" cy="32" r="4" fill="#135"/><text x="52"');
        const left = svg.replace('x="44"', 'x="16"');
        const right = svg.replace('x="52" y="17"', 'x="304" y="17"').replace('Reading (°C)', 'I HIDDEN');
        const away = svg.replace('cx="52"', 'cx="100"');
        const hidden = away.replace('fill="#135"', 'fill="white"');
        const coveredPoint = svg.replace('r="4"', 'r="3"').replace('</svg>',
            '<circle cx="52" cy="32" r="4" fill="white"/></svg>');
        const panel = away.replace('<text x="52"', '<rect x="47" y="22" width="250" height="138" fill="#135"/><text x="52"');
        const partialPoint = away.replace('</svg>', '<path d="M100 25V39" stroke="#fff" stroke-width="4"/></svg>');
        const hollow = svg.replace('fill="#135"', 'fill="white" stroke="#135" stroke-width="2"');
        if (await paintWorksheetDrawings(worksheet, [{...first, pointPlot:hollow}]) === worksheet)
            throw new Error('Expected an outlined hollow point to print');
        for (const bad of [hidden, coveredPoint, panel, partialPoint, away.replace('fill="#135"', 'fill="#fefefe"'),
                away.replace('r="4"', 'r="0.5"'), dark, under, right, left.replace('>50<', '>150<'), left.replace('>50<', '>-10<'),
                covered, covered.replace('fill="#135"', 'fill="white"'),
                covered.replace('fill="#135"', 'fill="black"'), svg.replace('y="17"', 'y="35"'),
                svg.replace('x="44"', 'x="0"'), svg.replace('>50<', '> <'), 'not a plot']) {
            if (bad === svg) throw new Error('Missing negative case');
            if (await paintWorksheetDrawings(worksheet, [{...first, pointPlot:bad}]) !== worksheet)
                throw new Error('Hold covered, invisible or invalid plot labels and points');
        }
        const partial = await paintWorksheetDrawings(worksheet, [{...first, pointPlot:covered}, drawings[1]]);
        if (!partial.questions[0].issue || partial.questions[0].versions[0].issue)
            throw new Error('Only the failing version stays on hold');
        return result;
    }""", response)
    assert len(painted['figures']) == 1 and 'pointPlot' not in json.dumps(painted) and '<svg' not in json.dumps(painted)
    data = project(painted)
    assert 'error' not in data and 'key' not in data['print']['questions'][0]
    assert 'PRIVATE_FIXTURE_MARKER' not in json.dumps(data['print'])
    assert data['key']['questions'][0]['key'] == response['drawings'][0]['key']
    assert edit_pictures(page, None, source=response)['sheet'] == painted
    assert edit_pictures(page, None, answer_text='reject', source=response)['sheet'] == held


def assert_blank_plots(page):
    response = json.loads(subprocess.check_output(
        [os.getenv('PHP_BIN', 'php'), 'tests/stemworksheet_scoring.php', '--blank-plot'], cwd=ROOT))
    sheet = response['worksheet']
    assert 'panels' not in json.dumps(sheet) and '77231' not in json.dumps(response['blankPlots'])
    for failure in ('large', 'reject'):
        assert edit_pictures(page, None, answer_text=failure, source=response)['sheet'] == sheet
    edited = edit_pictures(page, None, source=response)
    assert edited['checks'] == 2
    loaded = edited['sheet']
    assert len(loaded['figures']) == 1
    original = project(sheet)
    saved = project(loaded)
    original_record = exchange(page, original['vershion'])['file']['questionBanks'][0]['record']['bank']['questions'][0]
    package = exchange(page, saved['vershion'])['file']
    after = deepcopy(package['questionBanks'][0]['record']['bank']['questions'][0])
    assert original_record['type'] == after['type'] == 'multipart'
    images = [a for a in after['stem']['content'] if a['type'] == 'block-image']
    assert len(images) == 1 and images[0]['worksheetSection'] == 'context'
    after['stem']['content'].remove(images[0])
    assert after == original_record, 'Do not collapse or change the separately scored answers'
    question = saved['json']['questions'][0]
    assert question['key'] == sheet['questions'][0]['key'] and question['html'] == sheet['questions'][0]['html']
    alt = question['contextPictures'][0]['alt']
    assert 'Height (m)' in alt and '−5' in alt and '20' in alt
    assert question['versions'][0]['contextPictures'][0]['alt'] == alt
    for data in [saved, project(package)]:
        assert 'error' not in data, data.get('error')
        assert alt in data['print']['questions'][0]['context']
        assert all(token not in json.dumps(data['print']) for token in ('77231', '77232', 'PRIVATE_FIXTURE_MARKER', 'panels'))
        with word_archive(page, data['docx']) as archive:
            word = ElementTree.fromstring(archive.read('word/document.xml'))
            assert [p.get('descr') for p in word.iterfind('.//{*}docPr')] == [alt]
    # Directions follow the first and last included questions, even
    # when the teacher changes that selection after loading the plots.
    for location, slot in [('directions', 1), ('ending', 0)]:
        pictured = deepcopy(sheet)
        neighbor = deepcopy(sheet['questions'][0])
        neighbor['id'] = '00000000000000ab'
        neighbor['versions'][0]['id'] = '00000000000000cd'
        pictured['questions'].append(neighbor)
        pictured[location + 'Html'] = loaded['questions'][0]['context']
        pictured[location + 'Pictures'] = loaded['questions'][0]['contextPictures']
        pictured['figures'] = loaded['figures']
        staged = page.evaluate("""async ([w, p]) => {
            const {addBlankPlots} = await import('/javascript/stemworksheet-plots.js');
            return addBlankPlots(w, [p]);
        }""", [pictured, dict(response['blankPlots'][0], slot=slot)])
        assert staged['added'] == 0 and staged['skipped'] == [{'slot': slot, 'version': 0}]
        staged['sheet']['questions'][1 - slot]['include'] = False
        assert 'file' in exchange(page, project(staged['sheet'])['vershion'])
    page.evaluate("""async ({worksheet, blankPlots}) => {
        const {addBlankPlots} = await import('/javascript/stemworksheet-plots.js');
        const original = JSON.stringify(worksheet);
        const battery = [
            {min:-7.5, max:0, step:0.25, marker:-3, vertical:false, label:''},
            {min:-10, max:10, step:1, marker:0, vertical:true, label:'Position'},
            {min:0, max:23, step:1, x:[0,1,2], xlabel:'Run', ylabel:'Mass'},
            {min:-3, max:4, step:1, x:[0,1,2], xlabel:'Run', ylabel:'Mass'},
            {min:-1, max:22, step:1, x:[0,1,2], xlabel:'Run', ylabel:'Mass'},
            {min:0, max:35, step:1, x:[0,1,2], xlabel:'Run', ylabel:'Mass'},
            {min:-5, max:5, step:0.1, marker:0, vertical:true, label:'Residual'}
        ];
        for (const panel of battery) {
            const {sheet, added} = await addBlankPlots(worksheet, [{slot:0,version:0,panels:[panel]}]);
            if (added !== 1 || sheet.questions[0].versions[0].contextPictures) throw new Error('Wrong version');
            const entry = sheet.questions[0].contextPictures[0];
            const img = new Image();
            img.src = 'data:image/png;base64,' + sheet.figures[entry.asset].data;
            await img.decode();
            const canvas = document.createElement('canvas');
            canvas.width = img.width;
            canvas.height = img.height;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0);
            if (panel.vertical && panel.step === 0.1) {
                if (!entry.alt.includes('Ticks every 0.5.')) throw new Error('Wrong printed tick interval');
                // At the zero tick, then halfway to the next tick.
                if (ctx.getImageData(632,337,1,1).data[0] >= 140 || ctx.getImageData(632,325,1,1).data[0] < 240)
                    throw new Error('Fine ticks merged into a bar');
            }
            if (panel.x) {
                const tick = value => Math.round((246 - 205 * (value - panel.min) / (panel.max-panel.min)) * 2);
                if (panel.min === -1 && panel.max === 22) {
                    // With the lower bound already at left, zero is labelled at right.
                    const pixels = ctx.getImageData(1232, tick(0)-19, 36, 38).data;
                    if (!pixels.some((v,i) => i%4 === 0 && v<120)) throw new Error('Unlabelled zero');
                }
                if (panel.max === 35) {
                    if (!entry.alt.includes('0 to 35.') || !entry.alt.includes('every 2 from 2 to 32.'))
                        throw new Error('Missing fine guides or crowded boundary');
                    continue;
                }
                for (let i=panel.min; i<=panel.max; i++) {
                    const row = ctx.getImageData(190, tick(i) - 1, 1, 3).data;
                    if (Math.min(row[0],row[4],row[8]) >= 230) throw new Error('Missing horizontal guide at ' + i);
                }
            }
        }
        for (const max of [20, 24.25]) {
            const panels = ['A', 'B'].map(ylabel => ({
                min:0, max, step:0.25, x:[0,1,2], xlabel:'Time', ylabel
            }));
            const result = await addBlankPlots(worksheet, [{slot:0, version:0, panels}]);
            const alt = result.sheet.questions[0].contextPictures?.[0].alt;
            if (!alt || (alt.match(/Blank grid/g) || []).length !== 2 ||
                !alt.includes(max === 20 ? 'guides every 1.' : 'guides at both ends and every 1 from 1 to 23.'))
                throw new Error('Paired scales must fit a single picture description');
        }
        const repeated = {questions: Array.from({length:19}, () => ({
            html:'Test', versions:Array.from({length:7}, () => ({html:'Test'}))
        }))};
        const scales = Array.from({length:152}, (_, i) => ({
            slot:i%19, version:Math.floor(i/19), panels:blankPlots[0].panels
        }));
        const shared = await addBlankPlots(repeated, scales);
        if (shared.added !== 152 || Object.keys(shared.sheet.figures).length !== 1 ||
            !shared.sheet.questions[18].versions[6].contextPictures) throw new Error('Repeated graph lost');
        const over = {...worksheet, figures:{full:{data:'A'.repeat(2000000)}}};
        const skipped = await addBlankPlots(over, blankPlots);
        if (skipped.sheet !== over || skipped.skipped.length !== 2) throw new Error('Do not add excess pictures');
        const mixed = await addBlankPlots(worksheet, [{slot:0,version:0,review:true},blankPlots[1]]);
        if (mixed.added !== 1 || mixed.skipped[0].version !== 0) throw new Error('Missing review position');
        if (JSON.stringify(worksheet)!==original) throw new Error('Changed original worksheet');
    }""", response)


def assert_native_drawing(page):
    response = json.loads(subprocess.check_output(
        [os.getenv('PHP_BIN', 'php'), 'tests/stemworksheet_scoring.php', '--drawing'], cwd=ROOT))
    held = response['worksheet']
    assert 'error' in project(held)
    assert 'pendingDrawing' not in json.dumps(held) and '<svg' not in json.dumps(held)
    for fail in ('reject', 'large'):
        result = edit_pictures(page, None, answer_text=fail, source=response)['sheet']
        assert result == held, 'Keep both held forms if the painted copy cannot load'
    loaded = edit_pictures(page, None, source=response)['sheet']
    assert not loaded['questions'][0]['issue'] and len(loaded['figures']) == 1
    painted = page.evaluate("""async ({worksheet, drawings}) => {
        const {paintWorksheetDrawings} = await import('/javascript/stemworksheet-media.js');
        const {unverifiedPictures} = await import('/javascript/stemworksheet-figures.js');
        const before = JSON.stringify(worksheet);
        const result = await paintWorksheetDrawings(worksheet, drawings);
        const reviews = unverifiedPictures(result, {});
        if (reviews.length !== 2 || reviews[0].version !== 0 || reviews[1].version !== 1)
            throw new Error('Check the picture separately on both forms');
        const budget = {...worksheet, figures: {full: {data: 'A'.repeat(2000000)}}};
        if (await paintWorksheetDrawings(budget, drawings) !== budget) throw new Error('Over budget');
        const failed = await paintWorksheetDrawings(worksheet,
            [{...drawings[0], svg: 'unreadable'}, drawings[1]]);
        if (failed.questions[0].issue !== 'interactive' || failed.questions[0].versions[0].issue)
            throw new Error('A failed picture must hold only the affected version');
        const blank = '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="80">' +
            '<rect width="100" height="80"/><rect width="200" height="80" fill="white"/></svg>';
        const empty = await paintWorksheetDrawings(worksheet, [{...drawings[0], svg: blank}]);
        if (empty !== worksheet) throw new Error('Invisible or covered drawing must keep its warning');
        if (JSON.stringify(worksheet) !== before) throw new Error('Held form was mutated');
        return result;
    }""", response)
    assert len(painted['figures']) == 1 and '<svg' not in json.dumps(painted)
    data = project(painted)
    assert 'error' not in data, data.get('error')
    item = data['json']['questions'][0]
    assert item['html'] == item['versions'][0]['html'] and item['key'] == item['versions'][0]['key']
    assert not item['issue'] and item['html'].count('__________') == 2
    assert '77231' in item['key'] and '77232' in item['key']
    assert data['docx'] == data['print']
    assert all(s not in json.dumps(data['print']) for s in (PRIVATE, '77231', '77232', '<svg'))
    image = next(iter(data['print']['figures'].values()))
    assert image['mimeType'] == 'image/png'
    assert base64.b64decode(image['data']).startswith(b'\x89PNG\r\n')
    alt = 'Horizontal scale with a point and an ellipse.'
    changed = edit_pictures(page, data['json'], 0, 'describe', alt)['sheet']
    assert alt in changed['questions'][0]['studentPictures'][0]['alt']
    assert not changed['questions'][0]['versions'][0].get('studentPictures')
    edited = project(changed)
    assert alt in edited['print']['questions'][0]['html']
    with word_archive(page, edited['docx']) as archive:
        word = ElementTree.fromstring(archive.read('word/document.xml'))
        assert [p.get('descr') for p in word.iterfind('.//{*}docPr')] == [alt]
    package = exchange(page, edited['vershion'])['file']
    reopened = project(package)
    assert alt in reopened['print']['questions'][0]['html']
    cleared = edit_pictures(page, edited['json'], 0, 'describe', '')['sheet']
    assert alt not in json.dumps(project(cleared)['print'])
    removed = edit_pictures(page, edited['json'], 0, 'remove')['sheet']
    assert not removed['questions'][0].get('studentPictures')
    for kind in ('plane', 'grid', 'wave', 'punnett', 'heating'):
        built_in = deepcopy(data['json'])
        first = built_in['questions'][0]
        first['html'] = first['html'].replace('<img ', '<img class="worksheet-' + kind + '" ')
        result = edit_pictures(page, built_in)
        assert 'Student description for this picture' not in result['labels']
    upload = deepcopy(data['json'])
    upload['questions'][0]['diagram'] = {'alt': 'Old description'}
    assert edit_pictures(page, upload)['reviews'][0]['description'] == 'Old description'
    updated = edit_pictures(page, upload, 0, 'describe', alt)
    assert updated['reviews'][0]['description'] == alt
    printed = project(updated['sheet'])['print']['questions'][0]['html']
    assert alt in printed and 'Old description' not in printed


def assert_section_pictures(page):
    # Each section is emitted into a different question stem. A generated
    # chart and its accessible table must come back together, exactly once.
    chart = ('<table class="worksheet-pie"><tr><th>ID</th><th>ITEM</th><th>SHARE</th></tr>'
             '<tr><td>A</td><td>LEFT</td><td>60%</td></tr><tr><td>B</td><td>RIGHT</td><td>40%</td></tr></table>')
    source = worksheet({'html': 'INTRO'}, {'html': 'PROMPT', 'context': chart}, {'html': 'LAST'})
    source.update(directionsHtml=chart, endingHtml=chart)
    data = project(source)
    alt = 'Pie chart. Sector labels and percentages follow in the table.'
    for _ in range(2):
        package = exchange(page, data['vershion'])['file']
        bank = package['questionBanks'][0]['record']
        charts = [b for q in bank['bank']['questions'] for b in q['stem']['content'] if b['type'] == 'block-image']
        assert len(bank['media']) == 1 and [p['worksheetSection'] for p in charts] == ['directions', 'context', 'ending']
        assert [p['worksheetStudentAlt'] for p in charts] == [alt] * 3
        for picture in charts:
            picture['alt'] = PRIVATE
        opened = project(package)
        assert 'error' not in opened, opened.get('error')
        saved = page.evaluate("""async sheet =>
            (await import('/javascript/stemworksheet-media.js')).resolveMedia(sheet, true)""", opened['json'])
        data = project(saved)
        view = data['print']
        assert PRIVATE not in json.dumps(view) and 'Pictures' not in json.dumps(view)
        for html in [view['directionsHtml'], view['questions'][1]['context'], view['endingHtml']]:
            assert html.count('<img ') == html.count('<table') == html.count(alt) == 1
            assert '60%' in html and '40%' in html
        with word_archive(page, data['docx']) as archive:
            word = ElementTree.fromstring(archive.read('word/document.xml'))
            assert [p.get('descr') for p in word.iterfind('.//{*}docPr')] == [alt] * 3
    for field in ('Directions', 'Shared directions', 'Closing directions'):
        changed = edit_pictures(page, data['json'], field, 'remove')
        assert len(changed['text']) == 2
        assert json.dumps(project(changed['sheet'])['print']).count(alt) == 2

    # A flattened numbered picture in a shared section also needs a typing
    # line in Word. The package contains no movable covers or source labels.
    numbered = ('<div class="studio-diagram">FIELD<div><img src="/img/quickscience/punnett-square.png">'
                '<span class="studio-answer-pin" style="left:44%;top:50%">1 __________</span></div></div>')
    source['directionsHtml'] = source['questions'][1]['context'] = source['endingHtml'] = numbered
    data = project(source)
    for _ in range(2):
        exported = exchange(page, data['vershion'])
        assert sum('Numbered spaces are embedded' in note for note in exported['notes']) == 1
        package = exported['file']
        questions = package['questionBanks'][0]['record']['bank']['questions']
        assert [b['worksheetAnswerSpaces'] for q in questions for b in q['stem']['content']
                if b['type'] == 'block-image'] == [1, 1, 1]
        data = project(package)
        with word_archive(page, data['docx']) as archive:
            xml = archive.read('word/document.xml')
            assert xml.count(b'For keyboard entry') == xml.count(b'1. __________') == 3
            assert b'capital T' not in xml


def assert_composite_pictures(page):
    # Use the same pixels for two options. A separate prompt also has a
    # flattened numbered field. No raw image metadata is student-facing.
    img = '<img src="/img/studio/box-plot.png">'
    choice = '<div role="radiogroup"><ol type="A"><li>' + img + '</li><li>{}</li></ol></div>'
    source = worksheet(
        {'html': '<div class="studio-diagram">FIELD<div><img src="/img/quickscience/punnett-square.png">' +
                 '<span class="studio-answer-pin" style="left:46%;top:50%">1 __________</span></div></div>'},
        {'html': 'PAIR' + choice.format(img), 'key': 'A:'},
        {'html': 'PROMPT' + choice.format('BB'), 'key': 'B: BB'})
    package = exchange(page, project(source)['vershion'])['file']
    bank = package['questionBanks'][0]['record']
    field, pair, mixed = bank['bank']['questions']
    pinned = next(b for b in field['stem']['content'] if b['type'] == 'block-image')
    mixed['stem']['content'].insert(0, deepcopy(pinned))
    mixed['choices'][0]['content']['content'][0] = deepcopy(pinned)
    # A desktop editor can embed the original PNG. A private Studio save
    # rasterizes it afresh, so both descriptions need the resulting media ID.
    original = (ROOT / 'img/studio/box-plot.png').read_bytes()
    asset = 'sha256:' + hashlib.sha256(original).hexdigest()
    box = next(m for m in bank['media'] if m['id'] != pinned['asset'])
    box.update(id=asset, data=base64.b64encode(original).decode())
    for option in pair['choices']:
        option['content']['content'][0]['asset'] = asset
    labels = ['LEFT_OPTION', 'RIGHT_OPTION', 'THIRD_OPTION']
    for option, label in zip([*pair['choices'], mixed['choices'][0]], labels):
        picture = option['content']['content'][0]
        assert picture['type'] == 'block-image'
        picture.update(alt=PRIVATE, worksheetStudentAlt=label)
    expected = [pinned['alt'], *labels[:2], pinned['alt'], labels[2]]
    for _ in range(2):
        data = project(package)
        assert 'error' not in data, data.get('error')
        assert PRIVATE not in json.dumps(data['print']) and 'studentPictures' not in json.dumps(data['print'])
        review = edit_pictures(page, data['json'])
        assert review['checks'] == 5
        assert review['text'] == [f'Student description for picture {n} — {alt}'
                                  for n, alt in zip([1, 1, 2, 1, 2], expected)]
        saved = page.evaluate("""async sheet => {
            const {resolveMedia} = await import('/javascript/stemworksheet-media.js');
            return resolveMedia(sheet, true);
        }""", data['json'])
        pictures = saved['questions'][1]['studentPictures']
        assert pictures[0]['asset'] == pictures[1]['asset'] and pictures[0]['asset'] in saved['figures']
        data = project(saved)
        assert 'error' not in data, data.get('error')
        with word_archive(page, data['docx']) as archive:
            doc = archive.read('word/document.xml')
            assert [n.get('descr') for n in ElementTree.fromstring(doc).iterfind('.//{*}docPr')] == expected
            assert doc.count(b'For keyboard entry') == 3 and doc.count(b'1. __________') == 3
            assert b'For keyboard entry, picture 1' in doc and b'For keyboard entry, choice A' in doc
            assert PRIVATE.encode() not in doc
        package = exchange(page, data['vershion'])['file']
        bank = package['questionBanks'][0]['record']
        assert len(bank['media']) == 2 and PRIVATE not in json.dumps(package)
        field, pair, mixed = bank['bank']['questions']
        assert [c['correct'] for c in pair['choices']] == [True, False]
        assert [c['correct'] for c in mixed['choices']] == [False, True]
        assert [c['content']['content'][0]['worksheetStudentAlt'] for c in pair['choices']] == labels[:2]
        assert next(n for n in mixed['stem']['content'] if n['type'] == 'block-image')['worksheetAnswerSpaces'] == 1
        option = mixed['choices'][0]['content']['content'][0]
        assert option['worksheetAnswerSpaces'] == 1 and option['worksheetStudentAlt'] == labels[2]

    # Deleting the prompt leaves the pictured choice and its typing line.
    # Excluding an edited question must also permit private saves and print.
    for action in ('remove', 'exclude'):
        change = edit_pictures(page, saved, 2, action)
        edited = change['sheet']
        assert [p['alt'] for p in edited['questions'][2]['studentPictures']] == [labels[2]]
        assert 'worksheet-occurrence' not in json.dumps(edited)
        edited = project(edited)
        assert len(edited['print']['questions']) == (3 if action == 'remove' else 2)
        again = exchange(page, edited['vershion'])['file']
        assert 'error' not in project(again)
        with word_archive(page, edited['docx']) as archive:
            xml = archive.read('word/document.xml')
            assert xml.count(b'For keyboard entry') == (2 if action == 'remove' else 1)

    swapped = edit_pictures(page, saved, 1, 'swap')
    assert [p['alt'] for p in swapped['sheet']['questions'][1]['studentPictures']] == labels[1::-1]
    assert swapped['text'][1].endswith(labels[1]) and swapped['text'][2].endswith(labels[0])
    changed = edit_pictures(page, saved, 1, 'removeLast')
    assert [p['alt'] for p in changed['sheet']['questions'][1]['studentPictures']] == labels[:1]
    edited = project(changed['sheet'])
    assert labels[0] in json.dumps(edited['print']) and labels[1] not in json.dumps(edited['print'])
    assert 'empty choice' in exchange(page, edited['vershion'])['error']
    filled = edit_pictures(page, edited['json'], 1, 'fill')
    again = exchange(page, project(filled['sheet'])['vershion'])['file']
    assert 'REPLACEMENT' in json.dumps(project(again)['print'])

    saved['questions'][0]['masks'] = [{'x': 10, 'y': 20}]
    assert 'flattened picture' in project(saved)['error']
    del saved['questions'][0]['masks']
    saved['questions'][1]['studentPictures'][0]['asset'] = '0' * 64
    assert 'Restore the original worksheet pictures' in project(saved)['error']
    option['worksheetStudentAlt'] = 'Figure'
    option['worksheetAnswerSpaces'] = 100
    saved = exchange(page, project(package)['vershion'])['file']
    assert 'error' not in project(saved)
    choices = saved['questionBanks'][0]['record']['bank']['questions'][2]['choices']
    assert choices[0]['content']['content'][0]['worksheetAnswerSpaces'] == 100
    option.pop('worksheetStudentAlt')
    assert 'answer spaces' in project(package)['error']
    pair['choices'][0]['hidden'] = True
    assert 'hidden' in project(package)['error']


def assert_pictured_choice_keys(page):
    picture = '<img src="/img/studio/box-plot.png">'
    pair = '<div role="radiogroup"><ol type="A"><li>' + picture + '</li><li>' + picture + '</li></ol></div>'
    multi = pair.replace('radiogroup', 'group').replace('</ol>', '<li>CC</li></ol>')
    labelled = pair.replace('</li>', '<p>AA</p></li>', 1).replace('</li></ol>', '<p>BB</p></li></ol>')
    original = worksheet({'html': 'SINGLE' + pair, 'key': 'A: [Figure]'},
                         {'html': 'MULTI' + multi, 'key': 'A: [Figure]\nC: CC', 'choiceSets': [['AC']]},
                         {'html': 'CAPTIONS' + labelled, 'key': 'A: [Figure] AA'})
    package = exchange(page, project(original)['vershion'])['file']
    for q in package['questionBanks'][0]['record']['bank']['questions']:
        for choice, label in zip(q['choices'], ('LEFT_OPTION', 'RIGHT_OPTION')):
            choice['content']['content'][0]['worksheetStudentAlt'] = label
    saved = project(package)['json']
    for i in (0, 1):
        for action in ('swap', 'move', ('swap', 'undo'), 'prompt', ('swap', 'distractor')):
            edited = edit_pictures(page, saved, i, action)
            moved = action in ('swap', 'move', ('swap', 'distractor'))
            letter = 'B' if moved else 'A'
            key = letter + ': [Figure]' + ('\nC: CC' if i else '')
            assert edited['keys'][i] == key
            data = project(edited['sheet'])
            assert data['key']['questions'][i]['key'] == key
            if i:
                assert data['json']['questions'][i]['choiceSets'] == [[letter + 'C']]
            again = exchange(page, data['vershion'])['file']
            choices = again['questionBanks'][0]['record']['bank']['questions'][i]['choices']
            assert [c['correct'] for c in choices] == [not moved, moved] + ([True] if i else [])
            correct = next(c for c in choices if c['correct'])
            assert correct['content']['content'][0]['worksheetStudentAlt'] == 'LEFT_OPTION'
            reopened = project(again)
            assert reopened['key']['questions'][i]['key'] == key
            if i:
                assert reopened['json']['questions'][i]['choiceSets'] == [[letter + 'C']]

    # Moving only the pictures leaves different captions in place. Require
    # a decision, including after a private save, without blocking students.
    edited = edit_pictures(page, saved, 2, 'swap')['sheet']
    pending = project(project(edited)['json'])
    assert pending['json']['questions'][2]['pictureKeyReview']
    assert pending['key']['questions'][2]['key'] == 'Teacher review'
    for output in ('print', 'docx'):
        assert 'pictureKeyReview' not in json.dumps(pending[output]) and len(pending[output]['questions']) == 3
    assert 'confirm the answer' in exchange(page, pending['vershion'])['error']
    checked = edit_pictures(page, pending['json'], 2, 'confirm', 'B: [Figure] BB')['sheet']
    assert 'pictureKeyReview' not in checked['questions'][2]
    again = exchange(page, project(checked)['vershion'])['file']
    assert project(again)['key']['questions'][2]['key'] == 'B: [Figure] BB'


def assert_picture_caption_edits(page):
    picture = '<img src="/img/studio/box-plot.png">'
    pair = ('<div role="radiogroup"><ol type="A"><li>' + picture + '<p>AA</p></li>'
            '<li>' + picture + '<p>BB</p></li></ol></div>')
    four = ('<div role="group"><ol type="A"><li>' + picture + '</li><li>BB</li><li>CC</li>'
            '<li>' + picture + '</li></ol></div>')
    original = worksheet({'html': 'CAPTIONS' + pair, 'key': 'A: [Figure] AA'},
                         {'html': 'FOUR' + four, 'key': 'A: [Figure]\nB: BB\nC: CC', 'choiceSets': [['ABC']]})
    package = exchange(page, project(original)['vershion'])['file']
    saved = project(package)['json']
    # A caption on a distractor must not turn the middle selection into
    # a possible separator, even after a private save and two reopens.
    for i, actions, key, letters in (
            (0, 'caption', 'A: [Figure] ZZ', 'A'),
            (0, ('caption', 'undo'), 'A: [Figure] AA', 'A'),
            (1, ('moveEnds', 'distractor'), 'B: BB\nC: CC\nD: [Figure]', 'BCD'),
            (1, ('moveEnds', 'distractor', 'undo'), 'B: BB\nC: CC\nD: [Figure]', 'BCD'),
            (1, ('moveEnds', 'undo'), 'A: [Figure]\nB: BB\nC: CC', 'ABC'),
            (1, ('text', 'moveEnds'), 'B: BB\nC: FF\nD: [Figure]', 'BCD')):
        edited = edit_pictures(page, saved, i, actions)
        assert edited['keys'][i] == key
        data = project(project(edited['sheet'])['json'])
        for _ in range(2):
            assert data['key']['questions'][i]['key'] == key
            if i:
                assert data['json']['questions'][i]['choiceSets'] == [[letters]]
            result = exchange(page, data['vershion'])['file']
            question = result['questionBanks'][0]['record']['bank']['questions'][i]
            assert question['type'] == 'multiple-choice' and question['allowMultiple'] == bool(i)
            assert [c['correct'] for c in question['choices']] == [c in letters for c in ('ABCD' if i else 'AB')]
            assert 'suggestedAnswer' not in question
            data = project(result)
            assert data['json']['questions'][i]['key'] == key
            if i:
                assert data['json']['questions'][i]['choiceSets'] == [[letters]]

    # Exchanging captions without moving their pictures is ambiguous.
    # Leave written keys, numbered keys and multipart keys intact for review.
    for kind, actions in (('captions', 'swapCaptions'), ('typed', ('duplicate', 'finishSwap')),
                          ('after', ('duplicate', 'finishSwap')), ('reverse', ('finishSwap', 'duplicate')),
                          ('alternatives', 'move'), ('part1', 'move'), ('part2', 'move')):
        source = deepcopy(saved)
        if kind == 'after':
            # Compare the visible captions even when only the second option
            # has its picture below the text.
            changed = deepcopy(package)
            options = changed['questionBanks'][0]['record']['bank']['questions'][0]['choices']
            options[1]['content']['content'].reverse()
            source = project(changed)['json']
        item = source['questions'][0]
        if kind == 'alternatives':
            item['key'] += ' or B: [Figure] BB'
        elif kind == 'part1':
            item['key'] = 'Part 1. ' + item['key']
        elif kind == 'part2':
            item.update(points=2, parts=[1, 1], key='Part 1. EXPLAIN\nPart 2. ' + item['key'],
                        html='<div class="question"><strong>Part 1</strong><p>ONE</p><span class="afterquestion"></span>'
                             '<strong>Part 2</strong>' + item['html'] + '<span class="afterquestion"></span></div>')
        prompt = project(edit_pictures(page, source, 0, 'prompt')['sheet'])
        assert prompt['key']['questions'][0]['key'] == item['key']
        edited = edit_pictures(page, source, 0, actions)
        assert edited['keys'][0] == item['key']
        pending = project(project(edited['sheet'])['json'])
        assert pending['json']['questions'][0]['pictureKeyReview']
        assert pending['json']['questions'][0]['key'] == item['key']
        for output in ('key', 'vershion'):
            assert pending[output]['questions'][0]['key'] == 'Teacher review'
        assert 'confirm the answer' in exchange(page, pending['vershion'])['error']
        if kind in ('part1', 'part2'):
            corrected = item['key'].replace('A: [Figure]', 'B: [Figure]')
            checked = project(edit_pictures(page, pending['json'], 0, 'confirm', corrected)['sheet'])
            assert checked['key']['questions'][0]['key'] == corrected
            result = exchange(page, checked['vershion'])
            if kind == 'part1':
                assert project(result['file'])['key']['questions'][0]['key'] == 'B: [Figure] AA'
            else:
                assert 'part’s choices' in result['error']


def assert_interrupted_picture_edits(page):
    picture = '<img src="/img/studio/box-plot.png">'

    def group(role, *options):
        entries = ''.join('<li>' + option + '</li>' for option in options)
        return '<div role="' + role + '"><ol type="A">' + entries + '</ol></div>'

    original = worksheet(
        {'html': 'PAIR' + group('radiogroup', picture + '<p>AA</p>', picture + '<p>BB</p>'), 'key': 'A: [Figure] AA'},
        {'html': 'TEXT' + group('radiogroup', picture + '<p>PIC</p>', 'BB', 'CC'), 'key': 'B: BB'},
        {'html': 'MULTI' + group('group', picture, 'BB', 'CC', picture + '<p>DD</p>'),
         'key': 'B: BB\nC: CC\nD: [Figure] DD', 'choiceSets': [['BCD']]})
    saved = project(exchange(page, project(original)['vershion'])['file'])['json']
    # Clearing or temporarily renaming either option must not make an
    # exchange look like independent caption edits, even across a save.
    for i, labels in enumerate((['AA', 'BB'], ['PIC', 'BB', 'CC'])):
        for a, b in ((i, i + 1), (i + 1, i)):
            for temporary, split in (('TMP', 0), ('TMP', 1), ('', 2)):
                edits = [[a, temporary], [b, labels[a]], [a, labels[b]]]
                source = saved
                if split:
                    intermediate = project(edit_pictures(page, saved, i, edits[:split])['sheet'])
                    source = intermediate['json']
                    if temporary:
                        assert source['questions'][i]['pictureKeyCaptions'] == labels
                        for output in ('print', 'docx', 'key', 'vershion'):
                            assert 'pictureKeyCaptions' not in json.dumps(intermediate[output])
                edited = edit_pictures(page, source, i, edits[split:])
                pending = project(project(edited['sheet'])['json'])
                assert pending['json']['questions'][i]['pictureKeyReview']
                assert pending['key']['questions'][i]['key'] == 'Teacher review'
                assert 'confirm the answer' in exchange(page, pending['vershion'])['error']

    # The original captions move with a genuine reorder. Keep comparing
    # against them until the teacher confirms the new arrangement.
    moved = project(edit_pictures(page, saved, 0, ('caption', 'move'))['sheet'])['json']
    assert moved['questions'][0]['pictureKeyCaptions'] == ['BB', 'AA']
    assert moved['questions'][0]['key'] == 'B: [Figure] ZZ'
    pending = project(edit_pictures(page, moved, 0, [[0, 'AA']])['sheet'])['json']
    assert pending['questions'][0]['pictureKeyReview']
    confirmed = edit_pictures(page, pending, 0, 'confirm', 'B: [Figure] ZZ')['sheet']
    assert 'pictureKeyCaptions' not in confirmed['questions'][0]
    assert project(confirmed)['key']['questions'][0]['key'] == 'B: [Figure] ZZ'

    # A deleted picture leaves the text of choice D. The newly confirmed
    # three-letter set must survive the private project and both exports.
    removed = edit_pictures(page, saved, 2, 'removeLast')
    pending = project(removed['sheet'])['json']
    assert pending['questions'][2]['pictureKeyReview']
    key = 'B: BB\nC: CC\nD: DD'
    for invalid in (key + ' or A: [Figure]', key.replace('C: CC', 'B: BB'), key.replace('DD', 'OLD')):
        changed = edit_pictures(page, pending, 2, 'confirm', invalid)
        assert 'choiceSets' not in changed['sheet']['questions'][2]
    checked = edit_pictures(page, pending, 2, 'confirm', key)
    data = project(project(checked['sheet'])['json'])
    for _ in range(2):
        current = data['json']['questions'][2]
        assert current['choiceSets'] == [['BCD']] and 'pictureKeyReview' not in current
        assert 'pictureKeyCaptions' not in current and data['key']['questions'][2]['key'] == key
        package = exchange(page, data['vershion'])['file']
        q = package['questionBanks'][0]['record']['bank']['questions'][2]
        assert q['type'] == 'multiple-choice' and q['allowMultiple']
        assert [c['correct'] for c in q['choices']] == [False, True, True, True]
        data = project(package)
        assert data['json']['questions'][2]['choiceSets'] == [['BCD']]
        assert data['key']['questions'][2]['key'] == key

    # Original captions never supply answer keys or reach a student file.
    saved['questions'][0]['pictureKeyCaptions'] = [PRIVATE, 'BB']
    data = project(saved)
    for output in ('print', 'docx', 'key', 'vershion'):
        assert PRIVATE not in json.dumps(data[output])
    assert PRIVATE not in json.dumps(exchange(page, data['vershion'])['file'])
    for invalid in ([], ['A'], ['A', 2], ['X'] * 27, ['Y' * 60000, 'Z']):
        saved['questions'][0]['pictureKeyCaptions'] = invalid
        assert 'error' in project(saved)


def assert_hidden_pictures(page):
    # A rejected key image must never supply a description or answer spaces
    # for a visible picture, even when the same media bytes are reused.
    source = worksheet({'html': '<img src="/img/studio/box-plot.png"> BLANK_MARK ____', 'key': 'K1',
                        'diagram': {'alt': 'PUBLIC_MARK'}})
    package = exchange(page, project(source)['vershion'])['file']
    record = package['questionBanks'][0]['record']['bank']['questions'][0]
    assert record['type'] == 'fill-in-the-blank'
    blocks = record['stem']['content']
    picture = next(b for b in blocks if b['type'] == 'block-image')
    secret = dict(picture, worksheetStudentAlt=PRIVATE, worksheetAnswerSpaces=42)
    blank = next(n for b in blocks for n in b.get('content', []) if n['type'] == 'blank')
    solution = blank['content']
    for hidden in (secret, dict(secret, type='inline-image'), {'type': 'paragraph', 'content': [secret]},
                   dict(secret, asset='sha256:' + '0' * 64)):
        blank['content'] = [hidden]
        assert 'answer contains a picture' in project(package)['error']
    blank['content'] = solution
    for hidden in (dict(secret, hidden=True), dict(secret, visible=False),
                   {'type': 'paragraph', 'hidden': True, 'content': [secret]}):
        blocks.append(hidden)
        assert 'hidden' in project(package)['error']
        blocks.pop()
    for node in (package['exams'][0]['positions'][0], record, record['stem'], picture):
        node['hidden'] = True
        assert 'hidden' in project(package)['error']
        del node['hidden']


def word_archive(page, sheet, *, teacher=False):
    word = page.evaluate("""async ([sheet, teacher]) => {
        const {resolveMedia} = await import('/javascript/stemworksheet-media.js');
        const {studentWord, teacherWord} = await import('/javascript/stemworksheet-word.js');
        const file = teacher ? await teacherWord(sheet, location.origin)
            : await studentWord(await resolveMedia(sheet), location.origin);
        return await new Promise((resolve,reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(reader.result.split(',')[1]);
            reader.onerror = () => reject(reader.error);
            reader.readAsDataURL(file);
        });
    }""", [sheet, teacher])
    return zipfile.ZipFile(BytesIO(base64.b64decode(word)))


def assert_teacher_word(page):
    data = worksheet(
        {'html': '<p>PROMPT_ONLY</p>', 'points': 1, 'parts': [0.3333] * 3,
         'heading': r'Fraction \(x^2\)', 'key': 'Part 1. FIRST_A',
         'versions': [{'html': '<p>FORM_B</p><img src="/img/studio/box-plot.png">',
                       'points': 1, 'parts': [0.3333] * 3,
                       'key': 'Part 1. ' + PRIVATE + '\nPart 2. \\(\\frac{5}{8}\\)\nPart 3. <w:br/> & B \\[x+1\\] END'}]},
        {'html': '<p>Omit</p>', 'key': 'SKIP_A', 'include': False,
         'versions': [{'html': '<p>Omit</p>', 'key': 'SKIP_B', 'points': 4}]},
        {'html': '<p>Lines</p>', 'versions': [{'html': '<p>Line B</p>', 'points': 2,
            'key': 'Part 1.     a = 1\n\n\tprint(a)'}]},
        {'html': '<p>One grade</p>', 'versions': [{'html': '<p>Pair</p>', 'points': 1.5,
            'wholeScoreParts': 2, 'key': 'Part 1. RED\nPart 2. BLUE'}]},
        {'html': '<p>Check</p>', 'versions': [{'html': '<p>Check B</p>', 'points': 0,
            'pictureKeyReview': True, 'key': 'STALE_CHOICE'}]},
        {'html': '<p>Blank</p>', 'versions': [{'html': '<p>Blank B</p>', 'points': 1, 'key': '   '}]},
    )
    data.update(versionCount=2, title='Sample & scores')
    shown = project(data, version=1)
    with word_archive(page, shown['key'], teacher=True) as archive:
        xml = archive.read('word/document.xml')
        document = ElementTree.fromstring(xml)
        assert document.find('.//{*}tblHeader') is not None
        rows = document.findall('.//{*}tr')
        assert len(rows) == 6
        labels = [''.join(t.text or '' for t in el.iterfind('.//{*}t')) for el in rows]
        assert 'TEACHER KEY' in labels[0] and 'Version B' in labels[0] and '5.5 pts total' in labels[0]
        assert 'Sample & scores' in labels[0]
        assert all(label.startswith('Question ' + str(i) + ' ') for i, label in enumerate(labels[1:], 1))
        assert PRIVATE in labels[1] and '<w:br/> & B' in labels[1] and 'Fraction' in labels[1]
        assert 'Part 3 · ≈ 0.3333 pts' in labels[1]
        assert len(rows[1].findall('.//{*}oMath')) == 3 and rows[1].find('.//{*}f') is not None
        assert len(rows[1].findall('.//{*}oMathPara')) == 1 and 'END' in labels[1]
        assert '    a = 1' in labels[2] and 'Part 1.' not in labels[2] and rows[2].find('.//{*}tab') is not None
        assert len(rows[2].findall('.//{*}br')) == 3
        assert 'One score for all parts' in labels[3] and 'Part 1. RED' in labels[3] and 'Part 2. BLUE' in labels[3]
        assert all('Teacher review' in label for label in labels[4:])
        for name in archive.namelist():
            assert not name.startswith('word/media/')
            assert all(value not in archive.read(name) for value in (
                b'FIRST_A', b'SKIP_A', b'SKIP_B', b'STALE_CHOICE', b'PROMPT_ONLY', b'FORM_B', b'TargetMode="External"'))
    # A final equals sign before a paper blank is not a complete
    # equation. Writer inserts a visible error mark for the missing operand.
    examples = project(worksheet({
        'html': r'<p>Find \(u=\) ____ and \(\displaystyle{g}{\left({s}\right)}=\) ____. '
                r'Check \(u=v\) and \(p=q=\) ____.</p><pre>code = ___</pre>',
        'key': '`u<8`, `a > -0.25b + 3`, `-2<z<1`, `x/3>2`, `x<0 or y>1`, `sqrt(x)<5`',
    }))
    with word_archive(page, examples['print']) as archive:
        root = ElementTree.fromstring(archive.read('word/document.xml'))
        maths = [''.join(m.itertext()).replace(' ', '') for m in root.findall('.//{*}oMath')]
        assert maths == ['u', 'gs', 'u=v', 'p=q'], maths
        prose = ''.join(el.text or '' for el in root.findall('.//{*}tc//{http://schemas.openxmlformats.org/wordprocessingml/2006/main}t'))
        assert prose.count('=') == 4 and prose.count('____') == 3 and 'code = ___' in prose, prose
    with word_archive(page, examples['key'], teacher=True) as archive:
        root = ElementTree.fromstring(archive.read('word/document.xml'))
        maths = [''.join(''.join(m.itertext()).split()).replace('−', '-') for m in root.findall('.//{*}oMath')]
        assert maths == ['u<8', 'a>-0.25b+3', '-2<z<1', 'x3>2', 'x<0ory>1', 'x<5'], maths
        assert root.find('.//{*}f') is not None and root.find('.//{*}rad') is not None

    labels = project(worksheet({
        'html': r"<table><tr><td>\(\displaystyle{y}'=\)</td><td>____</td></tr></table>"
                r"<p>\(\theta=\) ____ and \(|x|=\) ____ and \(5!=\) ____.</p>",
        'key': '`x lt theta`, `(x+1)/2 lt 5`',
    }))
    with word_archive(page, labels['print']) as archive:
        root = ElementTree.fromstring(archive.read('word/document.xml'))
        maths = [''.join(m.itertext()) for m in root.findall('.//{*}oMath')]
        assert len(maths) == 4 and all('=' not in m for m in maths), maths
        assert 'θ' in maths[1] and 'x' in maths[2] and '5!' in maths[3]
        assert ''.join(root.itertext()).count('=') == 4
    with word_archive(page, labels['key'], teacher=True) as archive:
        root = ElementTree.fromstring(archive.read('word/document.xml'))
        assert len(root.findall('.//{*}oMath')) == 2 and root.find('.//{*}f') is not None
        assert ''.join(root.itertext()).count('<') == 2 and 'θ' in ''.join(root.itertext())

    # Exercise server-generated style commands immediately before the
    # symbol, pasted Unicode and complete two-argument TeX annotations.
    symbols = project(worksheet({
        'html': r"<p>Find `theta=` ____ and `mu=` ____.</p>"
                r"<p>\(θ=\) ____ or \(\sin\theta=\) ____ or \(\overset{\to}{v}=\) ____.</p>",
        'key': '`log(x) lt 2`, `x lt 2*pi`, `|x-2|<5`, `-3<=x<5`, `(x+1)(x-2)>0`, `5!<200`, `root(3)(x)<2`, '
               '`dy/dx>0`, `log_2(x)<3`, `cos(x)^2 lt sin(x)^2`, `sin(x)^2 + cos(x)^2 > 0`',
    }))
    with word_archive(page, symbols['print']) as archive:
        root = ElementTree.fromstring(archive.read('word/document.xml'))
        maths = [''.join(m.itertext()) for m in root.findall('.//{*}oMath')]
        assert len(maths) == 5 and all('=' not in m for m in maths), maths
        assert all(label in value for label, value in zip(['θ', 'μ', 'θ', 'θ', 'v'], maths))
        assert ''.join(root.itertext()).count('=') == len(maths)
    with word_archive(page, symbols['key'], teacher=True) as archive:
        root = ElementTree.fromstring(archive.read('word/document.xml'))
        maths = [''.join(''.join(m.itertext()).split()).replace('−', '-') for m in root.findall('.//{*}oMath')]
        assert maths == ['logx<2', 'x<2⋅π', 'x-2<5', '-3≤x<5', 'x+1x-2>0', '5!<200', '3x<2',
                         'dydx>0', 'log2x<3', 'cosx2<sinx2', 'sinx2+cosx2>0'], maths
        assert root.find('.//{*}rad') is not None

    # A page-tall non-splitting row can swallow the last line in Writer.
    large = deepcopy(shown['key'])
    large['questions'][0]['key'] = '\n'.join('P' + str(i) for i in range(1, 39))
    large['questions'][2]['key'] = 'W' * 9997 + 'END'
    large['questions'][3]['key'] = r'\(5−3\), \(60°\), \(−5°\text{C}\), \(\text{60°}\)'
    large['questions'][4]['key'] = r'\(A=\begin{pmatrix}1&2\\3&4\end{pmatrix}\) and \(\text{>5}\)'
    with word_archive(page, large, teacher=True) as archive:
        rows = ElementTree.fromstring(archive.read('word/document.xml')).findall('.//{*}tr')
        assert rows[1].find('.//{*}cantSplit') is None and 'P38' in ''.join(rows[1].itertext())
        assert rows[2].find('.//{*}cantSplit') is not None
        assert rows[3].find('.//{*}cantSplit') is None and 'END' in ''.join(rows[3].itertext())
        assert len(rows[4].findall('.//{*}oMath')) == 4
        assert ''.join(rows[4].itertext()).count('°') == 3
        assert len(rows[5].findall('.//{*}mr')) == 2 and '>5' in ''.join(rows[5].itertext())
    with word_archive(page, shown['docx']) as archive:
        assert b'FORM_B' in archive.read('word/document.xml')
        for name in archive.namelist():
            assert all(value not in archive.read(name) for value in (PRIVATE.encode(), b'a = 1', b'TEACHER KEY'))
    assert page.evaluate(r"""async data => {
        const {teacherWord} = await import('/javascript/stemworksheet-word.js');
        const {keyDetails} = await import('/javascript/stemworksheet-pages.js');
        const value = key => keyDetails({key, parts: []}).text;
        if (value('Part 1.\n   ') !== 'Teacher review' || value('Part 1.\tYES') !== 'YES' ||
            value('Part 1.\n    code') !== '    code' || value('Part 1.14') !== 'Part 1.14') return false;
        for (const tex of ['\\notARealMathCommand{2}', 'x\\tag{1}', '\\color{red}{x}',
            '\\begin{array}{c|c}a & b\\end{array}', 'a \\hline b',
            '\\begin{aligned}x&=2\\\\y&=4\\end{aligned}', '\\begin{array}{cr}x&=2\\end{array}',
            '\\begin{array}{c:c}x&y\\end{array}', '\\begin{matrix}x&\\lt3\\end{matrix}',
            '\\begin{array}{c@{=}c}x&y\\end{array}', '\\begin{array}{cc}1&2\\\\\\hline3&4\\end{array}',
            '\\begin{gathered}x+1\\\\=3\\end{gathered}', '\\begin{gathered}x+1\\\\ =3\\end{gathered}',
            '\\begin{matrix}1\\\\[4pt]\\lt3\\end{matrix}', '>5', 'x=', '{>}{5}', '{x}{<}', '\\frac{x}{>}{5}',
            '\\frac{}{x}{y}{<}{5}', '\\sqrt{}{x}{<}{5}', '\\hat{>}{3}', '\\overset{x}{<}{5}',
            '\\sin{<}{5}', '\\binom{x}{<}{5}', '\\frac{x}{<}', '{a}^{{b}{>}}{5}',
            '\\left.{x}{<}\\right.{5}', '{x}\\left.{<}{5}\\right.',
            '\\left.x<\\right.5', 'x\\left.<5\\right.', '\\text{>}', '\\displaystyle{x}{<}{ }', '90{}^{\\circ}', '^{14}C']) {
            data.questions[2].key = '\\(' + tex + '\\)';
            try { await teacherWord(data, location.origin); return false; }
            catch (error) { if (!/teacher key equation in question 3/.test(error.message)) return false; }
        }
        return true;
    }""", shown['key'])
    # Missing prompt media cannot affect an answers-only DOCX. Leave the
    # preview hidden so any attempted image fetch comes from this download.
    requests = []

    def missing(route):
        requests.append(route.request.url)
        route.abort()

    page.route('**/img/studio/box-plot.png', missing)
    try:
        with page.expect_download(timeout=5000) as download:
            page.evaluate("""async data => {""" + WORKSHEET_EDITOR + """
                root.dataset.root = location.origin;
                byId('worksheet').hidden = true;
                const api = async (name, body) => {
                    if (name !== 'checkWorksheet' || body.output !== 'key' || body.version !== 1)
                        throw new Error('Wrong key projection');
                    return {worksheet: data.key};
                };
                const editor = worksheetStudio({root, byId, node, field, button, api, run: (_, fn) => fn()});
                editor.restore({document: data.json, revision: 1});
                byId('sheet-all-versions').checked = true;
                byId('sheet-version').value = '1';
                byId('sheet-version').onchange();
                await byId('key-docx').onclick();
                root.remove();
            }""", shown)
        assert not requests
        assert download.value.suggested_filename.endswith(' - B - TEACHER KEY.docx')
        with zipfile.ZipFile(download.value.path()) as archive:
            assert PRIVATE.encode() in archive.read('word/document.xml')
    finally:
        page.unroute('**/img/studio/box-plot.png', missing)


def assert_scoring(page):
    source = json.loads(subprocess.check_output(
        [os.getenv('PHP_BIN', 'php'), 'tests/stemworksheet_scoring.php', '--json'], cwd=ROOT))
    outputs = project(source)
    keys = [q['key'] for q in source['questions']]
    private = re.compile(rb'7723[123]|PRIVATE_FIXTURE_MARKER|A: ALPHA|C: GAMMA|Manual grading')
    package = exchange(page, outputs['vershion'])
    assert sum('manual grading' in note for note in package['notes']) == 4
    records = package['file']['questionBanks'][0]['record']['bank']['questions']
    assert len(records) == 6 and all(q['points'] == 10 for q in records)
    for q in records[:4]:
        assert q['type'] == 'short-answer' and 'parts' not in q and 'choices' not in q
        assert q['worksheetWholeScoreParts'] == 3 and 'suggestedAnswer' in q
        assert 'Manual grading required' in json.dumps(q['suggestedAnswer'])
        assert not private.search(json.dumps(q['stem']).encode())
    for i in (4, 5):
        assert [p['points'] for p in records[i]['parts']] == source['questions'][i]['parts']
    # Standard paper checks the tagged first paragraph against its exact
    # point label. An approximation sign here would invalidate the file.
    def labels(record):
        first = [p['stem']['content'][0] for p in record['parts']]
        assert all(block['worksheetPartPoints'] for block in first)
        return [block['content'][0]['text'] for block in first]

    assert labels(records[4]) == ['(3.3333 points)'] * 3
    decimal = worksheet(dict(source['questions'][4], parts=[0.125, 1, 8.875]))
    decimal_file = exchange(page, project(decimal)['vershion'])['file']
    assert labels(decimal_file['questionBanks'][0]['record']['bank']['questions'][0]) == [
        '(0.125 points)', '(1 point)', '(8.875 points)']
    assert project(decimal_file)['print']['questions'][0]['parts'] == [0.125, 1, 8.875]
    point_label = decimal_file['questionBanks'][0]['record']['bank']['questions'][0]['parts'][0]['stem']['content'][0]
    point_label['content'].append({'type': 'text', 'text': 'REVISED_PROMPT'})
    assert 'REVISED_PROMPT' in project(decimal_file)['print']['questions'][0]['html']
    assert any('rounded' in note for note in package['notes'])
    reopened = project(json.loads(json.dumps(package['file'], sort_keys=True)))
    again = exchange(page, reopened['vershion'])
    assert [q['type'] for q in again['file']['questionBanks'][0]['record']['bank']['questions']] == [
        q['type'] for q in records]
    for data in (outputs, reopened):
        assert [q['key'] for q in data['key']['questions']] == keys
        assert [q['parts'] for q in data['print']['questions']] == [q['parts'] for q in source['questions']]
        assert all(q['lines'] == 2 and q['points'] == 10 for q in data['print']['questions'])
        for mode in ('print', 'docx'):
            assert not private.search(json.dumps(data[mode]).encode())
        for mode in ('print', 'key'):
            page.evaluate("""async ([sheet, key]) => {
                const {renderPages} = await import('/javascript/stemworksheet-pages.js');
                await renderPages(document, [sheet], location.origin, {key, popup:true});
            }""", [data[mode], mode == 'key'])
            assert page.locator('.sheet-points').all_text_contents() == ['10 pts'] * 6
            body = page.locator('body').inner_text()
            assert '60 pts total' in body and body.count('≈ 3.3333 pts') == 3 and body.count('3.3333') == 3
            pdf = page.pdf(prefer_css_page_size=True, print_background=True)
            printed = subprocess.check_output(['pdftotext', '-layout', '-', '-'], input=pdf)
            assert printed.count('≈ 3.3333 pts'.encode()) == 3 and b'60 pts total' in printed
            if mode == 'key':
                assert body.count('One score for all parts') == 4
                assert page.locator('.sheet-answer').all_text_contents() == ['Answer   ' + k for k in keys]
                assert printed.count(b'77231') == printed.count(b'77233') == 6 and b'C: GAMMA' in printed
            else:
                assert not private.search(printed + pdf + page.content().encode())
                assert page.locator('.sheet-space').count() == 12 and body.count('Work for all parts') == 6
                prompts = page.locator('.sheet-prompt').all_text_contents()
                assert [len(re.findall(r'(?<!_)_{10}(?!_)', p)) for p in prompts] == [3, 3, 2, 3, 3, 3]
                assert all('pts' not in p for p in prompts[:4])
                assert re.findall(r'FIRST|SECOND|THIRD', printed.decode()) == ['FIRST', 'SECOND', 'THIRD'] * 5
                assert re.findall(rb'ALPHA|BETA|GAMMA', printed) == [b'ALPHA', b'BETA', b'GAMMA']
                assert b'Circle all that apply' in printed and b'any 2 of 3' in printed
                # Reopening used to run several prompts together, or put
                # the heading, prompt and blank on three different lines.
                # Keep each short response together regardless of page count.
                for i in (0, 3, 4, 5):
                    lines = page.locator('.sheet-prompt').nth(i).inner_text().splitlines()
                    for n in (1, 2, 3):
                        row, = [line for line in lines if f'Part {n}' in line]
                        assert row.count('__________') == 1 and row.count('Part ') == 1
        with word_archive(page, data['docx']) as archive:
            assert all(not private.search(archive.read(path)) for path in archive.namelist())
            doc = archive.read('word/document.xml')
            assert doc.count(b'(10 points)') == 6 and doc.count(b'<w:pBdr>') == 12
            assert doc.count(b'Work for all parts') == 6
            assert (b'type the letters here' if data is outputs else b'Answer __________________') in doc
            assert len(re.findall(rb'(?<!_)_{10}(?!_)', doc)) == 17
            assert doc.count('≈ 3.3333 pts'.encode()) == doc.count(b'3.3333') == 3
            assert re.findall(rb'FIRST|SECOND|THIRD', doc) == [b'FIRST', b'SECOND', b'THIRD'] * 5
            assert re.findall(rb'ALPHA|BETA|GAMMA', doc) == [b'ALPHA', b'BETA', b'GAMMA']

    records[0]['suggestedAnswer']['content'][0]['content'][0]['text'] = 'Teacher edit'
    assert project(package['file'])['key']['questions'][0]['key'] == 'Teacher edit\n' + keys[0]

    # Desktop numbers complex lists, so the written key needs explicit letters.
    mixed = source['questions'][2].copy()
    mixed['html'] = mixed['html'].replace('<label>BETA</label>', '<p>BETA</p><p>CONTINUED</p>')
    complex_file = exchange(page, project(worksheet(mixed))['vershion'])['file']
    stem = complex_file['questionBanks'][0]['record']['bank']['questions'][0]['stem']
    assert 'ordered-list' not in json.dumps(stem)
    assert [p['content'][0]['text'] for p in stem['content'] if p['content'][0].get('text') in
            ('A. ', 'B. ', 'CONTINUED', 'C. ')] == ['A. ', 'B. ', 'CONTINUED', 'C. ']
    assert project(complex_file)['key']['questions'][0]['key'] == mixed['key']

    # A shared table cannot be split into part records. The generated point
    # summary must come back as part values, never as additional prompt text.
    table = worksheet(dict(fixture()['questions'][0], points=10, parts=[3.3333] * 3,
                           key='Part 1. A\nPart 2. B\nPart 3. C'))
    packed = exchange(page, project(table)['vershion'])['file']
    assert '≈' not in json.dumps(packed, ensure_ascii=False)
    item = project(packed)['print']['questions'][0]
    assert item['parts'] == [3.3333] * 3 and '3.3333' not in item['html']


def assert_documents(page):
    fixture_data = worksheet(
        {'html': '<p>VISIBLE_MARK \\(x^2\\)</p><span hidden>' + PRIVATE + '</span>'
                 '<pre>CODE_MARK\n    CODE_INDENT</pre><img src="/img/studio/box-plot.png" alt="' + PRIVATE + '">',
         'key': PRIVATE, 'rubric': PRIVATE, 'control': PRIVATE, 'notes': PRIVATE, 'lines': 2},
        {'html': '<p>' + PRIVATE + '</p>', 'include': False},
        {'html': '<table><tr><th>HEADER_MARK</th></tr><tr><td>CELL_MARK</td></tr></table>',
         'pageBreak': True, 'lines': 3, 'space': 'grid'},
    )
    outputs = project(fixture_data)
    for mode in ['docx', 'print']:
        assert PRIVATE not in json.dumps(outputs[mode])
    assert PRIVATE in json.dumps(outputs['key'])
    result = page.evaluate("""async sheet => {
        const {resolveMedia} = await import('/javascript/stemworksheet-media.js');
        const {renderPages} = await import('/javascript/stemworksheet-pages.js');
        const count = await renderPages(document, [await resolveMedia(sheet)], location.origin, {popup:true});
        const sizes = [...document.querySelectorAll('.sheet-page')].map(p => [p.clientWidth, p.scrollWidth, p.clientHeight, p.scrollHeight]);
        return {count, sizes, html: document.documentElement.outerHTML};
    }""", outputs['print'])
    assert result['count'] == 2
    assert all(w >= sw and h >= sh for w, sw, h, sh in result['sizes'])
    assert PRIVATE not in result['html'] and 'data:image/png;' in result['html']
    pdf = page.pdf(prefer_css_page_size=True, print_background=True, tagged=True)
    # Inspect a real PDF label and confirm the screen math returns afterwards.
    assert re.search(rb'/Alt\s*\([^)]*x squared', pdf)
    assert page.locator('.katex-mathml:not([aria-hidden]) math').count() == 1
    assert not page.locator('.katex-html[aria-label]').count()
    text = subprocess.check_output(['pdftotext', '-layout', '-', '-'], input=pdf)
    assert all(label in text for label in [b'VISIBLE_MARK', b'    CODE_INDENT', b'CELL_MARK'])
    assert PRIVATE.encode() not in text + pdf
    with word_archive(page, outputs['docx']) as archive:
        for path in archive.namelist():
            assert PRIVATE.encode() not in archive.read(path) and PRIVATE not in path
        doc = archive.read('word/document.xml')
        for token in [b'<m:oMath', b'<w:tbl>', b'<w:pageBreakBefore', b'    CODE_INDENT', b'CELL_MARK', b'<w:drawing>']:
            assert token in doc, token
        assert doc.count(b'<w:pStyle w:val="Heading2"') == 2
        assert not any(b'TargetMode="External"' in archive.read(name) for name in archive.namelist() if name.endswith('.rels'))
    keyboard = project(worksheet(
        {'html': '<div role="radiogroup"><ol type="A"><li>MARK_A</li><li>MARK_B</li></ol></div>'},
        {'html': '<div role="group"><ol type="A"><li>MARK_C</li><li>MARK_D</li></ol></div>'},
        {'html': '<p>(−1, 2) (2, −1)</p><img src="/img/stem-worksheet-coordinates.svg">'},
    ))
    with word_archive(page, keyboard['docx']) as archive:
        doc = archive.read('word/document.xml')
        assert b'type the letter here' in doc and b'type the letters here' in doc
        assert b'Entry 1' in doc and b'Entry 2' in doc and b'Entry 3' not in doc


def assert_intro_spacing(page):
    # Size the fixture from this browser's line and page metrics.
    data = worksheet({'html': '<p>FIRST_MARK</p>', 'key': 'FIRST_ANSWER', 'lines': 3},
                     {'html': '<p>NEXT_MARK</p>', 'key': 'NEXT_ANSWER', 'pageBreak': True})
    outputs = project(data)
    result = page.evaluate("""async ({print:sheet, key}) => {
        const {renderPages} = await import('/javascript/stemworksheet-pages.js');
        const render = async () => {
            const pages = await renderPages(document, [sheet], location.origin);
            const main = document.querySelector('main');
            const part = document.querySelector('.sheet-question');
            const size = el => [el.offsetWidth, el.offsetHeight];
            return {pages, first: main.contains(part),
                intact: ['INTRO_MARK', 'FIRST_MARK', 'NEXT_MARK'].every(t => document.body.innerText.split(t).length === 2),
                following: [...document.querySelectorAll('main')].at(-1).innerText.includes('NEXT_MARK'),
                gap: main.getBoundingClientRect().bottom - part.getBoundingClientRect().bottom,
                space: [...part.querySelectorAll('.sheet-space')].map(size), image: size(part.querySelector('img')),
                font: getComputedStyle(part).fontSize, padding: getComputedStyle(part).paddingBlockStart,
                fits: [...document.querySelectorAll('main')].every(m => m.scrollHeight <= m.clientHeight + 1)};
        };
        const item = sheet.questions[0];
        const prompt = item.html + '<img src="/img/studio/box-plot.png" alt="Box plot">';
        const out = [];
        for (const intro of ['INTRO_MARK', '<p>INTRO_MARK</p>']) {
            sheet.directionsHtml = intro;
            item.html = prompt;
            const regular = await render();
            const sized = async extra => {
                item.html = prompt + '<div style="height:' + (regular.gap + extra) + 'px">BODY_MARK</div>';
                return render();
            };
            out.push([regular, await sized(21), await sized(54)]);
        }
        // A reopened context may contain a bare image or one paragraph.
        // Reclaim the extra margins without shrinking the graph or lines.
        const picture = '<img src="/img/studio/box-plot.png" alt="Box plot">';
        for (const context of [picture, '<p>' + picture + '</p>']) {
            item.context = context;
            item.html = '<p>FIRST_MARK</p>';
            const regular = await render();
            const sized = async extra => {
                item.html = '<p>FIRST_MARK</p><div style="height:' + (regular.gap + extra) + 'px">BODY_MARK</div>';
                return render();
            };
            out.push([regular, await sized(62), await sized(90)]);
        }
        await renderPages(document, [key], location.origin, {key:true});
        return {out, text:document.body.innerText};
    }""", outputs)
    for regular, near, large in result['out']:
        assert regular['first'] and near['first'] and not large['first']
        assert [regular['pages'], near['pages'], large['pages']] == [2, 2, 3]
        assert regular['padding'] == large['padding'] and near['gap'] >= 0
        assert len(near['space']) == 3 and near['image'][1] > 0
        for item in [regular, near, large]:
            assert item['fits'] and item['following'] and item['intact']
            for field in ['font', 'image', 'space']:
                assert item[field] == regular[field]
    assert 'INTRO_MARK' not in result['text'] and 'FIRST_ANSWER' in result['text'] and 'NEXT_ANSWER' in result['text']


def assert_intro_data_rows(page):
    data = worksheet({'html': '<p>FIRST_MARK</p>', 'lines': 3, 'key': PRIVATE},
                     {'html': 'LAST_MARK', 'key': PRIVATE, 'pageBreak': True})
    data['directionsHtml'] = '<p>INTRO_MARK</p>'
    result = page.evaluate("""async sheet => {
        const {renderPages} = await import('/javascript/stemworksheet-pages.js');
        function prompt(count, wrap) {
            const rows = Array.from({length: count}, (_, i) =>
                '<tr><th>' + wrap('Row ' + i) + '</th><td>' + wrap('V' + i) + '</td></tr>');
            return '<p>FIRST_MARK</p><table>' + rows.join('') + '</table>' +
                '<ul><li>Apples</li><li>Pears</li></ul>';
        }
        let base = prompt(10, text => text);
        async function measure(extra, popup = false) {
            sheet.questions[0].html = base + (extra ? '<div style="height:' + extra + 'px">END_MARK</div>' : '');
            const count = await renderPages(document, [sheet], location.origin, {popup});
            const mains = [...document.querySelectorAll('main')];
            const [first] = mains;
            const area = first.querySelector('.sheet-question');
            const table = document.querySelector('table');
            const box = e => [e.offsetWidth, e.offsetHeight];
            return {count, first: first.contains(table), last: mains.at(-1).innerText.includes('LAST_MARK'),
                room:area && first.getBoundingClientRect().bottom - area.getBoundingClientRect().bottom,
                valid:mains.every(m=>m.scrollHeight<=m.clientHeight+1 && m.scrollWidth<=m.clientWidth+1),
                rows:[...document.querySelectorAll('td')].map(n => n.textContent),
                fields:box(document.querySelector('.sheet-id')), type:getComputedStyle(table).font,
                work:[...document.querySelectorAll('.sheet-question')].filter(q=>q.querySelector('.sheet-number').textContent==='1.')
                    .flatMap(q=>[...q.querySelectorAll('.sheet-space')].map(box)),
                compact:first.classList.contains('sheet-intro-dense')};
        }
        const regular = await measure(0);
        const tall = await measure(regular.room+210);
        const dense = await measure(regular.room+66);
        const popup = await measure(regular.room+66, true);
        // A single nonbreaking space attaches a unit to its value.
        // Longer runs in the editor can be intentional handwriting gaps.
        base = prompt(10, text => text.startsWith('V') ? text + '&nbsp;cm' : text);
        const units = await measure(regular.room+90);
        // Reopened worksheets also put paragraphs in the cells of short
        // tables. This prompt has five rows/list entries, with 7 paragraphs.
        base = prompt(3, text => '<p>' + text + '</p>');
        const short = await measure(0);
        return [regular, tall, dense, popup, units, short, await measure(short.room+36)];
    }""", project(data)['print'])
    regular, tall, dense, popup, units, short, reopened = result
    assert units['compact'] and units['first'] and units['count'] == 2
    assert short['first'] and not short['compact']
    assert reopened['compact'] and reopened['first'] and reopened['count'] == 2
    assert reopened['work'] == short['work']
    assert regular['first'] and not regular['compact'] and not tall['compact']
    assert dense == popup and dense['compact'] and dense['first'] and dense['count'] == 2
    assert len(regular['work']) == 3
    for item in result:
        length = 3 if item is short or item is reopened else 10
        suffix = '\u00a0cm' if item is units else ''
        assert item['valid'] and item['last'] and item['rows'] == [f'V{i}{suffix}' for i in range(length)]
        assert item['fields'] == regular['fields'] and item['type'] == regular['type']
        assert len(item['work']) == 3
        # A continuation without the points label can have wider rules.
        for (width, height), (w, h) in zip(item['work'], regular['work']):
            assert height == h and width >= w
    assert dense['work'] == regular['work']
    pdf = page.pdf(prefer_css_page_size=True, print_background=True)
    printed = subprocess.check_output(['pdftotext', '-layout', '-', '-'], input=pdf).decode()
    assert printed.count('\f') == 2 and PRIVATE not in printed
    for marker in ['INTRO_MARK', 'FIRST_MARK', 'END_MARK', 'Apples', 'Pears', 'LAST_MARK']:
        assert printed.count(marker) == 1


def assert_intro_answer_space(page):
    # Compact data rows can share the page with handwritten responses.
    # Compare the space between baselines as well as each cell's height.
    data = worksheet({'html': 'FIRST_MARK', 'key': PRIVATE, 'lines': 1})
    data['directionsHtml'] = '<p>INTRO_MARK</p>'
    result = page.evaluate(r"""async sheet => {
        const {renderPages} = await import('/javascript/stemworksheet-pages.js');
        const item = sheet.questions[0];
        const parts = Array.from({length: 8}, (_, i) => '<strong>Part ' + (i + 1) + '</strong>' +
            '<br>Find the value.<br>__________<br><span class="afterquestion"></span>').join('');
        const table = '<table>' + '<tr><th>Item</th><td>Value</td></tr>'.repeat(8) +
            '<tr><th>Write here</th><td></td></tr><tr><th>Enter</th><td><p>__________</p></td></tr></table>';
        const span = '<table><tr><th>Item</th><td>Value</td><td rowspan="9"></td></tr>' +
            '<tr><th>Item</th><td>Value</td></tr>'.repeat(8) + '</table>';
        const mixed = '<table>' + '<tr><td>Item</td><td>Value</td></tr>'.repeat(8) +
            '<tr><td><p>Explain</p><p>&nbsp;</p></td><td>Result <u>&nbsp;&nbsp;&nbsp;&nbsp;</u></td></tr></table>';
        // A browser editor can alternate nonbreaking and ordinary spaces
        // within a run. Check the row with a label as well as the blank.
        const spaces = 'Result:&nbsp; &nbsp; &nbsp; &nbsp;&nbsp;';
        const entry = value => '<table>' + '<tr><td>Item</td><td>Value</td></tr>'.repeat(8) +
            '<tr><td>Explain</td><td>' + value + '</td></tr></table>';
        const cases = [
            ['<div class="question">' + parts + '</div>', '.sheet-part', Array(8).fill(1)],
            ['<p>__________</p>'.repeat(8), '.sheet-prompt p', []],
            [table, 'tr:nth-last-child(-n+2) td', []],
            [table + '<ol><li>__________</li><li>__________</li></ol>', 'li', []],
            [span, 'td[rowspan]', []],
            [span.replace('rowspan="9">', 'rowspan="9">Work: __________'), 'td[rowspan]', []],
            [mixed.replace(/<u>.*?<[/]u>/, 'total'), 'tr:last-child td', []],
            [mixed.replace('<p>&nbsp;</p>', ''), 'tr:last-child td', []],
            [entry(spaces + ' cm'), 'tr:last-child td', []],
            [entry('Result<hr>'), 'tr:last-child td', []],
            [entry(String.raw`Result \(\underline{\hspace{3cm}}\)`), 'tr:last-child td', []],
            [table + '<ol><li>' + spaces + '</li><li>' + spaces + '</li></ol>', 'li', []],
        ];
        const results = [];
        for (const [body, selector, scores] of cases) {
            item.parts = scores;
            item.points = scores.length || 1;
            const render = async extra => {
                item.html = body + '<div style="height:' + extra + 'px">END_MARK</div>';
                await renderPages(document, [sheet], location.origin);
                const main = document.querySelector('main');
                const q = document.querySelector('.sheet-question');
                const boxes = [...q.querySelectorAll(selector)].map(el => el.getBoundingClientRect());
                return {first:main.contains(q), compact: main.classList.contains('sheet-intro-dense'),
                    gap:main.getBoundingClientRect().bottom - q.getBoundingClientRect().bottom,
                    sizes:boxes.map(r => [r.height, r.top - boxes[0].top])};
            };
            const regular = await render(0);
            results.push([regular, await render(regular.gap + 40)]);
        }
        return results;
    }""", project(data)['print'])
    for i, (regular, near) in enumerate(result):
        assert regular['first'] and not regular['compact']
        expected = 8 if i < 2 else 1 if i in (4, 5) else 2
        assert len(regular['sizes']) == expected
        if i not in (0, 1, 4, 5):
            assert near['first'] and near['compact']
        assert near['sizes'] == regular['sizes'], (i, regular, near)


def assert_word_flowing_body(page):
    prompt = '<p>START_MARK</p>' + ''.join(f'<p>Paragraph {i}</p>' for i in range(45))
    prompt += '<table><tr><td>FINAL_CELL</td></tr></table>'
    data = worksheet({'html': 'COMPACT', 'lines': 2, 'key': PRIVATE},
                     {'html': prompt, 'lines': 3, 'key': PRIVATE, 'pageBreak': True})
    with word_archive(page, project(data)['docx']) as archive:
        doc = archive.read('word/document.xml')
    assert PRIVATE.encode() not in doc
    w = '{http://schemas.openxmlformats.org/wordprocessingml/2006/main}'
    body = ElementTree.fromstring(doc).find(w + 'body')
    headings = [i for i, block in enumerate(body) if block.find(f'{w}pPr/{w}pStyle[@{w}val="Heading2"]') is not None]
    a, b = headings
    assert body[a+1].tag == w + 'tbl' and body[a+1].find(f'{w}tr/{w}trPr/{w}cantSplit') is not None
    assert body[b].find(f'{w}pPr/{w}pageBreakBefore') is not None
    assert body[b].find(f'{w}pPr/{w}keepNext') is not None
    assert body[b+1].tag == w + 'p' and 'START_MARK' in ''.join(body[b+1].itertext())
    tables = [e for e in body[b+1:] if e.tag == w + 'tbl']
    assert len(tables) == 2 and 'FINAL_CELL' in ''.join(tables[0].itertext())
    assert body[list(body).index(tables[0]) + 1].tag == w + 'p', 'Keep the work area separate from data tables'
    assert tables[1].find(f'{w}tr/{w}trPr/{w}cantSplit') is not None
    assert 'Work for question 2' in ''.join(tables[1].itertext())
    assert len(tables[1].findall(f'.//{w}pBdr')) == 3
    # Writer sends a page-length preformatted paragraph to a fresh page
    # unless it can break inside a flowing row. Keep its heading with it.
    code = '\n'.join(f'CODE{i:02}' for i in range(60))
    for extra in ('', '<table><tr><td>After the listing</td></tr></table>'):
        data['questions'][1]['html'] = '<pre>' + code + '</pre>' + extra
        with word_archive(page, project(data)['docx']) as archive:
            body = ElementTree.fromstring(archive.read('word/document.xml')).find(w + 'body')
        heading = next(i for i, node in enumerate(body) if node.find(f'{w}pPr/{w}pageBreakBefore') is not None)
        listing = body[heading + 1]
        assert listing.tag == w + 'tbl' and listing.find(f'{w}tr/{w}trPr/{w}cantSplit') is None
        assert re.findall(r'CODE\d\d', ''.join(listing.itertext())) == code.splitlines()
        assert listing.find(f'{w}tr/{w}tc/{w}tbl/{w}tr/{w}trPr/{w}cantSplit') is not None


def assert_reopened_intro_choices(page):
    # A written choice reopens with its existing instruction and answer
    # line. Only plain short options should use the two-column print style.
    data = worksheet({'html': '<p>FIRST_MARK</p>', 'lines': 3, 'key': PRIVATE})
    data['directionsHtml'] = '<p>INTRO_MARK</p>'
    result = page.evaluate("""async sheet => {
        const {renderPages} = await import('/javascript/stemworksheet-pages.js');
        const item = sheet.questions[0];
        async function layout(hint, option, extra) {
            const table = '<table><tr><th>Value</th><td>TABLE_MARK</td></tr></table>';
            const base = table + '<p><em>' + hint + '</em><em> Answer __________________</em></p>' +
                '<ol type="A"><li>' + option + '</li><li>East</li><li>South</li><li>West</li></ol>';
            item.html = base;
            await renderPages(document, [sheet], location.origin);
            const main = document.querySelector('main');
            const gap = main.getBoundingClientRect().bottom - main.lastElementChild.getBoundingClientRect().bottom;
            const size = document.querySelector('table').offsetHeight;
            item.html = base + '<div style="height:' + (gap + extra) + 'px">FINAL_MARK</div>';
            const pages = await renderPages(document, [sheet], location.origin);
            const list = document.querySelector('ol');
            return {pages, columns: getComputedStyle(list).display === 'grid',
                first: document.querySelector('main').contains(list),
                height: document.querySelector('table').offsetHeight === size,
                rows: document.querySelectorAll('.sheet-space').length,
                items: [...list.children].map(el => el.textContent),
                valid: [...document.querySelectorAll('main')].every(m => m.scrollHeight <= m.clientHeight + 1)};
        }
        return [
            await layout('Read these steps.', 'North', 60),
            await layout('Circle one.', '<b>North</b>', 60),
            await layout('Circle one.', 'North', 80),
            await layout('Circle all that apply.', 'North', 60),
            await layout('Circle one.', 'North', 60)
        ];
    }""", project(data)['print'])
    for i, sample in enumerate(result):
        assert sample['height'] and sample['valid'] and sample['rows'] == 3
        assert sample['items'] == ['North', 'East', 'South', 'West']
        assert sample['columns'] == sample['first'] == (i >= 3)
        assert sample['pages'] == (1 if i >= 3 else 2)
    pdf = page.pdf(prefer_css_page_size=True, print_background=True)
    printed = subprocess.check_output(['pdftotext', '-layout', '-', '-'], input=pdf).decode()
    assert printed.count('\f') == 1 and PRIVATE not in printed
    for marker in ['INTRO_MARK', 'TABLE_MARK', 'Circle one.', 'Answer', 'North', 'East', 'South', 'West', 'FINAL_MARK']:
        assert printed.count(marker) == 1, marker


def assert_paper_groups(page):
    # Vary the remaining space independently of the user's installed fonts.
    # Test both the live widget and the written list after package import.
    rows = page.evaluate("""async () => {
        const {splitPageSection, overflows} = await import('/javascript/stemworksheet-flow.js');
        const host = document.body.appendChild(document.createElement('div'));
        const root = host.attachShadow({mode: 'closed'});
        root.innerHTML = '<style>main{height:240px;font:14px/20px sans-serif}' +
            '*{margin:0;padding:0}table{border-spacing:0}</style><main></main>';
        const main = root.querySelector('main');
        const choices = '<ol type="A"><li>ALPHA</li><li>BETA</li><li>GAMMA</li></ol>';
        const hint = '<p class="sheet-choice-hint">Circle one.</p>';
        const results = [];
        for (const content of [
            '<p>ASK</p><div role="radiogroup">' + hint + choices + '</div>',
            'ASK <b>value</b>?<div><div role="group">' + hint + choices + '</div></div>',
            '<p>ASK</p><p><em>Circle one.</em><em> Answer __________</em></p>' + choices,
            '<table><tr><th>ASK</th></tr><tr><td>ALPHA</td></tr><tr><td>BETA</td></tr><tr><td>GAMMA</td></tr></table>'
        ]) {
            for (const height of [170, 195, 215]) {
                main.innerHTML = '<section><div style="height:' + height + 'px">PRIOR</div>' + content + '</section>';
                const first = main.firstChild;
                if (!overflows(main)) throw Error('Test requires a break');
                const next = splitPageSection(first, main);
                const head = first.textContent;
                const fits = !overflows(main);
                main.replaceChildren(next);
                results.push([head, next.textContent, fits && !overflows(main)]);
            }
        }
        // The cut before a wrapper is outside its first element. Leading
        // whitespace must not change where a compact group starts.
        const small = '<table><tr><th>ASK</th></tr><tr><td>ALPHA</td></tr><tr><td>BETA</td></tr><tr><td>GAMMA</td></tr></table>';
        for (const content of [
            '<p>ASK</p><div role="radiogroup">' + hint + choices + '</div>',
            '<p>ASK</p><p><em>Circle one.</em><em> Answer __________</em></p>' + choices,
            small, '<div>' + small + '</div>', '<p>LEAD</p><div>' + small + '</div>'
        ]) {
            for (const prefix of ['', ' ']) {
                main.innerHTML = '<section><div class="sheet-context" style="height:176px">PRIOR</div>' +
                    '<div class="sheet-prompt">' + prefix + content + '</div></section>';
                const first = main.firstChild;
                const next = splitPageSection(first, main);
                if (first.textContent.trim() !== 'PRIOR' || !next.textContent.includes('ASK')) {
                    throw Error('Split wrapped group: ' + first.textContent);
                }
            }
        }
        for (const empty of ['<p></p>', '<p><br></p>', '<p>&nbsp;</p>']) {
            main.innerHTML = '<div style="height:110px">EARLIER</div><section>' + empty +
                '<p>ASK</p><div role="radiogroup">' + hint + '<ol>' + '<li>VALUE</li>'.repeat(5) +
                '</ol></div>' + '<p>REST</p>'.repeat(15) + '</section>';
            const question = main.lastChild;
            if (splitPageSection(question, main) !== question || question.querySelectorAll('li').length !== 5) {
                throw Error('Split group after an empty paragraph');
            }
        }
        // Editors can insert a blank line between a prompt and its options.
        for (const gap of ['<p></p>', '<p><br></p>', '<p>&nbsp;</p>']) {
            main.innerHTML = '<section><div style="height:176px">PRIOR</div><p>ASK</p>' + gap + hint + choices + '</section>';
            const first = main.firstChild;
            const next = splitPageSection(first, main);
            if (first.textContent.trim() !== 'PRIOR' || !next.textContent.includes('ASK')) {
                throw Error('Split prompt at a blank paragraph');
            }
        }
        // A long prompt can split, but the written instruction belongs
        // with its options, even after the native hint class is gone.
        main.innerHTML = '<section><p style="height:176px">LONG</p>' +
            '<p><em>Circle one.</em><em> Answer __________</em></p>' + choices + '</section>';
        const long = main.firstChild;
        const tail = splitPageSection(long, main);
        if (long.textContent !== 'LONG' || !tail.textContent.includes('Answer') || tail.querySelectorAll('li').length !== 3) {
            throw Error('Stranded written instruction');
        }
        // At this size the table just fits the compact limit, while
        // adding the one-line prompt pushes it past the limit.
        for (const content of [
            '<table>' + '<tr><td>DATA</td></tr>'.repeat(7) + '</table>',
            hint + '<ol>' + '<li>DATA</li>'.repeat(6) + '</ol>'
        ]) {
            main.innerHTML = '<section><div style="height:120px">PRIOR</div><p>LEAD</p>' + content + '</section>';
            const first = main.firstChild;
            const next = splitPageSection(first, main);
            if (first.textContent !== 'PRIOR' || !next.textContent.includes('LEAD')) {
                throw Error('Split one-line lead from medium response');
            }
        }
        // Very long tables still split by row. The first row should
        // travel with a short introduction at the end of a page.
        for (const height of [190, 210]) {
            main.innerHTML = '<section><div style="height:' + height + 'px">PRIOR</div><p>LEAD</p>' +
                '<table>' + '<tr><td>DATA</td></tr>'.repeat(18) + '</table></section>';
            const first = main.firstChild;
            const next = splitPageSection(first, main);
            const rows = first.querySelectorAll('tr').length;
            if (first.textContent.includes('LEAD') !== (rows > 0) || rows + next.querySelectorAll('tr').length !== 18 ||
                (height === 190) !== (rows === 1)) throw Error('Separated introduction from first data row');
        }
        // Authored HTML can wrap the lead-in with or without a paragraph.
        for (const widget of [small, '<div role="radiogroup">' + hint + choices + '</div>']) {
            for (const lead of ['<div>LEAD</div>', '<div><p>LEAD</p></div>',
                '<div><div><p>LEAD</p> <p><br></p></div></div>']) {
                main.innerHTML = '<section><div style="height:190px">PRIOR</div>' + lead + widget + '</section>';
                const first = main.firstChild;
                const next = splitPageSection(first, main);
                if (first.textContent !== 'PRIOR' || !next.textContent.includes('LEAD')) {
                    throw Error('Stranded div lead-in: ' + first.textContent);
                }
            }
        }
        // A break before the group's first element need not be a cut
        // inside this question. The preceding question can occupy the page.
        for (const block of [
            '<table>' + '<tr><td>PROMPT</td></tr>'.repeat(7) + '</table>',
            '<p>ASK</p><div role="radiogroup">' + hint + '<ol>' + '<li>PROMPT</li>'.repeat(5) + '</ol></div>'
        ]) {
            main.innerHTML = '<div style="height:110px">EARLIER</div><section>' + block +
                '<p>REST</p>'.repeat(15) + '</section>';
            const question = main.lastChild;
            const items = question.textContent;
            if (splitPageSection(question, main) !== question || question.textContent !== items) {
                throw Error('Split the initial response group despite space on the next page');
            }
            main.replaceChildren(question);
            const rest = splitPageSection(question, main);
            if (rest === question || rest.textContent.includes('PROMPT') || overflows(main)) {
                throw Error('Did not keep the initial group intact on a fresh page');
            }
        }
        // A short caption does not substitute for directions. Two images
        // (one in the context, one in the prompt) can also share a page.
        for (const captioned of [true, false]) {
            const graphic = '<img width="80" height="' + (captioned ? 130 : 65) + '" alt="Chart">';
            main.innerHTML = '<section><div class="sheet-context">' + graphic +
                (captioned ? '<p>Figure 1</p>' : '') + '</div><div class="sheet-prompt">' +
                (captioned ? '' : graphic) + '<p>USE THE GRAPH</p><table>' +
                '<tr><td>ROW</td></tr>'.repeat(6) + '</table></div></section>';
            const first = main.firstChild;
            const next = splitPageSection(first, main);
            const rows = first.querySelectorAll('tr').length;
            if (!first.textContent.includes('USE THE GRAPH') || !rows || rows + next.querySelectorAll('tr').length !== 6 ||
                first.querySelectorAll('img').length !== (captioned ? 1 : 2) || next.querySelector('img')) {
                throw Error('Stranded illustrated introduction, captioned=' + captioned);
            }
        }
        // A full reading passage can stay on this sheet without
        // pulling a few options or rows out of the following response.
        for (const widget of ['<table>' + '<tr><td>ROW</td></tr>'.repeat(6) + '</table>', hint + choices]) {
            main.innerHTML = '<section><div class="sheet-context"><img width="80" height="70" alt="Chart">' +
                '<p>A line of reading.</p>'.repeat(4) + '</div><div class="sheet-prompt"><p>LEAD</p>' + widget + '</div></section>';
            const first = main.firstChild;
            const next = splitPageSection(first, main);
            if (first.textContent.includes('LEAD') || !next.textContent.includes('LEAD') || next.querySelector('img') ||
                first.querySelector('tr, li') || !next.querySelector('tr, li')) {
                throw Error('Pulled part of a response into an illustrated passage');
            }
        }
        // Some editors put the caption in the prompt. Try the opening
        // of a table as well as a list with a separate answer instruction.
        for (const widget of ['<table>' + '<tr><td>ROW</td></tr>'.repeat(6) + '</table>', hint + choices]) {
            main.innerHTML = '<section><div class="sheet-prompt"><img width="80" height="130" alt="Chart">' +
                '<p>Figure 1</p><p>USE THE GRAPH</p>' + widget + '</div></section>';
            const first = main.firstChild;
            const next = splitPageSection(first, main);
            if (!first.textContent.includes('USE THE GRAPH') || !first.querySelector('tr, li') || next.querySelector('img')) {
                throw Error('Stranded an inline picture and caption');
            }
        }
        // Don't strand a picture by itself under a preceding question.
        main.innerHTML = '<div style="height:100px">EARLIER</div><section>' +
            '<div class="sheet-context"><img width="100" height="110" alt="Chart" /></div>' +
            '<div class="sheet-prompt" style="height:90px">PROMPT</div></section>';
        const whole = main.lastChild;
        if (splitPageSection(whole, main) !== whole || !whole.querySelector('img') || !whole.textContent.includes('PROMPT')) {
            throw Error('Detached the graph from the question');
        }
        host.remove();
        return results;
    }""")
    assert len(rows) == 12
    for head, tail, fits in rows:
        assert head == 'PRIOR' and fits and all(tail.count(t) == 1 for t in ('ASK', 'ALPHA', 'BETA', 'GAMMA')), (head, tail)


def assert_illustrated_breaks(page):
    # Test whole sheets. Moving a graph to an empty page is of little
    # help if the next split then leaves its question on a third page.
    page.evaluate("""async () => {
        const {renderPages} = await import('/javascript/stemworksheet-pages.js');
        const chart = '<p><img alt="Graph" src="data:image/svg+xml,' +
            encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="500" height="400"></svg>') + '"></p>';
        const question = {context: chart, points: 1, parts: [], lines: 6, space: 'lines'};
        const sheet = {title: 'Practice', label: '', directionsHtml: '<p>Directions</p>', questions: [question]};
        for (const rows of [13, 14, 15, 16, 17, 18]) {
            question.html = (rows % 2 ? '<p><br></p>' : '') + '<p>LEAD</p><table>' +
                Array.from({length: rows}, (_, i) => '<tr><td>' + i + '</td><td>value</td></tr>').join('') + '</table>';
            const count = await renderPages(document, [sheet], location.origin);
            const first = document.querySelector('main');
            const numbers = [...document.querySelectorAll('tr')].map(row => Number(row.cells[0].textContent));
            if (count !== 2 || !first.querySelector('img') || !first.textContent.includes('LEAD') || !first.querySelector('tr') ||
                numbers.length !== rows || numbers.some((n, i) => n !== i) ||
                document.querySelectorAll('.sheet-space').length !== 6) {
                throw Error('Detached figure or split table incorrectly at ' + rows + ' rows');
            }
        }
        question.context = '';
        question.html = chart + '<p>LEAD</p><table>' + '<tr><td>row</td></tr>'.repeat(15) + '</table>';
        await renderPages(document, [sheet], location.origin);
        const inline = document.querySelector('main');
        if (!inline.querySelector('img') || !inline.textContent.includes('LEAD') || !inline.querySelector('tr')) {
            throw Error('Stranded a graph at the beginning of a prompt');
        }
        // Moving both planes cannot keep them together. The first one
        // still fits under the directions or a short preceding problem.
        const plane = '<img class="worksheet-plane" alt="Coordinates" src="/img/stem-worksheet-coordinates.svg">';
        for (const captions of [false, true]) {
            for (const prior of [false, true]) {
                const pair = {...question, lines: 4, context: plane + (captions ? '<p>Graph A</p>' : ''),
                    html: plane + (captions ? '<p>Graph B</p>' : '') + '<p>Compare the graphs.</p>'};
                const short = {...question, context: '', html: '<p>Previous question.</p>', lines: 1};
                const questions = prior ? [short, pair] : [pair];
                const count = await renderPages(document, [{...sheet, questions}], location.origin);
                const pages = [...document.querySelectorAll('main')];
                if (count !== 2 || pages.some(main => main.querySelectorAll('img').length !== 1) ||
                    !pages[0].textContent.includes('Directions') || !pages[1].textContent.includes('Compare the graphs.') ||
                    (prior && !pages[0].textContent.includes('Previous question.')) ||
                    (captions && (!pages[0].textContent.includes('Graph A') || !pages[1].textContent.includes('Graph B'))) ||
                    document.querySelectorAll('.sheet-space').length !== (prior ? 5 : 4)) {
                    throw Error('Unnecessary break before two planes, captions=' + captions + ', prior=' + prior);
                }
            }
        }
        question.context = chart + ('<p>' + 'Passage '.repeat(80) + '</p>').repeat(6);
        question.html = '<p>ASK</p>';
        await renderPages(document, [sheet], location.origin);
        const first = document.querySelector('main');
        if (!first.querySelector('img') || !first.textContent.includes('Passage') ||
            document.querySelectorAll('img').length !== 1 || document.body.textContent.split('Passage').length !== 481) {
            throw Error('Did not start the illustrated passage under the directions');
        }
    }""")


def assert_rate_fractions(page):
    # The letters on both sides must be inside the editable fraction. A
    # matching plain-text reading can hide a detached d or prime.
    text = "`ds/dR`, `r'/r`, `ds / dR`, `r' / r`, `f'/g'`, `r''/r`, `1/r'`, `du/dx`, `r''''/r`, `r’/r`, `1/r′`, `r″/r`, `r‴/r` and `r⁗/r`"
    converted = project(worksheet({'html': '<p>' + text + '</p>', 'key': text}))
    for form in ['docx', 'key']:
        with word_archive(page, converted[form], teacher=form == 'key') as archive:
            xml = ElementTree.fromstring(archive.read('word/document.xml'))
            def side(node, name):
                text = ''.join(node.find('{*}' + name).itertext())
                return text.translate(str.maketrans({'′': "'", '″': "''", '‴': "'''", '⁗': "''''", ' ': None}))
            fractions = [(side(f, 'num'), side(f, 'den')) for f in xml.findall('.//{*}f')]
            assert fractions == [('ds', 'dR'), ("r'", 'r')] * 2 + [
                ("f'", "g'"), ("r''", 'r'), ('1', "r'"), ('du', 'dx'),
                ("r''''", 'r'), ("r'", 'r'), ('1', "r'"), ("r''", 'r'), ("r'''", 'r'), ("r''''", 'r')
            ], fractions


def assert_pagination(page):
    # Every item exceeds a full page. Markers let us check sequence and
    # completeness independently of exact local font metrics.
    rows = ''.join(f'<tr><td rowspan="2">{i}</td><td>R{i:03}</td></tr><tr><td>R{i+1:03}</td></tr>'
                   for i in range(0, 100, 2))
    table = '<table><tr><th>HEADMARK</th><th>VALUE</th></tr>' + rows + '</table>'
    code = '\n'.join(f'    C{i:03} + 2' for i in range(100))
    parts = ''.join(f'<strong>Part {i+1}</strong><p>P{i:03}</p><p>__________</p><span class="afterquestion"></span>'
                    for i in range(58))
    prose = ' '.join(f'W{i:03}' for i in range(900))
    options = ''.join(f'<li>L{i:03}</li>' for i in range(90))
    data = worksheet(*[{'html': html, 'pageBreak': True, 'lines': 6, 'key': PRIVATE} for html in [
        table, f'<pre><code>{code}</code></pre>', f'<div class="question">{parts}</div>',
        f'<p>{prose}</p>', f'<div role="radiogroup"><ol start="3" type="A">{options}</ol></div>']])
    data['questions'][2].update(parts=[1] * 58, points=58, lines=20, space='grid')
    data['questions'][1]['key'] = '\n'.join(f'K{i:03}' for i in range(106))
    data['directionsHtml'] = '<p>INTRO_MARK</p>'
    outputs = project(data)
    details = page.evaluate("""async sheet => {
        const {renderPages} = await import('/javascript/stemworksheet-pages.js');
        const pages = await renderPages(document, [sheet], location.origin);
        const all = selector => [...document.querySelectorAll(selector)];
        return {pages, scores:all('.sheet-points').length, grids:all('main').map(m=>m.querySelectorAll('.grid').length),
            spaces:all('.sheet-space').length, code:all('pre').map(el=>el.textContent).join(''),
            lists:all('ol').map(el=>[el.start,el.children.length]),
            valid:all('main').every(m=>m.scrollHeight<=m.clientHeight+1 && m.scrollWidth<=m.clientWidth+1),
            rows:all('table').map(el=>[el.rows[0].textContent, el.rows[1].cells[0].rowSpan,el.rows.length-1])};
    }""", outputs['print'])
    assert details['pages'] >= 10 and details['scores'] == 5 and details['valid']
    assert details['spaces'] == 44 and [n for n in details['grids'] if n] == [20]
    assert details['code'] == code
    assert all(title == 'HEADMARKVALUE' and span == 2 and count % 2 == 0 for title, span, count in details['rows'])
    expected = 3
    for start, size in details['lists']:
        assert start == expected
        expected += size
    assert expected == 93
    pdf = page.pdf(prefer_css_page_size=True, print_background=True)
    printed = subprocess.check_output(['pdftotext', '-layout', '-', '-'], input=pdf).decode()
    assert printed.count('\f') == details['pages'] and PRIVATE not in printed
    assert printed.count('HEADMARK') == len(details['rows']) and printed.count('INTRO_MARK') == 1
    for prefix, count in [('R', 100), ('C', 100), ('P', 58), ('W', 900), ('L', 90)]:
        assert re.findall(prefix + r'\d{3}', printed) == [f'{prefix}{i:03}' for i in range(count)]
    with word_archive(page, outputs['docx']) as archive:
        doc = archive.read('word/document.xml')
        assert PRIVATE.encode() not in doc and doc.count(b'Work for question ') == 5
        assert doc.count(b'<w:pageBreakBefore') == 4 and b'    C099' in doc
    page.evaluate("""async sheet => {
        const {renderPages} = await import('/javascript/stemworksheet-pages.js');
        return renderPages(document, [sheet], location.origin, {key:true});
    }""", outputs['key'])
    answers = page.locator('.sheet-answer').all_text_contents()
    assert re.findall(r'K\d{3}', ''.join(answers)) == [f'K{i:03}' for i in range(106)]
    assert page.locator('.sheet-page:not(.key)').count() == 0
    # A long reopened part ending with a blank must still split between words.
    long_part = project(worksheet({'html': '<div class="question"><strong>Part 1</strong><p>' + prose +
        ' __________</p><span class="afterquestion"></span><strong>Part 2</strong><p>LAST __________</p>'
        '<span class="afterquestion"></span></div>', 'parts': [1, 1], 'points': 2}))
    page.evaluate("""async sheet => {
        const {renderPages} = await import('/javascript/stemworksheet-pages.js');
        await renderPages(document, [sheet], location.origin);
    }""", long_part['print'])
    text = page.locator('body').inner_text()
    assert re.findall(r'W\d{3}', text) == prose.split() and text.count('LAST') == 1
    unsafe = project(worksheet({'html': '<table><tr><td>' + 'X<br>' * 90 + '</td></tr></table>'}))
    message = page.evaluate("""async sheet => {
        const {renderPages} = await import('/javascript/stemworksheet-pages.js');
        try { await renderPages(document, [sheet], location.origin); } catch(error) { return error.message; }
    }""", unsafe['print'])
    assert 'Question 1' in message and 'too tall' in message


def assert_private_editor(page):
    page.set_content('<link rel="stylesheet" href="/course/stemworksheet.css">'
                     '<section id="studio-worksheet"><details open><summary>Teacher key</summary>' +
                     PRIVATE + '</details></section>')
    assert PRIVATE in page.locator('body').inner_text()
    pdf = page.pdf(prefer_css_page_size=True)
    text = subprocess.check_output(['pdftotext', '-', '-'], input=pdf)
    assert PRIVATE.encode() not in text + pdf and b'Print student sheet' in text


def main():
    with sync_playwright() as pw:
        browser = pw.chromium.launch(executable_path=os.getenv('CHROME_BIN'), args=['--disable-background-networking'])
        page = browser.new_page()
        page.route('**/*', intercept)
        page.goto(URL)
        assert_exchange(page)
        print('Passed JS → PHP → JS verSHion round trips and explicit unsupported cases')
        assert_choice_instructions(page)
        print('Passed single, select-all and written choice instructions through re-export')
        assert_artwork(page)
        print('Passed detached figure edits and version, choice and direction label safeguards')
        assert_pins(page)
        print('Passed embedded answer positions, original image exclusion and overlap checks')
        assert_picture_reopen(page)
        print('Passed student descriptions and numbered Word fields through package reopen and re-export')
        assert_native_drawing(page)
        assert_point_plot(page)
        assert_blank_plots(page)
        print('Passed static native graphics, descriptions, version review and conversion holds')
        assert_section_pictures(page)
        assert_composite_pictures(page)
        assert_pictured_choice_keys(page)
        assert_picture_caption_edits(page)
        assert_interrupted_picture_edits(page)
        assert_hidden_pictures(page)
        print('Passed repeated pictures, separate choice labels and rejected hidden images')
        assert_scoring(page)
        print('Passed native scoring, work space, part labels and package reopen checks')
        assert_documents(page)
        assert_teacher_word(page)
        print('Passed student PDF, Word and teacher projection checks')
        assert_intro_spacing(page)
        assert_intro_data_rows(page)
        assert_intro_answer_space(page)
        assert_word_flowing_body(page)
        assert_reopened_intro_choices(page)
        assert_paper_groups(page)
        assert_illustrated_breaks(page)
        assert_rate_fractions(page)
        assert_pagination(page)
        print('Passed long prompts, response grids, merged rows, code, multipart, ordered options and key pagination')
        assert_private_editor(page)
        print('Passed private editor print shortcut check')
        assert_draft_description(page)
        print('Passed draft description reset after hiding answer labels')
        browser.close()


if __name__ == '__main__':
    main()
