"""An answer waiting for the teacher reads as not graded on the student's screen.

PHP_BIN=php BROWSER=chromium python -B tests/stemstudio_ai_student.py

The real compiled player against the real PHP endpoints on SQLite, with a
stand-in judge. Set SHOTS to a folder to save screenshots.
"""
import json
import os
from pathlib import Path
import re
import subprocess
from urllib.parse import parse_qsl, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_sketch_v2 import ROOT, SHELL, URL, form

SERVER = ROOT / 'tests/fixtures/stemstudio/ai-gradebook-server.php'
SHOTS = os.environ.get('SHOTS')
WAITING = 'Awaiting instructor grading'


def check(browser, width):
    proc = subprocess.Popen([os.environ.get('PHP_BIN', 'php'), '-d', 'allow_url_fopen=0',
                             '-d', 'display_errors=stderr', str(SERVER)], cwd=ROOT,
                            stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
    errors = []

    def api(actor, endpoint, query=None, data=None):
        print(json.dumps([actor, endpoint, query or {}, data or {}]), file=proc.stdin, flush=True)
        line = proc.stdout.readline()
        assert line, f'No PHP response for {endpoint}'
        response = json.loads(line)
        assert 'error' not in response, (endpoint, response.get('error'))
        return response

    def serve(route):
        request, url = route.request, urlsplit(route.request.url)
        try:
            assert (url.scheme, url.netloc) == ('https', 'studio.test')
            if url.path == '/assess2/index.php':
                return route.fulfill(content_type='text/html', body=SHELL)
            if url.path.startswith('/assess2/') and url.path.endswith('.php'):
                reply = api(200, Path(url.path).stem, dict(parse_qsl(url.query)), form(request))
                return route.fulfill(json=reply)
            path = (ROOT / url.path.lstrip('/')).resolve()
            assert path.is_relative_to(ROOT) and path.is_file()
            return route.fulfill(path=path)
        except Exception as exc:
            errors.append((url.path, repr(exc)[:250]))
            return route.abort()

    context = browser.new_context(offline=browser.browser_type.name == 'chromium',
                                  service_workers='block', viewport={'width': width, 'height': 844})
    try:
        context.route('**/*', serve)
        page = context.new_page()
        page.set_default_timeout(7500)
        page.on('pageerror', lambda exc: errors.append(str(exc)[:250]))
        # One suggested cell, one the judge failed on, an essay, two more suggestions.
        api(0, 'homework')

        def question(qn):
            return page.locator('#question-%d' % (qn + 1))

        def screen(name):
            if SHOTS:
                Path(SHOTS).mkdir(parents=True, exist_ok=True)
                page.screenshot(path=f'{SHOTS}/{name}-{width}.png', full_page=True)
            text = page.locator('body').inner_text()
            assert not re.search(r'\bincorrect\b', text, re.I), (name, text)
            assert not re.search(r'\bAI\b|artificial', text), (name, text)

        def marks(name):
            # The essay is ordinary hand-graded work, so tables must read the same.
            for qn in range(3):
                icon = question(qn).locator('.full-question-header .qstatusicon')
                expect(icon).to_have_text(WAITING)
                expect(icon.locator('circle')).to_have_count(1)  # the clock, not a cross
                expect(question(qn)).to_contain_text('Your instructor still needs to grade')
            screen(name)

        def resume():
            page.goto('about:blank')
            page.goto(URL)
            page.get_by_role('button', name='Resume', exact=True).click()
            expect(page.locator('#questionwrap2')).to_be_visible()

        resume()
        marks('waiting-taking')
        resume()
        marks('waiting-reloaded')

        page.goto(URL + '#/summary')
        expect(page.locator('body')).to_contain_text(WAITING)
        assert page.locator('body').inner_text().count(WAITING) == 3
        screen('waiting-summary')

        # One right cell beside one waiting cell: the right one keeps its mark,
        # and the question as a whole is still not graded.
        resume()
        right, near = page.locator('#qn1000'), page.locator('#qn1001')
        right.fill('Golgi apparatus')
        near.fill('powerhouse of the cell')
        with page.expect_response(lambda r: 'scorequestion.php' in r.url) as reply:
            question(0).get_by_role('button', name=re.compile(r'^Submit answer\b')).click()
        asked = reply.value.json()['questions']
        parts = (asked['0'] if isinstance(asked, dict) else asked[0])['parts']
        assert parts[0]['rawscore'] == 1 and not parts[0]['req_manual'], parts
        assert parts[1]['req_manual'], parts
        # Fluent wraps numbers in invisible direction marks.
        expect(question(0)).to_contain_text(re.compile(r'2/' + chr(0x2068) + '?4' + chr(0x2069) + '? pts'))
        marks('mixed-just-submitted')
        resume()
        marks('mixed-reloaded')
    finally:
        context.close()
        proc.stdin.close()
        proc.stdout.close()
        assert proc.wait(timeout=20) == 0, 'Fixture process failed'
    assert not errors, errors


if __name__ == '__main__':
    with sync_playwright() as playwright:
        engine = getattr(playwright, os.environ.get('BROWSER', 'chromium'))
        running = engine.launch()
        for width in (390, 1180):
            check(running, width)
            print(f'{engine.name} {width}px: waiting answers show as not graded')
        running.close()
