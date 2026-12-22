"""Offline precision choices with Studio's real preview and native PHP trial."""
import os

from playwright.sync_api import expect, sync_playwright

from stemstudio_graph_question import engine
from stemstudio_plot_copy import load_questions


def button(parent, name):
    return parent.get_by_role('button', name=name, exact=True)


def opened(browser, width, items):
    # Keep requests local, but send the actual edited question through the
    # same PHP preview and trial functions as a teacher uses.
    page, saves, errors = load_questions(browser, width, items, preview=lambda item: {
        'check': engine(item=item, preview=True)
    })
    page.route('**/*action=trialItem*', lambda route: route.fulfill(json=engine(**route.request.post_data_json)))
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(len(items))
    return page, cards, saves, errors


def activate(control):
    if control.page.viewport_size['width'] < 500:
        control.tap()
    else:
        control.press('Enter')


def trial(page, answer, expected):
    live = page.locator('#studio-live')
    field = live.locator('[data-trial-field=qn0]')
    expect(field).to_be_visible()
    field.fill(answer)
    activate(button(live, 'Check trial score'))
    expect(live.locator('.studio-trial [role=status]')).to_contain_text(f'{expected} of 3 points')


def saved(page, saves):
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    return saves[-1]


def panel(card):
    return card.get_by_text('Units and precision', exact=True)


def fits(card):
    assert card.page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert card.evaluate('el=>el.scrollWidth<=el.clientWidth+1')


def legacy(browser, width):
    # This is a valid answer with three significant figures. Reopening the
    # old draft must neither change its score nor silently discard a field.
    item = dict(type='number', title='Distance', points=3, worksheetImport=True, approved=True,
                prompt='How far did Sal walk? Include units with your answer.', referenceKey='20 m',
                number='20.0', units='m', tolerance='0.5', sigfigs='3')
    page, cards, saves, errors = opened(browser, width, [item])
    card = cards.first
    approval = card.get_by_label('I checked the source')
    tolerance = card.get_by_label('Absolute tolerance', exact=True)
    figures = card.get_by_label('Significant figures', exact=True)
    warning = card.get_by_text('The absolute tolerance is ignored.', exact=False)
    undo = page.locator('#studio-undo-draft')
    expect(tolerance).to_be_hidden()
    expect(warning).to_be_visible()
    expect(approval).to_be_checked()
    trial(page, '20.0 m', 3)
    trial(page, '20.1 m', 0)
    activate(panel(card))
    expect(tolerance).to_have_value('0.5')
    expect(figures).to_have_value('3')
    expect(figures).to_have_accessible_description('Significant figures determine the grade. '
        'The absolute tolerance is ignored. Choose which rule to keep. This clears the other field.')
    fits(card)
    expect(undo).to_be_disabled()
    assert not saves

    activate(button(card, 'Use tolerance only'))
    expect(tolerance).to_be_focused()
    expect(tolerance).to_have_value('0.5')
    expect(figures).to_have_value('')
    expect(approval).not_to_be_checked()
    expect(warning).not_to_be_visible()
    expect(card).to_contain_text('up to 0.5 m')
    edited = saved(page, saves)
    assert edited == [dict(item, approved=False, sigfigs='', verified=False, answerVerified=False)]
    trial(page, '19.5 m', 3)
    trial(page, '2050 cm', 3)
    trial(page, '20.5001 m', 0)
    assert len(saves) == 1
    activate(undo)
    assert saved(page, saves) == [item]
    expect(warning).to_be_visible()
    expect(undo).to_be_disabled()
    expect(approval).to_be_checked()
    activate(page.locator('#studio-redo-draft'))
    assert saved(page, saves) == edited
    expect(warning).not_to_be_visible()
    assert not errors, errors
    page.close()

    # Restore from the serialized edit in a separate Studio session.
    page, cards, saves, errors = opened(browser, width, edited)
    activate(panel(cards.first))
    expect(cards.first.locator('[data-tolerance]')).to_have_value('0.5')
    expect(cards.first.get_by_label('Significant figures')).to_have_value('')
    trial(page, '20.1 m', 3)
    assert not saves and not errors, (saves, errors)
    page.close()


def author(browser, width):
    item = dict(type='number', points=3, number='72.0', prompt='Give y to three significant figures.')
    page, cards, saves, errors = opened(browser, width, [item])
    card = cards.first
    activate(panel(card))
    tolerance = card.locator('[data-tolerance]')
    figures = card.get_by_label('Significant figures')
    by_digits = button(card, 'Use significant figures only')
    by_limit = button(card, 'Use tolerance only')
    expect(card).to_contain_text('Choose one rule')
    expect(by_digits).not_to_be_visible()
    tolerance.fill('0')
    expect(card).to_contain_text('Require an exact answer')
    for value in ('-1', 'NaN', '1e400', '1e-400', '0xFF', ' '):
        tolerance.fill(value)
        expect(tolerance).to_have_attribute('aria-invalid', 'true')
    tolerance.fill('2.5e-1')
    expect(tolerance).to_have_attribute('aria-invalid', 'false')
    for value in ('-1', '0', '13', '2.5', '03'):
        figures.fill(value)
        expect(figures).to_have_attribute('aria-invalid', 'true')
        expect(by_digits).to_be_disabled()
        expect(by_limit).to_be_enabled()
    figures.fill('3')
    expect(by_digits).to_be_enabled()
    expect(card).to_contain_text('The absolute tolerance is ignored')
    fits(card)
    both = saved(page, saves)
    assert both == [dict(item, tolerance='2.5e-1', sigfigs='3')]
    activate(by_digits)
    expect(figures).to_be_focused()
    expect(tolerance).to_have_value('')
    expect(card).to_contain_text('Include trailing zeros')
    expect(by_limit).not_to_be_visible()
    assert saved(page, saves) == [dict(item, tolerance='', sigfigs='3')]
    trial(page, '72.0', 3)
    trial(page, '72', 0)
    trial(page, '71.8', 0)
    activate(page.locator('#studio-undo-draft'))
    assert saved(page, saves) == both
    assert not errors, errors
    page.close()


def multipart(browser, width):
    left = dict(type='number', prompt='First', number='9.6', tolerance='0.05', sigfigs='2', points=1)
    right = dict(type='number', prompt='Second', number='4', tolerance='0', points=1)
    item = dict(type='multipart', points=2, prompt='Answer both.', parts=[left, right])
    page, cards, saves, errors = opened(browser, width, [item])
    card = cards.first
    first = card.locator('fieldset').first
    jump = card.get_by_role('group', name='Go to a part')
    expect(jump).to_contain_text('2 sig figs · tolerance ignored')
    activate(jump.get_by_role('button', name='Part 1 · 9.6'))
    expect(first.locator('[data-tolerance]')).to_be_focused()
    assert not saves
    activate(button(first, 'Use tolerance only'))
    expect(jump).not_to_contain_text('tolerance ignored')
    assert saved(page, saves) == [dict(item, parts=[dict(left, sigfigs=''), right])]
    assert not errors, errors
    page.close()


MEASUREMENT = 'Include units with your answer. Equivalent measurements are accepted.'
ANGLE = 'Give the angle in degrees as a number without the degree sign.'


def instruction_checks():
    # Use the compiled question, independent of the editor, import provenance
    # or a prior approval. A saved conflict is editable but cannot be assigned.
    distance = dict(type='number', prompt='How far did Sal walk?\n'+MEASUREMENT, number='20', points=1)
    angle = dict(type='number', prompt='Find y.\n'+ANGLE, number='72', units='m', points=1)
    text = dict(type='string', prompt='Name the shape ___', blankanswer='triangle', points=1)
    for item in (distance, dict(distance, units='   ', approved=True, worksheetImport=True), angle):
        assert 'Required units' in engine(item=item)['error']
    for item in (dict(distance, units='m'), dict(angle, units=''), dict(angle, prompt='Find the length in metres.')):
        assert engine(item=item)['scoredParts'] == 1
    pair = dict(type='multipart', prompt='Respond to both.', points=2, parts=[text, distance])
    assert 'Part 2' in engine(item=pair)['error']
    shared = dict(pair, prompt=distance['prompt'], parts=[text, dict(distance, prompt='Distance')])
    assert 'Part 2' in engine(item=shared)['error']
    assert engine(item=dict(shared, parts=[text, dict(shared['parts'][1], units='m')]))['scoredParts'] == 2
    # A directive qualified for one part is not a rule for the whole set.
    scoped = dict(pair, prompt='For part 1 only: '+MEASUREMENT, parts=[
        dict(distance, units='m'), dict(angle, units='', prompt='Number of sides')])
    assert engine(item=scoped)['scoredParts'] == 2
    assert engine(item=dict(scoped, prompt='Part A:\r\n'+MEASUREMENT))['scoredParts'] == 2


def instruction_edits(browser, width):
    prompt = 'How far did Sal walk?\n'+MEASUREMENT
    item = dict(type='number', points=3, number='20', prompt=prompt, units='m', tolerance='0',
                worksheetImport=True, approved=True)
    page, cards, saves, errors = opened(browser, width, [item])
    card = cards.first
    activate(panel(card))
    units = card.get_by_label('Required units', exact=True)
    question = card.get_by_label('Prompt', exact=True)
    warning = card.locator('.studio-error').filter(has_text='Required units')
    units.fill('')
    expect(card.get_by_label('I checked the source')).not_to_be_checked()
    expect(warning).to_be_visible()
    expect(units).to_have_attribute('aria-invalid', 'true')
    expect(question).to_have_value(prompt)
    activate(panel(card))
    expect(warning).to_be_visible()
    edited = saved(page, saves)
    assert edited[0]['units'] == '' and edited[0]['prompt'] == prompt
    assert not errors, errors
    page.close()

    page, cards, saves, errors = opened(browser, width, edited)
    card = cards.first
    warning = card.locator('.studio-error').filter(has_text='Required units')
    expect(warning).to_be_visible()
    question = card.get_by_label('Prompt', exact=True)
    question.fill('Give the distance in metres as a number.')
    expect(warning).to_be_hidden()
    trial(page, '20', 3)
    question.fill(prompt)
    expect(warning).to_be_visible()
    activate(panel(card))
    units = card.get_by_label('Required units', exact=True)
    units.fill('m')
    expect(warning).to_be_hidden()
    trial(page, '2000 cm', 3)
    trial(page, '20', 0)
    question.fill('Find x.\n'+ANGLE)
    expect(warning).to_be_visible()
    units.fill('')
    expect(warning).to_be_hidden()
    activate(page.locator('#studio-undo-draft'))
    expect(warning).to_be_visible()
    assert not errors, errors
    page.close()

    parts = [dict(type='number', prompt='First', number='10', units='m', points=1),
             dict(type='number', prompt='Second', number='20', points=1)]
    page, cards, saves, errors = opened(browser, width, [
        dict(type='multipart', prompt='Read both distances.', points=2, parts=parts)])
    shared = cards.first.get_by_label('Prompt', exact=True).first
    parts = cards.first.locator('.studio-parts > fieldset')
    warning = lambda part: part.locator('.studio-error').filter(has_text='Required units')
    shared.fill('Read both distances.\n'+MEASUREMENT)
    expect(warning(parts.first)).to_be_hidden()
    expect(warning(parts.last)).to_be_visible()
    shared.fill('For part 1 only: '+MEASUREMENT)
    expect(warning(parts.last)).to_be_hidden()
    shared.fill('For part 1 only:\n'+MEASUREMENT)
    expect(warning(parts.last)).to_be_hidden()
    activate(panel(parts.first))
    parts.first.get_by_label('Require this exact unit symbol').check()
    exact_warning = parts.first.get_by_text('The prompt accepts equivalent measurements.', exact=False)
    shared.fill('For part 2 only:\n'+MEASUREMENT)
    expect(exact_warning).to_be_hidden()
    shared.fill('Read both distances.\n'+MEASUREMENT)
    expect(exact_warning).to_be_visible()
    shared.fill('For part 2 only: '+MEASUREMENT)
    expect(exact_warning).to_be_hidden()
    parts.last.get_by_label('Prompt', exact=True).fill('Second\n'+MEASUREMENT)
    expect(warning(parts.last)).to_be_visible()
    assert not errors, errors
    page.close()


def literal_units(browser, width):
    prompt = 'Enter the final volume as a number followed by mL in the same answer.'
    item = dict(type='number', points=3, number='65', prompt=prompt, units='mL', tolerance='0',
                exactUnit=True, worksheetImport=True, approved=True)
    page, cards, saves, errors = opened(browser, width, [item])
    card = cards.first
    trial(page, '65.00 mL', 3)
    trial(page, '65 ml', 0)
    trial(page, '0.065 L', 0)
    activate(panel(card))
    exact = card.get_by_label('Require this exact unit symbol')
    expect(exact).to_be_checked()
    expect(card.get_by_text('Students must type mL', exact=False)).to_be_visible()
    fits(card)
    assert not saves
    card.get_by_label('Prompt', exact=True).fill('Give the volume.\n'+MEASUREMENT)
    warning = card.get_by_text('The prompt accepts equivalent measurements.', exact=False)
    expect(warning).to_be_visible()
    expect(card.get_by_label('I checked the source')).not_to_be_checked()
    changed = saved(page, saves)[0]
    assert 'equivalent measurements' in engine(item=dict(changed,approved=True))['error']
    exact.uncheck()
    expect(warning).to_be_hidden()
    restored = saved(page, saves)[0]
    assert 'exactUnit' not in restored and restored['units']=='mL'
    expect(card.get_by_text('Equivalent measurements are accepted.', exact=True)).to_be_visible()
    trial(page, '0.065 L', 3)
    assert not errors, errors
    page.close()

    page, cards, saves, errors = opened(browser, width, [restored])
    card = cards.first
    activate(panel(card))
    exact = card.get_by_label('Require this exact unit symbol')
    expect(exact).not_to_be_checked()
    card.get_by_label('Prompt', exact=True).fill(prompt)
    exact.check()
    assert saved(page,saves)[0]['exactUnit']
    field = card.get_by_label('Required units',exact=True)
    field.fill('mL/s')
    expect(field).to_have_attribute('aria-invalid','true')
    expect(card.get_by_text('Enter a supported symbol',exact=False)).to_be_visible()
    fits(card)
    field.fill('L')
    expect(field).to_have_attribute('aria-invalid','true')
    expect(card.get_by_text('The unit symbol in the prompt differs',exact=False)).to_be_visible()
    assert 'differs from Required units' in engine(item=dict(saved(page,saves)[0],approved=True))['error']
    field.fill('mL')
    expect(field).to_have_attribute('aria-invalid','false')
    trial(page, '0.065 L', 0)
    trial(page, '65mL', 3)
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    instruction_checks()
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            legacy(browser, width)
            author(browser, width)
            multipart(browser, width)
            instruction_edits(browser, width)
            literal_units(browser, width)
            print(width, 'px precision choices, native trial, approval, reload, Undo and Redo passed')
        browser.close()
