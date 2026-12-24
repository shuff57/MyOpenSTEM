"""Offline native flower marker checks. Use PHP_BIN and BROWSER as for plantpart_browser.py."""
import os

from playwright.sync_api import expect, sync_playwright
from plantpart_browser import mount, native, flush


# Listen to canvas paint, not the model's private ownership buffer.
WATCH="""()=>{
    const ctx=CanvasRenderingContext2D.prototype;
    const clear=ctx.clearRect,text=ctx.fillText,arc=ctx.arc;
    let dot;
    ctx.clearRect=function(...args) {
        if (this.canvas.matches('.fl-plant canvas')) { window.pins={}; dot=null; }
        return clear.apply(this,args);
    };
    ctx.arc=function(x,y,r,...args) {
        if (r===2.6) dot=[x,y];
        return arc.call(this,x,y,r,...args);
    };
    ctx.fillText=function(n,x,y,...args) {
        if (this.canvas.matches('.fl-plant canvas')) {
            pins[Number(n)]={x,y,dot};
            dot=null;
        }
        return text.call(this,n,x,y,...args);
    };
}"""


def exercise(page, width):
    item=dict(type='flower3d', title='Flower', prompt='Choose the indicated structures.',
              targets=['filament','ovary'], partWeights={'filament':3,'ovary':1}, partial=True, points=4)
    history=[]
    mount(page,native(item,history))
    canvas=page.locator('.fl-plant canvas')
    box=page.locator('#qn0')
    selected=page.locator('.fl-plant-parts [aria-pressed=true]')
    page.evaluate(WATCH)

    def painted():
        page.evaluate('()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(()=>done())))')
        return page.evaluate('pins')

    def tap(x,y):
        canvas.evaluate("el=>el.scrollIntoView({block:'center',behavior:'instant'})")
        r=canvas.bounding_box()
        pointer=page.touchscreen.tap if width<500 else page.mouse.click
        pointer(round(r['x']+x),round(r['y']+y))

    def autosave(value):
        expect(box).to_have_value(value)
        assert page.evaluate('events.splice(0)')==[['input',value],['change',value]]
        batch=flush(page,0)
        assert batch['qn0']==value
        return batch

    def score(value,credit):
        history.append(autosave(value))
        saved=native(item,history)
        assert saved['credit']==credit and saved['value']==value,(value,saved['credit'])
        return saved

    canvas.press('Home')
    initial=painted()
    assert set(initial)=={str(n) for n in range(1,11)}
    # Each visible dot must have the same effect as its numbered disk.
    for n,row in initial.items():
        tap(*row['dot'])
        autosave(n)
        tap(row['x'],row['y'])
        autosave('')
    for _ in range(5):
        canvas.press('ArrowDown')
    tilted=painted()
    assert tilted!=initial and not page.evaluate('events')
    flush(page)
    # These used to submit 2 (sepal), 1 (petal) and 9 (receptacle) on a
    # phone. At desktop width the same tap could miss the model entirely.
    tap(*tilted['4']['dot'])
    score('4',.75)
    canvas.press('ArrowRight')
    turned=painted()
    tap(*turned['4']['dot'])
    score('',0)
    canvas.press('Control+z')
    score('4',.75)
    canvas.press('ArrowRight')
    turned=painted()
    tap(*turned['7']['dot'])
    score('4, 7',1)
    canvas.press('Home')
    for _ in range(5):
        canvas.press('ArrowDown')
    assert tilted==painted()
    # Bare petal well outside the dot adds a wrong response. Full credit
    # must return only after the learner actually removes that selection.
    x,y=tilted['1']['dot']
    tap(x+10,y+11)
    extras=score('1, 4, 7',0)
    expect(selected).to_have_count(3)
    canvas.press('ArrowUp')
    moved=painted()
    canvas.press('Control+z')
    score('4, 7',1)
    assert painted()==moved
    canvas.press('Control+Shift+z')
    score('1, 4, 7',0)
    assert painted()==moved
    canvas.press('Control+z')
    saved=score('4, 7',1)
    # Reopening an old attempt cannot silently erase an extra selection.
    mount(page,extras)
    expect(box).to_have_value('1, 4, 7')
    expect(selected).to_have_count(3)
    canvas.press('ArrowLeft')
    assert not page.evaluate('events')
    flush(page)
    expect(box).to_have_value('1, 4, 7')
    mount(page,saved)
    expect(box).to_have_value('4, 7')
    expect(selected).to_have_count(2)
    expect(page.get_by_role('button',name='Undo answer')).to_be_disabled()


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            page=browser.new_page(offline=True,has_touch=width<500,viewport={'width':width,'height':745},
                                  reduced_motion='reduce',device_scale_factor=2 if width<500 else 1)
            errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)))
            exercise(page,width)
            assert not errors, errors
            page.close()
            print(browser.browser_type.name,width,'all 10 flower markers, rotation, history and weighted credit passed')
        browser.close()
