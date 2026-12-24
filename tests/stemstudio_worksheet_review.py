"""Inspect the real teacher page against an offline worksheet fixture.

Run with PHP_BIN=php python3 tests/stemstudio_worksheet_review.py.
"""
import os
from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import ROOT, load_questions


def run(browser,width):
    mixed=dict(type='multipart',worksheetImport=True,approved=True,points=3,prompt='',sourcePage=3,
        title='SECRET title',parts=[
            dict(type='number',prompt='First measurement',number='0',points=1),
            dict(type='string',prompt='',blankanswer='',points=1),
            dict(type='essay',prompt='Explain',rubric='SECRET rubric',points=1)])
    table=dict(type='table',worksheetImport=True,approved=True,points=3,prompt='Complete the table.',
        table={'rows':[['Item','A','B'],['North',{'answer':'0'},{'answer':'SECRET'}],
                       ['South','Given',{'answer':''}]]})
    essay=dict(type='essay',worksheetImport=True,prompt='SECRET prompt',referenceKey='SECRET key',
        sourceWarning='Missing figure. Crop from worksheet before assigning. SECRET warning',points=1)
    drawing=dict(type='number',worksheetImport=True,verified=True,points=1,number='0',prompt='Find x',
        diagram={'id':'native-wave','alt':'SECRET description'})
    # A library drawing can have an editor on a verSHion-enabled host.
    # Use an actual source-only upload ID for the non-editable fixture.
    image='studio-'+'b'*64
    static=dict(drawing,diagram={'id':image,'alt':''})
    local=dict(type='number',prompt='New',points=1,number='2')
    originals=[local,mixed,table,essay,drawing,static]
    source='ExampleWorksheetWithALongFileName'*3+'.pdf'
    page,saves,errors=load_questions(browser,width,originals,source_label=source,assets={
        '/assessment/qimages/'+image+'.png':ROOT/'img/studio/cell-diagram.png'})
    expect(page.locator('#studio-draft-source-note')).to_have_text(source)
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    panel=page.locator('#studio-worksheet-review')
    titles=panel.locator('.worksheet-review-list > details > summary')
    cards=page.locator('#studio-draft-questions > fieldset')
    rows=panel.locator('.worksheet-review-list > details')
    summary=panel.locator(':scope > summary')
    picker=panel.get_by_role('combobox')
    bar=page.locator('#studio-worksheet-navigation')
    back=bar.get_by_role('button',name='Back to list')
    next_issue=bar.get_by_role('button',name='Next issue')
    sync=page.locator('#studio-sync')
    undo=page.locator('#studio-undo-draft')
    def click(control):
        control.tap() if width<500 else control.click()
    def press(control):
        control.focus()
        control.press('Enter')
    def action(text):
        return panel.get_by_role('button',name=text,exact=True)
    def layout():
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')
        assert panel.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        assert panel.evaluate('''el=>[...el.querySelectorAll('summary,select,button')].every(b=>
            !b.getClientRects().length || (b.getBoundingClientRect().height>=43 &&
            b.getBoundingClientRect().right<=innerWidth+1))''')
        assert 'SECRET' not in panel.evaluate('el=>el.outerHTML')
        assert 'SECRET' not in bar.evaluate('el=>el.outerHTML')
        assert not errors,errors
    expect(panel).to_be_visible()
    expect(summary).to_contain_text('5 questions')
    expect(summary).to_contain_text('2 missing keys')
    expect(summary).to_contain_text('1 prompt to check')
    expect(summary).to_contain_text('1 figure to check')
    expect(rows).to_have_count(5)
    press(summary)
    expect(titles.nth(0)).to_contain_text('Question 2 · Page 3 · Teacher approved')
    expect(titles.nth(0)).to_contain_text('2 automatic · 1 manual')
    expect(titles.nth(3)).to_contain_text('Editable drawing')
    expect(titles.nth(4)).to_contain_text('Static image')
    for i in range(5):
        click(titles.nth(i))
    layout()
    # Reveal an approved card hidden by the draft's existing review filter.
    click(page.locator('#studio-filter-review'))
    expect(cards.nth(1)).to_be_hidden()
    press(action('Question 2 · Part 2 · Add prompt'))
    prompt=cards.nth(1).locator('.studio-parts > fieldset').nth(1).locator('[data-review-field=prompt]')
    expect(prompt).to_be_focused()
    expect(cards.nth(1)).to_be_visible()
    expect(page.locator('#studio-filter-review')).to_have_attribute('aria-pressed','false')
    expect(bar).to_contain_text('Part 2')
    press(next_issue)
    key=cards.nth(1).get_by_label('Correct text',exact=True)
    expect(key).to_be_focused()
    click(back)
    expect(titles.nth(0)).to_be_focused()
    click(action('Question 2 · Part 3 · Manual · Rubric'))
    expect(cards.nth(1).get_by_label('Part rubric')).to_be_focused()
    click(back)
    click(action('Question 4 · Add figure'))
    expect(cards.nth(3).get_by_role('button',name='Insert figure',exact=True)).to_be_focused()
    click(back)
    click(action('Question 5 · Editable drawing'))
    expect(cards.nth(4).get_by_text('Edit illustration',exact=True)).to_be_focused()
    click(back)
    click(action('Question 6 · Add image description'))
    expect(cards.nth(5).get_by_label('Image description for students')).to_be_focused()
    click(back)
    picker.select_option('key')
    expect(panel.locator('.worksheet-review-list > details:not([hidden])')).to_have_count(2)
    press(action('Question 3 · Row 2, column 3 · Add key'))
    answer=cards.nth(2).get_by_label('Answer, row 2, column 3',exact=True)
    expect(answer).to_be_focused()
    expect(cards.nth(2).locator('.studio-cell-review')).to_be_visible()
    click(back)
    press(action('Question 3 · Row 1, column 2 · Automatic (estimated)'))
    expect(cards.nth(2).get_by_label('Answer, row 1, column 2',exact=True)).to_be_focused()
    expect(undo).to_be_disabled()
    assert not saves,saves
    click(back)
    layout()
    press(action('Question 3 · Row 2, column 3 · Add key'))
    answer.fill('5')
    expect(answer).to_be_focused()
    expect(summary).to_contain_text('1 missing key')
    press(next_issue)
    expect(key).to_be_focused()
    click(back)
    picker.select_option('all')
    press(action('Question 2 · Part 2 · Add prompt'))
    expect(prompt).to_be_focused()
    prompt.fill('Second ___')
    expect(prompt).to_be_focused()
    expect(summary).not_to_contain_text('prompt to check')
    press(next_issue)
    expect(key).to_be_focused()
    click(back)
    picker.select_option('key')
    press(panel.get_by_role('button',name='Review first issue'))
    expect(key).to_be_focused()
    key.fill('Stem')
    expect(next_issue).to_be_disabled()
    expect(summary).not_to_contain_text('missing key')
    click(back)
    expect(picker).to_have_value('key')
    expect(panel).to_contain_text('No matching questions')
    picker.select_option('manual')
    expect(panel.locator('.worksheet-review-list > details:not([hidden])')).to_have_count(2)
    expect(sync).to_have_text('Saved')
    assert saves[-1][2]['table']['rows'][2][2]=={'answer':'5'}
    assert saves[-1][1]['parts'][1]==dict(mixed['parts'][1],prompt='Second ___',blankanswer='Stem')
    assert saves[-1][1]['approved'] is False and saves[-1][2]['approved'] is False
    assert saves[-1][3:]==originals[3:] and saves[-1][0]==local
    undo.click()
    expect(summary).to_contain_text('1 missing key')
    click(cards.nth(1).locator(':scope > .studio-actions').last.get_by_role('button',name='Move down',exact=True))
    expect(titles.nth(1)).to_contain_text('Question 3 · Page 3')
    if not rows.nth(1).evaluate('el=>el.open'):
        press(titles.nth(1))
    press(action('Question 3 · Part 2 · Add key'))
    expect(cards.nth(2).get_by_label('Correct text',exact=True)).to_be_focused()
    parts=cards.nth(2).locator('.studio-parts > fieldset')
    click(parts.nth(1).get_by_role('button',name='Move down',exact=True))
    expect(bar).to_contain_text('Q3 · Part 3 · Add key')
    click(back)
    press(action('Question 3 · Part 3 · Add key'))
    expect(parts.nth(2).get_by_label('Correct text',exact=True)).to_be_focused()
    click(parts.nth(2).get_by_role('button',name='Remove part',exact=True))
    expect(bar).to_be_hidden()
    layout()
    page.close()
    print(width,'px worksheet review, grading types, key privacy, keyboard, filter, edits, autosave, undo and reorder passed')


def long_table(browser,width):
    cells=[[{'answer':str(i*2)},{'answer':str(i*2+1)}] for i in range(40)]
    cells[0][0]={'answer':'Protects and supports the cell'}
    cells[0][1]={'answer':'','grading':'written'}
    cells[1][0]={'answer':'Protects and supports the cell','grading':'text'}
    cells[1][1]={'answer':'0','grading':'number','tolerance':'-1','accept':['SECRET']}
    cells[-1][-1]={'answer':''}
    table=dict(type='table',prompt='Record results.',approved=True,worksheetImport=True,points=8,
               table={'rows':[['A','B'],*cells]})
    page,saves,errors=load_questions(browser,width,[table])
    panel=page.locator('#studio-worksheet-review')
    bar=page.locator('#studio-worksheet-navigation')
    summary=panel.locator(':scope > summary')
    row=panel.locator('.worksheet-review-list > details')
    back=bar.get_by_role('button',name='Back to list')
    fields=panel.get_by_role('combobox',name='Choose a field in Question 1')
    picker=panel.get_by_role('combobox',name='Show imported questions')
    target=page.locator('.studio-cell-review')
    select=target.get_by_label('Grade this answer as')
    expect(summary).to_contain_text('Estimated · 77 automatic · 2 manual · 1 missing key')
    expect(summary).to_contain_text('1 missing key')
    expect(summary).to_contain_text('2 settings to check')
    summary.click()
    row.locator('summary').click()
    expect(fields).to_be_visible()
    assert panel.get_by_role('button').count()<=5
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert 'Protects' not in panel.evaluate('el=>el.outerHTML')
    assert 'SECRET' not in panel.evaluate('el=>el.outerHTML')
    def choose(label):
        fields.select_option(label=label)
        panel.get_by_role('button',name='Go to field in Question 1').press('Enter')
    choose('Row 1, column 1 · Manual (estimated)')
    expect(target.get_by_label('Answer, row 1, column 1',exact=True)).to_be_focused()
    back.click()
    choose('Row 1, column 2 · Manual · No reference')
    expect(select).to_have_value('written')
    expect(target.get_by_label('Teacher reference (optional), row 1, column 2')).to_be_focused()
    back.click()
    choose('Row 2, column 1 · Automatic · Case-sensitive text')
    expect(select).to_have_value('text')
    back.click()
    choose('Row 2, column 2 · Check alternatives')
    variants=target.get_by_label('Also accept, comma separated, row 2, column 2')
    expect(variants).to_be_focused()
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    assert not saves and not errors,errors
    variants.fill('2, 4')
    expect(summary).to_contain_text('1 setting to check')
    bar.get_by_role('button',name='Next issue').press('Enter')
    expect(target.get_by_label('Absolute tolerance')).to_be_focused()
    target.get_by_label('Absolute tolerance').fill('0')
    expect(summary).not_to_contain_text('setting to check')
    bar.get_by_role('button',name='Next issue').press('Enter')
    last=target.get_by_label('Answer, row 40, column 2',exact=True)
    expect(last).to_be_focused()
    expect(select).to_have_value('')
    assert last.evaluate("""el=>el.getBoundingClientRect().top>
        document.querySelector('#studio-worksheet-navigation').getBoundingClientRect().bottom""")
    select.select_option('written')
    expect(summary).to_contain_text('77 automatic · 3 manual')
    expect(summary).not_to_contain_text('missing key')
    back.click()
    picker.select_option('manual')
    choose('Row 40, column 2 · Manual · No reference')
    expect(target.get_by_label('Teacher reference (optional), row 40, column 2')).to_be_focused()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]['table']['rows'][-1][-1]=={'answer':'','grading':'written'}
    assert saves[-1][0]['table']['rows'][2][-1]['tolerance']=='0'
    assert saves[-1][0]['table']['rows'][2][-1]['accept']==['2','4']
    assert saves[-1][0]['table']['rows'][1]==cells[0]
    assert not errors,errors
    page.get_by_role('button',name='Back to table',exact=True).click()
    page.get_by_role('button',name='Make given text',exact=True).last.click()
    expect(bar).to_be_hidden()
    page.locator('#studio-undo-draft').click()
    expect(summary).to_contain_text('77 automatic · 3 manual')
    page.locator('#studio-undo-draft').click()
    expect(summary).to_contain_text('1 missing key')
    page.get_by_role('button',name='Remove question',exact=True).click()
    expect(panel).to_be_hidden()
    expect(bar).to_be_hidden()
    assert not errors,errors
    page.close()
    print(width,'px 80-cell table, estimates, explicit rules, direct jumps, last blank, undo and removal passed')


def split_table(browser,width):
    # A repeated example is outside this block's original row range.
    rows=[['Item','Value'],['Worked','Example'],['First',{'answer':'5'}],['Last',{'answer':''}]]
    table=dict(type='table',prompt='Complete the table.',worksheetImport=True,points=2,
               table={'rows':rows,'sourceRows':{'first':11,'last':12,'examples':1}})
    page,saves,errors=load_questions(browser,width,[table])
    panel=page.locator('#studio-worksheet-review')
    panel.locator(':scope > summary').press('Enter')
    panel.locator('.worksheet-review-list > details > summary').press('Enter')
    panel.get_by_role('button',name='Question 1 · Worksheet row 12, column 2 · Add key').press('Enter')
    field=page.locator('.studio-cell-review [data-review-field="answer"]')
    expect(page.locator('.studio-cell-review')).to_contain_text('Answer 2 of 2 · Worksheet row 12 · Value')
    expect(field).to_be_focused()
    expect(field).to_have_value('')
    assert not saves and not errors,errors
    field.fill('6')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    after=saves[-1][0]['table']
    assert after['rows'][:-1]==rows[:-1] and after['rows'][-1]==['Last',{'answer':'6'}]
    assert after['sourceRows']==table['table']['sourceRows']
    # Replacing a row restores the old row count, but the remaining answer
    # has moved and the added cells were never on the printed worksheet.
    page.get_by_role('button',name='Back to table',exact=True).click()
    sync=page.locator('#studio-sync')
    page.get_by_role('button',name='Remove row',exact=True).nth(1).click()
    expect(sync).to_have_text('Saved')
    shortened=saves[-1][0]['table']
    assert shortened=={'rows':[*rows[:2],after['rows'][-1]]}
    page.get_by_role('button',name='Add row',exact=True).click()
    expect(sync).to_have_text('Saved')
    replaced=saves[-1][0]['table']
    assert replaced=={'rows':[*shortened['rows'],[{'answer':''},{'answer':''}]]}
    assert len(replaced['rows'])==len(rows)
    expect(panel).not_to_contain_text('Worksheet row')
    expect(panel).to_contain_text('Row 3, column 2 · Add key')
    for previous in (shortened,after):
        page.locator('#studio-undo-draft').click()
        expect(sync).to_have_text('Saved')
        assert saves[-1][0]['table']==previous
    # Appending first must also retire the original range.
    page.get_by_role('button',name='Add row',exact=True).click()
    expect(sync).to_have_text('Saved')
    assert 'sourceRows' not in saves[-1][0]['table']
    assert not errors,errors
    page.close()
    print(width,'px printed row links, replacing rows, Undo and append after a repeated example passed')


def empty_table(browser,width):
    # The single printed column is a th. Navigation must skip the row's
    # destructive action even when there are enough rows to enable removal.
    table=dict(type='table',prompt='Record the results.',approved=True,worksheetImport=True,points=1,
               table={'rows':[['Reading'],[''],['Second']]})
    page,saves,errors=load_questions(browser,width,[table])
    panel=page.locator('#studio-worksheet-review')
    panel.locator(':scope > summary').press('Enter')
    panel.get_by_role('button',name='Review first issue').press('Enter')
    create=page.get_by_role('button',name='Make answer cell',exact=True).first
    expect(create).to_be_focused()
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    assert not saves and not errors,errors
    create.press('Enter')
    expect(panel).to_contain_text('1 missing key')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]['table']['rows']==[['Reading'],[{'answer':''}],['Second']]
    assert not errors,errors
    page.close()
    print(width,'px no-answer table jump skipped removal, preserved printed rows and opened an answer cell')


def specimen_review(browser,width):
    # Earlier drafts can have valid selections without a partial-credit flag.
    base=dict(type='flower3d',worksheetImport=True,points=1,prompt='SECRET prompt',
              sourceLabel='SECRET worksheet',sourcePage=8,approved=True)
    old=dict(base,targets=['anther'])
    missing=dict(base,targets=[])
    weighted=dict(base,type='plantcell',targets=['wall','nucleus'],partial=True,
                  partWeights={'wall':1,'nucleus':None})
    invalid=dict(base,targets=['SECRET structure'])
    incompatible=dict(base,targets=['ovary','ovule'],partial=True,partWeights={'ovary':1})
    items=[old,missing,weighted,invalid,incompatible]
    page,saves,errors=load_questions(browser,width,items)
    panel=page.locator('#studio-worksheet-review')
    summary=panel.locator(':scope > summary')
    rows=panel.locator('.worksheet-review-list > details')
    cards=page.locator('#studio-draft-questions > fieldset')
    picker=panel.get_by_label('Show imported questions')
    first=panel.get_by_role('button',name='Review first issue')
    back=page.locator('#studio-worksheet-navigation').get_by_role('button',name='Back to list')
    sync=page.locator('#studio-sync')
    summary.press('Enter')
    expect(summary).to_contain_text('2 missing keys')
    expect(summary).to_contain_text('2 settings to check')
    expect(rows.first).to_contain_text('Page 8 · Teacher approved')
    rows.first.locator('summary').press('Enter')
    rows.first.get_by_role('button',name='Question 1 · Interactive figure').press('Enter')
    expect(cards.first.locator('.studio-specimen > summary')).to_be_focused()
    back.press('Enter')
    picker.select_option('settings')
    expect(rows.first).to_be_hidden()
    first.press('Enter')
    share=cards.nth(2).get_by_label('Nucleus shares')
    expect(share).to_be_focused()
    expect(share).to_have_attribute('aria-invalid','true')
    assert not saves and not errors,errors
    share.fill('3')
    expect(share).to_have_attribute('aria-invalid','false')
    expect(cards.nth(2).get_by_label('I checked the source')).not_to_be_checked()
    expect(summary).to_contain_text('1 setting to check')
    back.press('Enter')
    first.press('Enter')
    expect(cards.nth(4).get_by_role('button',name='Reset grading shares')).to_be_focused()
    back.press('Enter')
    picker.select_option('key')
    first.press('Enter')
    target=cards.nth(1).get_by_label('Petal',exact=True)
    expect(target).to_be_focused()
    target.press('Space')
    expect(cards.nth(1).get_by_label('I checked the source')).not_to_be_checked()
    expect(summary).to_contain_text('1 missing key')
    back.press('Enter')
    first.press('Enter')
    expect(cards.nth(3).get_by_role('button',name='Reset model answers')).to_be_focused()
    expect(sync).to_have_text('Saved')
    assert saves[-1]==[old,dict(missing,targets=['petal'],approved=False,answerVerified=False,verified=False),
                       dict(weighted,partWeights={'wall':1,'nucleus':3},approved=False,answerVerified=False,verified=False),
                       invalid,incompatible]
    assert 'SECRET' not in panel.evaluate('el=>el.outerHTML')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not errors,errors
    page.close()
    print(width,'px 3D worksheet review, key and share navigation, original approvals and edits passed')


def shared_prompt(browser,width):
    item=dict(type='multipart',worksheetImport=True,points=2,prompt='AC ___ cm. Give the shorter sides.',
        parts=[dict(type='number',prompt='AB',number='5',points=1),dict(type='number',prompt='BC',number='12',points=1)])
    page,saves,errors=load_questions(browser,width,[item])
    panel=page.locator('#studio-worksheet-review')
    panel.locator(':scope > summary').press('Enter')
    expect(panel).to_contain_text('1 prompt to check')
    panel.get_by_role('button',name='Review first issue').press('Enter')
    prompt=page.locator('#studio-draft-questions > fieldset').get_by_label('Prompt',exact=True).first
    expect(prompt).to_be_focused()
    expect(prompt).to_have_value(item['prompt'])
    prompt.fill('Give the shorter sides.')
    expect(panel.locator(':scope > summary')).not_to_contain_text('prompt to check')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]['parts']==item['parts'] and not errors,errors
    page.close()
    print(width,'px shared blank navigated to parent and preserved both child keys')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            run(browser,width)
            long_table(browser,width)
            split_table(browser,width)
            empty_table(browser,width)
            specimen_review(browser,width)
            shared_prompt(browser,width)
        browser.close()
