"""Offline browser regression for the CHEM 11 preview cache and autosave limits.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_book_safety.py
All engine files come from the checkout. PNG uploads and saves stay in memory.
"""
from base64 import b64decode
from copy import deepcopy
from hashlib import sha256
from io import BytesIO
import json
import os
import re
from subprocess import check_output

from PIL import Image
from playwright.sync_api import expect, sync_playwright

from stemstudio_plot_copy import ROOT, load_questions
from stemstudio_vector_safety import EDITED, LIMIT, SOURCE, button, earlier_questions, size


def stored_bytes(draft):
    """Check the fixture against the actual PHP storage encoding independently."""
    php = """$d=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
        echo strlen(json_encode($d,JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));"""
    raw = json.dumps(draft, ensure_ascii=False, separators=(',', ':')).encode()
    return int(check_output([os.environ.get('PHP_BIN','php'), '-r', php], input=raw, cwd=ROOT))


class Editor:
    def __init__(self, browser, questions, width):
        png = (ROOT/'img/studio/coordinate-grid.png').read_bytes()
        assets = {'/assessment/qimages/'+key+'.png':png for key in (EDITED,SOURCE)}
        self.page, self.saves, self.errors = load_questions(browser,width,questions,assets=assets)
        page = self.page
        page.set_default_timeout(15000)
        page.route('blob:https://studio.test/**', lambda route: route.continue_())
        self.uploads = []
        self.rasters = []
        self.cards = page.locator('#studio-draft-questions > fieldset')
        expect(self.cards).to_have_count(len(questions),timeout=30000)
        self.dialog = dialog = page.get_by_role('dialog', name='Edit textbook figure')
        self.review = dialog.get_by_label('I checked the student picture and description')
        self.update = dialog.get_by_label('Update these answers with the picture')
        self.apply = dialog.get_by_role('button', name=re.compile('^Apply figure'))
        self.description = dialog.get_by_label('Image description for students')
        self.download = button(dialog,'Download figure JSON')
        self.mass = dialog.locator('.studio-book-inputs [name="mass"]')
        self.diff = dialog.locator('li strong')
        self.undo = page.locator('#studio-undo-draft')
        # Count real encodes, independent of refreshing an image's object URL.
        # Read the posted File in-page as WebKit can omit it from route data.
        page.evaluate("""() => {
            window.encodes = 0;
            const encode = HTMLCanvasElement.prototype.toBlob;
            HTMLCanvasElement.prototype.toBlob = function(callback, type) {
                if ((!type || type === 'image/png') && document.querySelector('.studio-book-editor[open]'))
                    window.encodes++;
                return encode.apply(this,arguments);
            };
            const send = window.fetch;
            window.fetch = function(url,init) {
                if (String(url).includes('action=saveIllustration')) window.sentPicture = init.body.get('file');
                return send.apply(this,arguments);
            };
        }""")

        def upload(route):
            image = page.evaluate("""() => new Promise((resolve,reject)=>{
                const reader = new FileReader();
                reader.onload = ()=>resolve(reader.result);
                reader.onerror = reject;
                reader.readAsDataURL(window.sentPicture);
            })""")
            assert image.startswith('data:image/png;base64,')
            blob = b64decode(image.split(',')[1],validate=True)
            assert blob.startswith(b'\x89PNG\r\n\x1a\n')
            key = 'studio-' + sha256(blob).hexdigest()
            assets['/assessment/qimages/'+key+'.png'] = blob
            with Image.open(BytesIO(blob)) as image:
                self.rasters.append(list(sha256(image.convert('RGBA').tobytes()).digest()))
            self.uploads.append(key)
            route.fulfill(json={'id':key})

        page.route('**/*saveIllustration*',upload)

    def open(self, index):
        button(self.cards.nth(index),'Edit textbook figure').click()
        self.ready()

    def ready(self):
        expect(self.review).to_be_enabled(timeout=90000)
        expect(self.review).not_to_be_checked()
        expect(self.apply).to_be_disabled()
        expect(self.download).to_be_disabled()

    def pixels(self, count=None):
        digest = self.dialog.locator('.studio-edit-preview img').evaluate("""async img=>{
            await img.decode();
            if (!img.src.startsWith('blob:') || img.naturalWidth<300) throw Error('Missing preview');
            const canvas=document.createElement('canvas');
            canvas.width=img.naturalWidth;
            canvas.height=img.naturalHeight;
            const ctx=canvas.getContext('2d');
            ctx.drawImage(img,0,0);
            const bytes=ctx.getImageData(0,0,canvas.width,canvas.height).data;
            return Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',bytes)));
        }""")
        if count is not None:
            actual = self.page.evaluate('window.encodes')
            assert actual == count, (actual,count)
        return digest

    def change_mass(self, custom_text=None):
        self.mass.fill('25.125')
        if custom_text is not None:
            expect(self.dialog).to_contain_text('Check the student description against these readings')
            expect(self.description).to_have_value(custom_text)
            expect(self.review).to_be_disabled()
            expect(self.apply).to_be_disabled()
            expect(self.download).to_be_disabled()
            button(self.dialog,'Use description from readings').click()
        self.ready()
        # 25.125 g - 16.90 g = 8.225 g, or 32.736...% of the hydrate.
        expect(self.diff).to_have_text(['7.92 → 8.225','31.9 → 32.7'])
        expect(self.update).not_to_be_checked()
        assert '25.125 g' in self.description.input_value()
        self.update.check()
        self.review.check()
        expect(self.apply).to_have_text('Apply figure and answers')

    def reject(self):
        expect(self.apply).to_be_enabled()
        before = self.description.input_value()
        self.apply.click()
        expect(self.dialog.locator('.studio-error')).to_contain_text('draft size limit')
        expect(self.description).to_have_value(before)
        expect(self.description).to_be_editable()
        expect(self.apply).to_be_enabled()
        button(self.dialog,'Cancel').click()
        expect(self.dialog).to_have_count(0)
        expect(self.undo).to_be_disabled()
        assert not self.uploads and not self.saves and not self.errors, self.errors

    def saved(self, count):
        expect(self.dialog).to_have_count(0)
        expect(self.page.locator('#studio-sync')).to_have_text('Saved',timeout=15000)
        assert len(self.saves)==count and not self.errors, (len(self.saves),self.errors)
        return self.saves[-1]


def previews(browser, hydrate):
    pinned = deepcopy(hydrate)
    pinned['diagram'].update(alt='Trial B. Balance reading 24.82 g.',allowPartialPins=True)
    pinned['parts'][0]['pin'] = {'x':50,'y':50,'width':45}
    test = Editor(browser, [hydrate,pinned], 320)
    test.open(0)
    expect(test.description).to_have_value(hydrate['diagram']['alt'])
    opening = test.pixels(1)
    test.change_mass()
    changed = test.pixels(2)
    assert changed != opening
    test.description.fill('Trial A. Balance reading 25.125 g.')
    test.ready()
    button(test.dialog,'Reset to textbook').click()
    test.ready()
    # A matching starter has a task-specific description. Reset restores
    # that text, while Revert restores the original card's own wording.
    expect(test.description).to_have_value(hydrate['diagram']['alt'])
    expect(test.diff).to_have_count(0)
    assert test.pixels(2) == opening
    expect(button(test.dialog,'Revert edits')).to_be_disabled()
    test.description.fill('The balance reads 24.82 g.')
    button(test.dialog,'Revert edits').click()
    test.ready()
    expect(test.description).to_have_value(hydrate['diagram']['alt'])
    assert test.pixels(2) == opening
    test.change_mass()
    assert test.pixels(2) == changed
    with test.page.expect_download() as event:
        test.download.click()
    exported = json.loads(event.value.path().read_bytes())
    assert exported['params']['mass']==25.125
    test.apply.click()
    edited, second = test.saved(1)
    assert second==pinned and [p['number'] for p in edited['parts'][:2]]==['8.225','32.7']
    assert edited['diagram']['alt']==exported['alt'] and 'bookReview' not in edited['diagram']
    assert test.uploads==[edited['diagram']['id']] and test.rasters==[changed]
    test.open(1)
    expect(test.description).to_have_value(pinned['diagram']['alt'])
    assert test.pixels(3) == opening
    button(test.dialog,'Reset to textbook').click()
    test.ready()
    expect(test.description).to_have_value(hydrate['diagram']['alt'])
    button(test.dialog,'Revert edits').click()
    test.ready()
    expect(test.description).to_have_value(pinned['diagram']['alt'])
    assert test.pixels(3) == opening
    test.change_mass(pinned['diagram']['alt'])
    assert test.pixels(4) == changed
    # A blob cache from the first question would bypass this card's pin check.
    expect(test.dialog.get_by_label('Move answers below the picture')).to_be_checked()
    button(test.dialog,'Cancel').click()
    assert len(test.uploads)==len(test.saves)==1 and not test.errors
    test.page.close()
    print('320 px: two distinct PNGs for five previews, independent second card and pin check passed')
    return edited, exported


def near_limit(questions, edited):
    # Ensure the replacement alone fits. Its longer answer makes it one byte too big.
    rows = questions + earlier_questions()
    draft = dict(title='Map',questions=rows)
    delta = size(edited)-size(rows[0])
    assert delta>0 and size(dict(rows[0],diagram=edited['diagram']))-size(rows[0]) == delta-1
    filler = dict(type='number',title='Review',prompt='Read the temperature.',points=1,number='1')
    remaining = LIMIT+1-delta-size(draft)
    while remaining>0:
        remaining -= size(filler)+1
        assert remaining>=0
        bytes_here = min(remaining,7200) if remaining>8200 else remaining
        rows.append(dict(filler,prompt=filler['prompt']+'温'*(bytes_here//6)+'x'*(bytes_here%6)))
        remaining -= bytes_here
    proposed = dict(draft,questions=[edited,*rows[1:]])
    assert stored_bytes(proposed)==LIMIT+1
    assert size(dict(draft=proposed,revision=0),escaped=False)<LIMIT
    return rows


def boundaries(browser, hydrate, thermal, rock, edited, exported):
    rock = deepcopy(rock)
    rock['diagram'].update(alt='10 and 14.5 mL.',allowPartialPins=True)
    rock['parts'][0]['pin'] = {'x':50,'y':35}
    rows = near_limit([hydrate,thermal,rock],edited)
    test = Editor(browser,rows,1180)
    test.open(0)
    test.change_mass()
    test.reject()

    # Text-only changes can exceed escaped PHP storage even without a PNG.
    test.open(0)
    description = ('電子天秤の上に固体の試料が置かれています。正面の液晶画面に表示されている質量は２４．８２グラムです。'
                   'はかりの下にある数字は同じ測定値を示しています。図に示された質量は加熱する前の試料のものです。')
    # The same number of ASCII characters would fit in the remaining space.
    space = LIMIT-size(dict(title='Map',questions=rows))+size(hydrate['diagram']['alt'])
    assert size('a'*len(description))<=space<size(description)
    test.description.fill(description)
    test.review.check()
    test.reject()

    # A changed label requires a teacher description as well as a fresh check.
    test.open(1)
    test.dialog.locator('.studio-book-inputs [name="warm"]').fill('高温')
    expect(test.dialog).to_contain_text('Warm block')
    expect(test.review).to_be_disabled()
    test.description.fill('高温と低温の二つの物体。熱は高温から低温へ移動します。' * 15)
    test.ready()
    test.review.check()
    test.reject()

    with test.page.expect_file_chooser() as chooser:
        button(test.cards.nth(2),'Open figure JSON').click()
    chooser.value.set_files({'name':'balance.figure.json','mimeType':'application/json',
                             'buffer':json.dumps(exported).encode()})
    test.ready()
    expect(test.mass).to_have_value('25.125')
    expect(test.dialog).to_contain_text('clears its answer positions')
    expect(test.update).not_to_be_visible()
    test.review.check()
    test.reject()

    # This unrelated one-byte edit exposes silent changes to keys, pins or recipes.
    test.page.locator('#studio-draft-title').fill('QA')
    assert test.saved(1)==rows and not test.uploads
    test.open(0)
    test.change_mass()
    image = test.pixels()
    test.apply.click()
    saved = test.saved(2)
    assert test.uploads==[saved[0]['diagram']['id']] and test.rasters==[image]
    # Firefox's PNG deBG chunk can differ across contexts even for identical pixels.
    # The content ID must be for this session's upload, not the smaller fixture's.
    expected = dict(edited,diagram=dict(edited['diagram'],id=test.uploads[0]))
    assert saved[0]==expected and saved[1:]==rows[1:]
    assert stored_bytes(dict(title='QA',questions=saved))==LIMIT
    test.page.close()
    print('1180 px: four oversized edits held before upload, unchanged draft, exact-limit save passed')


if __name__=='__main__':
    source = """import {bookTopics} from './javascript/stemstudio-book-topics.js';
        console.log(JSON.stringify(bookTopics().map(entry=>entry.question)));"""
    questions = json.loads(check_output(['node','--input-type=module','-e',source],cwd=ROOT))
    by_slug = {q['diagram']['id'].removeprefix('book-chem-11-'):q for q in questions}
    hydrate = by_slug['definition-measurement']
    with sync_playwright() as pw:
        browser = getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        edited, exported = previews(browser,hydrate)
        boundaries(browser,hydrate,by_slug['thermal-equilibrium'],by_slug['density-by-displacement'],edited,exported)
        browser.close()
