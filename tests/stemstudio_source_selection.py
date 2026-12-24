"""Offline Studio source associations. No scanned documents or live imports.

PHP_BIN=php python3 tests/stemstudio_source_selection.py
"""
import base64
from copy import deepcopy
import os
import re

from playwright.sync_api import expect, sync_playwright

from stemstudio_plot_copy import ROOT, load_questions


def question(label, page=1):
    return dict(type='number', title=f'Page {page} · 1', prompt='Read the height.', number='12',
                worksheetImport=True, approved=False, points=2, sourcePage=page,
                sourceLabel=f'{label} · Page {page}')


def exercise(browser, width):
    grid = (ROOT / 'img/studio/coordinate-grid.png').read_bytes()
    angle = (ROOT / 'img/studio/angles.png').read_bytes()
    corrected = 'studio-' + 'c'*64
    uploads = []
    # The two new imports have identical names and overlapping page numbers.
    # The older questions have different titles sharing a delimiter.
    prior = [question('Lab · North.png'), question('Lab · South.png')]
    items = deepcopy(prior)
    page, saves, errors = load_questions(browser, width, items,
        assets={f'/assessment/qimages/{corrected}.png':angle})
    # WebKit also intercepts in-memory blob URLs in the fixture's catch-all.
    page.route(re.compile(r'^blob:https://studio\.test/'), lambda r:r.continue_())
    page.set_default_timeout(8000)
    questions = page.locator('#studio-draft-questions > fieldset')
    status = page.locator('#studio-source-attachment')
    original = page.locator('#studio-original')
    picker = page.locator('#studio-compare-file')
    dialog = page.get_by_role('dialog', name='Crop from worksheet')
    sync = page.locator('#studio-sync')
    source = page.locator('#studio-worksheet-source')
    pdf = dict(name='Notes.pdf', mimeType='application/pdf', buffer=b'%PDF-1.4\n%%EOF')
    imported = [[question('Notes.pdf', 1), question('Notes.pdf', 2)], [question('Notes.pdf', 1)]]
    costs = dict(calls=0, total=0, latest=0)

    def convert(route):
        group = imported[len(uploads)]
        uploads.append(group)
        route.fulfill(json={'draft':{'title':'Notes', 'sourceLabel':'Notes.pdf', 'questions':group},
                            'usage':costs, 'reused':len(uploads)==2})

    page.route('**/*action=convertWorksheet*', convert)
    page.route('**/*action=importCost*', lambda r:r.fulfill(json={'usage':costs}))
    page.route('**/*action=cropPreview*', lambda r:r.fulfill(json={
        'pages':2, 'png':base64.b64encode(grid).decode()}))
    page.route('**/*action=saveIllustration*', lambda r:r.fulfill(json={'id':corrected}))
    page.route('**/*action=lastImport*', lambda r:r.fulfill(json={
        'conversion':{'state':'ready', 'draft':{'title':'Notes', 'sourceLabel':'Notes.pdf',
                                               'questions':imported[0]}},
        'usage':costs}))

    def save(route):
        body = route.request.post_data_json
        route.fulfill(json={'saved':{'revision':body['revision']+1, 'document':body['draft']}, 'checks':[]})

    page.route('**/*action=saveDraft*', save)

    def focus(index):
        questions.nth(index).get_by_label('Title', exact=True).first.focus()

    def reopen(name, data):
        picker.set_input_files(dict(name=name, mimeType='image/png', buffer=data))
        expect(original.locator('a')).to_have_attribute('download', name)
        expect(original.locator('img')).to_have_js_property('naturalWidth', 720 if data==angle else 857)

    def unlinked(index):
        expect(status).to_contain_text(f'Question {index+1} · Page ')
        expect(status).to_contain_text('Choose a file for this question only')
        expect(original.locator('img,iframe,a')).to_have_count(0)

    def crop(index, expected, *, pdf_page=None, apply=False):
        launch = questions.nth(index).get_by_role('button', name='Crop from worksheet')
        launch.tap() if width<500 else launch.click()
        expect(dialog.get_by_role('status')).to_contain_text(expected)
        if pdf_page:
            expect(dialog.get_by_label('Page', exact=True)).to_have_value(str(pdf_page))
        if apply:
            dialog.get_by_label('Width (px)').fill('80')
            dialog.get_by_label('Height (px)').fill('80')
            dialog.get_by_label('Image description for students').fill('Height scale')
            dialog.get_by_role('button', name='Use crop', exact=True).click()
        else:
            dialog.get_by_role('button', name='Cancel').click()
        expect(dialog).not_to_be_visible()

    # Enable the fake conversion route in the offline page template.
    source.locator('button[type=submit]').evaluate('el=>el.disabled=false')
    for i, count in enumerate((4, 5)):
        page.locator('#studio-upload').click()
        source.locator('input[type=file]').set_input_files(pdf)
        source.locator('button[type=submit]').click()
        expect(questions).to_have_count(count)
        expect(sync).to_have_text('Saved')
        expect(original.locator('iframe')).to_have_attribute('src', re.compile(r'#page=1$'))
    expected = prior + imported[0] + imported[1]
    assert saves[-1] == expected
    focus(3)
    expect(original.locator('iframe')).to_have_attribute('src', re.compile(r'#page=2$'))
    crop(3, 'Notes.pdf · 857 × 859 px', pdf_page=2)
    focus(2)
    expect(original.locator('iframe')).to_have_attribute('src', re.compile(r'#page=1$'))
    # Relinking one card breaks its old association only. Its original
    # sibling and the next upload retain their own PDFs.
    reopen('correction.png', angle)
    crop(2, '720 × 540 px')
    for i in (3, 4):
        focus(i)
        expect(original.locator('a')).to_have_attribute('download', 'Notes.pdf')
        crop(i, 'Notes.pdf · 857 × 859 px', pdf_page=expected[i]['sourcePage'])
    focus(0)
    unlinked(0)
    assert saves[-1] == expected and not errors, errors

    # A fresh tab has only the serialized draft, never any of the files.
    items[:] = deepcopy(saves[-1])
    page.reload()
    page.locator('#studio-compare').click()
    unlinked(0)
    for first, second, a, b in ((0, 1, 'Lab · North.png', 'Lab · South.png'),
                                 (2, 4, 'Notes.png', 'Notes.png')):
        focus(first)
        reopen(a, angle)
        focus(second)
        unlinked(second)
        crop(second, 'Choose the original worksheet')
        reopen(b, grid)
        crop(second, '857 × 859 px')
        focus(first)
        expect(original.locator('img')).to_have_js_property('naturalWidth', 720)
        crop(first, '720 × 540 px')
        page.locator('#studio-close-compare').click()
        focus(second)
        page.locator('#studio-compare').click()
        expect(original.locator('img')).to_have_js_property('naturalWidth', 857)
    focus(3)
    unlinked(3)
    picker.set_input_files(pdf)
    expect(original.locator('iframe')).to_have_attribute('src', re.compile(r'#page=2$'))
    focus(4)
    reopen('relinked.png', angle)
    crop(4, 'relinked.png · 720 × 540 px', apply=True)
    expect(sync).to_have_text('Saved')
    changed = saves[-1]
    assert changed[:-1] == expected[:-1]
    assert changed[-1]['diagram'] == dict(id=corrected, alt='Height scale')
    assert not changed[-1]['approved'] and 'relinked.png' not in str(changed)
    page.locator('#studio-undo-draft').click()
    expect(sync).to_have_text('Saved')
    assert saves[-1] == expected
    expect(status).to_contain_text('Question 5 · Page 1 · relinked.png')
    crop(4, 'relinked.png · 720 × 540 px')
    focus(3)
    expect(original.locator('iframe')).to_have_attribute('src', re.compile(r'#page=2$'))
    page.locator('#studio-save-draft').click()
    expect(page.locator('#studio-message')).to_contain_text('Draft saved. Approve every imported question')
    expect(status).to_contain_text('Question 4 · Page 2 · Notes.pdf')
    crop(3, 'Notes.pdf · 857 × 859 px', pdf_page=2)

    # The latest import may have the same title and source labels as an
    # existing upload. Its appended copy starts without any local files.
    page.locator('#studio-upload').click()
    page.locator('#studio-last-import').click()
    page.get_by_role('button', name='Append a copy to this draft').click()
    expect(questions).to_have_count(7)
    unlinked(5)
    reopen('recovered.png', grid)
    focus(6)
    unlinked(6)
    focus(4)
    crop(4, 'relinked.png · 720 × 540 px')
    assert not errors, errors
    page.close()
    print(width, 'px source ownership, page switching, reload, relink, crop and Undo passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (1160, 360):
            exercise(browser, width)
        browser.close()
