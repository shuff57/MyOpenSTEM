"""Start with a PNG, JPEG or WebP. The PHP image store must be disposable."""
import base64
from email.parser import BytesParser
from email.policy import default
import hashlib
from io import BytesIO
import json
import os

from PIL import Image
from playwright.sync_api import expect, sync_playwright

from stemstudio_place_answers import Picker, button, label, native, php
from stemstudio_plot_copy import ROOT


def photo(fmt='png'):
    with Image.open(ROOT/'img/studio/waves.png') as src, BytesIO() as stream:
        src.convert('RGB').save(stream, format=fmt, quality=91)
        return dict(name='PRIVATE-PERSON.'+fmt, mimeType='image/'+fmt, buffer=stream.getvalue())


def exercise(browser, width):
    s = Picker(browser, width)
    page = s.page
    sent = []
    blocked = []
    # The WebKit inspector omits multipart file bytes. Retain the exact
    # File that fetch received for the mock store. The signed-in classroom
    # exercise posts the original request directly to PHP on every engine.
    if browser.browser_type.name == 'webkit':
        page.evaluate("""()=>{
            const send = window.fetch;
            window.fetch = function(url, options) {
                if (String(url).includes('action=saveIllustration'))
                    window.uploadedFile = options.body.get('file');
                return send.apply(this, arguments);
            };
        }""")

    def upload(route):
        req = route.request
        if 'action=saveIllustration' not in req.url:
            return route.fallback()
        payload = req.post_data_buffer
        assert b'PRIVATE-PERSON' not in payload
        message = BytesParser(policy=default).parsebytes(
            b'Content-Type: '+req.headers['content-type'].encode()+b'\r\n\r\n'+payload)
        file, = message.iter_parts()
        assert file.get_param('name', header='content-disposition') == 'file'
        assert file.get_filename() == 'figure'
        binary = file.get_payload(decode=True)
        if not binary and browser.browser_type.name == 'webkit':
            data = page.evaluate("""()=>new Promise((resolve,reject)=>{
                const reader = new FileReader();
                reader.onload=()=>resolve(reader.result.split(',')[1]);
                reader.onerror=()=>reject(reader.error);
                reader.readAsDataURL(window.uploadedFile);
            })""")
            binary = base64.b64decode(data, validate=True)
        sent.append(binary)
        if blocked:
            return route.fulfill(json=blocked.pop(), status=422)
        saved = php(['-r', """
            require_once 'includes/stemstudiofigures.php';
            $id=stemStudioSaveImage(base64_decode(json_decode(stream_get_contents(STDIN),true)));
            $bytes=file_get_contents('assessment/qimages/'.$id.'.png');
            echo json_encode(['id'=>$id, 'png'=>base64_encode($bytes)],JSON_THROW_ON_ERROR);
        """], base64.b64encode(sent[-1]).decode())
        png = base64.b64decode(saved['png'], validate=True)
        assert png.startswith(b'\x89PNG') and saved['id']=='studio-'+hashlib.sha256(png).hexdigest()
        s.assets['/assessment/qimages/'+saved['id']+'.png'] = png
        return route.fulfill(json=dict(id=saved['id']))

    page.route('**/course/stemstudio-api.php*', upload)
    s.start.click()
    start = button(s.picker, 'Use my image…')
    expect(start).to_have_count(0)
    s.browse.select_option('figures')
    s.search.fill('Waves')
    expect(s.option('waves')).to_be_visible()
    start.click()
    dialog = page.get_by_role('dialog', name='Place answers on your image', exact=True)
    file = label(dialog, 'Image file')
    confirm = button(dialog, 'Upload image')
    expect(file).to_be_focused()
    expect(confirm).to_be_disabled()
    file.set_input_files(dict(name='empty.png', mimeType='image/png', buffer=b''))
    expect(confirm).to_be_disabled()
    file.set_input_files(dict(name='too-large.png', mimeType='image/png', buffer=b'x'*4000001))
    expect(dialog).to_contain_text('Choose an image up to 4 MB')
    expect(confirm).to_be_disabled()
    file.set_input_files(photo())
    expect(confirm).to_be_enabled()
    button(dialog, 'Cancel').click()
    expect(start).to_be_focused()
    assert not sent and not s.saves and not s.checks
    start.click()
    file.set_input_files(photo())
    blocked.append(dict(error='Unreadable image'))
    confirm.click()
    expect(dialog.get_by_role('status')).to_have_text('Unreadable image')
    expect(file).to_be_enabled()
    expect(confirm).to_be_enabled()
    assert not s.saves and not s.checks
    for fmt in ('webp', 'jpeg', 'png'):
        if fmt != 'webp':
            start.click()
        uploaded = photo(fmt)
        file.set_input_files(uploaded)
        confirm.click()
        expect(s.prompt).to_be_focused(timeout=20000)
        expect(s.add).to_be_enabled()
        assert sent[-1] == uploaded['buffer']
        assert 'PRIVATE-PERSON' not in s.editor.inner_html()
        s.fits()
        if fmt != 'png':
            s.back.click()
            expect(start).to_be_focused()
            expect(s.search).to_have_value('Waves')
            assert not s.saves and not s.checks
    s.prompt.fill('How far apart are two successive high points, in meters?')
    s.description.fill('High points at one and five meters. The grid extends from zero to eight meters.')
    s.answer.fill('4')
    button(s.editor, 'Place at center').click()
    s.add.click()
    review = label(s.editor, 'I checked the image and description for answers and private details.')
    expect(review).to_be_focused()
    assert not s.saves and not s.checks
    review.check()
    s.answer.fill('4.0')
    expect(review).not_to_be_checked()
    review.check()
    s.add.click()
    expect(s.cards).to_have_count(1)
    expect(s.sync).to_have_text('Saved', timeout=20000)
    item, = s.saves[-1]
    assert item['type']=='number' and item['diagram']['id'].startswith('studio-')
    assert item['pin']=={'x': 50, 'y': 50}
    assert item['title']=='Figure question' and 'PRIVATE-PERSON' not in json.dumps(item)
    assert not s.renders and s.checks[0]==item and len(sent)==4
    assert native(item, ['4'], ['3'], [])['earned']==[1, 0, 0]
    button(s.cards, 'Replace figure').click()
    expect(start).to_have_count(0)
    s.clear()
    print(width, 'image upload, cancellation, errors, privacy, PNG/JPEG/WebP and native grading passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
        browser.close()
