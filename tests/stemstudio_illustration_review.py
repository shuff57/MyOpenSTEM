"""Exercise changed illustration keys in Studio, PHP trial and native V2.

No network or live uploads. PHP_BIN needs SQLite. VERSHION_BIN, if supplied,
renders the verSHion starter too. The native SVGs always use the real editor.
"""
import base64
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
from tempfile import TemporaryDirectory
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_plot_copy import ROOT, load_questions


PHP = r"""
require 'includes/sanitize.php';
require 'includes/stemstudio.php';
require 'includes/stemstudioauthor.php';
require 'includes/stemstudiotrial.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('a',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$p=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
$draft=stemStudioNormalizeDraft(['questions'=>[$p['item']]]);
$item=$draft['questions'][0];
$preview=stemStudioCheckDraft($DBH,['questions'=>[stemStudioPrivatePreviewItem($item)]],true)[0];
if (!empty($preview['error'])) throw new RuntimeException($preview['error']);
if ($p['responses']===null) {
    echo json_encode(['check'=>$preview],JSON_THROW_ON_ERROR);
    exit;
}
$check=stemStudioCheckDraft($DBH,$draft,true)[0];
$out=['error'=>$check['error']??'', 'item'=>$item,
      'trial'=>array_column(stemStudioTrial($DBH,$item,$p['responses'],true)['parts'],'credit')];
try {
    $compiled=stemStudioCompileQuestion($item,true);
} catch (InvalidArgumentException $e) {
    if (!$out['error'] || !str_contains($e->getMessage(),'changed figure')) throw $e;
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}
$_POST=$p['responses'];
$result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
if (!empty($result['errors'])) throw new RuntimeException(json_encode($result['errors']));
$out['raw']=$result['raw'];
$out['scores']=$result['scores'];
$out['html']=stemStudioRender($DBH,$compiled,7,true,false)['html'];
echo json_encode($out,JSON_THROW_ON_ERROR);
"""


def setup(path):
    # Native image lookup uses __DIR__. Give it a private qimages directory.
    (path/'assessment/qimages').mkdir(parents=True)
    (path/'includes').mkdir()
    for name in ('assess2', 'filter', 'img', 'assessment/libs', 'assessment/macros', 'assessment/DecimalComparison.php'):
        (path/name).symlink_to(ROOT/name)
    for entry in (ROOT/'includes').iterdir():
        target = path/'includes'/entry.name
        if entry.name in ('stemstudioauthor.php', 'stemstudiofigures.php', 'stemstudiotrial.php', 'stemstudiorubrics.php'):
            shutil.copyfile(entry, target)
        else:
            target.symlink_to(entry)


def exercise(browser, width, path):
    templates = json.loads(subprocess.check_output(['node', 'tests/stemstudio_templates.mjs'], cwd=ROOT))
    square = next(q for q in templates if q['title'] == 'Complete a Punnett square')
    square['parts'][0]['points'] = 2
    square['points'] = 5
    native = dict(type='number', title='Wavelength', number='4', prompt='Find the wavelength in meters.',
                  points=7, tolerance='0', diagram={'id':'native-wave', 'alt':'Graph of displacement versus distance.'})
    starter = next(q for q in templates if q['title'] == 'Wavelength')
    assets = {}

    def grade(item, *answers):
        start = 1000 if item['type'] == 'multipart' else 0
        responses = {f'qn{start+i}':value for i, value in enumerate(answers)} if answers else None
        result = subprocess.run([os.environ.get('PHP_BIN', 'php'), '-r', PHP], cwd=path,
                                input=json.dumps(dict(item=item, responses=responses)).encode(), timeout=20,
                                capture_output=True)
        assert result.returncode == 0, (result.stdout, result.stderr)
        return json.loads(result.stdout)

    def store(data):
        assert data.startswith(b'\x89PNG\r\n')
        name = 'studio-'+hashlib.sha256(data).hexdigest()
        relative = 'assessment/qimages/'+name+'.png'
        (path/relative).write_bytes(data)
        assets['/'+relative] = data
        return {'id':name}

    def render(req):
        assert req['id'] == 'waves'
        if os.environ.get('VERSHION_BIN'):
            with TemporaryDirectory(prefix='wave-') as output:
                out = Path(output)/'wave.png'
                env = dict(PATH='/usr/bin:/bin', HOME=output, VERSHION_STORE_DIR=output,
                           CHEAPIMPORT_CLIP_CHECK='1', VERSHION_AI_PARALLEL='1', VERSHION_RENDER_FIG='waves',
                           VERSHION_FIG_PARAMS=json.dumps(req['params']), VERSHION_OUT=str(out))
                subprocess.run([Path(os.environ['VERSHION_BIN']).resolve()], env=env, cwd=output,
                               check=True, stdout=subprocess.DEVNULL, timeout=20)
                data = out.read_bytes()
        else:
            data = (ROOT/'img/studio/waves.png').read_bytes()
        if req.get('preview'):
            return {'png':base64.b64encode(data).decode()}
        return store(data)

    def upload(route):
        req = route.request
        if parse_qs(urlsplit(req.url).query)['action'][0] != 'saveIllustration':
            return route.fallback()
        body = req.post_data_buffer
        if b'\x89PNG\r\n' not in body and browser.browser_type.name == 'webkit':
            encoded = page.evaluate('''() => new Promise((resolve,reject)=>{
                const reader=new FileReader();
                reader.onload=()=>resolve(reader.result.split(',')[1]);
                reader.onerror=reject;
                reader.readAsDataURL(window.savedIllustration);
            })''')
            return route.fulfill(json=store(base64.b64decode(encoded)))
        start = body.index(b'\x89PNG\r\n')
        return route.fulfill(json=store(body[start:body.index(b'IEND', start)+8]))

    def load(questions):
        page, saves, errors = load_questions(browser, width, questions, assets=assets,
                                             preview=grade, renderer=render)
        if browser.browser_type.name == 'webkit':
            # On WebKit the inspector may redact the multipart file bytes.
            page.evaluate('''() => {
                const send=window.fetch;
                window.fetch=function(url,init) {
                    if (String(url).includes('action=saveIllustration')) window.savedIllustration=init.body.get('file');
                    return send.apply(this,arguments);
                };
            }''')
        page.route('**/course/stemstudio-api.php*', upload)
        cards = page.locator('#studio-draft-questions > fieldset')
        expect(cards).to_have_count(len(questions))
        return page, cards, saves, errors

    def button(card, text):
        return card.get_by_role('button', name=text, exact=True)

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors, errors
        assert saves
        return saves[-1]

    def edit(card, *settings, catalog=False):
        before = len(saves)
        card.get_by_text('Edit figure parameters' if catalog else 'Edit illustration', exact=True).click()
        for label, value in settings:
            card.get_by_label(label, exact=True).fill(value)
        button(card, 'Apply figure changes' if catalog else 'Apply illustration changes').click()
        expect(page.locator('#studio-message')).to_contain_text('Figure updated' if catalog else 'Illustration updated')
        for _ in range(100):
            if len(saves) > before:
                break
            page.wait_for_timeout(50)
        assert len(saves) > before, errors
        expect(card.locator('.studio-book-review')).to_be_focused()
        return saved()

    use = 'Use matching answers'
    confirm = 'I checked this drawing and its answers'
    old = ('TT', 'Tt', 'Tt', 'tt')
    new = ('tT', 'TT', 'tt', 'Tt')
    page, cards, saves, errors = load([square, native, starter])
    try:
        first = edit(cards.first, ('Label 3', 't'), ('Label 4', 'T'))[0]
        expect(button(cards.first, use)).to_be_visible()
        pending = grade(first, *old)
        assert 'changed figure' in pending['error'] and 'raw' not in pending and pending['trial'] == [1]*4
        assert pending['item']['figureAnswerReview'] == first['figureAnswerReview']
        if width == 320:
            for flag in (True, False, None, {}):
                blocked = grade(dict(first, figureAnswerReview=flag), *old)
                assert 'changed figure' in blocked['error'] and 'raw' not in blocked
        assert grade(first, *new)['trial'] == [0]*4
        page.locator('#studio-undo-draft').click()
        expect(button(cards.first, use)).to_have_count(0)
        page.locator('#studio-redo-draft').click()
        expect(button(cards.first, use)).to_be_visible()
        edit(cards.nth(1), ('Wavelength (m)', '2'))
        draft = edit(cards.last, ('Wavelength / period (axis units)', '3'), catalog=True)
        for item in draft[1:]:
            result = grade(item, '4')
            assert result['trial'] == [1] and 'raw' not in result and 'changed figure' in result['error']
            assert item['number'] == '4'
        assert draft[1]['diagram']['params']['wavelength'] == 2
        assert draft[2]['diagram']['params']['wl'] == 3
        assert not errors, errors
    finally:
        page.close()

    page, cards, saves, errors = load(draft)
    try:
        expect(page.locator('#studio-draft-questions > .studio-flagged')).to_have_count(3)
        page.locator('#studio-next-review').click()
        expect(button(cards.first, use)).to_be_focused()
        page.locator('#studio-live-toggle').check()
        expect(page.locator('#studio-live')).to_contain_text('Trial scores use the current answer key.')
        for card in cards.all():
            expect(button(card, use)).to_be_visible()
            assert card.locator('.studio-book-review').first.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
        button(cards.first, 'Duplicate').click()
        expect(cards).to_have_count(4)
        clone = cards.nth(1)
        expect(button(clone, use)).to_be_visible()
        button(cards.first, use).press('Enter')
        expect(button(cards.first, confirm)).to_be_focused()
        updated = saved()[0]
        assert grade(updated, *new)['trial'] == [1]*4
        assert 'raw' not in grade(updated, *new)
        assert updated['parts'][0]['blankalt1'] == 'tT' and 'blankalt1' not in updated['parts'][1]
        assert updated['diagram']['alt'].startswith('Columns from left to right show t then T')
        assert [part['points'] for part in updated['parts']] == [2,1,1,1]
        assert [part['pin'] for part in updated['parts']] == [part['pin'] for part in square['parts']]
        page.locator('#studio-undo-draft').click()
        expect(button(cards.first, use)).to_be_visible()
        page.locator('#studio-redo-draft').click()
        button(cards.first, confirm).click()
        confirmed = saved()[0]
        assert 'figureAnswerReview' not in confirmed
        result = grade(confirmed, *new)
        assert result['raw'] == [1]*4 and result['scores'] == [0.4,0.2,0.2,0.2]
        assert grade(confirmed, *old)['raw'] == [0]*4
        assert confirmed['diagram']['id'] in result['html'] and 'figureAnswerReview' not in result['html']
        assert saved()[1] == first
        button(clone, 'Keep my current answers and confirm').click()
        assert grade(saved()[1], *old)['raw'] == [1]*4
        for index, value in [(2, '2'), (3, '3')]:
            card = cards.nth(index)
            button(card, use).click()
            button(card, confirm).click()
            current = saved()[index]
            assert grade(current, value)['raw'] == [1] and grade(current, '4')['raw'] == [0]
            assert current['points'] == (7 if index == 2 else 1)
            if index == 2:
                assert current['diagram']['alt'] == native['diagram']['alt']
            else:
                assert current['diagram']['alt'] == 'Wave with adjacent crests at 0.75 and 3.75 meters.'
        reedited = edit(cards.nth(2), ('Wavelength (m)', '3'))[2]
        assert reedited['figureAnswerReview']['wl'] == 2
        expect(button(cards.nth(2), use)).to_be_visible()
        cards.nth(2).get_by_label('Correct number', exact=True).fill('8')
        expect(button(cards.nth(2), use)).to_be_hidden()
        expect(button(cards.nth(2), confirm)).to_be_visible()
        expect(cards.nth(2).locator('.studio-book-review')).to_contain_text('custom wording, positions or answers')
        custom = saved()[2]
        assert grade(custom, '8')['trial'] == [1] and 'raw' not in grade(custom, '8')
        button(cards.nth(2), confirm).click()
        assert grade(saved()[2], '8')['raw'] == [1]
        assert not errors, errors
    finally:
        page.close()
    # This dropdown still appears on older drafts that predate diagram IDs.
    # It must be possible to change it without silently approving the old key.
    legacy=dict(type='number',title='Wave reading',prompt='Read the graph.',number='3',
                points=1,tolerance='0',figure='wave')
    page,cards,saves,errors=load([legacy])
    try:
        field=cards.first.get_by_role('combobox',name='Shared figure',exact=True)
        expect(field).to_have_value('wave')
        field.select_option('heating')
        expect(button(cards.first,confirm)).to_be_visible()
        assert saved()[0]['figureAnswerReview'] is True
        field.select_option('')
        absent=button(cards.first,'Students can answer without this figure')
        expect(absent).to_be_visible()
        assert saved()[0]['figureAnswerReview'] is True
        absent.click()
        accepted=saved()[0]
        assert accepted['number']=='3' and not accepted.get('figure') and 'figureAnswerReview' not in accepted
        assert not errors,errors
    finally:
        page.close()
    print('Changed drawings held, trial available, undo, copy, reopen and native grading verified at', width)


if __name__ == '__main__':
    with TemporaryDirectory(prefix='studio-review-') as temp, sync_playwright() as pw:
        setup(Path(temp))
        browser = getattr(pw, os.environ.get('BROWSER','chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width, Path(temp))
        browser.close()
