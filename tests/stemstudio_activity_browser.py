"""Exercise Studio's actual template, module and autosave without a database or a server.

PHP_BIN=php python3 tests/stemstudio_activity_browser.py [FigureStudio-export-directory]
The optional directory contains plant-cell-3d.activity.json and slope-triangle.activity.json.
If present, volume-reading.activity.json exercises the exported five-position slider.
"""
import base64
from email import policy
from email.parser import BytesParser
import hashlib
import json
import os
from pathlib import Path
from subprocess import check_output
import sys
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[1]


def activity_upload(request):
    """Read the file part independently of field order and boundary strings."""
    content_type = request.headers['content-type'].encode()
    message = BytesParser(policy=policy.default).parsebytes(
        b'Content-Type: ' + content_type + b'\r\n\r\n' + request.post_data_buffer)
    parts = {part.get_param('name', header='content-disposition'): part for part in message.iter_parts()}
    assert set(parts) == {'file'}
    assert parts['file'].get_content_type() == 'image/png'
    return parts['file'].get_payload(decode=True)


def page_html(worksheet=False):
    template = (ROOT / "course/stemstudio.php").read_text().split('<div class="stem-studio"', 1)[1]
    template = '<div class="stem-studio"' + template.split("<?php require_once '../footer.php'")[0]
    # PHP reads this fragment from stdin at the site root. Resolve any
    # template-relative paths as if running the original course file.
    template = template.replace("__DIR__", "(__DIR__.'/course')")
    setup = """<?php
require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require 'includes/stemstudioauthor.php';
require 'includes/stemstudioconversion.php';
$composerOptions=stemStudioComposerOptions();
$aid=$cid=1; $name='Figure assignment'; $staticroot=''; $token='local-test';
$figuresReady=$worksheetSourceReady=$pdfUploadReady=$draftReady=false; $rubricDraftLabel='Draft rubrics';
?><!doctype html><html><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/course/stemstudio.css"></head><body>"""
    if worksheet:
        setup = setup.replace('?><!doctype html>', '$worksheetSourceReady=true;\n?><!doctype html>')
    end = '<script type="module" src="/javascript/stemstudio.js"></script></body></html>'
    html = check_output([os.environ.get('PHP_BIN', 'php')], cwd=ROOT, input=(setup+template+end).encode())
    version = hashlib.sha256((ROOT / 'img/studio/catalog.json').read_bytes()).hexdigest()[:16]
    assert f'data-catalog-version="{version}"'.encode() in html
    return html


def examples():
    if len(sys.argv) > 1:
        folder = Path(sys.argv[1])
        names = ['plant-cell-3d', 'slope-triangle']
        if (folder / 'volume-reading.activity.json').is_file():
            names.append('volume-reading')
        return [json.loads((folder / (name+'.activity.json')).read_text()) for name in names]
    def png(slug):
        image = (ROOT / 'img/studio' / (slug+'.png')).read_bytes()
        return 'data:image/png;base64,' + base64.b64encode(image).decode()
    base = {'format': 'figure-activity-1', 'points': 1}
    return [{**base, 'type': 'plantcell', 'title': 'Plant cell', 'targets': ['chloroplast', 'nucleus'],
             'partial': True, 'prompt': 'Select the nucleus and a chloroplast.'},
            {**base, 'type': 'figureviews', 'title': 'Choose the graph', 'prompt': 'Which graph shows slope?',
             'views': [{'png': png(slug), 'credit': credit, 'alt': slug} for slug, credit in
                       [('slope-triangle', 100), ('box-plot', 0), ('scatterplot', 30)]]}]


def exercise(browser, width, html, exports):
    page = browser.new_page(viewport={'width': width, 'height': 820}, has_touch=width < 500)
    page.set_default_timeout(5000)
    errors, images, saves = [], {}, []
    page.on('pageerror', lambda exc: errors.append(str(exc)))
    plant, figures, *volume = exports

    def respond(route):
        req = route.request
        url = urlsplit(req.url)
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={'draft': {'document': saves[-1] if saves else None, 'revision': len(saves)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                                          'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'autosave':
                payload = req.post_data_json
                assert payload['revision'] == len(saves)
                saves.append(payload['draft'])
                return route.fulfill(json={'revision': len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 1, 'seeds': [1], 'html': 'Question preview'}})
            if action == 'saveIllustration':
                data = activity_upload(req)
                assert data.startswith(b'\x89PNG')
                name = 'studio-' + hashlib.sha256(data).hexdigest()
                images[name+'.png'] = data
                return route.fulfill(json={'id': name})
            errors.append(action)
            return route.abort()
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(content_type='image/png', body=images[Path(url.path).name])
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    # Record where the real renderer places each numbered pin so a tap exercises its hit test.
    page.add_init_script('''{
        const draw = CanvasRenderingContext2D.prototype.fillText;
        CanvasRenderingContext2D.prototype.fillText = function(label, x, y, ...args) {
            if (this.canvas.closest('.fl-plant')) (this.canvas.pins ??= {})[label] = {x, y};
            return draw.call(this, label, x, y, ...args);
        };
    }''')
    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards = page.locator('#studio-draft-questions > fieldset')
    sync = page.locator('#studio-sync')
    def button(scope, label):
        return scope.get_by_role('button', name=label, exact=True)

    def upload(item):
        with page.expect_file_chooser() as chooser:
            button(page, 'Import figure activity').click()
        chooser.value.set_files({'name': 'lesson.activity.json', 'mimeType': 'application/json',
                                 'buffer': json.dumps(item).encode()})

    def saved():
        expect(sync).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]['questions']

    def layout():
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'), page.evaluate(
            '[...document.querySelectorAll("body *")].filter(e=>e.getBoundingClientRect().right>innerWidth+1).slice(0,8).map(el=>[el.tagName,el.id,el.className,el.getBoundingClientRect().right])')

    assert not errors, errors
    # Keep the legacy equal-credit path when the external fixture is weighted.
    legacy = {**plant, 'format': 'figure-activity-1'}
    legacy.pop('partWeights', None)
    upload(legacy)
    expect(cards).to_have_count(1)
    cell = cards.nth(0)
    expect(cell.get_by_label('Chloroplast', exact=True)).to_be_checked()
    expect(cell.get_by_label('Nucleus', exact=True)).to_be_checked()
    partial = cell.get_by_label('Allow partial credit', exact=False)
    expect(partial).to_be_checked()
    cell.get_by_label('Nucleus', exact=True).uncheck()
    expect(partial).to_be_disabled()
    expect(partial).not_to_be_checked()
    cell.get_by_label('Cell wall', exact=True).check()
    partial.check()
    cell.get_by_label('Points', exact=True).fill('4')
    cell.get_by_label('Prompt', exact=True).fill('Identify a chloroplast and the cell wall.')
    first = saved()[0]
    assert first['targets'] == ['chloroplast', 'wall'] and first['partial'] and first['points'] == 4
    layout()
    practice = page.get_by_role('dialog', name='Practice the question')
    score = practice.locator('p[role="status"]')
    button(cell, 'Try as student').click()
    expect(practice).to_contain_text(first['prompt'])
    parts = json.loads((ROOT / 'assessment/libs/plantcell/parts.json').read_text())
    numbers = [p['id'] for p in parts]
    check = button(practice, 'Check selection')
    check.click()
    expect(score).to_have_text('Select a part first.')
    for target, credit in [('chloroplast', 50), ('wall', 100), ('nucleus', 0)]:
        part = practice.locator('.fl-plant-parts button').nth(numbers.index(target))
        if target == 'chloroplast':
            assert not errors, errors
            canvas = practice.locator('canvas')
            pin = str(numbers.index(target) + 1)
            page.wait_for_function('id => !!document.querySelector("dialog canvas")?.pins?.[id]', arg=pin)
            coords = canvas.evaluate('(el, id) => el.pins[id]', pin)
            select = canvas.tap if width < 500 else canvas.click
            select(position=coords)
        elif width < 500:
            part.tap()
        else:
            part.press('Space')
        expect(part).to_have_attribute('aria-pressed', 'true')
        expect(score).to_be_empty()
        check.click()
        expect(score).to_have_text(f'Practice score · {credit}%')
    assert practice.evaluate('modal => modal.scrollWidth <= modal.clientWidth + 1')
    page.keyboard.press('Escape')
    expect(practice).to_have_count(0)
    expect(sync).to_have_text('Saved')
    custom=cell.get_by_label('Set a different share')
    custom.check()
    weights=cell.get_by_label('Chloroplast shares')
    weights.fill('0')
    expect(button(cell,'Try as student')).to_be_disabled()
    weights.fill('3')
    weighted=saved()[0]
    assert weighted['partWeights']=={'chloroplast':3,'wall':1}
    expect(cell.get_by_text('Chloroplast 75% · Cell wall 25%')).to_be_visible()
    page.reload()
    expect(weights).to_have_value('3')
    button(cell,'Try as student').click()
    practice.locator('.fl-plant-parts button').nth(numbers.index('chloroplast')).click()
    check.click()
    expect(score).to_have_text('Practice score · 75%')
    page.keyboard.press('Escape')
    custom.uncheck()
    assert 'partWeights' not in saved()[0]
    layout()
    upload(figures)
    expect(cards).to_have_count(2)
    view = cards.nth(1)
    slider_label = 'Let students preview figures with a slider'
    expect(cell.get_by_label(slider_label)).to_have_count(0)
    toggle = view.get_by_label(slider_label)
    expect(toggle).not_to_be_checked()
    expect(view.locator('img')).to_have_count(len(figures['views']))
    for i, entry in enumerate(figures['views']):
        img = view.locator('img').nth(i)
        expect(img).to_have_attribute('alt', entry['alt'])
        assert images[Path(img.get_attribute('src')).name] == base64.b64decode(entry['png'].split(',')[1])
        expect(view.get_by_label(f'Figure {i+1} · credit (%)')).to_have_value(str(entry['credit']))
    button(view,'Enlarge figure 1').click()
    expect(view.locator('dialog img')).to_be_visible()
    button(view,'Close').click()
    view.get_by_label('Figure 3 · credit (%)').fill('60')
    view.get_by_label('Image description').nth(2).fill('An alternate diagram')
    second = saved()[1]
    assert [v['credit'] for v in second['views']] == [100, 0, 60]
    assert second['views'][2]['alt'] == 'An alternate diagram'
    layout()
    button(view, 'Try as student').click()
    for index, entry in enumerate(second['views'], 1):
        tab = button(practice, f'Figure {index}')
        if width < 500:
            tab.tap()
        else:
            tab.press('Enter')
        expect(tab).to_have_attribute('aria-pressed', 'true')
        expect(practice.locator('img')).to_have_attribute('alt', entry['alt'])
        expect(score).to_be_empty()
        button(practice, 'Choose this figure').click()
        expect(score).to_have_text(f"Figure {index} · practice score {entry['credit']}%")
    assert practice.evaluate('modal => modal.scrollWidth <= modal.clientWidth + 1')
    button(practice, 'Close').click()
    expect(practice).to_have_count(0)
    expect(sync).to_have_text('Saved')
    button(view,'Duplicate').click()
    expect(cards).to_have_count(3)
    cards.nth(2).get_by_label('Figure 3 · credit (%)').fill('100')
    copy = saved()
    assert copy[1] == second and copy[2]['views'][2]['credit'] == 100
    button(cards.nth(2),'Remove question').click()
    expect(cards).to_have_count(2)
    assert saved() == [first, second]
    page.reload()
    expect(cards).to_have_count(2)
    expect(partial).to_be_checked()
    expect(cell.get_by_label('Cell wall', exact=True)).to_be_checked()
    expect(view.get_by_label('Figure 3 · credit (%)')).to_have_value('60')
    layout()

    # Toggle a legacy activity, reload the saved draft, then preview without editing it.
    toggle.check()
    assert saved()[1] == {**second, 'slider': True}
    page.reload()
    expect(toggle).to_be_checked()
    revisions = len(saves)
    button(view, 'Try as student').click()
    slider = practice.get_by_role('slider', name='Preview a figure')
    clear = button(practice, 'Clear answer')
    expect(clear).to_be_disabled()
    expect(slider).to_have_attribute('min', '1')
    expect(slider).to_have_attribute('max', '3')
    expect(slider).to_have_attribute('step', '1')
    expect(slider).to_have_value('1')
    expect(score).to_be_empty()
    slider.press('ArrowRight')
    expect(slider).to_have_value('2')
    expect(score).to_be_empty()
    slider.press('End')
    expect(slider).to_have_attribute('aria-valuetext', 'Figure 3 of 3. An alternate diagram')
    expect(practice.locator('img')).to_have_attribute('alt', 'An alternate diagram')
    expect(score).to_be_empty()
    slider.press('Tab')
    expect(button(practice, 'Choose figure 3')).to_be_focused()
    page.keyboard.press('Enter')
    expect(score).to_have_text('Figure 3 · practice score 60%')
    expect(button(practice, 'Chosen figure 3')).to_be_disabled()
    expect(slider).to_be_focused()
    slider.press('Home')
    expect(slider).to_have_value('1')
    expect(score).to_have_text('Figure 3 · practice score 60%')
    choose = button(practice, 'Choose figure 1')
    if width < 500:
        choose.tap()
    else:
        choose.press('Space')
    expect(score).to_have_text('Figure 1 · practice score 100%')
    clear.click()
    expect(clear).to_be_disabled()
    expect(score).to_be_empty()
    expect(choose).to_be_enabled()
    assert practice.evaluate('modal => modal.scrollWidth <= modal.clientWidth + 1')
    page.keyboard.press('Escape')
    expect(practice).to_have_count(0)
    expect(sync).to_have_text('Saved')
    assert len(saves) == revisions
    toggle.uncheck()
    assert saved()[1] == second
    example = volume[0] if volume else {**figures, 'slider': True}
    upload(example)
    expect(cards).to_have_count(3)
    imported = cards.nth(2)
    expect(imported.get_by_label(slider_label)).to_be_checked()
    assert saved()[2]['slider'] is True
    button(imported, 'Try as student').click()
    expect(slider).to_have_attribute('max', str(len(example['views'])))
    if width < 500:
        slider.tap()
        expect(slider).to_have_value(str(1 + len(example['views']) // 2))
        expect(score).to_be_empty()
    slider.press('Home')
    for i, entry in enumerate(example['views'], 1):
        if i > 1:
            slider.press('ArrowRight')
        expect(practice.locator('img')).to_have_attribute('alt', entry['alt'])
        button(practice, f'Choose figure {i}').click()
        expect(score).to_have_text(f"Figure {i} · practice score {entry['credit']}%")
    button(practice, 'Close').click()
    layout()
    # Exercise the imported map independently from weights entered in the editor.
    upload({**plant, 'format':'figure-activity-2', 'partWeights': {'nucleus': 3}})
    expect(page.get_by_text('For weighted plant cells', exact=False)).to_be_visible()
    expect(cards).to_have_count(3)
    shares = plant.get('partWeights', {'nucleus': 1, 'chloroplast': 3})
    upload(plant if 'partWeights' in plant else {**plant, 'format':'figure-activity-2', 'partWeights': shares})
    expect(cards).to_have_count(4)
    source = cards.nth(3)
    expect(source.get_by_label('Set a different share')).to_be_checked()
    assert saved()[3]['partWeights'] == shares
    page.reload()
    chl = source.get_by_label('Chloroplast shares')
    expect(chl).to_have_value(str(shares['chloroplast']))
    expect(source.get_by_label('Nucleus shares')).to_have_value(str(shares['nucleus']))
    button(source, 'Try as student').click()
    practice.locator('.fl-plant-parts button').nth(numbers.index('chloroplast')).click()
    check.click()
    fraction = shares['chloroplast'] / sum(shares.values())
    expect(score).to_have_text(f'Practice score · {int(fraction * 1000 + .5) / 10:g}%')
    button(practice, 'Close').click()
    source.get_by_label('Points', exact=True).fill('7')
    assert saved()[3]['partWeights'] == shares
    source.get_by_label('Cell wall', exact=True).check()
    assert saved()[3]['partWeights'] == {**shares, 'wall': 1}
    source.get_by_label('Cell wall', exact=True).uncheck()
    assert saved()[3]['partWeights'] == shares
    chl.fill('')
    assert saved()[3]['partWeights']['chloroplast'] is None
    page.reload()
    expect(chl).to_have_value('')
    expect(button(source, 'Try as student')).to_be_disabled()
    chl.fill('7')
    assert saved()[3]['partWeights'] == {**shares, 'chloroplast': 7}
    # The PHP scorer rounds 201/400 to .503. Avoid losing the half step in JS.
    tie = {'chloroplast': 100, 'nucleus': 100, 'wall': 1, 'membrane': 99, 'vacuole': 100}
    upload({**plant, 'format':'figure-activity-2', 'targets':list(tie), 'partWeights':tie})
    expect(cards).to_have_count(5)
    assert saved()[4]['partWeights'] == tie
    button(cards.nth(4), 'Try as student').click()
    for key in ['chloroplast','wall','nucleus']:
        practice.locator('.fl-plant-parts button').nth(numbers.index(key)).click()
    check.click()
    expect(score).to_have_text('Practice score · 50.3%')
    button(practice, 'Close').click()
    # A saved map missing an entry must not be silently repaired on reload.
    del saves[-1]['questions'][3]['partWeights']['nucleus']
    page.reload()
    expect(button(source, 'Reset grading shares')).to_be_visible()
    expect(button(source, 'Try as student')).to_have_count(0)
    button(source, 'Reset grading shares').click()
    assert 'partWeights' not in saved()[3]
    expect(button(source, 'Try as student')).to_be_enabled()
    layout()
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    exports = examples()
    html = page_html()
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch()
        for width in (360, 1180):
            exercise(browser, width, html, exports)
            print(width, 'px activity editor, autosave and reload passed')
        browser.close()
