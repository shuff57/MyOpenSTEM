"""Import a verSHion v8 draw question through Studio. All grading uses local PHP.

Set ANGLE_ACTIVITY to the weighted supplementary-angles sample exported by
verSHion to read that exact file. The default fixture has the same settings.
"""
import json
import os
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_activity_browser import ROOT, page_html
from stemstudio_graph_question import engine


SAMPLE = {'format':'figure-activity-8','title':'Supplementary angles','type':'figureangle',
          'points':1,'prompt':'Draw an angle supplementary to 125°.',
          'angle':{'mode':'draw','start':30,'side':'left','scale':'single','step':5,'readout':True},
          'target':55,'tolerance':5,'near':{'tolerance':10,'percent':40}}


def exercise(browser, width, html):
    mobile = width == 320
    activity = Path(os.environ['ANGLE_ACTIVITY']).read_bytes() if 'ANGLE_ACTIVITY' in os.environ else json.dumps(SAMPLE).encode()
    item = json.loads(activity)
    assert item.pop('format') == SAMPLE['format'] and item['angle'] == SAMPLE['angle']
    assert item['near'] == SAMPLE['near'] and item['target'] == 55 and item['tolerance'] == 5
    errors, saves, checks, trials, requests = [], [], [], [], []
    page=browser.new_page(viewport={'width':width,'height':860}, has_touch=mobile, service_workers='block')
    page.set_default_timeout(6000)
    page.on('pageerror',lambda err: errors.append(str(err)))

    def render(question, preview=False):
        check=engine(item=question,preview=preview)
        if 'html' in check:
            assert check['seeds']==[7,99,4242] and check['scoredParts']==1
            for private in ('PRIVATE', 'target', 'tolerance', 'percent', 'sourceWarning', 'worksheetImport'):
                assert private not in check['html']
        return check

    def serve(route):
        request=route.request
        url=urlsplit(request.url)
        if url.hostname!='studio.test':
            errors.append(url.hostname)
            return route.abort()
        if url.path=='/course/stemstudio.php':
            return route.fulfill(content_type='text/html',body=html)
        if url.path=='/course/stemstudio-api.php':
            action=parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            requests.append(action)
            if action=='load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else None,'revision':len(saves)},
                    'worksheet':{'document':None,'revision':0},'courseBooks':[],'coursePdfs':[],
                    'settings':{'revision':0,'document':{'grading':False,'rubricOverrides':{},
                        'hints':'none','rubric':'','hintNotes':''}}})
            data=request.post_data_json
            if action=='previewItem':
                return route.fulfill(json={'check':render(data['item'],True)})
            if action=='trialItem':
                trials.append(data)
                return route.fulfill(json=engine(**data))
            if action in ('autosave','saveDraft'):
                assert data['revision']==len(saves)
                saves.append(data['draft'])
                if action=='autosave':
                    return route.fulfill(json={'revision':len(saves)})
            if action in ('check','saveDraft'):
                questions=data['draft']['questions']
                checks.append([{**render(q),'index':i} for i,q in enumerate(questions)])
                result={'checks':checks[-1]}
                if action=='saveDraft':
                    result['saved']={'document':saves[-1],'revision':len(saves)}
                return route.fulfill(json=result)
            errors.append(action)
            return route.abort()
        asset=(ROOT/url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file() and asset.suffix in ('.js','.css','.png','.json'):
            return route.fulfill(path=asset)
        if url.path=='/favicon.ico':
            return route.fulfill(status=204)
        errors.append(url.path)
        return route.abort()

    def click(target):
        target.tap() if mobile else target.click()

    def action(scope,name):
        click(scope.get_by_role('button',name=name,exact=True))

    def upload(file):
        with page.expect_file_chooser() as chooser:
            # Repeated rapid taps at one location may trigger browser zoom.
            page.get_by_role('button',name='Import figure activity',exact=True).press('Enter')
        chooser.value.set_files({'name':'protractor-angle.activity.json','mimeType':'application/json',
                                 'buffer':file})

    cards=page.locator('#studio-draft-questions > fieldset')
    card=cards.first
    editor=card.locator('.studio-angle-editor')
    sync=page.locator('#studio-sync')
    message=page.locator('#studio-message')
    live=page.locator('#studio-live')
    preview=page.locator('#studio-preview')
    checked=preview.locator('article').first
    check=page.locator('#studio-check')
    publish=page.locator('#studio-publish')
    undo=page.locator('#studio-undo-draft')
    redo=page.locator('#studio-redo-draft')
    exported=editor.get_by_label('Correct angle in degrees',exact=True)
    practice=editor.get_by_label('Trial answer in degrees',exact=True)
    review=card.get_by_label('I checked the source',exact=False)
    def saved():
        expect(sync).to_have_text('Saved')
        assert not errors,errors
        return saves[-1]['questions'][0]

    def fits():
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert editor.evaluate('el=>el.scrollWidth<=el.clientWidth+1')

    page.route('**/*',serve)
    page.goto('https://studio.test/course/stemstudio.php')
    upload(json.dumps({**SAMPLE,'approved':True,'worksheetImport':True}).encode())
    expect(message).to_contain_text('Check the starting angle')
    upload(b'{')
    expect(message).to_contain_text('JSON file')
    upload(json.dumps({**SAMPLE,'target':57}).encode())
    expect(message).to_contain_text('Check the starting angle')
    expect(cards).to_have_count(0)
    assert not saves
    upload(activity)
    expect(exported).to_have_value('55')
    expect(editor.get_by_label('Starting angle in degrees')).to_have_value('30')
    expect(editor.get_by_label('Near credit percent')).to_have_value('40')
    expect(editor.get_by_label('Show angle reading')).to_be_checked()
    expect(review).to_have_count(0)
    assert saved()==item
    fits()
    page.reload()
    expect(exported).to_have_value('55')
    click(check)
    expect(publish).to_be_enabled()
    expect(checked).to_contain_text('1 auto-scored parts checked')
    expect(undo).to_be_disabled()

    # Teacher, live and checked previews can all be active on the same page.
    for panel in (live,checked):
        expect(panel.locator('.fangle-instrument')).to_have_count(1)
        expect(panel.locator('[name=qn0]')).to_have_count(0)
        expect(panel.locator('[data-trial-field=qn0]')).to_have_value('')
        expect(panel).not_to_contain_text('55°')
        expect(panel).not_to_contain_text('40%')
    live_box=live.locator('[data-trial-field=qn0]')
    checked_box=checked.locator('[data-trial-field=qn0]')
    action(live,'Move ray up by 5°')
    expect(live_box).to_have_value('35')
    expect(checked_box).to_have_value('')
    expect(practice).to_have_value('')
    practice.fill('65°')
    expect(editor.locator('.ae-score')).to_contain_text('40% credit')
    expect(exported).to_have_value('55')
    for text,expected in [('65°','0.4 of 1 point (40%)'),('50','1 of 1 point (100%)'),('54','0 of 1 point (0%)')]:
        checked_box.fill(text)
        action(checked,'Check trial score')
        expect(checked.locator('.studio-trial')).to_contain_text(expected)
        assert trials[-1]['responses']=={'qn0':text}
        assert trials[-1]['item']==item
        expect(live_box).to_have_value('35')
        expect(practice).to_have_value('65°')
    action(checked,'Reset response')
    expect(checked_box).to_have_value('')
    expect(undo).to_be_disabled()
    expect(publish).to_be_enabled()
    assert saved()==item

    # Never submit the last good settings while an impossible key remains visible.
    before=list(requests)
    exported.fill('56')
    expect(sync).to_contain_text('Unsaved protractor setting')
    expect(live).to_contain_text('Correct the highlighted protractor setting')
    assert page.evaluate("!window.dispatchEvent(new Event('beforeunload',{cancelable:true}))")
    for target in (check,page.locator('#studio-save-draft'),publish):
        click(target)
        expect(exported).to_be_focused()
        expect(message).to_contain_text('Correct the highlighted protractor setting')
    assert requests==before and saves[-1]['questions'][0]['target']==55
    action(editor,'Restore saved settings')
    expect(exported).to_have_value('55')
    expect(publish).to_be_enabled()
    expect(practice).to_have_value('65°')
    editor.get_by_label('Near credit percent').fill('70')
    expect(editor.locator('.ae-score')).to_contain_text('70% credit')
    expect(publish).to_be_disabled()
    expect(preview).to_be_empty()
    card.get_by_label('Points',exact=True).fill('4')
    click(page.locator('#studio-save-draft'))
    expect(message).to_have_text('Checked draft saved.')
    edited={**item,'points':4,'near':{'tolerance':10,'percent':70}}
    assert saved()==edited
    checked_box.fill('45')
    action(checked,'Check trial score')
    expect(checked.locator('.studio-trial')).to_contain_text('2.8 of 4 points (70%)')
    page.reload()
    expect(editor.get_by_label('Near credit percent')).to_have_value('70')
    expect(card.get_by_label('Points',exact=True)).to_have_value('4')

    # Pending input belongs to the original object even when two otherwise
    # identical cards are reordered. Reconnect prompt and points controls.
    action(card,'Duplicate')
    expect(cards).to_have_count(2)
    exported.fill('52')
    action(card,'Move down')
    expect(sync).to_contain_text('Unsaved protractor setting in question 2')
    expect(cards.last.get_by_label('Correct angle in degrees')).to_have_value('52')
    expect(exported).to_have_value('55')
    action(cards.last,'Move up')
    expect(sync).to_contain_text('Unsaved protractor setting in question 1')
    expect(exported).to_have_value('52')
    exported.fill('55')
    assert saved()==edited
    expect(sync).to_have_text('Saved')

    # Load the same activity as an independently reviewed worksheet question.
    # An imported activity file itself can never set approval or review metadata.
    source={**edited,'worksheetImport':True,'approved':True,'sourcePage':2,'sourceLabel':'PRIVATE sheet',
            'sourceWarning':'PRIVATE check against the printed exercise.'}
    saves.append({'title':'Worksheet','questions':[source]})
    page.reload()
    expect(review).to_be_checked()
    expect(practice).to_have_value('')
    click(check)
    expect(publish).to_be_enabled()
    action(editor,'Show correct angle')
    expect(practice).to_have_value('55')
    expect(review).to_be_checked()
    practice.fill('35°')
    expect(review).to_be_checked()
    expect(publish).to_be_enabled()
    action(editor,'Use trial as starting angle')
    expect(review).not_to_be_checked()
    expect(publish).to_be_disabled()
    click(undo)
    expect(review).to_be_checked()
    expect(editor.get_by_label('Starting angle in degrees')).to_have_value('30')
    click(redo)
    expect(review).not_to_be_checked()
    expect(editor.get_by_label('Starting angle in degrees')).to_have_value('35')
    click(check)
    expect(checked.locator('.studio-error')).to_contain_text('approve')
    expect(publish).to_be_disabled()
    review.check()
    editor.get_by_label('Give partial credit for close answers').uncheck()
    expect(review).not_to_be_checked()
    review.check()
    practice.fill('60')
    action(editor,'Use trial as correct angle')
    expect(review).not_to_be_checked()
    expect(card.get_by_label('Prompt',exact=True)).to_have_value(source['prompt'])
    review.check()
    click(check)
    expect(publish).to_be_enabled()
    final=saved()
    assert final['target']==60 and final['angle']['start']==35 and 'near' not in final
    assert final['approved'] and final['sourceWarning']==source['sourceWarning']
    assert final['sourceLabel']==source['sourceLabel'] and final['sourcePage']==2
    checked_box.fill('50')
    action(checked,'Check trial score')
    expect(checked.locator('.studio-trial')).to_contain_text('0 of 4 points (0%)')
    expect(review).to_be_checked()
    fits()
    assert not errors,errors
    page.close()
    print(width,'px v8 draw import, native previews, pending edits, approval loss and Undo passed')


if __name__=='__main__':
    html=page_html()
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for screen in (320,1180):
            exercise(browser,screen,html)
        browser.close()
