"""Teacher choice, review and restore with the real Studio page and a local API fixture."""
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html


def exercise(browser, width, html, written=False, table=False):
    page = browser.new_page(viewport={'width':width,'height':820}, has_touch=width < 500)
    page.set_default_timeout(5000)
    errors, saves = [], []
    page.on('pageerror', lambda error: errors.append(str(error)))
    points = [1,2,3,4]
    item = {'type':'multipart', 'points':10, 'worksheetImport':True, 'approved':True,
            'sourceWarning':'The current point weights count every part.',
            'prompt':'Choose a minimum of 2 of the 4 parts to complete for credit.',
            'parts':[{'type':'number', 'points':n, 'prompt':'Find quantity '+str(n), 'number':str(n)}
                     for n in points]}

    if written:
        item.update(prompt='Give an example for each category.', sourceWarning='Check the printed labels.', points=1,
            parts=[{'type':'essay','prompt':f'{label}. Category {i+1}','referenceKey':f'Sample {i+1}',
                    'points':.15 if i<2 else .14} for i,label in enumerate('acdefgh')])

    if table:
        item={'type':'table','points':8,'worksheetImport':True,'approved':True,'answerCheck':'blind',
              'answerSeal':'old','sourceWarning':'Check each row.','prompt':'Convert to cm.',
              'table':{'exact':True,'rows':[['Given','Answer'],['10 mm',{'answer':'1 cm'}],['2 m',{'answer':'200 cm'}]]}}

    def respond(route):
        url = urlsplit(route.request.url)
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html)
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
            if action == 'load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else {'title':'Chemistry','questions':[item]},
                                                    'revision':len(saves)}, 'worksheet':{'document':None,'revision':0},
                    'courseBooks':[], 'coursePdfs':[], 'settings':{'revision':0,'document':{'grading':False,
                    'rubricOverrides':{},'hints':'none','rubric':'','hintNotes':''}}})
            if action == 'autosave':
                payload = route.request.post_data_json
                assert payload['revision'] == len(saves)
                saves.append(payload['draft'])
                return route.fulfill(json={'revision':len(saves)})
            if action == 'previewItem':
                return route.fulfill(json={'check':{'points':10, 'seeds':[1], 'html':'Question preview'}})
            errors.append(action)
            return route.abort()
        asset = (ROOT / url.path.lstrip('/')).resolve()
        if asset.is_relative_to(ROOT) and asset.is_file():
            return route.fulfill(path=asset)
        return route.abort()

    page.route('**/*',respond)
    page.goto('https://studio.test/course/stemstudio.php')
    card = page.locator('#studio-draft-questions > fieldset')
    rule = card.get_by_role('combobox', name='Full credit for')
    approval = card.get_by_label('I checked the source')
    weights = card.locator('fieldset').get_by_label('Points',exact=True)
    section = card.locator('.studio-best-of')
    if table:
        review=card.get_by_role('button',name='Review answers')
        share=card.get_by_label('Shares for this answer',exact=True)
        review.click()
        expect(approval).to_be_checked()
        expect(share).to_have_value('1')
        share.select_option('3')
        expect(approval).not_to_be_checked()
        expect(card).to_contain_text('3 of 4 shares')
        expect(card).to_contain_text('75% of this question')
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        saved=saves[-1]['questions'][0]
        assert saved['approved'] is False and 'answerSeal' not in saved and 'answerCheck' not in saved
        assert saved['points']==8 and saved['table']['exact'] is True
        assert saved['table']['rows'][1][1]=={'answer':'1 cm','weight':3}
        assert saved['table']['rows'][2][1]=={'answer':'200 cm'}
        page.reload()
        review.click()
        expect(share).to_have_value('3')
        card.get_by_role('button',name='Next answer',exact=True).click()
        expect(share).to_have_value('1')
        expect(card).to_contain_text('25% of this question')
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1') and not errors
        page.close()
        return
    if written:
        overview=card.locator('.studio-part-overview')
        expect(overview).to_contain_text('1 of 1 points assigned.')
        expect(rule).to_have_count(0)
        jump=overview.get_by_role('button',name='H ·')
        jump.click()
        expect(card.locator('fieldset').last.get_by_label('Prompt',exact=True)).to_be_focused()
        expect(approval).to_be_checked()
        weights.first.fill('0.30')
        expect(approval).not_to_be_checked()
        expect(overview).to_contain_text('1.15 of 1')
        split=overview.get_by_role('button',name='Split points evenly')
        page.once('dialog',lambda d:d.dismiss())
        split.click()
        expect(weights.first).to_have_value('0.30')
        page.once('dialog',lambda d:d.accept())
        split.click()
        expect(overview).to_contain_text('1 of 1 points assigned.')
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert saves[-1]['questions'][0]['parts']==item['parts']
        page.reload()
        expect(weights).to_have_count(7)
        add=card.get_by_role('button',name='Add part',exact=True)
        parts=card.locator('fieldset')
        last_type=parts.last.get_by_role('combobox',name='Type',exact=True)
        add.click()
        expect(weights).to_have_count(8)
        expect(last_type).to_have_value('essay')
        last_type.select_option('number')
        expect(add).to_be_disabled()
        last_type.select_option('essay')
        expect(add).to_be_enabled()
        for count in range(9,13):
            add.click()
            expect(weights).to_have_count(count)
            expect(last_type).to_have_value('essay')
            expect(last_type.locator('option[value=number]')).to_have_count(0)
            prompt=parts.last.get_by_label('Prompt',exact=True)
            expect(prompt).to_be_focused()
            prompt.fill(f'Example {count}')
        expect(add).to_be_disabled()
        last_type.select_option('string')
        expect(add).to_be_disabled()
        parts.last.get_by_role('button',name='Remove part').click()
        last_type.select_option('string')
        add.click()
        expect(last_type).to_have_value('string')
        expect(parts.last.get_by_label('Correct text',exact=True)).to_have_value('')
        expect(add).to_be_disabled()
        expect(page.locator('#studio-sync')).to_have_text('Saved')
        assert saves[-1]['questions'][0]['parts'][-1]=={'type':'string','prompt':'___','blankanswer':'','points':1}
        page.reload()
        expect(weights).to_have_count(12)
        expect(add).to_be_disabled()
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
        assert not errors,errors
        page.close()
        return
    expect(rule).to_have_value('all')
    expect(approval).to_be_checked()
    expect(weights).to_have_count(4)
    rule.focus()
    rule.press('ArrowDown')
    expect(rule).to_be_focused()
    expect(rule).to_have_value('any1')
    rule.press('ArrowDown')
    expect(rule).to_have_value('any2')
    expect(approval).not_to_be_checked()
    expect(weights).to_have_count(0)
    expect(section).to_contain_text('1/2 of the total')
    expect(card).not_to_contain_text('The current point weights count every part.')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    saved = saves[-1]['questions'][0]
    assert saved['bestOf'] == 2 and saved['approved'] is False
    assert [p['points'] for p in saved['parts']] == points
    page.reload()
    expect(rule).to_have_value('any2')
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
    approval.check()
    rule.select_option('all')
    expect(approval).not_to_be_checked()
    expect(weights).to_have_count(4)
    assert weights.evaluate_all('(els)=>els.map(el=>Number(el.value))') == points
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert 'bestOf' not in saves[-1]['questions'][0]
    card.locator('fieldset summary').first.click()
    units = card.get_by_label('Required units').first
    units.fill('kg')
    # Inspect each option directly. A label-based lookup can resolve to
    # the still-enabled select, which must allow returning to All parts.
    choice=rule.locator('option[value=any2]')
    expect(rule).to_be_enabled()
    expect(choice).to_have_js_property('disabled',True)
    expect(section).to_contain_text('clear required units')
    units.fill('')
    expect(choice).to_have_js_property('disabled',False)
    expect(section).not_to_contain_text('clear required units')
    rule.select_option('any3')
    expect(card.get_by_role('button', name='Remove part').first).to_be_disabled()
    rule.select_option('any2')
    card.get_by_role('button', name='Remove part').first.click()
    expect(section).to_contain_text('Any 2 of 3')
    expect(card.get_by_role('button', name='Remove part').first).to_be_disabled()
    add=card.get_by_role('button',name='Add part',exact=True)
    for _ in range(3):
        add.click()
    expect(section).to_contain_text('Any 2 of 6')
    expect(add).to_be_disabled()
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    html = page_html()
    with sync_playwright() as playwright:
        browser = getattr(playwright, os.environ.get('BROWSER', 'chromium')).launch()
        for width in (320,360,1180):
            exercise(browser, width, html)
            exercise(browser, width, html, written=True)
            exercise(browser, width, html, table=True)
            print(width,'px teacher-selected optional scoring and autosave passed')
        browser.close()
