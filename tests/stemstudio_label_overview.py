"""A dense two-column diagram can be explored without assigning a word.

Set BROWSER and PHP_BIN as for stemstudio_label_controls.py. Uses the real
question, autosave and score code with a synthetic in-memory assignment.
"""
import os

from playwright.sync_api import expect, sync_playwright

from stemstudio_label_controls import LABELS, button, question, saved, start
from stemstudio_label_handoff import engine


def exercise(browser):
    # Use the same correct term twice, with two different weights, to make
    # a misplaced answer or any incidental scoring change observable.
    item = question(14)
    for i, part in enumerate(item['parts']):
        part['pin'] = {'x': 18 if i < 7 else 82, 'y': 12 + 6.5 * (i % 7)}
        part['points'] = .5 if i == 0 else 1.5 if i == 8 else 1
        part['prompt'] = 'Label ' + chr(65 + i) + ' ___'
    page, errors = start(browser, 320, item)
    lens = button(page, 'Enlarge this diagram')
    zoom = button(page, 'Zoom in')
    fit = button(page, 'Fit to width')
    term = button(page, LABELS[0])
    pins = page.locator('.studio-pin-number')
    region = page.locator('.studio-pin-scroll')
    inputs = page.locator('.studio-answer-pin input')
    expect(lens).to_be_visible()
    expect(pins.first).to_be_hidden()
    expect(region).to_have_accessible_name('Numbered diagram')
    expect(page.locator('.studio-pin-tip')).to_contain_text('Whole diagram')
    page.evaluate('window.original = [...document.querySelectorAll(".studio-answer-pin input")]')

    def scores(active):
        posts = page.evaluate('Object.fromEntries(new FormData(document.querySelector("form")))')
        result = engine(item, responses=posts)
        for i, (raw, score) in enumerate(zip(result['raw'], result['scores'], strict=True)):
            assert float(raw) == int(i in active), result
            expected = item['parts'][i]['points'] / 14 if i in active else 0
            assert abs(float(score) - expected) < .000051, result
        assert len(result['raw']) == 14

    def visible(n):
        expect(pins.nth(n)).to_be_visible()
        page.wait_for_function("""n => {
            const pin = document.querySelectorAll('.studio-pin-number')[n];
            const p = pin.getBoundingClientRect(), v = pin.closest('.studio-pin-scroll').getBoundingClientRect();
            return p.left>=v.left-1 && p.right<=v.right+1 && p.top>=v.top-1 && p.bottom<=v.bottom+1 &&
                p.width>=44 && p.height>=44 && document.elementFromPoint(p.left+22,p.top+22)===pin;
        }""", arg=n, timeout=3000)

    # Resizing while a map control has focus should never strand a
    # keyboard user at the start of the page.
    lens.focus()
    page.set_viewport_size({'width': 1180, 'height': 820})
    expect(region).to_be_focused()
    fit.press('Enter')
    pins.first.focus()
    page.set_viewport_size({'width': 320, 'height': 820})
    expect(lens).to_be_focused()
    saved(page)

    term.tap()
    lens.evaluate("el => el.scrollIntoView({block:'center'})")
    area = lens.bounding_box()
    page.touchscreen.tap(area['x'] + .82 * area['width'], area['y'] + .185 * area['height'])
    expect(term).to_have_attribute('aria-pressed', 'true')
    expect(fit).to_be_visible()
    expect(region).to_be_focused()
    saved(page)
    scores(set())
    visible(8)
    pins.nth(8).tap()
    expect(inputs.nth(8)).to_have_value(LABELS[0])
    saved(page, {8: LABELS[0]})
    scores({8})

    fit.press('Enter')
    expect(lens).to_be_visible()
    expect(zoom).to_be_visible()
    assert region.evaluate('el => el.scrollWidth===el.clientWidth')
    term.press('Enter')
    lens.press('Enter')
    expect(region).to_be_focused()
    expect(term).to_have_attribute('aria-pressed', 'true')
    saved(page)
    scores({8})
    page.keyboard.press('Tab')
    expect(pins.first).to_be_focused()
    visible(0)
    page.keyboard.press('Enter')
    saved(page, {0: LABELS[0]})
    scores({0, 8})
    page.keyboard.press('Control+z')
    saved(page, {0: ''})
    scores({8})
    page.keyboard.press('Control+Shift+z')
    saved(page, {0: LABELS[0]})
    scores({0, 8})
    fit.tap()
    inputs.nth(8).fill('Wrong')
    inputs.nth(8).press('Tab')
    saved(page, {8: 'Wrong'})
    scores({0})
    zoom.tap()
    saved(page)
    assert inputs.evaluate_all('nodes => nodes.length===14 && nodes.every((el,i) => el===original[i])')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        family = os.environ.get('BROWSER', 'chromium')
        browser = getattr(pw, family).launch()
        exercise(browser)
        browser.close()
        print(family, 'dense diagram touch, keyboard, focus, autosave and weighted credit passed')
