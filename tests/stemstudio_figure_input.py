"""Native figure editor, autosave and scoring, offline. Run in each BROWSER.
Set SKETCH_BUNDLE=1 to use the rebuilt assessment scripts.
"""
import os

from playwright.sync_api import sync_playwright
from figure_autosave import bind, flush
from stemstudio_sketch_browser import engine, install


def mount(browser, item, saved=None, keyboard=True):
    data = engine('item', item=item, keyboard=keyboard, saved=saved, print=False)
    assert not data['errors'], data['errors']
    params = data['jsparams']
    doc = '''<!doctype html><html><head><meta charset="utf-8">
        <script>window.imasroot=window.staticroot="";window._=s=>s;window.initstack=[];
        window.MQeditor={setConfig(){}};</script></head>
        <body><div id="eh"></div><div id="ehdd"><span id="ehddtext"></span></div>
        <div class="question" id="questionwrap0">''' + data['html'] + '</div></body></html>'
    page, errors = install(browser, 1180, doc)
    if item['type'] == 'flower3d':
        page.evaluate('HTMLCanvasElement.prototype.getContext=()=>null')
    # Install Vue's extracted dirty tracker first, so both it and the
    # assessment scripts use the same local jQuery instance.
    bind(page, params['0'])
    page.add_script_tag(url='/mathquill/mathquill.min.js')
    scripts = ['general', 'mathparser', 'ASCIIsvg']
    scripts += ['assess2_min'] if os.getenv('SKETCH_BUNDLE') else ['drawing', 'eqntips', 'AMhelpers2']
    for script in scripts:
        page.add_script_tag(url='/javascript/' + script + '.js')
    page.evaluate('''params=>{
        imathasAssess.init(params,false);
        for (const [type,code] of params.scripts || []) if(type==='code') window.eval(code);
        while(initstack.length) initstack.shift()();
    }''', params)
    assert not errors, errors
    return page, errors


def submit(page, item, expected):
    post = page.evaluate('''()=>{
        imathasAssess.preSubmit(0);
        const el=document.getElementById('qn0');
        return imathasAssess.preSubmitString(el.name,el.value);
    }''')
    result = engine('score', item=item, post={'qn0':post})
    assert result['raw'] == [expected], (item['type'], post, result['raw'])
    if expected:
        assert result['saved'] == post and not result['errors']
    return post


def plot(browser, mode):
    dot = mode == 'dot'
    item = dict(type='plot', plotMode=mode, coordinates='1,2' if dot else '1,2,3,4',
                points=1, prompt='Plot the object.')
    page, errors = mount(browser, item)
    page.locator('.a11ydrawadd').press('Enter')
    field = page.locator('.a11ydrawpts')
    rest = '' if dot else ',(3,4)'
    for text in ['(1,2)', '(2/2,1+1)', '((1+1)/2,2)', '((2-1)*(3-2),2)',
                 '(1e0,20e-1)', '(1+sign(0),2e^0)', '(1+sign(1-1),2*e/e)', '(1e+0,2+sign(-0))',
                 '(ln(e),2exp(0))', '(1e−2*100,2*e/e)',
                 '(Math.sqrt(1),2)', '(2−1,2)', '((1),(2))', '(|-1|,2)', '(1E0,2)']:
        field.fill(text + rest)
        field.press('Enter')
        assert not field.get_attribute('aria-invalid')
        saved = flush(page, 0)['qn0']
        assert submit(page, item, 1) == saved
    # Lowercase 2e0 must contribute two, even inside an expression.
    field.fill('(1+2e0,2)' + rest)
    field.press('Enter')
    assert not field.get_attribute('aria-invalid')
    assert submit(page, item, 0) == flush(page, 0)['qn0']
    # Refresh the hint when editing directly from one invalid entry into another.
    for text, exponent in [('(2e,2)', True), ('(1e−1,2+)', False), ('(1E10.1,2)', True)]:
        field.fill(text + rest)
        field.press('Enter')
        assert field.get_attribute('aria-invalid') == 'true'
        note = page.locator('.studio-plot-error')
        assert note.is_visible() and ('2*e' in note.text_content()) == exponent
        assert submit(page, item, 0) == flush(page, 0)['qn0']
    for n, text in enumerate(['(1px,2)', '(1©,2)', '(1,2,999)', '1,2', '(1+,2)', '(1/0,2)',
                              '(1..,2)', '(1(,2)', '((1,2)', '(1,2))', '(0\t1,2)', '(abc,2)',
                              '(1e+,2)', '(1e±1,2)', '(1e10.1,2)', '(1e 2,2)',
                              '(1(),2)', '(1||,2)', '(' + '0' * 512 + '1,2)', '(1,,2)']):
        # Start with a correct object. Change it without always leaving
        # the field to catch stale hidden pixels, including on autosave.
        field.fill('(1,2)' + rest)
        field.press('Enter')
        flush(page, 0)
        field.fill(text + rest)
        if n % 3 == 0:
            field.press('Enter')
        elif n % 3 == 1:
            field.blur()
        saved = flush(page, 0)['qn0']
        assert saved.startswith(';;;;;;;;;;['), (mode, text, saved)
        assert not page.evaluate('imathasDraw.reportIncompleteSketch([1])')
        assert page.evaluate('imathasDraw.reportIncompleteSketch([0])')
        assert field.evaluate('f=>document.activeElement===f')
        assert submit(page, item, 0) == saved
        assert field.get_attribute('aria-invalid') == 'true', text
        notice = page.locator('.studio-plot-error')
        assert notice.is_visible() and field.get_attribute('aria-describedby') == notice.get_attribute('id')
    # Loading an invalid autosave must not repair it into a correct answer.
    assert not errors, errors
    page.close()
    page, errors = mount(browser, item, saved)
    field = page.locator('.a11ydrawpts')
    assert field.input_value() == '(1,,2)' + rest
    assert submit(page, item, 0) == saved
    field.fill('(2+2,2)' + rest)
    field.press('Enter')
    assert not field.get_attribute('aria-invalid')
    assert not page.evaluate('imathasDraw.reportIncompleteSketch()')
    submit(page, item, 0)
    field.fill('((1+1)/2,2)' + rest)
    field.press('Enter')
    saved = submit(page, item, 1)
    assert not errors, errors
    page.close()
    page, errors = mount(browser, item, saved)
    assert page.locator('.a11ydrawpts').input_value() == '((1+1)/2,2)' + rest
    assert submit(page, item, 1) == saved
    assert not errors, errors
    page.close()


    # A partially drawn second mark must not submit an earlier answer.
    # Clearing it must also reset the two-point tool's current index.
    page, errors = mount(browser, item, keyboard=False)
    canvas = page.locator('canvas').first
    for cycle in range(2):
        assert not page.evaluate('imathasDraw.pendingPlot(0)')
        canvas.click(position={'x':247, 'y':181})
        assert page.evaluate('imathasDraw.pendingPlot(0)') == (not dot), (mode, cycle, errors, page.locator('#qn0').input_value())
        if not dot:
            assert page.evaluate('imathasDraw.reportIncompleteSketch()')
            canvas.click(position={'x':291, 'y':137})
        assert not page.evaluate('imathasDraw.reportIncompleteSketch()')
        assert not page.locator('.studio-plot-error').count()
        submit(page, item, 1)
        if cycle == 0:
            if not dot:
                canvas.click(position={'x':313, 'y':203})
                assert page.evaluate('imathasDraw.reportIncompleteSketch([0])')
                assert page.locator('.studio-plot-error').is_visible()
            page.evaluate('imathasDraw.clearcanvas(0)')
            assert not page.evaluate('imathasDraw.reportIncompleteSketch()')
            assert not page.locator('.studio-plot-error').count()
    assert not errors, errors
    page.close()


def literal(browser):
    flower = dict(type='flower3d', targets=['stalk', 'stigma'], partial=True)
    grid = dict(type='figuregrid', grid=[2,7,9,14,14,2], solution=[3,8,8,13,13,3],
                partial=True, showMeasurements=True, criteria=[dict(measure='area', weight=1, tolerance=0)])
    for spec, edits in [
        (flower, [('1\t0,5',0), ('10,\t5',1)]),
        (grid, [('3,8,8,1\t3,13,3',0), ('3,8,8,13,13,3',1)]),
        (dict(type='string', blankanswer='H_2O'), [('H₂O',1)]),
    ]:
        item = dict(**spec, points=1, prompt='Complete the response ___.')
        page, errors = mount(browser, item)
        box = page.locator('#qn0')
        for text, credit in edits:
            box.fill(text)
            box.blur()
            expected = 'H_2O' if spec['type'] == 'string' else text
            assert flush(page, 0)['qn0'] == expected
            assert submit(page, item, credit) == expected
        assert not errors, errors
        page.close()


if __name__ == '__main__':
    name = os.environ.get('BROWSER', 'chromium')
    with sync_playwright() as pw, getattr(pw, name).launch() as browser:
        literal(browser)
        for mode in ['dot', 'line', 'lineseg', 'vector']:
            plot(browser, mode)
    print(name, 'native keyboard plots, figure input, autosave, recovery and scoring passed')
