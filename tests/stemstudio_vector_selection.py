"""Offline checks for zoomed axes and interrupted edits on a real PDF crop."""
from base64 import b64decode
from copy import deepcopy
import os

from playwright.sync_api import expect, sync_playwright

from stemstudio_vector_axes import AxisStudio, CROP, EDITED, ORIGINAL, extract
from stemstudio_vector_safety import button, page_html, PAIR


def check(browser, html, preview, drawing, width):
    s = AxisStudio(browser, html, 'axis-up', width, preview, drawing)
    page, d = s.page, s.editor
    page.set_viewport_size(dict(width=width, height=390 if width==320 else 820))
    canvas = d.locator('canvas')
    frame = d.locator('.studio-vector-frame')
    undo, redo = button(d,'Undo edit'), button(d,'Redo edit')
    name = d.get_by_label('Label text',exact=True)
    tick = next(i for i, v in enumerate(drawing['labels']) if v['text']=='3')
    key = 'label-'+str(tick)
    x, y = [drawing['labels'][tick][axis] for axis in ('x','y')]

    def xy(px=x, py=y):
        # Use the actual visible ink, independently of viewport scroll.
        return canvas.evaluate("""(c,[x,y])=>{
            const r=c.getBoundingClientRect();
            const a=r.left+x*r.width/c.width, b=r.top+y*r.height/c.height;
            if (document.elementFromPoint(a,b)!==c) throw Error('Selected object offscreen');
            return [a,b];
        }""",[px,py])

    def interrupt(start, finish=False):
        frame.evaluate("v=>v.scrollIntoView({block:'center',behavior:'instant'})")
        a, b = xy(*start)
        if browser.browser_type.name=='chromium':
            session = page.context.new_cdp_session(page)
            for i in range(6):
                kind = ('touchEnd' if finish else 'touchCancel') if i==5 else 'touchMove' if i else 'touchStart'
                pts = [] if i==5 else [dict(id=1,x=a+4*i,y=b)]
                session.send('Input.dispatchTouchEvent',dict(type=kind,touchPoints=pts))
            session.detach()
        else:
            # Release actual mouse capture to simulate an interrupted drag.
            canvas.evaluate("""c=>c.addEventListener('pointerdown',e=>c.pid=e.pointerId,{once:true})""")
            page.mouse.move(a,b)
            page.mouse.down()
            page.mouse.move(a+12,b,steps=4)
            if not finish:
                canvas.evaluate('c=>c.releasePointerCapture(c.pid)')
                page.mouse.move(a+15,b)
            page.mouse.up()

    button(d,'Zoom in').tap()
    s.pick.focus()
    s.pick.press('Home')
    for i in range(1+len(drawing['paths'])+tick):
        s.pick.press('ArrowDown')
    expect(s.pick).to_be_focused()
    expect(s.pick).to_have_value(key)
    expect(undo).to_be_disabled()
    assert frame.evaluate('v=>v.scrollTop>0 && v.scrollLeft>0')
    name.fill('-3')
    button(d,'View label').press('Enter')
    expect(frame).to_be_focused()
    xy()
    button(d,'Show original').tap()
    xy()
    button(d,'Show changes').tap()
    xy()
    button(d,'Back to label text').press('Enter')
    expect(name).to_be_focused()
    expect(name).to_be_in_viewport(ratio=.98)

    # Keep a genuine edit on each side of the history cursor. A cancelled
    # touch must neither insert a new step nor discard a possible Redo.
    name.fill('3.5')
    undo.click()
    expect(name).to_have_value('-3')
    button(d,'Fit drawing').tap()
    s.check.check()
    for location, expected in [((x,y),key), ((114*4-CROP[0],440),'path-0')]:
        before = canvas.evaluate('c=>c.toDataURL()')
        interrupt(location)
        expect(s.pick).to_have_value(expected)
        expect(redo).to_be_enabled()
        expect(s.check).to_be_checked()
        if expected==key:
            assert canvas.evaluate('c=>c.toDataURL()')==before
            assert float(d.get_by_label('Horizontal center').input_value())==x
        else:
            assert float(d.get_by_label('Horizontal shift').input_value())==0
    redo.press('Enter')
    expect(name).to_have_value('3.5')
    undo.press('Enter')
    s.pick.select_option(key)
    expect(name).to_have_value('-3')
    s.check.check()
    interrupt((x,y),finish=True)
    expect(s.check).not_to_be_checked()
    expect(redo).to_be_disabled()
    assert float(d.get_by_label('Horizontal center').input_value())>x
    undo.press('Enter')
    expect(name).to_have_value('-3')
    s.check.check()
    if width==320:
        # Simulate a browser deferring both encodes past Apply. A callback
        # that finally arrives must never duplicate the image or the edit.
        page.evaluate("""()=>{
            const proto=HTMLCanvasElement.prototype,encode=proto.toBlob;
            window.callbacks=[];
            proto.toBlob=function(done){ callbacks.push(done); };
            window.release=()=>{
                proto.toBlob=encode;
                callbacks.forEach(done=>done(null));
            };
        }""")
    s.apply.click()
    expect(d).not_to_be_visible()
    if width==320:
        assert page.evaluate('callbacks.length')==2
        page.evaluate('release()')
        page.evaluate('()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(()=>done())))')
        assert len(s.uploads)==2
    current, other = s.saved()['questions']
    expected = deepcopy(drawing)
    expected['labels'][tick]['text'] = '-3'
    assert current['diagram']['pdfDrawing']==expected
    assert current['number']==PAIR[0]['number'] and not current.get('approved') and other==PAIR[1]
    original, edited = map(b64decode, page.evaluate('pictures'))
    s.images.update({ORIGINAL:original, EDITED:edited})
    page.reload()
    button(s.first,'Edit PDF drawing').click()
    s.pick.select_option(key)
    expect(name).to_have_value('-3')
    button(s.editor,'Zoom in').tap()
    button(d,'View label').tap()
    xy()
    assert not s.errors, s.errors
    page.close()


if __name__=='__main__':
    engine = os.environ.get('BROWSER','chromium')
    html = page_html().replace(b'disabled>Draft questions from worksheet',b'>Draft questions from worksheet')
    preview,drawing = extract('axis-up')
    with sync_playwright() as pw:
        b=getattr(pw,engine).launch()
        for width in [320,1180]:
            check(b,html,preview,drawing,width)
            print(engine,width,'selection, comparison, drag recovery, undo and reopen passed')
        b.close()
