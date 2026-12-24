"""Check saved PDF object proposals with Studio's real editor, review and Undo.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_vector_proposals.py
Requires Poppler, GD, Pillow and Playwright. Only synthetic PDFs are used.
The teacher API and saved picture store run entirely in memory.
"""
from base64 import b64decode, b64encode
from copy import deepcopy
from hashlib import sha256
from io import BytesIO
import json
import os
import re
import zlib
from subprocess import check_output
from urllib.parse import parse_qs, urlsplit

from PIL import Image, ImageChops
from playwright.sync_api import expect, sync_playwright

from stemstudio_plot_copy import ROOT, load_questions
from stemstudio_vector_classroom import button, pixels, same_image
from stemstudio_vector_pages import pdf_page
from stemstudio_vector_safety import input_value


# Recreate a saved pre-proposal crop at the actual inventory page scale.
# Use the production preparation pass on that draft before seeding any
# later teacher review state. No image comes from the JS renderer under test.
EXTRACT = r"""
require 'includes/stemstudiostructured.php';
require 'includes/stemstudiovector.php';
require_once 'includes/worksheetresponseplan.php';
$out=[];
foreach (json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR) as [$pdf,$item]) {
    $file=tmpfile();
    fwrite($file,base64_decode($pdf,true));
    fflush($file);
    $path=stream_get_meta_data($file)['uri'];
    $raster=stemStudioPdfProcess(['/usr/bin/pdftoppm','-f','1','-l','1','-scale-to','1800',
        '-png','-singlefile',$path],13000000);
    $scan=tmpfile();
    fwrite($scan,$raster);
    fflush($scan);
    $box=[100,200,900,800];
    $crop=stemStudioTaskCrop(imagecreatefromstring($raster),$box);
    $piece=imagecreatefromstring($crop);
    imagesavealpha($piece,true);
    ob_start();
    imagepng($piece);
    $png=ob_get_clean();
    $item['diagram']['id']='studio-'.hash('sha256',$png);
    $item['sourceCheck']=['version'=>1,'pageHash'=>hash('sha256',$raster)];
    $item['responseLayout']=['owner'=>0,'figureBox'=>$box,
        'fields'=>array_fill(0,count($item['parts']??[$item]),['kind'=>isset($item['parts'])?'label':'value','box'=>[]])];
    $draft=['questions'=>[$item]];
    stemStudioPreparePdfDrawings($draft,$path,[1=>stream_get_meta_data($scan)['uri']]);
    $after=$draft['questions'][0];
    $objects=$after['diagram']['pdfObjects']??null;
    unset($after['diagram']['pdfObjects']);
    if (!$objects || $after!==$item) throw new RuntimeException('Expected only a private proposal on the same crop');
    $out[]=[base64_encode($png),$item,$objects];
    fclose($file);
    fclose($scan);
}
echo json_encode($out,JSON_THROW_ON_ERROR);
"""


def fixture():
    base = dict(worksheetImport=True, sourceLabel='Observations', sourcePage=1,
                referenceKey='Private teacher notes')
    triangle = dict(base, type='number', title='Area', points=2, number='3504', tolerance='0',
                    prompt='The perpendicular sides are 73 and 96 mm. Find the area in square mm.',
                    diagram={'alt':'A right triangle with A above B and C to its right.'},
                    pin={'x':85, 'y':49, 'width':20})
    cell = dict(base, type='multipart', title='Animal cell', points=3,
                prompt='Name the two cell structures indicated in the diagram.',
                diagram={'alt':'An animal cell with a blue oval and two numbered leaders.'},
                parts=[dict(type='string', prompt=f'Label {j}', blankanswer=text, points=j,
                            pin={'x':85, 'y':y, 'width':24})
                       for j, (text, y) in enumerate([('cell membrane', 26), ('nucleus', 74)], 1)])
    pdfs = [(b64encode(pdf_page(name)).decode(), item) for name, item in [('V1', triangle), ('V2', cell)]]
    data = check_output([os.environ.get('PHP_BIN', 'php'), '-r', EXTRACT],
                        input=json.dumps(pdfs).encode(), cwd=ROOT)
    assets, questions = {}, []
    for i, (encoded, item, drawing) in enumerate(json.loads(data)):
        png = b64decode(encoded, validate=True)
        key = 'studio-' + sha256(png).hexdigest()
        assert key == item['diagram']['id']
        assets['/assessment/qimages/' + key + '.png'] = png
        assert Image.open(BytesIO(png)).size == (1440, 864)
        assert [x['text'] for x in drawing['labels']] == (['A', 'B', 'C'], ['1', '2'])[i]
        assert (drawing['width'], drawing['height']) == (1440, 864)
        if not i:
            # The first proposal is opened after a teacher reviewed the
            # question. Leave the second just as it arrived from inventory.
            item.update(answerSeal='c'*64, verified=True, answerVerified=True, approved=True,
                        verification='Checked against source', answerCheck={'status':'correct'})
            # A saved sibling still uses the same image without an editor.
            sibling = dict(deepcopy(item), title='Other use', prompt='How many sides?', number='3')
        item['diagram']['pdfObjects'] = drawing
        questions.append(item)
    return [*questions, sibling], assets


def negatives(question):
    original = question['diagram']['pdfObjects']
    malformed, dimensions, missing, extra, hidden, covered = [deepcopy(original) for _ in range(6)]
    malformed['paths'][0]['lineWidth'] = 'invalid'
    dimensions['width'] += 1
    missing['paths'].pop()
    extra['paths'].append(dict(extra['paths'][0], d=[['M', 50, 365], ['L', 1340, 365]], lineWidth=25))
    hidden['labels'].append(dict(hidden['labels'][0], text='Ghost', x=1130, y=140, color='#ffffff'))
    covered['labels'].append(deepcopy(covered['labels'][0]))
    # The printed locations and most of the ink can still match after
    # swapping small letters or dropping a label in a dense drawing.
    swapped, omitted, unbound = [deepcopy(original) for _ in range(3)]
    a, b = swapped['labels'][:2]
    a['text'], b['text'] = b['text'], a['text']
    omitted['labels'].pop()
    del unbound['cropCheck']
    for title, data in (('Swapped',swapped), ('Omitted',omitted), ('Missing crop check',unbound)):
        yield dict(deepcopy(question), title=title, diagram=dict(question['diagram'], pdfObjects=data))
    for title, data in zip(('Corrupt', 'Wrong size', 'Missing ink', 'Extra ink', 'Invisible', 'Covered'),
                           (malformed, dimensions, missing, extra, hidden, covered), strict=True):
        refresh_check(question['diagram']['id'], data)
        yield dict(deepcopy(question), title=title, diagram=dict(question['diagram'], pdfObjects=data))


def refresh_check(image_id, data):
    # Exercise the separate geometry and visibility checks with an
    # internally consistent transcription, independent of the PHP writer.
    labels = [[v['text'], round(v['x']*100), round(v['y']*100)] for v in data['labels']]
    raw = json.dumps([image_id, len(data['paths']), labels], ensure_ascii=False, separators=(',', ':'))
    data['cropCheck'] = f'{zlib.crc32(raw.encode()):08x}'


def moved_label(item):
    # A single letter makes up well under 10% of the ink in both diagrams.
    # Global pixel agreement is insufficient to detect its displacement.
    copy = deepcopy(item)
    copy['title'] = 'Displaced label on ' + item['title']
    copy['diagram']['pdfObjects']['labels'][0].update(x=1150, y=450)
    refresh_check(copy['diagram']['id'], copy['diagram']['pdfObjects'])
    return copy


def original(item, assets):
    path = '/assessment/qimages/' + item['diagram']['id'] + '.png'
    return Image.open(BytesIO(assets[path])).convert('RGB')


def show_board(card, source, assets):
    image = card.locator('.studio-board img')
    expect(image).to_be_visible()
    expect(image).to_have_attribute('alt', source['diagram']['alt'])
    same_image(original(source, assets), pixels(image, (1440, 864)))
    for index, part in enumerate(source.get('parts', [source]), 1):
        marker = button(card, f'Answer {index}')
        expect(marker).to_be_visible()
        position = marker.evaluate('el=>[el.style.left,el.style.top]')
        assert position == [str(part['pin'][axis])+'%' for axis in ('x','y')]


def original_overlay(dialog, source):
    button(dialog, 'Show original').click()
    same_image(source, pixels(dialog.locator('.studio-vector-canvas'), source.size))
    button(dialog, 'Show changes').click()


def save_pictures(page, assets, uploads):
    # WebKit's inspector may omit the file bytes from multipart requests.
    # Observe the actual File supplied to fetch, leaving fetch itself intact.
    page.evaluate("""() => {
        const send = window.fetch;
        window.fetch = function(url, init) {
            if (String(url).includes('action=saveIllustration')) {
                window.uploadedPicture = init.body.get('file');
            }
            return send.apply(this, arguments);
        };
    }""")

    def receive(route):
        assert route.request.method == 'POST'
        assert route.request.headers['content-type'].startswith('multipart/form-data')
        data = page.evaluate("""async () => {
            const file=window.uploadedPicture;
            if (file.type!=='image/png' || file.name!=='drawing.png') throw Error('Expected edited PNG');
            const reader=new FileReader();
            return new Promise((resolve,reject)=>{
                reader.onload=()=>resolve(reader.result.split(',')[1]);
                reader.onerror=()=>reject(reader.error);
                reader.readAsDataURL(file);
            });
        }""")
        png = b64decode(data, validate=True)
        assert png.startswith(b'\x89PNG\r\n\x1a\n')
        key = 'studio-' + sha256(png).hexdigest()
        uploads.append(key)
        assets['/assessment/qimages/' + key + '.png'] = png
        route.fulfill(json={'id':key})

    page.route('**/*action=saveIllustration', receive)


def check_fallback(page, card, item, assets):
    show_board(card, item, assets)
    expect(button(card, 'Replace figure')).to_be_enabled()
    button(card, 'Edit image').click()
    markup = page.locator('.studio-markup')
    expect(markup).to_be_visible()
    button(markup, 'Cancel').click()
    button(card, 'Crop from worksheet').click()
    crop = page.get_by_role('dialog', name='Crop from worksheet')
    expect(crop.locator('input[type=file]')).to_be_enabled()
    button(crop, 'Cancel').click()


def attach_other_pdf(page, card):
    # Compare can link another file to this slot. An automatic proposal must
    # still open from its own immutable bitmap, even with that file available.
    page.locator('#studio-compare').click()
    card.locator('[data-review-field=prompt]').first.focus()
    page.locator('#studio-compare-file').set_input_files(
        dict(name='other.pdf', mimeType='application/pdf', buffer=pdf_page('scan')))
    expect(page.locator('#studio-original a[download="other.pdf"]')).to_be_visible()
    page.locator('#studio-close-compare').click()
    # An optional object proposal must not read the linked file in the
    # background, even if the implementation were to bypass the PDF API.
    page.evaluate("""()=>{
        window.privateReads=[];
        for (const [proto,methods] of [
            [Blob.prototype,['arrayBuffer','slice','stream','text','bytes']],
            [FileReader.prototype,['readAsArrayBuffer','readAsBinaryString','readAsDataURL','readAsText']]
        ]) for (const key of methods) {
            const original=proto[key];
            if (original) proto[key]=function(...args){
                const file=proto===Blob.prototype?this:args[0];
                if (file?.name==='other.pdf') window.privateReads.push(key);
                return original.apply(this,args);
            };
        }
    }""")


def review_edit(page, card, item, index, assets, saves, uploads):
    trigger = card.locator('[data-vector-edit]')
    dialog = page.get_by_role('dialog', name='Edit PDF drawing')
    pick = dialog.get_by_label('Drawing object')
    check = dialog.get_by_label('I checked the drawing and its labels')
    apply = button(dialog, 'Apply drawing')
    source = original(item, assets)
    drawing = item['diagram']['pdfObjects']
    before = len(saves), len(uploads)
    show_board(card, item, assets)
    expect(trigger).to_have_accessible_name('Check PDF drawing')
    trigger.click()
    expect(dialog).to_be_visible()
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    expect(dialog).to_contain_text('keeps the answer boxes')
    expect(dialog).to_contain_text('stays in the question until you apply')
    expect(apply).to_be_disabled()
    expect(pick.locator('option')).to_have_count(1+len(drawing['labels'])+len(drawing['paths']))
    for label in drawing['labels']:
        expect(pick).to_contain_text('· '+label['text'])
    original_overlay(dialog, source)
    pick.select_option(value='label-0')
    dialog.get_by_label('Label text').fill('Z')
    button(dialog, 'Cancel').click()
    expect(dialog).not_to_be_visible()
    show_board(card, item, assets)
    assert (len(saves), len(uploads)) == before

    trigger.click()
    pick.select_option(value='label-0')
    expect(dialog.get_by_label('Label text')).to_have_value(drawing['labels'][0]['text'])
    expected = deepcopy(drawing)
    del expected['cropCheck']
    if not index:
        dialog.get_by_label('Label text').fill('P')
        expected['labels'][0]['text'] = 'P'
    path = 0 if not index else 2
    pick.select_option(value=f'path-{path}')
    check.check()
    dialog.get_by_label('Stroke color').fill('#bd2354')
    expect(check).not_to_be_checked()
    expected['paths'][path]['stroke'] = '#bd2354'
    if not index:
        # The accepted edit is deliberately different enough to fail the
        # *proposal* comparison if that guard is accidentally run on reopen.
        dialog.get_by_label('Stroke width').fill('32')
        expected['paths'][path]['lineWidth'] = 32
    alt = ('A triangle with P above B and C to the right.', 'Two numbered leaders with a highlighted boundary.')[index]
    dialog.get_by_label('Image description for students').fill(alt)
    expect(apply).to_be_disabled()
    check.check()
    with page.expect_response('**/*action=autosave'):
        apply.click()
    expect(dialog).not_to_be_visible()
    expect(trigger).to_be_focused()
    expect(trigger).to_have_accessible_name('Edit PDF drawing')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert (len(saves), len(uploads)) == (before[0]+1, before[1]+1)
    changed = saves[-1][index]
    diagram = changed['diagram']
    assert diagram['id'] == uploads[-1] and diagram['id'] != item['diagram']['id']
    assert diagram['alt'] == alt and 'pdfObjects' not in diagram and diagram['pdfDrawing'] == expected
    assert diagram['originalCrop'] == {k:item['diagram'][k] for k in ('id','alt')}
    for field in ('verified','answerVerified','approved','answerCheck','sourceCheck','verification','answerSeal'):
        assert not changed.get(field), field
    for field in ('prompt','type','points','number','tolerance','parts','pin',
                  'referenceKey','sourcePage','sourceLabel','responseLayout'):
        assert changed.get(field) == item.get(field), field
    approval = card.get_by_label('I checked the source, response type and answer')
    expect(approval).to_be_visible()
    expect(approval).not_to_be_checked()
    show_board(card, changed, assets)
    saved = original(changed, assets)
    position = ((223, 435), (896, 342))[index]
    assert saved.getpixel(position) == (189, 35, 84), position
    if not index:
        assert ImageChops.difference(saved, source).crop((125, 85, 208, 165)).getbbox()
    return changed


def stale_save(page, card, source, saved_id, saves):
    pending = []

    def hold(route):
        pending.append(route)
        page.evaluate('window.savingPicture=true')

    page.route('**/*action=saveIllustration', hold, times=1)
    card.locator('[data-vector-edit]').click()
    editor = page.get_by_role('dialog', name='Edit PDF drawing')
    editor.get_by_label('Drawing object').select_option(value='label-0')
    editor.get_by_label('Label text').fill('P')
    editor.get_by_label('I checked the drawing and its labels').check()
    button(editor, 'Apply drawing').click()
    page.wait_for_function('window.savingPicture')
    # A newer question edit arrives while the network is saving the PNG.
    revised = 'Use centimetres for the lengths and find the area in square centimetres.'
    with page.expect_response('**/*action=autosave'):
        input_value(card.get_by_label('Prompt', exact=True), revised)
    pending.pop().fulfill(json={'id':saved_id})
    expect(editor.get_by_role('alert')).to_contain_text('question changed')
    button(editor, 'Cancel').click()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]['prompt'] == revised
    for key in ('diagram', 'pin', 'number', 'sourceLabel', 'sourcePage'):
        assert saves[-1][0][key] == source[key]
    expect(card.locator('[data-vector-edit]')).to_have_accessible_name('Check PDF drawing')


def review_row(page, index, committed=False):
    row = page.locator('.worksheet-review-list > details').nth(index)
    summary = row.locator(':scope > summary')
    if committed:
        expect(summary).to_contain_text('Editable drawing')
    else:
        expect(summary).not_to_contain_text('Editable drawing')
        expect(summary).to_contain_text('Check PDF drawing')
    return row


def exercise(browser, width, rows, source_assets):
    questions = deepcopy(rows)
    questions.extend(negatives(questions[0]))
    questions.extend(moved_label(row) for row in rows[:2])
    previous = deepcopy(questions)
    assets, uploads, actions = dict(source_assets), [], []
    page, saves, errors = load_questions(browser, width, questions, assets=assets)
    page.set_default_timeout(15000)
    def observe(request):
        url = urlsplit(request.url)
        if url.scheme in ('http','https'):
            assert url.hostname == 'studio.test'
            for action in parse_qs(url.query).get('action', []):
                actions.append(action)
                if action!='saveIllustration':
                    assert 'multipart' not in request.headers.get('content-type','')
                    assert b'other.pdf' not in (request.post_data_buffer or b'')
    page.on('request', observe)
    page.route('blob:https://studio.test/**', lambda route: route.abort())
    save_pictures(page, assets, uploads)
    cards = page.locator('#studio-draft-questions > fieldset')
    dialog = page.get_by_role('dialog', name='Edit PDF drawing')
    expect(cards).to_have_count(len(questions))
    expect(cards.nth(2).locator('[data-vector-edit]')).to_have_count(0)
    for i in range(2, len(questions)):
        item = questions[i]
        card = cards.nth(i)
        trigger = card.locator('[data-vector-edit]')
        if i > 2 and trigger.count():
            trigger.click()
            expect(trigger).to_be_enabled()
            expect(dialog).not_to_be_visible()
            expect(page.locator('#studio-message')).to_contain_text(re.compile(
                'match|changed|unsupported|visible|covered|invalid|size|width', re.I))
        else:
            assert item['title'] in ('Other use','Corrupt'), item['title']
            summary = page.locator('.worksheet-review-list > details').nth(i).locator(':scope > summary')
            expect(summary).to_contain_text('Static image')
        check_fallback(page, card, item, assets)
    assert not uploads and not saves and not errors, errors
    panel = page.locator('#studio-worksheet-review')
    row = review_row(page, 0)
    for details in (panel, row):
        if not details.evaluate('el=>el.open'):
            details.locator(':scope > summary').press('Enter')
    row.get_by_role('button', name=re.compile('Check PDF drawing')).press('Enter')
    expect(cards.first.locator('[data-vector-edit]')).to_be_focused()
    attach_other_pdf(page, cards.first)
    for index in (0, 1):
        card = cards.nth(index)
        edited = review_edit(page, card, previous[index], index, assets, saves, uploads)
        changed = deepcopy(previous)
        changed[index] = edited
        assert saves[-1] == changed
        review_row(page, index, committed=True)
        for control, expected in (('undo', previous), ('redo', changed)):
            with page.expect_response('**/*action=autosave'):
                page.locator('#studio-'+control+'-draft').click()
            expect(page.locator('#studio-sync')).to_have_text('Saved')
            assert saves[-1] == expected
            show_board(card, expected[index], assets)
            expect(card.locator('[data-vector-edit]')).to_have_accessible_name(
                'Check PDF drawing' if control=='undo' else 'Edit PDF drawing')
            review_row(page, index, committed=control=='redo')
        previous = changed
    assert page.evaluate('window.privateReads') == []
    # The teacher's chosen comparison file still belongs to this one card.
    page.locator('#studio-compare').click()
    cards.first.locator('[data-review-field=prompt]').first.focus()
    expect(page.locator('#studio-original a[download="other.pdf"]')).to_be_visible()
    cards.nth(2).locator('[data-review-field=prompt]').first.focus()
    expect(page.locator('#studio-original a[download="other.pdf"]')).to_have_count(0)
    page.locator('#studio-close-compare').click()
    # A new page gets only the saved draft and PNGs, never the original PDF.
    questions[:] = deepcopy(previous)
    page.reload()
    expect(cards).to_have_count(len(questions))
    for i in (0, 1):
        card = cards.nth(i)
        show_board(card, previous[i], assets)
        card.locator('[data-vector-edit]').click()
        expect(dialog).to_be_visible()
        original_overlay(dialog, original(rows[i], assets))
        button(dialog, 'Cancel').click()
    assert len(uploads) == 2 and len(saves) == 6
    questions[:] = deepcopy(rows)
    page.reload()
    expect(cards).to_have_count(len(rows))
    stale_save(page, cards.first, rows[0], uploads[0], saves)
    assert len(saves) == 7
    # Focusing an imported item triggers Studio's ordinary student preview.
    assert set(actions)-{'previewItem','acceptance'} == {'load', 'autosave', 'saveIllustration'}, actions
    assert not errors, errors
    page.close()
    print(width, 'px original proposals, safety, fallback, pins, review, Undo, Redo, stale save and reopen passed')


if __name__ == '__main__':
    examples, pictures = fixture()
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        try:
            for size in (320, 1180):
                exercise(browser, size, examples, pictures)
        finally:
            browser.close()
