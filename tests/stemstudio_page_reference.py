"""Exercise local and cross-page notices in the real editor, with no live requests."""
import os
import re

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions


def exercise(browser, width):
    old = 'Check the reference to another page. Include the required figure or information here before approving.'
    common = dict(worksheetImport=True, sourcePage=1, points=2, approved=False)
    prompt = 'Read both parts.'
    pair = dict(common, type='multipart', title='Motion', prompt='Read the same graph.',
                sourceWarning=old, verified=True, answerVerified=True, verification='Earlier source check',
                sourceCheck={'version': 1, 'pageHash': 'a' * 64},
                diagram={'id': 'motion-graphs', 'alt': 'Distance over time.'},
                responseLayout={'owner': 2, 'fields': [{'kind': 'value'}, {'kind': 'value'}]},
                parts=[dict(type='number', points=1, number='2', prompt='How many hours are 120 minutes?'),
                       dict(type='number', points=1, number='4', prompt='Use the graph above. How many minutes did the walker rest?')])
    other = dict(common, type='number', title='Time', number='5', prompt='How many minutes are 300 seconds?')
    page, saves, errors = load_questions(browser, width, [pair, other])
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(2)
    panel = page.locator('#studio-worksheet-review')
    rows = panel.locator('.worksheet-review-list > details')
    local = cards.first.get_by_text('Attach the figure to the question or part', exact=False)
    scope = cards.first.get_by_label('Figure applies to')
    chart = cards.first.locator('.studio-board img').first

    def activate(control):
        control.tap() if width == 320 else control.press('Enter')

    def jump(i, label, selection=None):
        for entry in (panel, rows.nth(i)):
            if not entry.evaluate('d=>d.open'):
                activate(entry.locator(':scope > summary'))
            expect(entry).to_have_js_property('open', True)
        activate(rows.nth(i).get_by_role('button', name=re.compile(label)))
        selected = page.locator(':focus')
        if selection is None:
            expect(selected).to_have_attribute('data-review-field', 'figureScope')
            expect(scope).to_be_focused()
            return selected
        expect(selected).to_have_attribute('data-review-field', 'prompt')
        assert selected.evaluate('e=>e.value.slice(e.selectionStart,e.selectionEnd)') == selection
        return selected

    expect(local).to_be_visible()
    expect(cards.first.get_by_text('Earlier source check')).to_be_hidden()
    expect(cards.first.get_by_label('I checked the source', exact=False)).to_be_visible()
    expect(chart).to_be_visible()
    expect(chart).to_have_js_property('complete', True)
    assert chart.evaluate('img=>img.naturalWidth') > 0
    edit = jump(0, 'Check the referenced figure', 'Read the same graph')
    assert not saves
    edit.fill(prompt)
    expect(local).to_be_hidden()
    # Hiding a fieldset child used to collapse the entire art container in Chromium.
    expect(chart).to_be_visible()
    scope.select_option('1')
    expect(local).to_be_visible()
    jump(0, 'Check the referenced figure', 'Use the graph above')
    jump(0, 'Check which parts use this figure').select_option('0')
    expect(local).to_be_hidden()
    expect(rows.first.get_by_role('button', name=re.compile('Check which parts use'))).to_have_count(0)
    expect(chart).to_be_visible()

    # An imported prompt without a saved warning can acquire either issue on edit.
    other_prompt = cards.last.get_by_label('Prompt', exact=True)
    other_prompt.fill('See page 7. Find the elapsed time.')
    expect(cards.last.get_by_text(old)).to_be_visible()
    edit = jump(1, 'Check the reference to another page', 'See page 7')
    edit.fill('See Fig. 1. Find the elapsed time.')
    expect(cards.last.get_by_text(old)).to_be_hidden()
    edit = jump(1, 'Check the referenced figure', 'See Fig. 1')
    edit.fill(other['prompt'])
    expect(cards.last.get_by_text('Attach the figure to the question or part', exact=False)).to_be_hidden()
    for i in (0, 1):
        cards.nth(i).get_by_label('I checked the source', exact=False).check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    saved = saves[-1]
    assert all(q['approved'] for q in saved)
    assert saved[0]['diagram'] == pair['diagram'] and saved[0]['responseLayout']['owner'] == 0
    assert [p['number'] for p in saved[0]['parts']] == ['2', '4']
    assert saved[0]['sourceWarning'] == old and saved[0]['prompt'] == prompt
    assert not errors, errors
    page.close()

    page, saves, errors = load_questions(browser, width, saved)
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(2)
    expect(cards.first.locator('.studio-board img').first).to_be_visible()
    expect(cards.first.get_by_text(old)).to_be_hidden()
    expect(cards.first.get_by_label('I checked the source', exact=False)).to_be_checked()
    cards.first.get_by_label('Figure applies to').select_option('1')
    expect(cards.first.get_by_label('I checked the source', exact=False)).not_to_be_checked()
    expect(cards.first.get_by_text('Attach the figure to the question or part', exact=False)).to_be_visible()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert not saves[-1][0]['approved'] and not errors, errors
    page.close()

    # Reopen a legacy draft where a caption excludes a real answer pin.
    pair = saved[0]
    pair['responseLayout']['owner'] = 1
    pair['parts'][1]['pin'] = {'x': 35, 'y': 53, 'width': 18}
    pair['diagram']['allowPartialPins'] = True
    pair['approved'] = True
    page, saves, errors = load_questions(browser, width, [pair])
    panel = page.locator('#studio-worksheet-review')
    rows = panel.locator('.worksheet-review-list > details')
    scope = page.get_by_label('Figure applies to')
    approval = page.get_by_label('I checked the source', exact=False)
    expect(approval).to_be_disabled()
    expect(approval).not_to_be_checked()
    expect(page.get_by_text('Part 2 has an answer pin', exact=False)).to_be_visible()
    jump(0, 'Include the answer pin for Part 2').select_option('2')
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    expect(page.get_by_text('Part 2 has an answer pin', exact=False)).to_be_hidden()
    approval.check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]['approved'] and saves[-1][0]['responseLayout']['owner'] == 2
    assert saves[-1][0]['parts'] == pair['parts'] and not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
        browser.close()
