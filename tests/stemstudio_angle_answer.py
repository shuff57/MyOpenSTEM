"""Teacher opts into a numeric angle. Cropped diagrams never supply missing givens."""
import os
from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions


def exercise(browser,width):
    item = dict(type='essay',worksheetImport=True,verified=True,answerVerified=True,
                title='Find the angle',points=2,prompt='Find the missing angle y.',
                referenceKey='y = 72°',diagram=dict(id='cell-diagram',alt='Example'))
    originals = [item,dict(item,rubric='Give credit for steps.'),
                 dict(item,referenceKey='x = 36°'),dict(item,approved=True),
                 dict(item,prompt='Prove that the angle equals 72 degrees.')]
    page,saves,errors=load_questions(browser,width,originals)
    name='Grade angle as a number'
    open_button=page.get_by_role('button',name=name)
    expect(open_button).to_have_count(1)
    dialog=page.get_by_role('dialog',name=name)
    answer=dialog.get_by_label('Correct angle in degrees')
    accept=dialog.get_by_role('button',name='Use numeric grading')
    open_button.click()
    expect(answer).to_have_value('72')
    expect(dialog.get_by_alt_text('Example')).to_be_visible()
    answer.fill('401')
    accept.click()
    expect(dialog.get_by_role('alert')).to_contain_text('360')
    dialog.get_by_role('button',name='Keep written answer').click()
    expect(dialog).not_to_be_visible()
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    assert not saves
    open_button.click()
    expect(answer).to_have_value('72')
    context=dialog.get_by_label('Angle information in the source')
    prompt=dialog.get_by_label('Student prompt')
    accept.click()
    expect(context).to_be_focused()
    expect(dialog.get_by_role('alert')).to_contain_text('Check the figure')
    context.select_option('visible')
    prompt.fill('Find y.')
    expect(context).to_have_value('')
    accept.click()
    expect(context).to_be_focused()
    context.select_option('right')
    expect(prompt).to_have_value('The outer angle is a right angle. Find y.')
    expect(context).to_be_hidden()
    answer.fill('92')
    accept.click()
    expect(answer).to_be_focused()
    expect(dialog.get_by_role('alert')).to_contain_text('less than 90°')
    assert not saves
    answer.fill('72')
    dialog.get_by_label('Absolute tolerance in degrees').fill('0.25')
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    accept.click()
    sync=page.locator('#studio-sync')
    expect(sync).to_have_text('Saved')
    edited=saves[-1][0]
    assert edited['type']=='number' and edited['number']=='72' and edited['tolerance']=='0.25'
    assert edited['prompt'].startswith('The outer angle') and 'without the degree sign' in edited['prompt']
    assert edited['diagram']==item['diagram'] and edited['points']==2
    assert not edited.get('verified') and not edited.get('approved') and not edited.get('referenceKey')
    assert saves[-1][1:]==originals[1:]
    page.locator('#studio-undo-draft').click()
    expect(sync).to_have_text('Saved')
    assert saves[-1]==originals
    assert not errors,errors
    page.close()
    print(width,'px angle proposal, cancel, key, context, tolerance, approval and undo passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
        browser.close()
