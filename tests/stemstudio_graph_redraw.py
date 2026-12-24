"""Offline Studio integration. Set PHP_BIN and VERSHION_BIN for the local runtimes.

The API fixture serves only this synthetic worksheet and native renders.
Draft saves use in-memory SQLite. No real worksheets, accounts or providers are accessed.
"""
import base64
import hashlib
import json
import os
import struct
import subprocess
import zlib
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from figure_pointer import interrupted_drag
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_figure_review import render_geometry


def source_png(flat=False, labeled=True):
    nodes = {'O': [90, 350], 'X': [640, 350], 'Y': [90, 30], 'A': [200, 190],
             'B': [420, 190], 'C': [640, 30]}
    segments = [{'from': a, 'to': b, 'width': 3} for a, b in ['OX', 'OY', 'OA', 'AB', 'BC']]
    if flat:
        # A perfectly horizontal graph is intentionally ambiguous for the
        # scanner. A teacher can still trace the printed line on the crop.
        nodes.update(A=[90, 190], C=[640, 190])
        del segments[2]
    labels = [{'at': [350, 420], 'text': 'Time (min)', 'size': 24},
              {'at': [25, 190], 'text': 'Distance (km)', 'size': 24, 'rotate': -90}]
    for k in range(11):
        labels.append({'at': [90 + k * 55, 380], 'text': str(k)})
    for k in range(5):
        labels.append({'at': [62, 355 - k * 80], 'text': str(k * 10)})
    for name in 'ABC':
        labels.append({'node': name, 'offset': [13, -10], 'text': name})
    return render_geometry({'width': 720, 'height': 440, 'font': 'Sans',
                            'diagram': json.dumps(dict(nodes=nodes, segments=segments, labels=labels if labeled else []))})


def exercise(browser, width, html, original, flat, *, proposal=False):
    mobile = width < 500
    page = browser.new_page(viewport={'width': width, 'height': 830}, has_touch=mobile, service_workers='block')
    page.set_default_timeout(6000)
    crop = {'id': 'studio-' + hashlib.sha256(original).hexdigest(), 'alt': 'Original distance–time graph'}
    if proposal:
        # A PDF crop may also have an unapplied, editable vector proposal.
        w, h = struct.unpack('>II', original[16:24])
        path = [[op, x*w/720, y*h/440] for op, x, y in [
            ('M', 90, 30), ('L', 90, 350), ('L', 640, 350),
            ('M', 90, 350), ('L', 200, 190), ('L', 420, 190), ('L', 640, 30)]]
        check = zlib.crc32(json.dumps([crop['id'], 1, []], separators=(',', ':')).encode())
        crop['pdfObjects'] = dict(version=1, width=w, height=h, labels=[], cropCheck=f'{check:08x}',
            paths=[dict(d=path, fill=None, stroke='#000000', lineWidth=3*w/720, cap='round', join='round', rule='nonzero')])
    item = dict(worksheetImport=True, type='number', title='Walking', points=4, approved=True, answerVerified=True,
                prompt='Refer to the distance–time graph. How many minutes was the walker at rest?',
                number='4', units='min', referenceKey='Private teacher guidance', tolerance='0.25',
                diagram=crop, sourceWarning='Check units.', pin={'x': 70, 'y': 40})
    doc = {'title': 'Time and motion', 'questions': [item]}
    saves, previews, commits, pending, errors = [], [], [], [], []
    fallback = False
    flat_crop = dict(alt=crop['alt'], id='studio-' + hashlib.sha256(flat).hexdigest())
    flat_doc = dict(doc, questions=[dict(item, diagram=flat_crop)])
    images = {crop['id']: original, flat_crop['id']: flat}
    hold = True
    hold_save = False
    fail = False
    page.on('pageerror', lambda error: errors.append(str(error)))

    def route_request(route):
        req = route.request
        url = urlsplit(req.url)
        assert url.hostname == 'studio.test'
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html.replace(b'data-engine="0"', b'data-engine="1"'))
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(content_type='image/png', body=images[Path(url.path).stem])
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                current = flat_doc if fallback else (saves[-1] if saves else doc)
                if saves and not fallback:
                    current = json.loads(subprocess.check_output(
                        [os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_graph_redraw.php', '--roundtrip'],
                        input=json.dumps(current).encode(), cwd=ROOT, timeout=15))
                return route.fulfill(json={'draft': {'document': current, 'revision': len(saves)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                        'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'autosave':
                assert req.post_data_json['revision'] == len(saves)
                saves.append(req.post_data_json['draft'])
                return route.fulfill(json={'revision': len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 4, 'seeds': [1], 'html': 'Preview'}})
            if action == 'renderFigure':
                payload = req.post_data_json
                assert payload['id'] == 'geometry-diagram' and 'Private teacher guidance' not in req.post_data
                assert 'pdfObjects' not in req.post_data
                assert set(payload['params']) == {'width', 'height', 'font', 'diagram'}
                if fail:
                    return route.fulfill(status=500, json={'error': 'Synthetic error'})
                raw = payload['params']
                png = render_geometry(raw)
                if payload.get('preview'):
                    previews.append((raw, png))
                    if hold:
                        pending.append(route)
                        return
                    return route.fulfill(json={'png': base64.b64encode(png).decode()})
                assert previews[-1] == (raw, png)
                if hold_save:
                    pending.append(route)
                    return
                commits.append(raw)
                key = 'studio-' + hashlib.sha256(png).hexdigest()
                images[key] = png
                return route.fulfill(json={'id': key})
            errors.append('Unexpected action ' + action)
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', route_request)
    page.goto('https://studio.test/course/stemstudio.php')
    card = page.locator('#studio-draft-questions > fieldset').first
    review = card.get_by_label('I checked the source')
    dialog = page.get_by_role('dialog', name='Match a line graph')
    status = dialog.get_by_role('status')

    def button(scope, name):
        return scope.get_by_role('button', name=name, exact=True)

    def click(scope, name):
        control = button(scope, name)
        control.tap() if mobile else control.click()

    def field(name):
        return dialog.get_by_label(name, exact=True)

    def would_warn():
        return page.evaluate("""() => !window.dispatchEvent(new Event('beforeunload',{cancelable:true}))""")

    def keep_edits():
        assert would_warn()
        warning = dialog.get_by_role('alert').filter(has_text='Unsaved changes')
        for _ in range(2):
            page.keyboard.press('Escape')
            expect(warning).to_be_focused()
            expect(warning).to_contain_text('Cancel to discard')
        assert dialog.evaluate("el=>!el.dispatchEvent(new Event('cancel',{cancelable:true}))")
        fits()

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]['questions'][0]

    def fits():
        assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')

    def plot(x, y):
        viewport = dialog.get_by_role('region', name='Editable line graph')
        position = viewport.locator('div').first
        position.scroll_into_view_if_needed()
        size = position.bounding_box()
        pixel = [(156 + 728*x/10)*size['width']/960, (536 - 462*y/40)*size['height']/636]
        if mobile:
            position.tap(position={'x': pixel[0], 'y': pixel[1]})
        else:
            position.click(position={'x': pixel[0], 'y': pixel[1]})

    def mark(x, y):
        overlay.scroll_into_view_if_needed()
        size = overlay.bounding_box()
        a, b, c, d = [int(box.input_value()) for box in (left, right, top, bottom)]
        position = {'x': (a+(b-a)*x/10)*size['width']/overlay.evaluate('c=>c.width'),
                    'y': (d-(d-c)*y/40)*size['height']/overlay.evaluate('c=>c.height')}
        overlay.tap(position=position) if mobile else overlay.click(position=position)

    expect(review).to_be_checked()
    click(card, 'Build editable line graph')
    apply = button(dialog, 'Apply line graph')
    expect(apply).to_be_disabled()
    assert not would_warn()
    page.keyboard.press('Escape')
    expect(dialog).to_have_count(0)
    click(card, 'Build editable line graph')
    field('X axis and units').fill('Time (min)')
    keep_edits()
    expect(field('X axis and units')).to_have_value('Time (min)')
    field('X axis and units').fill('')
    assert not would_warn()
    dialog.get_by_text('Paste points from a spreadsheet', exact=True).click()
    dialog.get_by_label('One row per point').fill('0,0,A')
    assert would_warn()
    click(dialog, 'Discard pasted rows')
    assert not would_warn()
    click(dialog, 'Add point')
    assert would_warn()
    click(dialog, 'Undo point change')
    assert not would_warn()
    fits()
    trace = dialog.locator('.studio-review')
    trace_action = button(dialog, 'Trace worksheet line')
    click(dialog, 'Trace worksheet line')
    expect(trace).to_contain_text('Enter both axis labels')
    expect(button(trace, 'Use suggested points')).to_be_disabled()
    assert not would_warn()
    trace.get_by_text('Adjust axis frame', exact=True).click()
    field('Left (X min)').fill('')
    keep_edits()
    click(trace, 'Reset frame')
    assert not would_warn()
    trace.get_by_text('Adjust axis frame', exact=True).click()
    click(trace, 'Edit scales')
    expect(field('X axis and units')).to_be_focused()
    field('X axis and units').fill('Time (min)')
    field('Y axis and units').fill('Distance (km)')
    field('Y maximum').fill('40')
    field('Y interval').fill('10')
    field('X maximum').fill('7')
    expect(trace).to_contain_text('Point 2 falls between tick marks 1 and 2 on the X axis')
    expect(button(trace, 'Use suggested points')).to_be_disabled()
    click(trace, 'Review point 2')
    inspect = trace.locator('canvas')
    expect(inspect).to_be_focused()
    expect(trace.get_by_label('Trace action')).to_have_value('1')
    expect(trace.get_by_role('checkbox')).to_be_disabled()
    expect(button(trace, 'Undo trace change')).to_be_disabled()
    inspect.press('ArrowRight')
    expect(inspect).to_have_attribute('aria-label', 'Move point 2 at (2, 20). Use arrows to aim, Enter to place.')
    inspect.press('Enter')
    expect(button(trace, 'Review point 3')).to_be_visible()
    expect(trace.get_by_role('checkbox')).to_be_disabled()
    click(trace, 'Undo trace change')
    expect(button(trace, 'Review point 2')).to_be_visible()
    click(trace, 'Cancel trace')
    click(dialog, 'Trace worksheet line')
    field('X maximum').fill('10')
    expect(button(trace, 'Review point 2')).to_be_hidden()
    expect(trace).to_contain_text('(0, 0) → (2, 20) → (6, 20) → (10, 40)')
    overlay = trace.locator('canvas')
    assert overlay.evaluate('c=>c.width<=960 && c.height<=960')
    pixels = overlay.evaluate('c=>c.toDataURL()')
    click(trace, 'Hide trace')
    assert overlay.evaluate('c=>c.toDataURL()') != pixels
    click(trace, 'Show trace')
    assert overlay.evaluate('c=>c.toDataURL()') == pixels
    click(trace, 'Zoom trace')
    fits()
    click(trace, 'Fit trace')
    confirm = trace.get_by_role('checkbox')
    endpoint_note = trace.get_by_text('The line touches the bottom axis.', exact=False)
    expect(endpoint_note).to_be_visible()
    expect(endpoint_note).to_contain_text('ends there or continues flat along the axis')
    expect(confirm).to_have_attribute('aria-describedby', endpoint_note.get_attribute('id'))
    confirm.check()
    trace.get_by_text('Adjust axis frame', exact=True).click()
    left, right = field('Left (X min)'), field('Right (X max)')
    bottom, top = field('Bottom (Y min)'), field('Top (Y max)')
    frame = [int(box.input_value()) for box in (left, right, top, bottom)]
    assert frame[0] < frame[1] and frame[2] < frame[3]
    right.fill(str(frame[1]-1))
    expect(confirm).not_to_be_checked()
    click(trace, 'Place right edge on image')
    slider = trace.get_by_role('slider', name='Move right edge in pixels')
    expect(slider).to_be_focused()
    slider.press('ArrowRight')
    expect(right).to_have_value(str(frame[1]))
    bottom.focus()
    click(trace, 'Place bottom edge on image')
    trace.get_by_role('slider').press('ArrowUp')
    expect(bottom).to_have_value(str(frame[3]-1))
    top.focus()
    click(trace, 'Place top edge on image')
    overlay.scroll_into_view_if_needed()
    size = overlay.bounding_box()
    aim = frame[2]+8
    ratio = size['height']/overlay.evaluate('c=>c.height')
    position = {'x': size['width']/2, 'y': aim*ratio}
    overlay.tap(position=position) if mobile else overlay.click(position=position)
    assert abs(int(top.input_value())-aim) <= 4
    fits()
    left.fill(str(frame[1]-1))
    expect(trace).to_contain_text('at least 50 pixels')
    expect(button(trace, 'Use suggested points')).to_be_disabled()
    for box, value in zip((left, right, top, bottom), ('0', '60', '0', '40')):
        box.fill(value)
    expect(trace).to_contain_text('Could not trace one line')
    expect(button(trace, 'Use suggested points')).to_be_disabled()
    click(trace, 'Reset frame')
    assert [int(box.input_value()) for box in (left, right, top, bottom)] == frame
    expect(trace).to_contain_text('(0, 0) → (2, 20) → (6, 20) → (10, 40)')
    confirm.check()
    expect(button(trace, 'Use suggested points')).to_be_enabled()
    field('X interval').fill('2')
    expect(confirm).not_to_be_checked()
    expect(button(trace, 'Use suggested points')).to_be_disabled()
    click(trace, 'Cancel trace')
    expect(trace).to_be_hidden()
    assert not previews and not saves and not commits
    field('X interval').fill('1')
    click(dialog, 'Trace worksheet line')
    click(trace, 'Mark or correct points')
    start = button(trace, 'Confirm frame and trace')
    expect(start).to_be_visible()
    click(trace, 'Confirm frame and trace')
    expect(overlay).to_be_focused()
    choice = trace.get_by_label('Trace action')
    confirm.check()
    choice.select_option('1')
    expect(confirm).not_to_be_checked()
    expect(confirm).to_be_disabled()
    click(trace, 'Aim on image')
    overlay.press('ArrowUp')
    expect(overlay).to_have_attribute('aria-label', 'Move point 2 at (2, 30). Use arrows to aim, Enter to place.')
    overlay.press('Enter')
    expect(trace).to_contain_text('(0, 0) → (2, 30) → (6, 20) → (10, 40)')
    click(trace, 'Undo trace change')
    choice.select_option('1')
    click(trace, 'Remove trace point')
    expect(trace).to_contain_text('(0, 0) → (6, 20) → (10, 40)')
    mark(2, 20)
    expect(trace).to_contain_text('(0, 0) → (2, 20) → (6, 20) → (10, 40)')
    mark(2, 30)
    expect(trace).to_contain_text('already has a point')
    confirm.check()
    mark(4, 30)
    expect(confirm).not_to_be_checked()
    expect(trace).to_contain_text('(0, 0) → (2, 20) → (4, 30) → (6, 20) → (10, 40)')
    click(trace, 'Clear trace points')
    expect(confirm).to_be_disabled()
    click(trace, 'Undo trace change')
    expect(trace).to_contain_text('(4, 30)')
    field('X interval').fill('2')
    expect(confirm).to_be_disabled()
    expect(choice).to_be_hidden()
    click(trace, 'Confirm axis frame')
    click(trace, 'Confirm frame and trace')
    expect(trace).to_contain_text('(0, 0) → (2, 20) → (4, 30) → (6, 20) → (10, 40)')
    fits()
    # With every scale restored, the mark on the original is the only edit.
    field('X axis and units').fill('')
    field('Y axis and units').fill('')
    field('X interval').fill('1')
    field('Y maximum').fill('10')
    field('Y interval').fill('1')
    keep_edits()
    click(trace, 'Cancel trace')
    assert not would_warn()
    assert not previews and not saves and not commits
    field('X axis and units').fill('Time (min)')
    field('Y axis and units').fill('Distance (km)')
    field('Y maximum').fill('40')
    field('Y interval').fill('10')
    click(dialog, 'Trace worksheet line')
    expect(trace).to_contain_text('(0, 0) → (2, 20) → (6, 20) → (10, 40)')
    confirm.check()
    hold = False
    click(trace, 'Use suggested points')
    expect(trace).to_be_hidden()
    expect(trace_action).to_be_hidden()
    expect(field('Point 2 X')).to_have_value('2')
    expect(field('Point 3 X')).to_have_value('6')
    expect(field('Point 4 Y')).to_have_value('40')
    expect(field('Point 3 label')).to_have_value('')
    # Programmatic scan acceptance does not fire input events on the table.
    field('X axis and units').fill('')
    field('Y axis and units').fill('')
    field('Y maximum').fill('10')
    field('Y interval').fill('1')
    keep_edits()
    field('X axis and units').fill('Time (min)')
    field('Y axis and units').fill('Distance (km)')
    field('Y maximum').fill('40')
    field('Y interval').fill('10')
    field('Point 3 label').fill('B')
    expect(apply).to_be_enabled()
    assert not saves and not commits
    click(dialog, 'Undo point change')
    expect(field('Point 1 X')).to_have_count(0)
    expect(trace_action).to_be_visible()
    expect(apply).to_be_disabled()
    click(dialog, 'Cancel')
    assert not would_warn()
    expect(review).to_be_checked()
    hold = True
    click(card, 'Build editable line graph')
    field('X axis and units').fill('Time (min)')
    field('Y axis and units').fill('Distance (km)')
    field('Y maximum').fill('40')
    field('Y interval').fill('10')
    field('Y spaces per interval').fill('2')
    plot(0, 0)
    expect(field('Point 1 X')).to_have_value('0')
    expect(apply).to_be_disabled()
    with page.expect_request('**/*action=renderFigure'):
        plot(2, 20)
    field('Point 2 X').fill('0')
    expect(status).to_contain_text('larger X')
    hold = False
    pending.pop().fulfill(json={'png': base64.b64encode(previews[-1][1]).decode()})
    expect(apply).to_be_disabled()
    field('Point 2 X').fill('2')
    expect(apply).to_be_enabled()
    expect(dialog.get_by_role('heading', name='Student graph')).to_be_visible()
    click(dialog, 'Cancel')
    expect(review).to_be_checked()
    assert not saves and not commits
    click(card, 'Build editable line graph')
    field('X axis and units').fill('Time (min)')
    field('Y axis and units').fill('Distance (km)')
    field('Y maximum').fill('40')
    field('Y interval').fill('10')
    field('Y spaces per interval').fill('2')
    click(dialog, 'Add point')
    field('Point 1 X').fill('0')
    field('Point 1 Y').fill('0')
    dialog.get_by_text('Paste points from a spreadsheet', exact=True).click()
    paste = dialog.get_by_label('One row per point')
    paste.fill('1, -5, A')
    expect(trace_action).to_be_hidden()
    click(dialog, 'Append rows')
    expect(dialog.get_by_role('alert')).to_contain_text('outside')
    paste.fill('2\t20\tA\n6\t15\tB\n10\t40\tC')
    click(dialog, 'Append rows')
    expect(field('Point 3 label')).to_have_value('B')
    expect(apply).to_be_enabled()
    # A teacher can keep an exact between-tick drawing or choose to add
    # minor ticks for a plotting copy. Never round or move the answer.
    ticks = dialog.get_by_role('group', name='Plotting exercise ticks')
    expect(ticks).to_have_count(0)
    field('Point 2 X').fill('2.141')
    field('Point 3 Y').fill('17.5')
    expect(ticks).to_contain_text('Point 2 X (2.141)')
    expect(ticks).to_contain_text('Point 3 Y (17.5)')
    expect(button(dialog, 'Add missing ticks')).to_have_count(0)
    expect(apply).to_be_enabled()
    click(ticks, 'Edit scale')
    expect(field('X interval')).to_be_focused()
    field('Point 2 X').fill('2.25')
    expect(ticks).to_contain_text('X to 4 and Y to 4')
    fits()
    click(ticks, 'Add missing ticks')
    expect(button(ticks, 'Undo added ticks')).to_be_focused()
    expect(field('X spaces per interval')).to_have_value('4')
    expect(field('Y spaces per interval')).to_have_value('4')
    expect(field('Point 2 X')).to_have_value('2.25')
    expect(field('Point 3 Y')).to_have_value('17.5')
    expect(apply).to_be_enabled()
    button(ticks, 'Undo added ticks').press('Enter')
    expect(field('X spaces per interval')).to_have_value('1')
    expect(field('Y spaces per interval')).to_have_value('2')
    expect(field('Point 3 label')).to_have_value('B')
    expect(button(ticks, 'Add missing ticks')).to_be_focused()
    click(ticks, 'Add missing ticks')
    field('X spaces per interval').fill('1')
    expect(button(dialog, 'Undo added ticks')).to_have_count(0)
    field('Y spaces per interval').fill('2')
    field('Point 2 X').fill('2')
    field('Point 3 Y').fill('15')
    expect(ticks).to_have_count(0)
    expect(apply).to_be_enabled()
    assert not saves and not commits
    click(dialog, 'Remove point 3')
    expect(field('Point 3 label')).to_have_value('C')
    click(dialog, 'Undo point change')
    expect(field('Point 3 label')).to_have_value('B')
    point = button(dialog, 'Move point 3 B at 6, 15')
    point.press('ArrowUp')
    expect(field('Point 3 Y')).to_have_value('20')
    expect(button(dialog, 'Move point 3 B at 6, 20')).to_be_focused()
    expect(apply).to_be_enabled()
    interrupted_drag(page,button(dialog,'Move point 3 B at 6, 20'))
    expect(field('Point 3 X')).to_have_value('6')
    expect(field('Point 3 Y')).to_have_value('20')
    expect(field('Point 5 X')).to_have_count(0)
    expect(apply).to_be_enabled()
    if not mobile:
        board = dialog.get_by_role('region', name='Editable line graph').locator('div').first
        board.scroll_into_view_if_needed()
        at = board.bounding_box()
        a = at['x'] + (156+728*0.6)*at['width']/960
        b = at['y'] + (536-462*0.5)*at['height']/636
        page.mouse.move(a, b)
        page.mouse.down()
        page.mouse.move(a+728*at['width']/9600, b-462*at['height']/(636*8), steps=8)
        page.mouse.up()
        expect(field('Point 3 X')).to_have_value('7')
        expect(field('Point 3 Y')).to_have_value('25')
        click(dialog, 'Undo point change')
        expect(field('Point 3 X')).to_have_value('6')
    dialog.get_by_text('Dashed guides to axes', exact=True).click()
    field('Point 1 guides').select_option('x')
    expect(status).to_contain_text('already lies on that axis')
    expect(apply).to_be_disabled()
    click(dialog, 'Undo point change')
    expect(field('Point 1 guides')).to_have_value('')
    field('Point 2 guides').select_option('both')
    dialog.get_by_text('Segment labels', exact=True).click()
    field('Segment 2 label').fill('B')
    expect(status).to_contain_text('different letters')
    expect(apply).to_be_disabled()
    field('Segment 2 label').fill('R')
    expect(apply).to_be_enabled()
    click(dialog, 'Remove point 2')
    expect(field('Point 2 X')).to_have_value('2')
    expect(field('Segment 2 label')).to_be_focused()
    expect(status).to_contain_text('Clear the labels')
    field('Segment 2 label').fill('S')
    click(dialog, 'Undo point change')
    expect(field('Segment 2 label')).to_have_value('R')
    field('X spaces per interval').fill('5')
    expect(ticks).to_contain_text('40 spaces per axis')
    expect(ticks).to_contain_text('50 on X')
    expect(button(ticks, 'Add missing ticks')).to_be_hidden()
    click(ticks, 'Edit scale')
    expect(field('X interval')).to_be_focused()
    expect(apply).to_be_enabled()
    # Sample the actual verSHion PNG along the vertical guide, where
    # there is otherwise just a pale grid line. Solid strokes must fail.
    native = dialog.get_by_role('region', name='Editable line graph').locator('img')
    assert native.evaluate("""async img=>{
        await img.decode();
        const c=document.createElement('canvas');
        c.width=960; c.height=636;
        const ctx=c.getContext('2d');
        ctx.drawImage(img,0,0,960,636);
        const data=ctx.getImageData(300,323,4,198).data;
        let prior=false,changes=0;
        for (let row=0;row<198;row++) {
            const ink=[0,1,2,3].some(col=>data[(row*4+col)*4]<145);
            if (ink!==prior) changes++;
            prior=ink;
        }
        return changes>=8;
    }"""), 'The native rendering lost the dashed guide'
    fits()
    click(dialog, 'Zoom graph')
    fits()
    click(dialog, 'Fit graph')
    click(dialog, 'Compare images')
    expect(apply).to_be_enabled()
    fits()
    assert not saves and not commits
    fail = True
    click(dialog, 'Apply line graph')
    expect(status).to_contain_text('Synthetic error')
    keep_edits()
    expect(apply).to_be_enabled()
    fail = False
    click(dialog, 'Apply line graph')
    expect(dialog).to_have_count(0)
    expect(review).not_to_be_checked()
    current = saved()
    assert not would_warn()
    assert len(commits) == 1 and current['diagram']['originalCrop'] == crop
    assert 'pdfObjects' not in current['diagram']
    assert current['diagram']['params'] == commits[0]
    nodes = json.loads(commits[0]['diagram'])['nodes']
    assert nodes['gx1'] == [nodes['p1'][0], 536] and nodes['gy1'] == [156, nodes['p1'][1]]
    assert not current.get('approved') and not current.get('answerVerified') and 'pin' not in current
    assert all(current[k] == item[k] for k in ['prompt', 'number', 'units', 'referenceKey', 'tolerance', 'points'])
    assert 'Check units.' in current['sourceWarning']
    assert 'Private' not in current['diagram']['alt']
    subprocess.run([os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_graph_redraw.php', '--studio'],
                   input=json.dumps(current).encode(), cwd=ROOT, check=True, timeout=15)
    page.reload()
    expect(review).not_to_be_checked()
    review.check()
    assert saved()['approved']
    click(card, 'Edit line graph')
    expect(trace_action).to_have_count(0)
    expect(field('Point 2 guides')).to_have_value('both')
    expect(field('Segment 2 label')).to_have_value('R')
    expect(field('X spaces per interval')).to_have_value('5')
    expect(field('Point 3 Y')).to_have_value('20')
    expect(field('Point 3 label')).to_have_value('B')
    expect(status).to_contain_text('Current graph')
    expect(apply).to_be_disabled()
    assert not would_warn()
    description = field('Student image description (optional)')
    old_description = description.input_value()
    description.fill('Custom alternative text')
    assert would_warn()
    description.fill(old_description)
    assert not would_warn()
    # Clock edits keep literal ticks, reversible point movements and a
    # display-only figure. Never invite a graded copy of minute counts.
    dialog.get_by_text('Scales and labels', exact=True).click()
    field('Use clock times on X').check()
    field('X axis and units').fill('Local time')
    times = field('Printed times, separated by commas')
    times.fill('13:00, 13:30, 14:00')
    field('Extra spaces after the last time').fill('1')
    expect(apply).to_be_disabled()
    for index, value in enumerate(['13:00', '13:12', '13:36', '14:00'], 1):
        field(f'Point {index} X').fill(value)
    expect(ticks).to_contain_text('numeric axes')
    expect(button(dialog, 'Add missing ticks')).to_have_count(0)
    expect(apply).to_be_enabled()
    button(dialog, 'Move point 2 A at 13:12, 20').press('ArrowRight')
    expect(field('Point 2 X')).to_have_value('13:18')
    click(dialog, 'Undo point change')
    expect(field('Point 2 X')).to_have_value('13:12')
    fits()
    fail = True
    field('Point 3 Y').fill('17.25')
    expect(button(dialog, 'Retry preview')).to_be_visible()
    expect(apply).to_be_disabled()
    keep_edits()
    fail = False
    click(dialog, 'Retry preview')
    expect(apply).to_be_enabled()
    click(dialog, 'Apply line graph')
    expect(dialog).to_have_count(0)
    changed = saved()
    assert len(commits) == 2 and changed['diagram']['originalCrop'] == crop
    assert changed['diagram']['id'] != current['diagram']['id']
    assert images[current['diagram']['id']] != images[changed['diagram']['id']]
    # The previous answer was four minutes of rest. This edit removed
    # that flat segment, so the unchanged key must be held for review.
    assert changed['number'] == '4' and not changed.get('approved') and not changed.get('verified')
    subprocess.run([os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_graph_redraw.php', '--studio'],
                   input=json.dumps(changed).encode(), cwd=ROOT, check=True, timeout=15)
    page.reload()
    click(card, 'Edit line graph')
    expect(field('Point 3 Y')).to_have_value('17.25')
    expect(field('Use clock times on X')).to_be_checked()
    expect(times).to_have_value('13:00, 13:30, 14:00')
    expect(field('Point 3 X')).to_have_value('13:36')
    expect(field('Extra spaces after the last time')).to_have_value('1')
    expect(status).to_contain_text('Current graph')
    revision = len(saves)
    field('Point 3 Y').fill('18')
    expect(apply).to_be_enabled()
    hold_save = True
    with page.expect_request('**/*action=renderFigure'):
        click(dialog, 'Apply line graph')
    click(dialog, 'Cancel')
    pending.pop().fulfill(json={'id': current['diagram']['id']})
    expect(dialog).to_have_count(0)
    assert len(saves) == revision and saved() == changed
    click(card, 'Compare with worksheet image')
    compare = page.get_by_role('dialog', name='Compare worksheet and redraw')
    click(compare, 'Restore worksheet image')
    expect(button(card, 'Build editable line graph')).to_be_visible()
    assert saved()['diagram'] == crop
    if 'pdfObjects' in crop:
        page.reload()
        click(card, 'Check PDF drawing')
        vector = page.get_by_role('dialog', name='Edit PDF drawing')
        expect(vector).to_be_visible()
        click(vector, 'Cancel')
        expect(vector).to_have_count(0)
    click(card, 'Build editable line graph')
    field('X axis and units').fill('x')
    field('Y axis and units').fill('y')
    click(dialog, 'Add point')
    plot(0, 0)
    expect(field('Point 1 Y')).to_have_value('0')
    plot(8, 40)
    expect(apply).to_be_enabled()
    card.evaluate('c=>c.remove()')
    click(dialog, 'Apply line graph')
    expect(status).to_contain_text('Question changed')
    click(dialog, 'Cancel')
    assert not pending and len(commits) == 2
    fallback = True
    revision = len(saves)
    page.reload()
    click(card, 'Build editable line graph')
    click(dialog, 'Trace worksheet line')
    expect(trace).to_contain_text('No single line detected')
    expect(start).to_be_disabled()
    field('X axis and units').fill('Time (min)')
    field('Y axis and units').fill('Distance (km)')
    field('Y maximum').fill('40')
    field('Y interval').fill('10')
    expect(confirm).to_be_disabled()
    expect(button(trace, 'Use traced points')).to_be_disabled()
    px, py = overlay.evaluate('c=>[c.width/720,c.height/440]')
    for box, value in zip((left, right, top, bottom), (90*px, 640*px, 30*py, 350*py)):
        box.fill(str(round(value)))
    click(trace, 'Confirm frame and trace')
    expect(overlay).to_be_focused()
    overlay.press('ArrowUp')
    overlay.press('ArrowUp')
    overlay.press('Enter')
    expect(confirm).to_be_disabled()
    click(trace, 'Zoom trace')
    overlay.press('Shift+ArrowRight')
    overlay.press('Shift+ArrowRight')
    overlay.press('Space')
    click(trace, 'Fit trace')
    expect(trace).to_contain_text('(0, 20) → (10, 20)')
    expect(endpoint_note).to_be_hidden()
    assert confirm.get_attribute('aria-describedby') is None
    confirm.check()
    trace.get_by_text('Adjust axis frame', exact=True).click()
    left.fill(str(round(120*px)))
    expect(confirm).not_to_be_checked()
    click(trace, 'Confirm frame and trace')
    expect(trace).to_contain_text('A point lies outside')
    expect(confirm).to_be_disabled()
    trace.get_by_text('Adjust axis frame', exact=True).click()
    left.fill(str(round(90*px)))
    click(trace, 'Confirm frame and trace')
    expect(trace).to_contain_text('(0, 20) → (10, 20)')
    confirm.check()
    click(trace, 'Use traced points')
    expect(field('Point 1 X')).to_have_value('0')
    expect(field('Point 2 X')).to_have_value('10')
    expect(field('Point 2 Y')).to_have_value('20')
    expect(apply).to_be_enabled()
    fits()
    click(dialog, 'Undo point change')
    expect(trace_action).to_be_visible()
    click(dialog, 'Cancel')
    expect(review).to_be_checked()
    assert len(saves) == revision and len(commits) == 2
    assert not errors, errors
    page.close()
    print(width, 'px native graph preview, gesture, keyboard, cancel, save, edit and restore passed')


if __name__ == '__main__':
    if not os.environ.get('VERSHION_BIN'):
        raise SystemExit('Set VERSHION_BIN to check the actual verSHion geometry renderer.')
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        page_template = page_html()
        flat_png = source_png(flat=True)
        exercise(browser, 320, page_template, source_png(), flat_png)
        exercise(browser, 1180, page_template, source_png(labeled=False), flat_png, proposal=True)
        browser.close()
