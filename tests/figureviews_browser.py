"""Run the actual student question and its extracted script offline."""
import json
import os
from pathlib import Path
from subprocess import check_output
from playwright.sync_api import sync_playwright


def mount(page, case, prefill=None):
    page.set_content('<base href="https://classroom.invalid/">' + case['html'])
    if prefill is not None:
        page.locator('#qn0').fill(prefill)
    page.evaluate("""scripts => {
        window.initstack = [];
        window.events = [];
        for (const type of ['input','change']) {
            document.addEventListener(type, e => events.push([type,e.target.value]));
        }
        for (let i=0; i<2; i++) {
            scripts.forEach(s => window.eval(s));
            while (initstack.length) initstack.shift()();
        }
    }""", case['js'])
    assert page.locator('.fv-panel:visible').count() == 1
    assert page.locator('.fv-panel:visible img').evaluate('im => im.naturalWidth > 0')
    assert page.evaluate('window.events') == []
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')


def inspect_locked(page, data, with_slider):
    # The last three real drawings share a frame. The leaf has another shape.
    mount(page, data['sliderMax' if with_slider else 'many'])
    page.evaluate("()=>Promise.all([...document.querySelectorAll('.fv-panel img')].map(im=>im.decode()))")
    button = lambda name: page.get_by_role('button', name=name, exact=True)
    response = page.locator('#qn0')
    response.evaluate('e => {e.readOnly=true}')
    pane = page.locator('.fv-panel:visible .fv-window')
    position = lambda: pane.evaluate('p=>[p.scrollLeft,p.scrollTop]')

    def view(number):
        if with_slider:
            page.get_by_role('slider').press({1:'Home', 7:'ArrowLeft', 8:'End'}[number])
        else:
            button('Figure '+str(number)).tap()
        assert pane.get_attribute('aria-label') == 'Enlarged figure '+str(number)
        if number != 8:
            assert button('Choose figure '+str(number)).is_disabled()

    button('Zoom in').press('Enter')
    assert min(position()) > 0
    pane.evaluate('e => e.scrollTo(175,135)')
    view(7)
    assert position() == [175,135]
    view(1)
    assert position() != [175,135]
    pane.evaluate('e => e.scrollTo(80,100)')
    summary = page.locator('.fv-description summary')
    summary.press('Enter')
    description = page.locator('.fv-description p')
    assert description.text_content() == pane.locator('img').get_attribute('alt')
    assert '<script>' in description.inner_text() and not description.locator('*').count()
    view(8)
    assert position() == [175,135]
    assert description.text_content() == pane.locator('img').get_attribute('alt')
    view(1)
    assert position() == [80,100]
    # Reflow and text magnification must keep the reader inside the question.
    page.evaluate("document.documentElement.style.fontSize='24px'")
    page.set_viewport_size(dict(width=480,height=350))
    page.evaluate('()=>new Promise(done=>requestAnimationFrame(()=>requestAnimationFrame(done)))')
    assert pane.evaluate("""p=>p.scrollWidth>p.clientWidth && p.clientHeight>=90 &&
        p.clientHeight<innerHeight && document.documentElement.scrollWidth<=innerWidth""")
    pane.press('Escape')
    assert button('Zoom in').evaluate('e=>e===document.activeElement')
    assert position() == [0,0]
    button('Zoom in').tap()
    page.emulate_media(media='print')
    assert not summary.is_visible()
    assert page.locator('.fv-window:visible').count() == 8
    assert page.locator('.fv-window').evaluate_all('areas=>areas.every(p=>p.scrollWidth<=p.clientWidth+1 && p.scrollHeight<=p.clientHeight+1)')
    assert response.input_value() == '8' and page.evaluate('window.events') == []


def run():
    example = Path(__file__).with_name('figureviews_question.php')
    data = json.loads(check_output([os.environ.get('PHP_BIN', 'php'), str(example), '--browser']))
    with sync_playwright() as p:
        b = getattr(p,os.environ.get('BROWSER','chromium')).launch()
        errors = []
        for width in (320, 960):
            page = b.new_page(viewport={'width': width, 'height': 840}, has_touch=True)
            page.on('pageerror', lambda err: errors.append(str(err)))
            page.route('**/*', lambda r: r.fulfill(
                path=data['images'][Path(r.request.url).stem], content_type='image/png'))
            mount(page, data['fresh'])
            button = lambda name: page.get_by_role('button', name=name, exact=True)
            answer = page.locator('#qn0')
            visible = page.locator('.fv-head strong')
            slider = page.get_by_role('slider', name='Preview a figure')
            assert slider.count() == 0
            assert 'A & B, "cuticle"' in page.locator('.fv-panel:visible img').get_attribute('alt')
            assert page.locator('script').count() == 0
            assert answer.input_value() == ''
            button('Figure 1').press('ArrowRight')
            assert visible.inner_text() == 'Figure 2 of 4' and answer.input_value() == ''
            button('Choose figure 2').press('Enter')
            assert answer.input_value() == '2'
            assert page.evaluate('window.events') == [['input', '2'], ['change', '2']]
            button('Figure 3').tap()
            assert answer.input_value() == '2'
            assert 'figure 2' in page.get_by_role('status').inner_text()
            button('Choose figure 3').tap()
            assert answer.input_value() == '3'
            button('Zoom in').tap()
            assert page.locator('.fv-panel:visible .fv-window').evaluate('el => el.scrollWidth > el.clientWidth')
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            button('Fit to width').tap()
            button('Clear answer').tap()
            assert answer.input_value() == ''
            answer.fill('4')
            assert visible.inner_text() == 'Figure 4 of 4'
            answer.fill('0')
            assert '1 to 4' in page.get_by_role('status').inner_text()
            mount(page, data['saved'])
            assert visible.inner_text() == 'Figure 3 of 4' and answer.input_value() == '3'
            mount(page, data['saved'], '')
            assert visible.inner_text() == 'Figure 1 of 4' and answer.input_value() == ''
            assert button('Clear answer').is_disabled() and button('Choose figure 1').is_enabled()
            mount(page, data['saved'], '2')
            assert visible.inner_text() == 'Figure 2 of 4' and answer.input_value() == '2'
            mount(page, data['many'])
            assert visible.inner_text() == 'Figure 8 of 8'
            button('Figure 8').press('ArrowRight')
            assert visible.inner_text() == 'Figure 1 of 8' and answer.input_value() == '8'
            answer.evaluate('box => {box.readOnly=true}')
            assert button('Choose figure 1').is_disabled()
            button('Choose figure 1').dispatch_event('click')
            assert answer.input_value() == '8'
            answer.evaluate('box => {box.readOnly=false}')
            assert button('Choose figure 1').is_enabled()
            page.emulate_media(media='print')
            assert page.locator('.fv-panel:visible').count() == 8
            assert page.locator('.fv-root button:visible').count() == 0
            page.emulate_media(media='screen')
            # Without the enhancement script the numbered drawings and answer still work.
            page.set_content('<base href="https://classroom.invalid/">' + data['slider']['html'])
            assert page.locator('.fv-panel:visible strong').all_text_contents() == [
                'Figure 1', 'Figure 2', 'Figure 3', 'Figure 4']
            answer.fill('2')
            assert answer.input_value() == '2'
            mount(page, data['slider'])
            assert slider.count() == 1 and slider.input_value() == '1'
            assert 'Figure 1 of 4. Leaf section with A & B' in slider.get_attribute('aria-valuetext')
            assert page.locator('.fv-bar span').all_text_contents() == ['1','2','3','4']
            assert button('Figure 1').count() == 0
            slider.press('ArrowRight')
            assert visible.inner_text() == 'Figure 2 of 4' and answer.input_value() == ''
            assert page.evaluate('window.events') == []
            button('Choose figure 2').press('Space')
            assert answer.input_value() == '2' and button('Chosen figure 2').is_disabled()
            slider.press('End')
            assert visible.inner_text() == 'Figure 4 of 4' and answer.input_value() == '2'
            assert page.evaluate('window.events') == [['input', '2'], ['change', '2']]
            slider.tap(position={'x': 4, 'y': 22})
            assert visible.inner_text() == 'Figure 1 of 4' and answer.input_value() == '2'
            button('Choose figure 1').tap()
            assert answer.input_value() == '1'
            button('Clear answer').tap()
            assert answer.input_value() == '' and slider.input_value() == '1'
            answer.fill('4')
            assert slider.input_value() == '4' and visible.inner_text() == 'Figure 4 of 4'
            mount(page, data['sliderSaved'])
            assert slider.input_value() == answer.input_value() == '3'
            mount(page, data['sliderSaved'], '')
            assert slider.input_value() == '1' and answer.input_value() == ''
            assert button('Clear answer').is_disabled() and button('Choose figure 1').is_enabled()
            mount(page, data['sliderSaved'], '2')
            assert slider.input_value() == answer.input_value() == '2'
            mount(page, data['sliderMin'])
            slider.press('End')
            assert visible.inner_text() == 'Figure 2 of 2' and answer.input_value() == ''
            mount(page, data['sliderMax'])
            assert slider.input_value() == answer.input_value() == '8'
            answer.evaluate('box => {box.readOnly=true}')
            slider.press('Home')
            assert visible.inner_text() == 'Figure 1 of 8' and answer.input_value() == '8'
            assert button('Choose figure 1').is_disabled() and button('Clear answer').is_disabled()
            page.emulate_media(media='print')
            assert page.locator('.fv-panel:visible').count() == 8
            assert page.locator('.fv-root button:visible').count() == 0
            assert page.locator('.fv-bar:visible').count() == 0
            page.emulate_media(media='screen',reduced_motion='reduce')
            inspect_locked(page, data, width == 960)
            assert not errors, errors
            page.close()
            print('Figure views browser checks passed at', width, 'px')
        b.close()


if __name__ == '__main__':
    run()
