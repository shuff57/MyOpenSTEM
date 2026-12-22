"""Offline teacher review of selected empty cells using real Studio controls."""
from copy import deepcopy
import os

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions
from stemstudio_rounded_mass import import_table, php
from stemstudio_reviewed_tables import assess


def native(item):
    return php("""
        require_once 'includes/stemstudiotrial.php';
        $item=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
        $draft=stemStudioNormalizeDraft(['questions'=>[$item]]);
        $gate=stemStudioCheckDraft($DBH,$draft,true)[0]['error']??'';
        $draft['questions'][0]['approved']=true;
        $check=stemStudioCheckDraft($DBH,$draft,true,true)[0];
        $trial=stemStudioTrial($DBH,$item,
            ['qn1000'=>'H','qn1001'=>'0','qn1002'=>'1','qn1003'=>'Cl','qn1004'=>'35','qn1005'=>'18','qn1006'=>'7'],true);
        echo json_encode([$gate,$check,$trial['parts']],JSON_THROW_ON_ERROR);
    """,item)


def exercise(browser,width):
    source=dict(import_table(),approved=True,verified=True,answerVerified=True,
                answerSeal='old',answerCheck='old',sourceCheck={'version':1},verification='Old check')
    other=dict(type='table',points=1,prompt='Read.',
               table={'rows':[['Answer'],[{'answer':'0'}],[{'answer':'','grading':'written'}]]})
    questions=[source,other]
    page,saves,errors=load_questions(browser,width,questions)
    cards=page.locator('#studio-draft-questions > fieldset')
    card=cards.first
    sync=page.locator('#studio-sync')
    undo=page.locator('#studio-undo-draft')
    redo=page.locator('#studio-redo-draft')
    open_review=card.get_by_role('button',name='Review blank keys')
    modal=page.get_by_role('dialog',name='Review blank keys')
    all_cells=modal.get_by_role('checkbox',name='Select all eligible cells')
    eligible=modal.get_by_role('listitem').get_by_role('checkbox')
    apply=modal.get_by_role('button',name='Use written review')
    rounded=card.locator('details[data-rounded-mass]')
    estimates=rounded.get_by_role('button',name='Use rounded estimates')

    def click(control):
        if width<500:
            control.tap()
        else:
            control.focus()
            control.press('Space' if control.evaluate("el=>el.type==='checkbox'") else 'Enter')

    def saved():
        expect(sync).to_have_text('Saved',timeout=12000)
        assert not errors,errors
        assert saves[-1][1:]==[other]
        return saves[-1][0]

    expect(open_review).to_have_text('Review blank keys (4)')
    expect(cards.last.get_by_role('button',name='Review blank keys')).to_have_count(0)
    click(open_review)
    expect(modal).to_contain_text('Worksheet row 21, column 3')
    expect(modal).to_contain_text('Worksheet row 22, column 4')
    expect(eligible).to_have_count(4)
    expect(apply).to_be_disabled()
    assert modal.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    assert modal.evaluate("""el=>[...el.querySelectorAll('label,button')].every(item=>
        !item.getClientRects().length || item.getBoundingClientRect().height>=43)""")
    click(eligible.first)
    expect(all_cells).to_have_js_property('indeterminate',True)
    expect(modal.get_by_role('status')).to_have_text('1 of 4 selected · 1 of 7 shares in this change.')
    click(modal.get_by_role('button',name='Review rounded mass estimates'))
    expect(rounded.locator('summary')).to_be_focused()
    expect(estimates).to_be_enabled()
    expect(undo).to_be_disabled()
    click(open_review)
    expect(apply).to_be_disabled()
    click(all_cells)
    expect(apply).to_be_enabled()
    modal.press('Escape')
    expect(modal).not_to_be_visible()
    expect(undo).to_be_disabled()
    assert not saves

    # Enter a key instead. Merely selecting checkboxes never changes grading.
    click(open_review)
    click(all_cells)
    click(modal.get_by_role('button',name='Enter key, Worksheet row 22, column 4'))
    field=card.get_by_label('Answer, row 2, column 4',exact=True)
    expect(field).to_be_focused()
    expect(undo).to_be_disabled()
    field.fill('18')
    expect(open_review).to_have_text('Review blank keys (3)')
    expect(estimates).to_be_disabled()
    click(open_review)
    expect(modal.get_by_role('button',name='Review rounded mass estimates')).to_have_count(0)
    click(all_cells)
    click(eligible.last)
    click(apply)
    changed=saved()
    expected=deepcopy(source['table'])
    expected['rows'][2][3]['answer']='18'
    for c in (2,3):
        expected['rows'][1][c]['grading']='written'
    assert changed['table']==expected
    assert changed['prompt']==source['prompt'] and changed['points']==7
    assert not any(changed.get(k) for k in ('approved','verified','answerVerified','verification',
                                          'answerCheck','sourceCheck','answerSeal'))
    expect(card.get_by_label('Answer, row 2, column 3',exact=True)).to_be_focused()
    expect(card.get_by_label('I checked the source, response type and answer')).not_to_be_checked()
    expect(open_review).to_have_text('Review blank keys (1)')
    click(undo)
    reverted=saved()
    del expected['rows'][1][2]['grading']
    del expected['rows'][1][3]['grading']
    assert reverted['table']==expected
    click(redo)
    assert saved()==changed
    click(undo)
    assert saved()==reverted
    click(undo)
    assert saved()==dict(source,approved=False,verified=False,answerVerified=False,verification='')

    # Giving written credit to all missing responses must not turn proposed
    # rounding values into keys or lose a single already filled answer.
    click(open_review)
    click(all_cells)
    click(apply)
    converted=saved()
    expect(open_review).to_have_count(0)
    expect(rounded.locator('summary')).to_contain_text('unavailable')
    click(rounded.locator('summary'))
    expect(estimates).to_be_disabled()
    estimates.dispatch_event('click')
    expect(card.get_by_label('Teacher reference (optional), row 1, column 3',exact=True)).to_have_value('')
    preserved=deepcopy(source['table'])
    for row in preserved['rows'][1:3]:
        for c in (2,3):
            row[c]['grading']='written'
    assert converted['table']==preserved
    if width==1180:
        gate,check,parts=native(converted)
        assert 'approve' in gate and check['scoredParts']==3,check
        assert all(k not in check['html'] for k in ('roundedSuggestion','roundedSource','standard atomic weight'))
        assert [part['credit'] for part in parts]==[None,None,1,1,None,None,1]
        assert all(part['points']==1 for part in parts)

    questions[:]=deepcopy(saves[-1])
    page.reload()
    expect(open_review).to_have_count(0)
    expect(card.get_by_label('Teacher reference (optional), row 1, column 3',exact=True)).to_have_value('')
    expect(rounded.locator('summary')).to_contain_text('unavailable')
    click(card.get_by_label('I checked the source, response type and answer'))
    assert saved()['approved']
    assert not errors,errors
    page.close()
    print(width,'px · review, key entry, chemistry convention, Undo, reapproval and reload passed')


def conflicts(browser,width):
    rows=[['Name','A','B','C'],
          ['North',{'answer':'','accept':['retain']},{'answer':'','grading':'number','tolerance':'0.2'},
           {'answer':'  ','weight':3}],
          ['East',{'answer':'','options':['Dry','Wet']},{'answer':'0','grading':'number','tolerance':'0'},
           {'answer':'','label':'S'}],
          ['West',{'answer':'','grading':'text'},{'answer':'','grading':'written','weight':2},
           {'answer':'Water','options':['Water','Salt']}]]
    source=dict(type='table',points=5,prompt='Record results.',table={'rows':rows})
    page,saves,errors=load_questions(browser,width,[source])
    card=page.locator('#studio-draft-questions > fieldset').first
    modal=page.get_by_role('dialog',name='Review blank keys')
    launch=card.get_by_role('button',name='Review blank keys')
    select_all=modal.get_by_role('checkbox',name='Select all eligible cells')
    rows=modal.get_by_role('listitem')
    apply=modal.get_by_role('button',name='Use written review')
    sync=page.locator('#studio-sync')
    undo=page.locator('#studio-undo-draft')
    expect(launch).to_have_text('Review blank keys (6)')
    launch.click()
    expect(rows).to_have_count(6)
    for index in (0,1,3,5):
        expect(rows.nth(index).get_by_role('checkbox')).to_be_disabled()
    expect(modal).to_contain_text('Alternative answers')
    expect(modal).to_contain_text('Custom grading')
    expect(modal).to_contain_text('Dropdown choices')
    select_all.check()
    expect(modal.get_by_role('status')).to_contain_text('2 of 2 selected · 4 of 12 shares')
    # A delayed change to even a filled key must invalidate every selection.
    field=card.locator('[aria-label="Answer, row 2, column 3"]')
    field.evaluate("""input=>{
        input.value='17';
        input.dispatchEvent(new Event('input',{bubbles:true}));
    }""")
    expect(modal.get_by_role('status')).to_contain_text('Question changed')
    expect(apply).to_be_disabled()
    apply.dispatch_event('click')
    modal.get_by_role('button',name='Cancel').click()
    expect(sync).to_have_text('Saved')
    edited=deepcopy(source)
    edited['table']['rows'][2][2]['answer']='17'
    assert saves[-1]==[edited]
    launch.click()
    expect(select_all).not_to_be_checked()
    select_all.check()
    select_all.uncheck()
    expect(apply).to_be_disabled()
    select_all.check()
    apply.click()
    expect(sync).to_have_text('Saved')
    result=deepcopy(edited)
    for r,c in ((1,3),(2,3)):
        result['table']['rows'][r][c]['grading']='written'
    assert saves[-1]==[result]
    expect(launch).to_have_text('Review blank keys (4)')
    launch.click()
    expect(select_all).not_to_be_visible()
    expect(apply).not_to_be_visible()
    modal.get_by_role('button',name='Enter key, Row 1, column 2').click()
    expect(card.get_by_label('Answer, row 1, column 2',exact=True)).to_be_focused()
    expect(card.get_by_label('Also accept, comma separated, row 1, column 2')).to_have_value('retain')
    undo.click()
    expect(sync).to_have_text('Saved')
    assert saves[-1]==[edited]
    # Structural edits refresh the action and remove the previous handlers.
    card.get_by_role('button',name='Add row',exact=True).click()
    expect(launch).to_have_count(1)
    expect(launch).to_have_text('Review blank keys (10)')
    launch.click()
    expect(rows).to_have_count(10)
    apply.evaluate('el=>{window.oldBlankAction=el}')
    page.locator('#studio-undo-draft').dispatch_event('click')
    expect(modal).not_to_be_visible()
    page.evaluate('window.oldBlankAction.dispatchEvent(new Event("click"))')
    expect(launch).to_have_text('Review blank keys (6)')
    expect(sync).to_have_text('Saved')
    assert saves[-1]==[edited] and not errors,errors
    page.close()
    print(width,'px · custom rules, weighted selections, stale controls and row changes passed')


def convention(browser,width):
    source=import_table()
    page,saves,errors=load_questions(browser,width,[source])
    card=page.locator('#studio-draft-questions > fieldset').first
    launch=card.get_by_role('button',name='Review blank keys')
    modal=page.get_by_role('dialog',name='Review blank keys')
    rounded=card.locator('details[data-rounded-mass]')
    summary=rounded.locator('summary')
    launch.click()
    modal.get_by_role('listitem').first.get_by_role('checkbox').check()
    modal.get_by_role('button',name='Use written review').click()
    expect(summary).to_contain_text('unavailable')
    card.get_by_role('button',name='Back to table').click()
    card.get_by_role('button',name='Written response, row 1, column 3').click()
    card.get_by_label('Grade this answer as').select_option('')
    expect(summary).to_contain_text('4 answers')
    launch.click()
    modal.get_by_role('button',name='Review rounded mass estimates').click()
    rounded.get_by_role('button',name='Use rounded estimates').click()
    expect(launch).not_to_be_visible()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    converted=saves[-1][0]
    assert 'standard atomic weight' in converted['prompt']
    assert converted['table']['rows'][1][2]=={'answer':'1'}
    assert not errors,errors
    page.close()
    print(width,'px · returning to suggested grading restores unmodified rounding proposals')


def large(browser,width):
    source=dict(type='table',points=80,prompt='Explain each result.',
                table={'rows':[['A','B']]+[[{'answer':''},{'answer':''}] for _ in range(40)]})
    page,saves,errors=load_questions(browser,width,[source])
    modal=page.get_by_role('dialog',name='Review blank keys')
    launch=page.get_by_role('button',name='Review blank keys')
    launch.click()
    expect(modal.get_by_role('listitem')).to_have_count(80)
    all_cells=modal.get_by_role('checkbox',name='Select all eligible cells')
    all_cells.focus()
    all_cells.press('Space')
    all_cells.press('Tab')
    expect(modal.get_by_role('button',name='Use written review')).to_be_focused()
    last=modal.get_by_role('listitem').last.get_by_role('checkbox')
    last.uncheck()
    expect(modal.get_by_role('status')).to_contain_text('79 of 80 selected')
    assert modal.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    modal.get_by_role('button',name='Use written review').click()
    expect(page.get_by_label('Answer, row 40, column 2',exact=True)).to_be_focused()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    cells=[cell for row in saves[-1][0]['table']['rows'][1:] for cell in row]
    assert cells==[{'answer':'','grading':'written'}]*79+[{'answer':''}]
    page.locator('#studio-undo-draft').click()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1]==[source] and not errors,errors
    page.close()
    print(width,'px · 79 selected out of 80, last cell focus and one Undo passed')


def blocks(browser,width):
    # Two consecutive table questions can share the same header and example
    # without sharing a grading decision or their source row numbers.
    questions=[]
    for start in (1,8):
        table={'rows':[['Item','Response'],['Example','Given']]+
               [['Sample '+str(i),{'answer':''}] for i in range(start,start+7)],
               'sourceRows':{'first':start,'last':start+6,'examples':1}}
        questions.append(dict(type='table',points=7,worksheetImport=True,approved=True,
                              prompt='Describe each observation.',table=table))
    page,saves,errors=load_questions(browser,width,questions)
    cards=page.locator('#studio-draft-questions > fieldset')
    modal=page.get_by_role('dialog',name='Review blank keys')
    sync=page.locator('#studio-sync')
    for index in (1,0):
        cards.nth(index).get_by_role('button',name='Review blank keys (7)').click()
        expect(modal).to_contain_text('Worksheet row '+str(7*index+1)+', column 2')
        expect(modal).to_contain_text('Worksheet row '+str(7*index+7)+', column 2')
        modal.get_by_role('checkbox',name='Select all eligible cells').check()
        modal.get_by_role('button',name='Use written review').click()
        expect(sync).to_have_text('Saved')
        result=saves[-1][index]
        assert not result['approved']
        assert result['table']['rows'][1]==['Example','Given']
        assert all(row[1]=={'answer':'','grading':'written'} for row in result['table']['rows'][2:])
        if index:
            assert saves[-1][0]==dict(questions[0],approved=False)
            first=deepcopy(saves[-1])
            gate,check,parts=native(result)
            assert 'approve' in gate and check['scoredParts']==0
            assert parts==[{'credit':None,'points':1}]*7
        else:
            assert saves[-1][1]==first[1]
    for expected in (first,[dict(q,approved=False) for q in questions]):
        page.locator('#studio-undo-draft').click()
        expect(sync).to_have_text('Saved')
        assert saves[-1]==expected
    assert not errors,errors
    page.close()
    print(width,'px · 14 blank keys in two blocks, independent source rows and approvals passed')


def placeholders(browser,width,question=None,*,original_written=0):
    if question is None:
        rows=[['Trial','Reading','Unresolved','Category']]
        for i,marker in enumerate(['?','unknown','review','___','undetermined','unresolved','[blank]','null']):
            rows.append([str(i+1),{'answer':str(i)},{'answer':marker},{'answer':'unknown','grading':'text'}])
        question=dict(type='table',points=24,worksheetImport=True,approved=True,verified=True,
                      prompt='Complete each trial.',table={'rows':rows})
    page,saves,errors=load_questions(browser,width,[deepcopy(question)])
    page.get_by_role('button',name='Review unresolved keys (8)').click()
    modal=page.get_by_role('dialog',name='Review unresolved keys')
    expect(modal.get_by_role('listitem')).to_have_count(8)
    modal.get_by_role('checkbox',name='Select all eligible cells').check()
    modal.get_by_role('button',name='Use written review').click()
    expect(page.locator('#studio-sync')).to_have_text('Saved',timeout=30000)
    result=saves[-1][0]
    assert not errors and not result.get('approved') and not result.get('verified')
    original=question['table']['rows']
    for i,row in enumerate(result['table']['rows']):
        for j,cell in enumerate(row):
            if isinstance(cell,dict) and cell.get('grading')=='written':
                assert cell==dict(original[i][j],grading='written')
            else:
                assert cell==original[i][j]
    assert assess([result])==dict(cards=1,automatic=16-original_written,written=8+original_written,points=24,held=1)
    page.locator('#studio-undo-draft').click()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]['table']==question['table']
    assert not saves[-1][0].get('approved') and not saves[-1][0].get('verified')
    page.close()
    print(width,'px · eight unresolved markers reviewed, 16 other cells retained, approval held and undo restored')


def repeated_columns(browser,width):
    # The same four headings appear twice on a single printed row. Each
    # station has its own measurements and needs a distinct grading decision.
    rows=[['Station','Wind','Cover','Total']*2]
    for i in range(4):
        rows.append([f'Bay {i+1}',{'answer':str(i+1)},{'answer':'clear'},{'answer':'?'},
                     f'Peak {i+1}',{'answer':str(i+5)},{'answer':'cloudy'},{'answer':'?','weight':2}])
    source=dict(type='table',points=24,worksheetImport=True,approved=True,
                prompt='Complete the station records.',table={'rows':rows,
                'sourceRows':{'first':31,'last':34,'examples':0}})
    # A partial repetition cannot establish separate groups. Show every
    # given with its position, even if the two headings are identical.
    mixed=dict(source,points=2,table={'rows':[['Site','Time','Site','Distance'],
                                             ['Pier',{'answer':'?'},'Park',{'answer':'?'}]]})
    page,saves,errors=load_questions(browser,width,[source,mixed])
    cards=page.locator('#studio-draft-questions > fieldset')
    dialog=page.get_by_role('dialog',name='Review unresolved keys')
    launch=cards.first.get_by_role('button',name='Review unresolved keys')
    entries=dialog.get_by_role('listitem')
    review=cards.first.locator('.studio-cell-review')
    sync=page.locator('#studio-sync')
    launch.click()
    expect(entries).to_have_count(8)
    for i in range(4):
        for side,(own,other) in enumerate([('Bay','Peak'),('Peak','Bay')]):
            text=entries.nth(2*i+side).inner_text()
            assert f'Worksheet row {31+i}, column {4+4*side}' in text
            assert f'{own} {i+1}' in text and other not in text
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    entries.nth(1).get_by_role('button').click()
    expect(review).to_contain_text('Total (column 8)')
    expect(review).to_contain_text('Peak 1')
    expect(review).not_to_contain_text('Bay 1')
    right=review.get_by_label('Answer, row 1, column 8',exact=True)
    expect(right).to_be_focused()
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    right.fill('13')
    expect(sync).to_have_text('Saved')
    expected=deepcopy(rows)
    expected[1][7]['answer']='13'
    assert saves[-1][0]['table']['rows']==expected and not saves[-1][0]['approved']
    launch.click()
    dialog.get_by_role('checkbox',name='Select all eligible cells').check()
    expect(dialog.get_by_role('status')).to_contain_text('10 of 28 shares')
    dialog.get_by_role('button',name='Use written review').click()
    expect(sync).to_have_text('Saved')
    expect(review).to_contain_text('Total (column 4)')
    expect(review).to_contain_text('Bay 1')
    expect(review).not_to_contain_text('Peak 1')
    for row in expected[1:]:
        for c in (3,7):
            if row[c]['answer']=='?': row[c]['grading']='written'
    delivered=saves[-1][0]
    assert delivered['table']['rows']==expected and saves[-1][1]==dict(mixed,approved=False)
    assert assess([delivered])==dict(cards=1,automatic=17,written=7,points=24,held=1)
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    for _ in range(2):
        page.locator('#studio-undo-draft').click()
        expect(sync).to_have_text('Saved')
    assert saves[-1]==[dict(source,approved=False),dict(mixed,approved=False)]
    cards.last.get_by_role('button',name='Review unresolved keys').click()
    expect(entries.last).to_contain_text('Site (column 1) = Pier')
    expect(entries.last).to_contain_text('Site (column 3) = Park')
    entries.last.get_by_role('button').click()
    expect(cards.last.locator('.studio-cell-review')).to_contain_text('Distance (column 4)')
    assert not errors,errors
    page.close()
    print(width,'px · repeated table groups, column coordinates, one manual key, seven written responses and Undo passed')


if __name__=='__main__':
    expect.set_options(timeout=8000)
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            repeated_columns(browser,width)
            placeholders(browser,width)
            exercise(browser,width)
            conflicts(browser,width)
            convention(browser,width)
            large(browser,width)
            blocks(browser,width)
        browser.close()
