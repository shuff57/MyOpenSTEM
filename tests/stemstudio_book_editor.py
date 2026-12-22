"""Edit real CHEM 11 drawings and gradeable starters with the bundled WASM.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_book_editor.py
The fixture serves only local assets. PNG uploads and draft saves stay in memory.
"""
from base64 import b64decode
from copy import deepcopy
from email import policy
from email.parser import BytesParser
from hashlib import sha256
import json
import os
import re
from subprocess import check_output
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_plot_copy import ROOT, load_questions


def exercise(browser, width, originals):
    questions = deepcopy(originals)
    assets, uploads, engines = {}, [], []
    page, saves, errors = load_questions(browser, width, questions, assets=assets)
    page.set_default_timeout(15000)
    if browser.browser_type.name == 'webkit':
        # The WebKit inspector can report the multipart file as empty. Keep
        # the actual posted File available to the in-memory handler as well.
        page.evaluate("""() => {
            const send = window.fetch;
            window.fetch = function(url, init) {
                if (String(url).includes('action=saveIllustration')) window.sentPicture = init.body.get('file');
                return send.apply(this, arguments);
            };
        }""")

    def save_image(route):
        request = route.request
        header = 'Content-Type: ' + request.headers['content-type'] + '\r\n\r\n'
        message = BytesParser(policy=policy.default).parsebytes(header.encode() + request.post_data_buffer)
        image, = message.iter_parts()
        assert image.get_filename() == 'picture.png' and image.get_content_type() == 'image/png'
        png = image.get_payload(decode=True)
        if not png and browser.browser_type.name == 'webkit':
            encoded = page.evaluate("""() => new Promise((resolve,reject)=>{
                const reader = new FileReader();
                reader.onload = ()=>resolve(reader.result.split(',')[1]);
                reader.onerror = reject;
                reader.readAsDataURL(window.sentPicture);
            })""")
            png = b64decode(encoded, validate=True)
        assert png.startswith(b'\x89PNG\r\n\x1a\n') and len(png) <= 4000000
        name = 'studio-' + sha256(png).hexdigest()
        assets['/assessment/qimages/' + name + '.png'] = png
        uploads.append(name)
        route.fulfill(json={'id': name})

    page.route('**/*saveIllustration*', save_image)
    # WebKit routes browser-local blob URLs through the offline handler too.
    page.route('blob:https://studio.test/**', lambda route: route.continue_())
    page.on('request', lambda r: engines.append(r.url) if urlsplit(r.url).path.endswith('.wasm') else None)
    cards = page.locator('#studio-draft-questions > fieldset')
    dialog = page.get_by_role('dialog', name='Edit textbook figure')
    undo = page.locator('#studio-undo-draft')
    review = dialog.get_by_label('I checked the student picture and description')
    update = dialog.get_by_label('Update these answers with the picture')
    below = dialog.get_by_label('Move answers below the picture')
    description = dialog.get_by_label('Image description for students')
    apply = dialog.get_by_role('button', name=re.compile('^Apply figure'))
    download = dialog.get_by_role('button', name='Download figure JSON')
    diff = dialog.locator('li strong')

    def control(name):
        return dialog.locator(f'.studio-book-inputs [name="{name}"]')

    def ready():
        # The first edit loads the complete local renderer through Playwright.
        expect(review).to_be_enabled(timeout=90000)
        expect(apply).to_be_disabled()
        expect(download).to_be_disabled()
        assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1'), width
        assert dialog.locator('.studio-edit-preview img').evaluate(
            'async img=>{await img.decode(); return img.src.startsWith("blob:") && img.naturalWidth>300}')

    def edit(index):
        cards.nth(index).get_by_role('button', name='Edit textbook figure').click()
        ready()

    def cancel():
        dialog.get_by_role('button', name='Cancel').click()
        expect(dialog).to_have_count(0)

    def saved(count):
        expect(page.locator('#studio-sync')).to_have_text('Saved', timeout=15000)
        assert len(saves) == count, (len(saves), count, errors)
        return saves[-1]

    def commit(index, with_keys):
        count, pictures = len(saves), len(uploads)
        if with_keys:
            expect(update).not_to_be_checked()
            update.check()
            expect(apply).to_have_text('Apply figure and answers')
        review.check()
        apply.click()
        expect(dialog).to_have_count(0, timeout=15000)
        changed = saved(count + 1)[index]
        assert len(uploads) == pictures + 1 and changed['diagram']['id'] == uploads[-1]
        expect(cards.nth(index).locator('[data-textbook-edit]')).to_be_focused()
        return changed

    def reopen_file(data):
        with page.expect_file_chooser() as chooser:
            cards.nth(1).get_by_role('button', name='Open figure JSON').click()
        chooser.value.set_files({'name':'local-private-name.figure.json', 'mimeType':'application/json',
                                 'buffer':json.dumps(data).encode()})

    expect(cards.locator('[data-textbook-edit]')).to_have_count(13, timeout=15000)
    assert not page.evaluate("performance.getEntriesByType('resource').some(e=>e.name.includes('.wasm'))")
    edit(0)
    assert len(engines) == 1 and urlsplit(engines[0]).hostname == 'studio.test'
    control('color').select_option('Blue')
    control('before').fill('9.75')
    ready()
    assert '9.75 mL' in description.input_value()
    review.check()
    control('after').fill('9')
    expect(dialog.locator('.studio-error')).to_contain_text('larger second reading')
    expect(review).not_to_be_checked()
    expect(apply).to_be_disabled()
    expect(download).to_be_disabled()
    dialog.get_by_role('button', name='Revert edits').click()
    ready()
    expect(control('before')).to_have_value('10')
    expect(description).to_have_value(originals[0]['diagram']['alt'])
    cancel()
    expect(undo).to_be_disabled()
    assert not uploads and not saves

    # A file stores the picture and its readings independently of teacher answers.
    edit(1)
    original_mass = description.input_value()
    description.fill(original_mass + '  ')
    control('mass').fill('26.685')
    ready()
    expect(diff).to_have_text(['7.92 → 9.785', '31.9 → 36.7'])
    assert '26.685 g' in description.input_value() and '24.82' not in description.input_value()
    use_readings = dialog.get_by_role('button', name='Use description from readings')
    dialog.get_by_role('button', name='Use current question description').click()
    expect(review).to_be_disabled()
    expect(dialog).to_contain_text('Check the student description against these readings')
    use_readings.click()
    ready()
    review.check()
    for obsolete in [original_mass, 'Balance reading of 26.685 mg.', 'Balance reading of 24.82 g.']:
        description.fill(obsolete)
        expect(review).not_to_be_checked()
        expect(review).to_be_disabled()
        expect(apply).to_be_disabled()
        expect(download).to_be_disabled()
    description.fill('The balance reads 26685 mg.')
    ready()
    review.check()
    expect(apply).to_be_enabled()
    control('mass').fill('25')
    expect(diff).to_have_text(['7.92 → 8.1', '31.9 → 32.4'])
    expect(review).to_be_disabled()
    expect(description).to_have_value('The balance reads 26685 mg.')
    use_readings.click()
    ready()
    expect(description).to_have_value(re.compile(r'.*25 g.*'))
    expect(diff).to_have_text(['7.92 → 8.1', '31.9 → 32.4'])
    review.check()
    with page.expect_download() as event:
        download.click()
    exported = json.loads(event.value.path().read_bytes())
    assert exported['params']['mass'] == 25 and exported['kind'] == 'figure'
    assert not any(key in exported for key in ('parts','prompt','number','answers'))
    cancel()
    assert not uploads and not saves
    reopen_file(dict(exported, revision='obsolete'))
    rejected = page.get_by_role('dialog', name='Import a figure')
    expect(rejected).to_contain_text('original generator and recipe')
    rejected.get_by_role('button', name='Cancel').click()
    reopen_file(dict(exported, alt='Unreviewed description'))
    ready()
    expect(description).to_have_value(exported['alt'])
    expect(control('mass')).to_have_value('25')
    expect(diff).to_have_count(2)
    hydrate = commit(1, True)
    assert [part['number'] for part in hydrate['parts'][:2]] == ['8.1', '32.4']
    assert hydrate['parts'][2] == originals[1]['parts'][2]
    assert hydrate['diagram']['bookRecipe']['params']['mass'] == 25
    assert 'bookReview' not in hydrate['diagram']
    assert 'local-private-name' not in json.dumps(saves[-1]) and 'Unreviewed description' not in json.dumps(saves[-1])
    undo.click()
    assert saved(2) == originals

    # The generator's default 22.4 differs from the book's 24.3. Its settings
    # must survive associative PHP JSON decoding and remain editable on reload.
    edit(2)
    control('volume').fill('22.4')
    ready()
    dilute = commit(2, True)
    assert dilute['diagram']['bookRecipe']['params'] == {'volume':22.4}
    assert [p['number'] for p in dilute['parts'][:2]] == ['8.96','0.0896']
    assert all(p['sigfigs'] == '3' for p in dilute['parts'][:2])

    # The third pin would obscure the 31.5% observation. Retaining it needs
    # review. Taking the offered move keeps all three answers and their weights.
    edit(3)
    expect(below).to_be_visible()
    expect(below).not_to_be_checked()
    control('peak20').fill('90')
    expect(review).to_be_disabled()
    control('peak21').fill('1')
    control('peak22').fill('9')
    ready()
    expect(below).not_to_be_checked()
    control('peak20').fill('67.5')
    control('peak22').fill('31.5')
    ready()
    expect(below).to_be_checked()
    expect(dialog).to_contain_text('could cover a reading')
    expect(diff).to_have_count(3)
    review.check()
    below.uncheck()
    expect(review).not_to_be_checked()
    retained = commit(3, True)
    assert retained['diagram']['bookReview'] is True
    assert [p['pin'] for p in retained['parts']] == [p['pin'] for p in originals[3]['parts']]
    undo.click()
    assert saved(5)[3] == originals[3]
    edit(3)
    control('peak20').fill('67.5')
    control('peak21').fill('1')
    control('peak22').fill('31.5')
    ready()
    expect(below).to_be_checked()
    neon = commit(3, True)
    assert neon['diagram']['id'] == retained['diagram']['id']
    assert [p['number'] for p in neon['parts']] == ['200','68.50','-0.0100']
    assert [p['points'] for p in neon['parts']] == [1,1,2]
    assert not any('pin' in p for p in neon['parts']) and 'bookReview' not in neon['diagram']

    # Declining the offered table edits keeps the teacher's answers intact.
    edit(4)
    control('solute0at60').fill('25')
    ready()
    expect(diff).to_have_count(2)
    expect(update).not_to_be_checked()
    cooling = commit(4, False)
    assert cooling['table'] == originals[4]['table'] and cooling['diagram']['bookReview'] is True
    assert len(engines) == 1
    assert saves[-1][:2] == originals[:2] and saves[-1][2:4] == [dilute,neon]
    questions[:] = deepcopy(saves[-1])
    page.reload(timeout=30000)
    check = cards.nth(4).get_by_role('button', name='I checked this figure and its answers')
    expect(check).to_be_visible(timeout=15000)
    edit(2)
    expect(control('volume')).to_have_value('22.4')
    dialog.get_by_role('button', name='Reset to textbook').click()
    ready()
    expect(control('volume')).to_have_value('24.3')
    expect(diff).to_have_count(2)
    cancel()
    corrected = deepcopy(originals[4]['table'])
    for column, value in [(2,'0'), (3,'Unsaturated')]:
        corrected['rows'][1][column-1]['answer'] = value
        cards.nth(4).get_by_label(f'Answer, row 1, column {column}', exact=True).fill(value)
    expect(page.locator('#studio-sync')).to_have_text('Saved', timeout=15000)
    assert saves[-1][4]['table'] == corrected and saves[-1][4]['diagram']['bookReview'] is True
    count = len(saves)
    check.click()
    checked = saved(count + 1)
    assert checked[:4] == questions[:4] and 'bookReview' not in checked[4]['diagram']
    assert checked[4]['table'] == corrected

    # A stale dialog may no longer change a removed or replaced card.
    edit(1)
    control('mass').fill('26')
    ready()
    update.check()
    review.check()
    cards.nth(1).evaluate('card=>card.remove()')
    apply.click()
    expect(dialog).to_contain_text('This question changed')
    cancel()
    assert len(uploads) == 5 and len(saves) == count + 1 and not errors, errors
    page.close()
    print(width, 'px textbook readings, picture uploads, answers, files, review, Undo and stale guard passed')


if __name__ == '__main__':
    source = """import {bookTopics} from './javascript/stemstudio-book-topics.js';
        console.log(JSON.stringify(bookTopics().map(entry=>entry.question)));"""
    fixtures = json.loads(check_output(['node','--input-type=module','-e',source], cwd=ROOT))
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width,fixtures)
        browser.close()
