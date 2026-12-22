"""Offline import through Studio, editor rehearsal, and the actual PHP scorer.
Optional argument is Figure Studio's grid, triangle, periodic table or Water level activity file.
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


def check_calibration(page,card,dialog,saves,original):
    """Change the requested reading and exercise both concentric grading bands."""
    def click(name):
        dialog.get_by_role('button',name=name,exact=True).click()

    def calibrate(reading):
        summary=dialog.get_by_text('Set height from two ticks',exact=True)
        if not summary.evaluate('el=>el.parentNode.open'):
            summary.click()
        for label,value in [('First value',0),('Second value',50),('First tick position (%)',90),
                            ('Second tick position (%)',10),('Target reading',reading)]:
            dialog.get_by_label(label,exact=True).fill(str(value))

    def trial(cases):
        click('Try as student')
        box=dialog.locator('[id^=qntarget_trial_]')
        click('Level line')
        assert not box.input_value()
        for coords,credit in cases.items():
            box.fill(coords)
            click('Check location')
            expect(dialog.get_by_text(f'Practice score · {int(100*credit)}%')).to_be_visible()
        click('Edit target areas')

    def reopen():
        card.get_by_role('button',name='Edit target areas').click()

    def save():
        click('Apply target areas')
        expect(dialog).to_have_count(0)
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        return saves[-1]['questions'][0]

    click('Edit target areas')
    prompt=dialog.get_by_label('Question for students')
    prompt.fill(original['prompt'].replace('23 mL','13 mL'))
    calibrate(25)
    expect(dialog.get_by_text('Center at 50%',exact=False)).to_be_visible()
    together=dialog.get_by_label('Move matching bands together')
    expect(together).to_be_checked()
    discard=dialog.get_by_role('button',name='Discard tick edits')
    count=len(saves)
    for name in ['Next scoring area','Try as student','Apply target areas']:
        action=dialog.get_by_role('button',name=name,exact=True)
        if action.is_enabled():
            action.click()
        expect(discard).to_be_visible()
        expect(dialog.get_by_label('Credit (%)')).to_have_value('100')
        expect(dialog.get_by_label('Down (%)',exact=True)).to_have_value('34')
    discard.click()
    trial({'50,34':1,'50,50':0})
    assert len(saves)==count

    # A teacher may deliberately retain a second, independent scoring range.
    calibrate(25)
    together.uncheck()
    click('Apply height')
    trial({'0,50':1,'100,34':.5,'50,48.5':0})
    click('Cancel')
    expect(dialog).to_have_count(0)
    assert len(saves)==count

    # By default a new calibration should move both bands to the new value.
    reopen()
    prompt.fill(original['prompt'].replace('23 mL','13 mL'))
    calibrate(25)
    expect(together).to_be_checked()
    click('Apply height')
    cases={'0,50':1,'100,49':1,'50,48.5':.5,'50,53':.5,'50,53.1':0,'50,34':0}
    trial(cases)
    moved=save()
    assert moved==dict(original,prompt=original['prompt'].replace('23 mL','13 mL'),
                       zones=[dict(zone,y=50) for zone in original['zones']])
    page.reload()
    reopen()
    trial(cases)
    prompt.fill(original['prompt'])
    calibrate(35)
    click('Apply height')
    assert save()==original
    return dict(item=moved,cases=cases)


def exercise(browser, width, html, activity):
    page = browser.new_page(viewport={'width':width,'height':820}, has_touch=width<500)
    page.set_default_timeout(5000)
    errors, saves, images = [], [], {}
    page.on('pageerror', lambda error: errors.append(str(error)))
    # Playwright's WebKit request snapshot omits multipart file bytes. Keep
    # the actual FormData file available for the same byte-for-byte check.
    if browser.browser_type.name == 'webkit':
        page.add_init_script("""{
            const send = window.fetch.bind(window);
            window.fetch = (url, options) => {
                if (options?.body instanceof FormData) window.uploadedFile = options.body.get('file');
                return send(url, options);
            };
        }""")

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
                if not png and browser.browser_type.name == 'webkit':
                    assert b'name="file"' in payload
                    data = page.evaluate("""() => new Promise((resolve,reject) => {
                        const reader = new FileReader();
                        reader.onload = () => resolve(reader.result);
                        reader.onerror = reject;
                        reader.readAsDataURL(window.uploadedFile);
                    })""")
                    png = base64.b64decode(data.split(',')[1])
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

    def upload(item, choose=False):
        source = {'name':'grid.activity.json','mimeType':'application/json','buffer':json.dumps(item).encode()}
        if not choose:
            return page.locator('#studio-activity-file').set_input_files(source)
        with page.expect_file_chooser() as chooser:
            page.get_by_role('button',name='Import figure activity').click()
        chooser.value.set_files(source)

    page.route('**/*',respond)
    page.goto('https://studio.test/course/stemstudio.php')
    image = activity['targetImage']
    png = base64.b64decode(image['png'].split(',')[1])
    # Preserve the PNG signature, dimensions and trailer, but destroy the compressed pixels.
    start = png.index(b'IDAT') + 4
    end = start+int.from_bytes(png[start-8:start-4],'big')
    for bad_header in (True,False):
        broken = bytearray(png)
        if bad_header:
            broken[start:start+8] = bytes(8)
        else:
            # Keep the zlib header valid but use a reserved DEFLATE block type.
            broken[start+2] |= 6
        # A correct container checksum cannot substitute for actual image decoding.
        broken[end:end+4] = zlib.crc32(broken[start-4:end]).to_bytes(4,'big')
        upload({**activity,'targetImage':{**image,'png':'data:image/png;base64,'+base64.b64encode(broken).decode()}})
        expect(page.get_by_text('Choose a readable PNG',exact=False)).to_be_visible()
        assert not images and not saves
    upload(activity,choose=True)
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
    band=rectangular and all(z.get('shape')=='rectangle' and z['x']==z['rx']==50 for z in item['zones'])
    expect(dialog.locator('.target-zone')).to_have_count(len(item['zones']))
    if rectangular:
        expect(dialog.get_by_label('Area shape')).to_have_value('band' if band else 'rectangle')
        expect(dialog.locator('.target-zone span')).to_have_count(0)
        dialog.get_by_role('button',name='Next scoring area').click()
        expect(dialog.get_by_label('Credit (%)')).to_have_value('50')
        dialog.get_by_role('button',name='Previous scoring area').click()
        expect(dialog.get_by_label('Credit (%)')).to_have_value('100')
    dialog.get_by_role('button',name='Try as student').click()
    answer = dialog.locator('[id^=qntarget_trial_]')
    if band:
        dialog.get_by_role('button',name='Level line').click()
        assert not answer.input_value()
        cases = {'0,34':1, '100,35':1, '50,33':1, '73,35.1':0.5, '0,37':0.5, '49,30.9':0, '60,37.1':0}
    elif rectangular:
        cases = {'81,27':1, '76,24':1, '81,35':0.5, '86,61':0.5, '70,27':0, '86.1,27':0}
    elif activity['title']=='Geometry and projected solids':
        cases = {'50,20':1, '54,20':1, '56,20':0.5, '50,30':0.5, '50,30.1':0, '83,82':0}
    else:
        cases = {'29,38':1, '32,38':0.5, '35,38':0}
    for coords, score in cases.items():
        answer.fill(coords)
        dialog.get_by_role('button',name='Check location').click()
        expect(dialog.get_by_text(f'Practice score · {int(100*score)}%')).to_be_visible()
    changed=check_calibration(page,card,dialog,saves,item) if band and activity['title']=='Water level' else None
    assert not errors, errors
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')
    page.close()
    fixtures=[dict(item=item,cases=cases)]
    if changed:
        fixtures.append(changed)
    return [dict(fixture,upload=base64.b64encode(images[name]).decode()) for fixture in fixtures]


if __name__=='__main__':
    with sync_playwright() as p:
        browser=getattr(p,os.environ.get('BROWSER','chromium')).launch()
        html, activity = page_html(), example()
        for width in [320,1180]:
            data=exercise(browser,width,html,activity)
            print(width,'px target import, preview and autosave passed')
        browser.close()
    for fixture in data:
        subprocess.run([os.environ.get('PHP_BIN','php'),'tests/stemstudio_target_import.php'],
                       input=json.dumps(fixture).encode(),cwd=ROOT,check=True)
