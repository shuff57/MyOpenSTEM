"""Keep a textbook diagram's screen-reader description with the right drawing."""
import json
import os
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright
from stemstudio_book_safety import Editor
from stemstudio_vector_safety import ROOT, button


def check(browser, width):
    source = """import {bookTopics} from './javascript/stemstudio-book-topics.js';
        console.log(JSON.stringify(bookTopics().find(t =>
            t.question.diagram.id==='book-chem-11-valence-transfer').question));"""
    starter = json.loads(check_output(['node', '--input-type=module', '-e', source], cwd=ROOT))
    original = starter['diagram']['alt']
    assert 'sodium' in original and 'chlorine' in original
    editor = Editor(browser, [starter], width)
    dialog = editor.dialog
    metal = dialog.locator('select[name=metal]')
    other = dialog.locator('select[name=nonmetal]')
    suggested = button(dialog, 'Use description from figure')

    def blocked(text):
        expect(editor.description).to_have_value(text)
        expect(dialog).to_contain_text('Check the student description against the changed figure')
        expect(editor.review).to_be_disabled()
        expect(editor.review).not_to_be_checked()
        expect(editor.download).to_be_disabled()
        expect(editor.apply).to_be_disabled()

    editor.open(0)
    metal.select_option('K')
    other.select_option('F')
    editor.ready()
    generated = editor.description.input_value()
    assert 'potassium' in generated.lower() and 'fluorine' in generated.lower(), generated
    editor.review.check()
    button(dialog, 'Use current question description').click()
    blocked(original)
    suggested.click()
    editor.ready()
    editor.description.fill(original + '  ')
    blocked(original + '  ')
    custom = 'The potassium atom gives its outer electron to the fluorine atom.'
    editor.description.fill(custom)
    editor.ready()
    editor.review.check()
    with editor.page.expect_download() as exported:
        editor.download.click()
    data = json.loads(exported.value.path().read_bytes())
    assert data['alt'] == custom
    editor.apply.click()
    changed, = editor.saved(1)
    assert changed['diagram']['alt'] == custom and changed['diagram']['bookReview']

    # A teacher's own explanation must stay available for revision after reopen.
    editor.open(0)
    expect(editor.description).to_have_value(custom)
    metal.select_option('Na')
    blocked(custom)
    suggested.click()
    editor.ready()
    assert 'sodium' in editor.description.input_value().lower()
    button(dialog, 'Cancel').click()
    expect(dialog).to_have_count(0)

    # A description supplied in a file is optional and can itself be stale.
    with editor.page.expect_file_chooser() as chooser:
        button(editor.cards.first, 'Open figure JSON').click()
    chooser.value.set_files(dict(name='diagram.figure.json', mimeType='application/json',
                                 buffer=json.dumps(dict(data, alt=original)).encode()))
    editor.ready()
    expect(editor.description).to_have_value(generated)
    dialog.locator('details summary').filter(has_text='description').click()
    button(dialog, 'Use file description').click()
    blocked(original)
    button(dialog, 'Cancel').click()
    expect(dialog).to_have_count(0)
    assert len(editor.uploads) == len(editor.saves) == 1 and not editor.errors, editor.errors
    editor.page.close()
    print(width, 'px: generated, restored, pasted, custom, reopened and imported descriptions passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            check(browser, width)
        browser.close()
