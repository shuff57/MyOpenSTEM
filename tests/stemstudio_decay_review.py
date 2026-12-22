"""Hold inconsistent references until edited. No model, PDF, credentials or remote service."""
import os
import re

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions


def review(browser, width):
    warn = 'An atomic number and element symbol disagree in the decay answer. Check the reference before assigning.'
    base = dict(worksheetImport=True, approved=True, points=2, sourcePage=1,
                sourceLabel='Class.pdf', sourceWarning=warn, prompt='Describe the decay.')
    wrong = '²²⁶₈₈Ra → ²²²₈₆Po + ⁴₂He'
    right = '²²⁶₈₈Ra → ²²²₈₆Rn + ⁴₂He'
    first = dict(base, type='essay', title='Page 1 · 1', referenceKey=wrong)
    second = dict(base, type='multipart', title='Page 1 · 2', parts=[
        dict(type='essay', prompt='Describe the process.', points=1, referenceKey='Private note'),
        dict(type='essay', prompt='Write the equation.', points=1, referenceKey=wrong)])
    page, saves, errors = load_questions(browser, width, [first, second], source_label='Class.pdf')
    cards = page.locator('#studio-draft-questions > fieldset')
    panel = page.locator('#studio-worksheet-review')
    rows = panel.locator('.worksheet-review-list > details')
    expect(cards).to_have_count(2)
    panel.locator(':scope > summary').click()
    expect(rows).to_have_count(2)
    for i in (0, 1):
        card = cards.nth(i)
        approval = card.get_by_role('checkbox', name=re.compile('I checked the source'))
        expect(approval).not_to_be_checked()
        expect(approval).to_be_disabled()
        expect(card).to_contain_text('atomic number and element symbol disagree')
        row = rows.nth(i)
        expect(row.locator('summary')).to_contain_text('Needs review')
        row.locator(':scope > summary').click()
        expect(panel).not_to_contain_text('Private note')
        expect(panel).not_to_contain_text(wrong)
        expect(row.get_by_role('button',name=re.compile('Go to approval'))).to_have_count(0)
        action = row.get_by_role('button',name=re.compile('Check the atomic number and symbol'))
        action.tap() if width == 320 else action.press('Enter')
        target = card.locator('[data-review-field=referenceKey]').last
        expect(target).to_be_focused()
        expect(target).to_have_value(wrong)
        target.fill(right)
        expect(approval).to_be_enabled()
        expect(approval).not_to_be_checked()
        expect(card).not_to_contain_text('atomic number and element symbol disagree')
        approval.check()
        expect(row.locator('summary')).to_contain_text('Teacher approved')
        target.fill(wrong)
        expect(approval).to_be_disabled()
        expect(approval).not_to_be_checked()
        expect(row.locator('summary')).to_contain_text('Needs review')
        target.fill(right)
        approval.check()
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert saves[-1][i]['approved']
    assert saves[-1][0]['referenceKey'] == right
    assert saves[-1][1]['parts'][1]['referenceKey'] == right
    assert saves[-1][1]['parts'][0]['referenceKey'] == 'Private note'
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as p:
        name = os.environ.get('BROWSER','chromium')
        browser = getattr(p,name).launch()
        for size in (320, 1180):
            review(browser,size)
            print(name,size,'decay review and correction passed')
        browser.close()
