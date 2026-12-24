"""Offline native PDF panel and label checks.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_vector_cards.py
"""
from base64 import b64decode, b64encode
from copy import deepcopy
import json
import os
from pathlib import Path
import subprocess
import tempfile

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_preview import ROOT, fixture
from stemstudio_vector_import import stream
from stemstudio_vector_table import CHECK as NATIVE
from stemstudio_vector_dashes import PHP
from stemstudio_vector_proposals import EXTRACT, button, load_questions, original, original_overlay, save_pictures


def card_pdf(case='complete'):
    # A chemistry card printed by a browser. Every control point of
    # the rounded right corners is outside the requested rectangle.
    paper = '1 g 4 4 492 392 re f'
    panel = '22 58 m 22 342 l 456 342 l 470 342 480 332 480 319 c 480 83 l 480 66 468 58 456 58 c h'
    sheet = '50.25 80.25 399.5 239.5 re'
    shade = '.88 .91 .94 rg'
    alpha = '.302'
    backing = '.96 .95 .92 rg'
    pre = clip = layer = inner = end = ''
    words = '0 g BT /F1 13 Tf 165 250 Td (Heat) Tj ET BT /F1 14 Tf 285 184 Td (Melt) Tj ET'
    line = '.07 .31 .56 RG 2.5 w 73 113 m 180 213 l 281 150 l 427 285 l S'
    if case == 'opaque':
        alpha = '1'
    if case == 'inset':
        sheet = '31 68 422 264 re'
    if case == 'no-margin':
        paper = '1 g 4 4 492 315.9 re f'
        panel = shade = ''
    if case.startswith('margin-'):
        # One extra inventory step can add a band up to 3.8px wide.
        sheet = '50.72 80.72 398.56 238.56 re'
        if case=='margin-white':
            paper = '1 g 4 4 492 315.55 re f'
            panel = shade = ''
        if case=='margin-too-wide':
            sheet = '51.15 80.72 398.13 238.56 re'
        if case=='margin-ink':
            end = '0 g 50 124 .5 3 re f'
        if case=='margin-seam':
            end = '0 g 124 319.2 3 .38 re f'
        if case=='margin-whiteout':
            end = '1 g 50 158 .6 6 re f'
        if case=='margin-color':
            end = '.96 .97 .8 rg 50 124 .5 1 re f'
    if case == 'clip-clear':
        clip = '27 76 439 252 re W n'
    if case == 'clip-cut':
        clip = '53 76 439 252 re W n'
    if case == 'stroke':
        panel += ' .5 w 0 G B'
    if case == 'dark-panel':
        shade = '.12 g'
    if case == 'no-paper':
        paper = ''
    if case == 'dark-paper':
        paper = '.22 g 4 4 492 392 re f'
    if case == 'dark-overprint':
        pre = '0 g 143 131 25 43 re f'
    if case == 'faint':
        alpha = '.1'
    if case == 'hole':
        panel += ' 100 141 100 80 re'
    if case == 'lobed':
        panel = panel.replace('470 342 480 332', '140 180 145 195')
    if case == 'cut-edge':
        panel = panel.replace('22 342 l', '22 342 l 150 300 l')
    if case == 'curl':
        panel = panel.replace('22 342 l', '22 342 l 140 320 152 298 153 342 c')
    if case == 'inner-clip':
        inner = '76 62 382 275 re W n'
    if case == 'missing':
        sheet = ''
    if case == 'transparent':
        backing = '/Tint gs '+backing
    if case == 'dark-backing':
        backing = '.18 g'
    if case == 'partial':
        sheet = '59 80 391 240 re'
    if case == 'overpaint':
        layer = '0 g 95 240 40 20 re f'
    if case == 'word-before':
        pre = '0 g BT /F1 15 Tf 180 228 Td (Private) Tj ET'
    if case == 'word-between':
        layer = '0 g BT /F1 14 Tf 156 160 Td (Private) Tj ET'
    if case == 'word-covered':
        end = '1 g 161 247 40 14 re f'
    if case == 'invisible':
        end = '0 g BT /F1 15 Tf 3 Tr 280 215 Td (Hidden) Tj ET'
    if case == 'matching-ink':
        words = words.replace('0 g',backing)
    if case == 'wrong-print':
        words = words.replace('(Heat) Tj', '/Span << /ActualText (Cold) >> BDC (Heat) Tj EMC')
    arrows={'arrow': '256', 'left': '254', 'both': '253'}
    if case in arrows:
        words += ' BT /F2 15 Tf 215 242 Td (\\'+arrows[case]+') Tj ET'
    commands = [paper, pre]
    if panel:
        commands += ['q', clip, '/Tint gs', shade, panel, 'f*' if case=='hole' else 'f', 'Q']
    commands += [layer]
    if sheet:
        commands += ['q', inner, backing, sheet, 'f', 'Q']
    commands += [line,words,end]
    resources = (b'/Resources << /Font << /F1 3 0 R /F2 6 0 R >> /ExtGState << /Tint << /ca '+
                 alpha.encode()+b' /BM /Normal >> >> >>')
    objects = [b'<< /Type /Catalog /Pages 2 0 R >>', b'<< /Type /Pages /Kids [4 0 R] /Count 1 >>',
               b'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
               b'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 500 400] /Contents 5 0 R '+resources+b' >>',
               stream(('\n'.join(commands)+'\n').encode()), b'<< /Type /Font /Subtype /Type1 /BaseFont /Symbol >>']
    data = b'%PDF-1.4\n'
    xref = b'xref\n0 7\n0000000000 65535 f \n'
    for i, body in enumerate(objects, 1):
        xref += b'%010d 00000 n \n' % len(data)
        data += b'%d 0 obj\n' % i+body+b'\nendobj\n'
    return data+xref+b'trailer\n<< /Size 7 /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n' % len(data)


GOOD = ('complete', 'opaque', 'clip-clear', 'inset', 'no-margin', 'arrow', 'left', 'both')
EDGES = ('margin-panel','margin-white')
BAD = ('margin-too-wide','margin-ink','margin-seam','margin-whiteout','margin-color',
       'no-paper', 'dark-paper', 'dark-overprint', 'dark-panel', 'faint', 'hole', 'lobed', 'curl',
       'cut-edge', 'clip-cut', 'inner-clip', 'missing', 'transparent', 'dark-backing', 'partial',
       'overpaint', 'word-before', 'word-between', 'word-covered', 'invisible', 'matching-ink', 'wrong-print', 'stroke')


def native():
    data = {k:b64encode(card_pdf(k)).decode() for k in GOOD+EDGES+BAD}
    result = subprocess.run([os.getenv('PHP_BIN', 'php'), '-r', NATIVE], cwd=ROOT,
                            input=json.dumps(data).encode(), stdout=subprocess.PIPE, check=True)
    return json.loads(result.stdout)


def check_native():
    controls=native()
    for case, data in controls.items():
        for scale, drawing in data.items():
            if case not in GOOD and not (case in EDGES and scale=='1800'):
                assert 'held' in drawing, (case,scale)
                continue
            assert 'held' not in drawing, (case,scale,drawing)
            paths=drawing['paths']
            labels=drawing['labels']
            bare=case in ('no-margin','margin-white')
            assert len(paths)==(2 if bare else 3)
            if not bare:
                w,h=drawing['width'],drawing['height']
                assert paths[0]['d']==[['M',0,0],['L',w,0],['L',w,h],['L',0,h],['Z']]
                assert paths[0]['fill']=='#e0e8f0' and paths[0]['stroke'] is None
                assert paths[0].get('fillOpacity',1)==(1 if case=='opaque' else .302)
            assert paths[-2]['fill']=='#f5f2eb' and 'fillOpacity' not in paths[-2]
            assert paths[-1]['stroke'] and not paths[-1]['fill']
            symbol={'arrow':'→', 'left':'←', 'both':'↔'}.get(case)
            assert sorted(x['text'] for x in labels)==['Heat','Melt']+([symbol] if symbol else [])
            if symbol:
                arrow=next(label for label in labels if label['text']==symbol)
                assert 250<=arrow['arrowAxis']<=750 and 'mathAxis' not in arrow
    print(len(controls)*2, 'native panel, glyph, masking and clipping controls passed')


def proposal():
    item=dict(type='string',title='Phase diagram',prompt='Name the labelled change. ___',
              points=3,blankanswer='Melt',worksheetImport=True,sourcePage=1,sourceLabel='Phase changes',
              diagram={'alt':'A plot with a reaction arrow and two labels.'})
    data=subprocess.check_output([os.getenv('PHP_BIN','php'),'-r',EXTRACT],cwd=ROOT,
            input=json.dumps([(b64encode(card_pdf('arrow')).decode(),item)]).encode())
    (png,item,objects),=json.loads(data)
    item['diagram']['pdfObjects']=objects
    item.update(approved=True,verified=True,answerVerified=True,verification='Checked against source',
                answerCheck={'status':'correct'},answerSeal='c'*64)
    return item,{'/assessment/qimages/'+item['diagram']['id']+'.png':b64decode(png,validate=True)}


RENDER = """async ({crop,objects})=>{
    const {drawVector,validateDrawing,hitVector,assertVisibleLabels}=await import('/javascript/stemstudio-vector-drawing.js');
    const {cropCheck,...raw}=objects;
    const d=validateDrawing(raw),arrow=d.labels.find(l=>l.text==='→');
    const paint=value=>{
        const canvas=document.createElement('canvas');
        drawVector(canvas,validateDrawing(value));
        return canvas;
    };
    const source=document.createElement('canvas'),img=new Image();
    img.src=crop;
    await img.decode();
    source.width=d.width; source.height=d.height;
    source.getContext('2d').drawImage(img,0,0);
    const rendered=paint(d);
    assertVisibleLabels(rendered,d,source);
    const pixel=(c,x,y)=>c.getContext('2d').getImageData(x,y,1,1).data;
    // The narrow border is a translucent layer over white. The opaque
    // drawing covers the middle. Neither layer may leak into the other.
    for (const [x,y,ref] of [[0,0,[246,248,250]],[95,88,[245,242,235]]]) {
        for (const canvas of [source,rendered]) {
            const rgb=pixel(canvas,x,y);
            if(ref.some((v,i)=>Math.abs(v-rgb[i])>2)) throw Error('Changed panel tint '+rgb);
        }
    }
    const row=c=>{
        const {x,y,width:w,height:h}=arrow,t=Math.floor(y-h/2);
        const pixels=c.getContext('2d').getImageData(Math.floor(x-w/2),t,Math.ceil(w),Math.ceil(h));
        const rows=[];
        for(let i=0;i<pixels.data.length;i+=4) {
            if (pixels.data[i]<160) rows.push(Math.floor(i/4/pixels.width)+t+.5);
        }
        if (!rows.length) throw Error('Missing arrow');
        return (Math.min(...rows)+Math.max(...rows))/2;
    };
    const expected=row(source);
    const baseline=arrow.y+arrow.height*(arrow.arrowAxis/1000-.5);
    if (Math.abs(expected-row(rendered))>1.5 || Math.abs(expected-baseline)>1.5 ||
        hitVector(rendered,d,arrow.x,expected)?.kind!=='label') throw Error('Arrow moved');
    const legacy=structuredClone(d),label=legacy.labels.find(v=>v.text==='→');
    delete label.arrowAxis;
    // Old arrows, including dormant offsets from a previous operator,
    // continue to render at the ordinary baseline.
    const plain=paint(legacy).toDataURL();
    for(const mathAxis of [250,500,750]) {
        label.mathAxis=mathAxis;
        if (paint(legacy).toDataURL()!==plain) throw Error('Legacy arrow moved');
    }
    for(const next of [{mathAxis:500},{text:'AB'},...[null,0,1.5,249,751,NaN,'500',[],true].map(arrowAxis=>({arrowAxis}))]) {
        const bad=structuredClone(d);
        Object.assign(bad.labels.find(v=>v.text==='→'),next);
        try {validateDrawing(bad);} catch {continue;}
        throw Error('Invalid arrow accepted');
    }
}"""


def grade(diagram,assets):
    # Exercise the real native save/reload and grading fixture. Its two
    # answers are deliberately independent of all labels in this drawing.
    with tempfile.TemporaryDirectory() as temp:
        stage=Path(temp).resolve()
        fixture(stage)
        def native(value):
            return json.loads(subprocess.check_output([os.getenv('PHP_BIN','php'),'-d','allow_url_fopen=0',
                '-r',PHP,str(stage)],cwd=ROOT,input=json.dumps(value).encode()))
        data=deepcopy(diagram)
        for holder in (data,data['originalCrop']):
            png=assets['/assessment/qimages/'+holder['id']+'.png']
            holder['id']=native(b64encode(png).decode())
        saved,html,scores=native(data)
        assert saved==data and scores==[1,0]
        assert data['id']+'.png' in html
        assert all(t not in html for t in ('pdfDrawing','arrowAxis','SampleEight',data['originalCrop']['id']))


def check_ui(browser,width,row,pictures):
    questions=[deepcopy(row) for _ in range(2)]
    assets=dict(pictures)
    stale=questions[1]['diagram']['pdfObjects']
    next(x for x in stale['labels'] if x.get('arrowAxis'))['arrowAxis']+=1
    page,saves,errors=load_questions(browser,width,questions,assets=assets)
    uploads=[]
    save_pictures(page,assets,uploads)
    cards=page.locator('#studio-draft-questions > fieldset')
    dialog=page.get_by_role('dialog',name='Edit PDF drawing')
    expect(cards).to_have_count(2)
    cards.last.locator('[data-vector-edit]').click()
    expect(dialog).not_to_be_visible()
    expect(page.locator('#studio-message')).to_contain_text('no longer match')
    source=original(row,assets)
    item=row['diagram']
    page.evaluate(RENDER, dict(objects=item['pdfObjects'],crop='/assessment/qimages/'+item['id']+'.png'))
    trigger=cards.first.locator('[data-vector-edit]')
    trigger.press('Enter')
    expect(dialog).to_be_visible()
    assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    original_overlay(dialog,source)
    apply=button(dialog,'Apply drawing')
    expect(apply).to_be_disabled()
    assert not uploads and not saves
    expected=deepcopy(item['pdfObjects'])
    del expected['cropCheck']
    heat=next(x for x in expected['labels'] if x['text']=='Heat')
    marker=next(x for x in expected['labels'] if x['text']=='→')
    pick=dialog.get_by_label('Drawing object')
    text=dialog.get_by_label('Label text',exact=True)
    if width<500:
        canvas=dialog.locator('.studio-vector-canvas')
        canvas.scroll_into_view_if_needed()
        size=canvas.bounding_box()
        canvas.tap(position={'x':heat['x']*size['width']/expected['width'],
                             'y':heat['y']*size['height']/expected['height']})
    else:
        pick.select_option('label-'+str(expected['labels'].index(heat)))
    expect(text).to_have_value('Heat')
    text.fill('Warm')
    heat['text']='Warm'
    button(dialog,'Undo edit').click()
    expect(text).to_have_value('Heat')
    button(dialog,'Redo edit').click()
    expect(text).to_have_value('Warm')
    check=dialog.get_by_label('I checked the drawing and its labels')
    check.check()
    pick.select_option('label-'+str(expected['labels'].index(marker)))
    text.fill('Flow')
    expect(check).not_to_be_checked()
    if width<500:
        button(dialog,'Undo edit').click()
        expect(text).to_have_value('→')
    else:
        marker['text']='Flow'
        del marker['arrowAxis']
    check.check()
    with page.expect_response('**/*action=autosave'):
        apply.click()
    expect(trigger).to_have_accessible_name('Edit PDF drawing')
    edited=saves[-1][0]
    out=edited['diagram']
    assert out['pdfDrawing']==expected and out['id']!=item['id']
    assert out['originalCrop']=={k:item[k] for k in ('id','alt')}
    assert all(edited[k]==row[k] for k in ('points','blankanswer','prompt'))
    assert all(not edited.get(k) for k in ('approved','verified','answerSeal','sourceCheck','answerCheck'))
    grade(out,assets)
    questions[:]=deepcopy(saves[-1])
    page.reload()
    trigger.click()
    original_overlay(dialog,source)
    pick.select_option('label-'+str(expected['labels'].index(heat)))
    expect(text).to_have_value('Warm')
    button(dialog,'Cancel').click()
    assert len(uploads)==len(saves)==1 and not errors,errors
    page.close()
    print(width,'px actual panel, matched print, change, Undo, checked apply, private save, reopen and scoring passed')


if __name__=='__main__':
    check_native()
    row,pictures=proposal()
    with sync_playwright() as pw:
        browser=getattr(pw,os.getenv('BROWSER','chromium')).launch()
        try:
            for width in (320,1180):
                check_ui(browser,width,row,pictures)
        finally:
            browser.close()
