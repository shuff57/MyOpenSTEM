"""Real saved angle recovery, pair replacement, native credit and Studio trials.

PHP_BIN=php BROWSER=chromium python -B tests/figuremolecule_review.py
Uses the local CLI and an intercepted Studio page. No service or credentials.
"""
import os
import re

from playwright.sync_api import expect, sync_playwright

from figuremolecule_access import visible
from figuremolecule_native_browser import ITEM, PAIR, action, atom, boot, field, fit, native, scene_point
from stemstudio_molecule_host import Session, install, page_html


QUESTION = dict(ITEM,molecule='PCl5',showLonePairs=False,points=6)
SAVED = '6,4,0,1,2,120'
SWAPPED = '6,4,0,1,4,120'
CHANGED = '6,4,0,1,4,90'


def contrast(node):
    # Test the computed colors on the actual focused, pressed button.
    fg,bg=node.evaluate("""node=>{
        const css=getComputedStyle(node);
        return [css.color,css.backgroundColor].map(v=>v.match(/[0-9]+/g).map(Number));
    }""")
    def luminance(rgb):
        def channel(n):
            s=n/255
            return s/12.92 if s<=0.04045 else ((s+0.055)/1.055)**2.4
        return sum(c*channel(n) for c,n in zip([.2126,.7152,.0722],rgb,strict=True))
    dark,light=sorted([luminance(fg),luminance(bg)])
    assert (light+.05)/(dark+.05)>4.5,(fg,bg)


def no_review(board):
    expect(board.locator('.fm-review-angle:visible')).to_have_count(0)
    expect(board.locator('.fm-context')).not_to_contain_text('You entered')
    expect(board.get_by_role('button',name=re.compile('^Keep '))).to_have_count(0)


def changed_pair(page):
    box,board=boot(page,native(QUESTION,saved=SAVED))
    angle=field(board,'Angle in degrees')
    stage=board.locator('.fm-stage')
    no_review(board)
    expect(box).to_have_value(SAVED)
    assert not page.evaluate('changes')
    def locations():
        return board.evaluate('''e=>['.fm-scene','.fm-atom[data-atom="4"]'].map(selector=>
            Math.round(e.querySelector(selector).getBoundingClientRect().top+window.scrollY))''')
    stage.evaluate("el=>el.scrollIntoView({block:'center',behavior:'instant'})")
    original=locations()
    page.touchscreen.tap(*scene_point(board,2))
    assert locations()==original, (original, locations())
    expect(box).to_have_value('6,4,0,1,-,120')
    expect(angle).to_have_accessible_description(re.compile('Incomplete'))
    page.touchscreen.tap(*scene_point(board,4))
    assert locations()==original, (original, locations())
    expect(box).to_have_value(SWAPPED)
    expect(angle).to_have_value('120')
    expect(angle).to_have_accessible_description(re.compile('Atoms 1 and 4 at P.*120° for atoms 1 and 2'))
    expect(board.locator('.fm-selection')).to_contain_text('You entered 120° for atoms 1 and 2.')
    assert '90°' not in board.inner_text()
    # Rotation and focus are never answer edits or confirmation.
    stage.press('ArrowLeft')
    stage.press('Home')
    action(board,'Review 120°').tap()
    expect(angle).to_be_focused()
    visible(page,angle)
    assert page.evaluate('changes')==[['input','6,4,0,1,-,120'],['change','6,4,0,1,-,120'],
                                      ['input',SWAPPED],['change',SWAPPED]]
    angle.fill('90')
    expect(box).to_have_value(CHANGED)
    no_review(board)
    action(board,'Undo answer').press('Enter')
    expect(box).to_have_value(SWAPPED)
    expect(action(board,'Keep 120°')).to_be_visible()
    action(board,'Redo answer').press('Enter')
    expect(box).to_have_value(CHANGED)
    no_review(board)
    # A fresh native mount receives only the unchanged answer format.
    box,board=boot(page,native(QUESTION,saved=CHANGED))
    no_review(board)
    expect(field(board,'Angle in degrees')).to_have_value('90')
    expect(atom(board,4)).to_have_attribute('aria-pressed','true')
    fit(page,board)


def keyboard(page):
    box,board=boot(page,native(QUESTION,saved=SAVED))
    angle=field(board,'Angle in degrees')
    stage=board.locator('.fm-stage')
    # A different pair can have the very same angle. Do not judge that in
    # the player. Keeping an entry never dispatches another answer event.
    stage.press('2')
    stage.press('3')
    expect(box).to_have_value('6,4,0,1,3,120')
    expect(action(board,'Review 120°')).to_be_visible()
    atom(board,3).focus()
    contrast(atom(board,3))
    action(board,'Review angle').press('Enter')
    expect(angle).to_be_focused()
    page.keyboard.press('Tab')
    expect(action(board,'Choose atoms')).to_be_focused()
    page.keyboard.press('Tab')
    keep=action(board,'Keep 120°')
    expect(keep).to_be_focused()
    page.keyboard.press('Enter')
    no_review(board)
    expect(angle).to_be_focused()
    expect(box).to_have_value('6,4,0,1,3,120')
    assert len(page.evaluate('changes'))==4
    action(board,'Undo answer').press('Enter')
    expect(box).to_have_value('6,4,0,1,-,120')
    action(board,'Redo answer').press('Enter')
    no_review(board)
    # Deselect both and restore them in reverse order. Then use the textual
    # position map to change one atom, without moving focus to another row.
    for key in '1331':
        stage.press(key)
    expect(box).to_have_value('6,4,0,3,1,120')
    no_review(board)
    action(board,'Choose atoms').press('Enter')
    positions=board.locator('.fm-position')
    positions.nth(2).press('Enter')
    positions.nth(3).press('Enter')
    expect(positions.nth(3)).to_be_focused()
    expect(board.locator('.fm-position-tools')).to_contain_text('Review 120°')
    action(board,'Go to angle').press('Enter')
    expect(angle).to_be_focused()
    expect(angle).to_have_accessible_description(re.compile('120° for atoms 1 and 3'))
    expect(box).to_have_value('6,4,0,4,1,120')
    # Keep responses locked across late read-only changes and input resets.
    box.evaluate('el=>el.readOnly=true')
    no_review(board)
    expect(action(board,'Angle entry')).to_be_disabled()
    box.evaluate('el=>el.readOnly=false')
    expect(action(board,'Review 120°')).to_be_visible()
    box.evaluate("""el=>{el.value=''; el.dispatchEvent(new Event('stemstudio:trialreset'));}""")
    expect(angle).to_have_value('')
    no_review(board)
    expect(action(board,'Undo answer')).to_be_disabled()
    fit(page,board)


def partial(page):
    box,board=boot(page,native(QUESTION,saved='6,4,0,-,2,120.000'))
    atom(board,1).tap()
    expect(box).to_have_value('6,4,0,1,2,120.000')
    no_review(board)
    atom(board,2).tap()
    atom(board,4).tap()
    contrast(atom(board,4))
    expect(action(board,'Review 120.000°')).to_be_visible()
    angle=field(board,'Angle in degrees')
    angle.fill('12.')
    expect(angle).to_have_attribute('aria-invalid','true')
    no_review(board)
    expect(box).to_have_value('6,4,0,1,4,-')
    action(board,'Undo answer').tap()
    expect(action(board,'Review 120.000°')).to_be_visible()
    action(board,'Clear answer').tap()
    no_review(board)
    expect(box).to_have_value('')
    # Pair-selection questions have no degree-entry step.
    _,board=boot(page,native(PAIR,saved='-,-,-,1,2,-'))
    atom(board,2).tap()
    atom(board,4).tap()
    expect(board.locator('.fm-measure,.fm-measuring,.fm-review-angle')).to_have_count(0)


def teacher(browser):
    item=dict(QUESTION,criteria=[dict(check='angle',weight=1,tolerance=0)])
    api=Session([item])
    page,errors=install(browser,320,page_html(),api)
    try:
        action(page.locator('#studio-draft-questions'),'Try as student').press('Enter')
        popup=page.get_by_role('dialog',name='Try as student')
        board=popup.locator('.fmolecule')
        angle=field(board,'Angle in degrees')
        result=popup.locator('.smm-results')
        for n in [1,2]:
            atom(board,n).tap()
        angle.fill('120')
        action(popup,'Check trial score').tap()
        expect(result).to_contain_text('6 of 6 points')
        atom(board,2).tap()
        atom(board,4).tap()
        expect(action(board,'Review 120°')).to_be_visible()
        action(popup,'Check trial score').tap()
        expect(result).to_contain_text('0 of 6 points')
        action(board,'Review angle').tap()
        expect(angle).to_be_focused()
        angle.fill('90')
        action(popup,'Check trial score').tap()
        expect(result).to_contain_text('6 of 6 points')
        action(popup,'Done').press('Enter')
        assert api.saved['document']['questions']==[item] and not errors,errors
    finally:
        page.close()


if __name__=='__main__':
    scores=native(QUESTION,command='--score',answers=[SAVED,SWAPPED,CHANGED,'6,4,0,1,3,120','6,4,0,3,1,120'])
    assert scores==[1,2/3,1,1,1],scores
    with sync_playwright() as pw:
        browser=getattr(pw,os.environ.get('BROWSER','chromium')).launch()
        for width,height in [(320,568),(1180,820),(280,390)]:
            page=browser.new_page(viewport=dict(width=width,height=height),has_touch=True,offline=True,
                                  reduced_motion='reduce')
            page.set_default_timeout(5000)
            errors=[]
            page.on('pageerror',lambda error:errors.append(str(error)))
            changed_pair(page)
            keyboard(page)
            partial(page)
            assert not errors,errors
            page.close()
            print(width,'px native measurement, reversal, same angle, history, saved answer and contrast passed')
        teacher(browser)
        print('Teacher trial uses the selected pair, with no authoring changes')
        browser.close()
