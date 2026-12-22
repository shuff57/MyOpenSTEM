"""Teacher checks imported response keys on one drawing. No live requests."""
import os
from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions


def exercise(browser, width):
    drawing = {'id':'cell-diagram','alt':'Classroom diagram'}
    labels = dict(type='multipart',worksheetImport=True,approved=True,points=12,
        prompt='Name the structures in this diagram.',diagram=drawing,
        parts=[dict(type='string',prompt=f'{i+1} ___',points=1,
                    blankanswer='' if i in (1,11) else f'Term {i+1}',blankalt1='Keep alternate')
               for i in range(12)])
    mixed = dict(type='multipart',worksheetImport=True,points=3,
        prompt='Read the measurements and explain.',diagram=drawing,parts=[
            dict(type='number',prompt='Minimum',number='0',points=1),
            dict(type='number',prompt='Maximum',number='  ',points=1),
            dict(type='essay',prompt='Explain your reasoning.',points=1)])
    page, saves, errors = load_questions(browser,width,[labels,mixed])
    cards = page.locator('#studio-draft-questions > fieldset')
    launch = cards.get_by_role('button',name='Check answers with figure')
    approval = cards.first.get_by_label('I checked the source')
    dialog = page.get_by_role('dialog',name='Check answers with figure')
    next_empty = dialog.get_by_role('button',name='Next empty')
    done = dialog.get_by_role('button',name='Done')
    undo = page.locator('#studio-undo-draft')
    sync = page.locator('#studio-sync')
    expect(launch).to_have_count(2)
    expect(cards.first.locator('.studio-part-overview')).to_contain_text('2 of 12 empty')
    expect(cards.last.locator('.studio-part-overview')).to_contain_text('2 of 3 empty')
    expect(approval).to_be_checked()
    launch.first.focus()
    launch.first.press('Enter')
    expect(dialog.get_by_role('heading')).to_be_focused()
    expect(dialog.get_by_role('status')).to_have_text('2 of 12 empty')
    expect(dialog.get_by_text('· Empty',exact=True).filter(visible=True)).to_have_count(2)
    expect(dialog.get_by_alt_text('Classroom diagram')).to_be_visible()
    dialog.get_by_role('button',name='Zoom in').click()
    expect(dialog.get_by_role('region',name='Figure preview')).to_be_focused()
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    dialog.get_by_role('button',name='Fit figure').click()
    answers = dialog.get_by_label('Correct text',exact=True)
    for idx in (1,11,1):
        next_empty.click()
        expect(answers.nth(idx)).to_be_focused()
        assert answers.nth(idx).evaluate("""el=>{
            const d=el.closest('dialog'), r=el.getBoundingClientRect();
            return r.top>=d.querySelector('.studio-label-picture').getBoundingClientRect().bottom-1 &&
                r.bottom<=d.querySelector('.studio-actions').getBoundingClientRect().top+1;
        }""")
    page.keyboard.press('Escape')
    expect(dialog).to_have_count(0)
    expect(launch.first).to_be_focused()
    expect(approval).to_be_checked()
    expect(undo).to_be_disabled()
    assert not saves
    launch.first.click()
    next_empty.click()
    answers.nth(1).fill('Stem')
    expect(dialog.get_by_role('status')).to_have_text('1 of 12 empty')
    expect(dialog.get_by_text('· Empty',exact=True).filter(visible=True)).to_have_count(1)
    next_empty.click()
    answers.last.fill('Leaf')
    expect(next_empty).to_be_disabled()
    done.click()
    expect(launch.first).to_be_focused()
    expect(approval).not_to_be_checked()
    restored = cards.first.get_by_label('Correct text',exact=True)
    expect(restored).to_have_count(12)
    expect(restored.last).to_have_value('Leaf')
    expect(sync).to_have_text('Saved')
    assert saves[-1][1]==mixed
    assert saves[-1][0]['parts'][1]==dict(labels['parts'][1],blankanswer='Stem')
    assert saves[-1][0]['parts'][11]==dict(labels['parts'][11],blankanswer='Leaf')
    undo.click()
    expect(restored.last).to_have_value('')
    expect(restored.nth(1)).to_have_value('Stem')
    launch.last.click()
    next_empty.click()
    maximum = dialog.get_by_label('Correct number').last
    expect(maximum).to_be_focused()
    maximum.fill('12')
    next_empty.click()
    reference = dialog.get_by_label('Teacher reference only')
    expect(reference).to_be_focused()
    reference.fill('Private explanation')
    expect(next_empty).to_be_disabled()
    page.keyboard.press('Escape')
    expect(dialog).to_have_count(0)
    expect(cards.last.locator('.studio-parts').get_by_label('Teacher reference only')).to_have_value('Private explanation')
    expect(sync).to_have_text('Saved')
    assert saves[-1][1]['parts'][0]==mixed['parts'][0]
    assert saves[-1][1]['parts'][1]['number']=='12'
    assert saves[-1][1]['parts'][2]['referenceKey']=='Private explanation'
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not errors, errors
    page.close()
    print(width,'px inspection, missing keys, zoom, original answers, Escape, autosave and undo passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser = getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
        browser.close()
