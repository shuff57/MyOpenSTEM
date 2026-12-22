"""Offline Studio starter import, repair, deliberate custom tasks and native release.

Set MOLECULE_STARTERS and XENON_ACTIVITY to compare against the book registry
and its actual exported activity. PHP_BIN selects the PHP CLI with SQLite.
"""
import base64
from copy import deepcopy
from io import BytesIO
import json
import os
from pathlib import Path
import re

from PIL import Image
from playwright.sync_api import expect, sync_playwright

from stemstudio_molecule_host import Session, button, install, page_html
from stemstudio_molecule_browser import ROOT, native
from test_stemstudio_molecule_paper import handout


REGISTRY = ROOT/'assessment/libs/figuremolecule-starters.json'
STARTERS = json.loads(REGISTRY.read_bytes())
XE = next(row for row in STARTERS if row['molecule']=='XeF4')
FILE = dict(XE, format='figure-activity-12', type='figuremolecule', points=1,
            partial=True, showLonePairs=False, criteria=[dict(row, weight=w)
            for row, w in zip(XE['criteria'], (3,2,2,3), strict=True)])
if os.environ.get('MOLECULE_STARTERS'):
    assert REGISTRY.read_bytes()==Path(os.environ['MOLECULE_STARTERS']).read_bytes()
if os.environ.get('XENON_ACTIVITY'):
    DATA = Path(os.environ['XENON_ACTIVITY']).read_bytes()
    assert json.loads(DATA)==FILE
else:
    DATA = json.dumps(FILE).encode()
ORIGINAL = {k:v for k,v in FILE.items() if k!='format'}
STALE = 'starter instructions ask for a different molecule'


def upload(page, data):
    with page.expect_file_chooser() as chooser:
        button(page,'Import figure activity').press('Enter')
    chooser.value.set_files(dict(name='test.activity.json', mimeType='application/json', buffer=data))


def proof(item):
    assert item['criteria']==[dict(check='shape',weight=7),dict(check='geometry',weight=2),
                              dict(check='lone',weight=2),dict(check='pair',weight=3,target=90)]
    assert item['molecule']=='SF6' and 'SF₆' in item['prompt'] and '90°' in item['prompt']
    assert 'xenon' not in json.dumps(item).lower()
    assert item['title']=='Molecular geometry'
    assert native('score',item,['7,5,0,1,2,-','7,5,0,1,3,-'])==[11/14,1]
    payload = native('item',item)
    init = re.search(r'window\.FigureMolecule\.start\((\{.*\})\);\}\);$',payload['js'][0]).group(1)
    public=json.loads(init)
    assert set(public)=={'qn','id','model','target','checks'} and public['target']==90
    assert public['model']['name']=='SF6' and set(public['model'])=={'name','open','atoms','lone'}
    assert public['checks']==[c['check'] for c in item['criteria']]
    assert 'SF₆' in payload['html'] and '90°' in payload['html']
    paper = handout([dict(item,title='PRIVATE_TEACHER_NAME')])
    html = paper['questions'][0]['html']
    assert 'forming 90°' in html and 'SF₆' in html
    # Text-only entry lists all the possible shape/geometry choices without
    # selecting the correct ones. Neither the player setup nor print needs them.
    assert 'Octahedral' not in init and 'Octahedral' not in html
    assert '6 Trigonal bipyramidal, 7 Octahedral, 8 Square planar' in payload['html']
    for private in ('PRIVATE_TEACHER_NAME','weight','tolerance','criteria','shares','lonePairs'):
        assert private not in init and private not in payload['html'] and private not in html
    assert len(paper['figures'])==1
    asset=next(iter(paper['figures'].values()))
    image=Image.open(BytesIO(base64.b64decode(asset['data'],validate=True)))
    assert not image.info.get('comment') and not image.info.get('Description')


def exercise(browser, html, width):
    api=Session()
    page, errors=install(browser,width,html,api)
    card=page.locator('#studio-draft-questions > fieldset').first
    panel=card.locator('[data-molecule-directions]')
    trial=button(card,'Try as student')
    apply=button(panel,'Use matching instructions')
    check=button(page,'Check and preview')
    prompt=card.get_by_label('Prompt',exact=True)
    title=card.get_by_label('Title',exact=True)
    undo=page.locator('#studio-undo-draft')
    redo=page.locator('#studio-redo-draft')
    select=lambda name:card.get_by_role('combobox', name=name,exact=True)
    target=select('Requested angle')
    model=select('Molecule')

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors, errors
        return deepcopy(api.saved['document']['questions'][0])

    def checked(enabled):
        check.click()
        if enabled:
            expect(page.locator('#studio-publish')).to_be_enabled()
        else:
            expect(page.locator('#studio-preview')).to_contain_text(STALE)
            expect(page.locator('#studio-publish')).to_be_disabled()
        assert not errors,errors

    def held():
        expect(panel).to_contain_text('starter prompt no longer matches')
        expect(trial).to_be_disabled()
        expect(apply).to_be_visible()
        assert panel.evaluate('n=>n.scrollWidth<=n.clientWidth+1 && document.documentElement.scrollWidth<=innerWidth+1')

    try:
        upload(page,DATA)
        expect(target).to_have_value('180')
        expect(trial).to_be_enabled()
        assert saved()==ORIGINAL
        assert native('score',ORIGINAL,['8,5,2,1,2,-','8,5,2,1,3,-'])==[1,.7]
        select('Molecular shape weight').select_option('7')
        card.get_by_role('radio',name='All or nothing').check()
        card.get_by_label('Show lone pairs').check()
        expect(panel).to_be_hidden()
        checked(True)
        card.get_by_role('radio',name='Partial credit').check()
        card.get_by_label('Show lone pairs').uncheck()
        target.select_option('90')
        held()
        old=saved()
        assert old['prompt']==ORIGINAL['prompt'] and old['criteria'][-1]['target']==90
        checked(False)
        page.reload()
        held()
        expect(prompt).to_have_value(ORIGINAL['prompt'])
        model.select_option('SF6')
        held()
        expect(panel).to_contain_text('SF₆')
        expect(panel).to_contain_text('90°')
        button(panel,'Edit title').click()
        expect(title).to_be_focused()
        updated=saved()
        assert updated['title']==ORIGINAL['title'] and updated['molecule']=='SF6'
        checked(False)
        if width==320:
            apply.tap()
        else:
            apply.press('Enter')
        expect(prompt).to_be_focused()
        expect(panel).to_be_hidden()
        expect(trial).to_be_enabled()
        corrected=saved()
        proof(corrected)
        undo.click()
        held()
        assert saved()==updated
        redo.click()
        expect(panel).to_be_hidden()
        assert saved()==corrected
        checked(True)
        page.reload()
        expect(trial).to_be_enabled()
        expect(panel).to_be_hidden()
        expect(target).to_have_value('90')
        # Teacher wording is never interpreted as a key. Editing a weight
        # does not change it. A different task prompts an optional review.
        title.fill('My comparison lab')
        custom='Compare the selected model to xenon tetrafluoride. Follow the instructions on the model.'
        prompt.fill(custom)
        select('Molecular shape weight').select_option('6')
        expect(panel).to_be_hidden()
        target.select_option('180')
        expect(panel).to_contain_text('custom prompt')
        expect(trial).to_be_enabled()
        assert saved()['prompt']==custom
        checked(True)
        button(panel,'Edit prompt').click()
        expect(prompt).to_be_focused()
        # The original textbook prompt still belongs to XeF4 regardless
        # of a new title. A teacher-supplied title must survive a repair.
        prompt.fill(ORIGINAL['prompt'].replace(' ','  '))
        held()
        checked(False)
        apply.click()
        expect(title).to_have_value('My comparison lab')
        assert saved()['criteria'][0]['weight']==6 and '180°' in saved()['prompt']
        # A changed set of requested responses needs new instructions too.
        model.select_option('XeF4')
        prompt.fill(ORIGINAL['prompt'])
        expect(panel).to_be_hidden()
        card.get_by_label('Molecular shape',exact=True).uncheck()
        held()
        checked(False)
        card.get_by_label('Molecular shape',exact=True).check()
        expect(panel).to_be_hidden()
        checked(True)
        model.select_option('NH3')
        dialog=card.get_by_role('dialog')
        button(dialog,'Cancel').click()
        expect(model).to_have_value('XeF4')
        expect(panel).to_be_hidden()
        model.select_option('NH3')
        button(dialog,'Enter a bond angle').click()
        held()
        apply.click()
        final=saved()
        assert 'NH₃' in final['prompt'] and 'enter their bond angle' in final['prompt']
        assert '180°' not in final['prompt'] and final['title']=='My comparison lab'
        checked(True)
    finally:
        page.close()
    print(width,'px imported changes, private scores, print, custom instructions and undo passed')


def last_answer(browser,html):
    # Rejecting removal of the final field refreshes controls without a
    # new draft. It must not lift an existing hold or replace a teacher key.
    api=Session([dict(ORIGINAL,criteria=[dict(check='shape',weight=1)])])
    page,errors=install(browser,320,html,api)
    try:
        card=page.locator('#studio-draft-questions > fieldset').first
        expect(card.locator('[data-molecule-directions]')).to_contain_text('starter prompt no longer matches')
        control=card.get_by_label('Molecular shape',exact=True)
        trial=button(card,'Try as student')
        expect(trial).to_be_disabled()
        control.click()
        expect(control).to_be_checked()
        expect(card).to_contain_text('Keep at least one answer selected.')
        expect(trial).to_be_disabled()
        button(card,'Use matching instructions').press('Enter')
        expect(trial).to_be_enabled()
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        result=api.saved['document']['questions'][0]
        assert result['criteria']==[dict(check='shape',weight=1)] and 'angle' not in result['prompt']
        assert not errors,errors
    finally:
        page.close()


def interrupted(browser,html):
    # Simulate an edited activity plus a failed, oversized or malformed
    # catalog. The draft must remain editable and native checks must hold.
    api=Session()
    page,errors=install(browser,320,html,api)
    first=deepcopy(FILE)
    first['criteria'][-1]['target']=90
    bad=[(200,'<!DOCTYPE html>Login'),(503,'Unavailable'),(200,'[]'),(200,'['+' '*65536+']'),
         (200,json.dumps([dict(XE,criteria=[dict(check='pair',target=70)])])),(200,json.dumps([XE,XE]))]
    def route(r):
        if not bad: return r.fallback()
        status,body=bad.pop(0)
        r.fulfill(status=status,body=body)
    page.route('**/figuremolecule-starters.json*',route)
    try:
        upload(page,json.dumps(first).encode())
        panel=page.locator('[data-molecule-directions]')
        retry=button(panel,'Retry instruction check')
        expect(retry).to_be_visible()
        expect(button(page,'Try as student')).to_be_disabled()
        button(page,'Check and preview').click()
        expect(page.locator('#studio-preview')).to_contain_text(STALE)
        while bad:
            with page.expect_response('**/figuremolecule-starters.json*'):
                retry.click()
            expect(retry).to_be_enabled()
        retry.click()
        expect(panel).to_contain_text('starter prompt no longer matches')
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert api.saved['document']['questions'][0]['prompt']==XE['prompt']
        assert not errors, errors
    finally:
        page.close()
    print('Damaged and oversized registries, retry and edited file checks passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        html=page_html()
        for width in (320,1180):
            exercise(browser,html,width)
        interrupted(browser,html)
        last_answer(browser,html)
        browser.close()
