"""Playwright checks for the public examples, using only local files and the standalone engine."""
import json
import os
import re
import shutil
import subprocess
from pathlib import Path
from tempfile import TemporaryDirectory

from playwright.sync_api import expect, sync_playwright

WIDTHS = (1280, 320)
STYLES = ('imascore.css', 'myopenstem-theme.css', 'myopenstem-paper.css', 'myopenstem-frame.css',
          'assess2/stemwidgets.css', 'assess2/vue-src/src/player.css', 'assess2/stemchemistry.css')


def render(root, examples):
    engine = os.environ.get('ENGINE') or 'podman'
    image = os.environ.get('CHECK_IMAGE') or 'localhost/studio-release-app:latest'
    command = [engine, 'run', '--rm', '--network', 'none', '--security-opt', 'label=disable',
               '-i', '-v', f'{root}:/app:ro', '--entrypoint', 'php', image, '/app/tests/authoring_examples_render.php']
    output = subprocess.run(command, input=json.dumps(examples), text=True, stdout=subprocess.PIPE, check=True)
    return json.loads(output.stdout)


def check_width(page, case):
    width = page.viewport_size['width']
    # The graphs redraw on resize. Let their observer run before measuring.
    scroll = page.evaluate('''async () => {
        await new Promise(requestAnimationFrame);
        return document.documentElement.scrollWidth;
    }''')
    assert scroll <= width, (case, width, scroll)
    clipped = page.locator('pre, .question input[type="text"], .question button').evaluate_all('''els =>
        els.filter(el => {
            const box = el.getBoundingClientRect();
            return box.left < -1 || box.right > innerWidth + 1;
        }).map(el => el.name || el.className || el.tagName)''')
    assert not clipped, (case, width, clipped)


def manual(page, root, examples):
    page.goto((root / 'help.html').as_uri())
    page.locator('a[href="docs/intro-statistics.html"]').first.click()
    for width in WIDTHS:
        page.set_viewport_size({'width': width, 'height': 900})
        check_width(page, 'manual')
        for name, _, control, prompt in examples:
            if not name.startswith('teacher-'):
                continue
            section = '#' + name.removeprefix('teacher-')
            page.locator(f'nav a[href="{section}"]').click()
            assert page.url.endswith(section), name
            for field, text in [('qtext', prompt), ('control', control)]:
                block = page.locator(f'{section} pre code.{field}')
                if width == 1280:
                    page.keyboard.press('Tab')
                    assert block.evaluate('el => el === document.activeElement'), (name, field)
                else:
                    block.click()
                assert page.evaluate('getSelection().toString().trim()') == text, (name, field)


def mount(page, root, fixture, html, layout, case):
    styles = ''.join(f'<link rel="stylesheet" href="{(root / path).as_uri()}">' for path in STYLES)
    shell = 'id="app" class="assess-player"' if layout == 'student' else 'class="questionwrap"'
    fixture.write_text(f'<!doctype html><meta charset="utf-8">{styles}'
                       f'<body class="stem-paper-shell"><form {shell}>{html}</form>', encoding='utf-8')
    page.goto(fixture.as_uri())
    # Check the fallback first, then mount the widgets on those same fields.
    # An empty presence marker lets autosave distinguish a cleared group.
    # It never carries a choice or replaces a visible answer field.
    inputs = page.locator('.question input[name^="qn"]')
    assert inputs.evaluate_all("""els => {
        const names = els.filter(e => e.type === 'checkbox').map(e => e.name.split('[')[0]);
        const markers = els.filter(e => e.type === 'hidden');
        return markers.length === new Set(names).size &&
            names.every(name => markers.some(m => m.name === name + '-multans' && m.value === ''));
    }"""), case
    fields = page.locator('.question input[name^="qn"]:not([type="hidden"])')
    if not fields.count():
        fields = page.locator('.question select[name^="qn"]')
    assert fields.count() and fields.evaluate_all('els => els.every(e => e.getClientRects().length)'), case
    assert page.locator('.question input[type="text"]:not([value=""]), .question input:checked').count() == 0, case
    numbers = page.locator('.question input[type="text"][name^="qn"]').count()
    if 'stem-chem' in html:
        page.add_script_tag(path=root / 'javascript/stemchemistry.js')
    page.add_script_tag(path=root / 'javascript/stemwidgets.js')
    return fields, numbers


def question(page, root, fixture, html, prompt, layout, case):
    fields, numbers = mount(page, root, fixture, html, layout, case)
    # Compare with the prompt so a wrapper stripped by PHP is also a failure.
    widgets = set(re.findall(r'<div class="(stem-[a-z-]+)"', prompt)) - {'stem-boxes', 'stem-work'}
    assert widgets, case
    if 'stem-responses' in widgets:
        widgets.remove('stem-responses')
        assert page.locator('.stem-responses .stem-entry[data-stem]').count() == numbers, case
        assert page.locator('.stem-entry-step').count() == 2 * numbers, case
        assert page.get_by_role('button', name='Clear selections').is_disabled(), case
    if page.locator('.stem-chem .sc-precision').count():
        assert not page.locator('.stem-editor:visible').count(), case
        for summary in page.locator('.sc-precision summary').all():
            summary.click()
    for cls in widgets:
        widget = page.locator(f'.question div.{cls}[data-stem="1"]')
        assert widget.count(), (case, cls)
        for instance in widget.all():
            assert instance.is_visible() and instance.locator('svg:visible, button:visible').count(), (case, cls)
    for width in WIDTHS:
        page.set_viewport_size({'width': width, 'height': 900})
        check_width(page, case)
        assert page.locator('.question input[type="text"][name^="qn"]:visible').count() == numbers, case
    if 'chosen-product' in case:
        expect(page.locator('.sc-note')).to_have_text('Choose the product below to compare atoms.')
        page.get_by_label('PbI(s)').check()
        page.locator('.sc-counter').get_by_role('button', name='Increase').press('Space')
        assert page.locator('.sc-term').last.inner_text().endswith('PbI(s)'), case
        assert page.locator('input.text[name^=qn]').evaluate_all('els => els.map(e => e.value)') == ['1', '', ''], case
    elif page.locator('.stem-chem[data-kind=balance]').count():
        page.locator('.sc-term').nth(1).press('Space')
        page.locator('.sc-counter button').nth(1).click()
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '1', ''], case
    if page.locator('.stem-chem[data-kind=geometry]').count():
        for counter in page.locator('.sc-counter').all():
            counter.locator('button').nth(1).click()
        assert page.locator('.sc-stick').count() == page.locator('.sc-lobe').count() == 1, case
        assert fields.last.input_value() == '', case
    if page.locator('.stem-chem[data-kind=piston]').count():
        page.locator('.sc-surface').press('ArrowUp')
        assert fields.input_value() == '0.01', case
        assert page.locator('.stem-editor').is_visible(), case
    if page.locator('.stem-chem[data-kind=ion-exchange]').count():
        picks = page.locator('.sc-ion-pick')
        picks.nth(0).press('Space')
        picks.nth(3).press('Enter')
        checked = "els => els.filter(e => e.checked).map(e => e.labels[0].textContent.trim())"
        assert fields.evaluate_all(checked) == ['RbNO₃'], case
        picks.nth(3).click()
        picks.nth(0).click()
        assert fields.evaluate_all(checked) == [], case
    if page.locator('.stem-chem[data-kind=proton-transfer]').count():
        page.locator('.sc-molecule-pick').first.press('Space')
        assert not page.locator('input:checked').count(), case
        page.locator('.sc-arrows button').last.press('Enter')
        assert page.locator('input:checked').evaluate('e => e.labels[0].textContent') == \
            'HClO₂(aq) + H₂O(l) ⇌ ClO₂⁻(aq) + H₃O⁺(aq)', case
    if page.locator('.stem-chem[data-kind=oxidation]').count():
        page.locator('.sc-samples button').last.press('Space')
        page.locator('.sc-state .sc-ruler').last.press('ArrowLeft')
        page.locator('.sc-state').first.get_by_role('button', name='Set to zero').click()
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '', '0', '-1'], case
    if page.locator('.stem-chem[data-kind=electrons]').count():
        page.locator('.sc-electron-row').last.get_by_role('button', name='Increase').press('Space')
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '1'], case
        assert page.locator('.sc-electrons span').count() == 1, case
    if page.locator('.stem-chem[data-kind=ion-ratio]').count():
        page.locator('.sc-state .sc-ruler').last.press('ArrowLeft')
        page.locator('.sc-charge-row').last.get_by_role('button', name='Increase').press('Space')
        assert page.locator('.sc-ions span').all_inner_texts() == ['As⁻'], case
        assert page.locator('.sc-built').inner_text() == 'Sr□As', case
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '-1', '', '1'], case
    if page.locator('.stem-chem[data-kind=ion-charge]').count():
        page.locator('.sc-samples button').last.press('Space')
        page.locator('.sc-electron-row').get_by_role('button', name='Increase').press('Space')
        page.locator('.sc-state').get_by_role('button', name='Set to zero').click()
        assert page.locator('.sc-electrons span').count() == 1, case
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '', '1', '0'], case
    if page.locator('.stem-chem[data-kind=shared-pairs]').count():
        page.locator('.sc-bond-tile').last.press('Space')
        page.locator('.sc-counter').first.get_by_role('button', name='Increase').press('Space')
        assert page.locator('.sc-pair-line').count() == 1 and not page.locator('.sc-bond-art .sc-warm').count(), case
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '', '1', ''], case
    if page.locator('.stem-chem[data-kind=bond-gap]').count():
        page.locator('.sc-samples button').last.press('Space')
        page.locator('.sc-gap .sc-ruler').press('ArrowRight')
        page.locator('.sc-counter').get_by_role('button', name='Increase').press('Space')
        assert page.locator('.sc-order').inner_text().split() == ['1', 'As–I'], case
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '', '', '', '0.1', '1'], case
    if page.locator('.stem-chem[data-kind=particle-counts]').count():
        page.locator('.sc-samples button').last.press('Space')
        page.locator('.sc-tally').last.press('Space')
        page.locator('.sc-atom-scale .sc-ruler').press('PageUp')
        assert page.locator('.sc-counted').count() == 10, case
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '', '', '10'], case
    if page.locator('.stem-chem[data-kind=isotope-symbol]').count():
        page.locator('.sc-nuclide .sc-charge').press('Space')
        page.locator('.sc-atom-scale .sc-ruler').press('ArrowLeft')
        assert page.locator('.sc-nuclide .sc-charge').inner_text() == '−', case
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '', '-1'], case
    if page.locator('.stem-chem[data-kind=isotope-mass]').count():
        page.locator('.sc-atom-scale .sc-ruler').press('ArrowRight')
        assert page.locator('.sc-isotope-tick').count() == 2, case
        assert fields.first.input_value() == '60.01', case
    if page.locator('.stem-chem[data-kind=periodic-table]').count():
        page.locator('.sc-element').last.press('Space')
        page.locator('.sc-group-grid button').nth(9).press('Space')
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '', '10'], case
    if page.locator('.stem-chem[data-kind=sample-sort][data-display=sort]').count():
        page.locator('.sc-sample-card').last.press('Space')
        assert 'level surface' in page.locator('.sc-evidence').inner_text(), case
        for column in page.locator('.sc-atom-options').all():
            column.locator('button').first.press('Space')
        changed = fields.evaluate_all("els => els.filter(e => e.value !== '-').map(e => e.labels[0].textContent.trim())")
        assert changed == ['Lot F', 'Lot F'], case
    if page.locator('.stem-chem[data-kind=sample-sort][data-display=paired]').count():
        page.locator('.sc-pieces').last.locator('button').first.press('Space')
        assert fields.evaluate_all("els => els.every(e => e.value === '-')"), case
        page.locator('.sc-pieces').first.locator('button').last.press('Space')
        assert fields.evaluate_all("els => els.filter(e => e.value !== '-').length") == 1, case
    if page.locator('.stem-chem[data-kind=sample-sort][data-display=evidence]').count():
        page.locator('.sc-sample-card').last.press('Space')
        categories, reasons = page.locator('.sc-atom-options').all()
        categories.locator('button').first.press('Space')
        assert categories.locator('.sc-sorted-names').first.inner_text() == 'Film', case
        reasons.locator('button').last.press('Space')
        changed = fields.evaluate_all("els => els.filter(e => e.value !== '-').map(e => e.labels[0].textContent.trim())")
        assert changed == ['Film', 'Film'], case
        categories.locator('button').first.press('Space')
        assert fields.evaluate_all("els => els.filter(e => e.value !== '-').length") == 1, case
    if page.locator('.stem-chem[data-kind=thermal-contact][data-display=compare]').count():
        first = page.locator('.sc-compare-row').first.locator('button').first
        first.press('Space')
        assert fields.evaluate_all("els => els.filter(e => e.value !== '-').map(e => e.labels[0].textContent.trim())") == ['Greater mass'], case
        first.press('Space')
        assert fields.evaluate_all("els => els.every(e => e.value === '-')"), case
    if page.locator('.stem-chem[data-kind=thermal-contact][data-display=flow]').count():
        page.locator('.sc-flow button').nth(1).press('Space')
        assert page.locator('.sc-direction').inner_text() == '←', case
        assert page.locator('input:checked').evaluate("e => e.labels[0].textContent.trim()") == 'Brick to slate', case
    if page.locator('.stem-chem[data-kind=thermal-measure]').count():
        scale = page.locator('.sc-thermometer .sc-surface')
        scale.press('ArrowRight')
        page.locator('.sc-reading').last.press('Space')
        scale.press('ArrowLeft')
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['0.1', '-1'], case
    if page.locator('.stem-chem[data-kind=heating-curve]').count():
        page.locator('.sc-reading').nth(1).press('Space')
        page.locator('.sc-thermometer .sc-surface').press('ArrowRight')
        assert fields.nth(1).input_value() == '1' and fields.first.input_value() == '', case
        assert page.locator('.sc-heating-guide').get_attribute('d').startswith('M'), case
    if page.locator('.stem-chem[data-kind=density-reading]').count():
        for digit in '4.20':
            page.locator('.sc-keypad button').filter(has_text=digit).press('Space')
        assert fields.input_value() == page.locator('.sc-density-value output').inner_text() == '4.20', case
    if page.locator('.stem-chem[data-kind=matter-measure][data-display=mass-change]').count():
        page.locator('.sc-beam .sc-surface').press('ArrowLeft')
        assert fields.input_value() == '-0.01', case
    if page.locator('.stem-chem[data-kind=matter-measure][data-display=syringe]').count():
        page.locator('.sc-trial .sc-surface').press('Home')
        assert page.locator('.sc-trial output').inner_text() == '12.0 mL' and not fields.first.input_value(), case
        page.locator('.sc-beam .sc-surface').press('ArrowRight')
        assert fields.first.input_value() == '0.01', case
    if page.locator('.stem-chem[data-kind=formula-builder]').count():
        page.locator('.sc-samples button').last.press('Space')
        page.locator('.sc-counter').last.locator('button').nth(1).press('Space')
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '', '', '', '', '1'], case
        assert page.locator('.sc-constructed').inner_text() == 'B × □ · H × 1', case
    if page.locator('.stem-chem[data-kind=ion-symbol]').count():
        page.locator('.sc-atom-options button', has_text='Nb').press('Space')
        page.locator('.sc-state .sc-surface').press('ArrowLeft')
        assert page.locator('.sc-ion-symbol').inner_text() == 'Nb⁻', case
        assert page.locator('input:checked').evaluate('e => e.labels[0].textContent.trim()') == 'Nb', case
    if page.locator('.stem-chem[data-kind=formula-sort]').count():
        page.locator('.sc-samples button', has_text='SrI₂').press('Space')
        page.locator('.sc-sort-bins button').first.press('Space')
        matched = fields.evaluate_all("els => els.filter(e => e.value !== '-').map(e => e.labels[0].textContent.trim())")
        assert matched == ['SrI₂'], case
    if page.locator('.stem-chem[data-kind=name-builder]').count():
        page.locator('.sc-pieces').last.locator('button', has_text='tetrafluoride').press('Space')
        assert not page.locator('input:checked').count(), case
        page.locator('.sc-pieces').first.get_by_role('button', name='xenon', exact=True).press('Space')
        assert page.locator('input:checked').evaluate('e => e.labels[0].textContent.trim()') == 'xenon tetrafluoride', case
    if 'reaction-match' in case:
        page.locator('.sc-tools button', has_text='B').first.click()
        assert page.locator('.sc-trace').inner_text().replace('\n', '').startswith('2HgO'), case
        assert fields.evaluate_all("els => els.every(e => e.value === '-')"), case
    if page.locator('.stem-chem[data-kind=formula-count]').count():
        page.locator('.sc-formula button').press('Space')
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['1', ''], case
    if page.locator('.stem-chem[data-kind=formula-mass]').count():
        if page.locator('.sc-samples').count():
            page.locator('.sc-formula button:visible').last.press('Enter')
            page.locator('.sc-samples button').last.click()
            page.locator('.sc-beam .sc-ruler').press('ArrowRight')
            assert fields.evaluate_all('els => els.map(e => e.value)') == ['1', '', '', '0.01'], case
        else:
            page.locator('.sc-scope button').last.press('Enter')
            page.locator('.sc-counter').get_by_role('button', name='Increase').press('Space')
            page.locator('.sc-beam .sc-ruler').press('ArrowRight')
            assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '', '', '', '1', '0.001', ''], case
    if page.locator('.stem-chem[data-kind=mole-conversion]').count():
        page.locator('.sc-samples button').last.press('Space')
        page.locator('.sc-beam .sc-ruler').last.press('End')
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '', '', '1.000'], case
    if page.locator('.sc-factor').count():
        page.locator('.sc-factor .sc-counter').last.get_by_role('button', name='Increase').press('Space')
        assert fields.evaluate_all('els => els.map(e => e.value)') == ['', '1', ''], case
    if page.locator('.sc-comparison').count():
        page.locator('.sc-comparison .sc-surface').last.press('End')
        assert fields.first.input_value() == '', case
        assert fields.last.input_value() == ('125' if 'writer-yield' in case else '0.600'), case
    if page.locator('.sc-role').count():
        pick = page.get_by_role('button', name='CO · Limiting')
        pick.press('Space')
        assert fields.evaluate_all("els => els.filter(e => e.value !== '-').map(e => e.labels[0].textContent)") == ['CO'], case
        pick.click()
        assert fields.evaluate_all("els => els.every(e => e.value === '-')"), case
    if page.locator('.sc-tray').count():
        page.locator('.sc-tray').first.press('Enter')
        page.locator('.sc-tray').last.press('Enter')
        assert fields.first.input_value() == '1' and fields.last.input_value() == '', case
        assert not page.locator('input:checked').count(), case
    if page.locator('.stem-chem[data-kind=gas-volumes]').count():
        page.locator('.sc-vessel[role=slider]').last.press('ArrowUp')
        assert fields.first.input_value() == '' and fields.last.input_value() == '0.01', case
    if page.locator('.stem-chem[data-kind=gas-formula]').count():
        assert page.locator('.sc-fixed').count() == 3, case
        page.locator('.sc-counter').first.get_by_role('button', name='Increase').press('Space')
        assert fields.first.input_value() == '1' and fields.last.input_value() == '', case
    if page.locator('.stem-chem[data-kind=gas-collection]').count():
        page.locator('.sc-collection .sc-surface').press('Home')
        assert fields.input_value() == '80.0', case
    if page.locator('.sc-quantity').count():
        page.locator('.sc-ruler').first.press('ArrowRight')
        if numbers == 4:
            page.locator('.sc-ruler').last.press('End')
            page.get_by_role('button', name='Decrease Ne amount · Exponent').click()
            assert fields.evaluate_all('els => els.map(e => e.value)') == ['1.001', '-1', '9.99', ''], case
        else:
            assert fields.first.input_value() == '0.0001' and fields.last.input_value() == '', case
    if page.locator('.sc-lab-surface').count():
        slider = page.get_by_role('slider')
        assert slider.get_attribute('aria-orientation') == 'vertical', case
        assert slider.get_attribute('aria-valuetext') == 'Unset', case
        if numbers > 1:
            page.locator('.sc-stage').last.press('Space')
        slider.press('Home')
        assert float(fields.last.input_value()) == 0, case
        slider.press('ArrowUp')
        assert float(fields.last.input_value()) > 0, case
        if numbers > 1:
            assert fields.first.input_value() == '', case
        slider.press('Delete')
        assert fields.last.input_value() == '', case
    if page.locator('.sc-moment').count():
        page.locator('.sc-moment').last.press('Space')
        selected = fields.evaluate_all('els => els.filter(e => e.checked).map(e => e.labels[0].textContent.trim())')
        assert selected == ['C'], case
    if page.locator('.stem-responses').count():
        entry = page.locator('.stem-entry[data-mode=probability]')
        field = entry.locator('input.text')
        slider = entry.get_by_role('slider')
        assert field.input_value() == '' and entry.locator('.stem-entry-thumb').is_hidden(), case
        slider.press('Home')
        assert field.input_value() == '0.00' and entry.locator('.stem-entry-thumb').is_visible(), case
        slider.press('ArrowRight')
        assert field.input_value() == '0.01', case
        field.fill('0.350')
        entry.locator('.stem-entry-step').last.click()
        assert field.input_value() == '0.360' and slider.get_attribute('aria-valuenow') == '0.36', case
        slider.press('Delete')
        assert field.input_value() == '' and entry.locator('.stem-entry-thumb').is_hidden(), case
        checks = page.locator('input[type=checkbox]')
        checks.first.check()
        assert page.get_by_role('status').filter(has_text='Selected 1').count() == 1, case
        page.get_by_role('button', name='Clear selections').click()
        assert page.locator('input[type=checkbox]:checked').count() == 0, case
    if page.locator('.stem-coverage').count():
        page.get_by_role('button', name='Draw 20').click()
        page.get_by_text('Inspect interval values').click()
    if page.locator('.stem-run').count():
        page.locator('.question input[type="text"][name^="qn"]').first.fill('2')
        page.locator('.stem-run').first.click()
    if 'stem-observations' in widgets:
        page.get_by_text('Select individual observations').click()
        duplicates = page.get_by_role('button', name=re.compile('· 5$'))
        assert duplicates.count() == 2, case
        for button in duplicates.all():
            button.press('Space')
        assert fields.input_value() == '2', case
    if 'stem-bins' in widgets:
        page.get_by_text('Select bins by range').click()
        page.locator('.stem-bin-choice').nth(1).press('Space')
        assert page.locator('.stem-bin[aria-pressed="true"]').count() == 1, case
        assert fields.input_value() == '', case
        fields.fill('6')
        page.get_by_role('button', name='Clear highlights').click()
        assert fields.input_value() == '6', case
    if page.locator('.stem-scatter[data-refit]').count():
        page.get_by_text('All points included').click()
        page.locator('.stem-omit').last.press('Space')
        page.get_by_role('button', name='Show residuals').click()
        assert fields.evaluate_all('els => els.every(e => !e.value)'), case
    if page.locator('.stem-events[data-view="coins"]').count():
        page.get_by_role('button', name='HT', exact=True).press('Space')
        assert page.locator('input[type="checkbox"]:checked').count() == 1, case
    if page.locator('.stem-series[data-observed]').count():
        assert page.locator('rect.stem-observed:visible').count() == numbers, case
    shaded = page.locator('div.stem-axis[data-shade="left"]')
    if shaded.count():
        middle = shaded.evaluate('el => (Number(el.dataset.min) + Number(el.dataset.max)) / 2')
        shaded.locator('input[type="text"]').fill(str(middle))
        assert page.locator('.stem-area.stem-shaded').is_visible(), case
    check_width(page, case)


# Additional control combinations for the two player layouts. The editor
# example above stays short enough to copy into a real question.
ANSWERS = ('controls-test', 'multipart', """
$anstypes = array("number","calculated","number","string","choices","choices","number","number","number","multans")
$answer = array(-0.2,"1/2",5.25,"mean",1,0,0,2,4)
$questions[4] = array("A","B","C")
$displayformat[4] = "select"
$questions[5] = array("The slope is positive for all samples.","The slope may be positive or negative.","The slope is negative for all samples.")
$questions[9] = array("1","2","3","4","5")
$answers[9] = "0,3"
$displayformat[9] = "horiz"
""", """
<div class="stem-responses">
<p>Correlation <span class="stem-entry" data-mode="correlation">$answerbox[0]</span></p>
<p>Probability <span class="stem-entry" data-mode="probability">$answerbox[1]</span></p>
<p>Standard score <span class="stem-entry" data-mode="zscore">$answerbox[2]</span></p>
<p>Statistic <span class="stem-entry" data-mode="term">$answerbox[3]</span></p>
<p>$answerbox[4]</p>
$answerbox[5]
<table class="stats"><tr><td>$answerbox[6]</td></tr><tr><td>$answerbox[7]</td></tr><tr><td>$answerbox[8]</td></tr></table>
$answerbox[9]
</div>
""")


def answer_controls(page, root, fixture, html, layout):
    mount(page, root, fixture, html, layout, layout)
    for width in WIDTHS:
        page.set_viewport_size({'width': width, 'height': 900})
        check_width(page, layout)
    assert not page.locator('.stem-responses button:not([type=button]), .stem-responses button[name]').count()
    correlation = page.locator('.stem-entry[data-mode=correlation]')
    correlation.get_by_role('slider').press('Home')
    assert float(correlation.locator('input.text').input_value()) == -1
    probability = page.locator('.stem-entry[data-mode=probability]')
    field = probability.locator('input.text')
    field.fill('1/2')
    assert probability.get_by_role('slider').get_attribute('aria-valuenow') == '0.5'
    assert probability.locator('.stem-entry-step:disabled').count() == 2 and field.input_value() == '1/2'
    field.fill('2/0')
    assert probability.locator('.stem-entry-thumb').is_hidden() and field.input_value() == '2/0'
    standard = page.locator('.stem-entry[data-mode=zscore]')
    standard.locator('input.text').fill('-12.5')
    scale = standard.get_by_role('slider')
    assert [scale.get_attribute('aria-value' + k) for k in ('min', 'max', 'now')] == ['-16', '16', '-12.5']
    standard.locator('input.text').evaluate('el => el.readOnly = true')
    assert scale.get_attribute('aria-disabled') == 'true' and standard.locator('.stem-entry-step:disabled').count() == 2
    scale.press('Delete')
    assert standard.locator('input.text').input_value() == '-12.5'
    term = page.locator('.stem-entry[data-mode=term]')
    term.locator('input.text').fill('mean')
    term.get_by_role('button', name='Clear').click()
    assert term.locator('input.text').input_value() == ''
    term.get_by_role('button', name='Undo').press('Space')
    assert term.locator('input.text').input_value() == 'mean'
    pill = page.locator('.stem-reversible .stem-pill').first
    assert pill.bounding_box()['width'] >= 44
    pill.click()
    assert page.locator('select.stem-picked-from').input_value() != 'NA'
    pill.click()
    assert page.locator('select.stem-picked-from').input_value() == 'NA'
    option = page.locator('.stem-compare li').first
    mark = option.locator('.stem-rule-out')
    mark.press('Space')
    assert mark.get_attribute('aria-pressed') == 'true' and not option.locator('input').is_checked()
    option.locator('label').click()
    assert mark.get_attribute('aria-pressed') == 'false' and option.locator('input').is_checked()
    cells = page.locator('.stem-response-table input.text')
    cells.first.fill('0')
    assert page.get_by_role('status').filter(has_text='Filled 1 / 3').is_visible()
    page.get_by_role('button', name='Next blank').click()
    assert cells.nth(1).evaluate('el => document.activeElement === el')
    checks = page.locator('.stem-position-grid input[type=checkbox]')
    checks.first.check()
    checks.last.check()
    assert page.get_by_role('status').filter(has_text='Selected 2').is_visible()
    page.get_by_role('button', name='Clear selections').click()
    assert not page.locator('.stem-position-grid input:checked').count()


def math_entries(page, root, fixture, layout):
    # Reopening a scored response adds both an editor and a mark inside the field.
    answers = ['3', r'12\sqrt{11}-9\sqrt{5}', r'\frac{1311}{7}+\frac{126}{13}-\sqrt{8}', '1234567890' * 6]
    prompts = ''.join(f'<p>Value {i} <span class="stem-entry"><input type="text" class="text ansgrn" '
                      f'id="qn{i}" name="qn{i}" aria-label="Value {i}" data-mq="calculated" value=""></span></p>'
                      for i in range(len(answers)))
    fields, _ = mount(page, root, fixture, f'<div class="question">{prompts}</div>', layout, layout)
    for path in ('mathquill/mathquill-basic.css', 'mathquill/mqeditor.css', 'assess2/vue/css/style.css'):
        page.add_style_tag(url=(root / path).as_uri())
    for path in ('javascript/jquery.min.js', 'mathquill/mathquill.min.js', 'mathquill/mqeditor.js'):
        page.add_script_tag(path=root / path)
    page.evaluate("MQeditor.setConfig({layoutstyle: 'under', layout: {flow: 'row', contents: [{b: '1'}]}})")
    fields.evaluate_all('''(els, values) => els.forEach((el, i) => {
        el.value = values[i];
        MQeditor.toggleMQ(el, true, true);
    })''', answers)
    editors = page.locator('.stem-entry[data-stem] > .mq-editable-field.ansgrn')
    assert editors.count() == len(answers)
    assert editors.first.evaluate('el => parseFloat(getComputedStyle(el).paddingRight) >= 17'), layout
    for width in (320, 390, 1280):
        page.set_viewport_size({'width': width, 'height': 900})
        page.evaluate('document.fonts.ready')
        check_width(page, layout)
        sizes = editors.evaluate_all('''els => els.map(el => {
            const math = el.querySelector('.mq-root-block');
            const pad = el.parentElement.querySelector('.stem-entry-pad');
            const box = el.getBoundingClientRect();
            return [math.scrollWidth - math.clientWidth, box.right, pad.getBoundingClientRect().top < box.bottom];
        })''')
        for i, (overflow, right, alongside) in enumerate(sizes):
            assert right <= width + 1, (layout, width, i, right)
            if i < len(answers) - 1 or width == 1280:
                assert overflow <= 1, (layout, width, i, overflow)
            if not i:
                assert alongside, (layout, width, 'short answer controls wrapped')
        if width == 320:
            # Longer than the phone. Both ends must be reachable without changing the answer.
            assert sizes[-1][0] > 0
            editors.last.click()
            math = editors.last.locator('.mq-root-block').element_handle()
            page.keyboard.press('End')
            page.wait_for_function('el => el.scrollLeft + el.clientWidth >= el.scrollWidth - 1', arg=math)
            page.keyboard.press('Home')
            page.wait_for_function('el => el.scrollLeft <= 1', arg=math)
            page.keyboard.press('Tab')
        assert page.evaluate('Array.from(new FormData(document.forms[0]).values())') == answers
    # Less space than the initial editor width. The buttons can move down.
    page.locator('.question').evaluate("el => el.style.width = '104px'")
    assert editors.evaluate_all('''els => els.every(el => {
        const box = el.parentElement.getBoundingClientRect();
        return el.getBoundingClientRect().right <= box.right + 1 && el.scrollWidth <= el.clientWidth + 1;
    })'''), layout
    # Auto-sized tables use the intrinsic width of their cells.
    page.set_viewport_size({'width': 320, 'height': 900})
    editors.last.evaluate('''el => {
        const question = el.closest('.question');
        question.style.width = '';
        const row = question.appendChild(document.createElement('table')).insertRow();
        row.insertCell().textContent = 'Value';
        row.insertCell().append(el.parentElement);
    }''')
    check_width(page, layout + ' table')


def check_browser(root, examples):
    rendered = render(root, [*examples, ANSWERS])
    with sync_playwright() as p, TemporaryDirectory() as tmp:
        browser = p.chromium.launch(executable_path=shutil.which('google-chrome'))
        page = browser.new_page(offline=True)
        page.set_default_timeout(5000)
        errors = []
        page.on('pageerror', lambda exc: errors.append(str(exc)))
        page.on('console', lambda msg: errors.append(msg.text) if msg.type == 'error' else None)
        manual(page, root, examples)
        assert not errors, errors
        for layout in ('student', 'preview'):
            answer_controls(page, root, Path(tmp) / 'answers.html', rendered[ANSWERS[0]][layout], layout)
            math_entries(page, root, Path(tmp) / 'math.html', layout)
            assert not errors, (layout, errors)
        for name, _, _, prompt in examples:
            for layout in ('student', 'preview'):
                case = f'{name} {layout}'
                question(page, root, Path(tmp) / 'question.html', rendered[name][layout], prompt, layout, case)
                assert not errors, (case, errors)
        browser.close()
    print(f'Checked {len(examples)} rendered examples in student and preview layouts at {WIDTHS} pixels')
