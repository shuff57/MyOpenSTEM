"""Round-trip a static worksheet crop through Studio, preview and native grading."""
import json
import os
import secrets
import subprocess
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_label_handoff import PHP, ROOT
from stemstudio_plot_copy import load_questions


# The PHP runner may have its own temporary qimages directory. Use a fresh
# name and exclusive creation, then remove only the fixture this call wrote.
PHOTO = ROOT/'img/studio/cell-diagram.png'
ID = 'studio-'+secrets.token_hex(32)
FIXTURE = r"""
$id=$input['item']['diagram']['id'];
if (!preg_match('/^studio-[a-f0-9]{64}$/D',$id)) throw new RuntimeException('Bad test asset');
$file='assessment/qimages/'.$id.'.png';
$fp=fopen($file,'xb');
if (!$fp) throw new RuntimeException('Existing file');
register_shutdown_function(static fn()=>unlink($file));
fwrite($fp,file_get_contents('img/studio/cell-diagram.png'));
fclose($fp);
if (isset($input['preview'])) {
    $input['item']['approved']=true;
    echo json_encode(['check'=>stemStudioCheckDraft($DBH,['questions'=>[$input['item']]],true)[0]],JSON_THROW_ON_ERROR);
    exit;
}
"""


def engine(item, **options):
    php = PHP.replace('$draft=stemStudioNormalizeDraft', FIXTURE+'$draft=stemStudioNormalizeDraft')
    return json.loads(subprocess.check_output([os.environ.get('PHP_BIN','php'),'-r',php],
        cwd=ROOT, input=json.dumps(dict(item=item, **options)),text=True))


def teacher(browser, width, item):
    page, saves, errors = load_questions(browser,width,[item],
        assets={'/assessment/qimages/'+ID+'.png':PHOTO}, preview=lambda q:engine(q,preview=True))
    page.set_default_timeout(30000)
    assert not errors, errors
    page.add_script_tag(path=str(ROOT/'javascript/stemstudio-labels.js'))
    # Studio loads its modules and fetches the draft after page navigation.
    expect(page.locator('.studio-board img')).to_be_visible(timeout=30000)
    page.get_by_role('checkbox',name='Live preview').uncheck()
    return page, saves, errors


def protect_blanks(browser):
    item=dict(type='multipart',worksheetImport=True,approved=True,points=2,
        diagram=dict(id=ID,alt='A plant cell'),prompt='Use the diagram.',
        parts=[dict(type='essay',points=1,prompt='A __ and B [blank]',referenceKey='8'),
               dict(type='essay',points=1,prompt='C ___')])
    page,saves,errors=teacher(browser,320,item)
    page.get_by_role('button',name='Convert written answers').click()
    form=page.get_by_role('dialog',name='Convert written answers')
    mode=form.get_by_label('Grading for part 1')
    for kind in ('number','string'):
        mode.select_option(kind)
        expect(form.get_by_role('alert')).to_be_empty()
        form.get_by_role('button',name='Apply answers').click()
        expect(form.get_by_role('alert')).to_contain_text('several blanks')
        expect(mode).to_be_focused()
    form.get_by_role('button',name='Cancel').click()
    expect(page.get_by_label('I checked the source')).to_be_checked()
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    assert not saves and not errors
    page.close()


def restore_scan(browser,width,item):
    # The same exercise can have a fresh drawing and an older worksheet
    # image. A saved pin on the redraw is invalid on the original.
    drawing='studio-'+secrets.token_hex(32)
    saved={**item,'diagram':dict(id=drawing,alt='Cell drawing',source='geometry-diagram',
        params={},originalCrop=item['diagram'],allowPartialPins=True),
        'parts':[item['parts'][0],dict(item['parts'][1],pin=dict(x=66,y=35,width=20)),item['parts'][2]]}
    assets={'/assessment/qimages/'+ID+'.png':PHOTO,
            '/assessment/qimages/'+drawing+'.png':ROOT/'img/studio/geometry-diagram.png'}
    html=engine(saved)['html']
    assert ID not in html and 'Private' not in html and drawing in html
    for reopen in (False,True):
        page,saves,errors=load_questions(browser,width,[saved],assets=assets)
        sync=page.locator('#studio-sync')
        compare=page.get_by_role('button',name='Compare with worksheet image')
        launch=page.get_by_role('button',name='Review scanned blanks…')
        expect(compare).to_be_visible()
        expect(launch).to_be_hidden()
        compare.click()
        dialog=page.get_by_role('dialog',name='Compare worksheet and redraw')
        expect(dialog).to_contain_text('clears answer positions')
        assert 'Private' not in dialog.inner_html()
        dialog.get_by_role('button',name='Restore worksheet image').click()
        expect(sync).to_have_text('Saved')
        restored=saves[-1][0]
        assert restored['diagram']==item['diagram'] and restored['parts']==item['parts']
        assert restored['responseLayout']==item['responseLayout'] and not restored.get('approved')
        expect(launch).to_be_visible()
        if reopen:
            assert engine(restored)=={'needsReview':True}
        else:
            page.locator('#studio-undo-draft').click()
            expect(sync).to_have_text('Saved')
            assert saves[-1][0]==saved
            expect(launch).to_be_hidden()
            expect(compare).to_be_visible()
            saved=saves[-1][0]
        assert not errors,errors
        page.close()
    return restored


def scanned_positions(browser, width):
    item=dict(type='multipart',worksheetImport=True,approved=True,points=5,sourcePage=1,
        diagram=dict(id=ID,alt='A plant cell'),prompt='Study the specimen.',
        parts=[dict(type='essay',points=2,prompt='Explain your method.',referenceKey='Private method'),
               dict(type='number',points=1,prompt='Count the structures.',number='7',tolerance='0'),
               dict(type='string',points=2,prompt='Name the outer layer ___',blankanswer='Private label')],
        responseLayout=dict(owner=2,cropId=ID,figureBox=[100,100,900,900],
            fields=[dict(kind='written',box=[]),dict(kind='value',box=[170,200,330,300]),dict(kind='label',box=[])]))
    restored=restore_scan(browser,width,item)
    item={**restored,'approved':True}
    html=engine(item)['html']
    assert html.count('Figure for Part 2')==1 and 'Private' not in html
    page,saves,errors=teacher(browser,width,item)
    sync=page.locator('#studio-sync')
    approval=page.get_by_label('I checked the source')
    scope=page.get_by_label('Figure applies to')
    expect(scope).to_have_value('2')
    launch=page.get_by_role('button',name='Review scanned blanks…')
    launch.click()
    dialog=page.get_by_role('dialog',name='Review scanned blanks')
    expect(dialog).to_be_visible()
    assert 'Private' not in dialog.inner_html()
    expect(dialog).to_contain_text('Staying below the image · 1, 3')
    expect(dialog).to_contain_text('Part 2 · Count the structures.')
    target=dialog.locator('[data-marker="2"]')
    expect(target).to_be_visible()
    assert target.evaluate('e=>[e.style.left,e.style.top]')==['18.75%','18.75%']
    use=dialog.get_by_role('button',name='Use suggested pins')
    expect(use).to_be_disabled()
    dialog.get_by_role('button',name='Zoom in').click()
    dialog.get_by_label('Check position').select_option('p1')
    expect(target).to_be_in_viewport()
    assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    page.keyboard.press('Escape')
    expect(launch).to_be_focused()
    expect(approval).to_be_checked()
    assert not saves
    launch.press('Enter')
    dialog.get_by_role('checkbox').check()
    use.click()
    expect(sync).to_have_text('Saved')
    expect(approval).not_to_be_checked()
    expect(launch).to_be_hidden()
    placed=saves[-1][0]
    assert placed['diagram']['allowPartialPins'] is True
    assert placed['parts'][1]['pin']==dict(x=18.75,y=18.75,width=20)
    for i in (0,2):
        assert placed['parts'][i]==item['parts'][i]
    assert engine(placed)=={'needsReview':True}
    placed={**placed,'approved':True}
    html=engine(placed)['html']
    assert html.count('Figure for Part 2')==1 and 'Private' not in html
    scores=engine(placed,responses=dict(qn1001='7',qn1002='Wrong'))
    assert list(map(float,scores['raw'][1:]))==[1,0] and float(scores['scores'][1])==.2
    page.locator('#studio-undo-draft').click()
    expect(sync).to_have_text('Saved')
    assert saves[-1][0]==item
    expect(launch).to_be_visible()
    scope.select_option('1')
    expect(sync).to_have_text('Saved')
    expect(launch).to_be_hidden()
    expect(approval).not_to_be_checked()
    assert 'Figure for Part 1' in engine({**saves[-1][0],'approved':True})['html']
    scope.select_option('0')
    expect(sync).to_have_text('Saved')
    expect(launch).to_be_visible()
    assert 'Figure for Part' not in engine({**saves[-1][0],'approved':True})['html']
    assert not errors, errors
    page.close()


def exercise(browser,width):
    item=dict(type='multipart',worksheetImport=True,approved=True,points=10,sourcePage=1,
        diagram=dict(id=ID,alt='A plant cell'),prompt='Use the diagram.',
        parts=[dict(type='essay',points=4,prompt='Explain.',rubric='Give evidence | 4',referenceKey='Private reasoning'),
               dict(type='essay',points=3,prompt='Length in cm',referenceKey='7'),
               dict(type='essay',points=1,prompt='Name the tissue. [blank]',referenceKey='Private tissue'),
               dict(type='string',points=2,prompt='Name this structure ___',blankanswer='Private label')])
    page,saves,errors=teacher(browser,width,item)
    sync=page.locator('#studio-sync')
    undo=page.locator('#studio-undo-draft')
    approval=page.get_by_label('I checked the source')
    convert=page.get_by_role('button',name='Convert written answers')
    convert.press('Enter')
    form=page.get_by_role('dialog',name='Convert written answers')
    expect(form.get_by_label('Grading for part 1')).to_have_count(0)
    submit=form.get_by_role('button',name='Apply answers')
    submit.click()
    expect(approval).to_be_checked()
    expect(undo).to_be_disabled()
    convert.click()
    form.get_by_label('Grading for part 2').select_option('number')
    form.get_by_label('Grading for part 3').select_option('string')
    answer=form.get_by_label('Answer for part 3')
    answer.fill('two\nanswers')
    submit.click()
    expect(form).to_be_visible()
    answer.fill('Private tissue')
    submit.click()
    expect(form).to_have_count(0)
    expect(approval).not_to_be_checked()
    choice=page.get_by_role('combobox',name='Place answer')
    expect(choice).to_be_focused()
    expect(choice.locator('option')).to_have_text(['Part 2','Part 3','Part 4'])
    expect(page.locator('.studio-pin-prompt')).to_have_text('Length in cm')
    left=page.get_by_label('Left (%)',exact=True)
    top=page.get_by_label('Top (%)',exact=True)
    size=page.get_by_label('Width (%)',exact=True)
    preview=page.get_by_role('button',name='Preview answer placement')
    expect(size).to_be_disabled()
    guide=page.locator('.studio-pin-width')
    expect(guide).to_be_hidden()
    left.fill('14')
    top.fill('20')
    size.fill('30')
    second=page.get_by_role('button',name='Answer 2',exact=True)
    second.press('ArrowRight')
    expect(left).to_have_value('15')
    expect(size).to_have_value('30')
    expect(guide).to_be_visible()
    assert guide.evaluate('el=>el.style.width==="30%" && el.style.left==="0%"')
    choice.select_option('3')
    expect(guide).to_be_hidden()
    left.fill('81')
    top.fill('72')
    size.fill('32')
    size.fill('75')
    expect(size).to_have_attribute('aria-invalid','true')
    size.blur()
    expect(size).to_have_value('32')
    expect(preview).to_be_disabled()
    page.get_by_role('button',name='Leave unplaced answers below').press('Space')
    expect(sync).to_have_text('Saved')
    question=saves[-1][0]
    assert question['parts'][0]==item['parts'][0] and not question['approved']
    assert question['parts'][1]['pin']==dict(x=15,y=20,width=30)
    assert question['parts'][3]['pin']==dict(x=81,y=72,width=32)
    assert question['parts'][2]['blankanswer']=='Private tissue' and question['parts'][2]['prompt']=='Name the tissue. ___'
    assert question['diagram']['allowPartialPins'] is True
    assert engine(question)=={'needsReview':True}
    approval.check()
    expect(sync).to_have_text('Saved')
    approved=saves[-1][0]
    assert approved['approved'] is True
    assert not errors, errors
    page.close()

    page,saves,errors=teacher(browser,width,approved)
    sync=page.locator('#studio-sync')
    approval=page.get_by_label('I checked the source')
    choice=page.get_by_role('combobox',name='Place answer')
    choice.select_option('1')
    size=page.get_by_label('Width (%)',exact=True)
    expect(size).to_have_value('30')
    expect(approval).to_be_checked()
    review=page.get_by_role('button',name='Check answers with figure')
    review.press('Enter')
    keys=page.get_by_role('dialog',name='Check answers with figure')
    expect(keys.get_by_role('heading')).to_be_focused()
    expect(keys.get_by_label('Correct number')).to_have_value('7')
    keys.get_by_role('button',name='Zoom in').press('Space')
    expect(keys.get_by_role('region',name='Figure preview')).to_be_focused()
    page.keyboard.press('Escape')
    expect(review).to_be_focused()
    expect(approval).to_be_checked()
    launch=page.get_by_role('button',name='Preview answer placement')
    launch.press('Enter')
    preview=page.get_by_role('dialog',name='Preview answer placement')
    expect(preview.get_by_role('heading')).to_be_focused()
    expect(preview.locator('.studio-answer-pin')).to_have_count(2,timeout=30000)
    assert 'Private' not in preview.inner_html()
    assert preview.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    trial=preview.locator('.studio-answer-pin input').first
    trial.fill('Test entry')
    preview.locator('.studio-answer-layout').press('Space')
    expect(trial).to_have_value('Test entry')
    page.keyboard.press('Escape')
    expect(launch).to_be_focused()
    expect(approval).to_be_checked()
    expect(page.locator('#studio-undo-draft')).to_be_disabled()
    assert not saves
    size.fill('40')
    expect(approval).not_to_be_checked()
    page.get_by_role('button',name='Move this answer below').click()
    expect(sync).to_have_text('Saved')
    assert 'pin' not in saves[-1][0]['parts'][1]
    assert saves[-1][0]['parts'][3]==approved['parts'][3]
    page.locator('#studio-undo-draft').click()
    expect(sync).to_have_text('Saved')
    assert saves[-1][0]['parts'][1]['pin']['width']==40
    choice.select_option('3')
    # A shared anchor is ambiguous in every layout, even with different
    # field widths. The native compiler must reject it before rendering.
    left=page.get_by_label('Left (%)',exact=True)
    left.fill('15')
    page.get_by_label('Top (%)',exact=True).fill('20')
    expect(sync).to_have_text('Saved')
    parts=saves[-1][0]['parts']
    assert parts[1]['pin']==dict(x=15,y=20,width=40) and parts[3]['pin']==dict(x=15,y=20,width=32)
    summary=page.locator('#studio-worksheet-review > summary')
    expect(summary).to_contain_text('1 figure to check')
    launch.press('Enter')
    expect(preview).to_contain_text('Answer pins for parts 2 and 4 share the same position. Move one of the pins.')
    expect(preview.locator('.studio-answer-pin, .studio-pin-number')).to_have_count(0)
    assert 'Private' not in preview.inner_html()
    page.keyboard.press('Escape')
    expect(launch).to_be_focused()
    # Distinct anchors can still produce overlapping rectangles. Keep both
    # widths and the same height so the preview must use the numbered list.
    left.fill('25')
    expect(summary).not_to_contain_text('figure to check')
    expect(sync).to_have_text('Saved')
    moved=saves[-1][0]
    assert not moved['approved'] and moved['parts'][:3]==parts[:3]
    assert moved['parts'][3]==dict(parts[3],pin=dict(x=25,y=20,width=32))
    launch.press('Enter')
    expect(preview).to_contain_text('Some fields overlap',timeout=30000)
    expect(preview.locator('.studio-pin-number')).to_have_text(['2','4'])
    assert preview.locator('.studio-pin-number').evaluate_all(
        'markers=>markers.map(m=>[m.style.left,m.style.top])')==[['15%','20%'],['25%','20%']]
    assert 'Private' not in preview.inner_html()
    page.keyboard.press('Escape')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not errors, errors
    page.close()

    # Exercise the real student inputs. Mixed layouts may differ from the
    # grading order, so use the IDs and the form, never positional indexing.
    student=browser.new_page(viewport={'width':width,'height':850},has_touch=width<500)
    student.route('**/*',lambda route:route.fulfill(path=PHOTO) if urlsplit(route.request.url).path.endswith(ID+'.png') else route.abort())
    result=engine(approved)
    assert 'Private' not in json.dumps(result)
    student.set_content('<base href="https://studio.test/"><form>'+result['html']+'</form>')
    student.add_script_tag(path=str(ROOT/'javascript/stemstudio-labels.js'))
    expect(student.locator('.studio-answer-pin strong')).to_have_text(['2','4'])
    expect(student.locator('.studio-pin-number')).to_have_count(0)
    assert student.locator('.studio-answer-pin').evaluate_all('''pins=>pins.every(el=>{
        const image=el.parentElement.querySelector('img').getBoundingClientRect();
        const box=el.getBoundingClientRect(), input=el.querySelector('input').getBoundingClientRect();
        return Math.abs(box.width/image.width*100-parseFloat(el.style.width))<.1 &&
            box.left>=image.left-1 && box.right<=image.right+1 && input.left>=box.left && input.right<=box.right;
    })''')
    student.locator('#qn1001').fill('7')
    student.locator('#qn1003').fill('Private label')
    student.locator('.studio-answer-layout').click()
    expect(student.locator('.studio-pin-number')).to_have_text(['2','4'])
    student.get_by_role('button',name='Go to answer 4').press('Enter')
    expect(student.locator('#qn1003')).to_be_focused()
    student.locator('#qn1002').fill('Private label')
    answers=student.locator('form').evaluate('f=>Object.fromEntries(new FormData(f))')
    scores=engine(approved,responses=answers)
    assert list(map(float,scores['raw'][1:]))==[1,0,1] and list(map(float,scores['scores'][1:]))==[.3,0,.2]
    # Large fields on a crowded crop must start in the navigable fallback
    # even below the six-pin cutoff. A student's explicit layout choice wins.
    for i, x in [(1,45),(3,55)]:
        approved['parts'][i]['pin']=dict(x=x,y=55,width=46)
    student.locator('form').evaluate('(form,html)=>form.innerHTML=html',engine(approved)['html'])
    expect(student.locator('.studio-pin-number')).to_have_text(['2','4'])
    target=student.locator('#qn1001')
    student.get_by_role('button',name='Go to answer 2').press('Enter')
    expect(target).to_be_focused()
    target.fill('7')
    student.locator('.studio-answer-layout').press('Enter')
    student.evaluate('''async()=>{dispatchEvent(new Event('resize'));await new Promise(requestAnimationFrame)}''')
    expect(student.locator('.studio-pin-number')).to_have_count(0)
    expect(target).to_have_value('7')
    student.close()
    print(width,'px crop conversion, partial placement, approval, preview, undo and native scoring passed')


if __name__=='__main__':
    expect.set_options(timeout=15000)
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        protect_blanks(browser)
        for width in (320,1180):
            scanned_positions(browser,width)
            exercise(browser,width)
        browser.close()
