"""Run every public starter through SQLite, the browser exporter and the PHP opener.

PHP_BIN=php python3 tests/stemstudio_starter_packages.py
Uses Node, Pillow, Playwright Chromium and checked-in assets only. Optional BROWSER=firefox
or webkit. The graph fixture keeps its generated grid images in a temporary cache.
"""
import base64
from collections import Counter
import hashlib
import json
import math
import os
import re
from io import BytesIO
from itertools import combinations
from subprocess import check_output
from traceback import extract_tb
from urllib.parse import urlsplit

from PIL import Image
from playwright.sync_api import sync_playwright
from stemstudio_activity_browser import ROOT
from stemstudio_paper_table import reopen


def fixture(batch):
    return json.loads(check_output(
        [os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_paper_graph.php', '--starter-batch-json'],
        cwd=ROOT, input=json.dumps(batch).encode()))


def local_page(browser, graphs):
    def route(req):
        url = urlsplit(req.request.url)
        if url.scheme == 'blob' and urlsplit(url.path).netloc == 'studio.test':
            return req.continue_()
        if url.scheme == 'https' and url.netloc == 'studio.test':
            if url.path == '/':
                return req.fulfill(content_type='text/html', body='<!doctype html><meta charset=utf-8>')
            if url.path in graphs:
                return req.fulfill(content_type='image/png', body=base64.b64decode(graphs[url.path]))
            path = (ROOT / url.path.lstrip('/')).resolve()
            if path.is_file() and (path == ROOT / 'javascript/stemstudio-vershion.js'
                                   or path.is_relative_to(ROOT / 'katex')
                                   or path.is_relative_to(ROOT / 'img')
                                   or path.is_relative_to(ROOT / 'filter/graph/imgs')):
                return req.fulfill(path=path)
        return req.abort()

    page = browser.new_page(service_workers='block', viewport={'width': 692, 'height': 930})
    page.route('**/*', route)
    page.goto('https://studio.test/')
    page.emulate_media(media='print')
    # Use the production paper rules, including the wide-table adjustments.
    studio = (ROOT / 'javascript/stemstudio.js').read_text()
    style = re.search(r"node\('style',\s*\x60([^\x60]*\.worksheet-question[^\x60]*)\x60, doc.head\)", studio)
    assert style, 'Could not find the Studio print stylesheet'
    page.add_style_tag(content=style[1])
    page.add_style_tag(url='/katex/katex.min.css')
    for name in ('katex.min.js', 'auto-render.js'):
        page.add_script_tag(url='/katex/' + name)
    return page


def printable(page, sheet):
    """Measure student question bodies, before and after the package round trip."""
    return page.evaluate(r"""async sheet => {
        document.body.replaceChildren();
        const blocks = sheet.questions.map(item => {
            const root = document.createElement('div');
            root.className = 'worksheet-question';
            const template = document.createElement('template');
            template.innerHTML = item.html;
            for (const img of template.content.querySelectorAll('img')) {
                const id = img.getAttribute('src').split('#stem-worksheet-figure-')[1];
                if (id) {
                    const fig = sheet.figures[id];
                    img.dataset.id = id;
                    img.src = 'data:' + fig.mimeType + ';base64,' + fig.data;
                }
            }
            root.append(template.content);
            document.body.append(root);
            return root;
        });
        const text = el => el.innerText.replace(/\s+/gu,' ').trim();
        const render = setupKatexTexRenderer();
        const info = blocks.map(root => {
            const out = {
                text: text(root),
                cells: [...root.querySelectorAll('table.studio-paper-table tr')].map(row =>
                    [...row.cells].map(cell => ({text: text(cell),
                        number: cell.querySelector('small.studio-paper-part')?.textContent.trim()}))),
                left: [...root.querySelectorAll('.match label')].map(text),
                right: [...root.querySelectorAll('.matchans li')].map(text),
                choices: [...root.querySelectorAll('[role="radiogroup"] ol, [role="group"] ol, ol.studio-paper-choices')]
                    .filter(list => !list.closest('.studio-paper-table, .match'))
                    .map(list => [...list.children].map(text)),
                live: !!root.querySelector('input,button,select,textarea,canvas,script,iframe,[contenteditable]'),
                headings: [...root.querySelectorAll('strong')].map(text)
            };
            render(root);
            return out;
        });
        await Promise.all([...document.images].map(img => img.decode()));
        await document.fonts.ready;
        return blocks.map((root,i) => {
            const images = [...root.querySelectorAll('img')].map(img => {
                const c = document.createElement('canvas');
                c.width = c.height = 192;
                const ctx = c.getContext('2d');
                ctx.fillStyle = 'white';
                ctx.fillRect(0,0,c.width,c.height);
                ctx.drawImage(img,0,0,c.width,c.height);
                // A printed starting ray can legitimately have just two colors.
                const pixels = ctx.getImageData(0,0,c.width,c.height).data;
                let ink = 0;
                for (let p = 0; p < pixels.length; p += 4) {
                    if (pixels[p]+pixels[p+1]+pixels[p+2] < 700) ink++;
                }
                return {id:img.dataset.id, alt:img.alt, width:img.width, height:img.height, ink};
            });
            return {...info[i], images, overflow:root.scrollWidth-root.clientWidth,
                math:root.querySelectorAll('[data-tex]').length, failed:!!root.querySelector('.mj,.katex-error')};
        });
    }""", sheet)


def clean(text):
    return ' '.join(text.split())


def option_labels(record):
    return [''.join(token['text'] for block in option['content']['content'] for token in block['content'])
            for option in record['choices']]


def check_answer(question, key, packed, text):
    kind = question['type']
    if kind == 'number':
        answer = question['variants'].splitlines()[0].split(',')[1] if question.get('variants') else question['number']
        assert key == answer, ('number', key, answer)
    elif kind == 'string':
        assert key.split(', ') == [question['blankanswer']] + [
            v for k, v in question.items() if k.startswith('blankalt')], ('text alternatives', key)
    elif kind in ('numfunc', 'chemeqn'):
        assert key.startswith(r'\(') and key.endswith(r'\)') and key not in text, ('formula', key)
    elif kind in ('choices', 'multans'):
        assert packed['type'] == 'multiple-choice', 'Lost structured choice group'
        options = packed['choices']
        assert len(options) == len({option['id'] for option in options})
        expected = {v: k.startswith('correct') for k, v in question.items() if k.startswith(('correct', 'wrong'))}
        assert len(options) == len(expected)
        selected = []
        for i, (option, label) in enumerate(zip(options, option_labels(packed), strict=True)):
            assert label in text and expected.pop(label) == option['correct'], ('choice', label)
            if option['correct']:
                selected.append(chr(65 + i) + ': ' + label)
        assert key.splitlines() == selected, ('choice letters or boundaries', key)
    elif kind == 'figuretarget':
        zone = question['zones'][0]
        assert key == f"{zone['x']}% across, {zone['y']}% down" and key not in text
    elif kind == 'figurepoints' and question.get('graph', {}).get('mode') == 'segments':
        assert key == ','.join(question['labels'][i-1:i+1] for i, _ in question['targets'])
        assert key not in text
        assert ('Choose one segment' if question['graph']['pick']=='one' else 'Choose all matching segments') in text
    elif kind == 'figurepoints':
        assert key == ', '.join(f'{label} ({x}, {y})' for label, (x, y, _) in zip(
            question['labels'], question['targets'], strict=True))
    elif kind == 'figureangle':
        assert key == f"{question['target']}°"
    elif kind in ('plantcell', 'flower3d'):
        assert key.count('Part ') == len(question['targets']) and key not in text
        assert all(target in key.lower() for target in question['targets'])
    elif kind in ('figuregrid', 'figuretriangle'):
        solution = question['solution']
        values = solution.values() if isinstance(solution, dict) else solution
        assert ', '.join(map(str, values)) in key and key not in text
    elif kind == 'trig':
        assert key.count('Dot at') == 5 and 'Dot at' not in text
    elif kind == 'plot':
        assert len(key.split(';')) == len(question['coordinates'].split(';')) and key not in text


def check_table(question, visible, keys):
    rows = question['table']['rows']
    assert len(rows) == len(visible)
    i = 0
    for row, printed in zip(rows, visible, strict=True):
        for cell, output in zip(row, printed, strict=True):
            if isinstance(cell, str):
                assert output['text'] == cell and output['number'] is None, (cell, output)
                continue
            i += 1
            assert output.get('number') == f'{i}.', ('cell order', i, output)
            expected = cell['answer']
            if 'options' in cell:
                assert all(option in output['text'] for option in cell['options']), output
                expected = chr(65 + cell['options'].index(expected)) + ': ' + expected
            else:
                assert output['text'] == f'{i}. __________', ('filled or missing cell', output)
            assert keys[i - 1] == expected, ('cell key', i, keys[i - 1], expected)
    assert i == len(keys)


def check_molecule_art(question, view, figures):
    """Recover the public geometry from the student description and inspect the matching PNG."""
    name = question['molecule']
    assert name in ('NH3', 'PCl5') and question['points'] == 1
    ammonia = name == 'NH3'
    center, outer, count = ('N', 'H', 3) if ammonia else ('P', 'Cl', 5)
    image, = view['images']
    alt = image['alt']
    assert alt.startswith(f'{name}. From the central {center},') and 'right, up, toward you' in alt
    atoms = re.findall(r'([A-Z][a-z]?) (\d+) \(([-.0-9, ]+)\)', alt)
    assert [(sym, int(i)) for sym, i, _ in atoms] == [(outer, i) for i in range(1, count+1)]
    vectors = {int(i): tuple(map(float, coords.split(','))) for _, i, coords in atoms}
    # The projection is printed at half resolution. Check a labelled atom at each
    # position and distinguish solid, striped and ordinary bonds along their axes.
    png = base64.b64decode(figures[image['id']]['data'], validate=True)
    assert hashlib.sha256(png).hexdigest() == image['id']
    art = Image.open(BytesIO(png)).convert('L')
    assert art.size == (552, 552)
    for i, (x, y, z) in vectors.items():
        assert math.isclose(math.hypot(x, y, z), 1, abs_tol=1e-5)
        a, b = round(276 + 215*x), round(276 - 215*y)
        assert art.crop((a-30, b-15, a+30, b+15)).getextrema()[0] < 100, ('atom label', i)
        assert all(art.getpixel((a+dx, b+dy)) < 100 for dx, dy in ((40, 0), (-40, 0), (0, 40), (0, -40)))
        radius = math.hypot(x, y)
        u, v = x/radius, -y/radius

        def ink(d, offset=0):
            return art.getpixel((round(276+d*u-offset*v), round(276+d*v+offset*u))) < 120

        length = round(215*radius)
        samples = range(48, length-45)  # Exclude both atom circles.
        coverage = sum(map(ink, samples)) / len(samples)
        if z < -.16:
            assert .1 < coverage < .8, ('striped wedge', i)
        else:
            width = sum(ink(length//2, j) for j in range(-12, 13))
            assert coverage > .9 and (width > 10) == (z > .16), ('bond/wedge', i)

    return vectors


def check_molecule_score(question, vectors, key):
    """Verify the paper key and actual online credit, independently of the model JSON."""
    name = question['molecule']
    ammonia = name == 'NH3'
    # Ammonia is trigonal pyramidal, one lone pair. In PCl5 atoms 1–3 are
    # equatorial, atoms 4 and 5 axial. Accept a key naming any valid pair.
    prefix = ('Molecular shape: Trigonal pyramidal. Electron domain geometry: Tetrahedral. '
              'Central lone pairs: 1. One example: atoms ' if ammonia else 'One pair at 120°: atoms ')
    match = re.fullmatch(re.escape(prefix) + r'(\d+) and (\d+)' + (r' form 107°\.' if ammonia else r'\.'), key)
    assert match and match[1] != match[2] and set(match.groups()) <= {'1', '2', '3'}, ('molecule key', key)
    answers = {'': 0}
    for i, j in combinations(vectors, 2):
        dot = sum(a*b for a, b in zip(vectors[i], vectors[j], strict=True))
        cosine = dot / (math.hypot(*vectors[i]) * math.hypot(*vectors[j]))
        angle = math.degrees(math.acos(min(1, max(-1, cosine))))
        expected = 107 if ammonia else 120 if j <= 3 else 180 if i == 4 else 90
        assert abs(angle-expected) < .05, ('angle', i, j, angle, expected)
        for pair in (f'{i},{j}', f'{j},{i}'):
            if ammonia:
                answers[f'4,3,1,{pair},107'] = 1
            else:
                answers[f'-,-,-,{pair},-'] = int(expected == 120)
    if ammonia:
        # Shape, electron geometry, lone pairs, angle have weights 2:1:1:2.
        answers.update({'4,-,-,-,-,-': 2/6, '-,3,-,-,-,-': 1/6, '-,-,1,-,-,-': 1/6,
                        '-,-,-,3,2,107': 2/6, '4,3,1,1,2,108': 1, '4,3,1,1,2,108.1': 4/6})
    else:
        answers['-,-,-,1,1,-'] = 0
    scores = json.loads(check_output(
        [os.getenv('PHP_BIN', 'php'), 'tests/figuremolecule_question.php', '--score'], cwd=ROOT,
        input=json.dumps({'item': question, 'answers': list(answers)}).encode()))
    for (answer, expected), actual in zip(answers.items(), scores, strict=True):
        assert math.isclose(actual, expected, abs_tol=1e-12), (name, answer, expected, actual)


def check_molecule_paper(question, view):
    text = view['text']
    assert 'Use the numbered outer atoms' in text and 'striped wedges point away' in text
    assert 'Rotate' not in text and 'Molecule response' not in text
    assert not re.search(r'trigonal pyramidal|tetrahedral|107°|atoms \d+ and \d+', text+' '+view['images'][0]['alt'], re.I)
    blanks = re.findall(r'_{3,}', text)
    if question['molecule'] == 'NH3':
        assert len(blanks) == 6 and 'Use the diagram' in text and 'NH3' in text
        assert re.search(r'Molecular shape _+ Electron geometry _+ Number of lone pairs on the central atom _+ '
                         r'Choose atoms _+ and _+\. Their bond angle at the central atom is _+°', text)
    else:
        assert len(blanks) == 2 and 'PCl5' in text
        assert re.search(r'Two atoms forming 120° at the central atom are _+ and _+', text)


def check_starter(q, seed, package, opened, before, after):
    kind = q['type']
    assert seed['title'] == opened['title'] == ''
    assert q['points'] == seed['points'] == package['points'] == opened['points']
    assert seed['parts'] == opened['parts'] == [part['points'] for part in package.get('parts', [])], 'part scores'
    assert list(map(clean, seed['key'].splitlines())) == list(map(clean, opened['key'].splitlines())), 'key changed'
    assert opened['key'].strip(), 'missing key'
    assert 'Teacher review' not in opened['key']
    figure = any(k in q for k in ('figure', 'diagram', 'targetImage')) or kind in (
        'plot', 'trig', 'figuregrid', 'figureangle', 'figurepoints', 'figuretriangle', 'figuremolecule')
    images = [block for block in package['stem']['content'] if block['type'] == 'block-image']
    assert len(images) == len(before['images']) == len(after['images']) == int(figure), 'lost or extra drawing'
    if figure:
        source, output = before['images'][0], after['images'][0]
        assert images[0]['asset'] == 'sha256:' + output['id']
        if source['id'] is not None:
            assert source['id'] == output['id']
        assert source['alt'] == output['alt'] and output['alt'].strip(), 'image alternative text'
        for img in (source, output):
            assert min(img['width'], img['height']) >= 40 and 5 < img['ink'] < 192*192, ('empty drawing', img)
    for view in (before, after):
        assert view['text'] and not view['live'] and '{{value}}' not in view['text']
        assert not view['failed'] and view['overflow'] <= 1, ('print layout', view['overflow'], view['failed'])
    assert before['math'] == after['math'], 'formula conversion'
    text = after['text']
    groups = [option_labels(item) for item in package.get('parts', [package]) if item['type'] == 'multiple-choice']
    assert before['choices'] == groups == after['choices'], 'shuffled option order changed'
    prompt = clean(q['prompt'].replace('{{value}}', q.get('variants', '').split(',')[0]))
    if kind == 'number' or prompt in before['text']:
        assert prompt in text, ('prompt changed', text)
    if kind == 'number':
        assert not text.endswith('|'), 'extra separator after answer line'
    assert before['text'].count('__________') == text.count('__________'), 'response line count'
    if kind in ('multipart', 'table'):
        keys = opened['key'].splitlines()
        parts = package['parts']
        assert len(keys) == len(parts) and len({p['id'] for p in parts}) == len(parts)
        for i, key in enumerate(keys):
            prefix = f'Part {i+1}. '
            assert key.startswith(prefix) and key[len(prefix):].strip(), ('missing key', i + 1)
            keys[i] = key[len(prefix):]
        if kind == 'table':
            assert opened['parts'] == [1] * len(parts)
            assert not after['headings'], 'duplicate printed answers below grid'
            for view in (before, after):
                check_table(q, view['cells'], keys)
        else:
            assert opened['parts'] == [p['points'] for p in q['parts']]
            assert after['headings'] == [f'Part {i+1}' for i in range(len(parts))]
            assert text.count('__________') == sum(p['type'] != 'choices' for p in q['parts'])
            for part, key, record in zip(q['parts'], keys, parts, strict=True):
                assert part['prompt'].replace('___', '').strip() in text, 'missing part prompt'
                check_answer(part, key, record, text)
    elif kind == 'figuremolecule':
        assert package['type'] == 'short-answer' and not seed['parts']
        for view in (before, after):
            check_molecule_paper(q, view)
    elif kind == 'matching':
        pairs = {value: q['match'+k[4:]] for k, value in q.items() if k.startswith('item')}
        assert len(pairs) == len(before['left']) == text.count('__________')
        for left, letter in zip(before['left'], opened['key'].split(), strict=True):
            right = letter + '. ' + pairs[left]
            assert left in text and right in before['right'] and right in text, ('matching', left, right)
    else:
        assert not seed['parts']
        assert text.count('__________') == int(kind not in ('multans', 'choices', 'trig', 'plot'))
        check_answer(q, opened['key'], package, text)


def round_trip(page, sheet):
    result = page.evaluate("""async sheet => {
        const {vershionPackage} = await import('/javascript/stemstudio-vershion.js');
        return await vershionPackage(sheet);
    }""", sheet)
    assert all('work lines and page breaks' in note for note in result['notes']), result['notes']
    payload = json.dumps(result['file'], ensure_ascii=False, separators=(',', ':')).encode()
    assert len(payload) < 2_500_000 and b'PRIVATE_STARTER_' not in payload
    opened = reopen(payload)
    assert 'PRIVATE_STARTER_' not in json.dumps([sheet, opened])
    bank, = result['file']['questionBanks']
    exam, = result['file']['exams']
    record = bank['record']
    questions = record['bank']['questions']
    ids = [q['id'] for q in sheet['questions']]
    assert len(set(ids)) == len(sheet['questions']) and ids == [q['id'] for q in questions]
    assert [p['question'] for p in exam['positions']] == [
        {'bank': bank['id'], 'question': ident} for ident in ids]
    media = {m['id'].split(':')[1]: m['data'] for m in record['media']}
    assert len(media) == len(record['media'])
    assert set(media) == set(opened.get('figures') or {})
    for digest, encoded in media.items():
        assert hashlib.sha256(base64.b64decode(encoded, validate=True)).hexdigest() == digest
        assert opened['figures'][digest]['data'] == encoded
    return questions, opened, len(payload)


def run():
    catalog = json.loads(check_output(['node', '--experimental-default-type=module',
                                        'tests/stemstudio_templates.mjs'], cwd=ROOT))
    assert {'NH3', 'PCl5'} <= {q['molecule'] for q in catalog if q['type'] == 'figuremolecule'}
    counts, errors, graphs = Counter(), [], {}
    with sync_playwright() as playwright:
        browser = getattr(playwright, os.getenv('BROWSER', 'chromium')).launch()
        page = local_page(browser, graphs)
        for start in range(0, len(catalog), 15):
            batch = catalog[start:start + 15]
            data = fixture(batch)
            graphs.clear()
            graphs.update(data['graphs'])
            sheet = data['worksheet']
            before = printable(page, sheet)
            for q, item, view in zip(batch, sheet['questions'], before, strict=True):
                if q['type'] == 'figuremolecule':
                    vectors = check_molecule_art(q, view, sheet['figures'])
                    check_molecule_score(q, vectors, item['key'])
            opened = sheet
            first = None
            for generation in (1, 2):
                questions, opened, size = round_trip(page, opened)
                after = printable(page, opened)
                for i, row in enumerate(zip(batch, sheet['questions'], questions, opened['questions'],
                                            before, after, strict=True)):
                    try:
                        check_starter(*row)
                        if first is not None:
                            assert first[i]['text'] == after[i]['text'], 'student text changed on second save'
                            assert first[i]['images'] == after[i]['images'], 'drawing changed on second save'
                    except (AssertionError, ValueError, KeyError, IndexError) as error:
                        detail = str(error) or extract_tb(error.__traceback__)[-1].line
                        errors.append(f"{start+i} {row[0]['title']} (save {generation}) {detail}")
                counts['max_bytes'] = max(counts['max_bytes'], size)
                first = after
            counts.update(batches=1, questions=len(batch), images=sum(len(r['images']) for r in before),
                          parts=sum(len(item['parts']) for item in sheet['questions']))
        browser.close()
    print('Studio starter packages', dict(counts))
    assert not errors, '\n' + '\n'.join(errors)


if __name__ == '__main__':
    run()
