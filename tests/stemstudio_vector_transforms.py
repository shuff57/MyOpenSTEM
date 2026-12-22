"""Offline teacher transformations, native save, student image and grade.

PHP_BIN=php BROWSER=chromium python3 -B tests/stemstudio_vector_transforms.py
"""
from copy import deepcopy
import json
import os
from pathlib import Path
import subprocess
import tempfile
from unittest.mock import patch

from playwright.sync_api import expect, sync_playwright

import stemstudio_vector_safety as studio
from stemstudio_vector_dashes import PHP, fixture
from stemstudio_vector_marks import at, circles, start, student_pixels
from stemstudio_vector_safety import button, would_discard


# The asymmetric cubic rises to y=43, not y=25 as suggested by its handles.
# Include an actual clipped fragment, a fixed clip and a dash that could vanish.
DRAWING = dict(studio.DRAWING, labels=[dict(studio.LABEL,x=65,y=13,height=16)], paths=[
    dict(studio.LINE, d=[['M',40,74],['L',140,74]],dx=4,dy=2,dash=[9,4],dashOffset=2),
    circles([[154,45,0,0]]),
    dict(studio.LINE, d=[['M',170,97],['C',170,25,242,25,242,97],['Z']],
         fill='#f0ca33',fillOpacity=.7,rule='evenodd'),
    dict(studio.LINE, d=[['M',-4,135],['L',276,135]],clip=[0,95,270,47],moveClip=True),
    dict(studio.LINE, d=[['M',184,126],['L',214,126]],clip=[178,116,42,20]),
    dict(studio.LINE, d=[['M',22,120],['L',48,120]],dash=[7,20],dashOffset=8),
    dict(studio.LINE, d=[['M',257,30],['L',257,30]],lineWidth=6),
    dict(studio.LINE, d=[['M',262,42],['L',284,42],['L',284,62],['L',262,62],['Z']],
         lineWidth=4,join='miter',fill='#c3df95'),
    dict(studio.LINE, d=[['M',268,20],['L',282,22],['L',268,24]],lineWidth=4,join='miter'),
    dict(studio.LINE, d=[['M',3,85],['L',83,85],['L',83,140],['L',3,140],['Z']],plotShade=True,
         clip=[3,85,80,55],fillOpacity=.04,stroke=None,fill='#000000',lineWidth=0),
])


def native_roundtrip(page, figure):
    # Use temporary image IDs issued by the actual server, then verify
    # that neither grading keys nor the teacher's editable paths escape.
    with tempfile.TemporaryDirectory() as temp:
        stage=Path(temp)
        fixture(stage)
        def native(data):
            cmd=[os.environ.get('PHP_BIN','php'),'-d','allow_url_fopen=0','-r',PHP,str(stage)]
            return json.loads(subprocess.check_output(cmd,cwd=studio.ROOT,input=json.dumps(data).encode(),timeout=30))
        sent=deepcopy(figure)
        for i,obj in enumerate([sent['originalCrop'],sent]):
            data=page.evaluate("""i=>new Promise((resolve,reject)=>{
                const r=new FileReader();
                r.onload=()=>resolve(r.result.split(',')[1]);
                r.onerror=reject;
                r.readAsDataURL(window.drawings[i]);
            })""",i)
            obj['id']=native(data)
        saved,html,scores=native(sent)
        assert saved==sent and scores==[1,0] and saved['id']+'.png' in html
        assert all(t not in html for t in ('pdfDrawing','SampleEight','dashOffset',saved['originalCrop']['id']))


def exercise(browser,html,width):
    s=start(browser,html,width,share=width==320)
    page,editor,action,label=s.page,s.editor,s.action,s.label
    def go(control):
        target=action(control) if isinstance(control,str) else control
        if width==320:
            target.tap()
        else:
            target.press('Enter')
    summary=editor.get_by_text('Rotate or resize',exact=True)
    angle,size=label('Rotation (°)'),label('Size (%)')
    if width==320:
        page.touchscreen.tap(*at(s,47,76))
        expect(s.pick).to_have_value('path-0')
    else:
        s.pick.select_option('path-0')
    go(summary)
    expect(angle).to_have_value('0')
    expect(size).to_have_value('100')
    assert not would_discard(page)
    for el in (summary,angle,size,action('Left 90°'),action('Double size')):
        assert el.bounding_box()['height']>=44
    assert editor.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    s.check.check()
    go('Right 90°')
    expect(s.check).not_to_be_checked()
    expect(angle).to_have_value('90')
    go('Half size')
    expect(size).to_have_value('50')
    go('View shape')
    expect(s.frame).to_be_focused()
    expect(s.frame).to_be_in_viewport(ratio=.95)
    if width>320:
        page.keyboard.press('Tab')
        expect(action('Back to rotation and size')).to_be_focused()
    go('Back to rotation and size')
    expect(action('View shape')).to_be_focused()
    go('Undo edit')
    expect(angle).to_have_value('90')
    expect(size).to_have_value('100')
    go('Redo edit')
    expect(size).to_have_value('50')
    go('Double size')
    go('Left 90°')
    assert not would_discard(page)
    for _ in range(4):
        go('Right 90°')
    assert not would_discard(page)
    go('Right 90°')
    size.fill('300')
    expect(size).to_have_attribute('aria-invalid','true')
    expect(s.pick).to_be_disabled()
    expect(s.check).to_be_disabled()
    expect(action('Show original')).to_be_disabled()
    expect(editor.get_by_text('That would cut off',exact=False)).to_be_visible()
    go('Keep last valid values')
    expect(size).to_have_value('100')
    expect(s.pick).to_be_enabled()
    angle.fill('-361')
    expect(s.check).to_be_disabled()
    go(summary)
    expect(angle).to_be_visible()
    angle.press('Escape')
    expect(angle).to_have_value('90')
    expect(angle).to_be_focused()
    size.fill('')
    size.press_sequentially('50')
    expect(size).to_be_focused()
    go('Undo edit')
    expect(size).to_have_value('100')
    go('Redo edit')
    expect(size).to_have_value('50')
    edit=editor.get_by_text('Edit points and curves',exact=True)
    go(edit)
    x,y=label('X coordinate'),label('Y coordinate')
    expect(x).to_have_value('90')
    expect(y).to_have_value('49')
    x.fill('84')
    expect(angle).to_have_value('0')
    expect(size).to_have_value('100')
    go('Undo edit')
    expect(angle).to_have_value('90')
    expect(size).to_have_value('50')
    go('Show original')
    assert angle.evaluate("e=>!!e.closest('[inert]')")
    go('Show changes')

    # Neither a hidden dash nor newly revealed clipped content is allowed.
    s.pick.select_option('path-3')
    expect(angle).to_have_count(0)
    expect(editor.get_by_text('This path is cut',exact=False)).to_be_visible()
    s.pick.select_option('path-4')
    go('Double size')
    expect(size).to_have_value('100')
    expect(editor.get_by_text('That would cut off',exact=False)).to_be_visible()
    s.pick.select_option('path-5')
    go('Half size')
    expect(size).to_have_value('100')
    expect(editor.get_by_text('This size would hide',exact=False)).to_be_visible()
    s.pick.select_option('path-6')
    expect(angle).to_have_count(0)
    # The square corners fit, but the sharp miter actually crosses the
    # page edge. Rotating it back into the drawing would reveal hidden ink.
    s.pick.select_option('path-7')
    go('Right 90°')
    expect(angle).to_have_value('90')
    s.pick.select_option('path-8')
    go('Right 90°')
    expect(angle).to_have_value('0')
    expect(editor.get_by_text('Move the whole path',exact=False)).to_be_visible()
    s.pick.select_option('path-9')
    expect(summary).to_have_count(0)
    s.pick.select_option('label-0')
    expect(angle).to_have_count(0)
    expect(editor.get_by_role('combobox',name='Text direction',exact=True)).to_be_visible()

    # Deleting a one-dot set must not transfer transform settings between paths.
    s.pick.select_option('path-2')
    if not summary.evaluate('e=>e.parentElement.open'):
        go(summary)
    angle.fill('22.5')
    go(edit)
    expect(x).to_have_value('162.407884')
    expect(y).to_have_value('81.168144')
    go('Reset rotation and size')
    expect(angle).to_have_value('0')
    go('Right 90°')
    s.pick.select_option('path-1')
    expect(summary).to_have_count(0)
    go('Remove point')
    s.pick.select_option('path-1')
    if not summary.evaluate('e=>e.parentElement.open'):
        go(summary)
    expect(angle).to_have_value('90')
    go('Undo edit')
    s.pick.select_option('path-2')
    expect(angle).to_have_value('90')
    go('Reset drawing')
    go('Undo edit')
    expect(angle).to_have_value('90')
    expect(s.apply).to_be_disabled()
    s.check.check()
    go(s.apply)
    expect(editor).not_to_be_visible()
    saved=s.saved()['questions']
    drawing=deepcopy(DRAWING)
    drawing['paths'][0]['d']=[['M',90,49],['L',90,99]]
    drawing['paths'][2]['d']=[['M',179,34],['C',251,34,251,106,179,106],['Z']]
    drawing['paths'][7]['d']=[['M',283,41],['L',283,63],['L',263,63],['L',263,41],['Z']]
    assert saved[0]['diagram']['pdfDrawing']==drawing
    assert saved[0]['diagram']['alt']=='Signal over time'
    for i,q in enumerate(saved):
        src=studio.PAIR[i]
        assert all(q[k]==src[k] for k in ('number','prompt','points','title','type'))
        if width==320 or i==0:
            assert not q['approved'] and 'pin' not in q and q['diagram']==saved[0]['diagram']
        else:
            assert q==src
    student_pixels(s,1,drawing)
    native_roundtrip(page,saved[0]['diagram'])
    page.reload()
    go(button(s.first,'Edit PDF drawing'))
    s.pick.select_option('path-2')
    go(summary)
    expect(angle).to_have_value('0')
    expect(size).to_have_value('100')
    go(edit)
    expect(x).to_have_value('179')
    expect(y).to_have_value('34')
    assert not would_discard(page) and not s.errors,s.errors
    page.close()


if __name__=='__main__':
    engine=os.environ.get('BROWSER','chromium')
    html=studio.page_html().replace(b'disabled>Draft questions from worksheet',b'>Draft questions from worksheet')
    with sync_playwright() as pw, patch.object(studio,'DRAWING',DRAWING):
        browser=getattr(pw,engine).launch()
        for width in (320,1180):
            exercise(browser,html,width)
            print(engine,width,'rotated paths, bounds, clipping, history, native save and grades passed')
        browser.close()
