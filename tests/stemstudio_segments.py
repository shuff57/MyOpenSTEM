"""Offline authoring through the real template with PHP previews and trial grading."""
import json
import os
from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions
from stemstudio_graph_question import engine, fixture

PROMPT = 'Select the two segments where the sunflower grows by 2 cm per week.'
MAKE, EDIT = 'Make a segment question', 'Edit segment question'


def graph():
    return dict(type='figurepoints', labels='ABCD', points=6, title='Hidden model',
                prompt='Plot these heights.', scoring='point',
                graph=dict(x=dict(label='Time (weeks)', min=0, max=4, step=1, divisions=1),
                           y=dict(label='Height (cm)', min=0, max=10, step=2, divisions=2),
                           locks=[[0, 4], [1, None], [2, None], [3, None]]),
                targets=[[0, 4, 1], [1, 6, 1], [2, 8, 1], [3, 8, 1]])


def preview(item):
    if item.get('graph', {}).get('mode') == 'segments':
        check = engine(item=item, preview=True)
        assert 'error' not in check, check
        assert all(t not in check['html'] for t in ('Hidden model', 'targets', 'scoring', 'Teacher key'))
        return {'check':check}
    return {'check':dict(points=item['points'], seeds=[2], html='Original')}


def button(scope, name):
    return scope.get_by_role('button', name=name, exact=True)


def choice(scope, name):
    return scope.locator('.fseg-choice[data-segment="'+name+'"]')


def fit(dialog):
    assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
    assert dialog.page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')


def exercise(browser, width):
    source = graph()
    page, saves, errors = load_questions(browser, width, [source], preview=preview)
    cards = page.locator('#studio-draft-questions > fieldset')
    undo = page.locator('#studio-undo-draft')
    redo = page.locator('#studio-redo-draft')
    activate = lambda el: el.tap() if width == 320 else el.click()
    dlg = page.locator('dialog[open]')
    prompt = dlg.get_by_label('Question for students')
    boards = dlg.locator('.fseg-board')
    add = button(dlg, 'Add segment question')

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]

    expect(cards).to_have_count(1)
    activate(button(cards.first, MAKE))
    expect(prompt).to_have_value('')
    expect(dlg).not_to_contain_text('Hidden model')
    fit(dlg)
    activate(add)
    expect(prompt).to_be_focused()
    prompt.fill(PROMPT)
    activate(add)
    expect(dlg).to_contain_text('Select the correct segments')
    page.keyboard.press('Escape')
    expect(dlg).to_contain_text('Unsaved changes')
    activate(button(dlg, 'Cancel'))
    expect(undo).to_be_disabled()
    assert not saves
    activate(button(cards.first, MAKE))
    prompt.fill(PROMPT)
    activate(choice(boards.first, 'BC'))
    activate(choice(boards.first, 'AB'))
    dlg.get_by_label('Students may select').select_option('one')
    expect(dlg).to_contain_text('Keep one correct segment')
    expect(dlg.get_by_label('Students may select')).to_have_value('many')
    dlg.get_by_role('combobox', name='Grading', exact=True).select_option('segment')
    dlg.get_by_label('AB shares').select_option('2')
    activate(button(dlg, 'Try as a student'))
    expect(boards).to_have_count(2)
    activate(choice(boards.last, 'AB'))
    expect(dlg).to_contain_text('66.67% credit · 0.6667 of 1 point')
    activate(choice(boards.last, 'CD'))
    expect(dlg).to_contain_text('0% credit')
    fit(dlg)
    activate(add)
    expect(cards).to_have_count(2)
    before, new = saved()
    assert before == source
    assert new['targets'] == [[1, 2], [2, 1]] and new['points'] == 1 and new['prompt'] == PROMPT
    assert new['worksheetImport'] and not new['approved'] and new['graph']['mode'] == 'segments'
    assert 'locks' not in new['graph'] and 'Hidden model' not in json.dumps(new)
    approving = cards.last.get_by_label('I checked the source')
    expect(approving).not_to_be_checked()
    live = page.locator('#studio-live')
    expect(live.locator('.fseg-board')).to_be_visible()
    fit(live)
    activate(choice(live, 'BC'))
    response = live.locator('input[data-trial-field="qn0"]')
    expect(response).to_have_value('BC')
    assert engine(item=new, responses={'qn0':'BC'})['parts'][0]['credit'] == 1 / 3
    activate(choice(live, 'AB'))
    expect(response).to_have_value('AB,BC')
    assert engine(item=new, responses={'qn0':'CB,BA'})['parts'][0]['credit'] == 1
    assert saved() == [source, new]
    approving.check()
    approved = saved()[-1]
    assert approved['approved']
    activate(button(cards.last, EDIT))
    activate(button(dlg, 'Save changes'))
    expect(approving).to_be_checked()
    assert saved()[-1] == approved
    activate(button(cards.last, EDIT))
    prompt.fill('Select the segment where growth stops.')
    activate(button(boards.first, 'Clear selection'))
    dlg.get_by_label('Students may select').select_option('one')
    activate(choice(boards.first, 'CD'))
    activate(button(dlg, 'Save changes'))
    changed = saved()[-1]
    assert changed['graph']['pick'] == 'one' and changed['scoring'] == 'all'
    assert changed['targets'] == [[3, 1]] and not changed['approved']
    expect(approving).not_to_be_checked()
    activate(undo)
    assert saved() == [source, approved]
    expect(approving).to_be_checked()
    activate(redo)
    assert saved() == [source, changed]
    assert not errors
    page.close()

    page, saves, errors = load_questions(browser, width, [changed], preview=preview)
    card = page.locator('#studio-draft-questions > fieldset')
    expect(card).to_contain_text('Teacher key · CD')
    expect(page.locator('#studio-live .fseg-board')).to_be_visible()
    activate(button(card, EDIT))
    dlg = page.locator('dialog[open]')
    expect(dlg.get_by_label('Students may select')).to_have_value('one')
    expect(choice(dlg, 'CD')).to_have_attribute('aria-pressed', 'true')
    expect(dlg.get_by_label('Question for students')).to_have_value(changed['prompt'])
    activate(button(dlg, 'Cancel'))
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    assert not errors and not saves, errors
    page.close()

    # Reopen a weighted graph with a large assigned value. Calculate credit
    # independently using the same student response in the native scorer.
    for points, targets, expected in [
        (9998, [[1, 2], [2, 1]], '33.33% credit · 3332.6667 of 9998 points'),
        (1, [[1, 57], [2, 3], [3, 100]], '1.88% credit · 0.0188 of 1 point'),
    ]:
        item = dict(new, points=points, targets=targets)
        page, saves, errors = load_questions(browser, width, [item], preview=preview)
        card = page.locator('#studio-draft-questions > fieldset')
        activate(button(card, EDIT))
        dlg = page.locator('dialog[open]')
        activate(button(dlg, 'Try as a student'))
        boards = dlg.locator('.fseg-board')
        expect(boards).to_have_count(2)
        activate(choice(boards.last, 'BC'))
        expect(dlg.locator('.segkey').last).to_have_text(expected)
        part = engine(item=item, responses={'qn0':'BC'})['parts'][0]
        assert part['points'] == points and part['credit'] == targets[1][1] / sum(t[1] for t in targets)
        fit(dlg)
        activate(button(dlg, 'Cancel'))
        assert not errors and not saves, errors
        page.close()


def from_drawing(browser, width):
    draft, images = fixture()
    assets = {'/assessment/qimages/'+key+'.png':value for key,value in images.items()}
    page, saves, errors = load_questions(browser,width,draft['questions'],assets=assets,preview=preview)
    cards = page.locator('#studio-draft-questions > fieldset')
    button(cards.first, MAKE).click()
    dlg = page.locator('dialog[open]')
    dlg.get_by_label('Question for students').fill('Choose the segment when the walker rests.')
    dlg.get_by_label('Students may select').select_option('one')
    choice(dlg, 'BC').click()
    button(dlg, 'Add segment question').click()
    expect(cards).to_have_count(2)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    original, item = saves[-1]
    assert original == draft['questions'][0]
    assert item['graph']['vertices'] == [[0,0],[2,20],[6,20],[10,40]]
    assert item['targets'] == [[2,1]] and item['labels']=='ABCD'
    assert not set(item).intersection({'diagram','referenceKey','number','sourcePage','units'})
    assert 'PRIVATE' not in json.dumps(item) and not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320, 1180):
            exercise(browser,width)
            from_drawing(browser,width)
            print(width,'segment editor, grading, preview, approval, Undo, reopening and worksheet copy passed')
        browser.close()
