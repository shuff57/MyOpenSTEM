"""Local credit editing, review, native preview and normalized draft reload.

PHP_BIN=php BROWSER=chromium python3 tests/stemstudio_credits_browser.py
"""
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_label_context import verify
from stemstudio_plot_copy import load_questions
from stemstudio_prism_grading_browser import php


def question(count):
    parts=[]
    for index in range(count):
        points=(100//count + int(index<100%count))/100
        if count==3:
            points=[.07,.21,.72][index]
        if count in (3,7) and index==0:
            part=dict(type='number',prompt='Double six.',number='12',tolerance='0')
        elif count in (3,7) and index==1:
            part=dict(type='choices',prompt='Choose the even number.',correct='2',wrong1='3',wrong2='5')
        elif count in (7,12) and index%2:
            part=dict(type='essay',prompt=f'Explain step {index+1}.',referenceKey='PRIVATE')
        else:
            part=dict(type='string',prompt=f'Label {chr(65+index)} ___',blankanswer='PRIVATE')
        parts.append(dict(part,points=points))
    q=dict(type='multipart',points=1,parts=parts,approved=True,worksheetImport=True,
           prompt='Complete each part.',sourcePage=1)
    if count==26:
        q['diagram']=dict(id='cell-diagram',alt='Cell drawing')
    return q


def legacy(browser,width):
    amounts=['+.25',' .25 ','.50']
    old=dict(question(3),points='+1',parts=[dict(type='number',prompt=f'Double {i}.',number=str(2*i),points=n)
        for i,n in enumerate(amounts)])
    invalid=dict(question(3),approved=True,verified=True,answerVerified=True)
    invalid['parts'][0]['points']=.57
    page,saves,errors=load_questions(browser,width,[old,invalid,dict(old,bestOf=0)])
    cards=page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(3)
    expect(cards.first.get_by_label('I checked the source')).to_be_checked()
    assert cards.first.locator('[data-review-field=points]').evaluate_all('els=>els.map(e=>e.valueAsNumber)')==[1,.25,.25,.5]
    cards.first.get_by_role('button',name='Balance part points').click()
    dialog=page.get_by_role('dialog',name='Balance part points')
    expect(dialog.get_by_role('status')).to_have_text('1 point assigned. 1 to split across 3 parts.')
    expect(dialog.get_by_role('button',name='Apply')).to_be_disabled()
    dialog.get_by_role('button',name='Cancel').click()
    expect(cards.nth(1).get_by_label('I checked the source')).to_be_disabled()
    expect(cards.nth(1).get_by_label('I checked the source')).not_to_be_checked()
    expect(cards.last.get_by_label('I checked the source')).to_be_disabled()
    assert not saves
    cards.last.get_by_role('button',name='Review points').click()
    rule=cards.last.get_by_label('Full credit for')
    expect(rule).to_be_focused()
    rule.select_option('all')
    expect(cards.last.get_by_label('I checked the source')).to_be_enabled()
    expect(cards.last.get_by_label('I checked the source')).not_to_be_checked()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    saved=saves[-1]
    assert saved[0]==old and not saved[1]['approved'] and 'bestOf' not in saved[2]
    assert not errors,errors
    page.close()


def exercise(browser,width):
    source=dict(type='number',points=2,worksheetImport=True,prompt='Find four plus five.',number='9',
                sourcePointsReview=True,verified=True,sourceCheck={'version':1},approved=False,
                sourceWarning='Check the printed points and each part’s share against the worksheet. The assigned values need your review.')
    original=[question(n) for n in (3,7,12,26)]+[source]
    page,saves,errors=load_questions(browser,width,original,preview=lambda q:{'check':verify([dict(q,approved=True)])[0]})

    def api(route):
        req=route.request
        action=parse_qs(urlsplit(req.url).query)['action'][0]
        if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
        if action=='check':
            return route.fulfill(json={'checks':verify(req.post_data_json['draft']['questions'])})
        if action=='autosave':
            body=req.post_data_json
            assert len(saves)==body['revision']
            saved=php('echo json_encode(stemStudioNormalizeDraft($draft));',body['draft'])
            saves.append(saved)
            return route.fulfill(json={'revision':len(saves)})
        if action=='load' and saves:
            return route.fulfill(json={'draft':{'document':saves[-1],'revision':len(saves)},
                'worksheet':{'document':None,'revision':0},'courseBooks':[],'coursePdfs':[],
                'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                                                    'hints':'none','rubric':'','hintNotes':''}}})
        route.fallback()

    page.route('**/course/stemstudio-api.php*',api)
    cards=page.locator('#studio-draft-questions > fieldset')
    live=page.locator('#studio-live')
    preview=page.locator('#studio-preview article')
    panel=page.locator('#studio-worksheet-review')
    rows=panel.locator('.worksheet-review-list > details')
    sync=page.locator('#studio-sync')
    first=cards.first
    approval=first.get_by_label('I checked the source')
    fields=first.locator('.studio-parts [data-review-field=points]')
    total=first.locator('[data-review-field=points]').first
    balance=first.get_by_role('button',name='Balance part points',exact=True)
    first_row=rows.first
    dialog=page.get_by_role('dialog',name='Balance part points')
    check=page.locator('#studio-check')
    publish=page.locator('#studio-publish')
    values=lambda: fields.evaluate_all('els=>els.map(el=>el.valueAsNumber)')
    expect(cards).to_have_count(5)
    expect(approval).to_be_checked()
    expect(cards.last.locator('.studio-review-badge')).to_have_text('Needs review')
    expect(cards.last.get_by_label('I checked the source')).to_be_visible()
    expect(page.locator('#studio-review-count')).to_contain_text('1 question needs review')
    expect(live).to_contain_text('Part 2 · 0.21 points')
    expect(live).not_to_contain_text('PRIVATE')
    for i,(n,last) in enumerate([(3,'0.72'),(7,'0.14'),(12,'0.08'),(26,'0.03')]):
        nav=cards.nth(i).get_by_role('group',name='Go to a part')
        expect(nav.get_by_role('button').filter(has_text=' pts')).to_have_count(n)
        expect(nav).to_contain_text(last+' pts')
    panel.locator(':scope > summary').click()
    rows.last.locator('summary').click()
    rows.last.get_by_role('button',name='Question 5 · Check printed points').click()
    expect(cards.last.locator('[data-review-field=points]')).to_be_focused()
    cards.last.get_by_label('I checked the source').check()
    expect(cards.last).to_contain_text('Teacher reviewed the printed points.')
    expect(sync).to_have_text('Saved')
    assert saves[-1]['questions'][-1]['approved'] is True

    fields.first.fill('.57')
    expect(approval).to_be_disabled()
    expect(approval).not_to_be_checked()
    expect(first).to_contain_text('1.5 of 1 points assigned.')
    expect(live).to_contain_text('1.5 of 1 points assigned.')
    first_row.locator('summary').click()
    expect(first_row.get_by_role('button',name='Go to approval')).to_have_count(0)
    first_row.get_by_role('button',name='Question 1 · Balance part points').click()
    expect(balance).to_be_focused()
    expect(sync).to_have_text('Saved')
    saved=saves[-1]['questions'][0]
    assert saved['approved'] is False and [p['points'] for p in saved['parts']]==[.57,.21,.72]
    page.reload()
    expect(approval).to_be_disabled()
    expect(first.locator('.studio-review-badge')).to_have_text('Needs review')
    check.click()
    expect(preview.first).to_contain_text('1.5 of 1 points assigned.')
    expect(publish).to_be_disabled()
    fields.nth(1).fill('.333')
    expect(fields.nth(1)).to_have_attribute('aria-invalid','true')
    expect(live).to_contain_text('Part 2 needs positive points')
    first.get_by_role('button',name='Review points',exact=True).click()
    expect(fields.nth(1)).to_be_focused()
    panel.locator(':scope > summary').click()
    first_row.locator('summary').click()
    first_row.get_by_role('button',name='Question 1 · Part 2 · Fix part points').click()
    expect(fields.nth(1)).to_be_focused()
    total.fill('0.5')
    expect(balance).to_be_disabled()
    expect(approval).to_be_disabled()
    first_row.get_by_role('button',name='Question 1 · Fix question points').click()
    expect(total).to_be_focused()
    total.fill('1')
    balance.click()
    dialog.get_by_label('Points for Part 1',exact=True).fill('.19')
    dialog.get_by_role('button',name='Split rest').click()
    expect(dialog.get_by_role('button',name='Apply')).to_be_enabled()
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    dialog.get_by_role('button',name='Apply').click()
    assert values()==[.19,.41,.40]
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    page.locator('#studio-undo-draft').click()
    expect(approval).to_be_disabled()
    assert values()==[.57,.333,.72]
    page.locator('#studio-redo-draft').click()
    assert values()==[.19,.41,.40]
    expect(approval).to_be_enabled()
    approval.check()
    expect(sync).to_have_text('Saved')
    page.reload()
    expect(approval).to_be_checked()
    assert values()==[.19,.41,.40]
    expect(page.locator('#studio-review-count')).to_contain_text('0 questions need review')
    check.click()
    expect(publish).to_be_enabled()
    for i,text in enumerate(['Part 2 · 0.41 points','Parts 3–7 · 0.14 points each',
                             'Parts 5–12 · 0.08 points each','Parts 23–26 · 0.03 points each']):
        expect(preview.nth(i)).to_contain_text(text)
    assert 'PRIVATE' not in panel.text_content()
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not errors,errors
    page.close()
    print(width,'px mixed points, source review, repair, Undo, saved reload and native preview passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.getenv('BROWSER','chromium')).launch()
        for width in (320,1180):
            legacy(browser,width)
            exercise(browser,width)
        browser.close()
