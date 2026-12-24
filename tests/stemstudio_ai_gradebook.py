"""Approving AI grading suggestions on the teacher's view of one student.

PHP_BIN=php BROWSER=chromium python -B tests/stemstudio_ai_gradebook.py

The real compiled gradebook bundle against the real PHP endpoints on SQLite,
with a stand-in judge. Set SHOTS to a folder to save screenshots.
"""
from contextlib import contextmanager
import json
import os
from pathlib import Path
import re
import subprocess
from urllib.parse import parse_qsl, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_score_visibility_v2 import GRADEBOOK, GRADEBOOK_SHELL
from stemstudio_sketch_v2 import ROOT, form

SERVER = ROOT / 'tests/fixtures/stemstudio/ai-gradebook-server.php'
SHOTS = os.environ.get('SHOTS')


@contextmanager
def classroom(browser, width):
    proc = subprocess.Popen([os.environ.get('PHP_BIN', 'php'), '-d', 'allow_url_fopen=0',
                             '-d', 'display_errors=stderr', str(SERVER)], cwd=ROOT,
                            stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
    contexts, errors, saves = [], [], []

    def api(actor, endpoint, query=None, data=None):
        print(json.dumps([actor, endpoint, query or {}, data or {}]), file=proc.stdin, flush=True)
        line = proc.stdout.readline()
        assert line, f'No PHP response for {endpoint}'
        response = json.loads(line)
        assert 'error' not in response, (endpoint, response.get('error'))
        return response

    def record():
        """Question number => the stored version the teacher sees."""
        data = api(80, 'gbloadassess', {'cid': '3', 'aid': '44', 'uid': '200'})
        aver = next(a for a in data['assess_versions'] if 'questions' in a)
        return data, [next(v for v in q if v.get('scored')) for q in aver['questions']]

    def new_page(actor):
        def serve(route):
            request, url = route.request, urlsplit(route.request.url)
            try:
                assert (url.scheme, url.netloc) == ('https', 'studio.test')
                if url.path == '/assess2/gbviewassess.php':
                    # the site stylesheets the real page loads, so widths are real ones
                    shell = GRADEBOOK_SHELL.replace('<body>', '<link rel="stylesheet" href="/imascore.css">'
                        '<link rel="stylesheet" href="/myopenstem-theme.css">'
                        '<link rel="stylesheet" href="/myopenstem-paper.css"><body class="stem-paper-shell">')
                    if actor == 200:
                        shell = shell.replace('<body ', '<script>var stemOwnWork=true;</script><body ')
                    else:
                        shell = shell.replace('usertype=0', 'usertype=2')
                    return route.fulfill(content_type='text/html', body=shell)
                if url.path.startswith('/assess2/') and url.path.endswith('.php'):
                    data = form(request)
                    if url.path == '/assess2/gbsave.php':
                        saves.append(data)
                    reply = api(actor, Path(url.path).stem, dict(parse_qsl(url.query)), data)
                    return route.fulfill(json=reply)
                path = (ROOT / url.path.lstrip('/')).resolve()
                assert path.is_relative_to(ROOT) and path.is_file()
                assert path.suffix in ('.js', '.css', '.woff', '.woff2', '.png', '.svg', '.gif', '.ttf')
                return route.fulfill(path=path)
            except Exception as exc:
                errors.append((url.path, repr(exc)))
                return route.abort()

        context = browser.new_context(offline=browser.browser_type.name == 'chromium',
                                      service_workers='block', viewport={'width': width, 'height': 900})
        contexts.append(context)
        context.route('**/*', serve)
        page = context.new_page()
        page.set_default_timeout(7500)
        page.on('pageerror', lambda exc: errors.append(str(exc)[:250]))
        page.goto(GRADEBOOK)
        expect(page.locator('.scoredetails').first).to_be_visible()
        return page

    try:
        yield new_page, api, record, saves
    finally:
        for context in contexts:
            context.close()
        proc.stdin.close()
        proc.stdout.close()
        assert proc.wait(timeout=10) == 0, 'Fixture process failed'
        assert not errors, errors


def says(text):
    # Fluent wraps numbers in invisible direction marks.
    return re.compile(re.sub(r'(\d+(?:\\\.\d+)?)', '\u2068?\\1\u2069?', re.escape(text)))


def shot(page, name, width, locator=None):
    if SHOTS:
        Path(SHOTS).mkdir(parents=True, exist_ok=True)
        path = f'{SHOTS}/{name}-{width}.png'
        if locator:
            locator.screenshot(path=path)
        else:
            page.screenshot(path=path, full_page=True)


def question(page, qn):
    return page.locator('.scoredetails').nth(qn)


def part(page, qn, n):
    return question(page, qn).locator(f'.gb-ai-part[data-part="{n}"]')


def no_overflow(page):
    over = page.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth')
    assert over <= 1, f'Page scrolls sideways by {over}px'
    for button in page.locator('.gb-ai-actions button').all():
        box = button.bounding_box()
        assert box['x'] >= 0 and box['x'] + box['width'] <= page.viewport_size['width'] + 1, box
        assert box['height'] >= 43.5, box


def student_sees_no_controls(page, waiting):
    expect(page.locator('.gb-ai')).to_have_count(0)
    expect(page.locator('.gb-ai-list')).to_have_count(0)
    expect(page.get_by_role('button', name='Approve')).to_have_count(0)
    expect(page.get_by_role('button', name='Decline')).to_have_count(0)
    expect(page.locator('input[id^="scorebox"]')).to_have_count(0)
    text = page.locator('body').inner_text()
    assert 'AI ' not in text and 'suggest' not in text.lower(), text[:600]
    assert ('Not graded yet' in text) == waiting, text[:600]


def homework(browser, width):
    with classroom(browser, width) as (new_page, api, record, saves):
        api(0, 'homework')
        student = new_page(200)
        student_sees_no_controls(student, True)
        shot(student, 'student-waiting', width)

        page = new_page(80)
        pending = page.locator('.gb-ai-list')
        expect(pending).to_contain_text('3')
        expect(pending).to_contain_text('could not check')
        expect(page.locator('.gb-ai-pending')).to_have_count(4)
        expect(page.locator('.gb-summary .gb-todo')).to_be_visible()
        suggested, failed = part(page, 0, 1), part(page, 0, 2)
        expect(suggested).to_contain_text('AI suggests counting this as correct')
        expect(suggested).to_contain_text('dictyosome')
        expect(suggested.get_by_role('button')).to_have_count(2)
        expect(failed).to_contain_text('Needs your grading')
        expect(failed).to_contain_text('powerhouse')
        expect(failed.get_by_role('button', name='Approve')).to_have_count(0)
        expect(failed.get_by_role('button')).to_have_count(1)
        # nothing has been earned, and the undecided boxes don't pretend otherwise
        expect(page.locator('#scorebox0-0')).to_have_value('')
        no_overflow(page)
        shot(page, 'teacher-pending', width)
        shot(page, 'teacher-panels', width, question(page, 0))

        # Unsaved work elsewhere on the page: a score and a comment on the essay.
        page.locator('#scorebox1').fill('1.5')
        note = page.locator('#fb1')
        note.click()
        page.keyboard.type('Good reasoning.')
        # and a typed score on the failed part, not yet saved
        failed.get_by_role('button').click()
        expect(page.locator('#scorebox0-1')).to_be_focused()
        page.locator('#scorebox0-1').fill('0.5')

        # Approve by keyboard. Only that one score is sent.
        approve = suggested.get_by_role('button', name='Approve')
        approve.focus()
        page.keyboard.press('Enter')
        status = question(page, 0).locator('.gb-ai-status')
        expect(status).to_contain_text('Approved')
        expect(status).to_contain_text('not saved')
        expect(status).to_be_focused()
        assert len(saves) == 1, saves
        assert json.loads(saves[0]['scores']) == {'0-0-0-0': 1}, saves[0]
        assert json.loads(saves[0]['feedback']) == {}, saves[0]
        expect(suggested).to_contain_text(says('Approved: 2 of 2 points'))
        expect(page.locator('#scorebox0-0')).to_have_value('2')
        expect(page.locator('#scorebox0-1')).to_have_value('0.5')
        expect(page.locator('#scorebox1')).to_have_value('1.5')
        expect(note).to_be_visible()
        assert 'Good reasoning.' in note.evaluate('e => e.value ?? e.textContent')
        _, stored = record()
        assert [p['score'] for p in stored[0]['parts']] == [2, 0], stored[0]['parts']
        assert stored[1]['parts'][0]['score'] == 0 and not stored[1]['feedback'], 'Unsaved work was saved'
        shot(page, 'teacher-approved-unsaved', width)

        # Decline one of the other table's two suggestions.
        part(page, 2, 2).get_by_role('button', name='Decline').click()
        expect(part(page, 2, 2)).to_contain_text(says('Declined: 0 of 2 points'))
        assert json.loads(saves[1]['scores']) == {'0-2-0-1': 0}, saves[1]
        expect(page.locator('#scorebox1')).to_have_value('1.5')
        expect(page.locator('#scorebox0-1')).to_have_value('0.5')

        # The ordinary save then stores the other edits and keeps both decisions.
        page.get_by_role('button', name='Save Changes').first.click()
        expect(failed).to_contain_text(says('Graded: 0.5 of 2 points'))
        _, stored = record()
        assert [p['score'] for p in stored[0]['parts']] == [2, 0.5], stored[0]['parts']
        assert stored[1]['parts'][0]['score'] == 1.5 and 'Good reasoning.' in stored[1]['feedback']
        assert stored[2]['parts'][1]['score'] == 0

        # A fresh load shows the same thing: one decision left.
        page.reload()
        expect(page.locator('.scoredetails').first).to_be_visible()
        expect(page.locator('.gb-ai-pending')).to_have_count(1)
        expect(part(page, 0, 1)).to_contain_text(says('Approved: 2 of 2 points'))
        expect(part(page, 2, 2)).to_contain_text(says('Declined: 0 of 2 points'))
        expect(part(page, 2, 2).get_by_role('button')).to_have_count(0)
        student_sees_no_controls(new_page(200), True)

        part(page, 2, 1).get_by_role('button', name='Approve').click()
        expect(part(page, 2, 1)).to_contain_text(says('Approved: 2 of 2 points'))
        expect(page.locator('.gb-ai-list')).to_have_count(0)
        expect(page.locator('.gb-summary .gb-todo')).to_have_count(0)
        shot(page, 'teacher-all-decided', width)
        student = new_page(200)
        student_sees_no_controls(student, False)
        data, _ = record()
        assert 'ai_pending' not in data, data['ai_pending']
    print('homework', width, 'passed', flush=True)


def typed_zero(browser, width):
    """A zero typed for a failed check is a decision, not an unchanged box."""
    with classroom(browser, width) as (new_page, api, record, saves):
        api(0, 'homework')
        page = new_page(80)
        part(page, 0, 2).get_by_role('button').click()
        page.keyboard.type('0')
        page.get_by_role('button', name='Save Changes').first.click()
        expect(part(page, 0, 2)).to_contain_text(says('Graded: 0 of 2 points'))
        assert json.loads(saves[0]['scores']) == {'0-0-0-1': 0}, saves
        data, _ = record()
        assert data['ai_pending']['failed'] == 0 and data['ai_pending']['suggested'] == 3, data['ai_pending']

        # A score for the whole assignment settles the rest, and taking it away brings them back.
        page.locator('.gb-more > summary').click()
        page.get_by_role('button', name='Override score', exact=True).click()
        page.locator('#assessoverride').fill('7')
        page.get_by_role('button', name='Save Changes').first.click()
        expect(page.locator('.gb-ai-list')).to_have_count(0)
        expect(page.locator('.gb-ai-pending')).to_have_count(0)
        page.reload()
        expect(page.locator('.scoredetails').first).to_be_visible()
        expect(page.locator('.gb-ai-pending')).to_have_count(0)
        # the details are already open while a score is overridden
        page.locator('#assessoverride').fill('')
        page.get_by_role('button', name='Save Changes').first.click()
        expect(page.locator('.gb-ai-pending')).to_have_count(3)
        expect(page.locator('.gb-ai-list')).to_contain_text('3')
    print('typed zero', width, 'passed', flush=True)


def second_attempt(browser, width):
    with classroom(browser, width) as (new_page, api, record, saves):
        api(0, 'quiz')
        page = new_page(80)
        # the scored attempt has nothing to decide, the list leads to the other one
        expect(page.locator('.gb-ai-pending')).to_have_count(0)
        expect(page.locator('.gb-summary .gb-todo')).to_be_visible()
        place = page.locator('.gb-ai-places button')
        expect(place).to_have_count(1)
        expect(place).to_contain_text('2')
        place.click()
        approve = part(page, 0, 1).get_by_role('button', name='Approve')
        expect(approve).to_be_focused()
        shot(page, 'teacher-second-attempt', width)
        approve.click()
        expect(part(page, 0, 1)).to_contain_text(says('Approved: 2 of 2 points'))
        assert json.loads(saves[0]['scores']) == {'1-0-0-0': 1}, saves
        expect(page.locator('.gb-ai-list')).to_have_count(0)
        data, _ = record()
        assert 'ai_pending' not in data, data['ai_pending']
    print('second attempt', width, 'passed', flush=True)


def view_only(browser, width):
    with classroom(browser, width) as (new_page, api, record, saves):
        api(0, 'homework')
        api(0, 'viewonlytutor')
        page = new_page(81)
        expect(page.locator('.gb-ai-pending')).to_have_count(4)
        expect(page.locator('.gb-ai-list')).to_have_count(0)
        expect(page.get_by_role('button', name='Approve')).to_have_count(0)
        expect(page.get_by_role('button', name='Decline')).to_have_count(0)
        expect(part(page, 0, 2)).to_contain_text("Needs the teacher's grading")
        assert not saves
    print('view-only tutor', width, 'passed', flush=True)


if __name__ == '__main__':
    with sync_playwright() as playwright:
        browser = getattr(playwright, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (1280, 390):
            homework(browser, width)
        typed_zero(browser, 1280)
        second_attempt(browser, 390)
        view_only(browser, 1280)
        browser.close()
