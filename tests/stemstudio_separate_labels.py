"""Choose individual printed labels for automatic grading, entirely on synthetic imports."""
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_label_handoff import engine
from stemstudio_wordbank import recover


def fixture(incomplete=False, *, with_bank=True):
    numbers=[3,1,2,4,5,6,7,8,9,10]
    prompt='Label the diagram. Use the word bank.\nWord bank: A, B, C, D, E, F, G, H, I, J\n\n[blank]'
    if not with_bank:
        prompt='Name each numbered structure in the drawing.\n[blank]'
    raw=[dict(worksheetImport=True,type='essay',sourcePage=1,sourceLabel='same.png · Page 1',
              prompt=prompt,title=f'Page 1 · {n}',points=n) for n in numbers]
    raw[0]['diagram']={'id':'cell-diagram','alt':'Worksheet figure · 3'}
    if incomplete:
        # The first row has no suggestion. The 1st printed label has an
        # individual key which should lose its prefix only in the proposal.
        for row in raw:
            n=row['points']
            row['prompt']=f'Name each numbered part of the drawing.\n{n}. '+('___' if n%2 else '[blank]')
        raw[1]['referenceKey']='1. Suggestion 1'
        raw[2]['referenceKey']='\n'.join(f'{n}. Suggestion {n}' for n in [10,8,7,6,5,4,2])
        return recover(raw)
    raw[0]['referenceKey']='\n'.join(f'{n}. Suggestion {n}' for n in reversed(numbers))
    rows=recover(raw)
    assert [q.get('referenceKey') for q in rows]==[f'Suggestion {n}' for n in numbers]
    rows[3]['verified']=True
    rows[4]['rubric']='Original teacher rubric'
    rows[5].update(type='string',blankanswer='Existing answer',blankalt1='Prior alternative')
    return rows


def exercise(browser,width,incomplete=False):
    page=browser.new_page(viewport={'width':width,'height':835},has_touch=width<500)
    page.set_default_timeout(30000)
    html=page_html().replace(b'disabled>Draft questions from worksheet',b'>Draft questions from worksheet')
    source=(ROOT/'img/studio/cell-diagram.png').read_bytes()
    questions=fixture(incomplete,with_bank=width>=500 and not incomplete)
    saves,errors,uploads=[],[],[]
    page.on('pageerror',lambda error:errors.append(str(error)))

    def respond(route):
        req=route.request
        url=urlsplit(req.url)
        if url.scheme=='blob':
            return route.continue_()
        if url.hostname!='studio.test':
            errors.append(url.hostname)
            return route.abort()
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else None,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[],'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                    'hints':'none','rubric':'','hintNotes':''}}})
            if action=='convertWorksheet':
                uploads.append(action)
                return route.fulfill(json={'draft':{'title':'Synthetic diagrams','sourceLabel':'same.png',
                    'questions':questions},'usage':{'calls':0,'total':0,'latest':0}})
            if action=='importCost':
                return route.fulfill(json={'usage':{'calls':0,'total':0,'latest':0}})
            if action=='previewItem':
                return route.fulfill(json={'check':{'points':1,'seeds':[7],'html':'Preview'}})
            if action=='autosave':
                assert req.post_data_json['revision']==len(saves)
                saves.append(req.post_data_json['draft'])
                return route.fulfill(json={'revision':len(saves)})
            errors.append(action)
            return route.abort()
        asset=(ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*',respond)
    page.goto('https://studio.test/course/stemstudio.php')
    cards=page.locator('#studio-draft-questions > fieldset')
    launch=cards.get_by_role('button',name='Grade labels separately',exact=True)
    review=cards.get_by_role('button',name='Review 10 split labels',exact=True)
    dialog=page.get_by_role('dialog',name='Grade labels separately')
    apply=dialog.get_by_role('button',name='Apply grading',exact=True)
    undo=page.locator('#studio-undo-draft')
    description=dialog.get_by_label('Student image description for selected questions')
    checked=dialog.get_by_label('I checked each selected')
    checked_alt=dialog.get_by_label('I reviewed the selected')
    alt='A diagram of a cell with ten arrows, numbered around the perimeter.'

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors,errors
        return saves[-1]['questions']

    def click(control):
        control.tap() if width<500 else control.click()

    def pick(n):
        return dialog.get_by_label(f'Grade label {n} automatically',exact=True)

    def layout():
        assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert not errors,errors

    def go_to(label,control):
        shortcut=dialog.get_by_role('button',name=label,exact=True)
        click(shortcut)
        expect(control).to_be_focused()
        assert control.evaluate("""el=>{
            const b=el.getBoundingClientRect();
            return document.elementFromPoint(b.x+b.width/2,b.y+b.height/2)===el;
        }"""),label

    for count in (1,2):
        page.locator('#studio-upload').click()
        form=page.locator('#studio-worksheet-source')
        if count==1:
            form.locator('input[type=file]').set_input_files({'name':'same.png','mimeType':'image/png','buffer':source})
        form.locator('button[type=submit]').click()
        expect(cards).to_have_count(len(questions)*count)
        page.locator('#studio-close-compare').click()
        expect(launch).to_have_count(0 if incomplete else count)
        expect(review).to_have_count(count if incomplete else 0)
    assert saved()==questions*2 and len(uploads)==2
    baseline=len(saves)
    if incomplete:
        review.last.press('Enter')
        combined=page.get_by_role('dialog',name='Review label fields',exact=True)
        switch=combined.get_by_role('button',name='Grade labels separately')
        expect(combined).to_contain_text('8 of 10 labels filled · Missing 3, 9')
        assert combined.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        expect(switch).to_be_enabled()
        field=combined.get_by_label('Answer for 3',exact=True)
        field.fill('Keep this edit')
        expect(switch).to_be_disabled()
        field.fill('')
        switch.press('Enter')
        expect(dialog.get_by_role('heading')).to_be_focused()
        expect(pick(3)).to_have_count(0)
        expect(pick(9)).to_have_count(0)
        expect(dialog.get_by_role('group').first).to_contain_text('Label 1 · Question 12')
        page.keyboard.press('Escape')
        expect(dialog).to_have_count(0)
        expect(switch).to_be_focused()
        assert len(saves)==baseline
        click(switch)
        pick(1).check()
        expect(dialog.get_by_label('Answer for label 1',exact=True)).to_have_value('Suggestion 1')
        description.fill('Label 1: Suggestion 1.')
        checked_alt.check()
        checked.check()
        expect(apply).to_be_disabled()
        expect(dialog).to_contain_text('copied answer')
        description.fill(alt)
        checked_alt.check()
        layout()
        click(apply)
        expect(combined).to_have_count(0)
        expect(dialog).to_have_count(0)
        result=saved()
        assert result[:11]==(questions*2)[:11] and result[12:]==questions[2:]
        item=result[11]
        assert item['type']=='string' and item['blankanswer']=='Suggestion 1'
        assert item['referenceKey']=='1. Suggestion 1'
        assert engine(item)=={'needsReview':True}
        approved=dict(item,approved=True)
        assert 'Suggestion' not in engine(approved)['html']
        assert engine(approved,responses={'qn0':'Suggestion 1'})['raw']==[1]
        assert engine(approved,responses={'qn0':'1. Suggestion 1'})['raw']==[0]
        expect(review).to_have_count(1)
        expect(launch).to_have_count(1)
        undo.click()
        assert saved()==questions*2
        expect(review).to_have_count(2)
        expect(launch).to_have_count(0)
        page.reload()
        expect(cards).to_have_count(20)
        expect(review).to_have_count(0)
        expect(launch).to_have_count(0)
        assert not errors,errors
        page.close()
        print(width,'px no bank, one review per upload, missing first key, separate grading and Undo passed')
        return
    launch.first.press('Enter')
    expect(dialog.get_by_role('heading')).to_be_focused()
    expect(dialog.get_by_role('group')).to_have_count(10)
    expect(dialog.get_by_role('group').first).to_contain_text('Label 1 · Question 2 · 1 point')
    expect(dialog.get_by_role('group').first).to_contain_text('Suggested answer · Suggestion 1')
    expect(dialog).to_contain_text('Already approved or verified')
    expect(dialog).to_contain_text('Written response with a teacher rubric')
    expect(dialog).to_contain_text('Already has a different response type')
    assert dialog.locator('label.studio-inline').evaluate_all(
        'labels=>labels.filter(el=>el.clientHeight).every(el=>el.clientHeight>=44)')
    expect(pick(1)).not_to_be_checked()
    for protected in [4,5,6]:
        expect(pick(protected)).to_have_count(0)
    click(dialog.get_by_role('button',name='Zoom in'))
    expect(dialog.locator('.studio-enlarged')).to_be_visible()
    click(dialog.get_by_role('button',name='Fit figure'))
    all_labels=dialog.get_by_label('Select all 7 eligible labels')
    go_to('Choose labels',all_labels)
    all_labels.check()
    expect(pick(3)).to_be_checked()
    expect(apply).to_be_disabled()
    layout()
    page.keyboard.press('Escape')
    expect(dialog).to_have_count(0)
    expect(launch.first).to_be_focused()
    assert len(saves)==baseline

    click(launch.first)
    pick(1).check()
    pick(3).check()
    expect(dialog.get_by_label('Answer for label 1',exact=True)).to_have_value('Suggestion 1')
    key=dialog.get_by_label('Answer for label 3',exact=True)
    expect(key).to_have_value('Suggestion 3')
    expect(description).to_have_value('')
    expect(apply).to_be_disabled()
    go_to('Describe image',description)
    for leak in ['Suggestion 3', 'Label 1: Suggestion 1. Label 2: Suggestion 2.', 'Diagram #6 is Prior alternative.']:
        description.fill(leak)
        checked_alt.check()
        checked.check()
        expect(apply).to_be_disabled()
        expect(dialog).to_contain_text('copied answer')
    description.fill(alt)
    go_to('Review 2',checked_alt)
    checked_alt.check()
    checked.check()
    expect(apply).to_be_enabled()
    key.fill('Teacher correction')
    expect(checked).not_to_be_checked()
    expect(apply).to_be_disabled()
    group=dialog.get_by_role('group').filter(has_text='Label 3 · Question 1')
    group.locator('summary').click()
    alt1=dialog.get_by_label('Alternate 1 for label 3')
    alt1.fill('teacher correction')
    checked.check()
    expect(apply).to_be_disabled()
    expect(dialog).to_contain_text('duplicate')
    group.locator('summary').click()
    go_to('Fix label 3',alt1)
    alt1.fill('Alternate spelling')
    dialog.get_by_label('Alternate 2 for label 3').fill('Other spelling')
    dialog.get_by_label('Match case for label 3').check()
    checked.check()
    description.fill('3. Other spelling')
    expect(dialog).to_contain_text('copied answer')
    description.fill(alt+' Check the visible numbers.')
    expect(checked_alt).not_to_be_checked()
    description.fill(alt)
    checked_alt.check()
    layout()
    expect(apply).to_be_enabled()
    click(apply)
    expect(cards).to_have_count(20)
    expect(cards.nth(1).get_by_label('Correct text',exact=True)).to_be_focused()
    result=saved()
    assert result[2:]==(questions*2)[2:]
    assert result[0]['referenceKey']=='Suggestion 3' and result[0]['points']==3
    assert result[0]['diagram']==dict(questions[0]['diagram'],alt=alt)
    assert result[0]['prompt']==questions[0]['prompt']
    assert result[1]['blankanswer']=='Suggestion 1' and result[1]['referenceKey']=='Suggestion 1'
    assert result[1]['type']==result[0]['type']=='string'
    assert not result[0]['approved'] and not result[0]['verified']
    assert result[0]['blankalt1']=='Alternate spelling' and result[0]['blankalt2']=='Other spelling'
    if width==320:
        assert engine(result[0])=={'needsReview':True}
        approved=dict(result[0],approved=True)
        student=engine(approved)['html']
        assert 'Label 3:' in student and alt in student
        for private in ['Suggestion','Teacher correction','Other spelling','Alternate spelling','Check the crop']:
            assert private not in student
        for answer in ['Teacher correction','Alternate spelling','Other spelling']:
            assert engine(approved,responses={'qn0':answer})['raw']==[1]
        for answer in ['teacher correction','Suggestion 3','Alternate','']:
            assert engine(approved,responses={'qn0':answer})['raw']==[0]
    # A second visit edits another question without resetting earlier choices.
    expect(launch).to_have_count(2)
    click(launch.first)
    expect(pick(1)).to_have_count(0)
    expect(pick(3)).to_have_count(0)
    pick(2).check()
    description.fill(alt)
    checked_alt.check()
    checked.check()
    click(apply)
    again=saved()
    assert again[:2]==result[:2] and again[3:]==result[3:]
    assert again[2]['type']=='string' and again[2]['blankanswer']=='Suggestion 2'
    undo.click()
    assert saved()==result
    undo.click()
    assert saved()==questions*2
    expect(launch).to_have_count(2)
    # Distinct descriptions need a deliberate choice before replacement.
    cards.nth(10).get_by_label('Image description for students').fill(alt)
    edited=saved()
    click(launch.last)
    pick(1).check()
    replace=dialog.get_by_label('Use one description for selected questions')
    expect(description).to_be_hidden()
    go_to('Describe image',replace)
    replace.check()
    expect(description).to_be_visible()
    description.fill(alt)
    checked_alt.check()
    checked.check()
    expect(apply).to_be_enabled()
    click(dialog.get_by_role('button',name='Cancel'))
    assert saved()==edited
    undo.click()
    assert saved()==questions*2
    # A stale modal must never erase a new reference or write a partial batch.
    click(launch.last)
    expect(dialog.get_by_role('group').first).to_contain_text('Question 12')
    pick(1).check()
    description.fill(alt)
    checked_alt.check()
    checked.check()
    cards.nth(12).get_by_label('Teacher reference only').evaluate("""input=>{
        input.value='Unsaved teacher key';input.dispatchEvent(new Event('input',{bubbles:true}));
    }""")
    click(apply)
    expect(dialog).to_contain_text('questions changed')
    expect(apply).to_be_disabled()
    click(dialog.get_by_role('button',name='Cancel'))
    after=saved()
    assert after[12]['referenceKey']=='Unsaved teacher key' and after[11]==questions[1]
    assert after[:10]==questions
    page.reload()
    expect(cards).to_have_count(20)
    expect(launch).to_have_count(0)
    assert not errors,errors
    page.close()
    print(width,'px same-file upload isolation, teacher review, protected rows, grading, Undo and stale guard passed')


if __name__=='__main__':
    expect.set_options(timeout=15000)
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width,True)
            exercise(browser,width)
        browser.close()
