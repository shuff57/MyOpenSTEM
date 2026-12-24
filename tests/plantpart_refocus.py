"""A requested close-up must show the chosen structure without editing the answer."""
import os

from playwright.sync_api import expect, sync_playwright
from flower3d_overlap import WATCH
from plantpart_browser import mount, native, flush


def exercise(page, flower, touch):
    primary,secondary=('stalk','style') if flower else ('wall','membrane')
    last=10 if flower else 7
    other=6
    item=dict(type='flower3d' if flower else 'plantcell', title='Specimen',
              prompt='Choose two structures.', points=4, partial=True,
              targets=[primary,secondary], partWeights={primary:3,secondary:1})
    history=[]
    mount(page,native(item,history))
    page.evaluate(WATCH)
    model=page.locator('.fl-plant')
    canvas=model.locator('canvas')
    box=page.locator('#qn0')
    parts=model.locator('.fl-plant-parts button')
    picker=model.locator('select')
    choose=model.locator('.fl-plant-choose')
    refocus=model.get_by_role('button',name='Refocus',exact=True)
    level=model.locator('.fl-plant-level')

    def gesture(button):
        if touch:
            button.tap()
        else:
            button.press('Enter')

    def painted():
        return page.evaluate('()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(()=>done(pins))))')

    def unchanged(value=''):
        expect(box).to_have_value(value)
        assert not page.evaluate('events')
        flush(page)

    def score(value,credit):
        expect(box).to_have_value(value)
        assert page.evaluate('events.splice(0)')==[['input',value],['change',value]]
        history.append(flush(page,0))
        saved=native(item,history)
        assert saved['value']==value and saved['credit']==credit
        return saved

    canvas.press('Home')
    for _ in range(9):
        canvas.press('ArrowUp')
    for _ in range(4):
        canvas.press('+')
    expect(level).to_have_text('300%')
    if flower:
        assert str(last) not in painted()
    # From above, the stalk is behind the flower. Moving to a numbered
    # choice and then to the drawing must reveal its real marker.
    parts.first.press('ArrowUp')
    expect(parts.last).to_be_focused()
    page.keyboard.press('PageUp')
    expect(canvas).to_be_focused()
    assert str(last) in painted()
    expect(level).to_have_text('300%')
    expect(model.locator('.fl-plant-back')).to_have_text('Back to Part '+str(last))
    unchanged()
    canvas.press('Escape')
    expect(parts.last).to_be_focused()

    # A requested close-up can be freely rotated, even to a view with
    # the part occluded. The single refocus action restores its marker.
    picker.select_option(str(last))
    before=painted()
    for _ in range(11):
        canvas.press('ArrowUp')
    if flower:
        assert str(last) not in painted()
    gesture(refocus)
    expect(refocus).to_be_hidden()
    assert painted()==before
    unchanged()
    for _ in range(3):
        gesture(model.get_by_role('button',name='Zoom out',exact=True))
    expect(level).to_have_text('150%')
    expect(picker).to_have_value(str(last))
    expect(choose).to_have_text('Select Part '+str(last))
    # The inspector must stay on the same number at 150%. Up means
    # previous, not the disabled placeholder at the start of the menu.
    picker.press('ArrowUp')
    expect(picker).to_have_value(str(last-1))
    expect(choose).to_have_text('Select Part '+str(last-1))
    picker.press('ArrowDown')
    expect(level).to_have_text('200%')
    expect(picker).to_have_value(str(last))
    unchanged()

    gesture(choose)
    score(str(last),.75)
    picker.select_option(str(other))
    assert str(other) in painted()
    if touch:
        # View model follows the current inspection, not a stale part
        # button that was focused before the new close-up started.
        model.locator('.fl-plant-view').tap()
        expect(picker).to_have_value(str(other))
        expect(model.locator('.fl-plant-back')).to_have_text('Back to Part '+str(other))
        unchanged(str(last))
    canvas.press('-')
    refocus.press('Enter')
    expect(picker).to_be_focused()
    expect(level).to_have_text('200%')
    unchanged(str(last))
    # Tap the actual numbered disk of the restored part. A correct
    # close-up must hit the matching part, not the old projection.
    mark=painted()[str(other)]
    canvas.evaluate("el=>el.scrollIntoView({block:'center',behavior:'instant'})")
    bounds=canvas.bounding_box()
    (page.touchscreen.tap if touch else page.mouse.click)(
        round(bounds['x']+mark['x']),round(bounds['y']+mark['y']))
    both=f'{other}, {last}'
    score(both,1)
    gesture(model.get_by_role('button',name='Undo answer'))
    score(str(last),.75)
    canvas.press('Control+Shift+z')
    saved=score(both,1)
    mount(page,saved)
    expect(model.locator('.fl-plant-parts button[aria-pressed=true]')).to_have_count(2)
    box.evaluate('field=>field.readOnly=true')
    picker.select_option(str(other))
    canvas.press('-')
    gesture(refocus)
    expect(choose).to_be_hidden()
    expect(model.get_by_role('button',name='Undo answer')).to_be_disabled()
    unchanged(both)


if __name__=='__main__':
    with sync_playwright() as pw:
        browser=getattr(pw,os.getenv('BROWSER','chromium')).launch()
        for width,height in ((320,530),(1180,820)):
            page=browser.new_page(offline=True,has_touch=width<500,viewport=dict(width=width,height=height),
                                  device_scale_factor=2 if width<500 else 1,reduced_motion='reduce')
            page.set_default_timeout(4500)
            errors=[]
            page.on('pageerror',lambda e:errors.append(str(e)))
            for flower in (False,True):
                exercise(page,flower,width<500)
            assert not errors,errors
            page.close()
            print(browser.browser_type.name,width,'px · close-ups, graded touch, history and restored lock passed')
        browser.close()
