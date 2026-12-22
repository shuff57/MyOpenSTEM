"""Exercise real label fields, assessment autosaves and grading without a student record."""
import base64
import json
import os

from playwright.sync_api import expect, sync_playwright
from figure_autosave import bind
from stemstudio_label_handoff import ROOT, engine

PHOTO='data:image/png;base64,'+base64.b64encode((ROOT/'img/studio/cell-diagram.png').read_bytes()).decode()
SCRIPT=ROOT/'javascript/stemstudio-labels.js'
LABELS=['Wall','Nucleus','Membrane','Chloroplast']


def question(count=13, mixed=False, unpinned=False):
    parts=[]
    for i in range(count):
        part=dict(type='string',prompt='Point '+str(i+1)+' ___',points=1,blankanswer=LABELS[i%4])
        if not unpinned and (not mixed or i==0):
            part['pin']={'x':8+21*(i%5),'y':12+35*(i//5)}
        parts.append(part)
    if mixed:
        parts.append(dict(type='number',prompt='How many?',number='14',points=1))
    return dict(type='multipart',prompt='Label the cell.',points=len(parts),parts=parts,
                diagram=dict(id='cell-diagram',alt='A plant cell',labels=','.join(LABELS),
                             allowPartialPins=mixed and not unpinned))


def rendered(item):
    return engine(item)['html'].replace('/img/studio/cell-diagram.png',PHOTO)


def start(browser,width,item):
    page=browser.new_page(viewport={'width':width,'height':820},has_touch=True,service_workers='block')
    page.context.set_offline(True)
    page.set_default_timeout(4500)
    errors=[]
    page.on('pageerror',lambda e: errors.append(str(e)))
    # Give Tab a destination after the final input, as in an assessment.
    # Otherwise headless Firefox can leave that input focused without change.
    page.set_content('<!doctype html><meta charset="utf-8"><form onsubmit="return false">'+rendered(item)+
                     '</form><button type="button">Next question</button>')
    page.add_script_tag(path=str(SCRIPT))
    page.add_script_tag(path=str(SCRIPT))
    assert page.evaluate('FigureLabels.ready')
    expect(page.locator('.studio-label-actions')).to_have_count(1)
    bind(page)
    return page,errors


def button(scope,label):
    return scope.get_by_role('button',name=label,exact=True)


def saved(page,expected=None):
    expected=expected or {}
    result=page.evaluate('flush()')
    assert not result['dirty'] and result['calls']==len(expected),result
    data=result['data']
    posted=json.loads(data['autosave-tosaveqn'])
    assert sorted(posted.get('0',[]))==sorted(expected) and set(posted)<={'0'},posted
    assert {k:v for k,v in data.items() if k.startswith('qn')}=={'qn'+str(1000+i):v for i,v in expected.items()},data


def grade(page,item,right):
    responses=page.locator('form').evaluate('f=>Object.fromEntries(new FormData(f))')
    result=engine(item,responses=responses)
    assert list(map(float,result['raw']))==[int(i in right) for i in range(len(item['parts']))],result


def drag_label(page,chip,field):
    # drag_to can scroll a tall diagram between mousedown and the first
    # movement. Chromium then starts dragging the image under the pointer.
    # Cross the drag threshold on the visible chip before revealing the field.
    page.evaluate("""()=>{
        window.labelGesture={};
        for (const kind of ['dragstart','drop']) document.addEventListener(kind,event=>{
            if (event.isTrusted) labelGesture[kind]=event.target;
        },{capture:true,once:true});
    }""")

    def center(control):
        control.scroll_into_view_if_needed()
        box=control.bounding_box()
        return box['x']+box['width']/2,box['y']+box['height']/2

    x,y=center(chip)
    page.mouse.move(x,y)
    page.mouse.down()
    try:
        page.mouse.move(x,y+12,steps=3)
        assert chip.evaluate('el=>labelGesture.dragstart===el'), 'Drag did not start on the label'
        x,y=center(field)
        page.mouse.move(x,y)
        page.mouse.move(x+1,y)  # Some engines need a second move for dragover.
    finally:
        page.mouse.up()
    assert field.evaluate('el=>labelGesture.drop===el'), 'Drop did not reach the intended input'


def dense(browser,width):
    item=question()
    page,errors=start(browser,width,item)
    first=page.locator('#qn1000')
    last=page.locator('#qn1012')
    markers=page.locator('.studio-pin-number')
    marker=markers.last
    wall=button(page,'Wall')
    status=page.locator('.studio-label-status')
    undo=button(page,'Undo label')
    redo=button(page,'Redo label')
    all_labels=button(page,'Clear labels')
    expect(markers).to_have_count(13)
    expect(undo).to_be_disabled()
    expect(redo).to_be_disabled()
    expect(all_labels).to_be_disabled()
    saved(page)
    wall.tap()
    expect(wall).to_have_attribute('aria-pressed','true')
    marker.evaluate("el=>el.scrollIntoView({block:'center'})")
    initial=page.evaluate('window.scrollY')
    marker.tap()
    expect(marker).to_be_focused()
    expect(last).to_have_value('Wall')
    expect(status).to_contain_text('Placed Wall in answer 13')
    page.evaluate('new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))')
    assert abs(page.evaluate('window.scrollY')-initial)<4,(initial,page.evaluate('window.scrollY'))
    saved(page,{12:'Wall'})
    # Repeating the same placement should leave the meaningful undo intact.
    wall.press('Enter')
    marker.press('Enter')
    expect(marker).to_be_focused()
    saved(page)
    marker.press('Control+z')
    expect(last).to_have_value('')
    expect(marker).to_have_attribute('aria-description','No answer yet')
    saved(page,{12:''})
    marker.press('Control+Shift+z')
    expect(last).to_have_value('Wall')
    saved(page,{12:'Wall'})
    marker.press('Delete')
    expect(last).to_have_value('')
    saved(page,{12:''})
    undo.tap()
    expect(last).to_have_value('Wall')
    saved(page,{12:'Wall'})
    # Without a selected chip the numbered shortcut still opens the native field.
    marker.press('Enter')
    expect(last).to_be_focused()
    last.fill('My own words')
    last.press('Tab')
    saved(page,{12:'My own words'})
    expect(undo).to_be_disabled()
    wall.press('Space')
    marker.press('Space')
    expect(last).to_have_value('Wall')
    saved(page,{12:'Wall'})
    undo.press('Enter')
    expect(last).to_have_value('My own words')
    saved(page,{12:'My own words'})
    redo.press('Enter')
    saved(page,{12:'Wall'})
    wall.press('Enter')
    markers.first.press('Enter')
    saved(page,{0:'Wall'})
    grade(page,item,{0,12})
    all_labels.tap()
    saved(page,{0:'',12:''})
    grade(page,item,set())
    undo.tap()
    saved(page,{0:'Wall',12:'Wall'})
    grade(page,item,{0,12})
    redo.tap()
    saved(page,{0:'',12:''})
    last.fill('Manual')
    last.press('Tab')
    saved(page,{12:'Manual'})
    undo.press('Enter')
    saved(page,{0:'Wall'})
    expect(last).to_have_value('Manual')
    all_labels.tap()
    saved(page,{0:''})
    expect(last).to_have_value('Manual')
    undo.tap()
    saved(page,{0:'Wall'})
    # A readonly part cannot be changed by undo, reset, drag or selection.
    first.evaluate('input=>input.readOnly=true')
    expect(markers.first).to_be_disabled()
    expect(all_labels).to_be_disabled()
    wall.press('Enter')
    first.click()
    expect(first).to_have_value('Wall')
    wall.press('Escape')
    first.evaluate('input=>input.readOnly=false')
    expect(markers.first).to_be_enabled()
    expect(all_labels).to_be_enabled()
    page.locator('.question').evaluate("el=>el.setAttribute('data-readonly-question','')")
    expect(wall).to_be_disabled()
    expect(marker).to_be_disabled()
    expect(button(page,'Jump to answer fields')).to_be_disabled()
    expect(page.locator('.studio-label-actions')).to_be_hidden()
    expect(wall).to_have_attribute('draggable','false')
    saved(page)
    page.locator('.question').evaluate("el=>el.removeAttribute('data-readonly-question')")
    expect(wall).to_be_enabled()
    expect(marker).to_be_enabled()
    expect(wall).to_have_attribute('draggable','true')
    all_labels.tap()
    saved(page,{0:''})
    page.evaluate('document.querySelector("form").reset()')
    expect(undo).to_be_disabled()
    expect(last).to_have_value('')
    expect(marker).to_have_attribute('aria-description','No answer yet')
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1')
    assert not errors,errors
    page.close()
    print(width,'px marker focus, keyboard, manual edits, clear, undo, locks, native autosave and scores passed')


def unplaced(browser,width,unpin):
    item=question(count=2,mixed=True,unpinned=unpin)
    page,errors=start(browser,width,item)
    scope=page.locator('.studio-label-scope')
    expect(scope).to_have_count(1)
    expect(scope.locator('.studio-answer-pin')).to_have_count(0 if unpin else 1)
    expect(scope.locator('.studio-label-other')).to_have_count(2 if unpin else 1)
    first,second,number=[page.locator('#qn'+str(1000+i)) for i in range(3)]
    wall=button(page,'Wall')
    nucleus=button(page,'Nucleus')
    wall.tap()
    first.tap()
    expect(first).to_have_value('Wall')
    saved(page,{0:'Wall'})
    nucleus.press('Enter')
    second.press('Enter')
    expect(second).to_have_value('Nucleus')
    saved(page,{1:'Nucleus'})
    second.press('Control+z')
    expect(second).to_have_value('')
    saved(page,{1:''})
    second.press('Control+y')
    expect(second).to_have_value('Nucleus')
    saved(page,{1:'Nucleus'})
    grade(page,item,{0,1})
    number.fill('14')
    number.press('Tab')
    expect(number).not_to_be_focused()
    saved(page,{2:'14'})
    wall.tap()
    number.tap()
    expect(number).to_have_value('14')
    wall.press('Escape')
    saved(page)
    grade(page,item,{0,1,2})
    button(page,'Clear labels').tap()
    saved(page,{0:'',1:''})
    expect(number).to_have_value('14')
    grade(page,item,{2})
    button(page,'Undo label').tap()
    saved(page,{0:'Wall',1:'Nucleus'})
    second.focus()
    button(page,'Clear answer 2').press('Enter')
    saved(page,{1:''})
    drag_label(page,nucleus,second)
    expect(second).to_have_value('Nucleus')
    saved(page,{1:'Nucleus'})
    drag_label(page,wall,number)
    expect(number).to_have_value('14')
    saved(page)
    grade(page,item,{0,1,2})
    # A new render must have a separate selection and history, even if all
    # labels, IDs and native part names match an earlier question.
    wall.press('Enter')
    page.locator('form').evaluate('(form,html)=>form.innerHTML=html',rendered(item))
    expect(button(page,'Undo label')).to_be_disabled()
    expect(wall).to_have_attribute('aria-pressed','false')
    second.tap()
    expect(second).to_have_value('')
    # Adjacent previews use duplicate qn0 names. Bind by actual ownership.
    page.evaluate("""html=>{
        const next=document.createElement('section');
        next.innerHTML=html;
        next.querySelectorAll('input').forEach(el=>el.removeAttribute('id'));
        document.body.append(next);
    }""",rendered(item))
    other=page.locator('section')
    old=page.locator('form')
    button(old,'Nucleus').press('Enter')
    other.locator('.studio-label-other input').last.tap()
    expect(other.locator('.studio-label-other input').last).to_have_value('')
    expect(old.locator('.studio-label-other input').last).to_have_value('')
    button(other,'Wall').press('Enter')
    other.locator('.studio-label-other input').last.press('Enter')
    expect(other.locator('.studio-label-other input').last).to_have_value('Wall')
    expect(old.locator('.studio-label-other input').last).to_have_value('')
    expect(button(old,'Undo label')).to_be_disabled()
    expect(button(other,'Undo label')).to_be_enabled()
    assert not errors,errors
    page.close()
    print(width,'px', 'unpinned' if unpin else 'mixed','bank, keyboard, taps, drag, re-render and question isolation passed')


def book(browser):
    """The public book inserts its choices, awaits decoding, then adds native text fields."""
    page=browser.new_page(viewport={'width':320,'height':780},has_touch=True)
    page.context.set_offline(True)
    page.set_default_timeout(4000)
    page.set_content('<!doctype html><main></main>')
    page.add_script_tag(path=str(SCRIPT))
    page.evaluate("""(html)=>{
        const temp=document.createElement('template');
        temp.innerHTML=html;
        window.wrap=temp.content.querySelector('.studio-diagram');
        window.frame=wrap.querySelector('.studio-answer-layout').nextElementSibling;
        window.pins=Array.from(wrap.querySelectorAll('.studio-answer-pin'));
        for (const pin of pins) {
            pin.remove();
            const box=pin.querySelector('input');
            box.removeAttribute('name');
            box.removeAttribute('id');
        }
        document.querySelector('main').append(wrap);
    }""",rendered(question()))
    wall=button(page,'Wall')
    expect(wall).to_be_disabled()
    page.evaluate("async()=>{await frame.querySelector('img').decode();frame.append(...pins)}")
    expect(wall).to_be_enabled()
    expect(page.locator('.studio-label-actions')).to_have_count(1)
    wall.tap()
    page.locator('.studio-pin-number').last.tap()
    expect(page.locator('input').last).to_have_value('Wall')
    button(page,'Clear labels').tap()
    expect(button(page,'Undo label')).to_be_enabled()
    page.evaluate("wrap.dispatchEvent(new Event('studio-label-reset',{bubbles:true}))")
    expect(button(page,'Undo label')).to_be_disabled()
    expect(button(page,'Redo label')).to_be_disabled()
    expect(page.locator('.studio-label-status')).to_contain_text('0 of 13 filled')
    page.close()
    print('Deferred book fields, unnamed inputs, duplicate loading and reset passed')


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        book(browser)
        for screen in (320,1060):
            dense(browser,screen)
            for unpin in (False,True):
                unplaced(browser,screen,unpin)
        browser.close()
