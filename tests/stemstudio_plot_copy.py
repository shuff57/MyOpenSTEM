"""Copy an explicit printed plotting task with review, cancellation and undo."""
import json
import os
from pathlib import Path
import sys
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html


def load_questions(browser, width, questions, *, assets=None, preview=None, renderer=None, source_label='', table_modes=None):
    page = browser.new_page(viewport={'width':width,'height':840}, has_touch=width<500)
    page.set_default_timeout(6000)
    saves, errors = [], []
    page.on('pageerror', lambda error: errors.append(str(error)))
    html = page_html()
    if renderer:
        html=html.replace(b'data-engine="0"',b'data-engine="1"')

    def respond(route):
        req = route.request
        url = urlsplit(req.url)
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if assets and url.path in assets:
            if isinstance(assets[url.path],bytes):
                return route.fulfill(content_type='image/png',body=assets[url.path])
            return route.fulfill(path=assets[url.path])
        if url.path=='/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                document={'title':'Map','questions':questions}
                if source_label:
                    document['sourceLabel']=source_label
                return route.fulfill(json={'draft':{'document':document,'revision':0},
                    'tableModes':table_modes(document) if table_modes else [],
                    'worksheet':{'document':None,'revision':0}, 'courseBooks':[], 'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            if action=='autosave':
                saves.append(req.post_data_json['draft']['questions'])
                return route.fulfill(json={'revision':len(saves),
                    'tableModes':table_modes(req.post_data_json['draft']) if table_modes else []})
            if action=='renderFigure' and renderer:
                return route.fulfill(json=renderer(req.post_data_json))
            if action=='previewItem':
                if preview:
                    return route.fulfill(json=preview(req.post_data_json['item']))
                return route.fulfill(json={'check':{'points':1,'seeds':[1],'html':'Question'}})
            errors.append(action)
            return route.abort()
        asset = (ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*',respond)
    page.goto('https://studio.test/course/stemstudio.php',timeout=30000)
    return page, saves, errors


def exercise(browser, width, source):
    questions = [source, dict(source, prompt=source['prompt']+'\nThen join the points.')]
    page, saves, errors = load_questions(browser, width, questions)
    title = 'Make a plotting copy'
    cards = page.locator('#studio-draft-questions > fieldset')
    copy = cards.get_by_role('button', name=title)
    dialog = page.get_by_role('dialog', name=title)
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')
    expect(copy).to_have_count(1)
    copy.click()
    expect(dialog).to_contain_text('New question')
    expect(dialog).not_to_contain_text(source['referenceKey'])
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    dialog.get_by_role('button', name='Cancel').click()
    expect(undo).to_be_disabled()
    copy.click()
    dialog.get_by_role('button', name='Add plotting question').click()
    expect(cards).to_have_count(3)
    expect(cards.last).to_be_focused()
    expect(cards.last.locator('.fp-board')).to_be_visible()
    expect(sync).to_have_text('Saved')
    assert saves[-1][:-1]==questions
    added = saves[-1][-1]
    assert set(added)=={'title','points','type','labels','targets','min','max','prompt','scoring'}
    assert added['type']=='figurepoints' and added['scoring']=='point' and added['points']==1
    assert added['labels']=='ABCDEFGH' and added['min']==0 and added['max']==6
    assert added['targets']==[[x,y,1] for x,y in [(3,1),(2,5),(5,4),(1,1),(4,0),(0,1),(3,3),(0,0)]]
    undo.click()
    expect(cards).to_have_count(2)
    expect(sync).to_have_text('Saved')
    assert saves[-1]==questions and not errors, errors
    copy.click()
    cards.first.evaluate('el=>el.remove()')
    dialog.get_by_role('button', name='Add plotting question').click()
    expect(page.locator('#studio-message')).to_contain_text('question changed')
    expect(undo).to_be_disabled()
    page.close()
    print(width, 'px plot copy, review, source preservation, Undo and stale guard passed')


if __name__=='__main__':
    original = json.loads(Path(sys.argv[1]).read_text()) if len(sys.argv)>1 else {
        'type':'essay','points':1,'worksheetImport':True,'referenceKey':'Private answer',
        'prompt':'Plot the points:\nA (3,1)\nB (2,5)\nC (5,4)\nD (1,1)\nE (4,0)\nF (0,1)\nG (3,3)\nH (0,0)'}
    with sync_playwright() as pw:
        browser = getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width,original)
        browser.close()
