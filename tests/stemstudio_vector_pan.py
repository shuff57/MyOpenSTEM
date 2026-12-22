"""PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_vector_pan.py

Use the real chart, controls and clipped canvas. Chromium additionally
supports a continuous touch gesture through its browser protocol.
"""
import os

from playwright.sync_api import expect, sync_playwright

from stemstudio_vector_axes import AxisStudio, CROP, extract
from stemstudio_vector_safety import PAIR, button, page_html, would_discard


def shift(frame):
    return frame.evaluate('e=>[e.scrollLeft,e.scrollTop]')


def pan(browser,html,preview,drawing,width,height):
    s = AxisStudio(browser,html,'axis-up',width,preview,drawing)
    p = s.page
    p.set_viewport_size({'width':width,'height':height})
    frame = s.editor.locator('.studio-vector-frame')
    canvas = frame.locator('canvas')
    undo = button(s.editor,'Undo edit')
    hand = button(s.editor,'Pan only')
    fit = button(s.editor,'Fit drawing')
    zoom = button(s.editor,'Zoom in')

    def view():
        frame.evaluate("e=>e.scrollIntoView({block:'center'})")
        return frame.bounding_box()

    def swipe(x,y,dx,dy,touch=False):
        box = view()
        x += box['x']
        y += box['y']
        if touch:
            session = p.context.new_cdp_session(p)
            for i in range(9):
                pts = [] if i==8 else [{'id':1,'x':x+i*dx/7,'y':y+i*dy/7}]
                kind = 'touchStart' if i==0 else 'touchEnd' if i==8 else 'touchMove'
                session.send('Input.dispatchTouchEvent',dict(type=kind,touchPoints=pts))
            session.detach()
        else:
            p.mouse.move(x,y)
            p.mouse.down()
            p.mouse.move(x+dx,y+dy,steps=5)
            p.mouse.up()

    def origin():
        frame.focus()
        expect(frame).to_be_focused()
        for key in ['ArrowLeft','ArrowUp','ArrowUp','ArrowUp']:
            frame.press(key)
        assert shift(frame)==[0,0]

    def recover():
        fit.tap()
        expect(zoom).to_be_visible()
        expect(hand).to_be_hidden()
        assert shift(frame)==[0,0]
        assert frame.evaluate('e=>e.tabIndex===-1 && e.scrollWidth<=e.clientWidth+1 && e.scrollHeight<=e.clientHeight+1')
        assert s.editor.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
        expect(undo).to_be_disabled()
        assert not would_discard(p)

    zoom.tap()
    vw,vh,xmax,ymax = frame.evaluate('e=>[e.clientWidth,e.clientHeight,e.scrollWidth-e.clientWidth,e.scrollHeight-e.clientHeight]')
    assert xmax>60 and ymax>10
    expect(frame).to_be_in_viewport(ratio=.98)
    expect(fit).to_be_in_viewport(ratio=.9)
    assert hand.bounding_box()['height']>=44
    assert canvas.evaluate("e=>getComputedStyle(e).touchAction.includes('pinch-zoom')")
    expect(hand).to_have_attribute('aria-pressed','false')
    expect(frame).to_have_accessible_name('Zoomed drawing. Use the arrow keys to pan.')
    frame.focus()
    frame.press('ArrowRight')
    frame.press('ArrowDown')
    xoff,yoff = shift(frame)
    assert abs(xmax-xoff)<1.5 and yoff>0
    assert frame.evaluate("""e=>e.dispatchEvent(new KeyboardEvent('keydown',{
        key:'ArrowRight',ctrlKey:true,bubbles:true,cancelable:true}))""")
    origin()
    # Start on paper. Crossing an axis cannot start a new edit mid-swipe.
    swipe(vw*.75,vh*.15,-vw*.64,0,touch=browser.browser_type.name=='chromium')
    assert abs(xmax-shift(frame)[0])<1.5
    expect(undo).to_be_disabled()
    origin()

    # Pan from a real line and from the original image. Neither may move
    # the geometry or reset an earlier view position during comparison.
    hand.tap()
    expect(hand).to_have_attribute('aria-pressed','true')
    view()
    box = canvas.bounding_box()
    sx,sy = box['width']/CROP[2],box['height']/CROP[3]
    axis_x = (4*114-CROP[0])*sx
    swipe(axis_x,vh*.55,-38,-25)
    assert min(shift(frame))>15, shift(frame)
    expect(s.pick).to_have_value('')
    previous = shift(frame)
    button(s.editor,'Show original').tap()
    expect(hand).to_be_hidden()
    assert shift(frame)==previous
    swipe(vw*.6,vh*.45,-60,0)
    assert shift(frame)[0]>previous[0]
    button(s.editor,'Show changes').tap()
    expect(hand).to_have_attribute('aria-pressed','true')
    recover()

    # Fit must leave a fresh zoom in edit mode. Tapping the plotted title
    # selects it, a real drag moves it, and Undo restores its location.
    zoom.tap()
    expect(hand).to_have_attribute('aria-pressed','false')
    label = next(l for l in drawing['labels'] if l['text']=='Speed')
    x,y = label['x']*sx,label['y']*sy
    view()
    canvas.tap(position={'x':x,'y':y})
    name = s.editor.get_by_label('Label text',exact=True)
    expect(name).to_have_value('Speed')
    if browser.browser_type.name=='chromium':
        swipe(x,y,2,0,touch=True)
        expect(undo).to_be_disabled()
    swipe(x,y,13,0)
    center = s.editor.get_by_label('Horizontal center')
    assert abs((float(center.input_value())-label['x'])*sx-13)<1.5
    assert shift(frame)==[0,0]
    undo.click()
    assert float(center.input_value())==label['x']
    recover()
    button(s.editor,'Cancel').click()
    assert not s.errors and not s.uploads and s.saved()['questions']==PAIR
    p.close()


if __name__ == '__main__':
    engine = os.environ.get('BROWSER','chromium')
    template = page_html().replace(b'disabled>Draft questions from worksheet',b'>Draft questions from worksheet')
    original,chart = extract('axis-up')
    with sync_playwright() as pw:
        b = getattr(pw,engine).launch()
        for size in [(320,420),(1180,820)]:
            pan(b,template,original,chart,*size)
            print(engine,*size,'zoom pan, comparison, edit, fit and recovery passed')
        b.close()
