"""Offline Figure Studio import through MyOpenSTEM, with real PHP draft checks.

PHP_BIN=php python3 tests/stemstudio_points_import.py
Only authentication, HTTP transport and persistence use test doubles.
"""
import json
import os
from subprocess import check_output
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html

SAMPLE = {'type':'figurepoints','points':1,'title':'Plot a route','prompt':'Plot both landmarks from the map.',
          'labels':'XZ','min':-6,'max':6,'targets':[[-3,2,3],[4,-5,1]],'scoring':'axis'}


def check_draft(draft):
    php = """
    define('SIM_NAME','figurepoints');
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


def place(panel, letter, x, y):
    panel.get_by_label('x for '+letter,exact=True).select_option(str(x))
    panel.get_by_label('y for '+letter,exact=True).select_option(str(y))
    panel.get_by_role('button',name='Place '+letter,exact=True).click()


def check_previews(live, preview):
    for panel in (live, preview):
        expect(panel.locator('.fp-board')).to_have_count(1)
        expect(panel.locator('input[type=text]')).to_have_value('')
        expect(panel.locator('input[name]')).to_have_count(0)
        expect(panel).to_contain_text('0 of 2 placed')
        expect(panel).not_to_contain_text('Model answer')
        expect(panel).not_to_contain_text('X (-3, 2)')
        expect(panel).not_to_contain_text('Z (4, -5)')
        expect(panel.locator('.pt-settings')).to_have_count(0)
    answer = live.locator('input[type=text]')
    other = preview.locator('input[type=text]')
    place(live, 'X', -3, 2)
    expect(answer).to_have_value('-3,2;-')
    expect(other).to_have_value('')
    other.fill('1,1;0,-1')
    expect(preview).to_contain_text('Z (0, -1)')
    expect(live).to_contain_text('1 of 2 placed')
    live.get_by_role('button',name='Undo move').click()
    expect(answer).to_have_value('')
    expect(other).to_have_value('1,1;0,-1')


def exercise(browser, width, html, template=False, graph=False):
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
            if asset.is_relative_to(ROOT) and asset.suffix in ('.js','.css','.json','.png') and asset.is_file():
                return route.fulfill(path=asset)
            if url.path == '/favicon.ico':
                return route.fulfill(status=204)
        errors.append(route.request.url)
        return route.abort()

    def activity_file(activity):
        return {'name':'points.activity.json','mimeType':'application/json',
                'buffer':json.dumps(activity).encode()}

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
    board = card.locator('.fp-board')
    undo = page.locator('#studio-undo-draft')
    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php')
    page.wait_for_function("""() => document.querySelector('#studio-activity').onclick &&
        !document.querySelector('.studio-panel[aria-busy=true]')""")
    if graph:
        graph_exercise(page, card, saves, errors, calls, activity_file, template)
        page.close()
        return
    if template:
        page.locator('#studio-browse').click()
        title = 'Plot labelled points'
        page.get_by_label('Search topics and objectives').fill(title)
        page.locator('#studio-results button').filter(has_text=title).click()
        expect(board).to_contain_text('3 of 3 placed')
        place(card, 'A', 2, 3)
        expect(field('Prompt')).to_have_value('Plot A (2, 3), B (2, 5), C (4, 4).')
        expect(status).to_have_text('Saved')
        question, = saves[-1]['questions']
        assert question['type']=='figurepoints' and question['targets'][0][:2]==[2,3]
        page.locator('#studio-check').click()
        expect(preview).to_contain_text('1 auto-scored parts checked')
        expect(preview).to_contain_text('0 of 3 placed')
        expect(publish).to_be_enabled()
        assert not errors, errors
        page.close()
        return

    activity = {**SAMPLE,'format':'figure-activity-5'}
    # Firefox can deliver both clicks on a rapid retry without opening the
    # second chooser. Exercise rejection on the actual input, then open the
    # chooser via the public button for the successful import.
    file_input = page.locator('#studio-activity-file')
    file_input.set_input_files(activity_file({**activity,'targets':[[-3,2,0],[4,-5,1]]}))
    expect(message).to_contain_text('Check each point')
    expect(file_input).to_have_value('')
    expect(page.locator('.studio-panel[aria-busy=true]')).to_have_count(0)
    expect(card).to_have_count(0)
    assert not saves
    with page.expect_file_chooser() as chooser:
        page.get_by_role('button',name='Import figure activity').click()
    chooser.value.set_files(activity_file(activity))
    expect(board).to_contain_text('X (-3, 2)')
    expect(card).to_contain_text('Z (4, -5) · 25%')
    page.get_by_text('Save to a book library',exact=True).click()
    page.locator('#studio-library-form [name=book]').fill('Algebra')
    page.locator('#studio-library-form [name=chapter]').fill('Coordinates')
    expect(status).to_have_text('Saved')
    assert saves[-1]['questions'] == [SAMPLE], saves
    page.reload()
    expect(board).to_contain_text('2 of 2 placed')
    page.locator('#studio-check').click()
    expect(preview).to_contain_text('1 auto-scored parts checked')
    expect(publish).to_be_enabled()
    expect(library).to_be_enabled()
    expect(live).to_contain_text(SAMPLE['prompt'])
    revision = len(saves)
    check_previews(live, preview)

    def trial(score):
        button('Try as a student').click()
        expect(board).to_contain_text('0 of 2 placed')
        expect(field('Weight for X')).not_to_be_visible()
        expect(card.locator('.pt-settings')).not_to_be_visible()
        place(card, 'X', -3, 2)
        place(card, 'Z', 0, -5)
        button('Check trial score').click()
        expect(card).to_contain_text('Trial score '+score+'%')
        place(card, 'Z', 4, -5)
        button('Check trial score').click()
        expect(card).to_contain_text('Trial score 100%')
        button('Back to model answer').click()
        expect(board).to_contain_text('Z (4, -5)')

    trial('87.5')
    expect(undo).to_be_disabled()
    expect(status).to_have_text('Saved')
    expect(publish).to_be_enabled()
    expect(preview).to_contain_text('1 auto-scored parts checked')
    assert len(saves) == revision
    field('Grid maximum').select_option('3')
    expect(field('Grid maximum')).to_have_value('6')
    expect(card).to_contain_text('Grid unchanged.')
    expect(publish).to_be_enabled()

    # Half of Z's weight is one coordinate. At 1:100, that small deduction
    # can disappear in the course total. Both controls must update the warning.
    rounding = card.locator('.pt-settings .pt-warning[role=status]')
    expect(field('Scoring')).to_have_value('axis')
    expect(rounding).to_be_empty()
    field('Weight for X').select_option('100')
    expect(rounding).to_contain_text('round to full credit')
    expect(rounding).to_contain_text('Use at least 21 points')
    field('Points').fill('21')
    expect(rounding).to_be_empty()
    field('Points').fill('1')
    expect(rounding).to_contain_text('round to full credit')
    field('Weight for X').select_option('3')
    expect(rounding).to_be_empty()

    # The same partially correct response earns different scores under each policy.
    field('Scoring').select_option('all')
    expect(field('Weight for X')).to_be_disabled()
    expect(publish).to_be_disabled()
    expect(library).to_be_disabled()
    expect(preview).to_be_empty()
    trial('0')
    field('Scoring').select_option('point')
    field('Weight for X').select_option('4')
    expect(card).to_contain_text('X (-3, 2) · 80%')
    trial('80')
    field('Points').fill('4')
    page.locator('#studio-save-draft').click()
    expect(message).to_have_text('Checked draft saved.')
    expect(preview).to_contain_text('4 points')
    expected = {**SAMPLE,'points':4,'targets':[[-3,2,4],[4,-5,1]],'scoring':'point'}
    assert saves[-1]['questions'] == [expected], saves[-1]
    assert calls.count('saveDraft') == 1
    check_previews(live, preview)
    expect(publish).to_be_enabled()
    page.reload()
    expect(field('Points')).to_have_value('4')
    expect(field('Weight for X')).to_have_value('4')
    expect(field('Scoring')).to_have_value('point')
    trial('80')
    # A teacher edit must be undoable. Neither the trial nor a preview enters history.
    plot = board.locator('svg')
    plot.press('ArrowRight')
    plot.press('Enter')
    expect(card).to_contain_text('X (-2, 2) · 80%')
    expect(field('Prompt')).to_have_value(SAMPLE['prompt'])
    undo.click()
    expect(board).to_contain_text('X (-3, 2)')
    expect(status).to_have_text('Saved')
    assert saves[-1]['questions'] == [expected], saves[-1]
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    assert not errors, errors
    page.close()


def graph_exercise(page, card, saves, errors, calls, activity_file, template):
    status = page.locator('#studio-sync')
    live = page.locator('#studio-live')
    board = card.locator('.fp-board')
    checked = page.locator('#studio-preview')
    run_check = page.locator('#studio-check')
    undo = page.locator('#studio-undo-draft')
    def field(name):
        return card.get_by_label(name,exact=True)
    def button(name):
        return card.get_by_role('button',name=name,exact=True)
    if template:
        page.locator('#studio-browse').click()
        title = 'Line graph of plant growth'
        page.get_by_label('Search topics and objectives').fill(title)
        page.locator('#studio-results button').filter(has_text=title).click()
        expect(board).to_contain_text('4 of 4 placed')
        expect(card).to_contain_text('3 graded · 1 given')
        expect(live.locator('.fp-graph')).to_contain_text('0 of 3 placed')
        expect(live.locator('.fp-graph')).not_to_contain_text('B (1, 6)')
        expect(status).to_have_text('Saved')
        original = saves[-1]['questions'][0]
        field('C grade').select_option('both')
        field('C shares').select_option('2')
        field('Scoring').select_option('axis')
        expect(status).to_have_text('Saved')
        revision = len(saves)
        button('Try as a student').click()
        expect(board).to_contain_text('0 of 3 placed')
        expect(field('x for B')).to_be_disabled()
        field('y for B').select_option('6')
        button('Place B').click()
        place(card, 'C', 2, 9)
        expect(card).to_contain_text('Trial score 50%')
        expect(card).to_contain_text('C half credit')
        button('Back to model').click()
        expect(board).to_contain_text('C (2, 8)')
        assert len(saves)==revision
        assert original['graph']['locks'][2]==[2,None]
        page.reload()
        expect(field('C shares')).to_have_value('2')
        expect(field('C grade')).to_have_value('both')
        run_check.click()
        expect(checked.locator('.fp-graph')).to_contain_text('0 of 3 placed')
        assert not errors,errors
        return
    sample = dict(type='figurepoints',title='Descent',prompt='Use the data table to complete the path.',
                  points=1,labels='LMN',scoring='point',targets=[[-2,2,1],[0,1,4],[2,.5,1]],
                  graph=dict(x=dict(label='Time (s)',min=-2,max=2,step=1,divisions=2),
                             y=dict(label='Height (m)',min=0,max=2,step=.5,divisions=2),
                             locks=[[-2,2],[0,None],[None,.5]]))
    activity={**sample,'format':'figure-activity-6'}
    file=page.locator('#studio-activity-file')
    file.set_input_files(activity_file({**activity,'graph':{**sample['graph'],'key':'private'}}))
    expect(page.locator('#studio-message')).to_contain_text('Check the graph scales')
    expect(card).to_have_count(0)
    expect(page.locator('.studio-panel[aria-busy=true]')).to_have_count(0)
    file.set_input_files(activity_file(activity))
    expect(board).to_contain_text('N (2, 0.5)')
    expect(status).to_have_text('Saved')
    assert saves[-1]['questions']==[sample], saves[-1]
    run_check.click()
    expect(checked.locator('.fp-graph')).to_contain_text('0 of 2 placed')
    expect(live.locator('.fp-graph')).to_contain_text('0 of 2 placed')
    expect(checked).not_to_contain_text('N (2, 0.5)')
    expect(page.locator('#studio-publish')).to_be_enabled()
    # Public givens and editable model coordinates must change together.
    field('L Y').select_option('1.75')
    expect(page.locator('#studio-publish')).to_be_disabled()
    expect(status).to_have_text('Saved')
    saved=saves[-1]['questions'][0]
    assert saved['graph']['locks'][0]==saved['targets'][0][:2]==[-2,1.75]
    expect(live.locator('.fp-graph')).to_contain_text('L (-2, 1.75)')
    undo.click()
    expect(field('L Y')).to_have_value('2')
    expect(status).to_have_text('Saved')
    # A pending scale must not be ignored on check or clobbered by a redraw.
    card.get_by_text('Edit scales and units',exact=True).click()
    before=calls.count('check')
    field('Y maximum').fill('1')
    expect(status).to_contain_text('Unsaved graph scales')
    run_check.click()
    expect(page.locator('#studio-message')).to_contain_text('Apply or discard')
    assert calls.count('check')==before
    button('Apply scales').click()
    expect(card).to_contain_text('falls off the new grid')
    field('Y maximum').fill('3')
    field('Y label and units').fill('Altitude (m)')
    button('Apply scales').click()
    expect(status).to_have_text('Saved')
    new=saves[-1]['questions'][0]
    assert new['graph']['y']['max']==3 and new['targets']==sample['targets']
    button('Add point').click()
    expect(board).to_contain_text('4 of 4 placed')
    button('Remove A').click()
    expect(board).to_contain_text('3 of 3 placed')
    field('M grade').select_option('given')
    # The option itself is disabled. Its select must remain usable for other
    # scoring modes, even on engines whose accessibility probe uses the select.
    expect(field('N grade').locator('option[value=given]')).to_have_js_property('disabled', True)
    field('N grade').evaluate("""el=>{el.value='given'; el.dispatchEvent(new Event('change',{bubbles:true}));}""")
    expect(field('N grade')).to_have_value('x')
    expect(button('Remove N')).to_be_disabled()
    field('M grade').select_option('y')
    expect(status).to_have_text('Saved')
    page.reload()
    expect(field('N grade')).to_have_value('x')
    run_check.click()
    expect(checked.locator('.fp-graph')).to_contain_text('Altitude (m)')
    expect(checked.locator('.fp-graph')).not_to_contain_text('M (0, 1)')
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    assert not errors,errors


if __name__ == '__main__':
    with sync_playwright() as api:
        browser = getattr(api,os.environ.get('BROWSER','chromium')).launch()
        html = page_html()
        for width in (320,1180):
            exercise(browser,width,html,template=True)
            exercise(browser,width,html)
            exercise(browser,width,html,template=True,graph=True)
            exercise(browser,width,html,graph=True)
        browser.close()
    print('Point and graph import, templates, weighting, scales, PHP previews, trial isolation, undo and reload passed.')
