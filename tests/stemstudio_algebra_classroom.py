"""Signed-in, offline V2 algebra flow. Run with --image, --browser and --width."""
import argparse
import re

from playwright.sync_api import expect, sync_playwright

from stemstudio_player import SUBMIT, classroom, login
from stemstudio_vector_classroom import action, button
from stemstudio_classroom_helpers import public_response

DIRECTION = 'Solve the following equations (answers as fractions or decimals).\n'
CASES = [
    (dict(type='number', number='2.25', prompt=DIRECTION+'4z - 7 = 2'),
     '2.2500000000000001', '9/4'),
    (dict(type='number', number='-0.375', prompt=DIRECTION+r'\(0 = (8t+3)/(5)\)'),
     '3/8', '-0.375'),
    (dict(type='number', number='29', prompt='Evaluate each function.\ng(t) = 2t^2 - 3; find g(-4)'),
     '29.001', '29'),
    (dict(type='numfunc', expression='5x-3', variables='x',
          prompt='Simplify: 3x+2x-3. Use integer coefficients and powers.'),
     '3x+2x-3', '-3+5X'),
    (dict(type='numfunc', expression='0', variables='x',
          prompt='Combine like terms: 3x-3x. Use integer coefficients and powers.'),
     '3x-3x', '0'),
]


def author(page, base, route):
    opened = page.goto(base+'/course/stemstudio.php?'+route)
    assert opened.ok and page.locator('#stem-studio').count(), (opened.status, page.title(), page.url.split('?')[0])
    api = base+'/course/stemstudio-api.php?'+route+'&action='

    def call(name, data=None):
        headers = {'X-STEM-STUDIO': page.locator('#stem-studio').get_attribute('data-token')}
        result = page.request.fetch(api+name, method='POST' if data is not None else 'GET',
                                    headers=headers, data=data)
        assert result.ok, (name, result.status)
        return result.json()

    items = [dict(q, worksheetImport=True, points=2, title=f'Private algebra {i}')
             for i, (q, _, _) in enumerate(CASES)]
    draft = dict(title='Algebra review', questions=items)
    assert call('autosave', dict(draft=draft, revision=0))['revision'] == 1
    page.reload()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    saved = call('load')['draft']['document']['questions']
    assert len(saved) == len(CASES)
    for i, item in enumerate(saved):
        assert item.get('verified') and not item.get('approved'), (i, item.get('sourceWarning'))
    with action(page, 'check') as checked:
        page.locator('#studio-check').click()
    assert all(c.get('scoredParts') == 1 for c in checked.value.json()['checks'])
    previews = page.locator('#studio-preview article')
    expect(previews).to_have_count(len(CASES))
    for i, (_, wrong, right) in enumerate(CASES):
        card = previews.nth(i)
        expect(card.locator('.question button[id^=pbtn]')).to_have_count(0)
        field = card.locator('[data-trial-field="qn0"]')
        for text, credit in [('', 0), (wrong, 0), (right, 1)]:
            field.fill(text)
            with action(page, 'trialItem') as score:
                button(card, 'Check trial score').click()
            assert score.value.json()['parts'] == [dict(credit=credit, points=2)], (i, text)
        button(card, 'Reset response').click()
        expect(field).to_have_value('')
    assert call('load')['draft']['document']['questions'] == saved
    # Imported answers need the teacher's approval, then a fresh check, before
    # they can be published.
    expect(page.locator('#studio-publish')).to_be_disabled()
    for box in page.get_by_label('I checked the source, response type and answer').all():
        with action(page, 'autosave'):
            box.check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    with action(page, 'check'):
        page.locator('#studio-check').click()
    with action(page, 'publish') as published:
        page.locator('#studio-publish').click()
    ids = published.value.json()['saved']['document']['published']
    assert len(set(ids)) == len(CASES)
    for i, qid in enumerate(ids):
        copied = call('copyPublished', dict(id=qid))['question']
        assert all(copied[key] == value for key, value in CASES[i][0].items())
        assert not copied.get('approved')
    print('Automatic checks, teacher scores, assignment and editable copies passed.', flush=True)
    page.locator('[data-tab="worksheet"]').click()
    with action(page, 'worksheetSource'):
        page.locator('#studio-load-sheet').click()
    page.locator('.studio-worksheet-exports summary').click()
    for version in ('print', 'key'):
        with page.expect_popup() as opened:
            page.locator('#studio-'+version).click()
        paper = opened.value
        try:
            paper.emulate_media(media='print')
            cards = paper.locator('.worksheet-question')
            expect(cards).to_have_count(len(CASES))
            expect(paper.locator('input, textarea, select')).to_have_count(0)
            expect(paper.locator('.worksheet-answer')).to_have_count(len(CASES) if version == 'key' else 0)
            assert 'Private algebra' not in paper.locator('body').inner_text()
            for i, (q, _, _) in enumerate(CASES[:3]):
                assert (q['number'] in cards.nth(i).text_content()) == (version == 'key')
        finally:
            paper.close()
    print('Student and teacher paper copies passed.', flush=True)


def check_mobile_submit(page, math):
    # Check before tapping. Playwright can scroll a covered button into view.
    page.wait_for_function("""field => {
        const keyboard = document.querySelector('#mqeditor.fixedbottom');
        const submit = field.closest('.questionwrap').querySelector('.submitbtnwrap > button');
        if (!keyboard || !submit || !field.contains(document.activeElement)) return false;
        const menu = keyboard.getBoundingClientRect();
        const box = field.getBoundingClientRect();
        const action = submit.getBoundingClientRect();
        return menu.height && box.top >= 0 && box.bottom <= menu.top &&
            action.top >= 0 && action.bottom <= menu.top &&
            submit.contains(document.elementFromPoint(action.left + action.width/2, action.top + action.height/2));
    }""", arg=math.element_handle())


def student(page, teacher, base, route, uid):
    page.bring_to_front()
    page.goto(base+'/assess2/?'+route)
    with page.expect_response(lambda r: 'startassess.php' in r.url) as started:
        page.get_by_role('button', name=re.compile('^Start')).first.click()
    public_response(started.value, True)
    assert 'Private algebra' not in started.value.text()
    for i, (q, wrong, right) in enumerate(CASES):
        if i:
            page.get_by_role('link', name=re.compile('Next question', re.I)).first.click()
        card = page.locator(f'.question.qscope{i+1}:visible')
        expect(card).to_contain_text(q['prompt'].splitlines()[0])
        if i < 2:
            expect(card).to_contain_text('Do not round.')
        if q['type'] == 'numfunc':
            expect(card).to_contain_text('Omit zero terms')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        for value, points in [(wrong, 0), (right, 2)]:
            math = card.locator('.mq-editable-field:visible')
            mobile = i == 0 and page.viewport_size['width'] < 500
            if math.count():
                math.click()
                if mobile:
                    check_mobile_submit(page, math)
                page.keyboard.press('Control+a')
                page.keyboard.type(value)
                if mobile:
                    check_mobile_submit(page, math)
                elif i == 0 and page.viewport_size['width'] >= 1000:
                    # A mouse user can submit without first tabbing away.
                    palette = page.locator('#mqeditor')
                    expect(palette).to_be_visible()
                    submit = page.get_by_role('button', name=SUBMIT)
                    if points == 0:
                        size = page.viewport_size
                        for width in (650, 320, size['width']):
                            page.set_viewport_size(dict(size, width=width))
                            page.wait_for_function("""() => {
                                const menu=document.querySelector('#mqeditor').getBoundingClientRect();
                                const action=document.querySelector('.questionwrap .submitbtnwrap button').getBoundingClientRect();
                                return menu.width && action.width && menu.left>=0 && menu.right<=innerWidth
                                    && (menu.left>=action.right || menu.right<=action.left ||
                                        menu.bottom<=action.top || menu.top>=action.bottom);
                            }""")
                            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
                    rect, menu = submit.bounding_box(), palette.bounding_box()
                    assert (rect['x']+rect['width'] <= menu['x'] or menu['x']+menu['width'] <= rect['x']
                            or rect['y']+rect['height'] <= menu['y'] or menu['y']+menu['height'] <= rect['y'])
                else:
                    page.keyboard.press('Tab')
            else:
                card.locator('input[name]:visible').fill(value)
            with page.expect_response(lambda r: 'scorequestion.php' in r.url) as result:
                submit = page.get_by_role('button', name=SUBMIT)
                if mobile:
                    submit.tap()
                else:
                    submit.click()
            public_response(result.value, points == 0)
            assert 'Private algebra' not in result.value.text()
            expected = re.compile(rf'Score on last try: \u2068?{points}\u2069? of \u2068?2')
            expect(page.locator('.scoreresult:visible').first).to_contain_text(expected)
        print('Student attempts passed', i+1, flush=True)
    teacher.goto(base+'/assess2/gbviewassess.php?'+route+'&uid='+str(uid))
    for label in ('Score in Gradebook', 'Score on this attempt'):
        expect(teacher.locator('body')).to_contain_text(f'{label}: 10/10')


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium', 'firefox', 'webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=1180)
    args = parser.parse_args()
    with classroom(args.image) as (base, seed), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        errors = []
        try:
            route = 'cid={cid}&aid={aid}'.format(**seed)
            teacher, learner = [login(browser, base, seed['users'][role], args.width, errors, touch=args.width < 500)
                                for role in ('teacher', 'student')]
            for page in (teacher, learner):
                page.set_default_timeout(15000)
            author(teacher, base, route)
            student(learner, teacher, base, route, seed['users']['student'][2])
            assert not errors, errors
        finally:
            browser.close()
    print(args.browser, args.width, 'five exact and form-checked questions, gradebook 10/10 passed')


if __name__ == '__main__':
    main()
