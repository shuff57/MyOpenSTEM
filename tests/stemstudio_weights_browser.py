"""Offline teacher edits of written part weights, saved and rendered natively."""
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_prism_grading_browser import php


def check(browser, html, width):
    written = dict(type='multipart', title='Forces', prompt='Show work.', points=1,
                   worksheetImport=True, approved=True, sourceWarning='Review forces.',
                   parts=[dict(type='essay', prompt=f'Row {i+1}. Calculate the force.',
                               referenceKey=f'Private {i+1}', rubric=f'Give credit for units {i+1}',
                               points=.09 if i<4 else .08) for i in range(12)])
    optional = dict(type='multipart', prompt='Choose any two.', points=2, bestOf=2,
                    parts=[dict(type='number', points=1, prompt='Calculate.', number=str(i)) for i in range(3)])
    original = dict(title='Practice', questions=[written, optional])
    page = browser.new_page(viewport={'width':width,'height':790}, has_touch=width<500)
    page.set_default_timeout(5000)
    errors, saves = [], []
    page.on('pageerror', lambda exc: errors.append(str(exc)))

    def serve(route):
        url = urlsplit(route.request.url)
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path=='/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else original,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0}, 'courseBooks':[], 'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},'hints':'none',
                                                        'rubric':'','hintNotes':''}}})
            if action=='autosave':
                payload = route.request.post_data_json
                assert payload['revision']==len(saves)
                saves.append(php('echo json_encode(stemStudioNormalizeDraft($draft));',payload['draft']))
                return route.fulfill(json={'revision':len(saves)})
            if action=='previewItem':
                return route.fulfill(json={'check':{'points':1,'seeds':[1],'html':'Student preview'}})
            errors.append(action)
            return route.abort()
        asset = (ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*',serve)
    page.goto('https://studio.test/course/stemstudio.php')
    cards=page.locator('#studio-draft-questions > fieldset')
    card=cards.first
    approval=card.get_by_label('I checked the source')
    open_editor=card.get_by_role('button',name='Balance part points')
    dialog=page.get_by_role('dialog',name='Balance part points')
    split=dialog.get_by_role('button',name='Split rest')
    apply=dialog.get_by_role('button',name='Apply')
    first=dialog.get_by_label('Points for Part 1',exact=True)
    keep=dialog.get_by_role('checkbox',name='Keep points for Part 2',exact=True)
    summary=dialog.get_by_role('status')
    sync=page.locator('#studio-sync')
    expect(open_editor).to_be_visible()
    expect(cards.last.get_by_role('button',name='Balance part points')).to_have_count(0)
    expect(approval).to_be_checked()
    open_editor.focus()
    open_editor.press('Enter')
    expect(apply).to_be_disabled()
    expect(split).to_be_disabled()
    expect(summary).to_contain_text('1 point assigned.')
    for bad in ('','0','-1','0.105'):
        first.fill(bad)
        expect(first).to_have_attribute('aria-invalid','true')
        expect(split).to_be_disabled()
        expect(apply).to_be_disabled()
    first.fill('.90')
    expect(split).to_be_disabled()
    expect(summary).to_contain_text('at least 0.01')
    first.fill('0.26')
    expect(dialog.get_by_role('checkbox',name='Keep points for Part 1',exact=True)).to_be_checked()
    keep.check()
    split.click()
    expect(apply).to_be_enabled()
    assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
    page.keyboard.press('Escape')
    expect(dialog).to_have_count(0)
    expect(approval).to_be_checked()
    assert not saves, saves
    open_editor.click()
    first.fill('0.89')
    split.click()
    assert dialog.get_by_role('spinbutton').evaluate_all('els=>els.map(e=>e.valueAsNumber)')==[.89]+[.01]*11
    dialog.get_by_role('button',name='Cancel').click()
    expect(approval).to_be_checked()
    assert not saves, saves
    if width<500:
        open_editor.tap()
    else:
        open_editor.click()
    first.fill('0.26')
    keep.focus()
    keep.press('Space')
    expect(keep).to_be_checked()
    expect(apply).to_be_disabled()
    expect(summary).to_contain_text('0.65 to split across 10 parts.')
    split.press('Enter')
    expect(summary).to_contain_text('1 point assigned.')
    target=[.26,.09]+[.07]*5+[.06]*5
    assert dialog.get_by_role('spinbutton').evaluate_all('els=>els.map(e=>e.valueAsNumber)')==target
    expect(dialog).not_to_contain_text('Private')
    if width<500:
        apply.tap()
    else:
        apply.click()
    expect(approval).not_to_be_checked()
    expect(card.locator('.studio-part-overview')).to_contain_text('0.26 pts')
    expect(sync).to_have_text('Saved')
    saved=saves[-1]['questions'][0]
    assert saved['parts']==[dict(part,points=value) for part,value in zip(written['parts'],target)]
    assert saves[-1]['questions'][1]==optional
    page.reload()
    expect(approval).not_to_be_checked()
    expect(card.locator('fieldset').first.get_by_label('Points',exact=True)).to_have_value('0.26')
    approval.check()
    expect(sync).to_have_text('Saved')
    result=php("""
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$compiled=stemStudioCompileQuestion($draft['questions'][0],true);
$student=stemStudioRender($DBH,$compiled,7,true,false);
echo json_encode([array_map('floatval',$student['weights']),empty($student['errors']),$student['html']]);
""",saves[-1])
    assert result[:2]==[target,True],result[:2]
    assert all(term not in result[2] for term in ('Private','Give credit','Balance part points'))
    # Simulate a concurrent change to the underlying draft while the dialog
    # is open. Never overwrite the changed part with the old preview.
    open_editor.click()
    first.fill('.33')
    split.click()
    card.locator('fieldset').first.get_by_label('Points',exact=True).evaluate(
        "e=>{e.value='0.13';e.dispatchEvent(new Event('input',{bubbles:true}))}")
    apply.click()
    expect(summary).to_contain_text('question changed')
    expect(apply).to_be_disabled()
    dialog.get_by_role('button',name='Cancel').click()
    expect(card.locator('fieldset').first.get_by_label('Points',exact=True)).to_have_value('0.13')
    expect(approval).not_to_be_checked()
    assert not errors,errors
    page.close()


if __name__=='__main__':
    html=page_html()
    with sync_playwright() as pw:
        browser=getattr(pw,os.getenv('STUDIO_BROWSER','chromium')).launch()
        for width in (320,1180):
            check(browser,html,width)
            print(width,'px point allocation, cancel, autosave, native weights and privacy passed')
        browser.close()
