"""Offline Figure Studio import through MyOpenSTEM, with real PHP draft checks.

PHP_BIN=php python3 tests/stemstudio_triangle_import.py
Only authentication, HTTP transport and persistence use test doubles.
"""
import json
import os
from subprocess import check_output
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html
from stemstudio_triangle_editor import SAMPLE


def check_draft(draft):
    php = """
    define('SIM_NAME','figuretriangle');
    require 'tests/sim_engine.php';
    require_once 'includes/stemstudio.php';
    require_once 'includes/stemstudioauthor.php';
    $draft=stemStudioNormalizeDraft(json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR));
    echo json_encode(['document'=>$draft,'checks'=>stemStudioCheckDraft($DBH,$draft,true)],JSON_THROW_ON_ERROR);
    """
    result = json.loads(check_output([os.environ.get('PHP_BIN','php'), '-r', php],
                                    cwd=ROOT, input=json.dumps(draft).encode()))
    check, = result['checks']
    assert check.get('scoredParts') == 1 and check['seeds'] == [7,99,4242], check
    return result


def check_previews(live, preview, show_measurements):
    # Both renderings of qn0 are present at once. Each must update its own
    # answer field without touching the other rendering or the author's key.
    for panel in (live, preview):
        expect(panel.locator('.ft-construction')).to_have_count(1)
        expect(panel.get_by_label('Point B coordinates, offset then height')).to_have_value('')
        expect(panel.locator('input[name]')).to_have_count(0)
        metrics = panel.locator('.ft-metrics')
        expect(metrics).to_contain_text('Base AC 10')
        if show_measurements:
            expect(metrics).to_contain_text('Area 35')
        else:
            expect(metrics).not_to_contain_text('Area')
            expect(metrics).not_to_contain_text('Perimeter')
        expect(panel).not_to_contain_text('Target')
    live_answer = live.locator('input[type=text]')
    preview_answer = preview.locator('input[type=text]')
    live.get_by_role('button', name='Snap to whole units').click()
    live.get_by_role('button', name='Move point B').press('ArrowUp')
    expect(preview.get_by_role('button', name='Snap to whole units')).to_have_attribute('aria-pressed','false')
    expect(live_answer).to_have_value('5,8')
    expect(preview_answer).to_have_value('')
    preview_answer.fill('4.25,9')
    expect(preview.get_by_role('slider', name='Horizontal position')).to_have_value('4.25')
    expect(preview.get_by_role('slider', name='Height')).to_have_value('9')
    expect(live.get_by_role('slider', name='Height')).to_have_value('8')
    expect(live_answer).to_have_value('5,8')


def exercise(browser, width, html):
    page = browser.new_page(viewport={'width':width,'height':820}, has_touch=width<500)
    page.set_default_timeout(5000)
    errors, saves, calls = [], [], []
    page.on('pageerror', lambda error: errors.append(str(error)))

    def respond(route):
        url = urlsplit(route.request.url)
        if url.netloc == 'studio.test':
            if url.path == '/course/stemstudio.php':
                return route.fulfill(content_type='text/html', body=html)
            if url.path == '/course/stemstudio-api.php':
                action = parse_qs(url.query)['action'][0]
                calls.append(action)
                if action == 'load':
                    return route.fulfill(json={'draft':{'document':saves[-1] if saves else None,'revision':len(saves)},
                        'worksheet':{'document':None,'revision':0},'courseBooks':[], 'coursePdfs':[],
                        'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                        'hints':'none','rubric':'','hintNotes':''}}})
                payload = route.request.post_data_json
                if action == 'previewItem':
                    result = check_draft({'questions':[{**payload['item'],'approved':True}]})
                    return route.fulfill(json={'check':result['checks'][0]})
                if action in ('autosave','saveDraft'):
                    assert payload['revision'] == len(saves)
                if action == 'autosave':
                    saves.append(payload['draft'])
                    return route.fulfill(json={'revision':len(saves)})
                if action in ('check','saveDraft'):
                    result = check_draft(payload['draft'])
                    if action == 'saveDraft':
                        saves.append(result['document'])
                        result['saved'] = {'document':saves[-1],'revision':len(saves)}
                    return route.fulfill(json=result)
            asset = (ROOT / url.path.lstrip('/')).resolve()
            if asset.is_relative_to(ROOT) and asset.suffix in ('.js','.css') and asset.is_file():
                return route.fulfill(path=asset)
            if url.path == '/favicon.ico':
                return route.fulfill(status=204)
        errors.append(route.request.url)
        return route.abort()

    def upload(activity):
        with page.expect_file_chooser() as chooser:
            page.get_by_role('button',name='Import figure activity').click()
        chooser.value.set_files({'name':'triangle.activity.json','mimeType':'application/json',
                                 'buffer':json.dumps(activity).encode()})

    card = page.locator('#studio-draft-questions > fieldset')
    editor = card.locator('.studio-triangle-editor')
    def button(name):
        return editor.get_by_role('button', name=name, exact=True)

    def field(name):
        return card.get_by_label(name, exact=True)

    status = page.locator('#studio-sync')
    def would_warn_on_leave():
        return page.evaluate("""() => !window.dispatchEvent(new Event('beforeunload', {cancelable:true}))""")
    message = page.locator('#studio-message')
    live = page.locator('#studio-live')
    preview = page.locator('#studio-preview')
    publish = page.locator('#studio-publish')
    library = page.locator('#studio-save-library')
    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php')
    activity = {**SAMPLE,'format':'figure-activity-3'}
    upload({**activity,'criteria':[SAMPLE['criteria'][0]]*2})
    expect(message).to_contain_text('Check the starting triangle')
    expect(editor).to_have_count(0)
    assert not saves
    upload(activity)
    expect(editor).to_have_count(1)
    page.get_by_text('Save to a book library', exact=True).click()
    page.locator('#studio-library-form [name=book]').fill('Geometry')
    page.locator('#studio-library-form [name=chapter]').fill('Shapes')
    expect(status).to_have_text('Saved')
    assert saves[-1]['questions'] == [SAMPLE], saves
    page.reload()
    expect(field('B height')).to_have_value('7')
    page.locator('#studio-check').click()
    preview.get_by_text('Review the checked question', exact=True).click()
    expect(preview.locator('.ft-construction')).to_have_count(1)
    expect(publish).to_be_enabled()
    expect(library).to_be_enabled()
    expect(live).to_contain_text('Move B.')
    reviewed = calls.copy()
    check_previews(live, preview, True)
    expect(field('B height')).to_have_value('7')

    # Rehearsal must leave the checked, saved state and undo stack untouched.
    button('Try as student').click()
    field('B height').fill('4')
    button('Check answer').click()
    expect(editor).to_contain_text('Practice score · 75%')
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    expect(status).to_have_text('Saved')
    expect(publish).to_be_enabled()
    expect(preview.locator('.ft-construction')).to_have_count(1)
    button('Model answer').click()
    expect(field('B horizontal position')).to_have_value('3')

    # Invalid text has not been written into the model. Submitting must not use
    # the last valid value behind the teacher's back, even after a good check.
    invalid = field('Area tolerance')
    invalid.fill('-1')
    expect(invalid).to_have_attribute('aria-invalid','true')
    expect(editor.locator('.tri-error')).to_be_visible()
    expect(live).to_contain_text('Correct the highlighted triangle setting')
    assert would_warn_on_leave()
    for action in ['check','save-draft','publish','save-library']:
        if action == 'save-library':
            page.get_by_text('Save to a book library', exact=True).click()
        page.locator('#studio-'+action).click()
        expect(invalid).to_be_focused()
        expect(editor.locator('.tri-error')).to_be_visible()
    assert [action for action in calls[len(reviewed):] if action != 'previewItem'] == [], calls
    invalid.fill('1.25')
    expect(message).to_be_empty()
    expect(publish).to_be_disabled()
    expect(library).to_be_disabled()
    expect(preview).to_be_empty()
    field('Area shares').fill('2')
    field('B horizontal position').fill('2.5')
    field('B height').fill('6')
    field('Show area and perimeter to students').uncheck()
    field('Points').fill('4')
    page.locator('#studio-save-draft').click()
    preview.get_by_text('Review the checked question', exact=True).click()
    expect(preview).to_contain_text('4 points')
    expected = {**SAMPLE,'points':4,'showMeasurements':False,'solution':{'offset':2.5,'height':6},
                'criteria':[{'measure':'area','weight':2,'tolerance':1.25},SAMPLE['criteria'][1]]}
    assert saves[-1]['questions'] == [expected], saves[-1]
    assert calls.count('saveDraft') == 1
    check_previews(live, preview, False)
    expect(status).to_have_text('Saved')
    expect(publish).to_be_enabled()
    page.reload()
    expect(editor).to_have_count(1)
    expect(field('Points')).to_have_value('4')
    expect(field('B height')).to_have_value('7')
    expect(field('Area tolerance')).to_have_value('1.25')
    expect(field('Area shares')).to_have_value('2')
    expect(field('Show area and perimeter to students')).not_to_be_checked()
    button('Model answer').click()
    expect(field('B horizontal position')).to_have_value('2.5')
    expect(field('B height')).to_have_value('6')
    button('Try as student').click()
    expect(editor.locator('.ft-metrics')).not_to_contain_text('Area')
    field('B height').fill('6.25')
    button('Check answer').click()
    expect(editor).to_contain_text('Practice score · 66.67%')
    expect(status).to_have_text('Saved')
    field('B height').fill('300')
    expect(status).to_have_text('Saved')
    assert not would_warn_on_leave()
    button('Reset attempt').click()
    button('Starting drawing').click()

    # Changing a different question should still save its valid changes, but
    # must not mark an invalid grade setting saved or throw away its text.
    card.get_by_role('button', name='Duplicate').click()
    expect(card).to_have_count(2)
    first = card.first
    second = card.last
    first.get_by_role('button', name='Model answer').click()
    first.get_by_label('Area shares').fill('123')
    # Their valid draft data is still identical. The in-progress field and
    # student preview must follow the original when swapping the two copies.
    first.get_by_role('button', name='Move down').click()
    expect(second.locator('.tri-error')).to_be_visible()
    expect(second.get_by_label('Area shares')).to_have_value('123')
    second.get_by_role('button', name='Move up').click()
    expect(first.locator('.tri-error')).to_be_visible()
    with page.expect_response(lambda response: 'action=autosave' in response.url):
        second.get_by_label('Title', exact=True).fill('Second triangle')
    expect(live).to_contain_text('Student view · Question 2')
    expect(live).to_contain_text('Move B.')
    expect(first.locator('.tri-error')).to_be_visible()
    assert saves[-1]['questions'][1]['title'] == 'Second triangle'
    assert saves[-1]['questions'][0]['criteria'] == expected['criteria']
    assert would_warn_on_leave()
    for action in (page.locator('#studio-undo-draft'), first.get_by_role('button',name='Duplicate'),
                   first.get_by_role('button',name='Remove question')):
        action.click()
        expect(first.get_by_label('Area shares')).to_be_focused()
        expect(first.get_by_label('Area shares')).to_have_value('123')
    first.get_by_role('button', name='Move down').click()
    expect(second.get_by_label('Area shares')).to_have_value('123')
    expect(second.get_by_role('button', name='Model answer')).to_have_attribute('aria-pressed','true')
    expect(second.locator('.tri-error')).to_be_visible()
    expect(live).to_contain_text('Student view · Question 2')
    expect(live).to_contain_text('Correct the highlighted triangle setting')
    second.get_by_label('Area tolerance').fill('-1')
    second.get_by_role('button',name='Restore previous value').click()
    expect(second.get_by_label('Area tolerance')).to_have_value('1.25')
    expect(second.locator('.tri-error')).to_be_visible()
    second.get_by_label('Area shares').press('Escape')
    expect(second.get_by_label('Area shares')).to_have_value('2')
    expect(status).to_have_text('Saved')
    assert not would_warn_on_leave()
    assert saves[-1]['questions'][0]['title'] == 'Second triangle'
    assert saves[-1]['questions'][1]['criteria'] == expected['criteria']
    page.locator('#studio-undo-draft').click()
    expect(second.get_by_label('Title', exact=True)).to_have_value('Second triangle')
    expect(live).to_contain_text('Student view · Question 1')
    page.locator('#studio-redo-draft').click()
    expect(first.get_by_label('Title', exact=True)).to_have_value('Second triangle')
    expect(live).to_contain_text('Student view · Question 2')
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as p:
        browser = getattr(p, os.environ.get('BROWSER', 'chromium')).launch()
        html = page_html()
        for width in (320,1180):
            exercise(browser, width, html)
        browser.close()
    print('Triangle import, engine check, preview isolation, pending edits, undo/redo and reload passed.')
