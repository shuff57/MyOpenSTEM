"""Use verSHion bank drawings in a disposable teacher and learner classroom.

Pass --image as in stemstudio_player.py and --editor pointing to the local
Figure Studio.html. No purchased bank, credentials or live class is used.
"""
import argparse
from base64 import b64decode
from hashlib import sha256
from io import BytesIO
import json
import os
from pathlib import Path
import re

from PIL import Image
from playwright.sync_api import expect, sync_playwright

from stemstudio_bank_roundtrip import CASES, ROOT, approval, apply_setting, drawing, key, save
from stemstudio_book_diagram_classroom import pixels, public_response
from stemstudio_player import classroom, login
from stemstudio_vector_classroom import action, button, same_image


EXERCISES = [
    (CASES[0], 'Fractional number line', '0.5', '0.25'),
    (CASES[3], 'Digital balance in grams', '42015', '35241'),
    (CASES[5], 'Leaf in cross section', 'Closed', 'Open')
]
PRIVATE = re.compile(r'BANK-SENTINEL|test-parrot-question-bank|axis_step_text|dot_fraction_list')


def bank(browser, editor):
    page = browser.new_page(offline=True, service_workers='block')
    page.goto(editor.resolve().as_uri())
    expect(page.locator('main')).to_be_visible()
    entries = []
    for case, *_ in EXERCISES:
        family, initial, _, (option, value), hide, *_ = case
        params = drawing(page, dict(id=family, params=initial))['params']
        # Keep the original setting in the bank. The teacher changes it in
        # the actual course editor and then replaces the stale answer.
        assert params[option] != value
        entries.append(dict(figure=dict(id=family, params=params),
                            stem='BANK-SENTINEL stem', explanation='BANK-SENTINEL key'))
    page.close()
    return dict(name='BANK-SENTINEL', kind='test-parrot-question-bank', version=1, questions=entries)


def teach(page, base, route, source):
    page.goto(base+'/course/stemstudio.php?'+route)
    editor = page.locator('#stem-studio')
    api = base+'/course/stemstudio-api.php?'+route+'&action='

    def call(name, body=None):
        response = page.request.fetch(api+name, method='GET' if body is None else 'POST', data=body,
            headers={'X-STEM-STUDIO': editor.get_attribute('data-token')})
        assert response.ok, (name, response.status)
        return response.json()

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        return call('load')['draft']['document']['questions']

    questions = []
    for case, _, old, _ in EXERCISES:
        rule = dict(type='string', blankanswer=old) if '___' in case[-2] else dict(type='number', number=old, tolerance='0')
        questions.append(dict(worksheetImport=True, approved=True, points=1, prompt=case[-2], **rule))
    call('autosave', dict(revision=0, draft=dict(title='Work from the figure', questions=questions)))
    page.reload()
    cards = editor.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(len(questions))
    page.get_by_role('checkbox', name='Live preview').uncheck()
    dialog = page.get_by_role('dialog', name='Import a figure')
    apply = button(dialog, 'Apply figure changes')
    figures = json.loads((ROOT/'img/studio/catalog.json').read_text())['figures']
    sent = []
    page.on('request', lambda req: sent.append(req.post_data_buffer or b'') if req.method == 'POST' else None)
    choices = []
    page.on('filechooser', lambda ev: choices.append(ev))
    images, files = [], []
    for i, (case, alt, old, correct) in enumerate(EXERCISES):
        ident, _, _, (option, value), hide, *_ = case
        card = cards.nth(i)
        with page.expect_file_chooser() as event:
            button(card, 'Open verSHion bank…').click()
        assert len(choices) == i+1
        event.value.set_files(dict(name='BANK-SENTINEL.json', mimeType='application/json',
                                   buffer=json.dumps(source).encode()))
        dialog.get_by_role('searchbox').fill('Q'+str(i+1))
        button(dialog, 'Preview drawing').click()
        expect(apply).to_be_enabled()
        settings = dialog.locator('.studio-fields.studio-params label')
        slot = list(figures[ident][3]).index(option)
        apply_setting(settings.nth(slot).locator('input,textarea,select'), value)
        if hide and button(dialog, 'Hide answers').is_visible():
            button(dialog, 'Hide answers').click()
        expect(apply).to_be_enabled()
        modified = save(button(dialog, 'Download figure JSON'))
        assert modified['id'] == ident and modified['params'][option] == value and key(modified) == correct
        preview = dialog.locator('.studio-edit-preview img')
        picture = b64decode(preview.get_attribute('src').split(',')[1], validate=True)
        original = Image.open(BytesIO(picture)).convert('RGB')
        dialog.get_by_label('Image description for students').fill(alt)
        expect(approval(card)).to_be_checked()
        with action(page, 'autosave'):
            apply.click()
        expect(approval(card)).not_to_be_checked()
        held = saved()[i]
        assert not held.get('approved'), (ident, 'stale approval on load')
        # The installed dot plot renderer uses the new layout by default.
        # The file must also carry this switch for a native reader.
        files.append(modified)
        settings = dict(modified['params'])
        if ident == 'dot-plot':
            assert settings.pop('dot_layout') is True
        assert held['diagram']['params'] == settings
        answer = card.get_by_label('Correct text' if 'blankanswer' in held else 'Correct number', exact=True)
        expect(answer).to_have_value(old)
        with action(page, 'autosave'):
            answer.fill(correct)
        with action(page, 'autosave'):
            approval(card).check()
        final = saved()[i]
        assert final['approved'] and final.get('number', final.get('blankanswer')) == correct
        images.append(original)
    assert all(b'BANK-SENTINEL' not in data and b'test-parrot-question-bank' not in data for data in sent)
    final = saved()
    page.reload()
    expect(cards).to_have_count(len(questions))
    for i, item in enumerate(final):
        card = cards.nth(i)
        expect(approval(card)).to_be_checked()
        same_image(pixels(card.locator('.studio-board img'), images[i].size), images[i])
        card.get_by_text('Edit figure parameters', exact=True).click()
        assert item['diagram']['source'] == files[i]['id']
        assert save(button(card, 'Download figure JSON')) == files[i]
    with action(page, 'check') as checked:
        page.locator('#studio-check').click()
    results = checked.value.json()['checks']
    assert len(results) == len(final) and all('error' not in result for result in results)
    with action(page, 'publish') as published:
        page.locator('#studio-publish').click()
    ids = published.value.json()['saved']['document']['published']
    assert len(set(ids)) == len(final)
    return images, final


def learn(page, base, route, images, final):
    page.goto(base+'/assess2/?'+route)
    with page.expect_response(lambda r: 'startassess.php' in r.url) as start:
        page.get_by_role('button', name=re.compile('^Start')).first.click()
    public_response(start.value, True)
    assert not PRIVATE.search(start.value.text())
    for i, ((case, alt, old, correct), image, item) in enumerate(zip(EXERCISES, images, final, strict=True)):
        if i:
            page.get_by_role('link', name=re.compile('Next question', re.I)).first.click()
        diagram = item['diagram']
        img = page.locator('img[src*="'+diagram['id']+'"]:visible')
        expect(img).to_have_attribute('alt', alt)
        same_image(pixels(img, image.size), image)
        asset = page.request.get(base+'/assessment/qimages/'+diagram['id']+'.png', max_redirects=0)
        assert asset.ok and 'studio-'+sha256(asset.body()).hexdigest() == diagram['id']
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        field = page.locator('input[name^=qn]:visible')
        for answer, credit in [(old,0), (correct,1)]:
            field.fill(answer)
            with page.expect_response(lambda r: 'scorequestion.php' in r.url) as scored:
                page.get_by_role('button', name='Submit Question').click()
            public_response(scored.value, credit == 0)
            assert not PRIVATE.search(scored.value.text())
            expect(page.locator('.scoreresult:visible').first).to_contain_text(
                re.compile(rf'Score on last try: \u2068?{credit}\u2069? of \u2068?1'))
        print(case[0], 'old key rejected, revised answer accepted', flush=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--editor', type=Path, default=os.environ.get('WORKSHEET_EDITOR'))
    parser.add_argument('--browser', choices=['chromium','firefox','webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=1180)
    args = parser.parse_args()
    if not args.editor or not args.editor.is_file():
        parser.error('Choose the local Figure Studio HTML file')
    with classroom(args.image) as (base, seed), sync_playwright() as pw:
        browser = getattr(pw, args.browser).launch()
        try:
            errors = []
            route = 'cid={cid}&aid={aid}'.format(**seed)
            source = bank(browser, args.editor)
            teacher, student = [login(browser, base, seed['users'][role], args.width, errors,
                                      touch=args.width<500) for role in ('teacher','student')]
            expect.set_options(timeout=16000)
            for page in (teacher, student):
                page.set_default_timeout(18000)
            images, final = teach(teacher, base, route, source)
            learn(student, base, route, images, final)
            teacher.goto(base+'/assess2/gbviewassess.php?'+route+'&uid='+str(seed['users']['student'][2]))
            expect(teacher.locator('body')).to_contain_text('Score in Gradebook: 3/3')
            assert not errors, errors
            print(args.browser, args.width, 'bank preview, saved drawings, publication and gradebook 3/3 passed')
        finally:
            browser.close()


if __name__ == '__main__':
    main()
