"""Offline plant cell and flower checks through native rendering, autosave and credit."""
import json
import os

from playwright.sync_api import expect, sync_playwright
from figure_autosave import bind, flush, native


def mount(page, case, no_canvas=False):
    page.goto('about:blank')
    page.set_content(case['html'])
    page.evaluate("""({scripts,noCanvas})=>{
        window.initstack=[];
        window.events=[];
        const get=HTMLCanvasElement.prototype.getContext;
        HTMLCanvasElement.prototype.getContext=function(type,...args) {
            if (noCanvas || type.includes('webgl')) return null;
            return get.call(this,type,...args);
        };
        for (const type of ['input','change']) document.addEventListener(type,e=>{
            if (e.target.id==='qn0') events.push([type,e.target.value]);
        });
        for (const script of scripts) window.eval(script);
        while (initstack.length) initstack.shift()();
        // The player has controls after the last answer. Without one,
        // Firefox can leave focus in the final field on Tab in a blank tab.
        const submit=document.createElement('button');
        submit.id='submit-question';
        submit.textContent='Submit';
        document.body.append(submit);
    }""", {'scripts':case['js'], 'noCanvas':no_canvas})
    bind(page)
    flush(page)
    assert page.evaluate("""()=>{
        if (!matchMedia('(prefers-reduced-motion: reduce)').matches || events.length ||
            document.getAnimations().length || document.documentElement.scrollWidth>innerWidth) return false;
        const controls=[...document.querySelectorAll('.fl-plant button,.fl-plant select')];
        return controls.every(el=>{
            if (!el.getClientRects().length) return true;
            const r=el.getBoundingClientRect();
            return r.left>=0 && r.right<=innerWidth && r.width>=44 && r.height>=44;
        });
    }""")


def release(page, script):
    # A removed teacher rehearsal must release its subscription exactly once.
    config = json.loads(script.rsplit('plantcellStart(', 1)[1].rsplit(');});', 1)[0])
    assert page.evaluate("""async cfg=>{
        const host=document.createElement('div'), box=document.createElement('input');
        document.body.append(host,box);
        const watch=FigureLocks.watch;
        let active=0;
        FigureLocks.watch=(input,refresh)=>{
            const stop=watch(input,refresh);
            active++;
            return ()=>{active--; stop();};
        };
        try {
            for (let n=0;n<3;n++) {
                const model=window.plantcellStart(cfg,host,box);
                if (active!==1) return false;
                box.disabled=true;
                model.destroy();
                model.destroy();
                box.disabled=false;
                await Promise.resolve();
                if (active || host.childNodes.length || host.dataset.ready) return false;
            }
            return true;
        } finally {
            FigureLocks.watch=watch;
            host.remove();
            box.remove();
        }
    }""", config)


def inspect_without_dragging(page):
    canvas = page.locator('canvas')
    picker = page.get_by_role('combobox',name='Inspect without answering')
    forward = page.get_by_role('button',name='Inspect next part')
    choose = page.locator('.fl-plant-choose')
    value = page.locator('#qn0').input_value()

    def visible(control):
        page.evaluate('()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done)))')
        for target in (canvas,control):
            assert target.evaluate("""el=>{
                const rect=el.getBoundingClientRect();
                return rect.height>=44 && rect.top>=-1 && rect.bottom<=innerHeight+1;
            }""")

    def hide_model(control):
        control.evaluate("el=>el.scrollIntoView({block:'start',behavior:'instant'})")
        assert canvas.evaluate('el=>el.getBoundingClientRect().top< -100')

    # Simulate a saved question in the middle of a longer assessment.
    assert page.evaluate('scrollY')==0
    page.evaluate("document.body.style.paddingBottom='100vh'")
    canvas.press('Tab')
    page.keyboard.press('Tab')
    expect(picker).to_be_focused()
    hide_model(picker)
    page.keyboard.press('ArrowDown')
    visible(picker)
    expect(picker).to_be_focused()
    page.keyboard.press('Tab')
    expect(forward).to_be_focused()
    visible(forward)
    hide_model(forward)
    page.keyboard.press('Tab')
    visible(choose)
    expect(choose).to_be_focused()
    position = page.evaluate('scrollY')
    page.keyboard.press('ArrowRight')
    visible(choose)
    expect(choose).to_be_focused()
    assert page.evaluate('scrollY')==position
    page.keyboard.press('Escape')
    expect(picker).to_be_focused()
    hide_model(forward)
    forward.tap()
    visible(choose)
    page.get_by_role('button',name='Back to view').tap()
    page.evaluate("document.body.style.paddingBottom=''")
    expect(page.locator('#qn0')).to_have_value(value)
    assert page.evaluate('events.length===0 && document.getAnimations().length===0')
    flush(page)


def navigation(page, number):
    parts = page.locator('.fl-plant-parts button')
    canvas = page.locator('canvas')
    view = page.get_by_role('button',name='View model',exact=True)
    back = page.get_by_role('button',name=f'Back to Part {number}',exact=True)
    box = page.locator('#qn0')
    parts.first.press('ArrowLeft')
    expect(parts.last).to_be_focused()
    parts.last.press('Tab')
    expect(view).to_be_focused()
    view.press('Enter')
    expect(canvas).to_be_focused()
    for control in (canvas,back):
        assert control.evaluate("""el=>{
            const r=el.getBoundingClientRect();
            return r.top>=-1 && r.bottom<=innerHeight+1 && r.height>=44;
        }""")
    canvas.press('+')
    canvas.press('ArrowLeft')
    canvas.press('Tab')
    expect(back).to_be_focused()
    back.press('Escape')
    expect(parts.last).to_be_focused()
    expect(back).to_be_hidden()
    expect(page.locator('.fl-plant-level')).to_have_text('150%')

    # A nested close-up consumes Escape before the outer navigation does.
    view.tap()
    jump = page.get_by_role('combobox',name='Inspect without answering')
    jump.select_option('1')
    page.locator('.fl-plant-choose').press('Escape')
    expect(jump).to_be_focused()
    expect(back).to_be_visible()
    expect(page.locator('.fl-plant-level')).to_have_text('150%')
    back.tap()
    expect(parts.last).to_be_focused()
    middle = parts.nth(2)
    middle.press('PageUp')
    expect(canvas).to_be_focused()
    expect(page.get_by_role('button',name='Back to Part 3',exact=True)).to_be_visible()
    canvas.press('Escape')
    expect(middle).to_be_focused()
    expect(box).to_have_value(str(number))
    assert page.evaluate('events')==[]
    flush(page)


def answer_history(page, flower):
    """Exercise actual answer controls and autosaves, including a canvas-free attempt."""
    item = dict(type='flower3d' if flower else 'plantcell', prompt='Choose a part.', points=1,
                targets=['stalk' if flower else 'wall'])
    last = '10' if flower else '7'
    box = page.locator('#qn0')
    parts = page.locator('.fl-plant-parts button')
    undo, redo, clear = [page.get_by_role('button', name=name, exact=True)
                         for name in ('Undo answer', 'Redo answer', 'Clear answer')]
    saved = []

    def changed(raw):
        expect(box).to_have_value(raw)
        assert page.evaluate('events.splice(0)') == [['input',raw],['change',raw]]
        saved.append(flush(page, 0))
        assert saved[-1]['qn0'] == raw

    mount(page, native(item, saved), no_canvas=True)
    for action in (undo, redo, clear):
        expect(action).to_be_disabled()
    parts.last.press('Enter')
    changed(last)
    # Repeating a single choice must not introduce a second undo step.
    parts.last.press('Space')
    flush(page)
    parts.last.press('Control+z')
    changed('')
    expect(undo).to_be_disabled()
    expect(parts.last).to_be_focused()
    parts.last.press('Control+Shift+z')
    changed(last)
    clear.tap()
    changed('')
    assert native(item,saved)['value'] == ''
    undo.press('Enter')
    changed(last)
    assert native(item,saved)['credit'] == 1
    parts.first.tap()
    changed('1')
    expect(redo).to_be_disabled()
    # The answer box supersedes history even if its text is unfinished.
    box.fill('2,')
    box.press('Tab')
    expect(page.locator('#submit-question')).to_be_focused()
    assert page.evaluate('events.splice(0)') == [['input','2,'],['change','2,']]
    flush(page,0)
    expect(undo).to_be_disabled()
    expect(redo).to_be_disabled()
    parts.last.press('Space')
    changed(last)
    undo.press('Space')
    changed('2,')
    expect(page.locator('[id$="-format"]')).to_contain_text('Use one part number')
    clear.press('Space')
    changed('')
    expect(redo).to_be_disabled()
    undo.press('Enter')
    changed('2,')
    parts.last.press('Enter')
    changed(last)
    # Locking before the observer fires cannot allow an edit. Unlocking
    # cannot resurrect an earlier answer through either history button.
    undo.evaluate("""button => {
        document.getElementById('qn0').readOnly=true;
        button.click();
    }""")
    for action in (undo, redo, clear):
        expect(action).to_be_disabled()
        action.evaluate('button=>button.click()')
    box.evaluate('el=>el.readOnly=false')
    expect(clear).to_be_enabled()
    expect(undo).to_be_disabled()
    expect(redo).to_be_disabled()
    expect(box).to_have_value(last)
    assert page.evaluate('events') == []
    flush(page)


def repeated_tap(page, case):
    """A clue appearing above the answers must not move a different part under the finger."""
    mount(page, case)
    part = page.locator('.fl-plant-parts button').nth(4)
    part.evaluate("el=>el.scrollIntoView({block:'center',behavior:'instant'})")
    before = part.bounding_box()
    x, y = before['x'] + before['width']/2, before['y'] + before['height']/2
    for expected in ('5', ''):
        # A locator.tap() would find the control again after a layout shift.
        page.touchscreen.tap(x,y)
        expect(page.locator('#qn0')).to_have_value(expected)
        assert abs(part.bounding_box()['y']-before['y']) <= 1
        assert flush(page,0)['qn0'] == expected


def exercise(page, flower):
    targets = ['stalk','sepal'] if flower else ['wall','nucleus']
    last_number, second = (10,2) if flower else (7,3)
    item = dict(type='flower3d' if flower else 'plantcell', title='Model', prompt='Select two parts.',
                points=10, partial=True, targets=targets, partWeights=dict(zip(targets,[9,1])))
    history = []
    controls = page.locator('.fl-plant-parts button')
    first, last = controls.first, controls.last
    chosen = page.locator('.fl-plant-parts [aria-pressed=true]')
    box = page.locator('#qn0')
    initial = native(item,history)
    repeated_tap(page,initial)
    mount(page,initial,no_canvas=True)
    expect(page.locator('.fl-plant-scene')).to_be_hidden()
    expect(page.get_by_role('button',name='View model')).to_have_count(0)
    expect(page.locator('.fl-plant-key')).to_be_visible()
    expect(page.locator('.fl-plant-key > div')).to_have_count(last_number)
    info = page.locator('.fl-plant-info')
    expect(info).to_contain_text('0 of 2 selected')
    first.press('ArrowLeft')
    expect(last).to_be_focused()
    flush(page)
    last.press('Space')
    history.append(flush(page,0))
    saved = native(item,history)
    assert saved['credit']==.9
    mount(page,saved)
    undo = page.get_by_role('button',name='Undo answer')
    redo = page.get_by_role('button',name='Redo answer')
    clear = page.get_by_role('button',name='Clear answer')
    expect(undo).to_be_disabled()
    expect(clear).to_be_enabled()
    expect(page.locator('canvas')).to_be_visible()
    expect(chosen).to_have_text('Part '+str(last_number))
    expect(info).to_contain_text('1 of 2 selected')
    inspect_without_dragging(page)
    navigation(page,last_number)
    release(page,saved['js'][0])

    def locked():
        expect(first).to_have_attribute('aria-disabled','true')
        expect(page.locator('.fl-plant-info')).to_contain_text('Answer locked')
        first.press('Space')
        first.tap(force=True)
        page.get_by_role('combobox',name='Inspect without answering').select_option('1')
        expect(page.locator('.fl-plant-choose')).to_be_hidden()
        expect(chosen).to_have_text('Part '+str(last_number))
        assert page.evaluate('events')==[]
        flush(page)

    # Simulate a lock and a click in the same task, before the observer runs.
    first.evaluate("""b=>{
        window.root=document.querySelector('.question');
        window.answer=document.querySelector('#qn0');
        window.slot=answer.parentElement;
        root.dataset.readonlyQuestion='';
        b.click();
    }""")
    first.press('PageUp')
    expect(page.locator('canvas')).to_be_focused()
    page.keyboard.press('Escape')
    expect(first).to_be_focused()
    locked()
    page.evaluate("""()=>{
        window.group=document.createElement('fieldset');
        root.append(group);
        group.disabled=true;
        group.append(answer);
        delete root.dataset.readonlyQuestion;
    }""")
    locked()
    # The first legend is exempt from its own disabled fieldset.
    page.evaluate("""()=>{
        window.legend=document.createElement('legend');
        group.prepend(legend);
        legend.append(answer);
    }""")
    expect(first).to_be_enabled()
    page.evaluate("group.prepend(document.createElement('legend'))")
    locked()
    page.evaluate('group.disabled=false')
    expect(first).to_be_enabled()
    page.evaluate('group.remove()')
    locked()
    page.evaluate("root.append(group)")
    expect(first).to_be_enabled()
    page.evaluate("slot.append(answer)")
    expect(box).to_have_value(str(last_number))
    expect(page.locator('.fl-plant-choose')).to_be_visible()
    assert page.evaluate('events')==[]
    # A moved input and a reinserted question retain the saved answer.
    page.evaluate('root.remove()')
    page.evaluate("document.getElementById('submit-question').before(root)")
    expect(first).to_be_enabled()
    expect(chosen).to_have_text('Part '+str(last_number))
    controls.nth(second-1).tap()
    expect(info).to_contain_text('2 of 2 selected')
    history.append(flush(page,0))
    assert native(item,history)['credit']==1
    last.press('Enter')
    history.append(flush(page,0))
    assert native(item,history)['credit']==.1
    assert page.evaluate('events')==[[event,value] for value in
        (f'{second}, {last_number}',str(second)) for event in ('input','change')]

    # Guidance uses the same count as the public instructions. Extra parts
    # stay in the actual saved response and the teacher's policy scores it.
    over = f'1, {second}, {last_number}'
    box.fill(over)
    box.press('Tab')
    expect(page.locator('#submit-question')).to_be_focused()
    expect(info).to_contain_text('3 selected. Choose 2.')
    expect(chosen).to_have_count(3)
    history.append(flush(page,0))
    saved = native(item,history)
    assert saved['credit']==0 and saved['value']==over
    mount(page,saved)
    expect(info).to_contain_text('3 selected. Choose 2.')
    expect(chosen).to_have_count(3)
    first.tap()
    expect(info).to_contain_text('2 of 2 selected')
    history.append(flush(page,0))
    assert native(item,history)['credit']==1
    clear.tap()
    expect(info).to_contain_text('0 of 2 selected')
    history.append(flush(page,0))
    undo.tap()
    history.append(flush(page,0))
    assert native(item,history)['credit']==1
    redo.tap()
    history.append(flush(page,0))
    assert native(item,history)['value']==''
    undo.press('Enter')
    expect(info).to_contain_text('2 of 2 selected')
    typed = f' {last_number}, {second} '
    box.fill(typed)
    box.press('Tab')
    expect(page.locator('#submit-question')).to_be_focused()
    expect(undo).to_be_disabled()
    expect(redo).to_be_disabled()
    clear.press('Enter')
    undo.press('Enter')
    expect(box).to_have_value(typed)
    expect(info).to_contain_text('2 of 2 selected')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER','chromium')).launch()
        for width in (280,320):
            errors = []
            page = browser.new_page(offline=True, has_touch=True, color_scheme='dark',
                viewport={'width':width,'height':568}, reduced_motion='reduce', device_scale_factor=2)
            page.on('pageerror',lambda error:errors.append(str(error)))
            for flower in (False,True):
                answer_history(page,flower)
                exercise(page,flower)
            assert not errors, errors
            page.close()
            print(width, 'px plant and flower fallback, lock transitions, autosave, weights and cleanup passed')
        browser.close()
