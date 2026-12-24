"""Turn a written figure question into typed answers using local Studio fixtures."""
import os

from playwright.sync_api import expect, sync_playwright

from stemstudio_label_handoff import engine
from stemstudio_plot_copy import load_questions
from stemstudio_shared_blank import native


CONTEXT = 'Context from exercise 2 (for reference only)\r\nRead the mark ___ mm.\r\n\r\nQuestion\r\n'
GRID = 'Formula | Substitution | Answer\n___ | [blank] | ___'


def exercise(browser, width):
    def source(number, prompt):
        return dict(type='essay', worksheetImport=True, approved=True, points=2,
                    title=f'Page {number} · 1', sourcePage=number, sourceLabel='Synthetic',
                    prompt=prompt, referenceKey='PRIVATE', diagram=dict(id='cell-diagram', alt='A diagram.'))

    single = [
        ('Identify part A: [blank]', 'Identify part A: ___'),
        (CONTEXT+'Identify part B: __.', CONTEXT+'Identify part B: ___.'),
        (GRID+'\nName the cell type: _______', GRID+'\nName the cell type: ___'),
        ('Name the cell structure.', 'Name the cell structure. ___'),
    ]
    multiple = 'Identify part C: __ and part D: [blank].'
    rows = [source(i+1, prompt) for i, (prompt, _) in enumerate(single)]
    rows.extend([source(5, multiple), source(6, 'First length: ___ m. Second length: [blank] m.')])
    mixed = source(7, 'Use the model to answer both parts.')
    mixed.pop('referenceKey')
    mixed.update(type='multipart', parts=[
        dict(type='essay', points=1, prompt=CONTEXT+'Cell type: [blank]', referenceKey='Plant'),
        dict(type='essay', points=1, prompt=GRID+'\nNumber of nuclei: ___', referenceKey='1')])
    rows.extend([source(8, 'A'*1999), mixed])
    page, saves, errors = load_questions(browser, width, rows)
    cards = page.locator('#studio-draft-questions > fieldset')
    sync = page.locator('#studio-sync')
    expect(cards).to_have_count(len(rows))
    page.get_by_role('checkbox', name='Live preview').uncheck()

    def activate(scope, name):
        control = scope.get_by_role('button', name=name, exact=True)
        control.tap() if width < 500 else control.press('Enter')

    def approve(card):
        return card.get_by_label('I checked the source, response type and answer')

    def saved():
        expect(sync).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]

    for i, (_, prompt) in enumerate(single):
        card = cards.nth(i)
        activate(card, 'Make this a text answer')
        expect(card.get_by_label('Prompt with ___ for the blank', exact=True)).to_have_value(prompt.replace('\r\n', '\n'))
        expect(approve(card)).not_to_be_checked()
        card.get_by_label('Correct text', exact=True).fill('Plant')
        approve(card).check()
    converted = saved()
    for i, (_, prompt) in enumerate(single):
        item = converted[i]
        assert item['approved'] and item['prompt'] == prompt and item['referenceKey'] == 'PRIVATE', item
        assert item['pin'] == {'x': 50, 'y': 50} and item['points'] == 2
        result = native(item)
        assert not result['error'] and result['count'] == 1 and 'PRIVATE' not in result['view'], result
        assert engine(item, responses={'qn0': 'Plant'})['raw'] == [1]
        assert engine(item, responses={'qn0': 'Animal'})['raw'] == [0]

    for i, kind in [(4, 'text'), (5, 'number')]:
        card = cards.nth(i)
        activate(card, 'Make this a '+kind+' answer')
        group = card.get_by_role('group', name='Separate printed blanks')
        expect(group.locator('mark')).to_have_count(2)
        expect(approve(card)).to_be_disabled()
        expect(group.get_by_role('button', name='Split into separate answers')).to_be_visible()
        item = saved()[i]
        assert not item['approved'] and item['prompt'] == rows[i]['prompt'] and 'pin' not in item, item
        activate(page, 'Undo')
        expect(card.get_by_role('button', name='Make this a text answer')).to_be_visible()
        assert saved()[i] == rows[i]

    # A conversion must not leave a draft that is too long to publish.
    long = cards.nth(6)
    activate(long, 'Make this a text answer')
    expect(long.get_by_label('Prompt', exact=True)).to_be_focused()
    expect(page.locator('#studio-message')).to_contain_text('2,000')
    expect(approve(long)).to_be_checked()
    card = cards.last
    activate(card, 'Convert written answers')
    dialog = page.get_by_role('dialog', name='Convert written answers')
    dialog.get_by_label('Grading for part 1').select_option('string')
    dialog.get_by_label('Grading for part 2').select_option('number')
    activate(dialog, 'Apply answers')
    expect(dialog).to_have_count(0)
    expect(approve(card)).not_to_be_checked()
    approve(card).check()
    final = saved()
    assert final[:-1] == converted[:-1]
    a, b = final[-1]['parts']
    assert a['prompt'] == CONTEXT+'Cell type: ___' and a['blankanswer'] == 'Plant'
    assert b['prompt'] == mixed['parts'][1]['prompt'] and b['number'] == '1'
    result = native(final[-1])
    assert not result['error'] and result['count'] == 2, result
    assert engine(final[-1], responses={'qn1000': 'Plant', 'qn1001': '1'})['raw'] == [1, 1]
    rows[:] = final
    page.reload()
    expect(cards).to_have_count(len(rows))
    for i in range(len(single)):
        expect(approve(cards.nth(i))).to_be_checked()
        expect(cards.nth(i).get_by_label('Correct text', exact=True)).to_have_value('Plant')
    assert not errors, errors
    page.close()
    print(width, 'px: printed blanks, context, work grids, split, Undo, reopen and native grades passed')


if __name__ == '__main__':
    with sync_playwright() as api:
        browser = getattr(api, os.environ.get('BROWSER', 'chromium')).launch()
        for size in (320, 1180):
            exercise(browser, size)
        browser.close()
