"""Exercise native molecule keyboard/touch feedback against the real scorer, offline."""
import os
import re

from playwright.sync_api import expect, sync_playwright
from figuremolecule_native_browser import ITEM, PAIR, action, atom, boot, field, fit, native, scene_point


def visible(page,*controls):
    page.evaluate('()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done)))')
    for control in controls:
        assert control.evaluate("""e=>{
            const r=e.getBoundingClientRect();
            return r.width>0 && r.height>0 && r.top>=-1 && r.bottom<=innerHeight+1 &&
                r.left>=0 && r.right<=innerWidth+1 && e.clientWidth>=e.scrollWidth-1;
        }"""),control.inner_text()


def measurement(page):
    partial='4,3,1,-,2,107'
    complete='4,3,1,1,2,107'
    box,board=boot(page,native(ITEM,saved=partial))
    angle=field(board,'Angle in degrees')
    lone=field(board,'Lone pairs on the central atom')
    choose=action(board,'Choose atoms')
    rows=board.locator('.fm-position')
    expect(lone).to_have_accessible_description(re.compile('Dots can be hidden'))
    lone.press('Tab')
    expect(angle).to_be_focused()
    expect(angle).to_have_accessible_description(re.compile('Incomplete.*Atom 2.*one more'))
    visible(page,angle,board.locator('.fm-context span'),choose)
    expect(angle).to_have_value('107')
    expect(box).to_have_value(partial)
    page.keyboard.press('Tab')
    expect(choose).to_be_focused()
    page.keyboard.press('Enter')
    expect(rows.first).to_be_focused()
    expect(rows.first).to_have_accessible_name(re.compile('Atom 1 .*'))
    expect(rows.nth(1)).to_have_attribute('aria-pressed','true')
    visible(page,rows.first)
    assert not page.evaluate('changes')
    page.keyboard.press('Space')
    expect(box).to_have_value(complete)
    expect(atom(board,1)).to_have_attribute('aria-pressed','true')
    page.keyboard.press('ArrowUp')
    expect(rows.last).to_be_focused()
    page.keyboard.press('Enter')
    expect(rows.last).to_have_attribute('aria-pressed','false')
    expect(rows.last).to_contain_text('Remove 1 or 2 first.')
    visible(page,rows.last)
    page.keyboard.press('Escape')
    expect(angle).to_be_focused()
    expect(angle).to_have_accessible_description('Atoms 1 and 2 at N.')
    visible(page,angle,board.locator('.fm-context span'))
    assert page.evaluate('changes.splice(0)')==[['input',complete],['change',complete]]
    angle.fill('107.')
    expect(angle).to_have_attribute('aria-invalid','true')
    expect(angle).to_have_accessible_description(re.compile('not saved'))
    visible(page,angle,board.locator('.fm-error'))
    expect(box).to_have_value('4,3,1,1,2,-')
    expect(lone).to_have_value('1')
    choose.tap()
    action(board,'Go to angle').tap()
    expect(angle).to_be_focused()
    visible(page,angle,board.locator('.fm-error'))
    expect(angle).to_have_value('107.')
    action(board,'Undo answer').press('Enter')
    expect(box).to_have_value(complete)
    action(board,'Undo answer').press('Enter')
    expect(box).to_have_value(partial)
    expect(angle).to_have_accessible_description(re.compile('Incomplete'))
    action(board,'Redo answer').press('Enter')
    expect(box).to_have_value(complete)
    assert '107°' not in board.inner_text()
    assert native(ITEM,command='--score',answers=[partial,complete,'4,3,1,1,2,-'])==[2/3,1,2/3]
    # The same saved response may be reopened after the answer locks.
    box.evaluate('e=>e.readOnly=true')
    expect(choose).to_be_hidden()
    action(board,'Atom positions').press('Enter')
    expect(rows.first).to_be_disabled()
    expect(rows.nth(1)).to_have_attribute('aria-pressed','true')
    rows.first.evaluate('e=>e.click()')
    expect(box).to_have_value(complete)
    fit(page,board)


def touch(page):
    box,board=boot(page,native(PAIR))
    stage=board.locator('.fm-stage')
    action(board,'Best view').press('Enter')
    stage.evaluate("el=>el.scrollIntoView({block:'center',behavior:'instant'})")
    for i in (1,2,3):
        page.touchscreen.tap(*scene_point(board,i))
    message=board.locator('.fm-stage-summary')
    expect(message).to_have_text('Remove 1 or 2 first.')
    visible(page,message)
    expect(box).to_have_value('-,-,-,1,2,-')
    assert len(page.evaluate('changes'))==4
    atom(board,3).tap()
    expect(board.locator('.fm-selection')).to_contain_text('Remove one')
    expect(box).to_have_value('-,-,-,1,2,-')
    action(board,'Atom positions').tap()
    rows=board.locator('.fm-position')
    rows.first.tap()
    rows.nth(3).tap()
    result=box.input_value()
    assert result=='-,-,-,4,2,-'
    assert native(PAIR,command='--score',answers=['-,-,-,1,2,-',result])==[1,0]
    assert re.findall(r'\d+°',board.inner_text())==['120°']
    assert 'lone pair' not in board.inner_text().lower()
    fit(page,board)


def steady_rows(page):
    # After a rejected third tap, the next tap must still remove the intended
    # atom even at large font sizes. Locator.tap() would hide a moving target.
    box,board=boot(page,native(ITEM,saved='4,3,1,2,3,107'))
    page.add_style_tag(content='.fmolecule .fm-position{font-size:21px}')
    action(board,'Atom positions').tap()
    rows=board.locator('.fm-position')
    rows.first.evaluate("e=>e.scrollIntoView({block:'center',behavior:'instant'})")

    def point(index):
        r=rows.nth(index).bounding_box()
        return (r['x']+r['width']/2,r['y']+r['height']/2)

    first,second=point(0),point(1)
    page.touchscreen.tap(*first)
    expect(box).to_have_value('4,3,1,2,3,107')
    visible(page,rows.first,board.locator('.fm-map-warning'))
    assert point(1)==second
    page.touchscreen.tap(*second)
    expect(box).to_have_value('4,3,1,-,3,107')
    assert len(page.evaluate('changes'))==2


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width,height in [(320,250),(280,390),(732,268),(1180,820)]:
            page=browser.new_page(viewport=dict(width=width,height=height),offline=True,
                                  has_touch=True,reduced_motion='reduce')
            errors=[]
            page.on('pageerror',lambda e: errors.append(str(e)))
            page.set_default_timeout(3500)
            measurement(page)
            touch(page)
            if height>=390:
                steady_rows(page)
            assert not errors,errors
            print(browser.browser_type.name,width,'px · partial response, text selection, touch, history and credit passed')
            page.close()
        browser.close()
