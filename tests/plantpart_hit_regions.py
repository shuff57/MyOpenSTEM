"""Check clipped callouts and the scored ink beside them. Offline, PHP_BIN and BROWSER."""
from math import dist, pi
import os

from playwright.sync_api import expect, sync_playwright

from flower3d_overlap import WATCH as FLOWER
from plantcell_overlap import WATCH as CELL
from plantpart_browser import flush, mount, native


def exercise(page, flower):
    item=dict(type='flower3d' if flower else 'plantcell', title='Specimen', points=1,
              prompt='Choose one part.', targets=['petal' if flower else 'wall'])
    mount(page,native(item,[]))
    page.evaluate(FLOWER if flower else CELL)
    canvas=page.locator('.fl-plant canvas')
    box=page.locator('#qn0')
    buttons=page.locator('.fl-plant-parts button')
    history=[]

    def painted():
        page.evaluate('()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(()=>done())))')
        return page.evaluate('pins')

    def tap(x,y,ink=None):
        # Use the rendered box even when zoom and the fractional CSS height
        # differ from the drawing's local coordinates. Confirm real ink.
        point=canvas.evaluate("""(el,[x,y,ink])=>{
            el.scrollIntoView({block:'center',behavior:'instant'});
            const b=el.getBoundingClientRect(),sx=b.width/el.clientWidth,sy=b.height/el.clientHeight;
            const out=[Math.round(b.x+x*sx),Math.round(b.y+y*sy)];
            if(document.elementFromPoint(...out)!==el) throw Error('Clipped tap');
            if(ink){
                const px=(out[0]-b.x)*el.width/b.width,py=(out[1]-b.y)*el.height/b.height;
                const data=el.getContext('2d').getImageData(Math.round(px)-2,Math.round(py)-2,4,4).data;
                for(let i=0;i<data.length;i+=4){
                    const [r,g,b,a]=data.slice(i,i+4);
                    if(ink==='pink' ? !(r>g+26 && r>b+10 && a===255) : a!==0) throw Error(ink);
                }
            }
            return out;
        }""",[x,y,ink])
        page.touchscreen.tap(*point)

    def saved(value):
        expect(box).to_have_value(value)
        assert page.evaluate('events.splice(0)')==[['input',value],['change',value]]
        history.append(flush(page,0))
        assert history[-1]['qn0']==value
        if value:
            expect(buttons.nth(int(value)-1)).to_have_attribute('aria-pressed','true')
        result=native(item,history)
        assert result['credit']==int(value==correct), (value,result['credit'])
        return result

    correct='1' if flower else '7'
    if flower:
        canvas.press('=')
        canvas.press('=')
        pins=painted()
        # Unmarked pink sheet between callouts was counted as anther or
        # style. Empty space near a badge should still enlarge its target.
        for x,y,n,ink in [(14,38,'1','pink'),(239,22,'1','pink'),(258,110,'7','blank'),
                         (pins['3']['x'],pins['3']['y'],'3',None)]:
            tap(x,y,ink)
            saved(n)
            canvas.press('Control+z')
            saved('')
            assert painted()==pins
        canvas.press('ArrowRight')
        pins=painted()
    else:
        page.locator('.fl-plant').evaluate('el=>el.style.zoom=2')
        for key in ['ArrowLeft']*3+['ArrowDown']*3+['=','Shift+ArrowRight']:
            canvas.press(key)
        pins=painted()
        # At this crop two boundary dots once overlapped. Tapping the
        # center of the visible wall dot submitted the membrane instead.
        assert dist(pins['6']['dot'],pins['7']['dot'])>=7
        tap(*pins['6']['dot'])
        saved('6')
        canvas.press('Control+z')
        saved('')
        assert painted()==pins

    assert not page.evaluate('events')
    flush(page)
    tap(*pins[correct]['dot'])
    answer=saved(correct)
    canvas.press('ArrowUp')
    moved=painted()
    assert moved!=pins and not page.evaluate('events')
    canvas.press('Control+z')
    saved('')
    assert painted()==moved
    canvas.press('Control+Shift+z')
    saved(correct)
    assert painted()==moved
    mount(page,answer)
    page.evaluate(FLOWER if flower else CELL)
    expect(box).to_have_value(correct)
    expect(buttons.nth(int(correct)-1)).to_have_attribute('aria-pressed','true')

    def point(row):
        return row['dot'] or [row['x'],row['y']]

    # At high magnification a drag and its keyboard equivalent should
    # reveal the same structures. Neither action edits the restored answer.
    page.set_viewport_size({'width':320,'height':390})
    page.locator('.fl-plant').evaluate('el=>el.style.zoom=2')
    for setup,keys,dx,dy in [([], ['ArrowRight']*3, .26*3/pi, 0),
                              ([], ['ArrowUp']*2, 0, .17),
                              (['=','='], ['Shift+ArrowLeft'], .15, 0)]:
        for key in ['Home']+setup+keys:
            canvas.press(key)
        expected=painted()
        for key in ['Home']+setup:
            canvas.press(key)
        painted()
        canvas.evaluate("el=>el.scrollIntoView({block:'center',behavior:'instant'})")
        rect=canvas.bounding_box()
        x,y=[round(rect[k]+rect[size]/2) for k,size in [('x','width'),('y','height')]]
        page.mouse.move(x,y)
        page.mouse.down()
        page.mouse.move(x+round(dx*rect['width']),y+round(dy*rect['height']),steps=5)
        page.mouse.up()
        actual=painted()
        assert expected and set(actual)==set(expected)
        # Allow a rounded pointer coordinate when comparing the anchors.
        distances=[dist(point(actual[n]),point(row)) for n,row in expected.items()]
        assert max(distances)<2, (keys,distances)
        expect(box).to_have_value(correct)
        assert not page.evaluate('events')
        flush(page)
    page.set_viewport_size({'width':280,'height':390})
    # A clipped or obscured part remains available by keyboard.
    for index in range(buttons.count()):
        button=buttons.nth(index)
        prior=box.input_value()
        button.press('Space')
        expect(button).to_be_focused()
        if str(index+1)!=prior:
            saved(str(index+1))
        else:
            expect(box).to_have_value(prior)
            assert not page.evaluate('events')
            flush(page)


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for flower in (True,False):
            page=browser.new_page(offline=True,has_touch=True,viewport={'width':280,'height':390},
                                  reduced_motion='reduce',device_scale_factor=2)
            errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)))
            exercise(page,flower)
            assert not errors,errors
            page.close()
            print(browser.browser_type.name,'flower' if flower else 'cell',
                  'overlap, zoom, rotation, touch, keyboard, undo and saved grades passed')
        browser.close()
