"""Exercise teacher review of a real split chemistry table, entirely offline."""
from copy import deepcopy
import json
import os
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import load_questions, ROOT


def php(code, question=None):
    setup = """
    define('SIM_NAME','figuregrid');
    require_once 'tests/sim_engine.php';
    require_once 'includes/stemstudio.php';
    require_once 'includes/stemstudioauthor.php';
    require_once 'includes/stemstudioconversion.php';
    """
    return json.loads(check_output([os.environ.get('PHP_BIN', 'php'), '-r', setup+code],
                                   input=json.dumps(question).encode(), cwd=ROOT))


def import_table():
    return php(r"""
        $text = "Use your periodic table to complete the chart.\nSymbol | Atomic number | Mass number | Neutrons | Protons";
        $answers = [];
        foreach (explode(' ','He Li Be B N O F Ne Na Mg Al Si P S Ar K Ca Sc Ti V') as $i=>$element) {
            $text .= "\n".$element.' | ___ | ___ | ___ | ___';
            array_push($answers,'?','?','?','?');
        }
        $text .= "\nH | 1 | ___ | ___ | ___\n___ | 17 | ___ | ___ | 17\nC | 6 | 13 | ___ | 6";
        array_push($answers,'?','?','1','Cl','?','?','7');
        $key=stemStudioTableReference(stemStudioSourceResponseTable($text),$answers);
        $items=stemStudioTableBlocks(['worksheetImport'=>true,'type'=>'essay','title'=>'Atoms',
            'points'=>1,'prompt'=>$text,'tableCells'=>$answers,'referenceKey'=>$key]);
        if (count($items??[])!==2) throw new RuntimeException('Expected two imported table blocks.');
        $draft=stemStudioNormalizeDraft(['questions'=>[$items[1]]]);
        echo json_encode($draft['questions'][0],JSON_THROW_ON_ERROR);
    """)


def check_grading(item):
    result = php(r"""
        $item=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
        $draft=stemStudioNormalizeDraft(['questions'=>[$item]]);
        $blocked=stemStudioCheckDraft($DBH,$draft,true)[0]['error']??'';
        $draft['questions'][0]['approved']=true;
        $check=stemStudioCheckDraft($DBH,$draft,true,true)[0];
        echo json_encode([$blocked,$check],JSON_THROW_ON_ERROR);
    """,item)
    blocked, check = result
    assert 'approve' in blocked, blocked
    assert 'error' not in check and check['scoredParts'] == 7, check
    assert 'standard atomic weight' in check['html']
    assert 'roundedSuggestion' not in check['html'] and 'roundedSource' not in check['html']


def exercise(browser, width, item):
    source = dict(item, verified=True, answerVerified=True, approved=True, verification='Old seal',
                  answerSeal='old', answerCheck='prior', sourceCheck={'version':1})
    original_review = dict(source,approved=False,verified=False,answerVerified=False,verification='')
    # A hand-authored table, a partial pair and a malformed key never get an action.
    manual = dict(item, worksheetImport=False)
    partial = deepcopy(item)
    broken = deepcopy(item)
    for rows in (partial['table']['rows'], partial['table']['roundedSource']):
        del rows[1][2]['roundedSuggestion']
    for rows in (broken['table']['rows'], broken['table']['roundedSource']):
        rows[2][3]['roundedSuggestion'] = '19'
    incompatible = deepcopy(item)
    incompatible['table']['roundedDirections'] = incompatible['prompt'] = 'Use the periodic table. Round to the nearest tenth.'
    incomplete = deepcopy(item)
    del incomplete['table']['roundedDirections']
    questions = [source, manual, partial, broken, incompatible, incomplete]
    page, saves, errors = load_questions(browser, width, questions)
    page.set_default_timeout(20000)
    cards = page.locator('#studio-draft-questions > fieldset')
    card = cards.first
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')
    redo = page.locator('#studio-redo-draft')
    details = page.locator('details[data-rounded-mass]')
    summary = details.locator('summary')
    apply = details.get_by_role('button', name='Use rounded estimates')
    mass = card.get_by_label('Answer, row 1, column 3', exact=True)
    expect(details).to_have_count(1)
    expect(summary).to_contain_text('4 answers')
    summary.click()
    expect(details).to_contain_text('Worksheet row 21 · H · Mass number 1 · Neutrons 0')
    expect(details).to_contain_text('Worksheet row 22 · Cl · Mass number 35 · Neutrons 18')
    expect(details).to_contain_text('standard atomic weight')
    expect(mass).to_have_value('')
    assert details.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    summary.click()
    details.locator('button').dispatch_event('click')
    expect(undo).to_be_disabled()
    assert not saves

    summary.click()
    apply.click()
    expect(details).to_have_count(0)
    expect(mass).to_be_focused()
    expect(sync).to_have_text('Saved')
    updated = saves[-1][0]
    assert saves[-1][1:] == questions[1:]
    assert updated['title'] == source['title'] and updated['points'] == 7
    assert updated['prompt'].startswith(source['prompt']+'\n')
    assert 'neither an isotope nor a neutron count' in updated['prompt']
    assert 'standard atomic weight to the nearest whole number' in updated['prompt']
    assert updated['sourceWarning'] == source['sourceWarning']
    assert not any(updated.get(key) for key in ('verified','answerVerified','approved','verification','answerSeal','answerCheck','sourceCheck'))
    expect(card.get_by_label('I checked the source, response type and answer')).not_to_be_checked()
    original = deepcopy(source['table']['rows'])
    for row in original[1:3]:
        for cell in row[2:4]:
            cell['answer'] = cell.pop('roundedSuggestion')
    assert updated['table'] == {'rows': original, 'sourceRows': source['table']['sourceRows']}
    if width == 1180:
        check_grading(updated)
    undo.click()
    expect(sync).to_have_text('Saved')
    assert saves[-1] == [original_review,*questions[1:]]
    expect(mass).to_have_value('')
    redo.click()
    expect(sync).to_have_text('Saved')
    assert saves[-1][0] == updated
    undo.click()
    expect(sync).to_have_text('Saved')
    assert saves[-1] == [original_review,*questions[1:]]
    assert not errors, errors
    page.close()
    print(width, 'px · chemistry review, retained edits, grading gate, autosave, undo and redo passed')


def stale_checks(browser, width, item):
    questions = [deepcopy(item)]
    page, saves, errors = load_questions(browser, width, questions)
    page.set_default_timeout(20000)
    card = page.locator('#studio-draft-questions > fieldset').first
    details = card.locator('details[data-rounded-mass]')
    summary = details.locator('summary')
    apply = details.get_by_role('button', name='Use rounded estimates')
    sync = page.locator('#studio-sync')
    title = card.get_by_label('Title', exact=True)
    title.fill('Chlorine and hydrogen')
    summary.click()
    expect(apply).to_be_enabled()
    for name, value, edited in [
        ('Prompt', item['prompt'], 'Do not round any of the masses.'),
        ('Header, column 5', 'Protons', 'Electrons'),
        ('Row 3, column 3', '13', '12'),
        ('Answer, row 2, column 1', 'Cl', 'F'),
        ('Answer, row 1, column 3', '', '2'),
        ('Also accept, comma separated, row 2, column 3', '', '36'),
    ]:
        field=card.get_by_label(name, exact=True)
        expect(field).to_have_value(value)
        field.fill(edited)
        expect(apply).to_be_disabled()
        expect(details).to_contain_text('imported table or directions changed')
        apply.dispatch_event('click')
        expect(field).to_have_value(edited)
        field.fill(value)
        expect(apply).to_be_enabled()
    card.get_by_role('button',name='Review answers',exact=True).click()
    shares = card.get_by_label('Shares for this answer',exact=True)
    shares.select_option('2')
    expect(apply).to_be_disabled()
    shares.select_option('1')
    expect(apply).to_be_enabled()
    card.get_by_role('button',name='Back to table',exact=True).click()
    card.get_by_role('button',name='Add row',exact=True).click()
    expect(details).to_have_count(1)
    summary.click()
    expect(apply).to_be_disabled()
    expect(sync).to_have_text('Saved')
    questions[:] = deepcopy(saves[-1])
    # A saved change to how even one other cell is graded must block the
    # old proposal. The numeric case also checks a tolerance-only change.
    for mode in ('written','text','number'):
        changed = deepcopy(item)
        changed['table']['rows'][3][3]['grading'] = mode
        questions.append(changed)
    changed = deepcopy(item)
    for rows in (changed['table']['rows'], changed['table']['roundedSource']):
        rows[3][3].update(grading='number',tolerance='0')
    changed['table']['rows'][3][3]['tolerance'] = '0.25'
    questions.append(changed)
    page.reload(timeout=30000)
    cards = page.locator('#studio-draft-questions > fieldset')
    for i in range(1,len(questions)):
        stale = cards.nth(i).locator('details[data-rounded-mass]')
        stale.locator('summary').click()
        action = stale.get_by_role('button', name='Use rounded estimates')
        expect(action).to_be_disabled()
        action.dispatch_event('click')
        expect(cards.nth(i).get_by_label('Answer, row 1, column 3',exact=True)).to_have_value('')
    summary.click()
    expect(apply).to_be_disabled()
    apply.dispatch_event('click')
    expect(card.get_by_label('Answer, row 1, column 3',exact=True)).to_have_value('')
    # Returning to the original grid restores the action. A change to the
    # question title does not invalidate data and must survive application.
    card.get_by_role('button',name='Remove row',exact=True).last.click()
    expect(details).to_have_count(1)
    summary.click()
    expect(apply).to_be_enabled()
    apply.click()
    expect(sync).to_have_text('Saved')
    assert saves[-1][1:] == questions[1:]
    assert saves[-1][0]['title'] == 'Chlorine and hydrogen'
    assert saves[-1][0]['table']['rows'][1][2]['answer'] == '1'
    assert not errors, errors
    page.close()
    print(width, 'px · stale headers, givens, keys, alternatives, weights, grading, tolerance and reload passed')


if __name__ == '__main__':
    expect.set_options(timeout=12000)
    table = import_table()
    assert table['table']['roundedSource'] == table['table']['rows']
    assert table['table']['roundedDirections'] == table['prompt']
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320,1180):
            exercise(browser, width, table)
            stale_checks(browser, width, table)
        browser.close()
