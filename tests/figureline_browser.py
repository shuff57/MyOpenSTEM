"""Check filtered native line question scripts offline in Playwright."""
import json
import os
from itertools import product
from pathlib import Path
from subprocess import check_output
from playwright.sync_api import expect, sync_playwright
from figurepoints_browser import mount


def native(*args):
    return json.loads(check_output([os.environ.get('PHP_BIN','php'), str(Path(__file__).with_name('figureline.php')),
                                    '--item', *args]))


def screen_point(grid, x, y):
    grid.scroll_into_view_if_needed()
    return grid.evaluate("""(g,[x,y])=>{
        const p=new DOMPoint(x,y).matrixTransform(g.getScreenCTM());
        return [p.x,p.y];
    }""", [x, y])


def check_grid_layout(page):
    # Use both common worksheet ranges and the supported size extremes.
    limits_list = [(7, 7), (8, 8), (9, 9), (7, 9), (9, 7), (2, 15), (15, 2), (15, 15), (2, 2), (9, 11),
                   (10, 14), (10, 15), (11, 11), (11, 12), (12, 2)]
    thin_x = {(15, 15), (10, 15), (11, 12), (12, 2)}
    for limits, stride, subdivisions in product(limits_list, (None, 0, 1, 2, 5, 10), (None, 2)):
        spec = dict(labels='AB', line=limits)
        if stride is not None:
            spec['labelStride'] = stride
        if subdivisions is not None:
            spec['subdivisions'] = subdivisions
        layout = page.evaluate("""spec=>{
            const host=document.createElement('div');document.body.append(host);
            FigurePoints.mount(host,spec,{initial:'1,1;-1,-1'});
            const svg=host.querySelector('svg');
            const grid=svg.querySelector('.fp-line-grid');
            const box=svg.viewBox.baseVal;
            const labels=[...grid.querySelectorAll('text')];
            const boxes=labels.map(t=>t.getBBox());
            const [rules,axes]=[...grid.querySelectorAll('path')].map(p=>p.getBBox());
            const result={
                values:['x','y'].map(axis=>labels.filter(t=>t.dataset.axis===axis).map(t=>Number(t.textContent))),
                origin:grid.querySelectorAll('.fp-line-numbers text:not([data-axis])').length,
                tickCount:grid.querySelector('path:last-of-type').getAttribute('d').split('M').length-1,
                names:labels.filter(t=>/^[xy]$/.test(t.textContent)).map(t=>t.textContent),
                extended:axes.x<rules.x && axes.y<rules.y &&
                    axes.x+axes.width>rules.x+rules.width && axes.y+axes.height>rules.y+rules.height,
                overflow:document.documentElement.scrollWidth>innerWidth+1,
                clipped:boxes.some(t=>t.x<box.x || t.x+t.width>box.x+box.width ||
                    t.y<box.y || t.y+t.height>box.y+box.height),
                overlaps:boxes.flatMap((t,i)=>boxes.slice(0,i).flatMap((u,j)=>
                    t.x<u.x+u.width && t.x+t.width>u.x && t.y<u.y+u.height && t.y+t.height>u.y
                        ? [[labels[i].textContent,labels[j].textContent]] : [])),
                intercepts:labels.some(t=>getComputedStyle(t).pointerEvents!=='none'),
                plotsAbove:grid.nextElementSibling.contains(svg.querySelector('.fp-segments line')),
            };
            host.remove();
            return result;
        }""", spec)
        assert not (layout['overflow'] or layout['clipped'] or layout['overlaps']), (spec, layout)
        assert layout['origin'] == (0 if stride == 0 else 1), (spec, layout)
        assert layout['names'] == ['x', 'y'] and layout['tickCount'] == 2 * sum(limits), (spec, layout)
        assert layout['extended'] and layout['plotsAbove'] and not layout['intercepts'], (spec, layout)
        for axis, (extent, values) in enumerate(zip(limits, layout['values'])):
            if stride is None:
                assert values[0] == -extent and values[-1] == extent, (spec, layout)
                if max(limits) > 9:
                    continue
            step = 2 if stride == 1 and axis == 0 and limits in thin_x else stride
            expected = [] if step == 0 else [tick for tick in range(-extent, extent + 1)
                                            if tick and tick % (step or 1) == 0]
            assert values == expected, (spec, layout)


def check_sparse_entry(page, case, stride):
    answer, grid = mount(page, case)
    expect(grid.locator('.fp-line-numbers')).to_have_count(0 if stride == 0 else 1)
    for key in ['ArrowUp', 'ArrowUp', 'Enter']:
        grid.press(key)
    expect(answer).to_have_value('0,2;-')
    expect(grid.get_by_text('A (0, 2)', exact=True)).to_be_visible()
    page.get_by_label('x for B', exact=True).select_option('1')
    page.get_by_label('y for B', exact=True).select_option('4')
    page.get_by_role('button', name='Place B', exact=True).click()
    expect(answer).to_have_value('0,2;1,4')
    page.mouse.click(*screen_point(grid, 168, 156))
    expect(answer).to_have_value('0,2;-1,-3')
    answer.fill('0,-3;3,1')
    expect(grid.get_by_text('A (0, -3)', exact=True)).to_be_visible()


def check_midpoints(page, fresh, partial, saved):
    answer, grid = mount(page, fresh)
    stroke = page.locator('.fp-segments line')
    expect(grid).to_have_accessible_name('Coordinate grid, x-axis from -15 to 15 in steps of 0.5, '
                                          'y-axis from -10 to 10 in steps of 0.5. A cursor (0, 0). '
                                          'Arrow keys move. Enter places the point.')
    for key in ['ArrowDown'] * 4 + ['Enter']:
        grid.press(key)
    expect(answer).to_have_value('0,-2;-')
    expect(stroke).to_have_count(0)
    for key in ['ArrowRight'] * 4 + ['ArrowUp'] * 7 + ['Enter']:
        grid.press(key)
    expect(answer).to_have_value('0,-2;2,3.5')
    expect(stroke).to_have_count(1)
    assert page.evaluate('events').count(['qn0', 'change', '0,-2;2,3.5']) == 1

    answer, grid = mount(page, partial)
    expect(page.get_by_role('button', name='Place B', exact=True)).to_be_enabled()
    page.get_by_label('x for B', exact=True).select_option('2')
    page.get_by_label('y for B', exact=True).select_option('3.5')
    page.get_by_role('button', name='Place B', exact=True).click()
    expect(answer).to_have_value('0,-2;2,3.5')

    answer, grid = mount(page, saved)
    expect(grid.get_by_text('A (0, -2)', exact=True)).to_be_visible()
    expect(stroke).to_have_count(1)
    # The midpoint immediately next to A must stay selectable.
    page.mouse.click(*screen_point(grid, 186, 144))
    expect(answer).to_have_value('0.5,-2;2,3.5')
    page.get_by_role('button', name='Undo move').click()
    page.touchscreen.tap(*screen_point(grid, 180, 150))
    expect(answer).to_have_value('0,-2.5;2,3.5')
    start, end = screen_point(grid, 180, 150), screen_point(grid, 174, 150)
    page.mouse.move(*start)
    page.mouse.down()
    page.mouse.move(*end)
    page.mouse.up()
    expect(answer).to_have_value('-0.5,-2.5;2,3.5')
    answer.fill('−0, −2; +2.0, 3.50')
    expect(grid.get_by_text('A (0, -2)', exact=True)).to_be_visible()
    expect(stroke).to_have_count(1)
    answer.fill('0,-2;2,3.5000000000000001')
    expect(stroke).to_have_count(0)
    expect(page.get_by_role('status')).to_contain_text('Check the pairs')
    answer.evaluate("el=>{el.value='';el.dispatchEvent(new Event('stemstudio:trialreset'))}")
    expect(page.get_by_role('button', name='Place A', exact=True)).to_be_enabled()


def check_open_frame(page, saved):
    answer, grid = mount(page, saved)
    stroke = page.locator('.fp-segments line')
    paths = grid.locator('.fp-line-grid > path').evaluate_all("""paths=>paths.map(path=>{
        const {x,y,width,height}=path.getBBox();
        return [x,y,width,height,path.getAttribute('d').split('M').length-1];
    })""")
    # Twelve SVG units per grid square. Light rules and axes extend one
    # square, while the tick marks and selectable points keep their limits.
    assert paths == [[-12, -12, 384, 264, 50], [-12, -12, 384, 264, 6], [0, 0, 360, 240, 50]]
    answer.fill('0,-2;0,3.5')
    assert stroke.evaluate("l=>['x1','y1','x2','y2'].map(k=>Number(l.getAttribute(k)))") == [180, 252, 180, -12]
    page.mouse.click(*screen_point(grid, 366, 120))
    page.touchscreen.tap(*screen_point(grid, 180, 246))
    expect(answer).to_have_value('0,-2;0,3.5')
    page.mouse.click(*screen_point(grid, 360, 120))
    expect(answer).to_have_value('15,0;0,3.5')


def check(page, fresh, saved):
    answer, grid = mount(page, fresh)
    stroke = page.locator('.fp-segments line')
    for key in ['ArrowUp', 'ArrowUp', 'Enter']:
        grid.press(key)
    expect(answer).to_have_value('0,2;-')
    expect(stroke).to_have_count(0)
    expect(grid.get_by_text('A (0, 2)', exact=True)).to_be_visible()
    for key in ['ArrowRight'] + ['ArrowUp'] * 4 + ['Enter']:
        grid.press(key)
    expect(answer).to_have_value('0,2;1,4')

    def ends():
        return stroke.evaluate("l=>['x1','y1','x2','y2'].map(k=>Number(l.getAttribute(k)))")

    # 15 by 10 half-extents give twelve SVG units per grid square.
    assert ends() == [108,240,228,0]
    answer, grid = mount(page, saved)
    assert ends() == [108,240,228,0]
    expect(grid).to_have_accessible_name('Coordinate grid, x-axis from -15 to 15 in steps of 1, '
                                          'y-axis from -10 to 10 in steps of 1. A cursor (0, 2). '
                                          'Arrow keys move. Enter places the point.')
    page.mouse.click(*screen_point(grid, 133, 157))
    expect(answer).to_have_value('-4,-3;1,4')
    expect(grid.get_by_text('A (0, 2)', exact=True)).to_have_count(0)
    page.get_by_role('button', name='Undo move').click()
    expect(answer).to_have_value('0,2;1,4')
    # The number's SVG box extends into the selectable row for y=0.
    label = grid.locator('.fp-line-numbers [data-axis=x]:text-is("8")')
    x, y = label.evaluate("el=>[Number(el.getAttribute('x')),Number(el.getAttribute('y'))-10]")
    page.mouse.click(*screen_point(grid, x, y))
    expect(answer).to_have_value('8,0;1,4')
    page.get_by_role('button', name='Undo move').click()
    page.touchscreen.tap(*screen_point(grid, 360, 0))
    expect(answer).to_have_value('15,10;1,4')
    page.get_by_role('button', name='Undo move').click()
    page.touchscreen.tap(*screen_point(grid, 374, 120))
    expect(answer).to_have_value('0,2;1,4')
    answer.fill('0,2;0,4')
    assert ends() == [180,240,180,0]
    answer.fill('15,2;-15,2')
    assert ends() == [360,96,0,96]
    answer.fill('0,2;0,2')
    expect(stroke).to_have_count(0)
    expect(page.get_by_role('status')).to_contain_text('coincide')
    answer.fill('0,2;1,4.1')
    expect(stroke).to_have_count(0)
    expect(page.get_by_role('status')).to_contain_text('Check')
    answer.evaluate("el=>{el.value='';el.dispatchEvent(new Event('stemstudio:trialreset'))}")
    grid.press('Enter')
    expect(answer).to_have_value('0,0;-')
    answer.evaluate("el=>{el.readOnly=true}")
    grid.press('Enter')
    expect(answer).to_have_value('0,0;-')
    check_grid_layout(page)


if __name__ == '__main__':
    fresh, saved = native(), native('0,2;1,4')
    sparse = {stride: native('', str(stride)) for stride in (0, 1, 2, 5, 10)}
    half = [native(value, 'null', '2') for value in ('', '0,-2;-', '0,-2;2,3.5')]
    opened = native('0,-2;2,3.5', '1', '2', '1')
    with sync_playwright() as pw:
        engine = os.environ.get('BROWSER', 'chromium')
        browser = getattr(pw, engine).launch()
        for width in (320, 1180):
            page = browser.new_page(offline=True, viewport={'width':width,'height':820}, has_touch=True)
            page.set_default_timeout(3000)
            errors = []
            page.on('pageerror', lambda error: errors.append(str(error)))
            check(page, fresh, saved)
            for stride, case in sparse.items():
                check_sparse_entry(page, case, stride)
            check_midpoints(page, *half)
            check_open_frame(page, opened)
            assert not errors, errors
            page.close()
            print(engine, width, 'px line grid layout, placement, touch, keyboard, clipping, resume and reset passed')
        browser.close()
