"""Exercise interactive starters, filters and saved drafts without an account."""
import json
import os
from subprocess import check_output
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html


def check(questions, *, student=False):
    php = """
    define('SIM_NAME','figuretriangle');
    require 'tests/sim_engine.php';
    require_once 'assessment/libs/plantcell.php';
    require_once 'assessment/libs/figuregrid.php';
    require_once 'assessment/libs/figurepoints.php';
    require_once 'assessment/libs/figuretarget.php';
    require_once 'includes/stemstudio.php';
    require_once 'includes/stemstudioauthor.php';
    $draft=stemStudioNormalizeDraft(['questions'=>json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR)]);
    $checks=stemStudioCheckDraft($DBH,$draft,true);
    if ($argv[1]==='student') {
        // Preview uses print formatting. In the live question, for instance,
        // a table choice appears as a select rather than a group of radios.
        foreach ($draft['questions'] as $i=>$item) {
            $engine=stemStudioStandalone($DBH,stemStudioCompileQuestion($item,true),7,true);
            $render=$engine->displayQuestion(0,['printformat'=>false,'hideans'=>true,'includeans'=>false,
                'showallparts'=>true,'showhints'=>0]);
            if (!empty($render['errors']) || isset($render['jsparams']['ans'])) throw new RuntimeException($item['title']);
            $checks[$i]['html']=$render['html'];
        }
    }
    echo json_encode($checks,JSON_THROW_ON_ERROR);
    """
    data = json.loads(check_output([os.environ.get('PHP_BIN','php'), '-r', php, 'student' if student else 'preview'],
                                   cwd=ROOT, input=json.dumps(questions).encode()))
    assert len(data) == len(questions)
    for q, c in zip(questions, data):
        assert 'error' not in c, c
        if q['type'] in {'figuretriangle','plantcell','figuregrid','figuretarget'}:
            assert c['scoredParts'] == 1, c
    return data


def trial(body):
    php = """
    define('SIM_NAME','figuregrid');
    require 'tests/sim_engine.php';
    require 'includes/stemstudiotrial.php';
    $body=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
    echo json_encode(stemStudioTrial($DBH,$body['item'],$body['responses'],true),JSON_THROW_ON_ERROR);
    """
    return json.loads(check_output([os.environ.get('PHP_BIN','php'), '-r', php],
                                   cwd=ROOT, input=json.dumps(body).encode()))


def exercise(browser, width, html):
    page = browser.new_page(viewport={'width':width,'height':850}, has_touch=width<500)
    page.set_default_timeout(6500)
    errors, saves = [], []
    page.on('pageerror', lambda exc: errors.append(str(exc)))

    def route_local(route):
        req = route.request
        url = urlsplit(req.url)
        if url.netloc != 'studio.test':
            errors.append(url.netloc)
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else None,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[], 'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            body = req.post_data_json
            if action == 'autosave':
                saves.append(body['draft'])
                return route.fulfill(json={'revision':len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check':check([body['item']])[0]})
            if action == 'trialItem':
                return route.fulfill(json=trial(body))
            if action == 'check':
                return route.fulfill(json={'checks':check(body['draft']['questions'])})
            errors.append(action)
            return route.abort()
        if url.path == '/favicon.ico':
            return route.fulfill(status=204)
        path = (ROOT / url.path.lstrip('/')).resolve()
        if path.is_relative_to(ROOT) and path.is_file() and path.suffix in ['.js','.json','.png','.css']:
            return route.fulfill(path=path)
        errors.append(url.path)
        return route.abort()

    page.route('**/*', route_local)
    page.goto('https://studio.test/course/stemstudio.php')
    cards = page.locator('#studio-draft-questions > fieldset')
    for index, title in enumerate(['Interactive triangle area','Interactive 3D plant cell']):
        page.locator('#studio-browse').click()
        page.get_by_label('Search topics and objectives').fill(title)
        page.locator('#studio-results button').filter(has_text=title).click()
        expect(cards).to_have_count(index+1)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert [q['type'] for q in saves[-1]['questions']] == ['figuretriangle','plantcell']
    assert [q['points'] for q in saves[-1]['questions']] == [4,2]
    page.locator('#studio-check').click()
    preview = page.locator('#studio-preview')
    expect(preview.locator('.ft-apex')).to_have_count(1)
    expect(preview.locator('.ft-metrics')).not_to_contain_text('Area')
    expect(preview.locator('canvas')).to_be_visible()
    before = len(saves)
    preview.locator('.ft-apex').press('Shift+ArrowDown')
    preview.get_by_role('button',name='Zoom in').click()
    expect(preview.locator('input[type=text]').first).to_have_value('5,6')
    expect(preview.locator('input[type=text]').last).to_have_value('')
    expect(page.locator('#studio-publish')).to_be_enabled()
    assert len(saves) == before and not errors, errors

    def add_template(subject, topic, query, title):
        page.locator('#studio-browse').click()
        picker=page.locator('#studio-filter')
        picker.get_by_role('combobox',name='Subject').select_option(label=subject)
        picker.get_by_role('combobox',name='Topic').select_option(label=topic)
        picker.get_by_label('Search topics and objectives').fill(query)
        page.locator('#studio-results button').filter(has_text=title).click()
        expect(page.locator('#studio-sync')).to_have_text('Saved')

    add_template('Geometry / IM2','Transversals','answer on figure','Angles on parallel lines')
    add_template('Chemistry','Ions','table','Symbols and ion charges')
    add_template('Middle school math','Area and perimeter','interactive','Design a garden bed')
    add_template('Measurement','Graduated cylinders','location','Read the liquid level')
    expect(cards).to_have_count(6)
    angles=cards.nth(2)
    expect(angles.get_by_label('Correct number',exact=True)).to_have_count(4)
    edit=cards.nth(3).get_by_label('Answer, row 1, column 4',exact=True)
    expect(edit).to_have_value('Mg2+')
    edit.fill('Mg²⁺')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    # The same template must still start from its original key.
    add_template('Chemistry','Ions','table','Symbols and ion charges')
    expect(cards.nth(6).get_by_label('Answer, row 1, column 4',exact=True)).to_have_value('Mg2+')
    add_template('Physics','Circuits','answer on figure','Voltage drops in series')
    add_template('Algebra 1 / IM1','Function notation','Integrated Math 1','The missing input and output')
    add_template('Physics','Momentum and impulse','tables','Impulse during a bounce')
    add_template('Geometry / IM2','Similarity','IM2 tables','Scale copies of a triangle')
    add_template('Chemistry','Density','answers on a figure','Density by water displacement')
    add_template('Biology','Line graph of plant growth','interactive','Line graph of plant growth')
    add_template('Algebra 1 / IM1','Patterns','Algebra I tables','Add or multiply?')
    add_template('Chemistry','Acids and bases','answers on a figure','Read a titration curve')
    add_template('Physics','Circuits','tables','Three parallel branches')
    add_template('Earth science','Sedimentation','randomized','Layers of lake sediment')
    expected=saves[-1]['questions']
    assert [q['type'] for q in expected[2:]] == [
        'multipart','table','figuregrid','figuretarget','table','multipart',
        'multipart','table','table','multipart','figurepoints','table','multipart','table','number']
    assert expected[12]['graph']['locks']==[[0,4],[1,None],[2,None],[3,None]]
    assert expected[13]['table']['rows'][2][1]=={'answer':'Geometric','options':['Arithmetic','Geometric']}
    assert expected[16]['variants'].splitlines()==['250,10','375,15','600,24','1000,40']
    page.reload()
    expect(cards).to_have_count(17)
    expect(edit).to_have_value('Mg²⁺')
    page.locator('#studio-check').click()
    expect(preview.locator('article')).to_have_count(17)
    diagram=preview.locator('article').nth(2)
    expect(diagram.locator('.studio-answer-pin input')).to_have_count(4)
    expect(diagram.locator('img')).to_have_attribute('src','/img/studio/parallel-lines.png')
    expect(preview.locator('article').nth(3).locator('table input')).to_have_count(6)
    mixed=preview.locator('article').nth(7)
    expect(mixed.locator('.studio-answer-pin input')).to_have_count(3)
    expect(mixed.get_by_role('radiogroup')).to_have_count(1)
    expect(mixed).to_contain_text('If a wire breaks')
    expect(preview.locator('article').nth(5).locator('img').first).to_have_attribute('src','/img/studio/lab-apparatus.png')
    articles=preview.locator('article')
    expect(articles.nth(8).locator('.studio-answer-pin input')).to_have_count(2)
    expect(articles.nth(9).locator('table input')).to_have_count(8)
    expect(articles.nth(10).locator('table input')).to_have_count(6)
    expect(articles.nth(11).locator('.studio-answer-pin input')).to_have_count(2)
    expect(articles.nth(11)).to_contain_text('Density in g/mL')
    expect(articles.nth(12).locator('.fp-graph')).to_be_visible()
    patterns=articles.nth(13)
    expect(patterns.get_by_role('radiogroup')).to_have_count(3)
    expect(patterns.locator('table input[type=radio]')).to_have_count(6)
    expect(patterns.locator('table input[type=text]')).to_have_count(3)
    expect(articles.nth(14).locator('.studio-answer-pin input')).to_have_count(2)
    expect(articles.nth(14).locator('img')).to_have_attribute('src','/img/studio/titration-curve.png')
    expect(articles.nth(15).locator('table input')).to_have_count(8)
    expect(articles.nth(16)).to_contain_text('sediment layer')
    expect(articles.nth(16)).not_to_contain_text('{{value}}')
    # The teacher's radio groups must submit the same answer indices as the
    # student's dropdowns. Try a common unit error on a second item as well.
    before=len(saves)
    def score(article,expected):
        article.get_by_role('button',name='Check trial score').click()
        expect(article.locator('.studio-trial [role=status]')).to_contain_text(expected)

    for i,(kind,term) in enumerate([('Arithmetic','19'),('Geometric','48'),('Geometric','4')]):
        patterns.get_by_role('radiogroup').nth(i).get_by_label(kind,exact=True).check()
        patterns.locator('table input[type=text]').nth(i).fill(term)
    score(patterns,'6 of 6 points')
    patterns.get_by_role('radiogroup').last.get_by_label('Arithmetic',exact=True).check()
    score(patterns,'5 of 6 points')
    curve=articles.nth(14)
    fields=curve.locator('.studio-answer-pin input')
    fields.first.fill('25')
    fields.last.fill('0.0025')
    score(curve,'1 of 2 points')
    fields.last.fill('2.5')
    score(curve,'2 of 2 points')
    assert len(saves)==before
    expect(page.locator('#studio-publish')).to_be_enabled()
    assert not errors, errors
    page.close()
    print(width,'px · interactive templates, filters, edits, independent copies, reload and trial scoring passed')


if __name__=='__main__':
    with sync_playwright() as api:
        browser = getattr(api,os.environ.get('BROWSER','chromium')).launch()
        html = page_html()
        for width in [320,1180]:
            exercise(browser,width,html)
        browser.close()
