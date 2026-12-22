"""Use the native angle question and input, with local assets and no external services."""
import json
import math
import os
from pathlib import Path
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright


ROOT = Path(__file__).resolve().parents[1]
PHP = [os.environ.get('PHP_BIN','php'), str(ROOT/'tests/figureangle_question.php')]


def mount(page, case, prefill=None, omit=False):
    page.set_content('<base href="https://local.test/">'+case['html'])
    page.evaluate("""([scripts,value,omit])=>{
        const box=document.getElementById('qn0');
        if (value!==null) box.value=value;
        if (omit) box.remove();
        window.events=[];
        for (const type of ['input','change'])
            box.addEventListener(type,()=>events.push([type,box.value]));
        window.initstack=[];
        for (let i=0;i<2;i++) {
            scripts.forEach(src=>window.eval(src));
            while (initstack.length) initstack.shift()();
        }
        window.player=document.querySelector('[id^="figureangle_"]').figureAnglePlayer;
    }""",[case['js'],prefill,omit])
    expect(page.locator('.fangle-instrument')).to_have_count(1)
    assert page.evaluate('events')==[]
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')


def center(handle):
    box=handle.bounding_box()
    return box['x']+box['width']/2,box['y']+box['height']/2


def settle(page):
    page.evaluate('()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(()=>done(0))))')


def drag(page, start, end, cancel=None):
    page.mouse.move(*start)
    page.mouse.down()
    page.mouse.move(*end,steps=8)
    if cancel=='Escape':
        page.keyboard.press('Escape')
    if cancel=='lock':
        page.eval_on_selector('#qn0','e=>{e.readOnly=true;}')
    page.mouse.up()


def drawing(page, cases):
    mount(page,cases['draw'])
    answer=page.locator('#qn0')
    board=page.locator('.fangle-board')
    ray=page.locator('.fangle-ray')
    status=page.locator('.fangle-status')
    btn=lambda text:page.get_by_role('button',name=text,exact=True)
    expect(ray).to_be_enabled()
    expect(btn('Undo')).to_be_disabled()
    expect(status).to_contain_text('No answer')
    box=board.bounding_box()
    x=box['x']+box['width']/2
    y=box['y']+box['height']-31
    page.touchscreen.tap(x,y)
    assert answer.input_value()=='' and page.evaluate('events')==[]
    up=(x,box['y']+42)
    for cancel in ['Escape','lock']:
        drag(page,center(ray),up,cancel)
        assert answer.input_value()=='' and page.evaluate('events')==[]
        answer.evaluate('e=>{e.readOnly=false;}')
        settle(page)
    drag(page,center(ray),up)
    expect(answer).to_have_value('90')
    assert page.evaluate('events')==[['input','90'],['change','90']]
    for key, expected in [('Shift+ArrowRight','115'),('ArrowLeft','110'),('End','180'),('Home','0')]:
        ray.press(key)
        expect(answer).to_have_value(expected)
    btn('Undo').click()
    expect(answer).to_have_value('180')
    btn('Redo').click()
    expect(answer).to_have_value('0')
    btn('Start over').click()
    expect(answer).to_have_value('')
    btn('Undo').click()
    expect(answer).to_have_value('0')
    answer.fill('45 °')
    expect(status).to_have_text('')
    expect(btn('Undo')).to_be_disabled()
    for bad in ['010','−5','30.0','181','125deg','87','0°°','12 5','123\n°','１２５']:
        answer.fill(bad)
        expect(status).to_contain_text('whole number')
    page.touchscreen.tap(*up)
    expect(answer).to_have_value('90')
    settle(page)
    assert abs(center(ray)[0]-x)<1
    for prop in ['readOnly','disabled']:
        answer.evaluate('(e,k)=>{e[k]=true;}',prop)
        expect(ray).to_be_disabled()
        expect(btn('Start over')).to_be_disabled()
        page.mouse.click(x+47,y-30)
        expect(answer).to_have_value('90')
        btn('Zoom in').click()
        btn('Fit view').click()
        answer.evaluate('(e,k)=>{e[k]=false;}',prop)
    mount(page,cases['saved'])
    expect(answer).to_have_value('125 °')
    ray.press('ArrowUp')
    expect(answer).to_have_value('130')
    mount(page,cases['saved'],'')
    expect(answer).to_have_value('')
    ray.press('Enter')
    expect(answer).to_have_value('30')
    assert page.evaluate('events')==[['input','30'],['change','30']]
    mount(page,cases['zero'])
    ray.press('ArrowUp')
    expect(answer).to_have_value('5')
    page.evaluate("player.restore('95°')")
    expect(answer).to_have_value('95°')
    page.evaluate('player.reset()')
    expect(answer).to_have_value('')
    page.evaluate('player.destroy()')
    assert not page.locator('.fangle-instrument').count()
    expect(page.locator('[id^="figureangle_"]')).to_contain_text('whole number')
    mount(page,cases['saved'],omit=True)
    expect(ray).to_be_disabled()
    assert '125 degrees' in ray.get_attribute('aria-description')


def image_fraction(page):
    # Compare with the unpadded image, including portrait and landscape reflows.
    return page.evaluate("""()=>{
        const img=document.querySelector('.fangle-board img');
        const b=img.getBoundingClientRect();
        const c=document.querySelector('.fangle-center').getBoundingClientRect();
        const unit=Math.min(b.width/img.naturalWidth,b.height/img.naturalHeight);
        const w=img.naturalWidth*unit, h=img.naturalHeight*unit;
        return [(c.x+c.width/2-b.x-(b.width-w)/2)/w,(c.y+c.height/2-b.y-(b.height-h)/2)/h];
    }""")


def measuring(page, cases, width):
    mount(page,cases['near'])
    answer=page.locator('#qn0')
    marker=page.locator('.fangle-center')
    ray=page.locator('.fangle-ray')
    base=page.locator('.fangle-base')
    btn=lambda text:page.get_by_role('button',name=text,exact=True)
    expect(answer).to_have_value('64°')
    expect(ray).to_be_enabled()
    assert ' degrees' not in ray.get_attribute('aria-description')
    assert not btn('Use measurement').count()
    expect(ray).to_be_visible()
    assert math.dist(center(base),center(ray))>=38
    image=page.locator('.fangle-board img')
    assert 'triangle' in image.get_attribute('alt')
    area=image.bounding_box()
    page.touchscreen.tap(area['x']+area['width']*.34,area['y']+area['height']*.68)
    settle(page)
    fraction=image_fraction(page)
    assert 0.2<fraction[0]<0.42 and 0.6<fraction[1]<0.83, fraction
    for text in ('Zoom in','Fit view'):
        btn(text).click()
        settle(page)
        assert math.dist(fraction,image_fraction(page))<.006
    page.set_viewport_size({'width':690 if width==320 else 320,'height':880})
    settle(page)
    assert math.dist(fraction,image_fraction(page))<.006
    page.set_viewport_size({'width':width,'height':880})
    settle(page)
    marker.press('ArrowLeft')
    base.press('Shift+ArrowRight')
    ray.press('Shift+ArrowUp')
    btn('Undo').click()
    btn('Redo').click()
    btn('Reset tool').click()
    assert page.evaluate('events')==[]
    expect(answer).to_have_value('64°')
    # A teacher-enabled readout has an explicit opt-in to transfer a value.
    spec=dict(type='figureangle',title='Measuring',prompt='Measure the marked angle.',points=2,
              angle=dict(mode='measure',step=1,start=0,readout=True,side='left',scale='double'),
              targetImage=dict(id='triangle-centres',alt='A triangle.'),target=67,tolerance=2)
    shown=json.loads(check_output(PHP+['--item'],input=json.dumps(spec).encode()))
    mount(page,shown,'8°')
    expect(ray).to_be_enabled()
    expect(ray).to_be_visible()
    ray.press('Shift+ArrowUp')
    expect(answer).to_have_value('8°')
    expect(page.locator('.fangle-status')).to_contain_text('Measured 5°')
    btn('Use measurement').click()
    expect(answer).to_have_value('5')
    btn('Undo').click()
    expect(answer).to_have_value('5')
    btn('Undo answer').click()
    expect(answer).to_have_value('8°')
    btn('Use measurement').click()
    expect(answer).to_have_value('0')
    answer.fill('72')
    expect(btn('Undo answer')).to_be_hidden()
    answer.evaluate('e=>{e.disabled=true;}')
    expect(btn('Use measurement')).to_be_disabled()
    ray.press('End')
    expect(answer).to_have_value('72')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    # Missing assets keep the text alternative and never fabricate a result.
    # Use a second URL so an already decoded image cannot satisfy the request.
    spec['targetImage']['id']='triangle'
    missing=json.loads(check_output(PHP+['--item'],input=json.dumps(spec).encode()))
    mount(page,missing,'8')
    expect(page.locator('.fangle-status')).to_contain_text('could not load')
    expect(btn('Use measurement')).to_be_disabled()
    expect(answer).to_have_value('8')
    expect(answer).to_be_editable()


def nearby_ticks(page, width):
    for side in ('left','right'):
        for step,delta in ((5,5),(1,2)):
            spec=dict(type='figureangle',title='Draw',prompt='Draw the angle.',points=1,target=95,tolerance=0,
                      angle=dict(mode='draw',start=90,side=side,step=step,scale='double',readout=True))
            mount(page,json.loads(check_output(PHP+['--item'], input=json.dumps(spec).encode())))
            board=page.locator('.fangle-board')
            ray=page.locator('.fangle-ray')
            answer=page.locator('#qn0')
            board.scroll_into_view_if_needed()
            settle(page)
            box=board.bounding_box()
            ox=box['x']+box['width']/2
            oy=box['y']+box['height']-31
            radius=box['width']/2-32
            # The dot itself commits the existing position, not a nearby
            # value caused by subpixel rounding of the pointer position.
            page.touchscreen.tap(*center(ray))
            expect(answer).to_have_value('90')
            for target in (90+delta,90-delta):
                page.evaluate('window.events=[]')
                angle=math.radians(target if side=='right' else 180-target)
                x=ox+(radius-1)*math.cos(angle)
                y=oy-(radius-1)*math.sin(angle)
                if width==320:
                    assert page.evaluate('([x,y])=>document.elementFromPoint(x,y).classList.contains("fangle-ray")',[x,y])
                page.touchscreen.tap(x,y)
                expect(answer).to_have_value(str(target))
                assert page.evaluate('events')==[['input',str(target)],['change',str(target)]]
                page.get_by_role('button',name='Undo',exact=True).click()
                expect(answer).to_have_value('90')
                settle(page)


def run():
    data=json.loads(check_output(PHP+['--browser']))
    with sync_playwright() as api:
        for engine in os.environ.get('ENGINES',os.environ.get('STUDIO_BROWSER','chromium')).split(','):
            browser=getattr(api,engine).launch()
            for width in (320,1180):
                page=browser.new_page(viewport={'width':width,'height':880},has_touch=True,service_workers='block')
                errors=[]
                page.on('pageerror',lambda e:errors.append(str(e)))
                page.route('**/*',lambda r:r.fulfill(path=ROOT/'img/studio/triangle-centres.png')
                           if r.request.url=='https://local.test/img/studio/triangle-centres.png' else r.abort())
                page.set_default_timeout(4800)
                drawing(page,data)
                nearby_ticks(page,width)
                measuring(page,data,width)
                assert not errors, errors
                page.close()
                print(engine,width,'native protractor input, overlay, zoom, locks and recovery passed')
            browser.close()


if __name__=='__main__':
    run()
