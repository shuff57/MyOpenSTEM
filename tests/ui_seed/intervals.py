"""Pointer, keyboard, restore and sampling checks using only synthetic fields."""
import shutil
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

from probability import picks

ROOT = Path(__file__).resolve().parents[2]


def setup(page):
    page.set_content(f"""
      <div id="app" class="assess-player"><form class="question">
        <div class="stem-interval" id="range" data-min="-5" data-max="5" data-step="0.1" data-bounds="example">
          <div>Lower <input type="text" name="lo"></div><div>Upper <input type="text" name="hi"></div>
        </div>
        <div class="stem-density" data-kind="normal" data-bounds="example">
          {picks(['Middle', 'Right', 'Left'], 'area', 'radio')}
        </div>
        <div class="stem-interval" id="fine" data-min="0" data-max="1" data-step="0.00001"
          data-kind="normal" data-mean="0.5" data-sd="0.2" data-n="4">
          <div>Lower <input type="text" name="a"></div><div>Upper <input type="text" name="b"></div>
        </div>
        <div class="stem-interval" id="estimate" data-min="10" data-max="20" data-step="0.1" data-mode="estimate">
          <div>Center <input type="text" name="center"></div><div>Margin <input type="text" name="margin"></div>
        </div>
        <div class="stem-axis" id="distance" data-precision="1" data-min="-5" data-max="5" data-step="0.1"
          data-marker="0" data-kind="t" data-df="12" data-mode="distance">
          <div>Critical value <input type="text" name="cut"></div>
        </div>
        <div class="stem-axis" data-precision="1" data-min="0" data-max="500" data-step="1">
          <div>Prediction <input type="text" name="guess"></div>
        </div>
        <div class="stem-coverage" data-level="95"></div>
        <div id="invalid">
          <div class="stem-interval" data-min="1" data-max="2" data-step="0.3">
            <input type="text"><input type="text">
          </div>
          <div class="stem-interval" data-min="0" data-max="1" data-step="0.01">
            <input type="text" data-mq="1"><input type="text">
          </div>
          <div class="stem-coverage" data-level="0"></div>
        </div>
      </form></div>""")
    page.add_style_tag(path=ROOT / 'assess2/stemwidgets.css')
    page.evaluate("""() => {
        window.imathasAssess = {init() {
            document.querySelector('[name=lo]').value = '-1.5';
            document.querySelector('[name=hi]').value = '2.5';
        }};
        window.changes = [];
        document.addEventListener('change', e => {
            const f = e.target;
            changes.push([f.name, f.value, f.dataset.lastval]);
        });
        document.addEventListener('submit', e => { e.preventDefault(); throw Error('unexpected submit'); });
    }""")
    page.add_script_tag(path=ROOT / 'javascript/stemwidgets.js')
    expect(page.locator('#range .stem-editor')).to_have_count(1)
    expect(page.locator('#invalid [data-stem]')).to_have_count(0)
    expect(page.locator('#invalid input:visible')).to_have_count(4)


def point(widget, fraction):
    widget.scroll_into_view_if_needed()
    line = widget.locator('.stem-baseline').first.bounding_box()
    return line['x'] + line['width'] * fraction, line['y'] - 20


def bounds(page):
    r = page.locator('#range')
    lo, hi = r.locator('input').all()
    labels = page.locator('.stem-density svg text')
    expect(labels).to_have_text(['Lower', 'Upper'])
    expect(r.locator('circle:visible')).to_have_count(0)
    expect(lo).to_have_value('')
    page.mouse.move(*point(r, .8))
    page.mouse.down()
    page.mouse.move(*point(r, .2))
    expect(r.locator('.stem-end strong')).to_have_text(['-3', '3'])
    assert page.evaluate('changes') == []  # No autosave while dragging.
    page.mouse.up()
    expect(labels).to_have_text(['-3', '3'])
    assert page.evaluate('changes') == [['lo', '-3', ''], ['hi', '3', '']]
    r.evaluate("el => el.addEventListener('pointerdown', e => window.dragId = e.pointerId, {once:true})")
    page.mouse.move(*point(r, .2))
    page.mouse.down()
    page.mouse.move(*point(r, .4))
    r.locator('svg').dispatch_event('pointercancel', {'pointerId': page.evaluate('window.dragId')})
    page.mouse.up()
    expect(lo).to_have_value('-3')
    expect(r.locator('.stem-end strong')).to_have_text(['-3', '3'])
    r.get_by_role('button', name='Clear').tap()
    assert page.evaluate('changes.slice(-2)') == [['lo', '', '-3'], ['hi', '', '3']]
    page.touchscreen.tap(*point(r, .3))
    page.touchscreen.tap(*point(r, .6))
    expect(lo).to_have_value('-2')
    expect(hi).to_have_value('1')
    lo.fill('3.025')
    expect(r.locator('.stem-range-warning')).to_contain_text('greater')
    expect(hi).to_have_value('1')
    expect(labels).to_have_text(['Lower', 'Upper'])
    lo.fill('-1e2')
    expect(r.locator('.stem-range-warning')).to_contain_text('outside')
    lo.fill('-')
    expect(r.locator('circle:visible')).to_have_count(1)
    page.evaluate('imathasAssess.init()')
    expect(labels).to_have_text(['-1.5', '2.5'])
    expect(r.locator('.stem-editor')).to_have_count(1)
    page.locator('.stem-region').nth(1).tap()
    expect(page.locator('#area0')).to_be_checked()
    lo.evaluate("e => { e.readOnly = true; e.classList.add('ansgrn'); }")
    expect(r.locator('.stem-end').first).to_be_disabled()
    expect(r.locator('circle.stem-grn')).to_have_count(1)
    r.locator('.stem-clear').click()
    expect(lo).to_have_value('-1.5')
    expect(hi).to_have_value('')
    hi.evaluate('e => { e.disabled = true; }')
    expect(r.locator('.stem-more')).to_be_disabled()
    page.touchscreen.tap(*point(r, .9))
    expect(hi).to_have_value('')


def fine_entry(page):
    r = page.locator('#fine')
    low, high = r.locator('input').all()
    a, b = r.locator('.stem-end').all()
    low.fill('0.12345')
    high.fill('0.89012')
    high.press('Tab')
    before = page.evaluate('changes.length')
    r.locator('.stem-grip circle').first.tap()
    expect(low).to_have_value('0.12345')
    expect(a).to_have_attribute('aria-pressed', 'true')
    assert page.evaluate('changes.length') == before
    low.fill('0.50001')
    high.fill('0.50001')
    # Even coincident handles remain individually selectable.
    b.press('ArrowRight')
    expect(high).to_have_value('0.50002')
    a.press('ArrowLeft')
    expect(low).to_have_value('0.5')
    b.press('PageUp')
    expect(high).to_have_value('0.50012')
    r.locator('.stem-less').click()
    expect(high).to_have_value('0.50011')
    for _ in range(4):
        r.locator('.stem-zoom').click()
    expect(r.locator('.stem-zoom')).to_be_disabled()
    page.touchscreen.tap(*point(r, .75))
    expect(high).to_have_value('0.50021')
    r.locator('.stem-full').click()
    a.press('Home')
    b.press('End')
    expect(low).to_have_value('0')
    expect(high).to_have_value('1')
    assert r.locator('.stem-shaded').get_attribute('d').endswith('Z')
    low.fill('1.2')
    expect(r.locator('.stem-shaded')).to_have_attribute('d', '')


def symmetric(page):
    r = page.locator('#estimate')
    page.touchscreen.tap(*point(r, .5))
    expect(r.locator('[name=center]')).to_have_value('15')
    expect(r.locator('[name=margin]')).to_have_value('')
    page.touchscreen.tap(*point(r, .1))
    expect(r.locator('[name=margin]')).to_have_value('4')
    expect(r.locator('circle:visible')).to_have_count(3)
    r.locator('.stem-end').last.press('End')
    expect(r.locator('.stem-range-warning')).to_contain_text('beyond')
    r = page.locator('#distance')
    page.touchscreen.tap(*point(r, .25))
    expect(r.locator('input')).to_have_value('2.5')
    expect(r.locator('circle:visible')).to_have_count(2)
    page.touchscreen.tap(*point(r, .9))
    expect(r.locator('input')).to_have_value('4')
    r.locator('.stem-end').press('End')
    expect(r.locator('input')).to_have_value('5')


def simulate(page):
    prediction = page.locator('[name=guess]')
    prediction.fill('432')
    sim = page.locator('.stem-coverage[data-stem]')
    expect(sim.locator('.stem-sim-chart')).to_be_hidden()
    # Reproducible standardized mean of 2.1, inside 99% but outside 95%.
    page.evaluate("""() => {
        let n = 0;
        Math.random = () => (++n % 2 ? 1 - Math.exp(-(2.1**2) / 2) : 0);
    }""")
    sim.get_by_text('Draw 20').tap()
    expect(sim.locator('.stem-miss')).to_have_count(20)
    expect(sim.locator('.stem-sim-result')).to_contain_text('7.84')
    sim.locator('summary').click()
    expect(sim.locator('tbody tr')).to_have_count(20)
    first = sim.locator('tbody tr').first.locator('td')
    expect(first).to_have_text(['54.20', '50.28', '58.12', 'No'])
    ticks = sim.locator('svg text').all_text_contents()
    line = sim.locator('svg line').first

    def length():
        return float(line.get_attribute('x2')) - float(line.get_attribute('x1'))

    width = length()
    sim.get_by_text('99%').tap()
    expect(sim.locator('.stem-hit')).to_have_count(20)
    expect(first).to_have_text(['54.20', '49.05', '59.35', 'Yes'])
    wider = length()
    assert wider > width
    sim.get_by_text('100', exact=True).click()
    expect(sim.locator('.stem-miss')).to_have_count(20)
    assert sim.locator('svg text').all_text_contents() == ticks
    assert abs(2 * length() - wider) < 1e-6
    sim.get_by_text('Draw 100').tap()
    expect(sim.locator('.stem-sim-result')).to_contain_text('0 of 120')
    expect(sim.locator('tbody tr')).to_have_count(20)
    expect(first.last).to_have_text('No')
    page.set_viewport_size({'width': 320, 'height': 900})
    assert sim.evaluate('el => el.scrollWidth <= el.clientWidth')
    sim.get_by_text('Start over').tap()
    expect(sim.locator('.stem-sim-chart')).to_be_hidden()
    expect(sim.locator('tbody tr')).to_have_count(0)
    expect(sim.locator('details')).not_to_have_attribute('open', '')
    expect(sim.get_by_text('95%')).to_have_attribute('aria-pressed', 'true')
    expect(prediction).to_have_value('432')


if __name__ == '__main__':
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=shutil.which('google-chrome'))
        page = browser.new_page(viewport={'width': 680, 'height': 900}, has_touch=True)
        errors = []
        page.on('pageerror', lambda exc: errors.append(str(exc)))
        page.on('console', lambda msg: errors.append(msg.text) if msg.type == 'error' else None)
        page.set_default_timeout(4000)
        setup(page)
        bounds(page)
        fine_entry(page)
        symmetric(page)
        simulate(page)
        for width in (320, 390, 1280):
            page.set_viewport_size({'width': width, 'height': 900})
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        assert not errors, errors
        browser.close()
        print('Interactive intervals, precision entry, coverage and restore passed')
