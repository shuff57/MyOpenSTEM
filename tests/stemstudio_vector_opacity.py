"""Browser proof for translucent PDF paths. Only synthetic, local Studio data.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_vector_opacity.py
"""
import json
import os
from unittest.mock import patch

from playwright.sync_api import expect, sync_playwright

import stemstudio_vector_safety as studio
from stemstudio_vector_safety import button, would_discard


def box(x, y, w, h):
    return [['M', x, y], ['L', x+w, y], ['L', x+w, y+h], ['L', x, y+h], ['Z']]


STYLE = dict(studio.LINE, cap='butt', join='miter', lineWidth=8)
SHADE = dict(STYLE, d=box(30,32,148,72), fill='#f04000', stroke='#1050f0',
             fillOpacity=.251, strokeOpacity=.753, dash=[22,10], dashOffset=0, clip=[35,20,114,87])
DRAWING = dict(studio.DRAWING, labels=[], paths=[
    dict(STYLE, d=box(14,14,156,96), fill='#204080', stroke=None),
    SHADE,
    dict(STYLE, d=box(188,22,76,44), fill='#00ff00', fillOpacity=.753, stroke='#000000'),
    dict(STYLE, d=[['M',24,124],['L',160,124]], stroke='#00ffff', strokeOpacity=.251),
    dict(STYLE, d=box(206,80,54,27), fill='#400088', stroke=None, fillOpacity=.75303245123456),
    dict(STYLE, d=[['M',20,140],['L',256,140]], stroke='#1f4771'),
])


def mix(background, paint, alpha):
    rgb = bytes.fromhex(paint[1:])
    return [round(c*alpha+b*(1-alpha)) for c,b in zip(rgb, background)]


def pixels(page, shade, png=None):
    # Samples straddle the fixed clipping edge, a dash, a gap and a stroke
    # painted over its own fill. A single alpha on the shape cannot pass.
    x,y = shade.get('dx',0),shade.get('dy',0)
    paper, base = [255,255,255], [32,64,128]
    overlay = mix(base, shade['fill'], shade['fillOpacity'])
    line = lambda bg: mix(bg, shade['stroke'], shade['strokeOpacity'])
    samples = [
        (18,45,base), (33,32,base), (155,63,base), (46+x,63+y,overlay),
        (45+x,32+y,line(overlay)), (45+x,29+y,line(base)), (57+x,32+y,overlay),
        (205,24,[0,0,0]), (205,46,mix(paper,'#00ff00',.753)),
        (90,124,mix(paper,'#00ffff',.251)), (240,90,mix(paper,'#400088',.75303245123456)),
        (90,140,[31,71,113]), (4,4,paper)
    ]
    actual = page.evaluate("""async ([samples,png])=>{
        let canvas=document.querySelector('.studio-vector-editor canvas');
        if (png!==null) {
            const file=window.drawings[png], img=new Image();
            if (file?.name!=='drawing.png' || file.type!=='image/png') throw Error('Expected a drawing PNG');
            img.src=await new Promise((resolve,reject)=>{
                const reader=new FileReader();
                reader.onload=()=>resolve(reader.result);
                reader.onerror=()=>reject(reader.error);
                reader.readAsDataURL(file);
            });
            await img.decode();
            canvas=document.createElement('canvas');
            canvas.width=img.naturalWidth;
            canvas.height=img.naturalHeight;
            canvas.getContext('2d').drawImage(img,0,0);
        }
        const ctx=canvas.getContext('2d');
        if (ctx.globalAlpha!==1) throw Error('A paint leaked into the next object');
        return samples.map(([x,y])=>Array.from(ctx.getImageData(x,y,1,1).data));
    }""", [samples,png])
    for (x,y,want), observed in zip(samples,actual):
        assert observed[3]==255 and all(abs(a-b)<=2 for a,b in zip(observed,want)), (x,y,want,observed)


def exercise(browser, html, width):
    s = studio.Studio(browser, html)
    page, dialog = s.page, s.editor
    page.set_viewport_size({'width':width,'height':780})
    # WebKit does not expose the binary part of a multipart request to
    # Playwright. Check the actual files passed to the local Studio API.
    page.evaluate("""()=>{
        const send=window.fetch;
        window.drawings=[];
        window.fetch=function(url,init) {
            if (String(url).includes('action=saveIllustration')) window.drawings.push(init.body.get('file'));
            return send.apply(this,arguments);
        };
    }""")
    s.select()
    s.open()
    pixels(page,SHADE)
    label = lambda text: dialog.get_by_label(text,exact=True)
    action = lambda text: button(dialog,text)
    fill, stroke = label('Fill opacity (%)'),label('Stroke opacity (%)')
    s.pick.select_option('path-0')
    expect(fill).to_have_count(0)
    expect(stroke).to_have_count(0)
    s.pick.select_option('path-2')
    expect(fill).to_have_value('75.3')
    expect(stroke).to_have_count(0)
    s.pick.select_option('path-3')
    expect(stroke).to_have_value('25.1')
    expect(fill).to_have_count(0)
    s.pick.select_option('path-4')
    assert float(fill.input_value())==75.303245123456
    assert not would_discard(page)

    canvas = dialog.locator('canvas')
    canvas.scroll_into_view_if_needed()
    rect = canvas.bounding_box()
    page.touchscreen.tap(rect['x']+rect['width']*50/studio.W,rect['y']+rect['height']*63/studio.H)
    expect(s.pick).to_have_value('path-1')
    expect(fill).to_have_value('25.1')
    expect(stroke).to_have_value('75.3')
    assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
    assert min(c.bounding_box()['height'] for c in (fill,stroke))>=44
    s.check.check()
    for invalid in ('', '19.999', '100.01'):
        fill.fill(invalid)
        expect(fill).to_have_attribute('aria-invalid','true')
        expect(s.check).not_to_be_checked()
        for control in (s.pick,s.apply,stroke,action('Show original')):
            expect(control).to_be_disabled()
    fill.fill('20')
    expect(stroke).to_be_enabled()
    action('Undo edit').press('Enter')
    expect(fill).to_have_value('25.1')
    action('Redo edit').press('Enter')
    expect(fill).to_have_value('20')
    stroke.fill('100')
    # A canvas drag stores offsets on the existing translucent path.
    canvas.scroll_into_view_if_needed()
    rect = canvas.bounding_box()
    x = rect['x'] + rect['width']*55/studio.W
    y = rect['y'] + rect['height']*65/studio.H
    page.mouse.move(x,y)
    page.mouse.down()
    page.mouse.move(x+13,y+8,steps=4)
    page.mouse.up()
    expect(label('Horizontal shift')).not_to_have_value('0')
    expect(fill).to_have_value('20')
    expect(stroke).to_have_value('100')
    action('Undo edit').press('Enter')
    expect(label('Horizontal shift')).to_have_value('0')
    label('Horizontal shift').fill('6')
    label('Vertical shift').fill('2')
    label('Fill color').fill('#d05010')
    label('Stroke color').fill('#307a80')
    style = dialog.get_by_role('combobox', name='Line style', exact=True)
    style.select_option('dots')
    expect(fill).to_have_value('20')
    expect(stroke).to_have_value('100')
    action('Reset line style').tap()
    expect(style).to_have_value('dashes')
    edited = dict(SHADE,dx=6,dy=2,fill='#d05010',stroke='#307a80',fillOpacity=.2,strokeOpacity=1)
    s.pick.select_option('')
    pixels(page,edited)
    action('Show original').tap()
    pixels(page,SHADE)
    action('Show changes').tap()
    pixels(page,edited)
    action('Reset drawing').tap()
    pixels(page,SHADE)
    action('Undo edit').tap()
    pixels(page,edited)
    s.pick.select_option('path-1')
    stroke.fill('25.1')
    edited['strokeOpacity']=.251
    s.check.tap()
    s.apply.tap()
    expect(dialog).not_to_be_visible()
    left, right = s.saved()['questions']
    assert page.evaluate('window.drawings.length')==2
    pixels(page,SHADE,0)
    pixels(page,edited,1)
    assert left['diagram']==right['diagram']
    assert not left['approved'] and not right['approved']
    drawing = json.loads(json.dumps(DRAWING))
    drawing['paths'][1] = edited
    assert left['diagram']['pdfDrawing']==drawing
    button(s.first,'Duplicate').click()
    expect(s.cards).to_have_count(3)
    assert all(q['diagram']['pdfDrawing']==drawing for q in s.saved()['questions'])
    page.reload()
    expect(s.cards).to_have_count(3)
    button(s.cards.nth(1),'Edit PDF drawing').press('Enter')
    expect(dialog).to_be_visible()
    pixels(page,edited)
    s.pick.select_option('path-1')
    expect(stroke).to_have_value('25.1')
    expect(fill).to_have_value('20')
    assert not would_discard(page)
    assert not s.errors,s.errors
    page.close()


def plot_shading(browser,html,width):
    """A translucent plotting layer must not intercept a point or mask a cut end."""
    marks=dict(STYLE,d=box(78,56,18,18),stroke=None,fill='#0000aa',lineWidth=0)
    trimmed=dict(STYLE,d=[['M',19,92],['L',245,92]],cap='round',join='round',
                 moveClip=True,clip=[24,20,216,100])
    tint=dict(STYLE,d=box(24,20,216,100),fill='#000000',lineWidth=0,stroke=None,
              fillOpacity=.039,plotShade=True,clip=[24,20,216,100])
    with patch.object(studio,'DRAWING',dict(DRAWING,paths=[marks,trimmed,tint])):
        s=studio.Studio(browser,html)
        page,dialog=s.page,s.editor
        page.set_viewport_size({'width':width,'height':780})
        s.select()
        s.open()
        canvas=dialog.locator('canvas')
        def tap(x,y):
            canvas.scroll_into_view_if_needed()
            rect=canvas.bounding_box()
            page.touchscreen.tap(rect['x']+rect['width']*x/studio.W,rect['y']+rect['height']*y/studio.H)
        def pixel(x,y):
            return canvas.evaluate('(c,[x,y])=>[...c.getContext("2d").getImageData(x,y,1,1).data]',[x,y])
        assert pixel(72,30)==[245,245,245,255]
        tap(88,64)
        expect(s.pick).to_have_value('path-0')
        tap(112,92)
        expect(s.pick).to_have_value('path-1')
        dialog.get_by_label('Horizontal shift',exact=True).fill('16')
        s.pick.select_option(label='Plot shading 3')
        expect(dialog.get_by_label('Horizontal shift',exact=True)).to_have_count(0)
        opacity=dialog.get_by_label('Plot shading (%)',exact=True)
        expect(opacity).to_have_value('3.9')
        opacity.fill('14')
        expect(s.apply).to_be_disabled()
        opacity.fill('10')
        s.pick.select_option('')
        assert pixel(72,30)[0] in (229,230)
        assert pixel(36,92)==pixel(72,30) and pixel(250,92)[:3]==[0,49,87]
        s.pick.select_option('path-2')
        button(dialog,'Remove plot shading 3').click()
        assert pixel(72,30)==[255,255,255,255]
        button(dialog,'Undo edit').click()
        expect(opacity).to_have_value('10')
        s.check.check()
        s.apply.click()
        expect(dialog).not_to_be_visible()
        # A forced Playwright reload bypasses the browser's unload prompt.
        if page.locator('#studio-sync').inner_text()!='Saved':
            assert would_discard(page) or page.locator('#studio-sync').inner_text()=='Saved'
        saved=s.saved()['questions'][0]['diagram']['pdfDrawing']
        assert saved['paths'][1]==dict(trimmed,dx=16)
        assert saved['paths'][2]==dict(tint,fillOpacity=.10)
        page.reload()
        button(s.first,'Edit PDF drawing').click()
        expect(dialog).to_be_visible()
        assert pixel(36,92)==pixel(72,30) and pixel(250,92)[:3]==[0,49,87]
        tap(88,64)
        expect(s.pick).to_have_value('path-0')
        s.pick.select_option('path-2')
        expect(opacity).to_have_value('10')
        assert not s.errors,s.errors
        page.close()


if __name__=='__main__':
    engine = os.environ.get('BROWSER','chromium')
    html = studio.page_html().replace(b'disabled>Draft questions from worksheet',b'>Draft questions from worksheet')
    with sync_playwright() as pw, patch.object(studio,'DRAWING',DRAWING):
        browser = getattr(pw,engine).launch()
        for width in (320,1180):
            exercise(browser,html,width)
            plot_shading(browser,html,width)
            print(engine,width,'opacity pixels, clip, dashes, controls, history, PNG, copy and reload passed')
        browser.close()
