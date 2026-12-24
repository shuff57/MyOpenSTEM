"""Fix this question and Check against page, on the real Studio page.

PHP_BIN=php BROWSER=chromium|webkit python3 tests/stemstudio_fix_browser.py

The API is served in memory; the proposed fix is built and rendered by the real
server code with a scripted model. No model or database is used.
"""
import base64
import hashlib
import json
import os
import re
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html
from stemstudio_source_reconnect import server

FIX = r"""<?php
define('SIM_NAME','figuregrid');
require 'tests/sim_engine.php';
require_once 'includes/stemstudiofix.php';
$CFG['GEN']['filesigsecret']=[str_repeat('T',32)];
$v=json_decode(%s,true,64,JSON_THROW_ON_ERROR);
echo json_encode(stemStudioFixQuestion($DBH,$v['item'],$v['note'],isset($v['reply']['figure']),
    ['png'=>file_get_contents('img/studio/spring.png')],true,static fn()=>$v['reply']),JSON_THROW_ON_ERROR);
"""


def proposal(item, note, reply=None):
    data = json.dumps(dict(item=item, note=note, reply=reply or dict(
        found=True, summary='Restored the negative sign. <img src=x onerror="window.hacked=1">',
        question=dict(prompt='Find -3 - 8.', number='-11'))))
    source = "base64_decode('" + base64.b64encode(data.encode()).decode() + "')"
    result = subprocess.run([os.environ.get('PHP_BIN', 'php')], cwd=ROOT, capture_output=True, text=True,
                            input=FIX % source)
    assert result.returncode == 0, (result.stdout, result.stderr)
    return json.loads(result.stdout)


def card(number, **extra):
    return dict(title='Page 1 · ' + str(number), type='number', prompt='Find 3 - 8.', number='5', points=2,
                worksheetImport=True, sourcePage=1, sourceLabel='Signs.png · Page 1', approved=False, **extra)


PNG = (ROOT / 'img/studio/spring.png').read_bytes()
UPLOAD = dict(name='Signs.png', mimeType='image/png', buffer=PNG)


def unavailable(browser, html):
    # Without worksheet inference neither button is offered.
    page = browser.new_page()
    page.set_default_timeout(20000)
    store = dict(document=dict(title='Signs', questions=[card(1)]), revision=1)

    def respond(route):
        url = urlsplit(route.request.url)
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={'draft': store, 'worksheet': {'document': None, 'revision': 0},
                    'courseBooks': [], 'coursePdfs': [], 'settings': {'revision': 0, 'document': {
                        'grading': False, 'rubricOverrides': {}, 'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            return route.fulfill(json={'fields': [], 'notes': [], 'check': {'points': 1, 'seeds': [1], 'html': 'Q'}})
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php', timeout=30000)
    expect(page.locator('#studio-draft-questions > fieldset')).to_have_count(1)
    for name in ('Fix this question', 'Check against page', 'Check all against page'):
        expect(page.get_by_role('button', name=name)).to_have_count(0)
    page.close()


def exercise(browser, width, html):
    engine = browser.browser_type.name
    original = dict(title='Signs', sourceLabel='Signs.png', questions=[card(1), card(2), card(3)])
    linked = server(original, image=base64.b64encode(PNG).decode(), page=1)
    store = dict(document=linked['doc'], revision=1)
    log = dict(fix=0, decisions=[], parity=[], pages=[], fail=None, verdicts={}, reply=None, uploads=0,
               refuse=False, crop=None)
    page = browser.new_page(viewport={'width': width, 'height': 840}, has_touch=width < 500)
    page.set_default_timeout(20000)
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))

    def fields(request):
        # WebKit exposes the fields but not the bytes of an attached file.
        body = request.post_data_buffer
        if not body or 'boundary=' not in request.headers.get('content-type', ''):
            return None
        boundary = request.headers['content-type'].split('boundary=')[1].encode()
        found = {}
        for part in body.split(b'--' + boundary)[1:-1]:
            head, _, value = part.partition(b'\r\n\r\n')
            found[head.split(b'name="')[1].split(b'"')[0].decode()] = value[:-2]
        return found

    def respond(route):
        request = route.request
        url = urlsplit(request.url)
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={'draft': store, 'sourceGroups': linked['groups'], 'tableModes': [],
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                 'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'acceptance':
                return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 1, 'seeds': [1], 'html': 'Question'}})
            if action == 'autosave':
                assert request.post_data_json['revision'] == store['revision']
                store.update(document=request.post_data_json['draft'], revision=store['revision'] + 1)
                return route.fulfill(json={'revision': store['revision']})
            form = fields(request)
            if action == 'fixQuestion':
                log['fix'] += 1
                if log['fail']:
                    return route.fulfill(status=502, json={'error': log['fail']})
                if form:
                    assert int(form['revision']) == store['revision'], (form['revision'], store['revision'])
                    assert form['page'] == b'1' and form['note'] == b'The 3 is negative.', form
                    assert 'file' in form and (engine != 'chromium' or form['file'] == PNG)
                    index = int(form['index'])
                else:
                    index = log['index']
                reply = proposal(store['document']['questions'][index], 'The 3 is negative.', log['reply'])
                log['crop'] = (reply['newFigure'] or {}).get('id')
                log['after'] = reply['after']
                return route.fulfill(json=dict(reply, caseId='case-' + str(log['fix']), cost={'nano': 12000000}))
            if action == 'saveIllustration':
                log['uploads'] += 1
                if log['refuse']:
                    return route.fulfill(status=422, json={'error': 'Choose a readable figure.'})
                if form and engine == 'chromium':
                    assert 'studio-' + hashlib.sha256(form['file']).hexdigest() == log['crop']
                return route.fulfill(json={'id': log['crop']})
            if action == 'fixDecision':
                log['decisions'].append((form or {}).get('accepted', b'?'))
                return route.fulfill(json={'logged': True})
            if action == 'parityCheck':
                indices = json.loads(form['indices']) if form else log['indices']
                log['parity'].append(indices)
                if log['fail']:
                    return route.fulfill(status=502, json={'error': log['fail']})
                results = [dict(index=i, status='differs', differences=[
                               dict(field='numbers', page='-3 <b>', question='3')])
                           if log['verdicts'].get(i) == 'differs' else
                           dict(index=i, status=log['verdicts'].get(i, 'match'), differences=[], reason='')
                           for i in indices if log['verdicts'].get(i) != 'missing']
                return route.fulfill(json={'results': results, 'cost': {'nano': 5000000}})
            if action == 'publish':
                saved = dict(document=dict(store['document'], published=[1, 2, 3]), revision=store['revision'] + 1)
                store.update(saved)
                return route.fulfill(json={'saved': saved, 'settings': None, 'questionsWithRubrics': 0,
                                           'corrections': [{'caseId': 'manual-1', 'index': 0}]})
            if action == 'correctionPage':
                log['pages'].append((form or {}).get('caseId', b'?'))
                return route.fulfill(json={'logged': True})
            errors.append(action)
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', respond)
    page.route('blob:https://studio.test/**', lambda route: route.continue_())
    cards = page.locator('#studio-draft-questions > fieldset')
    dialog = page.get_by_role('dialog', name='Fix question 1')
    sync = page.locator('#studio-sync')
    message = page.locator('#studio-message')

    def fix_button(i):
        return cards.nth(i).get_by_role('button', name='Fix this question')

    def prompt(i):
        return store['document']['questions'][i]['prompt']

    def saved():
        expect(sync).to_have_text('Saved')

    def loaded(count):
        expect(cards).to_have_count(count)
        # Panels stay inert until the initial load has finished.
        expect(page.locator('.studio-panel[aria-busy]')).to_have_count(0)

    # Controls inside a card are used by keyboard. "What will be accepted", above
    # them, loads when the card scrolls into view and then changes height, so a
    # pointer press and release can land on different elements.
    def activate(control):
        control.press('Enter')

    def tap(control, i):
        # A real pointer click, once that panel has had time to load and settle.
        control.scroll_into_view_if_needed()
        page.wait_for_timeout(500)
        expect(cards.nth(i).locator('.studio-acceptance [role=status]')).to_be_hidden()
        control.click()

    def approve(i):
        box = cards.nth(i).locator('[data-approval]')
        box.press('Space')
        expect(box).to_be_checked()

    def propose():
        log['index'] = 0
        activate(fix_button(0))
        expect(dialog).to_be_visible()
        dialog.get_by_label('What is wrong?').fill('The 3 is negative.')
        dialog.get_by_role('button', name='Get a fix').click()

    page.goto('https://studio.test/course/stemstudio.php', timeout=30000)
    loaded(3)

    # After a reload there is no file: say so and offer to reconnect; no call.
    activate(fix_button(0))
    expect(cards.nth(0)).to_contain_text('Reconnect the worksheet file first. Page 1 is needed.')
    expect(page.get_by_role('dialog')).to_have_count(0)
    activate(cards.nth(0).get_by_role('button', name='Check against page'))
    expect(cards.nth(0).locator('[data-parity]')).to_contain_text('not checked. Reconnect')
    assert log['fix'] == 0 and not log['parity']
    activate(cards.nth(0).locator('[data-parity]').get_by_role('button', name='Choose the worksheet file'))
    expect(page.locator('#studio-compare-file')).to_be_focused()
    # The whole-worksheet reconnect links every card at once.
    panel = page.locator('#studio-reconnect')
    panel.locator('input').set_input_files(UPLOAD)
    panel.get_by_role('button', name='Reconnect 3 questions').click()
    expect(panel).to_be_hidden()
    page.locator('#studio-close-compare').click()
    # The requests to reconnect are gone once the file is back.
    expect(cards.nth(0)).not_to_contain_text('Reconnect the worksheet file first')
    expect(cards.nth(0).get_by_role('button', name='Choose the worksheet file')).to_have_count(0)

    # An empty note stays in the dialog; Cancel returns focus.
    tap(fix_button(0), 0)
    expect(dialog.get_by_label('What is wrong?')).to_be_focused()
    dialog.get_by_role('button', name='Get a fix').click()
    expect(dialog.get_by_role('alert')).to_have_text('Say what is wrong with this question.')
    dialog.get_by_role('button', name='Cancel').click()
    expect(fix_button(0)).to_be_focused()
    assert log['fix'] == 0

    # A failed request changes nothing.
    log['fail'] = 'The model is unavailable.'
    propose()
    expect(dialog.get_by_role('alert')).to_have_text('The model is unavailable. Your question is unchanged.')
    dialog.get_by_role('button', name='Cancel').click()
    # A typed note is protected from Escape; Cancel above discards it.
    log['fail'] = None
    assert prompt(0) == 'Find 3 - 8.'

    # Before and after, with keys. Escape keeps the proposal open; rejecting it changes nothing.
    revision = store['revision']
    propose()
    keep = dialog.get_by_role('button', name='Keep the current question')
    expect(keep).to_be_visible()
    expect(dialog.get_by_role('region', name='Current question')).to_contain_text('Find 3 - 8.')
    after = dialog.get_by_role('region', name='New version')
    expect(after).to_contain_text('Find -3 - 8.')
    # Both columns say what earns credit and mark where they differ.
    current = dialog.get_by_role('region', name='Current question')
    for column, mine, theirs in ((current, '5', '-11'), (after, '-11', '5')):
        expect(column.get_by_role('heading', name='What earns credit')).to_be_visible()
        credit = column.locator('.studio-fix-credit')
        expect(credit.locator('dd').filter(has_text=re.compile('^' + mine + r' \(changed\)$')).first).to_be_visible()
        expect(credit.locator('dd').filter(has_text=re.compile('^' + theirs + r' \(changed\)$')).first).to_be_visible()
        expect(column.locator('dl:not(.studio-fix-credit) dd').filter(has_text=mine)).to_contain_text('(changed)')
    expect(dialog).to_contain_text('AI cost $0.012')
    expect(dialog).to_contain_text('<img src=x')
    assert page.evaluate('window.hacked===undefined')
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1'), 'dialog overflows'
    assert dialog.locator('.studio-question-preview :is([id], [name])').count() == 0
    assert dialog.locator('.studio-question-preview :is(input, select, textarea):enabled').count() == 0
    page.keyboard.press('Escape')
    expect(dialog).to_be_visible()
    keep.click()
    expect(page.get_by_role('dialog')).to_have_count(0)
    assert store['revision'] == revision and prompt(0) == 'Find 3 - 8.'

    # A card that changes while the teacher decides is not overwritten.
    propose()
    expect(dialog.get_by_role('button', name='Use this version')).to_be_visible()
    cards.nth(0).locator('textarea').first.evaluate(
        "el=>{el.value='Find 3 - 9.';el.dispatchEvent(new Event('input',{bubbles:true}))}")
    dialog.get_by_role('button', name='Use this version').click()
    expect(dialog.get_by_role('alert')).to_contain_text('nothing was replaced')
    dialog.get_by_role('button', name='Keep the current question').click()
    saved()
    assert prompt(0) == 'Find 3 - 9.'
    page.locator('#studio-undo-draft').click()
    saved()

    # Accept, then Undo and Redo. The file stays linked to the new card.
    approval = cards.nth(0).locator('[data-approval]')
    approve(0)
    saved()
    propose()
    dialog.get_by_role('button', name='Use this version').click()
    expect(page.get_by_role('dialog')).to_have_count(0)
    expect(message).to_contain_text('now uses the new version')
    expect(fix_button(0)).to_be_focused()
    expect(cards.nth(0).locator('textarea').first).to_have_value('Find -3 - 8.')
    expect(approval).not_to_be_checked()
    saved()
    fixed = store['document']['questions'][0]
    assert fixed['prompt'] == 'Find -3 - 8.' and fixed['number'] == '-11' and fixed['approved'] is False
    assert fixed['points'] == 2 and fixed['sourcePage'] == 1 and fixed['sourceLabel'] == 'Signs.png · Page 1'
    assert not {'verified', 'answerVerified', 'answerSeal', 'sourceCheck', 'answerCheck'} & set(fixed)
    # Nothing but review marks may differ from the proposal the log recorded.
    assert {k: v for k, v in fixed.items() if k != 'approved'} == {
        k: v for k, v in log['after'].items() if k != 'approved'}, (fixed, log['after'])
    page.locator('#studio-undo-draft').click()
    saved()
    assert prompt(0) == 'Find 3 - 8.' and store['document']['questions'][0]['approved'] is True
    activate(fix_button(0))
    expect(dialog).to_be_visible()
    dialog.get_by_role('button', name='Cancel').click()
    page.locator('#studio-redo-draft').click()
    saved()
    assert prompt(0) == 'Find -3 - 8.'
    activate(fix_button(0))
    expect(dialog).to_be_visible()
    dialog.get_by_role('button', name='Cancel').click()

    # Check all: match, differs and a missing result are told apart, and a
    # difference is flagged even on an approved card.
    for i in range(3):
        if not cards.nth(i).locator('[data-approval]').is_checked():
            approve(i)
    saved()
    filter_review = page.locator('#studio-filter-review')
    expect(filter_review).to_be_hidden()
    log.update(verdicts={1: 'differs', 2: 'missing'}, indices=[0, 1, 2], parity=[])
    check_all = page.get_by_role('button', name='Check all against page')
    check_all.click()
    states = cards.locator('[data-parity]')
    expect(states.nth(0)).to_contain_text('matches page 1')
    expect(states.nth(1)).to_contain_text('differs from page 1')
    expect(states.nth(1)).to_contain_text('Page: “-3 <b>”')
    expect(states.nth(2)).to_contain_text('not checked. No result came back')
    expect(page.get_by_role('status').filter(has_text='Page check finished')).to_contain_text(
        '1 match · 1 differ · 1 not checked')
    assert log['parity'] == [[0, 1, 2]]
    expect(filter_review).to_have_text('Needs review only (1)')
    for i in range(3):
        expect(cards.nth(i).locator('[data-approval]')).to_be_checked()
    filter_review.click()
    expect(cards.nth(1)).to_be_visible()
    expect(cards.nth(0)).to_be_hidden()
    expect(page.locator('#studio-next-review')).to_be_visible()
    page.locator('#studio-filter-review').click()
    # Checking all again only sends what has no result.
    log.update(indices=[2], verdicts={}, parity=[])
    check_all.click()
    expect(states.nth(2)).to_contain_text('matches page 1')
    assert log['parity'] == [[2]]
    # An edit makes the result stale and removes the flag.
    cards.nth(1).locator('textarea').first.fill('Find -3 - 8 again.')
    expect(states.nth(1)).to_contain_text('changed since the last check')
    approve(1)
    expect(filter_review).to_be_hidden()
    saved()
    # An error is "not checked", never a match.
    log.update(fail='The model is unavailable.', indices=[1])
    tap(cards.nth(1).get_by_role('button', name='Check against page'), 1)
    expect(states.nth(1)).to_contain_text('not checked. The model is unavailable.')
    log['fail'] = None
    for i in range(3):
        box = cards.nth(i).get_by_role('button', name='Check against page').bounding_box()
        assert box['height'] >= 24, box

    # Publishing sends the source page for logged manual edits.
    page.locator('#studio-publish').evaluate('b=>b.disabled=false')
    page.locator('#studio-publish').click()
    expect(page.get_by_role('button', name='Copy to new draft')).to_have_count(3)
    expect(page.get_by_role('button', name='Fix this question')).to_have_count(0)
    expect(check_all).to_be_hidden()
    page.wait_for_timeout(300)
    assert len(log['pages']) == 1, log['pages']
    # A published question is fixed only after copying it to a new draft.
    activate(page.get_by_role('button', name='Copy to new draft').first)
    expect(cards).to_have_count(1)
    saved()
    copied = store['document']['questions'][0]
    assert copied['sourcePage'] == 1 and copied['worksheetImport'] is True and copied.get('approved') is not True
    expect(fix_button(0)).to_be_visible()

    # A reload forgets the file and the results; the per-question picker reconnects.
    page.reload()
    loaded(1)
    expect(cards.nth(0).locator('[data-parity]')).to_be_empty()
    activate(fix_button(0))
    activate(cards.nth(0).get_by_role('button', name='Choose the worksheet file').first)
    page.locator('#studio-compare-file').set_input_files(UPLOAD)
    page.locator('#studio-close-compare').click()
    # The card already holds the earlier fix, so offer a further change.
    log['reply'] = dict(found=True, summary='One less.', question=dict(number='-12'))
    propose()
    expect(dialog.get_by_role('button', name='Use this version')).to_be_visible()
    dialog.get_by_role('button', name='Keep the current question').click()
    page.wait_for_timeout(300)
    if engine == 'chromium':
        assert log['decisions'] == [b'0', b'0', b'1', b'0'], log['decisions']
        assert log['pages'] == [b'manual-1']
    assert len(log['decisions']) == 4 and not errors, (log['decisions'], errors)

    # A new version whose answers cannot be listed is shown, but not offered.
    log['reply'] = {'found': True, 'summary': 'Reworded.', 'question': {'prompt': 'Use your answer to question 3.'}}
    propose()
    expect(dialog.get_by_role('region', name='New version')).to_contain_text('no answer earns credit')
    expect(dialog).to_contain_text('The new version cannot be used')
    expect(dialog.get_by_role('button', name='Use this version')).to_be_hidden()
    dialog.get_by_role('button', name='Keep the current question').click()
    expect(page.get_by_role('dialog')).to_have_count(0)

    # A reply that changes nothing offers nothing to accept.
    log['reply'] = dict(found=True, summary='Nothing to change.', question={})
    propose()
    expect(dialog).to_contain_text('The model made no changes.')
    expect(dialog.get_by_role('status')).to_contain_text('Your question is unchanged.')
    expect(dialog.get_by_role('button', name='Use this version')).to_be_hidden()
    expect(dialog.get_by_role('heading', name='New version')).to_have_count(0)
    dialog.get_by_role('button', name='Close').click()
    expect(dialog).to_have_count(0)

    # A new crop is previewed from the proposal and stored only on accept.
    log['reply'] = dict(found=True, summary='Cropped again.', question={},
                        figure=dict(action='crop', box=[100, 100, 600, 600]))
    propose()
    expect(dialog.locator('img[src^="data:image/png;base64,"]')).to_have_count(1)
    dialog.get_by_role('button', name='Keep the current question').click()
    expect(dialog).to_have_count(0)
    assert log['uploads'] == 0 and 'diagram' not in store['document']['questions'][0]
    propose()
    log['refuse'] = True
    dialog.get_by_role('button', name='Use this version').click()
    expect(dialog.get_by_role('alert')).to_contain_text('Your question is unchanged.')
    expect(dialog.get_by_role('button', name='Use this version')).to_be_focused()
    assert log['uploads'] == 1 and 'diagram' not in store['document']['questions'][0]
    log['refuse'] = False
    dialog.get_by_role('button', name='Use this version').click()
    expect(dialog).to_have_count(0)
    saved()
    assert log['uploads'] == 2 and store['document']['questions'][0]['diagram']['id'] == log['crop']
    # A new title is not the content a hold was raised on: the hold survives accept.
    held = store['document']['questions'][0]
    held.pop('diagram')
    hold = dict(notices=['Cannot be assigned yet: x.'])
    held.update(compileHold=hold, sourceWarning='Cannot be assigned yet: x.', approved=False)
    page.reload()
    loaded(1)
    activate(fix_button(0))
    activate(cards.nth(0).get_by_role('button', name='Choose the worksheet file').first)
    page.locator('#studio-compare-file').set_input_files(UPLOAD)
    page.locator('#studio-close-compare').click()
    log['reply'] = dict(found=True, summary='Renamed.', question=dict(title='Page 1 · 1a'))
    propose()
    dialog.get_by_role('button', name='Use this version').click()
    expect(dialog).to_have_count(0)
    saved()
    renamed = store['document']['questions'][0]
    assert renamed['title'] == 'Page 1 · 1a' and renamed.get('compileHold') == hold, renamed
    assert 'Cannot be assigned yet: x.' in renamed['sourceWarning'], renamed
    assert not errors, errors
    page.close()
    print(engine, width, 'px: fix, reject, stale, accept, undo, redo, check, filter, publish, copy, reload, no change, new figure, hold passed.')


if __name__ == '__main__':
    plain = page_html()
    html = plain.replace(b'data-redraw="0"', b'data-redraw="1"')
    assert b'data-redraw="1"' in html
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        unavailable(browser, plain)
        for width in (1180, 320):
            exercise(browser, width, html)
        browser.close()
