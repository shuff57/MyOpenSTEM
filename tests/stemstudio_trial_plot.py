"""Real Studio plot preview and V2 trial grader. All URLs stay in this fixture."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_plot_precision import pixels

PHP = r"""
require 'includes/sanitize.php';
require 'includes/stemstudiotrial.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('x',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$p=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>$p['entry']??1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$result=isset($p['responses']) ? stemStudioTrial($DBH,$p['item'],$p['responses'],true)
    : stemStudioCheckDraft($DBH,$p['draft'],true);
echo json_encode($result,JSON_THROW_ON_ERROR);
"""


def engine(**payload):
    run = subprocess.run([os.getenv('PHP_BIN', 'php'), '-r', PHP], cwd=ROOT, input=json.dumps(payload),
                         capture_output=True, text=True, timeout=15)
    assert not run.returncode and not run.stderr, (run.stderr, run.stdout)
    return json.loads(run.stdout)


def exercise(browser, width):
    mobile = width == 320
    context = browser.new_context(viewport={'width': width, 'height': 900}, has_touch=mobile, service_workers='block')
    page = context.new_page()
    page.set_default_timeout(6000)
    errors, attempts, held, saves = [], [], [], []
    hold = offline = keyboard = False
    page.on('pageerror', lambda error: errors.append(str(error)))
    doc = {'title': 'Plots', 'questions': [dict(type='plot', plotMode=mode, prompt='Draw the indicated '+mode+'.',
           coordinates='1,2' if mode == 'dot' else '1,2,3,4', points=3) for mode in ['dot','line','lineseg','vector']]}
    marks = [(-10,-10,-7,-3), (10,10,6,8), (-6,5,4,-4), (8,-10,-3,9)]
    doc['questions'].append(dict(type='plot', plotMode='lineseg', points=7, prompt='Draw four segments.',
        coordinates=';'.join(','.join(map(str,row)) for row in marks)))
    doc['questions'].append(dict(doc['questions'][0], prompt='Draw another point.', coordinates='-1,-2'))
    for original in doc['questions'][:4]:
        doc['questions'].append(dict(original, plotGrading={'scoring':'all','tolerance':0}))
    checks = engine(draft=doc)
    assert all('html' in c for c in checks), checks
    template = page_html()

    def serve(route):
        request = route.request
        url = urlsplit(request.url)
        if url.hostname != 'studio.test':
            errors.append('External request '+request.url)
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=template)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={'draft': {'document': doc, 'revision': 1},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                        'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            post = request.post_data_json
            if action == 'previewItem':
                result = engine(draft={'title':'Live', 'questions':[post['item']]}, entry=0 if keyboard else 1)
                return route.fulfill(json={'check':result[0]})
            if action == 'autosave':
                saves.append(post['draft'])
                return route.fulfill(json={'revision':len(saves)+1})
            if action == 'check':
                return route.fulfill(json={'checks':checks})
            if action == 'trialItem':
                attempts.append(post)
                score = engine(**post)
                if hold:
                    held.append((route, score))
                    return
                return route.fulfill(json=score)
            errors.append('Unexpected API call '+action)
            return route.abort()
        if offline and url.path == '/javascript/drawing.js':
            return route.abort()
        path = (ROOT / url.path.lstrip('/')).resolve()
        if path.is_relative_to(ROOT) and path.is_file():
            return route.fulfill(path=path)
        return route.abort()

    def click(area, name):
        b = area.get_by_role('button', name=name, exact=True)
        b.tap() if mobile else b.click()

    def field(area):
        return area.locator('[data-trial-field="qn0"]')

    def status(area):
        return area.locator('.studio-trial [role="status"]')

    def plot(area, x, y):
        canvas = area.frame_locator('iframe').locator('#canvas0')
        canvas.evaluate("el=>el.scrollIntoView({block:'center'})")
        size = canvas.bounding_box()
        target = (size['x']+size['width']*(225+x*22)/450, size['y']+size['width']*(225-y*22)/450)
        page.touchscreen.tap(*target) if mobile else page.mouse.click(*target)

    def score(area, text):
        before = len(attempts)
        click(area, 'Check trial score')
        expect(status(area)).to_contain_text(text)
        assert len(attempts) == before+1
        assert attempts[-1]['responses'] == {'qn0':field(area).input_value()}

    context.route('**/*', serve)
    page.goto('https://studio.test/course/stemstudio.php')
    live = page.locator('#studio-live')
    expect(live.frame_locator('iframe').get_by_role('button', name='Enter coordinates')).to_be_visible()
    # The live panel has two scroll containers. A visible iframe can
    # still have both end ticks or the newly focused field clipped off.
    def in_view(selector):
        page.wait_for_function('''selector=>{
            const frame=document.querySelector('#studio-live iframe'), doc=frame.contentDocument;
            const node=doc.querySelector(selector);
            if (!node || (node.tagName==='INPUT' && (document.activeElement!==frame || doc.activeElement!==node))) return false;
            const r=frame.getBoundingClientRect(), s=r.width/doc.documentElement.clientWidth;
            const box=node.getBoundingClientRect(), y=r.top+s*box.top;
            const panels=['studio-live','studio-outline'].map(id=>document.getElementById(id).getBoundingClientRect());
            return y>=Math.max(0,...panels.map(p=>p.top)) &&
                y+s*box.height<=Math.min(innerHeight,...panels.map(p=>p.bottom));
        }''', arg=selector)
    page.set_viewport_size({'width':width,'height':740})
    click(live, 'Show full grid')
    in_view('#canvas0')
    live_frame = live.frame_locator('iframe')
    live_frame.get_by_role('button', name='Enter coordinates').press('Enter')
    in_view('.a11ydrawpts')
    live_frame.locator('.a11ydrawpts').fill('(-10,-10)')
    live_frame.get_by_role('button', name='Add point').press('Enter')
    in_view('.a11ydrawrow:nth-child(2) input')
    live_frame.locator('.a11ydrawpts').last.fill('(10,10)')
    page.set_viewport_size({'width':1180 if mobile else 320,'height':650})
    in_view('.a11ydrawrow:nth-child(2) input')
    expect(live_frame.locator('.a11ydrawpts').first).to_have_value('(-10,-10)')
    click(live, 'Reset response')
    # After a reset, focus returns to the fresh row. Resize while
    # switching input methods in the nested, scrolling live panel.
    in_view('.a11ydrawpts')
    live_frame.get_by_role('button', name='Draw on grid').press('Enter')
    page.set_viewport_size({'width':width,'height':900})
    click(live, 'Show full grid')
    in_view('#canvas0')
    plot(live, 1, 2)
    score(live, '3 of 3 points')
    for _ in range(2):
        live_frame.get_by_role('button', name='Enter coordinates').press('Enter')
        in_view('.a11ydrawpts')
        expect(live_frame.locator('.a11ydrawpts')).to_have_value('(1,2)')
        live_frame.get_by_role('button', name='Draw on grid').press('Enter')
        expect(field(live)).to_have_value(';;(247,181);;;;;;')
        in_view('#canvas0')
    if mobile:
        # Reset and start with a mouse before the previous touch's 350ms
        # suppression timer expires. Reproduce the exact event order in one
        # task so a slow browser cannot accidentally miss this transition.
        live.evaluate('''area=>{
            const win=area.querySelector('iframe').contentWindow;
            const canvas=win.document.getElementById('canvas0');
            const reset=()=>area.querySelector('[data-trial-field="qn0"]')
                .dispatchEvent(new Event('stemstudio:trialreset'));
            reset();
            const {left,top,width}=canvas.getBoundingClientRect(),scale=width/450;
            const finger={pageX:left+225*scale,pageY:top+225*scale};
            for (const type of ['touchstart','touchend']) {
                const event=new win.Event(type,{bubbles:true,cancelable:true});
                Object.defineProperties(event,{
                    touches:{value:type==='touchstart'?[finger]:[]},
                    changedTouches:{value:[finger]}
                });
                canvas.dispatchEvent(event);
            }
            reset();
            for (const type of ['mousemove','mousedown','mouseup']) {
                canvas.dispatchEvent(new win.MouseEvent(type,{
                    bubbles:true,cancelable:true,clientX:left+247*scale,clientY:top+181*scale
                }));
            }
        }''')
        expect(field(live)).to_have_value(';;(247,181);;;;;;')
        assert not errors, errors
    page.locator('#studio-check').click()
    cards = page.locator('#studio-preview article')
    expect(cards).to_have_count(len(checks))
    for area in cards.all():
        expect(area.frame_locator('iframe').get_by_role('button', name='Enter coordinates')).to_be_visible()
        expect(field(area)).to_have_value('')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    for i, mode in enumerate(['dot','line','lineseg','vector']):
        area = cards.nth(i)
        frame = area.frame_locator('iframe')
        assert frame.locator('#qn0').input_value() in ['', ';;;;;;;;']
        assert frame.locator('body').evaluate('body=>!body.innerText.includes("1,2,3,4")')
        assert frame.locator('body').evaluate('body=>typeof imathasDraw.pendingPlot==="function" && !!canvases[0].studioPlot')
        assert area.evaluate("el=>el.querySelector('.studio-question-preview').scrollWidth <= el.clientWidth+1")
        score(area, '0 of 3 points')
        plot(area, 1, 2)
        if mode != 'dot':
            click(frame, 'Enter coordinates')
            expect(frame.get_by_role('alert')).to_contain_text('second point')
            click(frame, 'Undo')
            expect(frame.get_by_role('alert')).to_have_count(0)
            expect(field(area)).to_have_value('')
            plot(area, 1, 2)
            before = len(attempts)
            click(area, 'Check trial score')
            expect(status(area)).to_contain_text('second point')
            assert len(attempts) == before
            plot(area, 3, 4)
        score(area, '3 of 3 points')
        plot(area, -3, -1)
        if mode != 'dot':
            expect(status(area)).to_contain_text('second point')
            plot(area, -1, -3)
        score(area, '1.5 of 3 points')
        if mode != 'dot':
            plot(area, 6, 7)
            expect(status(area)).to_contain_text('second point')
        click(area, 'Reset response')
        expect(field(area)).to_have_value('')
        click(frame, 'Enter coordinates')
        entry = frame.locator('input.a11ydrawpts')
        expect(entry).to_have_count(1)
        pair = '' if mode == 'dot' else ',(3,4)'
        entry.fill('(1/1,1+1)'+pair)
        entry.press('Enter')
        score(area, '3 of 3 points')
        assert '1+1' in field(area).input_value()
        if i == 0:
            click(frame, 'Add point')
            entry.last.fill('(-2,-1)')
            score(area, '1.5 of 3 points')
            frame.locator('.a11ydrawrow button').last.click()
            score(area, '3 of 3 points')
        entry.fill('(1,2,9)'+pair)
        before = len(attempts)
        # An assistive keyboard action may leave focus in the field.
        area.get_by_role('button',name='Check trial score').evaluate('button=>button.click()')
        expect(entry).to_have_attribute('aria-invalid', 'true')
        expect(status(area)).to_contain_text('Check the coordinates')
        assert len(attempts) == before
        entry.fill('(−4,2)'+pair)
        score(area, '0 of 3 points')
        click(area, 'Reset response')
        expect(entry).to_have_value('')
        click(frame, 'Draw on grid')
        assert not errors, errors
    # Negative and positive limits must map to 5 and 445 even after
    # scrolling. The V2 grade is the fraction of four matching objects.
    segments = cards.nth(4)
    expected = []
    for (x,y,u,v), points in zip(marks, ('1.75','3.5','5.25','7')):
        for a,b in ((x,y),(u,v)):
            segments.locator('iframe').evaluate("f=>f.scrollIntoView({block:'center'})")
            plot(segments, a, b)
        expected.append(f'(5.3,{225+x*22},{225-y*22},{225+u*22},{225-v*22})')
        expect(field(segments)).to_have_value(';;;;;;'+','.join(expected)+';;')
        score(segments, points+' of 7 points')
    # A second question has the same native qn0 and a different key.
    one, two = cards.first, cards.nth(5)
    plot(one, 1, 2)
    plot(two, 1, 2)
    score(one, '3 of 3 points')
    score(two, '0 of 3 points')
    click(two, 'Reset response')
    expect(status(one)).to_contain_text('3 of 3 points')
    plot(two, -1, -2)
    score(two, '3 of 3 points')
    assert field(one).input_value() != field(two).input_value()
    assert not saves, 'Trial drawing should not change the draft'
    # The native payload does not change on a first endpoint. A score
    # already in flight must still become stale as soon as that mark starts.
    line = cards.nth(1)
    plot(line, 1, 2)
    plot(line, 3, 4)
    hold = True
    click(line, 'Check trial score')
    expect(status(line)).to_contain_text('Checking')
    plot(line, 4, -3)
    expect(status(line)).to_contain_text('second point')
    assert len(held) == 1
    hold = False
    route, result = held.pop()
    with page.expect_response(lambda response: 'trialItem' in response.url):
        route.fulfill(json=result)
    expect(status(line)).to_contain_text('second point')
    click(line, 'Reset response')
    score(line, '0 of 3 points')
    # Same native packets in both input modes. An exact key must still
    # reject a near miss that happens to land on the same rounded pixel.
    for i, mode in enumerate(['dot','line','lineseg','vector']):
        area = cards.nth(6+i)
        frame = area.frame_locator('iframe')
        pair = '' if mode == 'dot' else ',(3,4)'
        entry = frame.locator('.a11ydrawpts').first
        sample = (313,115) if mode == 'line' else (247,181)
        blank = pixels(frame, *sample)
        click(frame, 'Enter coordinates')
        entry.fill('(1.01,2)'+pair)
        entry.press('Enter')
        score(area, '0 of 3 points')
        nearby = field(area).input_value()
        click(frame, 'Draw on grid')
        expect(frame.locator('#plot-status-0')).to_contain_text('(1.01,2)')
        expect(field(area)).to_have_value(nearby)
        score(area, '0 of 3 points')
        click(frame, 'Enter coordinates')
        expect(entry).to_have_value('(1.01,2)'+pair)
        entry.fill('(1px,2)'+pair)
        click(frame, 'Draw on grid')
        expect(entry).to_have_attribute('aria-invalid','true')
        exact = '(1/3,4/3),(2/3,5/3)' if mode=='line' else '(sqrt(1),2)'+pair
        entry.fill(exact)
        entry.press('Enter')
        score(area, '3 of 3 points')
        original = field(area).input_value()
        assert pixels(frame, *sample) != blank, (mode, 'missing keyboard preview')
        click(frame, 'Draw on grid')
        assert pixels(frame, *sample) != blank, (mode, 'lost on grid')
        plot(area, -7, 4)
        if mode != 'dot':
            plot(area, -6, 2)
        assert exact in field(area).input_value()
        score(area, '0 of 3 points')
        click(frame, 'Undo')
        expect(field(area)).to_have_value(original)
        click(frame, 'Redo')
        assert exact in field(area).input_value() and field(area).input_value()!=original
        click(frame, 'Erase')
        plot(area, -7, 4)
        expect(field(area)).to_have_value(original)
        click(frame, 'Clear all')
        expect(field(area)).to_have_value('')
        assert pixels(frame, *sample) == blank, (mode, 'stale after clearing')
        click(frame, 'Undo')
        score(area, '3 of 3 points')
        click(frame, 'Enter coordinates')
        expect(entry).to_have_value(exact)
        click(area, 'Reset response')
        expect(entry).to_have_value('')
        expect(frame.get_by_role('button',name='Undo')).to_be_disabled()
        expect(frame.get_by_role('button',name='Redo')).to_be_disabled()
    assert not saves
    # Changing the key replaces the live preview. The old response must
    # not survive or earn credit for the new, identically numbered field.
    key = page.locator('#studio-draft-questions [data-review-field="coordinates"]').first
    keyboard = True
    key.fill('2,-3')
    expect(live.frame_locator('iframe').get_by_role('button', name='Draw on grid')).to_be_visible()
    expect(field(live)).to_have_value('')
    expect(key).to_be_focused()
    entry = live.frame_locator('iframe').locator('.a11ydrawpts')
    entry.fill('(1,2)')
    score(live, '0 of 3 points')
    entry.fill('(Math.sqrt(4),−3)')
    score(live, '3 of 3 points')
    assert attempts[-1]['item']['coordinates'] == '2,-3'
    # A missing player fails closed, with no fallback to a blank answer.
    offline = True
    key.fill('1,2')
    expect(live).to_contain_text('plotting grid could not load')
    before = len(attempts)
    click(live, 'Check trial score')
    expect(status(live)).to_contain_text('plotting grid could not load')
    assert len(attempts) == before
    for saved in saves:
        assert all(';;' not in json.dumps(item) for item in saved['questions'])
    assert not errors, errors
    print(width, 'px', len(attempts), 'V2 trial scores')
    context.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.getenv('BROWSER', 'chromium')).launch()
        for width in (1180,320):
            exercise(browser, width)
        browser.close()
