"""Round-trip an imported prism from Studio's local API fixture through native scoring."""
import json
import os
from subprocess import check_output
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html


def php(script, data):
    init = """
require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require 'includes/stemstudioauthor.php';
require 'includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$draft=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
"""
    return json.loads(check_output([os.environ.get('PHP_BIN', 'php'), '-r', init+script],
                                   input=json.dumps(data).encode(), cwd=ROOT))


def exercise(browser, width, html):
    draft = php('echo json_encode(stemStudioRecoverWorksheetFields($draft));', {
        'title':'Geometry', 'questions':[{
            'type':'essay', 'points':3, 'worksheetImport':True, 'sourcePage':1,
            'prompt':'Determine the volume and the surface area of this triangular prism.\n3 cm\n4 cm\n5 cm\n7 cm',
            'referenceKey':'Volume: 42 cm³; surface area: 96 cm².',
            'diagram':{'id':'block-diagram','alt':'A triangular prism'},
        }]})
    page = browser.new_page(viewport={'width':width, 'height':820}, has_touch=width<500)
    page.set_default_timeout(5000)
    saves, errors = [], []
    page.on('pageerror', lambda error: errors.append(str(error)))

    def respond(route):
        url = urlsplit(route.request.url)
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else draft, 'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0}, 'courseBooks':[], 'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False, 'rubricOverrides':{},
                                                          'hints':'none','rubric':'','hintNotes':''}}})
            if action == 'autosave':
                payload = route.request.post_data_json
                assert payload['revision'] == len(saves)
                saves.append(php('echo json_encode(stemStudioNormalizeDraft($draft));', payload['draft']))
                return route.fulfill(json={'revision':len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check':{'points':3, 'seeds':[1], 'html':'Student preview'}})
            errors.append(action)
            return route.abort()
        asset = (ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', respond)
    page.goto('https://studio.test/course/stemstudio.php')
    card = page.locator('#studio-draft-questions > fieldset')
    nav = card.get_by_role('group', name='Go to a part')
    approval = card.get_by_label('I checked the source')
    expect(nav).to_contain_text('1 · Volume (cm³) · 1.5 pts')
    expect(nav).to_contain_text('2 · Surface area (cm²) · 1.5 pts')
    expect(approval).not_to_be_checked()
    approval.check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    nav.get_by_role('button', name='Volume').click()
    parts = card.locator('fieldset')
    expect(parts.first.get_by_label('Prompt',exact=True)).to_be_focused()
    jump = nav.get_by_role('button', name='Part 2 · 96 ±0 · Edit tolerance')
    jump.focus()
    jump.press('Enter')
    tol = parts.last.get_by_label('Absolute tolerance')
    expect(tol).to_be_focused()
    expect(approval).to_be_checked()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    for bad in ['-1','1e-400','1e400','0xFF',' ']:
        tol.fill(bad)
        expect(tol).to_have_attribute('aria-invalid','true')
    expect(nav).to_contain_text('96 invalid tolerance')
    expect(parts.last.get_by_role('alert')).to_be_visible()
    tol.fill('')
    expect(tol).to_have_attribute('aria-invalid','false')
    expect(parts.last.get_by_role('alert')).to_have_count(0)
    expect(nav).to_contain_text('96 exact value')
    expect(approval).not_to_be_checked()
    tol.fill('0')
    expect(nav).to_contain_text('96 ±0 ·')
    tol.fill('5e-2')
    units = parts.last.get_by_label('Required units')
    units.fill('cm^2')
    digits = parts.last.get_by_label('Significant figures')
    digits.fill('2')
    expect(nav).to_contain_text('96 ±0.05 cm^2 · 2 sig figs')
    units.fill('')
    digits.fill('')
    expect(nav).to_contain_text('42 ±0')
    expect(nav).to_contain_text('96 ±0.05')
    parts.first.get_by_label('Points',exact=True).fill('0.75')
    parts.last.get_by_label('Points',exact=True).fill('2.25')
    expect(nav).to_contain_text('Volume (cm³) · 0.75 pts')
    expect(nav).to_contain_text('Surface area (cm²) · 2.25 pts')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    page.reload()
    expect(nav).to_contain_text('96 ±0.05')
    expect(approval).not_to_be_checked()
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    approval.check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    result = php("""
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$compiled=stemStudioCompileQuestion($draft['questions'][0],true);
$student=stemStudioRender($DBH,$compiled,7,true,false);
$_POST=['qn1000'=>'42.01','qn1001'=>'96.01'];
$score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
echo json_encode([array_map('floatval',$student['weights']),$score['raw'],empty($score['errors']),$student['html']]);
""", saves[-1])
    assert result[:3] == [[0.75,2.25],[0,1],True], result[:3]
    assert 'Edit tolerance' not in result[3] and 'Volume: 42' not in result[3]
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    html = page_html()
    with sync_playwright() as playwright:
        browser = getattr(playwright, os.getenv('STUDIO_BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width,html)
            print(width,'px recovered prism grading, autosave and native scoring passed')
        browser.close()
