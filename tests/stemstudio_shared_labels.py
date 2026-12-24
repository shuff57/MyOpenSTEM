"""Check recovered shared diagram suggestions, teacher review, Undo and real scoring offline."""
import json
import os
from copy import deepcopy
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_label_handoff import engine, serve
from stemstudio_plot_copy import load_questions
from stemstudio_split_labels import review_page
from stemstudio_wordbank import recover


def fixture(gap=True):
    numbers = [*range(1,12),13,14] if gap else list(range(1,13))
    marker = 'Shared diagram restored by printed number. Labels: '+', '.join(map(str,numbers))+'.'
    words = ['Water','Sugar','CO₂','Stem⁺','Bud','Root','Flower','Vein','Edge','Leaf/Blade','Seed','Light','Leaf + Bud']
    words=words[:len(numbers)]
    prompt = ('Label the diagram. Use the word bank.\n\n**Word Bank**\n' +
              ' | '.join(words[:7])+'\n'+' | '.join(words[7:])+'\n\n**There is no #12!**')
    if not gap:
        prompt=prompt.split('**There is no')[0].strip()
    raw=[dict(worksheetImport=True, sourcePage=1, sourceLabel='Sample · Page 1', type='essay',
              title=f'Page 1 · {n}', points=1, prompt=prompt+'\n\n[blank]',
              sourceWarning='Inspect the image.',answerVerified=False, verified=False, verification='')
         for n in numbers]
    # The combined key is deliberately out of order. Match on printed IDs.
    raw[0].update(diagram={'id':'cell-diagram','alt':'Worksheet figure · 1'},
                  referenceKey='\n'.join(f'{n}. {word}' for n,word in reversed(list(zip(numbers,words,strict=True)))))
    rows=recover(raw)
    assert all(marker in q['sourceWarning'] for q in rows)
    assert [q['referenceKey'] for q in rows]==words
    return rows


def no_bank(named=True,unkeyed=False):
    rows=[]
    for n in (3,8,10,2,6,4,7,5,1,9):
        blank='[blank]' if n%2 else '___'
        line=f'{n}. {blank}' if named else blank
        rows.append(dict(worksheetImport=True,sourcePage=4,sourceLabel='Plant · Page 4',type='essay',
            title=f'Page 4 · {n}',points=n,prompt='Name each numbered part of the drawing.\n'+line))
    rows[2]['diagram']=dict(id='cell-diagram',alt='A plant cell with ten numbered arrows.')
    if not unkeyed:
        rows[2]['referenceKey']='\n'.join(f'{n}. Term {n}' for n in (10,8,7,6,5,4,3,1))
    restored=recover(rows)
    for raw,recovered in zip(rows,restored,strict=True):
        n=raw['points']
        assert recovered['prompt'].endswith(f'Label {n}: ___')
        assert recovered.get('referenceKey')==(None if unkeyed or n in (2,9) else f'Term {n}')
    return restored


def guard_checks(browser):
    context,page,errors=review_page(browser,320)
    page.set_default_timeout(30000)
    rows=fixture()
    eligible="""async rows=>{
        const {wordBankGroup}=await import('/javascript/stemstudio-label-key.js');
        return rows.map(q=>!!wordBankGroup(rows,q));
    }"""
    assert page.evaluate(eligible,rows)==[True]+[False]*12
    missing=no_bank(unkeyed=True)
    assert page.evaluate(eligible,missing)==[True]+[False]*9
    missing[0]['referenceKey']='3. Stem'
    assert page.evaluate(eligible,missing)==[True]+[False]*9
    proposal=page.evaluate("""async rows=>{
        const {wordBankGroup}=await import('/javascript/stemstudio-label-key.js');
        const group=wordBankGroup(rows,rows[0]);
        return [group.parts[2].blankanswer,group.rows[2].referenceKey];
    }""",missing)
    assert proposal==['Stem','3. Stem']
    for patch in [dict(referenceKey='5. Foreign term'),dict(referenceKey='Root or leaf'),
                  dict(referenceKey='1. Stem\n2. Root'),dict(sourceCheck={'version':1}),
                  dict(referenceKey='3.\nStem'),dict(referenceKey='3. Stem,4.Leaf'),
                  dict(referenceKey='No cell diagram was supplied.'),dict(referenceKey='Cannot determine the answer.'),
                  dict(approved=True),dict(hintNotes='Teacher note'),dict(verification='Verified'),
                  dict(answerCheck='blind'),dict(sourcePage=5),dict(prompt='Different')]:
        bad=deepcopy(missing)
        bad[0].update(patch)
        assert not any(page.evaluate(eligible,bad)),patch
    for task in ('Name the 11 numbered parts of the drawing.', 'Label each numbered part 1–10 and 12–13.',
                 'Label each numbered part of the drawing except the last one.', 'Name each numbered part of speech.'):
        bad=[dict(q,prompt=task+'\n'+q['prompt'].splitlines()[-1]) for q in missing]
        assert not any(page.evaluate(eligible,bad)),task
    # A single combined reference on a damaged series must not fall back
    # to converting just that one row with the standalone diagram control.
    direction='Identify the numbered parts of this drawing.'
    damaged=[dict(type='essay',worksheetImport=True,points=1,title=f'Page 4 · {n}',
                  prompt=direction+f'\n{n}. ___',sourcePage=4,sourceLabel='Plant · Page 4') for n in (1,2,2)]
    damaged[0].update(diagram=dict(id='cell-diagram',alt='Plant'),referenceKey='1. Stem\n2. Root\n3. Leaf')
    held=recover(damaged)
    page.evaluate('loadRows',held)
    create=page.get_by_role('button',name='Create label fields')
    expect(create).to_have_count(0)
    expect(page.get_by_role('button',name='Review 3 split labels')).to_have_count(0)
    assert page.evaluate('questions')==held
    page.evaluate('loadRows',[dict(damaged[0],prompt=direction+'\n1. ___\n2. ___\n3. ___')])
    expect(create).to_have_count(1)
    assert page.evaluate(eligible,fixture(False))==[True]+[False]*11
    assert not any(page.evaluate(eligible,[dict(q,prompt=q['prompt'].replace('no #12','no #11')) for q in rows]))
    for instruction in ('Label any ten.', 'Choose 8 of these.', 'Number 14 is optional.', 'Extra credit for 13.'):
        assert not any(page.evaluate(eligible,[dict(q,prompt=instruction+'\n'+q['prompt']) for q in rows]))
    shuffled=[dict(q,points=i+1) for i,q in enumerate(rows)][::-1]
    weighted=page.evaluate("""async rows=>{
        const {wordBankGroup}=await import('/javascript/stemstudio-label-key.js');
        const group=wordBankGroup(rows,rows[0]);
        return [group.points,group.parts.map(p=>[p.points,p.blankanswer])];
    }""",shuffled)
    assert weighted==[91,[[i+1,q['referenceKey']] for i,q in enumerate(rows)]]
    patches=[dict(verified=True),dict(approved=True),dict(answerVerified=True),dict(answerSeal='old'),
             dict(referenceKey=''),dict(referenceKey='item\nextra'),dict(rubric='teacher edit'),
             dict(sourceLabel='Elsewhere'),dict(sourcePage=2),dict(title='Page 1 · 12'),
             dict(sourceWarning=''),dict(sourceWarning=rows[0]['sourceWarning'].replace('13, 14','12, 13')),
             dict(points=0),dict(diagram=dict(id='other',alt='Other')),dict(prompt=rows[0]['prompt'])]
    for patch in patches:
        changed=deepcopy(rows)
        changed[3].update(patch)
        assert not any(page.evaluate(eligible,changed)),patch
    for bad in [rows[:-1],rows[1:],rows+[rows[-1]],rows[:5]+[dict(rows[5],prompt='Different')]+rows[5:]]:
        assert not any(page.evaluate(eligible,bad))
    page.evaluate('loadRows',rows)
    page.get_by_role('button',name='Review 13 split labels').click()
    dialog=page.get_by_role('dialog',name='Review label fields')
    alt=dialog.get_by_label('Shared image description for students')
    expect(alt).to_have_value('')
    alt.fill('A numbered diagram with arrows to the parts of the plant.')
    dialog.get_by_label('I checked the description').check()
    keys=dialog.get_by_label('I checked every answer')
    keys.check()
    apply=dialog.get_by_role('button',name='Apply label fields')
    expect(apply).to_be_enabled()
    dialog.get_by_text('Paste my answer key').click()
    pasted=dialog.get_by_label('Teacher label key')
    pasted.fill('\n'.join(f'{n}. Entry {n}' for n in [14,13,*range(11,0,-1)]))
    dialog.get_by_role('button',name='Fill label answers').click()
    expect(dialog.get_by_label('Answer for 13',exact=True)).to_have_value('Entry 13')
    expect(keys).not_to_be_checked()
    expect(apply).to_be_disabled()
    dialog.get_by_role('button',name='Undo bulk edit').click()
    expect(dialog.get_by_label('Answer for 13',exact=True)).to_have_value('Light')
    keys.check()
    page.evaluate("questions[5].referenceKey='Edited'")
    apply.click()
    expect(apply).to_be_disabled()
    expect(dialog).to_contain_text('These questions changed.')
    assert len(page.evaluate('questions'))==13 and not errors,errors
    context.close()


def check_no_bank(browser,width):
    rows=no_bank(named=width<500)
    page,saves,errors=load_questions(browser,width,rows)
    page.set_default_timeout(30000)
    cards=page.locator('#studio-draft-questions > fieldset')
    review=page.get_by_role('button',name='Review 10 split labels')
    expect(review).to_have_count(1)
    page.get_by_role('checkbox',name='Live preview').uncheck()
    review.press('Enter')
    dialog=page.get_by_role('dialog',name='Review label fields')
    apply=dialog.get_by_role('button',name='Apply label fields')
    expect(dialog).to_contain_text('8 of 10 labels filled · Missing 2, 9')
    for n in range(1,11):
        expect(dialog.get_by_label(f'Answer for {n}',exact=True)).to_have_value('' if n in (2,9) else f'Term {n}')
        expect(dialog.get_by_label(f'Points for {n}',exact=True)).to_have_value(str(n))
    checked=dialog.get_by_label('I checked every answer')
    dialog.get_by_label('I checked the description').check()
    checked.check()
    expect(apply).to_be_disabled()
    dialog.get_by_label('Answer for 9',exact=True).fill('___')
    dialog.get_by_label('Answer for 2',exact=True).fill('[blank]')
    checked.check()
    expect(dialog).to_contain_text('8 of 10 labels filled · Missing 2, 9')
    expect(apply).to_be_disabled()
    for n in (9,2):
        dialog.get_by_label(f'Answer for {n}',exact=True).fill(f'Term {n}')
    expect(checked).not_to_be_checked()
    expect(apply).to_be_disabled()
    checked.check()
    expect(apply).to_be_enabled()
    description=dialog.get_by_label('Shared image description for students')
    initial=description.input_value()
    description.fill('Label 2: Term 2.')
    dialog.get_by_label('I checked the description').check()
    expect(apply).to_be_disabled()
    expect(dialog).to_contain_text('copied answer')
    description.fill(initial)
    dialog.get_by_label('I checked the description').check()
    expect(apply).to_be_enabled()
    assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    apply.press('Enter')
    sync=page.locator('#studio-sync')
    expect(cards).to_have_count(1)
    expect(sync).to_have_text('Saved')
    merged=saves[-1][0]
    assert merged['points']==55 and merged['type']=='multipart'
    assert 'referenceKey' not in merged and engine(merged)=={'needsReview':True}
    for n,part in enumerate(merged['parts'],1):
        assert part==dict(type='string',prompt=f'{n} ___',points=n,blankanswer=f'Term {n}')
    page.locator('#studio-undo-draft').click()
    expect(cards).to_have_count(10)
    expect(sync).to_have_text('Saved')
    assert saves[-1]==rows
    page.locator('#studio-redo-draft').click()
    expect(cards).to_have_count(1)
    expect(sync).to_have_text('Saved')
    assert saves[-1]==[merged]
    approval=page.get_by_label('I checked the source')
    approval.check()
    for n,x,y in ((1,22,23),(7,74,75)):
        page.get_by_role('combobox',name='Place answer').select_option(str(n-1))
        page.get_by_label('Left (%)',exact=True).fill(str(x))
        page.get_by_label('Top (%)',exact=True).fill(str(y))
        page.get_by_label('Width (%)',exact=True).fill('26')
    expect(approval).not_to_be_checked()
    page.get_by_role('button',name='Leave unplaced answers below').click()
    approval.check()
    expect(sync).to_have_text('Saved')
    item=saves[-1][0]
    assert item['approved'] and item['diagram']['allowPartialPins'] is True
    assert not errors,errors
    page.close()

    rendered=engine(item)
    assert list(map(int,rendered['weights']))==list(range(1,11))
    assert 'Term ' not in json.dumps(rendered) and 'Shared diagram restored' not in rendered['html']
    student=browser.new_page(viewport={'width':width,'height':840},has_touch=width<500)
    student.route('**/*',serve)
    student.set_content('<base href="https://studio.test/"><form>'+rendered['html']+'</form>')
    student.add_script_tag(path=str(ROOT/'javascript/stemstudio-labels.js'))
    expect(student.locator('img')).to_have_count(1)
    expect(student.locator('.studio-answer-pin strong')).to_have_text(['1','7'])
    for n in range(1,11):
        student.locator(f'#qn{999+n}').fill(f'Term {n}')
    student.locator('.studio-answer-layout').press('Space')
    responses=student.locator('form').evaluate('f=>Object.fromEntries(new FormData(f))')
    assert list(map(float,engine(item,responses=responses)['raw']))==[1]*10
    responses['qn1006']='Term 8'
    wrong=engine(item,responses=responses)
    assert list(map(float,wrong['raw']))==[1]*6+[0,1,1,1]
    assert list(map(float,wrong['scores']))==[round(n/55,4) if n!=7 else 0 for n in range(1,11)]
    student.close()
    print(width,'px · no bank, partial recovery, review, Undo, on-image answers and weighted scoring passed')


def check(browser,width,html):
    rows=fixture()
    # A neighbouring task shares the upload, but has its own unrelated answer.
    other=dict(type='essay',title='Page 1 · 15',prompt='Explain your reasoning.',points=2,
               worksheetImport=True,sourceLabel=rows[0]['sourceLabel'],sourcePage=1,referenceKey='Unrelated')
    initial={'title':'Plant labels','questions':[other,*rows]}
    page=browser.new_page(viewport={'width':width,'height':860},has_touch=width<500)
    page.set_default_timeout(30000)
    errors,saves=[],[]
    page.on('pageerror',lambda err:errors.append(str(err)))

    def respond(route):
        req=route.request
        url=urlsplit(req.url)
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else initial,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[], 'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            if action=='autosave':
                payload=req.post_data_json
                assert payload['revision']==len(saves)
                saves.append(payload['draft'])
                return route.fulfill(json={'revision':len(saves)})
            if action=='previewItem':
                return route.fulfill(json={'check':{'points':1,'seeds':[1],'html':'Preview'}})
            errors.append(action)
            return route.abort()
        asset=(ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*',respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards=page.locator('#studio-draft-questions > fieldset')
    review=cards.get_by_role('button',name='Review 13 split labels')
    dialog=page.get_by_role('dialog',name='Review label fields')
    apply=dialog.get_by_role('button',name='Apply label fields')
    sync=page.locator('#studio-sync')
    undo=page.locator('#studio-undo-draft')
    expect(review).to_have_count(1)
    review.click()
    expect(dialog).to_contain_text('unverified suggestions')
    expect(dialog.get_by_label('Answer for 12',exact=True)).to_have_count(0)
    for n,term in [(3,'CO₂'),(4,'Stem⁺'),(10,'Leaf/Blade'),(13,'Light'),(14,'Leaf + Bud')]:
        expect(dialog.get_by_label(f'Answer for {n}',exact=True)).to_have_value(term)
    expect(apply).to_be_disabled()
    dialog.get_by_role('button',name='Cancel').click()
    expect(undo).to_be_disabled()
    review.click()
    alt=dialog.get_by_label('Shared image description for students')
    alt.fill('A plant with arrows 1 through 11, 13 and 14.')
    description=dialog.get_by_label('I checked the description')
    description.check()
    expect(apply).to_be_disabled()
    keys=dialog.get_by_label('I checked every answer')
    keys.check()
    expect(apply).to_be_enabled()
    dialog.get_by_label('Answer for 13',exact=True).fill('Teacher correction')
    expect(keys).not_to_be_checked()
    expect(apply).to_be_disabled()
    keys.check()
    dialog.get_by_label('Points for 5',exact=True).fill('0.5')
    expect(keys).not_to_be_checked()
    keys.check()
    expect(apply).to_be_disabled()
    dialog.get_by_label('Points for 14',exact=True).fill('1.5')
    keys.check()
    alt.fill('Plant with numbered lines 1 to 11, 13 and 14.')
    expect(description).not_to_be_checked()
    expect(apply).to_be_disabled()
    description.check()
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    apply.click()
    expect(cards).to_have_count(2)
    expect(sync).to_have_text('Saved')
    unchanged,item=saves[-1]['questions']
    assert unchanged==other and item['points']==13
    assert item['prompt']==rows[0]['prompt'].rsplit('\n',1)[0]
    assert not item.get('approved') and not item.get('verified') and not item.get('referenceKey')
    assert [p['prompt'] for p in item['parts']]==[f'{n} ___' for n in [*range(1,12),13,14]]
    assert item['parts'][11]['blankanswer']=='Teacher correction'
    assert engine(item)=={'needsReview':True}
    approved=dict(item,approved=True)
    rendered=engine(approved)
    assert 'Teacher correction' not in json.dumps(rendered) and 'Shared diagram restored' not in rendered['html']
    assert 'Word Bank' in rendered['html'] and 'Water' in rendered['html'] and '13' in rendered['html']
    expected={f'qn{1000+i}':p['blankanswer'] for i,p in enumerate(item['parts'])}
    assert list(map(float,engine(approved,responses=expected)['raw']))==[1]*13
    expected['qn1011']='Light'
    assert list(map(float,engine(approved,responses=expected)['raw']))==[1]*11+[0,1]
    undo.click()
    expect(cards).to_have_count(14)
    expect(review).to_have_count(1)
    expect(sync).to_have_text('Saved')
    assert saves[-1]['questions']==initial['questions'] and not errors,errors
    page.close()
    print(width,'px · numbered gaps, confirmation, Undo and independent native scoring passed')


if __name__=='__main__':
    expect.set_options(timeout=15000)
    with sync_playwright() as api:
        browser=getattr(api,os.environ.get('BROWSER','chromium')).launch()
        guard_checks(browser)
        html=page_html()
        for width in (320,1180):
            check_no_bank(browser,width)
            check(browser,width,html)
        browser.close()
