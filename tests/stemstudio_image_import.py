"""Offline Studio import of scientific labels and image-based measurement.

Exercise the real activity parser, builder, approvals, native PHP previews and
trial scorer. A local multipart stub recognizes exactly two catalog PNGs.
"""
import base64
from copy import deepcopy
import hashlib
import json
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_graph_question import engine


def fixtures():
    images = {}

    def image(name, alt):
        data = (ROOT / 'img/studio' / (name + '.png')).read_bytes()
        image_id = 'studio-' + hashlib.sha256(data).hexdigest()
        images[image_id] = (name, data)
        return {'alt': alt, 'png': 'data:image/png;base64,' + base64.b64encode(data).decode()}

    measure = dict(format='figure-activity-10', title='Measurement', type='figureangle',
                   points=1, prompt='Measure the marked angle.',
                   angle=dict(mode='measure', start=25, side='left', scale='double', step=1, readout=False),
                   target=67, tolerance=2, near=dict(tolerance=6, percent=35),
                   targetImage=image('angles', 'Two line segments sharing vertex B.'))
    labels = dict(format='figure-activity-9', title='Cell markers', type='figurelabels',
                  prompt='Identify the two marked structures.', points=2,
                  diagram=dict(image('cell-diagram', 'Markers in the upper left and lower right.'),
                               labels='Nucleus, Vacuole, β-actin'),
                  parts=[
                      dict(type='string', prompt='A ___', pin=dict(x=24, y=27), points=.5,
                           blankanswer='β-actin', blankalt1='Filament protein'),
                      dict(type='string', prompt='B ___', pin=dict(x=76, y=61), points=1.5,
                           blankanswer='Nucleus', casesensitive='1')
                  ])
    return measure, labels, images


def exercise(browser, width, html):
    mobile = width == 320
    measure, labels, images = fixtures()
    context = browser.new_context(viewport={'width': width, 'height': 850}, has_touch=mobile,
                                  service_workers='block')
    context.set_default_timeout(9000)
    errors, uploads, requests, saves, trials, checks = [], [], [], [], [], []
    context.on('weberror', lambda event: errors.append(str(event.error)))
    # WebKit's intercepted multipart request omits file bytes. Also verify
    # the exact FormData image in the browser before the local route runs.
    context.add_init_script("""{
        const forward=window.fetch.bind(window);
        window.fetch=async (url,options)=>{
            if (String(url).includes('action=saveIllustration')) {
                const data=options.body,file=data.get('file');
                if ([...data.keys()].join()!=='file' || file.type!=='image/png' || file.name!=='figure.png')
                    throw Error('Expected one PNG file only');
                const hash=await crypto.subtle.digest('SHA-256',await file.arrayBuffer());
                options.headers['X-Local-Image']='studio-'+Array.from(new Uint8Array(hash),
                    b=>b.toString(16).padStart(2,'0')).join('');
            }
            return forward(url,options);
        };
    }""")
    page = context.new_page()

    def native(item, **kwargs):
        # The canned upload maps to the identical source bytes in the local
        # PHP catalog. No image files or app database records are written.
        copy = deepcopy(item)
        picture = copy.get('diagram') or copy['targetImage']
        assert picture['id'] in uploads
        picture['id'] = images[picture['id']][0]
        result = engine(item=copy, **kwargs)
        if 'html' in result:
            assert result['seeds'] == [7, 99, 4242]
            assert result['scoredParts'] == (2 if item['type'] == 'multipart' else 1)
            for secret in ('Filament protein', 'Alternate reference', 'blankanswer', 'sourceWarning',
                           'worksheetImport', 'tolerance', 'percent', 'figureanglekey'):
                assert secret not in result['html'], secret
        return result

    def serve(route):
        request = route.request
        url = urlsplit(request.url)
        if url.hostname != 'studio.test':
            errors.append('external request')
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            requests.append(action)
            if action == 'load':
                return route.fulfill(json={
                    'draft': {'document': saves[-1] if saves else None, 'revision': len(saves)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                 'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'saveIllustration':
                assert request.method == 'POST' and request.headers['content-type'].startswith('multipart/form-data')
                body = request.post_data_buffer or b''
                keys = [key for key, (_, data) in images.items() if data in body]
                identity = request.headers['x-local-image']
                assert identity in images
                if len(body) >= len(images[identity][1]):
                    assert keys == [identity]
                assert b'blankanswer' not in body and b'tolerance' not in body
                uploads.append(identity)
                return route.fulfill(json={'id': identity})
            data = request.post_data_json
            if action == 'previewItem':
                return route.fulfill(json={'check': native(data['item'], preview=True)})
            if action == 'trialItem':
                trials.append(data)
                return route.fulfill(json=native(**data))
            if action in ('autosave', 'saveDraft'):
                assert data['revision'] == len(saves)
                saves.append(data['draft'])
                if action == 'autosave':
                    return route.fulfill(json={'revision': len(saves)})
            if action in ('check', 'saveDraft'):
                checks.append([{**native(q), 'index': i} for i, q in enumerate(data['draft']['questions'])])
                result = {'checks': checks[-1]}
                if action == 'saveDraft':
                    result['saved'] = {'document': saves[-1], 'revision': len(saves)}
                return route.fulfill(json=result)
            errors.append(action)
            return route.abort()
        if url.path.startswith('/assessment/qimages/'):
            key = url.path.rsplit('/', 1)[1].removesuffix('.png')
            assert key in uploads
            return route.fulfill(body=images[key][1], content_type='image/png')
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file() and asset.suffix in ('.js', '.css', '.png', '.json'):
            return route.fulfill(path=asset)
        if url.path == '/favicon.ico':
            return route.fulfill(status=204)
        errors.append(url.path)
        return route.abort()

    def upload(activity, valid=True):
        source = {'name': 'diagram.activity.json', 'mimeType': 'application/json',
                  'buffer': json.dumps(activity).encode()}
        if not valid:
            # Exercise malformed files through the same input without
            # opening five successive system choosers.
            page.locator('#studio-activity-file').set_input_files(source)
            return
        with page.expect_file_chooser() as chooser:
            page.get_by_role('button', name='Import figure activity', exact=True).press('Enter')
        chooser.value.set_files(source)

    def click(target):
        target.tap() if mobile else target.click()

    def action(scope, name):
        click(scope.get_by_role('button', name=name, exact=True))

    cards = page.locator('#studio-draft-questions > fieldset')
    first, second = cards.nth(0), cards.nth(1)
    editor = first.locator('.studio-angle-editor')
    key = editor.get_by_label('Correct angle in degrees')
    near = editor.get_by_label('Near credit percent')
    angle_alt = editor.get_by_label('Student image description')
    teacher_trial = editor.get_by_label('Trial answer in degrees')
    label_keys = second.locator('.studio-parts [data-review-field="blankanswer"]')
    alt_key = second.locator('.studio-parts [data-review-field="blankalt1"]').first
    bank = second.get_by_label('Optional draggable labels')
    approval = cards.get_by_label('I checked the source')
    sync = page.locator('#studio-sync')
    message = page.locator('#studio-message')
    publish = page.locator('#studio-publish')
    save = page.locator('#studio-save-draft')
    check = page.locator('#studio-check')
    preview = page.locator('#studio-preview')
    checked = preview.locator('article')
    angle_view, label_view = checked.nth(0), checked.nth(1)

    def saved():
        expect(sync).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]['questions']

    def fits():
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert editor.evaluate('el=>el.scrollWidth<=el.clientWidth+1')

    context.route('**/*', serve)
    page.goto('https://studio.test/course/stemstudio.php')
    # Invalid teacher metadata and mismatched banks must fail before upload.
    upload(dict(measure, approved=True), False)
    expect(message).to_contain_text('Choose a graded activity')
    upload(dict(labels, diagram=dict(labels['diagram'], labels='Nucleus, β-actin, beta-actin')), False)
    expect(message).to_contain_text('Check the diagram labels')
    upload(dict(measure, targetImage=dict(measure['targetImage'], png=measure['targetImage']['png'][:-32])), False)
    expect(message).to_contain_text('Choose a readable PNG')
    expect(cards).to_have_count(0)
    assert not uploads and not saves and not errors, errors

    upload(measure)
    expect(key).to_have_value('67')
    expect(near).to_have_value('35')
    expect(approval).not_to_be_checked()
    expect(editor.locator('.fangle-image img')).to_have_attribute('alt', measure['targetImage']['alt'])
    original = saved()[0]
    assert original['targetImage'] == dict(id=uploads[0], alt=measure['targetImage']['alt'])
    assert not original['approved'] and original['worksheetImport']
    fits()
    key.fill('181')
    expect(sync).to_contain_text('Unsaved protractor setting')
    assert page.evaluate("!window.dispatchEvent(new Event('beforeunload',{cancelable:true}))")
    # A second import rerenders every card. Keep the pending invalid input
    # attached to the original question and never check the last good key.
    upload(labels)
    expect(cards).to_have_count(2)
    expect(label_keys).to_have_count(2)
    expect(key).to_have_value('181')
    expect(sync).to_contain_text('Unsaved protractor setting')
    for target in (check, save):
        click(target)
        expect(key).to_be_focused()
        expect(message).to_contain_text('Correct the highlighted protractor setting')
    assert not checks
    action(editor, 'Restore saved settings')
    expect(key).to_have_value('67')
    initial = saved()
    assert initial[0] == original and len(uploads) == 2
    assert initial[1]['parts'] == labels['parts'] and initial[1]['diagram']['id'] == uploads[1]
    assert initial[1]['type'] == 'multipart' and initial[1]['diagram']['labels'] == labels['diagram']['labels']
    assert initial[1]['worksheetImport'] and not initial[1]['approved']
    expect(approval).to_have_count(2)
    fits()

    page.reload()
    expect(key).to_have_value('67')
    expect(label_keys.first).to_have_value('β-actin')
    expect(label_keys.last).to_have_value('Nucleus')
    expect(bank).to_have_value(labels['diagram']['labels'])
    expect(alt_key).to_have_value('Filament protein')
    expect(second.get_by_label('Case sensitive').last).to_be_checked()
    click(check)
    expect(checked).to_have_count(2)
    expect(publish).to_be_disabled()
    assert all('approve' in entry['error'] for entry in checks[-1])
    for box in approval.all():
        box.check()
    expect(page.locator('#studio-review-count')).to_contain_text('0 questions need review')
    expect(sync).to_have_text('Saved')

    # Editing one field reopens review on just that question.
    alt_key.fill('Alternate reference')
    expect(approval.first).to_be_checked()
    expect(approval.last).not_to_be_checked()
    approval.last.check()
    angle_alt.fill('A marked angle with the vertex in the center.')
    near.fill('40')
    expect(approval.first).not_to_be_checked()
    expect(approval.last).to_be_checked()
    approval.first.check()
    click(save)
    expect(message).to_have_text('Checked draft saved.')
    expect(publish).to_be_enabled()
    expect(checked).to_have_count(2)
    edited = saved()
    assert edited[0]['near']['percent'] == 40
    assert edited[1]['parts'][0]['blankalt1'] == 'Alternate reference'
    assert edited[1]['parts'][1] == labels['parts'][1]
    assert all(q['approved'] for q in edited)
    assert [q['sourceWarning'] for q in edited] == [q['sourceWarning'] for q in initial]
    assert len(uploads) == 2
    fits()
    before = len(saves)
    angle_box = angle_view.locator('[data-trial-field=qn0]')
    expect(angle_box).to_have_value('')
    expect(angle_view.locator('.fangle-image img')).to_have_attribute('alt', edited[0]['targetImage']['alt'])
    expect(angle_view).not_to_contain_text('67°')
    expect(angle_view).not_to_contain_text('40%')
    expect(label_view).not_to_contain_text('Alternate reference')
    assert not checked.locator('[name^=qn]').count()
    teacher_trial.fill('67')
    expect(editor.locator('.ae-score')).to_contain_text('Full credit')
    for answer, fraction in [('61', '40%'), ('69°', '100%'), ('74', '0%')]:
        angle_box.fill(answer)
        action(angle_view, 'Check trial score')
        expect(angle_view.locator('.studio-trial')).to_contain_text('(' + fraction + ')')
        assert trials[-1]['responses'] == {'qn0': answer}
        expect(teacher_trial).to_have_value('67')
    action(angle_view, 'Reset response')
    expect(angle_box).to_have_value('')

    fields = label_view.locator('[data-trial-field]')
    expect(fields).to_have_count(2)
    expect(fields.first).to_have_value('')
    expect(fields.last).to_have_value('')
    markers = label_view.locator('.studio-pin-number')
    if not markers.count():
        action(label_view, 'Move answer fields below the image')
    expect(markers).to_have_count(2)
    action(label_view, 'β-actin')
    click(markers.first)
    action(label_view, 'Nucleus')
    click(markers.last)
    expect(fields.first).to_have_value('β-actin')
    expect(fields.last).to_have_value('Nucleus')
    for a, b, score in [('β-actin', 'Nucleus', '100%'), ('Alternate reference', 'Vacuole', '25%'),
                        ('Filament protein', 'nucleus', '0%')]:
        fields.first.fill(a)
        fields.last.fill(b)
        action(label_view, 'Check trial score')
        expect(label_view.locator('.studio-trial')).to_contain_text('(' + score + ')')
        assert trials[-1]['responses'] == {'qn1000': a, 'qn1001': b}
        expect(angle_box).to_have_value('')
    action(label_view, 'Reset response')
    expect(fields.first).to_have_value('')
    assert len(saves) == before
    assert saved() == edited
    expect(publish).to_be_enabled()
    fits()
    page.reload()
    expect(alt_key).to_have_value('Alternate reference')
    expect(near).to_have_value('40')
    expect(approval.first).to_be_checked()
    expect(approval.last).to_be_checked()
    # A primary key and the optional public word bank remain independently
    # editable. Keep the other credit and marker settings unchanged.
    label_keys.first.fill('Microtubule')
    expect(approval.last).not_to_be_checked()
    expect(bank).to_have_value(labels['diagram']['labels'])
    bank.fill('Vacuole, Microtubule, Nucleus')
    expect(approval.first).to_be_checked()
    approval.last.check()
    click(save)
    expect(message).to_have_text('Checked draft saved.')
    expect(label_view.get_by_role('button', name='β-actin')).to_have_count(0)
    expect(label_view.get_by_role('button', name='Microtubule')).to_have_count(1)
    final = saved()
    assert final[0] == edited[0] and final[1]['parts'][1] == edited[1]['parts'][1]
    assert final[1]['parts'][0] == dict(edited[1]['parts'][0], blankanswer='Microtubule')
    fields.first.fill('Microtubule')
    fields.last.fill('Nucleus')
    action(label_view, 'Check trial score')
    expect(label_view.locator('.studio-trial')).to_contain_text('(100%)')
    assert len(uploads) == 2 and len(trials) == 7 and not errors, errors
    context.close()
    print(width, 'px v9/v10 local imports, held review, pending edits, native trial and reload passed')


if __name__ == '__main__':
    with sync_playwright() as api:
        # The shared page fixture bypasses header.php, which loads this
        # same deferred player for the real Studio and student views.
        html = page_html().replace(b'</head>', b'<script defer src="/javascript/stemstudio-labels.js"></script></head>')
        browser = getattr(api, os.environ.get('BROWSER', 'chromium')).launch()
        for size in (320, 1180):
            exercise(browser, size, html)
        browser.close()
