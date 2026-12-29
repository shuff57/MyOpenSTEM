"""Exercise Studio's draft autosave races with the real editor and an offline API."""
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html


ORIGINAL = 'What is 3 + 5'
FORWARD = ORIGINAL + '?'
AUTOSAVE = '**/stemstudio-api.php?*action=autosave'


def draft(prompt):
    return {'title': 'Arithmetic', 'questions': [
        {'type': 'number', 'prompt': prompt, 'points': 1, 'number': '8'}]}


def prevents_unload(page):
    return page.evaluate("!window.dispatchEvent(new Event('beforeunload', {cancelable: true}))")


def exercise(browser, html, scenario):
    page = browser.new_page(offline=True, service_workers='block', viewport={'width': 390, 'height': 844})
    page.set_default_timeout(5000)
    versions = [draft(ORIGINAL)]
    attempts, held, errors = [], [], []
    page.on('pageerror', lambda error: errors.append(str(error)))

    def save(route):
        payload = route.request.post_data_json
        if payload['revision'] != len(versions):
            return route.fulfill(status=409, json={
                'error': 'This document changed in another tab. Reload before saving again.'})
        saved = payload['draft']
        if 'library' in saved:
            saved = {**saved, 'library': {'book': '', 'chapter': '', 'section': '', **saved['library']}}
        versions.append(saved)
        return route.fulfill(json={'revision': len(versions), 'document': saved})

    def respond(route):
        url = urlsplit(route.request.url)
        if url.hostname != 'studio.test':
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={
                    'draft': {'document': versions[-1], 'revision': len(versions)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                                           'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 1, 'seeds': [1], 'html': 'Preview'}})
            if action == 'autosave':
                payload = route.request.post_data_json
                attempts.append((payload['revision'], payload['draft']))
                if len(attempts) == 1:
                    held.append(route)
                    return
                return save(route)
            errors.append(action)
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.suffix in ('.js', '.css') and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php')
    page.add_style_tag(path=ROOT/'course/stemstudio-draft.css')
    prompt = page.locator('#studio-draft-questions > fieldset').get_by_label('Prompt', exact=True)
    sync = page.locator('#studio-sync')
    expect(prompt).to_have_value(ORIGINAL)
    assert not prevents_unload(page)
    if scenario in ('normalized base', 'normalized local'):
        page.get_by_text('Save to a book library', exact=True).press('Enter')
        form = page.locator('#studio-library-form')
        book = form.locator('[name=book]')
        chapter = form.locator('[name=chapter]')
        title = page.locator('#studio-draft-title')
        with page.expect_request(AUTOSAVE):
            book.fill('MARK')
        # Keep editing while the server adds the missing empty fields.
        if scenario == 'normalized base':
            chapter.fill('1')
        else:
            title.fill('Number sense')
        with page.expect_response(AUTOSAVE):
            save(held.pop())
        assert versions[-1]['library'] == {'book': 'MARK', 'chapter': '', 'section': ''}
        combined = {**draft(ORIGINAL), 'title': 'Number sense',
                    'library': {'book': 'MARK', 'chapter': '1', 'section': ''}}
        remote = {**versions[-1], 'title': combined['title']} if scenario == 'normalized base' else {
            **versions[-1], 'library': combined['library']}
        versions.append(remote)
        expect(sync).to_have_text('Not saved')
        assert prevents_unload(page)
        page.get_by_role('button', name='Review changes').press('Enter')
        page.get_by_role('button', name='Save both changes').press('Enter')
        expect(sync).to_have_text('Saved')
        assert versions[-1] == combined and len(versions) == 4
        expect(chapter).to_have_value('1')
        expect(title).to_have_value('Number sense')
        assert not prevents_unload(page) and not errors
        page.close()
        return
    prompt.click()
    prompt.press('End')
    with page.expect_request(AUTOSAVE):
        prompt.press('?')
    expect(prompt).to_have_value(FORWARD)
    assert prevents_unload(page), 'No warning during autosave'
    pending_status = [sync.inner_text().strip()]

    local = FORWARD
    if scenario == 'edit':
        prompt.press_sequentially(' Show your work.')
        local += ' Show your work.'
    elif scenario == 'undo':
        page.locator('#studio-undo-draft').click()
        local = ORIGINAL

    expect(prompt).to_have_value(local)
    pending_status.append(sync.inner_text().strip())
    assert prevents_unload(page), 'No warning while the first save is outstanding'
    page.locator('[data-tab=worksheet]').click()
    expect(prompt).to_be_hidden()
    assert prevents_unload(page), 'Changing tabs lost the unload warning'
    page.locator('[data-tab=draft]').click()
    expect(prompt).to_be_visible()
    expect(prompt).to_have_value(local)
    pending_status.append(sync.inner_text().strip())
    assert attempts == [(1, draft(FORWARD))], attempts

    if scenario in ('conflict', 'merge', 'third writer'):
        # An edited question list is indivisible. A title change alone can be
        # combined with this tab's new prompt after explicit teacher review.
        remote = draft('Add three and five.') if scenario == 'conflict' else {
            **draft(ORIGINAL), 'title': 'Number sense'}
        versions.append(remote)
        with page.expect_response(AUTOSAVE) as response:
            save(held.pop())
        assert response.value.status == 409
        expect(sync).to_have_text('Not saved')
        expect(prompt).to_have_value(local)
        assert prevents_unload(page), 'No warning after a stale save'
        assert versions == [draft(ORIGINAL), remote] and len(attempts) == 1
        review = page.get_by_role('button', name='Review changes')
        review.press('Enter')
        dialog = page.get_by_role('dialog', name='Two versions of this draft')
        combine = dialog.get_by_role('button', name='Save both changes')
        if scenario == 'conflict':
            separate = dialog.get_by_role('link', name='Open saved draft in a new tab')
            expect(separate).to_have_attribute('target', '_blank')
            expect(combine).to_be_hidden()
            page.keyboard.press('Escape')
            expect(review).to_be_focused()
            assert prevents_unload(page) and versions[-1] == remote
        elif scenario == 'merge':
            combine.click()
            expect(sync).to_have_text('Saved')
            combined = {**draft(local), 'title': remote['title']}
            assert attempts[-1] == (2, combined) and versions[-1] == combined
            assert not prevents_unload(page)
            page.reload()
            expect(prompt).to_have_value(local)
            expect(page.locator('#studio-draft-title')).to_have_value(remote['title'])
        else:
            expect(combine).to_be_visible()
            versions.append(draft('A later edit'))
            combine.click()
            expect(dialog).to_contain_text('changed again')
            dialog.get_by_role('button', name='Keep editing here').click()
            expect(prompt).to_have_value(local)
            assert prevents_unload(page) and versions[-1] == draft('A later edit')
    elif scenario == 'interrupted':
        held.pop().abort()
        expect(sync).to_have_text('Not saved')
        expect(page.locator('#studio-save-warning')).to_be_in_viewport()
        assert prevents_unload(page) and versions == [draft(ORIGINAL)]
        page.get_by_role('button', name='Try again', exact=True).click()
        expect(sync).to_have_text('Saved')
        assert not prevents_unload(page)
        assert attempts == [(1, draft(local)), (1, draft(local))] and versions[-1] == draft(local)
    else:
        with page.expect_request(AUTOSAVE):
            save(held.pop())
        expect(sync).to_have_text('Saved')
        assert attempts == [(1, draft(FORWARD)), (2, draft(local))], attempts
        assert versions == [draft(ORIGINAL), draft(FORWARD), draft(local)], versions
        assert not prevents_unload(page), 'Warning persisted after both saves'
        page.reload()
        expect(prompt).to_have_value(local)

    assert not errors, errors
    page.close()
    # Check this last so a premature success message cannot mask a lost update.
    assert 'Saved' not in pending_status, f'{scenario}: status while autosave was pending: {pending_status}'


if __name__ == '__main__':
    html = page_html()
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch()
        for scenario in ('edit', 'conflict', 'undo', 'interrupted', 'merge', 'third writer',
                         'normalized base', 'normalized local'):
            exercise(browser, html, scenario)
            print(scenario, 'draft integrity passed')
        browser.close()
