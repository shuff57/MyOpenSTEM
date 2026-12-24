"""Run the Studio page offline with real verSHion renderings of synthetic angles."""
import base64
from hashlib import sha256
import json
import os
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_figure_review import ROOT, page_html, render_geometry


def worksheet(guide=False):
    drawing = dict(nodes=dict(O=[28, 268], A=[268, 268], B=[256, 194], C=[28, 28]),
                   segments=[dict(from_='O', to=name, width=3) for name in 'ABC'],
                   angles=[dict(vertex='O', from_='A', to='C', right=True, radius=20)],
                   labels=[dict(text='18°', at=[214, 244], size=21),
                           dict(text='y°', at=[104, 159], size=21)])
    if guide:
        # A stray construction line reaches the vertex. It is not a printed
        # boundary of the two labelled angles in this exercise.
        drawing['nodes']['G']=[187,91]
        drawing['segments'].append(dict(from_='O',to='G',width=2,color='#707070'))
    return render_geometry(dict(width=300, height=300, font='Sans',
                                diagram=json.dumps(drawing).replace('"from_"', '"from"')))


def square_worksheet():
    drawing = dict(nodes=dict(O=[280,268], A=[520,268], B=[508,194], C=[280,28], D=[40,268]),
                   segments=[dict(from_='O',to=name,width=3) for name in 'ABCD'],
                   angles=[dict(vertex='O',from_='C',to='D',right=True,radius=21)],
                   labels=[dict(text='18°',at=[462,242],size=21),
                           dict(text='y°',at=[356,159],size=21)])
    return render_geometry(dict(width=560,height=300,font='Sans',
                                diagram=json.dumps(drawing).replace('"from_"', '"from"')))


def exercise(browser, width, crop_png):
    mobile = width < 500
    page = browser.new_page(viewport=dict(width=width, height=820), has_touch=mobile)
    page.set_default_timeout(6000)
    html = page_html().replace(b'data-engine="0"', b'data-engine="1"')
    errors, saves, previews, files = [], [], [], []
    page.on('pageerror', lambda error: errors.append(str(error)))
    original = 'studio-'+'a'*64
    assets = {original:crop_png}
    image = dict(id=original, alt='Printed question')
    first = dict(type='essay', worksheetImport=True, title='Angle', prompt='Find the missing angle y.',
                 diagram=image, referenceKey='y = 72°', points=2, approved=True,
                 answerVerified=True, answerCheck='blind', sourceCheck={'version':1}, answerSeal='old',
                 sourceWarning='Check the directions. This image is a source crop. Check for visible answers.')
    second = dict(type='number', worksheetImport=True, title='Simple prompt', prompt='Find x.',
                  diagram=image, number='110', tolerance='0.25', points=3, approved=True)
    original_items = [first,second,dict(first,prompt='Find y in the triangle.'),
                      dict(first,diagram=dict(image,markup={'layers':[]}))]
    data = {'title':'Angles', 'questions':original_items}
    invalid_save = broken_preview = missing = stale_image = False

    def respond(route):
        req=route.request
        url=urlsplit(req.url)
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path.startswith('/assessment/qimages/'):
            if missing and Path(url.path).stem==original:
                return route.fulfill(status=404,body='Missing crop')
            return route.fulfill(content_type='image/png',body=assets[Path(url.path).stem])
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else data,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[], 'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            if action=='autosave':
                payload=req.post_data_json
                assert payload['revision']==len(saves)
                saves.append(payload['draft'])
                return route.fulfill(json={'revision':len(saves)})
            if action=='previewItem':
                return route.fulfill(json={'check':{'points':1,'seeds':[1],'html':'Preview'}})
            if action=='renderFigure':
                spec=req.post_data_json
                assert spec['id']=='geometry-diagram' and set(spec)<= {'id','params','preview'}
                drawing=json.loads(spec['params']['diagram'])
                assert set(drawing)=={'angles','segments','nodes'}
                assert not any(angle.get('label') in ('72°','110°') for angle in drawing['angles'])
                if spec.get('preview') and broken_preview:
                    return route.fulfill(json={'png':'not-a-png'})
                png=render_geometry(spec['params'])
                if spec.get('preview'):
                    previews.append((spec['params'],png))
                    return route.fulfill(json={'png':base64.b64encode(png).decode()})
                assert (spec['params'],png)==previews[-1]
                if invalid_save:
                    return route.fulfill(json={'id':'invalid'})
                key=original if stale_image else 'studio-'+sha256(png).hexdigest()
                assets[key]=png
                files.append(spec['params'])
                return route.fulfill(json={'id':key})
            errors.append(action)
            return route.abort()
        asset=(ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    def activate(button):
        if mobile:
            button.tap()
        else:
            button.focus()
            button.press('Enter')

    def guarded():
        return page.evaluate("!window.dispatchEvent(new Event('beforeunload',{cancelable:true}))")

    def saved(i=0):
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors,errors
        assert saves[-1]['questions'][2:]==original_items[2:]
        return saves[-1]['questions'][i]

    page.route('**/*',respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards=page.locator('#studio-draft-questions > fieldset')
    card=cards.first
    launch=card.get_by_role('button',name='Build editable angles')
    approval=card.get_by_label('I checked the source')
    dialog=page.get_by_role('dialog',name='Match the angles')
    confirm=dialog.get_by_label('I checked the rays')
    evidence=dialog.get_by_label('I verified a square mark')
    override=dialog.get_by_label('I checked the original and my ray count')
    use=dialog.get_by_role('button',name='Apply angle drawing')
    given=dialog.get_by_label('Given 1 (degrees)')
    kind=dialog.get_by_label('Outer angle')
    status=dialog.get_by_role('status')
    student=dialog.get_by_role('group',name='Student drawing')
    expect(launch).to_be_visible()
    expect(cards.get_by_role('button',name='Build editable angles')).to_have_count(1)
    activate(launch)
    expect(dialog.locator('p').filter(has_text='square mark or written directions')).to_be_visible()
    expect(kind).to_have_value('')
    expect(given).to_have_value('')
    expect(confirm).to_be_disabled()
    expect(use).to_be_disabled()
    expect(dialog.get_by_role('spinbutton')).to_have_count(1)
    assert not previews and not guarded()
    # An on-device scan offers orientation only. No relationship, value,
    # letter order or draft changes, even after accepting the suggestion.
    if mobile:
        activate(dialog.locator('details summary'))
    ray=dialog.get_by_label('First ray')
    ray.select_option('4')
    assert guarded()
    order=dialog.get_by_label('Read angles')
    order.select_option('cw')
    activate(dialog.get_by_role('button',name='Match orientation'))
    suggestion=dialog.get_by_role('button',name='Use suggested orientation')
    expect(suggestion).to_be_visible()
    expect(ray).to_have_value('4')
    expect(order).to_have_value('cw')
    activate(suggestion)
    expect(dialog.get_by_text('Found 3 rays',exact=False)).to_be_visible()
    expect(ray).to_have_value('0')
    expect(order).to_have_value('ccw')
    expect(kind).to_have_value('')
    expect(given).to_have_value('')
    expect(dialog.get_by_label('Position of y')).to_have_value('1')
    assert not previews and not saves and not guarded()
    if mobile:
        activate(dialog.locator('details summary'))
    kind.select_option('right')
    given.fill('90')
    expect(status).to_contain_text('less than 90')
    assert not previews
    given.fill('19')
    expect(status).to_contain_text('71°')
    expect(confirm).to_be_disabled()
    expect(use).to_be_disabled()
    correction=dialog.get_by_label('Use calculated answer')
    expect(correction).not_to_be_checked()
    correction.check()
    confirm.check()
    evidence.check()
    expect(use).to_be_enabled()
    correction.uncheck()
    expect(confirm).not_to_be_checked()
    expect(evidence).not_to_be_checked()
    expect(use).to_be_disabled()
    correction.check()
    given.fill('18')
    expect(confirm).to_be_enabled()
    expect(correction).to_be_hidden()
    expect(correction).not_to_be_checked()
    expect(use).to_be_disabled()
    expect(student.get_by_role('img')).to_have_attribute('alt',
        'A right angle marked with a square. Starting with the ray pointing right and moving counterclockwise, the adjacent angles are 18°, y°.')
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    assert dialog.evaluate('el=>el.scrollHeight<el.clientHeight*1.15')
    assert dialog.locator('.studio-redraw-grid').evaluate('el=>el.children[0].offsetTop===el.children[1].offsetTop')
    activate(student.get_by_role('button',name='Zoom in'))
    assert student.evaluate('el=>el.offsetWidth>=el.parentElement.clientWidth-1')
    if not mobile:
        viewport=student.get_by_role('region')
        expect(viewport).to_be_focused()
        viewport.press('ArrowRight')
    activate(student.get_by_role('button',name='Fit figure'))
    assert guarded()
    given.press('Escape')
    notice=dialog.get_by_text('Unsaved changes',exact=False)
    expect(notice).to_be_focused()
    notice.press('Escape')
    expect(given).to_have_value('18')
    assert guarded()
    activate(dialog.get_by_role('button', name='Cancel', exact=True).last)
    expect(dialog).not_to_be_visible()
    assert not guarded()
    expect(approval).to_be_checked()
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    assert not files and not saves
    activate(launch)
    kind.select_option('right')
    broken_preview=True
    given.fill('18')
    expect(status).to_contain_text('Could not display')
    expect(use).to_be_disabled()
    broken_preview=False
    activate(dialog.get_by_role('button',name='Retry preview'))
    expect(confirm).to_be_enabled()
    confirm.check()
    expect(use).to_be_disabled()
    expect(override).to_be_hidden()
    evidence.check()
    expect(use).to_be_enabled()
    if mobile:
        activate(dialog.locator('details summary'))
    dialog.get_by_label('Read angles').select_option('cw')
    expect(confirm).not_to_be_checked()
    expect(evidence).not_to_be_checked()
    expect(use).to_be_disabled()
    dialog.get_by_label('Read angles').select_option('ccw')
    expect(confirm).to_be_enabled()
    confirm.press('Space')
    expect(use).to_be_disabled()
    evidence.press('Space')
    expect(use).to_be_enabled()
    invalid_save=True
    activate(use)
    expect(status).to_contain_text('Could not save')
    assert not files and not saves
    invalid_save=False
    activate(use)
    expect(dialog).not_to_be_visible()
    draft=saved()
    assert draft['diagram']['originalCrop']==image and draft['type']=='essay'
    assert draft['referenceKey']==first['referenceKey'] and draft['points']==first['points']
    assert draft['diagram']['params']==files[-1] and '72' not in draft['diagram']['alt']
    assert 'Check the directions.' in draft['sourceWarning'] and not draft['approved']
    assert not draft['answerVerified'] and all(k not in draft for k in ('sourceCheck','answerCheck','answerSeal'))
    page.reload()
    activate(card.get_by_role('button',name='Edit angles'))
    expect(given).to_have_value('18')
    expect(status).to_contain_text('Current drawing')
    expect(use).to_be_disabled()
    assert not guarded()
    given.fill('19')
    assert guarded()
    given.fill('18.0')
    assert not guarded()
    if mobile:
        activate(dialog.locator('details summary'))
    dialog.get_by_label('First ray').select_option('4')
    dialog.get_by_label('Read angles').select_option('cw')
    dialog.get_by_label('Position of y').select_option('0')
    expect(confirm).to_be_enabled()
    evidence.check()
    confirm.check()
    activate(use)
    expect(dialog).not_to_be_visible()
    revised=saved()
    assert revised['diagram']['originalCrop']==image and revised['diagram']['params']!=draft['diagram']['params']
    assert revised['diagram']['alt'].endswith('y°, 18°.')
    key=card.get_by_label('Teacher reference only')
    key.fill('y = 71°')
    expect(approval).to_be_disabled()
    # A blank reference and a malformed answer are different. A teacher can
    # clear the wrong letter in place and choose a new private reference.
    edit=card.get_by_role('button',name='Edit angles')
    key.fill('x = 72°')
    expect(edit).to_be_hidden()
    key.fill('')
    expect(approval).to_be_disabled()
    # Wait for the ordinary card edit to stop guarding navigation before
    # checking the dialog's own unsaved proposal.
    assert not saved().get('referenceKey')
    activate(edit)
    expect(status).to_contain_text('no answer')
    only=dialog.get_by_role('button',name='Apply answer only')
    expect(only).to_be_disabled()
    assert not guarded()
    correction.check()
    assert guarded()
    correction.press('Escape')
    expect(notice).to_be_focused()
    activate(dialog.get_by_role('button',name='Cancel',exact=True).last)
    expect(key).to_have_value('')
    assert not guarded()
    activate(edit)
    expect(correction).to_be_visible()
    expect(correction).not_to_be_checked()
    correction.check()
    confirm.check()
    evidence.check()
    stale_image=True
    activate(only)
    expect(status).to_contain_text('no longer matches')
    expect(key).to_have_value('')
    stale_image=False
    activate(only)
    expect(dialog).not_to_be_visible()
    patched=saved()
    assert patched==revised
    expect(key).to_have_value('y = 72°')
    expect(approval).to_be_enabled()
    # A manually supplied condition survives the written-to-number switch.
    activate(card.get_by_role('button',name='Grade angle as a number'))
    grading=page.get_by_role('dialog',name='Grade angle as a number')
    grading.get_by_label('Student prompt').fill('The outer angle is a right angle. Find y.')
    grading.get_by_label('Absolute tolerance in degrees').fill('0.2')
    activate(grading.get_by_role('button',name='Use numeric grading'))
    expect(grading).not_to_be_visible()
    converted=saved()
    assert converted['number']=='72' and converted['tolerance']=='0.2' and converted['diagram']==revised['diagram']
    expect(approval).to_be_enabled()
    activate(card.get_by_role('button',name='Edit angles'))
    kind.select_option('straight')
    expect(status).to_contain_text('conflicts with the student prompt')
    expect(use).to_be_disabled()
    kind.press('Escape')
    expect(notice).to_be_visible()
    kind.select_option('right')
    expect(evidence).to_be_hidden()
    expect(notice).to_have_count(0)
    kind.press('Escape')
    expect(dialog).not_to_be_visible()
    activate(page.locator('#studio-undo-draft'))
    assert saved()['type']=='essay'
    activate(card.get_by_role('button',name='Compare with worksheet image'))
    activate(page.get_by_role('button',name='Restore worksheet image'))
    assert saved()['diagram']==image
    activate(page.locator('#studio-undo-draft'))
    assert saved()['diagram']==revised['diagram']
    # A plain numeric prompt has no context until the teacher requests the tool.
    other=cards.nth(1)
    more=other.locator('details.studio-redraw-types summary')
    activate(more)
    activate(other.get_by_role('button',name='Build editable angles'))
    kind.select_option('straight')
    dialog.get_by_label('Printed values').select_option('2')
    dialog.get_by_label('Given 2 (degrees)').fill('40')
    given.fill('30')
    expect(confirm).to_be_enabled()
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    confirm.check()
    expect(use).to_be_disabled()
    override.check()
    activate(use)
    expect(dialog).not_to_be_visible()
    numeric=saved(1)
    assert numeric['diagram']['originalCrop']==image
    assert all(numeric[k]==second[k] for k in ('number','tolerance','points','type','prompt'))
    number=other.get_by_label('Correct number')
    number.fill('120')
    expect(other.get_by_label('I checked the source')).to_be_disabled()
    number.fill('110')
    expect(other.get_by_label('I checked the source')).to_be_enabled()
    activate(other.get_by_role('button',name='Edit angles'))
    kind.select_option('point')
    dialog.get_by_label('Printed values').select_option('3')
    dialog.get_by_label('Given 3 (degrees)').fill('90')
    dialog.get_by_label('Given 2 (degrees)').fill('80')
    given.fill('80')
    expect(confirm).to_be_enabled()
    confirm.check()
    override.check()
    count=len(files)
    other.evaluate('el=>el.remove()')
    activate(use)
    expect(status).to_contain_text('Question changed')
    assert len(files)==count
    activate(dialog.get_by_role('button', name='Cancel', exact=True).first)
    missing=True
    page.reload()
    activate(card.get_by_role('button',name='Edit angles'))
    expect(status).to_contain_text('Could not display')
    expect(confirm).to_be_disabled()
    if mobile:
        activate(dialog.locator('details summary'))
    activate(dialog.get_by_role('button',name='Match orientation'))
    expect(dialog.get_by_text('No clear set of adjacent rays found.',exact=False)).to_be_visible()
    expect(suggestion).to_be_hidden()
    expect(ray).to_be_enabled()
    expect(confirm).to_be_disabled()
    assert not errors and len(files)==count,errors
    # A fresh upload, with one extra mark near the vertex. Even without
    # requesting orientation, the count mismatch needs a separate check.
    missing=False
    original='studio-'+'f'*64
    assets[original]=worksheet(guide=True)
    image={'id':original,'alt':'Printed question with a construction line'}
    original_items=[dict(first,diagram=image)]
    data['questions']=original_items
    saves.clear()
    page.reload()
    activate(launch)
    expect(dialog.get_by_text('Found 4 rays',exact=False)).to_be_visible()
    expect(kind).to_have_value('')
    expect(given).to_have_value('')
    if mobile:
        activate(dialog.locator('details summary'))
    activate(dialog.get_by_role('button',name='Match orientation'))
    activate(suggestion)
    if mobile:
        activate(dialog.locator('details summary'))
    kind.select_option('right')
    given.fill('18')
    expect(dialog.get_by_text('Your drawing has 3',exact=False)).to_be_visible()
    expect(confirm).to_be_enabled()
    evidence.check()
    confirm.check()
    expect(use).to_be_disabled()
    override.press('Space')
    expect(use).to_be_enabled()
    values=dialog.get_by_label('Printed values')
    values.select_option('2')
    expect(override).to_be_hidden()
    values.select_option('1')
    expect(override).not_to_be_checked()
    expect(confirm).to_be_enabled()
    confirm.check()
    evidence.check()
    expect(use).to_be_disabled()
    override.check()
    activate(use)
    expect(dialog).not_to_be_visible()
    revised=saved()
    assert not revised['approved'] and revised['diagram']['originalCrop']==image
    assert len(json.loads(revised['diagram']['params']['diagram'])['segments'])==3
    page.reload()
    activate(card.get_by_role('button',name='Edit angles'))
    expect(dialog.get_by_text('Your drawing has 3',exact=False)).to_be_visible()
    expect(override).not_to_be_checked()
    expect(use).to_be_disabled()
    activate(dialog.get_by_role('button',name='Cancel',exact=True).first)
    # A count in the student prompt is a constraint even if the camera
    # suggests another count and the proposed total still matches the key.
    original_items=[dict(first,diagram=image,prompt='The two angles form a right angle. Find y.')]
    data['questions']=original_items
    saves.clear()
    page.reload()
    # A cached image can report a completed decode one frame before it
    # paints. The first blank read must not suppress the extra-ray warning.
    page.evaluate("""()=>{
        const ctx=CanvasRenderingContext2D.prototype, read=ctx.getImageData;
        window.cropReads=0;
        ctx.getImageData=function(...args) {
            const data=read.apply(this,args);
            const img=document.querySelector('dialog [aria-label="Worksheet image"] img');
            if (img && img.naturalWidth===data.width && img.naturalHeight===data.height &&
                ++window.cropReads===1) data.data.fill(255);
            return data;
        };
    }""")
    activate(launch)
    kind.select_option('right')
    expect(evidence).to_be_hidden()
    expect(dialog.get_by_text('Found 4 rays',exact=False)).to_be_visible()
    assert page.evaluate('window.cropReads') == 2
    expect(override).to_be_visible()
    expect(values).to_have_value('1')
    before=len(previews)
    values.select_option('2')
    given.fill('9')
    dialog.get_by_label('Given 2 (degrees)').fill('9')
    expect(status).to_contain_text('specifies 2 angles')
    expect(override).to_be_hidden()
    expect(confirm).to_be_disabled()
    expect(use).to_be_disabled()
    assert not saves and len(previews)==before
    activate(dialog.get_by_role('button',name='Cancel',exact=True).first)

    # The left-hand square is the last of THREE sectors on a straight line.
    # Keep the printed symbol, its position and its description after a reload.
    original='studio-'+'c'*64
    assets[original]=square_worksheet()
    image={'id':original,'alt':'Adjacent angles on a line'}
    original_items=[dict(first,diagram=image,prompt='The three angles lie on a straight line. Find y.')]
    data['questions']=original_items
    page.reload()
    activate(launch)
    expect(values).to_have_value('2')
    kind.select_option('straight')
    marked=dialog.get_by_label('Square mark for Given 2')
    checked=dialog.get_by_label('I checked that each square')
    last=dialog.get_by_label('Given 2 (degrees)')
    expect(marked).not_to_be_checked()
    expect(checked).to_be_hidden()
    given.fill('18')
    last.fill('90')
    expect(confirm).to_be_enabled()
    expect(dialog.get_by_text('A typed 90°',exact=False)).to_be_visible()
    expect(student.get_by_role('img')).to_have_attribute('alt',
        'A straight line. Starting with the ray pointing right and moving counterclockwise, the adjacent angles are 18°, y°, 90°.')
    confirm.check()
    expect(use).to_be_enabled()
    last.fill('89')
    expect(status).to_contain_text('73°')
    if mobile:
        marked.tap()
    else:
        marked.press('Space')
    expect(checked).to_be_enabled()
    expect(last).to_be_disabled()
    expect(last).to_have_value('90')
    expect(confirm).not_to_be_checked()
    confirm.check()
    expect(use).to_be_disabled()
    checked.check()
    expect(use).to_be_enabled()
    marked.uncheck()
    expect(checked).to_be_hidden()
    expect(last).to_have_value('89')
    expect(status).to_contain_text('73°')
    expect(use).to_be_disabled()
    marked.check()
    expect(checked).to_be_enabled()
    expect(checked).not_to_be_checked()
    expect(override).to_be_hidden()
    expect(student.get_by_role('img')).to_have_attribute('alt',
        'A straight line. Starting with the ray pointing right and moving counterclockwise, the adjacent angles are 18°, y°, a right angle marked with a square.')
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    # Inspect the rendered ink. Both legs must be present and the inside
    # of this sector otherwise blank where a number would have been printed.
    params=previews[-1][0]
    assert student.get_by_role('img').evaluate("""(img,params)=>{
        const [x,y]=JSON.parse(params.diagram).nodes.worksheetAngle;
        const c=document.createElement('canvas'); c.width=params.width; c.height=params.height;
        const g=c.getContext('2d'); g.fillStyle='white';g.fillRect(0,0,c.width,c.height);
        g.drawImage(img,0,0,c.width,c.height);
        const dark=(x,y,w,h)=>g.getImageData(x,y,w,h).data.some((v,i)=>i%4===0 && v<180);
        return dark(x-25,y-14,5,5) && dark(x-14,y-25,5,5) && !dark(x-200,y-200,155,155);
    }""",params)
    confirm.check()
    checked.press('Space')
    activate(use)
    expect(dialog).not_to_be_visible()
    updated=saved()
    assert updated['diagram']['originalCrop']==image and updated['referenceKey']==first['referenceKey']
    assert not updated['approved'] and updated['diagram']['params']==params
    angles=json.loads(params['diagram'])['angles']
    assert [a.get('label') for a in angles]==['18°','y°',None] and angles[-1]['right']
    page.reload()
    activate(card.get_by_role('button',name='Edit angles'))
    expect(kind).to_have_value('straight')
    expect(values).to_have_value('2')
    expect(marked).to_be_checked()
    expect(status).to_contain_text('Current drawing')
    assert not guarded()
    marked.uncheck()
    assert guarded()
    marked.check()
    assert not guarded()
    expect(use).to_be_disabled()
    assert not errors,errors
    page.close()
    print(width,'px angle preview, keyboard, conflict, cancellation, save, edit, restore, stale and missing image passed')


if __name__=='__main__':
    if not os.environ.get('VERSHION_BIN'):
        raise SystemExit('Set VERSHION_BIN for the real geometry renderer.')
    crop=worksheet()
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width,crop)
        browser.close()
