"""Use the editor and local compiler with automatic checks disabled."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_plot_copy import load_questions, ROOT

PHP = r"""
require_once 'includes/stemstudioconversion.php';
$item=json_decode(file_get_contents('php://stdin'),true,64,JSON_THROW_ON_ERROR);
echo json_encode(stemStudioExpressionOptions($item),JSON_THROW_ON_ERROR);
"""


def settings(item):
    return json.loads(subprocess.check_output([os.getenv('PHP_BIN', 'php'), '-r', PHP],
        input=json.dumps(item), text=True, cwd=ROOT))


def exercise(browser, width):
    originals = []
    for prompt, value in [('Simplify 1/2 + 1/3', '5/6'), ('Expand (x−4)^2.', 'x^2-8*x+16'),
                          ('Simplify: 4x−7+3x+5.', '7x-2'),
                          ('Give your answer in terms of π.', 'pi/9'), ('Give an exact value.', 'sqrt(13)')]:
        item = dict(type='numfunc', worksheetImport=True, sourcePage=1, points=3, variables='x',
                    prompt=prompt, expression=value, approved=True)
        item['sourceWarning'] = 'Keep the unit note. '+settings(item)['notice']
        originals.append(item)
    originals[-1]['referenceKey'] = 'Teacher reference'
    page, saves, errors = load_questions(browser, width, originals)
    requested = []

    def serve(route):
        request = route.request
        if parse_qs(urlsplit(request.url).query)['action'][0] != 'expressionOptions':
            return route.fallback()
        requested.append(request.post_data_json['item'])
        route.fulfill(json=settings(requested[-1]))

    page.route('**/course/stemstudio-api.php?*', serve)
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(len(originals))
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')
    assert not requested and not saves
    for i, (button, addition) in enumerate([
            ('Require a reduced fraction', 'Enter a reduced fraction.'),
            ('Require combined terms', 'Combine like terms and use powers.'),
            ('Require combined terms', 'Use integer coefficients and powers.'),
            ('Use Free response', ''), ('Use Free response', '')]):
        card = cards.nth(i)
        panel = card.locator('.studio-expression-review')
        summary = panel.locator('summary')
        summary.focus()
        summary.press('Enter')
        apply = panel.get_by_role('button', name=button, exact=True)
        expect(apply).to_be_visible()
        assert not saves or saves[-1] == originals
        expect(panel).not_to_contain_text(originals[i]['expression'])
        assert panel.evaluate('el => el.scrollWidth<=el.clientWidth+1')
        if addition:
            expect(panel).to_contain_text(addition)
        apply.tap() if width == 320 else apply.click()
        expect(sync).to_have_text('Saved')
        assert saves
        edited = saves[-1][i]
        assert edited['sourceWarning'] == 'Keep the unit note.' and edited['points'] == 3
        assert not edited.get('approved') and not edited.get('verified')
        if addition:
            assert edited['type'] == 'numfunc' and edited['expression'] == originals[i]['expression']
            expect(card.get_by_label('Prompt', exact=True)).to_be_focused()
            assert edited['prompt'] == originals[i]['prompt'].rstrip('.')+'. '+addition
            summary.press('Enter')
            expect(panel).to_contain_text('Students must')
            expect(panel.get_by_role('button')).to_have_count(0)
        else:
            key = originals[i].get('referenceKey', originals[i]['expression'])
            assert edited['type'] == 'essay' and edited['referenceKey'] == key
            expect(card.get_by_label('Teacher reference only')).to_have_value(key)
            expect(card.get_by_label('Teacher reference only')).to_be_focused()
        undo.click()
        expect(sync).to_have_text('Saved')
        assert saves[-1] == originals
    panel = cards.first.locator('.studio-expression-review')
    panel.locator('summary').press('Enter')
    expect(panel.get_by_role('button', name='Require a reduced fraction')).to_be_visible()
    cards.first.get_by_label('Correct expression').fill('5/7')
    expect(panel.get_by_role('button')).to_have_count(0)
    panel.locator('summary').press('Enter')
    expect(panel.get_by_role('button', name='Use Free response')).to_be_visible()
    expect(panel.get_by_role('button', name='Require a reduced fraction')).to_have_count(0)
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as p:
        browser = getattr(p, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
        browser.close()
    print('Expression directions, manual grading, key edits, focus and undo passed.')
