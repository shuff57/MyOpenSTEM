"""Check callout editing, image storage and learner privacy in Studio, offline."""
import base64
import json
import os
from pathlib import Path
import subprocess
import tempfile
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_activity_preview import fixture


PHP = r"""
require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require $argv[1].'/includes/stemstudioauthor.php';
$DBH=new PDO('sqlite::memory:');
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('x',32)];
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$body=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
if (isset($body['png'])) $r=stemStudioSaveImage(base64_decode($body['png'],true));
elseif (isset($body['draft'])) $r=stemStudioNormalizeDraft($body['draft']);
else {
    $item=$body['item'];
    $r=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
    if (!isset($r['error'])) {
        $q=stemStudioCompileQuestion($item,true);
        $view=stemStudioStandalone($DBH,$q,7,true)->displayQuestion(0,['showans'=>false,'includeans'=>false]);
        if (isset($view['jsparams']['ans']) || !empty($view['errors'])) throw new Exception('Bad learner view');
        $r['learner']=[filter($view['html']),$view['jsparams']??[]];
        foreach (['5','6'] as $answer) {
            $_POST=['qn0'=>$answer];
            $r['credit'][]=stemStudioStandalone($DBH,$q,7,true)->scoreQuestion(0)['raw'][0];
        }
    }
}
echo json_encode($r,JSON_THROW_ON_ERROR);
"""


def exercise(browser, directory, html, width):
    def native(**data):
        result = subprocess.run([os.environ.get('PHP_BIN', 'php'), '-r', PHP, str(directory)], cwd=ROOT,
                                input=json.dumps(data).encode(), capture_output=True, timeout=20)
        assert result.returncode == 0, (result.stdout, result.stderr)
        return json.loads(result.stdout)

    def upload(png):
        return native(png=base64.b64encode(png).decode())

    mobile = width < 500
    context = browser.new_context(viewport={'width': width, 'height': 830}, has_touch=mobile, service_workers='block')
    page = context.new_page()
    page.set_default_timeout(6000)
    errors, saves, uploads = [], [], []
    page.on('pageerror', lambda error: errors.append(str(error)))
    source = (ROOT/'img/studio/triangle.png').read_bytes()
    original = upload(source)
    item = dict(type='number', number='5', points=2, title='Geometry', worksheetImport=True, approved=True,
                prompt='Find the length.', pin=dict(x=20, y=25), referenceKey='PRIVATE REFERENCE',
                diagram=dict(id=original, alt='Triangle'))

    # WebKit omits the file bytes from Playwright's intercepted multipart
    # body. Capture the actual submitted file before serialization.
    if browser.browser_type.name == 'webkit':
        page.add_init_script("""{
            const send = window.fetch.bind(window);
            window.fetch = (url, options) => {
                if (options?.body instanceof FormData) window.submittedFile = options.body.get('file');
                return send(url, options);
            };
        }""")

    def serve(route):
        request = route.request
        url = urlsplit(request.url)
        if url.hostname != 'studio.test':
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                draft = saves[-1] if saves else {'title': 'Geometry', 'questions': [item]}
                return route.fulfill(json={'draft': {'document': draft, 'revision': len(saves)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                        'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'saveIllustration':
                payload = request.post_data_buffer
                png = payload.split(b'\r\n\r\n', 1)[1].rsplit(b'\r\n--', 1)[0]
                if not png and browser.browser_type.name == 'webkit':
                    assert b'name="file"' in payload
                    data = page.evaluate("""() => new Promise((resolve,reject) => {
                        const reader = new FileReader();
                        reader.onload = () => resolve(reader.result);
                        reader.onerror = reject;
                        reader.readAsDataURL(window.submittedFile);
                    })""")
                    png = base64.b64decode(data.split(',')[1])
                uploads.append(png)
                return route.fulfill(json={'id': upload(png)})
            if action == 'autosave':
                payload = request.post_data_json
                assert payload['revision'] == len(saves)
                saves.append(native(draft=payload['draft']))
                return route.fulfill(json={'revision': len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 2, 'seeds': [7], 'html': 'Preview'}})
            errors.append(action)
            return route.abort()
        base = directory if url.path.startswith('/assessment/qimages/') else ROOT
        path = (base/url.path.lstrip('/')).resolve()
        if path.is_relative_to(base) and path.is_file():
            return route.fulfill(path=path)
        return route.abort()

    context.route('**/*', serve)
    page.goto('https://studio.test/course/stemstudio.php')
    edit = page.get_by_role('button', name='Edit image', exact=True)
    approved = page.get_by_label('I checked the source, response type and answer')
    saved = page.locator('#studio-sync')
    dialog = page.get_by_role('dialog', name='Edit worksheet image')
    canvas = dialog.locator('canvas')
    text = dialog.get_by_label('Label text')
    pointer = dialog.get_by_role('combobox', name='Callout anchor', exact=True)

    def button(name):
        return dialog.get_by_role('button', name=name, exact=True)

    def click(control):
        control.tap() if mobile else control.click()

    def place(name, x, y):
        click(button('Place '+name))
        expect(button('Place '+name)).to_have_attribute('aria-pressed', 'true')
        canvas.scroll_into_view_if_needed()
        bounds = canvas.bounding_box()
        pos = dict(x=x*bounds['width'], y=y*bounds['height'])
        canvas.tap(position=pos) if mobile else canvas.click(position=pos)
        a, b = position(button('Move callout '+name))
        assert abs(a-x)*bounds['width'] <= 1.2 and abs(b-y)*bounds['height'] <= 1.2

    def position(control):
        return control.evaluate('b=>[parseFloat(b.style.left)/100,parseFloat(b.style.top)/100]')

    def drag(control, x, y):
        control.scroll_into_view_if_needed()
        rect = control.bounding_box()
        bounds = canvas.bounding_box()
        page.mouse.move(rect['x']+rect['width']/2, rect['y']+rect['height']/2)
        page.mouse.down()
        page.mouse.move(bounds['x']+x*bounds['width'], bounds['y']+y*bounds['height'], steps=8)
        page.mouse.up()

    def preview():
        click(button('Student preview'))
        expect(dialog.locator('.mark-handle:visible')).to_have_count(0)
        return canvas.evaluate('c=>c.toDataURL()')

    def apply():
        click(button('Apply image changes'))
        expect(dialog).to_have_count(0)
        expect(saved).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]['questions'][0]

    expect(approved).to_be_checked()
    click(edit)
    click(button('Callout'))
    expect(text).to_be_focused()
    text.fill('Discard')
    click(button('Cancel'))
    assert not saves and not uploads
    expect(approved).to_be_checked()

    click(edit)
    click(button('Label'))
    text.fill('A')
    click(button('Callout'))
    anchor, label = button('Move callout anchor'), button('Move callout label')
    expect(pointer).to_have_value('point')
    text.fill('B')
    place('anchor', .83, .7)
    place('label', .18, .18)
    initial = position(anchor)
    width_px, height_px = canvas.evaluate('c=>[c.width,c.height]')
    anchor.press('ArrowLeft')
    anchor.press('Shift+ArrowDown')
    point = position(anchor)
    assert abs((initial[0]-point[0])*width_px-1) < .01
    assert abs((point[1]-initial[1])*height_px-10) < .01
    before = position(label)
    label.press('ArrowUp')
    assert abs((before[1]-position(label)[1])*height_px-1) < .01
    assert position(anchor) == point
    text.fill('   ')
    expect(button('Apply image changes')).to_be_disabled()
    text.fill('M'*80)
    expect(button('Apply image changes')).to_be_disabled()
    text.fill('Vertex B')
    dialog.get_by_role('combobox', name='Size', exact=True).select_option('3')
    assert position(anchor) == point
    expect(button('Apply image changes')).to_be_enabled()
    assert canvas.evaluate("""(c,p)=>Array.from(c.getContext('2d').getImageData(
        Math.round(c.width*p[0]),Math.round(c.height*p[1]),1,1).data)""", point) == [19, 70, 157, 255]
    # Drag one handle over the other. Recover in one step without losing
    # the old anchor or moving the part of the drawing under the label.
    previous = position(label)
    drag(label, *point)
    expect(button('Apply image changes')).to_be_disabled()
    expect(dialog).to_contain_text('farther apart')
    click(button('Undo'))
    assert position(label) == previous and position(anchor) == point
    click(button('Redo'))
    expect(button('Apply image changes')).to_be_disabled()
    click(button('Undo'))
    pointer.select_option('arrow')
    dialog.get_by_label('Dashed').check()
    click(button('Zoom in'))
    assert position(anchor) == point
    click(button('Fit image'))
    assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    alt = 'Triangle with the callout pointing to vertex B.'
    dialog.get_by_label('Image description for students').fill(alt)
    image = preview()
    edited = apply()
    assert uploads == [base64.b64decode(image.split(',')[1])]
    assert uploads[0][16:24] == source[16:24]
    assert edited['pin'] == item['pin'] and edited['referenceKey'] == item['referenceKey']
    assert not edited['approved']
    drawing = edited['diagram']
    old, mark = drawing['markup']['layers']
    assert old['tool']=='label' and old['text']=='A'
    assert mark['anchor']=='arrow' and mark['dashed'] and mark['text']=='Vertex B'
    assert abs(mark['u']-point[0])*width_px < .01 and abs(mark['v']-point[1])*height_px < .01
    assert drawing['markup']['original']==original and drawing['id']!=original
    assert 'approve' in native(item=edited)['error']
    page.reload()
    click(edit)
    expect(pointer).to_have_value('arrow')
    expect(text).to_have_value('Vertex B')
    assert position(anchor) == point and preview() == image
    click(button('Resume editing'))
    text.fill('B')
    pointer.select_option('point')
    assert position(anchor) == point
    revised = apply()
    assert revised['diagram']['markup']['layers'][0] == old
    assert revised['diagram']['markup']['layers'][1] == dict(mark, text='B', anchor='point')
    approved.check()
    expect(saved).to_have_text('Saved')
    view = native(item=saves[-1]['questions'][0])
    assert view['scoredParts']==1 and view['credit']==[1,0]
    public = json.dumps(view['learner'])
    assert revised['diagram']['id'] in public and alt in public
    assert all(value not in public for value in [original,'markup','PRIVATE REFERENCE','"layers"','answerSeal'])
    page.reload()
    click(edit)
    click(button('Restore original'))
    restored = apply()
    assert restored['diagram']=={'id':original, 'alt':alt}
    assert restored['pin']==item['pin'] and len(uploads)==2 and not restored['approved']
    assert not errors, errors
    context.close()
    print(width,'px point and arrow callouts, placement, Undo, reapproval, native grading, privacy and restore passed')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as tmp, sync_playwright() as pw:
        directory = Path(tmp)
        fixture(directory)
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320,1180):
            exercise(browser, directory, page_html(), width)
        browser.close()
