"""Teacher-selected original flower art, with native verSHion and synthetic local inputs."""
import base64
from copy import deepcopy
import hashlib
import json
import os
from pathlib import Path
import subprocess
from urllib.parse import urlsplit, parse_qs

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html
from stemstudio_figure_review import render_geometry
from stemstudio_wordbank import recover

ANSWERS = ['anther','filament','stamen','stigma','style','ovary','ovule','pistil (carpel)','sepal','petal']


def sample():
    # This drawing was authored here. It is intentionally different from
    # the proposed replacement, even though the numbering is the same.
    assert os.environ.get('VERSHION_BIN'), 'Set VERSHION_BIN to the renderer.'
    data = subprocess.check_output(['node','--experimental-default-type=module','-e',"""
        import {flowerSpec} from './javascript/stemstudio-flower-drawing.js';
        const spec=flowerSpec({settings:{span:249,height:345,width:122},labels:{
            anther:1,filament:2,stamen:3,stigma:4,style:5,ovary:6,ovule:7,pistil:8,sepal:9,petal:10
        }});
        process.stdout.write(JSON.stringify(spec.params));
    """], cwd=ROOT)
    source = render_geometry(json.loads(data))
    identifier = 'studio-'+hashlib.sha256(source).hexdigest()
    rows = [dict(worksheetImport=True, title=f'Page 1 · {n}', type='essay',
        prompt='Name each numbered structure in the flower drawing.\n[blank]', sourcePage=1,
        sourceLabel='Flower.png · Page 1', points=(n % 3)+1) for n in [3,1,2,4,5,6,7,8,9,10]]
    rows[0]['diagram'] = {'id':identifier,'alt':'Flower with ten numbered lines'}
    rows[0]['referenceKey'] = '\n'.join(f'{n}. {ANSWERS[n-1]}' for n in range(10,0,-1))
    qs = recover(rows)
    assert [q['referenceKey'] for q in qs] == [ANSWERS[n-1] for n in [3,1,2,4,5,6,7,8,9,10]]
    return source,identifier,qs


def exercise(browser,width,html,source,identifier,questions):
    images={identifier:source}
    page=browser.new_page(viewport={'width':width,'height':835},has_touch=width<500,service_workers='block')
    page.set_default_timeout(14000)
    errors,saves,uploads,commits,previews=[],[],[],[],[]
    broken=set()
    page.on('pageerror',lambda e:errors.append(str(e)))

    def respond(route):
        req=route.request
        url=urlsplit(req.url)
        if url.scheme=='blob':
            return route.continue_()
        if url.hostname!='studio.test':
            errors.append('unexpected remote request')
            return route.abort()
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(content_type='image/png',body=images[Path(url.path).stem])
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else None,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[],'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            if action=='convertWorksheet':
                uploads.append(action)
                return route.fulfill(json={'draft':{'title':'Synthetic flower','sourceLabel':'Flower.png',
                    'questions':questions},'usage':{'calls':0,'total':0,'latest':0}})
            if action=='importCost':
                return route.fulfill(json={'usage':{'calls':0,'total':0,'latest':0}})
            if action=='previewItem':
                return route.fulfill(json={'check':{'points':1,'seeds':[7],'html':'Preview'}})
            data=req.post_data_json
            if action=='autosave':
                assert data['revision']==len(saves)
                saves.append(data['draft'])
                return route.fulfill(json={'revision':len(saves)})
            if action=='renderFigure':
                assert data['id']=='geometry-diagram' and set(data['params'])=={'font','width','height','diagram'}
                assert all(text not in req.post_data for text in ['referenceKey','flowerSet','originalCrop',*ANSWERS])
                if 'preview' in broken and data.get('preview'):
                    broken.clear()
                    return route.fulfill(json={'png':'bm90IHBhdGhz'})
                png=render_geometry(data['params'])
                if data.get('preview'):
                    previews.append(data['params'])
                    return route.fulfill(json={'png':base64.b64encode(png).decode()})
                assert data['params'] in previews
                if 'save' in broken:
                    broken.clear()
                    return route.fulfill(json={'id':'bad-result'})
                key='studio-'+hashlib.sha256(png).hexdigest()
                images[key]=png
                commits.append(data['params'])
                return route.fulfill(json={'id':key})
            errors.append(action)
            return route.abort()
        asset=(ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*',respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards=page.locator('#studio-draft-questions > fieldset')
    sync=page.locator('#studio-sync')
    dialog=page.locator('dialog.studio-flower-art[open]')
    art=dialog.locator('.flower-editor')
    check=dialog.get_by_label('I checked the numbers and answers')
    status=dialog.locator('.studio-flower-check [role=status]')
    alt=dialog.get_by_label('Image description for students')
    undo=page.locator('#studio-undo-draft')
    redo=page.locator('#studio-redo-draft')

    def button(host,name):
        return host.get_by_role('button',name=name,exact=True)

    def activate(target):
        expect(target).to_be_enabled()
        if width<500:
            target.tap()
        else:
            target.press('Enter')

    launch=button(cards,'Draw an editable flower')
    edits=button(cards,'Edit flower drawing')
    save=button(dialog,'Apply to 10 questions')
    ready=art.locator('.flower-status')

    def saved():
        expect(sync).to_have_text('Saved',timeout=15000)
        return saves[-1]['questions']

    def fit():
        assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
        assert art.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert not errors,errors

    def capture(stage):
        if path:=os.environ.get('FLOWER_SHOTS'):
            page.screenshot(path=str(Path(path)/f'{width}-{stage}.png'))

    # Even two consecutive imports of the exact same filename and bytes
    # cannot authorize each other's changes. Printed order is shuffled.
    for n in (1,2):
        page.locator('#studio-upload').click()
        form=page.locator('#studio-worksheet-source')
        if n==1:
            form.locator('input[type=file]').set_input_files(dict(name='Flower.png',mimeType='image/png',buffer=source))
        form.locator('button[type=submit]').click()
        expect(cards).to_have_count(10*n)
        page.locator('#studio-close-compare').click()
        expect(launch).to_have_count(n)
    assert saved()==questions*2 and len(uploads)==2
    baseline=len(saves)
    broken.add('preview')
    activate(launch.last)
    expect(dialog).to_contain_text('Questions 11–20')
    expect(button(art,'Retry preview')).to_be_visible()
    expect(check).to_be_disabled()
    expect(save).to_be_disabled()
    activate(button(art,'Retry preview'))
    expect(ready).to_have_text('Preview ready')
    expect(art.locator('[data-number]')).to_have_count(10)
    expect(art.locator('[data-number="8"]')).to_have_value('pistil')
    expect(check).to_be_enabled()
    expect(save).to_be_disabled()
    fit()
    capture('compare')
    check.check()
    expect(save).to_be_enabled()
    # A perfect preview of the wrong part must not change the private key.
    art.locator('[data-number="8"]').select_option('stem')
    expect(check).not_to_be_checked()
    expect(status).to_contain_text('Number 8')
    expect(check).to_be_disabled()
    art.locator('[data-number="8"]').select_option('pistil')
    expect(ready).to_have_text('Preview ready')
    alt.fill('8 is the pistil.')
    expect(check).to_be_disabled()
    activate(button(dialog,'Use suggested description'))
    check.check()
    activate(button(art,'Shape'))
    art.locator('[data-setting="span"]').fill('284')
    expect(check).not_to_be_checked()
    expect(ready).to_have_text('Preview ready')
    fit()
    capture('shape')
    activate(button(dialog,'Cancel'))
    activate(button(dialog,'Keep editing'))
    page.keyboard.press('Escape')
    activate(button(dialog,'Discard changes'))
    expect(dialog).to_have_count(0)
    assert len(saves)==baseline and not commits
    activate(launch.last)
    expect(check).to_be_enabled()
    check.check()
    broken.add('save')
    activate(save)
    expect(status).to_contain_text('could not be saved')
    assert len(saves)==baseline and not commits
    check.check()
    activate(save)
    expect(dialog).to_have_count(0)
    expect(edits).to_have_count(10)
    result=saved()
    assert len(commits)==1 and result[:10]==questions
    updated=result[10:]
    assert len({q['diagram']['flowerSet'] for q in updated})==1
    assert len({q['diagram']['id'] for q in updated})==1
    for q,old in zip(updated,questions):
        for key in ('points','type','referenceKey','sourcePage','sourceLabel','title','prompt'):
            assert q[key]==old[key]
        assert not q['approved'] and not q['answerVerified'] and not q['verified']
        assert q['diagram']['originalCrop']==old['diagram']
        assert q['diagram']['params']==commits[0]
        assert q['diagram']['id']!=identifier
        assert all(a not in q['diagram']['alt'] for a in ANSWERS)
    activate(undo)
    expect(edits).to_have_count(0)
    assert saved()==questions*2
    activate(redo)
    expect(edits).to_have_count(10)
    assert saved()==result

    # A native drawing should retain both separate and combined grading.
    combined=page.get_by_role('dialog',name='Review label fields',exact=True)
    activate(button(cards.nth(10),'Review 10 split labels'))
    expect(combined).to_be_visible()
    activate(button(combined,'Grade labels separately'))
    graded=page.get_by_role('dialog',name='Grade labels separately')
    graded.get_by_label('Select all 10 eligible labels').check()
    graded.get_by_label('I reviewed the selected').check()
    graded.get_by_label('I checked each selected').check()
    activate(button(graded,'Apply grading'))
    expect(graded).to_have_count(0)
    typed=saved()
    assert typed[:10]==questions
    assert all(q['type']=='string' and q['blankanswer']==q['referenceKey'] for q in typed[10:])
    # An edit association persists, but it cannot reconnect the unrelated
    # raw upload or silently give it a new key.
    page.reload()
    expect(cards).to_have_count(20)
    expect(launch).to_have_count(0)
    expect(edits).to_have_count(10)
    activate(edits.nth(4))
    expect(dialog).to_contain_text('Questions 11–20')
    expect(check).to_be_enabled()
    expect(save).to_be_disabled()
    activate(button(art,'Shape'))
    art.locator('[data-setting="height"]').fill('382')
    expect(ready).to_have_text('Preview ready')
    check.check()
    activate(save)
    expect(dialog).to_have_count(0)
    second=saved()
    assert second[:10]==questions and len(commits)==2 and commits[0]!=commits[1]
    assert all(q['diagram']['params']==commits[1] for q in second[10:])
    assert all(q['blankanswer']==old['blankanswer'] and q['points']==old['points']
               for q,old in zip(second[10:],typed[10:]))
    activate(edits.first)
    expect(check).to_be_enabled()
    activate(button(dialog,'Restore originals…'))
    activate(button(dialog,'Restore 10 originals'))
    expect(dialog).to_have_count(0)
    expect(edits).to_have_count(0)
    original=saved()
    assert original[:10]==questions
    assert all(q['diagram']==questions[0]['diagram'] and q['type']=='string' for q in original[10:])
    activate(undo)
    expect(edits).to_have_count(10)
    assert saved()==second and not errors,errors
    print(width,'two uploads, 10 markers, review, native render, grade, save, reload and undo passed')
    page.close()


if __name__=='__main__':
    html=page_html().replace(b'disabled>Draft questions from worksheet',b'>Draft questions from worksheet')
    html=html.replace(b'data-engine="0"',b'data-engine="1"')
    fixture=sample()
    with sync_playwright() as app:
        browser=getattr(app,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width,html,*fixture)
        browser.close()
