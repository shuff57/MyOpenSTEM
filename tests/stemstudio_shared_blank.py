"""Resolve a shared response in the real editor and score every native field offline."""
import json
import os
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright
from stemstudio_plot_copy import ROOT, load_questions


def native(item,answers=('4','5','9')):
    code = r"""
    define('SIM_NAME','figuregrid');
    require 'tests/sim_engine.php';
    require_once 'includes/stemstudio.php';
    require_once 'includes/stemstudioauthor.php';
    require_once 'includes/stemstudioconversion.php';
    require_once 'includes/stemstudiotrial.php';
    $CFG['GEN']['filesigsecret']=[random_bytes(32)];
    [$q,$answers]=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    $error='';
    try { stemStudioCompileQuestion($q,true); }
    catch (InvalidArgumentException $e) { $error=$e->getMessage(); }
    $d=stemStudioNormalizeDraft(['questions'=>[$q]]);
    $check=stemStudioCheckDraft($DBH,$d,true)[0];
    $out=['error'=>$error,'checked'=>$check['error']??'','approved'=>$d['questions'][0]['approved']];
    if (!$error) {
        $render=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false);
        $out['count']=count($render['weights']);
        $out['view']=stemStudioPlain($render['html']);
        if ($out['count']===3) {
            foreach ([$answers[2],'8',''] as $value) {
                $trial=stemStudioTrial($DBH,$q,['qn1000'=>$answers[0],'qn1001'=>$answers[1],'qn1002'=>$value],true);
                $out['grades'][]=array_column($trial['parts'],'credit');
            }
        }
    }
    echo json_encode($out,JSON_THROW_ON_ERROR);
    """
    return json.loads(check_output([os.environ.get('PHP_BIN','php'),'-r',code],cwd=ROOT,
                                   input=json.dumps([item,answers]).encode()))


def exercise(browser,width):
    item=dict(worksheetImport=True,type='multipart',points=3,approved=True,
              prompt='Total collection time ___ min. Record the two components.',
              parts=[dict(type='number',prompt='Outdoor time in minutes.',number='4',tolerance='0',points=1),
                     dict(type='number',prompt='Indoor time in minutes.',number='5',tolerance='0',points=2)])
    blocked=native(item)
    assert 'shared prompt' in blocked['error'] and blocked['checked'] and not blocked['approved'],blocked
    page,saves,errors=load_questions(browser,width,[item])
    card=page.locator('#studio-draft-questions > fieldset').first
    sync=page.locator('#studio-sync')
    undo=page.locator('#studio-undo-draft')
    group=card.get_by_role('group',name='Resolve a shared blank')
    select=group.get_by_label('Response for this blank')
    apply=group.get_by_role('button',name='Apply to this blank')
    approval=card.get_by_label('I checked the source, response type and answer')
    parts=card.locator('.studio-parts > fieldset')
    prompt=card.locator('[data-review-field="prompt"]').first
    expect(group.locator('mark')).to_have_text('___')
    expect(approval).to_be_disabled()
    expect(approval).not_to_be_checked()
    expect(card.locator('.studio-review-badge')).to_have_text('Needs review')
    expect(apply).to_be_disabled()
    assert not saves
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    for option in ('part1','workspace','number'):
        select.select_option(option)
        expect(group.get_by_role('status')).not_to_be_empty()
        if width<500:
            apply.tap()
        else:
            apply.press('Enter')
        expect(group).to_have_count(0)
        expect(approval).to_be_enabled()
        expect(approval).not_to_be_checked()
        target=prompt if option=='workspace' else parts.nth(1 if option=='part1' else 2).locator('[data-review-field="prompt"]')
        expect(target).to_be_focused()
        expect(sync).to_have_text('Saved')
        after=saves[-1][0]
        assert after['points']==(4 if option=='number' else 3) and not after['approved']
        assert after['parts'][0]==item['parts'][0]
        if option=='number':
            expect(parts).to_have_count(3)
            assert after['parts'][:2]==item['parts'] and not after['parts'][2]['number']
            parts.nth(2).get_by_label('Correct number',exact=True).fill('9')
        else:
            expect(parts).to_have_count(2)
            if option=='workspace':
                assert 'ungraded workspace' in after['prompt'] and item['parts']==after['parts']
            else:
                assert '(Response A)' in after['prompt'] and after['parts'][1]['prompt'].startswith('Response A.')
                assert after['parts'][1]['number']=='5'
        approval.check()
        expect(sync).to_have_text('Saved')
        assert saves[-1][0]['approved']
        result=native(saves[-1][0])
        assert not result['error'] and not result['checked'] and result['approved'],result
        if option=='number':
            assert result['count']==3 and result['grades']==[[1,1,1],[1,1,0],[1,1,0]],result
            assert result['view'].count('Response A')==2,result
            parts.nth(2).get_by_role('button',name='Remove part',exact=True).click()
            expect(group.locator('mark')).to_have_text('(Response A)')
            expect(approval).to_be_disabled()
            expect(sync).to_have_text('Saved')
            assert native(dict(saves[-1][0],approved=True))['error']
            select.select_option('part1')
            apply.click()
            expect(group).to_have_count(0)
            expect(sync).to_have_text('Saved')
            assert saves[-1][0]['parts'][1]['prompt']=='Response A. Indoor time in minutes.'
            break
        assert result['count']==2
        undo.click()
        expect(approval).not_to_be_checked()
        undo.click()
        expect(group).to_be_visible()
        expect(prompt).to_have_value(item['prompt'])
        expect(sync).to_have_text('Saved')
    assert not errors,errors
    page.close()
    print(width,'shared prompt hold, links, intentional workspace, undo, new field and native grading passed')


def batch(browser,width):
    item=dict(worksheetImport=True,type='multipart',points=3,approved=True,
              prompt='Initial reading ___%. Final reading [blank]%. Explain the observations.',
              parts=[dict(type='essay',prompt=prompt,points=1) for prompt in
                     ('Describe the sample.', 'Compare the readings.', 'Explain the variation.')])
    assert 'shared prompt' in native(item)['error']
    page,saves,errors=load_questions(browser,width,[item])
    card=page.locator('#studio-draft-questions > fieldset').first
    group=card.get_by_role('group',name='Resolve a shared blank')
    sync=page.locator('#studio-sync')
    approval=card.get_by_label('I checked the source, response type and answer')
    select=group.get_by_label('Response for this blank')
    select.select_option('all-essay')
    expect(group.get_by_role('status')).to_contain_text('Question total · 3 → 5')
    expect(group.locator('li mark')).to_have_text(['___','[blank]'])
    expect(group.locator('li').nth(1)).to_contain_text('Response B · 1 point')
    group.get_by_label('Points for the new response').select_option('equal')
    expect(group.get_by_role('status')).to_contain_text('Question total · 3 → 3')
    expect(group.locator('li').first).to_contain_text('Response A · 0.6 points')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1') and not saves
    apply=group.get_by_role('button',name='Apply to all shared blanks')
    apply.tap() if width<500 else apply.press('Enter')
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    expect(sync).to_have_text('Saved')
    after=saves[-1][0]
    assert after['sharedResponses']==['Response A','Response B'] and after['points']==3
    assert len(after['parts'])==5 and all(p['points']==.6 for p in after['parts'])
    assert 'excerpts' not in after and not after['approved']
    assert after['prompt']=='Initial reading (Response A)%. Final reading (Response B)%. Explain the observations.'
    result=native(dict(after,approved=True))
    assert not result['error'] and result['count']==5 and result['approved'],result
    assert all(result['view'].count('Response '+name)==2 for name in 'AB')
    page.locator('#studio-undo-draft').click()
    expect(group).to_be_visible()
    expect(sync).to_have_text('Saved')
    assert saves[-1][0]['prompt']==item['prompt'] and saves[-1][0]['parts']==item['parts']
    expect(approval).to_be_disabled()
    select.select_option('all-number')
    apply.click()
    expect(sync).to_have_text('Saved')
    next_item=saves[-1][0]
    assert all(p['type']=='number' and not p['number'] for p in next_item['parts'][3:])
    assert native(dict(next_item,approved=True))['error']
    assert not errors,errors
    page.close()
    print(width,'two shared responses, split credit, native fields, single Undo and empty numeric key hold passed')


def legacy(browser,width):
    item=dict(worksheetImport=True,type='multipart',points=2,approved=True,
              sourceWarning='Check the blank in the shared directions against the worksheet.',
              prompt='Measure the object.',
              parts=[dict(type='number',prompt='Mass: [blank] g\nWhat is the volume in mL?',number='20',tolerance='0',points=1),
                     dict(type='number',prompt='Density in grams per mL.',number='3',tolerance='0',points=1)])
    before=native(item)
    assert before['error'] and before['checked'] and not before['approved'],before
    page,saves,errors=load_questions(browser,width,[item])
    card=page.locator('#studio-draft-questions > fieldset').first
    approval=card.get_by_label('I checked the source, response type and answer')
    group=card.get_by_role('group',name='Resolve a shared blank')
    expect(approval).to_be_disabled()
    expect(group.locator('mark')).to_have_text('[blank]')
    group.get_by_label('Response for this blank').select_option('number')
    group.get_by_role('button',name='Apply to this blank').click()
    expect(approval).to_be_enabled()
    parts=card.locator('.studio-parts > fieldset')
    expect(parts).to_have_count(3)
    parts.nth(2).get_by_label('Correct number',exact=True).fill('60')
    approval.check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    saved=saves[-1][0]
    assert saved['parts'][0]['prompt']=='Mass: (Response A) g\nWhat is the volume in mL?'
    assert saved['prompt']==item['prompt']
    result=native(saved,('20','3','60'))
    assert result['approved'] and not result['error'] and not result['checked'],result
    assert result['grades']==[[1,1,1],[1,1,0],[1,1,0]],result
    assert native(saved,('60','3','20'))['grades'][0]==[0,1,0]
    assert not errors,errors
    page.close()
    print(width,'legacy group repaired, original volume key retained, swapped values rejected')


def balance(browser,width):
    water='Balance this equation using the smallest whole-number coefficients. ___ H₂ + ___ O₂ → ___ H₂O'
    partial='Balance each chemical equation. Enter the 3 missing coefficients: 2 HCl + ___ Mg(OH)₂ → ___ MgCl₂ + ___ H₂O'
    ratio='Balance the following equation with integer coefficients: ___ Fe + ___ O₂ → ___ Fe₂O₃   ___ : ___ : ___'
    code=r"""
    require 'includes/stemstudio.php';
    require 'includes/stemstudioauthor.php';
    require 'includes/stemstudioconversion.php';
    $CFG['GEN']['filesigsecret']=[random_bytes(32)];
    $rows=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    foreach ($rows as $prompt) {
        $q=['prompt'=>$prompt,'type'=>'essay','worksheetImport'=>true,'points'=>3];
        stemStudioPlanBalance($q);
        $questions[]=$q;
    }
    echo json_encode(stemStudioNormalizeDraft(['questions'=>$questions])['questions'],JSON_THROW_ON_ERROR);
    """
    rows=json.loads(check_output([os.environ.get('PHP_BIN','php'),'-r',code],cwd=ROOT,
                                input=json.dumps([water,partial,ratio]).encode()))
    keys=[['2','1','2'],['1','1','2'],['4','3','2']]
    page,saves,errors=load_questions(browser,width,rows)
    cards=page.locator('#studio-draft-questions > fieldset')
    groups=cards.get_by_role('group',name='Resolve a shared blank')
    approval=cards.get_by_label('I checked the source, response type and answer')
    sync=page.locator('#studio-sync')
    expect(cards).to_have_count(3)
    expect(groups).to_have_count(0)
    for index in range(3):
        expect(approval.nth(index)).to_be_enabled()
        expect(approval.nth(index)).not_to_be_checked()
        expect(cards.nth(index).locator('.studio-parts > fieldset')).to_have_count(3)
        approval.nth(index).check()
    expect(sync).to_have_text('Saved')
    approved=saves[-1]
    for index,item in enumerate(approved):
        assert item['approved'] and item['parts']==rows[index]['parts']
        result=native(item,keys[index])
        assert result['approved'] and not result['error'] and not result['checked']
        assert result['grades']==[[1,1,1],[1,1,0],[1,1,0]]
        assert result['count']==3 and '___' not in result['view']
    assert not errors,errors
    page.close()

    # Reopening cannot duplicate the answered slots or revive an approval
    # after a teacher changes the declared count or introduces a fourth task.
    page,saves,errors=load_questions(browser,width,approved)
    card=page.locator('#studio-draft-questions > fieldset').nth(1)
    approve=card.get_by_label('I checked the source, response type and answer')
    prompt=card.locator('[data-review-field="prompt"]').first
    group=card.get_by_role('group',name='Resolve a shared blank')
    expect(approve).to_be_checked()
    expect(group).to_have_count(0)
    for text in (partial.replace('3 missing','4 missing'),partial+' + ___ CO₂',partial.replace('MgCl₂','MgCl₂⁻')):
        prompt.fill(text)
        expect(approve).to_be_disabled()
        expect(approve).not_to_be_checked()
        expect(group).to_be_visible()
    prompt.fill(partial)
    expect(group).to_have_count(0)
    expect(approve).to_be_enabled()
    expect(approve).not_to_be_checked()
    approve.check()
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    # If the final snapshot matches the one opened, no extra write is needed.
    if saves:
        assert saves[-1][1]['parts']==approved[1]['parts']
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not errors,errors
    page.close()
    print(width,'native balance prompts and partial coefficients, teacher approval, grading, reopen and changed count checks passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
            batch(browser,width)
            legacy(browser,width)
            balance(browser,width)
        browser.close()
