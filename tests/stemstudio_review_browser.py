"""Review a synthetic import on the real editor page, with an offline API."""
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html


def exercise(browser, html, width):
    page = browser.new_page(viewport={'width': width, 'height': 840}, has_touch=width < 500)
    page.set_default_timeout(6000)
    saves, errors = [], []
    page.on('pageerror', lambda error: errors.append(str(error)))
    questions = [
        dict(type='choices', prompt='Pick the even number.', points=1, worksheetImport=True,
             verified=True, answerVerified=True, answerCheck={'method': 'blind'}, answerSeal='old',
             correct='2', choiceSlots=6, **{f'wrong{i}': str(2*i+1) for i in range(1, 7)}),
        dict(type='number', prompt='How many sides has a square?', number='4', points=1,
             worksheetImport=True, sourceWarning='Check the key.'),
        dict(type='multipart', points=16, worksheetImport=True, approved=True, verified=True,
             prompt='Name each label.', diagram={'id': 'a'*64, 'alt': 'Numbered labels'},
             parts=[dict(type='string', points=1, prompt=f'{i}. ___', blankanswer=f'Name {i}')
                    for i in range(1, 17)]),
    ]

    def check(index):
        return {'index': index, 'points': 1, 'seeds': [7], 'html': 'Student preview'}

    def respond(route):
        url = urlsplit(route.request.url)
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={
                    'draft': {'document': saves[-1] if saves else {'title': 'Examples', 'questions': questions},
                              'revision': len(saves)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                                          'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'autosave':
                body = route.request.post_data_json
                assert body['revision'] == len(saves)
                saves.append(body['draft'])
                return route.fulfill(json={'revision': len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check': check(0)})
            if action == 'check':
                return route.fulfill(json={'checks': [check(i) for i in range(len(questions))]})
            errors.append(action)
            return route.abort()
        if '/qimages/' in url.path:
            return route.fulfill(path=next((ROOT / 'img/studio').glob('*.png')))
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards = page.locator('#studio-draft-questions > fieldset')
    first, second, last = (cards.nth(i) for i in range(3))
    count = page.locator('#studio-review-count')
    toggle = page.locator('#studio-filter-review')
    publish = page.locator('#studio-publish')
    library = page.locator('#studio-save-library')
    expect(count).to_have_text('1 needs review · 1 awaiting approval · 1 approved')
    expect(first.locator('.studio-review-badge')).to_have_text('Awaiting approval')
    expect(first.get_by_label('Distractor 6')).to_have_value('13')
    page.locator('#studio-check').click()
    expect(publish).to_be_disabled()
    expect(library).to_be_disabled()
    toggle.click()
    expect(last).to_be_hidden()
    first.get_by_label('I checked the source').press('Space')
    expect(first).to_be_hidden()
    expect(second.locator('[data-prompt]').first).to_be_focused()
    second.get_by_label('I checked the source').check()
    expect(toggle).to_be_hidden()
    expect(count).to_have_text('3 approved')
    page.locator('#studio-check').click()
    expect(publish).to_be_enabled()
    expect(library).to_be_enabled()
    with page.expect_response(lambda response: 'action=autosave' in response.url and
                              response.request.post_data_json['draft']['questions'][0]['wrong6'] == '15'):
        first.get_by_label('Distractor 6').fill('15')
    expect(publish).to_be_disabled()
    expect(library).to_be_disabled()
    expect(count).to_have_text('1 needs review · 2 approved')
    assert not saves[-1]['questions'][0]['approved']
    assert not saves[-1]['questions'][0]['verified']
    assert 'answerSeal' not in saves[-1]['questions'][0]
    page.reload()
    expect(first.get_by_label('Distractor 6')).to_have_value('15')
    expect(first.get_by_label('I checked the source')).not_to_be_checked()
    expect(second.get_by_label('I checked the source')).to_be_checked()
    last.get_by_role('button', name='Add part', exact=True).click()
    expect(last.locator('fieldset')).to_have_count(17)
    expect(last.locator('fieldset').last.locator('[data-question-type]')).to_have_value('string')
    expect(last.get_by_label('I checked the source')).not_to_be_checked()
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    document = page_html()
    with sync_playwright() as playwright:
        chromium = playwright.chromium.launch()
        for size in (360, 1180):
            exercise(chromium, document, size)
            print(size, 'px import review, keyboard navigation, autosave and diagram labels passed')
        chromium.close()
