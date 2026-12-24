"""Keep a long outline stable and invalidate linked reviews after a single edit.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_outline_reuse.py
"""
import os

from playwright.sync_api import expect, sync_playwright
from stemstudio_long_review import questions
from stemstudio_plot_copy import ROOT, load_questions


def exercise(browser, width):
    rows = questions(100)
    # Two legitimate copies become unrelated tasks if one private key changes.
    # This must change the untouched sibling's visible prompt warning too.
    for i in (6, 87):
        rows[i] = dict(type='string', worksheetImport=True, approved=True, points=1, blankanswer='stem',
                       title='Plant drawing', prompt='The structures in this diagram are numbered. Name each structure.\n___',
                       diagram={'id': 'studio-' + 'b' * 64, 'alt': 'Numbered diagram'})
    rows[92].pop('title')  # This outline entry derives its title from the prompt.
    images = {f"/assessment/qimages/studio-{letter * 64}.png": ROOT / 'img/studio' / name
              for letter, name in [('a', 'coordinate-grid.png'), ('b', 'cell-diagram.png')]}
    page, saves, errors = load_questions(browser, width, rows, assets=images, source_label='Practice.pdf')
    page.set_default_timeout(12000)
    cards = page.locator('#studio-draft-questions > fieldset')
    outline = page.locator('#studio-order button')
    panel = page.locator('#studio-worksheet-review')
    entries = panel.locator('.worksheet-review-list > details')
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')
    expect(cards).to_have_count(100)
    panel.locator(':scope > summary').press('Enter')
    entries.nth(6).locator('summary').press('Enter')
    entries.nth(87).locator('summary').press('Enter')
    expect(entries.nth(6).get_by_role('button', name='Question 7 · Review question')).to_be_visible()
    expect(entries.nth(87).get_by_role('button', name='Question 88 · Review question')).to_be_visible()
    outline.nth(92).press('Enter')
    answer = cards.nth(92).get_by_label('Correct number', exact=True)
    prompt = cards.nth(92).get_by_label('Prompt', exact=True)
    answer.focus()
    page.evaluate("""()=>{
        const order=document.querySelector('#studio-order');
        const list=document.querySelector('.worksheet-review-list');
        const sidebar=document.querySelector('#studio-outline');
        const buttons=[...order.querySelectorAll('button')];
        const clean=[...list.children].filter((_,index)=>index!==92).map(el=>el.querySelector('button') || el.querySelector('summary'));
        const badges=[...document.querySelectorAll('.studio-review-badge')].map(b=>b.firstChild);
        list.scrollTop=120;
        const top=list.scrollTop, scroll=sidebar.scrollTop;
        window.stability=()=>({
            outline:buttons.filter(button=>button.isConnected).length,
            badge:badges.filter(text=>text.isConnected).length,
            rows:clean.filter(control=>control.isConnected).length,
            position:Math.abs(top-list.scrollTop)<2 && Math.abs(scroll-sidebar.scrollTop)<2
        });
    }""")
    page.keyboard.type('96')
    expect(answer).to_be_focused()
    expect(outline.nth(92)).to_have_text('93. Calculate 93 + 3.')
    prompt.fill('Calculate 90 + 6.')
    expect(prompt).to_be_focused()
    expect(outline.nth(92)).to_have_text('93. Calculate 90 + 6.')
    points = cards.nth(92).get_by_label('Points', exact=True)
    points.fill('4')
    expect(points).to_be_focused()
    total = sum(row['points'] for row in rows) + 3
    expect(page.locator('#studio-order > p')).to_have_text(f'100 questions · {total} points')
    assert page.evaluate('stability()') == {'outline': 100, 'badge': 100, 'rows': 99, 'position': True}
    expect(sync).to_have_text('Saved')
    assert [i for i, (a, b) in enumerate(zip(rows, saves[-1])) if a != b] == [92]
    initial = saves[-1]
    assert initial[92]['points'] == 4

    def linked_count(n):
        expect(panel.get_by_role('button', name='Put the label number in the student prompt')).to_have_count(n)
        assert 'root' not in panel.inner_text()

    linked_count(0)
    cards.nth(87).get_by_label('Correct text', exact=True).fill('root')
    linked_count(2)
    expect(sync).to_have_text('Saved')
    assert saves[-1][6] == rows[6] and saves[-1][87]['blankanswer'] == 'root'
    assert not saves[-1][87]['approved']
    panel.get_by_role('combobox').select_option('prompt')
    expect(panel.locator('.worksheet-review-list > details:not([hidden])')).to_have_count(2)
    panel.get_by_role('button', name='Review first issue').press('Enter')
    expect(cards.nth(6).get_by_label('Prompt with ___ for the blank')).to_be_focused()

    # An old drag must not reorder a different document restored by Undo.
    def drag():
        outline.nth(92).evaluate("""el=>{
            window.transfer=new DataTransfer();
            el.dispatchEvent(new DragEvent('dragstart',{bubbles:true,dataTransfer:transfer}));
        }""")

    def drop():
        outline.nth(93).evaluate("""el=>el.dispatchEvent(
            new DragEvent('drop',{bubbles:true,cancelable:true,dataTransfer:transfer}))""")

    drag()
    undo.press('Enter')
    drop()
    expect(panel.locator('.worksheet-review-list > details:not([hidden])')).to_have_count(0)
    expect(page.locator('#studio-worksheet-navigation')).to_be_hidden()
    expect(sync).to_have_text('Saved')
    assert saves[-1] == initial
    drag()
    drop()
    expect(outline.nth(93)).to_have_text('94. Calculate 90 + 6.')
    outline.nth(93).press('Enter')
    assert cards.nth(93).evaluate('el=>el.contains(document.activeElement)')
    expect(cards.nth(93).get_by_label('Correct number', exact=True)).to_have_value('96')
    expect(sync).to_have_text('Saved')
    expected = initial.copy()
    expected[92], expected[93] = expected[93], expected[92]
    assert saves[-1] == expected
    undo.press('Enter')
    expect(sync).to_have_text('Saved')
    assert saves[-1] == initial
    assert not errors, errors
    page.close()
    print(width, '100-card outline identity, scroll, linked keys, stale drag, reorder, autosave and Undo passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for viewport in (320, 1180):
            exercise(browser, viewport)
        browser.close()
