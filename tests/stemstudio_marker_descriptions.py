"""Native, offline marker descriptions. Use BROWSER and PHP_BIN as in stemstudio_label_controls.py."""
import os

from playwright.sync_api import expect, sync_playwright

from figure_autosave import bind
from stemstudio_label_controls import SCRIPT, button, grade, question, rendered, saved


HEADING = '\n\nPrinted marker descriptions\n'
ALT = 'Two columns of arrows. A printed <figure> & its legend.'
NOTE = 'Marker B — Small dot <inside> a shaded area & beside the edge.'


def exercise(browser, width, bank):
    item = question(14)
    item['diagram']['alt'] = ALT
    if not bank:
        del item['diagram']['labels']
    item['prompt'] = 'Name each structure.\nKeep the order.' + HEADING + 'Marker 0 — Outer ring.\n' + NOTE
    # The printed letters need not be in part order. Never infer from the key.
    for i, part in enumerate(item['parts']):
        marker = ['B', 'A', '0'][i] if i < 3 else str(i + 1)
        part.update(prompt=marker + ' ___', pin={'x': 18 if i < 7 else 82, 'y': 12+6.5*(i % 7)})
    page = browser.new_page(viewport={'width': width, 'height': 740}, has_touch=True, offline=True)
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.set_content('<form>' + rendered(item) + '</form><button>End</button>')
    fields = page.locator('.studio-answer-pin input')
    fields.first.evaluate("""el=>{
        const hint=document.createElement('span');
        hint.id='prior-description';
        hint.textContent='Existing guidance.';
        el.setAttribute('aria-describedby',hint.id);
        document.body.append(hint);
    }""")
    page.add_script_tag(path=SCRIPT)
    bind(page)
    pins = page.locator('.studio-pin-number')
    expect(fields.first).to_have_accessible_name('Question 1 Part 1 of 14')
    expect(fields.first).to_have_accessible_description('Existing guidance. ' + NOTE)
    expect(fields.nth(1)).to_have_accessible_description('')
    expect(fields.nth(2)).to_have_accessible_description('Marker 0 — Outer ring.')
    if bank:
        button(page, 'Wall').press('Enter')
    show = button(page, 'Show image description')
    expect(show).to_have_attribute('aria-expanded', 'false')
    show.press('Enter')
    expect(page.locator('.studio-reference-text')).to_have_text(ALT)
    expect(page.locator('.studio-reference-text *, .studio-marker-description *')).to_have_count(0)
    button(page, 'Hide image description').press('Space')
    if button(page, 'Zoom in').count():
        button(page, 'Zoom in').press('Enter')
    saved(page)
    expect(pins.first).to_have_accessible_description('No answer yet. ' + NOTE)
    pins.first.press('Enter')
    if not bank:
        expect(fields.first).to_be_focused()
        fields.first.fill('Wall')
        fields.first.press('Tab')
    saved(page, {0: 'Wall'})
    grade(page, item, {0})
    expect(pins.first).to_have_accessible_description('Answer entered. ' + NOTE)
    page.locator('.studio-answer-layout').press('Enter')
    expect(fields.first).to_have_accessible_description('Existing guidance. ' + NOTE)
    page.locator('.studio-answer-layout').press('Enter')
    expect(page.locator('.studio-marker-description:visible')).to_have_count(2)
    saved(page)
    grade(page, item, {0})
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not errors, errors
    page.close()


def declined(browser):
    # Generic questions may contain the same words, a stale marker after
    # editing, or ambiguous lines. Preserve their text without relinking.
    item = question()
    item['parts'][0]['prompt'] = 'B ___'
    page = browser.new_page(offline=True)
    page.add_script_tag(path=SCRIPT)
    for suffix in ('\nMarker B — Handwritten prose.', HEADING+'Marker b — Different letter.',
                   HEADING+'Marker B — One.\nMarker b — Two.', HEADING+'Marker B — One.\nMore prose.'):
        item['prompt'] = 'As written.' + suffix
        page.evaluate('html=>document.body.innerHTML=html',rendered(item))
        expect(button(page, 'Show image description')).to_have_count(1)
        expect(page.locator('.studio-marker-description')).to_have_count(0)
        expect(page.locator('.studio-diagram')).to_contain_text('As written.')
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for size in (320, 1180):
            for bank in (False, True):
                exercise(browser, size, bank)
        declined(browser)
        browser.close()
        print('Native marker descriptions, question names, privacy, autosave and scores passed')
