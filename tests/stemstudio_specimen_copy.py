"""Build independent 3D questions from a synthetic upload, then run the native scorer."""
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_graph_question import engine
from stemstudio_wordbank import recover


def fixture():
    # Deliberately unrelated to the order of the model. Include one unsupported term.
    terms = ['Ovule','Anther','Stamen','Pistil (carpel)','Leaf']
    stem = 'Use the word bank to label the flower diagram.\nWord bank: '+', '.join(terms)+'\n\n[blank]'
    raw = [dict(worksheetImport=True, type='essay', sourcePage=1, sourceLabel='example.png',
                prompt=stem, title=f'Page 1 · {i}', points=i) for i in (3,2,1,4,5)]
    raw[0].update(diagram={'id':'cell-diagram','alt':'Flower worksheet.'},
                  referenceKey='\n'.join(f'{n}. {term}' for n,term in enumerate(terms,1)))
    rows=recover(raw)
    assert [q.get('referenceKey') for q in rows]==[terms[i-1] for i in (3,2,1,4,5)]
    rows.append(dict(type='essay',prompt='Identify part B of the plant cell.',points=2,
                     diagram={'id':'cell-diagram','alt':'Plant cell diagram.'},worksheetImport=True,
                     sourcePage=1,sourceLabel='example.png',referenceKey='B is not a short named part.'))
    return rows


def exercise(browser,width):
    phone=width<500
    page=browser.new_page(viewport={'width':width,'height':870},has_touch=phone,service_workers='block')
    page.set_default_timeout(7500)
    html=page_html().replace(b'disabled>Draft questions from worksheet',b'>Draft questions from worksheet')
    png=(ROOT/'img/studio/cell-diagram.png').read_bytes()
    questions=fixture()
    saves,errors=[],[]
    page.on('pageerror',lambda error:errors.append(str(error)))

    def route_request(route):
        req=route.request
        url=urlsplit(req.url)
        if url.scheme=='blob':
            return route.continue_()
        assert url.hostname=='studio.test'
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else None,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[],'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            if action=='convertWorksheet':
                return route.fulfill(json={'draft':{'title':'Botany','sourceLabel':'example.png',
                    'questions':questions},'usage':{'calls':0,'total':0,'latest':0}})
            if action=='importCost':
                return route.fulfill(json={'usage':{'calls':0,'total':0,'latest':0}})
            if action=='previewItem':
                body=req.post_data_json
                result=engine(item=body['item'],preview=True) if body['item']['type'] in ('flower3d','plantcell') else {'points':1,'seeds':[7],'html':'Preview'}
                return route.fulfill(json={'check':result})
            if action=='autosave':
                assert req.post_data_json['revision']==len(saves)
                saves.append(req.post_data_json['draft'])
                return route.fulfill(json={'revision':len(saves)})
            errors.append(action)
            return route.abort()
        asset=(ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors,errors
        return saves[-1]['questions']

    def click(control):
        control.tap() if phone else control.click()

    def layout(dialog):
        assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert not errors,errors

    page.route('**/*',route_request)
    page.goto('https://studio.test/course/stemstudio.php')
    cards=page.locator('#studio-draft-questions > fieldset')
    count=len(questions)
    page.locator('#studio-upload').click()
    form=page.locator('#studio-worksheet-source')
    form.locator('input[type=file]').set_input_files({'name':'example.png','mimeType':'image/png','buffer':png})
    form.locator('button[type=submit]').click()
    expect(cards).to_have_count(count)
    page.locator('#studio-close-compare').click()
    assert saved()==questions
    baseline=len(saves)
    launch=cards.first.get_by_role('button',name='Make a 3D flower question')
    dialog=page.get_by_role('dialog',name='Make a 3D flower question')
    click(launch)
    expect(dialog.get_by_role('heading').first).to_be_focused()
    expect(dialog.locator('canvas')).to_be_visible()
    click(dialog.get_by_role('button',name='Review 4 matches'))
    expect(dialog.get_by_label('Include all matched')).to_be_focused()
    layout(dialog)
    expect(dialog).to_contain_text('Label 5')
    expect(dialog.locator('.studio-specimen-proposal')).to_have_count(4)
    select_all=dialog.get_by_label('Include all matched')
    check=dialog.get_by_label('I checked the original')
    add=dialog.locator('.studio-specimen-submit button').last
    expect(add).to_be_disabled()
    expect(select_all).not_to_be_checked()
    expect(dialog.locator('.fl-plant-parts button[aria-pressed=true]')).to_have_text('Part 8')
    click(dialog.get_by_role('button',name='Cutaway',exact=True))
    click(dialog.get_by_role('button',name='Show match on model').nth(2))
    expect(dialog.locator('.fl-plant-parts button[aria-pressed=true]')).to_have_text(['Part 3','Part 4'])
    expect(dialog.get_by_role('button',name='Cutaway',exact=True)).to_have_attribute('aria-pressed','true')
    click(dialog.get_by_role('button',name='Back to label 3'))
    expect(dialog.get_by_label('Label 3 · Stamen')).to_be_focused()
    click(select_all)
    click(check)
    expect(add).to_be_enabled()
    click(dialog.get_by_role('button',name='Ask about function').first)
    expect(check).not_to_be_checked()
    expect(add).to_be_disabled()
    expect(dialog.get_by_label('New student prompt 1')).to_have_value('Select the structure that can develop into a seed after fertilization.')
    click(check)
    assert len(saves)==baseline
    click(add)
    expect(cards).to_have_count(count+4)
    rows=saved()
    assert rows[:count]==questions
    for item,targets,key in zip(rows[count:],[['ovule'],['anther'],['anther','filament'],['stigma','style','ovary']],
                                ['8','3','4, 3','7,5,6'],strict=True):
        assert item['type']=='flower3d' and item['targets']==targets
        assert item['sourcePage']==1 and item['sourceLabel']=='example.png'
        assert item['partial']==(len(targets)>1) and item['points']==1 and item['approved'] is False
        assert not set(item).intersection(['diagram','referenceKey','answerVerified','verified','pin','qid','verification'])
        assert engine(item=item).get('error')
        assert engine(item=item,preview=True)['scoredParts']==1
        for response,credit in [(key,1),('1',0),('',0)]:
            assert engine(item=item,responses={'qn0':response})['parts'][0]['credit']==credit
    click(launch)
    click(select_all)
    expect(dialog.locator('canvas')).to_be_visible()
    click(check)
    click(add)
    expect(dialog).to_contain_text('already in the draft')
    click(dialog.get_by_role('button',name='Cancel',exact=True))
    click(page.locator('#studio-undo-draft'))
    expect(cards).to_have_count(count)
    assert saved()==questions
    # A non-matching key must prompt the teacher, including after a reload
    # where the original same-upload identity is deliberately unavailable.
    page.reload()
    expect(cards).to_have_count(count)
    click(launch)
    expect(dialog.get_by_label('Include all matched')).to_be_hidden()
    expect(dialog.locator('.studio-specimen-proposal')).to_have_count(1)
    dialog.press('Escape')
    click(cards.last.get_by_role('button',name='Make a 3D plant cell question'))
    cell=page.get_by_role('dialog',name='Make a 3D plant cell question')
    expect(cell.locator('canvas')).to_be_visible()
    expect(cell.get_by_label('Structure to find')).to_have_value('')
    cell.get_by_label('Structure to find').select_option('Nucleus')
    click(cell.get_by_label('I checked the original'))
    click(cell.get_by_role('button',name='Add 1 question for review'))
    expect(cards).to_have_count(count+1)
    final=saved()
    assert final[:count]==questions
    assert final[-1]['type']=='plantcell' and final[-1]['targets']==['nucleus']
    assert final[-1]['sourceLabel']=='example.png' and final[-1]['sourcePage']==1
    assert final[-1]['worksheetImport'] and final[-1]['approved'] is False
    expect(page.locator('.worksheet-review-list > details > summary').last).to_contain_text('Page 1 · Needs review')
    assert engine(item=final[-1],preview=True)['scoredParts']==1
    page.close()
    print(f'{width}px independent 3D questions, teacher review, native scoring, undo and source isolation passed.')


if __name__=='__main__':
    with sync_playwright() as playwright:
        browser=getattr(playwright,os.environ.get('BROWSER','chromium')).launch()
        for w in [320,1180]:
            exercise(browser,w)
        browser.close()
