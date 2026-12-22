"""Offline Studio test for teacher-confirmed context reuse with an expired check."""
import base64
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions


def exercise(browser, width):
    source = 'Travel · Page 1'
    prior = dict(title='Page 1 · 3b', points=2, type='essay', sourceLabel=source, sourcePage=1,
                 prompt='A train moved at 8 m/s for 5 seconds. Find the distance.',
                 worksheetImport=True, approved=False, referenceKey='PRIVATE original')
    prompt = ('Context from exercise 3b (for reference only)\n' + prior['prompt'] +
              '\n\nQuestion\nIn problem 3b, what distance would the train cover at 18 m/s?')
    revised = prompt.replace('In problem 3b', 'In the context above')
    item = dict(prior, title='Page 1 · 4', points=3, prompt=prompt, referenceKey='PRIVATE next',
                answerCheck='blind', answerSeal='f' * 64, answerVerified=True, verified=True,
                sourceWarning='Check the reference to another problem and include its required information here.')
    page, saves, errors = load_questions(browser, width, [prior, item], source_label=source)
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(2)
    original = cards.last.get_by_label('Prompt', exact=True)
    approval = cards.last.get_by_role('checkbox', name='I checked the source, response type and answer')
    summary = cards.last.get_by_text('Check the related student prompt', exact=True)
    dialog = page.get_by_role('dialog', name='Rewrite question with context')
    draft = dialog.get_by_label('Revised student prompt')
    undo = page.locator('#studio-undo-draft')
    sync = page.locator('#studio-sync')

    def activate(control):
        control.tap() if width < 500 else control.press('Enter')

    def action(label, root=dialog):
        return root.get_by_role('button', name=label, exact=True)

    def open_dialog():
        if not action('Rewrite with context…', cards.last).is_visible():
            activate(summary)
        activate(action('Rewrite with context…', cards.last))
        expect(dialog).to_be_visible()
        expect(draft).to_have_value(prompt)
        expect(apply).to_be_disabled()
        assert all('PRIVATE' not in value for value in dialog.locator('input, textarea').evaluate_all(
            'nodes=>nodes.map(elem=>elem.value)'))
        assert 'PRIVATE' not in dialog.inner_html()

    suggest = action('Use the included context')
    apply = action('Apply prompt')
    expect(approval).to_be_disabled()
    open_dialog()
    draft.fill('A teacher revision')
    expect(suggest).to_be_disabled()
    draft.fill(prompt)
    activate(suggest)
    expect(draft).to_have_value(revised)
    assert draft.evaluate('e=>e.value.slice(e.selectionStart,e.selectionEnd)') == 'In the context above'
    expect(apply).to_be_enabled()
    expect(suggest).to_be_disabled()
    expect(original).to_have_value(prompt)
    expect(undo).to_be_disabled()
    assert not saves and dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    activate(action('Cancel'))
    expect(original).to_have_value(prompt)
    expect(approval).to_be_disabled()
    assert not saves

    open_dialog()
    activate(suggest)
    activate(apply)
    expect(original).to_have_value(revised)
    expect(original).to_be_focused()
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    expect(sync).to_have_text('Saved')
    assert saves[-1][0] == prior
    edited = saves[-1][1]
    assert edited['prompt'] == revised and edited['points'] == 3 and edited['referenceKey'] == item['referenceKey']
    assert not any(edited.get(key) for key in ('verified', 'answerVerified', 'approved', 'answerSeal', 'answerCheck'))
    activate(undo)
    expect(original).to_have_value(prompt)
    expect(approval).to_be_disabled()
    expect(sync).to_have_text('Saved')

    # Hold the text constant but change the original behind the detached
    # editor. The earlier snapshot cannot authorize applying its wording.
    open_dialog()
    activate(suggest)
    cards.first.get_by_label('Points', exact=True).evaluate("""e=>{
        e.value='4'; e.dispatchEvent(new Event('input',{bubbles:true}));
    }""")
    activate(apply)
    expect(dialog.get_by_role('status')).to_contain_text('A question changed')
    expect(apply).to_be_disabled()
    activate(action('Cancel'))
    expect(original).to_have_value(prompt)
    expect(sync).to_have_text('Saved')
    assert saves[-1][1]['prompt'] == prompt

    # Reopen through the ordinary load response, with synthetic group
    # evidence or an assigned copy. No upload or service is involved.
    linked = dict(batch='a' * 32, match='b' * 64, rows=['c' * 64, 'd' * 64])
    saved = {}

    def load(route):
        if parse_qs(urlsplit(route.request.url).query)['action'][0] != 'load':
            return route.fallback()
        return route.fulfill(json={'draft': {'document': saved['draft'], 'revision': 1},
            'sourceGroups': saved['groups'], 'tableModes': [],
            'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
            'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                                                    'hints': 'none', 'rubric': '', 'hintNotes': ''}}})

    page.route('**/course/stemstudio-api.php*', load)
    page.route('blob:https://studio.test/**', lambda route: route.continue_())
    for detached, members in ((False, [0]), (True, [0, 1]), (False, [0, 1])):
        rows = [prior, dict(item, sourceDetached=True) if detached else item]
        saved.update(draft=dict(title='Travel', sourceLabel=source, questions=rows, sourceLinks=[linked]),
                     groups=[dict(linked, indices=members)])
        page.reload()
        expect(cards).to_have_count(2)
        if detached or len(members) < 2:
            expect(summary).to_be_hidden()
        else:
            open_dialog()
            expect(suggest).to_be_enabled()
            activate(suggest)
            # A new single-question comparison changes the proof even
            # when both questions and their filenames stay identical.
            pixel = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')
            page.locator('#studio-compare-file').set_input_files(dict(
                name='Travel.png', mimeType='image/png', buffer=pixel))
            activate(apply)
            expect(dialog.get_by_role('status')).to_contain_text('A question changed')
            expect(original).to_have_value(prompt)
            activate(action('Cancel'))
            expect(summary).to_be_hidden()
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        engine = os.environ.get('BROWSER', 'chromium')
        browser = getattr(pw, engine).launch()
        for width in (320, 1180):
            exercise(browser, width)
            print(engine, width, 'context suggestion, Cancel, Apply, Undo and saved ownership passed')
        browser.close()
