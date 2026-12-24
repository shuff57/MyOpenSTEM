"""Preview grade changes before explicitly adding shared written responses."""
import os
import re

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions


def exercise(browser, width):
    parts = [dict(type='essay', points=points, prompt=prompt) for points, prompt in [
        (.34, 'Describe your method.'),
        (.33, 'Compare the six pairs. ' + ' / '.join(['___ and ___'] * 6)),
        (.33, 'Explain your conclusion.'),
    ]]
    item = dict(type='multipart', worksheetImport=True, points=1, parts=parts,
                prompt='First reading ___%. Second reading [blank]%.')
    page, saves, errors = load_questions(browser, width, [item])
    card = page.locator('#studio-draft-questions > fieldset').first
    group = card.get_by_role('group', name='Resolve a shared blank')
    approval = card.get_by_label('I checked the source, response type and answer')
    undo = page.locator('#studio-undo-draft')
    group.get_by_label('Response for this blank').select_option('review')
    first = group.get_by_role('combobox', name='Blank 1', exact=True)
    second = group.get_by_role('combobox', name='Blank 2', exact=True)
    consent = group.get_by_role('checkbox', name='Divide the total evenly')
    apply = group.get_by_role('button', name='Use reviewed responses')
    preview = group.locator('ul')
    first.select_option('essay')
    expect(preview).to_be_hidden()
    second.select_option('essay')
    expect(preview.locator('li')).to_have_text([
        'Part 1 · 0.34 to 0.2 points',
        'Part 2 · 0.33 to 0.2 points',
        'Part 3 · 0.33 to 0.2 points',
        'Part 4 · Blank 1 · Response A · New written response, 0.2 points',
        'Part 5 · Blank 2 · Response B · New written response, 0.2 points',
    ])
    expect(consent).to_have_accessible_description(re.compile(r'0\.34 to 0\.2.*Response A.*Response B'))
    expect(apply).to_be_disabled()
    expect(approval).to_be_disabled()
    assert not saves and page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    consent.check()
    first.select_option('part2')
    expect(preview).to_contain_text('Part 3 · Blank 1 · Response A · 0.33 to 0.25 points')
    expect(preview).to_contain_text('Part 4 · Blank 2 · Response B · New written response, 0.25 points')
    expect(consent).not_to_be_checked()
    expect(apply).to_be_disabled()
    second.select_option('part2')
    expect(preview).to_be_hidden()
    expect(undo).to_be_disabled()
    first.select_option('essay')
    second.select_option('essay')
    second.press('Tab')
    expect(consent).to_be_focused()
    consent.press('Space')
    expect(apply).to_be_enabled()
    page.keyboard.press('Tab')
    expect(apply).to_be_focused()
    apply.press('Enter')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    saved = saves[-1][0]
    assert [p['points'] for p in saved['parts']] == [.2] * 5 and not saved['approved']
    assert saved['sourcePointsReview'] and saved['sharedResponses'] == ['Response A', 'Response B']
    undo.click()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]['parts'] == parts and saves[-1][0]['prompt'] == item['prompt']
    assert not errors, errors
    page.close()
    print(width, 'shared response preview, consent, keyboard and Undo passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for size in (320, 1180):
            exercise(browser, size)
        browser.close()
