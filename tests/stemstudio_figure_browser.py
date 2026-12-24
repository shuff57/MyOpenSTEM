"""Check Studio's local figure import flow without a database or model calls.

Run with python3 tests/stemstudio_figure_browser.py. The preview response here
uses a fixed PNG. stemstudio_figure_render.php checks the real renderer.
"""
import base64
import json
import os
from pathlib import Path
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright
from figure_pointer import interrupted_drag

ROOT = Path(__file__).resolve().parents[1]
JS = (ROOT / 'javascript/stemstudio.js').read_text()
# The inline test module runs at / instead of /javascript/. Keep the bindings
# and cache versions from the same source as the editor functions below.
IMPORTS = JS[:JS.index('\n(() => {')].replace("from './", "from '/javascript/")
HELPERS = JS[JS.index('    const fields = {'):JS.index('    async function api(')]
QUESTION = JS[JS.index('    function editQuestion('):JS.index('    function renderDraft()')]
PNG = (ROOT / 'img/studio/cell-diagram.png').read_bytes()
HTML = """<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/course/stemstudio.css"></head><body>
<div id="stem-studio" class="stem-studio" data-root="" data-engine="1"><section class="studio-panel">
<div id="studio-draft-questions"></div></section></div>
<script type="module">
""" + IMPORTS + HELPERS + """
const root=document.querySelector('#stem-studio');
const byId=id=>document.getElementById('studio-'+id)||{};
const item=window.item={prompt:'Label the cell',type:'number',pin:{x:20,y:25},
    diagram:{id:'cell-diagram',alt:'Original'},worksheetImport:true,verified:true};
const state={draft:{questions:[item]}};
const cropSources=new WeakMap();
window.changes=0;
window.startMultipart=()=>{
    Object.assign(item,{type:'multipart',parts:[{type:'number'},{type:'string'},{type:'numfunc'}]});
    delete item.pin;
    renderDraft();
};
const message=msg=>{throw new Error(msg)};
const api=async(action,body)=>{
        if (action==='saveIllustration' && window.deferIllustrationSave) {
            if (!body.get('file')?.size) throw new Error('Missing illustration');
            return new Promise(resolve=>window.finishUpload=id=>{delete window.finishUpload;resolve({id});});
        }
        return (await fetch('/'+action,{method:'POST',body:body instanceof FormData?body:JSON.stringify(body)})).json();
    };
const edit=builder({root,byId,node,button,field,state,run:async(_title,fn)=>window.runResult=await fn(),renderDraft,
    api,message,invalidateDraft,cropSources});
const types={essay:'Essay',string:'Text',multipart:'Multipart',number:'Number'};
const editor=edit;
function invalidateDraft(){reviewChanges.get(item)?.();window.changes++;}
""" + QUESTION + """
window.startEssay=(referenceKey,points=1,prompt='Label the Parts of a Flower\\n\\nPetal | Pistil | Sepal | Stamen')=>{
    for(const key of Object.keys(item)) delete item[key];
    Object.assign(item,{type:'essay',title:'Flower',prompt,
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
window.reopenDrawing=renderDraft;
renderDraft();
</script></body></html>"""


def exercise(browser, width):
    page = browser.new_page(viewport={'width': width, 'height': 830}, has_touch=width < 500)
    page.set_default_timeout(5000)
    # Keep interception armed for the page lifetime. Re-subscribing between
    # Cancel and an immediate reopen races Firefox's file chooser hook.
    choices, requests, errors = [], [], []
    page.on('filechooser', lambda event: choices.append(event))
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
        assert len(choices) == 1 and choices.pop().element.evaluate('el=>el.type') == 'file'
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
    dialog.get_by_label('Image description for students').fill('Cell cutaway')
    apply.click()
    page.wait_for_function('!item.verified && !item.pin && item.diagram.alt==="Cell cutaway"')
    assert requests[-1] == data
    assert page.evaluate('item.diagram.params') == data['params']
    assert page.evaluate('!("figureAnswerReview" in item)')
    exercise_pins(page, width)
    exercise_label_fields(page, width)
    page.reload()
    exercise_drawing_changes(page)
    page.reload()
    page.evaluate("""()=>{
        delete item.worksheetImport;
        Object.assign(item,{number:'2',prompt:'How many walls are shown?'});
        reopenDrawing();
    }""")
    upload(data)
    dialog.get_by_text('File preview · not applied').wait_for()
    dialog.get_by_label('Image description for students').fill('Plant cell')
    apply.click()
    review=page.locator('[data-review-field="figureAnswers"]')
    expect(review).to_be_visible()
    assert page.evaluate('item.diagram.id==="studio-saved" && item.figureAnswerReview===true && item.number==="2"')
    assert page.evaluate('!item.pin')
    review.click()
    assert page.evaluate('!("figureAnswerReview" in item) && item.number==="2"')
    assert not choices
    assert not errors, errors
    page.close()


def exercise_drawing_changes(page):
    page.evaluate('window.deferIllustrationSave=true')
    # Switching modes can temporarily hide a teacher's length and caption.
    # Applying, then reopening the editor must preserve both.
    page.evaluate("""() => {
        item.diagram={id:'spring',alt:'Spring',params:{loaded_length:'15 cm',no_load_label:'Before'}};
        reopenDrawing();
    }""")
    edit = page.get_by_text('Edit figure parameters', exact=True)
    edit.click()
    length = page.get_by_label('Loaded length including units (before and after)', exact=True)
    caption = page.get_by_label('Caption under unloaded spring')
    positions = page.get_by_role('combobox', name='Positions', exact=True)
    length.fill('16 cm')
    caption.fill('No load')
    positions.select_option('One spring')
    expect(length).to_be_hidden()
    expect(caption).to_be_hidden()
    positions.select_option('Before and after')
    expect(length).to_have_value('16 cm')
    expect(caption).to_have_value('No load')
    assert page.evaluate("item.verified && item.diagram.params.loaded_length==='15 cm'")
    page.get_by_role('button', name='Apply figure changes').click()
    page.wait_for_function("item.diagram.id==='studio-saved' && !item.verified")
    page.evaluate('reopenDrawing()')
    edit.click()
    expect(length).to_have_value('16 cm')
    expect(caption).to_have_value('No load')

    # An illustration can finish uploading after the editor has been rebuilt
    # around the very same item. Do not overwrite the replacement editor.
    page.evaluate("""() => {
        item.diagram={id:'native-punnett',alt:'Punnett square'};
        item.verified=true;
        reopenDrawing();
    }""")
    edit = page.get_by_text('Edit illustration', exact=True)
    edit.click()
    label = page.get_by_label('Label 1', exact=True)
    label.fill('Old label')
    apply = page.get_by_role('button', name='Apply illustration changes')
    apply.click()
    page.wait_for_function("typeof window.finishUpload==='function'")
    page.evaluate('reopenDrawing()')
    edit.click()
    label.fill('New label')
    page.evaluate("finishUpload('studio-stale')")
    page.wait_for_function("window.runResult?.includes('not replaced')")
    assert page.evaluate("item.verified && item.diagram.id==='native-punnett' && !item.diagram.params")
    expect(label).to_have_value('New label')
    apply.click()
    page.wait_for_function("typeof window.finishUpload==='function'")
    page.evaluate("finishUpload('studio-saved')")
    page.wait_for_function("item.diagram.id==='studio-saved' && !item.verified")
    page.evaluate('reopenDrawing()')
    edit.click()
    expect(label).to_have_value('New label')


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
    if width < 500 and page.context.browser.browser_type.name=='chromium':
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
        # CDP touch injection is Chromium-only. Test pointer capture loss
        # with a real mouse drag on the other engines. Taps above use touch.
        if width < 500:
            interrupted_drag(page, second, dx, dy, (x,y))
            assert page.evaluate('item.verified && changes===0')
            assert second.evaluate('el=>el.style.left') == '55%'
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
    expect(preview.get_by_label('Answer for Upper left')).to_have_value('Petal')
    expect(preview.get_by_label('Points for Upper left')).to_have_value('0.25')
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

    def start(reference, prompt='Identify the parts in the diagram.', points=1):
        page.evaluate('args=>startEssay(...args)', [reference, points, prompt])

    pair = '1. Blade\n2. Petiole'
    for bad in ['1: Blade\n3: Petiole','1: Blade\n1: Petiole','1: Blade\nB: Petiole',
                'A: Blade\nC: Petiole','B: Blade\nC: Petiole','A: Blade\nA: Petiole',
                'A: Blade\n2: Petiole','A: Blade\nb: Petiole','01: Blade\n02: Petiole',
                'A: Blade\nBottom: Petiole','1: Blade\n2. Petiole','1: Blade\n\n2: Petiole',
                '1: A\n2: B','1: Blade or leaf\n2: Petiole','1. Blade and stem\n2. Midrib',
                '1. Blade makes food\n2. Petiole','1. A part with a very long explanation of its function\n2. Vein',
                '1.5 mm\n2.5 mm', 'A-helix\nB-sheet',
                '1: Blade (or lamina)\n2: Petiole','1: [blank]\n2: Stem','1. Blade\n2. Vein: transports water',
                '1. Blade\n2. Petiole\nRead the note below.',
                '\n'.join(f'{i}: Feature {i}' for i in range(1,28))]:
        start(bad)
        expect(create).to_have_count(0)
    for prompt in ['Explain your reasoning.','Identify the correct answer.','Which label is correct?',
                   'Choose an answer. Label the diagram.', 'Label the diagram and explain the functions.',
                   'Identify the structures A–B.', 'Identify the lettered parts of the diagram.',
                   'Identify the parts of speech.', 'Label 13 parts on the figure.', 'Label the diagram from 1 through 4.']:
        start(pair, prompt)
        expect(create).to_have_count(0)

    names = ['Cuticle','Epidermis','Palisade layer','Vascular bundle','Xylem','Phloem','Bundle sheath',
             'Spongy layer','Air space','Guard cell','Stoma','Lower epidermis','Midrib']
    reference = '\n'.join(f'{i}. {name}' for i,name in enumerate(names,1))
    start(reference,'Identify the numbered parts 1–13 on this leaf diagram.',5)
    original = page.evaluate('item')
    create.tap() if width<500 else create.click()
    expect(preview.locator('li')).to_have_count(13)
    point_status = preview.get_by_role('status').filter(has_text='points assigned.')
    expect(point_status).to_have_text('5.00 of 5.00 points assigned.')
    expect(preview.get_by_label('Points for 1',exact=True)).to_have_value('0.39')
    expect(preview.get_by_label('Points for 13',exact=True)).to_have_value('0.38')
    preview.get_by_label('Answer for 13',exact=True).fill('Midvein')
    preview.get_by_label('Points for 1',exact=True).fill('0.40')
    expect(apply).to_be_disabled()
    expect(point_status).to_have_text('5.01 of 5.00 points assigned.')
    preview.get_by_label('Points for 13',exact=True).fill('0.37')
    expect(apply).to_be_enabled()
    assert preview.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
    assert page.evaluate('item') == original and page.evaluate('changes')==0
    page.keyboard.press('Escape')
    expect(preview).to_have_count(0)
    assert page.evaluate('item') == original
    create.click()
    expect(preview.get_by_label('Answer for 13',exact=True)).to_have_value('Midrib')
    preview.get_by_label('Answer for 13',exact=True).fill(' ')
    expect(apply).to_be_disabled()
    preview.get_by_label('Answer for 13',exact=True).fill('Midvein or midrib')
    expect(apply).to_be_disabled()
    preview.get_by_label('Answer for 13',exact=True).fill('Midvein')
    for invalid in ['0','0.001','-1','']:
        preview.get_by_label('Points for 1',exact=True).fill(invalid)
        expect(apply).to_be_disabled()
    preview.get_by_label('Points for 1',exact=True).fill('0.40')
    preview.get_by_label('Points for 13',exact=True).fill('0.37')
    apply.tap() if width<500 else apply.press('Enter')
    item = page.evaluate('item')
    assert item['diagram']==original['diagram'] and item['prompt']==original['prompt']
    assert not item['approved'] and not item['verified'] and 'referenceKey' not in item
    assert [p['prompt'] for p in item['parts']]==[f'{i} ___' for i in range(1,14)]
    assert [p['blankanswer'] for p in item['parts']]==names[:-1]+['Midvein']
    assert [round(100*p['points']) for p in item['parts']]==[40]+[39]*5+[38]*6+[37]
    assert all(p['type']=='string' for p in item['parts']) and item['points']==5
    expect(page.locator('.studio-part-overview')).to_contain_text('5 of 5 points assigned.')
    expect(page.get_by_label('Correct text',exact=True)).to_have_count(13)
    add = page.get_by_role('button',name='Add part',exact=True)
    add.click()
    assert page.evaluate('item.parts.at(-1)')=={'type':'string','prompt':'___','blankanswer':'','points':1}
    part_type = page.locator('fieldset fieldset').first.get_by_role('combobox',name='Type',exact=True)
    expect(part_type.locator('option')).to_have_count(1)
    expect(part_type).to_have_value('string')
    expect(add).to_be_enabled()
    page.get_by_role('button',name='Remove figure',exact=True).click()
    expect(add).to_be_disabled()

    alphabet = '\n'.join(f'({chr(i)}) Structure {chr(i)}' for i in range(65,91))
    start(alphabet,'Label the lettered structures A–Z in the drawing.')
    create.click()
    expect(preview.locator('li')).to_have_count(26)
    expect(preview.get_by_label('Answer for Z')).to_have_value('Structure Z')
    apply.click()
    expect(add).to_be_disabled()
    expect(page.get_by_label('Correct text',exact=True)).to_have_count(26)
    assert page.evaluate('item.parts.reduce((n,p)=>n+Math.round(100*p.points),0)')==100
    assert page.evaluate('item.parts.at(-1).prompt')=='Z ___'
    expect(page.get_by_role('group',name='Go to a part').get_by_role('button',name='Z · Text')).to_be_visible()
    placement = page.get_by_role('combobox', name='Place answer')
    placement.select_option(label='Part 26 (Z)')
    expect(page.locator('.studio-pin-status')).to_contain_text('Place part 26 (Z) on the image.')
    page.get_by_role('button',name='Place at center').click()
    expect(page.get_by_role('button',name='Answer 26',exact=True)).to_have_text('26')
    expect(page.locator('.studio-pin-status')).to_contain_text('Part 26 (Z) selected')
    expect(page.get_by_role('button',name='Select unplaced part 1 (A)')).to_be_visible()
    page.get_by_label('Prompt with ___ for the blank',exact=True).last.fill('___')
    expect(placement.locator('option:checked')).to_have_text('Part 26')
    expect(page.locator('.studio-pin-status')).to_contain_text('Part 26 selected')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')


if __name__ == '__main__':
    with sync_playwright() as playwright:
        browser = getattr(playwright, os.environ.get('BROWSER','chromium')).launch()
        for width in (320, 360, 1180):
            exercise(browser, width)
            print(width, 'px Studio import, answer placement and diagram labels passed')
        browser.close()
