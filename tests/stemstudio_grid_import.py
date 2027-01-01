"""Offline Figure Studio import through MyOpenSTEM, with real PHP draft checks.

PHP_BIN=php python3 tests/stemstudio_grid_import.py
Only authentication, HTTP transport and persistence use test doubles.
"""
import json
import os
import re
from subprocess import check_output
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html

SAMPLE = {'type':'figuregrid', 'points':1, 'title':'Adjust the outline', 'prompt':'Move two sides.',
          'grid':[3,7,8,13,13,3], 'solution':[3,8,8,13,13,3], 'partial':True, 'showMeasurements':True,
          'criteria':[{'measure':'area','weight':3,'tolerance':0},
                      {'measure':'perimeter','weight':1,'tolerance':0}]}


def check_draft(draft):
    php = """
    define('SIM_NAME','figuregrid');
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


def select_side(scope, index):
    scope.get_by_label('Choose a side').select_option(str(index-1))


def check_previews(live, preview, visible):
    # The two student boards must each own a separate, initially blank answer.
    for panel in (live, preview):
        expect(panel.locator('.fg-board')).to_have_count(1)
        expect(panel.locator('input[type=text]')).to_have_value('')
        expect(panel.locator('input[name]')).to_have_count(0)
        expect(panel.locator('.fg-board strong')).to_have_text(
            'Area 70 units² · Perimeter 40 units' if visible else '16 × 16 unit grid')
        expect(panel).not_to_contain_text('Grade area')
        expect(panel).not_to_contain_text('Model answer')
        expect(panel).not_to_contain_text('3, 8, 8, 13, 13, 3')
    select_side(live,2)
    live.get_by_role('button',name='Right →').press('ArrowRight')
    live_answer=live.locator('input[type=text]')
    other=preview.locator('input[type=text]')
    expect(live_answer).to_have_value('3,8,8,13,13,3')
    expect(other).to_have_value('')
    other.fill('3,6,8,13,13,3')
    expect(preview.get_by_role('img')).to_have_attribute('aria-label',re.compile('Side 2 from 6, 3'))
    expect(live_answer).to_have_value('3,8,8,13,13,3')
    expect(live.get_by_role('img')).to_have_attribute('aria-label',re.compile('Side 2 from 8, 3'))
    preview.get_by_role('button',name='Reset shape').click()
    expect(other).to_have_value('3,7,8,13,13,3')
    expect(live_answer).to_have_value('3,8,8,13,13,3')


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
        chooser.value.set_files({'name':'grid.activity.json','mimeType':'application/json',
                                 'buffer':json.dumps(activity).encode()})

    card = page.locator('#studio-draft-questions > fieldset')
    def button(name):
        return card.get_by_role('button', name=name, exact=True)

    def field(name):
        return card.get_by_label(name, exact=True)

    status = page.locator('#studio-sync')
    message = page.locator('#studio-message')
    live = page.locator('#studio-live')
    preview = page.locator('#studio-preview')
    publish = page.locator('#studio-publish')
    library = page.locator('#studio-save-library')
    metrics = card.locator('.fg-board strong')
    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php')
    activity = {**SAMPLE,'format':'figure-activity-4'}
    upload({**activity,'criteria':[SAMPLE['criteria'][0]]*2})
    expect(message).to_contain_text('Check the grid outlines')
    expect(card).to_have_count(0)
    assert not saves
    upload(activity)
    expect(metrics).to_have_text('Area 75 units² · Perimeter 40 units')
    expect(card).to_contain_text('Grade area 75 and perimeter 40. Starting shape earns 25%.')
    page.get_by_text('Save to a book library', exact=True).click()
    page.locator('#studio-library-form [name=book]').fill('Geometry')
    page.locator('#studio-library-form [name=chapter]').fill('Shapes')
    expect(status).to_have_text('Saved')
    assert saves[-1]['questions'] == [SAMPLE], saves
    page.reload()
    expect(metrics).to_have_text('Area 75 units² · Perimeter 40 units')
    page.locator('#studio-check').click()
    expect(page.locator('#studio-check-note')).to_contain_text('1 question checked.')
    expect(publish).to_be_enabled()
    expect(library).to_be_enabled()
    expect(live).to_contain_text('Move two sides.')
    page.locator('#studio-review-all').click()
    revision = len(saves)
    check_previews(live, preview, True)
    expect(metrics).to_contain_text('Area 75')

    # A student trial starts from the original, never the teacher's model.
    button('Try as a student').click()
    expect(metrics).to_contain_text('Area 70')
    expect(field('Grade area')).not_to_be_visible()
    expect(card.get_by_text('Grade area 75', exact=False)).not_to_be_visible()
    button('Check trial score').click()
    expect(card).to_contain_text('Move a side or choose Reset shape before checking.')
    button('Reset shape').click()
    button('Check trial score').click()
    expect(card).to_contain_text('Trial score 25%')
    select_side(card,2)
    if width < 500:
        button('Right →').tap()
    else:
        button('Right →').click()
    button('Check trial score').click()
    expect(card).to_contain_text('Trial score 100%')
    button('Reset shape').click()
    expect(metrics).to_contain_text('Area 70')
    button('Back to model answer').click()
    expect(metrics).to_contain_text('Area 75')
    expect(card.get_by_text('Grade area 75', exact=False)).to_be_visible()
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    expect(status).to_have_text('Saved')
    expect(publish).to_be_enabled()
    expect(page.locator('#studio-check-note')).to_contain_text('1 question checked.')
    assert len(saves)==revision

    # Selecting a side is harmless. Moving it edits the model, invalidating the check.
    select_side(card,2)
    expect(publish).to_be_enabled()
    if width < 500:
        button('Right →').press('ArrowRight')
    else:
        # Drag the teacher's second edge by a grid unit in the rendered SVG.
        board = card.locator('.fg-board svg')
        board.scroll_into_view_if_needed()
        x, y, unit = board.evaluate('''svg=>{
            const m=svg.getScreenCTM();
            const p=new DOMPoint(8,5.5).matrixTransform(m);
            return [p.x,p.y,m.a];
        }''')
        page.mouse.move(x,y)
        page.mouse.down()
        page.mouse.move(x+unit,y,steps=4)
        page.mouse.up()
    expect(metrics).to_contain_text('Area 80')
    expect(publish).to_be_disabled()
    expect(library).to_be_disabled()
    expect(preview).to_be_empty()
    area = field('Grade area')
    perimeter = field('Grade perimeter')
    partial = field('Award weighted partial credit')
    partial.uncheck()
    expect(field('area weight')).to_be_disabled()
    expect(card).to_contain_text('Starting shape earns 0%.')
    partial.check()
    perimeter.uncheck()
    expect(area).to_be_disabled()
    expect(partial).to_be_disabled()
    expect(field('perimeter tolerance')).to_be_disabled()
    expect(field('area weight')).to_be_disabled()
    perimeter.check()
    field('area weight').select_option('2')
    field('area tolerance').select_option('5')
    expect(card).to_contain_text('Grade area 80 ± 5 and perimeter 40. Starting shape earns 33.3%.')
    field('Show live area and perimeter to students').uncheck()
    field('Points').fill('4')
    page.locator('#studio-save-draft').click()
    expect(page.locator('#studio-check-note')).to_contain_text('1 question checked.')
    page.locator('#studio-review-all').click()
    expect(preview).to_contain_text('4 points')
    expected = {**SAMPLE, 'points':4, 'showMeasurements':False, 'solution':[3,9,8,13,13,3],
                'criteria':[{'measure':'area','weight':2,'tolerance':5},SAMPLE['criteria'][1]]}
    assert saves[-1]['questions']==[expected], saves[-1]
    assert calls.count('saveDraft')==1
    check_previews(live, preview, False)
    expect(status).to_have_text('Saved')
    expect(publish).to_be_enabled()
    page.reload()
    expect(metrics).to_contain_text('Area 80')
    expect(field('Points')).to_have_value('4')
    expect(field('area tolerance')).to_have_value('5')
    expect(field('area weight')).to_have_value('2')
    expect(field('Show live area and perimeter to students')).not_to_be_checked()
    button('Try as a student').click()
    expect(metrics).to_have_text('16 × 16 unit grid')
    expect(card.get_by_text('Grade area 80', exact=False)).not_to_be_visible()
    button('Check trial score').click()
    expect(card).to_contain_text('Move a side or choose Reset shape before checking.')
    button('Reset shape').click()
    button('Check trial score').click()
    expect(card).to_contain_text('Trial score 33.3%')
    select_side(card,2)
    if width < 500:
        button('Right →').tap()
    else:
        button('Right →').click()
    button('Check trial score').click()
    expect(card).to_contain_text('Trial score 100%')
    button('Back to model answer').click()
    expect(metrics).to_contain_text('Area 80')
    # Changing the model is an undoable edit. A rehearsal cannot become history.
    select_side(card, 2)
    button('← Left').click()
    expect(metrics).to_contain_text('Area 75')
    page.locator('#studio-undo-draft').click()
    expect(metrics).to_contain_text('Area 80')
    expect(field('area tolerance')).to_have_value('5')
    expect(status).to_have_text('Saved')
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    assert saves[-1]['questions']==[expected], saves[-1]
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as p:
        browser = getattr(p, os.environ.get('BROWSER', 'chromium')).launch()
        html = page_html()
        for width in (320,1180):
            exercise(browser, width, html)
        browser.close()
    print('Grid import, model editing, weighted scoring, PHP previews, trial isolation and reload passed.')
