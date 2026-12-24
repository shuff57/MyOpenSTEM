"""Repair legacy printed labels with actual Studio controls and a synthetic upload."""
import base64
import json
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_label_handoff import engine

TITLE = 'Restore printed labels'
NAME = 'Grade labels separately'
MODEL = 'Make a 3D plant cell question'
DIRECTIONS = 'The plant cell drawing has labeled structures. Write the name of each part.'
DESCRIPTION = 'A cutaway of a plant cell. Arrows around the outline lead to ten numbered markers.'
TERMS = [p['name'] for p in json.loads((ROOT/'assessment/libs/plantcell/parts.json').read_text())]
TERMS += ['Ribosome', 'Nucleolus', 'Golgi apparatus']
ORDER = [3, 2, 9, 1, 4, 5, 6, 10, 7, 8]


def fixture(number):
    rows = [dict(type='essay', worksheetImport=True, prompt=DIRECTIONS+'\n\n[blank]',
                 title=f'Page {number} · {n}', points=n, verified=False, answerVerified=False,
                 verification='', sourceWarning='No answer was supplied. Verify the prompt and add a key or use manual grading.')
            for n in ORDER]
    # The only crop and key sit in the third question, for printed marker nine.
    rows[2].update(diagram={'id': 'cell-diagram', 'alt': 'Worksheet figure · private draft text'},
                   referenceKey='\n'.join(f'{i}. {TERMS[i-1]}' for i in reversed(range(1, 11))),
                   sourceWarning='Inspect the scale. Private source notes.')
    return rows


def exercise(browser, width):
    mobile = width == 320
    page = browser.new_page(viewport={'width': width, 'height': 825}, has_touch=mobile, service_workers='block')
    page.set_default_timeout(6500)
    html = page_html().replace(b'disabled>Draft questions from worksheet', b'>Draft questions from worksheet')
    image = (ROOT/'img/studio/cell-diagram.png').read_bytes()
    number = 1 if mobile else 2
    rows = fixture(number)
    upload = {'name': 'same.png', 'mimeType': 'image/png', 'buffer': image} if mobile else {
        'name': 'same.pdf', 'mimeType': 'application/pdf', 'buffer': b'%PDF-1.4\n% local fixture only\n%%EOF'}
    saves, errors, previews, imports = [], [], [], []
    page.on('pageerror', lambda error: errors.append(str(error)))
    # WebKit's network inspector may omit the uploaded file's bytes.
    # Observe the actual FormData just before the local route consumes it.
    page.add_init_script("""
        const nativeFetch = window.fetch;
        window.cropRequests = [];
        window.fetch = async function(url, init) {
            if (String(url).includes('action=cropPreview')) {
                const file = init.body.get('file');
                cropRequests.push({page:init.body.get('page'), text:await file.text()});
            }
            return nativeFetch.apply(this,arguments);
        };
    """)
    bad_page = False

    def respond(route):
        req = route.request
        url = urlsplit(req.url)
        if url.scheme == 'blob':
            return route.continue_()
        if url.hostname != 'studio.test':
            errors.append(url.hostname)
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                return route.fulfill(json={'draft': {'document': saves[-1] if saves else None, 'revision': len(saves)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                    'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'convertWorksheet':
                imports.append(action)
                return route.fulfill(json={'draft': {'title': 'Diagrams', 'sourceLabel': upload['name'], 'questions': rows},
                    'usage': {'calls': 0, 'total': 0, 'latest': 0}})
            if action == 'importCost':
                return route.fulfill(json={'usage': {'calls': 0, 'total': 0, 'latest': 0}})
            if action == 'cropPreview':
                assert not mobile
                previews.append(action)
                return route.fulfill(json={'pages': 1 if bad_page else 2,
                    'png': base64.b64encode(image).decode('ascii')})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 1, 'seeds': [7], 'html': 'Preview'}})
            if action == 'autosave':
                assert req.post_data_json['revision'] == len(saves)
                saves.append(req.post_data_json['draft'])
                return route.fulfill(json={'revision': len(saves)})
            errors.append(action)
            return route.abort()
        asset = (ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    def activate(control):
        control.tap() if mobile else control.click()

    def button(scope, name):
        return scope.get_by_role('button', name=name, exact=True)

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]['questions']

    def layout():
        assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert not errors, errors

    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards = page.locator('#studio-draft-questions > fieldset')
    launch = button(cards, TITLE)
    dialog = page.get_by_role('dialog', name=TITLE)
    source = dialog.get_by_label('I checked the original')
    confirmed = dialog.get_by_label('I checked every printed')
    alt = dialog.get_by_label('Shared image description')
    apply = button(dialog, 'Restore 10 labels')
    undo, redo = page.locator('#studio-undo-draft'), page.locator('#studio-redo-draft')
    grade = button(cards, NAME)
    for count in (1, 2):
        page.locator('#studio-upload').click()
        form = page.locator('#studio-worksheet-source')
        if count == 1:
            form.locator('input[type=file]').set_input_files(upload)
        form.locator('button[type=submit]').click()
        expect(cards).to_have_count(count*len(rows))
        page.locator('#studio-close-compare').click()
        expect(launch).to_have_count(count)
    assert len(imports) == 2 and saved() == rows*2
    expect(grade).to_have_count(0)
    original_revision = len(saves)
    if not mobile:
        bad_page = True
        activate(launch.first)
        expect(dialog.get_by_role('status')).to_contain_text('could not be displayed')
        expect(source).to_be_disabled()
        expect(apply).to_be_disabled()
        activate(button(dialog, 'Cancel'))
        bad_page = False
    launch.first.press('Enter')
    expect(dialog.get_by_role('heading').first).to_be_focused()
    expect(source).to_be_enabled()
    expect(dialog.get_by_role('img')).to_have_count(2)
    expect(dialog.get_by_role('row')).to_have_count(11)
    expect(dialog.get_by_role('row').nth(1)).to_contain_text('Label 1Question 4 · 1 ptCentral vacuole')
    expect(dialog.get_by_role('row').last).to_contain_text('Label 10Question 8 · 10 ptsGolgi apparatus')
    expect(alt).to_have_value('')
    expect(dialog).not_to_contain_text('private draft text')
    expect(dialog).to_contain_text('Private source notes.')
    activate(button(dialog, 'Zoom in · Original upload · Page '+str(number)))
    expect(dialog.get_by_role('region').first).to_be_focused()
    layout()
    activate(button(dialog, 'Fit figure · Original upload · Page '+str(number)))
    activate(button(dialog, 'Zoom in · Shared diagram'))
    expect(dialog.get_by_role('region').last).to_be_focused()
    layout()
    page.keyboard.press('Escape')
    expect(dialog).to_have_count(0)
    expect(launch.first).to_be_focused()
    assert len(saves) == original_revision

    activate(launch.first)
    expect(source).to_be_enabled()
    activate(source)
    expect(apply).to_be_disabled()
    for bad in ('Worksheet figure · 1', 'Nucleus', 'Label 1: Central vacuole.', 'A diagram with the Golgi apparatus.'):
        alt.fill(bad)
        expect(confirmed).to_be_disabled()
        expect(apply).to_be_disabled()
    alt.fill(DESCRIPTION)
    confirmed.press('Space')
    expect(apply).to_be_enabled()
    alt.fill(DESCRIPTION+' Another view.')
    expect(confirmed).not_to_be_checked()
    expect(apply).to_be_disabled()
    alt.fill(DESCRIPTION)
    activate(confirmed)
    layout()
    if not mobile:
        # Count an additional UTF-8 draft payload at the preflight boundary
        # without rendering a multi-megabyte question in the editor.
        page.evaluate("""() => {
            const native = Blob;
            window.Blob = class extends native {
                constructor(parts, opts) {
                    if (typeof parts[0] === 'string' && parts[0].startsWith('{"draft":')) {
                        window.Blob = native;
                        parts = [...parts, '界'.repeat(834000)];
                    }
                    super(parts,opts);
                }
            };
        }""")
        activate(apply)
        expect(dialog.get_by_role('alert')).to_contain_text('draft size limit')
        assert saved() == rows*2 and len(saves) == original_revision
    activate(apply)
    expect(launch).to_have_count(1)
    expect(grade).to_have_count(1)
    expect(cards.first.get_by_label('Teacher reference only')).to_be_focused()
    result = saved()
    assert len(saves) == original_revision+1 and len(result) == 20 and result[10:] == rows
    for index, marker in enumerate(ORDER):
        q = result[index]
        assert q['title'] == rows[index]['title'] and q['type'] == 'essay' and q['points'] == marker
        assert q['referenceKey'] == TERMS[marker-1] and q['prompt'] == DIRECTIONS+f'\nLabel {marker}: ___'
        assert q['diagram'] == {'id': 'cell-diagram', 'alt': DESCRIPTION}
        assert not (set(q) & {'sourcePage', 'sourceLabel', 'answerCheck', 'answerSeal', 'sourceCheck', 'verification'})
        assert not q['approved'] and not q['verified'] and not q['answerVerified']
        assert 'No answer was supplied.' not in q['sourceWarning']
        assert ('Private source notes.' in q['sourceWarning']) == (index == 2)
    if mobile:
        sample = result[0]
        assert engine(sample) == {'needsReview': True}
        student = engine(dict(sample, approved=True))['html']
        assert 'Label 3:' in student and DESCRIPTION in student
        assert not any(term in student for term in TERMS+['Private source notes', 'private draft text'])

    # These two controls consume a tab-only proof of precisely this restoration.
    activate(grade)
    separate = page.get_by_role('dialog', name=NAME)
    expect(separate.get_by_role('group')).to_have_count(10)
    expect(separate.get_by_role('group').nth(2)).to_contain_text('Suggested answer · Nucleus')
    activate(button(separate, 'Cancel'))
    activate(button(cards.first, MODEL))
    model = page.get_by_role('dialog', name=MODEL)
    expect(model.locator('.studio-specimen-proposal')).to_have_count(7)
    expect(model).to_contain_text('Label 3 · Nucleus')
    expect(model).to_contain_text('Label 8')
    expect(model.locator('canvas')).to_be_visible()
    page.keyboard.press('Escape')
    expect(model).to_have_count(0)
    assert saved() == result and len(saves) == original_revision+1
    activate(undo)
    expect(launch).to_have_count(2)
    assert saved() == rows*2
    activate(redo)
    expect(grade).to_have_count(1)
    assert saved() == result
    # Unrelated late edits may not consume an earlier confirmation.
    activate(launch.last)
    expect(source).to_be_enabled()
    source.check()
    alt.fill(DESCRIPTION)
    confirmed.check()
    cards.nth(11).get_by_label('Teacher reference only').evaluate("""input=>{
        input.value='A late teacher correction';
        input.dispatchEvent(new Event('input',{bubbles:true}));
    }""")
    activate(apply)
    expect(dialog.get_by_role('alert')).to_contain_text('questions or upload changed')
    activate(button(dialog, 'Cancel'))
    after = saved()
    assert after[:10] == result[:10] and after[11]['referenceKey'] == 'A late teacher correction'
    assert after[10] == rows[0] and after[12:] == rows[2:]
    activate(undo)
    assert saved() == result
    cards.nth(4).get_by_label('Teacher reference only').fill('Changed after confirmation')
    cards.nth(4).get_by_label('Teacher reference only').press('Tab')
    expect(grade).to_have_count(0)
    assert saved()[4]['referenceKey'] == 'Changed after confirmation'
    activate(undo)
    assert saved() == result
    expect(grade).to_have_count(1)
    # Grade one recovered label, leaving the other nine written and the
    # second upload unchanged. Printed label 3 is the first question.
    activate(grade)
    activate(separate.get_by_label('Grade label 3 automatically', exact=True))
    activate(separate.get_by_label('I reviewed the selected image descriptions'))
    activate(separate.get_by_label('I checked each selected number and answer'))
    activate(button(separate, 'Apply grading'))
    graded = saved()
    assert graded[1:] == result[1:]
    item = graded[0]
    assert item['type'] == 'string' and item['points'] == 3
    assert item['blankanswer'] == item['referenceKey'] == 'Nucleus'
    assert 'sourcePage' not in item and 'sourceLabel' not in item
    assert engine(item) == {'needsReview': True}
    approved = dict(item, approved=True)
    assert 'Nucleus' not in engine(approved)['html']
    assert engine(approved, responses={'qn0': 'Nucleus'})['raw'] == [1]
    assert engine(approved, responses={'qn0': 'Cell wall'})['raw'] == [0]
    expect(grade).to_have_count(0)
    activate(undo)
    assert saved() == result
    expect(grade).to_have_count(1)
    expected = [] if mobile else [{'page':'2','text':upload['buffer'].decode()}]*4
    assert page.evaluate('cropRequests') == expected
    page.reload()
    expect(cards).to_have_count(20)
    expect(grade).to_have_count(0)
    expect(launch).to_have_count(0)
    assert (not previews if mobile else len(previews) == 4)
    assert not errors, errors
    page.close()
    print(width, 'px label recovery, isolated uploads, review, downstream grading, Undo and stale checks passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for screen in (320, 1180):
            exercise(browser, screen)
        browser.close()
