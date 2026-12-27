"""Playwright checks for the public examples, using only local files and the standalone engine."""
import json
import os
import re
import shutil
import subprocess
from pathlib import Path
from tempfile import TemporaryDirectory

from playwright.sync_api import sync_playwright

WIDTHS = (1280, 320)
STYLES = ('imascore.css', 'myopenstem-theme.css', 'myopenstem-paper.css', 'myopenstem-frame.css',
          'assess2/stemwidgets.css', 'assess2/vue-src/src/player.css')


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


def question(page, root, fixture, html, prompt, layout, case):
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
    assert fields.count() and fields.evaluate_all('els => els.every(e => e.getClientRects().length)'), case
    assert page.locator('.question input[type="text"]:not([value=""]), .question input:checked').count() == 0, case
    numbers = page.locator('.question input[type="text"][name^="qn"]').count()
    page.add_script_tag(path=root / 'javascript/stemwidgets.js')
    # Compare with the prompt so a wrapper stripped by PHP is also a failure.
    widgets = set(re.findall(r'<div class="(stem-[a-z-]+)"', prompt)) - {'stem-boxes'}
    assert widgets, case
    for cls in widgets:
        widget = page.locator(f'.question div.{cls}[data-stem="1"]')
        assert widget.is_visible() and widget.locator('svg:visible, button:visible').count(), (case, cls)
    for width in WIDTHS:
        page.set_viewport_size({'width': width, 'height': 900})
        check_width(page, case)
        assert page.locator('.question input[type="text"][name^="qn"]:visible').count() == numbers, case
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


def check_browser(root, examples):
    rendered = render(root, examples)
    with sync_playwright() as p, TemporaryDirectory() as tmp:
        browser = p.chromium.launch(executable_path=shutil.which('google-chrome'))
        page = browser.new_page(offline=True)
        page.set_default_timeout(5000)
        errors = []
        page.on('pageerror', lambda exc: errors.append(str(exc)))
        page.on('console', lambda msg: errors.append(msg.text) if msg.type == 'error' else None)
        manual(page, root, examples)
        assert not errors, errors
        for name, _, _, prompt in examples:
            for layout in ('student', 'preview'):
                case = f'{name} {layout}'
                question(page, root, Path(tmp) / 'question.html', rendered[name][layout], prompt, layout, case)
                assert not errors, (case, errors)
        browser.close()
    print(f'Checked {len(examples)} rendered examples in student and preview layouts at {WIDTHS} pixels')
