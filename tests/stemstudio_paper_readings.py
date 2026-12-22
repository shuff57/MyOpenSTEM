"""Print imported static data through Studio's live worksheet controls offline.

PHP_BIN=php python3 tests/stemstudio_paper_readings.py
Requires Playwright Chromium and pdftotext. No server or network.
"""
import json
import os
import xml.etree.ElementTree as ET
from subprocess import check_output
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html


def fixture():
    return json.loads(check_output([os.environ.get('PHP_BIN', 'php'),
                                    'tests/stemstudio_paper_readings.php'], cwd=ROOT))


def check_pdf(pdf, tables):
    pages = ET.fromstring(check_output(['pdftotext', '-bbox', '-', '-'], input=pdf)).findall('.//{*}page')
    assert len(pages) == len(tables)
    for i, (page, table) in enumerate(zip(pages, tables)):
        words = page.findall('.//{*}word')
        text = [w.text for w in words]
        assert not any('PRIVATE' in token for token in text)
        assert text.count('__________') == (1 if i == 0 else 2)
        # A cell's complete text must stay below its own heading. Check
        # actual printed word boxes including each unit in the header.
        cols = len(table[0])
        margin = .6 * 72
        width = (float(page.get('width')) - 2*margin) / cols
        last_y = -1
        units = [w for w in words if w.text == '(s)']
        assert len(units) == cols-1
        for r, row in enumerate(table):
            tops = []
            for c, label in enumerate(row):
                token = label.split()[0]
                matches = [w for w in words if w.text == token]
                assert len(matches) == 1, (i, label)
                word = matches[0]
                left = margin + c*width
                assert left-1 <= float(word.get('xMin')) < float(word.get('xMax')) <= left+width+1, (i, label)
                tops.append(float(word.get('yMin')))
                if r == 0 and c:
                    assert sum(left <= float(u.get('xMin')) < left+width for u in units) == 1
            assert max(tops) - min(tops) < 2 and min(tops) > last_y, (i, row, tops)
            last_y = max(tops)


def exercise(browser):
    data = fixture()
    sheet = data['sheet']
    html = page_html()
    context = browser.new_context(offline=True, service_workers='block')
    context.set_default_timeout(6000)
    errors = []
    context.on('weberror', lambda err: errors.append(str(err.error)))

    def serve(route):
        url = urlsplit(route.request.url)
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
                return route.fulfill(json={'worksheet': route.request.post_data_json['worksheet']})
            errors.append(action)
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    context.route('**/*', serve)
    page = context.new_page()
    # Re-serve the emitted popup locally so its relative assets resolve.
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
    # A static table must not reclassify a multipart item as one answer.
    with page.expect_download() as saved:
        page.locator('#studio-vershion').click()
    items = json.loads(saved.value.path().read_bytes())['questionBanks'][0]['record']['bank']['questions']
    assert [q['type'] for q in items] == ['short-answer', 'multipart', 'multipart']
    assert all([p['points'] for p in q['parts']] == [2, 1] for q in items[1:])
    with page.expect_popup() as opened:
        page.locator('#studio-print').click()
    page.wait_for_function('!!window.printedHtml')
    generated = page.evaluate('window.printedHtml')
    popup = opened.value
    popup.route('https://studio.test/print.html',
                lambda r: r.fulfill(content_type='text/html; charset=utf-8', body=generated))
    popup.goto('https://studio.test/print.html')
    popup.emulate_media(media='print')
    popup.set_viewport_size({'width': 678, 'height': 930})
    popup.evaluate('document.fonts.ready')
    tables = popup.locator('table.gridded')
    expect(tables).to_have_count(len(data['tables']))
    assert tables.evaluate_all("""ts => ts.every(t => {
        const frame = t.parentElement;
        return frame.scrollWidth <= frame.clientWidth + 1 &&
            Math.abs(t.offsetWidth - frame.clientWidth) <= 1 &&
            [...t.querySelectorAll('td,th')].every(c => parseFloat(getComputedStyle(c).borderLeftWidth) > 0);
    })""")
    for size in ('Letter', 'A4'):
        check_pdf(popup.pdf(format=size), data['tables'])
    context.close()
    assert not errors, errors


if __name__ == '__main__':
    with sync_playwright() as runner:
        browser = runner.chromium.launch()
        exercise(browser)
        browser.close()
    print('Static, shared and part-local PDF tables retained all headings, units and values.')
