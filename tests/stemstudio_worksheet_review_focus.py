"""Moving between worksheet cards must not hide a pressed control."""
import os

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions


def exercise(browser, width):
    first = dict(type='essay', worksheetImport=True, points=1, prompt='Compare the roots.', title='Roots')
    second = dict(type='essay', worksheetImport=True, points=1, prompt='Describe a stem.', title='Stems',
                  approved=True, diagram={'id': 'cell-diagram', 'alt': 'Worksheet illustration.'})
    page, saves, errors = load_questions(browser, width, [first, second])
    panel = page.locator('#studio-worksheet-review')
    cards = page.locator('#studio-draft-questions > fieldset')
    bar = page.locator('#studio-worksheet-navigation')
    title = cards.last.get_by_label('Title', exact=True)
    remove = cards.last.get_by_role('button', name='Remove figure', exact=True)
    panel.locator(':scope > summary').press('Enter')
    panel.locator('.worksheet-review-list > details > summary').first.press('Enter')

    def review():
        panel.get_by_role('button', name='Question 1 · Review question', exact=True).press('Enter')
        expect(cards.first.get_by_label('Prompt', exact=True)).to_be_focused()
        expect(bar).to_be_visible()

    # Keyboard and assistive-technology focus still leave the previous
    # review synchronously. Staying inside the same card keeps navigation.
    review()
    cards.first.get_by_label('Title', exact=True).focus()
    expect(bar).to_be_visible()
    assert title.evaluate('el=>{el.focus(); return document.querySelector("#studio-worksheet-navigation").hidden;}')
    expect(title).to_be_focused()

    # A held mouse button cannot be handled by simply delaying one frame.
    review()
    title.evaluate('el=>el.scrollIntoView({block:"center"})')
    rect = title.bounding_box()
    page.mouse.move(rect['x'] + rect['width'] / 2, rect['y'] + rect['height'] / 2)
    page.mouse.down()
    expect(title).to_be_focused()
    page.evaluate('()=>new Promise(ok=>requestAnimationFrame(()=>requestAnimationFrame(()=>ok())))')
    expect(bar).to_be_visible()
    assert abs(title.bounding_box()['y'] - rect['y']) < 2
    page.mouse.up()
    expect(bar).to_be_hidden()
    expect(title).to_be_focused()
    assert not saves

    # WebKit sends compatibility mouse events after the tap. The platform
    # may focus a button on mousedown, before it has dispatched the click.
    review()
    remove.evaluate('''el=>{
        window.presses=[];
        for (const type of ['mousedown','mouseup','click']) {
            el.addEventListener(type,()=>window.presses.push(type));
        }
    }''')
    remove.tap() if width < 500 else remove.click()
    expect(remove).to_have_count(0)
    assert page.evaluate('window.presses') == ['mousedown', 'mouseup', 'click']
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0] == first
    assert not saves[-1][1].get('approved') and 'diagram' not in saves[-1][1]
    assert not errors, errors
    page.close()
    print(width, 'px keyboard, held click and direct cross-card activation preserved the intended target')


def during_toggle(browser, width):
    q = dict(type='essay', worksheetImport=True, points=1, prompt='Explain the diagram.', approved=True)
    page, _, errors = load_questions(browser, width, [q])
    panel = page.locator('#studio-worksheet-review')
    panel.locator(':scope > summary').press('Enter')
    summary = panel.locator('.worksheet-review-list > details > summary')
    # Change the review status in the same task, before ontoggle. This
    # exercises the same refresh that a background drawing load triggers.
    state = summary.evaluate('''head=>{
        const approve=document.querySelector('.studio-review input[type=checkbox]');
        head.focus();
        head.click();
        approve.click();
        return [head.isConnected,head.parentElement.open,head===document.activeElement,approve.checked];
    }''')
    assert state == [True,True,True,False], state
    action = panel.get_by_role('button', name='Question 1 · Review question', exact=True)
    expect(action).to_be_visible()
    action.focus()
    page.evaluate("document.querySelector('.studio-review input[type=checkbox]').click()")
    expect(action).to_be_focused()
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
            during_toggle(browser, width)
        browser.close()
