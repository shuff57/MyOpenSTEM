"""Approval cannot depend on the order of imported questions."""
import os

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions


def question(index, prompt, answer):
    return dict(worksheetImport=True, approved=True, title=f'Page 1 · {index}', sourceLabel='Garden.pdf',
                points=1, prompt=prompt, type='number', number=str(answer), tolerance='0', sourcePage=1)


def exercise(browser, width):
    first = question(1, 'How much is 12 divided by 2?', 6)
    first['referenceKey'] = 'PRIVATE working'
    second = question(2, 'Using your answer from question 1, double it.', 12)
    third = question(3, 'What is four times five?', 20)
    page, saves, errors = load_questions(browser, width, [first, second, third], source_label='Garden.pdf')
    cards = page.locator('#studio-draft-questions > fieldset')
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')
    panel = page.locator('#studio-worksheet-review')
    expect(cards).to_have_count(3)

    def approve(card):
        return card.get_by_role('checkbox', name='I checked the source, response type and answer', exact=True)

    def button(card, label):
        return card.get_by_role('button', name=label, exact=True)

    def activate(control):
        control.tap() if width < 500 else control.press('Enter')

    def selected(field):
        expect(field).to_be_focused()
        return field.evaluate('el=>el.value.slice(el.selectionStart,el.selectionEnd)')

    def saved():
        expect(sync).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]

    dependent = cards.nth(1)
    expect(approve(cards.first)).to_be_checked()
    expect(approve(dependent)).to_be_disabled()
    expect(approve(dependent)).not_to_be_checked()
    expect(approve(cards.last)).to_be_checked()
    activate(dependent.get_by_text('Check the related student prompt', exact=True))
    expect(dependent).to_contain_text(first['prompt'])
    expect(dependent).not_to_contain_text('PRIVATE working')
    activate(button(dependent, 'Select reference in prompt'))
    prompt = dependent.get_by_label('Prompt', exact=True)
    assert selected(prompt) == 'Using your answer from question 1'
    expect(undo).to_be_disabled()
    assert not saves

    activate(button(cards.first, 'Move down'))
    assert [q['approved'] for q in saved()] == [False, True, True]
    expect(approve(cards.first)).to_be_disabled()
    activate(button(cards.nth(1), 'Remove question'))
    assert [q['approved'] for q in saved()] == [False, True]
    expect(cards.first.get_by_text('Check the related student prompt', exact=True)).to_be_hidden()
    expect(approve(cards.first)).to_be_disabled()
    expect(approve(cards.last)).to_be_checked()
    activate(panel.locator(':scope > summary'))
    activate(panel.locator('.worksheet-review-list > details > summary').first)
    activate(button(panel, 'Question 1 · Replace the reference to another question'))
    prompt = cards.first.get_by_label('Prompt', exact=True)
    assert selected(prompt) == 'Using your answer from question 1'
    expect(approve(cards.first)).to_be_disabled()
    updated = 'A tray holds six seedlings. How many seedlings fit in two trays?'
    prompt.fill(updated)
    expect(approve(cards.first)).to_be_enabled()
    expect(approve(cards.first)).not_to_be_checked()
    approve(cards.first).check()
    after = saved()
    assert after[0]['approved'] and after[0]['prompt'] == updated and after[0]['number'] == '12'
    assert after[1] == third
    activate(undo)
    expect(approve(cards.first)).not_to_be_checked()
    expect(approve(cards.first)).to_be_enabled()
    activate(undo)
    expect(prompt).to_have_value(second['prompt'])
    expect(approve(cards.first)).to_be_disabled()
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not errors, errors
    page.close()

    # A second approval hold must survive correction of the first one.
    multi = dict(type='multipart', title='Page 1 · 3', prompt='Work here ___.', worksheetImport=True,
                 approved=True, points=2, parts=[
                     dict(type='number', points=1, prompt='How many hours in a day?', number='24'),
                     dict(type='number', points=1, prompt='First read the graph.\r\nIn exercise 2, double the time.', number='48')])
    page, saves, errors = load_questions(browser, width, [multi])
    card = page.locator('#studio-draft-questions > fieldset').first
    expect(approve(card)).to_be_disabled()
    card.locator('[data-review-field=prompt]').first.fill('Work on separate paper.')
    expect(approve(card)).to_be_disabled()
    activate(button(card, 'Select reference in prompt'))
    second_prompt = card.locator('.studio-parts > fieldset').last.get_by_label('Prompt', exact=True)
    assert selected(second_prompt) == 'In exercise 2'
    second_prompt.fill('How many hours are there in two days?')
    expect(approve(card)).to_be_enabled()
    expect(approve(card)).not_to_be_checked()
    second_prompt.fill('Use the answer to question 1.')
    expect(approve(card)).to_be_disabled()
    assert not errors, errors
    page.close()

    # The rewrite tool works on a separate copy and copies only the selected
    # givens. Rejoining a part must leave the sibling key and points intact.
    prior = question(1, 'A box holds 12 pens. How many pairs can you make?', 6)
    prior['referenceKey'] = 'PRIVATE working'
    later = question(2, 'Using your answer from question 1, count the pens in two boxes. ___', 24)
    for part in (False, True):
        dependent = later if not part else dict(
            type='multipart', points=4, title='Page 1 · 2', worksheetImport=True, sourcePage=1,
            sourceLabel='Garden.pdf', prompt='Use complete sentences.', approved=True,
            parts=[dict(type='essay', points=3, prompt='Describe the package.', referenceKey='PRIVATE rubric'),
                   dict(type='number', points=1, prompt=later['prompt'], number='24', tolerance='0')])
        page, saves, errors = load_questions(browser, width, [prior, dependent], source_label='Garden.pdf')
        cards=page.locator('#studio-draft-questions > fieldset')
        sync=page.locator('#studio-sync')
        card=cards.nth(1)
        editor=card.locator('.studio-parts > fieldset').last if part else card
        prompt=editor.get_by_label('Prompt',exact=True)
        expect(approve(card)).to_be_disabled()
        activate(card.get_by_text('Check the related student prompt',exact=True))
        start=button(card,'Rewrite with context…')
        activate(start)
        dialog=page.get_by_role('dialog',name='Rewrite '+('part 2' if part else 'question')+' with context')
        expect(dialog).to_be_visible()
        assert 'PRIVATE' not in dialog.inner_html()
        given=dialog.get_by_label('Related student prompt')
        edited=dialog.get_by_label('Revised student prompt')
        apply=button(dialog,'Apply prompt')
        assert selected(edited)=='Using your answer from question 1'
        expect(apply).to_be_disabled()
        expect(given).to_have_value(prior['prompt'])
        expect(given).not_to_be_editable()
        edited.fill('A separate problem? ___')
        expect(apply).to_be_enabled()
        page.keyboard.press('Escape')
        expect(start).to_be_focused()
        expect(prompt).to_have_value(later['prompt'])
        assert not saves
        activate(start)
        activate(button(dialog,'Insert selected text'))
        expect(dialog.get_by_role('status')).to_contain_text('Select the text')
        given.evaluate('e=>{e.focus(); e.setSelectionRange(0,e.value.indexOf(".")+1)}')
        activate(button(dialog,'Insert selected text'))
        expect(edited).to_have_value('A box holds 12 pens., count the pens in two boxes. ___')
        edited.fill('A box holds 12 pens. Count the pens in two boxes.')
        expect(apply).to_be_disabled()
        expect(dialog.get_by_role('status')).to_contain_text('answer blanks')
        final='A box holds 12 pens. Count the pens in two boxes. ___'
        edited.fill(final)
        expect(apply).to_be_enabled()
        assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
        activate(apply)
        expect(prompt).to_be_focused()
        expect(approve(card)).to_be_enabled()
        expect(approve(card)).not_to_be_checked()
        after=saved()
        assert after[0]==prior and after[1]['points']==dependent['points']
        current=after[1]['parts'][1] if part else after[1]
        assert current['prompt']==final and current['number']=='24'
        if part:
            assert after[1]['parts'][0]==dependent['parts'][0]
        activate(page.locator('#studio-undo-draft'))
        expect(prompt).to_have_value(later['prompt'])
        expect(approve(card)).to_be_disabled()
        # A concurrent editor update cannot replace the source excerpt while
        # an old prompt is open. Simulate it behind the modal.
        activate(card.get_by_text('Check the related student prompt',exact=True))
        activate(start)
        edited.fill(final)
        cards.first.get_by_label('Prompt',exact=True).evaluate('''el=>{
            el.value='A carton holds 8 pencils.';
            el.dispatchEvent(new Event('input',{bubbles:true}));
        }''')
        activate(apply)
        expect(dialog.get_by_role('status')).to_contain_text('A question changed')
        expect(apply).to_be_disabled()
        activate(button(dialog,'Cancel'))
        expect(prompt).to_have_value(later['prompt'])
        expect(approve(card)).to_be_disabled()
        assert not errors, errors
        page.close()

    # A split question can still cite its own printed number. No part is
    # implied by that number, so selection and insertion are separate.
    original = 'Using the value from question 7, find the cost of 5 tickets. ___'
    group = dict(type='multipart', worksheetImport=True, approved=True, points=6, title='Page 1 · 7)',
                 sourcePage=1, sourceLabel='Garden.pdf', prompt='Use the ticket prices.', parts=[
                     dict(type='essay', points=2, prompt='A day pass costs $15. Describe a discount.',
                          referenceKey='PRIVATE explanation', rubric='PRIVATE rubric'),
                     dict(type='number', points=1, prompt='A ticket costs $3. Find the cost for 2 people. ___',
                          number='6', referenceKey='PRIVATE working'),
                     dict(type='number', points=3, prompt=original, number='15', tolerance='0')])
    page, saves, errors = load_questions(browser, width, [group], source_label='Garden.pdf')
    card = page.locator('#studio-draft-questions > fieldset').first
    sync = page.locator('#studio-sync')
    prompt = card.locator('.studio-parts > fieldset').last.get_by_label('Prompt', exact=True)
    details = card.get_by_text('Check the other parts', exact=True)
    start = button(card, 'Rewrite with context…')
    dialog = page.get_by_role('dialog', name='Rewrite part 3 with context')
    picker = dialog.get_by_label('Source part', exact=True)
    given = dialog.get_by_label('Selected part prompt', exact=True)
    edited = dialog.get_by_label('Revised student prompt', exact=True)
    insert = button(dialog, 'Insert selected text')
    apply = button(dialog, 'Apply prompt')
    expect(approve(card)).to_be_disabled()
    expect(card).to_contain_text('Part 3 refers to this question’s own printed number')
    activate(details)
    activate(start)
    expect(picker).to_have_value('')
    expect(given).to_have_value('')
    expect(given).not_to_be_editable()
    expect(insert).to_be_disabled()
    expect(apply).to_be_disabled()
    expect(picker.locator('option')).to_have_text(['Choose a part', 'Part 1', 'Part 2'])
    assert selected(edited) == 'Using the value from question 7'
    for n in (1, 2):
        picker.select_option(label=f'Part {n}')
        expect(given).to_have_value(group['parts'][n-1]['prompt'])
        expect(edited).to_have_value(original)
        assert 'PRIVATE' not in dialog.inner_html() and 'PRIVATE' not in given.input_value()
    activate(insert)
    expect(dialog.get_by_role('status')).to_contain_text('Select the text')
    given.evaluate('e=>{e.focus();e.setSelectionRange(0,e.value.indexOf("."))}')
    activate(insert)
    expect(edited).to_have_value('A ticket costs $3, find the cost of 5 tickets. ___')
    expect(prompt).to_have_value(original)
    expect(approve(card)).to_be_disabled()
    assert not saves
    activate(button(dialog, 'Cancel'))
    expect(prompt).to_have_value(original)
    assert not saves

    activate(start)
    expect(picker).to_have_value('')
    picker.select_option(label='Part 2')
    final = 'A ticket costs $3. Find the cost of 5 tickets. ___'
    edited.fill(final)
    expect(apply).to_be_enabled()
    assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    activate(apply)
    expect(prompt).to_be_focused()
    expect(approve(card)).to_be_enabled()
    expect(approve(card)).not_to_be_checked()
    after = saved()[0]
    assert after['parts'][:2] == group['parts'][:2] and after['points'] == 6
    assert after['parts'][2] == dict(group['parts'][2], prompt=final)
    activate(page.locator('#studio-undo-draft'))
    expect(prompt).to_have_value(original)
    expect(approve(card)).to_be_disabled()
    activate(page.locator('#studio-redo-draft'))
    expect(prompt).to_have_value(final)
    expect(approve(card)).not_to_be_checked()
    activate(page.locator('#studio-undo-draft'))
    activate(details)
    activate(start)
    picker.select_option(label='Part 2')
    edited.fill(final)
    card.locator('.studio-parts > fieldset').nth(1).get_by_label('Prompt', exact=True).evaluate(
        "e=>{e.value='A ticket costs $5. Find the cost for 2 people. ___';"
        "e.dispatchEvent(new Event('input',{bubbles:true}))}")
    activate(apply)
    expect(dialog.get_by_role('status')).to_contain_text('A question changed')
    for control in (picker, insert, apply):
        expect(control).to_be_disabled()
    activate(button(dialog, 'Cancel'))
    expect(prompt).to_have_value(original)
    expect(approve(card)).to_be_disabled()
    assert not errors, errors
    page.close()

    # A long table is useful without copying any of its private answer
    # objects. Selecting a row only stages a choice in a separate dialog.
    rows = [['Tray', 'Length (cm)', 'Length (cm)', 'Plant']]
    for n in range(1, 41):
        rows.append([f'Tray {n}', str(n - 1), dict(answer='PRIVATE', accept=['PRIVATE alternate']),
                     dict(answer='PRIVATE', options=['PRIVATE', 'PRIVATE choice'], label='PRIVATE')])
    table = dict(type='table', table=dict(rows=rows), title='Page 1 · 1)', points=40, sourcePage=1,
                 sourceLabel='Garden.pdf', worksheetImport=True, approved=True, referenceKey='PRIVATE',
                 prompt='Record a second measurement for each tray.')
    followup = question(2, 'Using the table from question 1, double the first length of tray 40. ___', 78)
    questions = [table, followup]
    page, saves, errors = load_questions(browser, width, questions, source_label='Garden.pdf')
    cards = page.locator('#studio-draft-questions > fieldset')
    sync = page.locator('#studio-sync')
    card = cards.last
    prompt = card.get_by_label('Prompt', exact=True)
    details = card.get_by_text('Check the related student prompt', exact=True)
    start = button(card, 'Rewrite with context…')
    activate(details)
    activate(start)
    dialog = page.get_by_role('dialog', name='Rewrite question with context')
    picker = dialog.get_by_label('Select table facts', exact=True)
    facts = dialog.get_by_label('Printed table givens', exact=True)
    insert = button(dialog, 'Insert selected givens')
    edited = dialog.get_by_label('Revised student prompt', exact=True)
    apply = button(dialog, 'Apply prompt')
    notice = dialog.get_by_role('status')
    expect(approve(card)).to_be_disabled()
    expect(facts).not_to_be_editable()
    expect(apply).to_be_disabled()
    assert 'PRIVATE' not in dialog.inner_html() and 'PRIVATE' not in facts.input_value()
    expected = [f'Row {n}. Tray: Tray {n} · Length (cm) (column 2): {n - 1}' for n in range(1, 41)]
    assert facts.input_value().splitlines() == expected
    assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    activate(insert)
    expect(notice).to_contain_text('Select a row')
    picker.select_option(label='All rows with givens')
    activate(insert)
    expect(notice).to_contain_text('2,000')
    expect(edited).to_have_value(followup['prompt'])
    picker.select_option(label='Row 40')
    expect(facts).to_have_value(expected[-1])
    expect(edited).to_have_value(followup['prompt'])
    activate(insert)
    expect(edited).to_have_value(expected[-1]+', double the first length of tray 40. ___')
    expect(apply).to_be_enabled()
    activate(insert)
    expect(notice).to_contain_text('already')
    assert edited.input_value().count(expected[-1]) == 1
    picker.select_option(label='Row 3')
    activate(insert)
    assert edited.input_value().startswith(expected[-1] + '\n' + expected[2])
    assert not saves
    activate(button(dialog, 'Cancel'))
    expect(prompt).to_have_value(followup['prompt'])
    expect(approve(card)).to_be_disabled()
    assert not saves

    activate(start)
    picker.select_option(label='Row 40')
    facts.evaluate('el=>el.setSelectionRange(el.value.indexOf("Length"),el.value.length)')
    activate(insert)
    assert edited.input_value().startswith('Length (cm) (column 2): 39,')
    final = 'Tray 40. '+edited.input_value().replace(', double', '. Double')
    edited.fill(final)
    activate(apply)
    expect(approve(card)).to_be_enabled()
    expect(approve(card)).not_to_be_checked()
    after = saved()
    assert after[0] == table and after[1]['prompt'] == final
    assert after[1]['number'] == '78' and after[1]['points'] == 1
    activate(page.locator('#studio-undo-draft'))
    expect(approve(card)).to_be_disabled()
    expect(prompt).to_have_value(followup['prompt'])
    activate(page.locator('#studio-redo-draft'))
    expect(approve(card)).to_be_enabled()
    questions[:] = saved()
    page.reload()
    expect(prompt).to_have_value(final)
    expect(approve(card)).not_to_be_checked()
    expect(approve(cards.first)).to_be_checked()
    assert not errors, errors
    page.close()

    # A changed given invalidates the detached selection even if the prior
    # prompt, worksheet label, points and answer keys all stayed the same.
    page, saves, errors = load_questions(browser, width, [table, followup], source_label='Garden.pdf')
    cards = page.locator('#studio-draft-questions > fieldset')
    card = cards.last
    activate(card.get_by_text('Check the related student prompt', exact=True))
    activate(button(card, 'Rewrite with context…'))
    dialog = page.get_by_role('dialog', name='Rewrite question with context')
    dialog.get_by_label('Select table facts', exact=True).select_option(label='Row 40')
    activate(button(dialog, 'Insert selected givens'))
    cards.first.get_by_label('Row 40, column 2', exact=True).evaluate(
        "el=>{el.value='48';el.dispatchEvent(new Event('input',{bubbles:true}))}")
    activate(button(dialog, 'Apply prompt'))
    expect(dialog.get_by_role('status')).to_contain_text('A question changed')
    expect(button(dialog, 'Insert selected givens')).to_be_disabled()
    expect(button(dialog, 'Apply prompt')).to_be_disabled()
    activate(button(dialog, 'Cancel'))
    expect(card.get_by_label('Prompt', exact=True)).to_have_value(followup['prompt'])
    expect(approve(card)).to_be_disabled()
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as p:
        engine = os.environ.get('BROWSER', 'chromium')
        browser = getattr(p, engine).launch()
        for width in (320, 1180):
            exercise(browser, width)
            print(engine, width, 'approval, edit, removal, navigation, Undo, multipart and table references passed')
        browser.close()
