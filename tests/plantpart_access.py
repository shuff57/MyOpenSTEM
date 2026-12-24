"""Offline keyboard-only selection, native autosaves, score and privacy for specimens."""
import os

from playwright.sync_api import expect, sync_playwright
from plantpart_browser import flush, mount, native


def exercise(page, flower):
    count=10 if flower else 7
    first,last=('filament','stalk') if flower else ('nucleus','wall')
    index=4 if flower else 3
    item=dict(type='flower3d' if flower else 'plantcell', title='Structures',
              prompt='Choose both structures.', targets=[first,last],
              partWeights={first:3,last:1}, partial=True, points=4)
    history=[]
    mount(page,native(item,history))
    model=page.locator('.fl-plant')
    switch=model.locator('.fl-plant-switch')
    parts=model.locator('.fl-plant-parts button')
    canvas=model.locator('canvas')
    answer=page.locator('#qn0')
    info=model.locator('.fl-plant-info')
    expect(parts).to_have_count(count)
    labels=parts.evaluate_all("buttons=>buttons.map(b=>b.getAttribute('aria-label'))")
    forbidden=('filament','stalk','anther','ovary','ovule') if flower else ('nucleus','vacuole','membrane','chloroplast')

    def unchanged(value):
        expect(answer).to_have_value(value)
        assert page.evaluate('events.length===0')
        flush(page)

    def score(value,credit):
        expect(answer).to_have_value(value)
        assert page.evaluate('events.splice(0)')==[['input',value],['change',value]]
        history.append(flush(page,0))
        saved=native(item,history)
        assert saved['value']==value and saved['credit']==credit,(value,saved['credit'])
        return saved

    def text():
        switch.press('Enter')
        expect(canvas).to_be_hidden()
        expect(switch).to_have_accessible_name('Show 3D model')
        page.keyboard.press('Tab')
        expect(parts.first).to_be_focused()
        assert not any(term in model.aria_snapshot().lower() for term in forbidden)
        assert not any(term in model.inner_text().lower() for term in forbidden)

    text()
    # Match from the public descriptions and keyboard state, without coordinates.
    for i,name in enumerate(labels):
        part=parts.nth(i)
        number,clue=name.split(', ',1)
        assert number=='Part '+str(i+1) and clue
        expect(part).to_be_focused()
        expect(part).to_have_accessible_name(name)
        expect(part.locator('.fl-plant-clue')).to_have_text(clue)
        expect(part).to_have_attribute('aria-pressed','false')
        assert part.evaluate("""b=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(()=>{
            const r=b.getBoundingClientRect();
            done(b.matches(':focus-visible') && r.top>=-1 && r.bottom<=innerHeight+1 &&
                 b.clientWidth>=44 && b.clientHeight>=44 && b.scrollWidth<=b.clientWidth+1 &&
                 document.documentElement.scrollWidth<=innerWidth && !document.getAnimations().length);
        })))"""),(i,name)
        if i+1==index:
            page.keyboard.press('Space')
            score(str(index),.75)
            expect(info).to_contain_text('1 of 2 selected')
            expect(part).to_have_attribute('aria-pressed','true')
            assert part.evaluate("""b=>{
                const mark=getComputedStyle(b,'::after');
                return mark.content!=='none' && parseFloat(mark.borderBottomWidth)>1 &&
                    b.getBoundingClientRect().width>parseFloat(mark.right)+parseFloat(mark.width);
            }""")
        if i+1<count:
            page.keyboard.press('ArrowDown')
    unchanged(str(index))
    page.keyboard.press('PageUp')
    expect(canvas).to_be_focused()
    page.keyboard.press('ArrowLeft')
    page.keyboard.press('+')
    page.keyboard.press('Shift+ArrowUp')
    page.keyboard.press('Escape')
    expect(parts.last).to_be_focused()
    expect(canvas).to_be_hidden()
    expect(parts.nth(index-1)).to_have_attribute('aria-pressed','true')
    unchanged(str(index))
    page.keyboard.press('Enter')
    both=f'{index}, {count}'
    saved=score(both,1)
    assert model.aria_snapshot().count('[pressed]')==2
    page.keyboard.press('Escape')
    expect(switch).to_be_focused()
    expect(canvas).to_be_visible()
    expect(model.locator('.fl-plant-level')).to_have_text('150%')
    page.keyboard.press('Control+z')
    score(str(index),.75)
    text()
    page.keyboard.press('Control+Shift+z')
    score(both,1)
    page.keyboard.press('Enter')
    score('1, '+both,0)
    expect(info).to_contain_text('3 selected. Choose 2.')
    page.keyboard.press('Control+z')
    score(both,1)

    # Reopening and switching a locked answer must retain both pressed states.
    mount(page,saved)
    answer.evaluate('box=>box.readOnly=true')
    expect(parts.first).to_be_disabled()
    text()
    expect(info).to_contain_text('Answer locked')
    expect(model.locator('.fl-plant-parts [aria-pressed=true]')).to_have_count(2)
    for key in ('ArrowUp','Space','Enter','Control+z','Escape'):
        page.keyboard.press(key)
    expect(canvas).to_be_visible()
    unchanged(both)

    # A fully disabled submission may block all buttons, including the switch.
    # Its printed, public clues must remain visible without any pointer action.
    model.evaluate("""root=>{
        const field=document.createElement('fieldset');
        field.id='submission';
        field.style.minWidth='0';
        root.before(field);
        field.append(root);
        field.disabled=true;
    }""")
    key=model.locator('.fl-plant-key')
    expect(key).to_be_visible()
    expect(switch).to_be_hidden()
    expect(key.locator('div')).to_have_count(count)
    for name in labels:
        expect(key).to_contain_text(name.split(', ',1)[1])
    assert not any(term in key.inner_text().lower() for term in forbidden)
    page.locator('#submission').evaluate('field=>field.disabled=false')
    expect(key).to_be_hidden()
    expect(switch).to_be_enabled()
    unchanged(both)


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.getenv('BROWSER','chromium')).launch()
        for width,height in ((280,420),(320,250),(1180,820)):
            page=browser.new_page(viewport={'width':width,'height':height},offline=True,
                                  forced_colors='active',reduced_motion='reduce')
            page.set_default_timeout(4000)
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            for flower in (False,True):
                exercise(page,flower)
            assert not errors,errors
            page.close()
            print(browser.browser_type.name,width,'px · keyboard, labelled options, weighted autosave and lock passed')
        browser.close()
