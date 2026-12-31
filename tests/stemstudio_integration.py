"""Exercise the teacher-to-print path on an isolated, freshly seeded UI test site.

Requires the matching figure runtime. Only the local synthetic class and Studio
starter fixtures are used. The draft and worksheet stay in the disposable DB.
See docs/studio-integration.md for setup and cleanup.
"""
import argparse
from contextlib import contextmanager
from copy import deepcopy
from hashlib import sha256
import json
import os
from pathlib import Path
import re
import socket
from urllib.parse import urlsplit
from xml.etree import ElementTree
from zipfile import ZipFile

from playwright.sync_api import expect, sync_playwright


def wait_ready(page):
    page.wait_for_function("document.querySelector('#stem-studio') && !document.querySelector('.studio-panel[aria-busy]')")


def request(page, action, click):
    with page.expect_response('**/stemstudio-api.php?*action=' + action) as result:
        click()
    assert result.value.ok, (action, result.value.status)
    wait_ready(page)
    return result.value.json()


def pick(page, title):
    page.locator('#studio-browse').click()
    page.locator('#studio-filter input[type=search]').fill(title)
    page.locator('#studio-results button').filter(has=page.get_by_text(title, exact=True)).click()
    expect(page.locator('#studio-picker')).to_be_hidden()


def pixels(image):
    # Normalize transparent pixels against the same paper surface as the exporter.
    return image.evaluate("""async img => {
        await img.decode();
        const c = document.createElement('canvas');
        c.width = img.naturalWidth; c.height = img.naturalHeight;
        const ctx = c.getContext('2d', {alpha:false});
        ctx.fillStyle = 'white'; ctx.fillRect(0,0,c.width,c.height);
        ctx.drawImage(img,0,0);
        return c.toDataURL();
    }""")


def enter(page, origin):
    page.goto(origin + '/index.php')
    page.locator('input[name=username]').fill('rrivera')
    page.locator('input[name=password]').fill(os.environ['ROLEPW'])
    page.locator('input[name=password]').press('Enter')
    page.locator('input[name=password]').wait_for(state='detached')
    page.goto(origin + '/course/course.php?cid=1')
    page.get_by_role('link', name='Inequalities homework', exact=True).click()
    expect(page.locator('#assignment-title')).to_have_text('Inequalities homework')
    page.locator('.stem-title-actions .stem-menu-button > summary').press('Enter')
    initial = request(page, 'load', page.get_by_role('link', name='Assignment studio').click)
    assert all(initial[k]['revision'] == 0 for k in ('draft', 'worksheet')), 'Use a fresh UI fixture'
    expect(page.locator('#stem-studio')).to_have_attribute('data-engine', '1')
    root = page.locator('#stem-studio')
    version = root.get_attribute('data-catalog-version')
    assert re.fullmatch('[0-9a-f]{16}', version)
    response = page.request.get(origin + '/img/studio/catalog.json?v=' + version, max_redirects=0)
    assert response.ok and sha256(response.body()).hexdigest()[:16] == version
    catalog = response.json()
    assert root.get_attribute('data-figure-contract') == catalog['vershion']['contract']
    lock = json.loads((Path(__file__).resolve().parents[1] / 'img/studio/vershion.lock.json').read_bytes())
    assert catalog['vershion'] == lock['source']
    assert catalog['figureImages'].keys() == lock['ids'].keys()
    resources = page.evaluate("performance.getEntriesByType('resource').map(entry => entry.name)")
    loaded = {Path(urlsplit(url).path).name for url in resources if urlsplit(url).query.startswith('v=')}
    for asset in ('stemstudio.js', 'stemstudio-builder.js', 'stemstudio-session.js', 'stemstudio-recovery.js',
                  'stemstudio-navigation.js', 'stemstudio-figure-controls.js', 'stemstudio-figure-preview.js',
                  'stemworksheet.js', 'stemworksheet-media.js', 'stemworksheet-pages.js', 'stemworksheet-figures.js',
                  'stemworksheet-parts.js', 'stemworksheet-navigation.js', 'stemworksheet-plots.js',
                  'stemstudio.css', 'stemstudio-draft.css', 'stemworksheet.css'):
        assert asset in loaded, asset


def worksheet(page, source):
    page.locator('[data-tab=worksheet]').click()
    if not page.locator('#studio-sheet-start').evaluate('el => el.open'):
        page.locator('#studio-sheet-start summary').click()
    page.locator('#studio-sheet-source').select_option(source)
    page.locator('#studio-version-count').select_option('2')
    project = request(page, 'worksheetSource', page.locator('#studio-load-sheet').click)['worksheet']
    assert project['versionCount'] == 2 and len(project['questions']) == 3
    assert all(not q['issue'] and not q['versions'][0]['issue'] for q in project['questions'])
    expect(page.locator('#studio-sheet-viewport .ws-paper iframe')).to_be_visible()
    return project


def draft(page, out):
    page.locator('[data-tab=draft]').press('Enter')
    pick(page, 'Solve a linear equation')
    # A regular upload can be reused by Grade a location. Refuse the same
    # labeled fixture as the activity importer before it gets a new PNG ID.
    card = page.locator('#studio-draft-questions > .studio-current')
    image_file = Path(__file__).resolve().parents[1] / 'img/studio/cell-diagram.png'
    with page.expect_response('**/stemstudio-api.php?*action=saveIllustration') as uploaded:
        card.get_by_label('Use your own PNG, JPEG or WebP').set_input_files(image_file)
    result = uploaded.value.json()
    assert uploaded.value.status == 422 and 'answer labels enabled' in result['error'] and 'id' not in result
    wait_ready(page)
    expect(card.get_by_role('button', name='Grade a location…')).to_have_count(0)
    expect(card.locator('.studio-board img')).to_have_count(0)
    for title in ('Read a metric ruler', 'Rate of change'):
        pick(page, title)
    page.locator('#studio-draft-title').fill('Measurement and algebra')
    page.locator('#studio-previous-question').press('Enter')
    card.get_by_role('button', name='Move up', exact=True).press('Enter')
    expect(page.locator('#studio-position')).to_have_text('1 of 3')
    expect(card.locator('[data-prompt]').first).to_be_focused()
    board = card.locator('.studio-board img')
    original = pixels(board)
    card.get_by_text('Edit figure parameters', exact=True).click()
    color = card.locator('[data-figure-setting=obj_color]')
    color.fill('#87cdb6')
    card.get_by_text('Preview · not applied', exact=True).wait_for()
    changed = pixels(card.locator('.studio-edit-preview img'))
    assert changed != original and pixels(board) == original
    request(page, 'renderFigure', card.get_by_role('button', name='Apply figure changes').click)
    expect(card.locator('.studio-description-check')).to_be_visible()
    assert pixels(board) == changed
    description = card.get_by_label('Image description for students', exact=True)
    # Positions measured in the inset of the pinned 1020 px starter. Give
    # the same scale and edge to a nonvisual reader without counting spaces
    # for the reader or saying which tick to choose.
    description.fill('A green bar starts at zero. Inset positions in pixels from the left of the picture. '
                     'Ruler ticks from left to right: 275 (4 cm), 286, 297, 307, 318, 328, 339, 350, '
                     '360, 371, 381 (5 cm). The right edge of the bar is at pixel 314.')
    prompt = card.locator('[data-prompt]').first
    prompt.fill(prompt.input_value() + ' Use the pictured scale. Round to the nearest tenth.')
    page.locator('#studio-preview-question').press('Enter')
    view = page.locator('#studio-student')
    expect(view.locator('h3')).to_contain_text('Question 1')
    image = view.locator('.studio-question-preview img').first
    expect(image).to_have_attribute('alt', description.input_value())
    assert pixels(image) == changed
    page.set_viewport_size({'width': 390, 'height': 820})
    content = view.locator('.studio-question-preview')
    assert content.evaluate('el => el.scrollWidth <= el.clientWidth + 1')
    explanation = view.locator('.studio-image-description p')
    expect(explanation).to_be_hidden()
    toggle = view.locator('.studio-image-description summary')
    toggle.press('Enter')
    expect(explanation).to_be_visible()
    expect(explanation).to_have_text(description.input_value())
    toggle.press('Enter')
    expect(explanation).to_be_hidden()
    assert view.locator('input:visible').first.bounding_box()['height'] >= 44
    view.locator('#studio-live > div').evaluate('el => el.scrollTop = 0')
    view.screenshot(path=out / 'student-phone.png')
    view.get_by_role('button', name='Zoom in', exact=True).press('Enter')
    viewer = view.get_by_role('region', name='Figure preview', exact=True)
    expect(viewer).to_be_focused()
    assert viewer.evaluate('el => el.scrollWidth > el.clientWidth * 2 && el.scrollLeft > 0')
    assert view.evaluate('el => el.scrollWidth <= el.clientWidth + 1')
    expect(view.locator('.studio-pan-help')).to_be_visible()
    initial = viewer.evaluate('el => el.scrollLeft')
    viewer.press('ArrowLeft')
    page.wait_for_function("x => document.querySelector('#studio-student .studio-figure-window').scrollLeft < x", arg=initial)
    viewer.evaluate('el => el.scrollTo(0, 0)')
    assert viewer.evaluate('el => el.scrollHeight <= el.clientHeight + 1')
    view.locator('#studio-live > div').evaluate('el => el.scrollTop = 0')
    view.screenshot(path=out / 'student-zoom.png')
    view.get_by_role('button', name='Fit figure', exact=True).press('Enter')
    expect(view.locator('.studio-pan-help')).to_be_hidden()
    assert viewer.evaluate('el => el.scrollWidth <= el.clientWidth + 1')
    assert pixels(image) == changed
    page.set_viewport_size({'width': 1280, 'height': 850})
    view.locator('input:visible').first.fill('0')
    page.keyboard.press('Escape')
    result = request(page, 'saveDraft', page.locator('#studio-save-draft').click)
    assert all('error' not in item for item in result['checks'])
    loaded = request(page, 'load', page.reload)
    assert loaded['draft'] == result['saved']
    diagram = loaded['draft']['document']['questions'][0]['diagram']
    assert diagram['source'] == 'ruler-reading' and diagram['params']['obj_color'] == '#87cdb6'
    assert pixels(board) == changed
    card.get_by_text('Edit figure parameters', exact=True).click()
    expect(color).to_have_value('#87cdb6')
    return changed, diagram['alt']


def print_view(page, out, key, image, description):
    with page.expect_popup() as window:
        page.locator('#studio-key' if key else '#studio-print').click()
    tab = window.value
    tab.locator('.sheet-toolbar button').wait_for()
    wait_ready(page)
    pages = tab.locator('.sheet-page')
    assert pages.count() >= 2
    assert all(('TEACHER KEY' in header) == key for header in pages.locator('header').all_inner_texts())
    assert tab.locator('.sheet-answer').count() == (4 if key else 0)
    assert not tab.locator('script, input, textarea, [data-figure-setting]').count()
    assert tab.locator('.sheet-question img').count() == (0 if key else 2)
    for item in tab.locator('.sheet-question img').all():
        expect(item).to_have_attribute('alt', description)
        assert pixels(item) == image
    assert all(tab.get_by_text('Version ' + letter, exact=False).count() for letter in 'AB')
    target = out / ('teacher-key.pdf' if key else 'student.pdf')
    tab.pdf(path=target, tagged=True, print_background=True, prefer_css_page_size=True)
    assert target.read_bytes().startswith(b'%PDF-')
    print(target.name, pages.count(), 'pages')
    tab.close()


def download(page, button, path):
    with page.expect_download(timeout=60000) as result:
        action = page.locator('#studio-' + button)
        if button == 'download':
            with page.expect_response('**/stemstudio-api.php?*action=openWorksheet') as checked:
                action.click()
        else:
            action.click()
    result.value.save_as(path)
    if button == 'download':
        assert checked.value.ok and checked.value.request.post_data_buffer == path.read_bytes()
    assert ('TEACHER' in result.value.suggested_filename) == (button != 'docx')
    wait_ready(page)


def edit_copy(page, out, original):
    """Change only the second worksheet version, then undo the change."""
    page.locator('#studio-sheet-version').select_option('1')
    row = page.locator('#studio-sheet-items > li').nth(1)
    title = row.locator('.ws-item-name')
    if title.get_attribute('aria-expanded') != 'true':
        title.press('Enter')
    edit = row.get_by_role('button', name='Edit figure', exact=True)
    dialog = page.get_by_role('dialog', name='Edit worksheet figure')
    color = dialog.locator('[data-figure-setting=obj_color]')
    preview = page.frame_locator('#studio-sheet-viewport .ws-paper iframe').locator('.sheet-question img')
    before = original['worksheet']['questions'][1]
    original_alt = before['diagram']['alt']
    expect(preview).to_have_attribute('alt', original_alt)
    original_src = preview.get_attribute('src')
    for cancel in (True, False):
        edit.press('Enter')
        expect(dialog).to_contain_text('Check the image description')
        expect(color).to_have_value('#87cdb6')
        color.fill('#6cb297')
        dialog.get_by_text('Preview · not applied', exact=True).wait_for()
        if cancel:
            dialog.get_by_role('button', name='Cancel').press('Enter')
        else:
            proposed = pixels(dialog.locator('.studio-edit-preview img'))
            dialog.get_by_role('button', name='Apply figure changes').press('Enter')
        expect(dialog).to_be_hidden()
    expect(page.locator('#studio-sheet-version')).to_have_value('1')
    expect(preview).not_to_have_attribute('src', original_src)
    assert pixels(preview) == proposed
    alt = row.get_by_label('Image description for students', exact=True)
    expect(alt).to_have_value(original_alt)
    new_alt = original_alt.replace('green', 'darker green')
    alt.fill(new_alt)
    expect(preview).to_have_attribute('alt', new_alt)
    download(page, 'download', out / 'edited-copy.json')
    copy = json.loads((out / 'edited-copy.json').read_bytes())['worksheet']
    after = copy['questions'][1]
    assert after['html'] == before['html'] and after['diagram'] == before['diagram']
    assert after['versions'][0]['diagram']['params']['obj_color'] == '#6cb297'
    assert after['versions'][0]['diagram']['alt'] == new_alt
    assert len(copy['figures']) == 2
    page.locator('#studio-undo').press('Enter')
    expect(alt).to_have_value(original_alt)
    page.locator('#studio-undo').press('Enter')
    expect(preview).to_have_attribute('src', original_src)
    download(page, 'download', out / 'undone.json')
    assert original == json.loads((out / 'undone.json').read_bytes())


def check_pictures(page, out, saved):
    """Use the existing uploaded fixture with its generator recipe removed."""
    copy = deepcopy(saved)
    copy['versionCount'] = 1
    for row in copy['questions']:
        row.pop('versions', None)
    _, item, excluded = copy['questions']
    upload = re.search(r'<img [^>]*src="/assessment/qimages/[^"]+"[^>]*>', item['html']).group()
    item['diagram'] = {'alt': item['diagram']['alt']}
    item['html'] += upload
    excluded['html'] += '<img src="/img/studio/periodic-table.png">' * 2
    assert not excluded['include']
    file = {'format': 'myopenstem/worksheet', 'version': 2, 'worksheet': copy}
    picker = page.locator('#studio-import')
    review = page.get_by_label('I checked these pictures for visible answers.', exact=True)
    rows = page.locator('#studio-sheet-items > li')

    def open_copy(source):
        page.once('dialog', lambda dialog: dialog.accept() if dialog.type == 'confirm' else dialog.dismiss())
        return request(page, 'openWorksheet', lambda: picker.set_input_files(source))['worksheet']

    # Only B contains an unverified upload. A cannot approve B, even when the
    # default print action would produce both versions.
    versions = deepcopy(saved)
    versions['questions'][1]['versions'][0].pop('diagram')
    pair = {**file, 'worksheet': versions}
    open_copy({'name': 'versions.json', 'mimeType': 'application/json', 'buffer': json.dumps(pair).encode()})
    expect(review).to_be_hidden()
    expect(page.locator('#studio-print')).to_be_disabled()
    expect(page.locator('#studio-docx')).to_be_enabled()
    every = page.locator('#studio-sheet-all-versions')
    every.uncheck()
    expect(page.locator('#studio-print')).to_be_enabled()
    every.check()
    page.get_by_role('button', name='Review version B', exact=True).press('Enter')
    expect(page.locator('#studio-sheet-version')).to_have_value('1')
    expect(page.locator('#studio-docx')).to_be_disabled()
    size = page.viewport_size
    page.set_viewport_size({'width': 390, 'height': 844})
    expect(page.locator('#studio-sheet-preview')).to_be_hidden()
    inspect = page.get_by_role('button', name='Open preview to check pictures')
    inspect.click()
    expect(page.locator('#studio-sheet-preview')).to_be_visible()
    expect(inspect).to_be_hidden()
    review.check()
    expect(page.locator('#studio-print')).to_be_enabled()
    page.set_viewport_size(size)
    page.locator('#studio-sheet-version').select_option('0')
    expect(page.locator('#studio-print')).to_be_enabled()

    open_copy({'name': 'review.json', 'mimeType': 'application/json', 'buffer': json.dumps(file).encode()})
    expect(review).to_be_visible()
    expect(review).not_to_be_checked()
    for name in ('print', 'docx', 'vershion'):
        expect(page.locator('#studio-' + name)).to_be_disabled()
    expect(page.locator('#studio-key')).to_be_enabled()
    review.check()
    expect(page.locator('#studio-print')).to_be_enabled()
    title = rows.nth(1).locator('.ws-item-name')
    if title.get_attribute('aria-expanded') != 'true':
        title.press('Enter')
    rows.nth(1).get_by_role('textbox', name='Question text').evaluate("""editor => {
        editor.querySelector('img').remove();
        editor.dispatchEvent(new InputEvent('input', {bubbles:true}));
    }""")
    expect(review).not_to_be_checked()
    expect(page.locator('#studio-print')).to_be_disabled()
    backup = out / 'picture-check.worksheet.json'
    download(page, 'download', backup)
    restored = open_copy(backup)
    assert any(f.get('stock') == 'periodic-table' for f in restored['figures'].values())
    expect(review).to_be_visible()
    expect(review).not_to_be_checked()
    review.check()
    expect(page.locator('#studio-print')).to_be_enabled()
    rows.last.get_by_role('checkbox').first.check()
    expect(page.locator('#studio-preview-state')).to_contain_text('answer labels enabled')
    expect(page.locator('#studio-print')).to_be_disabled()
    expect(page.locator('#studio-docx')).to_be_disabled()
    expect(page.locator('#studio-download')).to_be_enabled()

    # A later library refresh may retain a PNG without its generator mapping.
    # Simulate that state using this run's already embedded fixture picture.
    retained = deepcopy(restored)
    photo, = [key for key, image in retained['figures'].items() if 'stock' not in image]
    retained['figures'][photo]['stock'] = 'vs-' + photo
    recovered = open_copy({'name': 'retained.json', 'mimeType': 'application/json',
                           'buffer': json.dumps({**file, 'worksheet': retained}).encode()})
    assert recovered['figures'][photo]['stock'] == 'vs-' + photo
    expect(review).to_be_visible()
    expect(review).not_to_be_checked()
    for name in ('print', 'docx', 'vershion'):
        expect(page.locator('#studio-' + name)).to_be_disabled()
    review.check()
    expect(page.locator('#studio-print')).to_be_enabled()


def check_choice_edit(page, out):
    from stemworksheet_browser import literal_choice, worksheet as fixture
    item = literal_choice()
    file = {'format': 'myopenstem/worksheet', 'version': 2, 'worksheet': fixture(item)}
    page.once('dialog', lambda dialog: dialog.accept() if dialog.type == 'confirm' else dialog.dismiss())
    request(page, 'openWorksheet', lambda: page.locator('#studio-import').set_input_files({
        'name': 'choices.json', 'mimeType': 'application/json', 'buffer': json.dumps(file).encode()}))
    page.locator('#studio-sheet-items .ws-item-name').click()
    editor = page.get_by_role('textbox', name='Question text', exact=True)
    editor.press('Control+Home')
    page.keyboard.insert_text('GROUP_MARK ')
    edited = out / 'edited-prompt.json'
    download(page, 'download', edited)
    row, = json.loads(edited.read_bytes())['worksheet']['questions']
    assert row['html'].count('GROUP_MARK') == 2
    assert row['choiceSets'] == item['choiceSets'] and row['key'] == item['key']
    exported = out / 'edited-prompt.parrot.json'
    download(page, 'vershion', exported)
    package = json.loads(exported.read_bytes())
    record, = package['questionBanks'][0]['record']['bank']['questions']
    assert record['allowMultiple'] and all(option['correct'] for option in record['choices'])
    # Changing the choices themselves must invalidate the saved indices.
    edit_option = """option => {
        option.textContent = 'BB';
        option.dispatchEvent(new InputEvent('input', {bubbles:true}));
    }"""
    editor.locator('li').first.evaluate(edit_option)
    changed = out / 'edited-options.json'
    download(page, 'download', changed)
    assert 'choiceSets' not in json.loads(changed.read_bytes())['worksheet']['questions'][0]

    # Reopen the same fixture as two parts with a correct literal "or"
    # between other answers. Editing part one must leave part two intact.
    choices = record.pop('choices')
    choices[1], choices[2] = choices[2], choices[1]
    record.update(type='multipart', parts=[
        dict(type='multiple-choice', choices=choices, stem=record['stem'], points=1, allowMultiple=True)
        for _ in range(2)])
    package['exams'][0]['positions'][0]['points'] = 2
    page.once('dialog', lambda dialog: dialog.accept() if dialog.type == 'confirm' else dialog.dismiss())
    request(page, 'openWorksheet', lambda: page.locator('#studio-import').set_input_files({
        'name': 'parts.json', 'mimeType': 'application/json', 'buffer': json.dumps(package).encode()}))
    page.locator('#studio-sheet-items .ws-item-name').click()
    editor.locator('li').first.evaluate(edit_option)
    for action in ['options', 'key', 'indent']:
        if action != 'options':
            page.locator('#studio-undo').click()
            page.locator('#studio-sheet-items summary').filter(has_text='Teacher key').click()
            key = page.get_by_label('Answer for this version', exact=True)
            if action == 'key':
                key.fill(key.input_value().replace('A: AA', 'A: BB', 1))
            else:
                key.fill(' ' + key.input_value().replace('\nPart 2.', '\n\tPart 2.'))
        path = out / ('part-' + action + '.json')
        download(page, 'download', path)
        saved, = json.loads(path.read_bytes())['worksheet']['questions']
        assert saved.get('choiceSets') == ([['ABC'], ['ABC']] if action == 'indent' else {'1': ['ABC']})
        assert 'Part 2. A: AA\nB: or\nC: BB' in saved['key']
        with page.expect_popup() as window:
            page.locator('#studio-key').click()
        tab = window.value
        tab.locator('.sheet-toolbar button').wait_for()
        wait_ready(page)
        expected = 'A: AA B: or C: BB' if action == 'indent' else 'Teacher review'
        expect(tab.locator('.sheet-answer')).to_contain_text('Part 1. ' + expected + ' Part 2. A: AA B: or C: BB')
        tab.close()
        path = out / ('part-' + action + '.parrot.json')
        download(page, 'vershion', path)
        again, = json.loads(path.read_bytes())['questionBanks'][0]['record']['bank']['questions']
        first, second = again['parts']
        if action == 'indent':
            assert first['allowMultiple'] and all(option['correct'] for option in first['choices'])
        else:
            assert first['type'] == 'short-answer' and 'Teacher review' in json.dumps(first['suggestedAnswer'])
        assert second['allowMultiple'] and all(option['correct'] for option in second['choices'])

    # The first part can quote a heading inside a written answer. The
    # actual second heading still owns the graded options and points.
    written = record['parts'][0]
    written['type'] = 'short-answer'
    written['suggestedAnswer'] = written.pop('choices')[0]['content']
    del written['allowMultiple']
    page.once('dialog', lambda dialog: dialog.accept() if dialog.type == 'confirm' else dialog.dismiss())
    request(page, 'openWorksheet', lambda: page.locator('#studio-import').set_input_files({
        'name': 'quoted.json', 'mimeType': 'application/json', 'buffer': json.dumps(package).encode()}))
    page.locator('#studio-sheet-items .ws-item-name').click()
    page.locator('#studio-sheet-items summary').filter(has_text='Teacher key').click()
    key = page.get_by_label('Answer for this version', exact=True)
    quote = '    Part 2. GROUP_MARK'
    key.fill(key.input_value().replace('\nPart 2.', '\n' + quote + '\nPart 2.'))
    path = out / 'quoted.json'
    download(page, 'download', path)
    saved, = json.loads(path.read_bytes())['worksheet']['questions']
    assert saved.get('choiceSets') == {'1': ['ABC']} and quote in saved['key']
    with page.expect_popup() as window:
        page.locator('#studio-key').click()
    tab = window.value
    tab.locator('.sheet-toolbar button').wait_for()
    wait_ready(page)
    expect(tab.locator('.sheet-answer')).to_contain_text('Part 2. GROUP_MARK Part 2. A: AA B: or C: BB')
    tab.close()
    path = out / 'quoted.parrot.json'
    download(page, 'vershion', path)
    again, = json.loads(path.read_bytes())['questionBanks'][0]['record']['bank']['questions']
    first, second = again['parts']
    assert first['points'] == second['points'] == 1
    assert quote in json.dumps(first['suggestedAnswer'])
    assert second['allowMultiple'] and all(option['correct'] for option in second['choices'])


def check_picture_key(page, out):
    from stemworksheet_browser import legacy_picture_choice, worksheet
    original = legacy_picture_choice('or')
    file = {'format': 'myopenstem/worksheet', 'version': 2, 'worksheet': worksheet(original)}
    page.once('dialog', lambda dialog: dialog.accept() if dialog.type == 'confirm' else dialog.dismiss())
    request(page, 'openWorksheet', lambda: page.locator('#studio-import').set_input_files({
        'name': 'captions.json', 'mimeType': 'application/json', 'buffer': json.dumps(file).encode()}))
    review = page.get_by_label('I checked these pictures for visible answers.', exact=True)
    if review.is_visible():
        review.check()
    export = page.locator('#studio-vershion')
    expect(export).to_be_enabled()
    prompts, downloads = [], []

    def decide(dialog):
        prompts.append(dialog.message)
        if len(prompts) == 2 and dialog.type == 'confirm':
            dialog.accept()
        else:
            dialog.dismiss()

    page.on('dialog', decide)
    page.on('download', downloads.append)
    export.press('Enter')
    expect(page.locator('#studio-sheet-feedback')).to_contain_text('Export canceled. Check Question 1, pictured choice B')
    expect(export).to_be_enabled()
    assert len(prompts) == 1 and not downloads
    assert 'pictured choice B' in prompts[0] and 'Must students select A, B, C together?' in prompts[0]
    assert 'OK means yes' in prompts[0] and 'Cancel means no or unsure' in prompts[0]
    path = out / 'captions.parrot.json'
    download(page, 'vershion', path)
    # A decision on the same worksheet must never carry into another file.
    expect(export).to_be_enabled()
    export.press('Enter')
    expect(page.locator('#studio-sheet-feedback')).to_contain_text('Export canceled. Check Question 1, pictured choice B')
    page.remove_listener('dialog', decide)
    page.remove_listener('download', downloads.append)
    assert len(downloads) == 1 and prompts == [prompts[0]] * 3
    exported, = json.loads(path.read_bytes())['questionBanks'][0]['record']['bank']['questions']
    assert exported['allowMultiple'] and len(exported['choices']) == 3
    assert all(c['correct'] for c in exported['choices'])
    assert all('block-image' in json.dumps(c) for c in exported['choices'][:2])
    saved = out / 'captions.worksheet.json'
    download(page, 'download', saved)
    item, = json.loads(saved.read_bytes())['worksheet']['questions']
    assert item['key'] == original['key'] and 'choiceSets' not in item
    page.once('dialog', lambda dialog: dialog.accept() if dialog.type == 'confirm' else dialog.dismiss())
    opened = request(page, 'openWorksheet', lambda: page.locator('#studio-import').set_input_files(path))
    item, = opened['worksheet']['questions']
    assert item['choiceSets'] == [['ABC']] and item['html'].count('<img') == 2


def navigation_sheet():
    def form(i, letter):
        return {'title': 'PRIVATE TITLE', 'points': 1, 'html': f'<p>Prompt {letter}{i}</p>',
                'key': 'PRIVATE KEY', 'pictureKeyReview': i == 5 and letter == 'B'}

    rows = [dict(form(i, 'A'), id=f'{i:016x}', versions=[form(i, 'B')], lines=2,
                 pageBreak=i in (4, 7, 10), space='grid' if i == 5 else 'lines')
            for i in range(1, 13)]
    return {'title': 'Navigation check', 'questions': rows, 'versionCount': 2}


def open_navigation(page, sheet):
    page.once('dialog', lambda dialog: dialog.accept() if dialog.type == 'confirm' else dialog.dismiss())
    document = {'format': 'myopenstem/worksheet', 'version': 2, 'worksheet': sheet}
    request(page, 'openWorksheet', lambda: page.locator('#studio-import').set_input_files({
        'name': 'navigation.json', 'mimeType': 'application/json', 'buffer': json.dumps(document).encode()}))
    expect(page.locator('#studio-preview-state')).to_have_text('')
    expect(page.locator('#studio-sheet-viewport .ws-paper')).to_have_count(1)


@contextmanager
def pending_preview(page):
    """Allow an editor action before the real worksheet response is consumed."""
    page.evaluate("""() => {
        const fetch = window.fetch;
        const wait = new Promise(resolve => { window.finishPreview = resolve; });
        window.fetch = async (...args) => {
            const result = fetch(...args);
            if (String(args[0]).endsWith('action=checkWorksheet')) {
                window.fetch = fetch;
                await wait;
            }
            return result;
        };
    }""")
    with page.expect_request('**/stemstudio-api.php?*action=checkWorksheet'):
        yield
    page.evaluate('() => { window.finishPreview(); delete window.finishPreview; }')
    expect(page.locator('#studio-preview-state')).to_have_text('')
    expect(page.locator('#studio-sheet-viewport .ws-paper')).to_have_count(1)


def check_navigation_requests(page):
    p = page.locator
    rows = p('#studio-sheet-items > li')
    frame = page.frame_locator('#studio-sheet-viewport .ws-paper iframe')
    paper = frame.locator('.sheet-page:visible')
    viewport = p('#studio-sheet-viewport')
    version = p('#studio-sheet-version')
    position = p('#studio-page-position')
    open_navigation(page, navigation_sheet())
    p('#studio-zoom-sheet').select_option('actual')
    fourth, fifth, ninth = rows.nth(3), rows.nth(4), rows.nth(8)

    def expand(row):
        title = row.locator('.ws-item-name')
        if title.get_attribute('aria-expanded') != 'true':
            title.click()

    for row in (fifth, fourth):
        expand(row)
    # Moving the question within the current page must use its new position.
    for lines in ('7', '14'):
        with pending_preview(page):
            fourth.get_by_label('Lines', exact=True).fill(lines)
            fifth.locator('.ws-see').click()
        target = paper.locator('[data-current]')
        expect(target).to_contain_text('Prompt A5')
        top = target.evaluate('e => e.getBoundingClientRect().top') - 10
        scroll, limit = viewport.evaluate('e => [e.scrollTop, e.scrollHeight - e.clientHeight]')
        assert abs(scroll - min(limit, top)) < 2
    p('#studio-zoom-sheet').select_option('page')
    p('#studio-zoom-sheet').focus()
    expect(p('#studio-zoom-sheet')).to_be_focused()
    page.set_viewport_size({'width': 390, 'height': 844})
    # Narrowing the screen with focus on Zoom keeps the preview open.
    expect(p('#studio-sheet-editor')).to_be_hidden()
    expect(p('#studio-zoom-sheet')).to_be_focused()
    p('#studio-show-editor').click()
    expand(ninth)
    field = ninth.get_by_label('Printed heading')
    with pending_preview(page):
        ninth.get_by_label('Start on a new page').check()
        ninth.locator('.ws-see').click()
    expect(paper.locator('[data-current]')).to_contain_text('Prompt A9')
    expect(position).to_have_value('3')
    assert viewport.evaluate('e => e.scrollWidth <= e.clientWidth + 1 && e.scrollHeight <= e.clientHeight + 1')
    # Return to Edit before the replacement frame exists.
    with pending_preview(page):
        version.select_option('1')
        p('#studio-show-editor').click()
        expect(ninth.locator('.ws-item-name')).to_be_focused()
        expect(ninth.locator('.ws-item-name')).to_be_in_viewport()
    field.fill('Check the units')
    expect(p('#studio-preview-state')).to_have_text('')
    p('#studio-show-preview').click()
    version.select_option('0')
    expect(p('#studio-preview-state')).to_have_text('')
    with pending_preview(page):
        p('#studio-undo').press('Enter')
        p('#studio-show-editor').click()
        expect(ninth.locator('.ws-item-name')).to_be_focused()
    expect(version).to_have_value('1')
    expect(field).not_to_have_value('Check the units')
    p('#studio-redo').press('Enter')
    expect(version).to_have_value('1')
    expect(field).to_have_value('Check the units')
    expect(p('#studio-undo')).to_be_focused()
    # Fail the save without touching even the disposable class's stored copy.
    page.set_viewport_size({'width': 760, 'height': 390})
    files = p('#studio-sheet-files')
    if files.get_attribute('aria-expanded') != 'true':
        files.click()
    field.evaluate('e => e.scrollIntoView({block:"center"})')
    expect(files).to_be_in_viewport()
    expect(p('#studio-sheet-exports')).not_to_be_in_viewport()
    page.route('**/stemstudio-api.php?*action=saveWorksheet', lambda route: route.fulfill(
        status=409, json={'error': 'A newer revision is available.'}), times=1)
    p('#studio-save-sheet').click()
    feedback = p('#studio-sheet-feedback')
    expect(feedback).to_have_text('A newer revision is available.')
    expect(feedback).to_be_in_viewport()
    announce = p('#studio-sheet-update')
    expect(announce).to_have_text('A newer revision is available.')
    expect(announce).to_have_attribute('role', 'status')
    assert announce.evaluate("e => !e.closest('.studio-panel, [inert]')")
    expect(p('#studio-save-sheet')).to_be_focused()
    expect(field).to_have_value('Check the units')
    files.click()
    expect(p('#studio-sheet-exports')).to_be_in_viewport()
    p('#studio-docx').focus()
    field.evaluate('e => e.scrollIntoView({block:"center"})')
    page.keyboard.press('Escape')
    expect(p('#studio-sheet-exports')).to_be_hidden()
    expect(files).to_be_focused()
    page.set_viewport_size({'width': 1280, 'height': 850})
    title = p('#studio-sheet-title')
    title.focus()
    page.set_viewport_size({'width': 390, 'height': 844})
    expect(p('#studio-sheet-preview')).to_be_hidden()
    expect(title).to_be_focused()
    p('#studio-show-preview').focus()
    page.set_viewport_size({'width': 1280, 'height': 850})
    expect(p('#studio-preview-title')).to_be_focused()
    page.set_viewport_size({'width': 390, 'height': 844})
    p('#studio-show-editor').focus()
    page.set_viewport_size({'width': 1280, 'height': 850})
    expect(title).to_be_focused()
    sheet = navigation_sheet()
    sheet['questions'][4].update(lines=14, pageBreak=True, html='<p>Prompt A5</p>' + '<p>Extended line</p>' * 32)
    open_navigation(page, sheet)
    expand(fifth)
    fifth.locator('.ws-see').click()
    start = int(position.input_value())
    p('#studio-next-page').click()
    expect(paper.locator('.sheet-number').first).to_have_text('5.')
    p('#studio-edit-on-page button').first.click()
    fifth.get_by_label('Lines', exact=True).fill('15')
    expect(p('#studio-preview-state')).to_have_text('')
    expect(position).to_have_value(str(start + 1))
    expect(paper.locator('[data-current] .sheet-number')).to_have_text('5.')
    # Moving the start back one page leaves a continuation on the old
    # starting page. A requested jump should still show the first line.
    with pending_preview(page):
        fifth.get_by_label('Start on a new page').uncheck()
        fifth.locator('.ws-see').click()
    expect(position).to_have_value(str(start - 1))
    expect(paper.locator('[data-current]')).to_contain_text('Prompt A5')


def check_navigation(page):
    p = page.locator
    rows = p('#studio-sheet-items > li')
    frame = page.frame_locator('#studio-sheet-viewport .ws-paper iframe')
    paper = frame.locator('.sheet-page:visible')
    position = p('#studio-page-position')

    def ready():
        expect(p('#studio-preview-state')).to_have_text('')
        expect(p('#studio-sheet-viewport .ws-paper')).to_have_count(1)

    def fit():
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')

    ready()
    expect(rows).to_have_count(12)
    expect(position.locator('option')).to_have_count(4)
    ninth = rows.nth(8)
    ninth.locator('.ws-item-name').press('Enter')
    expect(position).to_have_value('2')
    expect(paper.locator('[data-current]')).to_contain_text('Prompt A9')
    zoom = p('#studio-zoom-sheet')
    viewport = p('#studio-sheet-viewport')
    zoom.select_option('width')
    assert viewport.evaluate('el => el.scrollWidth <= el.clientWidth + 1')
    zoom.select_option('actual')
    assert viewport.evaluate('el => el.scrollWidth >= 816')
    viewport.evaluate('el => el.scrollTo(100, 190)')
    ninth.get_by_label('Lines', exact=True).fill('3')
    ready()
    assert viewport.evaluate('el => [el.scrollLeft, el.scrollTop]') == [100, 190]
    zoom.select_option('page')
    ninth.get_by_label('Start on a new page').check()
    ready()
    expect(position).to_have_value('3')
    expect(ninth.locator('.ws-location')).to_contain_text('Page 4')
    rows.first.get_by_role('checkbox').first.uncheck()
    ready()
    expect(rows.first.locator('.ws-number')).to_have_text('Not printed')
    expect(ninth.locator('.ws-number')).to_have_text('Question 8')
    expect(paper.locator('[data-current] .sheet-number')).to_have_text('8.')
    position.select_option('1')
    grid = paper.locator('.sheet-space.grid').first
    assert grid.evaluate('row => Math.abs(row.getBoundingClientRect().right - row.lastChild.getBoundingClientRect().right) < 1')
    p('#studio-edit-on-page').get_by_role('button', name='Edit question 4', exact=True).click()
    fifth = rows.nth(4)
    expect(fifth.locator('.ws-item-name')).to_be_focused()
    expect(fifth.locator('.ws-item-name')).to_contain_text('Prompt A5')

    for width, height in [(768, 1024), (390, 844), (320, 680)]:
        page.set_viewport_size({'width': width, 'height': height})
        fit()
        expect(p('#studio-sheet-preview')).to_be_hidden()
        heading = fifth.get_by_label('Printed heading')
        heading.evaluate('el => el.scrollIntoView({block:"center"})')
        heading.fill(f'Heading {width}')
        ready()
        top = heading.bounding_box()['y']
        p('#studio-show-preview').click()
        expect(p('#studio-sheet-editor')).to_be_hidden()
        expect(paper.locator('[data-current]')).to_contain_text(f'Heading {width}')
        assert 'PRIVATE' not in frame.locator('body').inner_text()
        assert p('#studio-sheet-viewport').evaluate('el => el.scrollWidth <= el.clientWidth + 1 && el.scrollHeight <= el.clientHeight + 1')
        fit()
        p('#studio-show-editor').click()
        expect(heading).to_be_focused()
        assert abs(heading.bounding_box()['y'] - top) < 3
        expect(heading).to_have_value(f'Heading {width}')

    p('#studio-undo').click()
    expect(fifth.get_by_label('Printed heading')).to_have_value('Heading 390')
    p('#studio-redo').click()
    expect(fifth.get_by_label('Printed heading')).to_have_value('Heading 320')
    fifth.locator('.ws-see').click()
    expect(position).to_have_value('1')
    p('#studio-next-page').click()
    expect(position).to_have_value('2')
    p('#studio-edit-on-page button').first.click()
    expect(rows.nth(6).locator('.ws-item-name')).to_be_focused()
    rows.nth(6).locator('.ws-move').last.press('Enter')
    expect(rows.nth(7).locator('.ws-move').last).to_be_focused()
    rows.nth(7).get_by_role('button', name='Duplicate').click()
    expect(ninth.locator('.ws-item-name')).to_be_focused()
    ninth.locator('.ws-item-name').press('Enter')
    ninth.get_by_role('button', name='Remove', exact=True).click()
    expect(ninth.locator('.ws-item-name')).to_be_focused()
    expect(rows).to_have_count(12)
    # Undo removal, then make a different edit. Redo cannot replay an
    # earlier deletion against the new order.
    p('#studio-undo').click()
    expect(rows).to_have_count(13)
    ninth.locator('.ws-move').last.press('Enter')
    expect(p('#studio-redo')).to_be_disabled()
    p('#studio-sheet-title').fill('')
    expect(p('#studio-sheet-pages')).to_be_hidden()
    expect(p('#studio-edit-on-page')).to_be_hidden()
    expect(p('#studio-sheet-viewport iframe')).to_have_count(0)
    expect(p('#studio-print')).to_be_disabled()
    p('#studio-undo').click()
    ready()
    p('#studio-sheet-version').select_option('1')
    ready()
    expect(fifth.locator('.ws-key-flag')).to_be_visible()
    p('#studio-sheet-files').click()
    p('#studio-sheet-private summary').click()
    expect(p('#studio-vershion')).to_contain_text('· B')
    p('#studio-review-key').click()
    expect(fifth.get_by_label('Answer for this version')).to_be_focused()
    p('#studio-show-preview').click()
    expect(paper.locator('[data-current]')).to_contain_text('Prompt B5')
    assert 'PRIVATE' not in frame.locator('body').inner_text()
    p('#studio-sheet-version').select_option('0')
    ready()
    expect(p('#studio-sheet-editor')).to_be_hidden()
    expect(paper.locator('[data-current]')).to_contain_text('Prompt A5')
    expect(paper).not_to_contain_text('Prompt B')
    expect(p('#studio-review-key')).to_contain_text('question 4, version B')
    p('#studio-review-key').click()
    expect(p('#studio-sheet-version')).to_have_value('1')
    expect(fifth.get_by_label('Answer for this version')).to_be_focused()
    ready()
    page.set_viewport_size({'width': 1280, 'height': 850})
    expect(p('#studio-sheet-editor')).to_be_visible()
    expect(p('#studio-sheet-preview')).to_be_visible()
    fit()


def exercise(page, origin, out):
    enter(page, origin)
    worksheet(page, 'assessment')
    print('Teacher assignment and two assessment versions passed')
    changed, description = draft(page, out)
    print('Keyboard reorder, figure preview, student view, save and reopen passed')
    project = worksheet(page, 'draft')
    assert project['questions'][1]['html'] != project['questions'][1]['versions'][0]['html']
    rows = page.locator('#studio-sheet-items > li')
    rows.last.get_by_role('checkbox').first.uncheck()
    rows.nth(1).get_by_role('button', name='Move item 2 up').press('Enter')
    rows.first.locator('.ws-item-name').press('Enter')
    rows.first.get_by_label('Lines', exact=True).fill('4')
    page.locator('#studio-sheet-directions').fill('Show your work.')
    saved = request(page, 'saveWorksheet', page.locator('#studio-save-sheet').click)['saved']
    loaded = request(page, 'load', page.reload)
    assert loaded['worksheet'] == saved
    page.locator('[data-tab=worksheet]').press('Enter')
    expect(page.locator('#studio-sheet-count')).to_contain_text('2 of 3')
    page.locator('#studio-sheet-files').click()
    expect(page.locator('#studio-sheet-exports')).to_be_visible()
    expect(page.locator('#studio-print')).to_be_enabled()
    print_view(page, out, False, changed, description)
    download(page, 'docx', out / 'student.docx')
    with ZipFile(out / 'student.docx') as doc:
        assert doc.testzip() is None and any(n.startswith('word/media/') for n in doc.namelist())
        assert not any(b'TEACHER KEY' in doc.read(n) or b'obj_color' in doc.read(n) for n in doc.namelist())
        xml = ElementTree.fromstring(doc.read('word/document.xml'))
        assert any(el.get('descr') == description for el in xml.iter() if el.tag.endswith('}docPr'))
    page.locator('#studio-sheet-private summary').click()
    print_view(page, out, True, changed, description)
    download(page, 'download', out / 'editable.json')
    download(page, 'vershion', out / 'worksheet.parrot.json')
    first = json.loads((out / 'editable.json').read_bytes())
    items = first['worksheet']['questions']
    assert items[0]['lines'] == 4 and not items[2]['include']
    assert items[1]['diagram']['params']['obj_color'] == '#87cdb6'
    assert items[1]['diagram']['alt'] == description
    assert all(q['key'] and q['versions'][0]['key'] for q in items)
    selected = [item for item in items if item['include']]
    package = json.loads((out / 'worksheet.parrot.json').read_bytes())
    positions = package['exams'][0]['positions']
    assert [pos['workLines'] for pos in positions] == [item['lines'] for item in selected]
    media, = package['questionBanks'][0]['record']['media']
    figure, = first['worksheet']['figures'].values()
    assert media['data'] == figure['data']
    confirmations = []

    def replace(dialog):
        confirmations.append(dialog.type == 'confirm' and dialog.message.startswith('Replace this worksheet'))
        dialog.accept() if confirmations[-1] else dialog.dismiss()

    page.on('dialog', replace)
    for name in ('worksheet.parrot.json', 'editable.json'):
        opened = request(page, 'openWorksheet', lambda: page.locator('#studio-import').set_input_files(out / name))
        if name == 'worksheet.parrot.json':
            imported = opened['worksheet']
            assert [q['lines'] for q in imported['questions']] == [item['lines'] for item in selected]
            assert imported['figures'] == first['worksheet']['figures']
        expect(page.locator('#studio-sheet-viewport .ws-paper iframe')).to_be_visible()
        expect(rows).to_have_count(3 if name == 'editable.json' else 2)
    page.remove_listener('dialog', replace)
    assert confirmations == [True, True]
    # The PHP validator uses XHTML-style void tags. Compare both projects
    # after the same browser serialization, including all excluded content.
    download(page, 'download', out / 'reopened.json')
    assert first == json.loads((out / 'reopened.json').read_bytes()), 'Editable file changed on reopen'
    print('Student DOCX, separate teacher key, verSHion import and full editable round trip passed')
    edit_copy(page, out, first)
    check_pictures(page, out, saved['document'])
    print('Uploaded image review, independent private backup and restored stock label guard passed')
    check_choice_edit(page, out)
    print('Prompt edits kept the select-all key. Changing part one preserved part two in print and both private formats.')
    check_picture_key(page, out)
    print('Pictured choices required confirmation. Cancel, retry, unchanged project and structured reopen passed.')
    other = page.context.new_page()
    unchanged = request(other, 'load', lambda: other.goto(page.url))
    assert all(unchanged[k] == loaded[k] for k in ('draft', 'worksheet'))
    other.locator('[data-tab=worksheet]').click()
    open_navigation(other, navigation_sheet())
    check_navigation(other)
    print('Question links, page changes, compact editing, keyboard moves, undo, redo and private key review passed')
    check_navigation_requests(other)
    print('Delayed jumps, history across versions, save conflict, export panel and continuation pages passed')
    other.close()
    print('Worksheet-only preview, cancel, apply, description, undo and saved version isolation passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('origin', help='http://127.0.0.1:PORT of the disposable UI fixture')
    parser.add_argument('out', type=Path, help='New private directory outside Git')
    args = parser.parse_args()
    if (not re.fullmatch(r'http://127\.0\.0\.1:[1-9][0-9]{3,4}', args.origin)
            or int(args.origin.rsplit(':', 1)[1]) > 65535 or not os.environ.get('ROLEPW')):
        parser.error('Use the disposable loopback site and set ROLEPW to its fixture password')
    target = args.out.resolve()
    if any((p / '.git').exists() for p in target.parents):
        parser.error('Keep teacher documents outside Git')
    os.umask(0o077)
    target.mkdir(mode=0o700)
    # Chromium's request interception can stall stylesheet and font requests
    # in the initial about:blank print window. Send all other destinations to
    # a bound, non-listening loopback socket instead. No external DNS is needed.
    with socket.socket() as denied, sync_playwright() as pw:
        denied.bind(('127.0.0.1', 0))
        browser = pw.chromium.launch(executable_path=os.getenv('STUDIO_CHROMIUM'), args=[
            '--disable-background-networking', '--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1',
            '--proxy-server=http://127.0.0.1:' + str(denied.getsockname()[1]),
            '--proxy-bypass-list=<-loopback>;' + urlsplit(args.origin).netloc,
        ])
        context = browser.new_context(viewport={'width': 1280, 'height': 850}, service_workers='block')
        context.set_default_timeout(20000)
        expect.set_options(timeout=15000)
        errors = []
        context.on('request', lambda r: errors.append('Off-site request blocked')
                   if urlsplit(r.url).scheme in ('http', 'https') and not r.url.startswith(args.origin + '/') else None)
        context.on('page', lambda p: p.on('pageerror', lambda error: errors.append(str(error))))
        context.on('response', lambda res: errors.append((res.status, urlsplit(res.url).path))
                   if res.status >= 400 and res.request.resource_type in ('script', 'stylesheet', 'image', 'font') else None)
        exercise(context.new_page(), args.origin, target)
        assert not errors, errors
        context.close()
        browser.close()
