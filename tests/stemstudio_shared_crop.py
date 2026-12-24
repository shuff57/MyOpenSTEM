"""Offline worksheet import, scoped crop, cancellation, stale drafts and Undo.

PHP_BIN=php python3 tests/stemstudio_shared_crop.py
Only local test data is supplied to the Studio page. Every request is intercepted.
"""
import base64
import json
import os
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html

SOURCE, OTHER, CORRECTED = ['studio-'+c*64 for c in 'abc']
STALE = ('sourceCheck','answerSeal','answerCheck','verification')


def sample(i):
    q = dict(type='number',title=f'Observation {i}',prompt='Read this value.',number=str(100+i),points=2,
             worksheetImport=True,sourceLabel=f'Field notes · Question {i}',sourcePage=1,
             approved=i==1,verified=i==2,answerVerified=i<=3,answerCheck='blind',
             sourceCheck={'version':1},answerSeal='old',verification='Prior check',
             referenceKey='Private reference '+str(i),sourceWarning='Confirm the units.',
             diagram={'id':SOURCE,'alt':f'Old figure {i}'})
    if i==1:
        q.pop('number')
        q.update(type='multipart',parts=[
            dict(type='number',number='8',points=1,prompt='A',pin={'x':20,'y':30}),
            dict(type='number',number='12',points=1,prompt='B',pin={'x':60,'y':75})])
        q['diagram']['labels']='east, west'
    if i==2:
        q['pin']={'x':50,'y':40}
    return q


def imported():
    items=[sample(i) for i in range(1,13)]
    items.extend([
        dict(sample(13),sourcePage=2),
        dict(sample(14),diagram={'id':OTHER,'alt':'Other crop'}),
        dict(sample(15),diagram={'id':OTHER,'alt':'Redrawn','source':'geometry-diagram','params':{},
                                 'originalCrop':{'id':SOURCE,'alt':'Earlier crop'}}),
        dict(sample(16),diagram={'id':SOURCE,'alt':'Annotated','markup':{'original':SOURCE,'layers':[]}}),
        dict(sample(17),diagram={'id':SOURCE,'alt':'Editable','source':'geometry-diagram','params':{}}),
        dict(sample(18),worksheetImport=False)])
    return items


def assert_update(old,new,changed):
    assert len(old)==len(new)
    for i,(before,after) in enumerate(zip(old,new)):
        if i not in changed:
            assert before==after, ('Changed unrelated item', i)
            continue
        expected=json.loads(json.dumps(before))
        expected['diagram'].update(id=CORRECTED,alt='A corrected measuring scale.')
        expected.update(approved=False,verified=False,answerVerified=False)
        for key in STALE:
            del expected[key]
        for row in [expected,*expected.get('parts',[])]:
            row.pop('pin',None)
        assert after==expected, ('Changed unrelated content or kept a stale check',i)


def exercise(browser,width):
    page=browser.new_page(viewport={'width':width,'height':880},has_touch=width<500)
    page.set_default_timeout(8000)
    html=page_html().replace(b'disabled>Draft questions from worksheet',b'>Draft questions from worksheet')
    page_image=(ROOT/'img/studio/coordinate-grid.png').read_bytes()
    groups=[imported(),[sample(21),sample(22)]]
    original=groups[0]+groups[1]
    saves,errors,uploads,imports,pending=[],[],[],[],[]
    delay=False
    page.on('pageerror',lambda e:errors.append(str(e)))

    def respond(route):
        req=route.request
        url=urlsplit(req.url)
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path.startswith('/assessment/qimages/'):
            assert Path(url.path).stem in (SOURCE,OTHER,CORRECTED)
            return route.fulfill(content_type='image/png',body=page_image)
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else None,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[], 'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            if action=='convertWorksheet':
                imports.append(req.post_data_buffer)
                return route.fulfill(json={'draft':{'title':'Field notes','sourceLabel':'Field notes',
                    'questions':groups[len(imports)-1]},'usage':{'calls':0,'total':0,'latest':0}})
            if action=='importCost':
                return route.fulfill(json={'usage':{'calls':0,'total':0,'latest':0}})
            if action=='cropPreview':
                return route.fulfill(json={'pages':2,'png':base64.b64encode(page_image).decode()})
            if action=='previewItem':
                return route.fulfill(json={'check':{'points':2,'seeds':[1],'html':'Preview'}})
            if action in ('autosave','saveDraft'):
                payload=req.post_data_json
                assert payload['revision']==len(saves)
                saves.append(payload['draft'])
                if action=='saveDraft':
                    return route.fulfill(json={'saved':{'revision':len(saves),'document':saves[-1]},'checks':[]})
                return route.fulfill(json={'revision':len(saves)})
            if action=='saveIllustration':
                assert req.headers.get('content-type','').startswith('multipart/form-data')
                uploads.append(req.url)
                if delay:
                    pending.append(route)
                    return
                return route.fulfill(json={'id':CORRECTED})
            errors.append(action)
            return route.abort()
        asset=(ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    # WebKit omits multipart file bytes in intercepted requests. Inspect the
    # exact submitted file before the browser serializes it for transport.
    page.add_init_script('''{
        window.cropUploads=[];
        const send=window.fetch;
        window.fetch=async (url,options)=>{
            if (String(url).includes('action=saveIllustration')) {
                const file=options.body.get('file');
                const header=new DataView(await file.slice(0,24).arrayBuffer());
                window.cropUploads.push([file.name,file.type,header.getUint32(0),header.getUint32(4),
                    header.getUint32(16),header.getUint32(20)]);
            }
            return send.call(window,url,options);
        };
    }''')
    page.route('**/*',respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards=page.locator('#studio-draft-questions > fieldset')
    sync=page.locator('#studio-sync')
    crop=page.get_by_role('dialog',name='Crop from worksheet')
    shared=crop.get_by_role('checkbox',name='Replace this image in all 12 matching questions on page 1')
    def click(scope,name):
        btn=scope.get_by_role('button',name=name,exact=True)
        btn.tap() if width<500 else btn.click()

    def select():
        for name,value in [('Width','80'),('Height','90')]:
            crop.get_by_label(name+' (px)').fill(value)
        crop.get_by_label('Image description for students').fill('A corrected measuring scale.')

    def saved():
        expect(sync).to_have_text('Saved')
        assert not errors,errors
        return saves[-1]['questions']

    # Submitting the exact same chooser twice must not link the two imports.
    form=page.locator('#studio-worksheet-source')
    source={'name':'notes.pdf','mimeType':'application/pdf','buffer':b'%PDF-1.4\n%%EOF'}
    for n in range(2):
        page.locator('#studio-upload').click()
        if n==0:
            form.locator('input[type=file]').set_input_files(source)
        form.locator('button[type=submit]').click()
        expect(cards).to_have_count(sum(map(len,groups[:n+1])))
        page.locator('#studio-close-compare').click()
    # Imports arrive unapproved. The teacher approves the first card only.
    cards.first.locator('[data-approval]').check()
    assert saved()==original
    # The checked save replaces every card with freshly decoded JSON.
    # Both uploads must keep their original and distinct local File objects.
    with page.expect_response('**/*action=saveDraft'):
        page.locator('#studio-save-draft').click()
    expect(page.locator('#studio-message')).to_contain_text('Draft saved. Approve every imported question')
    assert saved()==original
    for i in [12,14,15,16,17]:
        click(cards.nth(i),'Crop from worksheet')
        expect(crop.locator('.studio-crop-main')).to_be_visible()
        expect(crop.get_by_role('checkbox')).to_have_count(0)
        click(crop,'Cancel')
    click(cards.first,'Crop from worksheet')
    expect(shared).to_be_visible()
    expect(shared).not_to_be_checked()
    shared.check()
    expect(crop.locator('li')).to_have_count(12)
    expect(crop.locator('li').first).to_contain_text('Observation 1 · 2 answer positions · approved')
    expect(crop.locator('li').last).to_contain_text('Observation 12')
    expect(crop).to_contain_text('Answer positions, prior approvals and verification will be cleared')
    assert crop.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    click(crop,'Next')
    expect(shared).not_to_be_visible()
    click(crop,'Previous')
    expect(shared).to_be_visible()
    expect(shared).not_to_be_checked()
    shared.check()
    crop.locator('input[type=file]').set_input_files(source)
    expect(shared).not_to_be_visible()
    click(crop,'Cancel')
    assert not uploads and saved()==original

    click(cards.first,'Crop from worksheet')
    expect(shared).not_to_be_checked()
    select()
    click(crop,'Use crop')
    expect(crop).not_to_be_visible()
    assert_update(original,saved(),{0})
    assert len(uploads)==1
    page.locator('#studio-undo-draft').click()
    assert saved()==original

    click(cards.first,'Crop from worksheet')
    expect(shared).to_be_visible()
    select()
    shared.check()
    click(crop,'Use crop for 12 questions')
    expect(crop).not_to_be_visible()
    assert_update(original,saved(),set(range(12)))
    assert len(uploads)==2
    page.locator('#studio-undo-draft').click()
    assert saved()==original
    page.locator('#studio-redo-draft').click()
    assert_update(original,saved(),set(range(12)))
    page.locator('#studio-undo-draft').click()
    assert saved()==original and len(uploads)==2

    # A change on another matching card must invalidate the whole proposal.
    click(cards.nth(6),'Crop from worksheet')
    select()
    shared.check()
    prompt=cards.nth(7).get_by_label('Prompt',exact=True)
    change="(el,value)=>{el.value=value; el.dispatchEvent(new Event('input'));}"
    prompt.evaluate(change,'Changed after opening')
    click(crop,'Use crop for 12 questions')
    expect(crop.get_by_role('status')).to_contain_text('draft changed')
    prompt.evaluate(change,original[7]['prompt'])
    click(crop,'Cancel')
    # Re-entering the initial prompt manually must not restore its old
    # verification. No crop or other card may change.
    edited=json.loads(json.dumps(original))
    for field in STALE:
        del edited[7][field]
    assert len(uploads)==2
    assert saved()==edited

    # Lose a sibling while the server is returning the saved image. Apply to none.
    click(cards.first,'Crop from worksheet')
    select()
    shared.check()
    delay=True
    with page.expect_request('**/*action=saveIllustration'):
        click(crop,'Use crop for 12 questions')
    cards.nth(4).evaluate('el=>el.remove()')
    pending.pop().fulfill(json={'id':CORRECTED})
    expect(crop.get_by_role('status')).to_contain_text('draft changed')
    click(crop,'Cancel')
    assert saved()==edited

    # Re-linking by a matching title after reopening cannot prove common origin.
    assert page.evaluate('window.cropUploads')==[['crop.png','image/png',0x89504E47,0x0D0A1A0A,80,90]]*3
    page.reload()
    page.locator('#studio-compare-file').set_input_files(source)
    click(cards.first,'Crop from worksheet')
    expect(crop.locator('.studio-crop-main')).to_be_visible()
    expect(crop.get_by_role('checkbox')).to_have_count(0)
    click(crop,'Cancel')
    assert len(imports)==2 and len(uploads)==3 and not errors,errors
    page.close()
    print(width,'px shared crop, isolation, review reset, stale response and undo/redo passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (360,1180):
            exercise(browser,width)
        browser.close()
