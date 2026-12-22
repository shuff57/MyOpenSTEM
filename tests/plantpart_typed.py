"""Preserve unfinished part lists across direct entry, inspection and model edits."""
import os
import re

from playwright.sync_api import expect, sync_playwright

from plantpart_browser import flush, mount, native


def exercise(page, flower, width):
    ids, last, second = (['stalk', 'sepal'], 10, 2) if flower else (['wall', 'nucleus'], 7, 3)
    question = dict(type='flower3d' if flower else 'plantcell', title='Structure',
                    prompt='Select two different parts.', points=10, partial=True,
                    targets=ids, partWeights=dict(zip(ids, [9, 1])))
    box = page.locator('#qn0')
    buttons = page.locator('.fl-plant-parts button')
    selected = page.locator('.fl-plant-parts [aria-pressed=true]')
    info = page.locator('.fl-plant-info')
    warning = page.locator('[id$="-format"]')
    undo = page.get_by_role('button', name='Undo answer')
    clear = page.get_by_role('button', name='Clear answer')
    history = []
    initial = native(question, history)
    mount(page, initial)

    def type_list(text):
        box.fill(text)
        box.press('Tab')
        expect(box).to_have_value(text)
        history.append(flush(page, 0))
        expect(undo).to_be_disabled()

    def answer(text, score):
        expect(box).to_have_value(text)
        history.append(flush(page, 0))
        saved = native(question, history)
        assert saved['credit'] == score, (text, saved['credit'])
        return saved

    # A comma opens the next slot. Keep the raw text until an actual edit.
    prefix = f' {last} , '
    type_list(prefix)
    unfinished = native(question, history)
    assert unfinished['credit'] == 0 and unfinished['value'] == f'{last} ,'
    expect(buttons.last).to_have_attribute('aria-pressed', 'true')
    expect(info).to_contain_text('Incomplete')
    expect(warning).to_contain_text('comma')
    expect(box).to_have_accessible_description(re.compile("last comma"))
    page.get_by_role('button', name='Inspect next part').press('Enter')
    expect(box).to_have_value(prefix)
    flush(page)
    buttons.nth(second-1).tap()
    full = f'{second}, {last}'
    saved = answer(full, 1)
    expect(warning).to_be_empty()
    expect(info).to_contain_text('2 of 2 selected')
    buttons.nth(second-1).press('Control+z')
    answer(prefix, 0)
    expect(info).to_contain_text('Incomplete')
    expect(warning).to_contain_text('comma')
    buttons.nth(second-1).press('Control+Shift+z')
    answer(full, 1)
    mount(page, saved)
    expect(selected).to_have_count(2)

    # Reopen the saved unfinished list. A locked question cannot be edited.
    history = history[:1]
    mount(page, unfinished, no_canvas=width > 320)
    expect(info).to_contain_text('Incomplete')
    box.evaluate('el => el.readOnly = true')
    expect(buttons.last).to_be_disabled()
    expect(info).to_contain_text('locked')
    buttons.first.evaluate('button => button.click()')
    expect(box).to_have_value(unfinished['value'])
    flush(page)
    box.evaluate('el => el.readOnly = false')
    expect(buttons.last).to_be_enabled()
    if width == 320:
        page.locator('.fl-plant-switch').press('Space')
    buttons.nth(second-1).press('Space')
    answer(full, 1)
    expect(buttons.nth(second-1)).to_be_focused()

    # A trailing comma after all expected entries remains visibly unfinished.
    # Preserve an extra choice, even when it makes the entire response wrong.
    type_list(full + ',')
    expect(info).to_contain_text('Incomplete')
    assert native(question, history)['credit'] == 0
    buttons.first.press('Enter')
    answer('1, ' + full, 0)
    expect(info).to_contain_text('3 selected. Choose 2.')
    undo.press('Space')
    answer(full + ',', 0)
    expect(info).to_contain_text('Incomplete')
    clear.press('Enter')
    answer('', 0)
    undo.press('Enter')
    answer(full + ',', 0)
    buttons.nth(second-1).press('Space')
    answer(str(last), .9)

    # No recovery by dropping duplicate, unknown, malformed or empty tokens.
    for raw in [f'{last}, {last},', f'{last}, 11,', f'{last},,', f'{last}, 2x,', '1 0,', ',']:
        type_list(raw)
        expect(selected).to_have_count(0)
        expect(warning).to_contain_text('Use different part numbers')
        assert native(question, history)['credit'] == 0
    buttons.nth(second-1).press('Space')
    answer(str(second), .1)
    undo.press('Enter')
    answer(',', 0)
    print(width, question['type'], 'typed and model choices, V2 scores, reload, lock and Undo passed')


if __name__ == '__main__':
    with sync_playwright() as p:
        browser = getattr(p, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            page = browser.new_page(offline=True, has_touch=True, reduced_motion='reduce',
                                    viewport={'width': width, 'height': 480 if width == 320 else 780})
            errors = []
            page.on('pageerror', lambda e: errors.append(str(e)))
            for flower in (False, True):
                exercise(page, flower, width)
            assert not errors, errors
            page.close()
        browser.close()
