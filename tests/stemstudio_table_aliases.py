"""Correct invalid saved alternatives in the real editor, then grade the repaired table locally."""
import os
from copy import deepcopy

from playwright.sync_api import expect, sync_playwright

from stemstudio_figure_copies import API
from stemstudio_plot_copy import load_questions
from stemstudio_prism_grading_browser import php


def run(browser, width):
    rows = [
        ['Sample', 'Reading'],
        ['A', dict(answer='.50', accept='half', weight=2)],
        ['B', dict(answer='0', accept={'old': 'zero'})],
        ['C', dict(answer='Yes', options='Yes, No', accept=['Y'])],
        ['D', dict(answer='Low', options=[None, 'High'])],
        ['E', dict(answer='Blue', accept=['sky *or* light'])],
        ['F', dict(answer='1', accept=[1])],
        ['G', dict(answer='3', accept=None)],
        ['H', dict(answer='H₂O', grading='text', accept=['CO₂', '−7'])],
    ]
    item = dict(type='table', points=9, prompt='Complete the table.', table=dict(rows=rows))
    questions = [item]
    snapshot = dict(document=dict(questions=questions), revision=1)

    def preview(value):
        return php(API, dict(action='previewItem', body={'item': value}, saved=snapshot))

    def trial(route):
        body = route.request.post_data_json
        return route.fulfill(json=php(API, dict(action='trialItem', body=body, saved=snapshot)))

    page, saves, errors = load_questions(browser, width, questions, preview=preview)
    page.route('**/*action=trialItem', trial)
    card = page.locator('#studio-draft-questions > fieldset')
    live = page.locator('#studio-live')
    panel = card.locator('.studio-cell-review')
    note = panel.locator('.studio-cell-grading [role=status]')
    sync = page.locator('#studio-sync')

    def button(scope, text):
        return scope.get_by_role('button', name=text, exact=True)

    def edit(key, before, after):
        field = panel.locator('[data-review-field="' + key + '"]')
        expect(field).to_be_visible()
        expect(field).to_have_value(before)
        field.fill(after)

    def next_answer():
        button(panel, 'Next answer').click()

    expect(live).to_contain_text('Row 1, column 2')
    expect(button(live, 'Check trial score')).to_have_count(0)
    button(card, 'Review answers').click()
    expect(note).to_contain_text('Edit Also accept')
    assert not saves and not errors, (saves, errors)
    edit('accept', 'half', 'half, 0.75')
    expect(sync).to_have_text('Saved')
    assert saves[-1][0]['table']['rows'][2:] == rows[2:]
    next_answer()
    edit('accept', '{"old":"zero"}', 'zero')
    next_answer()
    edit('options', 'Yes, No', 'Yes, No, Unknown')
    expect(note).to_contain_text('one correct choice')
    edit('accept', 'Y', '')
    expect(panel.locator('[data-review-field="accept"]')).to_be_hidden()
    next_answer()
    edit('options', 'null, High', 'Low, High')
    next_answer()
    expect(note).to_contain_text('Remove the *or* separator')
    edit('accept', 'sky *or* light', 'sky, light')
    next_answer()
    edit('accept', '1', '1, 2')
    next_answer()
    edit('accept', 'null', '')
    expect(sync).to_have_text('Saved')
    saved = deepcopy(saves[-1][0])
    fixed = saved['table']['rows']
    assert fixed[1][1] == dict(answer='.50', accept=['half', '0.75'], weight=2)
    assert fixed[2][1] == dict(answer='0', accept=['zero'])
    assert fixed[3][1] == dict(answer='Yes', options=['Yes', 'No', 'Unknown'])
    assert fixed[4][1] == dict(answer='Low', options=['Low', 'High'])
    assert fixed[5][1] == dict(answer='Blue', accept=['sky', 'light'])
    assert fixed[6][1] == dict(answer='1', accept=['1', '2'])
    assert fixed[7][1] == dict(answer='3')
    assert fixed[8][1] == rows[8][1]
    assert not errors, errors
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')

    questions[0] = saved
    count = len(saves)
    page.reload()
    check = button(live, 'Check trial score')
    expect(check).to_be_visible()
    expect(card.get_by_label('Answer, row 8, column 2', exact=True)).to_have_value('H₂O')
    expect(card.get_by_label('Also accept, comma separated, row 8, column 2')).to_have_value('CO₂, −7')
    fields = [live.locator(f'[data-trial-field="qn{1000+i}"]') for i in range(8)]
    for i, value in enumerate(['HALF', 'zero', 'Yes', 'Low', 'SKY', '2', '3', 'CO₂']):
        if i in (2, 3):
            # Print-format previews may render the same choices as radios.
            if fields[i].count()>1:
                live.get_by_role('radio', name=value, exact=True).check()
            else:
                fields[i].select_option(label=value)
        else:
            fields[i].fill(value)
    status = live.locator('.studio-trial [role=status]')
    check.click()
    expect(status).to_contain_text('9 of 9 points')
    for i, value, expected in [(0, '0.755', 9), (0, '0.7550000000000001', 7), (0, '0.50', 9), (0, '0.506', 7),
                               (7, 'co₂', 6), (7, 'H₂O', 7), (7, 'h₂o', 6), (7, '-7', 7)]:
        fields[i].fill(value)
        fields[i].press('Enter')
        expect(status).to_contain_text(str(expected) + ' of 9 points')
    assert count == len(saves) and not errors, (saves, errors)
    page.close()
    print(width, 'px malformed alternatives, correction, reload and native trial passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for pixels in (320, 1180):
            run(browser, pixels)
        browser.close()
