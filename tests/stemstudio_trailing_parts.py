"""Separate a worksheet follow-up with the actual Studio controls and grader.

Offline, using the local PHP_BIN and Chromium, Firefox or WebKit via BROWSER.
"""
import os

from playwright.sync_api import expect, sync_playwright
from stemstudio_label_handoff import engine
from stemstudio_manual_parts import recovered
from stemstudio_plot_copy import load_questions
from stemstudio_prism_grading_browser import php
from stemstudio_sketch_conversion import STROKE


def exercise(browser, width):
    blank = 'Width: ___\ncm'
    follow = 'Sketch both lengths\nusing values from\nquestion 8.'
    first = dict(type='number',points=.49,prompt='Height in cm',number='7',pin=dict(x=35,y=40))
    last = dict(type='essay',points=.51,prompt=blank+'\n'+follow,referenceKey='Private width key')
    layout = dict(owner=0,figureBox=[15,15,900,900],
                  fields=[dict(kind='value',box=[200,200,320,270]),dict(kind='written',box=[])])
    item = dict(type='multipart',points=1,worksheetImport=True,sourcePage=2,title='Page 2 · 8',
                sourceLabel='Measuring · Page 2',sourceWarning='Check the scale.',parts=[first,last],
                prompt='A rectangle has height 7 cm and width 3 cm.',referenceKey='Private combined key',
                diagram=dict(id='ruler-reading',alt='A printed ruler.',allowPartialPins=True),responseLayout=layout)
    page, saves, errors = load_questions(browser,width,[item])
    card = page.locator('#studio-draft-questions > fieldset')
    parts = card.locator('.studio-parts > fieldset')
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')
    approval = card.get_by_label('I checked the source, response type and answer')
    toggle = card.get_by_role('button',name='Separate a follow-up in Part 2')
    group = card.get_by_role('group',name='Separate a follow-up')
    start = group.get_by_label('First line of the follow-up')
    owner = group.get_by_label('Keep the existing part key with')
    apply = group.get_by_role('button',name='Separate responses')

    def activate(button):
        button.tap() if width<500 else button.press('Space')

    def choose(key):
        activate(toggle)
        expect(start).to_be_focused()
        expect(apply).to_be_disabled()
        start.select_option('line2')
        expect(apply).to_be_disabled()
        expect(group).to_contain_text('Part 2 · 0.26 points')
        expect(group).to_contain_text('Part 3 · 0.25 points')
        assert 'Private' not in group.inner_text()
        owner.select_option(key)
        expect(apply).to_be_enabled()
        expect(group).to_contain_text('Question total · 1 point')
        assert group.evaluate('el=>el.scrollWidth<=el.clientWidth+1')

    expect(parts).to_have_count(2)
    expect(approval).to_be_disabled()
    choose('original')
    start.select_option('line1')
    expect(owner).to_have_value('')
    expect(apply).to_be_disabled()
    if width<500:
        group.get_by_role('button',name='Cancel').tap()
    else:
        apply.press('Escape')
    expect(toggle).to_be_focused()
    expect(undo).to_be_disabled()
    assert not saves
    choose('follow')
    stale = apply.element_handle()
    activate(apply)
    expect(parts).to_have_count(3)
    expect(sync).to_have_text('Saved')
    assert [p['referenceKey'] for p in saves[-1][0]['parts'][1:]]==['',last['referenceKey']]
    activate(undo)
    expect(sync).to_have_text('Saved')
    assert saves[-1]==[item]
    stale.evaluate('el=>el.click()')
    expect(parts).to_have_count(2)
    choose('original')
    activate(apply)
    expect(parts.last.locator('[data-review-field=prompt]')).to_be_focused()
    expect(approval).to_be_disabled()
    expect(sync).to_have_text('Saved')
    changed = saves[-1][0]
    assert changed['parts']==[first,dict(last,prompt=blank,points=.26),
        dict(type='essay',prompt=follow,referenceKey='',points=.25)]
    for name in ('referenceKey','sourceLabel','sourcePage','sourceWarning','diagram','points','prompt'):
        assert changed[name]==item[name],name
    assert changed['responseLayout']==dict(layout,fields=layout['fields']+[dict(kind='written',box=[])])
    assert changed['sourcePointsReview'] and not changed.get('verified') and not changed.get('approved')
    assert not errors, errors
    page.close()

    reopened = recovered(changed)
    assert reopened['parts']==changed['parts'] and reopened['responseLayout']==changed['responseLayout']
    assert php("""
        $draft['approved']=true;
        try { stemStudioCompileQuestion($draft,true); echo 'false'; }
        catch (InvalidArgumentException $e) { echo json_encode(str_contains($e->getMessage(),'reference')); }
    """,reopened)
    page,saves,errors = load_questions(browser,width,[reopened])
    card = page.locator('#studio-draft-questions > fieldset')
    parts = card.locator('.studio-parts > fieldset')
    sync = page.locator('#studio-sync')
    approval = card.get_by_label('I checked the source, response type and answer')
    expect(approval).to_be_disabled()
    expect(card.get_by_text('Part 3 refers to this question’s own printed number')).to_be_visible()
    expect(card.get_by_text('Check the related student prompt')).not_to_be_visible()
    expect(card.get_by_text('Check the other parts')).to_be_visible()
    activate(card.get_by_role('button',name='Select reference in prompt'))
    prompt = parts.last.locator('[data-review-field=prompt]')
    expect(prompt).to_be_focused()
    prompt.fill('Sketch both lengths using the height and width you recorded.')
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    expect(sync).to_have_text('Saved')
    assert engine(saves[-1][0])=={'needsReview':True}
    sketch = parts.last.locator('.studio-sketch-options')
    if not sketch.locator('select').is_visible():
        sketch.locator('summary').click()
    sketch.locator('select').select_option('freehand')
    approval.check()
    expect(sync).to_have_text('Saved')
    ready = recovered(saves[-1][0])
    assert ready['approved'] and not ready.get('verified') and ready['parts'][2]['sketch']=={'mode':'freehand'}
    assert ready['parts'][:2]==changed['parts'][:2]
    assert ready['diagram']==item['diagram'] and ready['responseLayout']==changed['responseLayout']
    student = engine(ready)
    assert 'Private' not in str(student)
    assert 'data-studio-sketch="freehand"' in student['html']
    for n in ('7','6'):
        result = engine(ready,responses=dict(qn1000=n,qn1001='3',qn1002=STROKE))
        assert list(map(float,result['raw']))==[int(n=='7'),-2,-2]
        assert list(map(float,result['scores']))==[.49 if n=='7' else 0,0,0]
    assert not errors,errors
    page.close()
    print(width,'px follow-up repair, holds, Undo, reopened coordinates, teacher sketch and native scoring passed')


def stale(browser):
    before = dict(type='multipart',worksheetImport=True,points=2,prompt='Read the scale.',
                  parts=[dict(type='essay',prompt='Distance: ___',points=1),
                         dict(type='essay',prompt='Time: ___\nExplain the slope.',points=1)],
                  answerVerified=True,sourceCheck=dict(version=1),answerSeal='Old',verification='Previous check')
    page,saves,errors = load_questions(browser,1180,[before])
    card = page.locator('#studio-draft-questions > fieldset')
    toggle = card.get_by_role('button',name='Separate a follow-up in Part 2')
    group = card.get_by_role('group',name='Separate a follow-up')
    line = group.get_by_label('First line of the follow-up')
    apply = group.get_by_role('button',name='Separate responses')
    toggle.click()
    expect(group.get_by_role('combobox')).to_have_count(1)
    line.select_option('line1')
    stale = apply.element_handle()
    card.locator('[data-review-field=prompt]').first.fill('Read the horizontal scale.')
    expect(group).to_have_count(0)
    stale.evaluate('el=>el.click()')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]['parts']==before['parts']
    toggle.click()
    line.select_option('line1')
    apply.click()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    updated = saves[-1][0]
    assert len(updated['parts'])==3 and not updated.get('answerVerified')
    assert not set(updated).intersection(('answerSeal','sourceCheck','verification'))
    assert not errors, errors
    page.close()


if __name__=='__main__':
    expect.set_options(timeout=10000)
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
        stale(browser)
        browser.close()
