"""Keep the teacher's selected drawing attached to the right worksheet response.

PHP_BIN=php BROWSER=chromium python -B tests/stemstudio_sketch_conversion.py
The assignment, native renderer and grader run against the SQLite fixture.
"""
import os
from copy import deepcopy

from playwright.sync_api import expect, sync_playwright
from stemstudio_figure_copies import API, load_response, php
from stemstudio_plot_copy import load_questions
from stemstudio_sketch_browser import board, button, engine, enter, install, page_html

IMAGE = dict(id='native-wave', alt='Wave on a coordinate grid')
STROKE = '(29,221),(53,197),(53,221);;;;;;;;;;[0.7,"(1,1),(2,2),(2,1)"]'


def pending():
    item = dict(type='essay', title='Wave', worksheetImport=True, points=6,
                prompt='Use the graph.', diagram=IMAGE)
    layout = dict(kind='grid', owner=1, box=[10,10,950,950],
                  parts=['A. Draw one complete cycle.', 'B. Explain the pattern.', 'C. How many cycles are there?'],
                  responses=[dict(kind=k,box=[]) for k in ('drawing','written','value')])
    return php("""
        [$item,$row]=$draft;
        if (!stemStudioInventoryLayout($item,$row,$item['prompt'])) throw new RuntimeException('Bad fixture');
        echo json_encode($item,JSON_THROW_ON_ERROR);
    """, [item,layout])


def mixed(browser,width):
    saved = dict(revision=1, document=dict(title='Waves', questions=[pending()]))
    results = []
    attempts = [dict(qn1000='A repeating pattern.',qn1001=STROKE,qn1002=n) for n in ('2','3')]

    def api(action,request):
        nonlocal saved
        if action=='load':
            return load_response(saved)
        body = request.post_data_json
        assert action in ['previewItem','autosave','check','trialItem','publish'], action
        result = php(API,dict(action=action, body=body, saved=saved, attempts=attempts))
        if 'saved' in result:
            saved = result['saved']
        if action=='autosave':
            return dict(revision=saved['revision'])
        if action=='publish':
            results.extend(result.pop('rows'))
        return result

    page, errors = install(browser,width,page_html(),api)
    card = page.locator('#studio-draft-questions > fieldset')
    mode = card.locator('[data-review-field=sketch]').first
    sync = page.locator('#studio-sync')
    undo = page.locator('#studio-undo-draft')
    review = card.get_by_label('I checked the source')
    expect(mode).to_have_value('written')
    expect(button(card,'Set answers by part')).to_be_visible()
    mode.select_option('freehand')
    expect(sync).to_have_text('Saved')
    protected = deepcopy(saved['document']['questions'][0])
    assert protected['parts'][0]['sketch']=={'mode':'freehand'}
    # A drawing needs no rubric to be protected. Only the other parts
    # may be assigned keys in the batch editor.
    title = 'Convert written answers'
    button(card,title).click()
    dialog = page.get_by_role('dialog',name=title)
    expect(dialog.get_by_label('Grading for part 1')).to_have_count(0)
    expect(dialog.get_by_label('Answer for part 1')).to_have_count(0)
    dialog.get_by_label('Answer for part 2').fill('Private notes for the teacher.')
    dialog.get_by_label('Grading for part 3').select_option('number')
    dialog.get_by_label('Answer for part 3').fill('2')
    button(dialog,'Apply answers').click()
    expect(sync).to_have_text('Saved')
    item = saved['document']['questions'][0]
    assert item['parts'][0]==protected['parts'][0] and item['diagram']==IMAGE
    assert item['parts'][1]['referenceKey']=='Private notes for the teacher.'
    assert item['parts'][2]['type']=='number' and item['parts'][2]['number']=='2'
    undo.click()
    expect(sync).to_have_text('Saved')
    assert saved['document']['questions'][0]==protected
    page.locator('#studio-redo-draft').click()
    expect(sync).to_have_text('Saved')
    assert saved['document']['questions'][0]==item
    review.check()
    button(card.locator('.studio-parts > fieldset').first,'Move down').click()
    expect(review).not_to_be_checked()
    expect(sync).to_have_text('Saved')
    moved = saved['document']['questions'][0]
    assert moved['parts']==[item['parts'][i] for i in (1,0,2)]
    assert moved['responseLayout']['owner']==2
    assert [r['kind'] for r in moved['responseLayout']['fields']]==['written','drawing','value']
    # A completed save does not mean the independently rendered preview
    # has finished. Verify the new owner before navigating away.
    expect(page.locator('#studio-live [data-trial-field=qn1001][data-studio-sketch]')).to_have_count(1)
    page.reload()
    expect(card.locator('[data-review-field=sketch]').nth(1)).to_have_value('freehand')
    expect(review).not_to_be_checked()
    review.check()
    page.locator('#studio-check').click()
    publish = page.locator('#studio-publish')
    expect(publish).to_be_enabled()
    view = page.locator('#studio-preview')
    expect(view.get_by_alt_text(IMAGE['alt'])).to_have_count(1)
    expect(view.locator('.studio-sketch-board')).to_have_count(1)
    view.locator('[data-trial-field=qn1000]').fill(attempts[0]['qn1000'])
    enter(board(view),'(1,1),(2,2),(2,1)','Add stroke')
    view.locator('[data-trial-field=qn1002]').fill('2')
    button(view,'Check trial score').click()
    status = view.locator('.studio-trial [role=status]')
    expect(status).to_contain_text('2 of 2 points')
    expect(status).to_contain_text('A teacher reviews 4 points.')
    publish.click()
    expect(sync).to_have_text('Added to assessment')
    assert len(results)==1 and results[0]['scores']==[[-2,-2,1],[-2,-2,0]], results
    student = results[0]['student']
    assert 'Private notes' not in student['html'] and IMAGE['alt'] in student['html']
    assert 'data-studio-sketch="freehand"' in student['html']
    expect(page.locator('#studio-live')).not_to_contain_text('Updating…')
    page.reload()
    expect(sync).to_have_text('Added to assessment')
    expect(card.locator('select,input,textarea')).to_have_count(0)
    button(card,'Preview question').click()
    expect(page.locator('#studio-live .studio-sketch-board')).to_have_count(1)
    assert not errors, errors
    page.close()


def direct(browser,width):
    item = dict(type='essay',prompt='Read the figure.',diagram=IMAGE,points=3,
                worksheetImport=True,approved=True,rubric='My private drawing criterion | 3',
                sketch=dict(mode='line',xmin=-7,xmax=4,ymin=-9,ymax=8))
    page,saves,errors = load_questions(browser,width,[item])
    sync = page.locator('#studio-sync')
    for label,kind,key in [('number','number','number'),('text','string','blankanswer')]:
        button(page,'Make this a '+label+' answer').click()
        page.locator('[data-review-field='+key+']').fill('4')
        expect(sync).to_have_text('Saved')
        changed = saves[-1][0]
        assert changed['type']==kind and 'sketch' not in changed and not changed['approved']
        assert changed['points']==item['points'] and changed['diagram']==IMAGE
        assert 'html' in engine('preview',item=changed)['check']
        for _ in range(2):
            page.locator('#studio-undo-draft').click()
        expect(sync).to_have_text('Saved')
        assert saves[-1]==[item]
    assert not errors, errors
    page.close()


def missing_source(browser,width):
    item = pending()
    item['approved'] = True
    item['parts'][0]['sketch'] = {'mode':'freehand'}
    item['parts'][2].update(type='number',number='2')
    normal = 'I checked the source, response type and answer'
    attestation = normal+'. Students can answer this question without the source figure.'
    page,saves,errors = load_questions(browser,width,[item])
    card = page.locator('#studio-draft-questions > fieldset')
    sync = page.locator('#studio-sync')
    notice = card.locator('#studio-missing-figure-0')
    report = page.locator('#studio-worksheet-review > summary')
    review = card.get_by_role('checkbox',name=attestation,exact=True)
    expect(card.get_by_role('checkbox',name=normal,exact=True)).to_be_checked()
    button(card,'Remove figure').click()
    expect(notice).to_be_visible()
    blocked = card.get_by_role('checkbox',name=normal,exact=True)
    expect(blocked).not_to_be_checked()
    expect(blocked).to_be_disabled()
    expect(blocked).to_have_attribute('aria-describedby','studio-missing-figure-0')
    expect(notice).to_contain_text('still needs the missing figure')
    expect(report).to_contain_text('1 figure to check')
    expect(sync).to_have_text('Saved')
    assert 'diagram' not in saves[-1][0] and saves[-1][0]['responseLayout']==item['responseLayout']
    page.locator('#studio-undo-draft').click()
    expect(notice).to_have_count(0)
    expect(report).not_to_contain_text('figure to check')
    expect(card.get_by_role('img',name=IMAGE['alt'],exact=True)).to_be_visible()
    expect(card.get_by_role('checkbox',name=normal,exact=True)).to_be_checked()
    expect(sync).to_have_text('Saved')
    assert saves[-1]==[item]
    page.locator('#studio-redo-draft').click()
    expect(notice).to_be_visible()
    expect(blocked).to_be_disabled()
    card.locator('[data-review-field=prompt]').first.fill('Consider a signal with two complete sine wave cycles.')
    expect(review).to_be_enabled()
    expect(review).to_have_attribute('aria-describedby','studio-missing-figure-0')
    review.press('Space')
    expect(review).to_be_checked()
    expect(notice).to_be_visible()
    expect(sync).to_have_text('Saved')
    rewritten = saves[-1][0]
    assert rewritten['approved'] and 'diagram' not in rewritten and rewritten['parts']==item['parts']
    result = engine('item',item=rewritten,keyboard=True,print=False)
    assert not result['errors'] and rewritten['prompt'] in result['html']
    assert 'source figure' not in result['html'] and 'data-studio-sketch="freehand"' in result['html']
    assert not errors,errors
    page.close()

    # A new blank canvas alone does not indicate a missing picture.
    plain = dict(type='essay',worksheetImport=True,prompt='Draw a triangle.',points=1,
                 sketch={'mode':'freehand'},responseLayout=dict(owner=0,figureBox=[],fields=[dict(kind='drawing',box=[])]))
    page,_,errors = load_questions(browser,width,[rewritten,plain,dict(plain,figure='wave')])
    expect(page.locator('#studio-missing-figure-0')).to_be_visible()
    expect(page.get_by_role('checkbox',name=attestation,exact=True)).to_be_checked()
    expect(page.get_by_role('checkbox',name=normal,exact=True)).to_have_count(2)
    expect(page.locator('#studio-worksheet-review > summary')).to_contain_text('1 figure to check')
    assert not errors,errors
    page.close()


def protected_groups(browser,width):
    stem = 'Label the cell below and give the function of each cell part.'
    repeated = [dict(worksheetImport=True,type='essay',sourcePage=1,points=1,title='Page 1 · '+str(i),
                     prompt=stem+'\n\n[blank]') for i in (1,2)]
    repeated[0].update(diagram=IMAGE,referenceKey='1. Nucleus\n2. Cell wall')
    repeated.append(dict(type='table',worksheetImport=True,sourcePage=1,prompt=stem,points=2,
                         table={'rows':[['Part','Role'],['Nucleus',{'answer':'First'}],['Cell wall',{'answer':'Second'}]]}))
    bank = 'Use the word bank to label the diagram.\nA. Petal\nB. Sepal\nWrite the letter from the word bank on the correct line.\n\n'
    rows = [dict(type='essay',points=1,sourcePage=2,worksheetImport=True,diagram=IMAGE,
                 title='Exercise '+str(i),prompt=bank+str(i)+'. [blank]') for i in (4,5)]
    label = dict(type='essay',worksheetImport=True,points=2,prompt='Name the marked parts.',diagram=IMAGE,
                 referenceKey='Left: Petal\nRight: Sepal')
    table = dict(type='essay',worksheetImport=True,points=2,
                 prompt='Complete the table.\nValue | Result\n3 | ___\n5 | ___',
                 referenceKey='Value | Result\n3 | 6\n5 | 10')
    assert php("""
        if (!stemStudioTableBlocks($draft) || !stemStudioTableTransfer($draft)) throw new RuntimeException('Bad table');
        $draft['sketch']=['mode'=>'freehand'];
        if (stemStudioTableBlocks($draft)) throw new RuntimeException('Converted a drawing');
        try {stemStudioTableTransfer($draft); echo 'false';}
        catch (InvalidArgumentException $e) {echo 'true';}
    """,table)
    for questions,index,action in [(rows,1,'Review 2 split labels'),(repeated,1,'Review 2 split labels'),
                                   ([label],0,'Create label fields'),([table],0,'Create answer cells')]:
        page,saves,errors = load_questions(browser,width,questions)
        offer = button(page,action)
        expect(offer).to_be_visible()
        controls = page.locator('#studio-draft-questions > fieldset').nth(index).locator('.studio-sketch-options')
        controls.locator('summary').click()
        mode = controls.locator('select')
        mode.select_option('line')
        expect(offer).not_to_be_visible()
        mode.select_option('written')
        expect(offer).to_be_visible()
        assert not errors,errors
        page.close()


if __name__=='__main__':
    with sync_playwright() as pw:
        name = os.getenv('BROWSER','chromium')
        browser = getattr(pw,name).launch()
        for width in (320,1180):
            mixed(browser,width)
            direct(browser,width)
            missing_source(browser,width)
            protected_groups(browser,width)
            print(name,width,'px sketch choices, source ownership, Undo, publish and scoring passed')
        browser.close()
