"""Run the native question compiler and try both layouts at the corners of an image."""
import base64
import json
import os
from pathlib import Path
import subprocess

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[1]
render = r"""require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require 'includes/stemstudioauthor.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$item=['type'=>'multipart','prompt'=>'Label the plant cell.','points'=>2,
    'diagram'=>['id'=>'cell-diagram','labels'=>'Wall,Nucleus','alt'=>'Plant cell'],
    'parts'=>[
        ['type'=>'string','points'=>1,'blankanswer'=>'Wall','prompt'=>'Part A ___','pin'=>['x'=>0,'y'=>0]],
        ['type'=>'string','points'=>1,'blankanswer'=>'Nucleus','prompt'=>'Part B ___','pin'=>['x'=>100,'y'=>100]]
    ]];
$compiled=stemStudioCompileQuestion($item,true);
$render=stemStudioRender($DBH,$compiled,7,true,false);
echo $render['html'];
"""
html = subprocess.check_output([os.environ.get('PHP_BIN', 'php'), '-r', render], cwd=ROOT, text=True)
png = (ROOT / 'img/studio/cell-diagram.png').read_bytes()
html = html.replace('/img/studio/cell-diagram.png', 'data:image/png;base64,' + base64.b64encode(png).decode())

# A real multipart render exercises two-digit field IDs and dynamic navigation.
long_render = render.replace('$compiled=', r"""
$item['points']=13;
$item['parts']=[];
for ($i=0;$i<13;$i++) {
    $item['parts'][]=['type'=>'string','points'=>1,'blankanswer'=>'Structure'.($i+1),
        'prompt'=>'Label '.($i+1).' ___','pin'=>['x'=>10+20*($i%5),'y'=>12+34*intdiv($i,5)]];
}
$compiled=""")
long_html = subprocess.check_output([os.environ.get('PHP_BIN','php'), '-r',long_render],cwd=ROOT,text=True)
long_html = long_html.replace('/img/studio/cell-diagram.png','data:image/png;base64,'+base64.b64encode(png).decode())

# Pin centers are closer together than the diameter of a touch target.
dense_render = long_render.replace('10+20*($i%5)', '35+3*($i%5)').replace('12+34*intdiv', '20+5*intdiv')
dense_html = subprocess.check_output([os.environ.get('PHP_BIN','php'), '-r',dense_render],cwd=ROOT,text=True)
dense_html = dense_html.replace('/img/studio/cell-diagram.png','data:image/png;base64,'+base64.b64encode(png).decode())

# Two clusters and a vertical stack on a synthetic 1000 by 740 board.
# At the original scale these contain 9/3 overlapping pairs of touch targets.
positions = [[25,12],[30.6,12],[25,22],[72,12],[72,20.6],[72,33.1],[25,65],[25,74.5],[25,91.1],[38,52]]

def pin_board(points, *, refuse=False):
    code=render.replace('$compiled=',r"""
$item['parts']=[];
foreach (""" + json.dumps(points) + r""" as $i=>[$x,$y]) {
    $item['parts'][]=['type'=>'string','points'=>1,'blankanswer'=>'Wall',
        'prompt'=>'Zone '.($i+1).' ___','pin'=>compact('x','y')+['width'=>18]];
}
$item['points']=count($item['parts']);
$compiled=""")
    if refuse:
        code='try {\n'+code+'\n} catch (InvalidArgumentException $e) {echo $e->getMessage();}'
    markup=subprocess.check_output([os.environ.get('PHP_BIN','php'),'-r',code],cwd=ROOT,text=True)
    if refuse:
        assert markup=='Answer pins for parts 1 and 2 share the same position. Move one of the pins.',markup
        return
    dots=''.join(f'<circle cx="{x*10}" cy="{y*7.4}" r="5"/>' for x,y in points)
    image=f'<svg xmlns="http://www.w3.org/2000/svg" width="1000" height="740">{dots}</svg>'
    return markup.replace('/img/studio/cell-diagram.png','data:image/svg+xml;base64,'+base64.b64encode(image.encode()).decode())

crowded=pin_board(positions)
# New questions require distinct anchors at the rendered two-decimal precision.
pin_board([[50,50],[50,50]],refuse=True)
pin_board([[50,50],['50.004','49.999']],refuse=True)
adjacent=pin_board([[50,50],[50.01,50]])


def separated(nodes):
    # Measure the rendered image, including non-centered transforms near an edge.
    locations=nodes.evaluate_all("""nodes=>{
        const image=document.querySelector('.studio-diagram img').getBoundingClientRect();
        const boxes=nodes.map(n=>n.getBoundingClientRect());
        return nodes.map((n,i)=>{
            const a=boxes[i],offset=new DOMMatrix(getComputedStyle(n).transform);
            if (boxes.slice(0,i).some(b=>a.left<b.right&&a.right>b.left&&a.top<b.bottom&&a.bottom>b.top))
                throw Error('overlap at '+(i+1));
            return [(a.left-offset.e-image.left)/image.width*100,(a.top-offset.f-image.top)/image.height*100];
        });
    }""")
    assert len(locations)==len(positions)
    assert all(abs(a-b)<.1 for xy,ref in zip(locations,positions) for a,b in zip(xy,ref)),locations


def exercise_spacing(page,width):
    board=268 if width==320 else 604
    page.evaluate('html=>document.body.innerHTML=html',f'<form style="width:{board}px">{crowded}</form>')
    markers=page.locator('.studio-pin-number')
    pins=page.locator('.studio-answer-pin')
    switch=page.locator('.studio-answer-layout')
    dialog=page.get_by_role('dialog',name='Choose an answer number')
    fit=page.get_by_role('button',name='Fit to width')
    zoom=page.get_by_role('button',name='Zoom in')
    fit.wait_for()
    separated(markers)
    page.evaluate('window.inputs=Array.from(document.querySelectorAll("form input"))')
    # An explicit overview survives resize. A tap between two centers still
    # asks which number is meant, including when a word is selected.
    fit.press('Enter')
    page.evaluate("async()=>{dispatchEvent(new Event('resize'));await new Promise(requestAnimationFrame)}")
    assert zoom.is_visible() and 'overlap' in page.locator('.studio-pin-tip').inner_text()
    page.get_by_role('button',name='Wall').tap()
    markers.first.evaluate("el=>el.scrollIntoView({block:'center'})")
    a,b=markers.first.bounding_box(),markers.nth(1).bounding_box()
    page.touchscreen.tap((a['x']+b['x']+44)/2,a['y']+22)
    dialog.get_by_role('button',name='2',exact=True).tap()
    assert page.locator('#qn1001').input_value()=='Wall' and page.locator('#qn1000').input_value()==''
    zoom.tap()
    separated(markers)
    markers.last.press('Enter')
    last=page.locator('#qn1009')
    assert last.evaluate('el=>el===document.activeElement')
    assert markers.last.evaluate("""el=>{
        const a=el.getBoundingClientRect(),v=el.closest('.studio-pin-scroll').getBoundingClientRect();
        return a.left>=v.left-1 && a.right<=v.right+1 && a.top>=v.top-1 && a.bottom<=v.bottom+1;
    }""")
    switch.tap()
    separated(pins)
    page.get_by_role('button',name='Go to an answer').tap()
    dialog.get_by_role('button',name='10',exact=True).tap()
    assert last.evaluate('el=>el===document.activeElement')
    last.fill('Nucleus')
    last.press('Shift+Tab')
    page.evaluate('new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
    assert page.locator('#qn1008').evaluate("""el=>{
        const field=el.getBoundingClientRect(), view=el.closest('.studio-pin-inline').getBoundingClientRect();
        return el===document.activeElement && field.left>=view.left-1 && field.right<=view.right+1 &&
            field.top>=view.top-1 && field.bottom<=view.bottom+1;
    }""")
    assert page.locator('.studio-diagram').evaluate('el=>el.scrollWidth<=el.clientWidth')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')
    switch.press('Enter')
    assert page.evaluate('inputs.every(el=>el===document.getElementById(el.id))')
    assert page.locator('form').evaluate("f=>new FormData(f).get('qn1009')")=='Nucleus'

    # Old saved markup can still have two answers at the same anchor. Start
    # with a real render one hundredth apart, then recreate the legacy layout
    # in a detached fragment before the student player sees it.
    page.evaluate("""html=>{
        const template=document.createElement('template');
        template.innerHTML=html;
        const [first,second]=template.content.querySelectorAll('.studio-answer-pin');
        if (first.style.left!=='50%' || second.style.left!=='50.01%' ||
            first.style.top!=='50%' || second.style.top!=='50%') throw Error('Unexpected native anchors');
        second.style.left=first.style.left;
        document.body.replaceChildren(template.content);
    }""",adjacent)
    markers.nth(1).wait_for()
    assert markers.evaluate_all("nodes=>nodes.length===2 && nodes.every(n=>n.style.left==='50%' && n.style.top==='50%')")
    for index in (1,0):
        markers.nth(index).press('Enter')
        assert page.locator('#qn'+str(1000+index)).evaluate('el=>el===document.activeElement')
        assert not dialog.is_visible()
    switch.press('Enter')
    page.get_by_role('button',name='Wall').tap()
    page.locator('#qn1001').tap()
    dialog.get_by_role('button',name='1',exact=True).tap()
    assert page.locator('#qn1000').input_value()=='Wall' and page.locator('#qn1001').input_value()==''
    assert page.locator('#qn1000').evaluate("""el=>{
        const r=el.getBoundingClientRect();
        return document.elementFromPoint(r.left+r.width/2,r.top+r.height/2)===el;
    }""")
    page.get_by_role('button',name='Go to an answer').press('Enter')
    dialog.get_by_role('button',name='2',exact=True).press('Enter')
    assert page.locator('#qn1001').evaluate('el=>el===document.activeElement')
    page.evaluate("document.querySelectorAll('input').forEach(el=>el.readOnly=true)")
    assert page.get_by_role('button',name='Go to an answer').is_disabled()


def exercise_dense_map(page):
    page.evaluate('(html)=>{document.body.innerHTML=html; window.scrollTo(0,0)}',dense_html)
    markers=page.locator('.studio-pin-number')
    markers.nth(12).wait_for(timeout=3000)
    first=page.locator('#qn1000')
    last=page.locator('#qn1012')
    wall=page.get_by_role('button',name='Wall')
    dialog=page.get_by_role('dialog',name='Choose an answer number')
    assert first.get_attribute('aria-label')=='Question 1 Part 1 of 13'
    assert markers.first.get_attribute('aria-controls')=='qn1000'
    assert markers.first.get_attribute('aria-description')=='No answer yet'
    assert markers.first.evaluate('el=>el.offsetWidth')>=44
    # Firefox can round the two offscreen endpoints independently in the
    # Playwright protocol. Ask layout for the rendered height directly.
    assert first.evaluate('el=>el.getBoundingClientRect().height')>=44

    # The real touch point hits several markers. Never overwrite the topmost
    # response before the learner has chosen the intended one.
    wall.tap()
    box=markers.first.bounding_box()
    x,y=box['x']+box['width']/2,box['y']+box['height']/2
    page.touchscreen.tap(x,y)
    assert dialog.is_visible()
    assert dialog.get_by_role('button',name='1',exact=True).is_visible()
    assert page.locator('input').evaluate_all('nodes=>nodes.every(el=>!el.value)')
    page.keyboard.press('Escape')
    dialog.wait_for(state='hidden')
    assert wall.get_attribute('aria-pressed')=='false'
    wall.tap()
    page.touchscreen.tap(x,y)
    dialog.get_by_role('button',name='1',exact=True).tap()
    assert first.input_value()=='Wall' and markers.first.evaluate('el=>document.activeElement===el')
    assert markers.first.get_attribute('aria-description')=='Answer entered'
    assert page.locator('input').evaluate_all('nodes=>nodes.filter(el=>el.value).length')==1

    # The drop ends before the chooser closes. Preserve that label only for the
    # decision here, without arming the next independent tap.
    page.evaluate('window.scrollTo(0,0)')
    chip=wall.bounding_box()
    box=markers.first.bounding_box()
    page.mouse.move(chip['x']+8,chip['y']+8)
    page.mouse.down()
    page.mouse.move(box['x']+22,box['y']+22,steps=10)
    # WebKit dispatches dragenter before dragover on a newly reached button.
    page.mouse.move(box['x']+22,box['y']+22)
    page.mouse.up()
    assert dialog.is_visible()
    assert page.locator('#qn1001').input_value()==''
    dialog.get_by_role('button',name='2',exact=True).click()
    assert page.locator('#qn1001').input_value()=='Wall'
    assert wall.get_attribute('aria-pressed')=='false'

    # Keyboard activation is unambiguous even at coincident positions.
    page.get_by_role('button',name='Nucleus').press('Enter')
    markers.nth(12).press('Enter')
    assert last.input_value()=='Nucleus' and markers.nth(12).evaluate('el=>document.activeElement===el')
    assert not dialog.is_visible()
    page.get_by_role('button',name='Jump to answer fields').press('Enter')
    assert first.evaluate('el=>document.activeElement===el')
    first.fill('')
    assert markers.first.get_attribute('aria-description')=='No answer yet'

    # Zoom changes the map's scale while retaining its native input elements.
    page.evaluate("window.savedInput=document.querySelector('#qn1012')")
    page.get_by_role('button',name='Zoom in',exact=True).tap()
    scroll=page.locator('.studio-pin-scroll')
    assert scroll.evaluate('el=>el.scrollWidth>el.clientWidth && el.tabIndex===0')
    assert page.locator('.studio-diagram').evaluate('el=>el.scrollWidth<=el.clientWidth')
    markers.first.tap(timeout=3000)
    assert first.evaluate('el=>document.activeElement===el') and not dialog.is_visible()
    page.get_by_role('button',name='Fit to width').press('Enter')
    assert scroll.evaluate('el=>el.scrollWidth===el.clientWidth')
    assert last.evaluate('el=>el===window.savedInput') and last.input_value()=='Nucleus'
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')


def retry_layout(page):
    # The player replaces the HTML after scoring. Load the actual PNG from
    # memory while retaining a stable asset path, as in a live question.
    def load(scope='qscope2', source='cell-diagram', move=False):
        page.evaluate("""({body, scope, source, move})=>{
            const next = document.createElement('div');
            next.innerHTML=body;
            next.querySelector('.question').className='question '+scope;
            const img=next.querySelector('img');
            img.srcset=img.src+' 1x';
            img.src='/img/studio/'+source+'.png';
            if (move) next.querySelector('.studio-answer-pin').style.left='17%';
            document.body.replaceChildren(next);
        }""", dict(body=long_html, scope=scope, source=source, move=move))
        page.locator('img').first.evaluate('im=>im.decode()')
        expect(page.locator('.studio-pin-surface')).to_have_count(1)

    toggle = page.locator('.studio-answer-layout')
    markers = page.locator('.studio-pin-number')
    load()
    expect(markers).to_have_count(13)
    page.locator('#qn1000').fill('Do not copy this value')
    toggle.click()
    expect(markers).to_have_count(0)
    load()
    expect(markers).to_have_count(0)
    expect(page.locator('#qn1000')).to_have_value('')
    for changes in [dict(scope='qscope20'), dict(source='spring'), dict(move=True)]:
        load(**changes)
        expect(markers).to_have_count(13)
    load()
    expect(markers).to_have_count(0)
    toggle.press('Enter')
    load()
    expect(markers).to_have_count(13)


with sync_playwright() as pw:
    browser = getattr(pw, os.environ.get('BROWSER','chromium')).launch()
    for width in [320, 1060]:
        page = browser.new_page(viewport={'width': width, 'height': 780}, has_touch=True)
        page.context.set_offline(True)
        page.set_default_timeout(5000)
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.set_content(html)
        toggle = page.locator('.studio-answer-layout')
        assert not toggle.is_visible()
        page.add_script_tag(path=str(ROOT / 'javascript/stemstudio-labels.js'))
        page.evaluate("""() => {
            window.first = document.querySelector('input');
            window.edits = 0;
            document.addEventListener('input', () => ++window.edits);
        }""")
        first = page.locator('#qn1000')
        second = page.locator('#qn1001')
        wall = page.get_by_role('button', name='Wall')
        wall.tap()
        wall.press('Escape')
        first.tap()
        assert first.input_value() == ''
        wall.tap()
        first.tap()
        assert first.input_value() == 'Wall'
        toggle.tap()
        assert page.locator('.studio-pin-number').all_text_contents() == ['1', '2']
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        assert page.locator('.studio-diagram').evaluate('el => el.scrollWidth <= el.clientWidth')
        assert first.bounding_box()['y'] >= page.locator('img').bounding_box()['y'] + page.locator('img').bounding_box()['height']
        page.get_by_role('button', name='Nucleus').press('Enter')
        second.press('Enter')
        assert second.input_value() == 'Nucleus'
        toggle.press('Enter')
        assert page.locator('.studio-pin-number').count() == 0
        assert page.evaluate("first === document.querySelector('input') && edits === 2")
        assert first.input_value() == 'Wall' and second.input_value() == 'Nucleus'
        assert page.evaluate("""() => {
            const b = document.querySelector('img').getBoundingClientRect();
            return [...document.querySelectorAll('input')].every(input => {
                const a = input.getBoundingClientRect();
                return a.left >= b.left && a.right <= b.right && a.top >= b.top && a.bottom <= b.bottom;
            });
        }""")
        page.evaluate('(html)=>document.body.innerHTML=html',long_html)
        markers=page.locator('.studio-pin-number')
        markers.nth(12).wait_for(timeout=3000)
        assert markers.count()==13
        last=page.locator('#qn1012')
        page.get_by_role('button',name='Go to answer 13',exact=True).tap()
        assert last.evaluate('el=>el===document.activeElement')
        wall.tap()
        markers.nth(12).tap()
        assert last.input_value()=='Wall'
        assert markers.nth(12).evaluate("el=>el.classList.contains('filled')")
        assert first.input_value()==''
        # Both ends of a native drag must be visible before starting it.
        wall.evaluate("el=>el.scrollIntoView({block:'start'})")
        page.get_by_role('button',name='Nucleus').drag_to(markers.nth(10))
        assert page.locator('#qn1010').input_value()=='Nucleus'
        toggle.click()
        assert last.input_value()=='Wall' and markers.count()==0
        toggle.click()
        assert markers.count()==13 and last.input_value()=='Wall'
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        exercise_dense_map(page)
        exercise_spacing(page,width)
        retry_layout(page)
        assert not errors, errors
        page.close()
        print(f'{width}px answer fields and keyboard and touch labels passed')
    browser.close()
