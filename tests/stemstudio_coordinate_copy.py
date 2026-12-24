"""Offline review, save, reopen and real native learner plot for a fixed point."""
import os

from playwright.sync_api import expect, sync_playwright

from figurepoints_browser import mount
from figurepoints_graph_browser import native
from stemstudio_plot_copy import load_questions
from stemstudio_points_import import place


SOURCE = dict(type='essay', worksheetImport=True, points=4, title='Reflections', sourcePage=3,
              sourceLabel='Coordinate practice', diagram=dict(id='coordinate-grid', alt='Original grid'),
              prompt='A coordinate grid runs from -6 to 6 on both axes in steps of 1. '
                     'Point M is at (-3, 2). Reflect M over the y-axis and plot R.',
              referenceKey='Plot R at (3, 2) on the same grid.',
              responseLayout=dict(owner=0, fields=[dict(kind='drawing', box=[])]))


def exercise(browser, width):
    page, saves, errors = load_questions(browser, width, [SOURCE])
    cards = page.locator('#studio-draft-questions > fieldset')
    add = cards.first.get_by_role('button', name='Make a plotting copy')
    dialog = page.get_by_role('dialog', name='Make a plotting copy')
    accept = dialog.get_by_role('button', name='Add plotting question')
    undo = page.locator('#studio-undo-draft')
    sync = page.locator('#studio-sync')
    reference = cards.first.locator('[data-review-field="referenceKey"]')
    reference.fill('R (2, 3)')
    expect(add).to_have_count(0)
    reference.fill(SOURCE['referenceKey'])
    expect(sync).to_have_text('Saved')
    add.click()
    expect(dialog.locator('img')).to_be_visible()
    expect(dialog).to_contain_text('M is fixed at (-3, 2)')
    expect(dialog).to_contain_text('Proposed answer for R (3, 2)')
    expect(dialog).not_to_contain_text(SOURCE['referenceKey'])
    expect(dialog).to_contain_text('library grid may use a different scale')
    expect(dialog.locator('svg[role="img"]')).to_be_visible()
    dialog.get_by_text('Try the student grid').click()
    expect(dialog.locator('svg[role="img"]')).not_to_be_visible()
    expect(dialog.get_by_role('button', name='M (-3, 2) · Given')).to_be_disabled()
    place(dialog, 'R', 3, 2)
    expect(dialog.locator('.fp-segments')).to_have_count(0)
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    dialog.get_by_role('button', name='Cancel').click()
    expect(cards).to_have_count(1)
    add.click()
    expect(dialog.locator('.fp-board')).not_to_contain_text('R (3, 2)')
    accept.click()
    expect(cards).to_have_count(2)
    expect(cards.last).to_be_focused()
    expect(sync).to_have_text('Saved')
    before, copy = saves[-1]
    assert before == SOURCE
    assert copy['approved'] is False and copy['worksheetImport'] and copy['points'] == 4
    assert copy['graph']['connect'] is False and copy['graph']['locks'] == [[-3, 2], [None, None]]
    assert copy['targets'] == [[-3, 2, 1], [3, 2, 1]]
    assert not {'diagram', 'responseLayout', 'answerSeal', 'referenceKey', 'answerCheck'} & copy.keys()
    add.click()
    accept.click()
    expect(page.locator('#studio-message')).to_contain_text('already in the draft')
    expect(cards).to_have_count(2)
    undo.click()
    expect(cards).to_have_count(1)
    expect(sync).to_have_text('Saved')
    assert saves[-1] == [SOURCE]
    add.click()
    reference.evaluate("""el=>{
        el.value='R (2, 3)';
        el.dispatchEvent(new Event('input',{bubbles:true}));
    }""")
    accept.click()
    expect(cards).to_have_count(1)
    expect(page.locator('#studio-message')).to_contain_text('question changed')
    assert not errors, errors
    page.close()

    page, saves, errors = load_questions(browser, width, [SOURCE, copy])
    card = page.locator('#studio-draft-questions > fieldset').last
    expect(card.locator('.ga-total')).to_contain_text('1 graded · 1 given')
    expect(card.locator('.fp-segments')).to_have_count(0)
    card.get_by_role('button', name='Try as a student').click()
    expect(card.locator('.fp-board')).not_to_contain_text('R (3, 2)')
    place(card, 'R', -3, 2)
    expect(card.locator('.ga-total')).to_contain_text('Trial score 0%')
    place(card, 'R', 3, 2)
    expect(card.locator('.ga-total')).to_contain_text('Trial score 100%')
    card.get_by_role('button', name='Back to model').click()
    review = card.get_by_role('checkbox', name='I checked the source, response type and answer')
    review.check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][1]['approved']
    card.get_by_text('Edit scales and units').click()
    card.get_by_label('X label and units').fill('horizontal x')
    card.get_by_role('button', name='Apply scales').click()
    expect(review).not_to_be_checked()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0] == SOURCE and saves[-1][1]['graph']['connect'] is False
    assert saves[-1][1]['graph']['x']['label'] == 'horizontal x'
    assert saves[-1][1]['graph']['locks'] == copy['graph']['locks']
    assert not errors, errors
    page.close()

    page = browser.new_page(viewport=dict(width=width, height=840), has_touch=width < 500)
    page.route('**/*', lambda route: route.abort())
    approved = dict(copy, approved=True)
    answer, grid = mount(page, native(approved))
    expect(answer).to_have_value('')
    expect(page.get_by_role('button', name='M (-3, 2) · Given')).to_be_disabled()
    expect(page.locator('.fp-board')).not_to_contain_text('R (3, 2)')
    expect(page.locator('.fp-help')).not_to_contain_text('Lines join')
    grid.scroll_into_view_if_needed()
    position = grid.evaluate("""svg=>{
        const p=new DOMPoint(270,120).matrixTransform(svg.getScreenCTM());
        return [p.x,p.y];
    }""")
    if width < 500:
        page.touchscreen.tap(*position)
    else:
        page.mouse.click(*position)
    expect(answer).to_have_value('-3,2;3,2')
    expect(page.locator('.fp-segments')).to_have_count(0)
    answer, grid = mount(page, native(approved, saved=answer.input_value()))
    expect(page.locator('.fp-board')).to_contain_text('R (3, 2)')
    expect(page.locator('.fp-segments')).to_have_count(0)
    page.get_by_role('button', name='Start over').click()
    expect(answer).to_have_value('')
    expect(page.get_by_role('button', name='M (-3, 2) · Given')).to_be_disabled()
    page.close()
    print(width, 'px coordinate copy, held review, native attempt and saved state passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for viewport in (320, 1180):
            exercise(browser, viewport)
        browser.close()
