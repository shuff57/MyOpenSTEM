"""Exercise the exact keyboard and pointer response across native save and restore."""
import os
from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_board import button, fit, go, mark, mount, submit


def pixels(page, x, y):
    return page.locator('#canvas0').evaluate("""(el,xy) => {
        const ctx=el.getContext('2d');
        return [...ctx.getImageData(xy[0]-2,xy[1]-2,5,5).data];
    }""", [x, y])


def drag(page, x, y, u, v):
    canvas = page.locator('#canvas0')
    canvas.scroll_into_view_if_needed()
    rect = canvas.bounding_box()

    def move(a, b, steps):
        page.mouse.move(rect['x'] + (225+22*a)*rect['width']/450,
                        rect['y'] + (225-22*b)*rect['height']/450, steps=steps)

    move(x, y, 1)
    page.mouse.down()
    move(u, v, 12)
    page.mouse.up()


def exact(browser, mode, key, row, expected, sample=None):
    task = dict(type='plot', plotMode=mode, prompt='Draw a '+mode, points=2, coordinates=key,
                plotGrading=dict(scoring='all', tolerance=0))
    page, errors = mount(browser, task, keyboard=True)
    fit(page, 1180)
    if sample:
        blank = pixels(page, *sample)
    page.locator('.a11ydrawadd').press('Enter')
    field = page.locator('.a11ydrawpts')
    field.fill(row)
    field.press('Enter')
    if sample:
        assert pixels(page, *sample) != blank, (row,'typed but invisible')
    saved = submit(page, task, expected)
    assert row in saved and not errors, (saved, errors)
    page.close()
    for keyboard in (False, True):
        page, errors = mount(browser, task, saved, keyboard=keyboard)
        fit(page, 320)
        field = page.locator('.a11ydrawpts')
        expect(field).to_have_value(row)
        if sample:
            assert pixels(page, *sample) != blank, (row, 'lost at restore', keyboard)
        assert page.locator('#qn0').input_value() == saved
        assert submit(page, task, expected) == saved
        go(page, 'Draw on grid')
        if sample:
            assert pixels(page, *sample) != blank, (row, 'lost on grid', keyboard)
        assert submit(page, task, expected) == saved
        expect(page.locator('#plot-status-0')).to_contain_text(row)
        mark(page, -6, 4, True)
        if mode != 'dot':
            mark(page, -5, 6, True)
        assert row in submit(page, task, 0)
        go(page, 'Undo')
        assert submit(page, task, expected) == saved
        go(page, 'Enter coordinates')
        expect(field).to_have_value(row)
        assert not errors, errors
        page.close()


def gestures(browser, mode):
    dot = mode == 'dot'
    task = dict(type='plot', plotMode=mode, prompt='Plot two points.' if dot else 'Draw the line.',
                points=2, coordinates='1,2;5,4' if dot else '1,2,5,4',
                plotGrading=dict(scoring='all', tolerance=0))
    page, errors = mount(browser, task)
    fit(page, 1180)
    rows = ['(1.01,2)', '(5,4)'] if dot else ['(1.01,2),(5,4)']
    for entry in rows:
        page.locator('.a11ydrawadd').press('Enter')
        page.locator('.a11ydrawpts').last.fill(entry)
    saved = submit(page, task, 0)
    go(page,'Draw on grid')
    drag(page, 5, 4, -4, 0)
    moved = submit(page, task, 0)
    assert '(1.01,2)' in moved and '(-4,0)' in moved and '(5,4)' not in moved, moved
    go(page,'Undo')
    assert submit(page, task, 0) == saved
    go(page,'Redo')
    assert submit(page, task, 0) == moved
    go(page,'Undo')
    if not dot:
        mark(page, -7, 5, False)
        page.locator('body').click(position={'x':2, 'y':2})
        assert page.evaluate('imathasDraw.pendingPlot(0)')
        assert page.evaluate('imathasDraw.reportIncompleteSketch([0])')
        go(page,'Undo')
        assert submit(page, task, 0) == saved
    for selector, attr in [('#qn0','readonly'), ('#qn0','disabled'),
                           ('#questionwrap0','data-readonly-question')]:
        owner = page.locator(selector)
        owner.evaluate('(el,attr)=>el.setAttribute(attr,"")',attr)
        expect(button(page,'Undo')).not_to_be_visible()
        mark(page, -6, -6, False)
        assert page.locator('#qn0').input_value() == saved
        owner.evaluate('(el,attr)=>el.removeAttribute(attr)',attr)
        expect(button(page,'Enter coordinates')).to_be_enabled()
    # A deliberate move to another point and back drops only the moved pair.
    drag(page, 1, 2, -3, -4)
    drag(page, -3, -4, 1, 2)
    assert '1.01' not in submit(page, task, 1)
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.getenv('BROWSER','chromium')).launch()
        for mode in ['dot','line','lineseg','vector']:
            dot = mode == 'dot'
            exact(browser, mode, '1,2' if dot else '1,2,3,4',
                  '(1.01,2)' if dot else '(1.01,2),(3,4)', 0, (247,181) if dot else None)
            gestures(browser, mode)
            print(mode, 'subpixel near miss, mixed edits, grouped undo and locks passed')
        exact(browser,'line','0,0,1,1','(0,0),(.01,.01)',1,(335,115))
        exact(browser,'line','0,0,1,2','(1/3,2/3),(2/3,4/3)',1,(313,49))
        exact(browser,'line','0,-9,1,-8','(-0.96,-9.96),(-0.95,-9.95)',1,(335,313))
        print('Fractional diagonals survive both input modes and regrade correctly.')
        browser.close()
