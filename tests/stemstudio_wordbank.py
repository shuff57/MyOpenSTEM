"""Rejoin repeated diagram prompts, then test a teacher-supplied key end to end."""
import argparse
from copy import deepcopy
import json
import os
from pathlib import Path
import re
import subprocess

from playwright.sync_api import sync_playwright, expect
from stemstudio_label_handoff import engine, ROOT
from stemstudio_split_labels import review_page


def example():
    terms = ['Petal','Sepal','Stamen','Anther','Filament','Stigma','Style','Ovary','Ovule',
             'Stem','Leaf','Pollen','Receptacle']
    bank = '\n'.join(chr(65+i)+'. '+term for i,term in enumerate(terms))
    prompt = ('Use the word bank to label the diagram.\n'+bank+
              '\nWrite the letter from the word bank on the correct line.\n\n[blank]')
    rows = [dict(worksheetImport=True, sourcePage=1, type='essay', points=1, prompt=prompt,
                 title=f'Exercise {i}',verified=False,answerVerified=False) for i in range(14,27)]
    rows[0].update(diagram={'id':'cell-diagram','alt':'Diagram'}, referenceKey='B. Sepal',
                   verified=True,answerVerified=True)
    return rows


def recover(rows):
    php = """
    require 'includes/stemstudioconversion.php';
    $draft=stemStudioRecoverWorksheetFields(['questions'=>json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR)]);
    if ($draft!==stemStudioRecoverWorksheetFields($draft)) throw new Exception('Second recovery changed the draft.');
    echo json_encode($draft['questions'],JSON_THROW_ON_ERROR);
    """
    return json.loads(subprocess.check_output([os.environ.get('PHP_BIN','php'),'-r',php],
                      cwd=ROOT,input=json.dumps(rows).encode()))


def ambiguous(rows):
    for before,after in [
        ('B. Sepal','B. petal   '),
        ('A. Petal\nB. Sepal','A. Lower leaf\nB. Lower   leaf'),
        ('B. Sepal','B.    '), ('B. Sepal','B. --'),
        ('B. Sepal','B. Sepal\nN) Other'), ('B. Sepal','B. Sepal\nA) Other'),
        ('B. Sepal','B. Sepal\n  a. Other'), ('B. Sepal','A. Sepal'),
        ('B. Sepal','C. Sepal'), ('B. Sepal','B. Sepal\n[BLANK]'),
        ('Exercise ','Exercise 10'),
    ]:
        bad=deepcopy(rows)
        for q in bad:
            for field in ('prompt','title'):
                q[field]=q[field].replace(before,after)
        yield bad
    bad=deepcopy(rows)
    bad.append(deepcopy(bad[-1]))
    yield bad


def checks(source):
    for bad in [{'sourcePage':2},{'sourceLabel':'another upload'},{'title':'Exercise 20'},
                {'approved':True},{'referenceKey':'Manual answer'},{'rubric':'manual'},
                {'prompt':'Other task'},{'diagram':{'id':'other'}}]:
        original=example()
        original[1].update(bad)
        assert recover(original)==original
    assert recover(example()[:-1])==example()[:-1]
    for original in ambiguous(example()):
        result=recover(original)
        if original[0]['prompt'].lower().count('[blank]')==1:
            assert result==original
            continue
        # A second blank invalidates whole-field approval. The ambiguous bank
        # must still leave the diagram, teacher key and original prompts alone.
        assert len(result)==len(original)
        for before,after in zip(original,result):
            assert not after['verified'] and not after['answerVerified']
            assert 'Several worksheet blanks' in after['sourceWarning'] and not after.get('verification')
            assert {k:v for k,v in after.items() if k not in ('sourceWarning','verification')}=={
                **before,'verified':False,'answerVerified':False}
    rows=deepcopy(source) if source else example()
    rows[-13]['diagram']['id']='cell-diagram'
    recovered=recover(rows)
    assert recovered[:-13]==rows[:-13] and len(rows)==len(recovered)
    for i,q in enumerate(recovered[-13:],14):
        assert q['diagram']==rows[-13]['diagram'] and q['prompt'].endswith(f'{i}. [blank]')
        assert not q['verified'] and not q['answerVerified'] and not q.get('approved')
        assert not q.get('answerSeal') and q.get('referenceKey')==rows[i-27].get('referenceKey')
    return recovered[-13:]


def check(browser,width,rows):
    context,page,errors=review_page(browser,width)
    button=page.get_by_role('button',name='Review 13 split labels')
    edited=deepcopy(rows)
    edited[3]['approved']=True
    page.evaluate('loadRows',edited)
    expect(button).to_have_count(0)
    # Cached drafts may already contain split labels from an older importer.
    for invalid in ambiguous(recover(example())):
        page.evaluate('loadRows',invalid)
        expect(button).to_have_count(0)
    page.evaluate('loadRows',rows)
    button.click()
    dialog=page.get_by_role('dialog', name='Review label fields')
    expect(dialog.locator('datalist option')).to_have_count(13)
    options=dialog.locator('datalist option').evaluate_all('nodes=>nodes.map(o=>[o.value,o.label])')
    expected=[[letter,' '.join(term.split())] for letter,term in
              re.findall(r'^([A-Z])\.[ \t]+([^\r\n]+)',rows[0]['prompt'],re.MULTILINE)]
    assert options==expected
    assert all(not el.input_value() for el in dialog.locator('input[list]').all())
    dialog.get_by_text('Paste my answer key',exact=True).click()
    # These synthetic letters demonstrate scoring, never the true diagram key.
    letters=[chr(65+(i+1)%13) for i in range(13)]
    pasted='\n'.join(f'{n+14}. {letters[n]}' for n in reversed(range(13)))
    for bad in [pasted+'\n14. A',pasted.split('\n',1)[1],pasted.replace('26. A','27. A')]:
        dialog.get_by_label('Teacher label key').fill(bad)
        dialog.get_by_role('button',name='Fill label answers').click()
        expect(dialog.get_by_role('button',name='Apply label fields')).to_be_disabled()
        assert all(not el.input_value() for el in dialog.locator('input[list]').all())
    dialog.get_by_label('Teacher label key').fill(pasted)
    dialog.get_by_role('button',name='Fill label answers').click()
    first=dialog.get_by_label('Answer for 14',exact=True)
    expect(first).to_have_value('B')
    apply=dialog.get_by_role('button',name='Apply label fields')
    first.fill('Z')
    expect(apply).to_be_disabled()
    first.fill('b')
    expect(apply).to_be_enabled()
    assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    apply.click()
    item,=page.evaluate('questions')
    assert item['title'].endswith('14–26') and item['points']==13
    assert [part['blankanswer'] for part in item['parts']]==letters
    assert item['parts'][-1]['prompt']=='26 ___' and engine(item)=={'needsReview':True}
    page.get_by_label('I checked the source, response type and answer').check()
    item=page.evaluate('item')
    student=engine(item)
    assert len(student['weights'])==13
    submitted={'qn'+str(1000+i):letter for i,letter in enumerate(letters)}
    assert list(map(float,engine(item,responses=submitted)['raw']))==[1]*13
    swapped=dict(submitted,qn1000=letters[-1],qn1012=letters[0])
    assert list(map(float,engine(item,responses=swapped)['raw']))==[0]+[1]*11+[0]
    submitted['qn1004']='Z'
    assert list(map(float,engine(item,responses=submitted)['raw']))==[1]*4+[0]+[1]*8
    assert not errors,errors
    context.close()
    print(width,'px · shared diagram, explicit 14–26 letter key, review and scoring passed')


if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--fixture',type=Path)
    parser.add_argument('--browser',default=os.environ.get('BROWSER','chromium'),choices=['chromium','firefox','webkit'])
    args=parser.parse_args()
    rows=checks(json.loads(args.fixture.read_text())['2301']['questions'] if args.fixture else None)
    with sync_playwright() as api:
        browser=getattr(api,args.browser).launch()
        for w in [320,1180]:
            check(browser,w,rows)
        browser.close()
