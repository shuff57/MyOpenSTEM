"""Printed alternatives and a single-name exception at the point of editing."""
import os
from playwright.sync_api import expect, sync_playwright

from stemstudio_label_context import verify
from stemstudio_plot_copy import load_questions


def exercise(browser, width):
    worksheet = dict(type='multipart', title='Plant diagram', worksheetImport=True, points=3,
                     diagram={'id':'cell-diagram', 'alt':'Leaf pointers.'},
                     prompt='Label the leaf. When two names are shown, either name is acceptable.',
                     approved=False, verified=False, sourcePage=3,
                     sourceWarning='The worksheet allows more than one name. Check the accepted answers for part(s) 1, 2 and add each allowed name before approving.',
                     parts=[dict(type='string', prompt='Leaf surface: ___', blankanswer='Blade', points=2),
                            dict(type='string', prompt='Supports the leaf: ___', blankanswer='Stem', points=1)])
    check = 'I checked the source, response type and answer'
    confirm = 'Only one name is printed for this label.'
    record = verify([dict(worksheet, approved=True)])[0]
    assert 'accepted names' in record.get('error',''), record.get('error')
    page, saves, errors = load_questions(browser,width,[worksheet])
    question = page.locator('#studio-draft-questions > fieldset').first
    approval = question.get_by_label(check)
    parts = question.locator('.studio-parts > fieldset')
    first = parts.first.locator('[data-review-field=blankalt1]')
    link = question.get_by_role('button', name='Review accepted names', exact=True)
    expect(approval).to_be_disabled()
    expect(link).to_be_visible()
    expect(question).to_contain_text('Part 1, Part 2')
    link.tap() if width == 320 else link.press('Enter')
    expect(first).to_be_focused()
    first.fill(' blade ')
    expect(approval).to_be_disabled()
    first.fill('Lamina')
    expect(parts.first.get_by_label(confirm)).to_have_count(0)
    expect(approval).to_be_disabled()
    expect(question).to_contain_text('Check the accepted names in Part 2.')
    link.press('Enter')
    expect(parts.last.locator('[data-review-field=blankalt1]')).to_be_focused()
    one = parts.last.get_by_label(confirm)
    expect(one).to_be_visible()
    one.tap() if width == 320 else one.press('Space')
    expect(one).to_be_checked()
    expect(link).to_have_count(0)
    expect(approval).to_be_enabled()
    approval.check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    saved = saves[-1]
    assert saved[0]['approved'] and saved[0]['parts'][1]['onePrintedName']['answer']=='Stem'
    assert saved[0]['parts'][0]['blankalt1']=='Lamina'
    outcome = verify(saved)[0]
    assert outcome.get('scoredParts') == 2 and not outcome.get('error'), outcome.get('error')
    assert not errors,errors
    page.close()

    page, saves, errors = load_questions(browser,width,saved)
    card = page.locator('#studio-draft-questions > fieldset').first
    parts = card.locator('.studio-parts > fieldset')
    approval = card.get_by_label(check)
    expect(approval).to_be_checked()
    expect(parts.last.get_by_label(confirm)).to_be_checked()
    parts.last.locator('[data-review-field=blankanswer]').fill('Petiole')
    expect(approval).not_to_be_checked()
    expect(approval).to_be_disabled()
    expect(parts.last.get_by_label(confirm)).not_to_be_checked()
    page.locator('#studio-undo-draft').click()
    expect(approval).to_be_checked()
    expect(parts.last.get_by_label(confirm)).to_be_checked()
    # An unconditional promise cannot use a single-name decision.
    prompt = card.locator('[data-review-field=prompt]').first
    prompt.fill('Label the structures. Both printed names are acceptable.')
    expect(approval).to_be_disabled()
    expect(parts.last.get_by_label(confirm)).not_to_be_visible()
    parts.last.locator('[data-review-field=blankalt2]').fill('Stalk')
    expect(approval).to_be_enabled()
    approval.check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert verify(saves[-1])[0].get('scoredParts') == 2
    parts.last.locator('[data-review-field=blankalt2]').fill('')
    expect(approval).to_be_disabled()
    prompt.fill('Use the first name printed beside each pointer.')
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
        browser.close()
