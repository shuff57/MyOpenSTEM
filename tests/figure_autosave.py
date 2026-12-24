"""Offline assessment autosaves, native rendering and grading of restored figures.

Set PHP_BIN and BROWSER. An optional first argument is the verSHion Plant height
activity export. No server, timers, compiled bundles or student records needed.
"""
import json
import os
from pathlib import Path
import re
from subprocess import check_output
import sys

from playwright.sync_api import expect, sync_playwright
from figurepoints_browser import mount, point

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / 'assess2/vue-src/src'
PLOT = dict(type='figurepoints', points=4, title='Plot two points', prompt='Plot both points.',
            labels='XZ', min=-10, max=10, targets=[[-3, 2, 3], [4, -5, 1]], scoring='axis')
GRAPH = dict(type='figurepoints', points=1, title='Plant height', prompt='Plot the measured plant heights.',
             labels='ABCD', scoring='axis', targets=[[0, 4, 1], [1, 6, 3], [2, 8, 1], [3, 8, 1]],
             graph=dict(x=dict(label='Time (weeks)', min=0, max=4, step=2, divisions=4),
                        y=dict(label='Plant height (cm)', min=0, max=10, step=2, divisions=2),
                        locks=[[0, 4], [None, None], [None, 8], [3, 8]]))


def native(item, batches):
    output = check_output([os.environ.get('PHP_BIN', 'php'), str(Path(__file__).with_suffix('.php'))],
                          input=json.dumps(dict(item=item, batches=batches)).encode(), cwd=ROOT)
    return json.loads(output)


def bind(page, params=None, question=None):
    # Run the actual tracker, queue, verification, String preprocessing and
    # serialization. Stub Vue's reactive wrapper and unrelated math only.
    component = (SOURCE/'components/question/Question.vue').read_text()
    dirty = re.search(r'^    addDirtyTrackers \(\) \{.*?^    \},', component, re.M | re.S).group()
    store = (SOURCE/'basicstore.js').read_text()
    store = store[store.index('export const store'):].replace('export const ', 'const ')
    helpers = (ROOT/'javascript/AMhelpers2.js').read_text()
    normalize = '\n'.join(re.search('^function '+name+r'\(.*?^\}', helpers, re.M | re.S).group()
                          for name in ['normalizemathunicode', 'preSubmitString'])
    page.add_script_tag(path=ROOT/'javascript/jquery.min.js')
    page.evaluate("""([storeCode,method,normalize,params,question])=>{
        const app=new Function('reactive',storeCode+
            '\\nreturn {store,actions,lastLoadedTimes,bind:({'+method+'}).addDirtyTrackers}')(x=>x);
        const {store,actions,lastLoadedTimes}=app;
        const root=document.querySelector('.question');
        root.id='questionwrap0';
        // A real assignment has a focus target after the question. If
        // the response is the last control, Tab in headless Firefox can
        // leave it focused without firing the browser's change event.
        const next=document.createElement('button');
        next.type='button';
        next.textContent='Next question';
        document.body.append(next);
        store.assessInfo={submitby:'by_question',prev_attempts:[],displaymethod:'full',
            questions:[question || {parts:[{try:0}],regen:0}]};
        if (question) window.nativeSessionApp=app;
        store.timeActive[0]=0;
        store.timeActivated[0]=lastLoadedTimes[0]=new Date();
        const preSubmitString=new Function('allParams',normalize+'\\nreturn preSubmitString;')([params, {qtype:'string'}]);
        window.imathasAssess={preSubmit:()=>false,preSubmitString};
        // There is no server here, so keep the app's own autosave timer from
        // posting. The test drains the queue itself with flush().
        actions.ensureAutosave=()=>{};
        let calls=0;
        const save=actions.doAutosave;
        actions.doAutosave=function(...args){calls++;return save.apply(this,args)};
        window.attach=()=>app.bind.call({$refs:{thisqwrap:root}});
        window.flush=()=>{
            const entries=new FormData();
            actions.clearAutosaveTimer();
            actions.addAutosaveData(entries);
            actions.markAutosavesDone();
            const result={calls,dirty:store.somethingDirty,data:Object.fromEntries(entries)};
            calls=0;
            return result;
        };
        attach();
        attach(); // A rerender must not double-bind handlers.
    }""", [store, dirty, normalize, params or {'qtype': 'string'}, question])


def flush(page, expected=None):
    result = page.evaluate('flush()')
    assert result['calls'] == (expected is not None), result
    assert not result['dirty'], result
    data = result['data']
    assert json.loads(data['autosave-tosaveqn']) == ({} if expected is None else {'0': [expected]}), data
    return data


def round_trip(page, item):
    graph = 'graph' in item
    history = []

    def load(expected, credit):
        case = native(item, history)
        assert (case['value'], case['credit']) == (expected, credit), case['value']
        box, grid = mount(page, case)
        bind(page, case['params'])
        expect(box).to_have_value(expected or '')
        flush(page)
        return box, grid

    def saved(value):
        data = flush(page, 0)
        assert data['qn0'] == value, data
        history.append(data)

    def button(name):
        return page.get_by_role('button', name=name, exact=True)

    partial = '0,4;1,6;-;3,8' if graph else '-3,2;-'
    full = '0,4;1,6;2,8;3,8' if graph else '-3,2;4,-5'
    answer, grid = load(None, None)
    for key in (['ArrowRight']*2+['ArrowUp']*6 if graph else ['ArrowLeft']*3+['ArrowUp']*2):
        grid.press(key)
    flush(page)
    grid.press('Enter')
    saved(partial)
    # After reload, immediately complete the first gap. X or B is already
    # answered. For the graph, A and D are givens and C has a locked y.
    answer, grid = load(partial, .75)
    expect(button('C (—, 8)' if graph else 'Z —')).to_have_attribute('aria-pressed', 'true')
    if graph:
        expect(page.get_by_label('y for C')).to_be_disabled()
        for key in ['ArrowDown']+['ArrowRight']*4+['Space']:
            grid.press(key)
    else:
        page.touchscreen.tap(*point(grid, 4, -5))
    saved(full)
    # Repeating the same placement must leave the meaningful undo available.
    grid.press('Enter')
    flush(page)
    button('Undo move').tap()
    saved(partial)
    button('Start over').click()
    saved('')
    answer, grid = load('', 0)
    answer.fill(full)
    grid.focus()
    saved(full)
    # Focus the saved field once, move a point without refocusing the
    # field, then undo. The restored value still needs a fresh autosave.
    answer.focus()
    grid.press('ArrowUp')
    grid.press('Enter')
    saved('0,4;1,7;2,8;3,8' if graph else '-3,3;4,-5')
    button('Undo move').click()
    saved(full)
    answer, grid = load(full, 1)
    if not graph:
        # X is selected, but a mouse drag beginning on Z must move only Z.
        page.mouse.move(*point(grid, 4, -5))
        page.mouse.down()
        page.mouse.move(*point(grid, 3, 4), steps=4)
        expect(answer).to_have_value(full)
        flush(page)
        page.mouse.up()
        saved('-3,2;3,4')
        answer, grid = load('-3,2;3,4', .75)
    for prop in ('readOnly', 'disabled'):
        answer.evaluate('(el,p)=>el[p]=true', prop)
        grid.press('Enter')
        expect(button('Start over')).to_be_disabled()
        flush(page)
        answer.evaluate('(el,p)=>el[p]=false', prop)


def specimen_round_trip(page, flower):
    targets = ['stalk', 'sepal'] if flower else ['wall', 'nucleus']
    first, second = (10, 2) if flower else (7, 3)
    item = dict(type='flower3d' if flower else 'plantcell', title='Classification', prompt='Pick two parts.',
                points=1, partial=True, targets=targets, partWeights=dict(zip(targets, [99, 1])))
    history = []

    def render(credit):
        case = native(item, history)
        assert case['credit'] == credit, (case['value'], case['credit'], credit)
        page.goto('about:blank')
        page.set_content(case['html'])
        page.evaluate("""scripts=>{
            window.initstack=[];
            for (const script of scripts) window.eval(script);
            while (initstack.length) initstack.shift()();
        }""", case['js'])
        bind(page, case['params'])
        expect(box).to_have_value(case['value'] or '')
        flush(page)

    box = page.locator('#qn0')
    choices = page.locator('.fl-plant-parts button')
    selected = page.locator('.fl-plant-parts [aria-pressed=true]')
    render(None)
    choices.nth(first-1).tap()
    history.append(flush(page, 0))
    render(.99)
    expect(selected).to_have_text('Part '+str(first))
    for space in ['\u00a0', '\u2009', '\u202f', '\u200b', '\ufeff']:
        raw = str(second)+','+space+str(first)
        box.fill(raw)
        box.press('Tab')
        expect(selected).to_have_count(2)
        expect(box).to_have_value(raw)
        batch = flush(page, 0)
        assert batch['qn0'] == raw
        history.append(batch)
        render(1)
        expect(selected).to_have_count(2)
    choices.nth(first-1).press('Enter')
    history.append(flush(page, 0))
    render(.01)
    expect(selected).to_have_text('Part '+str(second))
    choices.nth(second-1).tap()
    history.append(flush(page, 0))
    render(0)
    expect(selected).to_have_count(0)
    for invalid in (f'{second},\u00a0,{first}', f'{first}\u202f{second}', f'{second},\u2009{second}'):
        box.fill(invalid)
        box.press('Tab')
        expect(selected).to_have_count(0)
        history.append(flush(page, 0))
        render(0)
        expect(selected).to_have_count(0)


def protractor_round_trip(page):
    item = dict(type='figureangle', title='Use the scale', prompt='Draw the requested angle.', points=10,
                angle=dict(mode='draw', start=25, step=5, side='left', scale='double', readout=True),
                target=35, tolerance=0, near=dict(tolerance=5, percent=99))
    history = []
    box = page.locator('#qn0')
    ray = page.locator('.fangle-ray')

    def render(expected, credit):
        case = native(item, history)
        assert (case['value'], case['credit']) == (expected, credit), (case['value'], case['credit'])
        page.goto('about:blank')
        page.set_content(case['html'])
        page.evaluate("""scripts=>{
            window.initstack=[];
            for (const script of scripts) window.eval(script);
            while (initstack.length) initstack.shift()();
        }""", case['js'])
        bind(page, case['params'])
        expect(box).to_have_value(expected or '')
        expect(ray).to_be_enabled()
        flush(page)

    def save(expected):
        batch = flush(page, 0)
        assert batch['qn0'] == expected, batch
        history.append(batch)

    render(None, None)
    # Ordinary strings use the math normalizer. A graded figure keeps
    # the literal input, including surrounding spaces and the degree
    # sign, for the same parser the native scorer uses on reload.
    assert page.evaluate("""()=>{
        const send = imathasAssess.preSubmitString;
        return send('qn1',' 35° ')==='35degree' && send('qn0',' 35° ')===' 35° ' &&
            send('qn0','3\\t5')==='3\\t5' &&
            send('qn0','0'.repeat(31000)).length===30000;
    }""")
    ray.press('ArrowUp')
    save('30')
    render('30', .99)
    page.get_by_role('button', name='Move ray up by 5°', exact=True).tap()
    save('35')
    render('35', 1)
    for raw, credit in [('30°', .99), (' 35° ', 1), ('35\u202f°', 1), ('3\t5', 0),
                        ('3 5 °', 0), ('35degree', 0), ('34', 0), ('0', 0)]:
        box.fill(raw)
        box.press('Tab')
        save(raw)
        render(raw, credit)
    ray.press('ArrowUp')
    save('5')
    page.get_by_role('button', name='Undo', exact=True).tap()
    save('0')
    page.get_by_role('button', name='Start over', exact=True).tap()
    save('')
    render('', 0)
    ray.press('Enter')
    save('25')
    page.get_by_role('button', name='Undo', exact=True).tap()
    save('')
    render('', 0)


def measurement_round_trip(page):
    # The numeric scorer accepts Greek mu and the micro sign as prefixes.
    # Do not silently turn them into "mu", or join pasted digits.
    page.clock.install()
    # A well-formed answer can be incorrect. Syntax checks must not
    # reveal the grade or warn just because the measurement differs.
    malformed = {'1e4 muL', '2\t0 m', '2\u202f0 m', '2\u200b0 m', '2\t0', '2\u20090', '++20 m'}
    cases = [
        ('10', 'mL', [
            ('1e4 μL', '1e4 μL', 1), ('10000 µL', '10000 µL', 1),
            ('1e4\u2009µL', '1e4\u2009µL', 1), ('10 cm³', '10 cm^3', 1),
            ('1e4 muL', '1e4 muL', 0), ('10 μL', '10 μL', 0),
            ('10 cubic cm', '10 cubic cm', 1), ('+1e4μL', '+1e4μL', 1),
        ]),
        ('6', 'N', [('6 kg·m/s²', '6 kg*m/s^2', 1), ('6\tkg×m/s²', '6\tkg*m/s^2', 1)]),
        ('20', 'm', [
            ('20\tm', '20\tm', 1), ('2\t0 m', '2\t0 m', 0),
            ('20\u202fm', '20\u202fm', 1), ('2\u202f0 m', '2\u202f0 m', 0),
            ('+2e1\u00a0m', '+2e1\u00a0m', 1), ('2\u200b0 m', '2 0 m', 0),
            ('20 m^1.0', '20 m^1.0', 1), ('20 m/s', '20 m/s', 0),
            ('++20 m', '++20 m', 0), ('+.02 km', '+.02 km', 1),
        ]),
        ('1', 'eV', [('1eV', '1eV', 1)]),
        ('-0.000002', 'm', [('−2.00\tμm', '-2.00\tμm', 1)]),
        ('20', '', [('2\t0', '2\t0', 0), ('+20', '+20', 1), ('2\u20090', '2\u20090', 0)]),
        ('1000', '', [('1 000', '1 000', 1), ('1,000', '1,000', 1),
                      ('1 E 3', '1 E 3', 1), ('1e+3', '1e+3', 1)]),
    ]
    for number, units, answers in cases:
        item = dict(type='number', prompt='Enter the result.', number=number, units=units,
                    points=1, tolerance='0')
        case = native(item, [])
        page.goto('about:blank')
        page.set_content(case['html'])
        bind(page, case['params'])
        # Use the full helper for actual keyup, delayed notices and both
        # submission calls. Stub only the host's tips, math and translation.
        page.add_script_tag(path=ROOT/'javascript/AMhelpers2.js')
        page.evaluate("""params=>{
            window.MathQuill={getInterface:()=>({})};
            window.MQeditor={setConfig(){}};
            window._=s=>s;
            window.rendermathnode=window.hideeh=window.showehdd=window.reshrinkeh=()=>{};
            imathasAssess.init([params],false);
        }""", case['params'])
        box = page.locator('#qn0')
        flush(page)
        for raw, saved, credit in answers:
            box.fill(raw)
            box.press('ArrowLeft')
            page.clock.fast_forward(1010)
            warning = page.locator('#p0').text_content()
            assert bool(warning.strip()) == (raw in malformed), (raw, warning)
            box.press('Tab')
            batch = flush(page, 0)
            assert batch['qn0'] == saved, (batch['qn0'], raw, saved)
            result = native(item, [batch])
            assert (result['value'], result['credit']) == (saved, credit), (raw, saved, result)

    # Ordinary number formats, formulas and Greek variables still use
    # mathematical normalization, including on other fields in the same form.
    for qtype, fmt, raw, sent in [
        ('number', 'percent', ' −6.5% ', '-6.5%'),
        ('number', 'orderedlist', '2e3, −∞', '2e3, -oo'),
        ('number', 'units,exactlist', '1e4 μL,\t6 kg·m/s²', '1e4 μL,\t6 kg*m/s^2'),
        ('number', 'orderedlist, units', 'μm,µm', 'μm,µm'),
        ('number', '', 'μ × π', 'mu * pi'),
        ('calculated', '', 'μ × π + √2', 'mu * pi + sqrt2'),
    ]:
        page.goto('about:blank')
        page.set_content('<div class="question"></div>')
        bind(page, dict(qtype=qtype, calcformat=fmt))
        assert page.evaluate("text=>imathasAssess.preSubmitString('qn0',text)", raw) == sent
        assert page.evaluate("()=>imathasAssess.preSubmitString('qn1','μ × π')") == 'mu * pi'


def checkbox_round_trip(page):
    item = dict(type='multans', prompt='Pick the two plants.', title='Plant identification',
                correct='Rose', correct2='Grass', wrong1='Rock', wrong2='Rain', points=2)
    history = []

    def render(expected):
        case = native(item, history)
        page.goto('about:blank')
        page.set_content(case['html'])
        bind(page)
        checked = page.get_by_role('checkbox', checked=True)
        assert set(checked.evaluate_all('els=>els.map(el=>el.labels[0].textContent)')) == set(expected)
        flush(page)
        return case

    render([])
    rose = page.get_by_role('checkbox', name='Rose')
    grass = page.get_by_role('checkbox', name='Grass')
    for control in (rose, grass):
        control.check()
        history.append(flush(page, 0))
    assert render(['Rose', 'Grass'])['credit'] == 1
    grass.uncheck()
    history.append(flush(page, 0))
    render(['Rose'])
    rose.uncheck()
    empty = flush(page, 0)
    assert not any(key.startswith('qn') for key in empty), empty
    history.append(empty)
    cleared = render([])
    assert cleared['value'] == '' and cleared['credit'] == 0
    grass.check()
    history.append(flush(page, 0))
    render(['Grass'])


def basic_fields(page):
    page.goto('about:blank')
    page.set_content("""<div class="question">
        <input name="qn1000" value="old"><textarea name="qn1001">typed</textarea>
        <select name="qn1002"><option>a</option><option>b</option></select>
        <input type="checkbox" name="qn1003[1]" value="1">
        <input type="radio" name="qn1004" value="2"><input type="radio" name="qn1004" value="3">
        <input name="qn1005" readonly><fieldset disabled><input name="qn1006"></fieldset>
    </div>""")
    bind(page)
    first = page.locator('input').first
    first.fill('new')
    first.press('Tab')
    assert flush(page, 0)['qn1000'] == 'new'
    for value in ('', 'new', 'old'):
        first.evaluate("""(el,v)=>{el.value=v; el.dispatchEvent(new Event('change'));}""", value)
        assert flush(page, 0)['qn1000'] == value
    first.dispatch_event('change')
    flush(page)
    page.locator('textarea').fill('')
    page.locator('textarea').press('Tab')
    assert flush(page, 1)['qn1001'] == ''
    page.locator('select').select_option('b')
    assert flush(page, 2)['qn1002'] == 'b'
    choice = page.get_by_role('checkbox')
    choice.check()
    assert flush(page, 3)['qn1003[1]'] == '1'
    choice.uncheck()
    assert 'qn1003[1]' not in flush(page, 3)
    for option in (0, 1, 0):
        page.get_by_role('radio').nth(option).check()
        assert flush(page, 4)['qn1004'] == str(2+option)
    for field in page.locator('[readonly],fieldset input').all():
        field.evaluate("el=>el.value='ignored'")
        field.dispatch_event('input')
        field.dispatch_event('change')
    flush(page)
    page.locator('.question').evaluate("el=>el.dataset.readonlyQuestion=''")
    first.evaluate("el=>el.value='ignored'")
    first.dispatch_event('input')
    first.dispatch_event('change')
    flush(page)


if __name__ == '__main__':
    graph = GRAPH
    if len(sys.argv) == 2:
        graph = json.loads(Path(sys.argv[1]).read_text())
        assert graph.pop('format') == 'figure-activity-6'
        for key in ('targets', 'labels', 'graph', 'scoring'):
            assert graph[key] == GRAPH[key], 'Expected the Plant height verSHion export'
    with sync_playwright() as pw:
        engine = os.environ.get('BROWSER', 'chromium')
        browser = getattr(pw, engine).launch()
        for width in (320, 1180):
            errors = []
            page = browser.new_page(offline=True, viewport={'width': width, 'height': 850}, has_touch=True)
            page.set_default_timeout(4500)
            page.on('pageerror', lambda error: errors.append(str(error)))
            for item in (PLOT, graph):
                round_trip(page, item)
            for flower in (False, True):
                specimen_round_trip(page, flower)
            protractor_round_trip(page)
            checkbox_round_trip(page)
            basic_fields(page)
            measurement_round_trip(page)
            assert not errors, errors
            page.close()
            print(engine, width, 'px native autosave, reload, grading, undo, locks and choice controls passed')
        browser.close()
