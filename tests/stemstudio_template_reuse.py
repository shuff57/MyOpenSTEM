"""Add a starter twice and verify the saved student versions independently.

PHP_BIN=php BROWSER=chromium python3 tests/stemstudio_template_reuse.py
"""
import os
import re

from playwright.sync_api import expect, sync_playwright
from stemstudio_figure_templates import check, trial
from stemstudio_plot_copy import load_questions
from stemstudio_prism_grading_browser import php


def run(browser,width):
    questions=[]
    page,saves,errors=load_questions(browser,width,questions)
    page.set_default_timeout(12000)
    page.locator('#studio-live-toggle').uncheck()
    picker=page.locator('#studio-picker')
    form=picker.locator('#studio-filter')
    mode=form.get_by_role('combobox',name='Browse',exact=True)
    subject=form.get_by_role('combobox',name='Subject',exact=True)
    kind=form.get_by_role('combobox',name='Question format',exact=True)
    search=form.get_by_label('Search topics and objectives',exact=True)
    cards=page.locator('#studio-draft-questions > fieldset')

    def add(course,fmt,title,query,via_figures=False):
        page.locator('#studio-browse').click()
        expect(search).to_have_value('')
        expect(kind).to_have_value('')
        expect(subject).to_have_value('')
        if via_figures:
            mode.select_option('figures')
            form.get_by_label('Search figures and settings').fill('triangle')
            mode.select_option('questions')
            expect(search).to_have_value('')
        subject.select_option(label=course)
        kind.select_option(fmt)
        search.fill(query)
        tile=picker.locator('#studio-results button').filter(has=page.get_by_text(title,exact=True))
        expect(tile).to_have_count(1)
        visible=tile.locator('span').inner_text()
        search.fill(visible)
        expect(tile).to_have_count(1)
        assert picker.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
        tile.press('Enter')
        expect(cards.last).to_be_focused()
        return visible

    algebra='Algebra 1 / IM1'
    linear='Solve a linear equation'
    prompt=add(algebra,'variants',linear,'Randomized numbers')
    assert '{{value}}' not in prompt
    pairs=cards.first.locator('[data-review-field=variants]')
    original=pairs.input_value()
    cards.first.locator('[data-review-field=prompt]').fill('Enter {{value}}.')
    pairs.fill('7,7\n8,8\n9,9')
    cards.first.locator('[data-review-field=points]').fill('3')
    assert add(algebra,'number',linear,prompt,True)==prompt
    untouched=cards.nth(1).locator('[data-review-field=variants]')
    expect(untouched).to_have_value(original)
    title='Voltage drops in series'
    add('Physics','number',title,'Choice or matching')
    add('Physics','selection',title,'Voltage drops',True)
    left=lambda c:c.locator('.studio-pin-fields').get_by_label('Left (%)')
    weights=lambda c:c.locator('.studio-parts [data-review-field=points]')
    first,second=cards.nth(2),cards.nth(3)
    first.get_by_label('Place answer').select_option('0')
    before=left(first).input_value()
    left(first).fill('25.25')
    weights(first).nth(0).fill('1.5')
    weights(first).nth(1).fill('0.5')
    expect(left(second)).to_have_value(before)
    expect(weights(second).first).to_have_value('1')
    add(algebra,'expression','Book a rehearsal room','Expressions or equations')
    add('Biology','text','Complete a Punnett square','Short text')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    questions[:]=php('echo json_encode(stemStudioNormalizeDraft($draft));',{'questions':saves[-1]})['questions']
    assert len(questions)==6
    assert all(not set(q)&{'formats','formatSummary','description'} for q in questions)
    edited,original_card,circuit,other=questions[:4]
    assert edited['points']==3 and original_card['points']==1
    assert original_card['variants']==original and edited['variants']=='7,7\n8,8\n9,9'
    assert [p['points'] for p in circuit['parts']]==[1.5,.5,1,1]
    assert [p['points'] for p in other['parts']]==[1,1,1,1]
    assert circuit['parts'][0]['pin']['x']==25.25 and other['parts'][0]['pin']['x']==float(before)
    assert 'pin' not in circuit['parts'][3] and 'pin' not in other['parts'][3]
    page.reload()
    expect(cards).to_have_count(6)
    expect(pairs).to_have_value(edited['variants'])
    expect(untouched).to_have_value(original)
    expect(left(first)).to_have_value('25.25')
    expect(left(second)).to_have_value(before)
    expect(weights(first).first).to_have_value('1.5')
    expect(weights(second).first).to_have_value('1')
    native=check(questions)
    # A teacher can preserve a dormant fixed answer. Only the active pair
    # from that student's version may earn credit.
    value=re.search(r'Enter ([789])\.',native[0]['html'])[1]
    for response,credit in [(value,1),(original_card['number'],0)]:
        result=trial({'item':edited,'responses':{'qn0':response}})
        assert result['parts']==[{'credit':credit,'points':3}]
    assert not errors,errors
    page.close()
    print(width,'px duplicate starters, nested filters, version scoring, independent weights, pins and reload passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.getenv('BROWSER','chromium')).launch()
        for width in (320,1180):
            run(browser,width)
        browser.close()
