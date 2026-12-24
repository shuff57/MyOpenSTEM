"""Offline conversion, approval, student privacy and grading with the actual Studio player.

Run with PHP_BIN and VERSHION_BIN set. Only synthetic local data and an in-memory scorer are used.
"""
import hashlib
import json
import os
from pathlib import Path
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_figure_review import render_geometry
from stemstudio_graph_redraw import source_png

PROMPT = 'Plot the journey’s start, both ends of the rest period and the arrival using the data in your notes.'
PHP = r"""
require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require 'includes/stemstudioauthor.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('x',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$p=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
if (isset($p['responses'])) {
    require 'includes/stemstudiotrial.php';
    $out=stemStudioTrial($DBH,$p['item'],$p['responses'],true);
} else {
    if (!empty($p['preview'])) $p['item']['approved']=true;
    $draft=stemStudioNormalizeDraft(['questions'=>[$p['item']]]);
    $out=stemStudioCheckDraft($DBH,$draft,true)[0];
}
echo json_encode($out,JSON_THROW_ON_ERROR);
"""


def engine(**payload):
    run = subprocess.run([os.environ.get('PHP_BIN', 'php'), '-r', PHP], cwd=ROOT,
                         input=json.dumps(payload).encode(), capture_output=True, timeout=20)
    assert run.returncode == 0, (run.stdout, run.stderr)
    return json.loads(run.stdout)


def fixture():
    code = """
        import {graphSpec} from './javascript/stemstudio-graph-redraw-model.js';
        const spec=graphSpec({x:{label:'Time (min)',min:0,max:10,step:1,divisions:1},
            y:{label:'Distance (km)',min:0,max:40,step:10,divisions:2},
            points:[{x:0,y:0,label:'Start'},{x:2,y:20,label:'M',guide:'both'},{x:6,y:20,label:'N'},
                    {x:10,y:40,label:'End'}]});
        console.log(JSON.stringify(spec));
    """
    diagram = json.loads(subprocess.check_output(['node', '--input-type=module', '-e', code], cwd=ROOT))
    original, drawing = source_png(), render_geometry(diagram['params'])
    crop_id = 'studio-' + hashlib.sha256(original).hexdigest()
    graph_id = 'studio-' + hashlib.sha256(drawing).hexdigest()
    diagram.update(id=graph_id, originalCrop={'id': crop_id, 'alt': 'Original crop'})
    item = dict(type='number', worksheetImport=True, approved=True, points=4, title='Reading a chart',
                prompt='How many minutes did the walker rest?', number='4', units='min', diagram=diagram,
                referenceKey='PRIVATE ANSWER', sourcePage=7, sourceLabel='Exercise 12', sourceWarning='Original warning.')
    return dict(title='Motion', questions=[item]), {crop_id: original, graph_id: drawing}


def guardrails(page, original):
    """Exercise data races that normal modal interaction cannot create."""
    page.evaluate("""async original=>{
        const {offerGraphQuestion}=await import('/javascript/stemstudio-graph-question.js?v=1');
        const {graphSpec,graphDrawing}=await import('/javascript/stemstudio-graph-redraw-model.js?v=1');
        function node(tag,text,parent) {
            const el=document.createElement(tag);
            if (text!=null) el.textContent=text;
            parent?.append(el);
            return el;
        }
        function button(text,parent,fn) {
            const b=node('button',text,parent); b.type='button'; b.onclick=fn; return b;
        }
        function field(parent,text,value,fn,{type,rows,choices}={}) {
            const holder=node('label',text,parent);
            const input=node(choices?'select':rows?'textarea':'input',null,holder);
            if (choices) for (const [key,label] of Object.entries(choices)) node('option',label,input).value=key;
            else if (type) input.type=type;
            if (type!=='checkbox') input.value=value;
            input.addEventListener(choices||type==='checkbox'?'change':'input',()=>{
                fn(type==='checkbox'?input.checked:input.value);
            });
            return input;
        }
        const ensure=(ok,why)=>{if (!ok) throw Error(why);};
        const create=(override={})=>{
            const root=node('div','',document.body), holder=node('fieldset','',root);
            const actions=node('div','',holder);
            const item={...structuredClone(original),...override};
            const draft={title:'Small',questions:[item]};
            const state={draft,draftRev:0};
            const notices=[],added=[];
            const launch=offerGraphQuestion({root,node,button,field,item,actions,state,byId:()=>root,
                active:()=>holder.isConnected && !state.draft.published, append:copy=>added.push(copy),
                message:text=>notices.push(text)});
            const open=()=>{
                launch.click();
                const d=root.querySelector('dialog');
                const prompt=d.querySelector('textarea');
                prompt.value='Plot the points in the notes.';
                prompt.dispatchEvent(new Event('input'));
                d.querySelector('input[type=checkbox]').click();
                const use=[...d.querySelectorAll('button')].find(b=>b.textContent==='Add graphing question');
                ensure(!use.disabled,'Could not prepare modal');
                return {d,prompt,use};
            };
            const clear=()=>{root.querySelector('dialog')?.close();root.remove();};
            return {item,draft,state,notices,added,launch,open,clear,holder};
        };
        for (const change of [
            s=>s.item.prompt='Edited under modal',
            s=>s.item.diagram.params.diagram='{}',
            s=>s.state.draft={...s.draft},
            s=>s.draft.published=true,
            s=>s.draft.questions=[],
            s=>s.holder.remove()
        ]) {
            const s=create(),{use,d}=s.open();
            change(s);
            use.click();
            ensure(!d.open && s.added.length===0 && s.notices.at(-1).includes('changed'),'Accepted stale source');
            s.clear();
        }
        const count=create();
        count.draft.questions.push(...Array.from({length:99},()=>({type:'essay'})));
        count.launch.click();
        ensure(count.notices.at(-1)?.includes('100') && !count.added.length,'Did not block a full draft');
        count.clear();
        for (const kind of ['count','bytes','prompt']) {
            const s=create(),{d,use,prompt}=s.open();
            if (kind==='bytes') s.draft.notes='日'.repeat(840000);
            if (kind==='count') s.draft.questions.push(...Array.from({length:99},()=>({type:'essay'})));
            if (kind==='prompt') prompt.value='Changed silently';
            use.click();
            ensure(!s.added.length && use.disabled && d.querySelector('.studio-error'),
                'A draft limit or confirmation was ignored: '+kind);
            s.clear();
        }
        const {model,crop}=graphDrawing(original);
        function drawing(points) {
            return {...graphSpec({...model,points}),originalCrop:crop,id:original.diagram.id};
        }
        const dense={...model,x:{...model.x,max:14,divisions:5},y:{...model.y,max:90,divisions:5}};
        const limits=[
            [{...graphSpec(dense),originalCrop:crop,id:original.diagram.id},'70 on X and 45 on Y'],
            [drawing([{x:0,y:5},{x:3.25,y:10}]),'tick'],
            [drawing(Array.from({length:13},(_,i)=>({x:i*0.75,y:i%2?20:10}))),'12']
        ];
        for (const [diagram,error] of limits) {
            const s=create({diagram});
            s.launch.click();
            ensure(!s.added.length && s.notices.at(-1)?.includes(error),'A drawing limit was ignored');
            s.clear();
        }
        const missing=create({diagram:crop});
        ensure(!missing.launch,'A plain crop was eligible');
        missing.clear();
        const letters=create({diagram:drawing([{x:0,y:0,label:'T'},{x:3,y:10,label:'P'}]),approved:false});
        const {d,use}=letters.open();
        letters.launch.click();
        ensure(d.parentElement.querySelectorAll('dialog').length===1,'A second dialog appeared');
        use.click();
        use.click();
        ensure(letters.added.length===1 && letters.added[0].labels==='TP','The original label order was lost');
        ensure(letters.added[0].graph.locks[1][0]===3 && !letters.added[0].approved,'Unsafe default grade choices');
        letters.clear();
    }""", original)


def exercise(browser, width, html, doc, images):
    page = browser.new_page(viewport={'width': width, 'height': 840}, has_touch=width < 500, service_workers='block')
    page.set_default_timeout(6500)
    saves, errors, trials, checks = [], [], [], []
    page.on('pageerror', lambda e: errors.append(str(e)))
    original = doc['questions'][0]

    def render(item, preview):
        if not item.get('graph'):
            return {'index': 0, 'html': 'Original question', 'seeds': [7], 'points': 4}
        check = engine(item=item, preview=preview)
        check['index'] = 1
        if 'html' in check:
            for secret in ('PRIVATE ANSWER', 'studio-', 'Exercise 12', 'originalCrop', 'targets', 'worksheetGraph'):
                assert secret not in check['html'], secret
        return check

    def serve(route):
        req = route.request
        url = urlsplit(req.url)
        if req.url.startswith('blob:https://studio.test/'):
            return route.continue_()
        assert url.hostname == 'studio.test'
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(content_type='image/png', body=images[Path(url.path).stem])
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                return route.fulfill(json={'draft': {'document': saves[-1] if saves else doc, 'revision': len(saves)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                        'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'autosave':
                body = req.post_data_json
                assert body['revision'] == len(saves) and body['draft']['questions'][0] == original
                saves.append(body['draft'])
                return route.fulfill(json={'revision': len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check': render(req.post_data_json['item'], True)})
            if action == 'trialItem':
                trials.append(req.post_data_json)
                return route.fulfill(json=engine(**trials[-1]))
            if action == 'check':
                checks.append([render(q, False) for q in req.post_data_json['draft']['questions']])
                return route.fulfill(json={'checks': checks[-1]})
            errors.append(action)
            return route.abort()
        asset = (ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    def button(scope, name):
        return scope.get_by_role('button', name=name, exact=True)

    def click(scope, name):
        control = button(scope, name)
        control.tap() if width < 500 else control.click()

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors, errors
        assert len(saves[-1]['questions']) == 2
        return saves[-1]['questions'][1]

    def fits(el):
        assert el.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')

    page.route('**/*', serve)
    page.goto('https://studio.test/course/stemstudio.php')
    cards = page.locator('#studio-draft-questions > fieldset')
    launch = 'Make a graphing question'
    dlg = page.get_by_role('dialog', name=launch)
    mode = dlg.get_by_label('Coordinates to grade')
    prompt = dlg.get_by_label('New student prompt')
    confirm = dlg.get_by_role('checkbox')
    preview = dlg.get_by_role('region', name='Student preview')
    add = button(dlg, 'Add graphing question')
    expect(button(cards.first, launch)).to_be_visible()
    page.evaluate("""() => {
        const mount=FigurePoints.mount;
        window.publicSpecs=[];
        FigurePoints.mount=(host,spec,...options)=>{
            if (host.closest('[aria-label="Student preview"]')) {
                publicSpecs.push(structuredClone(spec));
                if (options.length) throw Error('Unexpected private preview options');
            }
            return mount(host,spec,...options);
        };
    }""")
    click(cards.first, launch)
    expect(add).to_be_disabled()
    expect(confirm).to_be_disabled()
    expect(prompt).to_have_value('')
    expect(mode).to_have_value('y')
    expect(dlg).to_contain_text('New letters follow the drawing')
    expect(dlg).to_contain_text('B · (2, 20) (was “M”)')
    assert 'PRIVATE ANSWER' not in dlg.inner_text()
    assert 'Start”' not in preview.inner_text()
    expect(preview.locator('img')).to_have_count(0)
    expect(preview.get_by_label('x for A')).to_be_disabled()
    expect(preview.get_by_label('y for A')).to_be_enabled()
    preview.get_by_label('y for A').select_option('15')
    click(preview, 'Place A')
    expect(preview).to_contain_text('1 of 4 placed')
    fits(dlg)
    prompt.fill('   ')
    expect(confirm).to_be_disabled()
    prompt.fill(PROMPT)
    expect(preview).to_contain_text(PROMPT)
    if width < 500:
        click(dlg, 'Try student view')
        expect(preview.locator('svg')).to_be_focused()
        click(dlg, 'Edit instructions')
        expect(prompt).to_be_focused()
    confirm.check()
    expect(add).to_be_enabled()
    mode.select_option('x')
    expect(confirm).not_to_be_checked()
    expect(preview.get_by_label('x for A')).to_be_enabled()
    expect(preview.get_by_label('y for A')).to_be_disabled()
    expect(preview).to_contain_text('0 of 4 placed')
    mode.select_option('both')
    expect(preview.get_by_label('x for A')).to_be_enabled()
    expect(preview.get_by_label('y for A')).to_be_enabled()
    confirm.check()
    prompt.fill('Different prompt')
    expect(confirm).not_to_be_checked()
    expect(add).to_be_disabled()
    modes = page.evaluate('publicSpecs')
    assert len(modes) == 3
    for spec, locks in zip(modes, [
        [[0, None], [2, None], [6, None], [10, None]],
        [[None, 0], [None, 20], [None, 20], [None, 40]],
        [[None, None]]*4
    ]):
        assert set(spec) == {'labels', 'graph'} and spec['labels'] == 'ABCD'
        assert set(spec['graph']) == {'x', 'y', 'locks'} and spec['graph']['locks'] == locks
    click(dlg, 'Cancel')
    expect(dlg).to_have_count(0)
    assert not saves and not errors, errors
    expect(cards.first.get_by_label('I checked the source')).to_be_checked()

    def prepare():
        click(cards.first, launch)
        mode.select_option('both')
        prompt.fill(PROMPT)
        confirm.check()

    prepare()
    preview.locator('svg').press('ArrowUp')
    preview.locator('svg').press('Enter')
    expect(preview).to_contain_text('1 of 4 placed')
    add.evaluate('el=>{el.click();el.click()}')
    expect(dlg).to_have_count(0)
    expect(cards).to_have_count(2)
    new = saved()
    assert new['worksheetImport'] and not new['approved'] and new['sourceLabel'] == original['sourceLabel']
    assert new['sourceWarning'] and new['points'] == 1 and new['type'] == 'figurepoints'
    assert new['scoring'] == 'point' and new['labels'] == 'ABCD' and new['prompt'] == PROMPT
    assert new['graph']['locks'] == [[None, None]]*4
    assert new['targets'] == [[0, 0, 1], [2, 20, 1], [6, 20, 1], [10, 40, 1]]
    assert not set(new).intersection({'number', 'units', 'diagram', 'sourcePage', 'referenceKey', 'answerSeal'})
    assert 'studio-' not in json.dumps(new) and 'PRIVATE ANSWER' not in json.dumps(new)
    prepare()
    click(dlg, 'Add graphing question')
    expect(dlg).to_contain_text('already in the draft')
    click(dlg, 'Cancel')
    expect(cards).to_have_count(2)
    page.reload()
    question = cards.nth(1)
    review = question.get_by_label('I checked the source')
    expect(review).not_to_be_checked()
    expect(question.locator('.ga-root')).to_be_visible()
    fits(question.locator('.ga-root'))
    page.locator('#studio-check').click()
    expect(page.locator('#studio-preview .studio-error')).to_contain_text('approve')
    expect(page.locator('#studio-publish')).to_be_disabled()
    review.check()
    assert saved()['approved']
    question.get_by_label('Points', exact=True).fill('8')
    expect(review).not_to_be_checked()
    question.get_by_label('Scoring', exact=True).select_option('axis')
    question.get_by_label('A grade').select_option('given')
    question.get_by_label('B grade').select_option('y')
    # Only B is correct. Compare local rehearsal with the actual course
    # scorer, including the half-way case 1/32 -> 3.13%.
    host = question.locator('.ga-root')
    for share, fraction, percent in [('1', 1/3, '33.33%'), ('30', 1/32, '3.13%')]:
        question.get_by_label('D shares').select_option(share)
        draft = saved()
        credit = engine(item=draft, responses={'qn0': '-;2,20;-;-'})['parts'][0]['credit']
        # The native score retains the full fraction until grading.
        # The teacher preview rounds the displayed percentage half up.
        assert abs(credit-fraction)<1e-12, (share,credit,fraction)
        click(question, 'Try as a student')
        host.get_by_label('y for B').select_option('20')
        click(host, 'Place B')
        expect(host.locator('.ga-total')).to_contain_text('Trial score '+percent)
        click(question, 'Back to model')
        assert saved() == draft
    question.get_by_label('D shares').select_option('1')
    question.get_by_label('B shares').select_option('2')
    question.get_by_label('C grade').select_option('x')
    edited = saved()
    assert edited['graph']['locks'] == [[0, 0], [2, None], [None, 20], [None, None]]
    assert edited['targets'][1][2] == 2 and edited['scoring'] == 'axis'
    click(question, 'Try as a student')
    expect(host.locator('.fp-point').first).to_be_disabled()
    host.get_by_label('y for B').select_option('20')
    click(host, 'Place B')
    host.get_by_label('x for C').select_option('6')
    click(host, 'Place C')
    host.get_by_label('x for D').select_option('10')
    host.get_by_label('y for D').select_option('30')
    click(host, 'Place D')
    expect(host.locator('.ga-total')).to_contain_text('87.5%')
    click(question, 'Back to model')
    assert saved() == edited
    review.check()
    assert saved()['approved']
    page.locator('#studio-check').click()
    expect(page.locator('#studio-publish')).to_be_enabled()
    card = page.locator('#studio-preview article').nth(1)
    expect(card.locator('.fp-graph')).to_be_visible()
    answer = card.locator('[data-trial-field=qn0]')
    answer.fill('-;2,20;6,20;10,30')
    click(card, 'Check trial score')
    expect(card.locator('.studio-trial')).to_contain_text('7 of 8 points')
    answer.fill('-;2,20;6,20;10,40')
    click(card, 'Check trial score')
    expect(card.locator('.studio-trial')).to_contain_text('8 of 8 points')
    assert len(trials) == 2 and not errors, errors
    expect(review).to_be_checked()
    assert not saved().get('diagram')
    if width > 500:
        guardrails(page, original)
    assert not errors, errors
    print(width, 'px clean graph copy, teacher review, grade editor and native trial passed')
    page.close()


if __name__ == '__main__':
    if not os.environ.get('VERSHION_BIN'):
        raise SystemExit('Set VERSHION_BIN to check the actual verSHion geometry renderer.')
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        doc, images = fixture()
        html = page_html()
        for pixels in (320, 1180):
            exercise(browser, pixels, html, doc, images)
        browser.close()
