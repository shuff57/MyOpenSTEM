"""Offline bookSHelf entry points, library validation and pending textbook edits."""
import os

from playwright.sync_api import expect, sync_playwright

from stemstudio_place_answers import button, label, php
from stemstudio_plot_copy import load_questions


ID = 'book-chem-11-definition-measurement'
SECTION = '1.1 · Reading a digital balance'
COURSE = dict(book='CHEM 11', chapter='Chapter 1', section=SECTION)
CUSTOM = dict(book='My classes', chapter='Lab skills', section='Equipment')
PRIOR = dict(type='number', prompt='Double 3.', number='6', points=1)


def library_location(draft):
    return php(['-r', r"""
        define('SIM_NAME','figuregrid');
        require 'tests/sim_engine.php';
        require_once 'includes/stemstudiolibrary.php';
        $draft=stemStudioNormalizeDraft(json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR));
        $items=stemStudioLibraryEntries($DBH,$draft,true);
        echo json_encode(array_intersect_key($items[0],array_flip(['book','chapter','section'])));
    """], draft)


def editor(page, card):
    dialog = page.get_by_role('dialog', name='Edit textbook figure')
    review = dialog.get_by_label('I checked the student picture and description')
    mass = dialog.locator('[name="mass"]')
    description = label(dialog, 'Image description for students')
    warning = dialog.get_by_role('alert').filter(has_text='Unsaved changes')

    def open_editor():
        button(card, 'Edit textbook figure').click()
        expect(review).to_be_enabled(timeout=90000)
        expect(mass).to_have_value('24.82')

    def keep_open():
        for _ in range(2):
            page.keyboard.press('Escape')
            expect(warning).to_be_visible()

    open_editor()
    original = description.input_value()
    mass.fill('27.5')
    expect(review).to_be_enabled()
    keep_open()
    expect(mass).to_have_value('27.5')
    button(dialog, 'Revert edits').click()
    expect(description).to_have_value(original)
    expect(review).to_be_enabled()
    page.keyboard.press('Escape')
    expect(dialog).to_have_count(0)

    open_editor()
    text = 'A digital balance with a weighing boat displays 24.82 grams.'
    description.fill(text)
    keep_open()
    expect(description).to_have_value(text)
    button(dialog, 'Cancel').click()
    open_editor()
    expect(description).to_have_value(original)
    mass.fill('')
    keep_open()
    expect(mass).to_have_value('')
    button(dialog, 'Cancel').click()
    expect(dialog).to_have_count(0)


def exercise(browser, width):
    page, saves, errors = load_questions(browser, width, [])
    page.set_default_timeout(20000)
    docs = []
    picker = page.locator('#studio-picker')
    cards = page.locator('#studio-draft-questions > fieldset')
    form = page.locator('#studio-library-form')
    page.on('request', lambda req: docs.append(req.post_data_json['draft']) if 'action=autosave' in req.url else None)

    def load(draft):
        page.unroute('**/*action=load')
        page.route('**/*action=load', lambda route: route.fulfill(json={
            'draft': {'document': draft, 'revision': len(saves)},
            'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
            'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {}, 'hints': 'none',
                                                      'rubric': '', 'hintNotes': ''}}}))
        page.reload(timeout=60000)
        expect(page.locator('#studio-draft-title')).to_have_value(draft['title'])
        expect(cards).to_have_count(len(draft['questions']))

    def choose(direct=True):
        before = len(saves)
        page.locator('#studio-browse').click()
        picker.get_by_role('combobox', name='Browse', exact=True).select_option('course')
        picker.get_by_role('combobox', name='Course', exact=True).select_option(COURSE['book'])
        picker.get_by_role('combobox', name='Chapter', exact=True).select_option(COURSE['chapter'])
        picker.locator(f'#studio-results button:has(img[src$="/img/studio/{ID}.png"])').click()
        if direct:
            button(picker, 'Place answers on figure').click()
            dialog = page.get_by_role('dialog', name='Place answers on the figure')
            label(dialog, 'Question for students').fill('Subtract the 4.82 g weighing boat. Enter the sample mass in grams.')
            label(dialog, 'Correct answer').fill('20')
            button(dialog, 'Place at center').click()
            button(dialog, 'Add question').click()
        else:
            button(picker, 'Start a question').click()
        expect(picker).not_to_be_visible()
        expect(page.locator('#studio-sync')).to_have_text('Saved', timeout=20000)
        assert len(saves) == len(docs) == before+1
        item = docs[-1]['questions'][-1]
        assert item['librarySection'] == SECTION and item['sourceLabel'] == 'CHEM 11 · '+SECTION
        return docs[-1]

    first = choose()
    assert first['library'] == COURSE == library_location(first)
    assert form.evaluate('form=>form.checkValidity()')
    editor(page, cards.first)
    assert len(saves) == 1

    load(dict(title='Chosen location', questions=[], library=CUSTOM))
    assert choose(False)['library'] == CUSTOM
    assert choose()['library'] == CUSTOM
    load(dict(title='Unfiled', questions=[PRIOR]))
    assert 'library' not in choose()
    load(dict(title='Published exercise', questions=[PRIOR], published=True,
              sourceLabel='Earlier source', library=CUSTOM))
    fresh = choose()
    assert set(fresh) == {'questions', 'title', 'library'} and not fresh['title']
    assert len(fresh['questions']) == 1 and fresh['library'] == COURSE
    # A plain prompt from a different curriculum starts in its own library.
    load(dict(title='Earlier assignment', questions=[PRIOR], published=True, library=COURSE))
    page.locator('#studio-browse').click()
    picker.get_by_role('combobox', name='Browse', exact=True).select_option('course')
    picker.get_by_role('combobox', name='Course', exact=True).select_option('Integrated Math 1')
    picker.get_by_role('combobox', name='Section', exact=True).select_option('0.1 Use the Language of Algebra')
    picker.locator('#studio-results button:has(img[src$="/img/studio/shelf-1528aaaa47b8932f32ef.png"])').click()
    button(picker, 'Start a question').click()
    expect(picker).not_to_be_visible()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert docs[-1]['library'] == dict(book='Integrated Math 1', chapter='0 · Foundations',
                                       section='0.1 Use the Language of Algebra')
    assert not errors, errors
    page.close()
    print(width, 'px: library choices, a fresh start after publication and textbook edit protection passed')


if __name__ == '__main__':
    with sync_playwright() as api:
        browser = getattr(api, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
        browser.close()
