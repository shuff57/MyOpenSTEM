"""Teacher-selected graph grading with real verSHion, PHP and local synthetic inputs only."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_activity_preview import fixture as prepare
from stemstudio_graph_question import fixture as graph

ACTION = 'Grade a choice and explanation'
QUESTION = 'During which interval did the walker rest?'
EXPLAIN = 'Explain how the change in distance supports your answer.'
RUBRIC = 'Uses distance evidence | 2\nExplains the choice | 1'
PHP = r"""
require 'includes/sanitize.php';
require $argv[1].'/includes/stemstudiotrial.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('x',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$data=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
if (isset($data['draft'])) {
    $DBH->exec('CREATE TABLE imas_stemstudio (assessmentid INTEGER,ownerid INTEGER, kind TEXT, revision INTEGER,
        document TEXT, modified INTEGER, PRIMARY KEY(assessmentid,ownerid,kind))');
    $DBH->exec("INSERT INTO imas_stemstudio VALUES (1,1,'draft',1,'{}',0)");
    $draft=stemStudioNormalizeDraft($data['draft']);
    stemStudioSave($DBH,1,1,'draft',1,$draft);
    $out=stemStudioLoad($DBH,1,1,'draft')['document'];
} elseif (isset($data['responses'])) {
    $out=stemStudioTrial($DBH,$data['item'],$data['responses'],true);
} else {
    $item=$data['item'];
    if (!empty($data['preview'])) $item['approved']=true;
    $out=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
    if (isset($data['student']) && !isset($out['error'])) {
        $q=stemStudioCompileQuestion($item,true);
        $view=stemStudioStandalone($DBH,$q,7,true)->displayQuestion(0,['showans'=>false,'includeans'=>false]);
        if (isset($view['jsparams']['ans']) || !empty($view['errors'])) throw new Exception('Bad learner view');
        $out['student']=[filter($view['html']),$view['jsparams']??[]];
        $out['rubrics']=stemStudioDraftRubricOverrides($item);
    }
}
echo json_encode($out,JSON_THROW_ON_ERROR);
"""


def native(directory, **payload):
    result = subprocess.run([os.environ.get('PHP_BIN', 'php'), '-d', 'allow_url_fopen=0',
                             '-d', 'disable_functions=curl_exec,curl_multi_exec,fsockopen,stream_socket_client',
                             '-r', PHP, str(directory)], cwd=ROOT, input=json.dumps(payload).encode(),
                            capture_output=True, timeout=20)
    assert result.returncode == 0, (result.stdout, result.stderr)
    return json.loads(result.stdout)


def questions(folder):
    prepare(folder)
    (folder/'includes/stemstudio.php').symlink_to(ROOT/'includes/stemstudio.php')
    shutil.copy(ROOT/'includes/stemstudiotrial.php', folder/'includes')
    doc, images = graph()
    for key, picture in images.items():
        (folder/'assessment/qimages'/(key+'.png')).write_bytes(picture)
    one = doc['questions'][0]
    del one['units'], one['number']
    one.update(type='essay', points=1, prompt='Use the graph to identify a rest interval and justify your choice.',
               rubric=RUBRIC, verified=True, answerVerified=True, verification='Old review',
               sourceCheck='PRIVATE SOURCE CHECK', answerCheck='PRIVATE CHECK', answerSeal='PRIVATE SEAL',
               librarySection='Motion', sourcePage=1)
    multi = dict(one, type='multipart', title='Exercise with a shared graph', points=3,
                 prompt='Use the graph for all parts.', referenceKey='PRIVATE OVERVIEW',
                 parts=[dict(type='number', prompt='Report the final distance in km.', number='40',
                             points=1.5, tolerance='0'),
                        dict(type='essay', prompt='Identify both rising intervals.', points=.75,
                             referenceKey='PRIVATE INTERVALS', rubric=RUBRIC),
                        dict(type='essay', prompt='Explain the start.', points=.75, referenceKey='PRIVATE NOTES')])
    del multi['rubric']
    raw = dict(one, diagram=one['diagram']['originalCrop'], title='A matching crop')
    return [one, multi, raw], images


def privacy(out, item, index):
    assert 'error' not in out, out.get('error')
    text = json.dumps(out['student'])
    assert item['diagram']['id'] in text
    for private in ('PRIVATE', 'Uses distance evidence', 'originalCrop', item['diagram']['originalCrop']['id'],
                    'sourceCheck', 'worksheetGraph', 'sourceLabel', 'Original warning.'):
        assert private not in text, private
    rubrics = out['rubrics']['parts']
    assert rubrics[str(index)] == RUBRIC, rubrics


def ineligible(page, source):
    page.evaluate("""async ([one,multi])=>{
        const {offerGraphReasoning}=await import('/javascript/stemstudio-graph-reasoning.js?v=1');
        function available(item,published=false) {
            const draft={questions:[item],published};
            return offerGraphReasoning({item,state:{draft},button:()=>document.createElement('button')});
        }
        if (!available(one) || !available(multi) || available(one,true)) throw Error('Eligibility');
        for (const change of [
            {type:'number',number:'7'},{worksheetImport:false},{variants:'4,5\\n6,7'},{bestOf:2},
            {diagram:one.diagram.originalCrop},{diagram:{...one.diagram,labels:'A,B'}},
            {diagram:{...one.diagram,params:{...one.diagram.params,diagram:'{}'}}},
            {qid:9},{pin:{x:2,y:12}},{figure:'wave'},{hintNotes:'Keep'},{responseLayout:{slots:[]}},
            {points:0},{points:1.5},{parts:multi.parts},{prompt:'Measure ___ and explain.'}
        ]) if (available({...one,...change})) throw Error('Unsafe split '+Object.keys(change));
        for (const change of [
            {points:2},{parts:[{...multi.parts[0],pin:{x:4,y:8}},...multi.parts.slice(1)]},
            {prompt:'Use the result in part 2.'},{bestOf:2},
            {parts:[{...multi.parts[0],type:'choices',wrong4:'Dropped option'},...multi.parts.slice(1)]},
            {parts:[{...multi.parts[0],type:'multans',correct7:'Dropped option'},...multi.parts.slice(1)]},
            {points:8,parts:Array(8).fill({...multi.parts[1],points:1})},
            {points:1,parts:[{...multi.parts[1],points:.01},{...multi.parts[0],points:.99}]}
        ]) if (available({...multi,...change})) throw Error('Unsafe multipart split '+Object.keys(change));
    }""", source)


def exercise(browser, width, html, directory, source, images, crops=False):
    if crops:
        raw = source[-1]
        binary = dict(raw, points=3, prompt='Use the distance–time graph. Did the rider stop? How do you know?',
                      hintNotes='PRIVATE HINT', referenceKey='PRIVATE REFERENCE')
        intervals = dict(raw, prompt='Use the graph. Which time intervals have the greatest distance gain? Explain.',
                         referenceKey='PRIVATE EVIDENCE')
        intervals['diagram']=dict(raw['diagram'],pdfObjects={'version':1,'cropCheck':'12345678'})
        bad_id = 'studio-' + 'd'*64
        images = {**images, bad_id: b'Unreadable image'}
        broken = dict(binary, diagram=dict(raw['diagram'], id=bad_id))
        source = [binary, intervals, broken, raw]
    page = browser.new_page(viewport={'width': width, 'height': 840}, has_touch=width < 500, service_workers='block')
    page.set_default_timeout(8500)
    saves, errors, trials, previews = [], [], [], []
    page.on('pageerror', lambda e: errors.append(str(e)))

    def serve(route):
        request = route.request
        url = urlsplit(request.url)
        if request.url.startswith('blob:https://studio.test/'):
            return route.continue_()
        assert url.hostname == 'studio.test'
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                return route.fulfill(json={'draft': {'document': saves[-1] if saves else None, 'revision': len(saves)},
                    'worksheet': {'document': None, 'revision': 0}, 'courseBooks': [], 'coursePdfs': [],
                    'settings': {'revision': 0, 'document': {'grading': False, 'rubricOverrides': {},
                        'hints': 'none', 'rubric': '', 'hintNotes': ''}}})
            if action == 'convertWorksheet':
                return route.fulfill(json={'draft': {'title': 'Motion', 'questions': source},
                    'usage': {'calls': 0, 'total': 0, 'latest': 0}})
            if action == 'importCost':
                return route.fulfill(json={'usage': {'calls': 0, 'total': 0, 'latest': 0}})
            if action == 'autosave':
                body = request.post_data_json
                assert body['revision'] == len(saves)
                saves.append(body['draft'])
                return route.fulfill(json={'revision': len(saves)})
            if action == 'previewItem':
                item = request.post_data_json['item']
                preview = native(directory, item=item, preview=True)
                if item.get('parts') and any(p['type'] in ('choices', 'multans') for p in item['parts']):
                    assert not item.get('approved') and not item.get('verified')
                    assert not set(item) & {'sourceCheck', 'answerSeal', 'answerCheck'}
                    if crops and not previews:
                        # A valid but different drawing must block the split.
                        other = next(key for key in images if key not in (bad_id, item['diagram']['id']))
                        preview['html'] = preview['html'].replace(item['diagram']['id'], other)
                    previews.append(item)
                return route.fulfill(json={'check': preview})
            if action == 'trialItem':
                result = native(directory, **request.post_data_json)
                trials.append(result['parts'])
                return route.fulfill(json=result)
            errors.append(action)
            return route.abort()
        if url.path.startswith('/assessment/qimages/'):
            return route.fulfill(content_type='image/png', body=images[Path(url.path).stem])
        asset = (ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*', serve)
    page.goto('https://studio.test/course/stemstudio.php')
    cards = page.locator('#studio-draft-questions > fieldset')
    dialog = page.get_by_role('dialog', name=ACTION)
    button = lambda scope, name: scope.get_by_role('button', name=name, exact=True)

    def click(scope, name):
        control = button(scope, name)
        control.tap() if width < 500 else control.click()

    def fill(label, value):
        dialog.get_by_role('spinbutton' if label=='Points for the choice' else 'textbox',
                           name=label, exact=True).fill(value)

    def choose(label, value):
        dialog.get_by_role('combobox', name=label, exact=True).select_option(value)

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]['questions']

    def fits():
        assert dialog.evaluate('d=>d.scrollWidth<=d.clientWidth+1 && document.body.scrollWidth<=innerWidth+1')

    page.locator('#studio-upload').click()
    upload = page.locator('#studio-worksheet-source')
    upload.locator('input[type=file]').set_input_files({'name': 'motion.png', 'mimeType': 'image/png',
        'buffer': images[source[-1]['diagram']['id']]})
    upload.locator('button[type=submit]').click()
    expect(cards).to_have_count(len(source))
    page.locator('#studio-close-compare').click()
    original = saved()
    # Imports arrive unapproved, even when the reply says otherwise.
    assert original == [{**q, 'approved': False} if 'approved' in q else q for q in source]
    source = original
    expect(button(cards.last, ACTION)).to_have_count(0)
    if crops:
        # Each card independently retains the original image and text.
        expect(cards.nth(2)).to_contain_text('Restore the missing graph')
        expect(button(cards.nth(2), ACTION)).to_have_count(0)
        prompt = cards.first.locator('[data-review-field=prompt]').first
        for text in ('How can you tell which section is steeper?', 'Did the rider rest?',
                     'Can you tell which line rises? Explain.', 'Did the rider rest or slow down? Explain.',
                     'When was the rider fastest? Explain and calculate the speed.',
                     'When was the rider fastest? How long did it last?', 'When was the distance greatest? Why?',
                     'Did the rider rest? Explain. List the times.', 'Did the rider rest? Why? Where?'):
            prompt.fill('Use the graph. '+text)
            expect(button(cards.first, ACTION)).to_have_count(0)
        prompt.fill(binary['prompt'])
        expect(button(cards.first, ACTION)).to_be_visible()
        click(cards.first, ACTION)
        expect(dialog.locator('img')).to_have_count(1)
        fits()
        for answer in ('Yes', 'No'):
            expect(dialog.get_by_role('combobox', name='Grade '+answer)).to_have_value('')
        expect(dialog.get_by_label('Points for the choice')).to_have_value('')
        fill('Choice prompt', 'Choose one answer about the rider.')
        fill('Explanation prompt', EXPLAIN)
        fill('Points for the choice', '.75')
        choose('Grade Yes', 'right')
        click(dialog, 'Preview split')
        expect(dialog).to_contain_text('Choose how each option is graded')
        choose('Grade No', 'wrong')
        click(dialog, 'Preview split')
        expect(dialog).to_contain_text('must show the same worksheet graph')
        expect(button(dialog, 'Apply split')).to_have_count(0)
        expect(dialog.get_by_label('Explanation prompt')).to_have_value(EXPLAIN)
        click(dialog, 'Preview split')
        preview = dialog.locator('.studio-question-preview')
        expect(preview.locator('input[type=radio]')).to_have_count(2)
        expect(preview).not_to_contain_text('PRIVATE')
        expect(preview).to_contain_text(binary['prompt'])
        expect(button(dialog, 'Apply split')).to_be_disabled()
        preview.get_by_label('Yes', exact=True).check()
        click(dialog, 'Check trial score')
        expect(dialog.locator('.studio-trial > p[role=status]')).to_contain_text('0.75')
        assert trials[-1] == [{'credit': 1, 'points': .75}, {'credit': None, 'points': 2.25}]
        click(dialog, 'Edit choices')
        expect(dialog.get_by_label('Choice prompt')).to_have_value('Choose one answer about the rider.')
        expect(dialog.get_by_label('Explanation prompt')).to_have_value(EXPLAIN)
        click(dialog, 'Preview split')
        dialog.get_by_label('I checked the graph is legible').check()
        before = saved()
        click(dialog, 'Apply split')
        first = saved()
        assert first[1:] == before[1:] and first[0] == previews[-1]
        assert first[0]['hintNotes'] == binary['hintNotes']
        assert first[0]['parts'][1]['prompt'] == EXPLAIN
        page.locator('#studio-undo-draft').click()
        assert saved() == before
        page.locator('#studio-redo-draft').click()
        assert saved() == first
        click(cards.nth(1), ACTION)
        expect(dialog).to_contain_text('Include all ties')
        fits()
        fill('Points for the choice', '.35')
        for i, value in enumerate(('0–2 min', '2–6 min', '6–10 min'), 1):
            if i == 3:
                click(dialog, 'Add option')
            expect(dialog.get_by_label('Option '+str(i), exact=True)).to_have_value('')
            fill('Option '+str(i), value)
            choose('Grade option '+str(i), 'wrong' if i == 2 else 'right')
        click(dialog, 'Preview split')
        expect(preview.locator('input[type=checkbox]')).to_have_count(3)
        fits()
        for text, credit in [('0–2 min', 0), ('6–10 min', 1), ('2–6 min', 0)]:
            preview.get_by_label(text, exact=True).check()
            click(dialog, 'Check trial score')
            expect(dialog.locator('.studio-trial > p[role=status]')).to_contain_text('0.35' if credit else '0 of')
            assert trials[-1] == [{'credit': credit, 'points': .35}, {'credit': None, 'points': .65}]
        dialog.get_by_label('I checked the graph is legible').check()
        click(dialog, 'Apply split')
        final = saved()
        assert final[0] == first[0] and final[1] == previews[-1] and final[2:] == original[2:]
        for q, prior in zip(final[:2], original):
            assert all(q[k] == prior[k] for k in ('diagram', 'prompt', 'points', 'sourceLabel', 'sourcePage'))
            assert q['parts'][1]['referenceKey'] == prior['referenceKey'] and q['parts'][1]['rubric'] == RUBRIC
            assert 'error' in native(directory, item=q)
            out = native(directory, item=dict(q, approved=True), student=True)
            assert out['rubrics']['parts']['1'] == RUBRIC
            assert 'PRIVATE' not in json.dumps(out['student']) and q['diagram']['id'] in out['student'][0]
        assert native(directory, draft={'questions': final[:2]})['questions'] == final[:2]
        page.reload()
        expect(cards).to_have_count(len(source))
        expect(cards.first.get_by_label('Part rubric', exact=True)).to_have_value(RUBRIC)
        expect(cards.nth(1).get_by_label('Correct option 2', exact=True)).to_have_value('6–10 min')
        expect(button(cards.first, ACTION)).to_have_count(0)
        assert not errors, errors
        page.close()
        print(width, 'px · original image, binary and tied intervals, explicit grades, private hints and recovery passed')
        return
    share = 'Use graph on related questions'
    expect(button(cards.first, share)).to_be_visible()
    # The single-choice compiler has room for just three distractors. Never
    # save the extra label and silently omit it from the learner's choices.
    ineligible(page, original)
    click(cards.first, ACTION)
    fill('Choice prompt', QUESTION)
    choose('Answer options', 'custom')
    fill('Option 1', 'Start to M')
    choose('Grade option 1', 'right')
    click(dialog, 'Preview split')
    expect(dialog).to_contain_text('Give every included option')
    # Pasted text can contain zero-width breaks, soft hyphens or marks.
    # Two visually identical labels cannot receive different scores.
    for duplicate in ('start  to M', 'Start\u200b to M', 'Start to\u00ad M', 'Start to M\u2060'):
        fill('Option 2', duplicate)
        click(dialog, 'Preview split')
        expect(dialog).to_contain_text('different label')
    fill('Option 2', '\u200b\u2060')
    click(dialog, 'Preview split')
    expect(dialog).to_contain_text('Give every included option')
    for reference in ('All of the above','Both options A and B','Choices (A) or (B)',
                      'Options 1, 2 and 3','Both answers above','Answer (C)'):
        fill('Option 2',reference)
        click(dialog, 'Preview split')
        expect(dialog).to_contain_text('Options can appear in any order')
    # Point names and STEM notation are content. Preserve them literally in
    # both the saved proposal and the rendered, shuffled learner labels.
    visible=['Points A and B','vitamins A and C','H₂ + O₂','Δv = −2 m/s²']
    for i,text in enumerate(visible,1):
        if i>=3:
            click(dialog, 'Add option')
        fill('Option '+str(i),text)
    click(dialog, 'Preview split')
    sample=dialog.locator('.studio-question-preview')
    expect(sample.locator('input[type=radio]')).to_have_count(4)
    for text in visible:
        expect(sample.get_by_label(text,exact=True)).to_have_count(1)
    assert [previews[-1]['parts'][0][key] for key in ('correct','wrong1','wrong2','wrong3')]==visible
    click(dialog, 'Edit choices')
    fill('Option 1', 'Start to M')
    fill('Option 2', 'M to N')
    for i in range(3, 6):
        if i==5:
            click(dialog, 'Add option')
        fill('Option '+str(i), 'Label '+str(i))
    click(dialog, 'Preview split')
    expect(dialog).to_contain_text('at most four options')
    fits()
    choose('Grade option 5', 'omit')
    click(dialog, 'Preview split')
    expect(dialog.locator('.studio-question-preview input[type=radio]')).to_have_count(4)
    expect(dialog.locator('.studio-question-preview')).not_to_contain_text('Label 5')
    dialog.get_by_label('I checked the graph').check()
    # A programmatic edit cannot reuse a previous human confirmation.
    dialog.locator('input').evaluate_all("""list=>{
        list.find(e=>e.value==='Start to M').value='Changed since preview';
    }""")
    click(dialog, 'Apply split')
    expect(dialog).to_contain_text('choices changed')
    click(dialog, 'Cancel')
    assert saved() == original

    click(cards.first, ACTION)
    fill('Choice prompt', 'Did the walker pause?')
    choose('Answer options', 'binary')
    choose('Grade Yes', 'right')
    click(dialog, 'Preview split')
    expect(dialog.locator('.studio-question-preview input[type=radio]')).to_have_count(2)
    assert previews[-1]['parts'][0]['correct'] == 'Yes'
    dialog.get_by_label('I checked the graph').check()
    # Simulate the original card changing while the native preview is open.
    cards.first.locator('[data-review-field=prompt]').first.evaluate("""el=>{
        el.value='The instructor changed this task.';
        el.dispatchEvent(new Event('input',{bubbles:true}));
    }""")
    click(dialog, 'Apply split')
    expect(dialog).to_contain_text('question changed')
    click(dialog, 'Cancel')
    assert saved()[0]['type'] == 'essay'
    page.locator('#studio-undo-draft').click()
    assert saved() == original
    click(cards.first, ACTION)
    expect(dialog).to_be_visible()
    fits()
    fill('Choice prompt', QUESTION)
    choose('Grade M to N', 'right')
    page.keyboard.press('Escape')
    expect(dialog).to_contain_text('Unsaved changes')
    click(dialog, 'Cancel')
    assert saved() == original

    click(cards.first, ACTION)
    click(dialog, 'Preview split')
    expect(dialog).to_contain_text('Write both')
    fill('Choice prompt', QUESTION)
    fill('Explanation prompt', EXPLAIN)
    fill('Points for the choice', '1')
    click(dialog, 'Preview split')
    expect(dialog).to_contain_text('Leave at least')
    fill('Points for the choice', '.4')
    choose('Grade M to N', 'right')
    click(dialog, 'Preview split')
    expect(dialog.get_by_role('heading', name='Teacher key')).to_be_visible()
    fits()
    expect(button(dialog, 'Apply split')).to_be_disabled()
    preview = dialog.locator('.studio-question-preview')
    expect(preview.locator('img')).to_have_count(1)
    expect(preview).to_contain_text(EXPLAIN)
    expect(preview).not_to_contain_text('PRIVATE')
    expect(preview.locator('input[type=radio]')).to_have_count(3)
    preview.get_by_label('M to N', exact=True).check()
    click(dialog, 'Check trial score')
    expect(dialog.locator('.studio-trial > p[role=status]')).to_contain_text('0.4')
    assert trials[-1] == [{'credit': 1, 'points': .4}, {'credit': None, 'points': .6}], trials
    click(dialog, 'Edit choices')
    expect(dialog.get_by_label('Choice prompt')).to_have_value(QUESTION)
    expect(dialog.get_by_label('Points for the choice')).to_have_value('.4')
    click(dialog, 'Preview split')
    expect(dialog.locator('.studio-question-preview input[type=radio]')).to_have_count(3)
    preview.get_by_label('Start to M', exact=True).check()
    click(dialog, 'Check trial score')
    expect(dialog.locator('.studio-trial > p[role=status]')).to_contain_text('0 of')
    assert trials[-1][0]['credit'] == 0
    assert saved() == original
    dialog.get_by_label('I checked the graph').check()
    click(dialog, 'Apply split')
    updated = saved()
    one = updated[0]
    assert updated[1:] == source[1:] and one == previews[-1]
    assert one['parts'][0] == dict(type='choices', correct='M to N', wrong1='Start to M', wrong2='N to End',
                                   prompt=QUESTION, points=.4)
    assert one['parts'][1] == dict(type='essay', prompt=EXPLAIN, points=.6,
                                   referenceKey=source[0]['referenceKey'], rubric=RUBRIC)
    assert not set(one) & {'referenceKey', 'rubric', 'answerCheck', 'sourceCheck', 'answerSeal'}
    for name in ('diagram', 'sourcePage', 'sourceLabel', 'librarySection', 'points', 'title', 'prompt'):
        assert one[name] == original[0][name]
    assert 'error' in native(directory, item=one)
    privacy(native(directory, item=dict(one, approved=True), student=True), one, 1)
    expect(button(cards.first, share)).to_be_visible()
    page.locator('#studio-undo-draft').click()
    assert saved() == original
    expect(button(cards.first, share)).to_be_visible()
    page.locator('#studio-redo-draft').click()
    assert saved() == updated
    expect(button(cards.first, share)).to_be_visible()

    click(cards.nth(1), ACTION)
    choose('Written response', '2')
    choose('Answer options', 'binary')
    choose('Grade Yes', 'right')
    fill('Choice prompt', 'Has the walk ended?')
    fill('Points for the choice', '.25')
    choose('Written response', '1')
    fill('Choice prompt', 'Select every interval with a positive slope.')
    choose('Grade Start to M', 'right')
    choose('Grade N to End', 'right')
    fill('Points for the choice', '.25')
    click(dialog, 'Preview split')
    expect(preview.locator('input[type=checkbox]')).to_have_count(3)
    fits()
    for name in ('Start to M', 'N to End'):
        preview.get_by_label(name, exact=True).check()
    click(dialog, 'Check trial score')
    expect(dialog.locator('.studio-trial > p[role=status]')).to_contain_text('0.25')
    assert trials[-1] == [{'credit': 0, 'points': 1.5}, {'credit': 1, 'points': .25},
                          {'credit': None, 'points': .5}, {'credit': None, 'points': .75}]
    dialog.get_by_label('I checked the graph').check()
    click(dialog, 'Apply split')
    revised = saved()
    multi = revised[1]
    before = source[1]
    assert revised[0] == one and revised[-1] == original[-1]
    assert multi == previews[-1] and multi['points'] == before['points']
    assert multi['diagram'] == before['diagram'] and multi['referenceKey'] == before['referenceKey']
    assert multi['parts'][0] == before['parts'][0] and multi['parts'][-1] == before['parts'][-1]
    assert multi['parts'][1]['prompt'].startswith(before['parts'][1]['prompt']+'\n')
    assert multi['parts'][1]['type'] == 'multans'
    assert multi['parts'][2]['referenceKey'] == before['parts'][1]['referenceKey']
    assert multi['parts'][2]['rubric'] == RUBRIC
    privacy(native(directory, item=dict(multi, approved=True), student=True), multi, 2)
    page.locator('#studio-undo-draft').click()
    assert saved() == updated
    page.locator('#studio-redo-draft').click()
    assert saved() == revised
    checked = native(directory, draft={'title': 'Motion', 'questions': [one, multi]})
    assert checked['questions'] == [one, multi]
    page.reload()
    expect(cards).to_have_count(3)
    expect(cards.nth(1).get_by_label('Correct option 2', exact=True)).to_have_value('N to End')
    expect(cards.first.get_by_label('Part rubric', exact=True)).to_have_value(RUBRIC)
    expect(button(cards.first, 'Compare with worksheet image')).to_be_visible()
    expect(button(cards.first, ACTION)).to_have_count(0)
    # A remaining original essay is still eligible. The already separated
    # explanation keeps its ordinary part editor and fractional score.
    click(cards.nth(1), ACTION)
    expect(dialog.get_by_role('combobox', name='Written response')).to_have_count(0)
    expect(dialog).to_contain_text('Part 4 · 0.75 points')
    click(dialog, 'Cancel')
    parts = cards.first.locator('.studio-parts > fieldset')
    for i,(prior,value) in enumerate([('0.4','0.33'),('0.6','0.67')]):
        score=parts.nth(i).get_by_label('Points', exact=True)
        expect(score).to_have_value(prior)
        score.fill(value)
    changed=saved()[0]
    assert [p['points'] for p in changed['parts']]==[.33,.67]
    assert changed['diagram']==one['diagram'] and changed['points']==1
    assert native(directory,item=changed,responses={})['parts']==[
        {'credit':0,'points':.33},{'credit':None,'points':.67}]
    assert not errors, errors
    page.close()
    print(width, 'px · real drawing, mixed scoring, references, source, saved draft, reapproval and undo passed')


if __name__ == '__main__':
    if not os.environ.get('VERSHION_BIN'):
        raise SystemExit('Set VERSHION_BIN to check the actual verSHion geometry renderer.')
    with tempfile.TemporaryDirectory() as tmp, sync_playwright() as pw:
        directory = Path(tmp)
        source, images = questions(directory)
        html = page_html().replace(b'disabled>Draft questions from worksheet', b'>Draft questions from worksheet')
        html = html.replace(b'data-engine="0"', b'data-engine="1"')
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width, html, directory, source, images)
            exercise(browser, width, html, directory, source, images, crops=True)
        browser.close()
