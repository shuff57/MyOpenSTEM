"""Check the probability controls in isolation with Playwright. No seeded database required."""
import shutil
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[2]
REGIONS = ['Neither', 'B only', 'A only', 'Both']


def picks(labels, name, kind='checkbox'):
    items = ''.join(f'<li><input type="{kind}" name="{name}" id="{name}{i}">'
                    f'<label for="{name}{i}">{label}</label></li>' for i, label in enumerate(labels))
    return f'<ul class="nomark">{items}</ul>'


def markup():
    options = '<option value="-"></option>' + ''.join(f'<option>{r}</option>' for r in REGIONS)
    outcomes = ''.join(f'<div><b>{i}</b><select name="qn{i}">{options}</select></div>' for i in range(2))
    fields = ''.join(f'<div><input type="text" id="field{i}"></div>' for i in range(4))
    branches = ''.join(f'<div><b>{label}</b><input type="text"></div>' for label in 'ABxyzxyz')
    cells = ['East / Day (2)', 'West / Night (2)', 'West / Day (3)', 'East / Night (1)']
    return f"""
        <div class="question">
          <div class="stem-venn">{picks(REGIONS, 'shade')}</div>
          <div class="stem-sortvenn">{outcomes}</div>
          <div class="stem-fillvenn">{fields}</div>
          <div class="stem-probtree">{branches}</div>
          <div class="stem-cells">{picks(cells, 'cell', 'radio')}</div>
          <table class="stem-contingency"><tr><th></th><th>Day</th></tr>
            <tr><th>East</th><td><input type="text"></td></tr></table>
          <div class="stem-cells" id="partial">{picks(cells[:-1], 'partial')}</div>
        </div>"""


def check(page):
    page.set_content(markup())
    page.add_style_tag(path=ROOT / 'assess2/stemwidgets.css')
    page.evaluate("""() => {
        window.imathasAssess = {init() { document.querySelector('#shade3').checked = true; }};
        window.changes = [];
        document.addEventListener('change', e => changes.push(e.target.name));
    }""")
    page.add_script_tag(path=ROOT / 'javascript/stemwidgets.js')
    # The player restores saved answers without firing input or change.
    page.evaluate('imathasAssess.init()')
    zones = page.locator('.stem-venn .stem-zone')
    expect(zones).to_have_count(4)
    expect(zones.nth(1)).to_have_attribute('aria-pressed', 'true')
    zones.nth(3).press('Space')
    expect(page.locator('#shade0')).to_be_checked()
    page.locator('#shade0').evaluate("el => { el.disabled = true; el.className = 'ansgrn'; }")
    expect(zones.nth(3)).to_have_attribute('aria-disabled', 'true')
    expect(zones.nth(3)).to_have_class('stem-zone stem-grn stem-disabled')
    zones.nth(3).dispatch_event('click')
    expect(page.locator('#shade0')).to_be_checked()

    tray = page.locator('.stem-outcome')
    target = page.locator('.stem-sortvenn .stem-zone')
    target.nth(0).press('Enter')
    expect(page.locator('[name=qn0]')).to_have_value('A only')
    expect(tray.nth(1)).to_have_attribute('aria-pressed', 'true')
    target.nth(1).press('Enter')
    tray.first.tap()
    target.nth(2).press('Enter')
    expect(page.locator('[name=qn0]')).to_have_value('B only')
    assert page.evaluate('changes') == ['shade', 'qn0', 'qn1', 'qn0']
    page.locator('.stem-prob-details summary').tap()
    page.locator('[name=qn1]').select_option(label='Neither')
    expect(tray.nth(1).locator('small')).to_have_text('Neither')

    middle = page.locator('.stem-fillvenn .stem-zone').nth(1)
    middle.press('Enter')
    expect(page.locator('#field1')).to_be_focused()
    page.keyboard.type('17')
    expect(middle.locator('.stem-zone-value')).to_have_text('17')
    expect(page.locator('.stem-branch')).to_have_count(8)
    expect(page.locator('.stem-branch input').nth(5)).to_have_attribute('aria-label', 'Probability of x given B')
    expect(page.locator('.stem-contingency input')).to_have_attribute('aria-label', 'East, Day')
    page.get_by_role('button', name='East, Day, 2').tap()
    page.get_by_role('button', name='West, Night, 2').tap()
    expect(page.locator('#cell1')).to_be_checked()
    expect(page.get_by_role('button', name='East, Day, 2')).to_have_attribute('aria-pressed', 'false')
    # Incomplete grids retain their original choices.
    expect(page.locator('#partial .stem-cell')).to_have_count(0)
    expect(page.locator('#partial label').first).to_be_visible()


if __name__ == '__main__':
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=shutil.which('google-chrome'))
        page = browser.new_page(viewport={'width': 390, 'height': 844}, has_touch=True)
        errors = []
        page.on('pageerror', lambda exc: errors.append(str(exc)))
        page.on('console', lambda msg: errors.append(msg.text) if msg.type == 'error' else None)
        check(page)
        assert not errors, errors
        browser.close()
        print('Probability controls passed')
