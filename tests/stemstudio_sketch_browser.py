"""Draw and restore using the native player, teacher preview and real grader.

PHP_BIN=php BROWSER=chromium python -B tests/stemstudio_sketch_browser.py
Use SKETCH_BUNDLE=1 to exercise the checked-in assessment bundle as well.
"""
import json
import os
from copy import deepcopy
from pathlib import Path
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from figure_autosave import bind, flush
from stemstudio_activity_browser import ROOT, page_html

FREE = dict(type='essay', prompt='Draw a closed shape.', points=2,
            sketch=dict(mode='freehand'), rubric='Private shape criterion | 2')
LINE = dict(type='essay', prompt='Draw a line through A and B.', points=3,
            sketch=dict(mode='line',xmin=-5,xmax=5,ymin=-5,ymax=5), rubric='Private graph criterion | 3')
NUMBER = dict(type='number', prompt='How many marked points?',points=1,number='2')
MIXED = dict(type='multipart',prompt='Consider two marked points.',title='A set of drawings',points=6,
             parts=[FREE,LINE,NUMBER],worksheetImport=True,approved=True,
             responseLayout=dict(owner=0,figureBox=[],fields=[dict(kind=k,box=[]) for k in ('drawing','drawing','value')]))


def engine(command, **payload):
    result = subprocess.run([os.environ.get('PHP_BIN','php'),'tests/stemstudio_sketch.php','--'+command],
                            cwd=ROOT,input=json.dumps(payload),capture_output=True,text=True,timeout=30)
    assert result.returncode==0, result.stderr[:500]
    return json.loads(result.stdout)


def button(root, name):
    return root.get_by_role('button', name=name, exact=True)


def install(browser, width, html, api=None):
    page = browser.new_page(viewport=dict(width=width,height=830),has_touch=True,service_workers='block')
    page.set_default_timeout(8000)
    errors=[]
    page.on('pageerror',lambda error:errors.append(str(error)[:500]))

    def serve(route):
        url=urlsplit(route.request.url)
        if url.hostname!='studio.test':
            errors.append('Attempted network access')
            return route.abort()
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if api and url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            return route.fulfill(json=api(action,route.request))
        path=(ROOT/url.path.lstrip('/')).resolve()
        if path.is_relative_to(ROOT) and path.suffix in ('.js','.css','.svg','.png','.json') and path.is_file():
            return route.fulfill(path=path)
        errors.append('Missing '+url.path)
        return route.abort()
    page.route('**/*',serve)
    page.goto('https://studio.test/course/stemstudio.php')
    return page,errors


def board(page,n=0):
    return page.locator('.studio-sketch-board').nth(n)


def enter(area, text, name):
    if not area.locator('details').first.evaluate('d=>d.open'):
        area.locator('summary').first.click()
    field=area.locator('textarea')
    field.fill(text)
    button(area,name).click()


def fit(page):
    assert page.evaluate("""()=>[...document.querySelectorAll('.studio-sketch-board')].every(host=>
        host.scrollWidth<=host.clientWidth+1 && host.querySelector('svg').getBoundingClientRect().width>=170)""")


def tap_point(area,x,y):
    canvas=area.locator('svg')
    pos=canvas.evaluate("""(el,[x,y])=>{
        const p=new DOMPoint(x,y).matrixTransform(el.getScreenCTM()), box=el.getBoundingClientRect();
        return {x:p.x-box.left,y:p.y-box.top};
    }""",[x,y])
    canvas.tap(position=pos)


def full_stroke():
    pixels=','.join(['(29,197),(77,149)']*750)
    point='(1.0000000,2.0000000),(3.0000000,4.0000000)'
    points=','.join([point]*750)
    extra=49152-len(pixels+';;;;;;;;;;[0.7,"'+points+'"]')
    decimals=points.split('.')
    assert 0<extra<len(decimals)
    return decimals[0]+''.join(('.0' if i<extra else '.')+s for i,s in enumerate(decimals[1:]))


def student(browser,width,item,saved=None,keyboard=False):
    data=engine('item',item=item,keyboard=keyboard,saved=saved,print=False)
    assert not data['errors'],data['errors']
    assert 'Private' not in data['html']
    params=data['jsparams']
    scripts=['assess2_min'] if os.getenv('SKETCH_BUNDLE') else ['drawing','AMhelpers2']
    doc='''<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <script src="/javascript/jquery.min.js"></script>
    <script>window.imasroot=""; window._=s=>s; window.initstack=[];window.MQeditor={setConfig(){}};</script>'''
    if os.getenv('SKETCH_BUNDLE'):
        doc+='<script src="/mathquill/mathquill.min.js"></script>'
    for name in scripts:
        doc+='<script src="/javascript/'+name+'.js"></script>'
    doc+='</head><body><div id="questionwrap0" class="question">'+data['html']+'</div></body></html>'
    page,errors=install(browser,width,doc)
    # Use native init so the same code handles both accessible and mouse entry.
    page.evaluate("""params=>{
        window.drawparams=params;
        imathasAssess.init(params,false);
    }""",params)
    try:
        expect(board(page)).to_be_visible()
    except Exception:
        print('Initialization errors',errors,flush=True)
        raise
    assert not errors,errors
    fit(page)
    return page,errors,params


def run_student(browser,width):
    page,errors,params=student(browser,width,FREE)
    bind(page, params['0'])
    flush(page)
    area=board(page)
    canvas=area.locator('svg')
    canvas.scroll_into_view_if_needed()
    rect=canvas.bounding_box()
    x,y=rect['x']+30,rect['y']+30
    page.mouse.move(x,y)
    page.mouse.down()
    for i,j in [(90,30),(30,85),(0,0)]:
        page.mouse.move(x+i,y+j,steps=8)
    page.mouse.up()
    value=page.locator('#qn0').input_value()
    assert value.startswith('(') and value.endswith(';;;;;;;;'),value
    assert flush(page,0)['qn0']==value
    scored=engine('score',item=FREE,post={'qn0':value})
    assert scored['raw']==[-2] and not scored['errors'],scored
    button(area,'Undo').tap()
    assert flush(page,0)['qn0']==''
    button(area,'Redo').tap()
    assert flush(page,0)['qn0']==value
    page.evaluate("document.querySelector('#questionwrap0').setAttribute('data-readonly-question','')")
    expect(button(area,'Clear')).to_be_hidden()
    canvas.tap()
    page.evaluate('imathasDraw.clearcanvas(0)')
    assert page.locator('#qn0').input_value()==value
    flush(page)
    assert not errors,errors
    page.close()
    page,errors,params=student(browser,width,FREE,scored['saved'],True)
    area=board(page)
    assert page.locator('#qn0').input_value()==value
    expect(area.locator('polyline')).to_have_count(1)
    expect(area.locator('textarea')).to_be_visible()
    bind(page,params['0'])
    enter(area,'(0,0), (0,0)','Add stroke')
    expect(area.get_by_role('status')).to_contain_text('distinct')
    flush(page)
    enter(area,'(1,2), (4,6), (7,3)','Add stroke')
    updated=flush(page,0)['qn0']
    expect(area.locator('polyline')).to_have_count(2)
    assert '[0.7,' in updated and '(1,2)' in updated
    score=engine('score',item=FREE,post={'qn0':updated})
    assert score['raw']==[-2] and not score['errors'],score
    area.locator('summary').last.click()
    button(area,'Edit stroke 2').click()
    expect(area.locator('textarea')).to_have_value('(1,2),(4,6),(7,3)')
    button(area,'Cancel edit').click()
    button(area,'Remove stroke 2').click()
    assert flush(page,0)['qn0']==value
    button(area,'Clear').tap()
    assert flush(page,0)['qn0']==''
    assert not errors,errors
    page.close()
    page,errors,params=student(browser,width,LINE,keyboard=True)
    bind(page,params['0'])
    area=board(page)
    enter(area,'(1,2), (22,3)','Add line')
    expect(area.get_by_role('status')).to_contain_text('range')
    flush(page)
    enter(area,'(-3,2), (2,-1)','Add line')
    raw=flush(page,0)['qn0']
    assert raw.startswith(';;;;;;(5,53,77,173,149);;'),raw
    saved=engine('score',item=LINE,post={'qn0':raw})
    assert saved['raw']==[-2] and not saved['errors']
    assert not errors,errors
    page.close()
    page,errors,params=student(browser,width,LINE,saved['saved'])
    area=board(page)
    expect(area.locator('polyline')).to_have_count(1)
    bind(page,params['0'])
    canvas=area.locator('svg')
    canvas.tap(position=dict(x=45,y=90))
    flush(page)
    canvas.tap(position=dict(x=145,y=160))
    response=flush(page,0)['qn0']
    assert response.count('(5,')==2
    assert engine('score',item=LINE,post={'qn0':response})['raw']==[-2]
    # Restoring, switching and disabled history must not touch a score.
    page.locator('#qn0').evaluate('el=>el.disabled=true')
    expect(area.locator('textarea')).to_be_hidden()
    expect(button(area,'Undo')).to_be_hidden()
    fit(page)
    assert not errors,errors
    page.close()
    print(width,'student draw, touch, coordinate entry, native scoring, autosave and restored attempts passed',flush=True)


def boundaries(browser,width):
    page,errors,params=student(browser,width,FREE,keyboard=True)
    bind(page,params['0'])
    area=board(page)
    field=area.locator('textarea')
    coordinates=full_stroke()
    field.fill(coordinates)
    response=flush(page,0)['qn0']
    assert len(response)==49152 and coordinates in response
    field.fill(coordinates.replace('.0','.00',1))
    expect(field).to_have_attribute('aria-invalid','true')
    expect(area.get_by_role('status')).to_contain_text('previous work is intact')
    assert page.locator('#qn0').input_value()==response
    flush(page)
    field.fill(coordinates)
    field.press('Enter')
    button(area,'Undo').click()
    assert flush(page,0)['qn0']==''
    button(area,'Redo').click()
    assert flush(page,0)['qn0']==response
    result=engine('score',item=FREE,post={'qn0':response})
    assert not result['errors'] and result['raw']==[-2]
    fit(page)
    assert not errors,errors
    page.close()
    page,errors,_=student(browser,width,FREE,result['saved'],True)
    assert page.locator('#qn0').input_value()==response
    expect(board(page).get_by_role('status')).to_contain_text('1500 of 1500')
    assert not errors,errors
    page.close()

    page,errors,params=student(browser,width,LINE,keyboard=True)
    bind(page,params['0'])
    area=board(page)
    field=area.locator('textarea')
    field.fill('(0,0),(.02,.05)')
    value=flush(page,0)['qn0']
    assert '(5,125,125,125.48,123.8)' in value
    endpoints=area.locator('polyline').evaluate('el=>Array.from(el.points,p=>[p.x,p.y])')
    assert endpoints==[[75,250],[175,0]],endpoints
    field.fill('(0,0),(.02,')
    expect(field).to_have_attribute('aria-invalid','true')
    assert not page.evaluate('imathasDraw.reportIncompleteSketch(1)')
    assert page.evaluate('imathasDraw.reportIncompleteSketch(0)')
    expect(field).to_be_focused()
    flush(page)
    field.press('Escape')
    assert flush(page,0)['qn0']==''
    field.fill('(1,2)')
    field.fill('')
    assert not page.evaluate('imathasDraw.reportIncompleteSketch()')
    # An earlier free endpoint must stay intact when the second point snaps.
    toggle=area.get_by_label('Snap to grid')
    toggle.uncheck()
    tap_point(area,103,72)
    expect(area.get_by_role('status')).to_contain_text('First point')
    assert page.evaluate('imathasDraw.reportIncompleteSketch([0])')
    expect(area.locator('svg')).to_be_focused()
    expect(area.get_by_role('status')).to_contain_text('Finish the line')
    flush(page)
    toggle.check()
    tap_point(area,175,142)
    assert not page.evaluate('imathasDraw.reportIncompleteSketch()')
    value=flush(page,0)['qn0']
    result=engine('score',item=LINE,post={'qn0':value})
    assert result['raw']==[-2] and not result['errors'],value
    assert not errors,errors
    page.close()
    page,errors,_=student(browser,width,LINE,result['saved'],True)
    assert page.locator('#qn0').input_value()==value
    expect(board(page).locator('polyline')).to_have_count(1)
    assert not errors,errors
    page.close()
    stretched=dict(LINE,sketch=dict(mode='line',xmin=-11,xmax=11,ymin=-12,ymax=12))
    page,errors,_=student(browser,width,stretched)
    area=board(page)
    for n in (5,6):
        tap_point(area,125+n*240/22,125-n*10)
    value=page.locator('#qn0').input_value()
    assert '(5,5),(6,6)' in value,value
    assert engine('score',item=stretched,post={'qn0':value})['raw']==[-2]
    points=area.locator('polyline').evaluate('el=>Array.from(el.points,p=>[p.x,p.y])')
    assert all(abs(y-(125-(x-125)*22/24))<.0001 for x,y in points),points
    assert not errors,errors
    page.close()
    print(width,'payload ceiling, accurate decimal and mixed snap lines, cancel, undo, score and resume passed',flush=True)

def author(browser,width):
    item=deepcopy(MIXED)
    item['parts'][0].pop('sketch')
    document=dict(title='Draft for class',questions=[item])
    previews,attempts,saves=[],[],[]

    def api(action,request):
        if action=='load':
            return dict(draft=dict(document=document,revision=1),courseBooks=[],coursePdfs=[],
                        worksheet=dict(document=None,revision=0),
                        settings=dict(revision=0,document=dict(grading=False,rubricOverrides={},hints='none',rubric='',hintNotes='')))
        body=request.post_data_json
        if action=='previewItem':
            previews.append(body['item'])
            return engine('preview',item=body['item'])
        if action=='trialItem':
            attempts.append(body)
            return engine('score',item=dict(body['item'],approved=True),post=body['responses'])['trial']
        if action=='autosave':
            saves.append(body['draft'])
            return dict(revision=body['revision']+1)
        raise AssertionError(action)
    page,errors=install(browser,width,page_html(),api)
    page.wait_for_function("document.querySelector('#studio-draft-questions > fieldset') || document.querySelector('#studio-live .studio-trial')")
    assert not errors,errors
    card=page.locator('#studio-draft-questions > fieldset').first
    review=card.get_by_label('I checked the source')
    modes=card.get_by_role('combobox',name='Student answer area',exact=True)
    expect(review).to_be_checked()
    expect(modes).to_have_count(2)
    expect(modes.first).to_have_value('written')
    expect(modes.last).to_have_value('line')
    expect(modes.first).to_be_visible()
    modes.first.select_option('freehand')
    expect(review).not_to_be_checked()
    axis=card.get_by_label('Minimum x',exact=True)
    axis.fill('0')
    expect(axis).to_have_attribute('aria-invalid','true')
    axis.fill('-5')
    expect(axis).to_have_attribute('aria-invalid','false')
    review.check()
    live=page.locator('#studio-live')
    expect(live.locator('.studio-sketch-board')).to_have_count(2)
    fit(page)
    enter(board(live,0),'(1,1), (1,7), (6,7), (1,1)','Add stroke')
    enter(board(live,1),'(-2,3), (4,-1)','Add line')
    live.locator('[data-trial-field="qn1002"]').fill('2')
    button(live,'Check trial score').click()
    expect(live.locator('.studio-trial [role=status]')).to_contain_text('A teacher reviews 5 points.')
    expect(live.locator('.studio-trial [role=status]')).to_contain_text('1 of 1 point')
    assert len(attempts)==1
    checked=attempts[0]
    assert set(checked['responses'])=={'qn1000','qn1001','qn1002'}
    assert checked['responses']['qn1000'].startswith('(') and checked['responses']['qn1001'].startswith(';;;;;;(5,')
    assert checked['item']['parts']==MIXED['parts']
    button(live,'Reset response').click()
    expect(live.locator('.studio-sketch-board polyline')).to_have_count(0)
    expect(live.locator('[data-trial-field="qn1000"]')).to_have_value('')
    expect(button(live,'Reset response')).to_be_disabled()
    trial_status=live.locator('.studio-trial [role=status]')
    first=board(live)
    field=first.locator('textarea')
    field.fill('(1,2)')
    expect(trial_status).to_contain_text('Finish the drawing in Part 1')
    button(live,'Check trial score').click()
    expect(field).to_be_focused()
    assert len(attempts)==1
    button(first,'Cancel edit').click()
    expect(button(live,'Reset response')).to_be_disabled()
    expect(trial_status).not_to_contain_text('Finish the drawing')
    tap_point(board(live,1),80,80)
    expect(trial_status).to_contain_text('Finish the drawing in Part 2')
    page.keyboard.press('Escape')
    expect(button(live,'Reset response')).to_be_disabled()
    expect(trial_status).not_to_contain_text('Finish the drawing')
    field.fill(full_stroke())
    button(live,'Check trial score').click()
    expect(trial_status).to_contain_text('A teacher reviews')
    assert len(attempts)==2 and len(attempts[-1]['responses']['qn1000'])==49152
    button(live,'Reset response').click()
    expect(field).to_have_value('')
    assert not errors,errors
    modes.first.select_option('written')
    expect(review).not_to_be_checked()
    expect(live.locator('.studio-sketch-board')).to_have_count(1)
    assert 'sketch' not in previews[-1]['parts'][0]
    assert previews[-1]['parts'][1]==LINE
    assert previews[-1]['parts'][0]['rubric']==FREE['rubric']
    assert all('qn1000' not in json.dumps(doc) for doc in saves)
    print(width,'teacher opted in, review reset, draft and grade weights retained, mixed trial and written fallback passed',flush=True)
    page.close()


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            run_student(browser,width)
            boundaries(browser,width)
            author(browser,width)
        browser.close()
