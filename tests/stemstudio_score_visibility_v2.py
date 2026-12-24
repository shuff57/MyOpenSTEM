"""Offline V2 student, Show Work and teacher/learner gradebook regression.

PHP_BIN=php BROWSER=chromium python -B tests/stemstudio_score_visibility_v2.py

Uses the local compiled bundles and stemstudio_gradebook.php. Authentication,
CSRF and course navigation are outside the fixture. No browser traffic leaves
the route handler. No installed application or web server is required.
"""
from contextlib import contextmanager
import json
import os
from pathlib import Path
import re
import subprocess
from urllib.parse import parse_qsl, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_sketch_browser import board, button, enter
from stemstudio_sketch_v2 import ROOT, SHELL, URL, form, start

GRADEBOOK = 'https://studio.test/assess2/gbviewassess.php?cid=3&aid=44&uid=200'
GRADEBOOK_SHELL = SHELL.replace('/js/index.js', '/js/gbviewassess.js').replace(
    '<body>', '<script src="/javascript/rubric_min.js"></script>'
    '<script src="/javascript/gb-scoretools.js"></script><body>')
# (score setting, show work: 2 per question or 10 combined, gradebook rule, width)
CASES = [('none', 2, 'manual', 320), ('never', 10, 'manual', 1180),
         ('', 2, 'manual', 320), ('total', 2, 'manual', 1180),
         ('at_end', 10, 'after_take', 320), ('during', 2, 'after_take', 1180),
         ('none', 10, 'after_take', 320)]


@contextmanager
def classroom(browser, policy, work, release, width):
    proc = subprocess.Popen([os.environ.get('PHP_BIN', 'php'), '-d', 'allow_url_fopen=0',
                             '-d', 'display_errors=stderr', str(Path(__file__).with_suffix('.php')),
                             policy, str(work), release], cwd=ROOT, stdin=subprocess.PIPE,
                            stdout=subprocess.PIPE, text=True)
    contexts, errors, responses = [], [], {}

    def api(actor, endpoint, query=None, data=None):
        print(json.dumps([actor, endpoint, query or {}, data or {}]), file=proc.stdin, flush=True)
        line = proc.stdout.readline()
        assert line, f'No PHP response for {endpoint}'
        response = json.loads(line)
        assert 'error' not in response, (endpoint, response.get('error'))
        if actor == 200:
            assert 'Private ' not in line, 'Teacher criterion exposed'
            responses[endpoint] = response
        return response

    def new_page(actor):
        def serve(route):
            request, url = route.request, urlsplit(route.request.url)
            try:
                assert (url.scheme, url.netloc) == ('https', 'studio.test')
                if url.path == '/assess2/index.php':
                    assert actor == 200
                    return route.fulfill(content_type='text/html', body=SHELL)
                if url.path == '/assess2/gbviewassess.php':
                    shell = GRADEBOOK_SHELL.replace('usertype=0', 'usertype=2') if actor == 80 else GRADEBOOK_SHELL.replace(
                        'usertype=0', 'usertype=0,stemOwnWork=true')  # gbviewassess.php sets this for a learner
                    return route.fulfill(content_type='text/html', body=shell)
                if url.path in ('/assess2/loadassess.php', '/assess2/startassess.php',
                                '/assess2/scorequestion.php', '/assess2/savework.php', '/assess2/autosave.php',
                                '/assess2/getscores.php', '/assess2/gbloadassess.php'):
                    reply = api(actor, Path(url.path).stem, dict(parse_qsl(url.query)), form(request))
                    return route.fulfill(json=reply)
                path = (ROOT / url.path.lstrip('/')).resolve()
                assert path.is_relative_to(ROOT) and path.is_file()
                assert path.suffix in ('.js', '.css', '.woff', '.woff2', '.png', '.svg', '.gif', '.ttf')
                return route.fulfill(path=path)
            except Exception as exc:
                errors.append((url.path, repr(exc)))
                return route.abort()

        # Firefox and some WebKit builds block navigation before the
        # handler runs in offline mode. Intercept every request below.
        context = browser.new_context(offline=browser.browser_type.name == 'chromium',
                                      service_workers='block', viewport={'width': width, 'height': 800})
        contexts.append(context)
        context.route('**/*', serve)
        page = context.new_page()
        page.set_default_timeout(7500)
        page.on('pageerror', lambda exc: errors.append(str(exc)[:250]))
        return page

    try:
        yield new_page, api, responses
    finally:
        for context in contexts:
            context.close()
        proc.stdin.close()
        proc.stdout.close()
        assert proc.wait(timeout=10) == 0, 'Fixture process failed'
        assert not errors, errors


def enter_work(page, work):
    page.wait_for_url('**#/showwork')
    expected = {'swgen': 'Show work here by typing it or attaching a file or picture'} if work == 10 else {
        'sw0': 'Work for question 1', 'sw1': 'Work for question 2'}
    expect(page.locator('.swbox')).to_have_count(len(expected))
    for name, label in expected.items():
        box = page.locator('#' + name)
        expect(box).to_be_editable()
        expect(box).to_have_role('textbox')
        # Fluent inserts directional isolation marks around numbers.
        pattern = re.sub(r'(\d+)$', lambda m: '\u2068?' + m[1] + '\u2069?', label)
        expect(box).to_have_accessible_name(re.compile('^' + pattern + '$'))
        box.fill('Supporting explanation ' + name)
    button(page, 'Save Work and Continue').first.click()
    page.wait_for_url('**#/summary')


def check_gradebook(page, expected, work):
    page.goto(GRADEBOOK)
    row = page.get_by_text('Score in Gradebook:', exact=False).first
    expect(row).to_contain_text(expected)
    # The teacher and student can both retrieve submitted explanations,
    # regardless of the separate grade release rule.
    keys = ['swgen'] if work == 10 else ['sw0', 'sw1']
    for key in keys:
        button(page, 'View Work').first.click()
        expect(page.get_by_text('Supporting explanation ' + key, exact=False).first).to_be_visible()


def reopen_summary(page, replies, points, detail=False):
    # A fresh tab has no saved Vue question state. A missing score can look
    # like a real zero, even when the recorded grade elsewhere is correct.
    replies.pop('getscores', None)
    page.goto(URL + '#/summary')
    card = page.locator('.summary-score-total')
    if points is None:
        expect(card).to_contain_text('Your work is turned in.')
        assert '%' not in card.inner_text()
    else:
        expect(card).to_contain_text(f'{100 * points / 6:.1f}%')
    if detail:
        expect(page.locator('.summary-main')).to_contain_text('Awaiting instructor')
    latest = replies.get('getscores', replies['loadassess'])
    assert latest['score'] == points
    return latest


def check(browser, policy, work, release, width):
    detail = policy in ('during', 'at_end')
    visible = detail or policy == 'total'
    with classroom(browser, policy, work, release, width) as (new_page, api, replies):
        student = new_page(200)
        start(student)
        # Possible points must not be announced as a recorded grade.
        headers = student.locator('.full-question-header')
        expect(headers).to_have_count(2)
        for header in headers.all():
            assert 'Recorded score' not in header.aria_snapshot()
        student.locator('#qn2001').fill('2')
        enter(board(student), '(0,0),(10,10)', 'Add stroke')
        enter(board(student, 1), '(-1,2),(3,-2)', 'Add line')
        button(student, 'Turn in').first.click()
        button(student.get_by_role('alertdialog'), 'Turn in').click()
        enter_work(student, work)
        expect(student.get_by_role('heading', name=re.compile('^Turned in: '))).to_be_visible()
        assert replies['savework']['success']
        scored = replies['scorequestion']
        assert scored['showscores'] == (policy if visible else 'none')
        assert scored['score'] == (1 if visible else None)
        assert all(('score' in q) == detail for q in scored['questions'])
        if not visible:
            assert not scored.get('scored_attempt')
            assert all('score' not in attempt for attempt in scored['prev_attempts'])
        result = student.locator('body').inner_text()
        assert ('16.7%' in result) == visible
        assert ('score list' in result.lower()) == detail
        reopen_summary(new_page(200), replies, 1 if visible else None, detail)

        check_gradebook(new_page(80), '1/6', work)
        expected = 'Grade is currently hidden by the teacher' if release == 'manual' else '1/6'
        check_gradebook(new_page(200), expected, work)
        if release == 'manual':
            # "Total only" allows the original automatic point. Reopening
            # the summary must not reveal a change held in the gradebook.
            if policy == 'total':
                assert api(80, 'hold')['gbscore'] == 5
                held = reopen_summary(new_page(200), replies, 1)
                assert not replies['loadassess']['scored_attempt']
                assert not held['scored_attempt']
                assert [q['score'] for q in held['prev_attempts']] == [1]
                check_gradebook(new_page(200), expected, work)
            # Both drawings plus the automatic point reach the learner.
            assert api(80, 'release')['gbscore'] == 5
            check_gradebook(new_page(200), '5/6', work)
            reopen_summary(new_page(200), replies, 5 if visible else None)
    print(repr(policy), work, release, width, 'passed', flush=True)


if __name__ == '__main__':
    with sync_playwright() as playwright:
        browser = getattr(playwright, os.environ.get('BROWSER', 'chromium')).launch()
        for case in CASES:
            check(browser, *case)
        browser.close()
