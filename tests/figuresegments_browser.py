"""Exercise the shared book and native line-segment player without a network."""
import json
import os
from pathlib import Path
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright

from figurepoints_browser import bind_trial


X = dict(label='Time (s)', min=0, max=10, step=1, divisions=2)
Y = dict(label='Elevation (m)', min=-2, max=2, step=0.5, divisions=2)
GRAPH = dict(mode='segments', pick='many', x=X, y=Y, vertices=[[0, -2], [0.5, 0], [1, 0], [8, 0.25], [10, 2]])
SPEC = dict(labels='ZKAPD', graph=GRAPH)


def native(saved=None, one=False):
    item = dict(SPEC, type='figurepoints', prompt='Choose the matching intervals.', points=5,
                targets=[[1, 3], [3, 1]], scoring='segment')
    if one:
        item.update(graph=dict(GRAPH, pick='one'), targets=[[2, 1]], scoring='all')
    fixture = Path(__file__).with_name('figuresegments_question.php')
    return json.loads(check_output([os.environ.get('PHP_BIN', 'php'), str(fixture), '--item'],
                                   input=json.dumps(dict(item=item, saved=saved)).encode()))


def mount(page, case):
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
    board = page.locator('.fseg-board')
    assert board.count() == 1
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert board.get_by_role('img').count() == 1
    return page.locator('#qn0'), board


def choice(board, pair):
    return board.locator('.fseg-choice[data-segment="' + pair + '"]')


def tap_line(page, board, pair, fraction=0.5):
    board.locator('svg').scroll_into_view_if_needed()
    x, y = board.locator('.fseg-line[data-segment="' + pair + '"]').evaluate("""(line,t)=>{
        const x=line.x1.baseVal.value*(1-t)+line.x2.baseVal.value*t;
        const y=line.y1.baseVal.value*(1-t)+line.y2.baseVal.value*t;
        const p=new DOMPoint(x,y).matrixTransform(line.getScreenCTM());
        return [p.x,p.y];
    }""", fraction)
    page.touchscreen.tap(x, y)


def fit(board):
    assert board.evaluate("""root=>root.scrollWidth<=root.clientWidth+1 &&
        [...root.querySelectorAll('button')].every(b=>b.type==='button' &&
            b.getBoundingClientRect().height>=44 && b.scrollWidth<=b.clientWidth+1)""")
    collisions = board.evaluate("""root=>{
        const plot=root.querySelector('svg').getBoundingClientRect();
        const text=[...root.querySelectorAll('svg text')].map(el=>[el.textContent,el.getBoundingClientRect()]);
        const bad=[];
        for (const [i,[s,a]] of text.entries()) {
            if (a.left<plot.left-1 || a.right>plot.right+1 || a.top<plot.top-1 || a.bottom>plot.bottom+1) bad.push(s);
            for (const [t,b] of text.slice(i+1)) {
                if (Math.min(a.right,b.right)-Math.max(a.left,b.left)>1 &&
                    Math.min(a.bottom,b.bottom)-Math.max(a.top,b.top)>1) bad.push([s,t]);
            }
        }
        return bad;
    }""")
    assert not collisions, collisions


def check_native(page, data):
    box, board = mount(page, data['many'])
    fit(board)
    expect(board.get_by_role('group', name='Choose all that apply')).to_be_visible()
    expect(board.get_by_role('button', name='ZK, (0, -2) to (0.5, 0)', exact=True)).to_be_visible()
    assert board.locator('.fseg-values').all_text_contents() == [
        '(0, -2) → (0.5, 0)', '(0.5, 0) → (1, 0)', '(1, 0) → (8, 0.25)', '(8, 0.25) → (10, 2)']
    assert box.input_value() == 'Dp,\u00a0kz'
    expect(board.get_by_role('status')).to_have_text('Selected ZK, PD.')
    assert board.locator('.fseg-on.fseg-line').count() == 2
    undo = board.get_by_role('button', name='Undo')
    expect(undo).to_be_disabled()
    tap_line(page, board, 'KA')
    expect(box).to_have_value('ZK,KA,PD')
    assert page.evaluate('events') == [['qn0', 'input', 'ZK,KA,PD'], ['qn0', 'change', 'ZK,KA,PD']]
    undo.press('Enter')
    assert box.input_value() == 'Dp,\u00a0kz'
    choice(board, 'AP').press('Space')
    expect(choice(board, 'AP')).to_be_focused()
    expect(choice(board, 'AP')).to_have_attribute('aria-pressed', 'true')
    expect(box).to_have_value('ZK,AP,PD')
    assert board.locator('.fseg-halo.fseg-focus[data-segment=AP]').count() == 1
    tap_line(page, board, 'KA', 1)
    expect(box).to_have_value('ZK,AP,PD')
    expect(board.get_by_role('status')).to_contain_text('Tap farther')
    board.get_by_role('button', name='Clear selection').tap()
    expect(box).to_have_value('')
    undo.tap()
    expect(box).to_have_value('ZK,AP,PD')
    box.fill('pA, A')
    expect(undo).to_be_disabled()
    expect(choice(board, 'AP')).to_be_disabled()
    tap_line(page, board, 'ZK')
    assert box.input_value() == 'pA, A'
    box.fill('pA, ak')
    expect(choice(board, 'KA')).to_have_attribute('aria-pressed', 'true')
    expect(choice(board, 'AP')).to_have_attribute('aria-pressed', 'true')
    choice(board, 'ZK').click()
    expect(box).to_have_value('ZK,KA,AP')
    undo.click()
    assert box.input_value() == 'pA, ak'

    box, board = mount(page, data['partial'])
    assert box.input_value() == 'ZK,'
    expect(board.get_by_role('status')).to_contain_text('Check')
    expect(choice(board, 'KA')).to_be_disabled()
    board.get_by_role('button', name='Clear selection').click()
    expect(choice(board, 'KA')).to_be_enabled()
    board.get_by_role('button', name='Undo').click()
    expect(box).to_have_value('ZK,')
    expect(choice(board, 'KA')).to_be_disabled()

    box, board = mount(page, data['one'])
    expect(board.get_by_role('group', name='Choose one segment')).to_be_visible()
    tap_line(page, board, 'PD')
    expect(box).to_have_value('PD')
    choice(board, 'ZK').press('Enter')
    expect(box).to_have_value('ZK')
    choice(board, 'ZK').tap()
    expect(box).to_have_value('')
    board.get_by_role('button', name='Undo').click()
    expect(box).to_have_value('ZK')
    box.fill('ZK,KA')
    expect(choice(board, 'KA')).to_be_disabled()
    box.fill('pD')
    expect(choice(board, 'PD')).to_have_attribute('aria-pressed', 'true')


def check_locks(page, case):
    box, board = mount(page, case)
    choice(board, 'KA').press('Enter')
    page.evaluate("""()=>{
        window.fs=document.createElement('fieldset');
        const box=document.getElementById('qn0');
        box.before(fs);fs.append(box);
        events.length=0;
    }""")
    for lock in ['disabled', 'readOnly', 'fieldset', 'data-readonly-question']:
        board.evaluate("""(root,kind)=>{
            const box=document.getElementById('qn0');
            if (kind==='fieldset') fs.disabled=true;
            else if (kind==='data-readonly-question') fs.setAttribute(kind,'');
            else box[kind]=true;
            // Simulate a stale click before the observer has fired.
            root.querySelectorAll('button').forEach(b=>b.onclick());
        }""", lock)
        expect(board.get_by_role('status')).to_contain_text('Answer locked.')
        assert board.locator('button:enabled').count() == 0
        tap_line(page, board, 'PD')
        expect(box).to_have_value('KA')
        assert page.evaluate('events') == []
        page.evaluate("""kind=>{
            if (kind==='fieldset') fs.disabled=false;
            else if (kind==='data-readonly-question') fs.removeAttribute(kind);
            else document.getElementById('qn0')[kind]=false;
        }""", lock)
        expect(choice(board, 'AP')).to_be_enabled()
    board.get_by_role('button', name='Undo').click()
    expect(box).to_have_value('')


def check_trial_reset(page, case):
    box, board = mount(page, case)
    bind_trial(page, dict(SPEC, graph=dict(GRAPH, pick='one'), type='figurepoints', points=1,
                         prompt='Pick a segment', scoring='all', targets=[[1, 1]]))
    undo = board.get_by_role('button', name='Undo')
    for blank in [True, False]:
        choice(board, 'KA').click()
        if blank:
            choice(board, 'KA').click()
        expect(box).to_have_value('' if blank else 'KA')
        page.get_by_role('button', name='Check trial score').click()
        expect(undo).to_be_enabled()
        page.get_by_role('button', name='Reset response').click()
        expect(box).to_have_value('')
        expect(undo).to_be_disabled()
        expect(board.get_by_role('status')).to_have_text('No segment selected.')


def check_fallback(page, case):
    box, board = mount(page, case)
    expect(box).to_have_accessible_name('Question 1 Selected segments')
    help_box = board.locator('details')
    expect(help_box.locator('p').first).to_be_hidden()
    summary = help_box.locator('summary')
    expect(summary).to_have_text('Graph coordinates and typing help')
    summary.press('Enter')
    expect(help_box.locator('p').first).to_be_visible()
    expect(help_box).to_contain_text('The line connects Z (0, -2), K (0.5, 0)')
    expect(help_box).to_contain_text('Separate pairs with commas.')
    page.evaluate("""spec=>{
        window.host=document.querySelector('[id^=figuresegments_]');
        window.box=document.getElementById('qn0');
        window.detailsText=[...host.querySelectorAll('details p')];
        window.link=document.createElement('a');
        link.href='#qn0';link.textContent='Go to answer';link.setAttribute('aria-label','Return to answer');
        detailsText[2].append(link);
        window.first=FigureSegments.attach(host,box,spec);
        first.destroy();
    }""", SPEC)
    assert board.count() == 0
    assert page.evaluate('detailsText.every((p,i)=>host.children[i]===p)')
    expect(page.get_by_role('link', name='Return to answer')).to_be_visible()
    page.evaluate("""spec=>{
        FigureSegments.mount(host,spec,{input:box});
        window.live=FigureSegments.mount(host,spec,{input:box});
        first.destroy();
    }""", SPEC)
    assert board.count() == 1
    assert help_box.count() == 1
    assert page.evaluate('detailsText.every((p,i)=>host.querySelectorAll("details p")[i]===p)')
    assert page.evaluate('events') == []
    summary.press('Space')
    expect(page.get_by_role('link', name='Return to answer')).to_have_attribute('href', '#qn0')
    assert page.evaluate('host.querySelector("a")===link')
    page.evaluate('live.destroy()')
    assert page.evaluate('detailsText.every((p,i)=>host.children[i]===p)')
    assert box.input_value() == 'Dp,\u00a0kz'


def check_book(page):
    page.goto('about:blank')
    page.set_content('<main></main>')
    source = Path(__file__).parents[1] / 'assessment/libs/figuresegments.js'
    page.add_script_tag(content=source.read_text())
    page.evaluate("""spec=>{
        window.notes=[];
        window.host=document.createElement('section');
        window.preview=FigureSegments.mount(host,spec,{teacher:true,initial:'dp,zK',onChange:value=>{
            notes.push(value?.slice()??null); value?.pop();
        }});
        document.querySelector('main').append(host);
    }""", SPEC)
    board = page.locator('.fseg-board')
    expect(board.locator('.fseg-heading')).to_have_text('Model answer · Choose all that apply')
    assert page.evaluate('preview.read()') == [1, 4]
    assert page.evaluate('notes') == []
    choice(board, 'KA').tap()
    assert page.evaluate('preview.read()') == [1, 2, 4]
    assert page.evaluate('notes') == [[1, 2, 4]]
    page.evaluate("""spec=>{
        window.oldChoice=host.querySelector('button');
        window.practice=FigureSegments.mount(host,spec,{initial:'K A',onChange:v=>notes.push(v)});
        preview.destroy();
        oldChoice.click();
    }""", SPEC)
    assert board.count() == 1
    assert page.evaluate('practice.read()') is None
    assert page.evaluate('notes') == [[1, 2, 4]]
    board.get_by_role('button', name='Clear selection').tap()
    board.get_by_role('button', name='Undo').click()
    assert page.evaluate('notes') == [[1, 2, 4], [], None]
    assert 'Model answer' not in board.inner_text()
    page.evaluate("""spec=>{
        practice.destroy();
        const fieldset=document.createElement('fieldset');
        window.box=document.createElement('input');
        box.value='KZ'; fieldset.append(box);
        window.bound=FigureSegments.attach(host,box,spec);
        document.body.append(fieldset);
    }""", SPEC)
    expect(choice(board, 'KA')).to_be_enabled()
    choice(board, 'KA').press('Enter')
    assert page.evaluate('box.value') == 'ZK,KA'
    page.evaluate('box.parentElement.disabled=true')
    expect(choice(board, 'KA')).to_be_disabled()
    page.evaluate('box.parentElement.disabled=false')
    expect(choice(board, 'KA')).to_be_enabled()
    page.evaluate('bound.destroy()')
    assert board.count() == 0


def dense(page):
    labels = 'ABCDEFGHIJKL'
    x = dict(X, min=-99999.999, max=-99999.959, step=0.002)
    y = dict(Y, min=-88888.889, max=-88888.849, step=0.004, divisions=4)
    for shape in ['level', 'varying']:
        vertices = [[(-99999999+i)/1000, (-88888889+(40 if shape == 'varying' and i % 2 else 0))/1000]
                    for i in range(12)]
        spec = dict(labels=labels, graph=dict(GRAPH, x=x, y=y, vertices=vertices))
        page.evaluate('spec=>window.denseView=FigureSegments.mount(host,spec)', spec)
        board = page.locator('.fseg-board')
        fit(board)
        for i in range(11):
            pair = labels[i:i+2]
            tap_line(page, board, pair)
            got = page.evaluate('denseView.read()')
            assert got == list(range(1, i+2)), (shape, pair, got, board.get_by_role('status').text_content())
        # Touch coordinates may be truncated to an integer pixel. A tap on a
        # shared vertex must never add or remove an answer as a side effect.
        assert board.evaluate("""root=>{
            const lines=[...root.querySelectorAll('.fseg-line')];
            for (const line of lines.slice(1)) {
                const p=new DOMPoint(line.x1.baseVal.value,line.y1.baseVal.value).matrixTransform(line.getScreenCTM());
                line.dispatchEvent(new MouseEvent('click',{bubbles:true,clientX:Math.floor(p.x),clientY:Math.floor(p.y)}));
                if (denseView.read().length!==lines.length) return false;
            }
            return true;
        }""")
        page.evaluate('denseView.destroy()')


if __name__ == '__main__':
    data = dict(many=native('Dp,\u00a0kz'), partial=native('ZK,'), one=native(one=True))
    with sync_playwright() as api:
        for engine in os.environ.get('ENGINES', os.environ.get('BROWSER', 'chromium')).split(','):
            browser = getattr(api, engine).launch()
            for width in [320, 1180]:
                page = browser.new_page(viewport={'width': width, 'height': 820}, has_touch=True,
                                        service_workers='block')
                page.route('**/*', lambda route: route.abort())
                page.set_default_timeout(3000)
                errors = []
                page.on('pageerror', lambda e: errors.append(str(e)))
                check_native(page, data)
                check_locks(page, data['one'])
                check_trial_reset(page, data['one'])
                check_fallback(page, data['many'])
                check_book(page)
                dense(page)
                assert not errors, errors
                page.close()
                print(engine, width, 'px · segment touch, keyboard, resume, locks and dense graphs passed')
            browser.close()
