"""Exercise conversion, Studio UI, PHP autosave and SQLite reload without a provider or network.
PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_review_notes.py
"""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html

PHP = [os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_review_notes.php']


def exercise(browser, width, store, imports):
    page = browser.new_page(viewport={'width': width, 'height': 840})
    page.set_default_timeout(12000)
    html = page_html()
    errors, saves = [], []
    queue = iter(imports)
    page.on('pageerror', lambda error: errors.append(str(error)))

    def persisted(request=None):
        store.stdin.write(json.dumps(request or {}) + '\n')
        store.stdin.flush()
        return json.loads(store.stdout.readline())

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
                return route.fulfill(json={'draft': persisted(), 'courseBooks': [], 'coursePdfs': [],
                    'worksheet': {'document': None, 'revision': 0},
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                                           'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'importCost':
                return route.fulfill(json={})
            if action == 'lastImport':
                return route.fulfill(json={'conversion': next(queue)})
            if action == 'autosave':
                saved = persisted(request.post_data_json)
                saves.append(saved['document'])
                return route.fulfill(json={'revision': saved['revision']})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 1, 'seeds': [1], 'html': 'Question'}})
            errors.append(action)
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', serve)
    page.goto('https://studio.test/course/stemstudio.php')
    expected = []
    for index, conversion in enumerate(imports):
        page.locator('#studio-upload').click()
        page.locator('#studio-last-import').click()
        button = 'Append a copy to this draft' if conversion['state'] == 'ready' else 'Recover unfinished questions'
        with page.expect_response(lambda r: 'action=autosave' in r.url):
            page.locator('#studio-import-status').get_by_role('button', name=button).click()
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        draft = saves[-1]
        expected.extend(conversion['draft']['questions'])
        assert [q['sourceLabel'] for q in draft['questions']] == [q['sourceLabel'] for q in expected]
        notes = draft['reviewNotes']
        assert len(notes) <= 2000 and '�' not in notes
        assert notes.count('Some import notes were shortened.') == 1
        alerts = notes.split('… Some import notes were shortened.')[0]
        assert 'Matter.pdf · Pages 7–8, 10 · No questions were read.' in alerts
        assert 'Page 11 · Some exercises were skipped.' in alerts and 'Page 9 · Rebuild the illustrated options' in alerts
        if index >= 1:
            assert 'Forces.pdf · Import interrupted.' in alerts and 'did not include pages 14–15.' in alerts
            assert notes.count('Recovered pages 12–13') == 1
        if index == 2:
            assert 'Motion.pdf · Pages 2–3 · No questions were read.' in alerts and '🔬' in notes
        page.reload()
        source = page.locator('#studio-draft-source-note')
        expect(source).to_be_visible()
        expect(source).to_have_text(draft['sourceLabel'] + '\n' + notes)
        expect(page.locator('#studio-publish')).to_be_disabled()
        card = page.locator('#studio-draft-questions > fieldset').nth(36)
        warning = card.get_by_text('Rebuild the illustrated options before assigning.', exact=False)
        expect(warning).to_be_visible()
        expect(warning).to_contain_text('Check the supplied labels.')
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
        assert not errors, errors

    # The finite notes cap must not hide overflow, even across many appends.
    stress, legacy = page.evaluate(r"""async () => {
        const {mergeImportNotes} = await import('/javascript/stemstudio-review-notes.js');
        const draft={};
        for (let n=1; n<=100; ++n) {
            const reviewNotes='• Test '+n+'.pdf · Page 2 · No questions were read. Check the original.';
            draft.reviewNotes=mergeImportNotes(draft,{reviewNotes});
        }
        const old={sourceLabel:'Earlier.pdf',reviewNotes:[
            '2 responses need a manual key or rubric. Page 4 needs manual review. No questions were read.',
            'Page 9 · 23 contains illustrated options. Rebuild these before assigning.',
            'Recovered page 13 from the selection 13–16. Check the source.'
        ].join('\n')};
        return [draft.reviewNotes,mergeImportNotes(old,{sourceLabel:'New.pdf',reviewNotes:'x'.repeat(2000)})];
    }""")
    assert len(stress) <= 2000 and stress.startswith('• Test 100.pdf · Page 2')
    retained = stress.count('No questions were read.')
    assert 0 < retained < 100 and f'{100 - retained} earlier page warnings omitted.' in stress
    legacy_alerts = legacy.split('… Some import notes were shortened.')[0]
    assert 'Earlier.pdf · Page 4 needs manual review.' in legacy_alerts
    assert 'Earlier.pdf · Page 9 · 23 contains illustrated options.' in legacy_alerts
    assert 'Earlier.pdf · Recovered page 13 from the selection 13–16.' in legacy_alerts
    page.close()
    print(f'{width}px · three saved imports reopened with all page notices and illustrated-choice holds')


if __name__ == '__main__':
    fixtures = json.loads(subprocess.check_output(PHP + ['--fixtures'], cwd=ROOT))
    with sync_playwright() as runner:
        browser = getattr(runner, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            with subprocess.Popen(PHP + ['--store'], cwd=ROOT, stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                                  text=True, bufsize=1) as database:
                exercise(browser, width, database, fixtures)
        browser.close()
