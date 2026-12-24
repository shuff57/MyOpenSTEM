"""Edit plot scoring, save and reopen it, then check real Studio preview and V2 responses."""
from base64 import b64decode
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_trial_plot import engine
from stemstudio_paper_table import reopen


def normalize(draft):
    php = r"""
    require 'includes/sanitize.php';
    require 'includes/stemstudio.php';
    require 'includes/stemstudioauthor.php';
    $GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('x',32)];
    $draft=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    echo json_encode(stemStudioNormalizeDraft($draft),JSON_THROW_ON_ERROR);
    """
    run = subprocess.run([os.getenv('PHP_BIN','php'),'-r',php],cwd=ROOT,input=json.dumps(draft),
                         capture_output=True,text=True,timeout=10)
    assert not run.returncode and not run.stderr, (run.stdout,run.stderr)
    return json.loads(run.stdout)


def paper_fixture():
    # The real native starter loader builds an in-memory assignment, draws
    # the grids and prints both its public questions and private answers.
    marks = {'dot':'1,2;-2,1','line':'0,1,2,3;-2,3,-2,8',
             'lineseg':'-3,1,-3,6;0,0,1,1','vector':'0,0,4,0;4,0,0,0'}
    questions = [dict(type='plot',prompt='Draw the specified '+mode+'.',points=8,
                      coordinates=coords,plotMode=mode,
                      plotGrading={'scoring':'mark','weights':[3,1],'tolerance':.25})
                 for mode,coords in marks.items()]
    payload = json.loads(subprocess.check_output(
        [os.getenv('PHP_BIN','php'),'tests/stemstudio_paper_graph.php','--starter-batch-json'],
        input=json.dumps(questions).encode(),cwd=ROOT,timeout=20))
    for q in payload['worksheet']['questions']:
        assert '0.25' in q['html'] and '<img' in q['html'] and 'weight' not in q['html']
        assert 'weight 3 of 4' in q['key'] and 'weight 1 of 4' in q['key']
    return payload


def print_and_reopen(page, payload):
    sheet = payload['worksheet']
    page.locator('[data-tab="worksheet"]').click()
    page.locator('#studio-load-sheet').click()
    expect(page.locator('#studio-sheet-title')).to_have_value(sheet['title'])
    page.locator('.studio-worksheet-exports summary').click()
    with page.expect_download() as saved:
        page.locator('#studio-vershion').click()
    private = saved.value.path().read_bytes()
    with page.expect_response(lambda response:'action=openWorksheet' in response.url) as opened:
        page.locator('#studio-import').set_input_files(
            {'name':saved.value.suggested_filename,'mimeType':'application/json','buffer':private})
    reopened = opened.value.json()['worksheet']['questions']
    assert len(reopened)==4
    for item,original in zip(reopened,sheet['questions']):
        # The package stores this short-answer key as a single paragraph.
        assert item['key'].split()==original['key'].split() and item['points']==8
        assert 'weight' not in item['html']
    # Exercise the emitted document under a fixture URL so relative script,
    # font and graph paths still resolve in an offline about:blank popup.
    page.evaluate("""()=>{
        const open=window.open.bind(window);
        window.open=(...args)=>{
            const target=open(...args);
            target.document.write=value=>{window.printedHtml=value};
            return target;
        };
    }""")
    for key in (False,True):
        with page.expect_popup() as opened:
            page.locator('#studio-key' if key else '#studio-print').click()
        popup = opened.value
        try:
            page.wait_for_function('!!window.printedHtml')
            html = page.evaluate('()=>{const html=window.printedHtml; delete window.printedHtml; return html}')
            assert ('weight 3 of 4' in html) == key
            popup.route('https://studio.test/print.html',
                        lambda route:route.fulfill(content_type='text/html; charset=utf-8',body=html))
            popup.goto('https://studio.test/print.html')
            popup.emulate_media(media='print')
            expect(popup.locator('.worksheet-question')).to_have_count(4)
            expect(popup.locator('.worksheet-answer')).to_have_count(4 if key else 0)
            expect(popup.locator('.worksheet-question img')).to_have_count(4)
            assert popup.locator('.worksheet-question img').evaluate_all(
                'imgs=>imgs.every(img=>img.naturalWidth>0 && img.getBoundingClientRect().width>0)')
            if key:
                expect(popup.locator('.worksheet-answer').nth(2)).to_contain_text('(-3, 1)')
                expect(popup.locator('.worksheet-answer').nth(2)).to_contain_text('(-3, 6)')
                expect(popup.locator('.worksheet-answer').last).to_contain_text('Arrow from (4, 0) to (0, 0)')
        finally:
            popup.close()


def exercise(browser, width):
    mobile = width == 320
    context = browser.new_context(viewport={'width':width,'height':880}, has_touch=mobile, service_workers='block')
    page = context.new_page()
    page.set_default_timeout(6500)
    errors, attempts, saves = [], [], []
    page.on('pageerror',lambda error: errors.append(str(error)))
    template = page_html()
    paper = None if mobile else paper_fixture()
    original = dict(type='plot',plotMode='dot',coordinates='1,2;-2,1',points=8,title='Point awards',
                    prompt='Draw the specified points.',worksheetImport=True,approved=True)
    other = dict(type='plot',plotMode='line',coordinates='0,1,2,3',points=3,prompt='Draw the indicated line.')
    doc = {'title':'Plots','questions':[original,other]}

    def serve(route):
        nonlocal doc
        request = route.request
        url = urlsplit(request.url)
        if request.url.startswith('blob:https://studio.test/'):
            return route.continue_()
        if url.hostname != 'studio.test':
            errors.append('External request '+request.url)
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=template)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                return route.fulfill(json={'draft':{'document':doc,'revision':len(saves)+1},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[],'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                        'hints':'none','rubric':'','hintNotes':''}}})
            if action == 'worksheetSource':
                return route.fulfill(json={'worksheet':paper['worksheet']})
            if action == 'openWorksheet':
                return route.fulfill(json={'worksheet':reopen(request.post_data_buffer)})
            post = request.post_data_json
            if action == 'checkWorksheet':
                return route.fulfill(json={'worksheet':post['worksheet']})
            if action == 'previewItem':
                result = engine(draft={'title':'Live','questions':[dict(post['item'],approved=True)]})
                return route.fulfill(json={'check':result[0]})
            if action == 'autosave':
                doc = normalize(post['draft'])
                saves.append(doc)
                return route.fulfill(json={'revision':len(saves)+1})
            if action == 'check':
                return route.fulfill(json={'checks':engine(draft=post['draft'])})
            if action == 'trialItem':
                attempts.append(post)
                return route.fulfill(json=engine(**post))
            errors.append('Unexpected request '+action)
            return route.abort()
        if paper and url.path in paper['graphs']:
            return route.fulfill(content_type='image/png',body=b64decode(paper['graphs'][url.path]))
        path = (ROOT / url.path.lstrip('/')).resolve()
        return route.fulfill(path=path) if path.is_relative_to(ROOT) and path.is_file() else route.abort()

    def snapshot():
        # The real background save handler flushes pending text edits.
        page.evaluate("""()=>{
            Object.defineProperty(document,'hidden',{value:true,configurable:true});
            document.dispatchEvent(new Event('visibilitychange'));
            delete document.hidden;
        }""")
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        return doc['questions']

    def click(area,name):
        b = area.get_by_role('button',name=name,exact=True)
        b.tap() if mobile else b.click()

    def assess(answer,credit):
        entry = live.frame_locator('iframe').locator('.a11ydrawpts')
        if not entry.is_visible():
            click(live.frame_locator('iframe'),'Enter coordinates')
        entry.fill(answer)
        before = len(attempts)
        click(live,'Check trial score')
        expect(live.locator('.studio-trial [role="status"]')).to_contain_text(f'{credit} of 8 points')
        assert len(attempts) == before+1
        assert attempts[-1]['item']['plotGrading'] == doc['questions'][0]['plotGrading']

    context.route('**/*',serve)
    page.goto('https://studio.test/course/stemstudio.php')
    live = page.locator('#studio-live')
    cards = page.locator('#studio-draft-questions > fieldset')
    card = cards.first
    panel = card.locator('.studio-plot-grading')
    approval = card.get_by_role('checkbox',name='I checked the source, response type and answer')
    check = page.locator('#studio-check')
    checked = page.locator('#studio-preview > article').first
    policy = panel.get_by_role('combobox',name='Scoring rule')
    tol = panel.get_by_role('textbox',name='Tolerance in grid units')
    coord = card.locator('[data-review-field="coordinates"]')
    tool = card.get_by_role('combobox',name='Drawing tool')
    first = panel.get_by_role('textbox',name='Weight for point 1')
    second = panel.get_by_role('textbox',name='Weight for point 2')
    expect(cards).to_have_count(2)
    expect(panel.locator('summary')).to_contain_text('Standard grading')
    panel.locator('summary').focus()
    page.keyboard.press('Enter')
    expect(policy).to_have_value('standard')
    expect(tol).to_have_count(0)
    assert not saves
    policy.select_option('mark')
    expect(tol).to_have_value('0')
    tol.focus()
    page.keyboard.press('Tab')
    expect(first).to_be_focused()
    first.fill('3')
    expect(first).to_be_focused()
    expect(second).to_have_value('1')
    expect(panel).to_contain_text('3/4 · 6 points')
    expect(panel).to_contain_text('1/4 · 2 points')
    points = card.locator('[data-review-field="points"]')
    points.fill('7')
    expect(panel).to_contain_text('3/4 · 5.25 points')
    points.fill('8')
    expect(panel).to_contain_text('3/4 · 6 points')
    expect(panel).to_contain_text('drawing 3 marks multiplies earned credit by 2/3')
    assert panel.evaluate("node=>node.scrollWidth<=node.clientWidth+1")
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    rule = {'scoring':'mark','tolerance':0,'weights':[3,1]}
    saved,untouched = snapshot()
    assert saved['plotGrading']==rule and saved['approved'] is False and untouched==other
    expect(approval).not_to_be_checked()
    approval.check()
    assert snapshot()[0]['approved']
    check.click()
    private = checked.locator('details').filter(has_text='Teacher grading')
    expect(private.locator('summary')).to_have_text('Teacher grading · Credit per mark · Exact')
    expect(private).not_to_have_attribute('open','')
    private.locator('summary').click()
    expect(private).to_contain_text('Point 1 · (1, 2) · 3/4 · 6 points')
    expect(checked.locator('.studio-question-preview')).not_to_contain_text('3/4')
    expect(live).not_to_contain_text('Teacher grading')
    expect(live).to_contain_text('Place each point exactly')
    expect(live.locator('.studio-question-preview')).to_be_visible()
    for text in ['3/4','Point 1','Weight','-2,1','plotgrading']:
        expect(live.locator('.studio-question-preview')).not_to_contain_text(text)
    assess('(1,2)',6)
    report = live.locator('.studio-trial details')
    expect(report.locator('summary')).to_have_text('1 of 2 marks matched')
    expect(report).to_contain_text('Matched (1, 2) · 3 shares')
    expect(report).to_contain_text('Missed (-2, 1) · 1 share')
    expect(live.locator('.studio-question-preview')).not_to_contain_text('3 shares')
    assess('(1.01,2)',0)
    expect(report.locator('summary')).to_have_text('0 of 2 marks matched')
    frame = live.frame_locator('iframe')
    for otherPoint in ['(1,2)','(7,8)']:
        click(frame,'Add point')
        frame.locator('.a11ydrawpts').last.fill(otherPoint)
        expect(report).to_be_hidden()
    click(live,'Check trial score')
    expect(report.locator('summary')).to_have_text('1 of 2 marks matched')
    expect(report).to_contain_text('1 extra mark. Multiply the matched credit by 2/3.')
    expect(live.locator('.studio-trial [role="status"]')).to_contain_text('4 of 8 points')
    assert report.evaluate("el=>el.scrollWidth<=el.clientWidth+1")
    tol.fill('.25')
    expect(approval).not_to_be_checked()
    expect(private).to_have_count(0)
    expect(page.locator('#studio-publish')).to_be_disabled()
    rule = dict(rule,tolerance=.25)
    assert snapshot()[0]['plotGrading']==rule
    assess('(1.25,2)',6)
    assess('(1.26,2)',0)
    page.reload()
    expect(policy).to_have_value('mark')
    expect(first).to_have_value('3')
    expect(tol).to_have_value('0.25')
    expect(live.locator('[data-trial-field="qn0"]')).to_have_value('')
    # Reordering the answers preserves their shares. Replacement never
    # silently transfers a weight from the old mark to a new one.
    coord.fill('−2,1;1,2')
    expect(coord).to_have_value('-2,1;1,2')
    expect(first).to_have_value('1')
    expect(second).to_have_value('3')
    assert snapshot()[0]['plotGrading']==dict(rule,weights=[1,3])
    assess('(1,2)',6)
    coord.fill('-2,1;3,4')
    expect(second).to_have_value('')
    expect(second).to_have_attribute('aria-invalid','true')
    expect(approval).to_be_disabled()
    expect(card).to_contain_text('Give each mark a weight from 1 to 100, or use equal shares.')
    invalid = snapshot()[0]
    assert invalid['plotGrading']==dict(rule,weights=[1,''])
    for bad in [invalid['plotGrading'], dict(rule,weights=[101,1]),dict(rule,tolerance=.51),
                dict(rule,scoring='all'),dict(rule,weights=None),None]:
        held = normalize({'title':'Hold','questions':[dict(invalid,plotGrading=bad,approved=True)]})
        assert not held['questions'][0]['approved']
        assert held['questions'][0]['plotGrading']==bad
        assert normalize(held)==held
    assert engine(draft={'title':'Invalid','questions':[dict(invalid,approved=True)]})[0].get('error')
    page.locator('#studio-undo-draft').click()
    expect(second).to_have_value('3')
    page.locator('#studio-redo-draft').click()
    expect(second).to_have_value('')
    # Simulate a malformed historical save that still carries a stale approval.
    doc['questions'][0]=dict(invalid,approved=True)
    page.reload()
    expect(second).to_have_value('')
    expect(approval).to_be_disabled()
    expect(approval).not_to_be_checked()
    expect(card.locator('.studio-review-badge')).to_have_text('Needs review')
    expect(page.locator('#studio-review-count')).to_contain_text('1 question needs review')
    panel.locator('summary').click()
    review = page.locator('#studio-worksheet-review')
    review.locator(':scope > summary').click()
    review.locator('.worksheet-review-list summary').first.click()
    expect(review.locator('button').filter(has_text='Go to approval')).to_have_count(0)
    review.locator('button').filter(has_text='Check plot grading').click()
    expect(second).to_be_focused()
    click(panel,'Use equal shares')
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    expect(policy).to_be_focused()
    expect(panel).to_contain_text('1/2 · 4 points')
    assert snapshot()[0]['plotGrading']=={'scoring':'mark','tolerance':.25}
    approval.check()
    for bad in ['0','101','3.1','1e1']:
        second.fill(bad)
        expect(second).to_have_attribute('aria-invalid','true')
        expect(approval).to_be_disabled()
        expect(approval).not_to_be_checked()
    second.fill('2')
    expect(approval).to_be_enabled()
    expect(second).to_have_attribute('aria-invalid','false')
    for bad in ['','-1','.51','.001','1e-1']:
        tol.fill(bad)
        expect(tol).to_have_attribute('aria-invalid','true')
        expect(approval).to_be_disabled()
        expect(card).to_contain_text('Enter a tolerance from 0 to 0.50')
    policy.select_option('all')
    expect(tol).to_have_value('1e-1')
    expect(tol).to_have_attribute('aria-invalid','true')
    tol.fill('.50')
    expect(second).to_have_count(0)
    assert snapshot()[0]['plotGrading']=={'scoring':'all','tolerance':.5}
    assess('(3,4)',0)
    expect(report).to_contain_text('All marks must match for credit.')
    tool.select_option('lineseg')
    coord.fill('0,0,4,0;4,0,0,0')
    expect(card).to_contain_text('Segment 2 repeats segment 1')
    expect(approval).to_be_disabled()
    coord.fill('0,0,4,0;2,1,2,3')
    policy.select_option('mark')
    segment = panel.get_by_role('textbox',name='Weight for segment 1')
    segment.fill('3')
    coord.fill('4,0,0,0;2,1,2,3')
    expect(segment).to_have_value('3')
    assert snapshot()[0]['plotGrading']==dict(rule,tolerance=.5)
    assess('(0,0),(4,0)',6)
    tool.select_option('line')
    expect(panel.get_by_role('textbox',name='Weight for line 1')).to_have_value('')
    coord.fill('0,0,4,0;3,0,-1,0')
    expect(card).to_contain_text('Line 2 repeats line 1')
    coord.fill('0,0,4,0;2,1,2,3')
    click(panel,'Use equal shares')
    line = panel.get_by_role('textbox',name='Weight for line 1')
    line.fill('3')
    coord.fill('1,0,2,0;2,1,2,3')
    expect(line).to_have_value('3')
    assert snapshot()[0]['plotGrading']==dict(rule,tolerance=.5)
    assess('(-2,0),(0,0)',6)
    policy.select_option('all')
    tool.select_option('vector')
    coord.fill('0,0,4,0;4,0,0,0')
    expect(coord).to_have_attribute('aria-invalid','false')
    expect(panel).to_contain_text('tail and arrowhead')
    policy.select_option('mark')
    vector = panel.get_by_role('textbox',name='Weight for vector 1')
    vector.fill('3')
    expect(panel).to_contain_text('3/4 · 6 points')
    final = snapshot()[0]
    assert final['plotGrading']==dict(rule,tolerance=.5)
    assess('(0,0),(4,0)',6)
    assess('(4,0),(0,0)',2)
    click(card,'Duplicate')
    expect(cards).to_have_count(3)
    copy = cards.nth(1)
    copy.get_by_role('textbox',name='Weight for vector 1').fill('1')
    saved,clone,untouched = snapshot()
    assert saved==final and clone['plotGrading']['weights']==[1,1] and untouched==other
    typ = copy.get_by_role('combobox',name='Type',exact=True)
    dialogs = []
    def answer(dialog):
        dialogs.append(dialog.message)
        if len(dialogs)==1:
            dialog.dismiss()
        else:
            dialog.accept()
    page.on('dialog',answer)
    typ.select_option('essay')
    expect(typ).to_have_value('plot')
    assert snapshot()[1]==clone
    typ.select_option('essay')
    assert 'plotGrading' not in snapshot()[1]
    assert len(dialogs)==2 and all('remove the saved plot grading' in msg for msg in dialogs)
    typ.select_option('plot')
    expect(copy.get_by_role('textbox',name='Weight for vector 1')).to_have_value('1')
    saved,restored,untouched = snapshot()
    assert restored['plotGrading']==clone['plotGrading'] and saved==final
    typ.select_option('essay')
    assert 'plotGrading' not in snapshot()[1]
    page.locator('#studio-undo-draft').click()
    expect(typ).to_have_value('plot')
    assert snapshot()[1]['plotGrading']==clone['plotGrading']
    page.remove_listener('dialog',answer)
    policy.select_option('standard')
    assert 'plotGrading' not in snapshot()[0]
    # Reopen the same published snapshot as a read-only teacher, then
    # request a new authoring draft without modifying that assessment.
    doc = {'title':'Published','questions':[final],'published':[42]}
    page.reload()
    expect(card.locator('summary').filter(has_text='Prompt, answers and rubric')).to_be_visible()
    card.locator('summary').filter(has_text='Prompt, answers and rubric').click()
    expect(card).to_contain_text('Vector 1 · (0, 0) → (4, 0) · 3/4 · 6 points')
    expect(card).to_contain_text('Within 0.5 grid units')
    expect(panel).to_have_count(0)
    click(card,'Copy to new draft')
    expect(vector).to_have_value('3')
    assert snapshot()[0]['plotGrading']==final['plotGrading']
    if paper:
        print_and_reopen(page,paper)
    assert not errors, errors
    context.close()


if __name__ == '__main__':
    with sync_playwright() as p:
        name = os.getenv('BROWSER','chromium')
        browser = getattr(p,name).launch()
        for width in [320,1180]:
            exercise(browser,width)
            print(name,width,'plot grading controls, V2 scores and saved teacher rubric passed.')
        browser.close()
