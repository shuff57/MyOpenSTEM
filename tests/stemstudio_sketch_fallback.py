"""Keep precise native responses intact when the sketch module is unavailable.

PHP_BIN=php BROWSER=chromium python -B tests/stemstudio_sketch_fallback.py
Repeat with SKETCH_BUNDLE=1 for the self-contained assessment script.
"""
import os

from playwright.sync_api import expect, sync_playwright
from figure_autosave import bind, flush
from stemstudio_sketch_browser import MIXED, board, button, engine, enter, fit, install

BUNDLE = bool(os.getenv('SKETCH_BUNDLE'))
PLOT = dict(type='plot', points=2, prompt='Draw an ordinary line.',
            plotMode='line', coordinates='1,1,2,2')
# Both marks have exact keyboard coordinates. Rounding the second mark to
# whole pixels collapses its two endpoints and invalidates the saved answer.
SAVED = ['(29,221),(53,197),(53,221);;;;;;;;;;[0.7,"(1,1),(2,2),(2,1)"]',
         ';;;;;;(5,125,125,125.24,124.76);;;;[5,"(0,0),(.01,.01)"]', '2']


def submitted(page, expected):
    values = page.evaluate("""()=>{
        imathasAssess.preSubmit(1000);
        imathasAssess.preSubmit(1001);
        return [1000,1001,1002].map(n=>{
            const box=document.getElementById('qn'+n);
            return imathasAssess.preSubmitString(box.name,box.value);
        });
    }""")
    assert values == expected, values
    result = engine('score', item=MIXED, post={'qn'+str(1000+i):v for i,v in enumerate(values)})
    assert not result['errors'], result['errors']
    assert result['raw'] == [-2, -2, int(expected[2]=='2')], result['raw']
    assert result['saved'] == expected, result['saved']
    return result['saved']


def reinit(page):
    page.evaluate("""()=>{
        imathasAssess.init({1000:drawparams[1000],1001:drawparams[1001]},false);
    }""")
    page.wait_for_function("!document.querySelector('[aria-busy=true]')")


def open_mixed(browser, width, keyboard, saved):
    data = engine('item', item=MIXED, keyboard=keyboard, saved=saved, print=False)
    assert not data['errors'], data['errors']
    params = data['jsparams']
    doc = '''<!doctype html><html><head><meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <script src="/javascript/jquery.min.js"></script>
        <script src="/mathquill/mathquill.min.js"></script>
        <script>window.imasroot=window.staticroot="";window._=s=>s;window.initstack=[];
        window.MQeditor={setConfig(){}};</script>'''
    scripts = ['general','mathparser','ASCIIsvg']
    scripts += ['assess2_min'] if BUNDLE else ['drawing','eqntips','AMhelpers2']
    for name in scripts:
        doc += '<script src="/javascript/'+name+'.js"></script>'
    doc += '''</head><body><div id="eh"></div><div id="ehdd"><span id="ehddtext"></span></div>
        <div class="question" id="questionwrap0">'''+data['html']+'</div>'
    if width > 500:
        other = engine('item', item=PLOT, keyboard=True, print=False)
        assert not other['errors'], other['errors']
        doc += '<div class="question" id="ordinary">'+other['html']+'</div>'
        params.update(other['jsparams'])
    page, errors = install(browser, width, doc+'</body></html>')
    path = '**/javascript/stemstudio-sketch-board.js*'
    available = False
    attempts = []

    def load_module(route):
        attempts.append((route.request.url, available))
        if available:
            return route.fallback()  # The local fixture serves the real module.
        if not keyboard and '&retry=' in route.request.url:
            # A successful HTTP status with a truncated module is unusable too.
            return route.fulfill(status=200, content_type='text/javascript', body='')
        return route.fulfill(status=404, content_type='text/javascript', body='')

    page.route(path, load_module)
    page.evaluate("""([params,detach])=>{
        window.drawparams=params;
        imathasAssess.init(params,false);
        imathasDraw.initCanvases(1000);
        imathasDraw.initCanvases(1001);
        if (detach) {
            const root=document.getElementById('qnwrap1001');
            const slot=document.createComment('away');
            root.replaceWith(slot);
            window.away={root,slot};
        }
    }""", [params,keyboard])
    if keyboard:
        # The learner switched away during loading, then came back. No
        # late UI or stale busy flag can block the reused answer area.
        page.wait_for_function("!away.root.hasAttribute('aria-busy')")
        assert page.evaluate("""()=>{
            const {root,slot}=away;
            slot.replaceWith(root);
            return !root.querySelector('.studio-sketch-board,[role=alert]');
        }""")
    reinit(page)
    roots = [page.locator('#qnwrap'+str(n)) for n in (1000, 1001)]
    if BUNDLE:
        expect(page.locator('.studio-sketch-board')).to_have_count(2)
        assert not attempts, attempts
    else:
        for root in roots:
            expect(root.get_by_role('alert')).to_contain_text('unchanged')
            expect(button(root, 'Retry drawing')).to_be_enabled()
        expect(page.locator('.studio-sketch-board')).to_have_count(0)
    submitted(page, saved)
    if width > 500:
        # The regular native graph on the same page must remain editable.
        page.locator('#ordinary .a11ydrawadd').press('Enter')
        field = page.locator('#a11ydraw0 .a11ydrawpts')
        field.fill('(1,1),(2,2)')
        field.press('Enter')
        page.evaluate('imathasAssess.preSubmit(0)')
        value = page.locator('#qn0').input_value()
        assert engine('score',item=PLOT,post={'qn0':value})['raw'] == [1], value
    page.evaluate('window.nativeAssess=window.imathasAssess')
    bind(page, params, dict(parts=[{'try':0} for _ in MIXED['parts']], regen=0))
    page.evaluate('window.imathasAssess=window.nativeAssess')
    flush(page)
    number = page.locator('#qn1002')
    for text in ['3', '2']:
        number.fill(text)
        number.blur()
        assert flush(page, 2)['qn1002'] == text
        submitted(page, saved[:2]+[text])
    if not BUNDLE:
        # A retry rejected for one drawing must not poison another drawing's
        # first retry. Browsers may cache the rejection without a new request.
        first, second = roots if width == 320 else roots[::-1]
        for root in [first] if keyboard else [first, second]:
            before = len(attempts)
            retry = button(root, 'Retry drawing')
            retry.press('Enter')
            expect(retry).to_be_focused()
            reinit(page)
            assert len(attempts) == before+1, attempts
            assert attempts[-1][0] not in {url for url, _ in attempts[:-1]}, attempts
            expect(button(page, 'Retry drawing')).to_have_count(2)
            submitted(page, saved)
        available = True
        if keyboard:
            for root in [first, second]:
                button(root, 'Retry drawing').press('Enter')
                expect(root.locator('textarea')).to_be_focused()
                submitted(page, saved)
        else:
            # Both retries in one event turn must share the pending import.
            button(page, 'Retry drawing').evaluate_all('buttons => buttons.forEach(b => b.click())')
            expect(roots[1].locator('textarea')).to_be_focused()
        restored = [url for url, online in attempts if online]
        assert len(restored) == 1 and restored[0] not in {url for url, online in attempts if not online}, attempts
    reinit(page)
    expect(button(page, 'Retry drawing')).to_have_count(0)
    expect(page.locator('.studio-sketch-board')).to_have_count(2)
    for index, root in enumerate(roots):
        expect(root.get_by_role('alert')).to_have_count(0)
        expect(root.locator('polyline')).to_have_count(saved[index].count('"],[')+1)
    fit(page)
    submitted(page, saved)
    flush(page)
    assert not errors, errors
    return page, errors


def exercise(browser, width):
    keyboard = width == 320
    page, errors = open_mixed(browser, width, keyboard, SAVED)
    area = board(page, 1)
    enter(area, '(1,1),(2,3)', 'Add line')
    added = flush(page, 1)['qn1001']
    assert '(0,0),(.01,.01)' in added and '(1,1),(2,3)' in added
    reinit(page)
    flush(page)
    button(area, 'Undo').press('Enter')
    assert flush(page, 1)['qn1001'] == SAVED[1]
    button(area, 'Redo').tap()
    assert flush(page, 1)['qn1001'] == added
    saved = submitted(page, [SAVED[0], added, SAVED[2]])
    assert not errors, errors
    page.close()
    # Reload as the other input mode, with the module unavailable again.
    page, errors = open_mixed(browser, width, not keyboard, saved)
    # A malformed board on a later question cannot invalidate the working
    # module, or the next valid question could reuse the original failed URL.
    first = page.locator('#qnwrap1000')
    second = page.locator('#qnwrap1001')
    limit = first.locator('[data-studio-sketch]').get_attribute('data-sketch-bytes')
    first.evaluate("""root => {
        const fresh = root.cloneNode(true);
        fresh.querySelector('[data-studio-sketch]').dataset.sketchBytes='';
        root.replaceWith(fresh);
    }""")
    reinit(page)
    expect(button(first, 'Retry drawing')).to_be_enabled()
    second.evaluate('root => root.replaceWith(root.cloneNode(true))')
    reinit(page)
    expect(second.locator('.studio-sketch-board')).to_have_count(1)
    expect(button(page, 'Retry drawing')).to_have_count(1)
    submitted(page, saved)
    first.locator('[data-studio-sketch]').evaluate('(box, limit) => box.dataset.sketchBytes=limit', limit)
    button(first, 'Retry drawing').press('Enter')
    expect(first.locator('textarea')).to_be_focused()
    expect(page.locator('.studio-sketch-board')).to_have_count(2)
    submitted(page, saved)
    page.close()
    assert not errors, errors


if __name__ == '__main__':
    with sync_playwright() as pw:
        name = os.getenv('BROWSER', 'chromium')
        browser = getattr(pw, name).launch()
        for width in (320, 1180):
            exercise(browser, width)
            print(name, width, 'px', 'bundle' if BUNDLE else 'retry',
                  'offline sketch preservation, autosave and grading passed')
        browser.close()
