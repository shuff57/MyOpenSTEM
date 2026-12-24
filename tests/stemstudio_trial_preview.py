"""Exercise teacher-only trial scoring with Studio's PHP renderer and scorer.

PHP_BIN=php python -B tests/stemstudio_trial_preview.py
All network requests stay inside the local fixture. No uploads leave its temp folder.
"""
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html
from stemstudio_activity_preview import fixture as activity_fixture


PHP = r"""
require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require $argv[1].'/includes/stemstudioauthor.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('x',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$p=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
if (isset($p['responses'])) {
    require $argv[1].'/includes/stemstudiotrial.php';
    $out=stemStudioTrial($DBH,$p['item'],$p['responses'],true);
} else {
    require $argv[1].'/includes/stemstudioworksheet.php';
    $inline=['prompt'=>'Balance the equation: 2 HCl + ___ Mg(OH)₂ → ___ MgCl₂ + ___ H₂O',
        'worksheetImport'=>true,'type'=>'essay','title'=>'Balance the equation','points'=>2];
    stemStudioPlanBalance($inline);
    if ($inline['type']!=='multipart') throw new RuntimeException('Expected three inline fields.');
    $inline['approved']=true;
    $p['questions'][]=$inline;
    $out=['checks'=>stemStudioCheckDraft($DBH,$p,true),'inline'=>$inline];
    $out['worksheet']=stemStudioValidateWorksheet(['title'=>'Graph worksheet','questions'=>[[
        'id'=>str_repeat('a',16),'title'=>'Reading scales','points'=>4,'parts'=>[],
        'html'=>$out['checks'][0]['html'],'key'=>'3 min'
    ]]]);
}
echo json_encode($out,JSON_THROW_ON_ERROR);
"""


def engine(directory, payload):
    run = subprocess.run([os.environ.get('PHP_BIN', 'php'), '-r', PHP, str(directory)],
                         cwd=ROOT, input=json.dumps(payload).encode(), capture_output=True, timeout=20)
    assert run.returncode == 0, (run.stdout, run.stderr)
    return json.loads(run.stdout)


def fixture(directory):
    crops = activity_fixture(directory)['items']
    (directory/'includes/stemstudio.php').symlink_to(ROOT/'includes/stemstudio.php')
    for name in ['stemstudiotrial', 'stemstudioworksheet', 'stemstudiopapergraph', 'stemstudiopaperspecimen',
                 'stemstudiopaperlabels']:
        shutil.copy(ROOT/'includes'/f'{name}.php', directory/'includes')
    parts = [
        dict(type='number', prompt='Count the items.', number='3', points=1),
        dict(type='string', prompt='Name the color. ___', blankanswer='blue', points=2),
        dict(type='choices', prompt='Pick a plant.', correct='Rose', wrong1='Rock', wrong2='Rain', points=2),
        dict(type='multans', prompt='Pick two plants.', correct='Rose', correct2='Grass', wrong1='Rock', wrong2='Rain', points=2),
        dict(type='essay', prompt='Explain your reasoning.', points=3),
    ]
    items = [
        dict(type='number', prompt='How many minutes?', number='3', points=4, units='min', tolerance='0.25',
             worksheetImport=True, approved=True, referenceKey='Teacher only', diagram={'id': 'coordinate-grid', 'alt': 'A graph'}),
        dict(type='multipart', prompt='Read the chart.', parts=parts, points=10),
        dict(type='table', prompt='Fill the table.', points=6, table={'rows': [
            ['Name', 'Length', 'Direction', 'Notes'],
            ['Example', '1', 'S', 'Worked example'],
            ['A', {'answer': '4'}, {'answer': 'N', 'options': ['N', 'S']},
             {'answer': 'This explanation stays private.', 'grading': 'written'}]
        ], 'sourceRows': {'first': 13, 'last': 13, 'examples': 1}}),
        crops[0], crops[1], crops[3],
        dict(type='figuretriangle', prompt='Move the apex.', points=4,
             triangle=dict(base=10, offset=5, height=7), solution=dict(offset=-1.25, height=4.75), partial=True,
             criteria=[dict(measure='area', weight=3, tolerance=0), dict(measure='offset', weight=1, tolerance=0.1)]),
        dict(type='figuregrid', prompt='Adjust the outline.', points=4, grid=[2, 7, 9, 14, 14, 2],
             solution=[3, 8, 8, 13, 13, 3], showMeasurements=True, partial=True,
             criteria=[dict(measure='area', weight=3, tolerance=0), dict(measure='perimeter', weight=1, tolerance=0)]),
        dict(type='figurepoints', prompt='Plot the points.', points=8, labels='ABC', min=-6, max=6,
             targets=[[-2, 3, 1], [4, -6, 2], [0, 0, 1]], scoring='point'),
        parts[2], parts[3], parts[4],
    ]
    doc = {'title': 'Teacher trial', 'questions': items}
    rendered = engine(directory, doc)
    doc['questions'].append(rendered['inline'])
    checks = rendered['checks']
    assert all('html' in check for check in checks), [c for c in checks if 'error' in c]
    return doc, checks, rendered['worksheet']


def exercise(browser, width, directory, html, doc, checks, worksheet):
    mobile = width < 500
    context = browser.new_context(viewport={'width': width, 'height': 840}, has_touch=mobile, service_workers='block')
    page = context.new_page()
    page.set_default_timeout(8000)
    errors, attempts, held = [], [], []
    hold = fail = False
    page.on('pageerror', lambda error: errors.append(str(error)))

    def serve(route):
        request = route.request
        url = urlsplit(request.url)
        if url.scheme == 'blob' and url.path.startswith('https://studio.test/'):
            return route.continue_()
        assert url.hostname == 'studio.test'
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={'draft': {'document': doc, 'revision': 1},
                    'worksheet': {'document': worksheet, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                        'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'previewItem':
                item = request.post_data_json['item']
                return route.fulfill(json={'check': next(c for c in checks if doc['questions'][c['index']]['prompt'] == item['prompt'])})
            if action == 'check':
                return route.fulfill(json={'checks': checks})
            if action == 'checkWorksheet':
                assert request.post_data_json['worksheet'] == worksheet
                return route.fulfill(json={'worksheet': worksheet})
            if action == 'trialItem':
                post = request.post_data_json
                attempts.append(post)
                if fail:
                    return route.fulfill(json={'error': 'Synthetic service error'}, status=400)
                score = engine(directory, post)
                if hold:
                    held.append((route, score))
                    return
                return route.fulfill(json=score)
            errors.append('Unexpected API call ' + action)
            return route.abort()
        base = directory if url.path.startswith('/assessment/qimages/') else ROOT
        path = (base / url.path.lstrip('/')).resolve()
        if path.is_relative_to(base) and path.is_file():
            return route.fulfill(path=path)
        return route.abort()

    def btn(scope, label):
        return scope.get_by_role('button', name=label, exact=True)

    def click(scope, label):
        control = btn(scope, label)
        control.tap() if mobile else control.click()

    def score(scope, message):
        before = len(attempts)
        click(scope, 'Check trial score')
        expect(scope.locator('.studio-trial [role=status]')).to_contain_text(message)
        assert len(attempts) == before+1

    def answer(scope, name='qn0'):
        return scope.locator('[data-trial-field="'+name+'"]')

    page.context.route('**/*', serve)
    page.goto('https://studio.test/course/stemstudio.php')
    live = page.locator('#studio-live')
    review = page.locator('#studio-draft-questions > fieldset').first.get_by_label('I checked the source')
    expect(review).to_be_checked()
    expect(btn(live, 'Check trial score')).to_be_visible()
    answer(live).fill('3.2 min')
    answer(live).press('Enter')
    expect(live.locator('.studio-trial')).to_contain_text('4 of 4 points')
    assert attempts[-1]['responses'] == {'qn0': '3.2 min'}
    assert attempts[-1]['item']['approved'] is True
    page.locator('#studio-check').click()
    cards = page.locator('#studio-preview article')
    expect(cards).to_have_count(len(checks))
    single, mixed, table, target, views, plant, triangle, grid, points, choice, multi, written, inline = cards.all()
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not page.locator('.studio-question-preview [name^=qn]').count()
    assert all('Teacher only' not in c.inner_text() for c in cards.all())
    assert 'This explanation stays private.' not in table.inner_text()
    def proportional(image):
        return image.evaluate("""async img=>{
            await img.decode();
            const {width,height}=img.getBoundingClientRect();
            return width>0 && Math.abs(height-width*img.naturalHeight/img.naturalWidth)<1;
        }""")

    for pane in (live, single):
        assert proportional(pane.locator('.studio-question-preview img')), 'The trial diagram changed proportions'
    expect(answer(single)).to_have_value('')
    expect(answer(live)).to_have_value('3.2 min')
    answer(single).fill('3.3 min')
    score(single, '0 of 4 points')
    hold = True
    answer(single).fill('3.2 min')
    with page.expect_request('**/*action=trialItem'):
        click(single, 'Check trial score')
    answer(single).fill('4 min')
    hold = False
    score(single, '0 of 4 points')
    delayed, result = held.pop()
    delayed.fulfill(json=result)
    expect(single.locator('.studio-trial')).to_contain_text('0 of 4 points')
    click(single, 'Reset response')
    expect(answer(single)).to_have_value('')
    expect(btn(single, 'Reset response')).to_be_disabled()
    expect(live.locator('.studio-trial')).to_contain_text('4 of 4 points')
    fail = True
    score(single, 'Synthetic service error')
    fail = False
    score(single, '0 of 4 points')

    answer(mixed, 'qn1000').fill('3')
    answer(mixed, 'qn1001').fill('blue')
    mixed.get_by_role('radio', name='Rose').check()
    mixed.get_by_role('checkbox', name='Grass').check()
    mixed.get_by_role('checkbox', name='Rose').check()
    answer(mixed, 'qn1004').fill('A teacher reads this.')
    score(mixed, '7 of 7 points')
    expect(mixed.locator('.studio-trial')).to_contain_text('A teacher reviews 3 points')
    assert attempts[-1]['responses']['qn1003'] == ['0', '2']
    assert attempts[-1]['responses']['qn1002'] == '2'
    assert attempts[-1]['responses']['qn1004'] == 'A teacher reads this.'
    click(mixed, 'Go to Part 2')
    expect(answer(mixed, 'qn1001')).to_be_focused()
    mixed.get_by_role('checkbox', name='Rose').uncheck()
    expect(mixed.locator('.studio-trial details')).to_be_hidden()
    previous = len(attempts)
    answer(mixed, 'qn1004').fill('é'*2100)
    click(mixed, 'Check trial score')
    expect(mixed.locator('.studio-trial')).to_contain_text('4,000 bytes')
    assert previous == len(attempts)
    answer(table, 'qn1000').fill('4')
    table.get_by_role('radio', name='N', exact=True).check()
    answer(table, 'qn1002').fill('Observation')
    score(table, '4 of 4 points')
    expect(table.locator('.studio-trial')).to_contain_text('A teacher reviews 2 points')
    expect(table.locator('.studio-trial')).to_contain_text('skips optional AI')
    click(table, 'Go to Worksheet row 13, Length')
    expect(answer(table, 'qn1000')).to_be_focused()
    click(table, 'Go to Worksheet row 13, Notes')
    expect(answer(table, 'qn1002')).to_be_focused()

    click(target, 'Place at center')
    score(target, '0 of 4 points')
    answer(target).fill('53,27')
    score(target, '4 of 4 points')
    click(target, 'Reset response')
    expect(answer(target)).to_have_value('')
    expect(btn(target, 'Move marker with arrow keys')).to_be_hidden()
    click(views, 'Figure 2')
    click(views, 'Choose figure 2')
    score(views, '1.85 of 5 points')
    expect(views.locator('.studio-trial [role=status]')).to_contain_text('assignment total rounds to tenths')
    click(views, 'Figure 3')
    click(views, 'Choose figure 3')
    expect(views.locator('.studio-trial [role=status]')).not_to_contain_text('rounds')
    score(views, '5 of 5 points')
    expect(views.locator('.studio-trial [role=status]')).not_to_contain_text('rounds')
    plant.get_by_role('button', name='Part 2, Green').click()
    score(plant, '3 of 5 points')
    plant.get_by_role('button', name='Part 3, Purple').click()
    score(plant, '5 of 5 points')
    click(plant, 'Reset response')
    assert not plant.locator('.fl-plant-parts [aria-pressed=true]').count()
    answer(triangle).fill('5,4.75')
    score(triangle, '3 of 4 points')
    answer(triangle).fill('-1.25,4.75')
    score(triangle, '4 of 4 points')
    answer(grid).fill('3,8,8,13,13,3')
    score(grid, '4 of 4 points')
    answer(points).fill('-2,3;4,-6;2,2')
    score(points, '6 of 8 points')
    answer(points).fill('-2,3;4,-6;0,0')
    score(points, '8 of 8 points')

    choice.get_by_text('Rose', exact=True).click()
    expect(choice.get_by_role('radio', name='Rose')).to_be_checked()
    expect(mixed.get_by_role('radio', name='Rose')).to_be_checked()
    score(choice, '2 of 2 points')
    multi.get_by_text('Grass', exact=True).click()
    multi.get_by_text('Rose', exact=True).click()
    score(multi, '2 of 2 points')
    expect(btn(written, 'Check trial score')).to_have_count(0)
    expect(written.locator('.studio-trial')).to_contain_text('A teacher reviews this response')
    equation = inline.locator('.studio-coefficient-line')
    expect(equation).to_contain_text('2 HCl')
    expect(equation.locator('input')).to_have_count(3)
    assert '1MgCl' not in inline.inner_text()
    for i, formula in enumerate(['Mg(OH)₂', 'MgCl₂', 'H₂O']):
        field = equation.get_by_role('textbox', name='Coefficient of '+formula, exact=True)
        expect(field).to_have_attribute('data-trial-field', 'qn'+str(1000+i))
        assert field.evaluate("""e=> {
            const formula=document.createRange();
            formula.selectNodeContents(e.closest('label').lastChild);
            return Math.abs(e.getBoundingClientRect().y+e.getBoundingClientRect().height/2-
                       (formula.getBoundingClientRect().y+formula.getBoundingClientRect().height/2))<4;
        }""")
        field.fill('1')
    score(inline, '1.34 of 2 points')
    assert attempts[-1]['responses'] == {'qn1000': '1', 'qn1001': '1', 'qn1002': '1'}
    click(inline, 'Go to Coefficient of H₂O')
    expect(answer(inline, 'qn1002')).to_be_focused()
    answer(inline, 'qn1002').fill('2')
    score(inline, '2 of 2 points')
    click(inline, 'Reset response')
    assert all(f.input_value() == '' for f in equation.locator('input').all())
    assert all(c.locator('.studio-trial').evaluate('e=>e.scrollWidth<=e.clientWidth+1') for c in cards.all())
    expect(review).to_be_checked()
    expect(page.locator('#studio-publish')).to_be_enabled()
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    # No trial controls for misplaced bestOf or unsupported inputs. A replaced card
    # cannot show the outcome of a request for a different draft version.
    page.evaluate("""async () => {
        const {trialControls}=await import('/javascript/stemstudio-trial.js?v=1');
        const node=(tag,text,parent)=>{
            const el=document.createElement(tag);
            if (text) el.textContent=text;
            parent.append(el);
            return el;
        };
        const button=(text,parent,fn)=>{
            const el=node('button',text,parent); el.type='button'; el.onclick=fn; return el;
        };
        const root=node('form','',document.body);
        const card=node('section','',root);
        const rendered=node('div','',card);
        const box=node('input','',rendered);
        box.name='qn0';
        let release,calls=0;
        const source={type:'number',prompt:'Count',number:'3',points:4,
            worksheetImport:true,approved:false,diagram:{source:'geometry-diagram',originalCrop:{}}};
        const api=()=>new Promise(resolve=>{release=resolve;calls++;});
        const bind=source=>trialControls({card,rendered,source,api,node,button,root});
        bind({...source,bestOf:1}); bind({...source,type:'matching'}); bind({...source,qid:1});
        if (card.querySelector('button')) throw Error('An unsupported type received controls');
        bind(source); bind(source);
        if (!card.textContent.includes('Trial scores use the existing answer key'))
            throw Error('An unapproved graph did not flag its existing answer');
        if (card.querySelectorAll('.studio-trial').length!==1 || new FormData(root).has('qn0'))
            throw Error('The response escaped its preview');
        const check=card.querySelector('button');
        const status=card.querySelector('[role=status]');
        check.click();
        release({parts:[{credit:1,points:8}]});
        await Promise.resolve();
        if (!status.textContent.includes('Could not match')) throw Error('Inconsistent weights were shown');
        check.click();
        source.number='7';
        release({parts:[{credit:1,points:4}]});
        await Promise.resolve();
        if (calls!==2 || !status.textContent.includes('Question changed')) throw Error('Old score was shown');
        check.click();
        if (calls!==2) throw Error('A stale preview sent an attempt');
        root.remove();
    }""")
    click(page, 'Worksheet')
    page.get_by_text('Edit question text and answer key', exact=True).click()
    for selector in ('.studio-question-html img', '.studio-editable img'):
        assert proportional(page.locator(selector)), 'The worksheet diagram changed proportions in '+selector
    page.get_by_text('Print and other exports', exact=True).click()
    # Capture Studio's complete print document. Browser-level request routing
    # can miss early style requests in a newly opened about:blank window.
    page.evaluate("""() => {
        window.open=()=>({document: {open(){},write(html){window.printHTML=html;},close(){}}});
    }""")
    click(page, 'Print student sheet')
    page.wait_for_function('window.printHTML')
    print_html = page.evaluate('window.printHTML')
    printed = page.context.new_page()
    printed.route('https://studio.test/print', lambda route: route.fulfill(content_type='text/html', body=print_html))
    printed.goto('https://studio.test/print')
    image = printed.locator('.worksheet-question img')
    expect(image).to_be_visible()
    assert proportional(image), 'The screen print preview changed diagram proportions'
    printed.emulate_media(media='print')
    assert proportional(image) or image.evaluate("img=>getComputedStyle(img).objectFit==='contain'"), \
        'The print sheet stretched the diagram'
    assert '3 min' not in printed.locator('body').inner_text()
    printed.close()
    assert not errors, errors
    print(width, 'px passed', len(attempts), 'trials including six activities, weighted and written responses')
    context.close()


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as tmp, sync_playwright() as pw:
        directory = Path(tmp)
        document, checks, worksheet = fixture(directory)
        template = page_html()
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for pixels in (320, 1180):
            exercise(browser, pixels, directory, template, document, checks, worksheet)
        browser.close()
