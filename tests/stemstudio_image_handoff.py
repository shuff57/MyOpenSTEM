"""Run with PHP_BIN=php python3 tests/stemstudio_image_handoff.py in a local checkout.

Serve Studio assets in memory. Exercise the PHP image store, draft normalization,
question compiler and student engine over a local pipe. No external requests.
"""
import base64
import json
import os
import struct
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from figuretarget_browser import assert_marker, mount
from stemstudio_activity_browser import ROOT, page_html


def exercise(browser, width, html, worker):
    def php(action, **data):
        worker.stdin.write(json.dumps(dict(action=action, **data)) + '\n')
        worker.stdin.flush()
        result = worker.stdout.readline()
        assert result, f'PHP stopped during {action}'
        return json.loads(result)

    def save_image(png):
        return php('image', upload=base64.b64encode(png).decode())

    def click(scope, name):
        button = scope.get_by_role('button', name=name, exact=True)
        button.tap() if mobile else button.click()

    mobile = width < 500
    viewport = {'width': width, 'height': 850}
    page = browser.new_page(viewport=viewport, has_touch=mobile)
    page.set_default_timeout(5000)
    errors, saves, uploads = [], [], []
    page.on('pageerror', lambda error: errors.append(str(error)))
    png = (ROOT / 'img/studio/cell-diagram.png').read_bytes()
    dimensions = list(struct.unpack('>II', png[16:24]))
    original = save_image(png)
    item = dict(type='number', number='5', title='Cell diagram', prompt='Count the structures.',
                points=2, worksheetImport=True, approved=True, answerVerified=True, verified=True,
                answerSeal='stale', sourceCheck={'version': 1}, answerCheck='blind',
                referenceKey='Teacher only reference', pin=dict(x=20, y=25),
                diagram=dict(id=original, alt='Cell diagram'))

    def respond(route):
        url = urlsplit(route.request.url)
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                draft = saves[-1] if saves else {'title': 'Cells', 'questions': [item]}
                return route.fulfill(json={'draft': {'document': draft, 'revision': len(saves)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                        'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'saveIllustration':
                body = route.request.post_data_buffer
                upload = body.split(b'\r\n\r\n', 1)[1].rsplit(b'\r\n--', 1)[0]
                uploads.append(upload)
                return route.fulfill(json={'id': save_image(upload)})
            if action == 'autosave':
                payload = route.request.post_data_json
                assert payload['revision'] == len(saves)
                saves.append(php('normalize', draft=payload['draft']))
                return route.fulfill(json={'revision': len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 1, 'seeds': [1], 'html': 'Question preview'}})
            errors.append(action)
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards = page.locator('#studio-draft-questions > fieldset')
    review = cards.first.get_by_label('I checked the source')
    sync = page.locator('#studio-sync')
    editor = page.locator('dialog.studio-markup')
    canvas = editor.locator('.mark-board canvas')
    expect(review).to_be_checked()
    for cancel in [True, False]:
        click(cards.first, 'Edit image')
        click(editor, 'Label')
        editor.get_by_label('Label text').fill('B')
        editor.get_by_label('Move label').press('Shift+ArrowRight')
        if cancel:
            click(editor, 'Cancel')
            expect(editor).to_have_count(0)
            expect(review).to_be_checked()
            assert not saves and not uploads
    alt = 'Cell diagram with a label B'
    editor.get_by_label('Image description for students').fill(alt)
    click(editor, 'Student preview')
    preview = canvas.evaluate('c=>c.toDataURL()')
    click(editor, 'Apply image changes')
    expect(editor).to_have_count(0)
    expect(review).to_be_visible()
    expect(review).not_to_be_checked()
    expect(sync).to_have_text('Saved')
    assert uploads == [base64.b64decode(preview.split(',')[1])]
    assert uploads[0][16:24] == png[16:24]
    edited, = saves[-1]['questions']
    assert edited['pin'] == item['pin']
    assert not any(edited.get(k) for k in ('approved', 'verified', 'answerVerified', 'answerCheck',
                                           'answerSeal', 'sourceCheck', 'verification'))
    drawing = edited['diagram']
    assert drawing['id'] != original and drawing['markup']['original'] == original
    label, = drawing['markup']['layers']
    assert (label['text'], label['x'], label['y']) == ('B', .55, .35)

    page.reload()
    click(cards.first, 'Edit image')
    click(editor, 'Student preview')
    assert canvas.evaluate('c=>c.toDataURL()') == preview
    click(editor, 'Cancel')
    click(cards.first, 'Grade a location…')
    dialog = page.locator('dialog.studio-target')
    prompt = 'Place your marker on B.'
    dialog.get_by_label('Question for students').fill(prompt)
    expect(dialog.get_by_label('Image description')).to_have_value(alt)
    zones = []
    for radius, credit in [(5, 100), (15, 40)]:
        if zones:
            click(dialog, 'Add area')
        zones.append(dict(x=55, y=35, rx=radius, ry=radius, credit=credit))
        for name, value in [('Across', 55), ('Down', 35), ('Horizontal radius', radius),
                            ('Vertical radius', radius), ('Credit', credit)]:
            dialog.get_by_label(name+' (%)', exact=True).fill(str(value))
    click(dialog, 'Try as student')
    cases = [(55, 100), (65, 40), (75, 0)]
    for x, credit in cases:
        dialog.locator('[id^=qntarget_trial_]').fill(f'{x},35')
        click(dialog, 'Check location')
        expect(dialog.get_by_text(f'Practice score · {credit}%')).to_be_visible()
    click(dialog, 'Edit target areas')
    click(dialog, 'Add location question')
    expect(cards).to_have_count(2)
    expect(sync).to_have_text('Saved')
    source, target = saves[-1]['questions']
    assert source == edited
    assert target == dict(title='Mark a location', type='figuretarget', points=1, prompt=prompt,
                          targetImage=dict(id=drawing['id'], alt=alt), zones=zones)
    assert php('review', draft=saves[-1])
    page.reload()
    expect(cards).to_have_count(2)
    expect(review).not_to_be_checked()
    review.check()
    expect(sync).to_have_text('Saved')
    assert saves[-1]['questions'][0]['approved'] and saves[-1]['questions'][1] == target
    assert not errors, errors
    page.close()

    case = php('learner', draft=saves[-1])
    assert all(key not in json.dumps(case) for key in [original, item['referenceKey'], 'markup', 'answerSeal'])
    student = browser.new_page(viewport=viewport, has_touch=mobile)
    student.set_default_timeout(5000)
    student.on('pageerror', lambda error: errors.append(str(error)))
    path = '/assessment/qimages/' + drawing['id'] + '.png'
    student.route('**/*', lambda r: r.fulfill(path=ROOT / path[1:]) if urlsplit(r.request.url).path == path else r.abort())
    mount(student, case)
    img = student.locator('img')
    expect(img).to_have_attribute('alt', alt)
    assert img.evaluate('i=>[i.naturalWidth, i.naturalHeight]') == dimensions
    box = img.bounding_box()
    point = dict(x=box['width'] * .55, y=box['height'] * .35)
    img.tap(position=point) if mobile else img.click(position=point)
    marker = student.get_by_role('button', name='Move marker with arrow keys')
    answer = student.locator('#qn0')
    for expected_x, credit in cases:
        if expected_x != 55:
            marker.press('Shift+ArrowRight')
            marker.press('Shift+ArrowRight')
        value = answer.input_value()
        x, y = map(float, value.split(','))
        assert abs(x-expected_x) < .6 and abs(y-35) < .6
        assert_marker(student, x, y)
        assert php('score', answer=value) == credit / 100
    click(student, 'Clear answer')
    assert answer.input_value() == '' and php('score', answer='') == 0
    assert not errors, errors
    student.close()
    print(width, 'px edited worksheet, reapproval, private target and learner scoring passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = pw.chromium.launch()
        html = page_html()
        for width in (320, 1180):
            with subprocess.Popen([os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_image_handoff.php'],
                                  cwd=ROOT, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as worker:
                exercise(browser, width, html, worker)
            assert worker.returncode == 0
        browser.close()
