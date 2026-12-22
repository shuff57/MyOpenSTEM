"""Check the native answer lock shared by all six figure activities, offline.

Use PHP_BIN with SQLite and mbstring. ENGINES=chromium,firefox,webkit runs all
available Playwright engines. The PHP fixtures supply the player scripts.
"""
import json
import os
from pathlib import Path
from subprocess import check_output
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

import figureangle_browser
import figuregrid_browser
import figurepoints_browser
import figurepoints_graph_browser
import figuretarget_browser
import figuretriangle_browser
import figureviews_browser


def fixture(module, item=None):
    path = Path(module.__file__).with_name(Path(module.__file__).name.replace('_browser.py', '_question.php'))
    command = [os.environ.get('PHP_BIN', 'php'), str(path)]
    if item is not None:
        return json.loads(check_output(command + ['--item'], input=json.dumps(item).encode()))
    return json.loads(check_output(command + ['--browser']))


def examples():
    angle = fixture(figureangle_browser)
    grid = fixture(figuregrid_browser)
    points = fixture(figurepoints_browser)
    target = fixture(figuretarget_browser)
    triangle = fixture(figuretriangle_browser)
    views = fixture(figureviews_browser)
    measure = fixture(figureangle_browser, dict(
        type='figureangle', title='Measuring', prompt='Measure the marked angle.', points=1,
        angle=dict(mode='measure', step=1, start=25, readout=True, side='left', scale='double'),
        targetImage=dict(id='triangle-centres', alt='A triangle.'), target=67, tolerance=2))
    pictures = {**views['images'], Path(target['image']).stem: target['image'],
                'triangle-centres': figureangle_browser.ROOT / 'img/studio/triangle-centres.png'}
    tasks = [
        ('angle', figureangle_browser.mount, angle['draw'], 'Move ray up by 5°', '35'),
        ('measure', figureangle_browser.mount, measure, 'Use measurement', '25'),
        ('grid', figuregrid_browser.mount, grid['fresh'], 'Reset shape', '3,7,8,13,13,3'),
        ('points', figurepoints_browser.mount, points['fresh'], 'Place X', '0,0;-'),
        ('graph', figurepoints_browser.mount, figurepoints_graph_browser.native(), 'Place B',
         '1.5,0.02;0,0;-;-;2,0.025'),
        ('target', figuretarget_browser.mount, target['fresh'], 'Place at center', '50,50'),
        ('triangle', figuretriangle_browser.mount, triangle['fresh'], 'Use starting triangle', '5,7'),
        ('views', figureviews_browser.mount, views['fresh'], 'Choose figure 1', '1'),
        ('slider', figureviews_browser.mount, views['slider'], 'Choose figure 1', '1'),
    ]
    return tasks, pictures


# Run lock mutation and attempted button activation within the same JS turn.
# Counting setter calls catches even a transient write followed by a rollback.
LOCKS = """async (button,kind)=>{
    const input=document.getElementById('qn0');
    const guard=window.FigureLocks;
    const ensure=(ok,why)=>{ if(!ok) throw Error(kind+' '+why); };
    ensure(guard && typeof guard.watch==='function','native lock helper missing');
    const changed=[],writes=[];
    const original=Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value');
    Object.defineProperty(input,'value',{configurable:true,
        get(){return original.get.call(this);},
        set(value){writes.push(String(value));original.set.call(this,value);}});
    for(const type of ['input','change'])
        input.addEventListener(type,()=>changed.push([type,input.value]));
    window.recorded=()=>({value:input.value,changed,writes});
    const ancestor=document.createElement('div');
    const field=document.createElement('fieldset');
    const other=document.createElement('div');
    other.setAttribute('data-readonly-question','');
    input.before(ancestor);
    ancestor.append(field,other);
    field.append(input);
    ensure(field.children.length===1 && !field.contains(button),'incorrect lock scope');
    const flush=()=>new Promise(done=>queueMicrotask(()=>queueMicrotask(done)));
    const quiet=stage=>{
        ensure(input.value==='' && !writes.length && !changed.length,stage+' recorded a locked response');
    };
    const fire=()=>{
        button.dispatchEvent(new MouseEvent('click',{bubbles:true,cancelable:true}));
        const shortcut={
            angle:['.fangle-ray','ArrowRight'],
            points:['.fp-board svg','Enter'],
            graph:['.fp-board svg','Enter'],
            triangle:['.ft-apex','ArrowLeft'],
            grid:['.fg-board select + div button','ArrowDown']
        }[kind];
        if(shortcut) {
            const el=document.querySelector(shortcut[0]);
            ensure(el, 'missing keyboard test target');
            el.dispatchEvent(new KeyboardEvent('keydown',{key:shortcut[1],bubbles:true,cancelable:true}));
        }
    };
    const active=async stage=>{
        await flush();
        ensure(!guard.locked(input) && !button.disabled,stage+' did not unlock');
        quiet(stage);
    };
    const hold=async (stage,lock)=>{
        lock();
        ensure(guard.locked(input),stage+' ignored synchronously');
        fire();
        quiet(stage);
        await flush();
        ensure(button.disabled,stage+' did not disable answer control');
        fire();
        quiet(stage);
    };
    await active('initial');
    await hold('question',()=>document.body.setAttribute('data-readonly-question',''));
    document.body.removeAttribute('data-readonly-question');
    await active('question');
    await hold('individual readOnly',()=>{input.readOnly=true;});
    input.readOnly=false;
    await active('individual readOnly');
    await hold('individual disabled',()=>{input.disabled=true;});
    input.disabled=false;
    await active('individual disabled');
    await hold('fieldset',()=>{field.disabled=true;});
    await hold('second lock',()=>ancestor.setAttribute('data-readonly-question','yes'));
    field.disabled=false;
    await hold('remaining lock',()=>{});
    ancestor.removeAttribute('data-readonly-question');
    await active('overlapping locks');
    await hold('detach',()=>input.remove());
    await hold('reattach under lock',()=>other.append(input));
    field.append(input);
    await active('reparent');
    await hold('move to already locked parent',()=>other.append(input));
    other.removeAttribute('data-readonly-question');
    await active('new parent');
    // The first legend is exempt from a disabled fieldset. Inserting a
    // preceding legend changes the inherited state without touching the box.
    field.disabled=true;
    const legend=document.createElement('legend');
    field.append(legend);
    legend.append(input);
    await active('first legend');
    const first=document.createElement('legend');
    await hold('second legend',()=>field.prepend(first));
    first.remove();
    await active('restored first legend');
    field.disabled=false;
    field.append(input);
    legend.remove();
    await active('final state');
}"""


AFTER_ANSWER = """async button=>{
    const box=document.getElementById('qn0');
    const saved=JSON.stringify(recorded());
    box.parentElement.setAttribute('data-readonly-question','');
    button.dispatchEvent(new MouseEvent('click',{bubbles:true}));
    await Promise.resolve();
    button.dispatchEvent(new MouseEvent('click',{bubbles:true}));
    if(!FigureLocks.locked(box) || JSON.stringify(recorded())!==saved)
        throw Error('A locked question changed a saved answer');
    box.parentElement.removeAttribute('data-readonly-question');
}"""


def run(browser, screen, tasks, pictures):
    errors = []
    context = browser.new_context(viewport={'width': screen, 'height': 880}, has_touch=True, service_workers='block')
    context.set_default_timeout(5000)
    context.on('weberror', lambda event: errors.append(str(event.error)))

    def serve(route):
        url = urlsplit(route.request.url)
        name = Path(url.path).stem
        if url.hostname in ('classroom.invalid', 'local.test') and name in pictures:
            return route.fulfill(path=pictures[name], content_type='image/png')
        errors.append(url.path)
        return route.abort()

    context.route('**/*', serve)
    for kind, mount, case, action, result in tasks:
        page = context.new_page()
        # The document can already be read-only when native scripts run.
        wrapped = dict(case, html='<section data-readonly-question>' + case['html'] + '</section>')
        mount(page, wrapped)
        answer = page.locator('#qn0')
        button = page.get_by_role('button', name=action, exact=True)
        expect(button).to_be_disabled()
        button.dispatch_event('click')
        expect(answer).to_have_value('')
        assert not page.evaluate('events'), kind
        page.locator('section[data-readonly-question]').evaluate("el=>el.removeAttribute('data-readonly-question')")
        expect(button).to_be_enabled()
        button.evaluate(LOCKS, kind)
        expect(button).to_be_enabled()
        if kind == 'graph':
            # Unlocking the question must not unlock the given x-coordinate
            # or either of the complete points provided as starting data.
            expect(page.get_by_label('x for B')).to_be_disabled()
            expect(page.get_by_label('y for B')).to_be_enabled()
            expect(page.locator('.fp-point').first).to_be_disabled()
            expect(page.locator('.fp-point').last).to_be_disabled()
        if screen == 320:
            button.tap()
        else:
            button.press('Enter')
        expect(answer).to_have_value(result)
        assert page.evaluate('recorded()') == {
            'value': result, 'changed': [['input', result], ['change', result]], 'writes': [result]
        }, kind
        other = {'angle': 'Move ray down by 5°', 'measure': 'Undo answer', 'grid': 'Down ↓',
                 'points': 'Start over', 'graph': 'Start over'}.get(kind, 'Clear answer')
        change = page.get_by_role('button', name=other, exact=True)
        expect(change).to_be_enabled()
        change.evaluate(AFTER_ANSWER)
        expect(change).to_be_enabled()
        expect(answer).to_have_value(result)
        assert not errors, (kind, errors)
        page.close()
    context.close()
    print(browser.browser_type.name, screen, 'px', len(tasks), 'native players and modes passed lock and recovery')


if __name__ == '__main__':
    tasks, pictures = examples()
    with sync_playwright() as api:
        for engine in os.environ.get('ENGINES', os.environ.get('BROWSER', 'chromium')).split(','):
            browser = getattr(api, engine).launch()
            for width in (320, 1180):
                run(browser, width, tasks, pictures)
            browser.close()
