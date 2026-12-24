"""Offline table approval, outline navigation, Undo and reload."""
from copy import deepcopy
import os
import re

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions
from stemstudio_rounded_mass import php


def native(item):
    return php("""
        $q=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
        $draft=stemStudioNormalizeDraft(['questions'=>[$q]]);
        $check=stemStudioCheckDraft($DBH,$draft,true)[0];
        echo json_encode([!empty($draft['questions'][0]['approved']),$check['scoredParts']??null]);
    """, item)


def exercise(browser,width):
    source=dict(type='table',points=8,worksheetImport=True,prompt='Enter each result.',
                approved=True,verified=True,answerVerified=True,verification='Earlier check',
                answerCheck='fields',answerSeal='old',sourceCheck={'version':1},
                table={'rows':[['Site','Reading'],['A',{'answer':'?','weight':2}],['B',{'answer':''}],
                               ['C',{'answer':'unknown','grading':'text'}],
                               ['D',{'answer':'?','options':['?','lower']}],
                               ['E',{'answer':'0'}],['F',{'answer':'','grading':'written'}]]})
    second=dict(type='table',points=1,worksheetImport=True,prompt='Enter the sample.',
                approved=True,table={'rows':[['Name'],[{'answer':'?','grading':'text'}]]})
    questions=[source,second]
    page,saves,errors=load_questions(browser,width,questions)
    cards=page.locator('#studio-draft-questions > fieldset')
    card=cards.first
    approval=card.get_by_label('I checked the source, response type and answer',exact=True)
    badge=card.locator('.studio-review-badge')
    panel=page.locator('#studio-worksheet-review')
    row=panel.locator('.worksheet-review-list > details').first
    jump=row.get_by_role('button',name=re.compile('Go to approval'))
    sync=page.locator('#studio-sync')
    counter=page.locator('#studio-review-count')
    grade=card.get_by_label('Grade this answer as')

    def open_outline():
        panel.locator(':scope > summary').click()
        row.locator(':scope > summary').click()
        expect(row.get_by_role('button',name=re.compile('Review question'))).to_have_count(1)

    def held():
        expect(approval).to_be_disabled()
        expect(approval).not_to_be_checked()
        expect(badge).to_have_text('Needs review')
        expect(counter).to_contain_text('1 question needs review')
        expect(row.locator('summary')).to_contain_text('Needs review')
        expect(jump).to_have_count(0)

    def save():
        expect(sync).to_have_text('Saved',timeout=15000)
        assert not errors,errors
        assert saves[-1][1]==second
        return saves[-1][0]

    open_outline()
    held()
    expect(cards.last.locator('.studio-review-badge')).to_have_text('Teacher approved')
    expect(card).to_contain_text('No answer key in row 1, column 2; row 2, column 2.')
    expect(row.get_by_role('button',name=re.compile('Check suggested key'))).to_have_count(1)
    expect(row.get_by_role('button',name=re.compile('Add key'))).to_have_count(1)
    assert not saves
    # Even a synthetic checkbox event cannot mark an incomplete table ready.
    approval.evaluate("el=>{el.checked=true;el.dispatchEvent(new Event('change',{bubbles:true}))}")
    held()
    page.locator('#studio-filter-review').click()
    expect(card).to_be_visible()
    expect(cards.last).to_be_hidden()
    page.locator('#studio-filter-review').click()
    first=card.get_by_label('Answer, row 1, column 2',exact=True)
    first.fill('0')
    held()
    expect(card).to_contain_text('No answer key in row 2, column 2.')
    pending=save()
    assert native(pending)==[False,None]
    assert not any(pending.get(k) for k in ('approved','verified','answerVerified','verification',
                                             'sourceCheck','answerCheck','answerSeal'))
    row.get_by_role('button',name=re.compile('Add key')).click()
    expect(card.get_by_label('Answer, row 2, column 2',exact=True)).to_be_focused()
    grade.select_option('written')
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    expect(jump).to_have_count(1)
    jump.click()
    expect(approval).to_be_focused()
    approval.check()
    expect(badge).to_have_text('Teacher approved')
    expect(row.locator('summary')).to_contain_text('Teacher approved')
    expect(counter).to_contain_text('0 questions need review')
    complete=save()
    assert complete['approved'] and native(complete)==[True,4]
    assert complete['table']['rows'][1][1]=={'answer':'0','weight':2}
    assert complete['table']['rows'][2][1]=={'answer':'','grading':'written'}
    assert complete['table']['rows'][3:]==source['table']['rows'][3:]
    assert complete['points']==source['points']

    questions[:]=deepcopy(saves[-1])
    page.reload(timeout=30000)
    expect(approval).to_be_checked()
    open_outline()
    first.fill('[]')
    held()
    assert native(save())==[False,None]
    page.locator('#studio-undo-draft').click()
    expect(approval).to_be_checked()
    assert save()==complete
    page.locator('#studio-redo-draft').click()
    held()
    expect(card.get_by_role('button',name='Review unresolved keys (1)')).to_have_count(1)
    card.get_by_role('button',name='Edit grading, row 1, column 2',exact=True).click()
    grade.select_option('text')
    expect(approval).to_be_enabled()
    approval.check()
    assert native(save())==[True,4]
    grade.select_option('')
    held()
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not errors,errors
    page.close()

    # Clearing one hold must not enable approval while another is active.
    linked=dict(second,prompt='Use your answer from question 1.',table={'rows':[['Name'],[{'answer':'?'}]]})
    page,saves,errors=load_questions(browser,width,[linked])
    card=page.locator('#studio-draft-questions > fieldset').first
    approval=card.get_by_label('I checked the source, response type and answer',exact=True)
    expect(approval).to_be_disabled()
    card.get_by_label('Answer, row 1, column 1',exact=True).fill('maple')
    expect(approval).to_be_disabled()
    card.get_by_label('Prompt',exact=True).fill('Name a tree.')
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    assert not errors,errors
    page.close()
    print(width,'px · stale and forced approval, status, key entry, manual and text choices, scoring, reload and Undo passed')


if __name__=='__main__':
    expect.set_options(timeout=10000)
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
        browser.close()
