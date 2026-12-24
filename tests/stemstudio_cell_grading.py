"""Use the real Studio table editor with offline draft storage and student previews."""
import os
from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions

def run(browser,width):
    source=dict(type='table',points=3,prompt='Complete the observations.',worksheetImport=True,
        approved=True,answerVerified=True,answerSeal='old',answerCheck='blind',sourceCheck={'version':1},
        verification='Checked',sourceWarning='Fill every empty answer cell before assigning.',table=dict(rows=[
            ['Item','Value','Conclusion'],
            ['First',{'answer':'1.59','weight':2},{'answer':''}],
            ['Second',{'answer':'0'},{'answer':'Ripe','options':['Unripe','Ripe']}]]))
    page,saves,errors=load_questions(browser,width,[source])
    card=page.locator('#studio-draft-questions > fieldset')
    review=card.locator('.studio-cell-review')
    mode=review.get_by_label('Grade this answer as')
    tolerance=review.get_by_label('Absolute tolerance')
    approval=card.get_by_label('I checked the source, response type and answer')
    undo=page.locator('#studio-undo-draft')
    sync=page.locator('#studio-sync')
    def edit(r,c):
        card.get_by_role('button',name=f'Edit grading, row {r}, column {c}',exact=True).click()
        expect(mode).to_be_focused()
    def saved():
        expect(sync).to_have_text('Saved')
        assert saves
        return saves[-1][0]
    def layout():
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert review.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    edit(1,2)
    expect(approval).to_be_disabled()
    expect(approval).not_to_be_checked()
    expect(undo).to_be_disabled()
    mode.select_option('number')
    expect(tolerance).to_have_value('0')
    expect(approval).not_to_be_checked()
    layout()
    # Undo restores the given values and original evidence. A missing key
    # must not restore the obsolete approval that came with the import.
    undo.click()
    expect(approval).to_be_disabled()
    expect(approval).not_to_be_checked()
    expect(card.get_by_label('Answer, row 1, column 2',exact=True)).to_have_value('1.59')
    expect(card.get_by_label('Answer, row 1, column 3',exact=True)).to_have_value('')
    expect(undo).to_be_disabled()
    edit(1,2)
    mode.select_option('number')
    tolerance.fill('0.01')
    review.get_by_label('Also accept, comma separated, row 1, column 2').fill('1.61')
    review.get_by_role('button',name='Next answer',exact=True).click()
    key=review.get_by_label('Answer, row 1, column 3',exact=True)
    key.fill('0')
    expect(approval).to_be_enabled()
    expect(card).to_contain_text('Check the completed answer keys')
    key.fill('')
    expect(approval).to_be_disabled()
    expect(card).to_contain_text('the last blank.')
    mode.select_option('written')
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    expect(card).to_contain_text('Review the answer keys and 1 teacher-graded response.')
    expect(card).not_to_contain_text('last blank.')
    reference=review.get_by_label('Teacher reference (optional), row 1, column 3')
    expect(reference).to_be_visible()
    expect(card.get_by_role('button',name='Next empty answer')).to_be_hidden()
    reference.fill('Teacher only')
    expect(review.get_by_label('Also accept',exact=False)).to_be_hidden()
    expect(tolerance).to_be_hidden()
    layout()
    review.get_by_role('button',name='Next answer',exact=True).click()
    mode.select_option('text')
    expect(review.get_by_label('Answer, row 2, column 2',exact=True)).to_have_value('0')
    expect(review).to_contain_text('capitalization')
    review.get_by_role('button',name='Next answer',exact=True).click()
    expect(mode.locator('option[value=written]')).to_have_js_property('disabled',True)
    expect(review).to_contain_text('Clear its choices')
    draft=saved()
    assert draft['sourceWarning']==source['sourceWarning']
    rows=draft['table']['rows']
    assert rows[1][1]==dict(answer='1.59',weight=2,grading='number',tolerance='0.01',accept=['1.61'])
    assert rows[1][2]==dict(answer='Teacher only',grading='written')
    assert rows[2][1]==dict(answer='0',grading='text')
    assert rows[2][2]==source['table']['rows'][2][2]
    assert not any(draft.get(k) for k in ['verified','approved','answerVerified','answerCheck','answerSeal','sourceCheck','verification'])
    approval.check()
    review.get_by_role('button',name='Previous answer',exact=True).click()
    expect(approval).to_be_checked()
    card.get_by_role('button',name='Back to table',exact=True).click()
    expect(approval).to_be_checked()
    # Changing the structure uses a button, not an input event.
    card.get_by_role('button',name='Add row',exact=True).click()
    expect(approval).not_to_be_checked()
    undo.click()
    expect(approval).to_be_checked()
    assert saved()['table']==draft['table']
    assert not errors,errors
    page.close()
    print(width,'px grading rules, review invalidation and undo passed')

if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('STUDIO_BROWSER','chromium')).launch()
        for width in (320,1180):
            run(browser,width)
        browser.close()
