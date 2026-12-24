"""Offline teacher grid copies. Set PHP_BIN and VERSHION_BIN, optionally pass a figures JSON list."""
import json
import os
from pathlib import Path
import sys
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_figure_review import ROOT, page_html, render_geometry
from stemstudio_grid_import import check_draft


def figures():
    if len(sys.argv)>1:
        return json.loads(Path(sys.argv[1]).read_text())
    drawing={'nodes':{'A':[40,40],'B':[280,40],'C':[280,100],'D':[40,100]},
             'segments':[{'from':x,'to':y} for x,y in zip('ABCD','BCDA')],
             'labels':[{'text':'37 cm','at':[160,20]}]}
    return [{'id':'geometry-diagram','params':{'width':320,'height':150,'diagram':json.dumps(drawing)}}]


def original(index,figure):
    return {'title':'Original','type':'multipart','points':7,'prompt':'Read the measurements.',
            'worksheetImport':True,'approved':True,'answerVerified':True,'answerSeal':'private-seal',
            'sourceCheck':{'version':1},'referenceKey':'private-key','sourceWarning':'Keep this warning.',
            'parts':[{'type':'number','prompt':'Length','number':'37','points':6,'pin':{'x':40,'y':20}},
                     {'type':'number','prompt':'Width','number':'11','points':1}],
            'diagram':{'id':f'studio-{index:064x}','source':figure['id'],'params':figure['params'],
                       'alt':'Labeled outline','labels':'private-labels'}}


def check_copy(item):
    assert set(item)=={'type','points','grid','solution','criteria','partial','showMeasurements','prompt'}
    assert item['type']=='figuregrid' and item['points']==1 and item['partial'] and item['showMeasurements']
    assert item['grid']!=item['solution'] and len(item['grid'])==len(item['solution'])
    assert item['criteria']==[{'measure':'area','weight':2,'tolerance':0},
                              {'measure':'perimeter','weight':1,'tolerance':0}]
    assert 'private-' not in json.dumps(item) and 'cm' not in item['prompt']
    goal=item['solution']
    # Each horizontal side contributes row x (left column - right column) to signed area.
    area=abs(sum(goal[i]*(goal[i-1]-goal[i+1]) for i in range(0,len(goal),2)))
    perimeter=sum(abs(goal[i]-goal[i-2]) for i in range(len(goal)))
    assert f'{area} square units' in item['prompt'] and f'{perimeter} units' in item['prompt']


def exercise(browser, width, html, originals, images):
    page=browser.new_page(viewport={'width':width,'height':840},has_touch=width<500)
    page.set_default_timeout(9000)
    saves,errors=[],[]
    page.on('pageerror',lambda error:errors.append(str(error)))
    unsupported=original(len(originals),{'id':'geometry-diagram','params':{'diagram':'{"nodes":{}}'}})
    questions=originals+[unsupported]
    images[unsupported['diagram']['id']]=images[originals[0]['diagram']['id']]
    initial={'title':'Practice','questions':questions}
    engine='1' if width>500 else '0'

    def respond(route):
        req=route.request
        url=urlsplit(req.url)
        if url.path=='/course/stemstudio.php':
            body=html.replace(b'data-engine="0"',b'data-engine="1"') if engine=='1' else html.replace(b'data-engine="1"',b'data-engine="0"')
            return route.fulfill(content_type='text/html',body=body)
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(content_type='image/png',body=images[Path(url.path).stem])
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else initial,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[], 'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            payload=req.post_data_json
            if action=='autosave':
                assert payload['revision']==len(saves)
                saves.append(payload['draft'])
                return route.fulfill(json={'revision':len(saves)})
            if action=='previewItem':
                item=payload['item']
                if item['type']=='figuregrid':
                    check_copy(item)
                    check=check_draft({'questions':[item]})['checks'][0]
                    return route.fulfill(json={'check':check})
                return route.fulfill(json={'check':{'points':7,'seeds':[1],'html':'Original'}})
            errors.append(action)
            return route.abort()
        asset=(ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    def click(scope,name):
        action=scope.get_by_role('button',name=name,exact=True)
        action.tap() if width<500 else action.click()

    page.route('**/*',respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards=page.locator('#studio-draft-questions > fieldset')
    title='Make a graded grid copy'
    dialog=page.get_by_role('dialog',name=title)
    sync=page.locator('#studio-sync')
    undo=page.locator('#studio-undo-draft')
    expect(cards.get_by_role('button',name=title)).to_have_count(len(originals))
    click(cards.first,title)
    expect(dialog).to_contain_text('snaps to a 16 × 16 grid')
    expect(dialog).to_contain_text('Labels, guide lines, grading settings and the answer key stay with the original')
    expect(dialog).not_to_contain_text('private-key')
    expect(dialog.locator('img')).to_have_attribute('src','../assessment/qimages/'+originals[0]['diagram']['id']+'.png')
    expect(dialog.locator('svg')).to_be_visible()
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    click(dialog,'Cancel')
    expect(undo).to_be_disabled()
    assert not saves

    staged=[]
    for i in range(len(originals)):
        click(cards.nth(i),title)
        staged.append(dialog.locator('polygon').get_attribute('points'))
        click(dialog,'Add grid question')
        expect(cards).to_have_count(len(questions)+i+1)
        expect(cards.last).to_be_focused()
        expect(cards.last).to_contain_text('Model answer')
        expect(cards.nth(i).get_by_label('I checked the source')).to_be_checked()
    expect(sync).to_have_text('Saved')
    result=saves[-1]['questions']
    assert result[:len(questions)]==questions
    for item,points in zip(result[len(questions):],staged,strict=True):
        check_copy(item)
        start=item['grid']
        actual=' '.join(f'{start[i-1]},{start[i]}' for i in range(0,len(start),2))
        # The preview contains both endpoints of each horizontal side.
        assert actual==' '.join(points.split()[::2])
    live=page.locator('#studio-live')
    expect(live.locator('.fg-board')).to_be_visible()
    expect(live).not_to_contain_text('private-')
    expect(live.locator('input[type=text]')).to_have_value('')
    for i in reversed(range(len(originals))):
        undo.click()
        expect(cards).to_have_count(len(questions)+i)
    expect(sync).to_have_text('Saved')
    assert saves[-1]['questions']==questions and not errors,errors

    # A detached editor cannot add a stale copy.
    revision=len(saves)
    click(cards.first,title)
    cards.first.evaluate('el=>el.remove()')
    click(dialog,'Add grid question')
    expect(page.locator('#studio-message')).to_contain_text('drawing changed')
    expect(undo).to_be_disabled()
    # Fill remaining slots only in this local load response.
    saves[-1]={'title':'Full','questions':questions+[{'type':'essay','points':1,'prompt':'Other'}]*(100-len(questions))}
    page.reload()
    expect(cards).to_have_count(100)
    click(cards.first,title)
    expect(page.locator('#studio-message')).to_contain_text('100 questions')
    expect(dialog).not_to_be_visible()
    expect(undo).to_be_disabled()
    assert len(saves)==revision and not errors, errors
    page.close()
    print(width,'px',len(originals),'grid copies, source preservation, PHP preview, Undo and stale/full guards passed')


if __name__=='__main__':
    if not os.environ.get('VERSHION_BIN'):
        raise SystemExit('Set VERSHION_BIN to the local verSHion renderer.')
    originals=[original(i,f) for i,f in enumerate(figures())]
    images={q['diagram']['id']:render_geometry(q['diagram']['params']) for q in originals}
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        html=page_html()
        for width in (320,1180):
            exercise(browser,width,html,originals,images)
        browser.close()
