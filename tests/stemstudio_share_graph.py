"""One editable graph can serve chosen questions from one worksheet upload."""
import base64
import hashlib
import os
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_shared_crop import sample, SOURCE, OTHER, STALE
from stemstudio_graph_redraw import source_png
from stemstudio_figure_review import render_geometry

def exercise(browser,width,source):
    page=browser.new_page(viewport={'width':width,'height':850},has_touch=width<500)
    page.set_default_timeout(7000)
    html=page_html().replace(b'disabled>Draft questions from worksheet',b'>Draft questions from worksheet')
    html=html.replace(b'data-engine="0"',b'data-engine="1"')
    # Only questions 2 and 3 are independent, static copies of this graph.
    first=dict(sample(4),prompt='Read the distance–time graph.')
    groups=[[first,sample(1),sample(2),dict(sample(3),sourcePage=2),
         dict(sample(4),diagram={'id':OTHER,'alt':'Other'}),
         dict(sample(5),diagram={'id':SOURCE,'alt':'Annotated','markup':{'original':OTHER,'layers':[]}}),
         dict(sample(6),variants='1,2\n2,3')],[sample(7)]]
    saves,errors,imports=[],[],[]
    images={SOURCE:source,OTHER:source}
    page.on('pageerror',lambda e:errors.append(str(e)))

    def respond(route):
        req=route.request
        url=urlsplit(req.url)
        if req.url.startswith('blob:https://studio.test/'):
            return route.continue_()
        assert url.hostname=='studio.test',(url.scheme,url.hostname)
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(content_type='image/png',body=images[Path(url.path).stem])
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else None,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[],'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            if action=='convertWorksheet':
                questions=groups[len(imports)]
                imports.append(action)
                return route.fulfill(json={'draft':{'title':'Field notes','sourceLabel':'Field notes',
                    'questions':questions},'usage':{'calls':0,'total':0,'latest':0}})
            if action=='importCost':
                return route.fulfill(json={'usage':{'calls':0,'total':0,'latest':0}})
            if action=='previewItem':
                return route.fulfill(json={'check':{'points':2,'seeds':[7],'html':'Preview'}})
            if action=='autosave':
                saves.append(req.post_data_json['draft'])
                return route.fulfill(json={'revision':len(saves)})
            if action=='renderFigure':
                data=req.post_data_json
                png=render_geometry(data['params'])
                if data.get('preview'):
                    return route.fulfill(json={'png':base64.b64encode(png).decode()})
                key='studio-'+hashlib.sha256(png).hexdigest()
                images[key]=png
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
    def save():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors,errors
        return saves[-1]['questions']
    def click(where,text):
        target=where.get_by_role('button',name=text,exact=True)
        target.tap() if width<500 else target.click()
    for i in range(2):
        page.locator('#studio-upload').click()
        form=page.locator('#studio-worksheet-source')
        form.locator('input[type=file]').set_input_files({'name':'same.png','mimeType':'image/png','buffer':source})
        form.locator('button[type=submit]').click()
        expect(cards).to_have_count(sum(map(len,groups[:i+1])))
        page.locator('#studio-close-compare').click()
    click(cards.first,'Build editable line graph')
    editor=page.get_by_role('dialog',name='Match a line graph')
    for label,value in [('X axis and units','Time (min)'),('Y axis and units','Distance (km)'),
                        ('Y maximum','40'),('Y interval','10')]:
        editor.get_by_label(label,exact=True).fill(value)
    editor.get_by_text('Paste points from a spreadsheet',exact=True).click()
    editor.get_by_label('One row per point').fill('0,0\n2,20,A\n6,20,B\n10,40,C')
    click(editor,'Append rows')
    click(editor,'Apply line graph')
    share='Use graph on related questions'
    dialog=page.get_by_role('dialog',name=share)
    expect(cards.first.get_by_role('button',name=share)).to_be_visible()
    previous=save()
    original=previous[0]['diagram']
    assert previous[1:]==[{**q,'approved':False} if 'approved' in q else q for q in groups[0][1:]+groups[1]]
    click(cards.first,share)
    expect(dialog.get_by_role('checkbox')).to_have_count(4)
    expect(dialog.get_by_role('button',name='Copy graph')).to_be_disabled()
    expect(dialog).to_contain_text('2 markers to replace')
    assert 'Private reference' not in dialog.inner_text()
    assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    dialog.get_by_label('Select all 2 questions').check()
    click(dialog,'Cancel')
    assert save()==previous
    click(cards.first,share)
    dialog.get_by_label('Question 2 ·').check()
    click(dialog,'Copy graph to 1 question')
    single=save()
    assert single[0]==previous[0] and single[2:]==previous[2:]
    assert single[1]['diagram']['alt']==previous[1]['diagram']['alt']
    page.locator('#studio-undo-draft').click()
    assert save()==previous
    click(cards.first,share)
    dialog.get_by_label('Select all 2 questions').check()
    dialog.get_by_label('Use this graph description').check()
    click(dialog,'Copy graph to 2 questions')
    copied=save()
    assert copied[0]==previous[0] and copied[3:]==previous[3:]
    for i in (1,2):
        q=copied[i]
        assert q['diagram']['params']==original['params'] and q['diagram']['alt']==original['alt']
        assert q['diagram']['originalCrop']=={'id':SOURCE,'alt':previous[i]['diagram']['alt']}
        assert q['diagram'].get('labels')==previous[i]['diagram'].get('labels')
        assert all(not p.get('pin') for p in [q,*q.get('parts',[])])
        assert not any(q.get(k) for k in [*STALE,'answerVerified','approved','verified'])
        assert q['points']==previous[i]['points'] and q['referenceKey']==previous[i]['referenceKey']
        assert q.get('number')==previous[i].get('number')
    expect(page.get_by_role('button',name=share)).to_have_count(0)
    click(cards.nth(1),'Compare with worksheet image')
    click(page.get_by_role('dialog',name='Compare worksheet and redraw'),'Restore worksheet image')
    restored=save()
    assert restored[1]['diagram']==previous[1]['diagram'] and restored[2:]==copied[2:]
    page.reload()
    expect(cards).to_have_count(len(restored))
    expect(page.get_by_role('button',name=share)).to_have_count(0)
    assert len(images)==3 and len(imports)==2 and not errors,errors
    page.close()
    print(width,'px confirmed upload boundaries, selective graph reuse, approval, undo and independent restore passed')

if __name__=='__main__':
    if not os.environ.get('VERSHION_BIN'):
        raise SystemExit('Set VERSHION_BIN for the native verSHion renderer.')
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('STUDIO_BROWSER','chromium')).launch()
        source=source_png()
        for width in (320,1180):
            exercise(browser,width,source)
        browser.close()
