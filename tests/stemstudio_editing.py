"""Keyboard, touch, preview and check feedback on Studio's real template and modules.

Run PHP_BIN=php python3 tests/stemstudio_editing.py. Only intercepted, local
fixtures are available to this browser. No site, classroom or model is required.
"""
from copy import deepcopy
from html import escape
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html
from stemstudio_draft_integrity import prevents_unload

PAGE = 'https://studio.test/course/stemstudio.php'
CARDS = '#studio-draft-questions > fieldset'
TITLES = ['Read a graph', 'Two routes', 'Compare plans', 'Starting value',
          'Slope triangle', 'Reflection', 'On a map', 'Exit question']


def example():
    questions = [dict(title=title, prompt=title, type='essay', points=2) for title in TITLES]
    questions[2].update(type='multipart', parts=[
        dict(type='essay', prompt=label, points=1) for label in ['First', 'Second']])
    questions[4]['diagram'] = dict(id='slope-triangle', alt='A line with a triangle.')
    questions[5]['points'] = 0
    return dict(title='Lines in context', questions=questions)


def rendered(q, index=0):
    if q['points'] < 1:
        return dict(index=index, error='Each question needs a positive whole-number point total.')
    if not q['prompt'].strip():
        return dict(index=index, error='Enter a prompt.')
    picture = ''
    if q.get('diagram'):
        alt = escape(q['diagram']['alt'])
        picture = f'<img src="/img/studio/slope-triangle.png" alt="{alt}" style="width:100%;height:auto">'
    html = f'<div class="question" role="region">{picture}<p>{escape(q["prompt"])}</p></div>'
    return dict(index=index, html=html, points=q['points'], seeds=[1])


class Studio:
    """Serialize requests against one revision, with failure injection by action."""
    def __init__(self, browser, html, width, draft=None):
        self.document = example() if draft is None else draft
        self.html = html
        self.revision = 1
        self.errors = []
        self.once = {}
        self.page = browser.new_page(viewport={'width':width, 'height':844 if width < 500 else 800},
                                     has_touch=width < 500, is_mobile=width < 500,
                                     offline=True, service_workers='block')
        self.page.set_default_timeout(8000)
        self.page.on('pageerror', lambda e: self.errors.append(str(e)))
        self.page.route('**/*', self.respond)

    def respond(self, route):
        request = route.request
        url = urlsplit(request.url)
        if url.hostname != 'studio.test':
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=self.html)
        if url.path != '/course/stemstudio-api.php':
            file = (ROOT / url.path.lstrip('/')).resolve()
            if file.is_relative_to(ROOT) and file.suffix in ('.js', '.css', '.png', '.json') and file.is_file():
                return route.fulfill(path=file)
            return route.abort()
        action = parse_qs(url.query)['action'][0]
        if action in self.once:
            return self.once.pop(action)(route)
        if action == 'load':
            return route.fulfill(json={
                'draft': {'revision':self.revision, 'document':self.document},
                'worksheet': {'revision':0, 'document':None}, 'courseBooks':[], 'coursePdfs':[],
                'settings': {'revision':0, 'document': {'grading':False, 'rubricOverrides':{},
                                                        'hints':'off', 'rubric':'', 'hintNotes':''}}})
        body = request.post_data_json
        if action == 'previewItem':
            return route.fulfill(json={'check':rendered(body['item'])})
        if action in ('autosave', 'saveDraft', 'check'):
            result = {}
            draft = body['draft']
            if action != 'check':
                if body['revision'] != self.revision:
                    return route.fulfill(status=409, json={'error':'This document changed.'})
                self.document = draft
                self.revision += 1
                if action == 'autosave':
                    return route.fulfill(json=dict(revision=self.revision))
                result['saved'] = dict(revision=self.revision, document=self.document)
            result['checks'] = [rendered(q,i) for i,q in enumerate(draft['questions'])]
            return route.fulfill(json=result)
        self.errors.append('Unexpected action '+action)
        return route.abort()

    def open(self):
        self.page.goto(PAGE)
        expect(self.page.locator('#studio-sync')).to_have_text('Saved')
        return self.page

    def close(self):
        self.page.context.close()
        assert not self.errors, self.errors
        assert not self.once, list(self.once)


# Use real key presses, including every Tab. A focus ring under a sticky bar
# is not reachable feedback even if the element is technically in the viewport.
def focused(page, locator):
    expect(locator).to_be_focused()
    page.wait_for_function("""() => {
        const e=document.activeElement, r=e.getBoundingClientRect();
        return e!==document.body && e.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2));
    }""", timeout=2500)


def tab_to(page, element, reverse=False, limit=60):
    for _ in range(limit):
        if element.evaluate('(e)=>e===document.activeElement'):
            focused(page, element)
            return
        page.keyboard.press('Shift+Tab' if reverse else 'Tab')
    raise AssertionError(f'Could not Tab to {element}')


def keyboard(browser, html):
    studio = Studio(browser, html, 1280)
    page = studio.open()
    p = page.locator
    press = page.keyboard.press
    cards = p(CARDS)
    tab_to(page, p('#studio-find'))
    page.keyboard.type('triangle')
    expect(p('#studio-order button:visible')).to_have_count(1)
    press('Enter')
    prompt = cards.nth(4).locator('[data-prompt]')
    focused(page, prompt)
    press('End')
    page.keyboard.type('?')
    assert prevents_unload(page)
    tab_to(page, p('#studio-preview-question'), reverse=True)
    press('Enter')
    preview = p('#studio-student')
    expect(preview.get_by_role('img', name='A line with a triangle.')).to_be_visible()
    expect(preview).to_contain_text('Slope triangle?')
    expect(preview).not_to_contain_text('seeds')
    for key in ['Tab'] * 5 + ['Shift+Tab'] * 5:
        press(key)
        assert preview.evaluate('(dialog)=>document.hasFocus() && dialog.contains(document.activeElement)')
    press('Escape')
    focused(page, prompt)
    tab_to(page, cards.nth(4).get_by_role('button', name='Move up', exact=True))
    press('Enter')
    moved = cards.nth(3).locator('[data-prompt]')
    focused(page, moved)
    expect(moved).to_have_value('Slope triangle?')
    expect(p('#studio-live h3')).to_contain_text('Question 4')
    expect(p('#studio-live')).to_contain_text('Slope triangle?')
    tab_to(page, p('#studio-undo-draft'))
    press('Enter')
    focused(page, p('#studio-undo-draft'))
    expect(prompt).to_have_value('Slope triangle?')
    tab_to(page, p('#studio-redo-draft'))
    press('Enter')
    focused(page, moved)
    expect(moved).to_have_value('Slope triangle?')
    tab_to(page, p('#studio-check'))
    press('Enter')
    points = cards.nth(5).locator('[data-points]')
    focused(page, points)
    expect(points).to_have_attribute('aria-invalid','true')
    expect(points).to_have_accessible_description('Enter a whole number from 1 to 9,998 for Points.')
    expect(p('#studio-publish')).to_be_disabled()
    press('Control+a')
    press('2')
    expect(points).not_to_have_attribute('aria-invalid','true')
    press('Control+s')
    expect(p('#studio-review-all')).to_be_visible()
    focused(page, points)
    assert not prevents_unload(page)
    assert studio.document['questions'][5]['points'] == 2
    assert studio.document['questions'][3]['prompt'] == 'Slope triangle?'
    tab_to(page, p('#studio-review-all'))
    press('Enter')
    focused(page, p('#studio-preview summary'))
    expect(p('#studio-preview article')).to_have_count(8)
    expect(p('#studio-preview')).not_to_contain_text('seeds')
    press('Tab')
    press('Enter')
    focused(page, cards.first.locator('[data-prompt]'))
    press('End')
    press('?')
    press('ArrowLeft')
    pos = cards.first.locator('[data-prompt]').evaluate('e=>e.selectionStart')
    press('Control+s')
    expect(p('#studio-review-all')).to_be_visible()
    focused(page, cards.first.locator('[data-prompt]'))
    assert cards.first.locator('[data-prompt]').evaluate('e=>e.selectionStart') == pos
    page.reload()
    expect(moved).to_have_value('Slope triangle?')
    expect(points).to_have_value('2')
    studio.close()


def touch(browser, html):
    studio = Studio(browser, html, 390)
    page = studio.open()
    p = page.locator
    cards = p(CARDS)
    p('#studio-questions-toggle').tap()
    expect(p('#studio-find')).not_to_be_focused()
    p('#studio-questions-picker').evaluate("""dialog => new Promise(resolve => {
        dialog.addEventListener('close', () => resolve(), {once:true});
        dialog.close();
        document.getElementById('studio-questions-toggle').click();
    })""")
    expect(p('#studio-questions-picker #studio-order')).to_be_visible()
    p('#studio-order button').nth(2).tap()
    parts = cards.nth(2).locator('fieldset')
    parts.last.get_by_role('button', name='Move up', exact=True).tap()
    focused(page, parts.first.locator('[data-prompt]'))
    expect(parts.first.locator('[data-prompt]')).to_have_value('Second')
    p('#studio-undo-draft').tap()
    expect(parts.last.locator('[data-prompt]')).to_have_value('Second')
    p('#studio-redo-draft').tap()
    expect(parts.first.locator('[data-prompt]')).to_have_value('Second')
    p('#studio-previous-question').tap()
    prompt = cards.nth(1).locator('[data-prompt]')
    prompt.fill('x^2')
    prompt.select_text()
    insert = cards.nth(1).get_by_role('button', name='Insert math')
    insert.tap()
    expect(prompt).to_have_value('`x^2`')
    focused(page, prompt)
    assert prompt.evaluate('e=>[e.selectionStart,e.selectionEnd]') == [1,4]
    insert.tap()
    expect(prompt).to_have_value('`x^2`')
    page.set_viewport_size({'width':390,'height':410})
    focused(page, prompt)
    page.set_viewport_size({'width':390,'height':844})
    p('[data-tab=worksheet]').tap()
    p('[data-tab=draft]').tap()
    focused(page, prompt)
    expect(prompt).to_have_value('`x^2`')
    p('#studio-preview-question').tap()
    expect(p('#studio-student')).to_contain_text('`x^2`')
    p('#studio-preview-back').tap()
    focused(page, prompt)
    p('#studio-questions-toggle').tap()
    p('#studio-order button').nth(4).tap()
    card = cards.nth(4)
    description = card.get_by_label('Image description for students')
    description.fill('A triangle marks the rise and run of a line.')
    focused(page, description)
    p('#studio-preview-question').tap()
    picture = p('#studio-student img')
    expect(picture).to_have_attribute('alt', description.input_value())
    page.wait_for_function("document.querySelector('#studio-student img')?.naturalWidth>0")
    assert picture.evaluate("""e=>Math.abs(e.width/e.height-e.naturalWidth/e.naturalHeight)<0.01""")
    expect(p('#studio-student .studio-image-description')).to_contain_text(description.input_value())
    expect(p('#studio-student .studio-image-description')).to_contain_text('for screen readers')
    explanation = p('#studio-student .studio-image-description p')
    expect(explanation).to_be_hidden()
    toggle = p('#studio-student .studio-image-description summary')
    toggle.tap()
    expect(explanation).to_be_visible()
    toggle.tap()
    expect(explanation).to_be_hidden()
    p('#studio-student .studio-zoom').tap()
    expect(p('#studio-student .studio-pan-help')).to_be_visible()
    viewport = p('#studio-student .studio-figure-window')
    focused(page, viewport)
    assert viewport.evaluate('e=>e.scrollWidth>2*e.clientWidth')
    assert p('#studio-student').evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    p('#studio-student .studio-zoom').tap()
    expect(p('#studio-student .studio-pan-help')).to_be_hidden()
    assert viewport.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    p('#studio-preview-back').tap()
    focused(page, description)
    p('#studio-save-draft').tap()
    focused(page, cards.nth(5).locator('[data-points]'))
    expect(p('#studio-sync')).to_have_text('Saved')
    expect(p('#studio-publish')).to_be_disabled()
    assert studio.document['questions'][1]['prompt'] == '`x^2`'
    assert studio.document['questions'][2]['parts'][0]['prompt'] == 'Second'
    assert studio.document['questions'][4]['diagram']['alt'] == description.input_value()
    assert not prevents_unload(page)
    page.reload()
    expect(p('#studio-position')).to_have_text('6 of 8')
    expect(cards.nth(5)).to_be_visible()
    studio.close()


def checks(browser, html):
    draft = example()
    draft['questions'][0]['prompt'] = ''
    studio = Studio(browser, html, 1280, draft)
    page = studio.open()
    p = page.locator
    cards = p(CARDS)
    check = p('#studio-check')
    publish = p('#studio-publish')
    check.click()
    focused(page, cards.first.locator('[data-prompt]'))
    expect(p('#studio-next-issue')).to_be_visible()
    expect(p('#studio-order .studio-has-issue')).to_have_count(2)
    p('#studio-next-issue').click()
    focused(page, cards.nth(5).locator('[data-points]'))
    cards.nth(5).locator('[data-points]').fill('2')
    expect(p('#studio-next-issue')).to_be_hidden()
    expect(p('#studio-preview details')).to_have_count(0)
    expect(publish).to_be_disabled()
    check.click()
    focused(page, cards.first.locator('[data-prompt]'))
    cards.first.locator('[data-prompt]').fill('Read a graph')
    check.click()
    expect(publish).to_be_enabled()
    studio.once['check'] = lambda route:route.fulfill(json={'checks':[]})
    check.click()
    expect(p('#studio-check-progress')).to_contain_text('missing')
    expect(publish).to_be_disabled()
    expect(p('#studio-save-library')).to_be_disabled()
    studio.once['check'] = lambda route:route.abort()
    check.click()
    expect(p('#studio-check-progress')).to_contain_text('try again')
    focused(page, check)
    check.click()
    expect(publish).to_be_enabled()
    expect(p('#studio-check-progress')).to_be_empty()
    p('#studio-review-all').click()
    focused(page, p('#studio-preview summary'))
    assert page.evaluate("""() => {
        const nav = document.querySelector('#studio-question-nav').getBoundingClientRect();
        const row = document.querySelector('.studio-current > .studio-structure').getBoundingClientRect();
        return nav.bottom<=row.top;
    }"""), 'Question navigation covers the last editing actions during review'
    tab_to(page, cards.first.get_by_role('button', name='Remove question'), reverse=True)
    cards.first.locator('[data-prompt]').fill('First')
    expect(publish).to_be_disabled()
    expect(p('#studio-review-all')).to_be_hidden()
    studio.close()


def recovery(browser, html):
    studio = Studio(browser, html, 390)
    page = studio.page
    p = page.locator
    studio.once['load'] = lambda route:route.abort()
    page.goto(PAGE)
    expect(p('#studio-load-issue')).to_be_visible()
    expect(p('#studio-new')).to_be_hidden()
    p('#studio-reload').tap()
    expect(p('#studio-sync')).to_have_text('Saved')
    prompt = p(CARDS).first.locator('[data-prompt]')
    prompt.fill('First')
    save = p('#studio-save-draft')
    studio.once['saveDraft'] = lambda route:route.fulfill(status=200, body='<!doctype html>Offline')
    save.tap()
    expect(p('#studio-sync')).to_have_text('Not saved')
    focused(page, p('#studio-retry-draft'))
    assert prevents_unload(page)
    expect(prompt).to_have_value('First')
    expect(p('#studio-publish')).to_be_disabled()
    assert studio.revision == 1
    p('[data-tab=worksheet]').tap()
    expect(p('#studio-draft-alert')).to_be_visible()
    p('[data-tab=draft]').tap()
    p('#studio-retry-draft').tap()
    expect(p('#studio-sync')).to_have_text('Saved')
    assert studio.document['questions'][0]['prompt'] == 'First'
    assert not prevents_unload(page)

    def received_but_no_reply(route):
        studio.document = route.request.post_data_json['draft']
        studio.revision += 1
        route.abort()
    studio.once['saveDraft'] = received_but_no_reply
    prompt.fill('Second')
    save.tap()
    expect(p('#studio-sync')).to_have_text('Not saved')
    assert prevents_unload(page)
    p('#studio-retry-draft').tap()
    p('#studio-review-draft').tap()
    choose = p('#studio-combine')
    expect(choose).to_have_text('Continue with saved copy')
    choose.tap()
    expect(p('#studio-sync')).to_have_text('Saved')
    expect(prompt).to_have_value('Second')
    assert not prevents_unload(page)
    assert studio.revision == 3

    # A direct manual save must respect a concurrent change just like autosave.
    studio.document = deepcopy(studio.document)
    studio.document['questions'][0]['prompt'] = 'First'
    studio.revision += 1
    prompt.fill('Read a graph')
    save.tap()
    focused(page, p('#studio-review-draft'))
    expect(save).to_be_disabled()
    expect(p('#studio-check')).to_be_disabled()
    page.set_viewport_size({'width':390, 'height':410})
    prompt.tap()
    focused(page, prompt)
    expect(p('#studio-review-draft')).to_be_in_viewport(ratio=1)
    page.set_viewport_size({'width':390, 'height':844})
    p('#studio-review-draft').tap()
    expect(p('#studio-open-saved')).to_be_visible()
    expect(choose).to_be_hidden()
    page.keyboard.press('Escape')
    assert studio.revision == 4 and studio.document['questions'][0]['prompt'] == 'First'
    expect(prompt).to_have_value('Read a graph')
    assert prevents_unload(page)
    studio.close()


def queued_questions(browser, html):
    for interrupted in [False, True]:
        studio = Studio(browser, html, 390)
        page = studio.open()
        p = page.locator
        held = []
        studio.once['autosave'] = held.append
        first = p(CARDS).first.locator('[data-prompt]')
        second = p(CARDS).nth(1).locator('[data-prompt]')
        with page.expect_request('**/*action=autosave'):
            first.fill('Read a graph?')
        p('#studio-next-question').tap()
        p('[data-tab=worksheet]').tap()
        p('[data-tab=draft]').tap()
        second.fill('Two routes?')
        assert prevents_unload(page) and len(held) == 1
        first_request = held.pop()
        assert first_request.request.post_data_json['draft']['questions'][1]['prompt'] == 'Two routes'
        if interrupted:
            first_request.abort()
            expect(p('#studio-sync')).to_have_text('Not saved')
            assert studio.document == example() and prevents_unload(page)
            p('#studio-retry-draft').tap()
        else:
            studio.respond(first_request)
            expect(p('#studio-sync')).to_contain_text('Unsaved changes')
            assert studio.document['questions'][1]['prompt'] == 'Two routes'
            assert prevents_unload(page)
        expect(p('#studio-sync')).to_have_text('Saved')
        wanted = example()
        wanted['questions'][0]['prompt'] = 'Read a graph?'
        wanted['questions'][1]['prompt'] = 'Two routes?'
        assert studio.document == wanted and not prevents_unload(page)
        assert studio.revision == (2 if interrupted else 3)
        page.reload()
        expect(first).to_have_value('Read a graph?')
        expect(second).to_have_value('Two routes?')
        studio.close()


def wording(browser, html):
    for width, keep in [(1280, 'mine'), (390, 'saved')]:
        studio = Studio(browser, html, width)
        page = studio.open()
        p = page.locator
        press = page.keyboard.press
        prompt = p(CARDS).first.locator('[data-prompt]')
        local, remote = 'Read a graph?', 'Read a graph.'
        if width==390:
            page.set_viewport_size({'width':390, 'height':410})
            local, remote = ' '.join([local]*4), ' '.join([remote]*3)
        studio.document['questions'][0]['prompt'] = remote
        studio.revision += 1
        prompt.fill(local)
        expect(p('#studio-review-draft')).to_be_visible()
        press('Control+s')
        review = p('#studio-review-draft')
        focused(page, review)
        press('Enter')
        choices = p('#studio-wording')
        confirm = p('#studio-save-wording')
        expect(p('#studio-wording-mine')).to_have_text(local)
        expect(p('#studio-wording-saved')).to_have_text(remote)
        expect(choices.locator(':checked')).to_have_count(0)
        expect(confirm).to_be_disabled()
        selected = choices.locator(f'[value={keep}]')
        focused(page, choices.locator('[value=mine]'))
        if width==390:
            expect(confirm).to_be_in_viewport(ratio=1)
            expect(p('#studio-keep-editing')).to_be_in_viewport(ratio=1)
            selected.tap()
        else:
            press('Shift+Tab')
            focused(page, p('#studio-open-saved'))
            press('Tab')
            focused(page, selected)
            press('ArrowDown')
            press('ArrowUp')
        expect(selected).to_be_checked()
        expect(confirm).to_be_enabled()
        press('Escape')
        focused(page, review)
        expect(prompt).to_have_value(local)
        assert prevents_unload(page) and studio.revision == 2
        press('Enter')
        expect(choices).to_be_visible()
        expect(confirm).to_be_disabled()
        expect(choices.locator(':checked')).to_have_count(0)
        if width==390:
            selected.tap()
            confirm.tap()
        else:
            tab_to(page, selected)
            press('Space')
            press('Tab')
            focused(page, confirm)
            press('Enter')
        expect(p('#studio-sync')).to_have_text('Saved')
        expect(p('#studio-check-note')).to_contain_text('wording for question 1')
        focused(page, prompt)
        expect(p('#studio-undo-draft')).to_be_enabled()
        assert not prevents_unload(page)
        wanted = example()
        wanted['questions'][0]['prompt'] = local if keep=='mine' else remote
        assert studio.document == wanted and studio.revision == 3
        # Only the other wording is available. Nothing from the stale
        # document can be restored over newer work.
        if width==390:
            p('#studio-undo-draft').tap()
        else:
            press('Control+z')
        focused(page, prompt)
        expect(p('#studio-undo-draft')).to_be_disabled()
        other = deepcopy(wanted)
        other['questions'][0]['prompt'] = remote if keep=='mine' else local
        expect(prompt).to_have_value(other['questions'][0]['prompt'])
        expect(p('#studio-sync')).to_have_text('Saved')
        assert studio.document == other and studio.revision == 4
        if width==390:
            p('#studio-redo-draft').tap()
        else:
            press('Control+Shift+z')
        expect(p('#studio-sync')).to_have_text('Saved')
        assert studio.document == wanted and studio.revision == 5
        page.reload()
        expect(prompt).to_have_value(wanted['questions'][0]['prompt'])
        expect(p('#studio-undo-draft')).to_be_disabled()
        studio.close()


def wording_race(browser, html):
    studio = Studio(browser, html, 390)
    page = studio.open()
    p = page.locator
    prompt = p(CARDS).first.locator('[data-prompt]')
    studio.document['questions'][0]['prompt'] = 'Read a graph.'
    studio.revision += 1
    prompt.fill('Read a graph?')
    p('#studio-review-draft').tap()
    p('#studio-wording [value=mine]').tap()
    # The saved wording is stale by the time the teacher decides. Keep both
    # versions and offer no single-field resolution for a structural conflict.
    studio.document['questions'].reverse()
    studio.revision += 1
    p('#studio-save-wording').tap()
    expect(p('#studio-conflict-note')).to_contain_text('changed again')
    expect(p('#studio-wording')).to_be_hidden()
    p('#studio-keep-editing').tap()
    p('#studio-review-draft').tap()
    expect(p('#studio-open-saved')).to_be_visible()
    expect(p('#studio-wording')).to_be_hidden()
    expect(p('#studio-combine')).to_be_hidden()
    p('#studio-keep-editing').tap()
    expect(prompt).to_have_value('Read a graph?')
    assert studio.document['questions'][-1]['prompt']=='Read a graph.'
    assert prevents_unload(page) and studio.revision == 3
    studio.close()


def long_draft(browser, html):
    draft = example()
    draft['questions'] = [dict(draft['questions'][0],title=f'Item {i+1}') for i in range(100)]
    studio = Studio(browser, html, 1280, draft)
    page = studio.open()
    p = page.locator
    cards = p(CARDS)
    expect(p(CARDS+':visible')).to_have_count(1)
    expect(p('#studio-new')).to_be_disabled()
    # Revealing 99 hidden forms to refresh the review filter on each key
    # forces a full layout. Assert the underlying behavior, not CPU time.
    assert cards.first.locator('[data-prompt]').evaluate('''e=>{
        const listener=new MutationObserver(()=>{});
        const cards=document.getElementById('studio-draft-questions');
        listener.observe(cards,{attributes:true,attributeFilter:['hidden'],subtree:true});
        e.value+='?';
        e.dispatchEvent(new Event('input',{bubbles:true}));
        const changes=listener.takeRecords().filter(change=>change.target.parentElement===cards);
        listener.disconnect();
        return changes.length===0;
    }''')
    p('#studio-undo-draft').click()
    find = p('#studio-find')
    find.press('Tab')
    focused(page, p('#studio-order button').first)
    page.keyboard.press('Tab')
    focused(page, p('#studio-show-all'))
    find.fill('100')
    find.press('Enter')
    focused(page, cards.last.locator('[data-prompt]'))
    expect(p('#studio-position')).to_have_text('100 of 100')
    p('#studio-move-to').click()
    expect(p('#studio-move-position')).to_have_value('100')
    p('#studio-move-position').fill('101')
    expect(p('#studio-confirm-move')).to_be_disabled()
    p('#studio-move-position').fill('1')
    p('#studio-move-position').press('Enter')
    focused(page, cards.first.locator('[data-prompt]'))
    expect(cards.first.get_by_label('Title', exact=True)).to_have_value('Item 100')
    p('#studio-undo-draft').click()
    expect(cards.last.get_by_label('Title', exact=True)).to_have_value('Item 100')
    p('#studio-show-all').check()
    expect(p(CARDS+':visible')).to_have_count(100)
    focused(page, cards.last.locator('[data-prompt]'))
    p('#studio-show-all').uncheck()
    cards.last.get_by_role('button', name='Remove question').click()
    expect(p('#studio-position')).to_have_text('99 of 99')
    expect(p('#studio-live h3')).to_contain_text('Question 99')
    expect(p('#studio-new')).to_be_enabled()
    p('#studio-undo-draft').click()
    expect(p('#studio-position')).to_have_text('100 of 100')
    expect(cards.last.get_by_label('Title', exact=True)).to_have_value('Item 100')
    find.fill('no matches')
    expect(p('#studio-found')).to_contain_text('No matches')
    find.press('Escape')
    find.press('ArrowDown')
    page.keyboard.press('End')
    focused(page,p('#studio-order button').last)
    page.keyboard.press('Home')
    page.keyboard.press('Enter')
    focused(page, cards.first.locator('[data-prompt]'))
    for width in [320, 390, 640, 768, 930, 931, 1280]:
        page.set_viewport_size({'width':width, 'height':800})
        assert page.evaluate('document.documentElement.scrollWidth') <= width, width
        for button in p('.studio-draft-bar button, #studio-question-nav button:visible').all():
            box = button.bounding_box()
            assert box and min(box['width'],box['height']) >= 44, (width, button.inner_text(), box)
    studio.close()


def repeat(browser, html):
    for width in [390, 1280]:
        studio = Studio(browser, html, width)
        page = studio.open()
        p = page.locator
        press = page.keyboard.press
        mobile = width < 600
        cards = p(CARDS)
        if mobile:
            p('#studio-questions-toggle').tap()
            p('#studio-order button').nth(4).tap()
        else:
            tab_to(page,p('#studio-find'))
            page.keyboard.type('#5')
            press('Enter')
        expect(p('#studio-position')).to_have_text('5 of 8')
        if not mobile:
            tab_to(page,p('#studio-preview-question'),reverse=True)
            press('Enter')
            focused(page,p('#studio-preview-back'))
            press('Escape')
            focused(page,p('#studio-preview-question'))
        for cancel in (True, False):
            if mobile:
                p('#studio-questions-toggle').tap()
                p('#studio-move-to').tap()
            else:
                tab_to(page,p('#studio-move-to'),reverse=True)
                press('Enter')
            modal = p('#studio-move')
            focused(page,p('#studio-move-position'))
            expect(modal).to_contain_text('Slope triangle')
            expect(p('#studio-questions-picker')).to_be_hidden()
            hint = p('#studio-move-context')
            expect(hint).to_have_text('After “Starting value” and before “Reflection”.')
            if cancel:
                p('#studio-move-position').fill('9')
                expect(p('#studio-confirm-move')).to_be_disabled()
                expect(hint).to_have_text('Enter a whole number from 1 to 8.')
                if mobile:
                    p('#studio-cancel-move').tap()
                    focused(page,p('#studio-move-to'))
                    p('#studio-close-questions').tap()
                else:
                    press('Escape')
                    focused(page,p('#studio-move-to'))
                expect(p('#studio-position')).to_have_text('5 of 8')
                assert not prevents_unload(page)
                continue
            if mobile:
                p('#studio-move-position').fill('3')
                expect(hint).to_have_text('After “Two routes” and before “Compare plans”.')
                p('#studio-confirm-move').tap()
            else:
                press('Control+a')
                press('3')
                expect(hint).to_have_text('After “Two routes” and before “Compare plans”.')
                press('Enter')
            expect(modal).to_be_hidden()
        focused(page,cards.nth(2).locator('[data-prompt]'))
        expect(p('#studio-position')).to_have_text('3 of 8')
        move = cards.nth(2).get_by_role('button',name='Move up',exact=True)
        if mobile:
            move.tap()
        else:
            tab_to(page,move)
            press('Enter')
        expect(p('#studio-position')).to_have_text('2 of 8')
        undo = p('#studio-undo-draft')
        if mobile:
            undo.tap()
        else:
            tab_to(page,undo)
            press('Enter')
        focused(page,undo)
        expect(cards.nth(2).get_by_label('Title',exact=True)).to_have_value('Slope triangle')
        if mobile:
            undo.tap()
        else:
            press('Enter')
        expect(undo).to_be_disabled()
        expect(p('#studio-position')).to_have_text('5 of 8')
        focused(page, cards.nth(4).locator('[data-prompt]'))
        expect(cards.nth(4).get_by_label('Title',exact=True)).to_have_value('Slope triangle')
        expect(p('#studio-sync')).to_have_text('Saved')
        assert studio.document == example() and not prevents_unload(page)
        studio.close()


def move_across(browser, html):
    studio = Studio(browser, html, 390)
    page = studio.open()
    p = page.locator
    cards = p(CARDS)
    hint = p('#studio-move-context')
    for old, new, expected in [(1, 8, 'Last, after “Exit question”.'),
                               (8, 4, 'After “Starting value” and before “Slope triangle”.'),
                               (4, 1, 'First, before “Two routes”.')]:
        cards.nth(old-1).get_by_role('button',name='Move to…').tap()
        expect(p('#studio-move-heading')).to_contain_text('Read a graph')
        p('#studio-move-position').fill(str(new))
        expect(hint).to_have_text(expected)
        p('#studio-confirm-move').tap()
        moved = cards.nth(new-1).locator('[data-prompt]')
        focused(page, moved)
        expect(moved).to_have_value('Read a graph')
        expect(p('#studio-position')).to_have_text(f'{new} of 8')
    expect(p('#studio-sync')).to_have_text('Saved')
    assert studio.document == example() and not prevents_unload(page)
    studio.close()


def shortcuts(browser, html):
    studio = Studio(browser, html, 1280)
    page = studio.open()
    press = page.keyboard.press
    p = page.locator
    cards = p(CARDS)
    tab_to(page, p('#studio-find'))
    page.keyboard.type('#5')
    press('Enter')
    tab_to(page, cards.nth(4).get_by_role('button', name='Move up', exact=True))
    press('Enter')
    moved = cards.nth(3).locator('[data-prompt]')
    focused(page, moved)
    for redo in ('Control+Shift+z', 'Control+y'):
        press('Control+z')
        focused(page, cards.nth(4).locator('[data-prompt]'))
        expect(p('#studio-position')).to_have_text('5 of 8')
        press(redo)
        focused(page, moved)
        expect(p('#studio-position')).to_have_text('4 of 8')
    # Native undo and redo still belong to an edited field, even if its text
    # matches the old value again. They must not move the question.
    press('End')
    page.keyboard.type('?')
    press('Control+z')
    expect(moved).to_have_value('Slope triangle')
    press('Control+y')
    expect(moved).to_have_value('Slope triangle?')
    focused(page, moved)
    press('Control+s')
    expect(p('#studio-sync')).to_have_text('Saved')
    assert studio.document['questions'][3]['prompt'] == 'Slope triangle?'
    studio.close()


def stale_preview(browser, html):
    studio = Studio(browser, html, 1280)
    held = []
    studio.once['previewItem'] = held.append
    page = studio.open()
    p = page.locator
    if not held:
        page.wait_for_event('request', predicate=lambda r: 'action=previewItem' in r.url)
    p('#studio-next-question').click()
    expect(p('#studio-live')).to_contain_text('Two routes')
    assert len(held)==1
    req = held.pop()
    with page.expect_response(lambda r:'action=previewItem' in r.url):
        req.fulfill(json={'check':rendered(req.request.post_data_json['item'])})
    p('#studio-preview-question').click()
    expect(p('#studio-student')).to_contain_text('Two routes')
    expect(p('#studio-student')).not_to_contain_text('Read a graph')
    # Close and reopen within one frame, before the native close event.
    p('#studio-student').evaluate("""dialog => new Promise(resolve => {
        dialog.addEventListener('close', () => resolve(), {once:true});
        dialog.close();
        document.getElementById('studio-preview-question').click();
    })""")
    expect(p('#studio-student #studio-live')).to_contain_text('Two routes')
    page.keyboard.press('Escape')
    p('#studio-live-toggle').uncheck()
    expect(p('#studio-live')).to_be_hidden()
    p('#studio-previous-question').click()
    p('#studio-preview-question').click()
    expect(p('#studio-student')).to_contain_text('Read a graph')
    page.keyboard.press('Escape')
    expect(p('#studio-live')).to_be_hidden()
    studio.close()


def last_question(browser, html):
    studio = Studio(browser, html, 390, dict(title='Draft', questions=[example()['questions'][0]]))
    page = studio.open()
    p = page.locator
    p(CARDS).get_by_role('button', name='Remove question').tap()
    expect(p('#studio-draft-empty')).to_be_visible()
    expect(p('#studio-undo-draft')).to_be_enabled()
    expect(p('#studio-undo-draft')).to_be_in_viewport()
    expect(p('#studio-sync')).to_have_text('Saved')
    assert studio.document['questions'] == []
    p('#studio-undo-draft').tap()
    focused(page, p(CARDS).locator('[data-prompt]'))
    expect(p('#studio-sync')).to_have_text('Saved')
    assert len(studio.document['questions']) == 1 and not prevents_unload(page)
    studio.close()


if __name__ == '__main__':
    html = page_html().replace(b'</head>', b'<link rel="stylesheet" href="/course/stemstudio-draft.css"></head>')
    with sync_playwright() as pw, pw.chromium.launch() as browser:
        for test in (keyboard, touch, checks, recovery, queued_questions, wording, wording_race, long_draft,
                     repeat, move_across, shortcuts, stale_preview, last_question):
            test(browser, html)
            print(test.__name__, 'passed')
