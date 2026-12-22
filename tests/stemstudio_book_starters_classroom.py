"""Score every response in the 13 original CHEM 11 starters in a disposable class.

python3 -B tests/stemstudio_book_starters_classroom.py --image <local NAS image> --width 320
Requires the cached images and local Playwright used by stemstudio_player. No model calls.
"""
import argparse
from dataclasses import dataclass
from hashlib import sha256
import json
import re
from subprocess import check_output

from playwright.sync_api import Error as PlaywrightError, expect, sync_playwright

from stemstudio_player import ROOT, classroom, login
from stemstudio_vector_classroom import action, button
from stemstudio_book_diagram_classroom import PRIVATE, public_response


def questions():
    # Both Node fixtures independently derive the answers from the readings,
    # check the choice text and weights, and return fresh catalog questions.
    items = []
    for name in ('book_topics', 'book_diagram_topics'):
        items.extend(json.loads(check_output(
            ['node', 'tests/stemstudio_'+name+'.mjs', '--json'], cwd=ROOT)))
    assert len(items) == len({q['diagram']['id'] for q in items}) == 13
    assert sum(len(positions(q)) for q in items) == 46
    assert sum(q['points'] for q in items) == 50
    return items


@dataclass
class Position:
    right: str
    wrong: str
    points: int = 1
    options: tuple = ()
    label: str = ''


def positions(q):
    if q['type'] == 'matching':
        names = tuple(q['match'+str(i)] for i in range(1, 5))
        return [Position(name, names[(i+1) % 4], 1, names, q['item'+str(i+1)])
                for i, name in enumerate(names)]
    if q['type'] == 'table':
        cells = []
        for row in q['table']['rows'][1:]:
            for cell in row:
                if isinstance(cell, dict):
                    options = tuple(cell.get('options', ()))
                    wrong = next((x for x in options if x != cell['answer']), '-999')
                    cells.append(Position(cell['answer'], wrong, options=options))
        return cells
    result = []
    for part in q['parts']:
        if part['type'] == 'choices':
            options = tuple(part[k] for k in ('correct', 'wrong1', 'wrong2', 'wrong3'))
            result.append(Position(part['correct'], part['wrong1'], part['points'], options))
        else:
            assert part['type'] == 'number'
            # A fourth significant figure has the correct numeric value but
            # must still fail when the directions require exactly three.
            value = part['number']
            result.append(Position(value, value+'0' if part.get('sigfigs') else '-999', part['points']))
    return result


def credits(q, stage):
    # Alternate correct and incorrect positions for the partial attempt.
    fields = positions(q)
    correct = [stage == 'full' or stage == 'partial' and i % 2 == 1 for i in range(len(fields))]
    parts = [dict(credit=int(ok), points=f.points) for f, ok in zip(fields, correct, strict=True)]
    earned = sum(p['credit']*p['points'] for p in parts)
    if q['type'] == 'matching':
        # One native score represents all four shuffled response positions.
        parts = [dict(credit=earned/q['points'], points=q['points'])]
    return correct, parts, earned


def picture(card, q):
    image = card.locator('img[src*="'+q['diagram']['id']+'"]')
    expect(image).to_have_attribute('alt', q['diagram']['alt'])
    expect(image).to_be_visible()
    assert image.evaluate("""async img=>{
        await img.decode();
        const box=img.getBoundingClientRect();
        return img.naturalWidth>=320 && box.width>0 &&
            Math.abs(box.height-box.width*img.naturalHeight/img.naturalWidth)<1;
    }""")


def student_picture_controls(card, q):
    controls = card.locator('.studio-reference-actions')
    if any(p.get('pin') for p in q.get('parts', ())):
        expect(controls).to_have_count(0)
        expect(card.locator('.studio-answer-pin input:visible')).to_have_count(3)
        return
    expect(controls).to_have_count(1)
    note = card.locator('.studio-reference-text')
    expect(note).to_be_hidden()
    button(controls, 'Show description').click()
    expect(note).to_be_visible()
    expect(note).to_have_text(q['diagram']['alt'])
    button(controls, 'Hide description').click()
    expect(note).to_be_hidden()
    view = card.locator('.studio-reference-scroll')
    button(controls, 'Enlarge figure').click()
    expect(view).to_have_attribute('role', 'region')
    assert view.evaluate('el=>el.scrollWidth>el.clientWidth')
    view.press('Escape')
    expect(button(controls, 'Enlarge figure')).to_be_focused()
    assert view.evaluate('el=>el.scrollWidth<=el.clientWidth+1')


def lettered(card):
    # Matching uses an independent shuffle on both sides. The teacher
    # preview and worksheet use letters, the player can show full names.
    return card.locator('.matchans li').evaluate_all("""rows=>rows.map(row=>{
        const copy=row.cloneNode(true);
        copy.querySelector('.matchletter').remove();
        return copy.textContent.trim();
    })""")


def readable_headers(card):
    # A focusable scroller may be narrower than the table. Keep each
    # word of its row and column labels on one line, including subscripts.
    # Pixel heights vary by engine and a font fallback can add fragments.
    region = card.locator('[role=region][aria-label="Table responses"]')
    expect(region).to_have_attribute('tabindex', '0')
    breaks = region.locator('table.gridded th').evaluate_all(r"""headers => {
        if (!headers.length) throw Error('Missing table headers');
        const broken=[];
        for (const th of headers) {
            const words=document.createTreeWalker(th,NodeFilter.SHOW_TEXT);
            while (words.nextNode()) {
                const text=words.currentNode;
                for (const match of text.data.matchAll(/\S+/g)) {
                    const range=document.createRange();
                    range.setStart(text,match.index);
                    range.setEnd(text,match.index+match[0].length);
                    const boxes=[...range.getClientRects()].filter(r=>r.width && r.height);
                    if (Math.max(...boxes.map(b=>b.top)) >= Math.min(...boxes.map(b=>b.bottom)) ||
                        !boxes.length) broken.push(th.textContent);
                }
            }
        }
        return broken;
    }""")
    assert not breaks, ('Table header word split across lines', breaks)
    return region


def respond(card, q, stage, *, trial=False):
    attr = 'data-trial-field' if trial else 'name'
    names = card.locator(f'[{attr}^="qn"]:visible').evaluate_all(
        '(els,attr)=>[...new Set(els.map(el=>el.getAttribute(attr)))]', attr)
    fields = positions(q)
    assert len(names) == len(fields), (q['title'], names)
    answers, _, _ = credits(q, stage)
    order = lettered(card) if q['type'] == 'matching' else []
    keyboard = not trial and q['type'] == 'table' and stage == 'blank'
    if q['type'] == 'table' and stage == 'blank':
        region = readable_headers(card)
        if keyboard:
            region.focus()
            expect(region).to_be_focused()
    seen = set()
    for index, name in enumerate(names):
        controls = card.locator(f'[{attr}="{name}"]:visible')
        box = controls.first
        if q['type'] == 'matching':
            label = box.evaluate('el=>el.nextElementSibling.textContent.trim()')
            index, = [i for i, field in enumerate(fields) if field.label == label]
        assert index not in seen
        seen.add(index)
        field = fields[index]
        value = field.right if answers[index] else field.wrong
        kind = box.evaluate('e=>e.type')
        if kind == 'radio':
            labels = controls.evaluate_all('els=>els.map(el=>el.nextElementSibling.textContent.trim())')
            assert sorted(labels) == sorted(field.options)
            if stage == 'blank':
                expect(card.locator(f'[{attr}="{name}"]:checked')).to_have_count(0)
            elif not controls.nth(labels.index(value)).is_checked():
                controls.nth(labels.index(value)).check()
        elif kind == 'select-one':
            labels = box.locator('option').all_text_contents()[1:]
            assert sorted(order or labels) == sorted(field.options)
            if order:
                assert labels == list('abcd')
                value = labels[order.index(value)]
            if stage == 'blank':
                expect(box).to_have_value('-' if field.label else 'NA')
            elif box.evaluate('e=>e.selectedOptions[0].textContent') != value:
                box.select_option(label=value)
        else:
            assert kind == 'text' and not field.options and controls.count() == 1
            if stage == 'blank':
                expect(box).to_have_value('')
            elif box.input_value() != value:
                box.fill(value)
        if keyboard:
            # Navigate from the actual table region in DOM order. Avoid
            # scrolling fields manually or forcing them into focus.
            card.page.keyboard.press('Tab')
            expect(box).to_be_focused()
            expect(box).to_be_in_viewport(ratio=0.95)


def trial(page, card, q):
    picture(card, q)
    student_content(card.locator('.question'), q)
    status = card.locator('.studio-trial [role=status]')
    for stage in ('blank', 'wrong', 'partial', 'full'):
        respond(card, q, stage, trial=True)
        _, expected, earned = credits(q, stage)
        with action(page, 'trialItem') as result:
            button(card, 'Check trial score').click()
        assert result.value.ok
        actual = result.value.json()['parts']
        assert actual == expected, (q['title'], stage, actual, expected)
        expect(status).to_contain_text(f'Trial score {earned} of {q["points"]} points')
    button(card, 'Reset response').click()
    respond(card, q, 'blank', trial=True)


def publish(teacher, base, route, items):
    teacher.goto(base+'/course/stemstudio.php?'+route)
    api = base+'/course/stemstudio-api.php?'+route+'&action='

    def call(name, data=None):
        headers = {'X-STEM-STUDIO': teacher.locator('#stem-studio').get_attribute('data-token')}
        result = teacher.request.fetch(api+name, method='POST' if data is not None else 'GET',
                                       headers=headers, data=data)
        assert result.ok, (name, result.status)
        return result.json()

    def read():
        expect(teacher.locator('#studio-sync')).to_have_text('Saved', timeout=15000)
        return call('load')['draft']['document']['questions']

    draft = dict(title='Chemistry practice', questions=items)
    assert call('autosave', dict(draft=draft, revision=0))['revision'] == 1
    teacher.reload()
    assert read() == items
    cards = teacher.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(len(items))

    # Change an actual reading. Leaving the old answer blocks checking,
    # while applying the paired keys retains the other field and weights.
    before = items[1]
    dialog = teacher.locator('.studio-book-editor')
    for update in (False, True):
        cards.nth(1).locator('[data-textbook-edit]').click()
        check = dialog.get_by_label('I checked the student picture and description')
        expect(check).to_be_enabled(timeout=45000)
        dialog.locator('[name="mass"]').fill('25')
        offered = dialog.get_by_label('Update these answers with the picture')
        expect(offered).to_be_visible(timeout=15000)
        expect(offered).not_to_be_checked()
        if update:
            offered.check()
        check.check()
        with action(teacher, 'autosave'):
            button(dialog, 'Apply figure and answers' if update else 'Apply figure').click()
        changed = read()[1]
        assert changed['diagram']['bookRecipe']['params'] == dict(instrument='Balance', mass=25, labels=False)
        assert '25' in changed['diagram']['alt']
        if update:
            assert not changed['diagram'].get('bookReview')
            assert [p['number'] for p in changed['parts'][:2]] == ['8.1', '32.4']
            assert changed['parts'][2] == before['parts'][2]
            assert call('trialItem', dict(item=changed, responses={'qn1000': '8.1', 'qn1001': '32.4'}))['parts'] == [
                dict(credit=1, points=1), dict(credit=1, points=2), dict(credit=0, points=1)]
        else:
            assert changed['diagram']['bookReview'] and changed['parts'] == before['parts']
            # Private preview still grades the previous answers. Neither
            # preview nor trial can clear the hold on assigning them.
            assert call('previewItem', dict(item=changed))['check']['scoredParts'] == 3
            pending = call('trialItem', dict(item=changed, responses={'qn1000': '7.92', 'qn1001': '32.4'}))
            assert pending['parts'] == [dict(credit=1, points=1), dict(credit=0, points=2),
                                        dict(credit=0, points=1)]
            assert read()[1] == changed
            checks = call('check', dict(draft=dict(title=draft['title'], questions=[changed])))['checks']
            assert 'textbook' in checks[0]['error'].lower()
            expect(teacher.locator('#studio-filter-review')).to_be_visible()
        with action(teacher, 'autosave'):
            teacher.locator('#studio-undo-draft').click()
        assert read() == items
    teacher.reload()
    with action(teacher, 'check') as response:
        teacher.locator('#studio-check').click()
    checks = response.value.json()['checks']
    assert len(checks) == len(items)
    assert all('error' not in result for result in checks)
    assert sum(result['scoredParts'] for result in checks) == 43
    previews = teacher.locator('#studio-preview article')
    expect(previews).to_have_count(len(items))
    for i, q in enumerate(items):
        assert checks[i]['scoredParts'] == len(credits(q, 'full')[1])
        trial(teacher, previews.nth(i), q)
        print('Trial', i+1, 'blank, wrong, partial, full and reset passed', flush=True)
    assert read() == items
    with action(teacher, 'publish') as published:
        teacher.locator('#studio-publish').click()
    ids = published.value.json()['saved']['document']['published']
    assert len(set(ids)) == len(items)
    teacher.reload()
    expect(teacher.locator('#studio-sync')).to_have_text('Added to assessment')
    assert call('load')['draft']['document']['questions'] == items
    for qid, q in zip(ids, items, strict=True):
        assert call('copyPublished', dict(id=qid))['question'] == q


def student_content(body, q):
    # Remove the actual givens, field markers and point annotations once.
    # These particular 13 questions should then contain no numeric answer,
    # including hidden text. Choices are legitimate visible options.
    note = body.locator('.studio-reference-text')
    if note.count():
        expect(note).to_have_text(q['diagram']['alt'])
    text = body.evaluate("""root => {
        const copy = root.cloneNode(true);
        copy.querySelectorAll('.question-part-points,.studio-paper-part,.studio-answer-pin strong,'+
                              '.studio-reference-actions,.studio-reference-text,.studio-reference-tip')
            .forEach(e=>e.remove());
        copy.querySelectorAll('br').forEach(el=>el.replaceWith(' '));
        return copy.textContent;
    }""")
    text = ' '.join(text.split())
    for prompt in [q['prompt'], *[part['prompt'] for part in q.get('parts', ())]]:
        assert prompt in text, q['title']
        text = text.replace(prompt, '', 1)
    if q['type'] == 'table':
        # Preserve the exact rows, headings and locations of printed givens.
        rows = body.locator('table.gridded tr').evaluate_all(
            'rows=>rows.map(row=>Array.from(row.cells,cell=>cell.textContent.trim()))')
        for original, rendered in zip(q['table']['rows'], rows, strict=True):
            for cell, seen in zip(original, rendered, strict=True):
                if isinstance(cell, str):
                    assert cell == seen, (q['title'], cell)
                    text = text.replace(cell, '', 1)
    text = re.sub(r'Part [1-6]\b', '', text)
    if any(part.get('pin') for part in q.get('parts', ())):
        for i in range(1, 4):
            text = text.replace(str(i)+'.', '', 1)
    assert not re.search('[0-9]', text), q['title']


def print_answer(card, q):
    if q['type'] == 'matching':
        pairs = {f.label:f.right for f in positions(q)}
        order = lettered(card)
        assert sorted(order) == sorted(pairs.values())
        labels = card.locator('.match li label').all_text_contents()
        assert sorted(labels) == sorted(pairs)
        return ' '.join('abcd'[order.index(pairs[label])] for label in labels)
    groups = iter(card.locator('[role=radiogroup]').all())
    lines = []
    for i, field in enumerate(positions(q), 1):
        text = field.right
        if field.options:
            order = next(groups).locator('label').all_text_contents()
            assert sorted(order) == sorted(field.options)
            text = 'ABCD'[order.index(text)]+': '+text
        lines.append(f'Part {i}. {text}')
    assert next(groups, None) is None
    return '\n'.join(lines)


def print_checks(teacher, items):
    teacher.locator('[data-tab="worksheet"]').click()
    with action(teacher, 'worksheetSource'):
        teacher.locator('#studio-load-sheet').click()
    teacher.locator('.studio-worksheet-exports summary').click()
    with teacher.expect_download(timeout=30000) as downloaded:
        teacher.locator('#studio-download').click()
    data = downloaded.value.path().read_bytes()
    sheet = json.loads(data)['worksheet']
    assert not PRIVATE.search(data.decode())
    with action(teacher, 'openWorksheet') as opened:
        teacher.locator('#studio-import').set_input_files(
            dict(name='chemistry.worksheet.json', mimeType='application/json', buffer=data))
    assert opened.value.json()['worksheet'] == sheet
    student_text = []
    for copy in ('print', 'key'):
        with teacher.expect_popup() as opened:
            teacher.locator('#studio-'+copy).click()
        paper = opened.value
        try:
            paper.emulate_media(media='print')
            cards = paper.locator('.worksheet-question')
            expect(cards).to_have_count(len(items))
            expect(paper.locator('select, textarea, input')).to_have_count(0)
            paper.wait_for_load_state()
            assert not PRIVATE.search(paper.content())
            for i, (q, source) in enumerate(zip(items, sheet['questions'], strict=True)):
                card = cards.nth(i)
                body = card.locator('.question')
                img = body.locator('img')
                expect(img).to_have_attribute('alt', q['diagram']['alt'])
                assert img.evaluate('async e=>{await e.decode();return e.naturalWidth>300}')
                expected = print_answer(body, q)
                assert source['key'] == expected, (i, source['key'], expected)
                weights = [p['points'] for p in credits(q, 'full')[1]]
                assert source['points'] == q['points']
                assert source['parts'] == (weights if len(weights)>1 else [])
                student_content(body, q)
                text = body.inner_text()
                assert q['prompt'] in text
                assert len(re.findall(r'_{4,}', text)) == sum(not p.options or bool(p.label) for p in positions(q))
                if q['type'] == 'table':
                    expect(body.locator('.studio-paper-part')).to_have_text([f'{i}.' for i in range(1,7)])
                answer = card.locator('.worksheet-answer')
                if copy == 'print':
                    expect(answer).to_have_count(0)
                    assert ' '.join(expected.split()) not in ' '.join(card.inner_text().split())
                    student_text.append(text)
                else:
                    assert student_text[i] == text
                    expect(answer).to_have_text(expected)
        finally:
            paper.close()


def student_attempt(page, base, route, items):
    page.bring_to_front()
    page.goto(base+'/assess2/?'+route)
    with page.expect_response(lambda r:'startassess.php' in r.url) as response:
        page.get_by_role('button', name=re.compile('^Start')).first.click()
    public_response(response.value, True)
    for i, q in enumerate(items):
        if i:
            page.get_by_role('link', name=re.compile('Next question', re.I)).first.click()
        card = page.locator(f'.question.qscope{i+1}:visible')
        picture(card, q)
        student_picture_controls(card, q)
        student_content(card, q)
        expect(card).to_contain_text(q['prompt'])
        for p in q.get('parts', []):
            expect(card).to_contain_text(p['prompt'])
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'), q['title']
        did = q['diagram']['id']
        file = page.request.get(base+'/img/studio/'+did+'.png', max_redirects=0)
        assert file.ok and sha256(file.body()).digest() == sha256((ROOT/'img/studio'/(did+'.png')).read_bytes()).digest()
        respond(card, q, 'blank')
        for stage in ('wrong', 'partial', 'full'):
            respond(card, q, stage)
            earned = credits(q, stage)[2]
            with page.expect_response(lambda r:'scorequestion.php' in r.url) as scored:
                page.get_by_role('button', name='Submit Question').click()
            public_response(scored.value, stage != 'full')
            pattern = rf'Score on last try: \u2068?{earned}\u2069? of \u2068?{q["points"]}\u2069?'
            expect(page.locator('.scoreresult:visible').first).to_contain_text(re.compile(pattern))
        print('Student', i+1, 'wrong, partial, full', q['points'], flush=True)
    assert not page.evaluate("performance.getEntriesByType('resource').some(e=>e.name.includes('.wasm'))")


def exercise(browser, base, seed, width):
    route = 'cid={cid}&aid={aid}'.format(**seed)
    errors = []
    teacher, student = [login(browser, base, seed['users'][role], width, errors, touch=width<500)
                        for role in ('teacher', 'student')]
    for page in (teacher, student):
        page.set_default_timeout(20000)
    items = questions()
    publish(teacher, base, route, items)
    print_checks(teacher, items)
    print('Printed student and key copies verified against all 46 positions', flush=True)
    student_attempt(student, base, route, items)
    teacher.goto(base+'/assess2/gbviewassess.php?'+route+'&uid='+str(seed['users']['student'][2]))
    for message in ('Score in Gradebook: 50/50', 'Score on this attempt: 50/50'):
        expect(teacher.locator('body')).to_contain_text(message)
    assert not errors, errors
    print(browser.browser_type.name, width, '13 original starters, 46 positions, 43 native parts, gradebook 50/50 passed')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium','firefox','webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=1180)
    args = parser.parse_args()
    with classroom(args.image) as (base, seed), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        try:
            exercise(browser, base, seed, args.width)
        finally:
            browser.close()


if __name__ == '__main__':
    try:
        main()
    except PlaywrightError as error:
        raise RuntimeError(str(error).split('Call log:',1)[0].strip()) from None
