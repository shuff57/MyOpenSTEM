"""Offline import through Studio, editor rehearsal, and the actual PHP scorer.
Optional argument is Figure Studio's coordinate-grid or periodic-table activity file.
"""
import base64
import hashlib
import json
import os
import subprocess
import sys
import zlib
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html


def example():
    if len(sys.argv)>1:
        return json.loads(Path(sys.argv[1]).read_text())
    png = (ROOT/'img/studio/cell-diagram.png').read_bytes()
    return {'format':'figure-activity-1','type':'figuretarget','points':1,'prompt':'Find the structure.',
        'title':'Biology','targetImage':{'png':'data:image/png;base64,'+base64.b64encode(png).decode(),
        'alt':'Plant cell diagram'},'zones':[dict(x=29,y=38,rx=2,ry=2,credit=100),
        dict(x=29,y=38,rx=4,ry=4,credit=50)]}


def exercise(browser, width, html, activity):
    page = browser.new_page(viewport={'width':width,'height':820}, has_touch=width<500)
    page.set_default_timeout(5000)
    errors, saves, images = [], [], {}
    page.on('pageerror', lambda error: errors.append(str(error)))

    def respond(route):
        url = urlsplit(route.request.url)
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else None,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[], 'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            if action == 'saveIllustration':
                payload = route.request.post_data_buffer
                png = payload.split(b'\r\n\r\n',1)[1].rsplit(b'\r\n--',1)[0]
                name = 'studio-'+hashlib.sha256(png).hexdigest()
                assert name not in images
                images[name] = png
                return route.fulfill(json={'id':name})
            if action == 'autosave':
                payload = route.request.post_data_json
                assert payload['revision']==len(saves)
                saves.append(payload['draft'])
                return route.fulfill(json={'revision':len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check':{'points':1,'seeds':[1],'html':'Question preview'}})
            errors.append(action)
            return route.abort()
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(content_type='image/png', body=images[Path(url.path).stem])
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    def upload(item):
        with page.expect_file_chooser() as chooser:
            page.get_by_role('button',name='Import figure activity').click()
        chooser.value.set_files({'name':'grid.activity.json','mimeType':'application/json',
                                 'buffer':json.dumps(item).encode()})

    page.route('**/*',respond)
    page.goto('https://studio.test/course/stemstudio.php')
    image = activity['targetImage']
    png = base64.b64decode(image['png'].split(',')[1])
    # Preserve the PNG signature, dimensions and trailer, but destroy the compressed pixels.
    broken = bytearray(png)
    start = broken.index(b'IDAT') + 4
    end = start+int.from_bytes(broken[start-8:start-4],'big')
    broken[start:start+8] = bytes(8)
    # A correct container checksum cannot substitute for actual image decoding.
    broken[end:end+4] = zlib.crc32(broken[start-4:end]).to_bytes(4,'big')
    upload({**activity,'targetImage':{**image,'png':'data:image/png;base64,'+base64.b64encode(broken).decode()}})
    expect(page.get_by_text('Choose a readable PNG',exact=False)).to_be_visible()
    assert not images and not saves
    upload(activity)
    card = page.locator('#studio-draft-questions > fieldset')
    expect(card).to_have_count(1)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    item, = saves[-1]['questions']
    name, = images
    assert png == images[name]
    expected = {key:activity[key] for key in ['type','prompt','title','points','zones']}
    assert item == {**expected,'targetImage':{'alt':image['alt'],'id':name}},item
    page.reload()
    card.get_by_role('button',name='Edit target areas').click()
    dialog = page.locator('dialog.studio-target')
    rectangular=activity['format']=='figure-activity-2'
    expect(dialog.locator('.target-zone')).to_have_count(6 if rectangular else 2)
    if rectangular:
        expect(dialog.get_by_label('Area shape')).to_have_value('rectangle')
        expect(dialog.locator('.target-zone span')).to_have_count(0)
        dialog.get_by_role('button',name='Next scoring area').click()
        expect(dialog.get_by_label('Credit (%)')).to_have_value('50')
        dialog.get_by_role('button',name='Previous scoring area').click()
        expect(dialog.get_by_label('Credit (%)')).to_have_value('100')
    dialog.get_by_role('button',name='Try as student').click()
    answer = dialog.locator('[id^=qntarget_trial_]')
    cases = ({'81,27':1, '76,24':1, '81,35':0.5, '86,61':0.5, '70,27':0, '86.1,27':0}
             if rectangular else {'29,38':1, '32,38':0.5, '35,38':0})
    for coords, score in cases.items():
        answer.fill(coords)
        dialog.get_by_role('button',name='Check location').click()
        expect(dialog.get_by_text(f'Practice score · {int(100*score)}%')).to_be_visible()
    assert not errors, errors
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')
    page.close()
    return {'item':item,'upload':base64.b64encode(images[name]).decode(),'cases':cases}


if __name__=='__main__':
    with sync_playwright() as p:
        browser=p.chromium.launch()
        html, activity = page_html(), example()
        for width in [320,1180]:
            data=exercise(browser,width,html,activity)
            print(width,'px target import, preview and autosave passed')
        browser.close()
    subprocess.run([os.environ.get('PHP_BIN','php'),'tests/stemstudio_target_import.php'],
                   input=json.dumps(data).encode(),cwd=ROOT,check=True)
