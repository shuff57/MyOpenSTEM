"""Local verSHion bank → teacher settings → real graded student image → bank editor.

Use a trusted offline Figure Studio HTML file. Run in an isolated test copy,
with the renderer configured as in stemstudio_place_answers.py and matching
VERSHION_BIN. No document, user, bank or remote service is needed.
"""
import argparse
import base64
from io import BytesIO
import json
import os
from pathlib import Path
from statistics import mode
from subprocess import run
from tempfile import TemporaryDirectory
from types import SimpleNamespace
from urllib.parse import unquote

from PIL import Image
from playwright.sync_api import expect, sync_playwright

from stemstudio_grading_sources import approval, button, scores, student
from stemstudio_place_answers import Picker
from stemstudio_plot_copy import ROOT, load_questions
from stemstudio_graph_question import engine

# First edit in the offline editor, second edit in the import preview.
# A settings file has no question or grading semantics. The teacher chooses
# the printed question, point value, and key independently for each case.
CASES = [
    ('dot-plot', dict(axis_auto=False, axis_min=-.5, axis_max=1.5, axis_step=.25,
                      axis_min_text='−1/2', axis_max_text='+001.500', axis_step_text='01 / 04',
                      data='-0.25, 0, .5, .5, .75, 1.25'),
     ('title','Number line'), ('axis_max',2), True, 'Give the step between adjacent ticks as a decimal.', '0.5'),
    ('dot-plot', dict(dot_fraction_list=True, data='1/4, 1/2, 1/2, 3/4'),
     ('title','Seed mass in grams'), ('data','1/4, 1/2, 1/4, 3/4'), False,
     'What is the mode, in grams? Enter a decimal.', '0.5'),
    ('protractor', dict(angle=43), ('angle',81), ('angle',67), True,
     'Read the angle from the right in degrees.', '81'),
    ('lab-apparatus', dict(instrument='Balance', mass=67.985), ('mass',42.015), ('mass',35.241), True,
     'Convert the displayed mass to milligrams.', '42015'),
    ('volume-reading', dict(reading=43.5, answer=True), ('reading',38.1), ('reading',45.636), True,
     'Estimate the volume in mL to one decimal place.', '45.636'),
    ('leaf-cross-section', dict(stomata='Closed'), ('style','Print'), ('stomata','Open'), True,
     'The guard cells show a pore that is ___ (open or closed).', 'Closed'),
]


def key(spec):
    p = spec['params']
    if spec['id'] == 'dot-plot':
        if not p['show_answers']:
            return str(p['axis_step'])
        from fractions import Fraction
        return str(float(mode(Fraction(t.strip()) for t in p['data'].split(','))))
    if spec['id'] == 'lab-apparatus':
        return str(round(1000*p['mass']))
    if spec['id'] == 'protractor':
        return str(p['angle'])
    if spec['id'] == 'volume-reading':
        return f"{p['reading']:.1f}"
    return p['stomata']


def upload(bank, data):
    bank.set_input_files(dict(name='PRIVATE.json', mimeType='application/json',
                              buffer=json.dumps(data).encode()))


def save(control):
    with control.page.expect_download() as event:
        control.click()
    return json.loads(event.value.path().read_text())


def drawing(page, spec, view='edit'):
    return page.evaluate("""([s,view])=>JSON.parse(wasm_bindgen.draw(
        s.id,JSON.stringify(s.params),view,''))""", [spec, view])


def png(data):
    with Image.open(BytesIO(data)) as im:
        return im.size, im.convert('RGBA').tobytes()


def reference(spec, saved=False):
    # Independent direct-render control. Do not use the saved draft as its own oracle.
    with TemporaryDirectory() as directory:
        out = Path(directory).resolve()/'direct.png'
        run([os.environ['VERSHION_BIN']], check=True, cwd=directory, timeout=15, env=dict(
            PATH='/usr/bin:/bin', HOME=directory, VERSHION_STORE_DIR=directory, VERSHION_OUT=str(out),
            VERSHION_RENDER_FIG=spec['id'], VERSHION_FIG_PARAMS=json.dumps(spec['params'])))
        data = out.read_bytes()
        if saved:
            # GD re-encodes PNG alpha at seven bits when saving the asset.
            cmd = "require 'includes/stemstudio.php'; require 'includes/stemstudiofigures.php'; echo stemStudioImagePng(stream_get_contents(STDIN));"
            data = run([os.environ.get('PHP_BIN','php'),'-r',cmd],input=data,
                       cwd=ROOT,check=True,capture_output=True,timeout=15).stdout
        return png(data)


def apply_setting(field, value):
    if field.evaluate('e=>e.tagName') == 'SELECT':
        field.select_option(value)
    else:
        field.fill(str(value))
        field.press('Tab')


def book_settings(page, case, index, original):
    source, _, (name, value), *_ = case
    picker = page.locator('#bankDrawer')
    if index:
        page.locator('#bankAgain').click()
    picker.locator('#bankSelect').select_option(index=index)
    expect(picker.locator('#bankReview')).to_contain_text('All saved settings restored')
    picker.locator('#bankStudent').click()
    picture = picker.locator('#bankImage')
    assert unquote(picture.get_attribute('src').split(',', 1)[1]) == drawing(page, original, 'student')['svg']
    picker.locator('#bankEdit').click()
    expect(picker).to_be_hidden()
    field = page.locator('#setting-'+name)
    apply_setting(field, value)
    page.locator('#export').click()
    spec = save(button(page, 'Save verSHion settings'))
    page.keyboard.press('Escape')
    assert spec == {'id': source, 'params': {**original['params'], name: value}}
    assert 'PRIVATE' not in json.dumps(spec)
    return spec


def check_student(editor, case, spec, submitted, assets):
    source, _, _, _, hide, _, wrong = case
    correct = key(spec)
    path = '/assessment/qimages/'+submitted['diagram']['id']+'.png'
    assert submitted['diagram']['source'] == source
    assert submitted['diagram']['params'] == {k:v for k,v in spec['params'].items() if k!='dot_layout'}
    assert png(assets[path]) == reference(spec, saved=True)
    rendered = drawing(editor,spec,'raw')['svg']
    assert rendered == drawing(editor,spec,'student' if hide else 'key')['svg']
    solution = drawing(editor,spec,'key')['svg']
    if source == 'dot-plot':
        assert rendered.count('<circle') == (0 if hide else 4)
        if hide:
            dec = {k:v for k,v in spec['params'].items() if not k.endswith('_text')}
            assert rendered != drawing(editor,dict(id=source, params=dec),'student')['svg']
            assert png(assets[path]) != reference(dict(id=source,params=dec), saved=True)
    if source == 'lab-apparatus':
        assert '35.241 g' in rendered
    if source == 'volume-reading':
        assert 'Reading: '+correct+' mL' in solution and 'Reading:' not in rendered
    if source == 'protractor':
        assert correct+'°' in solution and correct+'°' not in rendered
    if source == 'leaf-cross-section':
        assert rendered != drawing(editor,dict(id=source,params={**spec['params'],'stomata':'Closed'}),'student')['svg']
    check = engine(item=submitted)
    assert not check.get('error') and check['points']==3 and check['scoredParts']==1
    html = student(submitted)['html']
    assert path in html and 'PRIVATE' not in html and 'axis_step_text' not in html
    for response, expected in ((wrong,0), (correct,1), ('',0)):
        assert scores(submitted,response)==[expected]
        assert student(submitted,responses={'qn0':response})['raw']==[expected]


def transfer(browser, editor, case, source_spec, width, fields):
    source, _, _, (which,value), hide, prompt, wrong = case
    word = source == 'leaf-cross-section'
    rule = dict(type='string',blankanswer=wrong) if word else dict(type='number',number=wrong,tolerance='0')
    item = dict(worksheetImport=True,approved=True,points=3,prompt=prompt,**rule)
    fixture = SimpleNamespace(assets={},renders=[])
    page, saves, errors = load_questions(browser,width,[item],assets=fixture.assets,
        renderer=lambda req: Picker.render(fixture,req))
    page.set_default_timeout(15000)
    page.get_by_role('checkbox',name='Live preview').uncheck()
    card = page.locator('#studio-draft-questions > fieldset').first
    def offer(spec):
        with page.expect_file_chooser() as event:
            button(card,'Open figure JSON').click()
        event.value.set_files(dict(name='PRIVATE.figure.json',mimeType='application/json',
                                   buffer=json.dumps(spec).encode()))

    dialog = page.get_by_role('dialog',name='Import a figure')
    if 'axis_step_text' in source_spec['params']:
        offer(dict(id=source,params={**source_spec['params'],'axis_step':.5}))
        expect(dialog).to_contain_text('number line step')
        button(dialog,'Cancel').click()
        expect(approval(card)).to_be_checked()
        assert not fixture.renders and not saves
    offer(source_spec)
    apply = button(dialog,'Apply figure changes')
    sample = dialog.locator('.studio-edit-preview img')
    expect(apply).to_be_enabled(timeout=15000)
    if source == 'dot-plot':
        expect(dialog).to_contain_text('Keep the data marks for a reading question')
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    assert png(base64.b64decode(sample.get_attribute('src').split(',')[1])) == reference(source_spec)
    assert save(button(dialog,'Download figure JSON')) == source_spec
    # A single changed bound must never drag obsolete fraction text along.
    def setting(name):
        params = list(fields[source][3])
        return dialog.locator('.studio-fields.studio-params label').nth(params.index(name)).locator('input,textarea,select')
    if source == 'dot-plot' and 'axis_step_text' in source_spec['params']:
        for name, changed in [('axis_step',.5),('axis_min',-.75),('axis_max',2)]:
            apply_setting(setting(name),changed)
            expected = {**source_spec['params'], name:changed}
            del expected[name+'_text']
            assert save(button(dialog,'Download figure JSON')) == dict(id=source,params=expected)
            button(dialog,'Reset changes').click()
            assert save(button(dialog,'Download figure JSON')) == source_spec
        apply_setting(setting('axis_step'),'0.2500')
        assert save(button(dialog,'Download figure JSON')) == source_spec
    expected = {**source_spec['params'],which:value}
    expected.pop(which+'_text',None)
    apply_setting(setting(which),value)
    if hide and button(dialog,'Hide answers').is_visible():
        button(dialog,'Hide answers').click()
        expected['answer' if source=='volume-reading' else 'show_answers']=False
    expect(apply).to_be_enabled(timeout=15000)
    spec = save(button(dialog,'Download figure JSON'))
    assert spec == dict(id=source,params=expected)
    assert png(base64.b64decode(sample.get_attribute('src').split(',')[1])) == reference(spec)
    assert approval(card).is_checked()
    apply.click()
    expect(dialog).to_be_hidden(timeout=15000)
    expect(approval(card)).not_to_be_checked()
    key_field = card.get_by_label('Correct text' if word else 'Correct number',exact=True)
    expect(key_field).to_have_value(wrong)
    key_field.fill(key(spec))
    approval(card).check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    submitted = saves[-1][0]
    assert submitted['approved'] and not errors, errors
    page.close()
    check_student(editor,case,spec,submitted,fixture.assets)

    # The attachment editor after a cold reload must keep the same hidden options.
    page, _, errors = load_questions(browser,width,[submitted],assets=fixture.assets,
        renderer=lambda req: Picker.render(fixture,req))
    card = page.locator('#studio-draft-questions > fieldset').first
    card.get_by_text('Edit figure parameters',exact=True).click()
    back = save(button(card,'Download figure JSON'))
    assert back == spec and not errors, errors
    page.close()
    upload(editor.locator('#file'),back)
    expect(editor.locator('#image')).to_have_attribute('src',editor.evaluate(
        "svg=>'data:image/svg+xml;charset=utf-8,'+encodeURIComponent(svg)",drawing(editor,back)['svg']))
    assert save(editor.locator('#save')) == {**back,'views':[]}
    print(source, 'round trip passed', flush=True)


def run_cases(browser, path, width):
    fields = json.loads((ROOT/'img/studio/catalog.json').read_text())['figures']
    editor = browser.new_page(offline=True,service_workers='block',has_touch=width==320,
                              viewport={'width':width,'height':780})
    editor.set_default_timeout(15000)
    errors = []
    editor.on('pageerror',lambda error: errors.append(str(error)))
    editor.on('request',lambda req: errors.append(req.url) if req.url.startswith(('https:', 'http:')) else None)
    editor.goto(path.resolve().as_uri())
    expect(editor.locator('main')).to_be_visible()
    figures = []
    for source, edits, *_ in CASES:
        params = drawing(editor,dict(id=source,params=edits))['params']
        assert all(params.get(k)==v for k,v in edits.items())
        figures.append(dict(id=source,params=params))
    bank = dict(kind='test-parrot-question-bank',version=1,name='PRIVATE BANK',
        questions=[dict(stem='PRIVATE TEXT',explanation='PRIVATE KEY',figure=s) for s in figures])
    upload(editor.locator('#file'),bank)
    for index,case in enumerate(CASES):
        spec = book_settings(editor,case,index,figures[index])
        transfer(browser,editor,case,spec,width,fields)
        assert not errors,errors
    editor.close()


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('editor',type=Path)
    parser.add_argument('--browser',choices=['chromium','firefox','webkit'],default=os.getenv('BROWSER','chromium'))
    parser.add_argument('--width',choices=[320,1180],type=int,default=320)
    args=parser.parse_args()
    with sync_playwright() as pw:
        browser=getattr(pw,args.browser).launch()
        run_cases(browser,args.editor,args.width)
        browser.close()
