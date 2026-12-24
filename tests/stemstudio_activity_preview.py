"""Exercise sanitized Studio activity previews using real offline PHP engine output."""
import json
import os
import shutil
import subprocess
import tempfile
from pathlib import Path
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[1]
PHP = r"""
require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require $argv[1].'/includes/stemstudioauthor.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$views=[];
foreach (['sphere','cone','cylinder'] as $i=>$name) {
    $id=stemStudioSaveImage(file_get_contents("img/studio/$name.png"));
    $views[]=['id'=>$id,'alt'=>$name,'credit'=>[0,37,100][$i]];
}
$items=[
    ['type'=>'figuretarget','prompt'=>'Mark the structure.','targetImage'=>['id'=>'cell-diagram','alt'=>'Cell'],
        'zones'=>[['shape'=>'rectangle','x'=>53,'y'=>27,'rx'=>8,'ry'=>10,'credit'=>100]],'points'=>4],
    ['type'=>'figureviews','prompt'=>'Select the requested solid.','views'=>$views,'points'=>5],
    ['type'=>'figureviews','prompt'=>'Select the requested solid.','views'=>$views,'slider'=>true,'points'=>5],
    ['type'=>'plantcell','prompt'=>'Select two structures.','targets'=>['nucleus','chloroplast'],
        'partial'=>true,'partWeights'=>['nucleus'=>2,'chloroplast'=>3],'points'=>5],
    ['type'=>'plantcell','prompt'=>'Select a structure.','targets'=>['wall'],'points'=>1]
];
echo json_encode(['items'=>$items,'checks'=>stemStudioCheckDraft($DBH,['questions'=>$items],true)],JSON_THROW_ON_ERROR);
"""


def fixture(directory):
    # Resolve Studio uploads under the disposable directory only.
    (directory/'assessment/qimages').mkdir(parents=True)
    (directory/'includes').mkdir()
    for folder in ('img','assess2','assessment/DecimalComparison.php'):
        (directory/folder).symlink_to(ROOT/folder)
    for name in ('stemstudioauthor','stemstudiofigures','stemstudiorubrics','stemstudiotablepicture'):
        shutil.copy(ROOT/'includes'/f'{name}.php',directory/'includes')
    for name in ('quickassessmentquestions','stemstudioactivities','stemstudiotarget','stemstudioangle','stemstudiomolecule',
                 'stemstudiotriangle','stemstudiogrid','stemstudiopoints','stemstudioplot','stemstudiooptional','stemstudiobalancefields','worksheetlabelcontext','worksheetfigurecontext','worksheetprintednames','worksheetcredit','worksheetresponseplan','worksheetprecision','worksheetroundingrules','worksheetmoneyrules','worksheetproofdisplay','worksheetpractice','stemstudioverify',
                 'stemstudioangleredraw','stemstudiosketch','worksheetparts'):
        (directory/'includes'/f'{name}.php').symlink_to(ROOT/'includes'/f'{name}.php')
    return json.loads(subprocess.check_output([os.environ.get('PHP_BIN','php'),'-r',PHP,str(directory)],cwd=ROOT))


def check(browser, directory, data):
    context = browser.new_context(viewport={'width': 360, 'height': 850}, has_touch=True, service_workers='block')
    context.set_default_timeout(5000)

    def serve(route):
        url = urlsplit(route.request.url)
        if url.netloc != 'studio.test' or route.request.method != 'GET':
            return route.abort()
        if url.path == '/':
            return route.fulfill(content_type='text/html', body='''<!doctype html>
                <link rel="stylesheet" href="/course/stemstudio.css">
                <body class="stem-studio"><input name="qn0" id="qn0" value="untouched">
                <form id="live"></form><form id="engine"></form>''')
        base = directory if url.path.startswith('/assessment/qimages/') else ROOT
        path = (base / url.path.lstrip('/')).resolve()
        if path.is_relative_to(base) and path.is_file():
            return route.fulfill(path=path)
        route.abort()

    errors = []
    context.route('**/*', serve)
    page = context.new_page()
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto('https://studio.test/')
    page.evaluate("""async ({items,checks}) => {
        const {previewActivity} = await import('/javascript/stemstudio-activity-preview.js');
        window.changes = 0;
        for (const type of ['input','change']) document.addEventListener(type,()=>changes++);
        window.destroyed = 0;
        window.calls = [];
        for (const method of ['figuretargetAttach','figureviewsStart','plantcellStart']) {
            const start = window[method];
            window[method] = (...args) => {
                calls.push(args.filter(a=>!(a instanceof Element)));
                const model = start(...args);
                if (method==='plantcellStart' && model) {
                    const destroy = model.destroy;
                    model.destroy = () => { destroyed++; destroy(); };
                }
                return model;
            };
        }
        window.items = items;
        window.mount = async form => {
            await Promise.all(checks.map(async (check,i)=>{
                const card = document.createElement('section');
                card.className = 'studio-question-preview';
                card.innerHTML = check.html;
                form.append(card);
                await previewActivity(card,items[i]);
                await previewActivity(card,items[i]);
            }));
        };
        // Delay asset loading past a switch to a new question.
        const old = document.createElement('div');
        old.innerHTML = checks[3].html;
        document.body.append(old);
        const stale = previewActivity(old,items[3]);
        old.remove();
        await Promise.all([stale,mount(document.querySelector('#live')),mount(document.querySelector('#engine'))]);
        if (old.querySelector('canvas')) throw Error('A removed preview was mounted');
    }""", data)
    assert page.locator('form [name], form script').count() == 0
    assert page.evaluate("new Set([...document.querySelectorAll('[id]')].map(e=>e.id)).size===document.querySelectorAll('[id]').length")
    assert page.evaluate("""[...document.querySelectorAll('[aria-controls]')].every(
        el=>el.closest('section').contains(document.getElementById(el.getAttribute('aria-controls'))))""")
    assert page.locator('form canvas').count() == 4
    assert page.locator('form .fv-bar').count() == 4
    assert page.locator('form [aria-label="Move marker with arrow keys"]').count() == 2
    assert page.evaluate('calls.length') == 10
    exposed = (page.locator('body').inner_html() + json.dumps(page.evaluate("calls"))).lower()
    for private in ('nucleus', 'chloroplast', 'partweights', 'targets', 'zones', 'credit', '53% across'):
        assert private not in exposed
    target, tabs, slider, many, single = page.locator('#live section').all()
    box = lambda area: area.locator('input[type="text"]')
    for plant in (many, single, *page.locator('#engine section').all()[3:]):
        # Sanitization removes the native IDs. Each live copy must describe
        # its field from its own directions and validation warning.
        assert box(plant).evaluate("""el => {
            const ids=el.getAttribute('aria-describedby').split(' ');
            return ids.length===2 && ids.every(id=>el.closest('section').contains(document.getElementById(id)));
        }""")
        expect(box(plant)).to_have_accessible_description(plant.locator('p[class^="studio-specimen-"]').inner_text())
    target.get_by_role('button', name='Place at center').tap()
    target.get_by_role('button', name='Move marker').press('ArrowLeft')
    assert box(target).input_value() == '49,50'
    box(target).fill('25,75')
    assert target.get_by_role('button', name='Move marker').evaluate('e=>e.style.top') == '75%'
    target.get_by_role('button', name='Zoom in').tap()
    assert target.locator('img').evaluate("""img => {
        const {width,height} = img.getBoundingClientRect();
        return width > innerWidth && Math.abs(height - width * img.naturalHeight / img.naturalWidth) < 1;
    }""")
    target.get_by_role('button', name='Fit to width').tap()
    tabs.get_by_role('button', name='Figure 1', exact=True).press('ArrowRight')
    assert tabs.locator('.fv-panel:visible img').get_attribute('alt') == 'cone'
    assert box(tabs).input_value() == ''
    tabs.get_by_role('button', name='Choose figure 2').tap()
    assert box(tabs).input_value() == '2'
    slider.get_by_role('slider').press('End')
    assert slider.locator('.fv-panel:visible img').get_attribute('alt') == 'cylinder'
    assert box(slider).input_value() == ''
    slider.get_by_role('button', name='Choose figure 3').tap()
    assert box(slider).input_value() == '3'
    box(slider).fill('2')
    assert slider.get_by_role('slider').input_value() == '2'
    for panel in (many, single):
        panel.get_by_role('button', name='Part 2, Green').tap()
        panel.get_by_role('button', name='Part 3, Purple').press('Enter')
    assert box(many).input_value() == '2, 3'
    assert box(single).input_value() == '3'
    box(many).fill('1,7')
    assert many.locator('.fl-plant-parts [aria-pressed=true]').all_text_contents() == ['Part 1', 'Part 7']
    assert page.locator('#qn0').input_value() == 'untouched'
    assert box(page.locator('#engine')).evaluate_all("els=>els.every(el=>!el.value)")
    assert page.evaluate('changes') == 0
    assert page.evaluate('items') == data['items']
    page.locator('#live').evaluate('form=>form.replaceChildren()')
    page.wait_for_function('destroyed===2')
    page.locator('#engine section').nth(3).get_by_role('button', name='Part 2, Green').tap()
    assert box(page.locator('#engine section').nth(3)).input_value() == '2'
    page.locator('#engine').evaluate('form=>form.remove()')
    page.wait_for_function('destroyed===4')
    assert not errors, errors
    context.close()


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as tmp, sync_playwright() as playwright:
        data = fixture(Path(tmp))
        assert all('html' in check and '<script' not in check['html'] for check in data['checks']), data['checks']
        browser = getattr(playwright, os.environ.get('BROWSER', 'chromium')).launch()
        check(browser, Path(tmp), data)
        print(f'Interactive Studio preview checks passed in {browser.browser_type.name}')
        browser.close()
