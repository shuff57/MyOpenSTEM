"""Offline checks from shuffled imported essays to individually scored labels."""
import argparse
import json
from pathlib import Path
from copy import deepcopy

from playwright.sync_api import expect, sync_playwright
from stemstudio_label_handoff import engine
from stemstudio_split_labels import review_page
from stemstudio_wordbank import recover


def example():
    intro = ('Use the word bank below to label the parts of the microscope.\n'
             'Word Bank: Ocular, Arm, Stage')
    raw = [dict(type='essay', worksheetImport=True, sourceLabel='Lab', sourcePage=1,
                title=f'Page 1 · {n}', prompt=intro+'\n___', referenceKey=f'Private suggestion {n}',
                points=n, diagram=dict(id='cell-diagram', alt=f'Microscope with label {n}.'))
           for n in (3, 1, 2)]
    rows = recover(raw)
    assert [q['prompt'] for q in rows] == [intro+f'\nLabel {n}: ___' for n in (3, 1, 2)]
    return rows


def check(browser, width):
    rows = example()
    context, page, errors = review_page(browser, width)
    review = page.get_by_role('button', name='Review 3 split labels')
    dialog = page.get_by_role('dialog', name='Review label fields')
    apply = dialog.get_by_role('button', name='Apply label fields')
    # The harness renders the first card. Check availability on every row too.
    eligible = """async rows=>{
        const {wordBankGroup}=await import('/javascript/stemstudio-label-key.js');
        return rows.map(q=>!!wordBankGroup(rows,q));
    }"""
    assert page.evaluate(eligible, rows) == [True, False, False]
    # Keep the first review attached to the run even between unrelated items.
    eight = [dict(rows[0], title=f'Page 1 · {n}', prompt=(
        'Use the word bank to label the parts of a flower.\n'
        'WORD BANK: Sepal, Petal, Stigma, Style, Ovary, Ovule, Anther, Filament\n'
        f'Label {n}: ___'),diagram=dict(id='cell-diagram', alt=f'Flower diagram, marker {n}.'))
        for n in (1,2,8,7,3,6,5,4)]
    other = dict(rows[0],prompt='What is a petal?')
    assert page.evaluate(eligible,[other,*eight,other]) == [False,True]+[False]*8
    assert not any(page.evaluate(eligible,[*eight[:3],other,*eight[3:]]))
    for patch in [dict(sourcePage=2),dict(sourceLabel='Other'),dict(title='Other · 1'),
                  dict(approved=True), dict(verified=True), dict(answerCheck={}), dict(rubric='Keep me'),
                  dict(pin={'x':1,'y':2}),dict(points=0),dict(title='Page 1 · 2'),
                  dict(diagram={'id':'cell-diagram','alt':'Different picture'}),
                  dict(diagram={'id':'other','alt':'Microscope with label 1.'}),
                  dict(prompt=rows[1]['prompt'].replace('Arm','Eye'))]:
        bad = deepcopy(rows)
        bad[1].update(patch)
        assert not any(page.evaluate(eligible, bad)), patch
    for bad in [rows[:-1],rows+[rows[0]],rows[1:]+[rows[1]],
                [dict(q,prompt=q['prompt'].replace('Arm','ocular')) for q in rows]]:
        assert not any(page.evaluate(eligible, bad))
    shared = deepcopy(rows)
    for q in shared:
        q['diagram']['alt'] = 'Microscope with three numbered lines.'
    page.evaluate('loadRows',shared)
    review.click()
    expect(dialog.get_by_label('Shared image description for students')).to_have_count(0)
    dialog.get_by_role('button',name='Cancel').click()
    assert page.evaluate('questions') == shared
    for stale in [True,False]:
        page.evaluate('loadRows',rows)
        review.click()
        expect(dialog.locator('input[list]')).to_have_count(3)
        assert all(not answer.input_value() for answer in dialog.locator('input[list]').all())
        assert dialog.locator('datalist option').evaluate_all('opts=>opts.map(o=>o.value)') == ['Arm','Ocular','Stage']
        for n in (1,2,3):
            expect(dialog.get_by_label(f'Points for {n}',exact=True)).to_have_value(str(n))
            expect(dialog.get_by_text(f'Private suggestion {n}',exact=False)).to_be_hidden()
        dialog.get_by_text('Inspect unverified references and warnings').click()
        expect(dialog.get_by_text('Private suggestion 3',exact=False)).to_be_visible()
        dialog.get_by_text('Paste my answer key').click()
        dialog.get_by_label('Teacher label key').fill('2. Ocular\n3. Arm\n1. Stage')
        dialog.get_by_role('button',name='Fill label answers').click()
        expect(apply).to_be_disabled()
        alt = dialog.get_by_label('Shared image description for students')
        expect(alt).to_have_value('Microscope with labels 1–3.')
        confirmed = dialog.get_by_label('I checked the description for all labels')
        confirmed.check()
        expect(apply).to_be_enabled()
        alt.fill('Microscope with three numbered lines.')
        expect(confirmed).not_to_be_checked()
        expect(apply).to_be_disabled()
        confirmed.check()
        assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
        if stale:
            page.evaluate("questions[1].referenceKey='Changed since opening'")
            apply.click()
            expect(dialog.get_by_text('These questions changed.',exact=False)).to_be_visible()
            expect(apply).to_be_disabled()
            expect(dialog.get_by_label('Answer for 1',exact=True)).to_have_value('Stage')
            dialog.get_by_role('button',name='Cancel').click()
            assert len(page.evaluate('questions'))==3
            assert page.evaluate('questions[1].referenceKey')=='Changed since opening'
        else:
            apply.click()
    item, = page.evaluate('questions')
    assert item['title']=='Page 1 · 1–3' and item['points']==6
    assert item['diagram']==shared[0]['diagram'] and item['prompt']==rows[0]['prompt'].rsplit('\n',1)[0]
    assert [p['blankanswer'] for p in item['parts']]==['Stage','Ocular','Arm']
    assert [p['points'] for p in item['parts']]==[1,2,3]
    assert engine(item)=={'needsReview':True}
    page.get_by_label('I checked the source, response type and answer').check()
    item=page.evaluate('item')
    rendered=engine(item)
    assert 'Private suggestion' not in rendered['html'] and list(map(float,rendered['weights']))==[1,2,3]
    submitted=dict(qn1000='Stage',qn1001='Ocular',qn1002='Arm')
    assert list(map(float,engine(item,responses=submitted)['raw']))==[1,1,1]
    submitted['qn1001']='Arm'
    assert list(map(float,engine(item,responses=submitted)['raw']))==[1,0,1]
    assert not errors,errors
    context.close()
    print(width,'px · numbered bank, shared description, stale edits and per-label scoring passed')


def check_placeholder(browser, width, fixture):
    if fixture:
        rows = recover(json.loads(fixture.read_text())['2725'])
        assert len(rows)==8
    else:
        rows = example()
        for q in rows:
            q['diagram']['alt']='Worksheet figure · '+q['title'].split(' · ')[-1]
    count = len(rows)
    context, page, errors = review_page(browser, width)
    page.evaluate('loadRows',rows)
    page.get_by_role('button',name=f'Review {count} split labels').click()
    dialog = page.get_by_role('dialog',name='Review label fields')
    apply = dialog.get_by_role('button',name='Apply label fields')
    alt = dialog.get_by_label('Shared image description for students')
    confirm = dialog.get_by_label('I checked the description for all labels')
    expect(alt).to_have_value('')
    expect(dialog.locator('datalist option')).to_have_count(count)
    assert all(not answer.input_value() for answer in dialog.locator('input[list]').all())
    # The private fixture only checks routing and scoring, never the real answers.
    answers = [f'Test term {n}' for n in range(1,count+1)]
    dialog.get_by_text('Paste my answer key').click()
    dialog.get_by_label('Teacher label key').fill('\n'.join(
        f'{n}. {answers[n-1]}' for n in range(count,0,-1)))
    dialog.get_by_role('button',name='Fill label answers').click()
    for bad in ['', 'Worksheet figure · 1', f'Labels 1–{count}', '12345']:
        alt.fill(bad)
        confirm.check()
        expect(apply).to_be_disabled()
    shared='Test illustration with numbered leaders around a central object.'
    alt.fill(shared)
    expect(confirm).not_to_be_checked()
    confirm.check()
    expect(apply).to_be_enabled()
    apply.click()
    item, = page.evaluate('questions')
    assert item['diagram']==dict(rows[0]['diagram'],alt=shared)
    assert item['title'].endswith(f' · 1–{count}') and item['points']==sum(q['points'] for q in rows)
    assert [p['prompt'] for p in item['parts']]==[f'{n} ___' for n in range(1,count+1)]
    assert [p['blankanswer'] for p in item['parts']]==answers
    assert engine(item)=={'needsReview':True}
    page.get_by_label('I checked the source, response type and answer').check()
    item=page.evaluate('item')
    rendered=engine(item)
    assert len(rendered['weights'])==count and 'Test term' not in rendered['html']
    responses={f'qn{1000+i}':answer for i,answer in enumerate(answers)}
    assert list(map(float,engine(item,responses=responses)['raw']))==[1]*count
    responses['qn1001']=answers[0]
    assert list(map(float,engine(item,responses=responses)['raw']))==[1,0]+[1]*(count-2)
    assert not errors,errors
    context.close()
    print(width,'px ·',count,'placeholder descriptions, teacher approval and synthetic scoring passed')


if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--browser',default='chromium',choices=['chromium','firefox','webkit'])
    parser.add_argument('--fixture',type=Path)
    args=parser.parse_args()
    with sync_playwright() as api:
        browser=getattr(api,args.browser).launch()
        for width in (320,1180):
            check(browser,width)
            check_placeholder(browser,width,args.fixture)
        browser.close()
