"""Test the actual compiled V2 student app against an isolated SQLite class.

PHP_BIN=php BROWSER=chromium python -B tests/stemstudio_sketch_v2.py

Requires the PHP extensions used by stemstudio_gradebook.php and Playwright.
No HTTP server or installed site. Login, CSRF, and the course header are
outside the fixture. Browser requests cannot leave the local route handler.
"""
from contextlib import contextmanager
from email import policy
from email.parser import BytesParser
import json
import os
import re
from pathlib import Path
import subprocess
from urllib.parse import parse_qsl, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_sketch_browser import board, button, full_stroke, tap_point

ROOT = Path(__file__).resolve().parents[1]
URL = 'https://studio.test/assess2/index.php?cid=3&aid=44'
# The local scripts and startup globals from header.php and assess2/index.php.
SHELL = """<!doctype html><html lang="en">
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<script src="/javascript/jquery.min.js"></script>
<script>var imasroot='',staticroot='',cid=3,usertype=0,uselocaljs=true;
var APIbase=location.origin+'/assess2/',inTreeReader=0,exiturl='/course/course.php?cid=3';</script>
<script src="/javascript/general.js"></script>
<script src="/javascript/ASCIIMathTeXImg_min.js"></script>
<script>var usingASCIIMath=false, AMnoMathML=true, MathJaxCompatible=false, mathRenderer='Image';
function rendermathnode(el,callback){ AMprocessNode(el); }</script>
<script src="/javascript/mathparser_min.js"></script>
<script src="/javascript/ASCIIsvg_min.js"></script>
<script>var usingASCIISvg=true;</script>
<link rel="stylesheet" href="/assess2/vue/css/style.css">
<script src="/mathquill/mathquill.min.js"></script>
<script src="/javascript/assess2_min.js"></script>
<link rel="stylesheet" href="/mathquill/mathquill-basic.css">
<link rel="stylesheet" href="/mathquill/mqeditor.css">
<body><div id="app" data-paper-theme="on"></div>
<script type="module" src="/assess2/vue/js/index.js"></script>
<div id="ehdd" style="display:none"><span id="ehddtext"></span></div><div id="eh"></div>
"""


def form(request):
    body = request.post_data_buffer
    if not body:
        return {}
    kind = request.headers['content-type']
    if kind.startswith('application/x-www-form-urlencoded'):
        return dict(parse_qsl(body.decode(), keep_blank_values=True))
    assert kind.startswith('multipart/form-data'), kind
    message = BytesParser(policy=policy.default).parsebytes(
        b'Content-Type: ' + kind.encode() + b'\r\nMIME-Version: 1.0\r\n\r\n' + body)
    fields = {}
    for part in message.iter_parts():
        name = part.get_param('name', header='content-disposition')
        assert name and not part.get_filename() and name not in fields, name
        fields[name] = part.get_payload(decode=True).decode()
    return fields


@contextmanager
def assessment(browser, width, mode):
    proc = subprocess.Popen([os.environ.get('PHP_BIN', 'php'), '-d', 'allow_url_fopen=0',
                             '-d', 'display_errors=stderr', 'tests/stemstudio_sketch_v2.php', mode],
                            cwd=ROOT, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
    errors, calls = [], []

    def api(endpoint, query=None, body=None):
        print(json.dumps([endpoint, query or {}, body or {}]), file=proc.stdin, flush=True)
        line = proc.stdout.readline()
        assert line, f'No PHP fixture response for {endpoint}'
        result = json.loads(line)
        if endpoint != 'review':
            assert 'error' not in result, result.get('error')
            assert 'Private ' not in json.dumps(result), 'Rubric exposed'
            calls.append((endpoint, body, result))
        return result

    def route_request(route):
        req, url = route.request, urlsplit(route.request.url)
        try:
            assert (url.scheme, url.netloc) == ('https', 'studio.test')
            if url.path == '/assess2/index.php':
                return route.fulfill(content_type='text/html', body=SHELL)
            if url.path == '/assess2/releaseclaim.php':
                # A timed visit sends a pagehide beacon on reload. This
                # single-learner fixture has no external session claim.
                assert req.method == 'POST' and dict(parse_qsl(url.query)).get('aid') == '44'
                assert not req.post_data_buffer
                return route.fulfill(json={'ok': 1})
            if url.path in ('/assess2/loadassess.php', '/assess2/startassess.php',
                            '/assess2/autosave.php', '/assess2/scorequestion.php', '/assess2/getscores.php'):
                endpoint = Path(url.path).stem
                assert req.method == ('GET' if endpoint in ('loadassess','getscores') else 'POST')
                return route.fulfill(json=api(endpoint, dict(parse_qsl(url.query)), form(req)))
            path = (ROOT / url.path.lstrip('/')).resolve()
            assert path.is_relative_to(ROOT) and path.is_file()
            assert path.suffix in ('.js', '.css', '.woff', '.woff2', '.png', '.svg', '.gif', '.ttf')
            return route.fulfill(path=path)
        except Exception as exc:
            errors.append((url.path, repr(exc)))
            return route.abort()

    def handle_dialog(dialog):
        if dialog.type == 'beforeunload':
            return dialog.accept()
        errors.append(f'Unexpected {dialog.type} dialog')
        dialog.dismiss()

    # Firefox and some WebKit builds refuse the initial navigation before
    # interception in offline mode. All requests must still use the local
    # files or the in-memory fixture above. Nothing is forwarded.
    context = browser.new_context(offline=browser.browser_type.name == 'chromium',
                                  has_touch=True, service_workers='block',
                                  viewport={'width': width, 'height': 800})
    context.route('**/*', route_request)
    page = context.new_page()
    page.set_default_timeout(6500)
    page.on('pageerror', lambda exc: errors.append(str(exc)[:250]))
    page.on('dialog', handle_dialog)
    page.clock.install()
    try:
        yield page, calls, api
    finally:
        context.close()
        proc.stdin.close()
        proc.stdout.close()
        assert proc.wait(timeout=10) == 0, 'Fixture process failed'
        assert not errors, errors


def start(page, action='Start', timed=False):
    page.goto(URL)
    button(page, action).click()
    if timed:
        button(page.get_by_role('alertdialog'), 'Start').click()
    expect(board(page, 0)).to_be_visible()
    expect(board(page, 1)).to_be_visible()
    expect(page.locator('#qn0')).to_have_attribute('data-studio-sketch', 'freehand')
    expect(page.locator('#qn2000')).to_have_attribute('data-studio-sketch', 'line')


def check_review(api, answers):
    # This is a second, teacher-only PHP request after the real learner POST.
    free, mixed = api('review')
    for q, name, weight in [(free, 'qn0', 2), (mixed, 'qn2000', 3)]:
        assert q['try'] == 1 and not q.get('errors')
        drawing = q['parts'][0]
        assert drawing['points_possible'] == weight
        assert drawing['req_manual'] and drawing['score'] == 0
        assert q['other_tries'][0][0][:2] == ['draw', answers[name]], name
    number = mixed['parts'][1]
    assert not number['req_manual'] and number['score'] == number['points_possible'] == 1


def current(page):
    return {name: page.locator('#' + name).input_value() for name in ('qn0', 'qn2000', 'qn2001')}


def check_submission(page, calls, api, answers, by_question=False):
    if by_question:
        for name in answers:
            expect(page.locator('#' + name)).to_be_disabled()
        expect(button(page, 'Clear')).to_have_count(0)
        assert current(page) == answers
    else:
        expect(page.get_by_text('Your work is turned in.', exact=False)).to_be_visible()
        assert 'Recorded Score:' not in page.locator('body').inner_text()
    submissions = [(post, result) for action, post, result in calls if action == 'scorequestion']
    assert len(submissions) == (2 if by_question else 1)
    sent = []
    for post, result in submissions:
        assert not result.get('scoreerrors') and result['showscores'] == 'none'
        if not by_question:
            assert post['endattempt'] == 'true' and not result['has_active_attempt']
            assert result.get('score') is None, 'Hidden total sent to the browser'
        questions = result['questions']
        for question in questions.values() if isinstance(questions, dict) else questions:
            assert 'score' not in question and 'ans' not in question.get('jsparams', {})
        for name in answers.keys() & post.keys():
            assert post[name] == answers[name], f'{name} changed before submit'
            sent.append(name)
    assert sorted(sent) == sorted(answers)
    check_review(api, answers)
    if not by_question:
        # The completed response includes detail and a deliberately hidden
        # total. A direct reload has only launch settings until getscores.
        assert not [op for op, _, _ in calls if op == 'getscores']
        assert '#/summary' in page.url
        page.reload()
        expect(page.get_by_text('Your work is turned in.', exact=False)).to_be_visible()
        page.clock.fast_forward(500)
        scores = [data for op, _, data in calls if op == 'getscores']
        assert len(scores) == 1 and scores[0]['score'] is None
        assert len(scores[0]['questions']) == 2
        assert not any('score' in q for q in scores[0]['questions'])
        body = page.locator('body').inner_text()
        assert 'Recorded Score:' not in body and '0%' not in body and 'NaN' not in body


def manual(browser, width, mode):
    by_question = mode == 'by_question'
    with assessment(browser, width, mode) as (page, calls, api):
        start(page)
        free, line = board(page), board(page, 1)
        # The accessible name ends with a hidden question number.
        questions = page.get_by_role('button', name=re.compile(r'^(Check|Save|Submit) answer\b|^(Check|Save|Submit) all parts\b', re.I))
        submit_all = button(page, 'Turn in').first
        page.locator('#qn2001').fill('2')

        # Even with the numeric part answered, a single tap must not consume
        # the attempt. A second submit with a pending text edit returns focus.
        tap_point(line, 90, 59)
        (questions.nth(1) if by_question else submit_all).click()
        expect(line.locator('svg')).to_be_focused()
        expect(line.get_by_role('status')).to_contain_text('Finish the line')
        expect(line.get_by_role('status')).to_be_in_viewport()
        button(line, 'Undo').click()
        free.locator('summary').first.click()
        field = free.locator('textarea')
        field.fill('(1,1),')
        (questions.first if by_question else submit_all).click()
        expect(field).to_be_focused()
        expect(field).to_have_attribute('aria-invalid', 'true')
        expect(free.get_by_role('status')).to_contain_text('Only completed marks are saved')
        expect(page.get_by_role('alertdialog')).to_have_count(0)
        assert current(page) == {'qn0': '', 'qn2000': '', 'qn2001': '2'}

        # Reach the drawing limit and preserve both decimal coordinates and
        # the exact text through the bundled pre-submit parser and FormData.
        coordinates = full_stroke()
        field.fill(coordinates)
        line.locator('summary').first.click()
        line.locator('textarea').fill('(0,0),(.02,.05)')
        answers = current(page)
        assert len(answers['qn0'].encode()) == 49152 and coordinates in answers['qn0']
        assert answers['qn2000'] == ';;;;;;(5,125,125,125.6,123.5);;;;[5,"(0,0),(.02,.05)"]'
        assert answers['qn2001'] == '2'
        # The app saves a few seconds after each change, so the answers may
        # arrive in more than one request.
        for _ in range(100):
            saved = {k: v for _, post, _ in calls[2:] for k, v in post.items()}
            if all(saved.get(k) == v for k, v in answers.items()):
                break
            page.clock.fast_forward(1_000)
            page.wait_for_timeout(100)
        expect(page.get_by_text('Progress saved', exact=True)).to_be_visible()
        ops = [op for op, _, _ in calls]
        assert ops[:2] == ['loadassess', 'startassess'] and ops[2:] and set(ops[2:]) == {'autosave'}, ops
        assert all(reply['autosave'] == 'done' for _, _, reply in calls[2:])
        assert all(saved.get(k) == v for k, v in answers.items()), (answers, saved)

        # New document, new Vue store and the same SQLite attempt.
        start(page, 'Resume')
        assert current(page) == answers
        assert calls[-1][0] == 'startassess'
        restored = calls[-1][2]['questions']
        assert [q['try'] for q in restored] == [0, 0]
        assert [q['usedautosave'] for q in restored] == [[0], [0, 1]]
        expect(free.get_by_role('status')).to_contain_text('1500 of 1500')
        expect(line.get_by_role('status')).to_contain_text('1 line')

        if by_question:
            # An unfinished line belongs to Q2. Q1 can still be submitted.
            tap_point(line, 72, 102)
            expect(line.get_by_role('status')).to_contain_text('First point')
            questions.first.click()
            expect(page.locator('#qn0')).to_be_disabled()
            expect(questions).to_have_count(1)
            questions.first.click()
            expect(line.locator('svg')).to_be_focused()
            button(line, 'Undo').click()
            assert current(page) == answers
            questions.first.click()
        else:
            submit_all.click()
            button(page.get_by_role('alertdialog'), 'Turn in').click()
        check_submission(page, calls, api, answers, by_question)
    print(width, mode, 'pending marks, autosave, resume, submit and manual review passed', flush=True)


def timeout(browser):
    # Advance only the browser timer. The PHP server still enforces ordinary
    # access and scoring rules, without an artificial post-deadline request.
    with assessment(browser, 320, 'timed') as (page, calls, api):
        start(page, timed=True)
        page.locator('#qn2001').fill('2')
        # Complete both sketches through the actual pointer controls. Each
        # unfinished edit below must leave the last completed drawing intact.
        free, line = board(page), board(page, 1)
        canvas = free.locator('svg')
        canvas.scroll_into_view_if_needed()
        rect = canvas.bounding_box()
        x, y = rect['x'] + rect['width'] / 2, rect['y'] + rect['height'] / 2
        page.mouse.move(x-30, y-20)
        page.mouse.down()
        page.mouse.move(x+30, y-20, steps=4)
        page.mouse.move(x-30, y+20, steps=4)
        page.mouse.up()
        tap_point(line, 95, 65)
        tap_point(line, 215, 185)
        answers = current(page)
        assert answers['qn0'].startswith('(') and answers['qn0'].endswith(';;;;;;;;')
        assert answers['qn2000'] == ';;;;;;(5,95,65,215,185);;;;[5,"(-1,2),(3,-2)"]'
        button(free, 'Undo').tap()
        assert page.locator('#qn0').input_value() == ''
        button(free, 'Redo').tap()
        free.locator('summary').first.click()
        free.locator('textarea').fill('(3,')
        tap_point(line, 66, 110)
        expect(free.locator('textarea')).to_have_attribute('aria-invalid', 'true')
        expect(line.get_by_role('status')).to_contain_text('First point')
        assert current(page) == answers
        page.clock.fast_forward(21_000)
        page.clock.fast_forward(1_200)
        check_submission(page, calls, api, answers)
    print('Timed submit kept completed work despite unfinished edits', flush=True)


if __name__ == '__main__':
    with sync_playwright() as playwright:
        browser = getattr(playwright, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            for mode in ('by_question', 'by_assessment'):
                manual(browser, width, mode)
        timeout(browser)
        browser.close()
