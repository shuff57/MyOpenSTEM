"""Teacher location editor, student preview and restore with the real Studio page and a local API fixture."""
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright

from stemstudio_activity_browser import ROOT, page_html


def exercise(browser, width, html):
    page = browser.new_page(viewport={'width':width,'height':820}, has_touch=width < 500)
    page.set_default_timeout(5000)
    errors, saves, renders = [], [], []
    hidden_id='studio-'+'a'*64
    page.on('pageerror', lambda error: errors.append(str(error)))
    item = {'type':'number','number':'5','points':3,'prompt':'How many labels are there?',
            'diagram':{'id':'cell-diagram','alt':'Cells in a diagram'},'title':'Cell diagram'}

    def respond(route):
        url = urlsplit(route.request.url)
        if url.path == '/course/stemstudio.php':
            return route.fulfill(content_type='text/html', body=html.replace(b'data-engine="0"', b'data-engine="1"'))
        if url.path=='/assessment/qimages/'+hidden_id+'.png':
            return route.fulfill(path=ROOT/'img/studio/cell-diagram.png')
        if url.path == '/course/stemstudio-api.php':
            action = parse_qs(url.query)['action'][0]
            if action == 'load':
                return route.fulfill(json={'draft':{'document':saves[-1] if saves else {'title':'Biology','questions':[item]},
                                                    'revision':len(saves)}, 'worksheet':{'document':None,'revision':0},
                    'courseBooks':[], 'coursePdfs':[], 'settings':{'revision':0,'document':{'grading':False,
                    'rubricOverrides':{},'hints':'none','rubric':'','hintNotes':''}}})
            if action == 'autosave':
                payload = route.request.post_data_json
                assert payload['revision'] == len(saves)
                saves.append(payload['draft'])
                return route.fulfill(json={'revision':len(saves)})
            if action == 'renderFigure':
                renders.append(route.request.post_data_json)
                return route.fulfill(json={'id':hidden_id})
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
    dialog = page.locator('dialog.studio-target')
    def would_warn_on_leave():
        return page.evaluate("""() => !window.dispatchEvent(new Event('beforeunload',{cancelable:true}))""")

    def click(scope, name):
        b = scope.get_by_role('button',name=name,exact=True)
        if width < 500:
            b.tap()
        else:
            b.click()

    click(card.first,'Grade a location…')
    warning=page.get_by_role('dialog',name='Check answer labels')
    click(warning,'Cancel')
    assert not renders and not saves
    click(card.first,'Grade a location…')
    click(warning,'Hide answers on a copy' if width<500 else 'Use current labels')
    click(dialog,'Add location question')
    expect(dialog.get_by_text('Write a question first.')).to_be_visible()
    dialog.get_by_label('Question for students').fill('Point to a nucleus.')
    expect(dialog.get_by_label('Image description')).to_have_value('Cells in a diagram')
    assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    click(dialog,'Zoom in')
    click(dialog,'Fit image')
    move = dialog.get_by_label('Move target center')
    move.press('Shift+ArrowRight')
    move.press('ArrowUp')
    click(dialog,'Resize area')
    resize = dialog.get_by_label('Resize target area')
    resize.press('Shift+ArrowLeft')
    expect(dialog.get_by_label('Horizontal radius')).to_have_value('15')
    resize.press('Shift+ArrowRight')
    click(dialog,'Move center')
    click(dialog,'Add area')
    dialog.get_by_label('Credit (%)').fill('40')
    shape = dialog.get_by_role('combobox',name='Area shape')
    expect(shape).to_have_value('oval')
    before = [dialog.get_by_label(label).input_value() for label in ('Across (%)','Horizontal radius (%)')]
    shape.select_option('band')
    click(dialog,'Resize area')
    expect(dialog.get_by_label('Across (%)')).to_be_hidden()
    expect(dialog.get_by_label('Half-width (%)')).to_be_hidden()
    expect(dialog.get_by_label('Half-width (%)')).to_have_value('50')
    resize.press('ArrowRight')
    expect(dialog.get_by_label('Half-width (%)')).to_have_value('50')
    image = dialog.locator('img.target-image')
    def mark(y):
        rect = image.bounding_box()
        point = {'x':rect['width']*.2,'y':rect['height']*y/100}
        if width<500:
            image.tap(position=point)
        else:
            image.click(position=point)
    for y in [40,60]:
        mark(y)
        assert abs(int(dialog.get_by_label('Half-height (%)').input_value())-10)<=1
    dialog.get_by_text('Set height from two ticks',exact=True).click()
    apply_height=dialog.get_by_role('button',name='Apply height')
    expect(apply_height).to_be_disabled()
    dialog.get_by_label('First value').fill('0')
    dialog.get_by_label('Second value').fill('50')
    click(dialog,'Pick first tick')
    mark(90)
    click(dialog,'Pick second tick')
    mark(10)
    assert abs(float(dialog.get_by_label('First tick position (%)').input_value())-90)<1
    assert abs(float(dialog.get_by_label('Second tick position (%)').input_value())-10)<1
    dialog.get_by_label('First tick position (%)').fill('90')
    dialog.get_by_label('Second tick position (%)').fill('10')
    for label,value in [('First value','-20'),('Second value','20'),('Target reading','-10')]:
        signed=dialog.get_by_label(label,exact=True)
        signed.fill(value)
        assert signed.evaluate('input=>input.validity.valid')
    expect(dialog.get_by_text('Center at 70% down',exact=False)).to_be_visible()
    dialog.get_by_label('First value').fill('0')
    dialog.get_by_label('Second value').fill('50')
    dialog.get_by_label('Target reading').fill('51')
    expect(apply_height).to_be_disabled()
    dialog.get_by_label('Target reading').fill('35')
    expect(dialog.get_by_text('Center at 34% down',exact=False)).to_be_visible()
    expect(dialog.get_by_label('Down (%)',exact=True)).to_have_value('50')
    assert dialog.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    click(dialog,'Apply height')
    expect(dialog.get_by_label('Down (%)',exact=True)).to_have_value('34')
    dialog.get_by_label('Down (%)',exact=True).fill('50')
    dialog.get_by_label('Half-height (%)').fill('2')
    click(dialog,'Move center')
    move.press('ArrowLeft')
    expect(dialog.get_by_label('Across (%)')).to_have_value('50')
    click(dialog,'Try as student')
    click(dialog,'Level line')
    trial = dialog.locator('[id^=qntarget_trial_]')
    assert not trial.input_value()
    for x,y,credit in [(0,49,40),(100,52,40),(0,53,0)]:
        trial.fill(f'{x},{y}')
        click(dialog,'Check location')
        expect(dialog.get_by_text(f'Practice score · {credit}%')).to_be_visible()
    click(dialog,'Edit target areas')
    shape.select_option('oval')
    assert before == [dialog.get_by_label(label).input_value() for label in ('Across (%)','Horizontal radius (%)')]
    click(dialog,'Resize area')
    dialog.get_by_label('Vertical radius (%)').fill('10')
    shape.select_option('rectangle')
    expect(dialog.locator('.target-current')).to_have_css('border-radius','0px')
    expect(dialog.get_by_label('Horizontal radius')).to_have_count(0)
    expect(dialog.get_by_label('Vertical radius')).to_have_count(0)
    dialog.get_by_label('Half-width (%)').fill('27')
    dialog.get_by_label('Half-height (%)').fill('20')
    click(dialog,'Resize area')
    resize.press('Shift+ArrowRight')
    expect(dialog.get_by_label('Half-width (%)')).to_have_value('32')
    assert 'Half-width 32%, half-height 20%' in resize.get_attribute('aria-description')
    assert dialog.evaluate('e=>e.scrollWidth<=e.clientWidth+1')
    click(dialog,'Try as student')
    expect(shape).not_to_be_visible()
    expect(dialog.locator('.target-current')).not_to_be_visible()
    click(dialog,'Place at center')
    click(dialog,'Check location')
    expect(dialog.get_by_text('Practice score · 100%')).to_be_visible()
    expect(dialog.get_by_text('Practice score · 100%')).to_be_in_viewport()
    answer = dialog.locator('[id^=qntarget_trial_]')
    for coords, credit in [('25,50',40),('1,2',0),('55,49',100),('65,49',100),('65,59',40),
                           ('18,30',40),('82,70',40),('18,70',40),('82,30',40),
                           ('17.9,30',0),('82.1,70',0),('18,70.1',0),('82,29.9',0)]:
        answer.fill(coords)
        click(dialog,'Check location')
        expect(dialog.get_by_text(f'Practice score · {credit}%')).to_be_visible()
    click(dialog,'Edit target areas')
    click(dialog,'Add location question')
    expect(card).to_have_count(2)
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    original, target = saves[-1]['questions']
    assert original == item, original
    assert renders == ([{'id':'cell-diagram','params':{'show_answers':False}}] if width<500 else [])
    expected={**item['diagram'],'id':hidden_id,'source':'cell-diagram','params':{'show_answers':False}} if width<500 else item['diagram']
    assert target['type']=='figuretarget' and target['targetImage']==expected
    assert target['zones']==[dict(x=55,y=49,rx=10,ry=10,credit=100),
                             dict(x=50,y=50,rx=32,ry=20,credit=40,shape='rectangle')]
    page.reload()
    expect(card.last.get_by_role('button',name='Edit target drawing')).to_be_visible()
    click(card.last,'Edit target areas')
    expect(shape).to_have_value('oval')
    expect(dialog.locator('.target-current')).to_have_css('border-radius','50%')
    areas = dialog.get_by_role('combobox',name='Target area')
    across = dialog.get_by_label('Across (%)')
    # Typing through valid prefixes ("1", "10") must not replace the
    # original recovery value when the completed entry is invalid.
    across.focus()
    across.select_text()
    across.press_sequentially('101')
    click(dialog,'Next scoring area')
    expect(areas).to_have_value('0')
    expect(across).to_have_value('101')
    expect(across).to_have_attribute('aria-invalid','true')
    expect(across).to_be_focused()
    expect(dialog.get_by_role('alert')).to_contain_text('The previous value was 55%')
    assert would_warn_on_leave()
    areas.select_option('1')
    shape.select_option('rectangle')
    expect(shape).to_have_value('oval')
    expect(areas).to_have_value('0')
    for action in ('Previous scoring area','Add area','Remove area','Try as student','Apply target areas'):
        click(dialog,action)
        expect(dialog.locator('.target-zone')).to_have_count(2)
        expect(areas).to_have_value('0')
        expect(across).to_have_value('101')
        expect(across).to_be_focused()
    move.press('ArrowLeft')
    expect(across).to_have_value('101')
    dialog.locator('.target-image').click(position={'x':10,'y':10})
    expect(across).to_have_value('101')
    move.scroll_into_view_if_needed()
    box=move.bounding_box()
    x,y=box['x']+box['width']/2,box['y']+box['height']/2
    page.mouse.move(x,y)
    page.mouse.down()
    page.mouse.move(x-20,y+12,steps=3)
    page.mouse.up()
    expect(across).to_have_value('101')
    expect(dialog.get_by_label('Down (%)',exact=True)).to_have_value('49')
    page.keyboard.press('Escape')
    expect(dialog.get_by_text('Unsaved changes',exact=False)).to_be_visible()
    expect(across).to_have_value('101')
    click(dialog,'Restore previous value')
    expect(across).to_have_value('55')
    assert not would_warn_on_leave()
    click(dialog,'Next scoring area')
    credit = dialog.get_by_label('Credit (%)')
    credit.fill('')
    half = dialog.get_by_label('Half-width (%)')
    half.fill('4.5')
    click(dialog,'Resize area')
    resize.press('ArrowRight')
    expect(half).to_have_value('4.5')
    expect(credit).to_have_value('')
    half.fill('32')
    click(dialog,'Restore previous value')
    expect(credit).to_have_value('40')
    assert not would_warn_on_leave()
    click(dialog,'Try as student')
    answer.fill('20,30')
    assert not would_warn_on_leave()
    page.keyboard.press('Escape')
    expect(dialog).to_have_count(0)
    click(card.last,'Edit target areas')
    prompt = dialog.get_by_label('Question for students')
    prompt.fill('Find a different cell.')
    assert would_warn_on_leave()
    page.keyboard.press('Escape')
    expect(dialog.get_by_text('Unsaved changes',exact=False)).to_be_visible()
    expect(prompt).to_have_value('Find a different cell.')
    click(dialog,'Cancel')
    expect(dialog).to_have_count(0)
    assert not would_warn_on_leave()
    click(card.last,'Edit target areas')
    expect(prompt).to_have_value('Point to a nucleus.')
    click(dialog,'Remove area')
    assert would_warn_on_leave()
    expect(shape).to_have_value('rectangle')
    expect(dialog.get_by_label('Half-width (%)')).to_have_value('32')
    click(dialog,'Apply target areas')
    expect(dialog.get_by_text('Give at least one area 100% credit.')).to_be_visible()
    click(dialog,'Cancel')
    click(card.last,'Edit target areas')
    expect(dialog.locator('.target-zone')).to_have_count(2)
    dialog.get_by_role('combobox',name='Target area').select_option('1')
    expect(shape).to_have_value('rectangle')
    shape.select_option('oval')
    expect(dialog.get_by_label('Horizontal radius')).to_have_value('32')
    expect(dialog.get_by_label('Vertical radius')).to_have_value('20')
    click(dialog,'Try as student')
    answer.fill('18,30')
    click(dialog,'Check location')
    expect(dialog.get_by_text('Practice score · 0%')).to_be_visible()
    click(dialog,'Apply target areas')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert saves[-1]['questions'][1]['zones'][1] == dict(x=50,y=50,rx=32,ry=20,credit=40)
    click(card.last,'Edit target areas')
    dialog.get_by_role('combobox',name='Target area').select_option('1')
    click(dialog,'Remove area')
    click(dialog,'Apply target areas')
    expect(page.locator('#studio-sync')).to_have_text('Saved')
    assert len(saves[-1]['questions'][1]['zones'])==1
    assert not errors, errors
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+1')
    page.close()
    print(width,'target editing, scoring preview, autosave and restore passed')


if __name__=='__main__':
    with sync_playwright() as p:
        browser=getattr(p,os.environ.get('BROWSER','chromium')).launch()
        html=page_html()
        for width in [320,1180]:
            exercise(browser,width,html)
        browser.close()
