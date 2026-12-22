"""Offline manual worksheet splitting through real Studio and the V2 grader.

Use BROWSER=chromium, firefox or webkit and PHP_BIN with SQLite, GD and mbstring.
All requests are served from local files or synthetic in-memory save handlers.
"""
import json
import os
import subprocess

from playwright.sync_api import expect, sync_playwright
from stemstudio_label_handoff import engine
from stemstudio_plot_copy import ROOT, load_questions


def recovered(item):
    code = """
        require 'includes/sanitize.php';
        require 'includes/stemstudio.php';
        require 'includes/stemstudioauthor.php';
        require 'includes/stemstudioconversion.php';
        $CFG['GEN']['filesigsecret']=[random_bytes(32)];
        $item=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
        $doc=stemStudioRecoverWorksheetFields(['questions'=>[$item]]);
        $doc=stemStudioNormalizeDraft($doc);
        echo json_encode($doc['questions'][0],JSON_THROW_ON_ERROR);
    """
    return json.loads(subprocess.check_output(
        [os.environ.get('PHP_BIN','php'),'-d','allow_url_fopen=0','-r',code],
        cwd=ROOT,input=json.dumps(item),text=True))


def exercise(browser, width):
    intro = 'Record the seedling lengths.'
    printed = ['1. Stem: [blank] cm', '2. Root: '+('_'*80)+'\nmm', 'Compare the two measurements.']
    key = 'Private combined answer'
    issue = 'Check the root scale.'
    old = 'Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.'
    item = dict(type='essay',points=1,worksheetImport=True,sourcePage=4,
                sourceLabel='Practice · Page 4',title='Seedlings',
                prompt='\n'.join([intro,*printed]),referenceKey=key,sourceWarning=issue+' '+old,
                responseLayout=dict(owner=0,figureBox=[],fields=[dict(kind='written',box=[])]),
                sourceCheck=dict(version=1,pageHash='f'*64),answerVerified=True,verified=False)
    locked = dict(item,approved=True,title='Already approved')
    page, saves, errors = load_questions(browser,width,[item,locked])
    cards = page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(2)
    card = cards.first
    toggle = card.get_by_role('button',name='Split printed responses')
    selection = card.get_by_role('group',name='Split printed responses')
    lines = selection.get_by_role('checkbox')
    apply = selection.get_by_role('button',name='Use 3 written parts')
    approval = card.get_by_label('I checked the source, response type and answer')
    parts = card.locator('.studio-parts > fieldset')
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')

    def activate(control):
        if width < 500:
            control.tap()
        else:
            control.press('Space')

    expect(cards.last.get_by_role('button',name='Split printed responses')).to_have_count(0)
    expect(undo).to_be_disabled()
    activate(toggle)
    expect(lines).to_have_count(5)
    expect(lines.first).to_be_focused()
    assert key not in selection.inner_text()
    assert selection.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    for index in range(5):
        assert lines.nth(index).evaluate('el=>el.parentElement.getBoundingClientRect().height>=44')
    activate(lines.nth(2))
    activate(lines.nth(4))
    expect(selection.get_by_role('status')).to_contain_text('shared directions')
    activate(lines.nth(2))
    activate(lines.nth(1))
    expect(selection.get_by_role('status')).to_contain_text('two blanks')
    activate(lines.nth(2))
    expect(apply).to_be_enabled()
    expect(selection).to_contain_text('Continue part 2')
    expect(selection).to_contain_text('0.34 points')
    expect(selection).to_contain_text('1 point total')
    expect(undo).to_be_disabled()
    if width < 500:
        selection.get_by_role('button',name='Keep one response').tap()
    else:
        lines.nth(2).press('Escape')
    expect(toggle).to_be_focused()
    assert not saves
    activate(toggle)
    for i in [1,2,4]:
        activate(lines.nth(i))
    stale = apply.element_handle()
    activate(apply)
    expect(parts).to_have_count(3)
    expect(parts.first.locator('[data-review-field="prompt"]')).to_be_focused()
    expect(sync).to_have_text('Saved')
    before = saves[-1]
    changed = before[0]
    assert before[1]==locked and changed['sourceLabel']==item['sourceLabel']
    assert changed['sourceWarning']==issue and changed['sourcePage']==4
    assert not changed.get('approved') and not changed.get('verified') and not changed.get('answerVerified')
    assert not set(changed).intersection(('responseLayout','sourceCheck','answerSeal','answerCheck'))
    assert changed['referenceKey']==key and changed['prompt']==intro and changed['points']==1
    assert changed['parts']==[dict(type='essay',prompt=prompt,points=points,referenceKey='')
                             for prompt,points in zip(printed,[.34,.33,.33])]
    assert changed['sourcePointsReview'] is True
    expect(parts.locator('[data-review-field="referenceKey"]')).to_have_count(3)
    expect(parts.nth(1).get_by_role('textbox',name='Teacher reference only')).to_have_value('')
    assert engine(changed)=={'needsReview':True}
    assert recovered(changed)['parts']==changed['parts']
    activate(undo)
    expect(sync).to_have_text('Saved')
    assert saves[-1]==[item,locked]
    stale.evaluate('el=>el.click()')
    expect(parts).to_have_count(0)
    expect(toggle).to_be_visible()
    activate(toggle)
    for i in [1,2,4]:
        activate(lines.nth(i))
    activate(apply)
    expect(sync).to_have_text('Saved')
    assert saves[-1]==before
    activate(approval)
    expect(sync).to_have_text('Saved')
    manual = saves[-1][0]
    assert manual['approved'] and not errors, errors
    result = engine(manual)
    assert result['html'].count('<textarea')==3 and key not in str(result)
    assert all(label in result['html'] for label in ('Stem','Root','cm','mm','Compare the two'))
    page.close()

    # Reopen the confirmed parts. Opt only the first into numeric scoring.
    page, saves, errors = load_questions(browser,width,[recovered(manual)])
    card = page.locator('#studio-draft-questions > fieldset')
    parts = card.locator('.studio-parts > fieldset')
    expect(parts).to_have_count(3)
    approval = card.get_by_label('I checked the source, response type and answer')
    expect(approval).to_be_checked()
    parts.first.get_by_role('combobox',name='Type',exact=True).select_option('number')
    expect(approval).not_to_be_checked()
    number = parts.first.locator('[data-review-field="number"]')
    expect(number).to_have_value('')
    number.fill('12')
    reference = parts.nth(1).get_by_role('textbox',name='Teacher reference only')
    reference.fill('Private root answer')
    expect(parts.last.get_by_role('textbox',name='Teacher reference only')).to_have_value('')
    activate(approval)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    updated = saves[-1][0]
    assert updated['approved'] and [p['type'] for p in updated['parts']]==['number','essay','essay']
    assert [p['prompt'] for p in updated['parts']]==printed
    assert updated['referenceKey']==key and not errors,errors
    assert updated['parts'][1]['referenceKey']=='Private root answer'
    assert updated['parts'][2]['referenceKey']==''
    assert 'Private ' not in str(engine(updated))
    wrong = engine(updated,responses={'qn1000':'13','qn1001':'Private root answer','qn1002':'Plant'})
    assert list(map(float,wrong['raw']))==[0,-2,-2] and not any(map(float,wrong['scores']))
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    page.close()
    submission = subprocess.check_output([os.environ.get('PHP_BIN','php'),'-d','allow_url_fopen=0',
        'tests/stemstudio_manual_parts.php','--teacher'],cwd=ROOT,input=json.dumps([manual,updated]),text=True)
    assert 'history checks passed' in submission
    print(width,'px manual split, undo, approval, edited reload, private keys and V2 submission passed')


def context(browser, width):
    intro='A bicycle rolls from the top of a ramp.'
    steps=['Speed after 1 s: ___ m/s','Predict what could change','on a steeper ramp.']
    item=dict(type='essay',points=3,worksheetImport=True,prompt='\n'.join([intro,*steps]))
    heading='Identify the numbered marks on this ruler diagram.'
    ruler=dict(item,points=1,referenceKey='',title='Read the scale',sourcePage=3,
               sourceWarning='Check the ruler and its endpoints before assigning.',
               prompt=heading+'\n1. ____________________\n2. [blank]',
               diagram=dict(id='ruler-reading',alt='A ruler with marked intervals'))
    page,saves,errors=load_questions(browser,width,[item,ruler])
    cards=page.locator('#studio-draft-questions > fieldset')
    sync=page.locator('#studio-sync')
    def choose(i, *indices):
        card=cards.nth(i)
        toggle=card.get_by_role('button',name='Split printed responses')
        toggle.click()
        group=card.get_by_role('group',name='Split printed responses')
        for index in indices:
            group.get_by_role('checkbox').nth(index).check()
        return group
    group=choose(0,1,2)
    prior=group.get_by_role('button',name='Use 2 written parts').element_handle()
    cards.first.locator('[data-review-field="prompt"]').first.fill(item['prompt'].replace('bicycle','cart'))
    expect(group).to_have_count(0)
    prior.evaluate('el=>el.click()')
    expect(sync).to_have_text('Saved')
    assert saves[-1][0]['type']=='essay'
    choose(0,1,2).get_by_role('button',name='Use 2 written parts').click()
    expect(sync).to_have_text('Saved')
    revised=saves[-1][0]
    assert not revised.get('approved') and revised['prompt']==intro.replace('bicycle','cart')
    assert [p['prompt'] for p in revised['parts']]==[steps[0],'\n'.join(steps[1:])]
    assert all(p['type']=='essay' and p['points']==1.5 for p in revised['parts'])
    group=choose(1,0,2)
    expect(group.get_by_role('status')).to_contain_text('shared directions')
    group.get_by_role('checkbox').nth(0).uncheck()
    group.get_by_role('checkbox').nth(1).check()
    group.get_by_role('button',name='Use 2 written parts').click()
    expect(sync).to_have_text('Saved')
    confirmed=saves[-1][1]
    assert not confirmed.get('approved') and confirmed['prompt']==heading
    assert confirmed['sourceWarning']==ruler['sourceWarning'] and confirmed['diagram']==ruler['diagram']
    assert [p['prompt'] for p in confirmed['parts']]==ruler['prompt'].split('\n')[1:]
    assert all(p['type']=='essay' and p['referenceKey']=='' for p in confirmed['parts'])
    assert recovered(confirmed)['parts']==confirmed['parts']
    assert engine(confirmed)=={'needsReview':True}
    assert not errors,errors
    page.close()
    print(width,'px single measurement, wrapped prose, stale edit and unkeyed labelled diagram passed')


if __name__=='__main__':
    expect.set_options(timeout=10000)
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
            context(browser,width)
        browser.close()
