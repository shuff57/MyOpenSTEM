"""Trace printed strokes from a local PNG, edit in verSHion, reload, grade and restore.

PHP_BIN and VERSHION_BIN should identify local executables. Set BROWSER to chromium,
firefox or webkit. All browser requests stay inside the synthetic Studio fixture.
"""
import base64
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

from playwright.sync_api import expect, sync_playwright

from stemstudio_figure_review import render_geometry
from stemstudio_label_handoff import PHP, ROOT
from stemstudio_manual_parts import recovered
from stemstudio_outline import button, file_id, guarded
from stemstudio_plot_copy import load_questions


def sheet(browser):
    """Build a two-line scan with an extra handwritten response off the strokes."""
    blank = browser.new_page()
    blank.route('**/*', lambda r: r.abort())
    png = blank.evaluate("""()=>{
        const c=document.createElement('canvas');
        c.width=480; c.height=300;
        const g=c.getContext('2d');
        g.fillStyle='#faf9f5';g.fillRect(0,0,480,300);
        g.strokeStyle='#303030';g.lineWidth=3;
        g.moveTo(48,150);g.lineTo(432,150);
        g.moveTo(90,46);g.lineTo(390,254);g.stroke();
        g.font='19px sans-serif';g.fillStyle='#252525';
        g.fillText('P',22,156);g.fillText('Q',444,156);
        g.font='italic 22px serif';g.fillStyle='#213479';
        g.fillText('35°?',40,267);
        return c.toDataURL().split(',')[1];
    }""")
    blank.close()
    return base64.b64decode(png)


# Use the real native grader with a disposable image store and in-memory SQLite.
def native(item, png):
    with tempfile.TemporaryDirectory(prefix='studio-line-native-') as folder:
        stage = Path(folder)
        store = stage/'assessment/qimages'
        store.mkdir(parents=True)
        (store/(item['diagram']['id']+'.png')).write_bytes(png)
        (stage/'includes').mkdir()
        (stage/'assess2').symlink_to(ROOT/'assess2')
        (stage/"assessment/DecimalComparison.php").symlink_to(ROOT/"assessment/DecimalComparison.php")
        for src in (ROOT/'includes').glob('*.php'):
            dest = stage/'includes'/src.name
            if src.name in ('stemstudioauthor.php','stemstudiofigures.php','stemstudioverify.php'):
                shutil.copyfile(src,dest)
            else:
                dest.symlink_to(src)
        def run(reviewed, **extra):
            data = dict(item=dict(item,approved=reviewed),**extra)
            proc = subprocess.run([os.environ.get('PHP_BIN','php'),'-d','allow_url_fopen=0','-r',PHP],
                                  cwd=stage, input=json.dumps(data), capture_output=True, text=True)
            assert not proc.returncode, proc.stdout+proc.stderr
            return json.loads(proc.stdout)
        assert run(False)=={'needsReview':True}
        student = run(True)['html']
        assert item['diagram']['id'] in student and item['diagram']['alt'] in student
        assert item['diagram']['originalCrop']['id'] not in student
        assert item['referenceKey'] not in student and 'originalCrop' not in student
        assert run(True,responses={'qn0':item['number']})['scores']==[1]
        assert run(True,responses={'qn0':'78'})['scores']==[0]


def exercise(browser, width):
    mobile = width==320
    scan = sheet(browser)
    crop = dict(id=file_id(scan),alt='Handwritten response 35°?')
    item = dict(type='number',worksheetImport=True,title='Intersections',points=3,
                number='35',tolerance='1',referenceKey='Private acute angle calculation',
                prompt='Estimate the acute angle where the lines cross, in degrees.',
                approved=True,answerVerified=True,answerCheck='blind',answerSeal='stale',sourceCheck={'version':1},
                sourceWarning='Check the units. This image is a source crop. Check for visible answers.',diagram=crop)
    pinned = dict(item,title='Pinned answer',pin={'x':13,'y':14})
    assets = {'/assessment/qimages/'+crop['id']+'.png':scan}
    previews, commits = [], []
    fail_preview = True

    def render(request):
        nonlocal fail_preview
        assert request['id']=='geometry-diagram'
        assert set(request)<= {'id','params','preview'}
        assert item['referenceKey'] not in json.dumps(request) and crop['id'] not in json.dumps(request)
        params = request['params']
        png = render_geometry(params)
        if request.get('preview'):
            previews.append(params)
            if fail_preview:
                fail_preview = False
                return {'png':'invalid'}
            return {'png':base64.b64encode(png).decode()}
        commits.append(params)
        key = file_id(png)
        assets['/assessment/qimages/'+key+'.png'] = png
        return {'id':key}

    def load(question):
        page, saves, errors = load_questions(browser,width,[question,pinned],assets=assets,renderer=render)
        cards = page.locator('#studio-draft-questions > fieldset')
        expect(cards).to_have_count(2)
        expect(cards.last.get_by_text('Trace straight lines',exact=True)).to_have_count(0)
        return page, saves, errors, cards.first

    def activate(control):
        expect(control).to_be_enabled()
        if mobile:
            control.tap()
        else:
            control.focus()
            control.press('Enter')

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors and saves[-1][1]==pinned, errors
        return saves[-1][0]

    def fit():
        assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')

    def open_dialog():
        choices = card.locator('details.studio-redraw-types')
        if not choices.evaluate('el=>el.open'):
            activate(choices.locator('summary'))
        activate(button(choices,'Trace straight lines'))
        expect(dialog).to_be_visible()
        assert item['referenceKey'] not in dialog.inner_text()
        assert not guarded(page)
        fit()

    def tap(control,x,y):
        box = control.bounding_box()
        control.tap(position={'x':box['width']*x/480,'y':box['height']*y/300})

    page, saves, errors, card = load(item)
    dialog = page.get_by_role('dialog',name='Trace straight lines')
    hit = button(dialog,'Pick a printed line')
    start = button(dialog,'Move start of line')
    ax = dialog.get_by_label('A X',exact=True)
    ay = dialog.get_by_label('A Y',exact=True)
    bx = dialog.get_by_label('B X',exact=True)
    by = dialog.get_by_label('B Y',exact=True)
    keep = button(dialog,'Keep line')
    check = dialog.get_by_role('checkbox',name='I checked')
    alt = dialog.get_by_label('Image description for students')
    apply = button(dialog,'Apply line drawing')
    open_dialog()
    expect(hit).to_be_enabled()
    activate(hit)  # Ambiguous crossing in the center.
    expect(dialog).to_contain_text('No clear single line')
    expect(keep).to_have_count(0)
    assert not previews and not saves and not guarded(page)
    if mobile:
        tap(hit,150,150)
    else:
        for _ in range(9):
            hit.press('Shift+ArrowLeft')
        hit.press('Enter')
    expect(start).to_be_visible()
    assert abs(float(ax.input_value())-48)<3 and abs(float(bx.input_value())-432)<3
    assert guarded(page) and not previews
    fit()
    assert start.evaluate('el=>el.offsetWidth>=44 && el.offsetHeight>=44')
    px = float(ax.input_value())
    if not mobile:
        # A drag that is cancelled or interrupted must not move the endpoint.
        source = dialog.locator('section').first
        activate(button(source,'Zoom in'))
        start.scroll_into_view_if_needed()
        box = start.bounding_box()
        x,y = box['x']+box['width']/2,box['y']+box['height']/2
        page.mouse.move(x,y)
        page.mouse.down()
        page.mouse.move(x+36,y+24,steps=3)
        assert float(ax.input_value())>px+5
        page.keyboard.press('Escape')
        page.mouse.up()
        assert float(ax.input_value())==px and dialog.is_visible()
        page.mouse.move(x,y)
        page.mouse.down()
        page.mouse.move(x+33,y+12,steps=3)
        page.mouse.up()
        assert float(ax.input_value())>px+5
        activate(button(source,'Fit image'))
        ax.fill(str(px))
    start.press('ArrowRight')
    assert float(ax.input_value())==px+1
    start.press('Enter')
    expect(ax).to_be_focused()
    ax.fill('-2')
    activate(keep)
    expect(ax).to_be_focused()
    assert not previews
    ax.fill('48')
    ay.fill('150')
    bx.fill('432')
    by.fill('150')
    for key,name in [('A','P'),('B','Q')]:
        field = dialog.get_by_label('Name at '+key)
        expect(field).to_have_value('')
        field.fill(name)
    page.keyboard.press('Escape')
    expect(dialog.get_by_role('alert')).to_contain_text('Unsaved changes')
    activate(button(dialog,'Hide trace'))
    expect(start).to_have_count(0)
    activate(button(dialog,'Show trace'))
    activate(keep)
    expect(dialog).to_contain_text('Preview unavailable')
    expect(apply).to_be_disabled()
    activate(button(dialog,'Retry preview'))
    expect(check).to_be_enabled()
    expect(alt).to_have_value('')
    expect(apply).to_be_disabled()
    assert not commits and not saves

    activate(button(dialog,'Place two ends'))
    first = button(dialog,'Place end A')
    second = button(dialog,'Place end B')
    if mobile:
        tap(first,90,46)
    else:
        activate(first)
    expect(apply).to_be_disabled()
    if mobile:
        tap(second,390,254)
        assert abs(float(ax.input_value())-90)<4 and abs(float(by.input_value())-254)<4
    else:
        second.press('Shift+ArrowDown')
        second.press('Enter')
    expect(start).to_be_visible()
    for field,value in zip([ax,ay,bx,by],[432,150,48,150]):
        field.fill(str(value))
    activate(keep)
    expect(dialog).to_contain_text('already exists')
    for field,value in zip([ax,ay,bx,by],[90,46,390,254]):
        field.fill(str(value))
    activate(keep)
    expect(dialog).to_contain_text('2 kept lines')
    activate(button(dialog,'Undo'))
    expect(dialog).to_contain_text('1 kept line')
    activate(button(dialog,'Redo'))
    expect(dialog).to_contain_text('2 kept lines')
    alt.fill('Two lines intersect. P and Q mark the ends of the horizontal line.')
    expect(check).to_be_enabled()
    check.check()
    expect(apply).to_be_enabled()
    activate(button(dialog,'Edit line'))
    dialog.get_by_label('Line label').fill('s')
    activate(button(dialog,'Keep changes'))
    expect(check).not_to_be_checked()
    expect(check).to_be_enabled()
    check.check()
    alt.fill('Two lines intersect. P and Q mark the horizontal line. The other is labeled s.')
    expect(check).not_to_be_checked()
    expect(apply).to_be_disabled()
    check.check()
    fit()
    assert guarded(page) and not commits and not saves
    activate(apply)
    expect(dialog).to_have_count(0)
    current = saved()
    figure = current['diagram']
    assert len(commits)==1 and figure['params']==commits[0]==previews[-1]
    assert figure['originalCrop']==crop and figure['id']!=crop['id']
    assert figure['source']=='geometry-diagram' and '35' not in figure['alt']
    drawing = json.loads(figure['params']['diagram'])
    assert drawing['nodes']==dict(A1=[48,150],B1=[432,150],A2=[90,46],B2=[390,254])
    assert [l['text'] for l in drawing['labels']]==['P','Q']
    assert len(drawing['segments'])==2 and drawing['segments'][1]['label']=='s'
    assert all(not current.get(k) for k in ('approved','answerCheck','answerVerified','answerSeal','sourceCheck'))
    for key in ('prompt','points','type','number','tolerance','referenceKey'):
        assert item[key]==current[key]
    activate(page.locator('#studio-undo-draft'))
    assert saved()==item
    activate(page.locator('#studio-redo-draft'))
    assert saved()==current
    page.close()

    restored = recovered(current)
    assert restored['diagram']==figure
    native(restored,assets['/assessment/qimages/'+figure['id']+'.png'])
    page, saves, errors, card = load(restored)
    activate(card.get_by_text('Edit figure parameters',exact=True))
    quick = card.locator('.studio-geometry')
    point = quick.get_by_role('combobox',name='Point',exact=True)
    expect(point.locator('option')).to_have_count(4)
    point.select_option('B2')
    expect(quick.get_by_label('Point X')).to_have_value('390')
    quick.get_by_label('Point X').fill('398.5')
    quick.get_by_label('Line style').select_option('dashed')
    quick.get_by_label('Arrowheads').select_option('end')
    card.get_by_label('Diagram label 1',exact=True).fill('R')
    expect(card.get_by_text('Preview · not applied',exact=True)).to_be_visible()
    activate(button(card,'Apply figure changes'))
    edited = saved()
    latest = json.loads(edited['diagram']['params']['diagram'])
    assert latest['nodes']['B2']==[398.5,254] and latest['nodes']['B1']==[432,150]
    assert latest['segments'][1]['style']=='dashed' and latest['segments'][1]['arrows']=='end'
    assert latest['labels'][0]['text']=='R' and edited['diagram']['originalCrop']==crop
    activate(button(card,'Compare with worksheet image'))
    compare = page.get_by_role('dialog',name='Compare worksheet and redraw')
    expect(compare.locator('img')).to_have_count(2)
    activate(button(compare,'Restore worksheet image'))
    original = saved()
    assert original['diagram']==crop and original['number']==item['number'] and not original.get('approved')
    assert assets['/assessment/qimages/'+crop['id']+'.png']==scan
    revision = len(saves)
    page.evaluate('HTMLCanvasElement.prototype.getContext=()=>null')
    dialog = page.get_by_role('dialog',name='Trace straight lines')
    open_dialog()
    expect(dialog).to_contain_text('Automatic matching unavailable')
    expect(button(dialog,'Pick a line')).to_be_disabled()
    activate(button(dialog,'Place end A'))
    activate(button(dialog,'Cancel'))
    expect(dialog).to_have_count(0)
    assert len(saves)==revision and not errors, errors

    # A teacher can draw manually even with canvas readback unavailable.
    # Ignore a late render for a question that has since been replaced.
    open_dialog()
    first = button(dialog,'Place end A')
    second = button(dialog,'Place end B')
    activate(first)
    second.press('Shift+ArrowLeft')
    second.press('Enter')
    activate(button(dialog,'Keep line'))
    dialog.get_by_label('Image description for students').fill('A short horizontal segment.')
    dialog.get_by_role('checkbox',name='I checked').check()
    waiting = []
    page.route('**/*action=renderFigure',lambda route: waiting.append(route))
    with page.expect_request('**/*action=renderFigure'):
        activate(button(dialog,'Apply line drawing'))
    card.evaluate('el=>el.remove()')
    assert len(waiting)==1
    waiting.pop().fulfill(json={'id':figure['id']})
    expect(dialog).to_contain_text('question changed')
    expect(button(dialog,'Apply line drawing')).to_be_disabled()
    activate(button(dialog,'Cancel'))
    expect(dialog).to_have_count(0)
    assert len(saves)==revision and not errors, errors
    page.close()
    print(width,'px printed and manual lines, review, verSHion, PHP grade, re-edit and rollback passed')


if __name__=='__main__':
    if not os.environ.get('VERSHION_BIN'):
        raise SystemExit('Set VERSHION_BIN to the local verSHion renderer.')
    with sync_playwright() as pw:
        browser = getattr(pw,os.getenv('BROWSER','chromium')).launch()
        for width in [320,1180]:
            exercise(browser,width)
        browser.close()
