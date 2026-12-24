"""Choose explicit owners, extra written parts or workspace for printed blanks."""
import os

from playwright.sync_api import expect, sync_playwright
from stemstudio_label_handoff import engine
from stemstudio_manual_parts import recovered
from stemstudio_plot_copy import load_questions
from stemstudio_shared_blank import native


def fixture():
    return dict(type='multipart',worksheetImport=True,points=1,
                prompt='Mass ___ g. Length [blank] cm.',referenceKey='Private notes for grading.',
                parts=[dict(type='number',prompt='Length in centimetres.',number='5',tolerance='0',points=.34),
                       dict(type='number',prompt='Mass in grams.',number='4',tolerance='0',points=.33),
                       dict(type='number',prompt='Time in seconds.',number='9',tolerance='0',points=.33)])


def exercise(browser,width):
    original=fixture()
    page,saves,errors=load_questions(browser,width,[original])
    card=page.locator('#studio-draft-questions > fieldset').first
    sync=page.locator('#studio-sync')
    approval=card.get_by_label('I checked the source, response type and answer')
    group=card.get_by_role('group',name='Resolve a shared blank')
    choose=group.get_by_label('Response for this blank')
    first=group.get_by_role('combobox',name='Blank 1',exact=True)
    second=group.get_by_role('combobox',name='Blank 2',exact=True)
    divide=group.get_by_role('checkbox',name='Divide the total evenly')
    apply=group.get_by_role('button',name='Use reviewed responses')
    undo=page.locator('#studio-undo-draft')
    prompt=card.locator('[data-review-field="prompt"]').first
    parts=card.locator('.studio-parts > fieldset')
    expect(approval).to_be_disabled()
    choose.select_option('all-essay')
    expect(group.get_by_role('status')).to_contain_text('avoid grading the same work twice')
    choose.select_option('review')
    expect(first).to_have_value('')
    expect(second).to_have_value('')
    expect(group.locator('li')).to_have_text([p['prompt'] for p in original['parts']])
    assert original['referenceKey'] not in group.inner_text()
    expect(group.locator('mark:visible')).to_have_text(['___','[blank]'])
    expect(apply).to_be_disabled()
    first.select_option('part1')
    second.select_option('part1')
    expect(group.get_by_role('status')).to_contain_text('only once')
    expect(apply).to_be_disabled()
    second.select_option('part0')
    expect(divide).to_have_count(0)
    expect(apply).to_be_enabled()
    assert not saves and page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    choose.select_option('')
    expect(undo).to_be_disabled()
    choose.select_option('review')
    expect(first).to_have_value('')
    expect(second).to_have_value('')
    first.select_option('part1')
    second.select_option('part0')
    apply.tap() if width<500 else apply.press('Enter')
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    expect(sync).to_have_text('Saved')
    linked=saves[-1][0]
    assert len(linked['parts'])==3 and linked['points']==1 and not linked['approved']
    assert [p['points'] for p in linked['parts']]==[.34,.33,.33]
    assert linked['parts'][1]['prompt'].startswith('Response A. Mass')
    assert linked['parts'][0]['prompt'].startswith('Response B. Length')
    assert recovered(linked)['parts']==linked['parts']
    checked=dict(linked,approved=True)
    assert native(checked,('5','4','9'))['grades']==[[1,1,1],[1,1,0],[1,1,0]]
    assert native(checked,('4','5','9'))['grades'][0]==[0,0,1]
    for length,mass,raw in [('5','4',[1,1,1]),('4','5',[0,0,1]),('','',[0,0,1])]:
        submission=engine(checked,responses=dict(qn1000=length,qn1001=mass,qn1002='9'))
        assert list(map(float,submission['raw']))==raw
    undo.click()
    expect(sync).to_have_text('Saved')
    expect(approval).to_be_disabled()
    expect(prompt).to_have_value(original['prompt'])
    assert saves[-1][0]['parts']==original['parts']
    choose.select_option('review')
    first.select_option('part1')
    second.select_option('part0')
    prompt.fill('Initial reading ___%. Final reading [blank]%.')
    expect(choose).to_have_value('')
    choose.select_option('review')
    first.select_option('essay')
    second.select_option('essay')
    expect(apply).to_be_disabled()
    expect(group.get_by_role('status')).to_contain_text('0.2 points each')
    divide.check()
    second.select_option('workspace')
    expect(divide).not_to_be_checked()
    expect(apply).to_be_disabled()
    second.select_option('essay')
    divide.check()
    expect(apply).to_be_enabled()
    apply.tap() if width<500 else apply.press('Enter')
    expect(approval).to_be_enabled()
    expect(approval).not_to_be_checked()
    expect(parts).to_have_count(5)
    expect(parts.nth(3).locator('[data-review-field="prompt"]')).to_be_focused()
    expect(sync).to_have_text('Saved')
    written=saves[-1][0]
    assert not written['approved'] and written['sourcePointsReview'] and written['points']==1
    assert all(p['points']==.2 for p in written['parts'])
    assert all(p['type']=='essay' and not p.get('referenceKey') for p in written['parts'][3:])
    assert written['referenceKey']==original['referenceKey'] and recovered(written)['parts']==written['parts']
    assert native(written)['error']
    approval.check()
    expect(sync).to_have_text('Saved')
    result=native(saves[-1][0])
    assert result['count']==5 and not result['error'] and not result['checked'] and result['approved']
    assert original['referenceKey'] not in result['view']
    assert all(result['view'].count('Response '+name)==2 for name in 'AB')
    responses=dict(qn1000='5',qn1001='4',qn1002='9',qn1003='First reading',qn1004='Second reading')
    submission=engine(saves[-1][0],responses=responses)
    assert list(map(float,submission['raw']))==[1,1,1,-2,-2]
    assert list(map(float,submission['scores']))==[.2,.2,.2,0,0]
    assert not errors,errors
    page.close()
    print(width,'shared decisions, duplicate owner, cancel, original keys, native grading, Undo and total passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
        browser.close()
