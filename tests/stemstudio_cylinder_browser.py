"""Offline cylinder interval editing. Set VERSHION_BIN to compare rendered pixels."""
import argparse
import base64
import json
import os
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import page_html, ROOT
from stemstudio_figure_review import render_geometry


def examples(fixture):
    if fixture:
        rows = json.loads(fixture.read_text())['2729']
        return [q for q in rows if q['diagram'].get('source')=='geometry-diagram']
    labels = [{'at':[140,230-i*85],'text':str(i*5)} for i in range(3)]
    scale = dict(start=0,end=12,from_='zero',to='top',labels='none',major=5,medium=2.5,minor=0.5,
                 side='right',minor_length=30,medium_length=60,major_length=90)
    scale['from'] = scale.pop('from_')
    drawing = dict(labels=labels,scales=[scale],nodes={'zero':[20,225],'top':[20,21],'wall':[160,225],'rim':[160,21]},
                   segments=[{'from':'zero','to':'top'}, {'from':'wall','to':'rim'}])
    diagram = dict(alt='Cylinder divisions',source='geometry-diagram',
                   params=dict(diagram=json.dumps(drawing),width=190,height=260))
    return [dict(worksheetImport=True,type='number',title='Scale',number='0.5',points=2,
                 prompt='Determine the value for the minor grids on the cylinder.\n\na)',diagram=diagram)]


def exercise(browser, width, item):
    page = browser.new_page(viewport=dict(width=width,height=830),has_touch=width<500)
    page.set_default_timeout(6500)
    html = page_html().replace(b'data-engine="0"',b'data-engine="1"')
    first,second = ['studio-'+c*64 for c in 'ab']
    errors,saves,commits,pending = [],[],[],[]
    page.on('pageerror',lambda e: errors.append(str(e)))
    item = dict(item,approved=True,verified=False,answerVerified=False,diagram=dict(item['diagram'],id=first))
    before = json.loads(item['diagram']['params']['diagram'])
    initial = before['scales'][0]['minor']
    target = initial/2
    after = dict(before,scales=[dict(before['scales'][0],minor=target)])
    images = {first:render_geometry(item['diagram']['params'])}
    content = dict(title='Scale check',questions=[item])

    def intercept(route):
        req = route.request
        url = urlsplit(req.url)
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(content_type='image/png',body=images[Path(url.path).stem])
        if url.path=='/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                return route.fulfill(json=dict(draft=dict(document=saves[-1] if saves else content,revision=len(saves)),
                    worksheet=dict(document=None,revision=0),courseBooks=[],coursePdfs=[],
                    settings=dict(revision=0,document=dict(grading=False,rubricOverrides={},hints='none',rubric='',hintNotes=''))))
            if action=='autosave':
                assert req.post_data_json['revision']==len(saves)
                saves.append(req.post_data_json['draft'])
                return route.fulfill(json=dict(revision=len(saves)))
            if action=='previewItem':
                return route.fulfill(json=dict(check=dict(points=item['points'], seeds=[1], html='Review')))
            if action=='renderFigure':
                params = req.post_data_json['params']
                png = render_geometry(params)
                if req.post_data_json.get('preview'):
                    images['preview']=png
                    return route.fulfill(json={'png':base64.b64encode(png).decode()})
                commits.append(json.loads(params['diagram']))
                if len(commits)>1:
                    pending.append(route)
                    return
                images[second]=png
                return route.fulfill(json=dict(id=second))
            errors.append(action)
            return route.abort()
        asset = (ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*',intercept)
    page.goto('https://studio.test/course/stemstudio.php')
    card = page.locator('#studio-draft-questions > fieldset').first
    answer = card.get_by_label('Correct number')
    approval = card.get_by_label('I checked the source')
    edit = card.get_by_text('Edit figure parameters',exact=True)
    step = card.get_by_label('Smallest division')
    sync = card.get_by_role('button',name='Use division as answer')
    apply = card.get_by_role('button',name='Apply figure changes')
    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        return saves[-1]['questions'][0]

    edit.click()
    expect(step).to_have_value('step:'+str(initial))
    step.select_option(label=str(target))
    expect(card.get_by_text('Preview · not applied',exact=True)).to_be_visible()
    expect(approval).to_be_checked()
    expect(answer).to_have_value(str(initial))
    expect(sync).to_be_hidden()
    if os.environ.get('VERSHION_BIN'):
        assert images[first]!=images['preview']
    card.get_by_role('button',name='Reset changes').click()
    expect(step).to_have_value('step:'+str(initial))
    assert not saves and not commits
    step.select_option(label=str(target))
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    apply.click()
    expect(approval).to_be_disabled()
    expect(approval).not_to_be_checked()
    expect(answer).to_have_value(str(initial))
    assert commits==[after] and images[second]==images['preview']
    assert saved()['number']==str(initial)
    page.reload()
    expect(sync).to_be_visible()
    expect(approval).to_be_disabled()
    if width<500: sync.tap()
    else: sync.press('Enter')
    expect(answer).to_have_value(str(target))
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    assert saved()['number']==str(target)
    approval.check()
    assert saved()['approved']
    edit.click()
    expect(step).to_have_value('step:'+str(target))
    step.select_option(label=str(initial))
    with page.expect_request('**/*action=renderFigure'):
        apply.click()
    card.evaluate('el=>el.remove()')
    pending.pop().fulfill(json=dict(id=first))
    expect(page.locator('#studio-message')).to_contain_text('not replaced')
    assert saved()['diagram']['id']==second and not errors, errors
    page.close()
    print(width,'px, subdivision',initial,'to',target,'preview, reset, apply, reload, confirmation and stale render passed')


if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--fixture',type=Path)
    args=parser.parse_args()
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        rows=examples(args.fixture)
        assert rows
        for item in rows:
            for width in (320,1180):
                exercise(browser,width,item)
        browser.close()
