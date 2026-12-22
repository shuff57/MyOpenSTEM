"""Repair synthetic merged worksheet answers with the real editor and native scorer."""
import os

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions
from stemstudio_shared_blank import native


def exercise(browser, width):
    number = dict(worksheetImport=True, approved=True, title='Page 2 · 3', sourceLabel='Relay.pdf',
                  sourcePage=2, librarySection='Kinematics', type='number', points=2, number='12', tolerance='0', referenceKey='PRIVATE',
                  sourceWarning='Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.',
                  prompt='At 3 m/s, find each distance.\r\nAfter 2 s ___ m. After 4 s [blank] m. After 6 s ___ m.')
    expression = dict(worksheetImport=True, approved=True, title='Page 3 · 4', type='numfunc', points=3,
                      expression='2x', variables='x', domainmin='-2', domainmax='10',
                      prompt='Simplify. a) x+x = ___   b) 3x+x = [blank]   c) x+x+x = ___')
    for item in [number, expression]:
        blocked = native(item)
        assert 'one graded field' in blocked['error'] and blocked['checked'] and not blocked['approved'], blocked
    page, saves, errors = load_questions(browser, width, [number, expression])
    cards = page.locator('#studio-draft-questions > fieldset')
    sync = page.locator('#studio-sync')
    panel = page.locator('#studio-worksheet-review')
    undo = page.locator('#studio-undo-draft')
    redo = page.locator('#studio-redo-draft')

    def approve(card):
        return card.get_by_role('checkbox', name='I checked the source, response type and answer', exact=True)

    def button(card, label):
        return card.get_by_role('button', name=label, exact=True)

    def activate(control):
        control.tap() if width < 500 else control.press('Enter')

    def check_selection(prompt):
        expect(prompt).to_be_focused()
        assert prompt.evaluate('el=>el.value.slice(el.selectionStart,el.selectionEnd)') == '[blank]'

    def saved():
        expect(sync).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]

    expect(cards).to_have_count(2)
    card = cards.first
    prompt = card.get_by_label('Prompt', exact=True).first
    group = card.get_by_role('group', name='Separate printed blanks')
    split = button(group, 'Split into separate answers')
    owner = group.get_by_label('Keep the current key and settings for')
    parts = card.locator('.studio-parts > fieldset')
    expect(group.locator('mark')).to_have_count(3)
    expect(approve(card)).to_be_disabled()
    expect(approve(card)).not_to_be_checked()
    expect(card).not_to_contain_text('approve it as written')
    expect(split).to_be_disabled()
    expect(card.locator('.studio-review-badge')).to_have_text('Needs review')
    activate(button(group, 'Edit the second blank'))
    check_selection(prompt)
    activate(panel.locator(':scope > summary'))
    activate(panel.locator('.worksheet-review-list > details > summary').first)
    activate(button(panel, 'Question 1 · Separate the printed blanks'))
    check_selection(prompt)
    assert not saves
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    owner.select_option('Response B')
    expect(split).to_be_enabled()
    # Editing the key invalidates a stale mapping. The new key moves only
    # after the teacher explicitly chooses the blank again.
    card.get_by_label('Correct number', exact=True).fill('12.0')
    expect(split).to_be_disabled()
    owner.select_option('Response B')
    card.get_by_label('Title', exact=True).fill('Distance in a relay')
    expect(split).to_be_disabled()
    before = saved()
    assert before[0]['title'] == 'Distance in a relay' and before[0]['number'] == '12.0'
    owner.select_option('Response B')
    activate(split)
    expect(group).to_have_count(0)
    expect(parts).to_have_count(3)
    expect(parts.first.get_by_label('Prompt', exact=True)).to_be_focused()
    each = saved()
    fixed = each[0]
    assert each[1] == expression
    assert fixed['type'] == 'multipart' and not fixed['approved'] and fixed['points'] == 2
    assert 'number' not in fixed and 'tolerance' not in fixed and fixed['referenceKey'] == 'PRIVATE'
    for key in ('title', 'librarySection', 'referenceKey', 'sourcePage', 'sourceLabel', 'points'):
        assert fixed[key] == before[0][key], key
    assert [p['points'] for p in fixed['parts']] == [0.67, 0.67, 0.66]
    assert [p['number'] for p in fixed['parts']] == ['', '12.0', '']
    assert fixed['parts'][1]['tolerance'] == '0' and fixed['sourcePage'] == 2
    assert native(dict(fixed, approved=True))['error'], 'Missing new keys must block assignment'
    activate(undo)
    expect(group).to_be_visible()
    expect(approve(card)).to_be_disabled()
    assert saved() == before, 'Undo must restore the entire original draft including grading settings and metadata'
    activate(redo)
    expect(parts).to_have_count(3)
    assert saved()[0] == fixed
    for i, answer in [(0, '6'), (2, '18')]:
        parts.nth(i).get_by_label('Correct number', exact=True).fill(answer)
    approve(card).check()
    complete = saved()[0]
    assert complete['approved'] and complete['referenceKey'] == 'PRIVATE'
    result = native(complete, ('6', '12', '18'))
    assert not result['error'] and not result['checked'] and result['approved'], result
    assert result['count'] == 3 and result['grades'] == [[1,1,1], [1,1,0], [1,1,0]], result
    assert result['view'].count('Response B') == 2 and 'PRIVATE' not in result['view'], result

    # Expression grading needs its own key and declared variables per part.
    second = cards.last
    controls = second.get_by_role('group', name='Separate printed blanks')
    controls.get_by_label('Keep the current key and settings for').select_option('Response A')
    activate(button(controls, 'Split into separate answers'))
    expr_parts = second.locator('.studio-parts > fieldset')
    expect(expr_parts).to_have_count(3)
    for i, key in [(1,'4x'), (2,'3x')]:
        expr_parts.nth(i).get_by_label('Correct expression', exact=True).fill(key)
        expr_parts.nth(i).get_by_label('Variables', exact=True).fill('x')
    approve(second).check()
    both = saved()
    assert both[0] == complete
    assert both[1]['parts'][0]['domainmin'] == '-2' and both[1]['parts'][0]['domainmax'] == '10'
    result = native(both[1], ('2x', '4x', '3x'))
    assert not result['error'] and not result['checked'] and result['approved'], result
    assert result['count'] == 3 and result['grades'] == [[1,1,1], [1,1,0], [1,1,0]], result
    page.close()

    # A second review condition must survive fixing a stray blank.
    blocked = dict(number, prompt='Using the answer to question 1, calculate ___ and ___.')
    page, saves, errors = load_questions(browser, width, [*both, blocked])
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(3)
    for i in [0,1]:
        expect(approve(cards.nth(i))).to_be_checked()
        expect(cards.nth(i).locator('.studio-parts > fieldset')).to_have_count(3)
        expect(cards.nth(i).get_by_role('group', name='Separate printed blanks')).to_have_count(0)
    last = cards.last
    prompt = last.get_by_label('Prompt', exact=True).first
    expect(approve(last)).to_be_disabled()
    prompt.fill('Using the answer to question 1, calculate ___.')
    expect(last.get_by_role('group', name='Separate printed blanks')).to_have_count(0)
    expect(approve(last)).to_be_disabled()
    prompt.fill('At 3 m/s, how far do you travel in 4 seconds? ___ m')
    expect(approve(last)).to_be_enabled()
    expect(approve(last)).not_to_be_checked()
    approve(last).check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    corrected = saves[-1][-1]
    result = native(corrected)
    assert not result['error'] and result['count'] == 1 and result['approved'], result
    assert saves[-1][:2] == both and not errors, errors
    page.close()
    page, saves, errors = load_questions(browser, width, [corrected])
    card = page.locator('#studio-draft-questions > fieldset').first
    expect(approve(card)).to_be_checked()
    expect(card).not_to_contain_text('approve it as written')
    assert not errors and not saves
    page.close()

    # A merged answer inside a part can be split without redistributing
    # the points (or the key) belonging to a different part.
    nested = dict(worksheetImport=True, approved=True, type='multipart', prompt='Record the times and distances.',
                  points=2, parts=[dict(type='number', points=1.33, prompt='Elapsed seconds ___', number='4'),
                                   dict(type='number', points=0.67, number='12', tolerance='0', referenceKey='PRIVATE',
                                        prompt='First distance ___ m.\r\nSecond distance [blank] m.')])
    result = native(nested)
    assert 'one graded field' in result['error'] and not result['approved'] and result['checked'], result
    page, saves, errors = load_questions(browser, width, [nested])
    sync = page.locator('#studio-sync')
    card = page.locator('#studio-draft-questions > fieldset').first
    parts = card.locator('.studio-parts > fieldset')
    prompt = parts.nth(1).get_by_label('Prompt', exact=True)
    group = card.get_by_role('group', name='Separate printed blanks')
    expect(group).to_contain_text('Part 2')
    expect(approve(card)).to_be_disabled()
    activate(button(group, 'Edit the second blank'))
    check_selection(prompt)
    panel = page.locator('#studio-worksheet-review')
    activate(panel.locator(':scope > summary'))
    activate(panel.locator('.worksheet-review-list > details > summary').first)
    activate(panel.get_by_role('button', name='Separate the printed blanks'))
    check_selection(prompt)
    assert not saves
    group.get_by_label('Keep the current key and settings for').select_option('Response B')
    activate(button(group, 'Split into separate answers'))
    expect(parts).to_have_count(3)
    expect(group).to_have_count(0)
    expect(prompt).to_be_focused()
    fixed = saved()[0]
    assert fixed['parts'][0] == nested['parts'][0] and fixed['points'] == 2
    assert [p['points'] for p in fixed['parts']] == [1.33, 0.34, 0.33]
    assert [p['number'] for p in fixed['parts']] == ['4', '', '12']
    assert fixed['parts'][2]['referenceKey'] == 'PRIVATE' and 'referenceKey' not in fixed['parts'][1]
    assert not fixed['approved'] and native(dict(fixed, approved=True))['error']
    activate(page.locator('#studio-undo-draft'))
    expect(group).to_be_visible()
    assert saved() == [nested]
    activate(page.locator('#studio-redo-draft'))
    expect(parts).to_have_count(3)
    assert saved()[0] == fixed
    parts.nth(1).get_by_label('Correct number', exact=True).fill('6')
    approve(card).check()
    complete = saved()[0]
    result = native(complete, ('4', '6', '12'))
    assert not result['error'] and not result['checked'] and result['approved'], result
    assert result['count'] == 3 and result['grades'] == [[1,1,1], [1,1,0], [1,1,0]], result
    assert 'PRIVATE' not in result['view']
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    page.close()
    page, saves, errors = load_questions(browser, width, [complete])
    card = page.locator('#studio-draft-questions > fieldset').first
    expect(approve(card)).to_be_checked()
    # Editing an existing single-value part must resurrect the guard.
    part_prompt = card.locator('.studio-parts > fieldset').first.get_by_label('Prompt', exact=True)
    part_prompt.fill('Elapsed seconds ___ and ___.')
    expect(approve(card)).to_be_disabled()
    expect(card.get_by_role('group', name='Separate printed blanks')).to_contain_text('Part 1')
    part_prompt.fill('Elapsed seconds ___.')
    expect(approve(card)).to_be_enabled()
    expect(approve(card)).not_to_be_checked()
    assert not errors, errors
    page.close()
    # The old string compiler checked exactly three underscores, missing a
    # second, differently printed blank and allowing one key for both.
    letters = dict(worksheetImport=True, approved=True, type='string', points=2, blankanswer='Na',
                   blankalt1='sodium', casesensitive=True, prompt='Write the symbols. Sodium ___, oxygen [blank], nitrogen ______.')
    result = native(letters)
    assert 'one graded field' in result['error'] and not result['approved'] and result['checked'], result
    page, saves, errors = load_questions(browser, width, [letters])
    sync = page.locator('#studio-sync')
    card = page.locator('#studio-draft-questions > fieldset').first
    group = card.get_by_role('group', name='Separate printed blanks')
    group.get_by_label('Keep the current key and settings for').select_option('Response A')
    activate(button(group, 'Split into separate answers'))
    parts = card.locator('.studio-parts > fieldset')
    expect(parts).to_have_count(3)
    for i, answer in [(1,'O'), (2,'N')]:
        parts.nth(i).get_by_label('Correct text', exact=True).fill(answer)
    approve(card).check()
    complete = saved()[0]
    assert complete['parts'][0]['casesensitive'] and complete['parts'][0]['blankalt1'] == 'sodium'
    assert not any('blankalt1' in part for part in complete['parts'][1:])
    assert 'blankalt1' not in complete and 'blankanswer' not in complete
    for answer, credit in [('Na',1),('sodium',1),('na',0)]:
        result = native(complete, (answer, 'O', 'N'))
        assert not result['error'] and not result['checked'] and result['approved'], result
        assert result['grades'] == [[credit,1,1], [credit,1,0], [credit,1,0]], result
    assert not errors, errors
    page.close()
    print(width, 'merged numeric, expression, text and multipart fields, explicit mapping, save, Undo, reopen and native grading passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320,1180):
            exercise(browser, width)
        browser.close()
