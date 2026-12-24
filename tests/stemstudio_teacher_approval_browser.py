"""The review screen for imported cards, against the real compiler and scorer.

PHP_BIN=php python3 tests/stemstudio_teacher_approval_browser.py [screenshot-directory]
No database, server or model call. Autosave is kept in memory.
"""
import json
import os
from pathlib import Path
import re
from subprocess import check_output
import sys
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html

SHOTS = Path(sys.argv[1]) if len(sys.argv) > 1 else None


def php(action, body=None):
    out = check_output([os.environ.get('PHP_BIN', 'php'), 'tests/stemstudio_teacher_approval_api.php'],
                       cwd=ROOT, input=json.dumps({'action': action, 'body': body or {}}).encode())
    return json.loads(out)


def screen(browser, width, html, questions, upload=None):
    page = browser.new_page(viewport={'width': width, 'height': 900})
    page.set_default_timeout(60000)
    errors, saves = [], []
    page.on('pageerror', lambda exc: errors.append(str(exc)))
    draft = {'title': 'Cells', 'questions': json.loads(json.dumps(questions))}

    def respond(route):
        req = route.request
        url = urlsplit(req.url)
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={'draft': {'document': draft, 'revision': 1},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                                             'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if upload and action == 'convertWorksheet':
                return route.fulfill(json={'draft': {'title': 'Cells', 'sourceLabel': 'cells.png',
                    'questions': upload}, 'usage': {'calls': 0, 'total': 0, 'latest': 0}})
            if upload and action == 'importCost':
                return route.fulfill(json={'usage': {'calls': 0, 'total': 0, 'latest': 0}})
            if action == 'autosave':
                saves.append(req.post_data_json['draft'])
                return route.fulfill(json={'revision': req.post_data_json['revision'] + 1})
            if action in ('acceptance', 'previewItem', 'check', 'trialItem'):
                data = php(action, req.post_data_json)
                return route.fulfill(status=400 if 'error' in data else 200, json=data)
            errors.append(action)
            return route.abort()
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(path=ROOT / 'img/studio/sphere.png')
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(len(questions))
    page.saves = saves
    return page, cards, errors


def editing(browser, width, html):
    """A hold goes once its card is edited, and a long label set can still grow."""
    notice = 'Cannot be assigned yet. Correct number: check the key.'
    held = {'type': 'number', 'title': 'Held', 'points': 1, 'worksheetImport': True, 'prompt': 'What is 2 + 2?',
            'number': '4', 'sourceWarning': 'Check the crop. ' + notice, 'compileHold': {'notices': [notice]}}
    parts = [{'type': 'string', 'points': 1, 'prompt': f'Label {n}: ___', 'blankanswer': f'part {n}'}
             for n in range(1, 13)]
    parts.append({'type': 'essay', 'points': 1, 'prompt': 'Label 13: ___'})
    labels = {'type': 'multipart', 'title': 'Cell', 'points': 13, 'worksheetImport': True,
              'prompt': 'Name each labelled structure.', 'parts': parts,
              'diagram': {'id': 'studio-' + 'a' * 64, 'alt': 'A cell with thirteen labels'}}
    page, cards, errors = screen(browser, width, html, [held, labels])
    saves = page.saves
    warning = cards.nth(0).locator('.studio-error').first
    expect(warning).to_contain_text(notice)
    # A title is not the content the hold was raised on.
    cards.nth(0).get_by_label('Title', exact=True).fill('Sum')
    expect(warning).to_contain_text(notice)
    cards.nth(0).locator('[data-review-field="number"]').fill('5')
    expect(warning).not_to_contain_text(notice)
    expect(warning).to_contain_text('Check the crop.')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert 'compileHold' not in saves[-1]['questions'][0]
    assert saves[-1]['questions'][0]['sourceWarning'] == 'Check the crop.'
    assert saves[-1]['questions'][1].get('compileHold') is None

    add = cards.nth(1).get_by_role('button', name='Add part', exact=True)
    expect(add).to_be_enabled()
    add.click()
    expect(cards.nth(1).locator('.studio-parts > fieldset')).to_have_count(14)
    expect(add).to_be_enabled()
    assert not errors, errors
    page.close()


def imported(browser, width, html, questions):
    """An import reply cannot bring its own approval."""
    reply = [dict(q, approved=True) for q in questions[:2]]
    page, cards, errors = screen(browser, width, html, [], upload=reply)
    page.locator('#studio-upload').click()
    form = page.locator('#studio-worksheet-source')
    form.locator('input[type=file]').set_input_files(
        {'name': 'cells.png', 'mimeType': 'image/png', 'buffer': (ROOT / 'img/studio/sphere.png').read_bytes()})
    # The offline page has no conversion service configured, so the button starts off.
    form.locator('button[type=submit]').evaluate('el => el.disabled = false')
    form.locator('button[type=submit]').click()
    expect(cards).to_have_count(2)
    for i in (0, 1):
        expect(cards.nth(i).locator('[data-approval]')).not_to_be_checked()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert not any(q.get('approved') for q in page.saves[-1]['questions'])
    page.locator('#studio-close-compare').click()
    page.locator('#studio-check').click()
    expect(page.locator('#studio-preview')).to_contain_text('Questions 1, 2: approve before adding')
    expect(page.locator('#studio-publish')).to_be_disabled()
    expect(page.locator('#studio-save-library')).to_be_disabled()
    assert not errors, errors
    page.close()


def exercise(browser, width, html, questions):
    page, cards, errors = screen(browser, width, html, questions)
    saves = page.saves
    approval = [cards.nth(i).locator('[data-approval]') for i in range(5)]
    # An automatically checked card asks for approval like any other.
    for box in approval:
        expect(box).to_be_visible()
        expect(box).not_to_be_checked()

    def panel(index):
        cards.nth(index).locator('.studio-acceptance').scroll_into_view_if_needed()
        return cards.nth(index).locator('.studio-acceptance')

    number = panel(0)
    expect(number).to_contain_text('Key: 4')
    expect(number).to_contain_text('Exact value only')
    words = panel(1)
    expect(words).to_contain_text('Key: mitochondria')
    expect(words).to_contain_text('mitochondrion')
    expect(words).to_contain_text(re.compile('AI'))
    if SHOTS:
        cards.nth(1).screenshot(path=SHOTS / f'accepted-{width}.png')

    # Try an answer before approving.
    number.get_by_role('button', name='Try an answer').click()
    box = number.locator('.studio-question-preview input[type=text]')
    box.fill('4')
    number.get_by_role('button', name='Check trial score').click()
    expect(number).to_contain_text(re.compile(r'1\s*(/|of|out of)\s*1|100'))
    if SHOTS:
        number.screenshot(path=SHOTS / f'try-{width}.png')
    expect(approval[0]).not_to_be_checked()

    page.locator('#studio-check').click()
    preview = page.locator('#studio-preview')
    expect(preview).to_contain_text('Questions 1, 2: approve before adding')
    expect(preview).to_contain_text('Questions 3, 4, 5: fix the problem shown below first')
    publish = page.locator('#studio-publish')
    library = page.locator('#studio-save-library')
    expect(publish).to_be_disabled()
    expect(library).to_be_disabled()
    # The empty key is named and its field is marked.
    expect(preview).to_contain_text('The “Correct number” field is empty.')
    empty = cards.nth(2).locator('[data-review-field="number"]')
    expect(empty).to_have_attribute('aria-invalid', 'true')
    preview.locator('article').nth(2).get_by_role('button', name='Go to the field').click()
    expect(empty).to_be_focused()
    cell = cards.nth(3).locator('.studio-table-editor table tr').nth(1).locator('td input').first
    expect(cell).to_have_attribute('aria-invalid', 'true')
    expect(cards.nth(3)).to_contain_text('No answer key in row 1, column 2')
    # The loose blank is named. Nothing asks for an approval the card cannot give.
    expect(approval[4]).to_be_disabled()
    expect(cards.nth(4)).not_to_contain_text('approve it')
    loose = preview.locator('article').nth(4)
    expect(loose).to_contain_text(re.compile('blank', re.I))
    expect(loose).not_to_contain_text('approve it')
    if SHOTS:
        page.locator('#studio-preview').screenshot(path=SHOTS / f'check-{width}.png')

    # Approval is kept until the key changes, and Undo brings both back.
    approval[0].check()
    expect(approval[0]).to_be_checked()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1]['questions'][0]['approved'] is True
    key = cards.nth(0).locator('[data-review-field="number"]')
    key.fill('5')
    expect(approval[0]).not_to_be_checked()
    expect(number).to_contain_text('Key: 5')
    expect(number.locator('.studio-question-preview')).to_have_count(0)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1]['questions'][0]['approved'] is False
    approval[1].check()
    prompt = cards.nth(1).locator('[data-review-field="prompt"]')
    prompt.fill('Which organelle releases energy? ___')
    expect(approval[1]).not_to_be_checked()
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'), 'Horizontal scroll'
    assert not errors, errors
    page.close()


def ready(browser, width, html, questions):
    """Approved, valid cards open both doors."""
    page, cards, errors = screen(browser, width, html, questions[:2])
    for i in (0, 1):
        cards.nth(i).locator('[data-approval]').check()
    page.locator('#studio-check').click()
    expect(page.locator('#studio-publish')).to_be_enabled()
    expect(page.locator('#studio-save-library')).to_be_enabled()
    expect(page.locator('#studio-preview')).not_to_contain_text('approve before adding')
    assert not errors, errors
    page.close()


def main():
    # Each answer from the real engine starts a fresh PHP process.
    expect.set_options(timeout=60000)
    html = page_html()
    questions = php('fixture')['questions']
    if SHOTS:
        SHOTS.mkdir(parents=True, exist_ok=True)
    with sync_playwright() as play:
        browser = play.chromium.launch()
        for width in (1280, 390):
            exercise(browser, width, html, questions)
            ready(browser, width, html, questions)
            editing(browser, width, html)
            imported(browser, width, html, questions)
            print(f'Teacher approval screen passed at {width}px')
        browser.close()


if __name__ == '__main__':
    main()
