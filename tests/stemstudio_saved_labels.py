"""In-place review of a previously saved group, with the real PHP preview and a local draft."""
import hashlib
import json
import os
import subprocess
from copy import deepcopy
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_plot_copy import ROOT, load_questions


PHP = r"""
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudiosourcelinks.php';
require_once 'includes/worksheetlabels.php';
$db=new PDO('sqlite::memory:');
$db->exec('CREATE TABLE imas_stemstudio(assessmentid int, ownerid int, kind text, revision int, document text)');
$input=json_decode(file_get_contents('php://stdin'),true,64,JSON_THROW_ON_ERROR);
$CFG['GEN']['filesigsecret']=[$input['fixture']];
$doc=$input['document'];
if ($input['mode']==='issue') {
    echo json_encode(stemStudioIssueSourceLink(['questions'=>array_slice($doc['questions'],1,3)],hash('sha256','fixture'),1,2));
    exit;
}
if ($input['mode']==='load') {
    echo json_encode(['sourceGroups'=>stemStudioReconnectGroups($doc,1,2),
        'reviewedLabelGroups'=>stemStudioReconnectGroups($doc,1,2,true)]);
    exit;
}
$db->prepare("INSERT INTO imas_stemstudio VALUES(1,2,'draft',?,?)")->execute([$input['revision'],json_encode($input['document'])]);
$body=$input['body'];
try {
    $review=($body['grouping']??null)===true?[]:null;
    $ok=stemStudioConfirmPrintedLabels($db,1,2,$body['revision'],$body['start'],$body['rows'],$review);
    echo json_encode(['confirmed'=>$ok,'labelLink'=>$review]);
} catch (StemStudioConflict $e) {
    echo '{"error":"Draft changed"}';
}
"""


FIXTURE=os.urandom(32).hex()


def saved(store, mode, body=None):
    return json.loads(subprocess.check_output([os.environ.get('PHP_BIN', 'php'), '-r', PHP],
        cwd=ROOT, input=json.dumps(dict(store, mode=mode, body=body, fixture=FIXTURE)), text=True))


def open_draft(browser, width, store, assets):
    page, saves, errors = load_questions(browser, width, [], assets=assets)

    def serve(route):
        req = route.request
        action = parse_qs(urlsplit(req.url).query)['action'][0]
        if action == 'load':
            return route.fulfill(json={**saved(store, 'load'), 'draft': store, 'worksheet': {'revision': 0, 'document': None},
                'courseBooks': [], 'coursePdfs': [], 'settings': {'revision': 0, 'document': {'grading': False,
                'rubricOverrides': {}, 'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
        if action == 'confirmPrintedLabels':
            data = saved(store, 'confirm', req.post_data_json)
            return route.fulfill(json=data, status=409 if 'error' in data else 200)
        if action == 'autosave':
            assert req.post_data_json['revision'] == store['revision']
            store.update(revision=store['revision']+1, document=req.post_data_json['draft'])
            saves.append(store['document'])
            return route.fulfill(json={'revision': store['revision']})
        return route.fallback()

    page.route('**/course/stemstudio-api.php?*', serve)
    page.reload()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    return page, saves, errors


def exercise(browser, width, linked):
    data = (ROOT/'img/studio/cell-diagram.png').read_bytes()
    image_id = 'studio-'+hashlib.sha256(data).hexdigest()
    assets = {'/assessment/qimages/'+image_id+'.png': data}
    prompt = 'Name each numbered part of the diagram.'
    rows = [dict(type='essay', worksheetImport=True, title=f'Page 2 · {n}', sourceLabel='Lab',
                 sourcePage=2, points=n, prompt=prompt+'\n[blank]') for n in (3, 1, 2)]
    description = 'A cell cutaway with three arrows.'
    rows[0].update(diagram={'id': image_id, 'alt': description}, referenceKey='2. Stem\n3. Leaf\n1. Root',
                   verified=True, answerVerified=True, answerSeal='old', sourceWarning='Check the scale.',
                   sourceCheck={'version': 1, 'pageHash': 'b'*64}, answerCheck={'old': True})
    note = dict(type='essay', prompt='Describe the weather.', points=2, referenceKey='Keep me.')
    signed = dict(type='number', number='8', prompt='Double four.', points=1, approved=True, worksheetImport=True,
                  verified=True, answerVerified=True, answerSeal='preserve', answerCheck={'source': 'other'})
    store = {'revision': 5, 'document': {'title': 'Lab', 'questions': [note, *rows, signed]}}
    if linked:
        store['document']['sourceLinks'] = [saved(store, 'issue')]
        assert saved(store, 'load')['sourceGroups'][0]['indices'] == [1, 2, 3]
    page, saves, errors = open_draft(browser, width, store, assets)
    cards = page.locator('#studio-draft-questions > fieldset')
    button = cards.get_by_role('button', name='Restore printed labels', exact=True)
    dialog = page.get_by_role('dialog', name='Restore printed labels')
    same = dialog.get_by_label('I checked the original')
    confirmed = dialog.get_by_label('I checked every printed')
    alt = dialog.get_by_label('Shared image description')
    apply = dialog.get_by_role('button', name='Restore 3 labels')
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')

    def review():
        button.tap() if width == 320 else button.click()
        expect(same).to_be_enabled()
        expect(dialog.get_by_role('img')).to_have_count(1)
        expect(dialog.get_by_role('row').nth(1)).to_contain_text('Question 3 · 1 ptRoot')
        expect(dialog.get_by_role('row').nth(3)).to_contain_text('Question 2 · 3 ptsLeaf')
        expect(alt).to_have_value(description)
        assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1')
        same.check()
        expect(apply).to_be_disabled()
        confirmed.check()
        expect(apply).to_be_enabled()

    review()
    alt.fill('1. Root')
    expect(confirmed).not_to_be_checked()
    expect(apply).to_be_disabled()
    page.keyboard.press('Escape')
    expect(undo).to_be_disabled()
    assert not saves
    if width > 320:
        review()
        other, updates, other_errors = open_draft(browser, width, store, assets)
        other.locator('#studio-draft-questions > fieldset').first.locator('[data-review-field=prompt]').fill('Keep this edit.')
        expect(other.locator('#studio-sync')).to_have_text('Saved')
        assert len(updates) == 1 and not other_errors
        other.close()
        apply.click()
        expect(dialog.get_by_role('status')).to_contain_text('Could not confirm')
        expect(apply).to_be_disabled()
        assert not saves
        page.reload()
        expect(cards.first.locator('[data-review-field=prompt]')).to_have_value('Keep this edit.')
    before = deepcopy(store['document'])
    review()
    if linked:
        alt.fill('A cross section with numbered arrows.')
        confirmed.check()
    apply.click()
    expect(dialog).to_have_count(0)
    expect(sync).to_have_text('Saved')
    expect(cards).to_have_count(5)
    expect(cards.nth(1).locator('[data-review-field=referenceKey]')).to_be_focused()
    after = store['document']
    expect(cards.get_by_role('button', name='Review 3 split labels')).to_have_count(1)
    if linked:
        groups = saved(store, 'load')
        assert not groups['sourceGroups'] and groups['reviewedLabelGroups'][0]['indices'] == [1, 2, 3]
        assert after['sourceLinks'] != before['sourceLinks']
    assert len(saves) == 1 and after['title'] == before['title']
    assert after['questions'][0] == before['questions'][0] and after['questions'][4] == signed
    for q, old, marker, term in zip(after['questions'][1:4], rows, (3, 1, 2), ('Leaf', 'Root', 'Stem')):
        assert q['prompt'] == prompt+f'\nLabel {marker}: ___' and q['referenceKey'] == term
        expected = dict(rows[0]['diagram'])
        if linked:
            expected['alt'] = 'A cross section with numbered arrows.'
        assert q['diagram'] == expected and q['type'] == 'essay' and q['points'] == old['points']
        assert not q['verified'] and not q['answerVerified'] and not q['approved']
        assert not {'answerCheck', 'answerSeal', 'verification', 'sourceCheck'}.intersection(q)
    assert 'Check the scale.' in after['questions'][1]['sourceWarning']
    undo.click()
    expect(button).to_be_visible()
    expect(sync).to_have_text('Saved')
    assert store['document'] == before
    page.locator('#studio-redo-draft').click()
    expect(button).to_have_count(0)
    expect(sync).to_have_text('Saved')
    assert store['document'] == after
    page.reload()
    expect(cards.locator('.studio-board img')).to_have_count(3)
    expect(cards.get_by_role('button', name='Review 3 split labels')).to_have_count(1)
    assert not errors and len(saves) == 3
    page.close()


if __name__ == '__main__':
    with sync_playwright() as p:
        browser = getattr(p, os.environ.get('STUDIO_BROWSER', 'chromium')).launch()
        for size in (320, 1180):
            for linked in (False, True):
                exercise(browser, size, linked)
        browser.close()
    print('Saved labels, second tab, undo and reopen passed.')
