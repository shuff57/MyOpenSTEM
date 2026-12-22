"""Review literal and optional short names using local diagram fixtures and the native grader."""
import os
from playwright.sync_api import expect, sync_playwright
from stemstudio_label_handoff import HTML, engine, serve
from stemstudio_wordbank import recover


def fixture():
    rows=[dict(worksheetImport=True,type='essay',sourcePage=1,sourceLabel='Drawing',points=1,
               title=f'Page 1 · {n}',prompt='Name each numbered part of the drawing.\n[blank]')
          for n in (3,1,2)]
    rows[0].update(diagram=dict(id='cell-diagram',alt='Plant with three callouts.'),
                   referenceKey='2. Stem\n3. Crown (canopy)\n1. Leaf (blade)')
    return recover(rows)


def setup(browser,width):
    context=browser.new_context(viewport={'width':width,'height':835},has_touch=width<500,service_workers='block')
    context.set_default_timeout(12000)
    page=context.new_page()
    errors=[]
    page.on('pageerror',lambda e:errors.append(str(e)))
    content=HTML.replace("if (item.title==='Flower') return editQuestion(item,host,0,state.draft.questions);",
        """if (item.title) return state.draft.questions.forEach((q,i,rows)=>editQuestion(q,host,i,rows));""")
    content=content.replace('window.changes=0;',"""window.openRows=rows=>{
        for (const key of Object.keys(item)) delete item[key];
        Object.assign(item,rows[0]);
        state.draft.questions=window.rows=[item,...rows.slice(1)];
        const file=new File(['drawing'],'drawing.png',{type:'image/png'});
        for (const q of window.rows) cropSources.set(q,file);
        edit.registerCropUpload(window.rows);
        renderDraft();
    };
    window.changes=0;""",1)

    def intercept(route):
        if route.request.url=='https://studio.test/':
            return route.fulfill(content_type='text/html',body=content)
        return serve(route)

    context.route('**/*',intercept)
    page.goto('https://studio.test/')
    page.wait_for_function("typeof window.openRows==='function'")
    return context,page,errors


def spelling(dialog):
    return dialog.get_by_role('checkbox',name='Also accept “Leaf” for label 1',exact=True)


def inside(dialog):
    return dialog.get_by_role('checkbox',name='Also accept “blade” for label 1',exact=True)


def visible(dialog):
    expect(dialog).to_contain_text('scorer treats the parentheses as part of the answer')
    expect(spelling(dialog)).not_to_be_checked()
    expect(inside(dialog)).not_to_be_checked()
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    assert spelling(dialog).evaluate('el=>el.clientWidth>0 && el.clientWidth<44 && el.parentNode.clientHeight>=44')


def score(item,tests):
    assert engine(item)=={'needsReview':True}
    checked=dict(item,approved=True)
    student=engine(checked)
    assert 'Leaf' not in student['html'] and 'blade' not in student['html']
    for values,expected in tests:
        answers={f'qn{1000+i}' if len(values)>1 else 'qn0':value for i,value in enumerate(values)}
        assert list(map(float,engine(checked,responses=answers)['raw']))==expected


def exercise(browser,width):
    context,page,errors=setup(browser,width)
    rows=fixture()
    page.evaluate('openRows',rows)
    review=page.get_by_role('button',name='Review 3 split labels',exact=True)
    combined=page.get_by_role('dialog',name='Review label fields')
    switch=combined.get_by_role('button',name='Grade labels separately',exact=True)
    accept=spelling(combined)
    answer=combined.get_by_label('Answer for 1',exact=True)
    checked=combined.get_by_label('I checked every answer')
    checked_alt=combined.get_by_label('I checked the description')
    apply=combined.get_by_role('button',name='Apply label fields')
    review.click()
    visible(combined)
    checked_alt.check()
    checked.check()
    expect(apply).to_be_enabled()
    accept.check()
    expect(answer).to_have_value('Leaf (blade)')
    expect(checked).not_to_be_checked()
    expect(apply).to_be_disabled()
    expect(switch).to_be_disabled()
    answer.fill('Leaf (lamina)')
    expect(accept).not_to_be_checked()
    accept.check()
    combined.get_by_text('Paste my answer key').click()
    combined.get_by_label('Teacher label key').fill('2. Stem\n1. Leaf (blade)\n3. Crown (canopy)')
    combined.get_by_role('button',name='Fill label answers').click()
    expect(accept).not_to_be_checked()
    combined.get_by_role('button',name='Undo bulk edit').click()
    expect(accept).not_to_be_checked()
    expect(answer).to_have_value('Leaf (lamina)')
    accept.check()
    page.keyboard.press('Escape')
    expect(combined).to_have_count(0)
    assert page.evaluate('rows')==rows
    review.click()
    visible(combined)
    accept.check()
    checked_alt.check()
    checked.check()
    page.evaluate("rows[1].referenceKey='Edited by another teacher'")
    apply.click()
    expect(combined).to_contain_text('These questions changed')
    expect(accept).not_to_be_checked()
    expect(checked).not_to_be_checked()
    expect(apply).to_be_disabled()
    page.keyboard.press('Escape')
    expect(combined).to_have_count(0)
    page.evaluate('openRows',rows)
    review.click()
    visible(combined)
    accept.check()
    checked.check()
    inside(combined).check()
    expect(checked).not_to_be_checked()
    checked.check()
    description=combined.get_by_label('Shared image description for students')
    for leaked in ['Leaf','Blade']:
        description.fill('Label 1: '+leaked+'.')
        checked_alt.check()
        expect(apply).to_be_disabled()
        expect(combined).to_contain_text('copied answer')
    description.fill('Plant with three callouts.')
    checked_alt.check()
    apply.click()
    expect(combined).to_have_count(0)
    item,=page.evaluate('rows')
    assert item['parts'][0]['blankanswer']=='Leaf (blade)' and item['parts'][0]['blankalt1']=='Leaf'
    assert item['parts'][0]['blankalt2']=='blade'
    assert not item['parts'][2].get('blankalt1')
    score(item,[(['Leaf (blade)','Stem','Crown (canopy)'],[1,1,1]),
                (['blade','Stem','Crown (canopy)'],[1,1,1]),
                (['Leaf','Stem','Crown'],[1,1,0]),
                (['Stem','Crown (canopy)','Leaf'],[0,0,0]),
                (['','',''],[0,0,0])])

    page.evaluate('openRows',rows)
    review.click()
    switch.click()
    separate=page.get_by_role('dialog',name='Grade labels separately')
    pick=separate.get_by_label('Grade label 1 automatically',exact=True)
    approved=separate.get_by_label('I checked each selected')
    reviewed=separate.get_by_label('I reviewed the selected')
    commit=separate.get_by_role('button',name='Apply grading')
    choose=spelling(separate)
    pick.check()
    visible(separate)
    choose.check()
    page.keyboard.press('Escape')
    expect(separate).to_have_count(0)
    assert page.evaluate('rows')==rows
    switch.click()
    pick.check()
    visible(separate)
    reviewed.check()
    approved.check()
    choose.check()
    expect(approved).not_to_be_checked()
    expect(commit).to_be_disabled()
    primary=separate.get_by_label('Answer for label 1',exact=True)
    primary.fill('Leaf (lamina)')
    expect(choose).not_to_be_checked()
    primary.fill('Leaf (blade)')
    choose.check()
    group=separate.get_by_role('group').first
    group.locator('summary').click()
    first=separate.get_by_label('Alternate 1 for label 1',exact=True)
    second=separate.get_by_label('Alternate 2 for label 1',exact=True)
    first.fill('Teacher synonym')
    expect(choose).not_to_be_checked()
    second.fill('Leaf')
    expect(group).to_contain_text('already an alternate')
    expect(choose).to_have_count(0)
    second.fill('leaf')
    expect(group).to_contain_text('already an alternate')
    exact=group.get_by_label('Match case for label 1')
    exact.check()
    expect(group).to_contain_text('Both alternate spellings are in use')
    exact.uncheck()
    second.fill('Other synonym')
    expect(group).to_contain_text('Both alternate spellings are in use')
    expect(choose).to_have_count(0)
    second.fill('')
    inside(separate).check()
    expect(choose).to_be_disabled()
    inside(separate).uncheck()
    expect(choose).to_be_enabled()
    choose.check()
    expect(inside(separate)).to_be_disabled()
    pick.uncheck()
    pick.check()
    expect(choose).not_to_be_checked()
    choose.check()
    reviewed.check()
    approved.check()
    page.evaluate("rows[1].referenceKey='A newer reference'")
    commit.click()
    expect(commit).to_be_disabled()
    expect(separate).to_contain_text('questions changed')
    expect(choose).not_to_be_checked()
    expect(approved).not_to_be_checked()
    page.keyboard.press('Escape')
    expect(separate).to_have_count(0)
    page.keyboard.press('Escape')
    expect(combined).to_have_count(0)
    page.evaluate('openRows',rows)
    review.click()
    switch.click()
    pick.check()
    group.locator('summary').click()
    first.fill('Teacher synonym')
    choose.check()
    reviewed.check()
    approved.check()
    expect(commit).to_be_enabled()
    commit.click()
    expect(separate).to_have_count(0)
    after=page.evaluate('rows')
    assert [after[0],after[2]]==[rows[0],rows[2]]
    item=after[1]
    assert item['referenceKey']==item['blankanswer']=='Leaf (blade)'
    assert item['blankalt1']=='Teacher synonym' and item['blankalt2']=='Leaf'
    score(item,[(['Leaf (blade)'],[1]),(['Leaf'],[1]),(['Teacher synonym'],[1]),(['Stem'],[0]),([''],[0])])
    assert not errors,errors
    context.close()
    print(width,'px combined and separate opt-in, key changes, undo, stale preview, cancel and scoring passed')


if __name__=='__main__':
    with sync_playwright() as p:
        browser=getattr(p,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
        browser.close()
