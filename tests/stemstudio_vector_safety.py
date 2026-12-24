"""Offline Studio drawing safety with the real editor, autosave and review panel.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_vector_safety.py
The PDF reader and image store are in-memory doubles. No server or model runs.
"""
import base64
import json
import math
import os
from pathlib import Path
import re
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html


W, H = 288, 148
SOURCE = 'studio-' + 'a'*64
ORIGINAL = 'studio-' + 'b'*64
EDITED = 'studio-' + 'c'*64
REVISED = 'studio-' + 'd'*64
LIMIT = 2_500_000
LINE = dict(fill=None, stroke='#003157', lineWidth=3, cap='round', join='round', rule='nonzero')
LABEL = dict(text='Rise', x=92, y=31, color='#122131', width=63, height=21)
# Fine sampling makes one drawing large enough to distinguish a single edit
# from a shared edit at the same initial document size.
TRACE = [['L', 16+i/4, round(100 + 18*math.sin(i/50), 2)] for i in range(1, 1025)]
DRAWING = dict(version=1, width=W, height=H,
               paths=[dict(LINE, d=[['M',16,100], *TRACE]), dict(LINE, d=[['M',12,135],['L',276,135]])],
               labels=[LABEL, dict(LABEL, x=203, text='Fall')])
CROP = dict(id=SOURCE, alt='Recorded signal')
PAIR = [dict(type='number', prompt=f'Read the value at marker {n}.', title=f'Trace {n}',
             worksheetImport=True, approved=True, sourceLabel=f'Observation {n}', sourcePage=1,
             number=str(n+2), points=1, diagram=CROP, pin={'x':20*n, 'y':60}) for n in (1,2)]


def size(data, escaped=True):
    # PHP escapes Unicode when persisting, even when the upload used UTF-8.
    text = json.dumps(data, ensure_ascii=escaped, separators=(',', ':'))
    return len((text.replace('/', '\\/') if escaped else text).encode())


def earlier_questions():
    """Bounded saved vector figures and multilingual tasks, leaving room for just one more."""
    rows = []
    curve = ['C', 12.1112, 93.3344, 251.7788, 131.2244, 174.1112, 105.6677]
    # Simulate several previously edited pages without invalid, oversize fields.
    budget = LIMIT - size(PAIR) - int(1.5*size(DRAWING))
    while budget > 15_000:
        segments = [['M',16,100]]
        drawing = dict(DRAWING, paths=[dict(LINE, d=segments)])
        image = dict(id=EDITED, alt='Earlier recording', originalCrop=CROP, pdfDrawing=drawing)
        q = dict(type='number', title='Prior reading', diagram=image, number='1', points=1,
                 prompt='温度の変化・速度・Δv 🌡️ ' * 112)
        segments.extend([curve]*min(2999, (budget-size(q))//(size(curve)+1)))
        budget -= size(q)+1
        rows.append(q)
    return rows


def button(scope, name):
    return scope.get_by_role('button', name=name, exact=True)


class Studio:
    def __init__(self, browser, html, large=False):
        page = self.page = browser.new_page(viewport={'width':1120 if large else 360, 'height':880},
                                           has_touch=not large, service_workers='block')
        page.set_default_timeout(15000)
        self.html = html
        self.prior = earlier_questions() if large else []
        self.saves, self.errors, self.uploads = [], [], []
        self.delay = self.pending = None
        self.png = (ROOT/'img/studio/coordinate-grid.png').read_bytes()
        page.on('pageerror', lambda exc: self.errors.append(str(exc)))
        page.route('**/*', self.respond)
        page.goto('https://studio.test/course/stemstudio.php')
        self.cards = page.locator('#studio-draft-questions > fieldset')
        self.first = self.cards.nth(len(self.prior))
        self.crop = page.get_by_role('dialog', name='Crop from worksheet')
        self.editor = page.get_by_role('dialog', name='Edit PDF drawing')
        self.pick = self.editor.get_by_label('Drawing object')
        self.check = self.editor.get_by_label('I checked the drawing and its labels')
        self.apply = button(self.editor, 'Apply drawing')
        self.share = self.crop.get_by_role('checkbox', name='Replace this image in all 2')
        # Render a synthetic crop in the same engine to avoid font and platform drift.
        self.png = base64.b64decode(page.evaluate("""async drawing=>{
            const {drawVector}=await import('/javascript/stemstudio-vector-drawing.js');
            const canvas=document.createElement('canvas');
            drawVector(canvas,drawing);
            return canvas.toDataURL().split(',')[1];
        }""", DRAWING))
        page.locator('#studio-upload').click()
        form = page.locator('#studio-worksheet-source')
        form.locator('input[type=file]').set_input_files(
            {'name':'observations.pdf','mimeType':'application/pdf','buffer':b'%PDF-1.4\n%%EOF'})
        form.locator('button[type=submit]').click()
        expect(self.cards).to_have_count(len(self.prior)+2)
        page.locator('#studio-close-compare').click()
        # An import arrives unapproved. The teacher approves both cards.
        for i in (len(self.prior), len(self.prior)+1):
            self.cards.nth(i).locator('[data-approval]').check()
        assert self.saved()['questions'][-2:] == PAIR

    def respond(self, route):
        req = route.request
        url = urlsplit(req.url)
        # WebKit routes the local PDF comparison frame through Playwright.
        if url.scheme == 'blob' and url.path.startswith('https://studio.test/'):
            return route.abort()
        if url.hostname != 'studio.test':
            self.errors.append('Unexpected host')
            return route.abort()
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=self.html)
        if url.path.startswith('/assessment/qimages/'):
            assert Path(url.path).stem in (SOURCE, ORIGINAL, EDITED, REVISED)
            return route.fulfill(content_type='image/png', body=self.png)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                draft = self.saves[-1] if self.saves else dict(title='Signals', questions=self.prior)
                return route.fulfill(json={'draft':{'document':draft, 'revision':len(self.saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[], 'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            if action == 'convertWorksheet':
                return route.fulfill(json={'draft':{'title':'Signals','sourceLabel':'Signals','questions':PAIR},
                                          'usage':{'calls':0,'total':0,'latest':0}})
            if action == 'importCost':
                return route.fulfill(json={'usage':{'calls':0,'total':0,'latest':0}})
            if action == 'cropPreview':
                return route.fulfill(json={'pages':1,'png':base64.b64encode(self.png).decode()})
            if action == 'previewItem':
                return route.fulfill(json={'check':{'points':1,'seeds':[1],'html':'Preview'}})
            if action in ('autosave','saveDraft'):
                payload = req.post_data_json
                assert payload['revision'] == len(self.saves)
                self.saves.append(payload['draft'])
                if action == 'saveDraft':
                    return route.fulfill(json={'saved':{'revision':len(self.saves),'document':self.saves[-1]},'checks':[]})
                return route.fulfill(json={'revision':len(self.saves)})
            if action in ('pdfDrawing','saveIllustration'):
                if action == 'saveIllustration':
                    assert req.headers['content-type'].startswith('multipart/form-data')
                    self.uploads.append(action)
                if self.delay == (action, len(self.uploads)):
                    self.pending = route
                    self.page.evaluate('n=>window.pausedReply=n', len(self.uploads))
                    return
                if action == 'pdfDrawing':
                    return route.fulfill(json={'drawing':DRAWING})
                image = {1:ORIGINAL, 2:EDITED}.get(len(self.uploads), REVISED)
                return route.fulfill(json={'id':image})
            self.errors.append(action)
            return route.abort()
        asset = (ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file() and asset.suffix in {'.css','.js','.png','.svg','.woff2'}:
            return route.fulfill(path=asset)
        return route.abort()

    def saved(self):
        expect(self.page.locator('#studio-sync')).to_have_text('Saved', timeout=20000)
        assert not self.errors, self.errors
        return self.saves[-1]

    def checked_save(self):
        with self.page.expect_response('**/*action=saveDraft'):
            self.page.locator('#studio-save-draft').click()
        expect(self.page.locator('#studio-message')).to_contain_text(
            re.compile('Checked draft saved|Draft saved. Approve every imported question'))
        return self.saved()

    def select(self):
        button(self.first, 'Crop from worksheet').click()
        for key, value in [('Width', W), ('Height', H)]:
            self.crop.get_by_label(key+' (px)').fill(str(value))
        self.crop.get_by_label('Image description for students').fill('Signal over time')
        self.share.check()

    def open(self):
        button(self.crop, 'Edit PDF drawing').click()
        expect(self.editor).to_be_visible()


def labeling(studio):
    page = studio.page
    button(studio.first, 'Make a diagram labeling copy…').click()
    dialog = page.get_by_role('dialog', name='Label this diagram')
    review = page.get_by_role('dialog', name='Check answer labels')
    expect(dialog.or_(review)).to_be_visible()
    if review.is_visible():
        button(review, 'Use current labels').click()
    dialog.get_by_text('Paste a list of names', exact=True).click()
    dialog.get_by_label('Names to place').fill('Summit\nTrough')
    button(dialog, 'Use these names').click()
    image = dialog.locator('img')
    for x in (.24, .74):
        image.scroll_into_view_if_needed()
        box = image.bounding_box()
        page.mouse.click(box['x']+box['width']*x, box['y']+box['height']*.6)
    dialog.get_by_label('Image description for students').fill('Signal with two numbered markers')
    dialog.get_by_label('I checked each pin').check()
    button(dialog, 'Add labeling question').click()
    return dialog


def limits(s):
    before = s.saved()
    assert size(before)+size(DRAWING)<LIMIT<size(before)+2*size(DRAWING)
    assert size(before,False)+2*size(DRAWING,False)<LIMIT
    s.select()
    s.open()
    s.check.check()
    s.apply.click()
    expect(s.editor.get_by_role('alert')).to_contain_text('would exceed the draft size limit')
    assert not s.uploads and s.saved()==before
    button(s.editor, 'Cancel').click()
    button(s.crop, 'Cancel').click()
    assert s.checked_save()==before
    assert not s.uploads
    s.select()
    s.share.uncheck()
    s.open()
    s.check.check()
    s.apply.click()
    expect(s.editor).not_to_be_visible()
    expect(s.first.locator('[data-vector-edit]')).to_be_focused()
    after = s.saved()
    assert len(s.uploads)==2
    assert size(after)<LIMIT<size(after)+size(DRAWING)
    assert after['questions'][-2]['diagram']['pdfDrawing']==DRAWING
    assert after['questions'][:-2] == before['questions'][:-2]
    assert after['questions'][-1] == before['questions'][-1]
    assert size(after,False)+size(DRAWING,False)<LIMIT
    # A new labeling exercise must copy the editor settings too. Keep the
    # original approved sibling, its pin and the newly edited diagram intact.
    dialog = labeling(s)
    expect(dialog).to_contain_text('would exceed the draft size limit')
    button(dialog, 'Cancel').click()
    expect(s.cards).to_have_count(len(s.prior)+2)
    assert s.checked_save()==after and after['questions'][-1]==PAIR[-1]
    assert len(s.uploads)==2
    s.page.close()


def input_value(control, text):
    control.evaluate("""(e,t)=>{e.value=t; e.dispatchEvent(new Event('input'));}""", text)


def fields(s):
    s.select()
    s.open()
    s.pick.select_option('label-0')
    label = s.editor.get_by_label('Label text', exact=True)
    label.fill('')
    expect(label).to_have_attribute('aria-invalid', 'true')
    expect(s.pick).to_be_disabled()
    expect(s.editor.get_by_label('Horizontal center')).to_be_disabled()
    expect(button(s.editor, 'Show original')).to_be_disabled()
    expect(s.apply).to_be_disabled()
    # The very first attempted change was invalid, so no undo state exists.
    expect(button(s.editor, 'Undo edit')).to_be_disabled()
    button(s.editor, 'Reset drawing').click()
    s.pick.select_option('path-1')
    s.editor.get_by_text('Edit points and curves', exact=True).click()
    x = s.editor.get_by_label('X coordinate')
    x.fill('-50')
    expect(x).to_have_attribute('aria-invalid', 'true')
    expect(s.editor.get_by_role('combobox', name='Point', exact=True)).to_be_disabled()
    expect(s.editor.get_by_label('Y coordinate')).to_be_disabled()
    x.fill('18')
    expect(s.editor.get_by_role('combobox', name='Point', exact=True)).to_be_enabled()
    s.pick.select_option('label-0')
    expect(label).to_have_value('Rise')
    label.fill('Peak')
    s.pick.select_option('label-1')
    expect(label).to_have_value('Fall')
    color = s.editor.get_by_label('Text color')
    input_value(color, '#ffffff')
    s.check.check()
    s.apply.click()
    expect(s.editor.get_by_role('alert')).to_contain_text('Label 2 is not visible')
    assert not s.uploads and s.saved()['questions']==PAIR
    input_value(color, '#203040')
    expect(s.check).not_to_be_checked()
    expect(s.apply).to_be_disabled()
    s.pick.select_option('label-0')
    expect(label).to_have_value('Peak')
    s.check.check()
    s.apply.click()
    expect(s.editor).not_to_be_visible()
    expect(s.first.locator('[data-vector-edit]')).to_be_focused()
    left, right = s.saved()['questions']
    assert len(s.uploads)==2 and left['diagram']==right['diagram']
    drawing = left['diagram']['pdfDrawing']
    assert drawing['paths'][1]['d'][0]==['M',18,135] and drawing['paths'][0]==DRAWING['paths'][0]
    assert drawing['labels']==[dict(LABEL,text='Peak'), dict(DRAWING['labels'][1],color='#203040')]
    assert all('pin' not in q and not q['approved'] for q in (left,right))
    panel = s.page.locator('#studio-worksheet-review')
    row = panel.locator('.worksheet-review-list > details').last
    for el in (panel,row):
        if not el.evaluate('d=>d.open'):
            el.locator(':scope > summary').press('Enter')
    row.get_by_role('button', name=re.compile('Editable drawing')).press('Enter')
    edit = s.cards.last.locator('[data-vector-edit]')
    expect(edit).to_be_focused()
    edit.press('Enter')
    s.pick.select_option('label-1')
    label.fill('Drop')
    s.check.check()
    s.apply.click()
    expect(edit).to_be_focused()
    updated = s.saved()['questions']
    assert updated[0]==left and updated[1]['diagram']['pdfDrawing']['labels'][1]['text']=='Drop'
    assert len(s.uploads)==3 and updated[1]['diagram']['id']==REVISED
    expect(labeling(s)).not_to_be_visible()
    source, sibling, added = s.saved()['questions']
    assert [source,sibling]==updated and not added['approved']
    assert [p['blankanswer'] for p in added['parts']]==['Summit','Trough']
    assert all('pin' in p for p in added['parts'])
    for key in ('pdfDrawing','originalCrop','id'):
        assert added['diagram'][key]==source['diagram'][key]
    s.page.reload()
    expect(s.cards).to_have_count(3)
    button(s.cards.last, 'Edit PDF drawing').click()
    s.pick.select_option('label-0')
    expect(label).to_have_value('Peak')
    assert not would_discard(s.page)
    label.fill('Updated')
    protected(s)
    button(s.editor, 'Cancel').click()
    assert not s.errors, s.errors
    s.page.close()


def would_discard(page):
    return page.evaluate("()=>!window.dispatchEvent(new Event('beforeunload',{cancelable:true}))")


def protected(s):
    assert would_discard(s.page)
    s.page.keyboard.press('Escape')
    expect(s.editor).to_be_visible()
    expect(s.editor.get_by_text('Unsaved changes.', exact=False)).to_be_focused()


def stroke_styles(s):
    page, dialog = s.page, s.editor
    page.set_viewport_size({'width':320,'height':780})
    s.select()
    s.open()
    s.pick.select_option('label-0')
    style = dialog.get_by_role('combobox',name='Line style',exact=True)
    expect(style).to_have_count(0)
    # Tap the printed baseline and use only the keyboard to change its style.
    canvas = dialog.locator('canvas')
    canvas.scroll_into_view_if_needed()
    box = canvas.bounding_box()
    page.touchscreen.tap(box['x']+box['width']*.5, box['y']+box['height']*135/H)
    expect(s.pick).to_have_value('path-1')
    expect(style).to_have_value('solid')
    assert not would_discard(page)
    style.press('ArrowDown')
    expect(style).to_have_value('dashes')
    expect(style).to_be_focused()
    page.keyboard.press('Tab')
    length = dialog.get_by_label('Dash length (px)')
    expect(length).to_be_focused()
    page.keyboard.press('Control+a')
    page.keyboard.type('15.5')
    expect(length).to_have_value('15.5')
    assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
    assert style.bounding_box()['height']>=44
    protected(s)
    button(dialog,'Reset line style').tap()
    expect(style).to_have_value('solid')
    assert not would_discard(page)
    button(dialog,'Undo edit').press('Enter')
    expect(length).to_have_value('15.5')
    s.pick.select_option('path-0')
    style.select_option('dots')
    spacing = dialog.get_by_label('Dot spacing (px)')
    spacing.fill('2')
    notice = dialog.get_by_text('Increase the spacing',exact=False)
    expect(notice).to_be_visible()
    spacing.fill('10.125')
    expect(notice).not_to_be_visible()
    assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
    s.check.tap()
    s.apply.tap()
    expect(dialog).not_to_be_visible()
    left,right = s.saved()['questions']
    assert left['diagram']==right['diagram']
    assert left['diagram']['alt']=='Signal over time'
    for prior, current in zip(PAIR,[left,right]):
        assert not current['approved']
        for field in ('prompt','points','number','title'):
            assert current[field]==prior[field]
    drawing = left['diagram']['pdfDrawing']
    assert drawing['labels']==DRAWING['labels']
    assert drawing['paths']==[dict(DRAWING['paths'][0],dash=[0,10.125],dashOffset=0),
                              dict(DRAWING['paths'][1],cap='butt',dash=[15.5,6],dashOffset=0)]
    page.reload()
    expect(s.cards).to_have_count(2)
    button(s.first, 'Edit PDF drawing').press('Enter')
    s.pick.select_option('path-0')
    expect(style).to_have_value('dots')
    expect(spacing).to_have_value('10.125')
    style.select_option('solid')
    button(dialog, 'Reset line style').press('Enter')
    expect(spacing).to_have_value('10.125')
    assert not would_discard(page)
    assert not s.errors, s.errors
    page.close()


def unsaved(s):
    s.select()
    s.open()
    s.pick.select_option('label-0')
    button(s.editor,'Show original').click()
    assert not would_discard(s.page)
    s.page.keyboard.press('Escape')
    expect(s.editor).not_to_be_visible()
    s.open()
    alt = s.editor.get_by_label('Image description for students', exact=True)
    initial = alt.input_value()
    alt.fill('Two peaks in the signal')
    protected(s)
    expect(alt).to_have_value('Two peaks in the signal')
    alt.fill(initial)
    assert not would_discard(s.page)
    s.pick.select_option('path-0')
    shift = s.editor.get_by_label('Horizontal shift')
    shift.fill('5')
    protected(s)
    shift.fill('0')
    assert not would_discard(s.page)
    s.pick.select_option('label-0')
    label = s.editor.get_by_label('Label text', exact=True)
    label.fill('')
    protected(s)
    expect(label).to_have_attribute('aria-invalid','true')
    label.fill('Peak')
    protected(s)
    protected(s)
    expect(label).to_have_value('Peak')
    button(s.editor,'Undo edit').click()
    assert not would_discard(s.page)
    button(s.editor,'Redo edit').click()
    protected(s)
    button(s.editor,'Reset drawing').click()
    assert not would_discard(s.page)
    s.check.check()
    protected(s)
    button(s.editor,'Cancel').click()
    expect(s.editor).not_to_be_visible()
    assert not would_discard(s.page)
    assert not s.uploads and s.saved()['questions']==PAIR and not s.errors
    s.page.close()


def delayed(s):
    page = s.page
    before = s.saved()
    s.select()
    # Returning to the same coordinates must not revive an earlier extraction.
    s.delay = ('pdfDrawing', 0)
    button(s.crop, 'Edit PDF drawing').click()
    page.wait_for_function('window.pausedReply===0')
    width = s.crop.get_by_label('Width (px)')
    width.fill(str(W-1))
    width.fill(str(W))
    s.delay = None
    with page.expect_response('**/*action=pdfDrawing'):
        s.pending.fulfill(json={'drawing': DRAWING})
    expect(button(s.crop, 'Use crop for 2 questions')).to_be_enabled()
    expect(s.editor).not_to_be_visible()
    # Cancel while persisting the original. A late reply must not even start
    # the second upload, and must not commit the result to the next dialog.
    s.open()
    s.delay = ('saveIllustration', 1)
    s.check.check()
    s.apply.click()
    page.wait_for_function('window.pausedReply===1')
    expect(s.pick).to_be_disabled()
    protected(s)
    button(s.editor, 'Cancel').click()
    s.open()
    with page.expect_response('**/*action=saveIllustration'):
        s.pending.fulfill(json={'id':ORIGINAL})
    s.pick.select_option('label-1')
    expect(s.editor.get_by_label('Label text')).to_have_value('Fall')
    assert len(s.uploads)==1 and s.saved()==before
    # A sibling edit while the second PNG is in flight invalidates the entire shared change.
    s.delay = ('saveIllustration', 3)
    s.check.check()
    s.apply.click()
    expect(s.pick).to_be_disabled()
    # The upload of the original completes before the edited raster is sent.
    page.wait_for_function('window.pausedReply===3')
    assert len(s.uploads)==3
    prompt = 'Revised after opening'
    input_value(s.cards.last.get_by_label('Prompt', exact=True), prompt)
    s.pending.fulfill(json={'id':EDITED})
    expect(s.editor.get_by_role('alert')).to_contain_text('question changed')
    button(s.editor, 'Cancel').click()
    button(s.crop, 'Cancel').click()
    first, other = s.saved()['questions']
    assert first==PAIR[0] and other['prompt']==prompt
    assert other['pin']==PAIR[1]['pin'] and other['diagram']==CROP
    s.page.close()


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER','chromium')).launch()
        html = page_html().replace(b'disabled>Draft questions from worksheet', b'>Draft questions from worksheet')
        for case in (unsaved, fields, stroke_styles, delayed, limits):
            case(Studio(browser, html, large=case is limits))
            print(browser.browser_type.name, 'PDF drawing', case.__name__, 'passed', flush=True)
        browser.close()
