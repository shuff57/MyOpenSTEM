"""Offline teacher check for coincident answer pins, repair, Undo and reopen."""
import os

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions


def exercise(browser,width):
    source=dict(type='multipart',worksheetImport=True,approved=True,prompt='Read the figure.',points=3,
                diagram=dict(id='rectangle',alt='Rectangle',allowPartialPins=True),parts=[
                    dict(type='number',points=1,prompt='Height',number='4',pin=dict(x=32,y=20)),
                    dict(type='number',points=1,prompt='Area',number='20'),
                    dict(type='string',points=1,prompt='Shape ___',blankanswer='SECRET',
                         pin=dict(x='32.003',y='20.001',width=12))])
    page,saves,errors=load_questions(browser,width,[source])
    panel=page.locator('#studio-worksheet-review')
    summary=panel.locator(':scope > summary')
    expect(summary).to_contain_text('1 figure to check')
    summary.press('Enter')
    panel.get_by_label('Show imported questions').select_option('figure')
    panel.locator('.worksheet-review-list > details > summary').press('Enter')
    action=panel.get_by_role('button',name='Question 1 · Part 3 · Move this answer pin away from part 1')
    action.press('Enter')
    positions=page.locator('#studio-draft-questions .studio-pin-fields')
    expect(positions.get_by_label('Place answer')).to_have_value('2')
    left=positions.get_by_label('Left (%)')
    expect(left).to_be_focused()
    expect(left).to_have_value('32.003')
    bar=page.locator('#studio-worksheet-navigation')
    expect(bar).to_contain_text('Part 3 · Move this answer pin away from part 1')
    assert 'SECRET' not in panel.inner_html()+bar.inner_html()
    undo=page.locator('#studio-undo-draft')
    expect(undo).to_be_disabled()
    assert not saves and not errors, errors
    left.fill('32.01')
    expect(summary).not_to_contain_text('figure to check')
    expect(bar).to_contain_text('Updated')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    changed=saves[-1][0]
    assert not changed['approved']
    assert changed['parts'][:2]==source['parts'][:2]
    assert changed['parts'][2]==dict(source['parts'][2],pin=dict(x=32.01,y=20,width=12))
    undo.click()
    expect(summary).to_contain_text('1 figure to check')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]['parts']==source['parts'] and saves[-1][0]['approved']
    page.locator('#studio-redo-draft').click()
    expect(summary).not_to_contain_text('figure to check')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]==changed and not errors,errors
    page.close()

    page,saves,errors=load_questions(browser,width,[changed])
    summary=page.locator('#studio-worksheet-review > summary')
    expect(summary).to_contain_text('3 automatic')
    expect(summary).not_to_contain_text('figure to check')
    page.locator('.studio-pin-fields select').select_option('2')
    expect(page.locator('.studio-pin-fields').get_by_label('Left (%)')).to_have_value('32.01')
    assert not saves and not errors,errors
    page.close()
    print(width,'px pin jump, repair, autosave, Undo, Redo and reopen passed')


def move_strings(browser,width):
    q=dict(type='number',worksheetImport=True,approved=True,prompt='Read the width.',number='5',points=1,
           diagram=dict(id='rectangle',alt='Rectangle'),pin=dict(x='32',y='22'))
    page,saves,errors=load_questions(browser,width,[q])
    controls=page.locator('.studio-pin-fields')
    left,top=controls.get_by_label('Left (%)'),controls.get_by_label('Top (%)')
    marker=page.locator('.studio-board').get_by_role('button',name='Answer 1')
    marker.press('ArrowRight')
    expect(left).to_have_value('33')
    expect(top).to_have_value('22')
    page.locator('#studio-undo-draft').click()
    expect(left).to_have_value('32')
    marker.scroll_into_view_if_needed()
    box=marker.bounding_box()
    x,y=box['x']+box['width']/2,box['y']+box['height']/2
    page.mouse.move(x,y)
    page.mouse.down()
    page.mouse.move(x+18,y+12,steps=4)
    page.mouse.up()
    assert 32<float(left.input_value())<100 and 22<float(top.input_value())<100
    left.fill('1.005')
    left.blur()
    expect(left).to_have_value('1.01')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]['pin']['x']==1.01 and not errors,errors
    page.close()
    print(width,'px numeric strings moved by keyboard and drag, decimal rounding passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (1160,360):
            exercise(browser,width)
            move_strings(browser,width)
        browser.close()
