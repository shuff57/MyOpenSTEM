"""Copy a case-sensitive answer key in the local teacher editor, reopen and grade."""
import os

from playwright.sync_api import expect, sync_playwright

from stemstudio_figure_templates import check
from stemstudio_label_controls import start, button, saved, grade
from stemstudio_label_handoff import engine
from stemstudio_plot_copy import load_questions
from stemstudio_prism_grading_browser import php


def normalize(items):
    return php('echo json_encode(stemStudioNormalizeDraft($draft));',
               {'title': 'Chemistry', 'questions': items})['questions']


def verify(item):
    cases = [
        (['Co', 'CO', 'OXYGEN'], [1, 1, 1]),
        (['CO', 'Co', 'oxygen'], [0, 0, 1]),
        (['Cobalt', 'Carbon monoxide', 'Dioxygen'], [1, 1, 1]),
        (['cobalt', 'carbon monoxide', 'dioxygen'], [0, 0, 1]),
    ]
    for answers, expected in cases:
        submitted = {f'qn100{i}': answer for i, answer in enumerate(answers)}
        result = engine(item, responses=submitted)
        assert result['raw'] == expected, (answers, result)


def exercise(browser, width):
    items = normalize([dict(
        type='multipart', prompt='Identify the substances at the markers.', title='PRIVATE HEADING', points=3,
        diagram=dict(id='cell-diagram', alt='A schematic with three markers.'),
        parts=[
            dict(type='string', points=1, prompt='1 ___', blankanswer='Co', blankalt1='Cobalt',
                 casesensitive=True, pin=dict(x=22, y=26)),
            dict(type='string', points=1, prompt='2 ___', blankanswer='CO', blankalt1='Carbon monoxide',
                 casesensitive=1, pin=dict(x=74, y=66)),
            dict(type='string', points=1, prompt='3 ___', blankanswer='Oxygen', blankalt1='Dioxygen',
                 casesensitive=False, pin=dict(x=26, y=75))])])
    page, saves, errors = load_questions(browser, width, items)
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(1)
    cases = (True, True, False)
    assert [field.is_checked() for field in cards.first.get_by_label('Case sensitive').all()] == list(cases)
    cards.first.get_by_role('button', name='Make a diagram labeling copy…').click()
    confirm = page.get_by_role('dialog', name='Check answer labels')
    dialog = page.get_by_role('dialog', name='Label this diagram')
    expect(dialog.or_(confirm)).to_be_visible()
    if confirm.is_visible():
        confirm.get_by_role('button', name='Use current labels').click()
    dialog.get_by_role('button', name='Use 3 saved answers').click()
    dialog.get_by_text('Alternatives and printed marker', exact=True).click()
    for i, strict in enumerate(cases):
        if i:
            dialog.get_by_role('button', name='Next', exact=True).click()
        expect(dialog.get_by_label('Match capitalization')).to_be_checked(checked=strict)
    dialog.get_by_label('Image description for students').fill('A schematic with three numbered markers.')
    dialog.get_by_label('Offer a draggable word bank to students').check()
    dialog.get_by_label('I checked each pin').check()
    dialog.get_by_role('button', name='Add labeling question').click()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    original, copied = normalize(saves[-1])
    assert original == items[0]
    assert [p.get('casesensitive') for p in copied['parts']] == ['1', '1', None]
    assert sorted(copied['diagram']['labels'].split(', ')) == ['CO', 'Co', 'Oxygen']
    items[:] = [original, copied]
    page.reload()
    expect(cards).to_have_count(2)
    assert [field.is_checked() for field in cards.last.get_by_label('Case sensitive').all()] == list(cases)
    assert not errors, errors
    page.close()
    for item, student in zip(items, check(items, student=True)):
        assert all(s not in student['html'] for s in ['PRIVATE HEADING', 'Cobalt', 'Carbon monoxide', 'Dioxygen'])
        verify(item)
    student, errors = start(browser, width, copied)
    expect(student.locator('.studio-label')).to_have_count(3)
    for i, label in enumerate(['Co', 'CO', 'Oxygen']):
        button(student, label).press('Enter')
        student.locator(f'#qn100{i}').press('Enter')
        saved(student, {i: label})
    grade(student, copied, {0, 1, 2})
    button(student, 'CO').press('Enter')
    student.locator('#qn1000').press('Enter')
    saved(student, {0: 'CO'})
    grade(student, copied, {1, 2})
    button(student, 'Undo label').click()
    saved(student, {0: 'Co'})
    grade(student, copied, {0, 1, 2})
    assert not errors, errors
    student.close()
    print(width, 'px: copied labels preserve case, alternate spellings and native grades after reopen')


if __name__ == '__main__':
    with sync_playwright() as api:
        browser = getattr(api, os.environ.get('BROWSER', 'chromium')).launch()
        for size in (320, 1180):
            exercise(browser, size)
        browser.close()
