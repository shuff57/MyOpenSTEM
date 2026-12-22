"""Publish and score real Studio plots using a disposable classroom, as in stemstudio_player.py."""
import argparse
import re
from playwright.sync_api import expect, sync_playwright

from stemstudio_player import classroom, login
from stemstudio_sketch_classroom import publish

DRAFT = dict(title='Flight paths', questions=[
    dict(type='plot', plotMode='dot', points=2, prompt='Mark the two observation posts at (−9, 8) and (9, −8).',
         coordinates='-9,8;9,-8'),
    dict(type='plot', plotMode='vector', points=3, prompt='Draw an arrow from (1, 2) to (3, 4).',
         coordinates='1,2,3,4'),
    dict(type='plot', plotMode='line', points=2, prompt='Draw the straight line through (−9, 8) and (9, −8).',
         coordinates='-9,8,9,-8'),
    dict(type='plot', plotMode='lineseg', points=1, prompt='Join (1, 2) and (3, 4) with a segment.',
         coordinates='1,2,3,4'),
    dict(type='plot', plotMode='dot', points=8, prompt='Mark the landmarks at (−2, 3) and (6, −5).',
         coordinates='-2,3;6,-5', plotGrading=dict(scoring='mark', tolerance=.25, weights=[3,1])),
    dict(type='plot', plotMode='line', points=2, prompt='Draw the line y = 2x.',
         coordinates='0,0,1,2', plotGrading=dict(scoring='all', tolerance=0))
])


def exercise(browser, base, seed, width):
    mobile = width == 320
    errors = []
    route = 'cid={cid}&aid={aid}'.format(**seed)
    teacher = login(browser, base, seed['users']['teacher'], width, errors)
    publish(teacher, base, route, DRAFT)
    page = login(browser, base, seed['users']['student'], width, errors, touch=mobile)
    page.set_default_timeout(10000)
    page.goto(base+'/assess2/?'+route)
    gradebook = base+'/assess2/gbviewassess.php?'+route+'&uid='+str(seed['users']['student'][2])
    start = page.get_by_role('button', name=re.compile('^(Start|Resume|Continue)$')).first
    surface = page.locator('.question:visible .studio-plot-board').first
    field = surface.locator('.a11ydrawpts:visible').first

    def action(name):
        b = surface.get_by_role('button', name=name, exact=True)
        if mobile:
            b.tap()
        else:
            b.press('Enter')

    def reload_at(n):
        page.reload()
        start.click()
        if n > 1:
            page.locator('#qnav').click()
            page.locator('#qnav_wrap').get_by_role('menuitem').nth(n-1).click()

    def mark(x, y):
        canvas = surface.locator('canvas[id^=canvas]')
        canvas.scroll_into_view_if_needed()
        page.wait_for_function('''() => [...document.querySelectorAll('.studio-plot-view')].some(v=>
            v.offsetWidth && Math.abs(v.getBoundingClientRect().width -
            v.querySelector('canvas').getBoundingClientRect().width)<1)''')
        size = canvas.bounding_box()
        assert size['x'] >= 0 and size['x']+size['width'] <= width+1, size
        assert surface.evaluate("e=>{const r=e.closest('.question');return r.scrollWidth<=r.clientWidth+1}")
        pt = (size['x']+(225+22*x)*size['width']/450, size['y']+(225-22*y)*size['height']/450)
        if mobile:
            page.touchscreen.tap(*pt)
        else:
            page.mouse.click(*pt)

    def submit(earned, total):
        with page.expect_response(lambda r:'scorequestion.php' in r.url) as response:
            page.get_by_role('button', name='Submit Question').click()
        assert response.value.ok
        assert not re.search(r'"(?:matched|plotgrading|studioplotrules)"|\$plotgrading\b', response.value.text(), re.I)
        expect(page.locator('.scoreresult:visible').first).to_contain_text(
            re.compile(rf"Score on last try: \u2068?{earned}\u2069? of \u2068?{total}\u2069?"))
        print('Score', earned, '/', total)

    def next_question():
        page.get_by_role('link', name=re.compile('Next question',re.I)).first.click()

    start.click()
    mark(-9, 8)
    submit(1, 2)
    mark(9, -8)
    action('Undo')
    action('Redo')
    reload_at(1)
    expect(surface.get_by_role('status')).to_contain_text('(-9, 8) · (9, -8)')
    submit(2, 2)
    next_question()
    action('Enter coordinates')
    field.fill('(1,,2),(3,4)')
    field.blur()
    reload_at(2)
    expect(field).to_have_value('(1,,2),(3,4)')
    expect(field).to_have_attribute('aria-invalid','true')
    field.fill('(sqrt(1),2),(3,4)')
    field.press('Enter')
    action('Draw on grid')
    action('Enter coordinates')
    expect(field).to_have_value('(sqrt(1),2),(3,4)')
    submit(3, 3)
    next_question()
    mark(-9, 8)
    mark(9, -8)
    submit(2, 2)
    next_question()
    action('Enter coordinates')
    field.fill('(3,4),(1,2)')
    field.blur()
    submit(1, 1)
    next_question()
    expect(page.locator('.question:visible').first).to_contain_text('within 0.25 grid units')
    action('Enter coordinates')
    field.fill('(-2.25,3)')
    field.press('Enter')
    submit(6, 8)
    action('Draw on grid')
    mark(6, -5)
    reload_at(5)
    expect(field).to_have_value('(-2.25,3)')
    expect(surface.locator('.a11ydrawpts').last).to_have_value('(6,-5)')
    submit(8, 8)
    next_question()
    action('Enter coordinates')
    field.fill('(1.01,2),(2,4)')
    field.blur()
    reload_at(6)
    expect(field).to_have_value('(1.01,2),(2,4)')
    submit(0, 2)
    field.fill('(1/3,2/3),(2/3,4/3)')
    field.press('Enter')
    action('Draw on grid')
    submit(2, 2)
    expect(page.locator('body')).to_contain_text(re.compile(r'Score: \u2068?18\u2069?/\u2068?18'))
    teacher.goto(gradebook)
    expect(teacher.locator('body')).to_contain_text('Score in Gradebook: 18/18')
    expect(teacher.locator('body')).to_contain_text('Score on this attempt: 18/18')
    assert not errors, errors
    print('6 student plots, 4 autosaves, 9 attempts, gradebook 18/18')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image',required=True)
    parser.add_argument('--browser',default='chromium',choices=['chromium','webkit','firefox'])
    parser.add_argument('--width',type=int,default=1180)
    args = parser.parse_args()
    with classroom(args.image) as (base, seed), sync_playwright() as pw:
        browser = getattr(pw,args.browser).launch()
        try:
            exercise(browser,base,seed,args.width)
        finally:
            browser.close()


if __name__ == '__main__':
    main()
