"""Offline Studio Moon editor. Set VERSHION_BIN and PHP_BIN, optionally pass a local replay JSON."""
import base64
import io
import json
import os
from pathlib import Path
import sys
from urllib.parse import parse_qs, urlsplit

from PIL import Image
from playwright.sync_api import expect, sync_playwright

from stemstudio_figure_review import ROOT, page_html, render_geometry


def exercise(browser, width, items):
    page = browser.new_page(viewport={'width':width, 'height':810}, has_touch=width < 500)
    page.set_default_timeout(6500)
    html = page_html().replace(b'data-engine="0"', b'data-engine="1"')
    saves, previews, commits, errors = [], [], [], []
    page.on('pageerror', lambda error: errors.append(str(error)))
    crops = {f'studio-{i:064x}':(ROOT/'img/studio/coordinate-grid.png').read_bytes() for i in range(len(items))}
    questions = [{**q, 'diagram':{**q['diagram'], 'id':crop}} for q,crop in zip(items,crops)]
    item = questions[0]
    item.update(approved=True, verified=False, answerVerified=True, answerSeal='old', answerCheck='blind',
                sourceCheck={'version':1}, pin={'x':10,'y':20}, referenceKey='full moon')
    item['diagram']['labels']='original labels'
    questions.append({**item, 'prompt':'Explain the orbit of the Moon.'})
    content={'title':'Moon observations','questions':questions}
    missing=False

    def respond(route):
        req=route.request
        url=urlsplit(req.url)
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path.startswith('/assessment/qimages/'):
            if missing:
                return route.fulfill(status=404,body='Missing crop')
            return route.fulfill(content_type='image/png',body=crops[Path(url.path).stem])
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else content,'revision':len(saves)},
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
                assert spec['id']=='geometry-diagram' and 'referenceKey' not in spec
                assert item['referenceKey'] not in req.post_data.lower()
                png=render_geometry(spec['params'])
                if spec.get('preview'):
                    previews.append(png)
                    return route.fulfill(json={'png':base64.b64encode(png).decode()})
                assert png==previews[-1]
                commits.append(png)
                key=f'studio-{100+len(commits):064x}'
                crops[key]=png
                return route.fulfill(json={'id':key})
            errors.append(action)
            return route.abort()
        asset=(ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    def click(scope, name):
        button=scope.get_by_role('button',name=name,exact=True)
        button.tap() if width<500 else button.click()

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        revised=saves[-1]['questions'][0]
        assert not errors and saves[-1]['questions'][1:]==questions[1:], errors
        assert not revised['approved'] and not revised['answerVerified']
        assert all(k not in revised for k in ('sourceCheck','answerSeal','answerCheck','pin'))
        assert revised['referenceKey']==item['referenceKey']
        assert revised['diagram']['labels']==item['diagram']['labels']
        return revised['diagram']

    page.route('**/*',respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards=page.locator('#studio-draft-questions > fieldset')
    expect(cards.get_by_role('button',name='Build editable Moon phase')).to_have_count(len(items))
    card=cards.first
    approval=card.get_by_label('I checked the source')
    dialog=page.get_by_role('dialog',name='Match the Moon phase')
    select=dialog.get_by_role('combobox',name='Moon phase')
    apply=dialog.get_by_role('button',name='Apply Moon phase')
    click(card,'Build editable Moon phase')
    expect(select).to_have_value('')
    expect(apply).to_be_disabled()
    assert not previews
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    # Sample both edges and the inner halves in the actual verSHion image.
    for i,mask in enumerate(('0000','0001','0011','0111','1111','1110','1100','1000')):
        select.select_option('p'+str(i))
        expect(apply).to_be_enabled()
        image=Image.open(io.BytesIO(previews[-1])).convert('RGB')
        samples=[image.getpixel((round(image.width*x/360),image.height//2))[0] for x in (36,100,260,324)]
        assert ''.join('1' if x>200 else '0' for x in samples)==mask, (i,samples)
    select.press('Escape')
    expect(dialog).not_to_be_visible()
    expect(approval).to_be_checked()
    assert not commits and not saves
    click(card,'Build editable Moon phase')
    select.select_option(label='New moon')
    expect(dialog.get_by_role('status')).to_contain_text('reference says full moon')
    click(dialog,'Apply Moon phase')
    expect(approval).not_to_be_checked()
    first=saved()
    assert first['originalCrop']=={key:item['diagram'][key] for key in ('id','alt')}
    assert 'moon' not in first['alt'].lower() and 'dark' in first['alt']
    expect(card.get_by_text('The drawing shows new moon',exact=False)).to_be_visible()
    page.reload()
    click(card,'Edit Moon phase')
    expect(select).to_have_value('p0')
    expect(apply).to_be_disabled()
    select.select_option(label='First quarter')
    click(dialog,'Apply Moon phase')
    expect(card.get_by_text('The drawing shows first quarter',exact=False)).to_be_visible()
    second=saved()
    assert second['originalCrop']==first['originalCrop'] and len(commits)==2
    assert 'right' in second['alt'] and 'quarter' not in second['alt']
    approval.check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    click(card,'Compare with worksheet image')
    click(page.get_by_role('dialog',name='Compare worksheet and redraw'),'Restore worksheet image')
    expect(approval).not_to_be_checked()
    assert saved()==item['diagram']
    # A stale comparison must not write a file or modify the draft.
    click(card,'Build editable Moon phase')
    select.select_option(label='Waning gibbous')
    expect(apply).to_be_enabled()
    card.evaluate('el=>el.remove()')
    click(dialog,'Apply Moon phase')
    expect(dialog.get_by_role('status')).to_contain_text('Question changed')
    assert len(commits)==2
    missing=True
    page.reload()
    click(card,'Build editable Moon phase')
    select.select_option(label='Waning crescent')
    expect(dialog.get_by_role('status')).to_contain_text('Could not display')
    expect(apply).to_be_disabled()
    assert not errors and len(commits)==2,errors
    page.close()
    print(width,'px', len(items),'Moon items, eight rendered phases, cancel, apply, re-edit, restore and missing crop passed')


if __name__=='__main__':
    if not os.environ.get('VERSHION_BIN'):
        raise SystemExit('Set VERSHION_BIN to the local verSHion renderer.')
    items=json.loads(Path(sys.argv[1]).read_text())['2828'] if len(sys.argv)>1 else [
        dict(worksheetImport=True,type='essay',title='Observations',points=1,
             prompt='Identify the Moon phase shown.',diagram={'alt':'Observation'})]
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width,items)
        browser.close()
