"""Exercise per-point editing in the real Studio host, with synthetic PDF shapes.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_vector_marks.py
The source project, image store and PDF reader are local test doubles.
"""
from copy import deepcopy
import os
from unittest.mock import patch

from playwright.sync_api import expect, sync_playwright
import stemstudio_vector_safety as studio
from stemstudio_vector_safety import button, would_discard


def circles(rows, radius=5, fill='#e06807', **options):
    """Independent horizontal and vertical profiles of four cubic quarters."""
    def profile(r):
        k = round(.55*r, 4)
        return [r,r,k,0,-k,-r,-r,-r,-k,0,k,r], [0,k,r,r,r,k,0,-k,-r,-r,-r,-k]
    x,y = profile(radius)
    xx,yy = profile(radius+.01)
    d = [['M',x[0],y[0]]]
    for start in (1,4,7,10):
        d.append(['C',*[v for j in range(start,start+3) for v in (x[j%12],y[j%12])]])
    return dict(studio.LINE, lineWidth=1, d=d, marks=rows, markX=[x,xx], markY=[y,yy], fill=fill, **options)


BASE = dict(studio.LINE, d=[['M',12,136],['L',276,136]])
MEDIUM = dict(studio.DRAWING, labels=[], paths=[
    BASE,
    circles([[26.125,48.9375,0,0],[80,65,0,0],[158,67,1,1],[158,67,0,1],
             [183,58,0,0],[227,48,0,0]], clip=[20,18,236,100]),
    circles([[192,112,0,0]], fill=None),
])
DENSE = dict(studio.DRAWING, labels=[], paths=[
    circles([[8+3*(i%90),10+3*(i//90),0,0] for i in range(3600)], radius=1.2),
])


def start(browser, html, width, share=True):
    s = studio.Studio(browser,html)
    s.page.set_viewport_size({'width':width,'height':760})
    s.page.evaluate("""()=>{
        const send=window.fetch;
        window.drawings=[];
        window.fetch=function(url,init) {
            if (String(url).includes('action=saveIllustration')) window.drawings.push(init.body.get('file'));
            return send.apply(this,arguments);
        };
    }""")
    s.select()
    if not share:
        s.share.uncheck()
    s.open()
    s.canvas = s.editor.locator('.studio-vector-canvas')
    s.frame = s.editor.locator('.studio-vector-frame')
    s.label = lambda n:s.editor.get_by_label(n,exact=True)
    s.action = lambda n:button(s.editor,n)
    s.number = s.label('Point number')
    s.x,s.y = s.label('X position'),s.label('Y position')
    return s


def at(s,x,y):
    s.canvas.scroll_into_view_if_needed()
    box = s.canvas.bounding_box()
    return (box['x']+x*box['width']/studio.W, box['y']+y*box['height']/studio.H)


def student_pixels(s,index,drawing):
    # Compare every student pixel to a fresh render without any selection.
    assert s.page.evaluate("""async ([index,drawing])=>{
        const {drawVector}=await import('/javascript/stemstudio-vector-drawing.js');
        const clean=document.createElement('canvas');
        drawVector(clean,drawing);
        const png=new Image(), copy=document.createElement('canvas');
        png.src=await new Promise((resolve,reject)=>{
            const reader=new FileReader();
            reader.onload=()=>resolve(reader.result);
            reader.onerror=()=>reject(reader.error);
            reader.readAsDataURL(window.drawings[index]);
        });
        await png.decode();
        copy.width=png.naturalWidth;
        copy.height=png.naturalHeight;
        copy.getContext('2d').drawImage(png,0,0);
        const pixels=c=>c.getContext('2d').getImageData(0,0,c.width,c.height).data;
        const a=pixels(clean), b=pixels(copy);
        return copy.width===clean.width && copy.height===clean.height && a.every((v,i)=>b[i]===v);
    }""",[index,drawing])


def motion(s,engine,width):
    page = s.page
    # A touch selects the topmost overlapping mark. Numeric navigation
    # can still reach the lower one. A cancelled gesture keeps approval.
    page.touchscreen.tap(*at(s,158,67))
    expect(s.number).to_have_value('4')
    s.check.check()
    s.canvas.evaluate("""e=>e.addEventListener('pointerdown',p=>window.dragId=p.pointerId,{once:true})""")
    page.mouse.move(*at(s,80,65))
    page.mouse.down()
    page.mouse.move(*at(s,63,35),steps=4)
    expect(s.apply).to_be_disabled()
    s.canvas.evaluate("""e=>e.dispatchEvent(new PointerEvent('pointercancel',{pointerId:window.dragId}))""")
    page.mouse.up()
    expect(s.x).to_have_value('80')
    expect(s.y).to_have_value('65')
    expect(s.check).to_be_checked()
    expect(s.action('Undo edit')).to_be_disabled()
    s.check.uncheck()
    assert not would_discard(page)
    s.check.check()
    # A complete gesture hitting both edges of the clip is one undo step.
    x,y = at(s,80,65)
    u,v = at(s,9,130)
    if engine=='chromium' and width==320:
        session = page.context.new_cdp_session(page)
        for i in range(9):
            phase = 'touchStart' if i==0 else 'touchEnd' if i==8 else 'touchMove'
            pts = [] if i==8 else [{'id':1,'x':x+(u-x)*i/7,'y':y+(v-y)*i/7}]
            session.send('Input.dispatchTouchEvent',dict(type=phase,touchPoints=pts))
        session.detach()
    else:
        page.mouse.move(x,y)
        page.mouse.down()
        page.mouse.move(u,v,steps=7)
        page.mouse.up()
    expect(s.x).to_have_value('20')
    expect(s.y).to_have_value('118')
    expect(s.check).not_to_be_checked()
    s.action('Undo edit').press('Enter')
    expect(s.x).to_have_value('80')
    expect(s.action('Undo edit')).to_be_disabled()
    s.action('Redo edit').press('Enter')
    expect(s.y).to_have_value('118')
    s.action('Undo edit').press('Enter')


def edit(browser,html,engine,width):
    s = start(browser,html,width,share=width==320)
    page,action,label = s.page,s.action,s.label
    expect(s.pick.locator('option')).to_have_count(4)
    expect(s.pick.locator('option').nth(2)).to_have_text('Point set 2 · 6 points')
    s.pick.select_option('path-1')
    expect(s.number).to_have_value('1')
    expect(s.x).to_have_value('26.125')
    expect(s.y).to_have_value('48.9375')
    expect(label('Line style')).to_have_count(0)
    expect(label('Stroke color')).to_have_count(0)
    assert s.editor.evaluate("d=>d.scrollWidth<=d.clientWidth+1")
    for name in ['Previous point','Next point','Show point','Remove point','Reset point colors']:
        assert action(name).bounding_box()['height']>=44
    # A whole-pixel nudge must keep the imported fractional offset intact.
    s.x.press('ArrowUp')
    expect(s.x).to_have_value('27.125')
    expect(s.x).not_to_have_attribute('aria-invalid','true')
    action('Undo edit').press('Enter')
    expect(s.x).to_have_value('26.125')
    motion(s,engine,width)
    s.check.check()
    s.number.fill('7')
    expect(s.number).to_have_attribute('aria-invalid','true')
    expect(s.apply).to_be_disabled()
    s.number.press('Escape')
    expect(s.editor).to_be_visible()
    expect(s.number).to_have_value('2')
    action('Next point').press('Enter')
    expect(action('Next point')).to_be_focused()
    expect(s.number).to_have_value('3')
    expect(s.check).to_be_checked()
    s.number.press('Enter')
    expect(s.x).to_be_focused()
    for field,text in ((s.x,'19.99'),(s.y,'118.01'),(s.x,'111.267')):
        field.fill(text)
        expect(field).to_have_attribute('aria-invalid','true')
        expect(s.apply).to_be_disabled()
        expect(s.pick).to_be_disabled()
        expect(action('Remove point')).to_be_disabled()
        field.press('Escape')
        expect(s.editor).to_be_visible()
    expect(s.check).not_to_be_checked()
    s.x.fill('132.54')
    s.x.press('Shift+ArrowUp')
    expect(s.x).to_have_value('132.55')
    s.y.fill('45.25')
    assert would_discard(page)
    fill,outline = label('Point fill'),label('Point outline')
    fill.fill('#107918')
    outline.fill('#702721')
    action('Reset point colors').press('Enter')
    expect(fill).to_have_value('#e06807')
    action('Undo edit').press('Enter')
    expect(fill).to_have_value('#107918')
    expect(outline).to_have_value('#702721')
    action('Next point').tap()
    expect(s.x).to_have_value('158')
    expect(fill).to_have_value('#e06807')
    action('Previous point').tap()
    expect(s.x).to_have_value('132.55')
    expect(s.y).to_have_value('45.25')
    action('Show original').tap()
    assert s.editor.locator('.studio-vector-fields').evaluate('e=>e.inert')
    action('Show changes').tap()
    expect(fill).to_have_value('#107918')
    s.pick.select_option('path-2')
    expect(fill).to_have_count(0)
    expect(action('Next point')).to_be_disabled()
    outline.fill('#6324ff')
    action('Remove point').tap()
    expect(s.pick).to_have_value('')
    expect(s.pick.locator('option')).to_have_count(3)
    action('Undo edit').press('Enter')
    expect(outline).to_have_value('#6324ff')
    action('Reset drawing').press('Enter')
    s.pick.select_option('path-1')
    s.number.fill('3')
    expect(s.x).to_have_value('158')
    action('Undo edit').press('Enter')
    expect(outline).to_have_value('#6324ff')
    s.check.check()
    s.apply.tap()
    expect(s.editor).not_to_be_visible()
    answers = s.saved()['questions']
    changed = deepcopy(MEDIUM)
    changed['paths'][1]['marks'][2] = [132.55,45.25,1,1,'#702721','#107918']
    changed['paths'][2]['marks'][0] = [192,112,0,0,'#6324ff',None]
    assert answers[0]['diagram']['pdfDrawing']==changed
    assert answers[0]['diagram']['originalCrop']['id']==studio.ORIGINAL
    assert answers[0]['diagram']['alt']=='Signal over time'
    if width==320:
        assert answers[0]['diagram']==answers[1]['diagram']
    else:
        assert answers[1]==studio.PAIR[1]
    for original,item in zip(studio.PAIR,answers):
        for key in ('type','prompt','number','points','title'):
            assert original[key]==item[key]
        if width==320 or item is answers[0]:
            assert not item['approved'] and 'pin' not in item
    student_pixels(s,0,MEDIUM)
    student_pixels(s,1,changed)
    page.reload()
    expect(s.cards).to_have_count(2)
    button(s.first,'Edit PDF drawing').press('Enter')
    expect(s.editor).to_be_visible()
    s.pick.select_option('path-1')
    s.number.fill('3')
    expect(s.x).to_have_value('132.55')
    expect(fill).to_have_value('#107918')
    expect(outline).to_have_value('#702721')
    assert not would_discard(page)
    assert not s.errors,s.errors
    page.close()


def dense(browser,html,width):
    s = start(browser,html,width)
    expect(s.pick.locator('option')).to_have_count(2)
    s.pick.select_option('path-0')
    expect(s.number).to_have_value('1')
    s.number.fill('')
    s.number.press_sequentially('3600')
    expect(s.number).to_be_focused()
    expect(s.x).to_have_value('275')
    expect(s.y).to_have_value('127')

    def on_screen():
        return s.frame.evaluate("""e=>{
            const r=e.getBoundingClientRect(), box=e.querySelector('canvas').getBoundingClientRect();
            const x=box.left+box.width*275/288, y=box.top+box.height*127/148;
            return x>=r.left && x<=r.right && y>=r.top && y<=r.bottom;
        }""")

    s.action('Zoom in').tap()
    assert on_screen()
    s.action('Next point').press('Enter')
    expect(s.number).to_have_value('1')
    s.action('Previous point').press('Enter')
    expect(s.number).to_have_value('3600')
    assert on_screen()
    s.frame.evaluate('e=>e.scrollTo(0,0)')
    s.action('Show point').press('Enter')
    expect(s.frame).to_be_focused()
    assert on_screen()
    assert not would_discard(s.page)
    s.action('Remove point').press('Enter')
    expect(s.number).to_have_value('3599')
    expect(s.x).to_have_value('272')
    expect(s.number).to_be_focused()
    s.action('Undo edit').tap()
    expect(s.number).to_have_value('3600')
    s.action('Redo edit').tap()
    expect(s.number).to_have_value('3599')
    s.check.check()
    s.apply.tap()
    expect(s.editor).not_to_be_visible()
    saved = s.saved()['questions']
    expected = deepcopy(DENSE)
    expected['paths'][0]['marks'].pop()
    assert all(q['diagram']['pdfDrawing']==expected for q in saved)
    assert not s.errors,s.errors
    s.page.close()


def last(browser,html):
    s = start(browser,html,320)
    s.pick.select_option('path-1')
    s.action('Remove point').tap()
    expect(s.editor.get_by_text('Keep at least one visible point or line.')).to_be_visible()
    expect(s.action('Undo edit')).to_be_disabled()
    expect(s.number).to_have_value('1')
    assert not s.errors,s.errors
    s.page.close()


if __name__=='__main__':
    engine = os.environ.get('BROWSER','chromium')
    html = studio.page_html().replace(b'disabled>Draft questions from worksheet',b'>Draft questions from worksheet')
    with sync_playwright() as pw:
        browser = getattr(pw,engine).launch()
        for width in (320,1180):
            with patch.object(studio,'DRAWING',MEDIUM):
                edit(browser,html,engine,width)
            print(engine,width,'point editing, touch, keyboard, deletion, sharing, reload and student PNG passed')
            with patch.object(studio,'DRAWING',DENSE):
                dense(browser,html,width)
            print(engine,width,'3,600 point navigation, zoom, history and deletion passed')
        single = dict(MEDIUM,paths=[dict(BASE,stroke='#ffffff'), MEDIUM['paths'][2]])
        with patch.object(studio,'DRAWING',single):
            last(browser,html)
        print(engine,'last visible point protected')
        browser.close()
