"""Offline native Studio grid. Run with BROWSER and optionally SKETCH_BUNDLE=1."""
import os
from playwright.sync_api import expect, sync_playwright
from stemstudio_figure_input import mount, submit, flush


def button(page, name):
    return page.get_by_role('button', name=name, exact=True)


def go(page, name):
    b = button(page, name)
    b.scroll_into_view_if_needed()
    if page.viewport_size['width'] == 320:
        b.tap()
    else:
        b.press('Enter')


def fit(page, width):
    page.set_viewport_size({'width': width, 'height': 760})
    page.wait_for_function('''() => {
        const el = document.querySelector('.studio-plot-view');
        if (!el) return false;
        const box = el.getBoundingClientRect(), canvas = el.querySelector('canvas').getBoundingClientRect();
        return box.width>0 && Math.abs(canvas.width-box.width)<1 &&
            Math.abs(canvas.height-box.width)<1 && box.left>=0 && box.right<=innerWidth;
    }''')
    assert page.locator('#qnwrap0').evaluate("e=>e.scrollWidth<=e.clientWidth+1")


def mark(page, x, y, mobile):
    canvas = page.locator('#canvas0')
    canvas.scroll_into_view_if_needed()
    size = canvas.bounding_box()
    pt = (size['x'] + (225 + 22*x)*size['width']/450, size['y'] + (225 - 22*y)*size['height']/450)
    if mobile:
        page.touchscreen.tap(*pt)
    else:
        page.mouse.click(*pt)


def exercise(browser, mode, width):
    dot = mode == 'dot'
    task = dict(type='plot',plotMode=mode,coordinates='-9,8' if dot else '-9,8,9,-8',
                points=2,prompt='Place the mark.')
    page, errors = mount(browser, task, keyboard=False)
    fit(page, width)
    mark(page, -9, 8, width == 320)
    if not dot:
        assert page.evaluate('imathasDraw.pendingPlot(0)')
        go(page, 'Undo')
        assert not page.evaluate('imathasDraw.pendingPlot(0)')
        mark(page, -9, 8, width == 320)
        fit(page, 1180 if width == 320 else 320)
        mark(page, 9, -8, width == 320)
    original = submit(page, task, 1)
    expect(button(page, 'Undo')).to_be_enabled()
    go(page, 'Undo')
    submit(page, task, 0)
    go(page, 'Redo')
    assert submit(page, task, 1) == original
    go(page, 'Enter coordinates')
    field = page.locator('.a11ydrawpts')
    expect(field).to_be_focused()
    assert field.input_value().replace(' ', '') == '(-9,8)' + ('' if dot else ',(9,-8)')
    fit(page, 320)
    saved = page.evaluate('flush()')
    assert saved['data']['qn0'] == original, saved
    assert not page.evaluate('flush()')['calls']
    field.fill('(-9,,8)')
    go(page, 'Draw on grid')
    expect(field).to_be_focused()
    expect(field).to_have_attribute('aria-invalid','true')
    incomplete = flush(page, 0)['qn0']
    assert submit(page, task, 0) == incomplete
    assert not errors, errors
    page.close()
    page, errors = mount(browser, task, incomplete, keyboard=False)
    fit(page, 320)
    field = page.locator('.a11ydrawpts')
    expect(field).to_have_value('(-9,,8)')
    assert submit(page, task, 0) == incomplete
    response = '(-18/2,sqrt(64))' + ('' if dot else ',(9,-8)')
    field.fill(response)
    field.press('Enter')
    typed = submit(page, task, 1)
    go(page, 'Draw on grid')
    assert submit(page, task, 1) == typed
    go(page, 'Enter coordinates')
    expect(field).to_have_value(response)
    go(page, 'Clear all')
    submit(page, task, 0)
    go(page, 'Undo')
    expect(field).to_have_value(response)
    assert submit(page, task, 1) == typed
    go(page, 'Draw on grid')
    go(page, 'Erase')
    mark(page, -9, 8, True)
    submit(page, task, 0)
    go(page, 'Undo')
    submit(page, task, 1)
    assert not errors, errors
    page.close()
    print(mode, width, 'fit, marks, history, edit, autosave and exact recovery passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.getenv('BROWSER','chromium')).launch()
        for width in [320, 1180]:
            for mode in ['dot','line','lineseg','vector']:
                exercise(browser, mode, width)
        browser.close()
