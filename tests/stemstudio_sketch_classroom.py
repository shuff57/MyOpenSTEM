"""Publish sketches, collect work, then hold, release and hide grades through the real UI.

Run like stemstudio_player.py with a disposable NAS image. No live site used.
"""
import argparse
import json
import re

from playwright.sync_api import expect, sync_playwright

from stemstudio_player import classroom, login
from stemstudio_sketch_browser import board, button, enter

DRAFT = {"title": "Studio practice", "questions": [
    {"type": "essay", "title": "Outline", "prompt": "Sketch an outline.", "points": 2,
     "sketch": {"mode": "freehand"}, "rubric": "Private outline criterion | 2"},
    {"type": "multipart", "title": "Coordinates", "prompt": "Draw and count.", "points": 4,
     "parts": [
         {"type": "essay", "prompt": "Draw a line.", "points": 3, "rubric": "Private line criterion | 3",
          "sketch": {"mode": "line", "xmin": -4, "xmax": 4, "ymin": -4, "ymax": 4}},
         {"type": "number", "prompt": "Count.", "number": "2", "points": 1}]}
]}


def configure(page, url, policy):
    page.goto(url)
    # An existing assignment keeps these under "More options".
    rest = page.locator('details.stem-assessment-rest')
    if rest.get_attribute('open') is None:
        rest.locator('> summary').click()
    page.get_by_role('button', name='Expand All', exact=True).first.click()
    for key, value in [('subtype', 'by_assessment'), ('displaymethod', 'full')]:
        page.locator('#' + key).select_option(value)
    page.locator('#defattempts').fill('1')
    for key, value in [('showscores', policy), ('viewingb', 'after_take'),
                       ('scoresingb', 'manual'), ('showwork', '2'), ('showworkonebox', '0')]:
        page.locator('#' + key).select_option(value)
    expect(page.locator('#showworkonebox')).to_have_accessible_name('Work entry format:')
    with page.expect_response(lambda r: 'addassessment2.php' in r.url and r.request.method == 'POST') as saved:
        page.get_by_role('button', name='Save changes', exact=True).first.click()
    assert saved.value.status in (200, 302, 303), saved.value.status
    page.wait_for_load_state()
    page.goto(url)
    for key, value in [('showscores', policy), ('scoresingb', 'manual'), ('showwork', '2')]:
        expect(page.locator('#' + key)).to_have_value(value)
    print('Settings saved and restored')


def publish(page, base, route, draft=DRAFT):
    page.goto(base + '/course/stemstudio.php?' + route)
    token = page.locator('#stem-studio').get_attribute('data-token')
    saved = page.request.post(base + '/course/stemstudio-api.php?' + route + '&action=autosave',
                              headers={'X-STEM-STUDIO': token}, data={'draft': draft, 'revision': 0})
    assert saved.ok and saved.json()['revision'] == 1
    page.reload()
    with page.expect_response(lambda r: 'action=check' in r.url) as response:
        page.locator('#studio-check').click()
    checks = response.value.json()['checks']
    assert len(checks) == len(draft['questions']) and all('error' not in check for check in checks), [c.get('error') for c in checks]
    with page.expect_response(lambda r: 'action=publish' in r.url) as response:
        page.locator('#studio-publish').click()
    assert len(set(response.value.json()['saved']['document']['published'])) == len(draft['questions'])
    print(len(checks), 'draft questions published')


def submit(page, url, policy):
    page.goto(url)
    button(page, 'Start').first.click()
    expect(board(page, 1)).to_be_visible()
    page.locator('#qn2001').fill('2')
    enter(board(page), '(0,0),(10,10)', 'Add stroke')
    enter(board(page, 1), '(-1,2),(3,-2)', 'Add line')
    submitted = page.locator('input[data-studio-sketch]').evaluate_all('els => els.map(el => el.value)')
    assert len(submitted) == 2 and all(submitted)
    with page.expect_response(lambda r: 'scorequestion.php' in r.url) as scored:
        button(page, 'Turn in').first.click()
        dialog = page.get_by_role('alertdialog')
        expect(dialog).to_contain_text(re.compile(r'Turn in \u2068?Studio practice\u2069?\?'))
        expect(dialog).not_to_contain_text('No answer yet')
        button(dialog, 'Turn in').click()
    result = scored.value.json()
    assert result['score'] == (1 if policy == 'total' else None)
    assert not any('score' in q for q in result['questions'])
    assert 'Private ' not in json.dumps(result)
    print('Submitted drawings and correct number')
    page.wait_for_url('**#/showwork')
    for i in (0, 1):
        frame = page.locator(f'#sw{i}_ifr')
        expect(frame).to_be_visible()
        body = frame.content_frame.locator('body')
        label = re.compile(rf'^Work for question \u2068?{i+1}\u2069?$')
        expect(frame).to_have_accessible_name(label)
        expect(frame).to_have_attribute('title', label)
        expect(body).to_have_role('textbox')
        expect(body).to_have_accessible_name(label)
        expect(body).to_have_attribute('aria-multiline', 'true')
        body.fill('Supporting explanation ' + str(i+1))
        body.blur()
    button(page, 'Save Work and Continue').first.click()
    page.wait_for_url('**#/summary')
    print('Show work saved')
    return submitted


def check_student(page, url, gradebook, policy, released, submitted):
    page.goto('about:blank')
    with page.expect_response(lambda r: 'getscores.php' in r.url) as response:
        page.goto(url + '#/summary')
    data = response.value.json()
    assert 'Private ' not in json.dumps(data)
    expected = (5 if released else 1) if policy == 'total' else None
    assert data['score'] == expected
    card = page.locator('.summary-score-total')
    if expected is None:
        expect(card).to_contain_text('Your work is turned in.')
        assert '%' not in card.inner_text()
    else:
        expect(card).to_contain_text(f'{100 * expected / 6:.1f}%')
    with page.expect_response(lambda r: 'gbloadassess.php' in r.url) as response:
        page.goto(gradebook)
    gb = response.value.json()
    assert 'Private ' not in json.dumps(gb)
    for i in (1, 2):
        assert (f'Drawing feedback {i}' in json.dumps(gb)) == released
    if not released:
        assert 'Drawing feedback' not in json.dumps(data)
        assert 'scoreoverride' not in json.dumps(gb)
        assert not data.get('scored_attempt')
        assert all(t.get('score') == expected for t in data['prev_attempts'])
    expect(page.get_by_text('Score in Gradebook:', exact=False).first).to_contain_text(
        '5/6' if released else 'Grade is currently hidden by the teacher')
    inspect_ink(page, False, submitted)
    print('Student checked', policy, 'released' if released else 'held')


def inspect_ink(page, teacher, submitted):
    originals = page.locator('.question input[data-studio-sketch]')
    expect(originals).to_have_count(2)
    expect(page.locator('.question .studio-sketch-board')).to_have_count(2)
    buttons = page.get_by_role('button', name=re.compile(r'^Try a copy'))
    expect(buttons).to_have_count(2 if teacher else 0)
    for i, (kind, noun) in enumerate([('freehand', 'stroke'), ('line', 'line')]):
        field = originals.nth(i)
        expect(field).to_have_value(submitted[i])
        expect(field).to_have_attribute('data-studio-sketch', kind)
        assert field.evaluate('field => field.readOnly')
        original = page.locator('.question .studio-sketch-board').nth(i)
        expect(original.get_by_role('button')).to_have_count(0)
        expect(original.locator('svg')).to_have_accessible_name(re.compile('1 ' + noun + r'\.'))
        ink = original.locator('svg g[stroke="#1756a5"]')
        geometry = ink.inner_html()
        assert 'polyline' in geometry
        if not teacher:
            continue
        trigger = buttons.nth(i)
        expect(trigger).to_have_accessible_name(re.compile(rf'^Try a copy .*{i+1}'))
        trigger.press('Enter')
        copy = page.get_by_role('dialog', name=re.compile(r'^Drawing copy'))
        expect(copy).to_be_visible()
        expect(copy).to_have_accessible_description(re.compile('Closing discards your edits'))
        assert copy.evaluate('d => d.scrollWidth <= d.clientWidth + 1')
        scratch = copy.locator('input[data-studio-sketch]')
        expect(scratch).to_have_value(submitted[i])
        assert scratch.evaluate('el => !el.name && !el.id && !el.readOnly && !el.disabled')
        button(copy, 'Clear').click()
        expect(scratch).to_have_value('')
        expect(field).to_have_value(submitted[i])
        assert ink.inner_html() == geometry
        enter(board(copy), '(0,0),(1,1)', 'Add ' + noun)
        assert scratch.input_value() and scratch.input_value() != submitted[i]
        button(copy, 'Restore submitted drawing').click()
        expect(scratch).to_have_value(submitted[i])
        expect(button(copy, 'Undo')).to_be_disabled()
        button(copy, 'Clear').click()
        if i:
            button(copy, 'Close').click()
        else:
            page.keyboard.press('Escape')
        expect(copy).not_to_be_visible()
        expect(trigger).to_be_focused()
        expect(page.locator('dialog [data-studio-sketch]')).to_have_count(0)
        expect(field).to_have_value(submitted[i])
        assert ink.inner_html() == geometry
        trigger.click()
        expect(scratch).to_have_value(submitted[i])
        button(copy, 'Close').click()
        expect(page.locator('dialog [data-studio-sketch]')).to_have_count(0)


def mark(page, url, submitted):
    page.goto(url)
    expect(page.locator('body')).to_contain_text('Score in Gradebook: 1/6')
    inspect_ink(page, True, submitted)
    fields = page.locator('.scoredetails input[type=text]')
    expect(fields).to_have_count(3)
    for i, (question, part) in enumerate([(1, None), (2, 1), (2, 2)]):
        label = rf'^Score Question \u2068?{question}\u2069?'
        if part is not None:
            label += rf' Part \u2068?{part}\u2069?'
        expect(fields.nth(i)).to_have_accessible_name(re.compile(label + '$'))
    expect(fields.nth(2)).to_have_value('1')
    fields.first.fill('1')
    fields.nth(1).fill('3')
    for n in (1, 2):
        # Ungraded written work opens with its feedback box already showing.
        field = page.locator(f'#fb{n-1}')
        expect(field).to_be_visible()
        field.focus()
        expect(field).to_be_focused()
        expect(field).to_have_role('textbox')
        expect(field).to_have_accessible_name(re.compile(rf'^Feedback Question \u2068?{n}\u2069?$'))
        page.keyboard.type(f'Drawing feedback {n}')
        expect(field).to_have_text(f'Drawing feedback {n}')
        field.blur()
    expect(page.get_by_role('checkbox', name='Release grade to student on Save')).not_to_be_checked()
    with page.expect_response(lambda r: 'gbsave.php' in r.url) as response:
        button(page, 'Save changes').click()
    assert response.value.ok
    expect(page.locator('.gb-saved')).to_contain_text(re.compile(r'Score in gradebook: \u2068?5/6\b'))
    page.goto(url)
    expect(page.locator('body')).to_contain_text('Score in Gradebook: 5/6')
    for i in (1, 2):
        button(page, 'View Work').first.click()
        expect(page.get_by_text('Supporting explanation ' + str(i), exact=False).first).to_be_visible()
    print('Teacher awarded drawing points, held grade')


def run(browser, base, seed, width, policy):
    route = 'cid={cid}&aid={aid}'.format(**seed)
    url = base + '/assess2/?' + route
    gb = base + '/assess2/gbviewassess.php?' + route + '&uid=' + str(seed['users']['student'][2])
    errors = []
    teacher = login(browser, base, seed['users']['teacher'], width, errors)
    student = login(browser, base, seed['users']['student'], width, errors)
    def on_dialog(dialog):
        if dialog.type == 'beforeunload':
            dialog.accept()
        else:
            errors.append(dialog.type)
            dialog.dismiss()

    for pg in (teacher, student):
        pg.set_default_timeout(15000)
        pg.on('dialog', on_dialog)
    try:
        configure(teacher, base + '/course/addassessment2.php?cid={cid}&id={aid}'.format(**seed), policy)
        publish(teacher, base, route)
        submitted = submit(student, url, policy)
        mark(teacher, gb, submitted)
        check_student(student, url, gb, policy, False, submitted)
        for label, released in [('Release grade', True), ('Un-Release grade', False)]:
            with teacher.expect_response(lambda r: 'gbsave.php' in r.url) as saved:
                button(teacher, label).click()
            assert saved.value.ok
            check_student(student, url, gb, policy, released, submitted)
        assert not errors, errors
    except Exception:
        if errors:
            print('Page errors', errors)
        raise


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium', 'firefox', 'webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=1180)
    parser.add_argument('--policy', choices=['none', 'total'], default='total')
    args = parser.parse_args()
    with classroom(args.image) as (base, seed), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        try:
            run(browser, base, seed, args.width, args.policy)
            print(args.browser, args.width, args.policy, 'graded, released and hidden again')
        finally:
            browser.close()


if __name__ == '__main__':
    main()
