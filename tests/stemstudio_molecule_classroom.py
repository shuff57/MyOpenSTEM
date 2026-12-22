"""Publish, resume and grade three molecular geometry questions in a disposable class.

Use the NAS test image and credentials created by stemstudio_player.py.
This does not read or mutate a live assignment.
"""
import argparse
import re

from playwright.sync_api import expect, sync_playwright

from figuremolecule_native_browser import action, atom, field, scene_point
from stemstudio_player import classroom, login
from stemstudio_sketch_classroom import publish


DRAFT = dict(title='Predict molecular geometry', questions=[
    dict(type='figuremolecule', title='Ammonia', points=30, molecule='NH3',
         prompt='Classify the molecule and enter the angle between two bonds.',
         showLonePairs=False, partial=True,
         criteria=[dict(check='shape', weight=2), dict(check='geometry', weight=1),
                   dict(check='lone', weight=1), dict(check='angle', weight=2, tolerance=1)]),
    dict(type='figuremolecule', title='Phosphorus pentachloride', points=3, molecule='PCl5',
         prompt='Choose two atoms whose bonds meet at the requested angle.',
         showLonePairs=False, partial=False, criteria=[dict(check='pair', weight=2, target=120)]),
    dict(type='figuremolecule', title='Water', points=2, molecule='H2O',
         prompt='Count the central lone pairs and predict the bond angle.',
         showLonePairs=True, partial=False,
         criteria=[dict(check='lone', weight=1), dict(check='angle', weight=1, tolerance=.1)])
])


def exercise(browser, base, seed, width):
    mobile = width == 320
    errors = []
    route = 'cid={cid}&aid={aid}'.format(**seed)
    teacher = login(browser, base, seed['users']['teacher'], width, errors)
    publish(teacher, base, route, DRAFT)
    page = login(browser, base, seed['users']['student'], width, errors, touch=mobile)
    gradebook = base + '/assess2/gbviewassess.php?' + route + '&uid=' + str(seed['users']['student'][2])
    page.set_default_timeout(10000)
    page.goto(base + '/assess2/?' + route)
    start = page.get_by_role('button', name=re.compile('^(Start|Resume|Continue)$')).first
    question = page.locator('.question:visible').first
    board = question.locator('.fmolecule:visible')
    code = question.locator('input[id^="qn"]')
    angle = field(board, 'Angle in degrees')
    lone = field(board, 'Lone pairs on the central atom')
    shape = field(board, 'Molecular shape')
    geometry = field(board, 'Electron geometry')

    def ready():
        expect(board).to_have_count(1)
        expect(board.locator('.fm-stage')).to_be_visible()
        expect(code).to_have_count(1)
        assert board.evaluate('e => e.scrollWidth<=e.clientWidth+1')
        assert question.evaluate('e => e.scrollWidth<=e.clientWidth+1')

    def press(control):
        if mobile:
            control.evaluate("el=>el.scrollIntoView({block:'center',behavior:'instant'})")
            expect(control).to_be_in_viewport(ratio=.95)
            control.tap()
        else:
            control.press('Enter')

    def resume(n, answer):
        page.reload()
        start.click()
        if n > 1:
            page.locator('#qnav').click()
            page.locator('#qnav_wrap').get_by_role('menuitem').nth(n-1).click()
        ready()
        expect(code).to_have_value(answer)
        print('Restored', n, answer)

    def submit(earned, total):
        with page.expect_response(lambda r: 'scorequestion.php' in r.url) as scored:
            page.get_by_role('button', name='Submit Question').click()
        assert scored.value.ok
        private = re.compile(r'"(?:criteria|weights|tolerance|figuremoleculecredit)"|\$moleculerules\b')
        assert not private.search(scored.value.text()), 'Scoring rules leaked into learner response'
        result = re.compile(rf'Score on last try: \u2068?{earned}\u2069? of \u2068?{total}\u2069?')
        expect(page.locator('.scoreresult:visible').first).to_contain_text(result)
        print('Score', earned, '/', total)

    def onward():
        page.get_by_role('link', name=re.compile('Next question', re.I)).first.click()
        ready()

    start.click()
    ready()
    expect(board.locator('.fm-lone')).to_have_count(0)
    expect(question).not_to_contain_text('107°')
    stage = board.locator('.fm-stage')
    before = stage.locator('svg').inner_html()
    stage.press('ArrowRight')
    assert stage.locator('svg').inner_html() != before
    expect(code).to_have_value('')
    press(action(board, 'Best view'))
    if mobile:
        page.touchscreen.tap(*scene_point(board, 1))
    else:
        stage.press('1')
    expect(code).to_have_value('-,-,-,1,-,-')
    shape.select_option('4')
    resume(1, '4,-,-,1,-,-')
    expect(shape).to_have_value('4')
    expect(atom(board, 1)).to_have_attribute('aria-pressed', 'true')
    geometry.select_option('1')
    lone.select_option('0')
    press(atom(board, 2))
    angle.fill('90')
    angle.blur()
    submit(10, 30)
    geometry.select_option('3')
    lone.select_option('1')
    angle.fill('108')
    angle.blur()
    press(action(board, 'Undo answer'))
    expect(angle).to_have_value('90')
    press(action(board, 'Redo answer'))
    resume(1, '4,3,1,1,2,108')
    expect(angle).to_have_value('108')
    submit(30, 30)
    onward()
    expect(angle).to_have_count(0)
    expect(shape).to_have_count(0)
    expect(board).to_contain_text('120°')
    press(atom(board, 4))
    press(atom(board, 5))
    submit(0, 3)
    press(action(board, 'Clear answer'))
    press(atom(board, 3))
    press(atom(board, 2))
    resume(2, '-,-,-,3,2,-')
    submit(3, 3)
    onward()
    expect(board.locator('.fm-lone')).to_have_count(2)
    expect(board).not_to_contain_text('104.5°')
    lone.select_option('2')
    press(atom(board, 2))
    press(atom(board, 1))
    angle.fill('104.601')
    angle.blur()
    submit(0, 2)
    angle.fill('104.600')
    angle.blur()
    resume(3, '-,-,2,2,1,104.600')
    submit(2, 2)
    expect(page.locator('body')).to_contain_text(re.compile(r'Score: \u2068?35\u2069?/\u2068?35'))
    teacher.goto(gradebook)
    expect(teacher.locator('body')).to_contain_text('Score in Gradebook: 35/35')
    expect(teacher.locator('body')).to_contain_text('Score on this attempt: 35/35')
    assert not errors, errors
    print('3 molecules, 4 reloads, 6 scored responses, gradebook 35/35')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', default='chromium', choices=['chromium','webkit','firefox'])
    parser.add_argument('--width', type=int, default=1180)
    args = parser.parse_args()
    with classroom(args.image) as (base, seed), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        try:
            exercise(browser, base, seed, args.width)
        finally:
            browser.close()


if __name__ == '__main__':
    main()
