"""Offline worksheet outline tracing with native verSHion images and the Studio page."""
import base64
import hashlib
import json
import math
import os
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_figure_review import ROOT, page_html, render_geometry


CORNERS = {'P': [191, 34], 'Q': [358, 228], 'R': [49, 213]}
ALT = 'Triangle PQR with P at the top. Q and R are the lower corners.'


def worksheet(marked=False):
    drawing = dict(nodes=CORNERS,
                   segments=[{'from': a, 'to': b, 'width': 2.5} for a, b in ('PQ', 'QR', 'RP')],
                   labels=[dict(node=c, text=c, offset=offset, size=20)
                           for c, offset in zip('PQR', ([0, -12], [19, 18], [-19, 14]))])
    if marked:
        drawing['labels'].append(dict(text='x', at=[200, 134], size=16))
    return render_geometry(dict(width=400, height=268, font='Sans', diagram=json.dumps(drawing)))


def file_id(png):
    return 'studio-' + hashlib.sha256(png).hexdigest()


def button(scope, text):
    return scope.get_by_role('button', name=text, exact=True)


def guarded(page):
    return page.evaluate("!window.dispatchEvent(new Event('beforeunload',{cancelable:true}))")


def exercise(browser, width, source):
    mobile = width == 320
    page = browser.new_page(viewport={'width': width, 'height': 800}, has_touch=mobile, service_workers='block')
    page.set_default_timeout(6500)
    template = page_html()
    engine = True
    original = dict(id=file_id(source), alt='Printed triangle from the worksheet')
    item = dict(worksheetImport=True, type='number', title='Problem 4', prompt='What is the length of QR?',
                diagram=original, pin=dict(x=42, y=70), points=4, number='125', tolerance='0.25',
                units='cm', referenceKey='Private answer notes', approved=True, answerVerified=True,
                answerCheck='blind', answerSeal='checked', sourceCheck={'version': 1},
                sourceWarning='Check the units. This image is a source crop. Check for visible answers.')
    other = dict(type='essay', title='Other problem', prompt='Show your reasoning.', points=1)
    initial = dict(title='Triangles', questions=[item, other])
    assets = {original['id']: source}
    errors, saves, previews, commits, waiting = [], [], [], [], []
    broken_preview = hold_save = False
    opening = None
    page.on('pageerror', lambda e: errors.append(str(e)))

    def respond(route):
        request = route.request
        url = urlsplit(request.url)
        if url.hostname != 'studio.test':
            errors.append('Unexpected external request')
            return route.abort()
        if url.path == '/course/stemstudio.php':
            body = template.replace(b'data-engine="0"', b'data-engine="1"') if engine else \
                template.replace(b'data-engine="1"', b'data-engine="0"')
            return route.fulfill(content_type='text/html', body=body)
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(content_type='image/png', body=assets[Path(url.path).stem])
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                return route.fulfill(json={
                    'draft': dict(document=opening or (saves[-1] if saves else initial), revision=len(saves)),
                    'worksheet': dict(document=None, revision=0), 'courseBooks': [], 'coursePdfs': [],
                    'settings': dict(revision=0, document=dict(grading=False, rubricOverrides={},
                                                              hints='none', rubric='', hintNotes=''))})
            if action == 'autosave':
                assert request.post_data_json['revision'] == len(saves)
                saves.append(request.post_data_json['draft'])
                return route.fulfill(json={'revision': len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check': dict(points=4, seeds=[1], html='Preview')})
            if action == 'renderFigure':
                body = request.post_data_json
                assert body['id'] == 'geometry-diagram' and set(body) <= {'id', 'params', 'preview'}
                assert 'Private answer notes' not in request.post_data and original['id'] not in request.post_data
                params = body['params']
                assert set(params) == {'width', 'height', 'font', 'diagram'}
                diagram = json.loads(params['diagram'])
                assert {'nodes', 'segments'} <= set(diagram) <= {'nodes', 'segments', 'labels'}
                assert not any('125' in label['text'] for label in diagram.get('labels', []))
                png = render_geometry(params)
                if body.get('preview'):
                    previews.append((params, png))
                    return route.fulfill(json={'png': 'broken!' if broken_preview else base64.b64encode(png).decode()})
                assert previews[-1] == (params, png), 'Saved geometry differs from the reviewed preview'
                key = file_id(png)
                assets[key] = png
                if hold_save:
                    waiting.append((route, key))
                    return
                commits.append(params)
                return route.fulfill(json={'id': key})
            errors.append('Unexpected action ' + action)
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    def activate(control):
        # A keyboard press does not wait for a disabled button. Comparison
        # actions become available only after both PNGs have decoded.
        expect(control).to_be_enabled()
        if mobile:
            control.tap()
        else:
            control.focus()
            control.press('Enter')

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert saves[-1]['questions'][1] == other and not errors, errors
        return saves[-1]['questions'][0]

    def launch(crop=original):
        if not choices.evaluate('el=>el.open'):
            activate(choices.locator('summary'))
        activate(button(choices, 'Trace an outline'))
        expect(dialog).to_be_visible()
        expect(button(dialog, 'Empty canvas')).to_have_count(0)
        expect(alt).to_have_value(crop['alt'])
        assert not guarded(page)
        activate(button(dialog, 'Triangle'))
        expect(dialog.locator('.trace-shape-source')).to_be_visible()
        expect(check).to_be_disabled()
        expect(apply).to_be_disabled()

    def fit():
        assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')

    def suggest():
        activate(button(dialog, 'Suggest corners'))
        expect(dialog).to_contain_text('Suggested 3 corners')
        for n in range(1, 4):
            expect(dialog.get_by_label(f'Label {n}', exact=True)).to_have_value('')

    def approve():
        expect(check).to_be_enabled()
        expect(apply).to_be_disabled()
        check.check()
        expect(apply).to_be_enabled()

    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php')
    card = page.locator('#studio-draft-questions > fieldset').first
    choices = card.locator('details.studio-redraw-types')
    review = card.get_by_label('I checked the source')
    dialog = page.get_by_role('dialog', name='Trace an outline', exact=True)
    compare = page.get_by_role('dialog', name='Compare worksheet and redraw', exact=True)
    alt = dialog.get_by_label('Image description for students', exact=True)
    check = dialog.get_by_role('checkbox', name='I checked the drawing')
    apply = button(dialog, 'Apply drawing')
    cancel = button(dialog, 'Cancel').first
    undo = page.locator('#studio-undo-draft')
    redo = page.locator('#studio-redo-draft')
    expect(review).to_be_checked()
    expect(choices.locator('summary')).to_have_text('Redraw as…')

    # Merely opening a tool is clean. Entered text and positioned corners
    # survive Escape until an explicit cancellation, with no draft writes.
    launch()
    fit()
    alt.fill('Different description')
    assert guarded(page)
    alt.fill(original['alt'])
    assert not guarded(page)
    hit = button(dialog, 'Place next corner')
    if mobile:
        box = hit.bounding_box()
        hit.tap(position={'x': box['width'] * 0.48, 'y': box['height'] * 0.12})
    else:
        hit.press('ArrowRight')
        hit.press('Enter')
    expect(button(dialog, 'Move corner 1')).to_be_visible()
    assert guarded(page)
    page.keyboard.press('Escape')
    expect(dialog.get_by_text('Unsaved changes', exact=False)).to_be_focused()
    expect(button(dialog, 'Move corner 1')).to_be_visible()
    activate(cancel)
    expect(dialog).to_have_count(0)
    expect(review).to_be_checked()
    expect(undo).to_be_disabled()
    assert not commits and not saves and not guarded(page)

    # A broken preview cannot be accepted. A retry renders the actual
    # verSHion geometry locally. Only the teacher supplies the printed labels.
    launch()
    broken_preview = True
    suggest()
    retry = button(dialog, 'Retry preview')
    expect(retry).to_be_visible()
    expect(check).to_be_disabled()
    expect(apply).to_be_disabled()
    assert not commits and not saves
    broken_preview = False
    activate(retry)
    approve()
    assert not json.loads(previews[-1][0]['diagram']).get('labels')
    first = button(dialog, 'Move corner 1')
    first.press('Shift+ArrowRight')
    expect(check).not_to_be_checked()
    expect(apply).to_be_disabled()
    activate(button(dialog, 'Undo'))
    for n, text in enumerate(CORNERS, 1):
        dialog.get_by_label(f'Label {n}', exact=True).fill(text)
    alt.fill('   ')
    approve()
    activate(apply)
    expect(alt).to_be_focused()
    expect(dialog).to_contain_text('Check the student description')
    assert not commits and not saves
    alt.fill(ALT)
    approve()
    fit()
    assert guarded(page) and not commits and not saves
    activate(apply)
    expect(dialog).to_have_count(0)
    expect(review).not_to_be_checked()
    current = saved()
    assert not guarded(page)
    assert len(commits) == 1
    assert current['diagram']['originalCrop'] == original
    assert current['diagram']['source'] == 'geometry-diagram'
    assert current['diagram']['alt'] == ALT and current['diagram']['params'] == commits[0]
    assert current['diagram']['id'] == file_id(previews[-1][1]) != original['id']
    drawing = json.loads(commits[0]['diagram'])
    assert list(drawing['nodes']) == list('ABC')
    assert [x['text'] for x in drawing['labels']] == list(CORNERS)
    for (name, (x, y)), corner in zip(drawing['nodes'].items(), CORNERS.values()):
        actual = [400*x/commits[0]['width'], 268*y/commits[0]['height']]
        assert math.dist(actual, corner) < 2, (name, actual, corner)
    assert [(side['from'], side['to']) for side in drawing['segments']] == [('A','B'), ('B','C'), ('C','A')]
    for key in ('type', 'prompt', 'points', 'number', 'tolerance', 'units', 'referenceKey'):
        assert current[key] == item[key], key
    assert 'pin' not in current and not current.get('approved') and not current.get('answerVerified')
    assert all(key not in current for key in ('answerCheck', 'answerSeal', 'sourceCheck'))
    assert 'Check the units.' in current['sourceWarning']
    expect(card.locator('.studio-figure-type')).to_contain_text('Editable geometry')

    # Undo reinstates the old pin and review record. Compare can restore the
    # source later, even after a real reload, without reviving old approvals.
    activate(undo)
    assert saved() == item
    activate(redo)
    assert saved() == current
    page.reload()
    activate(button(card, 'Compare with worksheet image'))
    expect(compare.locator('img')).to_have_count(2)
    activate(button(compare, 'Keep current drawing'))
    expect(compare).to_have_count(0)
    assert saved() == current
    activate(button(card, 'Compare with worksheet image'))
    activate(button(compare, 'Restore worksheet image'))
    expect(compare).to_have_count(0)
    restored = saved()
    assert restored['diagram'] == original and not restored.get('approved') and 'pin' not in restored
    assert restored['number'] == item['number'] and restored['points'] == item['points']
    activate(undo)
    assert saved() == current
    activate(redo)
    assert saved() == restored

    # A renderer can finish after cancellation. Its response may not replace
    # the crop, mutate the draft, or appear in a subsequent tracing dialog.
    launch()
    suggest()
    approve()
    hold_save = True
    with page.expect_request('**/*action=renderFigure'):
        activate(apply)
    expect(cancel).to_be_enabled()
    activate(cancel)
    expect(dialog).to_have_count(0)
    assert len(waiting) == 1
    pending, key = waiting.pop()
    with page.expect_request_finished(predicate=lambda r: 'action=renderFigure' in r.url):
        pending.fulfill(json={'id': key})
    launch()
    expect(button(dialog, 'Move corner 1')).to_have_count(0)
    page.keyboard.press('Escape')
    expect(dialog).to_have_count(0)
    assert saved() == restored and not guarded(page)
    # Even a valid late save cannot replace a question removed since it
    # started. Detach its editor without writing another synthetic draft.
    launch()
    suggest()
    approve()
    with page.expect_request('**/*action=renderFigure'):
        activate(apply)
    expect(alt).to_be_disabled()
    card.evaluate('element=>element.remove()')
    assert len(waiting) == 1
    pending, key = waiting.pop()
    pending.fulfill(json={'id': key})
    expect(dialog).to_contain_text('question changed')
    expect(apply).to_be_disabled()
    activate(cancel)
    expect(dialog).to_have_count(0)
    assert saved() == restored and not guarded(page)

    # An ordinary teacher upload may already include editable marks. Keep
    # them on the private original, and restore every layer on request.
    hold_save = False
    marked = worksheet(marked=True)
    assets[file_id(marked)] = marked
    layer = dict(tool='label', color='black', size=1, text='x', x=.5, y=.5, u=.5, v=.5, dashed=False)
    crop = dict(id=file_id(marked), alt='A teacher-uploaded drawing',
                markup=dict(original=original['id'], layers=[layer]))
    upload = dict(type='number', prompt='Estimate the length.', points=3, number='15', diagram=crop)
    opening = dict(initial, questions=[upload, other])
    page.reload()
    expect(card).to_be_visible()
    opening = None
    launch(crop)
    assert len(commits) == 1
    # A mark in the middle makes this crop ambiguous. Verify the conservative
    # refusal and trace by hand without allowing the mark to become a label.
    activate(button(dialog, 'Suggest corners'))
    expect(dialog).to_contain_text('No clear triangle')
    expect(check).to_be_disabled()
    for x, y in CORNERS.values():
        box = hit.bounding_box()
        position = {'x': box['width'] * x / 400, 'y': box['height'] * y / 268}
        if mobile:
            hit.tap(position=position)
        else:
            hit.click(position=position)
    approve()
    activate(apply)
    expect(dialog).to_have_count(0)
    marked_copy = saved()
    assert 'markup' not in marked_copy['diagram']
    assert 'labels' not in json.loads(marked_copy['diagram']['params']['diagram'])
    assert marked_copy['diagram']['originalCrop'] == crop
    assert marked_copy['number'] == upload['number'] and marked_copy['points'] == upload['points']
    activate(button(card, 'Compare with worksheet image'))
    activate(button(compare, 'Restore worksheet image'))
    expect(compare).to_have_count(0)
    original_again = saved()['diagram']
    assert original_again == crop, original_again
    engine = False
    page.reload()
    expect(card).to_be_visible()
    expect(button(card, 'Trace an outline')).to_have_count(0)
    assert not errors, errors
    page.close()
    print(width, 'px outline tracing, guarded cancel, preview retry, grading settings, stale saves and markup restoration passed')


if __name__ == '__main__':
    if not os.environ.get('VERSHION_BIN'):
        raise SystemExit('Set VERSHION_BIN for the real geometry renderer.')
    with sync_playwright() as driver:
        browser = getattr(driver, os.environ.get('BROWSER', 'chromium')).launch()
        try:
            source = worksheet()
            for width in (320, 1180):
                exercise(browser, width, source)
        finally:
            browser.close()
