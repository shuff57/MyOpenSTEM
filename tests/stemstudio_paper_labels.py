"""Print and download the actual Studio worksheet for a synthetic pinned assignment.

Run PHP_BIN=php python3 -B tests/stemstudio_paper_labels.py. Local Playwright and
PHP SQLite/GD only. Chromium also checks the PDF text with pdftotext.
"""
import base64
import json
import os
import re
import zipfile
from subprocess import check_output
from urllib.parse import parse_qs, urlsplit
from xml.etree import ElementTree as ET

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html

ENGINE = os.environ.get('BROWSER', 'chromium')
SECRETS = ('PrivateKey', 'PRIVATE', '65°')
FIELDS = [(str(i), str(i)) for i in range(1, 11)] * 2


def worksheet(body=None):
    command = [os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_paper_labels.php']
    data = json.dumps(body).encode() if body else None
    return json.loads(check_output(command + ['--check' if body else '--json'], cwd=ROOT, input=data))


def check_fields(text):
    assert re.findall(r'Part (\d+)\. Location (\d+)\s+_{14}', text) == FIELDS
    assert text.count('Hill top') == 2 and text.count('Word bank') == 2
    assert re.search(r'Angle in degrees\s+_{10}', text)


def check_print(page, key, images):
    page.evaluate('window.printedHtml = null')
    with page.expect_popup() as opened:
        page.locator('#studio-key' if key else '#studio-print').click()
    page.wait_for_function('!!window.printedHtml')
    html = page.evaluate('window.printedHtml')
    popup = opened.value
    popup.route('https://studio.test/print.html',
                lambda r: r.fulfill(content_type='text/html; charset=utf-8', body=html))
    popup.goto('https://studio.test/print.html')
    popup.emulate_media(media='print')
    popup.set_viewport_size({'width': 692, 'height': 930})
    popup.evaluate('document.fonts.ready')
    expect(popup.locator('.studio-answer-pin, input, textarea')).to_have_count(0)
    expect(popup.locator('.studio-paper-labels td')).to_have_count(20)
    assert popup.locator('.studio-paper-labels').evaluate_all("""tables => tables.every(table => {
        const cells = [...table.querySelectorAll('td')].map(cell => cell.getBoundingClientRect());
        return cells.length === 10 && table.scrollWidth <= table.parentElement.clientWidth + 1 &&
            cells.every((a, i) => a.height > 12 && a.width > 80 && cells.slice(0, i).every(b =>
                a.left >= b.right - .01 || b.left >= a.right - .01 ||
                a.top >= b.bottom - .01 || b.top >= a.bottom - .01));
    })""")
    actual = popup.locator('.worksheet-question img').evaluate_all("""async images => {
        await Promise.all(images.map(i => i.decode()));
        return images.filter(i => i.clientWidth > 200 && i.clientHeight > 120).map(i => i.src.split(',')[1]);
    }""")
    assert actual == images, 'Print lost, swapped or altered a marked diagram'
    assert 'PRIVATE' not in html
    if key:
        assert re.findall(r'Part (\d+)\. PrivateKey(\d+)', html) == FIELDS and html.count('65°') == 1
    else:
        assert not any(word in html for word in SECRETS)
        if ENGINE == 'chromium':
            pdf = popup.pdf(format='Letter')
            pages = check_output(['pdftotext', '-layout', '-', '-'], input=pdf).decode().rstrip('\f').split('\f')
            assert len(pages) == 3 and all(f'Question {i}' in p for i, p in enumerate(pages, 1)), pages
            check_fields(' '.join(pages))
    popup.close()


def check_docx(path, images):
    with zipfile.ZipFile(path) as archive:
        for name in archive.namelist():
            assert not any(word.encode() in archive.read(name) for word in SECRETS), name
        tree = ET.fromstring(archive.read('word/document.xml'))
        rels = ET.fromstring(archive.read('word/_rels/document.xml.rels'))
        paths = {r.get('Id'): r.get('Target') for r in rels}
        rel = '{http://schemas.openxmlformats.org/officeDocument/2006/relationships}embed'
        pictures = [archive.read('word/' + paths[img.get(rel)]) for img in tree.iterfind('.//{*}blip')]
        assert pictures == [base64.b64decode(data) for data in images], 'Word changed a drawing or lost its ray'
        assert len(tree.findall('.//{*}tc')) == 20
        check_fields(' '.join(tree.itertext()))


def exercise(browser):
    html = page_html()
    sheet = worksheet()
    # Firefox and WebKit reject offline navigation before the local fixture
    # can fulfill it. All requests in every engine are intercepted below.
    context = browser.new_context(offline=ENGINE == 'chromium', service_workers='block')
    context.set_default_timeout(14000)
    page = context.new_page()
    errors = []
    context.on('weberror', lambda err: errors.append(str(err.error)))

    def serve(route):
        url = urlsplit(route.request.url)
        # WebKit exposes local object URLs used to measure the Word images.
        if url.scheme == 'blob' and url.path.startswith('https://studio.test/'):
            return route.continue_()
        if url.netloc != 'studio.test':
            errors.append(url.netloc)
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={'draft': {'document': None, 'revision': 0},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                                          'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'worksheetSource':
                return route.fulfill(json={'worksheet': sheet})
            if action == 'checkWorksheet':
                body = route.request.post_data_json
                return route.fulfill(json={'worksheet': worksheet(body)})
            errors.append(action)
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    context.route('**/*', serve)
    # Chromium can leave an about:blank document.write popup waiting for
    # its first stylesheet in an offline context. Serve the actual emitted
    # document unchanged at a local route so module and font URLs resolve.
    page.add_init_script("""{
        const open = window.open.bind(window);
        window.open = (...args) => {
            const target = open(...args);
            target.document.write = value => { window.printedHtml = value; };
            return target;
        };
    }""")
    page.goto('https://studio.test/course/stemstudio.php')
    page.locator('[data-tab="worksheet"]').click()
    page.locator('#studio-load-sheet').click()
    expect(page.locator('#studio-sheet-title')).to_have_value(sheet['title'])
    page.locator('.studio-worksheet-exports summary').click()
    images = [img['data'] for img in sheet['figures'].values()]
    assert len(set(images)) == 3
    check_print(page, False, images)
    check_print(page, True, images)
    with page.expect_download() as output:
        page.locator('#studio-docx').click()
    check_docx(output.value.path(), images)
    context.close()
    assert not errors, errors


if __name__ == '__main__':
    with sync_playwright() as api:
        browser = getattr(api, ENGINE).launch()
        exercise(browser)
        browser.close()
        print(ENGINE, 'student and teacher print, 20 numbered fields and three DOCX drawings passed')
