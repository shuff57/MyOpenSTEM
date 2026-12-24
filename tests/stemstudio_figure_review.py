"""Offline review of a worksheet redraw with the actual Studio page and a local API fixture.

PHP_BIN=php python3 tests/stemstudio_figure_review.py
Set VERSHION_BIN to the local renderer to check real preview and saved PNGs.
"""
import base64
import copy
import json
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html


def render_geometry(params):
    if not os.environ.get('VERSHION_BIN'):
        return (ROOT/'img/studio/geometry-diagram.png').read_bytes()
    with TemporaryDirectory(prefix='studio-geometry-') as work:
        output = Path(work)/'render.png'
        env = dict(PATH='/usr/bin:/bin', HOME=work, VERSHION_STORE_DIR=work,
                   CHEAPIMPORT_CLIP_CHECK='1', VERSHION_AI_PARALLEL='1',
                   VERSHION_RENDER_FIG='geometry-diagram', VERSHION_FIG_PARAMS=json.dumps(params),
                   VERSHION_OUT=str(output))
        subprocess.run([Path(os.environ['VERSHION_BIN']).resolve()], cwd=work, env=env,
                       stdout=subprocess.DEVNULL, check=True, timeout=15)
        png = output.read_bytes()
        assert png.startswith(b'\x89PNG\r\n\x1a\n')
        return png


def exercise(browser, width, html, prism=False, thermometer=False):
    mobile = width < 500
    page = browser.new_page(viewport={'width': width, 'height': 830}, has_touch=mobile)
    page.set_default_timeout(5000)
    errors, saves, requests = [], [], []
    previews, pending, commits = [], [], []
    rendered = {}
    page.on('pageerror', lambda error: errors.append(str(error)))
    original, proposal, edited, marks = ['studio-'+c*64 for c in 'abcd']
    crop = {'id': original, 'alt': 'Worksheet triangle'}
    geometry = {'nodes':{'A':[65,235],'B':[185,45],'C':[325,235],
                         'low':[30,235],'high':[30,45],**{f'P{i}':[i,100] for i in range(195)}},
                'segments':[{'from':'A','to':'B'}, {'from':'B','to':'C','ticks':2,'color':'#334455'},
                            {'from':'C','to':'A','style':'dashed','label':'Base'}],
                'labels':[{'text':'P','node':'B','offset':[0,-14]}],
                'scales':[{'from':'low','to':'high','start':0,'end':50,'minor':5,'major':10,
                           'side':'right','fill':'#2191c6','column_width':15,'level':15}]}
    drawing = {'id': proposal, 'source': 'geometry-diagram', 'alt': 'Previous description',
               'params': {'diagram': json.dumps(geometry)}}
    item = dict(worksheetImport=True, type='number', title='Triangle', prompt='Find the missing length.',
                number='12', points=3, approved=True, answerVerified=True, answerCheck='blind',
                answerSeal='stale', sourceCheck={'version': 1},
                sourceWarning='Check the units. This image is a source crop. Check for visible answers.',
                pin={'x':20,'y':30}, diagram={**crop, 'labels':'cm, mm'})
    annotated = {**item, 'diagram': {'id': marks, 'alt': 'Values', 'markup': {'original': original, 'layers': []}}}
    if prism:
        item=dict(worksheetImport=True,type='multipart',title='Prism',
            prompt='Find the volume and surface area of the triangular prism.\n3 cm\n4 cm\n5 cm\n7 cm',
            referenceKey='Volume: 42 cm³; Surface area: 96 cm².',points=2,approved=True,diagram=crop,
            parts=[dict(type='number',prompt=key,number=value,points=1)
                   for key,value in [('Volume','42'),('Surface area','96')]])
    if thermometer:
        item=dict(worksheetImport=True,type='number',title='Thermometer',
            prompt='Write the temperature shown on each thermometer.\n___ °C',
            number='-23',points=2,approved=True,answerVerified=True,diagram=crop)
    content = {'title':'Geometry', 'questions':[item,annotated]}
    source = (ROOT/'img/studio/coordinate-grid.png').read_bytes()
    render = render_geometry(drawing['params'])
    missing = not prism
    engine = True

    def respond(route):
        req = route.request
        url = urlsplit(req.url)
        if url.path == '/course/stemstudio.php':
            body = html.replace(b'data-redraw="0"', b'data-redraw="1"')
            if engine:
                body = body.replace(b'data-engine="0"', b'data-engine="1"')
            else:
                body = body.replace(b'data-engine="1"', b'data-engine="0"')
            return route.fulfill(content_type='text/html', body=body)
        if url.path.startswith('/assessment/qimages/'):
            name = Path(url.path).stem
            assert name in (original, proposal, edited, marks)
            if name == proposal and missing:
                return route.fulfill(status=404, body='Missing image')
            return route.fulfill(content_type='image/png', body=source if name == original else rendered.get(name,render))
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else content, 'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[], 'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            if action == 'autosave':
                payload = req.post_data_json
                assert payload['revision'] == len(saves)
                saves.append(payload['draft'])
                return route.fulfill(json={'revision': len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check': {'points': 3, 'seeds': [1], 'html': 'Preview'}})
            if action == 'prismDrawing' and prism:
                payload=req.post_data_json
                assert payload == {k:item[k] for k in ('prompt','referenceKey')}
                script = ('require "includes/worksheetprism.php"; $p=json_decode(stream_get_contents(STDIN),true);'
                          'echo json_encode(stemStudioPrismDrawing($p["prompt"],$p["referenceKey"]));')
                data=json.loads(subprocess.check_output([os.environ.get('PHP_BIN','php'),'-r',script],
                    input=json.dumps(payload).encode(),cwd=ROOT))
                rendered[proposal]=render_geometry(data['params'])
                return route.fulfill(json={'diagram':dict(data,id=proposal)})
            if action == 'redrawCrop':
                requests.append(req.post_data_json)
                assert req.post_data_json == {'id': original}
                return route.fulfill(json={'diagram': drawing if len(requests)>1 else None,
                    'usage': {'total':0, 'latest':0, 'calls':0}})
            if action == 'renderFigure':
                assert req.post_data_json['id'] == drawing['source']
                diagram = json.loads(req.post_data_json['params']['diagram'])
                png = render_geometry(req.post_data_json['params'])
                if req.post_data_json.get('preview'):
                    previews.append(diagram)
                    rendered['preview'] = png
                    if len(previews) == 1:
                        pending.append(route)
                        return
                    return route.fulfill(json={'png':base64.b64encode(png).decode()})
                commits.append(diagram)
                rendered[edited] = png
                return route.fulfill(json={'id':edited})
            errors.append(action)
            return route.abort()
        asset = (ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    def button(scope, name):
        return scope.get_by_role('button', name=name, exact=True)

    def click(scope, name):
        control = button(scope, name)
        control.tap() if mobile else control.click()

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert saves[-1]['questions'][1] == annotated and not errors, errors
        return saves[-1]['questions'][0]

    page.route('**/*',respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards = page.locator('#studio-draft-questions > fieldset')
    card = cards.first
    kind = card.locator('.studio-figure-type')
    review = card.get_by_label('I checked the source')
    compare = page.get_by_role('dialog', name='Compare worksheet and redraw')
    expect(kind).to_contain_text('Worksheet image')
    if thermometer:
        dialog=page.get_by_role('dialog',name='Match thermometer scale')
        click(card,'Build editable thermometer')
        use=button(dialog,'Use redraw')
        expect(dialog).to_contain_text('-23 °C')
        bottom=dialog.get_by_label('Bottom value')
        top=dialog.get_by_label('Top value')
        # A late render must never activate a now-invalid drawing.
        expect(use).to_be_disabled()
        with page.expect_request('**/*action=renderFigure'):
            top.fill('30')
        bottom.fill('-10')
        expect(dialog.get_by_role('status')).to_contain_text('include the answer')
        pending.pop().fulfill(json={'png':base64.b64encode(rendered['preview']).decode()})
        expect(use).to_be_disabled()
        bottom.fill('-30')
        expect(use).to_be_enabled()
        assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        assert not commits and not saves
        click(dialog,'Keep worksheet image')
        expect(review).to_be_checked()
        click(card,'Build editable thermometer')
        bottom.fill('-30')
        top.fill('30')
        expect(use).to_be_enabled()
        click(dialog,'Use redraw')
        expect(kind).to_contain_text('Editable geometry')
        updated=saved()
        assert updated['diagram']['originalCrop']==crop
        assert updated['number']==item['number'] and not updated.get('approved')
        assert '-23' not in updated['diagram']['alt'] and not requests
        scale=commits[0]['scales'][0]
        assert (scale['level'],scale['start'],scale['end'])==(-23,-30,30)
        page.reload()
        card.get_by_text('Edit figure parameters',exact=True).click()
        level=card.get_by_label('Liquid level 1')
        expect(level).to_have_value('-23')
        level.fill('-19')
        click(card,'Apply figure changes')
        expect(review).to_be_disabled()
        expect(card.get_by_label('Correct number')).to_have_value('-23')
        click(card,'Use reading as answer')
        expect(review).to_be_enabled()
        expect(review).not_to_be_checked()
        assert saved()['number']=='-19'
        expect(card).to_contain_text('Exact tick required')
        card.get_by_text('Units and precision',exact=True).click()
        tolerance=card.get_by_label('Absolute tolerance')
        tolerance.fill(str(scale['minor']))
        expect(card).to_contain_text('adjacent tick')
        expect(review).to_be_enabled()
        assert saved()['tolerance']==str(scale['minor'])
        page.reload()
        expect(card).to_contain_text('adjacent tick')
        card.get_by_text('Units and precision',exact=True).click()
        tolerance.fill('')
        expect(card).to_contain_text('Exact tick required')
        assert saved().get('tolerance','')==''
        card.get_by_label('Correct number').fill('-23')
        expect(review).to_be_disabled()
        click(card,'Compare with worksheet image')
        click(compare,'Restore worksheet image')
        expect(kind).to_contain_text('Worksheet image')
        assert saved()['diagram']==crop and not requests and not errors
        page.close()
        print(width,'px signed thermometer, invalidation, compare, edit and restore passed')
        return
    if prism:
        click(card,'Build editable prism')
        expect(compare).to_contain_text('Editable geometry')
        assert not saves and not requests
        click(compare,'Use redraw')
        expect(kind).to_contain_text('Editable geometry')
        updated=saved()
        assert updated['diagram']['originalCrop']==crop and updated['parts']==item['parts']
        assert updated['diagram']['source']=='geometry-diagram' and not updated.get('approved')
        assert 'not to scale' in updated['diagram']['alt']
        page.reload()
        click(card,'Compare with worksheet image')
        click(compare,'Restore worksheet image')
        expect(kind).to_contain_text('Worksheet image')
        assert saved()['diagram']==crop and not requests and not errors
        page.close()
        print(width, 'px local prism, comparison, review reset and restore passed')
        return
    expect(cards.last.locator('.studio-figure-type')).to_contain_text('Annotated image')
    expect(button(cards.last,'Redraw crop with AI')).to_have_count(0)
    expect(button(card,'Regenerate figure')).to_have_count(0)
    click(card,'Redraw crop with AI')
    expect(page.locator('#studio-message')).to_contain_text('Original retained')
    expect(review).to_be_checked()
    assert not saves
    click(card,'Redraw crop with AI')
    expect(compare.get_by_role('status')).to_contain_text('Could not display both images')
    expect(button(compare,'Use redraw')).to_be_disabled()
    click(compare,'Keep worksheet image')
    missing = False
    click(card,'Review redraw')
    expect(button(compare,'Use redraw')).to_be_enabled()
    images = compare.locator('img')
    assert [Path(s).stem for s in images.evaluate_all('els=>els.map(i=>i.src)')] == [original, proposal]
    left = compare.get_by_role('group', name='Worksheet image')
    right = compare.get_by_role('group', name='Proposed redraw')
    expect(right).to_contain_text('Editable geometry')
    expect(compare).to_contain_text('clears answer positions')
    assert (left.bounding_box()['y'] < right.bounding_box()['y']) == mobile
    click(left, 'Zoom in')
    assert left.locator('.studio-enlarged').evaluate('el=>el.scrollWidth>el.clientWidth')
    assert compare.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    click(left, 'Fit figure')
    page.keyboard.press('Escape')
    expect(compare).to_have_count(0)
    expect(review).to_be_checked()
    expect(card.get_by_label('Answer 1',exact=True)).to_be_visible()
    assert len(requests)==2 and not saves
    click(card,'Review redraw')
    click(compare,'Use redraw')
    expect(kind).to_contain_text('Editable geometry')
    expect(review).not_to_be_checked()
    changed = saved()
    assert changed['diagram'] == {**drawing, 'alt':crop['alt'], 'labels':'cm, mm', 'originalCrop':crop}
    assert 'Check the units.' in changed['sourceWarning']
    assert 'source crop' not in changed['sourceWarning'] and 'visible answers' in changed['sourceWarning']
    assert not any(changed.get(k) for k in ('approved','answerVerified','answerCheck','answerSeal','sourceCheck','pin'))

    page.reload()
    review.check()
    assert saved()['approved']
    revision = len(saves)
    card.get_by_text('Edit figure parameters',exact=True).click()
    quick = card.locator('.studio-geometry')
    point = quick.get_by_role('combobox',name='Point',exact=True)
    x, y = [quick.get_by_label('Point '+axis) for axis in 'XY']
    segment = quick.get_by_role('combobox',name='Segment',exact=True)
    segment_label = quick.get_by_label('Segment label')
    style = quick.get_by_label('Line style')
    arrows = quick.get_by_label('Arrowheads')
    level = card.get_by_label('Liquid level 1',exact=True)
    label = card.get_by_label('Diagram label 1',exact=True)
    raw = card.get_by_label('Diagram JSON',exact=True)
    expect(point.locator('option')).to_have_count(200)
    expect(quick.locator('input[type=number]')).to_have_count(2)
    assert quick.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    point.select_option('C')
    expect(x).to_have_value('325')
    expect(segment).to_have_value('1')
    x.fill('')
    point.select_option('A')
    expect(point).to_have_value('C')
    click(card,'Apply figure changes')
    assert not commits and not previews
    # A late preview must not resurrect a discarded edit.
    with page.expect_request('**/*action=renderFigure'):
        x.fill('292.5')
    click(card,'Reset changes')
    assert len(pending)==1 and previews[0]['nodes']['C']==[292.5,235]
    with page.expect_response('**/*action=renderFigure'):
        pending.pop().fulfill(json={'png':base64.b64encode(rendered['preview']).decode()})
    expect(card.get_by_text('Current figure', exact=True)).to_be_visible()
    expect(point).to_have_value('A')
    assert json.loads(raw.input_value())==geometry
    expect(review).to_be_checked()

    point.select_option('C')
    x.fill('293.5')
    y.press('ArrowUp')
    expect(y).to_have_value('236')
    segment_label.fill('15 cm')
    style.select_option('dotted')
    arrows.select_option('end')
    segment.select_option('2')
    expect(segment_label).to_have_value('Base')
    expect(style).to_have_value('dashed')
    segment.select_option('1')
    expect(segment_label).to_have_value('15 cm')
    level.fill('27')
    expect(label).to_have_value('P')
    label.fill('Q')
    expected = copy.deepcopy(geometry)
    expected['nodes']['C'] = [293.5,236]
    expected['segments'][1].update(label='15 cm',style='dotted',arrows='end')
    expected['labels'][0]['text'] = 'Q'
    expected['scales'][0]['level'] = 27
    assert json.loads(raw.input_value()) == expected
    expect(card.get_by_text('Preview · not applied', exact=True)).to_be_visible()
    assert previews[-1]==expected and len(saves)==revision
    expect(review).to_be_checked()
    click(card,'Apply figure changes')
    expect(card.locator('.studio-board img')).to_have_attribute('src','../assessment/qimages/'+edited+'.png')
    revised = saved()
    assert revised['diagram']['originalCrop'] == crop
    assert commits == [expected] and json.loads(revised['diagram']['params']['diagram'])==expected
    assert rendered[edited] == rendered['preview']
    if os.environ.get('VERSHION_BIN'):
        assert render != rendered[edited]
        print(width, 'px native geometry preview matched the saved drawing')
    expect(review).not_to_be_checked()
    page.reload()
    card.get_by_text('Edit figure parameters',exact=True).click()
    point.select_option('C')
    expect(x).to_have_value('293.5')
    expect(y).to_have_value('236')
    expect(segment_label).to_have_value('15 cm')
    expect(style).to_have_value('dotted')
    expect(arrows).to_have_value('end')
    expect(level).to_have_value('27')
    expect(label).to_have_value('Q')
    review.check()
    assert saved()['approved']
    engine = False
    page.reload()
    expect(kind).to_contain_text('image only here')
    expect(card.get_by_text('Edit figure parameters',exact=True)).to_have_count(0)
    expect(button(card,'Regenerate figure')).to_have_count(0)
    click(card,'Compare with worksheet image')
    click(compare,'Keep current drawing')
    expect(review).to_be_checked()
    click(card,'Compare with worksheet image')
    click(compare,'Restore worksheet image')
    expect(kind).to_contain_text('Worksheet image')
    expect(review).not_to_be_checked()
    assert saved()['diagram'] == item['diagram']
    click(card,'Review redraw')
    expect(images.last).to_have_attribute('src','../assessment/qimages/'+edited+'.png')
    # A re-render while comparing must invalidate the pending action.
    revision = len(saves)
    card.evaluate('el=>el.remove()')
    click(compare,'Use redraw')
    expect(page.locator('#studio-message')).to_contain_text('not replaced')
    assert len(requests)==2 and len(saves)==revision and not errors, errors
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    page.close()
    print(width,'px proposal rejection, zoom, cancellation, apply, edit, restore and stale control passed')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        html=page_html()
        for width in (320,1180):
            exercise(browser,width,html)
            exercise(browser,width,html,prism=True)
            exercise(browser,width,html,thermometer=True)
        browser.close()
