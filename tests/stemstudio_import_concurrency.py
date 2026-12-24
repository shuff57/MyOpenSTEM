"""Render actual recovered records from the isolated concurrent-import fixture."""
import base64
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html


def exercise(browser, width, fixture, html):
    page = browser.new_page(viewport={'width': width, 'height': 850})
    page.set_default_timeout(10000)
    records = [fixture['teacher']]
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))

    def serve(route):
        request = route.request
        url = urlsplit(request.url)
        if url.netloc != 'studio.test':
            errors.append(url.netloc)
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                return route.fulfill(json={'draft': {'document': records[-1], 'revision': len(records)},
                    'courseBooks': [], 'coursePdfs': [], 'worksheet': {'document': None, 'revision': 0},
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                                           'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'lastImport':
                return route.fulfill(json=dict(fixture[scenario], importRevision=7))
            if action == 'confirmImportAppend':
                assert request.post_data_json == {'revision': 7, 'draftRevision': len(records)}
                return route.fulfill(json={'confirmed': True})
            if action == 'importCost':
                return route.fulfill(json={})
            if action == 'autosave':
                if request.post_data_json['revision'] != len(records):
                    errors.append('Stale draft revision')
                records.append(request.post_data_json['draft'])
                return route.fulfill(json={'revision': len(records)})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 1, 'seeds': [1], 'html': 'Question'}})
            errors.append(action)  # In particular, never start another upload.
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', serve)
    page.goto('https://studio.test/course/stemstudio.php')
    for scenario in ('complete', 'partial', 'shorter'):
        if scenario != 'complete':
            page.reload()
        page.locator('#studio-upload').click()
        form = page.locator('#studio-worksheet-source')
        form.locator('#studio-last-import').click()
        status = form.locator('#studio-import-status')
        if scenario == 'complete':
            expect(status).to_contain_text('No questions were saved from Practice.pdf (page 3).')
            expect(status).to_contain_text('completed copy below is from your previous upload')
            expect(status).to_contain_text('Practice.pdf (pages 1–2)')
            action = 'Append previous upload to this draft'
        elif scenario == 'shorter':
            expect(status).to_contain_text('Retry <copy>.pdf (pages 2–6) stopped after page 2')
            expect(status.locator('copy')).to_have_count(0)
            expect(status).not_to_contain_text('No questions were saved')
            expect(status).to_contain_text('Workbook.pdf (pages 2–6)')
            expect(status).to_contain_text('covers only pages 2–4')
            action = 'Recover previous unfinished questions'
        else:
            expect(status).to_contain_text('No questions were saved from Geometry <test>.pdf (pages 2–3).')
            expect(status.locator('test')).to_have_count(0)
            expect(status).to_contain_text('unfinished copy below is from your previous upload')
            expect(status).to_contain_text('Lab.pdf (pages 5–8)')
            expect(status).to_contain_text('covers only pages 5–6')
            action = 'Recover previous unfinished questions'
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')
        with page.expect_response(lambda response: 'action=autosave' in response.url):
            status.get_by_role('button', name=action).click()
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        draft = records[-1]
        assert draft['title'] == fixture['teacher']['title']
        assert draft['questions'][0]['prompt'] == fixture['teacher']['questions'][0]['prompt']
        assert draft['questions'][0]['approved']
        if scenario == 'shorter':
            assert [q['sourcePage'] for q in draft['questions'][-3:]] == [2, 3, 4]
            assert all(q['sourceLabel'] == 'Workbook.pdf' and not q['approved'] for q in draft['questions'][-3:])
            expect(status).to_contain_text('Use Workbook.pdf to finish the selection.')
            status.get_by_role('button', name='Select remaining pages 5–6').click()
            expect(form.locator('[name="firstPage"]')).to_have_value('5')
            expect(form.locator('[name="lastPage"]')).to_have_value('6')
            expect(page.locator('#studio-publish')).to_be_disabled()
        if scenario == 'partial':
            assert [q['sourcePage'] for q in draft['questions'][1:]] == [1, 2, 5, 6]
            assert not any(q.get('verified') or q.get('approved') for q in draft['questions'][-2:])
            expect(status).to_contain_text('Use Lab.pdf to finish the selection.')
            status.get_by_role('button', name='Select remaining pages 7–8').click()
            expect(form.locator('[name="firstPage"]')).to_have_value('7')
            expect(form.locator('[name="lastPage"]')).to_have_value('8')
            expect(page.locator('#studio-publish')).to_be_disabled()
    assert not errors, errors
    page.close()



def destination(browser, case, fixture, html):
    page = browser.new_page()
    page.set_default_timeout(10000)
    actions, saves, errors = [], [], []
    page.on('pageerror', lambda error: errors.append(str(error)))
    draft = dict(fixture['teacher'])
    if case == 'full':
        draft['questions'] = draft['questions'] * 100
    if case == 'published':
        draft['published'] = [12]
    added = fixture['complete']['conversion']['draft']['questions'][0]
    changed = 'Your draft changed in another tab.'
    replaced = 'The latest import changed. Check it before trying again.'
    finished = 'The worksheet finished, but your draft changed in another tab. Use Check latest import.'
    image = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')

    def serve(route):
        request = route.request
        url = urlsplit(request.url)
        if request.url.startswith('blob:https://studio.test/'):
            # WebKit routes the local File preview through this interceptor.
            return route.continue_()
        if url.netloc != 'studio.test':
            errors.append(url.netloc)
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html.replace(
                b'disabled>Draft questions from worksheet', b'>Draft questions from worksheet'))
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            actions.append(action)
            if action == 'load':
                return route.fulfill(json={'draft': {'document': draft, 'revision': 1}, 'courseBooks': [], 'coursePdfs': [],
                    'worksheet': {'document': None, 'revision': 0}, 'settings': {'revision': 0, 'document': {
                        'grading': False, 'rubricOverrides': {}, 'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 1, 'seeds': [1], 'html': 'Question'}})
            if action == 'autosave':
                if case == 'conflict':
                    return route.fulfill(status=409, json={'error': changed})
                saves.append(request.post_data_json)
                return route.fulfill(json={'revision': 2})
            if action == 'importCost':
                return route.fulfill(json={})
            if action == 'lastImport':
                return route.fulfill(json=dict(fixture['complete'], importRevision=9))
            if action == 'confirmImportAppend':
                assert request.post_data_json == {'revision': 9, 'draftRevision': 1}
                if case in ('replaced', 'recovery'):
                    return route.fulfill(status=409, json={'error': replaced})
                if case == 'unconfirmed':
                    return route.fulfill(json={})
                return route.fulfill(json={'confirmed': True})
            if action == 'convertWorksheet':
                assert b'name="draftRevision"\r\n\r\n1' in request.post_data_buffer
                if case == 'finished':
                    return route.fulfill(status=409, json={'error': finished})
                return route.fulfill(json={'draft': {'title': 'New upload', 'questions': [added]}, 'importRevision': 9})
            errors.append(action)
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', serve)
    page.goto('https://studio.test/course/stemstudio.php')
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(len(draft['questions']))
    if case == 'conflict':
        page.locator('#studio-draft-title').fill('Keep my unsaved title')
        expect(page.locator('#studio-sync')).to_contain_text(changed)
    if case == 'published':
        expect(page.locator('#studio-published-note')).to_be_visible()
    page.locator('#studio-upload').click()
    form = page.locator('#studio-worksheet-source')
    if case == 'recovery':
        form.locator('#studio-last-import').click()
        form.get_by_role('button', name='Append previous upload to this draft').click()
    else:
        form.locator('input[type=file]').set_input_files({'name': 'Class.png', 'mimeType': 'image/png', 'buffer': image})
        form.locator('button[type=submit]').click()
    message = page.locator('#studio-message')
    if case == 'published':
        expect(message).to_contain_text('1 question imported')
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert len(saves) == 1 and saves[0]['revision'] == 1
        assert saves[0]['draft']['questions'] == [added] and 'published' not in saves[0]['draft']
    else:
        expected = {'full': 'already has 100 questions', 'conflict': changed, 'finished': finished,
                    'replaced': replaced, 'recovery': replaced, 'unconfirmed': 'Could not confirm the saved worksheet.'}
        expect(message).to_contain_text(expected[case])
        expect(cards).to_have_count(len(draft['questions']))
        expect(page.locator('#studio-draft-title')).to_have_value(
            'Keep my unsaved title' if case == 'conflict' else draft['title'])
        assert not saves
    assert actions.count('convertWorksheet') == int(case not in ('full', 'conflict', 'recovery'))
    assert actions.count('confirmImportAppend') == int(case in ('replaced', 'recovery', 'unconfirmed', 'published'))
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    fixture = json.loads(subprocess.check_output([
        os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_import_concurrency.php', '--fixture'
    ], cwd=ROOT))
    fixture['shorter'] = json.loads(subprocess.check_output([
        os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_import_prefix.php', '--fixture'
    ], cwd=ROOT))
    html = page_html()
    with sync_playwright() as runner:
        browser = getattr(runner, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width, fixture, html)
        for case in ('full', 'conflict', 'finished', 'replaced', 'unconfirmed', 'recovery', 'published'):
            destination(browser, case, fixture, html)
        browser.close()
    print('Interleaved upload identity, prior-copy recovery, teacher edits, delayed results, publish and reload passed')
