"""Synthetic imported label tasks across autosave, review and native checks."""
import json
import os
import subprocess

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import ROOT, load_questions


def verify(rows):
    return json.loads(subprocess.check_output(
        [os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_label_context.php', '--draft'],
        cwd=ROOT, input=json.dumps({'questions': rows}).encode()))


def exercise(browser, width):
    prompt = 'The structures in this diagram are numbered. Name each structure.'
    art = {'id': 'cell-diagram', 'alt': 'Numbered structures.'}
    rows = [dict(type='string', title=f'Page 2 · {n}', prompt=prompt + '\n___', diagram=art,
                 worksheetImport=True, approved=True, points=1, blankanswer=f'PRIVATE {n}') for n in (1, 2)]
    rows.append(dict(type='essay', title='Page 3 · 2', worksheetImport=True, points=1,
                     prompt='The features are numbered. Identify each feature.\nLabel 2: ___',
                     referenceKey='PRIVATE 3', approved=True, diagram=art))
    page, saves, errors = load_questions(browser, width, rows)
    cards = page.locator('#studio-draft-questions > fieldset')
    panel = page.locator('#studio-worksheet-review')
    summary = panel.locator(':scope > summary')
    titles = panel.locator('.worksheet-review-list > details > summary')
    expect(cards).to_have_count(3)

    def save():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert 'PRIVATE' not in panel.evaluate('el=>el.outerHTML')
        assert 'PRIVATE' not in page.locator('#studio-worksheet-navigation').evaluate('el=>el.outerHTML')
        assert not errors, errors
        assert saves
        return verify(saves[-1])

    def approval(card):
        return card.get_by_label('I checked the source, response type and answer')

    def action(n, text):
        return panel.get_by_role('button', name=f'Question {n} · {text}', exact=True)

    def activate(button):
        if width < 500:
            button.tap()
        else:
            button.press('Enter')

    activate(summary)
    for index in range(3):
        activate(titles.nth(index))
    edit = 'Put the label number in the student prompt'
    expect(action(1, edit)).to_be_visible()
    expect(action(2, edit)).to_be_visible()
    cards.first.get_by_label('Title', exact=True).fill('Cell quiz')
    expect(approval(cards.first)).not_to_be_checked()
    for i in (0,1):
        expect(approval(cards.nth(i))).to_be_disabled()
        expect(cards.nth(i).locator('.studio-review-badge')).to_have_text('Needs review')
    expect(page.locator('#studio-filter-review')).to_have_text('Needs review only (2)')
    result = save()
    assert all('prompt' in row.get('error', '') for row in result[:2])
    assert result[2]['scoredParts'] == 0
    assert saves[-1][1:] == rows[1:]
    assert saves[-1][0]['blankanswer'] == rows[0]['blankanswer']

    for index in range(2):
        activate(action(index + 1, edit))
        card = cards.nth(index)
        field = card.get_by_label('Prompt with ___ for the blank', exact=True)
        expect(field).to_be_focused()
        field.fill(prompt + f'\nLabel {index + 1}: ___')
        expect(approval(card)).not_to_be_checked()
        expect(approval(card)).to_be_enabled()
        approval(card).check()
        expect(action(index + 1, edit)).to_have_count(0)
    result = save()
    assert [r['scoredParts'] for r in result] == [1, 1, 0]
    for index in range(2):
        assert f'Label {index + 1}:' in result[index]['html']
        assert saves[-1][index]['blankanswer'] == rows[index]['blankanswer']

    activate(page.locator('#studio-worksheet-navigation').get_by_role('button', name='Back to list'))
    expect(titles.nth(1)).to_be_focused()
    card = cards.last
    activate(card.get_by_role('button', name='Remove figure', exact=True))
    expect(approval(card)).not_to_be_checked()
    card.get_by_role('combobox', name='Type', exact=True).select_option('string')
    card.get_by_label('Correct text', exact=True).fill(rows[2]['referenceKey'])
    expect(approval(card)).to_be_disabled()
    expect(card.locator('.studio-review')).to_contain_text('Attach the labeled drawing')
    result = save()
    assert 'drawing' in result[2].get('error', '') and all('error' not in row for row in result[:2])
    drawing = action(3, 'Attach the labeled drawing')
    expect(drawing).to_be_visible()
    activate(drawing)
    expect(card.get_by_role('button', name='Insert figure', exact=True)).to_be_focused()
    assert panel.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    card.get_by_label('Prompt with ___ for the blank', exact=True).fill('Name a green plant organ.\n___')
    approval(card).check()
    expect(drawing).to_have_count(0)
    result = save()
    assert [r['scoredParts'] for r in result] == [1, 1, 1]
    assert '<img' not in result[2]['html']
    page.close()
    print(width, 'px renamed and detached label checks matched browser review and native grading')


def collision(browser, width, pinned=False):
    prompt = 'The structures in this diagram are numbered. Name each structure.'
    art = {'id':'cell-diagram', 'alt':'Numbered structures.'}
    rows = [dict(type='string', worksheetImport=True, title=f'Page 2 · {n}', sourcePage=2,
                 diagram=art, points=1, approved=True, blankanswer=f'PRIVATE {n}',
                 prompt=prompt + '\nLabel 1: ___') for n in (1,2)]
    if pinned:
        rows=[dict(row,prompt=prompt+'\n___',pin={'x':26,'y':40}) for row in rows]
        rows[0].update(verified=True,answerVerified=True,approved=False,verification='Original automatic check')
    rows.append(dict(rows[1], title='Page 2 · 3', prompt=prompt + '\nLabel 3: ___'))
    page, saves, errors = load_questions(browser, width, rows)
    cards = page.locator('#studio-draft-questions > fieldset')
    panel = page.locator('#studio-worksheet-review')
    entries = panel.locator('.worksheet-review-list > details')
    toggle = page.locator('#studio-filter-review')
    fields = cards.locator('[data-review-field=prompt]')
    approval = cards.get_by_label('I checked the source, response type and answer')
    count = page.locator('#studio-review-count')

    def activate(control):
        control.tap() if width < 500 else control.press('Enter')

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors, errors
        assert 'PRIVATE' not in panel.evaluate('el=>el.outerHTML')
        assert 'PRIVATE' not in page.locator('#studio-worksheet-navigation').evaluate('el=>el.outerHTML')
        assert saves[-1][0]==rows[0] and saves[-1][2]==rows[2]
        return saves[-1]

    expect(cards).to_have_count(3)
    expect(toggle).to_have_text('Needs review only (2)')
    expect(count).to_contain_text('0 automatically approved · 2 questions need review')
    activate(toggle)
    expect(fields.first).to_be_focused()
    activate(page.locator('#studio-next-review'))
    expect(fields.nth(1)).to_be_focused()
    expect(cards.last).to_be_hidden()
    activate(panel.locator(':scope > summary'))
    panel.get_by_label('Show imported questions').select_option('pending')
    expect(entries.last).to_be_hidden()
    for i in (0,1):
        expect(cards.nth(i)).to_be_visible()
        expect(approval.nth(i)).to_be_disabled()
        expect(approval.nth(i)).not_to_be_checked()
        expect(cards.nth(i).locator('.studio-review')).to_contain_text(f'Question {2-i} asks for the same position')
        expect(entries.nth(i).locator('summary')).to_contain_text('Needs review')
        activate(entries.nth(i).locator('summary'))
        expect(entries.nth(i).get_by_role('button',name='Go to approval')).to_have_count(0)
    assert not saves
    activate(entries.nth(1).get_by_role('button',name='Check the position also used in question 1'))
    if pinned:
        expect(cards.first.get_by_text('Original automatic check')).to_be_hidden()
        left=cards.nth(1).get_by_label('Left (%)',exact=True)
        expect(left).to_be_focused()
        left.fill('65')
        expect(count).to_contain_text('1 automatically approved · 1 question needs review')
    else:
        expect(fields.nth(1)).to_be_focused()
        fields.nth(1).fill(prompt + '\nLabel 2: ___')
        expect(approval.first).to_be_checked()
    expect(cards.first).to_be_hidden()
    expect(entries.first).to_be_hidden()
    expect(entries.nth(1)).to_be_visible()
    approve=approval.nth(1)
    expect(approve).to_be_enabled()
    expect(approve).not_to_be_checked()
    approve.check()
    expect(toggle).to_be_hidden()
    result=saved()
    if pinned:
        expect(approval.first).to_be_hidden()
        expect(cards.first.get_by_text('Original automatic check')).to_be_visible()
        assert result[1]['pin']=={'x':65,'y':40}
    else:
        assert [c['scoredParts'] for c in verify(result)]==[1,1,1]
    for _ in range(2):
        activate(page.locator('#studio-undo-draft'))
    expect(toggle).to_have_text('Needs review only (2)')
    expect(approval.first).to_be_disabled()
    expect(approve).to_be_disabled()
    assert saved()==rows
    if not pinned:
        alternate=cards.nth(1).get_by_label('Alternate answer',exact=True).last
        alternate.fill(rows[0]['blankanswer'].lower())
        expect(approval.first).to_be_enabled()
        expect(approval.first).to_be_checked()
        expect(approve).not_to_be_checked()
        approve.check()
        assert [c['scoredParts'] for c in verify(saved())]==[1,1,1]
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    page.close()
    print(width,'px duplicate', 'pins' if pinned else 'markers','review, navigation, unchanged siblings and Undo passed')


def grouped(browser, width):
    item = dict(type='multipart', points=2, title='Plant', worksheetImport=True, approved=True,
                prompt='Use the drawing to name each numbered structure.',
                diagram={'id':'cell-diagram', 'alt':'Numbered structures.'},
                parts=[dict(type='string', prompt='1 ___', blankanswer='PRIVATE A', points=1),
                       dict(type='string', prompt='Label 2: ___.', blankanswer='PRIVATE B', points=1)])
    page, saves, errors = load_questions(browser, width, [item])
    cards = page.locator('#studio-draft-questions > fieldset')
    approval = cards.get_by_label('I checked the source, response type and answer')

    def activate(control):
        control.tap() if width < 500 else control.press('Enter')

    def check():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors and saves[-1][0] == item
        assert 'PRIVATE' not in page.locator('#studio-worksheet-review').evaluate('el=>el.outerHTML')
        return verify(saves[-1])

    second = cards.first.locator('.studio-parts > fieldset').last.get_by_label('Prompt with ___ for the blank', exact=True)
    second.fill('#1) ___')
    expect(approval.first).to_be_disabled()
    expect(cards.first.locator('.studio-review')).to_contain_text('Parts 1 and 2 use the same printed label')
    expect(cards.first.locator('.studio-review')).not_to_contain_text('Question 1 asks')
    panel = page.locator('#studio-worksheet-review')
    activate(panel.locator(':scope > summary'))
    activate(panel.locator('.worksheet-review-list > details > summary').first)
    activate(panel.get_by_role('button', name='Check the printed label repeated in parts 1 and 2'))
    expect(second).to_be_focused()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    held = verify([dict(saves[-1][0], approved=True)])[0]
    assert 'same printed label' in held['error'] and 'PRIVATE' not in held['error']
    activate(page.locator('#studio-undo-draft'))
    expect(approval.first).to_be_checked()
    activate(cards.first.get_by_role('button', name='Duplicate', exact=True))
    expect(cards).to_have_count(2)
    expect(approval.last).to_be_checked()
    part = cards.last.locator('.studio-parts > fieldset').last
    part.get_by_label('Correct text', exact=True).fill('PRIVATE C')
    expect(approval.first).to_be_disabled()
    expect(approval.last).to_be_disabled()
    assert all('same position' in c.get('error', '') for c in check())
    activate(cards.last.get_by_role('button', name='Remove figure', exact=True))
    expect(approval.first).to_be_checked()
    expect(approval.last).to_be_disabled()
    accepted, held = check()
    assert accepted['scoredParts'] == 2 and 'drawing' in held.get('error','')
    activate(page.locator('#studio-undo-draft'))
    expect(approval.first).to_be_disabled()
    part.get_by_label('Alternate answer', exact=True).first.fill('PRIVATE B')
    expect(approval.first).to_be_checked()
    expect(approval.last).to_be_enabled()
    approval.last.check()
    assert [c['scoredParts'] for c in check()] == [2, 2]
    page.close()
    print(width, 'px grouped label duplication, image removal and recovery passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            grouped(browser, width)
            exercise(browser, width)
            collision(browser, width)
            collision(browser, width, pinned=True)
        browser.close()
