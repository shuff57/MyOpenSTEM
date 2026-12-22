"""Synthetic local template searches, table duplication, edits and native scoring."""
import os

from playwright.sync_api import expect, sync_playwright

from stemstudio_figure_templates import check
from stemstudio_label_handoff import engine
from stemstudio_plot_copy import load_questions
from stemstudio_prism_grading_browser import php


def exercise(browser, width):
    questions = []
    page, saves, errors = load_questions(browser, width, questions)
    page.set_default_timeout(11000)
    page.locator('#studio-live-toggle').uncheck()
    picker = page.locator('#studio-picker')
    cards = page.locator('#studio-draft-questions > fieldset')
    search = picker.get_by_label('Search topics and objectives', exact=True)
    titles = picker.locator('#studio-results button strong')
    first_tile = picker.locator('#studio-results button').first

    def open_picker():
        page.locator('#studio-browse').click()
        expect(search).to_be_focused()

    def topic(query, title):
        search.fill(query)
        expect(titles.first).to_have_text(title)
        assert picker.evaluate('el => el.scrollWidth <= el.clientWidth+1')

    def choose(query, title):
        topic(query, title)
        first_tile.tap() if width < 500 else first_tile.press('Enter')
        expect(picker).to_be_hidden()
        expect(cards.last).to_be_focused()

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]

    open_picker()
    topic('linear functions', 'Graph a linear function')
    expect(titles.filter(has_text='Quadratic functions')).to_have_count(0)
    topic('IM1 solving equations', 'Solve a linear equation')
    topic('PHYSICS ohms law', 'Ohm’s law')
    topic('Anatomy pulmonary arteries', 'Blood vessels in two circuits')
    topic('CHEM balancing chemical equations', 'Balance an equation')
    topic('Biology cell membrane', 'Red blood cells in three saline solutions')
    expect(titles.nth(1)).to_have_text('A membrane that lets urea through')
    expect(titles.nth(2)).to_have_text('Cell functions')
    topic('Biology cell membrane matching', 'Cell functions')
    picker.get_by_role('combobox', name='Subject', exact=True).select_option(label='Biology')
    picker.get_by_role('combobox', name='Question format').select_option('table')
    choose('carbon dioxide photosynthesis', 'Matter in two cell processes')
    original = saved()[0]
    cards.first.get_by_role('button', name='Duplicate', exact=True).click()
    expect(cards).to_have_count(2)
    # Swap the first and third rows in the copy. Keep the matching answer
    # choices in both columns, and let the other questions retain their keys.
    def cell(card, row, col):
        return card.get_by_label(f'Answer, row {row}, column {col}', exact=True)

    duplicate = cards.nth(1)
    for row, label, plant, aerobic in [(1, 'Glucose', 'Produced', 'Consumed'),
                                        (3, 'Carbon dioxide', 'Consumed', 'Produced')]:
        duplicate.get_by_label(f'Row {row}, column 1', exact=True).fill(label)
        cell(duplicate, row, 2).fill(plant)
        cell(duplicate, row, 3).fill(aerobic)
    duplicate.get_by_label('Title', exact=True).fill('Products and reactants')
    expect(cell(cards.first, 1, 2)).to_have_value('Consumed')
    first, edited = saved()
    assert original == first and edited != first
    for query, title in [('biology punnett squares', 'Complete a Punnett square'),
                         ('algebra II quadratics', 'Quadratic roots'),
                         ('photosynthesis dropdown', 'Matter in two cell processes')]:
        open_picker()
        choose(query, title)
    duplicate.get_by_role('button', name='Move down', exact=True).click()
    expect(cards.nth(2).get_by_label('Title', exact=True)).to_have_value('Products and reactants')
    page.locator('#studio-undo-draft').click()
    expect(duplicate.get_by_label('Title', exact=True)).to_have_value('Products and reactants')
    page.locator('#studio-redo-draft').click()
    final = saved()
    assert len(final) == 5 and final[0] == final[4] == original and final[2] == edited
    assert not any(set(q) & {'templateIndex', 'formats', 'formatSummary', 'description'} for q in final)
    questions[:] = php('echo json_encode(stemStudioNormalizeDraft($draft));', {'questions': final})['questions']
    page.reload()
    expect(cards).to_have_count(5)
    for i, answer in [(0, 'Consumed'), (2, 'Produced'), (4, 'Consumed')]:
        expect(cell(cards.nth(i), 1, 2)).to_have_value(answer)
    assert not errors, errors
    page.close()

    # Derive dropdown IDs from each real rendered option. The compiled
    # questions must score the edited order independently of their copies.
    student = browser.new_page()
    student.context.set_offline(True)
    indices = [0, 2, 4]
    for i, rendered in zip(indices, check([questions[i] for i in indices], student=True)):
        student.set_content('<form>'+rendered['html']+'</form>')
        choices = student.locator('select')
        expect(choices).to_have_count(6)
        for order, expected in [('CPPCPC', [1]*6 if i != 2 else [0, 0, 1, 1, 0, 0]),
                                ('PCPCCP', [1]*6 if i == 2 else [0, 0, 1, 1, 0, 0])]:
            for j, letter in enumerate(order):
                choices.nth(j).select_option(label='Consumed' if letter == 'C' else 'Produced')
            answers = student.locator('form').evaluate('f=>Object.fromEntries(new FormData(f))')
            assert engine(questions[i], responses=answers)['raw'] == expected
    student.close()
    print(width, 'px topic searches, cloning, reordering, independent table edits and native scores passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for size in (320, 1180):
            exercise(browser, size)
        browser.close()
