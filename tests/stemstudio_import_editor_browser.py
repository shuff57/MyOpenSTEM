"""Synthetic teacher workflows using the real editor and a fully offline API."""
from email import policy
from email.parser import BytesParser
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html


def editor(browser, html, width, questions, handler=None):
    page = browser.new_page(viewport={'width': width, 'height': 840}, has_touch=width < 500)
    page.set_default_timeout(6000)
    state = {'revision': 7, 'draft': {'title': 'Practice', 'questions': questions}, 'errors': []}
    page.on('pageerror', lambda error: state['errors'].append(str(error)))

    def respond(route):
        url = urlsplit(route.request.url)
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={
                    'draft': {'document': state['draft'], 'revision': state['revision']},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                                          'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'index': 0, 'points': 1, 'seeds': [7], 'html': 'Preview'}})
            if handler and handler(route, action, state):
                return
            if action == 'autosave':
                body = route.request.post_data_json
                assert body['revision'] == state['revision']
                state['draft'] = body['draft']
                state['revision'] += 1
                return route.fulfill(json={'revision': state['revision']})
            state['errors'].append(action)
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if url.hostname == 'studio.test' and asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(len(questions))
    return page, cards, state


def open_upload(page):
    if not page.locator('#studio-upload').is_visible():
        page.locator('#studio-more-tools > summary').click()
    page.locator('#studio-upload').click()
    return page.locator('#studio-worksheet-source')


def recovery(browser, html, width):
    pending, uploads, confirmations = [], [], []

    def api(route, action, state):
        if action == 'autosave' and state['revision'] == 7:
            pending.append(route)
        elif action == 'convertWorksheet':
            request = route.request
            data = BytesParser(policy=policy.default).parsebytes(
                b'Content-Type: '+request.headers['content-type'].encode()+b'\r\n\r\n'+request.post_data_buffer)
            fields = {part.get_param('name', header='content-disposition'): part.get_payload(decode=True)
                      for part in data.iter_parts()}
            uploads.append(fields)
            route.fulfill(status=409, json={'draftConflict': True, 'error':
                'The worksheet finished, but your draft changed in another tab. Use Check latest import in the tab with the current draft.'})
        elif action == 'importCost':
            route.fulfill(json={})
        elif action == 'lastImport':
            route.fulfill(json={'importRevision': 12+len(confirmations), 'conversion': {
                'state': 'ready', 'title': 'Practice.pdf', 'selection': {'first': 1, 'last': 1},
                'draft': {'title': 'Practice', 'questions': [
                    dict(type='number', number='7', prompt='Old question', points=1, worksheetImport=True, approved=True)]},
                'interruptedUpload': {'title': 'Practice.pdf', 'selection': {'first': 2, 'last': 3}}}})
        elif action == 'confirmImportAppend':
            confirmations.append(route.request.post_data_json)
            if len(confirmations) == 1:
                route.fulfill(status=409, json={'error': 'The latest import changed. Check it before trying again.'})
            else:
                route.fulfill(json={'confirmed': True})
        else:
            return False
        return True

    page, cards, state = editor(browser, html, width, [dict(type='number', prompt='Start', number='5', points=1)], api)
    message = page.locator('#studio-message')
    with page.expect_request(lambda request: 'action=autosave' in request.url):
        cards.first.locator('[data-prompt]').fill('Changed')
    form = open_upload(page)
    form.locator('input[type=file]').set_input_files(
        {'name': 'Practice.pdf', 'mimeType': 'application/pdf', 'buffer': b'local fixture'})
    submit = form.locator('button[type=submit]')
    submit.click()
    assert pending and not uploads
    state['draft'] = pending[0].request.post_data_json['draft']
    state['revision'] = 8
    pending[0].fulfill(json={'revision': 8})
    expect(message).to_contain_text('Use Check latest import')
    assert 'timed-out' not in message.inner_text()
    assert len(uploads) == 1 and uploads[0]['draftRevision'] == b'8'
    expect(cards).to_have_count(1)
    submit.click()
    expect(message).to_contain_text('Review the current draft')
    assert len(uploads) == 1

    state['revision'] = 9
    page.reload()
    form = open_upload(page)
    status = form.locator('#studio-import-status')
    for attempt in range(2):
        form.locator('#studio-last-import').click()
        expect(message).to_contain_text('latest upload was interrupted')
        expect(status).to_contain_text('No questions were saved from Practice.pdf (pages 2–3)')
        expect(status).to_contain_text('Practice.pdf (page 1) · 1 question')
        status.get_by_role('button', name='Append previous upload to this draft').click()
        if attempt == 0:
            expect(message).to_contain_text('latest import changed')
            expect(cards).to_have_count(1)
    expect(cards).to_have_count(2)
    expect(message).to_contain_text('Restored questions from Practice.pdf (page 1)')
    expect(cards.last.get_by_label('I checked the source')).not_to_be_checked()
    assert confirmations == [{'revision': 12, 'draftRevision': 9}, {'revision': 13, 'draftRevision': 9}]
    assert not state['errors'], state['errors']
    page.close()


def corrections(browser, html, width):
    checked = dict(points=1, approved=True, verified=True, worksheetImport=True, answerVerified=True,
                   answerSeal='old', answerCheck='blind', sourceCheck={'version': 1})
    drawing = dict(type='essay', prompt='Draw.', sketch={'mode': 'freehand'}, referenceKey='Sample response')
    written = dict(type='essay', points=1, prompt='Give the line of fit.')
    questions = [
        dict(type='table', prompt='Classify the samples.', table={'rows': [
            ['Item', 'Class', 'Mass', 'Reason', 'Choice'],
            ['A', {'answer': 'unknown'}, {'answer': '4', 'accept': ['4.1']}, {'answer': 'Private example'},
             {'answer': 'Yes', 'options': ['Yes', 'No']}]]}, **checked),
        dict(**drawing, **checked),
        dict(type='multipart', prompt='Plot the observations.', parts=[dict(drawing, points=1), written],
             responseLayout={'owner': 0}, **checked),
        dict(type='multipart', prompt='Make a scatter plot.', scatterGraph=True,
             parts=[dict(type='essay', points=1, prompt='Plot the pairs.'), written], **checked),
        dict(type='essay', prompt='Shade the region.', regionGraph=True, **checked),
        dict(type='plot', prompt='Plot both points.', plotMode='dot', coordinates='0,0;1,1',
             plotGrading={'scoring': 'mark', 'tolerance': 0, 'weights': [100, 1]}, **checked)
    ]
    page, cards, state = editor(browser, html, width, questions)
    table = cards.nth(0)
    mode = lambda col: table.get_by_label(f'Grade as, row 1, column {col}', exact=True)
    mode(2).select_option('text')
    expect(table.get_by_label('I checked the source')).not_to_be_checked()
    mode(3).select_option('number')
    expect(mode(3).locator('option[value=written]')).to_be_disabled()
    tolerance = table.get_by_label('Absolute tolerance, row 1, column 3')
    expect(tolerance).to_have_value('0')
    tolerance.fill('0.05')
    mode(4).select_option('written')
    expect(table.get_by_label('Teacher reference (optional)')).to_have_value('Private example')
    expect(mode(5).locator('option[value=text]')).to_be_disabled()
    table.get_by_label('I checked the source').check()
    cards.nth(1).locator('[data-question-type]').select_option('number')
    cards.nth(1).get_by_label('Correct number').fill('5')
    cards.nth(2).locator('fieldset').first.get_by_role('button', name='Use a written response').click()
    cards.nth(3).get_by_role('button', name='Use a written response').click()
    cards.nth(4).get_by_role('button', name='Use a written response').click()
    with page.expect_response(lambda response: 'action=autosave' in response.url and
                              response.request.post_data_json['draft']['questions'][5]['type'] == 'essay'):
        cards.nth(5).get_by_role('button', name='Use a written response').click()
    saved = state['draft']['questions']
    assert saved[0]['approved'] and not saved[0]['verified']
    assert saved[0]['table']['rows'][1] == [
        'A', {'answer': 'unknown', 'grading': 'text'},
        {'answer': '4', 'accept': ['4.1'], 'grading': 'number', 'tolerance': '0.05'},
        {'answer': 'Private example', 'grading': 'written'}, {'answer': 'Yes', 'options': ['Yes', 'No']}]
    assert saved[1]['number'] == '5' and saved[1]['type'] == 'number'
    assert saved[2]['parts'][0]['referenceKey'] == 'Sample response' and 'sketch' not in saved[2]['parts'][0]
    assert saved[3]['parts'][1] == written
    for index, item in enumerate(saved[1:], 1):
        assert not item['approved'] and not item['verified'] and item['prompt'] == questions[index]['prompt']
        assert not {'answerCheck', 'answerSeal', 'sourceCheck', 'scatterGraph', 'regionGraph', 'plotGrading',
                    'sketch', 'responseLayout'}.intersection(item)
    page.reload()
    expect(mode(2)).to_have_value('text')
    expect(mode(3)).to_have_value('number')
    expect(tolerance).to_have_value('0.05')
    expect(mode(4)).to_have_value('written')
    expect(table.get_by_label('I checked the source')).to_be_checked()
    expect(cards.nth(5).locator('[data-question-type]')).to_have_value('essay')
    with page.expect_response(lambda response: 'action=autosave' in response.url and
                              'grading' not in response.request.post_data_json['draft']['questions'][0]['table']['rows'][1][2]):
        mode(3).select_option('')
    assert state['draft']['questions'][0]['table']['rows'][1][2] == {'answer': '4', 'accept': ['4.1']}
    assert not state['errors'], state['errors']
    page.close()


if __name__ == '__main__':
    document = page_html(worksheet=True)
    with sync_playwright() as playwright:
        chromium = playwright.chromium.launch()
        for size in (360, 1180):
            recovery(chromium, document, size)
            corrections(chromium, document, size)
            print(size, 'px upload conflict, earlier copy, table grading and drawing edits passed')
        chromium.close()
