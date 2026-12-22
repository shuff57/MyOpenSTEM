"""Exercise actual 3D library starters, autosave and native scores without a server.

PHP_BIN=php BROWSER=chromium python -B tests/stemstudio_specimen_starters.py
"""
from copy import deepcopy
import json
import os
import re

from playwright.sync_api import expect, sync_playwright

from stemstudio_figure_copies import API, php
from stemstudio_molecule_host import Session
from stemstudio_sketch_browser import button, install, page_html


def catalog(page):
    # Test each real subject picker entry against both the UI and the PHP
    # compiler. No substitute prompt strings, titles or prompt IDs.
    tasks=page.evaluate("""async()=>{
        const {templates}=await import('/javascript/stemstudio-templates.js');
        const {specimenStarterConflict:conflict}=await import('/javascript/stemstudio-specimen.js');
        const {worksheetQuestion}=await import('/javascript/stemstudio-worksheet-review.js');
        const rows=templates().map(s=>s.question).filter(q=>['flower3d','plantcell'].includes(q.type));
        const issue=q=>worksheetQuestion(q,0).issues.some(i=>i.approvalHold && i.field==='prompt');
        return rows.map(q=>{
            const good={...q,title:'Teacher choice',targets:[...q.targets].reverse()};
            const bad={...good,targets:good.targets.slice(1)};
            const custom={...bad,title:q.title,prompt:'Identify the part discussed in class.'};
            if (conflict(good) || issue(good) || !conflict(bad) || !issue(bad) ||
                conflict(custom) || issue(custom)) throw Error(q.title);
            return [good,bad,custom];
        });
    }""")
    assert len(tasks)==5
    doc=dict(title='Catalog',questions=[q for task in tasks for q in task])
    checks=php(API,dict(action='check',body=dict(draft=doc),saved=dict(document=None,revision=0)))['checks']
    for index,check in enumerate(checks):
        if index%3==1:
            assert '3D starter prompt' in check.get('error','')
        else:
            assert check.get('scoredParts')==1,check.get('error','')


def exercise(browser,html,width):
    api=Session()
    page,errors=install(browser,width,html,api)
    mobile=width==320
    card=page.locator('#studio-draft-questions > fieldset').first
    trial=button(card,'Try as student')
    restore=button(card,'Restore starter answers')
    prompt=card.get_by_label('Prompt',exact=True)
    title=card.get_by_label('Title',exact=True)
    original='Select the two parts that make up a stamen.'
    custom='Choose the outer two structures we discussed.'
    model=card.locator('.studio-specimen')
    def activate(control):
        control.tap() if mobile else control.press('Enter')
    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors,errors
        return deepcopy(api.saved['document']['questions'][0])
    def held():
        expect(restore).to_be_visible()
        expect(trial).to_be_disabled()
        expect(prompt).to_have_accessible_description(re.compile('Anther and Filament'))
        assert restore.evaluate('b=>b.closest(".studio-book-review").scrollWidth<=b.closest(".studio-book-review").clientWidth+1 && document.documentElement.scrollWidth<=innerWidth+1')
    def checked(ok):
        activate(button(page,'Check and preview'))
        if ok:
            expect(page.locator('#studio-publish')).to_be_enabled()
        else:
            expect(page.locator('#studio-preview')).to_contain_text('3D starter prompt')
            expect(page.locator('#studio-publish')).to_be_disabled()
        assert not errors,errors
    def published():
        saved()
        doc=api.saved
        result=php(API,dict(action='publish',saved=doc,body=dict(draft=doc['document'],revision=doc['revision']),
                            attempts=[dict(qn0=v) for v in ['3,4','3','4','1,2','3,1']]))
        row=result['rows'][0]
        assert 'Restore starter answers' not in row['student']['html']
        return [score for [score] in row['scores']]
    try:
        expect(button(page,'Import figure activity')).to_be_visible()
        if mobile:
            catalog(page)
        activate(page.locator('#studio-browse'))
        filters=page.locator('#studio-filter')
        filters.get_by_role('combobox',name='Subject').select_option(label='Biology')
        filters.get_by_label('Search topics and objectives').fill('Interactive 3D flower')
        activate(page.locator('#studio-results').get_by_text('Interactive 3D flower',exact=True).locator('..'))
        expect(prompt).to_have_value(original)
        title.fill('My specimen')
        card.get_by_label('Points',exact=True).fill('8')
        card.get_by_label('Set a different share').check()
        card.get_by_label('Anther shares').fill('3')
        card.get_by_label('Filament shares').fill('5')
        good=saved()
        assert good['partWeights']=={'anther':3,'filament':5}
        checked(True)
        activate(model.locator('summary'))
        activate(button(model,'Filament'))
        held()
        activate(button(model,'Filament'))
        expect(restore).to_be_hidden()
        expect(card.get_by_label('Filament shares')).to_have_value('5')
        activate(button(model,'Petal'))
        held()
        expect(card).to_contain_text('Petal 11.1%')
        card.get_by_label('Petal shares').fill('7')
        activate(button(model,'Filament'))
        held()
        wrong=saved()
        assert wrong['targets']==['anther','petal'] and wrong['partWeights']=={'anther':3,'petal':7}
        checked(False)
        activate(restore)
        expect(prompt).to_be_focused()
        expect(button(model,'Filament')).to_have_attribute('aria-pressed','true')
        expect(button(model,'Petal')).to_have_attribute('aria-pressed','false')
        assert saved()==good
        activate(page.locator('#studio-undo-draft'))
        held()
        assert saved()==wrong
        activate(page.locator('#studio-redo-draft'))
        assert saved()==good
        expect(restore).to_be_hidden()
        checked(True)
        assert published()==[1,.375,.625,0,0]

        # A reopened draft retains only the explicit saved weights. A
        # newly restored part gets 1, never the removed structure's 7.
        activate(page.locator('#studio-undo-draft'))
        assert saved()==wrong
        page.reload()
        held()
        activate(restore)
        assert saved()['partWeights']=={'anther':3,'filament':1}
        assert published()==[1,.75,.25,0,0]
        card.get_by_role('checkbox',name='Filament',exact=True).uncheck()
        card.get_by_role('checkbox',name='Petal',exact=True).check()
        held()
        activate(button(card,'Edit prompt'))
        expect(prompt).to_be_focused()
        title.fill('Interactive 3D flower')
        prompt.fill(custom)
        expect(restore).to_be_hidden()
        expect(trial).to_be_enabled()
        assert saved()['prompt']==custom
        checked(True)
        assert published()==[0,.3,0,0,1]
        prompt.fill(original.replace(' ','\u00a0\n'))
        held()
        card.get_by_label('Anther shares').fill('0')
        prompt.fill(custom)
        expect(trial).to_be_disabled()
        card.get_by_label('Anther shares').fill('3')
        expect(trial).to_be_enabled()
        assert not errors,errors
    finally:
        page.close()


def imported(browser,html):
    api=Session()
    page,errors=install(browser,320,html,api)
    try:
        activity=dict(format='figure-activity-7',type='flower3d',title='Edited file',points=1,
                      prompt='On the 3D flower, select the part that develops into the fruit and the part that develops into a seed.',
                      partial=False,targets=['sepal','petal'])
        page.locator('#studio-activity-file').set_input_files(
            dict(name='edited.activity.json',mimeType='application/json',buffer=json.dumps(activity).encode()))
        card=page.locator('#studio-draft-questions > fieldset').first
        expect(card).to_contain_text('Ovary and Ovule')
        expect(button(card,'Try as student')).to_be_disabled()
        button(card,'Restore starter answers').tap()
        expect(button(card,'Try as student')).to_be_enabled()
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        del activity['format']
        assert api.saved['document']['questions']==[dict(activity,targets=['ovary','ovule'])]
        assert not errors,errors
    finally:
        page.close()
    source=dict(type='plantcell',title='Cell',prompt='Select the two parts that make up a stamen.',
                targets=['nucleus','chloroplast'],points=2,partial=True,worksheetImport=True,approved=True)
    api=Session([source])
    page,errors=install(browser,320,html,api)
    try:
        card=page.locator('#studio-draft-questions > fieldset').first
        approval=card.get_by_label('I checked the source')
        expect(card).to_contain_text('different 3D model')
        expect(approval).to_be_disabled()
        expect(approval).not_to_be_checked()
        expect(button(card,'Restore starter answers')).to_be_hidden()
        card.get_by_label('Prompt',exact=True).fill('Select the two structures described in your notes.')
        expect(approval).to_be_enabled()
        expect(approval).not_to_be_checked()
        approval.check()
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert api.saved['document']['questions'][0]['approved'] is True
        assert not errors,errors
    finally:
        page.close()


if __name__=='__main__':
    with sync_playwright() as pw:
        name=os.getenv('BROWSER','chromium')
        browser=getattr(pw,name).launch()
        html=page_html()
        for width in (320,1180):
            exercise(browser,html,width)
            print(name,width,'specimen starter review, undo and native assignment scores passed')
        imported(browser,html)
        print(name,'wrong-model approval held and recovered')
        browser.close()
