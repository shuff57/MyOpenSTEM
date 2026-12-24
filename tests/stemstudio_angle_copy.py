"""A teacher reuses a diagram without copying private context, the key or its approval."""
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_graph_question import engine

PROMPT='Measure angle BAC to the nearest whole degree.'
ALT='A triangle has vertices A (1, 1), B (9, 2) and C (3, 8).'


def exercise(browser,width):
    html=page_html()
    phone=width<500
    page=browser.new_page(viewport={'width':width,'height':900},has_touch=phone,service_workers='block')
    page.set_default_timeout(6000)
    saves,errors,trials=[],[],[]
    originals=[dict(type='number',title='Reading the graph',worksheetImport=True,approved=True,
                    sourcePage=3,sourceLabel='PRIVATE page reference',
                    prompt='Find the x-coordinate of A.',number='1',points=2,referenceKey='PRIVATE answer',
                    diagram={'id':'triangle-centres','alt':'Private teacher note. The coordinate is 1.'}),
               dict(type='essay',title='Use relationships',prompt='Not drawn to scale. Find angle A.',
                    points=3,diagram={'id':'triangle-centres','alt':'Triangle ABC.'})]
    doc={'title':'Angles','questions':originals}
    page.on('pageerror',lambda err:errors.append(str(err)))

    def render(item,index,preview=False):
        if item['type']!='figureangle':
            return {'index':index,'points':2,'seeds':[7],'html':'Original'}
        output=engine(item=item,preview=preview)
        output['index']=index
        if 'html' in output:
            for private in ('teacher note','PRIVATE','tolerance','"target"','"near"','marked as','sourceWarning'):
                assert private not in output['html']
        return output

    def serve(route):
        req=route.request
        url=urlsplit(req.url)
        assert url.hostname=='studio.test'
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else doc,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[],'coursePdfs':[],
                    'settings':{'document':{'grading':False,'rubricOverrides':{},'hints':'none','rubric':'','hintNotes':''},'revision':0}})
            data=req.post_data_json
            if action=='autosave':
                assert data['revision']==len(saves)
                assert data['draft']['questions'][:2]==originals
                saves.append(data['draft'])
                return route.fulfill(json={'revision':len(saves)})
            if action=='previewItem':
                return route.fulfill(json={'check':render(data['item'],0,True)})
            if action=='check':
                return route.fulfill(json={'checks':[render(q,i) for i,q in enumerate(data['draft']['questions'])]})
            if action=='trialItem':
                trials.append(data)
                return route.fulfill(json=engine(**data))
            errors.append(action)
            return route.abort()
        asset=(ROOT/url.path.lstrip('/')).resolve()
        return route.fulfill(path=asset) if asset.is_relative_to(ROOT) and asset.is_file() else route.abort()

    def choose(control):
        control.tap() if phone else control.click()

    def action(scope,name):
        return scope.get_by_role('button',name=name,exact=True)

    def saved():
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert not errors,errors
        return saves[-1]['questions']

    def fits(control):
        assert control.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')

    page.route('**/*',serve)
    page.goto('https://studio.test/course/stemstudio.php')
    cards=page.locator('#studio-draft-questions > fieldset')
    expect(cards).to_have_count(2)
    def launch():
        choose(action(cards.first,'Measure an angle…'))
        choose(action(page.get_by_role('dialog',name='Check answer labels'),'Use current labels'))
    dialog=page.get_by_role('dialog',name='Measure an angle',exact=True)
    choose(action(cards.last,'Measure an angle…'))
    expect(dialog).to_be_hidden()
    expect(page.locator('#studio-message')).to_contain_text('not to scale')
    prompt=dialog.get_by_label('New student prompt')
    alt=dialog.get_by_label('Student image description')
    target=dialog.get_by_label('Correct angle in degrees')
    tolerance=dialog.get_by_label('Full-credit tolerance in degrees')
    check=dialog.get_by_label('I checked that the angle')
    submit=action(dialog,'Add measurement question')
    launch()
    expect(dialog).to_be_visible()
    expect(dialog.locator('.fangle-ray')).to_be_visible()
    expect(target).to_have_value('')
    expect(alt).to_have_value('')
    expect(prompt).to_have_value('')
    expect(check).to_be_disabled()
    expect(submit).to_be_disabled()
    fits(dialog)
    choose(action(dialog,'Cancel'))
    assert not saves
    launch()
    ray=dialog.locator('.fangle-ray')
    expect(ray).to_be_visible()
    ray.press('Shift+ArrowRight')
    choose(action(dialog,'Use measurement'))
    expect(target).to_have_value('5')
    target.fill('67')
    prompt.fill(PROMPT)
    alt.fill('Sketch not to scale')
    expect(check).to_be_disabled()
    alt.fill(ALT)
    tolerance.fill('113')
    expect(check).to_be_disabled()
    tolerance.fill('2')
    expect(dialog).to_contain_text('65° to 69°')
    choose(check)
    target.fill('68')
    expect(check).not_to_be_checked()
    expect(submit).to_be_disabled()
    target.fill('67')
    choose(check)
    fits(dialog)
    choose(submit)
    expect(cards).to_have_count(3)
    first=saved()[-1]
    assert first['targetImage']==dict(id='triangle-centres',alt=ALT)
    assert first['angle']==dict(mode='measure',start=0,side='right',scale='single',readout=False,step=1)
    assert first['target']==67 and first['tolerance']==2 and first['points']==1 and first['approved'] is False
    assert first['prompt']==PROMPT and first['worksheetImport'] is True
    assert first['sourcePage']==3 and first['sourceLabel']==originals[0]['sourceLabel']
    expect(page.locator('.worksheet-review-list > details > summary').last).to_contain_text('Page 3 · Needs review')
    assert not set(first).intersection(['sourceCheck','answerVerified','referenceKey','number','diagram','answerSeal'])
    assert engine(item=first).get('error') and engine(item=first,preview=True)['scoredParts']==1
    launch()
    expect(dialog.locator('.fangle-ray')).to_be_visible()
    prompt.fill(PROMPT)
    alt.fill(ALT)
    target.fill('67')
    choose(check)
    choose(submit)
    expect(dialog).to_contain_text('already in the draft')
    choose(action(dialog,'Cancel'))
    choose(page.locator('#studio-undo-draft'))
    expect(cards).to_have_count(2)
    assert saved()==originals
    choose(page.locator('#studio-redo-draft'))
    expect(cards).to_have_count(3)
    assert saved()[-1]==first
    page.reload()
    expect(cards).to_have_count(3)
    card=cards.last
    expect(card.locator('.studio-angle-editor .fangle-ray')).to_be_visible()
    fits(card)
    approval=card.get_by_label('I checked the source')
    choose(approval)
    assert saved()[-1]['approved']
    # Trialing a response cannot change the key, alter the original or revoke approval.
    card.get_by_label('Trial answer in degrees').fill('67')
    expect(approval).to_be_checked()
    card.get_by_label('Points',exact=True).fill('6')
    expect(approval).not_to_be_checked()
    choose(card.get_by_label('Give partial credit for close answers'))
    card.get_by_label('Near-credit tolerance').fill('5')
    card.get_by_label('Near credit percent').fill('50')
    choose(approval)
    modified=saved()[-1]
    assert modified['near']==dict(tolerance=5,percent=50)
    assert modified['approved'] and int(modified['points'])==6
    choose(page.locator('#studio-check'))
    expect(page.locator('#studio-publish')).to_be_enabled()
    preview=page.locator('#studio-preview article').last
    expect(preview.locator('.fangle-ray')).to_be_visible()
    expect(preview.locator('.fangle-board img')).to_have_attribute('alt',ALT)
    expect(preview.locator('.fangle-transfer')).to_have_count(0)
    answer=preview.locator('[data-trial-field=qn0]')
    for text,score in [('67°',6),('65',6),('69',6),('70',3),('72°',3),('73',0)]:
        answer.fill(text)
        preview.locator('.fangle-ray').press('ArrowUp')
        expect(answer).to_have_value(text)
        choose(action(preview,'Check trial score'))
        expect(preview.locator('.studio-trial')).to_contain_text(f'{score} of 6 points')
        assert trials[-1]['responses']=={'qn0':text}
    assert saved()[-1]==modified
    card.get_by_label('Student image description').fill('Changed description.')
    expect(approval).not_to_be_checked()
    assert saved()[-1]['approved'] is False
    page.close()
    print(width,'px angle copy, scale guard, student preview, native score, review and undo passed')


if __name__=='__main__':
    with sync_playwright() as api:
        browser=getattr(api,os.environ.get('BROWSER','chromium')).launch()
        for w in (320,1180):
            exercise(browser,w)
        browser.close()
