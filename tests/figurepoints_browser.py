"""Exercise the native coordinate player's filtered markup, input and restore paths offline."""
import json
import os
from pathlib import Path
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright


def mount(page, case):
    # Isolate the native script and pointer capture state for each question.
    page.goto('about:blank')
    page.set_content(case['html'])
    page.evaluate("""scripts=>{
        window.events=[];
        window.initstack=[];
        for (const type of ['input','change']) document.addEventListener(type,e=>{
            events.push([e.target.id,type,e.target.value]);
        });
        for (let i=0;i<2;i++) {
            scripts.forEach(src=>window.eval(src));
            while (initstack.length) initstack.shift()();
        }
    }""", case['js'])
    assert page.evaluate('events') == []
    assert page.locator('.fp-board').count() == 1
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    return page.locator('#qn0'), page.locator('.fp-board svg')


def bind_trial(page, source):
    """Mount real Studio reset controls around a filtered response, with no scoring requests."""
    js = Path(__file__).parents[1] / 'javascript'
    page.evaluate(r"""async ([trial,cell,sketch,plot,board,practice,source])=>{
        const url=source=>'data:text/javascript;charset=UTF-8,'+encodeURIComponent(source).replaceAll("'",'%27');
        const player=url(plot.replace(/\.\/stemstudio-plot-board\.js\?v=\d+/,url(board)));
        const script=url(trial
            .replace(/\.\/stemstudio-worksheet-practice\.js\?v=\d+/,url(practice))
            .replace(/\.\/stemstudio-cell-grading\.js\?v=\d+/,url(cell))
            .replace(/\.\/stemstudio-trial-plot\.js\?v=\d+/,player)
            .replace(/\.\/stemstudio-sketch-board\.js\?v=\d+/,url(sketch)));
        const {trialControls}=await import(script);
        const card=document.body, rendered=card.querySelector('.question');
        const node=(tag,name,parent)=>{
            const n=document.createElement(tag);
            n.textContent=name; parent.append(n);
            return n;
        };
        const button=(name,parent,fn)=>{
            const b=node('button',name,parent);
            b.type='button';b.onclick=fn;
            return b;
        };
        const api=async()=>({parts:[{credit:0,points:source.points}]});
        trialControls({card,rendered,source,api,node,button,root:card});
    }""", [(js / 'stemstudio-trial.js').read_text(), (js / 'stemstudio-cell-grading.js').read_text(),
            (js / 'stemstudio-sketch-board.js').read_text(), (js / 'stemstudio-trial-plot.js').read_text(),
            (js / 'stemstudio-plot-board.js').read_text(), (js / 'stemstudio-worksheet-practice.js').read_text(), source])


def check_trial_reset(page, case, source, first):
    answer, grid = mount(page, case)
    bind_trial(page, source)
    undo = page.get_by_role('button', name='Undo move')
    for blank in [True, False]:
        grid.press('Enter')
        expect(answer).not_to_have_value('')
        if blank:
            page.get_by_role('button', name='Start over').click()
            expect(answer).to_have_value('')
        # Regular blur and redundant external updates must preserve Undo.
        answer.evaluate("""box=>{
            for (const type of ['input','change']) box.dispatchEvent(new Event(type,{bubbles:true}));
        }""")
        page.get_by_role('button', name='Check trial score').click()
        expect(undo).to_be_enabled()
        page.get_by_role('button', name='Reset response').click()
        expect(answer).to_have_value('')
        expect(undo).to_be_disabled()
        expect(page.get_by_role('button', name='Place '+first, exact=True)).to_be_enabled()
    grid.press('Enter')
    expect(undo).to_be_enabled()
    undo.click()
    expect(answer).to_have_value('')


def point(grid, x, y, *, scroll=True):
    if scroll:
        grid.scroll_into_view_if_needed()
    return grid.evaluate("""(el,[x,y])=>{
        const p=new DOMPoint((10+x)*18,(10-y)*18).matrixTransform(el.getScreenCTM());
        return [p.x,p.y];
    }""", [x, y])


def check(page, data):
    def button(name):
        return page.get_by_role('button', name=name, exact=True)

    answer, grid = mount(page, data['fresh'])
    expect(button('Undo move')).to_be_disabled()
    expect(button('X —')).to_have_attribute('aria-pressed', 'true')
    grid.focus()
    for key in ['ArrowLeft']*3+['ArrowUp']*2:
        grid.press(key)
    expect(grid).to_have_accessible_name('Coordinate grid, -10 to 10. X cursor (-3, 2). Arrow keys move. Enter places the point.')
    expect(answer).to_have_value('')
    grid.press('Enter')
    expect(answer).to_have_value('-3,2;-')
    expect(button('Z —')).to_have_attribute('aria-pressed', 'true')
    expect(page.get_by_role('status')).to_contain_text('Next, plot Z')
    page.get_by_label('x for Z').select_option('4')
    page.get_by_label('y for Z').select_option('-5')
    # Pending moves and the auxiliary selects must not trigger assessment saves.
    assert page.evaluate('events') == [['qn0', 'input', '-3,2;-'], ['qn0', 'change', '-3,2;-']]
    button('Place Z').click()
    expect(answer).to_have_value('-3,2;4,-5')
    button('Clear point').click()
    expect(answer).to_have_value('-3,2;-')
    button('Undo move').click()
    expect(answer).to_have_value('-3,2;4,-5')
    button('Start over').click()
    expect(answer).to_have_value('')
    button('Undo move').click()
    expect(answer).to_have_value('-3,2;4,-5')
    grid.press('ArrowUp')
    grid.press('Escape')
    grid.press('Space')
    expect(answer).to_have_value('-3,2;4,-5')
    answer.fill('2,3;−8,0')
    expect(button('Z (-8, 0)')).to_be_visible()
    expect(button('Undo move')).to_be_disabled()
    pasted = '−3,\u00a02;\t4,\u202f−5'
    answer.fill(pasted)
    expect(button('X (-3, 2)')).to_be_visible()
    expect(button('Z (4, -5)')).to_be_visible()
    expect(answer).to_have_value(pasted)
    answer.fill('-3,2;1\t0,-5')
    expect(button('Place Z')).to_be_disabled()
    answer.fill('2,3;')
    expect(page.get_by_role('status')).to_contain_text('Check your answer format')
    expect(button('Place Z')).to_be_disabled()
    grid.press('Enter')
    expect(answer).to_have_value('2,3;')
    button('Start over').click()
    expect(answer).to_have_value('')

    answer, grid = mount(page, data['saved'])
    expect(button('X (-3, 2)')).to_be_visible()
    expect(button('Z —')).to_be_visible()
    button('Z —').click()
    page.touchscreen.tap(*point(grid, 4, -5))
    expect(answer).to_have_value('-3,2;4,-5')
    assert page.evaluate('events') == [['qn0', 'input', '-3,2;4,-5'], ['qn0', 'change', '-3,2;4,-5']]
    page.mouse.move(*point(grid, 4, -5))
    page.mouse.down()
    page.mouse.move(*point(grid, -10, 10), steps=3)
    expect(answer).to_have_value('-3,2;4,-5')
    page.mouse.up()
    expect(answer).to_have_value('-3,2;-10,10')
    page.mouse.move(*point(grid, -10, 10))
    page.mouse.down()
    page.mouse.move(1, 1)
    page.mouse.up()
    expect(page.get_by_role('status')).to_have_text('Move cancelled.')
    expect(answer).to_have_value('-3,2;-10,10')

    for prop in ['readOnly', 'disabled']:
        answer, grid = mount(page, data['full'])
        answer.evaluate('(el,prop)=>el[prop]=true', prop)
        expect(button('Place X')).to_be_disabled()
        expect(button('Clear point')).to_be_disabled()
        expect(button('Start over')).to_be_disabled()
        grid.press('ArrowLeft')
        grid.press('Enter')
        page.touchscreen.tap(*point(grid, 7, 1))
        expect(answer).to_have_value('-3,2;4,-5')
        assert page.evaluate('events') == []
        assert grid.evaluate('el=>getComputedStyle(el).touchAction') == 'auto'

    answer, grid = mount(page, data['invalid'])
    expect(answer).to_have_value('0,2;11,4')
    expect(button('Place X')).to_be_disabled()
    button('Start over').click()
    expect(answer).to_have_value('')
    answer, grid = mount(page, data['positive'])
    for key in ['ArrowLeft']+['ArrowUp']*3+['Enter']:
        grid.press(key)
    expect(answer).to_have_value('0,2')
    answer, grid = mount(page, data['long'])
    answer.fill(';'.join(['-10,10']*12))
    expect(button('L (-10, 10)')).to_be_visible()
    page.locator('.fp-board').evaluate("el=>el.style.width='230px'")
    assert page.locator('.fp-board select').evaluate_all("els=>els.every(el=>el.offsetWidth>=68)")
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    button('L (-10, 10)').click()
    expect(grid.locator('g text').last).to_have_text('L')
    assert grid.locator('g text').count() == 12


def clipped_pointer(page, data):
    # Keep just the lower part of the grid on screen. A keyboard focus
    # correction must not move the target underneath a tap or a drag.
    answer, grid = mount(page, data['fresh'])
    before = grid.evaluate("""el=>{
        document.body.style.padding='500px 0 1200px';
        const r=el.getBoundingClientRect();
        scrollBy(0,r.top+r.height/3);
        return scrollY;
    }""")
    assert grid.evaluate("el=>el.getBoundingClientRect().top<0")

    def still():
        page.evaluate("()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(()=>resolve())))")
        assert page.evaluate('scrollY') == before

    page.touchscreen.tap(*point(grid, -3, -2, scroll=False))
    expect(answer).to_have_value('-3,-2;-')
    still()
    page.mouse.click(*point(grid, 5, -3, scroll=False))
    expect(answer).to_have_value('-3,-2;5,-3')
    still()
    page.mouse.down()
    page.mouse.move(*point(grid, 6, -6, scroll=False), steps=3)
    still()
    page.mouse.up()
    expect(answer).to_have_value('-3,-2;6,-6')
    still()


def touch_drag(page, data):
    cdp = page.context.new_cdp_session(page)
    def touch(phase, *xy):
        cdp.send('Input.dispatchTouchEvent', {'type': phase,
            'touchPoints': [{'x': xy[0], 'y': xy[1]}] if xy else []})

    def scrollable(case, locked=False):
        answer, grid = mount(page, case)
        page.evaluate("""locked=>{
            document.body.style.padding='500px 0 1200px';
            document.getElementById('qn0').readOnly=locked;
            document.querySelector('.fp-board svg').scrollIntoView({block:'center'});
        }""", locked)
        return answer, grid, page.evaluate('scrollY')

    # A vertical swipe through an empty intersection or over a locked
    # point must scroll the assignment without touching a saved answer.
    for name, location, locked in [('fresh', (0, 0), False), ('saved', (5, -3), False),
                                   ('saved', (-3, 2), True)]:
        answer, grid, before = scrollable(data[name], locked)
        initial = answer.input_value()
        x, y = point(grid, *location)
        touch('touchStart', x, y)
        for i in range(1, 11):
            touch('touchMove', x, y-i*7)
        touch('touchEnd')
        page.wait_for_function('start=>scrollY>start+20', arg=before)
        expect(answer).to_have_value(initial)
        assert page.evaluate('events') == []

    # Even a sideways swipe, which may never trigger native pointercancel,
    # shouldn't place a point. Mouse dragging on empty space still works.
    answer, grid, before = scrollable(data['fresh'])
    x, y = point(grid, 0, 0)
    touch('touchStart', x, y)
    touch('touchMove', x+60, y)
    touch('touchEnd')
    expect(answer).to_have_value('')
    assert page.evaluate('events') == []
    page.mouse.move(x, y)
    page.mouse.down()
    page.mouse.move(*point(grid, -3, 2))
    page.mouse.up()
    expect(answer).to_have_value('-3,2;-')

    for cancel in [True, False]:
        answer, grid, before = scrollable(data['saved'])
        # The selected letter is Z, but dragging the visible X must move X.
        page.get_by_role('button', name='Z —', exact=True).click()
        grid.evaluate("""el=>{
            window.originalDot=el.querySelector('g g circle');
            window.originalHit=document.querySelector('.fp-handle');
        }""")
        touch('touchStart', *point(grid, -3, 2))
        touch('touchMove', *point(grid, 1, -4))
        expect(page.get_by_role('status')).to_contain_text('Release to place X at (1, -4)')
        expect(answer).to_have_value('-3,2;-')
        assert page.evaluate('events') == []
        touch('touchCancel' if cancel else 'touchEnd')
        expect(answer).to_have_value('-3,2;-' if cancel else '1,-4;-')
        assert page.evaluate('events') == ([] if cancel else [['qn0', 'input', '1,-4;-'], ['qn0', 'change', '1,-4;-']])
        assert page.evaluate('scrollY') == before
        assert page.evaluate('originalDot.isConnected && originalHit.isConnected')
        if cancel:
            expect(page.get_by_role('button', name='Z —', exact=True)).to_have_attribute('aria-pressed', 'true')


if __name__ == '__main__':
    fixture = Path(__file__).with_name('figurepoints_question.php')
    data = json.loads(check_output([os.environ.get('PHP_BIN', 'php'), str(fixture), '--browser']))
    with sync_playwright() as api:
        for engine in os.environ.get('ENGINES', os.environ.get('BROWSER', 'chromium')).split(','):
            browser = getattr(api, engine).launch()
            for width in [320, 1180]:
                page = browser.new_page(viewport={'width': width, 'height': 820}, has_touch=True)
                page.set_default_timeout(4000)
                errors = []
                page.on('pageerror', lambda err: errors.append(str(err)))
                check(page, data)
                check_trial_reset(page, data['fresh'], dict(type='figurepoints', labels='XZ', min=-10, max=10,
                                  prompt='Plot the points.', targets=[[-3, 2, 3], [4, -5, 1]], points=4, scoring='axis'), 'X')
                clipped_pointer(page, data)
                if engine == 'chromium':
                    touch_drag(page, data)
                assert not errors, errors
                page.close()
                print(engine, width, 'px · plotting, editing, restoring and locking passed')
            browser.close()
