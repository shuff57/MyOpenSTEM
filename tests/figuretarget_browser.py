"""Run the Studio target's extracted student script in offline Chromium."""
import json
import os
from pathlib import Path
from subprocess import check_output

from playwright.sync_api import sync_playwright


def mount(page, case, prefill=None):
    page.set_content('<base href="https://classroom.invalid/">' + case['html'])
    if prefill is not None:
        page.locator('#qn0').evaluate('(el,value)=>el.value=value', prefill)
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
    assert page.locator('img').evaluate('img => img.naturalWidth > 0')
    assert page.locator('script').count() == 0
    assert page.get_by_role('status').count() == 1
    assert page.evaluate('window.events') == []
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')


def assert_marker(page, x, y):
    image = page.locator('img').bounding_box()
    point = page.get_by_role('button', name='Move marker with arrow keys').bounding_box()
    assert point and image
    for axis, size, value in [('x', 'width', x), ('y', 'height', y)]:
        expected = image[axis] + image[size] * value / 100
        actual = point[axis] + point[size] / 2
        assert abs(actual - expected) < 1, (axis, actual, expected)


def drag(page, cdp, cancel=False):
    """Send a real touch stream. The answer should only change at release."""
    marker = page.get_by_role('button', name='Move marker with arrow keys')
    marker.scroll_into_view_if_needed()
    image = page.locator('img').bounding_box()
    point = marker.bounding_box()
    before = page.locator('#qn0').input_value()
    page.evaluate('window.events = []')
    for step in range(5):
        touch = {'x': point['x'] + point['width'] / 2 + step * image['width'] * .05,
                 'y': point['y'] + point['height'] / 2 - step * image['height'] * .025}
        cdp.send('Input.dispatchTouchEvent', {
            'type': 'touchStart' if not step else 'touchMove', 'touchPoints': [touch]})
    assert page.locator('#qn0').input_value() == before and page.evaluate('window.events') == []
    cdp.send('Input.dispatchTouchEvent', {
        'type': 'touchCancel' if cancel else 'touchEnd', 'touchPoints': []})
    expected = before if cancel else '70,40'
    assert page.locator('#qn0').input_value() == expected
    assert page.evaluate('window.events') == ([] if cancel else [['input', expected], ['change', expected]])


def run():
    example = Path(__file__).with_name('figuretarget_question.php')
    data = json.loads(check_output([os.environ.get('PHP_BIN', 'php'), str(example), '--browser']))
    with sync_playwright() as p:
        browser = p.chromium.launch()
        errors = []
        for width in (320, 960):
            page = browser.new_page(viewport={'width': width, 'height': 840}, has_touch=True)
            page.on('pageerror', lambda err: errors.append(str(err)))
            page.route('**/*', lambda r: r.fulfill(path=data['image'], content_type='image/png'))
            cdp = page.context.new_cdp_session(page)
            mount(page, data['fresh'])
            image = page.locator('img')
            assert 'A & B, "membrane" <x> $answer' in image.get_attribute('alt')
            answer = page.locator('#qn0')
            button = lambda label: page.get_by_role('button', name=label, exact=True)
            marker = button('Move marker with arrow keys')
            center = button('Place at center')
            clear = button('Clear answer')
            status = page.get_by_role('status')
            assert answer.input_value() == '' and marker.is_hidden() and clear.is_disabled()
            center.press('Enter')
            assert answer.input_value() == '50,50' and marker.evaluate('el=>el===document.activeElement')
            assert page.evaluate('window.events') == [['input', '50,50'], ['change', '50,50']]
            assert_marker(page, 50, 50)
            marker.press('ArrowRight')
            marker.press('Shift+ArrowUp')
            assert answer.input_value() == '51,45' and '51% across, 45% down' in status.inner_text()
            assert_marker(page, 51, 45)
            center.tap()
            drag(page, cdp, cancel=True)
            assert_marker(page, 50, 50)
            drag(page, cdp)
            assert_marker(page, 70, 40)
            clear.press('Space')
            assert answer.input_value() == '' and marker.is_hidden()
            box = image.bounding_box()
            image.tap(position={'x': box['width'] * .25, 'y': box['height'] * .25})
            x, y = map(float, answer.input_value().split(','))
            assert abs(x-25) < .6 and abs(y-25) < .6
            assert_marker(page, x, y)
            button('Zoom in').tap()
            assert image.bounding_box()['width'] > box['width']
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            assert_marker(page, x, y)
            button('Fit to width').tap()
            assert_marker(page, x, y)
            for value in ['-1,20', '12,100.1', '50,20.01', '50x,20', '1,2,3', '50,', '5e1,20']:
                answer.fill(value)
                assert marker.is_hidden() and '0 to 100' in status.inner_text(), value
            for separator in ['\t','\u00a0']:
                answer.fill('50,' + separator + '20')
                assert answer.input_value() == '50, 20'
                assert_marker(page, 50, 20)
            answer.fill(' 100.0 , 100 ')
            assert_marker(page, 100, 100)
            marker.press('Shift+ArrowRight')
            marker.press('ArrowDown')
            assert answer.input_value() == '100,100'
            mount(page, data['zero'])
            assert_marker(page, 0, 0)
            marker.press('ArrowLeft')
            marker.press('Shift+ArrowUp')
            assert answer.input_value() == '0,0'
            mount(page, data['invalid'])
            assert marker.is_hidden() and '0 to 100' in status.inner_text()
            clear.tap()
            assert answer.input_value() == ''
            mount(page, data['saved'])
            assert answer.input_value() == '23.1,47.8'
            assert_marker(page, 23.1, 47.8)
            mount(page, data['saved'], '')
            assert answer.input_value() == '' and marker.is_hidden()
            assert clear.is_disabled() and center.is_enabled()
            mount(page, data['saved'], '42,58')
            assert answer.input_value() == '42,58'
            assert_marker(page, 42, 58)
            for prop in ('readOnly', 'disabled'):
                answer.evaluate('(el,prop)=>el[prop]=true', prop)
                assert center.is_disabled() and clear.is_disabled() and marker.is_disabled()
                image.tap(position={'x': 8, 'y': 8})
                assert answer.input_value() == '42,58' and page.evaluate('window.events') == []
                assert_marker(page, 42, 58)
                answer.evaluate('(el,prop)=>el[prop]=false', prop)
                assert center.is_enabled() and clear.is_enabled() and marker.is_enabled()
            # A student can still type a response if enhancement scripts are blocked.
            page.set_content('<base href="https://classroom.invalid/">' + data['fresh']['html'])
            answer.fill('0,100')
            assert image.is_visible() and answer.input_value() == '0,100'
            assert not errors, errors
            page.close()
            print('Figure target browser checks passed at', width, 'px')
        browser.close()


if __name__ == '__main__':
    run()
