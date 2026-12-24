"""Navigate and edit a long Studio import with a keyboard and source comparison.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_long_review.py
Uses local artwork, synthetic exercises and an in-memory endpoint fixture.
"""
import os
import re

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import ROOT, load_questions


def questions(count):
    items = []
    for i in range(1, count + 1):
        page = (i - 1) // 5 + 1
        q = dict(worksheetImport=True, title=f'Page {page} · {i}', sourceLabel=f'Practice.pdf · Page {page}',
                 sourcePage=page, points=1, approved=True)
        if i in (count - 7, count - 3):
            q.update(type='number', prompt=f'Calculate {i} + 3.', number='', approved=False)
        elif i == count - 5:
            q.update(type='number', prompt='Read the marked value on the grid.', number='3', approved=False,
                     sourceWarning='Missing figure. Crop from worksheet before assigning.')
        elif i % 5 == 0:
            q.update(type='multipart', prompt=f'A triangle of area {i * 6} cm² has a 12 cm base.', points=2,
                     parts=[dict(type='number', prompt='Height in cm', number=str(i), points=1),
                            dict(type='essay', prompt='Explain.', rubric='Use the area formula.', points=1)])
        elif i % 5 == 1:
            q.update(type='string', prompt='Liquid changing to gas is called ___.', blankanswer='vaporization')
        elif i % 5 == 2:
            q.update(type='choices', prompt='Which is a noble gas?', correct='Argon', wrong1='Carbon')
        elif i % 5 == 3:
            q.update(type='table', prompt=f'Complete the table for y = x + {i}.', points=4,
                     table={'rows': [['x', 'y']] + [[str(j), {'answer': str(j + i)}] for j in range(4)]})
        else:
            q.update(type='number', prompt=f'Plotting begins at (0, {i}). What is the y-intercept?', number=str(i),
                     diagram={'id': 'studio-' + 'a' * 64, 'alt': 'A coordinate grid.'})
        items.append(q)
    return items


def exercise(browser, width, height, count):
    items = questions(count)
    png = ROOT / 'img/studio/coordinate-grid.png'
    images = {f"/assessment/qimages/studio-{letter * 64}.png": png for letter in 'ab'}
    page, saves, errors = load_questions(browser, width, items, assets=images, source_label='Practice.pdf')
    page.set_default_timeout(12000)
    page.set_viewport_size({'width': width, 'height': height})
    page.route(re.compile(r'^blob:https://studio\.test/'), lambda r: r.continue_())
    page.route('**/*action=saveIllustration*', lambda r: r.fulfill(json={'id': 'studio-' + 'b' * 64}))
    checked = []

    def save(route):
        body = route.request.post_data_json
        checked.append(body['draft']['questions'])
        route.fulfill(json={'saved': {'revision': body['revision'] + 1, 'document': body['draft']}, 'checks': []})

    page.route('**/*action=saveDraft*', save)
    panel = page.locator('#studio-worksheet-review')
    bar = page.locator('#studio-worksheet-navigation')
    back = bar.get_by_role('button', name='Back to list')
    advance = bar.get_by_role('button', name='Next issue')
    picker = panel.get_by_role('combobox')
    start = panel.get_by_role('button', name='Review first issue')
    cards = page.locator('#studio-draft-questions > fieldset')
    first = cards.nth(count - 8).get_by_label('Correct number', exact=True)
    second = cards.nth(count - 4).get_by_label('Correct number', exact=True)
    drawing = cards.nth(count - 6)
    attachment = page.locator('#studio-source-attachment')
    close = page.locator('#studio-close-compare')
    sync = page.locator('#studio-sync')

    def reachable(control):
        # Visibility alone misses overlapping sticky controls.
        assert control.evaluate('''el=>{
            const b=el.getBoundingClientRect();
            return el.contains(document.elementFromPoint(b.x+b.width/2,b.y+b.height/2));
        }'''), control

    expect(cards).to_have_count(count)
    page.locator('#studio-compare').click()
    panel.locator(':scope > summary').press('Enter')
    picker.select_option('key')
    start.press('Enter')
    expect(first).to_be_focused()
    expect(attachment).to_contain_text(f'Question {count - 7} ·')
    for control in (first, close, back, advance):
        reachable(control)

    # No direct focus() calls to the toolbar. Check both directions and
    # that neither composition nor an ordinary Escape changes the field.
    page.keyboard.press('Escape')
    expect(first).to_be_focused()
    assert first.evaluate("""el=>el.dispatchEvent(new KeyboardEvent('keydown',{
        key:'Enter', ctrlKey:true, isComposing:true, bubbles:true, cancelable:true}))""")
    assert first.evaluate("""el=>{
        el.setAttribute('aria-autocomplete','list');
        const sent=el.dispatchEvent(new KeyboardEvent('keydown',{
            key:'Enter', ctrlKey:true, bubbles:true, cancelable:true}));
        el.removeAttribute('aria-autocomplete');
        return sent;
    }""")
    expect(first).to_be_focused()
    page.keyboard.press('Control+Enter')
    expect(advance).to_be_focused()
    page.keyboard.press('Escape')
    expect(first).to_be_focused()
    assert not saves
    page.keyboard.type(str(count - 4))
    page.keyboard.press('Meta+Enter')
    expect(advance).to_be_focused()
    page.keyboard.press('Enter')
    expect(second).to_be_focused()
    reachable(second)
    page.keyboard.type(str(count))
    page.keyboard.press('Control+Enter')
    expect(back).to_be_focused()
    page.keyboard.press('Enter')
    expect(picker).to_be_focused()
    reachable(picker)
    expect(sync).to_have_text('Saved')
    before_crop = saves[-1]
    assert before_crop[count - 8]['number'] == str(count - 4)
    assert before_crop[count - 4]['number'] == str(count)
    assert [i for i, (q, original) in enumerate(zip(before_crop, items)) if q != original] == [count - 8, count - 4]

    picker.select_option('figure')
    start.press('Enter')
    expect(drawing.get_by_role('button', name='Insert figure', exact=True)).to_be_focused()
    crop = drawing.get_by_role('button', name='Crop from worksheet')
    crop.press('Enter')
    dialog = page.get_by_role('dialog', name='Crop from worksheet')
    expect(dialog).to_be_visible()
    page.keyboard.press('Escape')
    expect(dialog).to_have_count(0)
    expect(crop).to_be_focused()
    page.keyboard.press('Enter')
    dialog.locator('input[type=file]').set_input_files(dict(name='Grid.png', mimeType='image/png', buffer=png.read_bytes()))
    dialog.get_by_label('Width (px)').fill('80')
    dialog.get_by_label('Height (px)').fill('80')
    dialog.get_by_label('Image description for students').fill('The grid')
    dialog.get_by_role('button', name='Use crop', exact=True).press('Enter')
    expect(dialog).to_have_count(0)
    replacement = drawing.get_by_role('button', name='Replace figure', exact=True)
    expect(replacement).to_be_focused()
    expect(attachment).to_contain_text(f'Question {count - 5} ·')
    for control in (close, back, replacement):
        reachable(control)
    page.keyboard.press('Tab')
    # The optional renderer adds a JSON import action before Crop.
    has_renderer = page.locator('#stem-studio').get_attribute('data-engine') == '1'
    following = drawing.get_by_role('button', name='Open figure JSON', exact=True) if has_renderer else crop
    expect(following).to_be_focused()
    page.keyboard.press('Control+Enter')
    expect(back).to_be_focused()
    page.keyboard.press('Escape')
    expect(following).to_be_focused()
    expect(sync).to_have_text('Saved')
    assert [i for i, (q, old) in enumerate(zip(saves[-1], before_crop)) if q != old] == [count - 6]
    assert saves[-1][count - 6]['diagram'] == {'id': 'studio-' + 'b' * 64, 'alt': 'The grid'}
    close.tap() if width < 500 else close.click()
    expect(page.locator('#studio-source-panel')).to_be_hidden()
    page.locator('#studio-undo-draft').press('Enter')
    expect(sync).to_have_text('Saved')
    assert saves[-1] == before_crop
    page.locator('#studio-save-draft').press('Enter')
    expect(page.locator('#studio-message')).to_contain_text('Draft saved. Approve every imported question')
    assert checked == [before_crop]
    assert not errors, errors
    page.close()
    print(width, height, count, 'long-draft queue, source, keyboard crop, autosave, Undo and Save passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for viewport in [(320, 568, 100), (1180, 840, 40)]:
            exercise(browser, *viewport)
        browser.close()
