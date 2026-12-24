"""Recover a complete prefix of a selected page range without resubmitting it.

PHP_BIN=php python3 -B tests/stemstudio_page_recovery.py
"""
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html


def exercise(browser, width):
    page = browser.new_page(viewport={'width': width, 'height': 840})
    page.set_default_timeout(7000)
    errors, saved = [], []
    page.on('pageerror', lambda error: errors.append(str(error)))
    html = page_html()
    pages = {'first': 5, 'through': 6, 'last': 8}
    draft = {'title': 'Lab practice', 'sourceLabel': 'Lab.pdf', 'questions': [
        dict(title=f'Exercise {n}', prompt='Describe your observation.', type='essay', points=1,
             worksheetImport=True, sourcePage=n, approved=False, verified=False, answerVerified=False,
             sourceWarning='Recovered before final checks. Compare with the worksheet.') for n in (5, 6)]}
    counts = {'questions': 2, 'fields': 2, 'keyed': 0}
    progress = dict(counts, stage='inventory', seconds=150, partialPages=pages)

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
                return route.fulfill(json={'draft': {'document': None, 'revision': 0}, 'progress': progress,
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                                           'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'importCost':
                return route.fulfill(json={'progress': progress})
            if action == 'lastImport':
                return route.fulfill(json={'progress': None, 'summary': counts, 'conversion': {
                    'state': 'failed', 'partialPages': pages, 'draft': draft}})
            if action == 'autosave':
                saved.append(request.post_data_json['draft'])
                return route.fulfill(json={'revision': len(saved)})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 1, 'seeds': [1], 'html': 'Question'}})
            errors.append(action)  # In particular, never issue convertWorksheet.
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', serve)
    page.goto('https://studio.test/course/stemstudio.php')
    page.locator('#studio-upload').click()
    form = page.locator('#studio-worksheet-source')
    bar = form.get_by_role('progressbar', name='Selected pages read')
    expect(bar).to_have_attribute('max', '4')
    expect(bar).to_have_attribute('value', '2')
    expect(form.locator('#studio-progress-label')).to_contain_text('Checking page 7 · 2 of 4 selected pages read')
    form.locator('#studio-last-import').click()
    expect(bar).to_have_count(0)
    status = form.locator('#studio-import-status')
    expect(status).to_contain_text('covers only pages 5–6')
    expect(status).to_contain_text('pages 7–8')
    with page.expect_response(lambda r: 'action=autosave' in r.url):
        status.get_by_role('button', name='Recover unfinished questions').click()
    assert [q['sourcePage'] for q in saved[-1]['questions']] == [5, 6]
    assert all(not q.get('approved') and not q.get('verified') for q in saved[-1]['questions'])
    expect(page.locator('#studio-publish')).to_be_disabled()
    expect(status.get_by_role('button', name='Recover unfinished questions')).to_have_count(0)
    status.get_by_role('button', name='Select remaining pages 7–8').click()
    first = form.locator('[name="firstPage"]')
    expect(first).to_be_visible()
    expect(first).to_be_focused()
    expect(first).to_have_value('7')
    expect(form.locator('[name="lastPage"]')).to_have_value('8')
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as runner:
        browser = getattr(runner, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
        browser.close()
    print('Page progress, interruption, draft recovery and remaining range passed')
