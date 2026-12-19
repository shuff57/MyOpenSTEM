"""Run the real filtered question and extracted JS in Chromium, with no app or network.
PHP_BIN=php python3 tests/plantcell_browser.py
"""
import json
import os
from pathlib import Path
from subprocess import check_output

from playwright.sync_api import sync_playwright

EXAMPLE = Path(__file__).with_name('plantcell_question.php')


def mount(page, case, prefill=None):
    page.set_content(case['html'])
    if prefill is not None:
        page.locator('#qn0').fill(prefill)
    page.evaluate("""scripts => {
        window.initstack = [];
        window.events = [];
        for (const type of ['input','change']) {
            document.addEventListener(type, e => events.push([type,e.target.value]));
        }
        for (let i=0; i<2; i++) {
            scripts.forEach(s => window.eval(s));
            while (initstack.length) initstack.shift()();
        }
    }""", case['js'])
    page.wait_for_function("document.querySelector('canvas')?.width > 100")
    assert page.locator('canvas').count() == 1
    assert page.locator('#plantcell-style').count() == 1
    assert page.evaluate('window.events') == []
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')


def run():
    cases = json.loads(check_output([os.environ.get('PHP_BIN', 'php'), str(EXAMPLE), '--browser']))
    with sync_playwright() as p:
        browser = p.chromium.launch()
        errors = []
        for width, scheme in ((320,'dark'), (920,'light')):
            page = browser.new_page(viewport={'width': width, 'height': 850}, has_touch=True,
                                    color_scheme=scheme)
            page.on('pageerror', lambda error: errors.append(str(error)))
            mount(page, cases['many'])
            style = page.locator('.fl-plant').evaluate("""el => {
                const css = getComputedStyle(el);
                return [css.color, css.backgroundColor];
            }""")
            assert style == (['rgb(237, 248, 238)', 'rgb(32, 46, 41)'] if scheme == 'dark'
                             else ['rgb(21, 61, 56)', 'rgb(255, 255, 255)'])
            assert 'chloroplast' not in page.locator('body').inner_html().lower()
            assert 'chlorophyll' not in cases['many']['js'][0].lower()
            box = page.locator('#qn0')
            selected = page.locator('.fl-plant-parts [aria-pressed=true]')
            assert box.input_value() == '3, 2'
            assert selected.all_text_contents() == ['Part 2', 'Part 3']
            page.get_by_role('button', name='Part 2, Green').tap()
            assert box.input_value() == '3'
            assert page.evaluate('window.events') == [['input','3'],['change','3']]
            page.get_by_role('button', name='Part 2, Green').press('Enter')
            assert box.input_value() == '2, 3'
            box.fill('1, 7')
            assert selected.all_text_contents() == ['Part 1', 'Part 7']
            box.fill('2,2')
            assert selected.count() == 0
            assert page.get_by_text('Use different part numbers', exact=False).is_visible()
            box.fill('')
            assert selected.count() == 0
            assert not page.get_by_text('Use different part numbers', exact=False).is_visible()
            mount(page, cases['many'], '6, 4')
            assert selected.all_text_contents() == ['Part 4', 'Part 6']
            # A newer empty autosave takes precedence over the last submitted selection.
            mount(page, cases['many'], '')
            assert box.input_value() == ''
            assert selected.count() == 0

            mount(page, cases['one'])
            assert selected.count() == 0
            page.get_by_role('button', name='Part 7, Thick').tap()
            assert box.input_value() == '7'
            page.get_by_role('button', name='Part 3, Purple').press('Space')
            assert box.input_value() == '3'
            assert selected.all_text_contents() == ['Part 3']
            box.evaluate('el => el.readOnly = true')
            page.get_by_role('button', name='Part 7, Thick').tap()
            assert box.input_value() == '3'
            assert selected.all_text_contents() == ['Part 3']
            box.evaluate('el => el.readOnly = false')
            box.fill('3,7')
            assert selected.count() == 0
            page.get_by_role('button', name='Rotate left').click()
            assert box.input_value() == '3,7'
            mount(page, cases['explore'])
            page.get_by_role('button', name='Nucleus').click()
            assert 'DNA' in page.get_by_role('status').inner_text()
            assert page.evaluate('window.events') == []
            assert not errors, errors
            page.close()
            print('Plant cell browser checks passed at', width, 'px')
        browser.close()


if __name__ == '__main__':
    run()
