"""Molecule authoring, real Studio autosave, native preview, publish and score in SQLite.

PHP_BIN=php BROWSER=chromium python -B tests/stemstudio_molecule_host.py
Optional MOLECULE_ACTIVITY supplies a Figure Studio 120° PCl5 pair question.
All requests are intercepted. No account, configured server or database is used.
"""
from copy import deepcopy
import json
import os
from pathlib import Path
import re

from playwright.sync_api import expect, sync_playwright

from stemstudio_figure_copies import API, load_response, php
from stemstudio_sketch_browser import button, install, page_html


STARTER = dict(type='figuremolecule', title='Molecular geometry', molecule='NH3', points=1,
               prompt='Rotate the model and answer the questions.', partial=True, showLonePairs=False,
               criteria=[dict(check='shape',weight=2),dict(check='geometry',weight=1),
                         dict(check='lone',weight=1),dict(check='angle',weight=2,tolerance=1)])
FILE = dict(format='figure-activity-12', type='figuremolecule', molecule='PCl5', points=1,
            title='Find a bond angle in 3D', partial=False, showLonePairs=False,
            prompt='Select two outer atoms whose bonds form the requested angle at the central atom.',
            criteria=[dict(check='pair',weight=1,target=120)])
# Answer the three different questions with the same submissions in turn.
# Any unwanted reuse of the first question's key or partial scores is visible.
ANSWERS = ['4,3,1,2,1,106.5','4,-,-,-,-,-','4,3,1,2,1,106.499','5,-,2,2,1,104.5','5,-,-,-,-,-',
           '-,-,-,3,1,-','-,-,-,1,2,-','-,-,-,2,4,-','-,-,-,1,2,120','4,3,1,2,2,107','']
EXPECTED = [
    [1,2/6,4/6,0,0,0,0,0,0,0,0],
    [0,0,0,1,3/6,0,0,0,0,0,0],
    [0,0,0,0,0,1,1,0,0,0,0]
]


class Session:
    def __init__(self, questions=None):
        self.saved = dict(revision=1, document=dict(title='3D chemistry', questions=questions or []))
        self.assignment = None
        self.trials = []
        self.rows = []

    def __call__(self, action, request):
        if action == 'load':
            return load_response(self.saved)
        assert action in ('previewItem','autosave','check','saveDraft','trialItem','publish'), action
        body = request.post_data_json
        if 'revision' in body:
            assert body['revision'] == self.saved['revision']
        if action == 'trialItem':
            self.trials.append(body)
        result = php(API, dict(action=action, body=body, saved=self.saved,
                               attempts=[dict(qn0=text) for text in ANSWERS]))
        if action == 'publish':
            self.rows = result.pop('rows')
            self.assignment = result.pop('assignment')
        if 'saved' in result:
            self.saved = result['saved']
        if action == 'autosave':
            return {'revision': self.saved['revision']}
        return result


def damaged(browser, html):
    # Autosave deliberately keeps incomplete questions. A single damaged
    # rule must leave the original intact and the remaining cards accessible.
    broken = deepcopy(STARTER)
    broken['criteria'][-1]['tolerance'] = 50
    api = Session([broken, STARTER])
    before = deepcopy(api.saved)
    page, errors = install(browser, 320, html, api)
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(2)
    expect(cards.first.locator('.smm [role=alert]')).to_contain_text('angle tolerance')
    expect(cards.last.get_by_role('combobox', name='Molecule', exact=True)).to_have_value('NH3')
    page.locator('#studio-check').click()
    expect(page.locator('#studio-preview article')).to_have_count(2)
    expect(page.locator('#studio-publish')).to_be_disabled()
    assert api.saved == before
    button(cards.first, 'Remove question').press('Enter')
    expect(cards).to_have_count(1)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert api.saved['document']['questions'] == [STARTER]
    page.locator('#studio-undo-draft').click()
    expect(cards).to_have_count(2)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert api.saved['document'] == before['document']
    assert not errors, errors
    page.close()


def private_grades(api, items):
    assert api.assignment['itemorder'] == '41,42,43,44'
    assert int(api.assignment['ptsposs']) == 5 + sum(q['points'] for q in items)
    assert [r['qid'] for r in api.rows] == [42,43,44]
    assert len({r['id'] for r in api.rows}) == 3
    for item, row, correct in zip(items, api.rows, EXPECTED):
        public = row['student']
        assert not public['errors'] and 'ans' not in public['jsparams']
        # Source code includes option names and math for the separate
        # exploration view. Inspect the actual learner setup and HTML.
        script = public['jsparams']['scripts'][0][1]
        config = json.loads(re.search(r'window\.FigureMolecule\.start\((\{.*\})\);\}\);$', script).group(1))
        fields = {'id','qn','model','checks'}
        if item['molecule']=='PCl5':
            assert config['target'] == 120
            fields.add('target')
        assert set(config)==fields and set(config['model']) == {'name','open','atoms','lone'}
        assert config['checks']==[rule['check'] for rule in item['criteria']]
        assert config['model']['name'] == item['molecule']
        assert len(config['model']['lone']) == (2 if item['showLonePairs'] else 0)
        assert item['prompt'] in public['html']
        assert all(token not in public['html'] for token in ('107°','104.5°','±0.5','1–3','shares','Private'))
        assert len(row['scores']) == len(correct)
        for text, actual, expected in zip(ANSWERS, row['scores'], correct):
            assert len(actual)==1 and abs(actual[0]-expected)<1e-10, (item['molecule'], text, actual, expected)


def exercise(browser, width, html, activity):
    mobile = width == 320
    api = Session()
    page, errors = install(browser, width, html, api)
    cards = page.locator('#studio-draft-questions > fieldset')
    first, second, last = [cards.nth(i) for i in range(3)]
    sync = page.locator('#studio-sync')
    live = page.locator('#studio-live')
    previews = page.locator('#studio-preview article')
    publish = page.locator('#studio-publish')
    message = page.locator('#studio-message')
    undo, redo = page.locator('#studio-undo-draft'), page.locator('#studio-redo-draft')

    def press(control):
        if mobile and control.evaluate("el=>!!el.closest('#studio-live')"):
            # Reveal the nested scroll pane before tapping. WebKit can
            # otherwise subtract its current scrollTop twice on auto-scroll.
            control.evaluate("el=>el.scrollIntoView({block:'center',inline:'nearest',behavior:'instant'})")
            expect(control).to_be_in_viewport(ratio=.95)
        control.tap() if mobile else control.press('Enter')

    def field(card, label):
        return card.get_by_label(label, exact=True)

    def combo(card, label):
        return card.get_by_role('combobox', name=label, exact=True)

    def stored():
        expect(sync).to_have_text('Saved')
        assert not errors, errors
        return deepcopy(api.saved['document']['questions'])

    def fits():
        wrong = page.evaluate("""()=>{
            const els=[document.documentElement,...document.querySelectorAll(
              '.smm,.smm-dialog,.smm-rules,.smm-row,.fmolecule,.fm-stage')];
            return els.filter(x=>x.clientWidth && x.scrollWidth>x.clientWidth+1)
                .map(x=>[x.className,x.clientWidth,x.scrollWidth]);
        }""")
        assert not wrong and not errors, (wrong,errors)

    def starter(title):
        press(page.locator('#studio-browse'))
        picker = page.locator('#studio-filter')
        combo(picker,'Subject').select_option(label='Chemistry')
        field(picker,'Search topics and objectives').fill(title)
        press(page.locator('#studio-results').get_by_text(title, exact=True).locator('..'))

    def upload(data):
        file = dict(name='molecule.activity.json', mimeType='application/json', buffer=data)
        if data != activity:
            page.locator('#studio-activity-file').set_input_files(file)
        else:
            with page.expect_file_chooser() as chooser:
                button(page,'Import figure activity').press('Enter')
            chooser.value.set_files(file)

    def trial(scope, score):
        count = len(api.trials)
        press(button(scope,'Check trial score'))
        expect(scope.locator('.studio-trial [role=status]')).to_contain_text(score)
        assert len(api.trials)==count+1
        return api.trials[-1]

    expect(button(page,'Import figure activity')).to_be_visible()
    before = deepcopy(api.saved)
    upload(json.dumps(dict(FILE, approved=True, worksheetImport=True)).encode())
    expect(message).to_contain_text('graded 3D molecule')
    upload(json.dumps(dict(FILE, criteria=[dict(check='pair',weight=1,target=91)])).encode())
    expect(message).to_contain_text('supported angle')
    upload(json.dumps(dict(FILE,criteria=FILE['criteria']+[dict(check='angle',weight=2,tolerance=0)])).encode())
    expect(message).to_contain_text('one bond angle task')
    expect(cards).to_have_count(0)
    assert before == api.saved

    starter('Molecular geometry')
    expect(cards).to_have_count(1)
    assert stored()==[STARTER]
    field(first,'Points').fill('6')
    field(first,'Title').fill('Private ammonia check')
    field(first,'Prompt').fill('Use the ammonia model and answer the questions.')
    combo(first,'Angle tolerance').select_option('0.5')
    first_item = stored()[0]
    assert first_item['criteria'][-1]==dict(check='angle',weight=2,tolerance=.5)
    assert first_item['points']==6 and first_item['title']=='Private ammonia check'
    expect(live.locator('.fm-scene')).to_be_visible()
    expect(live).not_to_contain_text('Private')
    expect(live).not_to_contain_text('107°')
    fits()

    # The teacher's own trial and native live preview use separate players.
    # Neither a pending edit nor a released score may change the saved key.
    before = deepcopy(api.saved)
    combo(live, 'Molecular shape').select_option('4')
    entry = button(first, 'Try as student')
    expect(entry).to_have_count(1)
    assert entry.bounding_box()['y'] < first.locator('.smm-rules').bounding_box()['y']
    press(button(first,'Try as student'))
    dialog = first.get_by_role('dialog', name='Try as student')
    expect(dialog.locator('.fm-scene')).to_be_visible()
    if not mobile:
        assert dialog.locator('.fmolecule').bounding_box()['width'] >= 630
        assert dialog.locator('.fm-layout').evaluate('n=>getComputedStyle(n).gridTemplateColumns.split(" ").length===2')
    combo(dialog,'Molecular shape').select_option('4')
    press(button(dialog,'Check trial score'))
    expect(dialog.locator('.smm-results')).to_contain_text('2 of 6 points')
    combo(dialog,'Electron geometry').select_option('3')
    combo(dialog,'Lone pairs on the central atom').select_option('1')
    press(button(dialog,'Select atom 2'))
    press(button(dialog,'Select atom 1'))
    field(dialog,'Angle in degrees').fill('106.5')
    field(dialog,'Angle in degrees').press('Enter')
    expect(dialog.locator('.smm-results')).to_contain_text('6 of 6 points')
    fits()
    press(button(dialog,'Done'))
    expect(button(first,'Try as student')).to_be_focused()
    expect(live.locator('[data-trial-field=qn0]')).to_have_value('4,-,-,-,-,-')
    assert api.saved==before
    press(button(first,'Duplicate'))
    expect(cards).to_have_count(2)
    assert stored()==[first_item,first_item]
    press(undo)
    expect(cards).to_have_count(1)
    press(redo)
    expect(cards).to_have_count(2)
    combo(second,'Molecule').select_option('H2O')
    field(second,'Title').fill('Private water check')
    field(second,'Prompt').fill('Use the water model and answer the questions.')
    field(second,'Show lone pairs').check()
    field(second,'Electron geometry').uncheck()
    combo(second,'Molecular shape weight').select_option('3')
    items = stored()
    assert items[0]==first_item and items[1]['molecule']=='H2O' and items[1]['showLonePairs']
    assert items[1]['criteria']==[dict(check='shape',weight=3),dict(check='lone',weight=1),
                                  dict(check='angle',weight=2,tolerance=.5)]
    press(undo)
    expect(combo(second, 'Molecular shape weight')).to_have_value('2')
    press(redo)
    expect(combo(second, 'Molecular shape weight')).to_have_value('3')
    assert stored()==items
    upload(activity)
    expect(cards).to_have_count(3)
    exported = json.loads(activity)
    assert exported.pop('format')=='figure-activity-12'
    items.append(exported)
    assert stored()==items
    expect(combo(last,'Requested angle')).to_have_value('120')
    before = deepcopy(api.saved)
    combo(last,'Molecule').select_option('NH3')
    last.locator('dialog').press('Escape')
    expect(combo(last,'Molecule')).to_have_value('PCl5')
    assert api.saved == before
    press(page.locator('#studio-save-draft'))
    expect(message).to_contain_text('Checked draft saved')
    assert stored()==items
    page.reload()
    expect(cards).to_have_count(3)
    expect(undo).to_be_disabled()
    expect(combo(first,'Angle tolerance')).to_have_value('0.5')
    expect(combo(second,'Molecular shape weight')).to_have_value('3')
    expect(field(second,'Electron geometry')).not_to_be_checked()
    expect(combo(last,'Requested angle')).to_have_value('120')
    assert stored()==items
    press(page.locator('#studio-check'))
    expect(previews).to_have_count(3)
    expect(publish).to_be_enabled()
    for panel in [previews.nth(i) for i in range(3)]:
        expect(panel.locator('.fm-scene')).to_be_visible()
        expect(panel).not_to_contain_text('Private')
    before = deepcopy(api.saved)
    first_view, second_view, third_view = [previews.nth(i) for i in range(3)]
    for i in (3,1):
        press(button(third_view, f'Select atom {i}'))
    assert trial(third_view,'1 of 1 point')['responses']=={'qn0':'-,-,-,3,1,-'}
    combo(second_view,'Molecular shape').select_option('5')
    assert trial(second_view,'3 of 6 points')['responses']=={'qn0':'5,-,-,-,-,-'}
    combo(first_view,'Molecular shape').select_option('4')
    assert trial(first_view,'2 of 6 points')['responses']=={'qn0':'4,-,-,-,-,-'}
    submitted = len(api.trials)
    field(first_view,'Angle in degrees').fill('1e2')
    expect(field(first_view,'Angle in degrees')).to_have_attribute('aria-invalid','true')
    expect(first_view.locator('.studio-trial [role=status]')).not_to_contain_text('2 of 6 points')
    check = button(first_view,'Check trial score')
    if check.is_enabled():
        press(check)
    expect(first_view.locator('.studio-trial [role=status]')).to_contain_text(re.compile('angle',re.I))
    assert len(api.trials) == submitted
    press(button(first_view,'Reset response'))
    expect(field(first_view,'Angle in degrees')).to_have_value('')
    expect(first_view.locator('[data-trial-field=qn0]')).to_have_value('')
    expect(third_view.locator('[data-trial-field=qn0]')).to_have_value('-,-,-,3,1,-')
    expect(button(first_view,'Undo answer')).to_be_disabled()
    expect(publish).to_be_enabled()
    assert api.saved==before
    fits()
    press(publish)
    expect(sync).to_have_text('Added to assessment')
    assert api.saved['document']==dict(before['document'],published=[42,43,44])
    private_grades(api,items)
    published = deepcopy(api.saved)
    page.reload()
    expect(cards).to_have_count(3)
    expect(sync).to_have_text('Added to assessment')
    expect(cards.locator('input,textarea,select,.smm')).to_have_count(0)
    expect(publish).to_be_disabled()
    for card in [first,second,last]:
        press(card.locator('summary').first)
    expect(first).to_contain_text('Molecular shape · Trigonal pyramidal · 2 shares')
    expect(first).to_contain_text('107° · 1–2')
    expect(first).to_contain_text('±0.5°')
    expect(second).to_contain_text('Molecular shape · Bent · 3 shares')
    expect(second).to_contain_text('104.5° · 1–2')
    expect(last).to_contain_text('120° · 1–2, 1–3, 2–3')
    press(button(last,'Preview question'))
    expect(live.locator('.fm-atom')).to_have_count(5)
    for i in (1,2):
        press(button(live, f'Select atom {i}'))
    assert trial(live,'1 of 1 point')['responses']=={'qn0':'-,-,-,1,2,-'}
    assert api.saved==published
    fits()
    press(button(second, 'Copy to new draft'))
    expect(cards).to_have_count(1)
    expect(combo(first,'Molecule')).to_have_value('H2O')
    assert stored()==[items[1]]
    combo(first,'Molecular shape weight').select_option('4')
    assert stored()[0]['criteria'][0]['weight']==4
    assert published['document']['questions']==items
    private_grades(api,items)
    assert not errors, errors
    page.close()
    print(width, 'px molecule import, starter, edit, duplicate, undo, save, trial, publication and copy passed')


if __name__=='__main__':
    activity = Path(os.environ['MOLECULE_ACTIVITY']).read_bytes() if 'MOLECULE_ACTIVITY' in os.environ else json.dumps(FILE).encode()
    html = page_html()
    with sync_playwright() as pw:
        browser = getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        damaged(browser, html)
        for screen in (320,1180):
            exercise(browser,screen,html,activity)
        browser.close()
