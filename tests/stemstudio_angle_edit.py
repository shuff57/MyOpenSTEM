"""Editing an imported key keeps only its generated degree spellings in sync."""
import os
from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions


def exercise(browser, width):
    item = dict(worksheetImport=True, approved=True, type='multipart', title='Angles',
                prompt='Find the angles.', points=2, diagram=dict(id='cell-diagram', alt='Sample'),
                parts=[dict(type='string',prompt=f'Angle {i} (degrees) ___',points=1,
                            blankanswer='50',blankalt1='50°',blankalt2='50 °') for i in (1,2)])
    page, saves, errors = load_questions(browser,width,[item])
    parts = page.locator('.studio-parts > fieldset')
    key = parts.first.get_by_label('Correct text')
    alts = parts.first.get_by_label('Alternate answer')
    sync = page.locator('#studio-sync')
    key.fill('')
    expect(alts.first).to_have_value('')
    key.press_sequentially('60')
    expect(alts.first).to_have_value('60°')
    expect(alts.last).to_have_value('60 °')
    expect(sync).to_have_text('Saved')
    assert not saves[-1][0].get('approved')
    assert saves[-1][0]['parts'][0]['blankalt1']=='60°'
    assert saves[-1][0]['parts'][1]==item['parts'][1]
    page.locator('#studio-undo-draft').click()
    expect(key).to_have_value('50')
    expect(alts.first).to_have_value('50°')
    alts.last.fill('My spelling')
    key.fill('75')
    expect(alts.first).to_have_value('75°')
    expect(alts.last).to_have_value('My spelling')
    expect(sync).to_have_text('Saved')
    assert saves[-1][0]['parts'][0]['blankalt2']=='My spelling'
    page.get_by_role('button',name='Check answers with figure').click()
    dialog = page.get_by_role('dialog',name='Check answers with figure')
    dialog.get_by_label('Correct text').first.fill('80')
    dialog.get_by_role('button',name='Done').click()
    expect(alts.first).to_have_value('80°')
    expect(alts.last).to_have_value('My spelling')
    expect(sync).to_have_text('Saved')
    assert saves[-1][0]['parts'][0]['blankalt1']=='80°'
    assert not errors, errors
    page.close()
    print(width, 'px angle edits, undo and custom alternatives passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser = getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
        browser.close()
