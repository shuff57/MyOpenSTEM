"""Exercise the compiled and filtered native grid question without an app or network."""
import json
import os
from pathlib import Path
from subprocess import check_output

from playwright.sync_api import expect, sync_playwright


def mount(page, case, prefill=None):
    page.set_content(case['html'])
    page.evaluate("""([scripts,value]) => {
        const answer=document.getElementById('qn0');
        if(value!==null) answer.value=value;
        window.events=[];
        window.extraEvents=[];
        window.initstack=[];
        for(const type of ['input','change']) {
            answer.addEventListener(type,()=>events.push([type,answer.value]));
            document.addEventListener(type,e=>{
                if(e.target!==answer) extraEvents.push([type,e.target.tagName]);
            });
        }
        for(let i=0;i<2;i++){
            scripts.forEach(src=>window.eval(src));
            while(initstack.length) initstack.shift()();
        }
    }""", [case['js'], prefill])
    assert page.evaluate('events') == []
    assert page.locator('.fg-board').count() == 1
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')


def point(page, x, y):
    svg = page.locator('.fg-board svg')
    svg.scroll_into_view_if_needed()
    return svg.evaluate("""(svg,[x,y]) => {
        const p = new DOMPoint(x,y).matrixTransform(svg.getScreenCTM());
        return [p.x,p.y];
    }""", [x,y])


def drag_touch(page, cdp, cancel):
    answer = page.locator('#qn0')
    totals = page.locator('.fg-board strong')
    for i in range(5):
        x,y = point(page,7+i/2,5.5)
        cdp.send('Input.dispatchTouchEvent',{'type':'touchMove' if i else 'touchStart',
                                             'touchPoints':[{'x':x,'y':y}]})
    # Chromium can batch the final pointermove until the next frame.
    expect(totals).to_contain_text('Area 80')
    assert answer.input_value() == '' and page.evaluate('events') == []
    cdp.send('Input.dispatchTouchEvent',{'type':'touchCancel' if cancel else 'touchEnd','touchPoints':[]})
    value = '3,9,8,13,13,3'
    expect(totals).to_contain_text('Area 70' if cancel else 'Area 80')
    expect(answer).to_have_value('' if cancel else value)
    assert page.evaluate('events') == ([] if cancel else [['input',value],['change',value]])
    assert page.locator('.fg-board select').input_value() == ('0' if cancel else '1')


def check_scroll(page, cdp, case):
    # Swiping through a shape or along a side should pan the worksheet.
    # Read-only sides must allow scrolling even in their movement direction.
    for x,y,locked in [(10,11,False),(3,8,False),(5,3,True),(5,3,False)]:
        mount(page,case)
        page.evaluate("""locked => {
            document.body.style.padding='400px 0 1200px';
            document.querySelector('#qn0').readOnly=locked;
            document.querySelector('.fg-board svg').scrollIntoView({block:'center'});
        }""",locked)
        a,b = point(page,x,y)
        before = page.evaluate('scrollY')
        for i in range(10):
            cdp.send('Input.dispatchTouchEvent',{'type':'touchMove' if i else 'touchStart',
                                                 'touchPoints':[{'x':a,'y':b-i*7}]})
        cdp.send('Input.dispatchTouchEvent',{'type':'touchEnd','touchPoints':[]})
        if y == 3 and not locked:
            # A perpendicular drag on a horizontal side still edits it.
            value = '0,7,8,13,13,3'
            expect(page.locator('#qn0')).to_have_value(value)
            assert page.evaluate('events') == [['input',value],['change',value]]
            assert page.evaluate('scrollY') == before
        else:
            page.wait_for_function('before => scrollY > before + 20',arg=before)
            assert page.locator('#qn0').input_value() == '' and page.evaluate('events') == []
            assert page.locator('.fg-board select').input_value() == '0'


def check_short_sides(page, cases, cdp=None):
    # On a one-unit side a perpendicular hit strip can cover its midpoint,
    # changing both the selected side and the browser's drag direction.
    menu = page.locator('.fg-board select')
    answer = page.locator('#qn0')
    for case in cases:
        mount(page, case)
        centers = page.locator('.fg-board line').evaluate_all("""lines=>lines.map(line=>
            ['x','y'].map(k=>(+line.getAttribute(k+'1') + +line.getAttribute(k+'2'))/2))""")
        assert len(centers) == menu.locator('option').count()
        menu.select_option(str(len(centers)-1))
        for i, middle in enumerate(centers):
            page.touchscreen.tap(*point(page, *middle))
            assert menu.input_value() == str(i), (middle, i, menu.input_value())
        assert not answer.input_value() and page.evaluate('events') == []

    # In the square's overlapping corner strips the line closer to the
    # finger takes the gesture, even when the other strip was drawn later.
    for x, y, side in [(7.3,7.1,0),(7.1,7.3,3),(7.9,7.7,1),(7.7,7.9,2)]:
        page.touchscreen.tap(*point(page,x,y))
        assert menu.input_value() == str(side)
    assert not answer.input_value() and page.evaluate('events') == []
    page.evaluate("""()=>{
        document.body.style.padding='300px 0 1100px';
        document.querySelector('.fg-board svg').scrollIntoView({block:'center'});
    }""")
    x,y = point(page,7.5,7)
    _,top = point(page,7.5,5)
    before = page.evaluate('scrollY')
    if cdp:
        for i in range(6):
            cdp.send('Input.dispatchTouchEvent',{'type':'touchMove' if i else 'touchStart',
                'touchPoints':[{'x':x,'y':y+(top-y)*i/5}]})
        expect(page.locator('.fg-board strong')).to_contain_text('Area 3 ')
        cdp.send('Input.dispatchTouchEvent',{'type':'touchEnd','touchPoints':[]})
    else:
        page.mouse.move(x,y)
        page.mouse.down()
        page.mouse.move(x,top,steps=5)
        page.mouse.up()
    expect(answer).to_have_value('5,8,8,7')
    assert page.evaluate('scrollY') == before
    assert page.evaluate('events') == [['input','5,8,8,7'],['change','5,8,8,7']]


def run():
    fixture = Path(__file__).with_name('figuregrid_question.php')
    data = json.loads(check_output([os.environ.get('PHP_BIN','php'), str(fixture), '--browser']))
    dense = []
    for shape in ([1,2,2,3,3,4,4,5,5,6,6,7,7,8,8,1], [7,8,8,7]):
        item = dict(type='figuregrid',points=1,title='Short sides',prompt='Move the top side.',
                    grid=shape,solution=shape,showMeasurements=True,partial=False,
                    criteria=[dict(measure='area',tolerance=0,weight=1)])
        dense.append(json.loads(check_output([os.environ.get('PHP_BIN','php'), str(fixture), '--item'],
                                              input=json.dumps(item).encode())))
    errors = []
    with sync_playwright() as api:
        for engine in os.environ.get('ENGINES',os.environ.get('BROWSER','chromium')).split(','):
            browser = getattr(api,engine).launch()
            if engine == 'chromium':
                for width,height in ((320,640),(620,320)):
                    page = browser.new_page(viewport={'width':width,'height':height},has_touch=True)
                    page.context.set_offline(True)
                    page.on('pageerror',lambda e: errors.append(str(e)))
                    page.set_default_timeout(3600)
                    check_scroll(page,page.context.new_cdp_session(page),data['fresh'])
                    page.close()
            for width in (320,1180):
                page = browser.new_page(viewport={'width':width,'height':880},has_touch=True)
                page.context.set_offline(True)
                page.on('pageerror',lambda e: errors.append(str(e)))
                page.set_default_timeout(3600)
                mount(page,data['fresh'])
                board = page.locator('.fg-board')
                answer = page.locator('#qn0')
                menu = page.get_by_role('combobox',name='Choose a side')
                detail = board.get_by_role('status')
                reset = page.get_by_role('button',name='Reset shape')
                totals = board.locator('strong')
                picture = board.get_by_role('img')
                assert answer.input_value() == ''
                assert 'Area 70' in totals.inner_text() and 'Perimeter 40' in totals.inner_text()
                assert 'Side 2 from 7, 3 to 7, 8' in picture.get_attribute('aria-label')
                assert menu.locator('option').count() == 6
                if engine == 'chromium':
                    cdp = page.context.new_cdp_session(page)
                    drag_touch(page,cdp,True)
                    drag_touch(page,cdp,False)
                    mount(page,data['fresh'])

                # Tapping a side selects it without recording an answer.
                page.touchscreen.tap(*point(page,7,5.5))
                assert menu.input_value() == '1' and 'Length 5' in detail.inner_text()
                assert answer.input_value() == '' and page.evaluate('events') == []
                right = page.get_by_role('button',name='Right')
                right.press('Alt+ArrowRight')
                right.press('ArrowDown')
                assert answer.input_value() == ''
                right.press('ArrowRight')
                goal = '3,8,8,13,13,3'
                assert answer.input_value() == goal
                assert page.evaluate('events') == [['input',goal],['change',goal]]
                assert 'Area 75' in totals.inner_text() and 'Perimeter 40' in totals.inner_text()
                menu.select_option('0')
                assert answer.input_value() == goal
                assert page.evaluate('extraEvents') == []
                page.get_by_role('button',name='Down').tap()
                assert answer.input_value() == '4,8,8,13,13,3'
                reset.click()
                assert answer.input_value() == '3,7,8,13,13,3'

                # Escape must cancel the preview even when focus is outside
                # the board. Releasing the pointer cannot submit it afterward.
                page.evaluate('events=[]')
                answer.focus()
                page.mouse.move(*point(page,7,5.5))
                page.mouse.down()
                page.mouse.move(*point(page,9,5.5))
                expect(totals).to_contain_text('Area 80')
                page.keyboard.press('Escape')
                page.mouse.up()
                expect(totals).to_contain_text('Area 70')
                assert menu.input_value() == '0' and page.evaluate('events') == []
                assert answer.input_value() == '3,7,8,13,13,3'

                # A fast drag stops at the last legal line. The next move must
                # neither invert the side nor write a duplicate answer.
                origin, end = point(page,7,5.5), point(page,15,5.5)
                page.evaluate('events=[]')
                page.mouse.move(*origin)
                page.mouse.down()
                page.mouse.move(*end)
                assert answer.input_value() == '3,7,8,13,13,3' and page.evaluate('events') == []
                page.mouse.up()
                assert answer.input_value() == '3,12,8,13,13,3'
                assert page.evaluate('events') == [['input','3,12,8,13,13,3'],['change','3,12,8,13,13,3']]
                page.evaluate('events=[]')
                right.click()
                assert 'separate' in detail.inner_text() and page.evaluate('events') == []
                assert answer.input_value() == '3,12,8,13,13,3'
                for prop in ('readOnly','disabled'):
                    answer.evaluate('(e,k)=>e[k]=true',prop)
                    assert reset.is_disabled() and menu.is_disabled() and right.is_disabled()
                    page.mouse.move(*point(page,12,5))
                    page.mouse.down()
                    page.mouse.move(*point(page,8,5))
                    page.mouse.up()
                    assert answer.input_value() == '3,12,8,13,13,3' and page.evaluate('events') == []
                    answer.evaluate('(e,k)=>e[k]=false',prop)
                    assert reset.is_enabled() and menu.is_enabled() and right.is_enabled()

                answer.fill(' 3, 8, 8, 13, 13, 3 ')
                assert 'Area 75' in totals.inner_text()
                for bad in ('3,8,8,8,13,3','3,8,8,3,13,13','3,8,8,13,17,3','3.0,8,8,13,13,3'):
                    answer.fill(bad)
                    assert answer.input_value() == bad
                    assert 'Check the side positions' in page.locator('body').inner_text()
                    assert 'Area 70' in totals.inner_text()
                answer.fill('')
                assert 'Check the side positions' not in page.locator('body').inner_text()
                mount(page,data['saved'])
                assert answer.input_value() == goal and 'Area 75' in totals.inner_text()
                mount(page,data['saved'],'')
                assert answer.input_value() == '' and 'Area 70' in totals.inner_text()
                mount(page,data['saved'],'0,6,7,11,10,0')
                assert 'Perimeter 42' in totals.inner_text()
                mount(page,data['other'])
                assert answer.input_value() == '0,9,7,12,8,0' and 'Area 75' in totals.inner_text()
                mount(page,data['invalid'])
                assert 'Check the side positions' in page.locator('body').inner_text()
                mount(page,data['hidden'])
                menu.select_option('1')
                right.tap()
                assert answer.input_value() == goal
                assert 'Area' not in board.inner_text() and 'Perimeter' not in board.inner_text()
                mount(page,data['long'])
                assert menu.locator('option').count() == 16
                menu.select_option('15')
                right.tap()
                assert answer.input_value() == '0,2,2,4,4,6,6,8,8,10,10,12,12,14,14,1'
                assert 'Side 16 from 1, 14 to 1, 0' in picture.get_attribute('aria-label')
                check_short_sides(page,dense,cdp if engine=='chromium' else None)
                page.close()
            assert not errors, errors
            print(engine,'native grid input, drag, locking and restore passed at 320 and 1180')
            browser.close()


if __name__ == '__main__':
    run()
