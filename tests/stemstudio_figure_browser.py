"""Check Studio's local figure import flow in Chromium without a database or model calls.

Run with python3 tests/stemstudio_figure_browser.py. The preview response here
uses a fixed PNG. stemstudio_figure_render.php checks the real renderer.
"""
import base64
import json
from pathlib import Path
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[1]
JS = (ROOT / 'javascript/stemstudio.js').read_text()
HELPERS = JS[JS.index('    const fields = {'):JS.index('    async function api(')]
QUESTION = JS[JS.index('    function editQuestion('):JS.index('    function renderDraft()')]
PNG = (ROOT / 'img/studio/cell-diagram.png').read_bytes()
HTML = """<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/course/stemstudio.css"></head><body>
<div id="stem-studio" class="stem-studio" data-root="" data-engine="1"><section class="studio-panel">
<div id="studio-draft-questions"></div></section></div>
<script type="module">
import {builder} from '/javascript/stemstudio-builder.js';
import {isActivity} from '/javascript/stemstudio-activities.js';
import {awaitsApproval,choiceFields,clearWorksheetCheck,partLimit,reviewMessage} from '/javascript/stemstudio-review.js';
const worksheetReviews=new WeakMap();
""" + HELPERS + """
const root=document.querySelector('#stem-studio');
const byId=id=>document.getElementById('studio-'+id)||{};
const item=window.item={prompt:'Label the cell',type:'number',pin:{x:20,y:25},
    diagram:{id:'cell-diagram',alt:'Original'},worksheetImport:true,verified:true};
const state={draft:{questions:[item]}};
window.changes=0;
window.startMultipart=()=>{
    Object.assign(item,{type:'multipart',parts:[{type:'number'},{type:'string'},{type:'numfunc'}]});
    delete item.pin;
    renderDraft();
};
const edit=builder({root,byId,node,button,field,state,run:(_title,fn)=>fn(),renderDraft,
    api:async(action,body)=>(await fetch('/'+action,{method:'POST',body:JSON.stringify(body)})).json(),
    message:msg=>{throw new Error(msg)},invalidateDraft,cropSources:new WeakMap()});
const types={essay:'Essay',string:'Text',multipart:'Multipart',number:'Number'};
const editor=edit;
function invalidateDraft(){
    for (const q of state.draft.questions) worksheetReviews.get(q)?.edited();
    window.changes++;
}
""" + QUESTION + """
window.startEssay=(referenceKey,points=1)=>{
    for(const key of Object.keys(item)) delete item[key];
    Object.assign(item,{type:'essay',title:'Flower',prompt:'Label the Parts of a Flower\\n\\nPetal | Pistil | Sepal | Stamen',
        points,referenceKey,worksheetImport:true,approved:true,verified:true,answerVerified:true,answerSeal:'old',
        sourceCheck:'old',answerCheck:'old',diagram:{id:'cell-diagram',alt:'Four labels'}});
    window.changes=0;
    renderDraft();
};
function renderDraft(){
    const host=byId('draft-questions');
    host.replaceChildren();
    if (item.title==='Flower') return editQuestion(item,host,0,state.draft.questions);
    const card=node('fieldset',null,host);
    card.addEventListener('studio-edit',()=>item.verified=false);
    card.addEventListener('input',()=>item.verified=false);
    edit.figureEditor(item,card);
}
renderDraft();
</script></body></html>"""


def exercise(browser, width):
    page = browser.new_page(viewport={'width': width, 'height': 830}, has_touch=width < 500)
    page.set_default_timeout(5000)
    requests, errors = [], []
    page.on('pageerror', lambda exc: errors.append(str(exc)))

    def respond(route):
        path = urlsplit(route.request.url).path
        if path == '/':
            return route.fulfill(content_type='text/html', body=HTML)
        if path == '/renderFigure':
            request = route.request.post_data_json
            requests.append(request)
            if request.get('preview'):
                return route.fulfill(json={'png': base64.b64encode(PNG).decode()})
            return route.fulfill(json={'id': 'studio-saved'})
        if path.endswith('/studio-saved.png'):
            return route.fulfill(content_type='image/png', body=PNG)
        asset = (ROOT / path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', respond)
    page.goto('https://studio.test/')
    dialog = page.locator('.studio-figure-file')

    def upload(spec):
        with page.expect_file_chooser() as selection:
            page.get_by_role('button', name='Open figure JSON').click()
        selection.value.set_files({'name': 'cell.json', 'mimeType': 'application/json',
                                   'buffer': json.dumps(spec).encode()})

    upload({'id': 'unknown', 'params': {}})
    dialog.get_by_text('Nothing was imported', exact=False).wait_for()
    dialog.get_by_text('Cancel').click()
    assert requests == []
    upload({'id': 'cell-diagram', 'params': {'cell': 'Animal cell'}, 'views': [{}]})
    dialog.get_by_text('Only the current figure', exact=False).wait_for()
    dialog.get_by_label('Cell type').select_option('Plant cell')
    dialog.get_by_text('Hide answers', exact=True).click()
    apply = dialog.get_by_role('button', name='Apply figure changes')
    assert not apply.is_enabled()
    dialog.get_by_text('Preview · not applied', exact=True).wait_for()
    dialog.get_by_text('Zoom in', exact=True).click()
    assert dialog.evaluate('el=>el.scrollWidth <= el.clientWidth+1')
    assert dialog.locator('.studio-enlarged').evaluate('el=>el.scrollWidth > el.clientWidth')
    dialog.get_by_text('Fit figure').click()
    dialog.get_by_text('Show original').click()
    dialog.get_by_text('Show changes').click()
    with page.expect_download() as download:
        dialog.get_by_text('Download figure JSON').click()
    data = json.loads(download.value.path().read_text())
    assert data == {'id': 'cell-diagram', 'params': {'cell': 'Plant cell', 'show_answers': False}}
    dialog.get_by_text('Cancel').click()
    assert all(r.get('preview') for r in requests)
    assert page.evaluate('item.verified && !!item.pin && item.diagram.alt==="Original"')
    upload(data)
    dialog.get_by_text('File preview · not applied').wait_for()
    description = dialog.get_by_label('Image description for students')
    expect(description).to_have_attribute('rows', '3')
    description.fill('   ')
    apply.click()
    assert not description.evaluate('field => field.validity.valid')
    assert all(r.get('preview') for r in requests)
    description.fill('Cell cutaway')
    expect(dialog.locator('.studio-edit-preview img')).to_have_attribute('alt', 'Cell cutaway')
    apply.click()
    page.wait_for_function('!item.verified && !item.pin && item.diagram.alt==="Cell cutaway"')
    assert requests[-1] == data
    assert page.evaluate('item.diagram.params') == data['params']
    exercise_pins(page, width)
    exercise_label_fields(page, width)
    assert not errors, errors
    page.close()


def exercise_pins(page, width):
    page.evaluate('startMultipart()')
    board = page.locator('.studio-board')
    status = page.locator('.studio-pin-status')
    choice = page.get_by_role('combobox', name='Place answer')
    left = page.get_by_label('Left (%)', exact=True)
    top = page.get_by_label('Top (%)', exact=True)
    below = page.get_by_role('button', name='Move all answers below the image')
    first = board.get_by_role('button', name='Answer 1')
    second = board.get_by_role('button', name='Answer 2')
    third = board.get_by_role('button', name='Answer 3')
    expect(below).to_be_disabled()
    expect(status).to_contain_text('0 of 3 placed')
    page.wait_for_function("document.querySelector('.studio-board img').naturalWidth>0")
    board.scroll_into_view_if_needed()
    bounds = board.bounding_box()
    place = board.tap if width < 500 else board.click
    place(position={'x': bounds['width'] * .22, 'y': bounds['height'] * .3})
    expect(choice).to_have_value('1')
    expect(status).to_contain_text('2 remaining')
    expect(first).to_be_visible()
    first_pin = page.evaluate('item.parts[0].pin')
    assert abs(first_pin['x'] - 22) < 1 and abs(first_pin['y'] - 30) < 1

    # A part selector change normally bubbles an input event to the worksheet review listener.
    page.evaluate('item.verified=true; window.changes=0')
    choice.select_option('2')
    expect(status).to_contain_text('Place part 3')
    select = first.tap if width < 500 else first.click
    select(position={'x': 7, 'y': 10})
    expect(first).to_have_attribute('aria-pressed', 'true')
    expect(choice).to_have_value('0')
    assert page.evaluate('item.verified && changes===0')
    assert page.evaluate('item.parts[0].pin') == first_pin
    page.get_by_role('button', name='Select unplaced part 2').click()
    assert page.evaluate('item.verified && changes===0')
    page.get_by_role('button', name='Place at center').click()
    expect(second).to_be_focused()
    assert page.evaluate('!item.verified && changes===1')
    expect(status).to_contain_text('1 remaining')
    second.press('ArrowUp')
    second.press('Shift+ArrowRight')
    expect(second).to_be_focused()
    expect(left).to_have_value('55')
    expect(top).to_have_value('49')
    assert page.evaluate('item.parts[1].pin') == {'x': 55, 'y': 49}

    choice.select_option('2')
    left.fill('81.25')
    top.fill('68')
    expect(status).to_contain_text('3 of 3 placed')
    assert page.evaluate('item.parts[2].pin') == {'x': 81.25, 'y': 68}
    third.press('Shift+ArrowDown')
    third.press('ArrowLeft')
    expect(third).to_be_focused()
    expect(left).to_have_value('80.25')
    expect(top).to_have_value('73')
    page.evaluate('item.verified=true; window.changes=0')
    first.press('Enter')
    second.press('Space')
    expect(choice).to_have_value('1')
    expect(left).to_have_value('55')
    assert page.evaluate('item.verified && changes===0')

    # Grab away from the middle. Dragging by 10% should add 10%, without snapping to the finger.
    board.scroll_into_view_if_needed()
    bounds = board.bounding_box()
    pin = second.bounding_box()
    x, y = pin['x'] + 6, pin['y'] + 9
    dx, dy = bounds['width'] * .10, bounds['height'] * -.12
    if width < 500:
        devtools = page.context.new_cdp_session(page)

        def touch(kind, px=None, py=None):
            points = [] if px is None else [{'x': px, 'y': py, 'id': 1}]
            devtools.send('Input.dispatchTouchEvent', {'type': 'touch' + kind, 'touchPoints': points})

        touch('Start', x, y)
        touch('Move', x + dx, y + dy)
        touch('Cancel')
        assert page.evaluate('item.verified && changes===0')
        assert second.evaluate('el=>el.style.left') == '55%'
        touch('Start', x, y)
        touch('Move', x + dx, y + dy)
        touch('End')
        devtools.detach()
    else:
        page.mouse.move(x, y)
        page.mouse.down()
        page.mouse.move(x + dx, y + dy, steps=4)
        assert page.evaluate('item.verified && changes===0')
        page.mouse.up()
    page.wait_for_function('!item.verified && changes===1')
    at = page.evaluate('item.parts[1].pin')
    assert abs(at['x'] - 65) < .5 and abs(at['y'] - 37) < .5, at
    expect(left).to_have_value(str(at['x']))
    expect(top).to_have_value(str(at['y']))
    assert page.evaluate('item.parts[0].pin') == first_pin
    left.fill('100')
    top.fill('0')
    page.evaluate('item.verified=true; window.changes=0')
    second.press('ArrowRight')
    second.press('Shift+ArrowUp')
    assert page.evaluate('item.verified && changes===0')
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    below.click()
    expect(status).to_contain_text('0 of 3 placed')
    expect(choice).to_have_value('0')
    expect(left).to_have_value('')
    expect(top).to_have_value('')
    expect(board.get_by_role('button')).to_have_count(0)
    assert page.evaluate('!item.verified && changes===1 && item.parts.every(p=>!p.pin)')


def exercise_label_fields(page, width):
    key = 'Upper left: Petal\nUpper right: Stamen\nLower left: Sepal\nLower right: Pistil'
    create = page.get_by_role('button', name='Create label fields')
    preview = page.get_by_role('dialog', name='Review label fields')
    apply = preview.get_by_role('button', name='Apply label fields')
    for bad in ['Upper left: Petal', 'Upper left: Petal\nLeft-top: Stamen', 'Left: Petal\nRight:',
                'Left: Petal or Stamen\nRight: Sepal', 'One: Petal\nTwo: Stamen',
                'Top: Stamen\nBottom: Sepal\nFurther explanation.',
                key + '\nLeft: A\nRight: B\nMiddle: C']:
        page.evaluate('startEssay', bad)
        expect(create).to_have_count(0)
    for valid, count in [('Left: Root\r\nRight: Leaf', 2), (key + '\nMiddle left: A\nMiddle right: B', 6)]:
        page.evaluate('startEssay', valid)
        create.click()
        expect(preview.locator('li')).to_have_count(count)
        page.keyboard.press('Escape')
        expect(preview).to_have_count(0)
    page.evaluate('startEssay', key)
    original = page.evaluate('item')
    assert original['prompt'] == 'Label the Parts of a Flower\n\nPetal | Pistil | Sepal | Stamen'
    if width < 500:
        create.tap()
    else:
        create.press('Enter')
    expect(preview).to_be_visible()
    expect(preview.locator('li')).to_have_count(4)
    expect(preview.locator('li').first).to_have_text('Upper left ___ · Petal · 0.25 points')
    assert preview.evaluate('el => el.scrollWidth <= el.clientWidth + 1')
    preview.get_by_role('button', name='Cancel').click()
    expect(preview).to_have_count(0)
    assert page.evaluate('item') == original and page.evaluate('changes') == 0
    create.press('Space')
    page.keyboard.press('Escape')
    expect(preview).to_have_count(0)
    assert page.evaluate('item') == original and page.evaluate('changes') == 0
    create.click()
    if width < 500:
        apply.tap()
    else:
        apply.press('Enter')
    expect(preview).to_have_count(0)
    item = page.evaluate('item')
    assert item['type'] == 'multipart' and item['diagram'] == original['diagram']
    assert item['prompt'] == original['prompt'] and item['points'] == original['points']
    assert not item['verified'] and not item['approved'] and not item['answerVerified']
    assert not {'referenceKey', 'pin', 'answerCheck', 'answerSeal', 'sourceCheck'}.intersection(item)
    assert page.evaluate('changes') == 1
    assert item['parts'] == [
        {'type': 'string', 'points': .25, 'prompt': name + ' ___', 'blankanswer': answer}
        for name, answer in [line.split(': ') for line in key.splitlines()]
    ]
    expect(page.get_by_label('Correct text', exact=True)).to_have_count(4)
    expect(page.get_by_label('I checked the source, response type and answer')).not_to_be_checked()
    expect(page.get_by_role('combobox', name='Place answer')).to_be_focused()
    expect(page.locator('.studio-pin-status')).to_contain_text('0 of 4 placed')
    page.get_by_role('button', name='Place at center').press('Enter')
    assert page.evaluate('item.parts[0].pin') == {'x': 50, 'y': 50}
    assert all('pin' not in part for part in page.evaluate('item.parts.slice(1)'))

    # Teachers can correct a reference in the current editor. No new answer bank is inferred.
    page.evaluate('startEssay', 'Draft')
    page.get_by_label('Prompt', exact=True).fill('Identify the structures.')
    page.get_by_label('Teacher reference only').fill('Top: Leaf\nBottom: Root\nMiddle: Stem')
    create.click()
    apply.click()
    assert page.evaluate('item.parts.map(p=>p.points)') == [.34, .33, .33]
    assert page.evaluate('item.prompt') == 'Identify the structures.'
    assert 'labels' not in page.evaluate('item.diagram')


if __name__ == '__main__':
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch()
        for width in (320, 360, 1180):
            exercise(browser, width)
            print(width, 'px Studio import, answer placement and diagram labels passed')
        browser.close()
