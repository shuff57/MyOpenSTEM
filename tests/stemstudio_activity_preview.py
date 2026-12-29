"""Exercise Studio's live learner controls with the existing native engine fixtures.

Run in the disposable app with PHP_BIN=php python3 -B tests/stemstudio_activity_preview.py.
The figure views fixture uses temporary links in assessment/qimages.
"""
from copy import deepcopy
from hashlib import sha256
import json
import os
from pathlib import Path
import re
from subprocess import check_output
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html
from stemstudio_editing import Studio, prevents_unload


def button_contrast(button):
    def luminance(rgb):
        values = [int(n) / 255 for n in re.findall(r'\d+', rgb)]
        assert len(values) == 3, rgb
        linear = [v / 12.92 if v <= .04045 else ((v + .055) / 1.055) ** 2.4 for v in values]
        return sum(weight * value for weight, value in zip((.2126, .7152, .0722), linear))

    colors = button.evaluate('e => [getComputedStyle(e).color, getComputedStyle(e).backgroundColor]')
    low, high = sorted(map(luminance, colors))
    return (high + .05) / (low + .05)


def check_picture_rules(page):
    # Compare both application paths against the same current generators,
    # including SHA-based uploads before conversion and the retained PNGs.
    expected = page.evaluate("""async () => {
        const {studentEdits} = await import('/javascript/stemstudio-figure-preview.js');
        const library = await (await fetch('/img/studio/catalog.json')).json();
        const marked = {};
        for (const id of Object.keys(library.figureImages)) {
            marked[id] = Boolean(Object.keys(studentEdits(id, library.figures[id][3])).length);
        }
        return marked;
    }""")
    php = """
        require 'includes/stemstudiofigurerender.php';
        $retained = json_decode(file_get_contents('img/studio/vershion.lock.json'), true)['retained'];
        foreach (stemStudioFigureCatalog()['figureImages'] as $name => $asset) {
            foreach ([$name, $asset, 'studio-' . substr($asset, 3), 'studio-' . $retained[$name]] as $id) {
                try {
                    stemStudioCheckActivityPicture($id);
                    $blocked = false;
                } catch (InvalidArgumentException $e) {
                    if (!str_contains($e->getMessage(), 'answer labels enabled')) throw $e;
                    $blocked = true;
                }
                if (isset($flags[$name]) && $flags[$name] !== $blocked) throw new RuntimeException($name);
                $flags[$name] = $blocked;
            }
        }
        echo json_encode($flags, JSON_THROW_ON_ERROR);
    """
    actual = json.loads(check_output([os.environ.get('PHP_BIN', 'php'), '-r', php], cwd=ROOT))
    assert actual == expected and set(actual.values()) == {False, True}
    print(len(actual), 'generator picture checks agree across the editor, upload and draft')


def examples():
    # Use the exact sanitized response from the compiler. No learner scripts
    # are in this HTML. The teacher editor receives the original draft item.
    php = """
        ob_start();
        require 'tests/' . $argv[1] . '_question.php';
        require_once 'includes/stemstudiofigurerender.php';
        ob_end_clean();
        $items = $argv[1] === 'figuretarget' ? [$item] : [$item, $slider, $plant];
        foreach ($items as $q) {
            $check = stemStudioCheckDraft($DBH, ['questions' => [$q]], true)[0];
            if ($q['type'] !== 'plantcell') {
                try {
                    stemStudioRequireActivityReview(['questions' => [$q]], true);
                    throw new RuntimeException('A labeled activity picture reached the library or assignment.');
                } catch (InvalidArgumentException $e) {
                    if (!str_contains($e->getMessage(), 'has answer labels enabled')) throw $e;
                }
            }
            if ($q['type'] === 'figuretarget') {
                $upload = $q;
                $upload['targetImage']['id'] = 'studio-' . hash_file('sha256', 'img/quickscience/waves.png');
                try {
                    stemStudioRequireActivityReview(['questions' => [$upload]], false);
                    throw new RuntimeException('An unchecked local picture passed the server check.');
                } catch (InvalidArgumentException $e) {
                    if (!str_contains($e->getMessage(), 'visible answers')) throw $e;
                }
                stemStudioRequireActivityReview(['questions' => [$upload]], true);
            }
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
        asset = 'plantcell/parts.json' if item['type'] == 'plantcell' else 'figureviews.js?*'
        page.route('**/' + asset, lambda route: route.abort())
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
        part = modal.locator('.fl-plant-parts button').first
        part.tap()
        expect(answer).to_have_value('1')
        # Touch browsers can keep the tapped button hovered even after
        # selection. The Studio theme must not overwrite half its palette.
        page.evaluate("document.documentElement.style.setProperty('--stem-tint', '#e6edf5')")
        for theme in ('dark', 'light'):
            page.evaluate("value => document.documentElement.dataset.theme = value", theme)
            part.hover()
            expect(part).to_have_attribute('aria-pressed', 'true')
            other = modal.locator('.fl-plant-parts button').nth(1)
            assert button_contrast(part) >= 4.5
            other.hover()
            assert button_contrast(other) >= 4.5
        answer.fill('2,2')
        expect(modal).to_contain_text('Use different part numbers')
        expect(modal.get_by_text('Use different part numbers', exact=False)).to_have_css('border-inline-start-width', '3px')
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
    # Scrolling the preview must never put its prompt underneath the exit.
    panel = modal.locator('#studio-live > div')
    panel.evaluate('el => el.scrollTop = el.scrollHeight')
    assert button('Back to editing').evaluate("""el => el.getBoundingClientRect().bottom <=
        document.querySelector('#studio-live > div').getBoundingClientRect().top + 1""")
    assert panel.evaluate('el => el.scrollWidth <= el.clientWidth + 1')
    assert modal.locator('script').count() == 0
    page.keyboard.press('Escape')
    expect(modal).to_be_hidden()
    assert studio.revision == 1 and not prevents_unload(page)
    if not fail:
        page.locator('#studio-check').press('Enter')
        add = page.locator('#studio-publish')
        library = page.locator('#studio-save-library')
        if item['type'] == 'plantcell':
            expect(add).to_be_enabled()
            expect(library).to_be_enabled()
        else:
            # The historic target and the byte-identical leaf upload in the
            # native fixtures contain printed grading notes. Keep the saved
            # artwork visible for repair, but block adding it to a class.
            notice = page.locator('#studio-activity-review')
            expect(notice).to_contain_text('has answer labels enabled')
            page.locator('#studio-review-all').press('Enter')
            expect(notice).to_be_focused()
            expect(add).to_be_disabled()
            expect(library).to_be_disabled()
            page.locator('#studio-library-form').evaluate('form => form.requestSubmit()')
        assert studio.revision == 1 and studio.document['questions'] == [item]
    studio.close()


def picture_review(browser, html, item):
    # Stand in for a local upload with the existing unmarked waves fixture.
    picture = ROOT / 'img/quickscience/waves.png'
    local = deepcopy(item)
    local['targetImage']['id'] = 'studio-' + sha256(picture.read_bytes()).hexdigest()
    studio = Studio(browser, html, 360, {'title': 'Activity', 'questions': [local]})
    page = studio.page
    page.route('https://studio.test/assessment/qimages/*.png', lambda route: route.fulfill(path=picture))
    studio.open()
    check_picture_rules(page)
    check = page.locator('#studio-check')
    add = page.locator('#studio-publish')
    library = page.locator('#studio-save-library')
    review = page.get_by_label('I checked the activity pictures for visible answers and teacher notes.', exact=True)
    check.press('Enter')
    expect(review).to_be_visible()
    expect(add).to_be_disabled()
    expect(library).to_be_disabled()
    review.press('Space')
    expect(add).to_be_enabled()
    expect(library).to_be_enabled()
    page.keyboard.press('Tab')
    expect(add).to_be_focused()
    review.uncheck()
    expect(add).to_be_disabled()
    expect(library).to_be_disabled()
    review.check()
    check.press('Enter')
    expect(review).to_be_visible()
    expect(review).not_to_be_checked()
    expect(add).to_be_disabled()
    review.check()
    page.locator('#studio-draft-title').fill('Activity 2')
    expect(review).to_have_count(0)
    expect(add).to_be_disabled()
    expect(library).to_be_disabled()
    page.route('**/vershion.lock.json?*', lambda route: route.abort())
    check.press('Enter')
    expect(page.locator('#studio-activity-review')).to_contain_text('Could not check activity pictures')
    expect(add).to_be_disabled()
    expect(library).to_be_disabled()
    assert studio.document['questions'] == [local]
    studio.close()


if __name__ == '__main__':
    for condition in ('missing', 'mismatch'):
        report = check_output([os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_activity_upload.php', condition], cwd=ROOT)
        assert b'Unrelated upload accepted' in report
        print(condition, 'catalog', report.decode().strip())
    template = page_html().replace(b'</head>', b'<link rel="stylesheet" href="/course/stemstudio-draft.css"></head>')
    images = {}
    for slug in ('leaf-cross-section', 'volume-reading', 'slope-triangle', 'coordinate-grid'):
        path = ROOT / 'img/studio' / (slug + '.png')
        images['studio-' + sha256(path.read_bytes()).hexdigest()] = path
    with sync_playwright() as pw, pw.chromium.launch() as browser:
        for item, check in examples():
            exercise(browser, template, item, check, images)
            if item['type'] in ('figureviews', 'plantcell') and not item.get('slider'):
                exercise(browser, template, item, check, images, fail=True)
            if item['type'] == 'figuretarget':
                picture_review(browser, template, item)
            print(item['type'], 'slider' if item.get('slider') else '', 'preview passed')
