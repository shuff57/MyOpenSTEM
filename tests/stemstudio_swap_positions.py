"""Compare and exchange answer spaces in the offline teacher editor."""
import os
from copy import deepcopy

from playwright.sync_api import expect, sync_playwright

from stemstudio_plot_copy import load_questions


def button(root, text):
    return root.get_by_role('button', name=text, exact=True)


def exercise(browser, width):
    source = dict(type='multipart', worksheetImport=True, approved=True, points=11,
                  diagram=dict(id='cell-diagram', alt='A cell', allowPartialPins=True),
                  prompt='Use the drawing to fill in the blanks.', parts=[
        dict(type='string', prompt='A ___', blankanswer='Private label', blankalt1='Alias <i>',
             casesensitive='1', points=2, pin=dict(x=83, y=66, width=24)),
        dict(type='essay', prompt='Describe your method.', rubric='Reason | 3', points=3),
        dict(type='string', prompt='B ___', blankanswer='Unplaced answer', points=1),
        dict(type='numfunc', prompt='Rate', expression='2*x+8', variables='x', points=1, pin=dict(x=30, y=75)),
        dict(type='number', prompt='Distance', number='7.04', tolerance='0.03', units='m', points=4,
             pin=dict(x=15.75, y=19.5, width=14))
    ])
    page, saves, errors = load_questions(browser, width, [source])
    card = page.locator('#studio-draft-questions > fieldset')
    approval = card.get_by_label('I checked the source')
    trigger = button(card, 'Swap positions…')
    selected = card.get_by_role('combobox', name='Place answer', exact=True)
    dialog = page.get_by_role('dialog', name='Swap answer positions')
    target = dialog.get_by_role('combobox', name='Swap with', exact=True)
    apply = button(dialog, 'Apply swap')
    after = dialog.get_by_label('Preview swapped positions')
    reveal = dialog.get_by_label('Show teacher answers')
    undo = page.locator('#studio-undo-draft')
    sync = page.locator('#studio-sync')

    def activate(control):
        if width == 320:
            control.evaluate("e => e.scrollIntoView({block:'center', behavior:'instant'})")
            control.tap()
        else:
            control.focus()
            page.keyboard.press('Space' if control.evaluate("e => e.type === 'checkbox'") else 'Enter')

    def open_comparison():
        activate(trigger)
        expect(dialog.get_by_role('heading')).to_be_focused()
        expect(dialog.get_by_role('status')).to_contain_text('Current positions')
        expect(reveal).not_to_be_checked()
        assert 'Private label' not in dialog.inner_html()
        expect(apply).to_be_disabled()
        assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
        assert dialog.get_by_role('region').evaluate('e=>e.scrollWidth<=e.clientWidth+1 && e.scrollHeight<=e.clientHeight+1')

    def coordinates():
        return dialog.locator('.studio-number-map span').evaluate_all(
            'els => els.map(e => [e.dataset.marker, parseFloat(e.style.left), parseFloat(e.style.top)])')

    expect(approval).to_be_checked()
    # Initially the editor selects the unplaced text answer, never a written response.
    expect(selected).to_have_value('2')
    expect(trigger).to_be_hidden()
    selected.select_option('0')
    open_comparison()
    assert target.locator('option').evaluate_all('o=>o.map(e=>e.value)') == ['', 'p3', 'p4']
    if width > 320:
        page.keyboard.press('Tab')
        expect(target).to_be_focused()
    target.select_option('p3')
    activate(reveal)
    expect(dialog.get_by_role('status')).to_contain_text('Private label or Alias <i>')
    expect(dialog.get_by_role('status')).to_contain_text('2*x+8')
    assert 'Unplaced answer' not in dialog.inner_html()
    # No copy of the private comparison text in the live student preview.
    assert 'Private label' not in page.locator('#studio-live').inner_html()
    expect(dialog.locator('i')).to_have_count(0)
    activate(button(dialog, 'Zoom in'))
    expect(dialog.get_by_role('region')).to_be_focused()
    activate(button(dialog, 'Fit image'))
    page.keyboard.press('Escape')
    expect(dialog).to_have_count(0)
    expect(trigger).to_be_focused()
    expect(approval).to_be_checked()
    expect(undo).to_be_disabled()
    assert not saves
    open_comparison()
    target.select_option('p4')
    expect(apply).to_be_enabled()
    assert coordinates() == [['1', 15.75, 19.5], ['5', 83, 66]]
    activate(after)
    assert coordinates() == [['1', 83, 66], ['5', 15.75, 19.5]]
    expect(apply).to_be_disabled()
    activate(after)
    if width > 320:
        for _ in range(6):
            page.keyboard.press('Tab')
            if apply.evaluate('b=>document.activeElement===b'):
                break
        expect(apply).to_be_focused()
        page.keyboard.press('Enter')
    else:
        activate(apply)
    expect(dialog).to_have_count(0)
    expect(trigger).to_be_focused()
    expect(card.locator('.studio-pin-status')).to_contain_text('Swapped positions')
    expect(card.get_by_label('Width (%)', exact=True)).to_have_value('14')
    expect(approval).not_to_be_checked()
    expect(sync).to_have_text('Saved')
    expected = deepcopy(source['parts'])
    expected[0]['pin'], expected[4]['pin'] = expected[4]['pin'], expected[0]['pin']
    assert saves[-1][0]['parts'] == expected and saves[-1][0]['diagram'] == source['diagram']
    assert not saves[-1][0]['approved']
    activate(undo)
    expect(sync).to_have_text('Saved')
    assert saves[-1] == [source]
    expect(undo).to_be_disabled()
    activate(page.locator('#studio-redo-draft'))
    expect(sync).to_have_text('Saved')
    assert saves[-1][0]['parts'] == expected
    saved = saves[-1]
    assert not errors, errors
    page.close()

    page, saves, errors = load_questions(browser, width, saved)
    card = page.locator('#studio-draft-questions > fieldset')
    card.get_by_role('combobox', name='Place answer', exact=True).select_option('4')
    expect(card.get_by_label('Left (%)', exact=True)).to_have_value('83')
    expect(card.get_by_label('Width (%)', exact=True)).to_have_value('24')
    activate(button(card, 'Preview answer placement'))
    preview = page.get_by_role('dialog', name='Preview answer placement')
    expect(preview).to_contain_text('Question')
    assert 'Private label' not in preview.inner_html() and 'Alias' not in preview.inner_html()
    activate(button(preview, 'Close preview'))
    assert not saves and not errors, errors
    page.close()


def pair(browser, width):
    # Keep legacy randomized values for the teacher to repair separately.
    item = dict(type='multipart', points=3, diagram=dict(id='cell-diagram', alt='Exercise'),
                prompt='Place both answers.', parts=[
        dict(type='number', points=1, prompt='Double {{value}}.', number='8', variants='4,8\n9,18',
             pin=dict(x='28.0', y=18)),
        dict(type='string', points=2, prompt='Name ___', blankanswer='Leaf', pin=dict(x=79, y=69, width=15))])
    page, saves, errors = load_questions(browser, width, [item])
    trigger = button(page, 'Swap positions…')
    dialog = page.get_by_role('dialog', name='Swap answer positions')
    apply = button(dialog, 'Apply swap')
    trigger.press('Enter')
    expect(apply).to_be_enabled()
    dialog.get_by_label('Show teacher answers').check()
    expect(dialog.get_by_role('status')).to_contain_text('Review the saved value and answer pairs')
    expect(dialog.get_by_role('status')).to_contain_text('Leaf')
    button(dialog, 'Cancel').press('Enter')
    expect(trigger).to_be_focused()
    trigger.press('Enter')
    expect(apply).to_be_enabled()
    # Ignore a stale mapping even when the replacement has the same dimensions.
    page.locator('.studio-board img').evaluate("img=>{img.src+='?replaced';return img.decode()}")
    apply.press('Enter')
    expect(apply).to_be_disabled()
    expect(dialog.get_by_role('status')).to_contain_text('reopen')
    assert not saves
    button(dialog, 'Cancel').press('Enter')
    expect(trigger).to_be_focused()
    trigger.press('Enter')
    expect(apply).to_be_enabled()
    apply.press('Enter')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    expected = deepcopy(item)
    a, b = expected['parts']
    a['pin'], b['pin'] = b['pin'], a['pin']
    assert saves[-1] == [expected]
    assert not errors, errors
    page.close()

    # The native scorer rounds positions to hundredths. Swapping a collision
    # is no repair and must not be offered.
    item['parts'][1]['pin'] = dict(x=28.003, y=18)
    page, saves, errors = load_questions(browser, width, [item])
    expect(button(page, 'Answer 2')).to_be_visible()
    expect(button(page, 'Swap positions…')).to_be_hidden()
    assert not saves and not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
            pair(browser, width)
            print(width, 'px paired and mixed answer positions passed')
        browser.close()
