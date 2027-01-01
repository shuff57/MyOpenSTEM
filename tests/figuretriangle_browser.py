"""Drive the actual PHP assessment payload and native answer field offline."""
import json
import os
from pathlib import Path
from subprocess import check_output
from playwright.sync_api import sync_playwright


def mount(page, data, prefill=None):
    page.set_content(data['html'])
    page.evaluate("""([scripts,value]) => {
        const answer=document.getElementById('qn0');
        if(value!==null) answer.value=value;
        window.events=[];
        window.initstack=[];
        for (const type of ['input','change'])
            answer.addEventListener(type,()=>events.push([type,answer.value]));
        // Assessment pages can refresh the stack or restore a newer draft.
        for(let i=0;i<2;i++){
            scripts.forEach(src=>window.eval(src));
            while(initstack.length) initstack.shift()();
        }
    }""", [data['js'], prefill])
    assert page.evaluate('events') == []
    assert page.locator('.ft-construction').count() == 1
    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth')


def gesture(page, cdp, cancel):
    apex = page.locator('.ft-apex')
    apex.scroll_into_view_if_needed()
    box = apex.bounding_box()
    area = page.locator('.ft-plane').bounding_box()
    answer = page.locator('#qn0')
    page.evaluate('events=[]')
    for i in range(6):
        touch = {'x': box['x'] + box['width']/2 - area['width']*i/50,
                 'y': box['y'] + box['height']/2 + area['height']*i/50}
        cdp.send('Input.dispatchTouchEvent', {'type': 'touchMove' if i else 'touchStart',
                                             'touchPoints': [touch]})
    assert page.evaluate('events') == [] and answer.input_value() == ''
    cdp.send('Input.dispatchTouchEvent', {'type': 'touchCancel' if cancel else 'touchEnd',
                                         'touchPoints': []})
    assert answer.input_value() == ('' if cancel else '2,5')
    assert page.evaluate('events') == ([] if cancel else [['input', '2,5'], ['change', '2,5']])
    assert page.get_by_label('Height', exact=True).input_value() == ('7' if cancel else '5')


def run():
    fixture = Path(__file__).with_name('figuretriangle_question.php')
    data = json.loads(check_output([os.environ.get('PHP_BIN','php'), str(fixture), '--browser']))
    errors = []
    with sync_playwright() as api:
        for engine in os.environ.get('ENGINES',os.environ.get('BROWSER','chromium')).split(','):
            browser = getattr(api,engine).launch()
            for width in (320, 1180):
                page = browser.new_page(viewport={'width': width,'height': 880}, has_touch=True)
                page.on('pageerror', lambda e: errors.append(str(e)))
                page.context.set_offline(True)
                page.set_default_timeout(3200)
                mount(page, data['fresh'])
                answer = page.locator('#qn0')
                apex = page.locator('.ft-apex')
                status = page.get_by_role('status')
                height = page.get_by_label('Height', exact=True)
                x = page.get_by_label('Horizontal position', exact=True)
                clear = page.get_by_role('button',name='Clear answer')
                start = page.get_by_role('button',name='Use starting triangle')
                assert answer.input_value() == '' and clear.is_disabled()
                apex.click()
                assert answer.input_value() == '' and page.evaluate('events') == []
                assert 'Area 35' in page.locator('.ft-metrics').inner_text()
                if engine == 'chromium':
                    cdp = page.context.new_cdp_session(page)
                    gesture(page, cdp, True)
                    gesture(page, cdp, False)
                    clear.click()
                start.click()
                assert answer.input_value() == '5,7'
                apex.press('Shift+ArrowLeft')
                apex.press('ArrowDown')
                apex.press('Alt+ArrowRight')
                assert answer.input_value() == '4.01,6.9'
                height.press('Shift+ArrowUp')
                x.press('ArrowLeft')
                assert answer.input_value() == '3.91,7.9'
                answer.fill('(−.5, 4)')
                assert x.input_value() == '-0.5' and height.input_value() == '4'
                answer.fill('(−.5, 4')
                assert 'Check the coordinate pair' in status.inner_text()
                answer.fill('12,3.999')
                assert 'Check the coordinate pair' in status.inner_text() and height.input_value() == '7'
                answer.fill('-10, 20')
                assert x.input_value() == '-10' and height.input_value() == '20'
                apex.press('Shift+ArrowUp')
                assert answer.input_value() == '-10,20'
                for prop in ['readOnly','disabled']:
                    answer.evaluate('(e,k)=>e[k]=true',prop)
                    assert apex.is_disabled() and start.is_disabled() and clear.is_disabled()
                    assert x.is_disabled() and height.is_disabled()
                    answer.evaluate('(e,k)=>e[k]=false',prop)
                clear.click()
                assert answer.input_value() == '' and height.input_value() == '7'
                mount(page,data['zero'])
                assert height.input_value() == x.input_value() == '0'
                mount(page,data['invalid'])
                assert 'Check the coordinate pair' in status.inner_text()
                mount(page,data['saved'])
                assert x.input_value() == '-2.5' and height.input_value() == '4.25'
                mount(page,data['saved'],'')
                assert answer.input_value() == '' and clear.is_disabled()
                mount(page,data['saved'],'1,9')
                assert x.input_value() == '1' and height.input_value() == '9'
                page.close()
            assert not errors, errors
            print(engine, 'native triangle input, save, recovery and locking passed at 320 and 1180')
            browser.close()


if __name__ == '__main__':
    run()
