"""Offline 2D flower controls. Run with VERSHION_BIN and BROWSER=chromium|firefox|webkit."""
import base64
import json
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[1]
MODEL = (ROOT/'javascript/stemstudio-flower-drawing.js').read_text()
CONTROLS = (ROOT/'javascript/stemstudio-flower-controls.js').read_text()
ENGINE = os.environ.get('BROWSER', 'chromium')


def render_geometry(params):
    with TemporaryDirectory(prefix='flower-drawing-') as work:
        output = Path(work)/'render.png'
        env = dict(PATH='/usr/bin:/bin', HOME=work, VERSHION_STORE_DIR=work,
                   CHEAPIMPORT_CLIP_CHECK='1', VERSHION_AI_PARALLEL='1',
                   VERSHION_RENDER_FIG='geometry-diagram', VERSHION_FIG_PARAMS=json.dumps(params),
                   VERSHION_OUT=str(output))
        subprocess.run([Path(os.environ['VERSHION_BIN']).resolve()], cwd=work, env=env,
                       stdout=subprocess.DEVNULL, check=True, timeout=15)
        png = output.read_bytes()
        assert png.startswith(b'\x89PNG\r\n\x1a\n')
        return 'data:image/png;base64,'+base64.b64encode(png).decode()


def editor(browser, width, errors):
    page = browser.new_page(viewport={'width': width, 'height': 850}, has_touch=True,
                            offline=True, service_workers='block')
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.set_default_timeout(6000)
    page.set_content("""<!doctype html><html lang="en"><meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <style>
        dialog{padding:20px;box-sizing:border-box;width:min(96%,1100px);border:1px solid #ccc;
            border-radius:16px;max-height:93vh}form{margin:0}label{display:flex}img{max-width:100%}
        </style><dialog aria-label="Draw flower"><form>
        <div id="host"></div><button id="apply" type="button">Apply</button>
        </form></dialog><script>document.querySelector('dialog').showModal()</script></html>""")
    page.expose_function('renderActual', render_geometry)
    page.add_script_tag(type='module', content=MODEL+"""
        globalThis.model={flowerParts,flowerControls,flowerHandles,flowerLabels,flowerSpec,readFlowerDrawing};
    """)
    page.add_script_tag(type='module', content=CONTROLS+"""
        globalThis.createEditor=flowerEditor;
    """)
    page.wait_for_function('!!(window.model && window.createEditor)')
    page.evaluate("""() => {
        window.start=(rows=null,labels={},fake=false)=>{
            if (window.instance) instance.destroy();
            window.rows=rows;
            window.initial={settings:Object.fromEntries(model.flowerControls.map(c=>[c.key,c.initial])),labels};
            window.historyValues=[];
            window.requests=[];
            window.pending=[];
            window.instance=createEditor({
                api:model,host:document.querySelector('#host'),initial,rows,
                render:params=>{
                    requests.push(params);
                    return fake?new Promise((resolve,reject)=>pending.push({resolve,reject})):renderActual(params);
                },
                change:s=>{
                    document.querySelector('#apply').disabled=!s.ready;
                    historyValues.push(s);
                }
            });
            window.state=()=>instance.getState();
            window.original=JSON.stringify({rows,initial});
        };
    }""")
    return page


def button(page, name):
    return page.get_by_role('button', name=name, exact=True)


def ready(page):
    page.wait_for_function('state().ready')
    expect(button(page, 'Apply')).to_be_enabled()
    assert page.evaluate("""() => {
        const img=document.querySelector('.flower-stage img');
        const s=state();
        return s.error==='' && s.value && img && img.complete && img.naturalWidth>0 &&
            historyValues.every(event=>event.ready===!!event.value) &&
            original===JSON.stringify({rows,initial}) &&
            JSON.stringify(historyValues.at(-1))===JSON.stringify(s);
    }""")
    return page.evaluate('state().value')


def fit(page):
    assert page.evaluate("""() => ['dialog','.flower-editor','.fe-view','.fe-panel','.fe-list'].every(selector=>{
        const el=document.querySelector(selector);
        return el.scrollWidth<=el.clientWidth+1;
    })""")


def pointer(page, selector):
    handle = page.locator(selector)
    handle.scroll_into_view_if_needed()
    box = handle.bounding_box()
    x, y = box['x']+box['width']/2, box['y']+box['height']/2
    assert handle.evaluate('(pin,[x,y])=>pin.contains(document.elementFromPoint(x,y))', [x,y])
    page.mouse.move(x, y)
    page.mouse.down()
    return x, y


def shape(page, width):
    page.evaluate('start()')
    assert ready(page)['labels']=={}
    assert page.evaluate('!state().dirty && historyValues[0].ready===false')
    fit(page)
    handle = page.locator('[data-handle="height"]')
    expect(handle).to_have_accessible_name('Stamen height handle')
    handle.focus()
    page.keyboard.press('ArrowUp')
    expect(handle).to_have_attribute('aria-valuenow', '368')
    page.keyboard.press('Shift+ArrowDown')
    assert ready(page)['settings']['height']==363
    page.keyboard.press('End')
    assert ready(page)['settings']['height']==402
    page.keyboard.press('Home')
    assert ready(page)['settings']['height']==332
    button(page, 'Reset shape').tap()
    assert ready(page)['settings']['height']==367 and page.evaluate('!state().dirty')
    field = page.locator('[data-setting="width"]')
    for text in ('', '12.5', '0119', '163', '140x', '-140', '1e2'):
        field.fill(text)
        expect(field).to_have_attribute('aria-invalid', 'true')
        assert page.evaluate('!state().ready && state().dirty && state().error && state().value===null')
    button(page, 'Undo flower edit').focus()
    page.keyboard.press('Enter')
    assert ready(page)['settings']['width']==140 and page.evaluate('!state().dirty')
    field.focus()
    field.press('ArrowDown')
    assert ready(page)['settings']['width']==139
    button(page,'Increase Ovary width').tap()
    assert ready(page)['settings']['width']==140
    # Each completed drag is one action. Cancellation and interrupted capture
    # must restore the prior value without consuming Undo or rendering again.
    page.evaluate('start()')
    ready(page)
    petal = '[data-handle="span"]'
    for action in ['escape','blur','pointercancel','lostpointercapture','release']:
        x, y = pointer(page,petal)
        page.mouse.move(x+37,y,steps=5)
        assert page.evaluate('!state().ready && state().dirty && !state().value')
        expect(page.locator('[data-setting="span"]')).to_have_value('302')
        assert page.evaluate('requests.length')==1
        if action=='escape':
            page.keyboard.press('Escape')
            expect(page.locator('dialog')).to_be_visible()
        elif action=='blur':
            page.evaluate("window.dispatchEvent(new Event('blur'))")
        elif action!='release':
            page.locator(petal).evaluate("""(pin,event)=>{
                const pid=Array.from({length:32},(_,i)=>i).find(i=>pin.hasPointerCapture(i));
                if (pid==null) throw Error('Capture lost before test');
                pin.dispatchEvent(new PointerEvent(event,{pointerId:pid,bubbles:true}));
            }""", action)
        page.mouse.up()
        assert ready(page)['settings']['span']==(302 if action=='release' else 274)
        if action!='release':
            expect(button(page, 'Undo flower edit')).to_be_disabled()
            assert page.evaluate('requests.length===1 && !state().dirty')
    assert page.evaluate('requests.length===2')
    button(page,'Undo flower edit').focus()
    page.keyboard.press('Enter')
    assert ready(page)['settings']['span']==274
    expect(button(page,'Redo flower edit')).to_be_focused()
    page.keyboard.press('Enter')
    assert ready(page)['settings']['span']==302
    # Height grows upward and width moves a half pixel per control unit.
    for k, dx, dy, target in [('height',0,40,'332'),('width',-26,0,'118'),('span',-65,0,'246')]:
        x,y = pointer(page,'[data-handle="'+k+'"]')
        page.mouse.move(x+dx, y+dy,steps=3)
        page.mouse.up()
        assert ready(page)['settings'][k]==int(target)
    fit(page)
    if width==320:
        # Two 44px touch areas overlap near minimum spread. A point 9px left
        # of the petal centre still belongs to that circle.
        pin=page.locator(petal)
        pin.scroll_into_view_if_needed()
        box=pin.bounding_box()
        x,y=box['x']+box['width']/2-9,box['y']+box['height']/2
        page.mouse.move(x,y)
        page.mouse.down()
        page.mouse.move(x+11,y+8,steps=3)
        page.mouse.up()
        result=ready(page)['settings']
        assert result['span']>246 and result['height']==332
        button(page,'Undo flower edit').tap()
        assert ready(page)['settings']['span']==246
    if width==320 and ENGINE=='chromium':
        # Chromium CDP permits genuine touch dragging. Tap and keyboard paths
        # run with has_touch on every engine.
        client = page.context.new_cdp_session(page)
        pin = page.locator(petal)
        pin.scroll_into_view_if_needed()
        box = pin.bounding_box()
        for event,offset in [('touchStart',0),('touchMove',26),('touchEnd',None)]:
            points = [] if offset is None else [{'x':box['x']+box['width']/2+offset,'y':box['y']+box['height']/2}]
            client.send('Input.dispatchTouchEvent', {'type':event,'touchPoints':points})
        # A rapid drag must not swallow the very next tap while rendering.
        button(page,'Numbers').tap()
        expect(page.locator('.fe-layer')).to_be_hidden()
        assert ready(page)['settings']['span']==302
        client.detach()
    # State, event payloads and the caller's input are independent.
    assert page.evaluate("""() => {
        const snapshot=state(), old=snapshot.value.settings.height;
        snapshot.value.settings.height=0;
        historyValues.at(-1).value.settings.height=1;
        return state().value.settings.height===old && original===JSON.stringify({rows,initial});
    }""")


def free_numbers(page):
    page.evaluate('start()')
    ready(page)
    button(page,'Numbers').tap()
    expect(page.locator('.fe-layer')).to_be_hidden()
    page.get_by_role('checkbox',name='Label Petal').check()
    petal = page.locator('[data-part="petal"]')
    petal.fill('99')
    assert ready(page)['labels']=={'petal':99}
    button(page,'Number all').tap()
    assigned = ready(page)['labels']
    assert len(assigned)==len(set(assigned.values()))==12 and assigned['petal']==99
    fit(page)
    sepal = page.locator('[data-part="sepal"]')
    for raw in ('', '100', '03', '1.5', '3e1', '99'):
        sepal.fill(raw)
        expect(button(page,'Apply')).to_be_disabled()
        assert page.evaluate('state().dirty && !state().value && !!state().error')
    expect(page.locator('.fe-row [aria-invalid=true]')).to_have_count(2)
    button(page,'Show Sepal on drawing').click()
    expect(page.locator('.fe-ring')).to_be_visible()
    button(page,'Undo flower edit').click()
    assert ready(page)['labels']==assigned
    button(page,'Renumber selected parts in list order').tap()
    assert list(ready(page)['labels'].values())==list(range(1,13))
    button(page,'Clear numbers').tap()
    assert ready(page)['labels']=={} and page.evaluate('!state().dirty')
    expect(sepal).to_be_disabled()
    button(page,'Undo flower edit').tap()
    ready(page)
    assert page.evaluate("""() => {
        const last=requests.at(-1);
        return JSON.stringify(model.flowerSpec(state().value).params)===JSON.stringify(last)
            && !!model.readFlowerDrawing(last);
    }""")


def fixed_numbers(page):
    rows = [
        {'number':88,'name':'PRIVATE-'+'stamen'*15+' <img src=broken>','part':None},
        {'number':6,'name':'PRIVATE <b>✓</b> near the top','part':'petal'},
        {'number':14,'name':'','part':'stigma'},
    ]
    page.evaluate('rows=>start(rows,{stigma:14,petal:6})',rows)
    expect(page.locator('.flower-status')).to_contain_text('Partial preview')
    expect(page.locator('.fe-fixed strong')).to_have_text(['88','6','14'])
    expect(page.locator('.fe-fixed img, .fe-fixed b')).to_have_count(0)
    fit(page)
    assert page.evaluate('!state().dirty && !state().ready && !!state().error && !state().value')
    first = page.locator('[data-number="88"]')
    expect(first).to_have_accessible_name('Part for number 88')
    first.select_option('petal')
    expect(page.locator('.fe-fixed [aria-invalid=true]')).to_have_count(2)
    expect(page.locator('[data-number="6"]')).to_have_value('petal')
    expect(button(page,'Apply')).to_be_disabled()
    first.select_option('stem')
    assigned = {'petal':6,'stigma':14,'stem':88}
    assert ready(page)['labels']==assigned
    button(page,'Zoom in').tap()
    fit(page)
    button(page,'Show number 88 on drawing').tap()
    assert page.evaluate("""() => {
        const screen=document.querySelector('.fe-screen').getBoundingClientRect();
        const stage=document.querySelector('.flower-stage').getBoundingClientRect();
        const ring=document.querySelector('.fe-ring').getBoundingClientRect();
        const [x,y]=model.flowerLabels(state().value).stem;
        return stage.width>1.8*screen.width && ring.x>=screen.left-1 && ring.right<=screen.right+1 &&
            ring.y>=screen.top-1 && ring.bottom<=screen.bottom+1 &&
            Math.abs(ring.x+ring.width/2-stage.left-x*stage.width/820)<1 &&
            Math.abs(ring.y+ring.height/2-stage.top-y*stage.height/780)<1;
    }""")
    if page.viewport_size['width']==320:
        back = button(page,'Back to number 88')
        expect(back).to_be_focused()
        page.keyboard.press('Enter')
        expect(first).to_be_focused()
        expect(back).to_be_hidden()
    button(page,'Show number 14 on drawing').click()
    expect(page.locator('.fe-caption')).to_contain_text('Stigma')
    button(page,'Fit drawing').tap()
    page.locator('[data-number="6"]').select_option('ovary')
    assigned['ovary']=assigned.pop('petal')
    assert ready(page)['labels']==assigned
    button(page,'Shape').tap()
    page.locator('[data-setting="span"]').fill('246')
    assert ready(page)['labels']==assigned
    button(page,'Match numbers').tap()
    expect(first).to_have_value('stem')
    assert page.evaluate("""() => !JSON.stringify(requests).includes('PRIVATE') &&
        !JSON.stringify(state()).includes('PRIVATE') &&
        !document.querySelector('.flower-stage img').alt.includes('PRIVATE') &&
        !!model.readFlowerDrawing(requests.at(-1))""")
    # Returning to the saved assignments is clean. Invalid, mismatched or
    # repeated printed IDs must never be repaired by renumbering in the editor.
    examples = [
        [[{'part':'petal','number':2}],{'petal':3}],
        [[{'part':'petal','number':1},{'part':'stem','number':1}],{}],
        [[{'part':'stem','number':0}],{}],
        [[{'part':'petal','number':'5'}],{}],
        [[{'part':'stem','number':n} for n in range(1,14)],{}],
    ]
    for case in examples:
        page.evaluate('args=>start(...args)',case)
        expect(button(page,'Apply')).to_be_disabled()
        expect(page.locator('.fe-error')).to_be_visible()
        assert page.evaluate('!!state().error && !state().dirty && !state().value && !requests.length')
    page.evaluate('start([{number:31,part:"ovule"}],{ovule:31})')
    assert ready(page)['labels']=={'ovule':31}
    page.locator('[data-number="31"]').select_option('stem')
    assert ready(page)['labels']=={'stem':31}
    button(page,'Undo flower edit').click()
    assert ready(page)['labels']=={'ovule':31} and page.evaluate('!state().dirty')



def interrupt(page):
    # The book form may be a flex row. An inline-size query container must
    # still reserve drawing space beside its parent-owned action.
    page.evaluate("""() => {
        const form=document.querySelector('form');
        form.style.display='flex';
        form.style.alignItems='center';
        form.style.gap='10px';
        start();
    }""")
    ready(page)
    fit(page)
    assert page.locator('.flower-stage').bounding_box()['width']>165
    pin='[data-handle="width"]'
    x,y=pointer(page,pin)
    page.mouse.move(x+30,y)
    assert page.evaluate('!state().ready && state().dirty')
    page.evaluate('window.before=historyValues.length; instance.destroy()')
    page.mouse.up()
    assert page.evaluate("""() => !state().ready && !document.querySelector('.flower-editor-host') &&
        before===historyValues.length && !document.querySelector('.flower-editor')""")
    page.evaluate("""() => {
        document.querySelector('form').removeAttribute('style');
        start();
    }""")
    assert ready(page)['settings']['width']==140
    expect(button(page,'Undo flower edit')).to_be_disabled()


def delayed(page):
    page.evaluate("""() => {
        const canvas=document.createElement('canvas');
        canvas.width=82;
        canvas.height=78;
        window.fakeImage=color=>{
            const ctx=canvas.getContext('2d');
            ctx.fillStyle=color;
            ctx.fillRect(0,0,82,78);
            return canvas.toDataURL();
        };
        start(null,{},true);
    }""")

    def wait(index):
        page.wait_for_function('n=>requests.length===n',arg=index+1)
        assert page.evaluate('!state().ready && !state().value')
        expect(button(page,'Apply')).to_be_disabled()

    def send(index, color):
        page.evaluate('([i,color])=>pending[i].resolve(fakeImage(color))',[index,color])

    wait(0)
    field = page.locator('[data-setting="span"]')
    field.fill('300')
    wait(1)
    field.fill('274')
    wait(2)
    assert page.evaluate('!state().dirty')
    # Late responses to the same value must not promote even the initial
    # draft. A superseded error may not obscure the successful response.
    send(0,'pink')
    assert page.evaluate('!state().ready && !historyValues.some(v=>v.ready)')
    send(2,'red')
    assert ready(page)['settings']['span']==274
    page.evaluate("pending[1].reject(Error('untrusted private error'))")
    assert page.evaluate("state().ready && !state().error && document.querySelector('.flower-stage img').src===fakeImage('red')")
    page.evaluate("""() => {
        const decode=HTMLImageElement.prototype.decode;
        window.decoding=[];
        HTMLImageElement.prototype.decode=async function() {
            await decode.call(this);
            await new Promise((resolve,reject)=>decoding.push({resolve,reject}));
        };
    }""")
    field.fill('298')
    wait(3)
    send(3,'orange')
    page.wait_for_function('decoding.length===1')
    field.fill('299')
    wait(4)
    send(4,'green')
    page.wait_for_function('decoding.length===2')
    assert page.evaluate('!state().ready && state().dirty')
    page.evaluate('decoding[1].resolve()')
    assert ready(page)['settings']['span']==299
    page.evaluate('decoding[0].resolve()')
    assert page.evaluate("state().ready && document.querySelector('.flower-stage img').src===fakeImage('green')")
    field.fill('300')
    wait(5)
    page.evaluate("pending[5].resolve('data:image/png;base64,AA==')")
    retry = button(page,'Retry preview')
    expect(retry).to_be_visible()
    assert page.evaluate('!state().ready && !!state().error && state().dirty')
    retry.click()
    wait(6)
    page.evaluate("pending[6].reject(Error('untrusted private error'))")
    expect(retry).to_be_visible()
    assert page.evaluate('!state().ready && !!state().error && !document.body.textContent.includes("untrusted private error")')
    retry.click()
    wait(7)
    send(7,'blue')
    page.wait_for_function('decoding.length===3')
    page.evaluate('decoding[2].resolve()')
    assert ready(page)['settings']['span']==300
    # No release of stale queued/deferred work into the parent after close.
    field.fill('301')
    wait(8)
    send(8,'brown')
    page.wait_for_function('decoding.length===4')
    field.fill('302')
    wait(9)
    page.evaluate("""() => {
        window.total=historyValues.length;
        instance.destroy();
        instance.destroy();
        decoding[3].resolve();
        pending[9].resolve(fakeImage('black'));
    }""")
    assert page.evaluate('!state().ready && total===historyValues.length && !document.querySelector(".flower-editor")')
    page.evaluate('start(null,{},true)')
    wait(0)
    field.fill('300')
    page.evaluate('instance.destroy()')
    # The timer for the second revision must have been cancelled.
    page.evaluate('new Promise(resolve=>setTimeout(resolve,200))')
    assert page.evaluate('requests.length===1')



if __name__ == '__main__':
    with sync_playwright() as manager:
        browser = getattr(manager,ENGINE).launch()
        for width in (320,1180):
            errors = []
            p = editor(browser,width,errors)
            shape(p,width)
            free_numbers(p)
            fixed_numbers(p)
            interrupt(p)
            delayed(p)
            p.close()
            assert not errors,errors
            print(ENGINE,width,'PASS',flush=True)
        browser.close()
