"""Native cell callouts, camera-independent history and actual learner credit.
Use PHP_BIN and BROWSER as for plantpart_browser.py. No server or accounts.
"""
import os

from playwright.sync_api import expect, sync_playwright
from plantpart_browser import mount, native, flush


# Record displayed leader endpoints instead of using private part positions.
WATCH = """() => {
    const ctx=CanvasRenderingContext2D.prototype;
    const clear=ctx.clearRect, text=ctx.fillText, ellipse=Path2D.prototype.ellipse;
    let dot;
    ctx.clearRect=function(...args) {
        if (this.canvas.matches('.fl-plant canvas')) { window.pins={}; dot=null; }
        return clear.apply(this,args);
    };
    Path2D.prototype.ellipse=function(x,y,rx,ry,...args) {
        if (rx===3 && ry===3) dot=[x,y];
        return ellipse.call(this,x,y,rx,ry,...args);
    };
    ctx.fillText=function(n,x,y,...args) {
        if (this.canvas.matches('.fl-plant canvas')) {
            pins[Number(n)]={x,y,dot};
            dot=null;
        }
        return text.call(this,n,x,y,...args);
    };
}"""


def exercise(page, number, turns):
    target = 'wall' if number==7 else 'membrane'
    item = dict(type='plantcell', title='Cell', prompt='Choose the indicated part.', points=1, targets=[target])
    history = []
    mount(page,native(item,history))
    page.evaluate(WATCH)
    canvas=page.locator('.fl-plant canvas')
    box=page.locator('#qn0')
    part=page.locator('.fl-plant-parts button').nth(number-1)

    def painted():
        page.evaluate('()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(()=>done())))')
        return page.evaluate('pins')

    def tap(x,y):
        canvas.evaluate("el=>el.scrollIntoView({block:'center',behavior:'instant'})")
        rect=canvas.bounding_box()
        point=round(rect['x']+x),round(rect['y']+y)
        if page.viewport_size['width']<500:
            page.touchscreen.tap(*point)
        else:
            page.mouse.click(*point)

    def score(text):
        expect(box).to_have_value(text)
        assert page.evaluate('events.splice(0)')==[['input',text],['change',text]]
        history.append(flush(page,0))
        assert history[-1]['qn0']==text
        saved=native(item,history)
        assert saved['credit']==int(text==str(number)), (number,text,saved['credit'])
        return saved

    canvas.press('Home')
    initial=painted()
    for key in ['ArrowRight']*turns+['ArrowDown']*3:
        canvas.press(key)
    turned=painted()
    assert len(turned)==7 and initial!=turned
    assert page.evaluate('events')==[]
    flush(page)
    # Before the fix the dots landed on the nucleus or a green oval.
    tap(*turned[str(number)]['dot'])
    score(str(number))
    expect(part).to_have_attribute('aria-pressed','true')
    assert painted()==turned
    # A direct click in the purple sphere, clear of its number, must
    # remain a different response and earn no credit for either boundary.
    sphere=turned['3']
    tap(sphere['x']-18,sphere['y']-13)
    score('3')
    canvas.press('ArrowUp')
    moved=painted()
    assert moved!=turned
    canvas.press('Control+z')
    score(str(number))
    assert painted()==moved
    canvas.press('Control+Shift+z')
    score('3')
    assert painted()==moved
    canvas.press('Control+z')
    saved=score(str(number))
    canvas.press('Home')
    assert painted()==initial
    assert page.evaluate('events')==[]
    flush(page)
    mount(page,saved)
    expect(part).to_have_attribute('aria-pressed','true')
    expect(box).to_have_value(str(number))
    expect(page.get_by_role('button',name='Undo answer')).to_be_disabled()


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            page=browser.new_page(offline=True,has_touch=width<500,viewport={'width':width,'height':745},
                                  reduced_motion='reduce',device_scale_factor=2 if width<500 else 1)
            errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)))
            for number,turns in ((7,3),(6,4)):
                exercise(page,number,turns)
            assert not errors, errors
            page.close()
            print(browser.browser_type.name, width, 'visible callouts, direct surface, undo/redo and credit passed')
        browser.close()
