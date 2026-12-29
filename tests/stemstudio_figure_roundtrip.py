"""Exercise the real figure picker, renderer, draft storage and reopened editor offline.

    python3 -B tests/stemstudio_figure_roundtrip.py --output NEW_DIR -- \\
        php tests/stemstudio_figure_bridge.php

Run the CLI bridge in a disposable installation with the figure runtime, GD,
PDO SQLite and writable scratch assessment/qimages. A container command may
follow -- instead. All Chromium requests are intercepted. No app server,
credentials, model calls or existing database are used.
"""
import argparse
import base64
import hashlib
import json
import subprocess
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_figure_browser import HELPERS, JS, ROOT

STUDIO = (ROOT / 'course/stemstudio.php').read_text()
PICKER = STUDIO[STUDIO.index('<dialog id="studio-picker"'):].split('</dialog>', 1)[0] + '</dialog>'
API = JS[JS.index('    async function api('):JS.index('    function message(')]
LIBRARY = json.loads((ROOT / 'img/studio/catalog.json').read_text())
CATALOG = LIBRARY['figures']
HTML = f"""<!doctype html><html><head><meta charset="utf-8">
<link rel="stylesheet" href="/course/stemstudio.css"></head><body>
<div id="stem-studio" class="stem-studio" data-root="" data-engine="1" data-api="/api?test"
     data-figure-contract="{LIBRARY['vershion']['contract']}">
<section class="studio-panel"><div id="studio-draft-questions"></div></section>
""" + PICKER + """</div>
<script type="module">
import {builder} from '/javascript/stemstudio-builder.js';
""" + HELPERS + API + """
const root=document.querySelector('#stem-studio');
const byId=id=>document.getElementById('studio-'+id)||{};
const state=window.state={};
const editor=builder({root,byId,node,button,field,state,api,renderDraft,cropSources:new WeakMap(),
    run:(_title,fn)=>fn(),message:msg=>{throw new Error(msg)},invalidateDraft(){state.changes++;}});
function renderDraft(){
    const host=byId('draft-questions');
    host.replaceChildren();
    editor.figureEditor(state.draft.questions[0],node('fieldset',null,host));
}
window.loadDraft=draft=>{state.draft=draft;state.changes=0;renderDraft();};
</script></body></html>"""

# First edit, then a second visible edit made after reopening the saved draft.
CASES = [
    ('coordinate-grid', 'Two triangles on a coordinate grid',
     {'polygons': 'A: 1,1 5,1 5,4\nB: 8,6 12,6 12,9', 'shape_fill': False},
     {'shape_shade': True}),
    ('bar-chart', 'Trees counted by species',
     {'data': 'Maple, 8\nCedar, 12\nBirch, 6\nElm, 4', 'title': '', 'cat_title': 'Tree species',
      'val_title': 'Trees counted', 'scale_auto': False, 'scale_max': 14, 'scale_step': 2},
     {'title': 'Courtyard trees'}),
    ('lab-apparatus', 'Liquid level in a graduated burette',
     {'instrument': 'Burette', 'volume': 18.2}, {'volume': 32.6}),
    ('scatterplot', 'A scatterplot of study time and scores',
     {'pts': '6,8\n9,11\n12,17', 'fit': False, 'axes_mode': 'Manual',
      'xmin': 6, 'xmax': 13, 'ymax': 20, 'y_numbers': 'Every 5th line', 'break_x': True,
      'grid_directions': 'Both', 'y_title': 'Score (points)'},
     {'connect_points': True}),
    ('lewis-vsepr', 'Lewis structure and three-dimensional molecule',
     {'molecule': 'CH4', 'theme': 'Print'}, {'molecule': 'NH3'}),
    ('titration-curve', 'Titration curve for a strong base and a strong acid',
     {'kind': 'Strong base with a strong acid', 'volume': 20, 'xaxis_fit': False}, {'volume': 30}),
    ('punnett-square', 'A blank monohybrid cross',
     {'pheno_ratio_style': 'None'}, {'parents': 'Tt × tt'}),
    ('spring', 'A spring before and after adding a weight',
     {'unloaded_length': '12 cm', 'loaded_length': '15 cm', 'no_load_label': 'Unloaded',
      'object_label': '3 N', 'extension': 25, 'show_extension': False, 'label_size': 'Large'},
     {'loaded_length': '18 cm', 'object_label': '6 N', 'extension': 50}),
    ('doppler-effect', 'Wavefronts from two sources',
     {'source_speed': 170, 'direction': 'Left'}, {'direction': 'Right', 'frequency': 440}),
]


def pixels(image):
    # GD re-encodes the applied PNG. Compare decoded pixels, not file bytes.
    return image.evaluate("""async img => {
        await img.decode();
        const c=document.createElement('canvas'), ctx=c.getContext('2d');
        c.width=img.naturalWidth; c.height=img.naturalHeight;
        ctx.drawImage(img,0,0);
        const bytes=ctx.getImageData(0,0,c.width,c.height).data;
        return [c.width,c.height,...new Uint8Array(await crypto.subtle.digest('SHA-256',bytes))];
    }""")


def exercise(page, bridge, saved, slug, alt, first, second):
    title, _, _, settings = CATALOG[slug]
    page.goto('https://studio.test/')
    page.evaluate('loadDraft', {'title': 'Synthetic draft', 'questions': [
        {'type': 'essay', 'points': 2, 'prompt': 'Explain the result.', 'rubric': 'Uses evidence | 2'}]})
    page.get_by_role('button', name='Insert figure').click()
    picker = page.locator('#studio-picker')
    picker.get_by_label('Search figures and settings').fill(slug)
    picker.get_by_text(title, exact=True).click()
    if slug == 'bar-chart':
        picker.get_by_label('Hide answer labels for students').check()
        picker.get_by_text('Check the picture and its description', exact=False).wait_for()
    picker.get_by_role('button', name='Insert figure').click()
    page.get_by_label('Image description for students').fill(alt)
    details = page.locator('.studio-art details')
    board = page.locator('.studio-board img')
    preview = details.locator('.studio-edit-preview img')
    show = page.get_by_text('Edit figure parameters', exact=True)
    show.click()

    def control(key):
        return details.locator(f'[data-figure-setting="{key}"]')

    if slug == 'bar-chart':
        # The schema's opening title differs from the raw ParamDef default.
        expect(control('title')).to_have_value('How we get to school')
        expect(control('show_answers')).not_to_be_checked()
        control('title').fill('a' * 501)
        details.get_by_text('Check the highlighted fields', exact=False).wait_for()
        details.get_by_role('button', name='Reset changes').click()
        assert control('title').evaluate('el => el.validity.valid')
    if slug == 'titration-curve':
        expect(control('molarity')).to_have_accessible_name('Acid molarity (M)')
    if slug == 'coordinate-grid':
        expect(control('equations')).to_have_value('')
        control('polygons').fill('A: 1,1 5,1')
        details.get_by_text('Preview unavailable.', exact=False).wait_for()
        assert page.evaluate('state.draft.questions[0].diagram.id') == slug
        details.get_by_role('button', name='Reset changes').click()
        expect(control('polygons')).to_have_value('')
    if slug == 'lab-apparatus':
        control('volume').fill('51')
        details.get_by_text('Check the highlighted fields', exact=False).wait_for()
        assert not control('volume').evaluate('el => el.validity.valid')
        assert page.evaluate('state.draft.questions[0].diagram.id') == slug

    expected = {}
    if 'show_answers' in settings:
        expected['show_answers'] = False
    elif slug == 'punnett-square':
        expected.update(filled=False, geno_ratio_style='Blank line')
    elif slug == 'titration-curve':
        expected['answer'] = False
        expected['equiv'] = 'Not marked'
    for turn, changes in enumerate((first, second)):
        original = page.evaluate('state')
        before = pixels(board)
        for key, value in changes.items():
            entry = control(key)
            kind = settings[key][1]
            if kind == 'bool':
                entry.set_checked(value)
            elif kind == 'choice':
                entry.select_option(value)
            else:
                if kind == 'multiline':
                    assert entry.evaluate('el => el.tagName') == 'TEXTAREA'
                entry.fill(str(value))
        ready = details.get_by_text('Preview · not applied', exact=True)
        if not turn and slug in ('lab-apparatus', 'lewis-vsepr', 'titration-curve', 'doppler-effect'):
            control('answer' if slug == 'titration-curve' else 'show_answers').check()
            ready.wait_for()
            with_answers = pixels(preview)
        hide = details.get_by_role('button', name='Hide answers')
        if hide.is_visible():
            hide.click()
        if not turn and slug == 'titration-curve':
            details.get_by_role('button', name='Hide marked points').click()
            expect(control('equiv')).to_have_value('Not marked')
        ready.wait_for()
        candidate = pixels(preview)
        assert candidate != before, (slug, 'edit did not change the image')
        if not turn and slug in ('lab-apparatus', 'lewis-vsepr', 'titration-curve', 'doppler-effect'):
            assert candidate != with_answers, (slug, 'Hiding answers must change the drawing')
        if slug == 'titration-curve':
            expect(control('molarity')).to_have_accessible_name('Base molarity (M)')
        assert page.evaluate('state') == original and pixels(board) == before
        details.get_by_role('button', name='Apply figure changes').click()
        expect(details.locator('.studio-edit-area')).to_be_hidden(timeout=20000)
        assert pixels(board) == candidate
        draft = page.evaluate('state.draft')
        diagram = draft['questions'][0]['diagram']
        expected.update(changes)
        assert diagram['source'] == slug and diagram['alt'] == alt
        assert diagram['params'] == expected, (slug, diagram['params'])
        result = bridge('save', draft)
        assert result.get('draft') == draft, result.get('error')
        for html in (result['student'], result['worksheet']):
            assert f'/assessment/qimages/{diagram["id"]}.png' in html
            assert alt in html and 'show_answers' not in html and 'params' not in html
        page.reload()
        page.evaluate('loadDraft', result['draft'])
        show.click()
        assert pixels(board) == candidate
        if slug == 'titration-curve':
            expect(control('molarity')).to_have_accessible_name('Base molarity (M)')
            control('kind').select_option('Strong acid with a strong base')
            expect(control('molarity')).to_have_accessible_name('Acid molarity (M)')
            details.get_by_role('button', name='Reset changes').click()
            expect(control('molarity')).to_have_accessible_name('Base molarity (M)')
        for key, value in expected.items():
            if isinstance(value, bool):
                assert control(key).is_checked() is value
            else:
                expect(control(key)).to_have_value(str(value))

    # A newer file with an unknown setting must not replace the last saved art.
    bad = {'id': slug, 'params': {**expected, 'unrecognized_setting': True}}
    with page.expect_file_chooser() as chooser:
        page.get_by_role('button', name='Open figure JSON').click()
    chooser.value.set_files({'name': 'bad.json', 'mimeType': 'application/json',
                             'buffer': json.dumps(bad).encode()})
    dialog = page.get_by_role('dialog', name='Import a figure')
    dialog.get_by_text('Nothing was imported', exact=False).wait_for()
    dialog.get_by_role('button', name='Cancel').click()
    assert 'error' in bridge('renderFigure', bad)
    assert page.evaluate('state') == {'draft': draft, 'changes': 0} and pixels(board) == candidate
    # The same protection must hold for an already-saved, newer draft.
    draft['questions'][0]['diagram']['params'] = bad['params']
    page.evaluate('loadDraft', draft)
    show.click()
    details.get_by_text('The saved image and settings have been kept.', exact=False).wait_for()
    expect(page.get_by_role('button', name='Regenerate figure')).to_have_count(0)
    expect(details.get_by_role('button', name='Apply figure changes')).to_have_count(0)
    with page.expect_download() as saved_spec:
        details.get_by_role('button', name='Download original figure JSON').click()
    assert json.loads(saved_spec.value.path().read_bytes()) == bad
    assert page.evaluate('state') == {'draft': draft, 'changes': 0} and pixels(board) == candidate
    return saved[diagram['id']]


def run(browser, process, output):
    page = browser.new_page(service_workers='block')
    page.set_default_timeout(20000)
    errors, saved = [], {}
    page.on('pageerror', lambda error: errors.append(str(error)))

    def bridge(action, body):
        process.stdin.write(json.dumps([action, body]) + '\n')
        process.stdin.flush()
        line = process.stdout.readline()
        if not line:
            raise RuntimeError('PHP figure bridge stopped unexpectedly')
        return json.loads(line)

    def respond(route):
        url = urlsplit(route.request.url)
        if url.netloc != 'studio.test':
            return route.abort()
        if url.path == '/':
            return route.fulfill(content_type='text/html', body=HTML)
        if url.path == '/api':
            action = parse_qs(url.query)['action'][0]
            assert action == 'renderFigure'
            assert route.request.post_data_json['contract'] == LIBRARY['vershion']['contract']
            result = bridge(action, route.request.post_data_json)
            if 'stored' in result:
                data = base64.b64decode(result.pop('stored'))
                assert result['id'] == 'studio-' + hashlib.sha256(data).hexdigest()
                saved[result['id']] = data
            return route.fulfill(json=result)
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(content_type='image/png', body=saved[Path(url.path).stem])
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', respond)
    for number, case in enumerate(CASES, 1):
        data = exercise(page, bridge, saved, *case)
        assert not errors, errors
        if output:
            (output / f'{number:02}.png').write_bytes(data)
        print(case[0], 'picker, preview, two edits, SQLite reloads, worksheet and invalid input passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('--output', type=Path, help='New directory for student PNGs only')
    parser.add_argument('--chromium', help='Optional Chromium executable')
    parser.add_argument('command', nargs='+', help='CLI bridge command after --')
    args = parser.parse_args()
    if args.output:
        args.output.mkdir(parents=True)
    with sync_playwright() as playwright, subprocess.Popen(
            args.command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as php:
        chromium = playwright.chromium.launch(executable_path=args.chromium)
        try:
            run(chromium, php, args.output)
        finally:
            chromium.close()
    if php.returncode:
        raise SystemExit(php.returncode)
