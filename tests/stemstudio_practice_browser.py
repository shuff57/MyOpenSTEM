"""Offline Studio import, generated practice, native checks and scoring with a real blank grid."""
import base64
import json
import os
import re
import subprocess

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT
from stemstudio_plot_copy import load_questions
from stemstudio_points_import import place

PHP = r"""
require_once 'includes/sanitize.php';
require_once 'includes/stemstudiotrial.php';
require_once 'includes/stemstudioconversion.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$body=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
$grid=stemStudioBlankGridSpec(['allBlankUnitGrids'=>true,'numbered'=>true,'xHalf'=>8,'yHalf'=>5]);
// Prevent parallel browsers from deleting one another's identical temporary render.
$lock=fopen('tests/stemstudio_practice_browser.py','r');
if (!flock($lock,LOCK_EX)) throw new LogicException('Grid lock failed');
$png=stemStudioRenderPng($grid);
$id='studio-'.hash('sha256',stemStudioImagePng($png));
$file='assessment/qimages/'.$id.'.png';
$exists=is_file($file);
if (stemStudioSaveImage($png)!==$id) throw new LogicException('Grid digest mismatch');
try {
    if (!$body) {
        $questions=[
            ['type'=>'essay','prompt'=>'Graph the line. Plot the y-intercept and at least one other point. y = 2x + 1',
                'worksheetImport'=>true,'points'=>2,'referenceKey'=>'Original only: (0,1) and (1,3)',
                'diagram'=>['id'=>$id,'source'=>$grid['id'],'params'=>$grid['params'],'alt'=>'Blank coordinate grid']],
            ['type'=>'number','worksheetImport'=>true,'prompt'=>'Find each sum. 8 + 5','number'=>'13','points'=>1]
        ];
        foreach ($questions as &$q) {
            stemStudioOfferPractice($q);
            $q['approved']=true;
        }
        unset($q);
        $out=['questions'=>$questions,'image'=>base64_encode(file_get_contents($file))];
    } elseif (isset($body['responses'])) {
        $out=stemStudioTrial($DBH,$body['item'],$body['responses'],true);
    } elseif (isset($body['item'])) {
        $out=['check'=>stemStudioCheckDraft($DBH,['questions'=>[stemStudioPrivatePreviewItem($body['item'])]],true)[0]];
    } else {
        $out=['checks'=>stemStudioCheckDraft($DBH,$body['draft'],true)];
    }
    echo json_encode($out,JSON_THROW_ON_ERROR);
} finally {
    if (!$exists) unlink($file);
}
"""


def engine(payload):
    run = subprocess.run([os.environ.get('PHP_BIN', 'php'), '-r', PHP], cwd=ROOT,
                         input=json.dumps(payload).encode(), capture_output=True, timeout=30)
    assert run.returncode == 0, (run.stdout, run.stderr)
    return json.loads(run.stdout)


def exercise(browser, width, fixture):
    questions = fixture['questions']
    original, numeric = questions
    assert original['linePractice'] and original['lineVersions']['requireIntercept'] and numeric['numericPractice']
    url = '/assessment/qimages/' + original['diagram']['id'] + '.png'
    page, saves, errors = load_questions(browser, width, questions,
        assets={url: base64.b64decode(fixture['image'])}, preview=lambda item: engine({'item': item}))
    trials = []

    def respond(route):
        body = route.request.post_data_json
        if 'responses' in body:
            trials.append(body)
        route.fulfill(json=engine(body))

    page.route('**/stemstudio-api.php?*action=trialItem*', respond)
    page.route('**/stemstudio-api.php?*action=check*', respond)
    line = page.locator('#studio-draft-questions > fieldset').first
    number = page.locator('#studio-draft-questions > fieldset').last
    live = page.locator('#studio-live')
    line_toggle = line.locator('[data-review-field=linePractice]')
    number_toggle = number.locator('[data-review-field=numericPractice]')
    approval = '.studio-review input[type=checkbox]'
    expect(line_toggle).to_be_checked()
    expect(number_toggle).to_be_checked()
    for card, item, versions in [(line, original, 'lineVersions'), (number, numeric, 'numericVersions')]:
        expect(card.locator(approval)).to_be_checked()
        expect(card.get_by_label('Original worksheet prompt')).to_have_value(item['prompt'])
        expect(card.get_by_label('Original worksheet prompt')).not_to_be_editable()
        expect(card).to_contain_text(item[versions]['examples'][1])
        expect(card).to_contain_text(str(item[versions]['count'])+' versions')
    expect(number.get_by_label('Original worksheet answer')).to_have_value('13')
    expect(number.locator('[data-review-field=variants]')).to_have_count(0)
    expect(line.locator('[data-review-field=rubric]')).to_have_count(0)
    expect(line).not_to_contain_text('Original only')
    expect(live.locator('.fp-board')).to_be_visible(timeout=12000)
    assert line.locator('.studio-board img').evaluate('img=>img.naturalWidth>0')
    expect(page.locator('#studio-worksheet-review > summary')).to_contain_text('2 automatic · 0 manual')
    page.locator('#studio-check').click()
    panels = page.locator('#studio-preview article')
    graph, sum_panel = panels.first, panels.last
    expect(graph.locator('.fp-board')).to_be_visible(timeout=12000)
    expect(graph).not_to_contain_text('Original only')
    expect(graph).not_to_contain_text('A teacher reviews')
    expect(graph.locator('.fp-board select').first.locator('option')).to_have_count(17)
    expect(graph.locator('.fp-board select').last.locator('option')).to_have_count(11)
    expect(page.locator('#studio-publish')).to_be_enabled()

    def score(panel, expected):
        panel.get_by_role('button', name='Check trial score').click()
        expect(panel.locator('.studio-trial [role=status]')).to_contain_text('('+expected+'%)')

    # Derive each answer from the actual seeded preview, independently of the teacher example.
    m, b = map(int, re.search(r'y = (\d+)x \+ (\d+)', graph.locator('.question').inner_text()).groups())
    place(graph, 'A', -1, b-m)
    place(graph, 'B', 0, b)
    expect(graph.locator('input[data-trial-field=qn0]')).to_have_value(f'-1,{b-m};0,{b}')
    expect(live.locator('input[data-trial-field=qn0]')).to_have_value('')
    score(graph, '100')
    graph.get_by_role('button', name='Reset response').click()
    expect(graph.locator('.fp-board')).to_contain_text('0 of 2 placed')
    graph.locator('input[data-trial-field=qn0]').fill('0,0;1,1')
    score(graph, '0')
    a, b = map(int, re.search(r'(\d+) \+ (\d+)', sum_panel.locator('.question').inner_text()).groups())
    answer = sum_panel.locator('input[data-trial-field=qn0]')
    answer.fill(str(a+b+1))
    score(sum_panel, '0')
    answer.fill(str(a+b))
    score(sum_panel, '100')
    assert [row['item'] for row in trials] == [original, original, numeric, numeric]
    assert not saves

    line_toggle.uncheck()
    expect(line_toggle).to_be_focused()
    expect(line.locator(approval)).not_to_be_checked()
    expect(number.locator(approval)).to_be_checked()
    expect(line.get_by_label('Prompt', exact=True)).to_be_editable()
    expect(line.locator('[data-review-field=referenceKey]')).to_have_value(original['referenceKey'])
    expect(line.locator('[data-review-field=rubric]')).to_be_visible()
    expect(page.locator('#studio-worksheet-review > summary')).to_contain_text('1 automatic · 1 manual')
    expect(page.locator('#studio-publish')).to_be_disabled()
    expect(panels).to_have_count(0)
    expect(live).to_contain_text('A teacher reviews this response.')
    expect(live.locator('.fp-board')).to_have_count(0)
    number_toggle.uncheck()
    expect(number.locator(approval)).not_to_be_checked()
    expect(number.get_by_label('Correct number')).to_have_value('13')
    expect(number.locator('[data-review-field=variants]')).to_have_count(1)
    expect(live).to_contain_text('8 + 5')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1][0]['linePractice'] is False and saves[-1][1]['numericPractice'] is False
    line.locator(approval).check()
    line_toggle.check()
    expect(line.locator(approval)).not_to_be_checked()
    expect(live.locator('.fp-board')).to_be_visible()
    number_toggle.check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    for current, prior, key in zip(saves[-1], questions, ('linePractice','numericPractice')):
        assert current[key] and not current['approved']
        assert all(current[name] == value for name,value in prior.items() if name != 'approved')
    assert not errors, errors
    page.close()
    print(width, 'px native grid, seeded line and number trials, review, toggle and autosave passed')


if __name__ == '__main__':
    sample = engine({})
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER','chromium')).launch()
        for width in (320, 1180):
            exercise(browser, width, sample)
        browser.close()
