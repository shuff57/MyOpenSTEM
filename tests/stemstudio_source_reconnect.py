"""A teacher can reopen a draft and reconnect an identical worksheet privately."""
import base64
import json
import os
import subprocess
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT
from stemstudio_angle_directions import pictures
from stemstudio_plot_copy import load_questions


PHP = r"""
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioauthor.php';
require_once 'includes/stemstudioconversion.php';
require_once 'includes/stemstudioimportrequest.php';
$CFG['GEN']['filesigsecret']=[str_repeat('T',32)];
$v=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
$doc=$v['doc'];
if (isset($v['image'])) {
    stemStudioRememberSource($doc,base64_decode($v['image']),false,$v['page'],$v['page'],11,41);
} else {
    $links=stemStudioSourceLinks($doc['sourceLinks']??[]);
    $doc=stemStudioNormalizeDraft($doc);
    if ($links) $doc=stemStudioRetainSourceLinks($doc,$links);
}
echo json_encode(['doc'=>$doc,'groups'=>stemStudioReconnectGroups($doc,11,41)],JSON_THROW_ON_ERROR);
"""


def server(doc, **options):
    data = json.dumps(dict(doc=doc, **options))
    result = subprocess.run([os.environ.get('PHP_BIN','php'), '-r', PHP], cwd=ROOT,
                            text=True, capture_output=True, input=data)
    assert result.returncode == 0, (result.stdout, result.stderr)
    return json.loads(result.stdout)


def exercise(browser, width):
    mobile = width == 320
    assets = {}
    page, saves, errors = load_questions(browser, width, [], assets=assets)
    full, *crops = pictures(page)
    n = 1 if mobile else 2
    filename = 'Review.png' if mobile else 'Review.pdf'
    original = base64.b64decode(full) if mobile else b'%PDF-1.4\n% synthetic file\n%%EOF'
    upload = dict(name=filename, mimeType='image/png' if mobile else 'application/pdf', buffer=original)
    questions = []
    for i, value in enumerate([72, 42, 110, 146]):
        image = 'studio-' + str(i+1).zfill(64)
        assets['/assessment/qimages/'+image+'.png'] = base64.b64decode(crops[i])
        questions.append(dict(title='Task '+str(i+1), sourceLabel='Same worksheet', sourcePage=n,
                              type='essay', worksheetImport=True, points=i+2, approved=False,
                              prompt='Find y.', referenceKey=f'y = {value}°',
                              diagram={'id':image, 'alt':'Printed exercise '+str(i+1)}))
    document = dict(title='Angles', sourceLabel='Same worksheet', questions=questions)
    initial = server(document, image=base64.b64encode(original).decode(), page=n)
    assert initial['groups'][0]['indices'] == [0, 1, 2, 3]
    records, calls = [], []

    def respond(route):
        action = parse_qs(urlsplit(route.request.url).query)['action'][0]
        if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
        calls.append(action)
        if action == 'convertWorksheet':
            return route.fulfill(json={'draft':initial['doc'], 'usage':{'calls':0,'total':0,'latest':0}})
        if action == 'importCost':
            return route.fulfill(json={'usage':{'calls':0,'total':0,'latest':0}})
        if action == 'autosave':
            records.append(server(route.request.post_data_json['draft']))
        if action == 'load':
            return route.fulfill(json={'draft':{'document':records[-1]['doc'],'revision':len(records)},
                'sourceGroups':records[-1]['groups'],'tableModes':[],
                'worksheet':{'document':None,'revision':0}, 'courseBooks':[], 'coursePdfs':[],
                'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
        if action == 'cropPreview':
            assert not mobile
            return route.fulfill(json={'pages':n,'png':full})
        return route.fallback()

    page.route('blob:https://studio.test/**', lambda route: route.continue_())
    page.route('**/course/stemstudio-api.php*', respond)
    cards = page.locator('#studio-draft-questions > fieldset')
    panel = page.locator('#studio-reconnect')
    picker = panel.locator('input')
    status = page.locator('#studio-source-attachment')
    attach = panel.get_by_role('button', name='Reconnect')
    review = page.get_by_role('button', name='Review angle directions', exact=True)

    def open_saved():
        page.reload()
        expect(cards).to_have_count(len(records[-1]['doc']['questions']))
        # Let the standard debounced student preview complete before counting
        # requests initiated by the local file picker.
        expect(page.locator('#studio-live')).to_contain_text('Question', timeout=6000)
        expect(page.locator('#studio-live')).not_to_contain_text('Updating')
        expect(review).to_have_count(0)
        page.locator('#studio-compare').click()

    def activate(control):
        control.tap() if mobile else control.press('Enter')

    page.locator('#studio-upload').click()
    form = page.locator('#studio-worksheet-source')
    form.locator('input[type=file]').set_input_files(upload)
    submit = form.locator('button[type=submit]')
    # Only the in-memory fixture above can serve the import.
    submit.evaluate('b=>b.disabled=false')
    submit.click()
    expect(cards).to_have_count(4)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    expect(review).to_be_visible()
    assert records[-1]['groups'] == initial['groups'], records[-1]
    assert not errors, errors
    assert len(saves) == len(records) == 1 and len(saves[0]) == 4
    assert all('sourceLinks' not in q for q in saves[0])
    open_saved()
    expect(panel).to_be_visible()
    assert panel.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    before = list(calls)
    # A duplicate name, a single-byte change and a cancelled choice prove nothing.
    picker.set_input_files(dict(upload, buffer=original+b'!'))
    expect(panel).to_contain_text('differs from the original')
    expect(attach).to_have_count(0)
    copied = dict(upload, name='Copy.pdf' if mobile else 'Copy.png', mimeType='application/octet-stream')
    picker.set_input_files(copied)
    expect(attach).to_have_text('Reconnect 4 questions')
    expect(panel).to_contain_text('Questions 1–4')
    expect(review).to_have_count(0)
    page.locator('#studio-close-compare').click()
    page.locator('#studio-compare').click()
    expect(attach).to_have_count(0)
    picker.set_input_files(copied)
    expect(attach).to_be_visible()
    activate(attach)
    expect(panel).to_be_hidden()
    expect(status).to_contain_text('Reconnected 4 questions.')
    expect(status).to_be_focused()
    expect(page.locator('#studio-original '+('img' if mobile else 'iframe'))).to_be_visible()
    assert before == calls and len(saves) == 1, (before, calls)
    page.locator('#studio-close-compare').click()
    activate(review)
    modal = page.get_by_role('dialog', name='Review angle directions')
    expect(modal.get_by_role('combobox', name='Printed direction', exact=True)).to_be_enabled()
    expect(modal.get_by_role('checkbox', name='Question 1', exact=True)).not_to_be_checked()
    activate(modal.get_by_role('button', name='Cancel').first)
    assert len(saves) == 1 and calls.count('cropPreview') == int(not mobile)
    assert not any(q['approved'] for q in records[-1]['doc']['questions'])

    # A changed card and one compared manually must not be taken over.
    doc = records[0]['doc']
    doc['questions'].reverse()
    doc['questions'][2]['prompt'] = 'Use a different diagram.'
    records.append(server(doc))
    assert records[-1]['groups'][0]['indices'] == [0, 1, 3]
    open_saved()
    picker.set_input_files(upload)
    expect(panel).to_contain_text('Questions 1–2, 4.')
    page.locator('#studio-compare-file').set_input_files(dict(upload, name='Local'+filename[6:]))
    expect(panel).to_be_hidden()
    expect(status).to_contain_text('Local')
    cards.nth(1).locator('textarea').first.focus()
    expect(panel).to_be_visible()
    picker.set_input_files(upload)
    expect(panel).to_contain_text('Questions 2, 4.')
    activate(attach)
    expect(status).to_contain_text('Reconnected 2 questions.')
    cards.nth(0).locator('textarea').first.focus()
    expect(status).to_contain_text('Local')
    cards.nth(2).locator('textarea').first.focus()
    expect(panel).to_be_hidden()
    expect(status).to_contain_text('Choose a file for this question only.')
    assert not errors and len(saves) == 1 and calls.count('convertWorksheet') == 1, (errors, calls)

    # Older drafts have no authenticated grouping proof.
    doc.pop('sourceLinks')
    records.append(server(doc))
    open_saved()
    expect(panel).to_be_hidden()
    expect(page.locator('#studio-compare-file')).to_be_enabled()
    assert not errors, errors
    page.close()
    print(width, 'px reconnected only identical, unchanged source pages after save. No new upload, answers or approval.')


if __name__ == '__main__':
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width)
        browser.close()
