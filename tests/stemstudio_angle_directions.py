"""Teacher-selected directions for synthetic PDF and image imports, with no remote requests."""
import base64
import os
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import expect, sync_playwright
from stemstudio_graph_question import engine
from stemstudio_plot_copy import load_questions


def pictures(page):
    return page.evaluate("""()=>{
        const c=document.createElement('canvas');
        c.width=380;c.height=730;
        const g=c.getContext('2d');
        g.fillStyle='white';g.fillRect(0,0,c.width,c.height);
        g.fillStyle='#143347'; g.font='18px sans-serif';
        g.fillText('The outer angle is a right angle.',20,27);
        g.fillText('The angles form a straight line.',20,400);
        const all=[];
        for(const [i,value] of [18,48,70,34].entries()) {
            const d=document.createElement('canvas');
            d.width=330;d.height=150;
            const ctx=d.getContext('2d');
            ctx.fillStyle='white';ctx.fillRect(0,0,d.width,d.height);
            ctx.strokeStyle=ctx.fillStyle='#143347';ctx.font='15px sans-serif';ctx.lineWidth=2;
            const x=i<2?65:160;
            for(const a of [0,value,i<2?90:180]) {
                ctx.beginPath();ctx.moveTo(x,136);
                ctx.lineTo(x+120*Math.cos(a*Math.PI/180),136-120*Math.sin(a*Math.PI/180));
                ctx.stroke();
            }
            ctx.fillText(value+'°',x+74,123);
            ctx.fillText('y°',x+(i<2?17:-54),53);
            all.push(d.toDataURL().split(',')[1]);
            g.drawImage(d,20,36+165*i+(i>=2?60:0));
        }
        return [c.toDataURL().split(',')[1],...all];
    }""")


def exercise(browser, width):
    mobile = width == 320
    assets = {}
    page, saves, errors = load_questions(browser, width, [], assets=assets)
    full, *pictures_by_row = pictures(page)
    number = 1 if mobile else 2
    rows = []
    for i, value in enumerate([72, 42, 110, 146]):
        image = 'studio-' + str(i+1).zfill(64)
        if i < 3:
            assets['/assessment/qimages/'+image+'.png'] = base64.b64decode(pictures_by_row[i])
        rows.append(dict(title='Task '+str(i+1), sourceLabel='Same worksheet', sourcePage=number,
                         type='essay', worksheetImport=True, points=i+2, approved=False,
                         prompt='Find y.', referenceKey=f'y = {value}°',
                         diagram={'id':image,'alt':'Printed exercise '+str(i+1)},
                         verified=False, answerVerified=True, answerSeal='old', answerCheck='blind',
                         sourceWarning='Compare the heading.', sourceCheck={'version':1}))
    rows[0]['responseLayout']={'owner':0,'fields':[{'kind':'value','box':[]}],'figureBox':[50,45,930,252]}
    rows[0]['diagram']['kind']='static-image'
    rows[1]['prompt']='Right angles and angles on straight lines\nFind y.'
    bad = False
    requests = []

    def respond(route):
        url = urlsplit(route.request.url)
        action = parse_qs(url.query)['action'][0]
        if action == 'acceptance': return route.fulfill(json={'fields': [], 'notes': []})
        if action == 'convertWorksheet':
            return route.fulfill(json={'draft':{'title':'Angles','sourceLabel':'Same worksheet','questions':rows},
                                       'usage':{'calls':0,'total':0,'latest':0}})
        if action == 'importCost':
            return route.fulfill(json={'usage':{'calls':0,'total':0,'latest':0}})
        if action == 'cropPreview':
            assert not mobile
            requests.append(action)
            return route.fulfill(json={'pages':1 if bad else number,'png':full})
        return route.fallback()

    # WebKit also routes local object URLs through the fixture's request filter.
    page.route('blob:https://studio.test/**', lambda route: route.continue_())
    page.route('**/course/stemstudio-api.php*', respond)
    upload = {'name':'same.png','mimeType':'image/png','buffer':base64.b64decode(full)} if mobile else {
        'name':'same.pdf','mimeType':'application/pdf','buffer':b'%PDF-1.4\n% synthetic test document\n%%EOF'}
    cards = page.locator('#studio-draft-questions > fieldset')
    sync = page.locator('#studio-sync')

    def button(scope, name):
        return scope.get_by_role('button', name=name, exact=True)

    def activate(control):
        control.tap() if mobile else control.press('Enter')

    def saved():
        expect(sync).to_have_text('Saved')
        assert not errors, errors
        return saves[-1]

    def add(count):
        page.locator('#studio-upload').click()
        form = page.locator('#studio-worksheet-source')
        form.locator('input[type=file]').set_input_files(upload)
        submit = form.locator('button[type=submit]')
        # The isolated page disables live model actions. Only the mock above serves the request.
        submit.evaluate('b=>b.disabled=false')
        submit.click()
        expect(cards).to_have_count(4*count)
        page.locator('#studio-close-compare').click()
        assert saved() == rows*count

    launch = button(page,'Review angle directions')
    modal = page.get_by_role('dialog',name='Review angle directions')
    picker = modal.get_by_role('combobox',name='Original worksheet page',exact=True)
    direction = modal.get_by_role('combobox',name='Printed direction',exact=True)
    checked = modal.get_by_label('I checked the heading')
    cancel = button(modal,'Cancel').first
    action = lambda: modal.locator('button.studio-primary')
    choice = lambda n: modal.get_by_role('checkbox',name='Question '+str(n),exact=True)
    expect(launch).to_have_count(0)
    add(1)
    expect(launch).to_be_visible()
    if not mobile:
        bad=True
        activate(launch)
        expect(modal).to_contain_text('Could not display the original page')
        expect(direction).to_be_disabled()
        expect(action()).to_be_disabled()
        activate(cancel)
        bad=False
    activate(launch)
    expect(direction).to_be_enabled()
    expect(direction).to_have_value('')
    expect(choice(1)).not_to_be_checked()
    expect(choice(1)).to_be_disabled()
    direction.select_option('right')
    expect(choice(1)).to_be_enabled()
    expect(choice(3)).to_be_disabled()
    expect(choice(4)).to_be_disabled()
    expect(modal).to_contain_text('Drawing unavailable')
    expect(modal).to_contain_text('less than 90°')
    choice(1).check()
    expect(action()).to_be_disabled()
    checked.check()
    expect(action()).to_be_enabled()
    choice(2).check()
    expect(checked).not_to_be_checked()
    # A teacher-authored condition is a deliberate decision. A change of
    # source clears both the direction and the previous selection.
    own = modal.get_by_label('Supply my own condition')
    own.check()
    mine = modal.get_by_role('combobox',name='My condition',exact=True)
    expect(mine).to_have_value('')
    expect(choice(1)).not_to_be_checked()
    mine.select_option('right')
    choice(2).check()
    expect(modal).to_contain_text('This replaces a topic heading.')
    expect(modal).to_contain_text('The outer angle is a right angle. Find y.')
    modal.get_by_label('I checked my condition').check()
    own.uncheck()
    expect(direction).to_have_value('')
    expect(choice(2)).not_to_be_checked()
    expect(checked).not_to_be_checked()
    direction.select_option('straight')
    expect(choice(1)).not_to_be_checked()
    expect(choice(3)).to_be_enabled()
    expect(checked).to_be_disabled()
    expect(action()).to_be_disabled()
    assert modal.evaluate('el=>el.scrollWidth<=el.clientWidth+1')
    page.keyboard.press('Escape')
    expect(modal).to_contain_text('Unsaved changes')
    # A previously decoded page or crop must still be displayed at confirmation.
    choice(3).check()
    checked.check()
    modal.locator('img').nth(0 if mobile else 3).evaluate('img=>img.remove()')
    activate(action())
    expect(modal).to_contain_text('worksheet image changed')
    expect(action()).to_be_disabled()
    activate(cancel)
    assert saved()==rows
    add(2)
    activate(launch)
    expect(picker).to_be_visible()
    expect(direction).to_be_disabled()
    picker.select_option('0')
    expect(direction).to_be_enabled()
    expect(choice(1)).to_be_visible()
    picker.select_option('1')
    expect(direction).to_be_enabled()
    expect(choice(1)).to_have_count(0)
    own.check()
    mine.select_option('right')
    expect(picker).to_be_disabled()
    choice(5).check()
    choice(6).press('Space')
    expect(action()).to_have_text('Add direction to 2 questions')
    expect(action()).to_be_disabled()
    modal.get_by_label('I checked my condition').check()
    activate(action())
    expect(modal).to_have_count(0)
    result=saved()
    assert result[:4]==rows and result[6:]==rows[2:]
    for i in [4,5]:
        q=result[i]
        assert q['prompt']=='The outer angle is a right angle. Find y.'
        assert not q['approved'] and not q['verified'] and not q['answerVerified']
        assert not {'answerCheck','answerSeal','sourceCheck','verification'}.intersection(q)
        for key in ['points','referenceKey','sourcePage','sourceLabel','title','diagram','type','sourceWarning']:
            assert q[key]==rows[i-4][key]
    expect(button(page,'Review numeric grading (8)')).to_be_visible()
    activate(page.locator('#studio-undo-draft'))
    assert saved()==rows*2
    activate(page.locator('#studio-redo-draft'))
    assert saved()==result
    # A later manual correction cannot be overwritten by an open review.
    activate(launch)
    picker.select_option('0')
    expect(direction).to_be_enabled()
    direction.select_option('right')
    choice(1).check()
    choice(2).check()
    checked.check()
    cards.first.locator('[data-review-field="prompt"]').evaluate("""input=>{
        input.value='Find y. Explain your reasoning.';
        input.dispatchEvent(new Event('input',{bubbles:true}));
    }""")
    activate(action())
    expect(modal).to_contain_text('draft changed')
    activate(cancel)
    edited=saved()
    assert edited[0]['prompt']=='Find y. Explain your reasoning.' and edited[1:]==result[1:]
    # The restored heading participates in both the per-card and queue checks.
    one=cards.nth(4)
    activate(button(one,'Grade angle as a number'))
    editor=page.get_by_role('dialog',name='Grade angle as a number')
    expect(editor.get_by_label('Student prompt')).to_have_value(result[4]['prompt'])
    expect(editor.get_by_label('Angle information in the source')).to_be_hidden()
    activate(button(editor,'Use numeric grading'))
    graded=saved()[4]
    assert graded['type']=='number' and graded['number']=='72' and not graded['approved']
    assert graded['points']==2 and graded['diagram']==rows[0]['diagram']
    assert graded['responseLayout']==rows[0]['responseLayout']
    # Use a locally resolvable placeholder for the in-memory grading service.
    native=dict(graded,diagram={'id':'cell-diagram','alt':'Printed exercise'})
    assert 'error' in engine(item=native)
    assert 'right angle' in engine(item=dict(native,approved=True))['html']
    for answer,credit in [('72',1),('73',0)]:
        assert engine(item=native,responses={'qn0':answer})['parts']==[{'credit':credit,'points':2}]
    one.get_by_label('Correct number').fill('90')
    expect(one.get_by_label('I checked the source')).to_be_disabled()
    one.get_by_label('Correct number').fill('72')
    expect(one.get_by_label('I checked the source')).to_be_enabled()
    assert len(requests)==(0 if mobile else 5) and not errors, (requests,errors)
    page.close()
    print(width,'px angle directions, page evidence, cancelled and incompatible rows, duplicate uploads, Undo and native grading passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width in (320,1180):
            exercise(browser,width)
        browser.close()
