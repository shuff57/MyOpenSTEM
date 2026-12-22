"""Independent classroom checks for docs/worksheet-vector-checks.md.

python3 -B tests/stemstudio_vector_classroom.py --image <local NAS image> --width 320
The baseline was 252a5d753. The three pages are original and generated in
memory. This needs Pillow, Playwright and the disposable app and MySQL
images used by stemstudio_player.py. No installed site or model is used.
"""
import argparse
import base64
from copy import deepcopy
from io import BytesIO
import json
import math
import re
from unittest.mock import patch

from PIL import Image, ImageChops
from playwright.sync_api import Error as PlaywrightError, expect, sync_playwright

from stemstudio_player import classroom, container, login
import stemstudio_vector_pages as pages
from stemstudio_vector_pages import CROP, PREVIEW, pdf_page


# Drawing positions in the author's original, bottom-up PDF space. None of
# the expected positions, answer keys or rubrics come from Studio output.
CASES = {
    'V1': dict(
        question=dict(type='number', title='Right triangle area', number='3504', tolerance='0',
                      prompt='The perpendicular sides at B measure 73 mm and 96 mm. Find the area in square millimetres.'),
        alt='A right triangle with P above B and C to the right of B.',
        labels={'A': (88,277), 'B': (88,106), 'C': (312,106)}, change='P',
        edges=[(112,271,112,125), (112,125,304,125), (304,125,112,271)],
        # Points near both ends and the middle of each independent path.
        untouched=[(137,125),(285,125),(160,234.5),(256,161.5)],
        answer=str(73*96//2), wrong='7008'),
    'V2': dict(
        question=dict(type='string', title='Animal cell', blankanswer='nucleus',
                      prompt='In the simplified animal cell, label 2 points to the ___.'),
        alt='A rounded cell. Label 3 touches its boundary and label 2 points into a blue oval inside it.',
        labels={'1': (322,253), '2': (320,134)}, change='3',
        edges=[(280,200,318,250), (198,193,314,147)],
        # Four extrema, four exact cubic midpoints, and the second leader.
        untouched=[(110,200),(195,275),(280,196),(195,125),(133.75,255.125),(256.25,255.125),
                   (133.75,144.875),(256.25,144.875),(256,170),(227,181.5)],
        answer='nucleus', wrong='ribosome'),
    'Scatter': dict(
        question=dict(type='number', title='Mass readings', number='29300', tolerance='0',
                      prompt='Each point in the upper band represents 29.3 grams. Each in the lower band represents '
                             '13.8 grams. What is the mass of the red point in milligrams?'),
        alt='Two bands of readings. One red point is in the upper green band. The lower band is blue.',
        answer=str(293*100), wrong=str(138*100)),
}
PIN = dict(x=85, y=50, width=24)
COLOR = '#bd2354'
PRIVATE = re.compile(r'OUTSIDE-|Private teacher|pdfDrawing|vectorDrawing|"(?:paths|originalCrop|answerSeal|marks|markX|markY)"|#bd2354|#e72430|#651323', re.I)
KEY = re.compile(r'\b(?:3,?504|nucleus|29,?300)\b', re.I)


def point(x, y):
    return 4*x - CROP[0], 4*(400-y) - CROP[1]


def centers(band):
    # Each band has 40 samples per row. Vary the center offsets slightly.
    for i in range(1000):
        x = 95 + 6*(i%40) + .25*(i%5)
        y = (213 if band==0 else 109) + 3*(i//40) + .125*(i%3)
        yield x,y


def scatter_pdf():
    """Two independent color runs, each beyond the ordinary command budget."""
    content = ['1 J 1 j .375 w']
    for band,paint in enumerate(('.15 .55 .35 rg .08 .30 .20 RG', '.23 .41 .78 rg .10 .22 .46 RG')):
        content.append(paint)
        for x,y in centers(band):
            content.append(f'{x+1.125:.3f} {y:.3f} m')
            for dx,dy in ((1,0),(0,1),(-1,0),(0,-1)):
                content.append(f'{x+1.125*dx-.625*dy:.3f} {y+1.125*dy+.625*dx:.3f} '
                               f'{x-1.125*dy+.625*dx:.3f} {y+1.125*dx+.625*dy:.3f} '
                               f'{x-1.125*dy:.3f} {y+1.125*dx:.3f} c')
            content.append('h B')
    with patch.object(pages,'TRIANGLE','\n'.join(content).encode('ascii')+b'\n'):
        return pdf_page('V1')


def geometry(drawing, case):
    assert [drawing['width'], drawing['height']] == list(CROP[2:])
    assert 'OUTSIDE-' not in json.dumps(drawing)
    words = {obj['text']: obj for obj in drawing['labels']}
    assert len(words) == len(drawing['labels']) and words.keys() == case['labels'].keys()
    # Helvetica 18pt labels are about 10–13pt wide. Studio reports their
    # centres, whereas a PDF text origin is on the left end of the baseline.
    for text, (x,y) in case['labels'].items():
        tx, ty = point(x, y)
        word = words[text]
        assert 17 <= word['x']-tx <= 29 and 13 <= ty-word['y'] <= 27, text
    lines, curves = [], []
    for path in drawing['paths']:
        d = path['d']
        if [cmd[0] for cmd in d] == ['M','L']:
            assert path['stroke'] == '#000000' and abs(path['lineWidth']-10) < .5
            lines.append((*d[0][1:], *d[1][1:]))
        else:
            assert sum(cmd[0] == 'C' for cmd in d) == 4 and ['Z'] in d
            curves.append(path)
    assert len(lines) == len(case['edges'])
    for line, (x,y,u,v) in zip(lines, case['edges']):
        assert all(abs(a-b) < 1.5 for a,b in zip(line, (*point(x,y), *point(u,v)), strict=True)), line
    if case is CASES['V2']:
        assert len(curves) == 2 and curves[0]['fill'] == '#40a6d9' and curves[1]['stroke'] == '#000000'
    else:
        assert not curves


def pixels(node, size=CROP[2:]):
    """Read the actual image or canvas at native resolution, without controls or overlays."""
    data = node.evaluate("""async el => {
        if (el.tagName==='IMG') {
            await el.decode();
            const canvas=document.createElement('canvas');
            canvas.width=el.naturalWidth; canvas.height=el.naturalHeight;
            canvas.getContext('2d').drawImage(el,0,0);
            el=canvas;
        }
        return el.toDataURL('image/png').split(',')[1];
    }""")
    image = Image.open(BytesIO(base64.b64decode(data))).convert('RGB')
    assert image.size == size, image.size
    return image


def assert_ink(image, case, edited=False):
    def near(xy, expected):
        x, y = map(round, point(*xy))
        assert math.dist(image.getpixel((x,y)), expected) < 12, (xy, image.getpixel((x,y)), expected)
    x,y,u,v = case['edges'][0]
    for t in (.2,.5,.8):
        near((x+(u-x)*t,y+(v-y)*t), (189,35,84) if edited else (0,0,0))
    for pt in case['untouched']:
        near(pt, (0,0,0))
    if case is CASES['V2']:
        for pt in [(180,198),(216,201),(197,217),(197,170)]:
            near(pt, (64,166,217))
        for pt in [(120,258),(196,237),(243,208)]:
            near(pt, (255,255,255))
    for anchor in case['labels'].values():
        # Avoid treating a remembered label name in a select as visible ink.
        assert sum(glyph(image, anchor).histogram()[:128]) > 180, anchor


def glyph(image, anchor):
    x,y = point(*anchor)
    return image.crop((x-9,y-68,x+68,y+16)).convert('L')


def same_image(a, b):
    assert a.size == b.size and ImageChops.difference(a,b).getbbox() is None, 'Image pixels changed'


def paper_images(app, worksheet, images):
    # Print converts the live answer box to a numbered dot, at a fixed
    # paper resolution with a 36px margin on every side. Independently
    # resample the verified student PNGs with just GD, no app or renderer.
    resize = r"""
    foreach (json_decode(stream_get_contents(STDIN),true) as $png) {
        $im = imagecreatefromstring(base64_decode($png,true));
        $out = imagecreatetruecolor(1272,792);
        imagefill($out,0,0,0xffffff);
        imagecopyresampled($out,$im,36,36,0,0,1200,720,1600,960);
        ob_start();
        imagepng($out);
        echo base64_encode(ob_get_clean()),"\n";
    }
    """
    originals = []
    for image in images:
        buffer = BytesIO()
        image.save(buffer,format='PNG')
        originals.append(base64.b64encode(buffer.getvalue()).decode())
    plain = container('run','--pull=never','--network=none','--rm','-i','--entrypoint','php',
                      app,'-r',resize,data=json.dumps(originals)).stdout.splitlines()
    expected = []
    for item, result in zip(worksheet['questions'],plain,strict=True):
        key, = re.findall(r'#stem-worksheet-figure-([a-f0-9]{64})',item['html'])
        marked = Image.open(BytesIO(base64.b64decode(worksheet['figures'][key]['data']))).convert('RGB')
        source = Image.open(BytesIO(base64.b64decode(result))).convert('RGB')
        assert source.size == marked.size == (1272,792)
        # All three drawings stop well to the left of the 85% / 50% response.
        # Exact equality elsewhere checks every label, stroke and fill.
        delta = ImageChops.difference(source,marked)
        left,top,right,bottom = delta.getbbox()
        assert 1045 <= left < 1055 and 360 <= top < 370 and 1140 <= right <= 1150 and 421 < bottom <= 432
        assert marked.getpixel((1055,396)) == (0,0,0), 'Missing paper dot at the answer position'
        expected.append(marked)
    return expected


def button(scope, text):
    return scope.get_by_role('button', name=text, exact=True)


def action(page, name):
    return page.expect_response(lambda r: 'action='+name in r.url and r.request.method == 'POST')


class Teacher:
    def __init__(self, page, base, route, phone):
        self.page, self.phone = page, phone
        self.crop = page.locator('.studio-crop')
        self.editor = page.locator('.studio-vector-editor')
        self.canvas = self.editor.locator('.studio-vector-canvas')
        self.choice = self.editor.get_by_role('combobox', name='Drawing object', exact=True)
        self.label = self.editor.get_by_label('Label text', exact=True)
        self.color = self.editor.get_by_label('Stroke color', exact=True)
        self.check = self.editor.get_by_label('I checked the drawing and its labels')
        self.cards = page.locator('#studio-draft-questions > fieldset')
        self.saved = page.locator('#studio-sync')
        self.api = base + '/course/stemstudio-api.php?' + route + '&action='
        page.goto(base + '/course/stemstudio.php?' + route)
        questions = [dict(case['question'], points=1, worksheetImport=True, sourcePage=1,
                          sourceLabel='Private teacher worksheet '+name) for name,case in CASES.items()]
        save = page.request.post(self.api+'autosave', headers=self.headers(),
                                 data=dict(revision=0,draft=dict(title='Diagrams', questions=questions)))
        assert save.ok and save.json()['revision'] == 1
        self.reload()

    def headers(self):
        return {'X-STEM-STUDIO': self.page.locator('#stem-studio').get_attribute('data-token')}

    def reload(self):
        # Draft saving and the debounced live preview use separate requests.
        # Let the preview finish before navigating so WebKit does not abort
        # it in the middle of the next safety check.
        expect(self.page.locator('#studio-live')).not_to_contain_text('Updating…', timeout=15000)
        self.page.reload()
        expect(self.cards).to_have_count(len(CASES))
        expect(self.saved).to_have_text('Saved')

    def draft(self):
        expect(self.saved).to_have_text('Saved')
        loaded = self.page.request.get(self.api+'load', headers=self.headers())
        assert loaded.ok
        return loaded.json()['draft']

    def open_crop(self, card, name):
        button(card,'Crop from worksheet').click()
        with action(self.page,'cropPreview') as request:
            self.crop.locator('input[type=file]').set_input_files(
                dict(name=name+'.pdf', mimeType='application/pdf', buffer=scatter_pdf() if name=='Scatter' else pdf_page(name)))
        assert request.value.ok
        expect(self.crop.locator('.studio-crop-main')).to_be_visible()
        assert self.crop.locator('.studio-crop-stage canvas').evaluate('el=>[el.width,el.height]') == list(PREVIEW)
        for label,value in zip(('Left','Top','Width','Height'), CROP):
            self.crop.get_by_label(label+' (px)', exact=True).fill(str(value))
        self.crop.get_by_label('Image description for students').fill('Selected worksheet drawing')
        expect(button(self.crop,'Use crop')).to_be_enabled()

    def choose_line(self, case):
        # Start from the printed segment, independent of its index in the
        # object list. Type through the select to recover that same object.
        x,y,u,v = case['edges'][0]
        px,py = point((x+u)/2,(y+v)/2)
        w,h = self.canvas.evaluate('el=>[el.clientWidth,el.clientHeight]')
        position = dict(x=w*px/CROP[2], y=h*py/CROP[3])
        pick = self.canvas.tap if self.phone else self.canvas.click
        pick(position=position)
        expect(self.color).to_be_visible()
        selected = self.choice.input_value()
        index = self.choice.evaluate('el=>el.selectedIndex')
        assert self.choice.locator('option:checked').inner_text().startswith('Line ')
        self.choice.select_option(label='Label 1 · '+next(iter(case['labels'])))
        assert self.choice.input_value() != selected
        expect(self.label).to_have_value(next(iter(case['labels'])))
        self.label.fill(case['change'])
        self.choice.focus()
        self.choice.press('Home')
        for _ in range(index):
            self.choice.press('ArrowDown')
        expect(self.choice).to_have_value(selected)
        expect(self.color).to_have_value('#000000')
        self.color.fill(COLOR)
        button(self.editor,'Undo edit').click()
        expect(self.color).to_have_value('#000000')
        expect(self.choice).to_contain_text('Label 1 · '+case['change'])
        button(self.editor,'Redo edit').click()
        expect(self.color).to_have_value(COLOR)
        return selected

    def compare(self, source):
        button(self.editor,'Show original').click()
        expect(button(self.editor,'Show changes')).to_be_visible()
        same_image(source, pixels(self.canvas))
        button(self.editor,'Show changes').click()
        expect(button(self.editor,'Show original')).to_be_visible()

    def place(self, card):
        for key,name in [('x','Left'),('y','Top'),('width','Width')]:
            card.get_by_label(name+' (%)', exact=True).fill(str(PIN[key]))
        approval = card.get_by_label('I checked the source, response type and answer')
        if approval.is_visible():
            approval.check()
        return self.draft()

    def edit_marks(self, index, card, case, source, drawing):
        # Check the full geometry against the authoring coordinates and the
        # actual source crop, before using any reader data as an edit baseline.
        assert len(drawing['paths']) == 2 and not drawing['labels']
        assert self.choice.locator('option').count() == 3
        original = pixels(self.canvas)
        for band, path in enumerate(drawing['paths']):
            assert len(path['marks']) == 1000
            rgb = [(38,140,89),(59,105,199)][band]
            for center, mark in zip(centers(band),path['marks'],strict=True):
                pos = point(*center)
                assert len(mark) == 4 and math.dist(pos,mark[:2]) < .03
                for image in source, original:
                    assert math.dist(image.getpixel(pos),rgb) < 3

        expected = deepcopy(drawing)
        top, bottom = (path['marks'] for path in expected['paths'])
        changed = 456
        old = top[changed][:2]
        top[changed][0] += 11.25
        top[changed].extend(['#651323','#e72430'])
        number = self.editor.get_by_label('Point number', exact=True)
        x = self.editor.get_by_label('X position', exact=True)
        outline = self.editor.get_by_label('Point outline', exact=True)
        fill = self.editor.get_by_label('Point fill', exact=True)
        self.choice.select_option('path-0')
        number.fill(str(changed+1))
        x.fill(str(top[changed][0]))
        outline.fill(top[changed][4])
        fill.fill(top[changed][5])
        self.compare(source)
        self.editor.get_by_label('Image description for students').fill(case['alt'])

        def apply():
            expect(button(self.editor,'Apply drawing')).to_be_disabled()
            self.check.check()
            with action(self.page,'autosave') as save:
                button(self.editor,'Apply drawing').click()
            assert save.value.ok
            expect(self.editor).not_to_be_visible()
            item = self.draft()['document']['questions'][index]
            assert item['diagram']['pdfDrawing'] == expected
            assert item['diagram']['alt'] == case['alt'] and item['number'] == case['answer']
            assert item['points'] == 1 and not item['approved']
            return item

        first = apply()
        self.place(card)
        self.reload()
        button(card,'Edit PDF drawing').click()
        self.choice.select_option('path-0')
        number.fill(str(changed+1))
        expect(x).to_have_value(str(top[changed][0]))
        expect(fill).to_have_value(top[changed][5])
        expect(outline).to_have_value(top[changed][4])
        # A second edit must not flatten the first, shift the teacher's
        # answer pin or reset the link to the original crop.
        self.choice.select_option('path-1')
        number.fill('1000')
        erased = bottom.pop()[:2]
        button(self.editor,'Remove point').click()
        expect(number).to_have_value('999')
        button(self.editor,'Undo edit').click()
        expect(number).to_have_value('1000')
        button(self.editor,'Redo edit').click()
        expect(number).to_have_value('999')
        item = apply()
        assert item['pin'] == PIN and item['diagram']['id'] != first['diagram']['id']
        assert item['diagram']['originalCrop'] == first['diagram']['originalCrop']
        self.place(card)
        self.reload()
        saved = self.draft()['document']['questions'][index]
        assert saved['approved'] and saved['diagram'] == item['diagram']
        result = pixels(card.locator('.studio-board img'))
        updated = top[changed][:2]
        assert result.getpixel(tuple(map(round,updated))) == (231,36,48)
        for pos in old, erased:
            assert result.getpixel(tuple(map(round,pos))) == (255,255,255)
        # Outside the edited points, every pixel must remain unchanged.
        delta = ImageChops.difference(original,result)
        for pos in old, updated, erased:
            cx,cy = map(round,pos)
            delta.paste((0,0,0),(cx-7,cy-7,cx+7,cy+7))
        assert delta.getbbox() is None
        print('Scatter 2,000 points, edit, reopen, delete, history, pixels and reapproval passed', flush=True)
        return result

    def edit(self, index, name):
        case = CASES[name]
        card = self.cards.nth(index)
        self.open_crop(card, name)
        source = pixels(self.crop.get_by_label('Selected area'))
        with action(self.page,'pdfDrawing') as request:
            button(self.crop,'Edit PDF drawing').click()
        assert request.value.ok and 'no-store' in request.value.headers['cache-control']
        if name == 'Scatter':
            expect(self.canvas).to_be_visible()
            return self.edit_marks(index,card,case,source,request.value.json()['drawing'])
        assert_ink(source, case)
        geometry(request.value.json()['drawing'], case)
        if name == 'V1':
            self.first_response = request.value.body()
        expect(self.editor).to_have_accessible_name('Edit PDF drawing')
        expect(self.canvas).to_be_visible()
        assert self.editor.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        original = pixels(self.canvas)
        assert_ink(original, case)
        assert 'OUTSIDE-' not in self.choice.inner_text()
        line = self.choose_line(case)
        self.compare(source)
        self.editor.get_by_label('Image description for students').fill(case['alt'])
        expect(button(self.editor,'Apply drawing')).to_be_disabled()
        self.check.check()
        with action(self.page,'autosave'):
            button(self.editor,'Apply drawing').click()
        expect(self.editor).not_to_be_visible()
        expect(self.crop).not_to_be_visible()
        board = card.locator('.studio-board img')
        image = pixels(board)
        assert_ink(image, case, edited=True)
        for n,anchor in enumerate(case['labels'].values()):
            delta = ImageChops.difference(glyph(original, anchor), glyph(image, anchor))
            assert (sum(delta.histogram()[80:]) > 95 if n == 0 else delta.getbbox() is None), (name, n)
        before = self.place(card)
        item = before['document']['questions'][index]
        assert item['pin'] == PIN and item['diagram']['alt'] == case['alt']
        assert item.get('number',item.get('blankanswer')) == case['answer']
        assert item['diagram']['id'] != item['diagram']['originalCrop']['id']
        assert item['diagram']['pdfDrawing']['labels'][0]['text'] == case['change']
        assert 'OUTSIDE-' not in json.dumps(item)
        self.reload()
        same_image(pixels(board), image)
        button(card,'Edit PDF drawing').click()
        expect(self.canvas).to_be_visible()
        self.compare(source)
        self.choice.select_option(label='Label 1 · '+case['change'])
        expect(self.label).to_have_value(case['change'])
        self.label.fill('X')
        self.choice.select_option(value=line)
        expect(self.color).to_have_value(COLOR)
        self.color.fill('#123456')
        expect(self.color).to_have_value('#123456')
        button(self.editor,'Cancel').click()
        expect(self.editor).not_to_be_visible()
        same_image(pixels(board), image)
        assert self.draft() == before
        # Apply an ordinary static crop. It must clear old answer anchors,
        # then Undo must recover both data and the editable drawing itself.
        self.open_crop(card, name)
        with action(self.page,'autosave'):
            button(self.crop,'Use crop').click()
        replacement = self.draft()['document']['questions'][index]
        assert 'pin' not in replacement and replacement['diagram']['id'] != item['diagram']['id']
        expect(button(card,'Edit PDF drawing')).to_have_count(0)
        with action(self.page,'autosave'):
            self.page.locator('#studio-undo-draft').click()
        restored = self.draft()['document']['questions'][index]
        assert restored == item
        same_image(pixels(board), image)
        expect(button(card,'Edit PDF drawing')).to_be_visible()
        print(name, 'C1 E1 V3 I1 passed', flush=True)
        return image

    def safety(self, errors):
        """Real unsupported PDF operations, then controlled local failure injection."""
        card = self.cards.first
        self.reload()
        before = self.draft()
        board = card.locator('.studio-board img')
        original = pixels(board)
        trigger = button(self.crop,'Edit PDF drawing')
        pattern = '**/stemstudio-api.php?*action=pdfDrawing'

        def discard():
            expect(self.editor).not_to_be_visible()
            expect(button(self.crop,'Use crop')).to_be_enabled()
            button(self.crop,'Cancel').click()
            expect(self.crop).not_to_be_visible()
            assert self.draft() == before, 'An unsuccessful recovery changed the draft'
            same_image(original,pixels(board))

        def expected_error(response, status):
            assert response.status == status and response.json().get('error')
            assert errors == [(status,self.api.split('?')[0])], errors
            errors.clear()

        for name in ('scan','shading'):
            self.open_crop(card,name)
            with action(self.page,'pdfDrawing') as request:
                trigger.click()
            expected_error(request.value,422)
            expect(trigger).to_be_enabled()
            discard()

        def corrupt(route):
            # WebKit cannot replay intercepted multipart uploads with
            # route.fetch(). Use the real verified V1 response from this run.
            payload = json.loads(self.first_response)
            payload['drawing']['paths'][0]['d'][0][1] = 'invalid coordinate'
            route.fulfill(status=200,json=payload)

        def change_selection(route):
            # Keep a real, valid response pending while the teacher changes
            # one pixel field. The old response must never open the editor.
            self.crop.get_by_label('Width (px)').fill('1552')
            route.fulfill(status=200,content_type='application/json',body=self.first_response)

        for handler in (corrupt,change_selection):
            self.open_crop(card,'V1')
            self.page.route(pattern,handler,times=1)
            with action(self.page,'pdfDrawing') as request:
                trigger.click()
            assert request.value.ok
            expect(trigger).to_be_enabled()
            if handler is change_selection:
                expect(self.crop.get_by_label('Width (px)')).to_have_value('1552')
            else:
                assert 'invalid coordinate' in request.value.text()
            discard()

        self.open_crop(card,'V1')
        self.page.route(pattern,lambda route: route.fulfill(status=500,json={'error':'Synthetic render failure'}),times=1)
        with action(self.page,'pdfDrawing') as request:
            trigger.click()
        expected_error(request.value,500)
        expect(trigger).to_be_enabled()
        discard()

        # A saved reference image on its own is not a completed redraw.
        # Interrupt the second upload and check both cancellation levels.
        self.open_crop(card,'V1')
        trigger.click()
        self.choice.select_option(label='Label 1 · A')
        self.label.fill('T')
        self.editor.get_by_label('Image description for students').fill('Temporary drawing')
        self.check.check()
        writes = []

        def fail_second(route):
            writes.append(route.request.method)
            if len(writes) == 1:
                route.continue_()
            else:
                route.fulfill(status=503,json={'error':'Synthetic image storage failure'})

        self.page.route('**/stemstudio-api.php?*action=saveIllustration',fail_second,times=2)
        with self.page.expect_response(lambda r:'action=saveIllustration' in r.url and r.status==503) as request:
            button(self.editor,'Apply drawing').click()
        expected_error(request.value,503)
        assert writes == ['POST','POST']
        button(self.editor,'Cancel').click()
        discard()
        print('Scans, shading, invalid drawing, changed selection, renderer and second-upload failures held', flush=True)

    def publish_and_print(self, app, images):
        self.reload()
        with action(self.page,'check') as checked:
            self.page.locator('#studio-check').click()
        checks = checked.value.json()['checks']
        assert len(checks) == len(CASES) and all('error' not in c for c in checks), [c.get('error') for c in checks]
        with action(self.page,'publish') as published:
            self.page.locator('#studio-publish').click()
        stored = published.value.json()['saved']['document']
        assert len(set(stored['published'])) == len(CASES)
        loaded = self.page.request.get(self.api+'load', headers=self.headers())
        assert loaded.ok and loaded.json()['draft']['document']['questions'] == stored['questions']
        private = [q['diagram']['originalCrop']['id'] for q in stored['questions']]
        self.page.locator('[data-tab="worksheet"]').click()
        with action(self.page,'worksheetSource') as sheet:
            self.page.locator('#studio-load-sheet').click()
        worksheet = sheet.value.json()['worksheet']
        assert len(worksheet['questions']) == len(CASES)
        paper = paper_images(app,worksheet,images)
        self.page.locator('.studio-worksheet-exports summary').click()
        for output in ('print','key'):
            with self.page.expect_popup() as popup:
                self.page.locator('#studio-'+output).click()
            page = popup.value
            try:
                records = page.locator('.worksheet-question')
                expect(records).to_have_count(len(CASES))
                page.emulate_media(media='print')
                page.wait_for_load_state()
                for index,case in enumerate(CASES.values()):
                    item = records.nth(index)
                    picture = item.locator('img')
                    expect(picture).to_be_visible()
                    same_image(paper[index],pixels(picture, (1272,792)))
                    assert not PRIVATE.search(item.inner_html())
                    assert not any(key in item.inner_html() for key in private)
                    key = item.locator('.worksheet-answer')
                    if output == 'print':
                        expect(key).to_have_count(0)
                        assert not KEY.search(item.inner_text()), 'Student print reveals an answer'
                    else:
                        expect(key).to_be_visible()
                        assert case['answer'] in key.inner_text().lower().replace(',','')
            finally:
                page.close()
        print('V1 V2 O1 student and answer-key prints use the edited images, including scatter', flush=True)
        return private


def student_attempt(page, base, route, images, private):
    def clean(text):
        return not PRIVATE.search(text) and not any(key in text for key in private)

    page.goto(base+'/assess2/?'+route)
    with page.expect_response(lambda r:'startassess.php' in r.url) as response:
        page.get_by_role('button',name=re.compile(r'^Start')).first.click()
    assert response.value.ok and clean(response.value.text())
    assert not KEY.search(response.value.text()), 'Unsubmitted player response exposed answers'
    for index,(name,case) in enumerate(CASES.items()):
        if index:
            page.get_by_role('link',name=re.compile('Next question',re.I)).first.click()
        figure = page.locator('.studio-diagram:visible')
        field = figure.locator('.studio-answer-pin input:visible')
        expect(field).to_have_count(1)
        field.scroll_into_view_if_needed()
        img = figure.locator('img:visible')
        expect(img).to_have_attribute('alt',case['alt'])
        same_image(images[index],pixels(img))
        assert field.evaluate("""el=>{
            const pin=el.closest('.studio-answer-pin');
            const picture=pin.parentElement.querySelector('img').getBoundingClientRect();
            const box=el.getBoundingClientRect();
            return pin.style.left==='85%' && pin.style.top==='50%' && pin.style.width==='24%' &&
                box.left>=picture.left && box.right<=picture.right+1 &&
                box.top>=picture.top && box.bottom<=picture.bottom;
        }"""), 'Student field detached from edited picture'
        assert clean(figure.inner_html()) and not KEY.search(figure.inner_text())
        for answer,expected in ((case['wrong'],0),(case['answer'],1)):
            field.fill(answer)
            with page.expect_response(lambda r:'scorequestion.php' in r.url) as score:
                # V2 includes attempt information in the accessible name.
                page.get_by_role('button',name='Submit Question').click()
            assert score.value.ok and clean(score.value.text())
            if expected == 0:
                assert not KEY.search(score.value.text()), 'Unreleased answer revealed after first attempt'
            expect(page.locator('.scoreresult:visible').first).to_contain_text(
                re.compile(rf'Score on last try: \u2068?{expected}\u2069? of \u2068?1'))
        print(name,'C2 wrong 0/1 and correct 1/1 in original field, no teacher data',flush=True)


def exercise(browser, base, seed, width, app):
    errors = []
    phone = width <= 480
    route = 'cid={cid}&aid={aid}'.format(**seed)
    teacher, student = [login(browser,base,seed['users'][role],width,errors,touch=phone)
                        for role in ('teacher','student')]
    for page in (teacher,student):
        page.set_default_timeout(15000)
    studio = Teacher(teacher,base,route,phone)
    images = [studio.edit(index,name) for index,name in enumerate(CASES)]
    assert not errors, errors
    studio.safety(errors)
    private = studio.publish_and_print(app,images)
    student_attempt(student,base,route,images,private)
    teacher.goto(base+'/assess2/gbviewassess.php?'+route+'&uid='+str(seed['users']['student'][2]))
    for score in ('Score in Gradebook', 'Score on this attempt'):
        expect(teacher.locator('body')).to_contain_text(f'{score}: {len(CASES)}/{len(CASES)}')
    assert not errors, errors


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--image', required=True)
    parser.add_argument('--browser', choices=['chromium','firefox','webkit'], default='chromium')
    parser.add_argument('--width', type=int, default=1180)
    args = parser.parse_args()
    with classroom(args.image) as (base,seed), sync_playwright() as pw:
        browser = getattr(pw,args.browser).launch()
        try:
            exercise(browser,base,seed,args.width,args.image)
            print(args.browser,args.width,'V1 20/20 V2 20/20, safety checks passed, compact plot and gradebook 3/3')
        finally:
            browser.close()


if __name__ == '__main__':
    try:
        main()
    except PlaywrightError as error:
        # Playwright's connection errors include local session headers in
        # the call log. Report the failure without publishing those headers.
        raise RuntimeError(str(error).split('Call log:', 1)[0].strip()) from None
