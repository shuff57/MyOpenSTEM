"""Exercise the shared line-graph player through the native assessment renderer offline."""
import json
import os
from pathlib import Path
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright
from figurepoints_browser import check_trial_reset, mount


GRAPH = dict(x=dict(label='Elapsed time (s)', min=-1.5, max=2.5, step=.5, divisions=2),
             y=dict(label='Rise (cm)', min=-.03, max=.03, step=.01, divisions=2),
             locks=[[1.5, .02], [0, None], [None, None], [None, -.015], [2, .025]])
ITEM = dict(type='figurepoints', labels='ABCDE', graph=GRAPH, scoring='axis', points=6,
            targets=[[1.5, .02, 100], [0, .015, 1], [-1, .015, 5], [-1, -.015, 2], [2, .025, 1]],
            prompt='Plot the measured points.')
DENSE = dict(type='figurepoints', labels='ABCDEFGHIJKL', scoring='point', points=12, prompt='Plot the readings.',
             graph=dict(x=dict(label='Elapsed time (ms)', min=-99999.999, max=-99999.959, step=.002, divisions=2),
                        y=dict(label='Height above sea level (m)', min=99999.959, max=99999.999, step=.004, divisions=4),
                        locks=[[None, None] for _ in range(12)]),
             targets=[[(-99999999+i)/1000, (99999959+i)/1000, 1] for i in range(12)])
FULL = '1.5,0.02;0,0.005;-0.5,0.005;-0.5,-0.015;2,0.025'
PASTED = '-;\t0 ,\u00a0.01;\u202f−.25,\u2009.005; -; -'
SPLIT = '-;0,.01;-.25,.0\t05;-;-'
FINE = dict(type='figurepoints', labels='ABC', scoring='point', points=3, prompt='Plot the observations.',
            graph=dict(x=dict(label='Time (s)', min=0, max=10, step=1, divisions=4),
                       y=dict(label='Height (cm)', min=0, max=10, step=1, divisions=4),
                       locks=[[None, None] for _ in range(3)]),
            targets=[[5, 5.25, 1], [5.25, 5, 1], [4.75, 5, 1]])
PLATEAU = '5,5;5.25,5;-'


def native(item=ITEM, saved=None):
    result = check_output([os.environ.get('PHP_BIN', 'php'), str(Path(__file__).with_name('figurepoints_graph.php')), '--item'],
                          input=json.dumps(dict(item=item, saved=saved)).encode())
    return json.loads(result)


def point(grid, x, y):
    grid.scroll_into_view_if_needed()
    return grid.evaluate("""(el,[x,y])=>{
        const p=new DOMPoint(360*(x+1.5)/4,360*(.03-y)/.06).matrixTransform(el.getScreenCTM());
        return [p.x,p.y];
    }""", [x, y])


def layout(page):
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    assert page.locator('.fp-board').evaluate("""board=>{
        const frame=board.querySelector('svg').getBoundingClientRect();
        const ticks=[...board.querySelectorAll('svg > text')].map(t=>t.getBoundingClientRect());
        return board.scrollWidth<=board.clientWidth+1 &&
            [...board.querySelectorAll('button,select')].every(t=>!t.getClientRects().length ||
                (t.getBoundingClientRect().height>=43 && t.getBoundingClientRect().right<=innerWidth+1)) &&
            ticks.every((t,i)=> t.left>=frame.left-1 && t.right<=frame.right+1 && t.top>=frame.top-1 &&
                t.bottom<=frame.bottom+1 && ticks.slice(0,i).every(u=>t.left>=u.right || t.right<=u.left ||
                t.top>=u.bottom || t.bottom<=u.top));
    }""")


def check(page, data):
    def button(name):
        return page.get_by_role('button', name=name, exact=True)

    def xy(name):
        return page.get_by_label(name, exact=True)

    def events():
        return page.evaluate('events')

    def lines():
        return page.locator('.fp-segments line').evaluate_all("""lines=>lines.map(el=>
            ['x1','y1','x2','y2'].map(k=>Number(el.getAttribute(k))))""")

    answer, grid = mount(page, data['fresh'])
    expect(grid).to_have_accessible_name('Coordinate grid, x Elapsed time (s) from -1.5 to 2.5 in steps of 0.25, '
                                         'y Rise (cm) from -0.03 to 0.03 in steps of 0.005. B cursor (0, 0). '
                                         'x stays at 0. Arrow keys move. Enter places the point.')
    expect(button('A (1.5, 0.02) · Given')).to_be_disabled()
    expect(button('E (2, 0.025) · Given')).to_be_disabled()
    expect(button('B (0, —)')).to_have_attribute('aria-pressed', 'true')
    expect(button('D (—, -0.015)')).to_be_enabled()
    expect(button('Start over')).to_be_disabled()
    expect(xy('x for B')).to_be_disabled()
    expect(xy('y for B')).to_be_enabled()
    assert lines() == []
    layout(page)
    grid.press('ArrowRight')
    grid.press('ArrowUp')
    expect(xy('x for B')).to_have_value('0')
    expect(xy('y for B')).to_have_value('0.005')
    assert events() == []
    grid.press('Enter')
    first = '1.5,0.02;0,0.005;-;-;2,0.025'
    expect(answer).to_have_value(first)
    assert events() == [['qn0', 'input', first], ['qn0', 'change', first]]
    assert lines() == [[270, 60, 135, 150]]
    expect(button('C —')).to_have_attribute('aria-pressed', 'true')
    # Put D before C. Its y is fixed even if the student taps another row.
    button('D (—, -0.015)').click()
    expect(xy('y for D')).to_be_disabled()
    page.touchscreen.tap(*point(grid, -.5, .015))
    expect(answer).to_have_value('1.5,0.02;0,0.005;-;-0.5,-0.015;2,0.025')
    assert lines() == [[270, 60, 135, 150], [90, 270, 315, 30]]
    xy('x for C').select_option('-0.5')
    xy('y for C').select_option('0.005')
    assert len(events()) == 4
    button('Place C').click()
    expect(answer).to_have_value(FULL)
    # Adjacent points may be vertical or go back in x. Gaps never connect.
    assert lines() == [[270, 60, 135, 150], [135, 150, 90, 150], [90, 150, 90, 270], [90, 270, 315, 30]]
    layout(page)
    # Drag an unselected point with one fixed coordinate. The preview must
    # follow that coordinate and stay out of the submitted answer until drop.
    page.mouse.move(*point(grid, 0, .005))
    page.mouse.down()
    page.mouse.move(*point(grid, 1, -.025), steps=4)
    expect(page.get_by_role('status')).to_contain_text('Release to place B at (0, -0.025)')
    expect(answer).to_have_value(FULL)
    assert lines()[0][-2:] == [135, 330] and len(events()) == 6
    page.mouse.up()
    expect(answer).to_have_value(FULL.replace('0,0.005', '0,-0.025'))
    expect(xy('x for B')).to_be_disabled()
    button('Undo move').click()
    expect(answer).to_have_value(FULL)
    button('Clear point').click()
    expect(answer).to_have_value(FULL.replace('0,0.005', '-'))
    assert len(lines()) == 2
    button('Undo move').click()
    expect(answer).to_have_value(FULL)
    count = len(events())
    page.mouse.move(*point(grid, 1.5, .02))
    page.mouse.down()
    page.mouse.move(*point(grid, 0, 0), steps=3)
    page.mouse.up()
    expect(answer).to_have_value(FULL)
    assert len(events()) == count
    button('Start over').click()
    expect(answer).to_have_value('')
    expect(button('E (2, 0.025) · Given')).to_be_visible()
    assert lines() == []
    button('Undo move').click()
    expect(answer).to_have_value(FULL)
    # Invalid raw text never gets overwritten by a click. Givens remain visible.
    for bad in ['-;1,.01;-;-;-', '-;-;0,.001;-;-', '1.5,.015;-;-;-;-',
                '-;0,.01;−\u00a0.25,.005;-;-', SPLIT]:
        answer.fill(bad)
        expect(page.get_by_role('status')).to_contain_text('Check the pairs')
        expect(button('Place B')).to_be_disabled()
        expect(button('A (1.5, 0.02) · Given')).to_be_visible()
        expect(grid.locator('rect:visible')).to_have_count(2)
        grid.press('Enter')
        page.touchscreen.tap(*point(grid, 0, 0))
        expect(answer).to_have_value(bad)
    answer.fill(PASTED)
    expect(button('C (-0.25, 0.005)')).to_be_visible()
    expect(button('Undo move')).to_be_disabled()
    # The rendered answer must restore partial input without silently
    # joining a decimal or writing a new answer during initialization.
    answer, grid = mount(page, data['split'])
    expect(answer).to_have_value(SPLIT)
    expect(button('Place B')).to_be_disabled()
    expect(page.get_by_role('status')).to_contain_text('Check the pairs')
    answer, grid = mount(page, data['pasted'])
    expect(answer).to_have_value(PASTED)
    expect(button('D (—, -0.015)')).to_have_attribute('aria-pressed', 'true')
    button('C (-0.25, 0.005)').click()
    grid.press('ArrowLeft')
    grid.press('Space')
    expect(answer).to_have_value('1.5,0.02;0,0.01;-0.5,0.005;-;2,0.025')
    answer, grid = mount(page, data['invalid'])
    expect(button('Place B')).to_be_disabled()
    button('Start over').click()
    expect(answer).to_have_value('')
    for prop in ['readOnly', 'disabled']:
        answer, grid = mount(page, data['saved'])
        expect(answer).to_have_value(FULL)
        assert len(lines()) == 4
        answer.evaluate('(el,key)=>el[key]=true', prop)
        expect(button('Place B')).to_be_disabled()
        expect(button('Start over')).to_be_disabled()
        grid.press('ArrowUp')
        grid.press('Enter')
        page.touchscreen.tap(*point(grid, 1, 0))
        expect(answer).to_have_value(FULL)
        assert events() == []
    answer, grid = mount(page, data['dense'])
    layout(page)
    grid.press('ArrowRight')
    grid.press('ArrowUp')
    grid.press('Enter')
    expect(answer).to_have_value('-99999.998,99999.96' + ';-' * 11)
    for _ in range(2):
        grid.press('Enter')
    expect(answer).to_have_value('-99999.998,99999.96' + ';-99999.999,99999.959' * 2 + ';-' * 9)
    page.locator('.fp-board').evaluate("el=>el.style.width='230px'")
    layout(page)


def models(page, case):
    # Mounting an entire editor model must not reveal the private key or
    # grading policy. The author uses an unlocked copy and explicit initial data.
    mount(page, case)
    result = page.evaluate("""item=>{
        const api=window.FigurePoints;
        const host=document.createElement('div');
        const other=document.createElement('div');
        api.mount(host,item);
        api.mount(other,{...item,targets:[],scoring:'secret',answer:'secret'});
        if (host.innerHTML!==other.innerHTML) return false;
        const deferred=api.mount(document.createElement('div'),item);
        const state=deferred.read();
        state[0][0]=1;
        if(deferred.read()[0][0]!==1.5) return false;
        deferred.choose(0);
        const graph={...item.graph,locks:item.graph.locks.map(()=>[null,null])};
        window.changes=[];
        const teacher=document.createElement('div');
        document.body.replaceChildren(teacher);
        window.player=api.mount(teacher,{...item,graph},{initial:api.encode(item.targets),teacher:true,onChange:points=>{
            changes.push(structuredClone(points));
            points[0][0]=9;
        }});
        return true;
    }""", ITEM)
    assert result
    expect(page.get_by_role('button', name='Clear point')).to_have_count(0)
    expect(page.get_by_label('x for A')).to_be_enabled()
    page.get_by_label('x for A').select_option('0')
    page.get_by_role('button', name='Place A', exact=True).click()
    assert page.evaluate('player.read()[0]') == [0, .02]
    page.get_by_role('button', name='Restore points').click()
    assert page.evaluate('player.read()') == [p[:2] for p in ITEM['targets']]
    assert len(page.evaluate('changes')) == 2


def fine_grid(page, case, connected, touch=False):
    answer, grid = mount(page, case)
    expect(grid.locator('.fp-segments line')).to_have_count(int(connected))
    undo = page.get_by_role('button', name='Undo move', exact=True)

    def geometry():
        return grid.evaluate("""el=>{
            el.scrollIntoView({block:'center'});
            const m=el.getScreenCTM(),p=new DOMPoint(180,180).matrixTransform(m);
            return [p.x,p.y,9*m.a];
        }""")

    x, y, step = geometry()
    if page.viewport_size['width'] == 320:
        assert step < 7
    if touch:
        session = page.context.new_cdp_session(page)

        def send(phase, *xy):
            session.send('Input.dispatchTouchEvent', {'type': phase,
                'touchPoints': [{'x': xy[0], 'y': xy[1]}] if xy else []})

        down = lambda a, b: send('touchStart', a, b)
        move = lambda a, b: send('touchMove', a, b)
        up = lambda: send('touchEnd')
    else:
        def down(a, b):
            page.mouse.move(a, b)
            page.mouse.down()
        move = page.mouse.move
        up = page.mouse.up

    # At 40 intervals the painted edge extends into the next tick's cell.
    # A tap there selects A without accidentally answering C.
    edge = round(x - .625*step)
    down(edge, y)
    up()
    expect(page.get_by_role('button', name='A (5, 5)', exact=True)).to_have_attribute('aria-pressed', 'true')
    expect(answer).to_have_value(PLATEAU)
    expect(undo).to_be_disabled()
    assert not page.evaluate('events')
    # An intentional tap on the neighboring empty tick still places C.
    page.get_by_role('button', name='C —', exact=True).click()
    x, y, step = geometry()
    page.touchscreen.tap(x-step, y)
    expect(answer).to_have_value('5,5;5.25,5;4.75,5')
    undo.click()
    expect(answer).to_have_value(PLATEAU)

    # Grab A while B is selected and its transparent handle covers A.
    # Both center and edge drags must preserve X for a one-tick Y move.
    for offset in (0, .625):
        page.get_by_role('button', name='B (5.25, 5)', exact=True).click()
        x, y, step = geometry()
        grab = round(x - offset*step)
        count = page.evaluate('events.length')
        down(grab, y)
        move(grab, y-step)
        expect(page.get_by_role('status')).to_contain_text('Release to place A at (5, 5.25)')
        expect(answer).to_have_value(PLATEAU)
        up()
        expect(answer).to_have_value('5,5.25;5.25,5;-')
        assert page.evaluate('events.length') == count + 2
        undo.click()
        expect(answer).to_have_value(PLATEAU)
        expect(undo).to_be_disabled()

    # Returning to the original tick creates no response or Undo entry.
    count = page.evaluate('events.length')
    x, y, step = geometry()
    down(x, y)
    move(x-step, y)
    expect(page.get_by_role('status')).to_contain_text('Release to place A at (4.75, 5)')
    move(x, y)
    up()
    expect(answer).to_have_value(PLATEAU)
    expect(undo).to_be_disabled()
    assert page.evaluate('events.length') == count


def touch_drag(page, case):
    session = page.context.new_cdp_session(page)

    def touch(phase, *xy):
        session.send('Input.dispatchTouchEvent', {'type': phase,
            'touchPoints': [{'x': xy[0], 'y': xy[1]}] if xy else []})

    for cancel in [True, False]:
        answer, grid = mount(page, case)
        page.get_by_role('button', name='C (-0.5, 0.005)').click()
        touch('touchStart', *point(grid, 0, .005))
        touch('touchMove', *point(grid, 1, -.02))
        expect(page.get_by_role('status')).to_contain_text('Release to place B at (0, -0.02)')
        expect(answer).to_have_value(FULL)
        assert not page.evaluate('events')
        touch('touchCancel' if cancel else 'touchEnd')
        expect(answer).to_have_value(FULL if cancel else FULL.replace('0,0.005', '0,-0.02'))
        assert len(page.evaluate('events')) == (0 if cancel else 2)
    # Givens must allow scrolling, even in the middle of the graph.
    answer, grid = mount(page, case)
    page.evaluate("""()=>{
        document.body.style.padding='500px 0 1200px';
        document.querySelector('.fp-board svg').scrollIntoView({block:'center'});
    }""")
    before = page.evaluate('scrollY')
    x, y = point(grid, 1.5, .02)
    touch('touchStart', x, y)
    for i in range(1, 10):
        touch('touchMove', x, y-i*7)
    touch('touchEnd')
    page.wait_for_function('before=>scrollY>before+20', arg=before)
    expect(answer).to_have_value(FULL)
    assert not page.evaluate('events')


if __name__ == '__main__':
    data = dict(fresh=native(), saved=native(saved=FULL), invalid=native(saved='-;0,.001;-;-;-'), dense=native(DENSE),
                pasted=native(saved=PASTED), split=native(saved=SPLIT))
    fine = native(FINE, saved=PLATEAU)
    separate = native(dict(FINE, graph=dict(FINE['graph'], connect=False)), saved=PLATEAU)
    with sync_playwright() as pw:
        engine = os.environ.get('BROWSER', 'chromium')
        browser = getattr(pw, engine).launch()
        for width in (320, 1180):
            page = browser.new_page(offline=True, viewport={'width': width, 'height': 820}, has_touch=True)
            page.set_default_timeout(4500)
            errors = []
            page.on('pageerror', lambda error: errors.append(str(error)))
            check(page, data)
            check_trial_reset(page, data['fresh'], ITEM, 'B')
            models(page, data['fresh'])
            fine_grid(page, fine, True)
            fine_grid(page, separate, False)
            if engine == 'chromium':
                touch_drag(page, data['saved'])
                fine_grid(page, fine, True, touch=True)
            assert not errors, errors
            page.close()
            print(engine, width, 'px real scales, givens, gaps, locked drag, native input, read-only and private model passed')
        browser.close()
