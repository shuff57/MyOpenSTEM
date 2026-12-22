"""Print the real Studio worksheet with a synthetic 80-cell SQLite assignment.

Run with PHP_BIN=php python3 tests/stemstudio_paper_table.py. Requires
Playwright Chromium and pdftotext. All requests use local fixtures.
"""
import json
import os
import re
from subprocess import check_output
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html


def fixture():
    return json.loads(check_output([os.environ.get('PHP_BIN', 'php'),
                                    'tests/stemstudio_paper_graph.php', '--table-json'], cwd=ROOT))


def reopen(payload):
    script = """
        require 'includes/sanitize.php';
        require 'includes/stemstudio.php';
        require 'includes/vendor/vershion/worksheet-package.php';
        $file=json_decode(stream_get_contents(STDIN),true,48,JSON_THROW_ON_ERROR);
        echo json_encode(vershionWorksheet($file),JSON_THROW_ON_ERROR);
    """
    return json.loads(check_output([os.environ.get('PHP_BIN', 'php'), '-r', script],
                                   cwd=ROOT, input=payload))


def package_round_trip(page, sheet):
    with page.expect_download() as saved:
        page.locator('#studio-vershion').click()
    file = saved.value
    contents = file.path().read_bytes()
    question = json.loads(contents)['questionBanks'][0]['record']['bank']['questions'][0]
    assert question['type'] == 'multipart' and len(question['parts']) == 80
    table, = [block for block in question['stem']['content'] if block['type'] == 'table']
    assert len(table['content']) == 9
    assert all(len(row['content']) == 12 for row in table['content'])
    with page.expect_response(lambda r: 'action=openWorksheet' in r.url) as opening:
        page.locator('#studio-import').set_input_files(
            {'name': file.suggested_filename, 'mimeType': 'application/json', 'buffer': contents})
    reopened = opening.value.json()['worksheet']['questions'][0]
    for key in ('points', 'parts', 'key', 'title'):
        assert reopened[key] == sheet['questions'][0][key], key
    expect(page.locator('#studio-sheet-items .studio-question-html table small.studio-paper-part')).to_have_count(80)
    assert 'Part 1</strong>' not in reopened['html'] and 'Alloy A' not in reopened['html']


def inspect_print(popup, output, selection=None):
    versions = output == 'versions'
    if selection:
        popup.emulate_media(media='screen')
        popup.evaluate('window.print = () => { window.chosen = document.body.dataset.print }')
        popup.locator(f'button[data-print="{selection}"]').click()
        assert popup.evaluate('window.chosen') == selection
    popup.emulate_media(media='print')
    popup.set_viewport_size({'width': 692, 'height': 930})
    expect(popup.locator('table.gridded')).to_have_count(4 if versions else 1)
    popup.evaluate('document.fonts.ready')
    extents = popup.locator('table.gridded:visible').evaluate_all("""tables => tables.map(t => {
        const wrapper = t.parentElement;
        const row = t.querySelector('tbody tr');
        return {width: t.offsetWidth, available: wrapper.clientWidth, scroll: wrapper.scrollWidth,
            row: row.offsetHeight, border: parseFloat(getComputedStyle(row.querySelector('td')).borderLeftWidth),
            markers: t.querySelectorAll('td small.studio-paper-part').length,
            lines: [...t.querySelectorAll('td .studio-paper-line')].filter(s=>s.getClientRects().length===1).length};
    })""")
    pdf = popup.pdf(format='Letter', margin=dict.fromkeys(('top', 'bottom', 'left', 'right'), '0.65in'))
    pages = check_output(['pdftotext', '-layout', '-', '-'], input=pdf).decode().rstrip('\f').split('\f')
    texts = [re.sub(r'\s+', ' ', text).strip() for text in pages]
    merged = ' '.join(texts)
    students = (2 if versions else 1) if output != 'key' and selection != 'key' else 0
    keys = 1 if output == 'key' else (2 if selection in ('key', 'all') else 0)
    print(output, selection or 'default', len(texts), 'PDF pages,', extents[0])
    assert len(extents) == students + keys, (output, selection, extents)
    assert all(texts), 'Empty page inserted in the worksheet'
    for box in extents:
        assert box['width'] <= box['available']+1 and box['scroll'] <= box['available']+1, box
        assert box['markers'] == 80 and box['lines'] == 72 and box['border'] > 0, box
    for table in popup.locator('table.gridded').all():
        markers = table.locator('td small.studio-paper-part').all_text_contents()
        assert [s.strip() for s in markers] == [f'{i}.' for i in range(1, 81)]
    assert 'evidence' in merged.lower() and 'private prediction' not in merged
    assert '80 equally weighted parts' in merged, 'The shared three-point value became a list of 80 weights'
    for text in texts[:students]:
        fields = [int(n) for n in re.findall(r'(?<!\d)([1-9]\d?)\.(?!\d)', text)]
        assert fields == list(range(1, 81)), (output, fields)
        assert len(re.findall(r'(?<!_)_{10}(?!_)', text)) == 72, 'Blank wrapped, missing or clipped'
        assert 'Evidence' in text and 'Trial H' in text, 'The right or bottom edge was clipped'
        for choice in ['Solid', 'Liquid', 'Gas']:
            assert text.count(choice) == 8, (choice, text)
        assert 'Alloy A' not in text and 'Teacher review' not in text, 'Private answer reached a student'
    assert merged.count('Teacher review') == keys*8 and merged.count('Alloy H') == keys, merged[-300:]
    parts = [int(n) for n in re.findall(r'Part (\d+)\.', merged)]
    assert sorted(parts) == sorted(list(range(1, 81))*keys), 'Incomplete or repeated teacher key'
    assert all('Question 1' in text or 'Part ' in text for text in texts), 'Title-only page'
    if not keys:
        assert len(texts) == students, 'One student table should fit on a single page'
    if versions:
        popup.evaluate("window.dispatchEvent(new Event('afterprint'))")
        assert popup.locator('body').get_attribute('data-print') == 'student'


def exercise(browser):
    html = page_html()
    sheet = fixture()
    context = browser.new_context(offline=True, service_workers='block')
    context.set_default_timeout(6000)
    page = context.new_page()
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
            if action == 'openWorksheet':
                return route.fulfill(json={'worksheet': reopen(route.request.post_data_buffer)})
            if action == 'checkWorksheet':
                body = route.request.post_data_json
                assert body['worksheet']['questions'][0]['parts'] == [0.0375]*80
                return route.fulfill(json={'worksheet': body['worksheet']})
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
    # A second round trip catches duplicate labels and disappearing part IDs.
    for _ in range(2):
        package_round_trip(page, sheet)
    for output in ('print', 'key', 'versions'):
        with page.expect_popup() as opened:
            page.locator('#studio-'+output).click()
        page.wait_for_function('!!window.printedHtml')
        generated = page.evaluate('() => { const html = window.printedHtml; delete window.printedHtml; return html; }')
        popup = opened.value
        try:
            popup.route('https://studio.test/print.html',
                        lambda route: route.fulfill(content_type='text/html; charset=utf-8', body=generated))
            popup.goto('https://studio.test/print.html')
            inspect_print(popup, output)
            if output == 'versions':
                for mode in ('student', 'key', 'all'):
                    inspect_print(popup, output, mode)
        finally:
            popup.close()
    context.close()
    assert not errors, errors


if __name__ == '__main__':
    with sync_playwright() as runner:
        browser = runner.chromium.launch()
        exercise(browser)
        browser.close()
    print('Student, key and version PDFs preserved the complete 80-cell table')
