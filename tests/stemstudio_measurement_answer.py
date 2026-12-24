"""Offline teacher opt-in, native scoring, Undo and reload for worksheet measurements."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_graph_question import engine

NAME = 'Grade a measurement'
TIME = dict(type='essay', worksheetImport=True, points=3, title='Read a scale',
            prompt='Use the graph in the worksheet.\nHow long did the sensor record?',
            diagram={'id': 'native-wave', 'alt': 'A printed graph with labeled axes'},
            referenceKey='16 minutes', verified=False, answerVerified=True, verification='Prior check',
            sourceWarning='Check the printed scale.', sourceCheck={'version': 1}, sourcePage=2,
            sourceLabel='Synthetic worksheet', answerSeal='old', answerCheck={'status': 'review'})
DISTANCE = dict(type='essay', worksheetImport=True, points=2, title='Distance',
                prompt='How far did the cyclist travel?', referenceKey='200 m', sourcePage=3,
                sourceLabel='Synthetic worksheet')


def check_native(item, answers):
    # Feed the actual edited payload into the server normalization, verification,
    # standalone learner and teacher trial path, independent of the preview UI.
    result = subprocess.check_output([os.environ.get('PHP_BIN', 'php'),
        'tests/stemstudio_measurement_answer.php', '--item'], cwd=ROOT,
        input=json.dumps({'item': item, 'answers': answers}).encode(), timeout=20)
    normalized = json.loads(result)['questions'][0]
    assert not normalized['verified'] and not normalized['approved']
    assert normalized['referenceKey'] == item['referenceKey']
    return normalized


def run(browser, html, width):
    mobile = width == 320
    page = browser.new_page(viewport={'width': width, 'height': 820}, has_touch=mobile, service_workers='block')
    page.set_default_timeout(6000)
    errors, saves, trials = [], [], []
    initial = [TIME, DISTANCE, dict(DISTANCE, rubric='Award two points for a diagram.'),
               dict(DISTANCE, prompt='How far did the cyclist travel? Explain.'),
               dict(DISTANCE, approved=True), dict(DISTANCE, referenceKey='200 m because the graph rises.'),
               dict(TIME, diagram={'id':'missing-fixture','alt':'Missing worksheet figure'})]
    page.on('pageerror', lambda error: errors.append(str(error)))

    def serve(route):
        req = route.request
        url = urlsplit(req.url)
        assert url.hostname == 'studio.test'
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                return route.fulfill(json={'draft': {'document': saves[-1] if saves else
                    {'title': 'Graph questions', 'questions': initial}, 'revision': len(saves)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                    'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            body = req.post_data_json
            if action == 'autosave':
                assert body['revision'] == len(saves)
                saves.append(body['draft'])
                return route.fulfill(json={'revision': len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check': engine(item=body['item'], preview=True)})
            if action == 'trialItem':
                trials.append(body)
                return route.fulfill(json=engine(**body))
            errors.append('Unexpected action '+action)
            return route.abort()
        path = (ROOT/url.path.lstrip('/')).resolve()
        if path.is_relative_to(ROOT) and path.is_file():
            return route.fulfill(path=path)
        return route.abort()

    def activate(control):
        control.tap() if mobile else control.click()

    def figure_loaded():
        expect(dialog.get_by_alt_text(TIME['diagram']['alt'])).to_have_attribute('data-loaded', '1')

    def button(scope, text):
        return scope.get_by_role('button', name=text, exact=True)

    def saved():
        # The autosave is on a timer, so a busy machine needs longer than usual.
        expect(page.locator('#studio-sync')).to_have_text('Saved', timeout=15000)
        assert not errors, errors
        return saves[-1]['questions']

    page.route('**/*', serve)
    # The dialog clears its confirmation when the figure's load event arrives,
    # which can be after the picture already shows. Note when it has.
    page.add_init_script('''document.addEventListener('load', event => {
        if (event.target.tagName === 'IMG') event.target.dataset.loaded = '1';
    }, true)''')
    page.goto('https://studio.test/course/stemstudio.php')
    cards = page.locator('#studio-draft-questions > fieldset')
    open_time = button(cards.first, NAME)
    open_distance = button(cards.nth(1), NAME)
    undo = page.locator('#studio-undo-draft')
    dialog = page.get_by_role('dialog', name=NAME)
    confirm = dialog.get_by_role('checkbox')
    tolerance = dialog.get_by_label('Absolute tolerance in min')
    apply = button(dialog, 'Use measurement grading')
    keep = button(dialog, 'Keep written answer')
    approval = cards.first.get_by_role('checkbox', name='I checked the source, response type and answer')
    expect(button(cards, NAME)).to_have_count(3)
    activate(button(cards.last, NAME))
    expect(dialog.get_by_role('alert')).to_contain_text('missing worksheet figure')
    expect(confirm).to_be_disabled()
    expect(apply).to_be_disabled()
    activate(keep)
    expect(undo).to_be_disabled()
    assert not saves
    activate(open_time)
    expect(dialog.get_by_role('heading')).to_be_focused()
    expect(dialog.get_by_alt_text(TIME['diagram']['alt'])).to_be_visible()
    figure_loaded()
    expect(dialog).to_contain_text('Equivalent measurements are accepted')
    expect(dialog).to_contain_text('16 minutes')
    expect(dialog).to_contain_text('Check the printed scale')
    expect(apply).to_be_disabled()
    activate(button(dialog, 'Zoom in'))
    expect(dialog.get_by_role('region')).to_be_focused()
    activate(button(dialog, 'Fit figure'))
    assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
    tolerance.fill('-1')
    expect(confirm).to_be_disabled()
    expect(dialog.get_by_role('alert')).to_contain_text('nonnegative')
    tolerance.fill('999999.99999')
    expect(tolerance).to_have_value('999999.99999')
    expect(tolerance).to_have_attribute('aria-invalid', 'true')
    expect(confirm).to_be_disabled()
    tolerance.fill('0.25')
    activate(confirm)
    expect(apply).to_be_enabled()
    tolerance.fill('.5')
    expect(confirm).not_to_be_checked()
    expect(apply).to_be_disabled()
    expect(dialog.get_by_role('status')).to_contain_text('15.5 min through 16.5 min')
    activate(keep)
    expect(undo).to_be_disabled()
    assert not saves
    open_time.press('Enter')
    expect(tolerance).to_have_value('0')
    page.keyboard.press('Escape')
    expect(dialog).not_to_be_visible()
    expect(open_time).to_be_focused()
    open_time.press('Enter')
    figure_loaded()
    tolerance.fill('.5')
    confirm.press('Space')
    apply.press('Enter')
    expect(dialog).not_to_be_visible()
    expect(cards.first.locator('[data-tolerance]')).to_be_focused()
    result = saved()
    edited = result[0]
    assert edited['number'] == '16' and edited['units'] == 'min' and edited['tolerance'] == '0.5'
    assert edited['type'] == 'number' and edited['prompt'].startswith(TIME['prompt']+'\n')
    for key in ('diagram', 'sourceLabel', 'sourcePage', 'sourceWarning', 'referenceKey', 'title', 'points'):
        assert edited[key] == TIME[key]
    assert not any(edited.get(key) for key in ('approved', 'verified', 'answerVerified', 'verification',
                                               'sourceCheck', 'answerCheck', 'answerSeal'))
    assert result[1:] == initial[1:]
    expect(approval).not_to_be_checked()
    check_native(edited, {'16 minutes': 1, '16.5 min': 1, '930 s': 1, '990.01 s': 0, '16': 0, '16 m': 0})
    live = page.locator('#studio-live')
    field = live.locator('[data-trial-field=qn0]')
    for value, score in [('960 seconds', 3), ('16', 0), ('16.6 min', 0)]:
        field.fill(value)
        activate(button(live, 'Check trial score'))
        expect(live.locator('.studio-trial [role=status]')).to_contain_text(f'{score} of 3 points')
    assert len(saves) == 1 and len(trials) == 3 and not trials[-1]['item']['approved']
    activate(undo)
    expect(button(cards, NAME)).to_have_count(3)
    assert saved() == initial
    expect(undo).to_be_disabled()
    # An update through another control invalidates an open review.
    activate(open_time)
    figure_loaded()
    activate(confirm)
    reference = cards.first.locator('[data-review-field=referenceKey]')
    reference.evaluate("""el => {
        el.value='17 minutes';
        el.dispatchEvent(new Event('input',{bubbles:true}));
    }""")
    activate(apply)
    expect(dialog.get_by_role('alert')).to_contain_text('question changed')
    activate(keep)
    assert saved()[0]['type'] == 'essay' and saved()[0]['referenceKey'] == '17 minutes'
    activate(undo)
    assert saved() == initial
    # A teacher can supply or remove a complete key in the existing card.
    reference.fill('Several possible answers.')
    expect(open_time).not_to_be_visible()
    reference.fill('16 minutes')
    expect(open_time).to_be_visible()
    activate(open_distance)
    expect(dialog.locator('img')).to_have_count(0)
    expect(dialog.get_by_label('Absolute tolerance in m', exact=True)).to_have_value('0')
    activate(confirm)
    activate(apply)
    distance = saved()[1]
    assert distance['units'] == 'm' and distance['number'] == '200' and distance['tolerance'] == '0'
    normalized = check_native(distance, {'200 m': 1, '0.2 km': 1, '200': 0, '200.01 m': 0, '200 min': 0})
    saves[-1]['questions'][1] = normalized
    page.reload()
    expect(cards.nth(1).locator('[data-review-field=number]')).to_have_value('200')
    expect(open_distance).not_to_be_visible()
    approval = cards.nth(1).get_by_role('checkbox', name='I checked the source, response type and answer')
    expect(approval).not_to_be_checked()
    activate(approval)
    assert saved()[1]['approved']
    cards.nth(1).locator('[data-review-field=number]').fill('201')
    expect(approval).not_to_be_checked()
    assert not saved()[1]['approved'] and saved()[1]['referenceKey'] == '200 m'
    assert not errors, errors
    page.close()
    print(width, 'px worksheet measurement review, native trial, approval, Undo, stale guard and reload passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.getenv('BROWSER', 'chromium')).launch()
        template = page_html()
        for width in (320, 1180):
            run(browser, template, width)
        browser.close()
