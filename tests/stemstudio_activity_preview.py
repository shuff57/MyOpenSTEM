"""Exercise Studio's live learner controls with the existing native engine fixtures.

Run in the disposable app with PHP_BIN=php python3 -B tests/stemstudio_activity_preview.py.
The figure views fixture uses temporary links in assessment/qimages.
"""
from hashlib import sha256
import json
import os
from pathlib import Path
from subprocess import check_output
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html
from stemstudio_editing import Studio, prevents_unload


def examples():
    # Use the exact sanitized response from the compiler. No learner scripts
    # are in this HTML. The teacher editor receives the original draft item.
    php = """
        ob_start();
        require 'tests/' . $argv[1] . '_question.php';
        ob_end_clean();
        $items = $argv[1] === 'figuretarget' ? [$item] : [$item, $slider, $plant];
        foreach ($items as $q) {
            $check = stemStudioCheckDraft($DBH, ['questions' => [$q]], true)[0];
            echo json_encode([$q, $check], JSON_THROW_ON_ERROR), PHP_EOL;
        }
    """
    for kind in ('figureviews', 'figuretarget'):
        output = check_output([os.environ.get('PHP_BIN', 'php'), '-r', php, kind], cwd=ROOT)
        for line in output.splitlines():
            item, check = json.loads(line)
            assert 'error' not in check and '<script' not in check['html']
            yield item, check


def exercise(browser, html, item, check, images, fail=False):
    studio = Studio(browser, html, 360, {'title': 'Activity', 'questions': [item]})
    studio.once['previewItem'] = lambda route: route.fulfill(json={'check': check})
    page = studio.page
    page.route('https://studio.test/assessment/qimages/*.png', lambda route:
               route.fulfill(path=images[Path(urlsplit(route.request.url).path).stem]))
    if fail:
        page.route('**/figureviews.js?*', lambda route: route.abort())
    studio.open()
    page.locator('#studio-preview-question').press('Enter')
    modal = page.locator('#studio-student')
    # The fixture deliberately omits the site theme and its CSS variables.
    assert modal.evaluate("el => getComputedStyle(el).backgroundColor.startsWith('rgb(')")
    answer = modal.locator('input[name=qn0]')
    expect(answer).to_have_value('')

    def button(name):
        return modal.get_by_role('button', name=name, exact=True)

    if fail:
        expect(modal).to_contain_text('Static preview')
        expect(modal.get_by_role('link')).to_have_attribute('href', '../assess2/?cid=1&aid=1')
    elif item['type'] == 'figuretarget':
        button('Place at center').tap()
        button('Move marker with arrow keys').press('ArrowRight')
        expect(answer).to_have_value('51,50')
        button('Clear answer').press('Enter')
        expect(answer).to_have_value('')
        assert '87,79' not in modal.inner_html()
    elif item['type'] == 'plantcell':
        modal.locator('.fl-plant-parts button').first.tap()
        expect(answer).to_have_value('1')
        answer.fill('2,2')
        expect(modal).to_contain_text('Use different part numbers')
        answer.fill('')
        assert 'chloroplast' not in modal.inner_html().lower()
    else:
        if item.get('slider'):
            modal.get_by_role('slider', name='Preview a figure').press('ArrowRight')
        else:
            button('Figure 1').press('ArrowRight')
            expect(button('Figure 2')).to_be_focused()
        expect(modal.locator('.fv-panel:visible')).to_have_count(1)
        expect(answer).to_have_value('')
        button('Choose figure 2').tap()
        expect(answer).to_have_value('2')
        button('Clear answer').press('Enter')
        expect(answer).to_have_value('')
        assert '37%' not in modal.inner_html()
    assert modal.evaluate('el => el.scrollWidth <= el.clientWidth + 1')
    if not fail:
        assert answer.bounding_box()['height'] >= 44
    assert modal.locator('script').count() == 0
    page.keyboard.press('Escape')
    expect(modal).to_be_hidden()
    assert studio.revision == 1 and not prevents_unload(page)
    studio.close()


if __name__ == '__main__':
    template = page_html().replace(b'</head>', b'<link rel="stylesheet" href="/course/stemstudio-draft.css"></head>')
    images = {}
    for slug in ('leaf-cross-section', 'volume-reading', 'slope-triangle', 'coordinate-grid'):
        path = ROOT / 'img/studio' / (slug + '.png')
        images['studio-' + sha256(path.read_bytes()).hexdigest()] = path
    with sync_playwright() as pw, pw.chromium.launch() as browser:
        for item, check in examples():
            exercise(browser, template, item, check, images)
            if item['type'] == 'figureviews' and not item.get('slider'):
                exercise(browser, template, item, check, images, fail=True)
            print(item['type'], 'slider' if item.get('slider') else '', 'preview passed')
