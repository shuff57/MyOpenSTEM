"""The margin offer on the approval card, against the real compiler and scorer.

PHP_BIN=php python3 tests/stemstudio_margin_browser.py [screenshot-directory]
No database, server or model call. Autosave is kept in memory.
"""
from pathlib import Path
import re
import sys

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import page_html
from stemstudio_teacher_approval_browser import screen

SHOTS = Path(sys.argv[1]) if len(sys.argv) > 1 else None
OFFER = 'Also accept answers that round to 3.33 (such as 3.333)'


def card(title, number, prompt):
    return {'type': 'number', 'title': title, 'points': 1, 'worksheetImport': True, 'prompt': prompt,
            'number': number}


QUESTIONS = [
    card('Ten thirds', '3.33', 'What is 10/3? ___'),
    {'type': 'multipart', 'title': 'Water and roots', 'points': 2, 'worksheetImport': True,
     'prompt': 'Answer each part.', 'parts': [
         {'type': 'number', 'points': 1, 'prompt': 'Molar mass of water ___', 'number': '18.015'},
         {'type': 'numfunc', 'points': 1, 'prompt': 'Square root of 13 ___', 'expression': 'sqrt(13)'}]},
    {'type': 'table', 'title': 'Shares', 'points': 2, 'worksheetImport': True, 'prompt': 'Complete the table.',
     'table': {'rows': [['Item', 'Share', 'Pieces'], ['A', {'answer': '3.33'}, {'answer': '12'}]]}},
    card('Count', '12', 'How many atoms are shown? ___'),
    {'type': 'string', 'title': 'Metal', 'points': 1, 'worksheetImport': True,
     'prompt': 'Which metal rusts? ___', 'blankanswer': 'iron'},
]


def fits(page):
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'), 'Horizontal scroll'
    assert page.evaluate("""[...document.querySelectorAll('.studio-margin, .studio-margin button')].every(el=>{
        const box=el.getBoundingClientRect();
        return !box.width || (box.left>=-1 && box.right<=innerWidth+1 && el.scrollWidth<=el.clientWidth+1);
    })"""), 'The offer is clipped'


def saved(page):
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    return page.saves[-1]['questions']


def exercise(browser, width, html):
    page, cards, errors = screen(browser, width, html, QUESTIONS)

    def panel(index, of=None):
        box = (of or cards).nth(index).locator('.studio-acceptance')
        box.scroll_into_view_if_needed()
        return box

    def shot(locator, name):
        if SHOTS:
            locator.screenshot(path=SHOTS / f'margin-{name}-{width}.png')

    number = panel(0)
    offer = number.locator('.studio-margin')
    expect(offer).to_contain_text('Only 3.33 counts.')
    expect(offer).to_contain_text('Newly accepted: 3.325 up to, but not including, 3.335.')
    expect(offer).to_contain_text('Still wrong: 3.32, 3.34 and 3.335.')
    expect(number).to_contain_text('Exact value only')
    shot(number, 'offer')
    # Nothing is saved or accepted until the click.
    approval = cards.nth(0).locator('[data-approval]')
    approval.check()
    first = saved(page)[0]
    assert first['approved'] is True and 'roundMatch' not in first, first
    offer.get_by_role('button', name=OFFER, exact=True).click()
    expect(approval).not_to_be_checked()
    undo = offer.get_by_role('button', name='Undo: ' + OFFER, exact=True)
    expect(undo).to_be_focused()
    expect(number).to_contain_text('Answers that round to 3.33 also count: 3.325 up to, but not including, 3.335.')
    expect(number).not_to_contain_text('Exact value only')
    expect(number).to_contain_text('3.333')
    first = saved(page)[0]
    assert first['roundMatch'] == {'key': '3.33', 'places': 2} and first['approved'] is False, first
    shot(number, 'on')
    fits(page)

    # A teacher who has moved on is not pulled back when the answer arrives.
    undo.click()
    title = cards.nth(0).get_by_label('Title', exact=True)
    title.focus()
    expect(offer.get_by_role('button', name=OFFER, exact=True)).to_be_visible()
    expect(title).to_be_focused()
    offer.get_by_role('button', name=OFFER, exact=True).click()
    expect(undo).to_be_focused()

    # The same control takes it back.
    undo.click()
    expect(offer.get_by_role('button', name=OFFER, exact=True)).to_be_focused()
    expect(number).to_contain_text('Exact value only')
    assert 'roundMatch' not in saved(page)[0]

    # Editing the key removes it, and typing the old key does not bring it back.
    offer.get_by_role('button', name=OFFER, exact=True).click()
    expect(offer.get_by_role('button', name=re.compile('^Undo'))).to_be_visible()
    key = cards.nth(0).locator('[data-review-field="number"]')
    key.fill('3.34')
    expect(number).to_contain_text('Only 3.34 counts.')
    assert 'roundMatch' not in saved(page)[0]
    key.fill('3.33')
    expect(number).to_contain_text('Only 3.33 counts.')
    assert 'roundMatch' not in saved(page)[0]

    # So does typing a tolerance.
    offer.get_by_role('button', name=OFFER, exact=True).click()
    expect(offer.get_by_role('button', name=re.compile('^Undo'))).to_be_visible()
    precision = cards.nth(0).locator('details', has=page.locator('[data-tolerance]')).first
    precision.evaluate('el => el.open = true')
    precision.locator('[data-tolerance]').fill('0.2')
    expect(number.locator('.studio-margin')).to_have_count(0)
    assert 'roundMatch' not in saved(page)[0]
    precision.locator('[data-tolerance]').fill('')
    offer.get_by_role('button', name=OFFER, exact=True).click()
    expect(offer.get_by_role('button', name=re.compile('^Undo'))).to_be_visible()

    # A molar mass offers its own place or the coarser value; a root, its roundings.
    parts = panel(1)
    offers = parts.locator('.studio-margin')
    expect(offers).to_have_count(2)
    expect(offers.nth(0)).to_contain_text('Also accept answers that round to 18.015')
    expect(offers.nth(0)).to_contain_text('Newly accepted: exactly 18.02. Still wrong: 18.016 and 18.024.')
    expect(offers.nth(1)).to_contain_text('Newly accepted: exactly 3.61, 3.606 and 3.6056.')
    shot(parts, 'parts-offer')
    offers.nth(0).get_by_role('button', name='Also accept 18.02', exact=True).click()
    expect(offers.nth(0).get_by_role('button', name='Undo: Also accept 18.02', exact=True)).to_be_visible()
    offers.nth(1).get_by_role('button', name='Also accept 3.61, 3.606 and 3.6056', exact=True).click()
    expect(offers.nth(1).get_by_role('button', name=re.compile('^Undo'))).to_be_visible()
    expect(parts).to_contain_text('18.02 also counts.')
    stored = saved(page)[1]['parts']
    assert stored[0]['roundMatch'] == {'key': '18.015', 'also': ['18.02']}, stored
    assert stored[1]['roundMatch'] == {'key': 'sqrt(13)', 'also': ['3.61', '3.606', '3.6056']}, stored
    shot(parts, 'parts-on')

    table = panel(2)
    expect(table.locator('.studio-margin')).to_have_count(1)
    table.get_by_role('button', name=OFFER, exact=True).click()
    expect(table.get_by_role('button', name=re.compile('^Undo'))).to_be_visible()
    cells = saved(page)[2]['table']['rows'][1]
    assert cells[1]['roundMatch'] == {'key': '3.33', 'places': 2} and 'roundMatch' not in cells[2], cells
    shot(table, 'table-on')
    cell = cards.nth(2).locator('.studio-table-editor table tr').nth(1).locator('td input').nth(1)

    count = panel(3)
    expect(count).to_contain_text('Key: 12')
    expect(count.locator('.studio-margin')).to_have_count(0)
    words = panel(4)
    expect(words).to_contain_text('A period at the end, or “a”, “an” or “the” in front, is also accepted.')
    expect(words.locator('.studio-margin')).to_have_count(0)
    shot(words, 'words')
    fits(page)

    # A reload keeps what was turned on.
    kept = saved(page)
    assert not errors, errors
    page.close()
    page, cards, errors = screen(browser, width, html, kept)
    number = panel(0, cards)
    expect(number.locator('.studio-margin').get_by_role('button', name=re.compile('^Undo'))).to_be_visible()
    expect(number).to_contain_text('Answers that round to 3.33 also count')
    expect(panel(1, cards).get_by_role('button', name=re.compile('^Undo'))).to_have_count(2)
    expect(panel(2, cards).get_by_role('button', name=re.compile('^Undo'))).to_have_count(1)
    # The approved card checks and can be added.
    cards.nth(0).locator('[data-approval]').check()
    trial = panel(0, cards)
    trial.get_by_role('button', name='Try an answer').click()
    box = trial.locator('.studio-question-preview input[type=text]')
    box.fill('3.333')
    trial.get_by_role('button', name='Check trial score').click()
    expect(trial).to_contain_text(re.compile(r'1\s*(/|of|out of)\s*1|100'))
    shot(trial, 'trial')
    # Editing a table key removes that cell's margin only.
    cell = cards.nth(2).locator('.studio-table-editor table tr').nth(1).locator('td input').first
    cell.fill('3.34')
    stored = saved(page)
    assert 'roundMatch' not in stored[2]['table']['rows'][1][1] and 'roundMatch' in stored[0], stored
    fits(page)
    assert not errors, errors
    page.close()


def main():
    # Each answer from the real engine starts a fresh PHP process.
    expect.set_options(timeout=60000)
    html = page_html()
    if SHOTS:
        SHOTS.mkdir(parents=True, exist_ok=True)
    with sync_playwright() as play:
        browser = play.chromium.launch()
        for width in (1180, 390):
            exercise(browser, width, html)
            print(f'Margin offer passed at {width}px')
        browser.close()


if __name__ == '__main__':
    main()
