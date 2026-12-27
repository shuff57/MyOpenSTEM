"""Exercise the statistics controls with the real stylesheet and no private question data."""
import shutil
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

from probability import picks

ROOT = Path(__file__).resolve().parents[2]


def markup():
    two = ['Right', 'Left']
    three = ['Middle', 'Right', 'Left']
    caption = '<span class="stem-plot-alt">The data in the table.</span>'
    points = 'data-x="0|2|4" data-y="2|4|7" data-ymin="0" data-ymax="10"'
    return f"""
      <div class="question">
        <div id="normal" class="stem-density" data-cuts="0">
          <div id="qnwrap1000" role="radiogroup" aria-label="First area">
            {picks(two, 'area', 'radio')}
          </div>
        </div>
        <div id="both" class="stem-density" data-kind="uniform" data-min="-1" data-max="2"
          data-cuts="0|1">{picks(three, 'regions')}</div>
        <div class="stem-tail" data-kind="t" data-df="8">
          {picks(['Two tails', 'Right tail', 'Left tail'], 'tails', 'radio')}</div>
        <div class="stem-density" data-kind="f" data-df="4" data-df2="6"
          data-cuts="0.25|2" data-shade="tails">{caption}</div>
        <div class="stem-density" data-kind="chi" data-df="1"
          data-cuts="0.7" data-shade="right">{caption}</div>
        <div class="stem-density" data-kind="chi" data-df="2">{caption}</div>
        <div class="stem-density" data-kind="exponential" data-rate="0.25"
          data-cuts="3|4" data-shade="middle">{caption}</div>
        <div class="stem-axis" data-min="-2" data-max="2" data-step="0.1">
          <div>Location <input type="text" name="axis"></div></div>
        <div class="stem-interval">
          <div>Lower <input type="text" name="lo" aria-label="First endpoint"></div>
          <div>Upper <input type="text" name="hi"></div>
        </div>
        <div class="stem-scatter" id="given" {points} data-intercept="2" data-slope="1">{caption}</div>
        <div class="stem-scatter" id="fit" {points}>
          <div>Intercept <input type="text" name="a"></div>
          <div>Slope <input type="text" name="b"></div>
        </div>
        <div class="stem-scatter" id="place" data-x="0|2|4" data-xmin="0" data-xmax="4"
            data-ymin="-2" data-ymax="8" data-step="0.5" data-ylabel="Height">
          <div>First <input type="text" name="one"></div>
          <div>Second <input type="text" name="two"></div>
          <div>Third <input type="text" name="three" readonly></div>
        </div>
        <div id="invalid">
          <div class="stem-density" data-cuts="1|1">{picks(three, 'same')}</div>
          <div class="stem-density" data-cuts="|-2">{picks(three, 'blank')}</div>
          <div class="stem-density" data-cuts="2">{picks(['Left', 'Other'], 'bad')}</div>
          <div class="stem-density" data-kind="uniform" data-min="" data-max="5">{caption}</div>
          <div class="stem-axis" data-min="0" data-max="2" data-step="0.3"><input type="text"></div>
          <div class="stem-interval"><input type="text"></div>
          <div class="stem-scatter" {points} data-intercept="0" data-slope=" ">{caption}</div>
          <div class="stem-scatter" data-x="0|0" data-ymin="0" data-ymax="4" data-step="1">
            <input type="text"><input type="text"></div>
          <div class="stem-scatter" data-x="1|2" data-y="1|2|3">{caption}</div>
        </div>
        <div id="narrow" style="max-width:290px">
          <table class="stem-contingency"><tr>
            <th style="min-width:8em">Group</th><th>One</th><th>Two</th><th>Three</th><th>Four</th></tr>
            <tr><th>Totals</th>
              {('<td><input type="text" style="width:25ch">'
                '<span class="keywrap"><button class="keybtn">Show answer</button></span></td>') * 4}
            </tr>
          </table>
          <ul class="nomark">
            <li><input type="radio" name="chart" id="chart1"><label for="chart1">
              <svg data-noexplore="1" data-script="" width="370" height="185"
                style="width:370px;height:185px"></svg></label></li>
            <li><input type="radio" name="chart" id="chart2"><label for="chart2">
              <svg data-noexplore="1" data-script="" width="370" height="185" viewBox="0 0 80 40"
                style="width:80px;height:40px"></svg></label></li>
          </ul>
          <svg data-script="" id="explorable" width="100" height="100"></svg>
        </div>
      </div>"""


def coords(svg, x, y):
    svg.scroll_into_view_if_needed()
    rect = svg.bounding_box()
    _, _, w, h = map(float, svg.get_attribute('viewBox').split())
    return rect['x'] + x * rect['width'] / w, rect['y'] + y * rect['height'] / h


def areas(page):
    normal = page.locator('#normal')
    expect(normal.locator('.stem-regions')).to_have_attribute('aria-label', 'First area')
    left, right = (normal.get_by_role('button', name=s, exact=True) for s in ['Left', 'Right'])
    expect(left).to_have_attribute('aria-pressed', 'true')
    expect(normal.locator('.stem-area').first).to_have_class('stem-area stem-shaded')
    height = normal.locator('.stem-regions').bounding_box()['height']
    page.touchscreen.tap(*coords(normal.locator('svg'), 298, 112))
    expect(page.locator('#area0')).to_be_checked()
    expect(left).to_have_attribute('aria-pressed', 'false')
    expect(right).to_have_attribute('aria-pressed', 'true')
    assert normal.locator('.stem-regions').bounding_box()['height'] == height
    left.press('Space')
    expect(page.locator('#area1')).to_be_checked()
    assert page.evaluate('changes') == ['area', 'area']
    # The player attaches the overall mark to the group for multiple choice.
    page.locator('#qnwrap1000').evaluate("""el => {
        el.classList.add('ansgrn');
        el.insertAdjacentHTML('beforeend', '<span class="sr-only scoremarker">Correct</span>');
    }""")
    expect(normal.locator('.scoremarker')).to_have_css('position', 'static')
    page.locator('#area0, #area1').evaluate_all("""els => els.forEach(el => {
        el.disabled = true; el.classList.add('ansgrn');
    })""")
    expect(left).to_be_disabled()
    expect(left).to_have_class('stem-region stem-grn stem-disabled')
    page.touchscreen.tap(*coords(normal.locator('svg'), 298, 112))
    expect(page.locator('#area1')).to_be_checked()

    both = page.locator('#both')
    both.get_by_role('button', name='Right').tap()
    both.get_by_role('button', name='Left').press('Enter')
    expect(both.locator('input:checked')).to_have_count(2)
    expect(both.locator('.stem-shaded')).to_have_count(2)
    expect(both.locator('.stem-area').nth(1)).to_have_class('stem-area')
    both.get_by_role('button', name='Right').tap()
    expect(both.locator('.stem-shaded')).to_have_count(1)
    tails = page.locator('.stem-tail')
    expect(tails.locator('.stem-region svg')).to_have_count(3)
    expect(tails.locator('.stem-shaded')).to_have_count(4)
    tails.get_by_role('button', name='Two tails').press('Space')
    expect(page.locator('#tails0')).to_be_checked()
    expect(page.locator('[data-shade] .stem-shaded')).to_have_count(4)
    expect(page.locator('[data-shade] button')).to_have_count(0)
    # A four-df numerator starts at zero height. A two-df chi-square starts at its peak.
    assert page.locator('[data-kind=f] .stem-area').first.get_attribute('d').startswith('M34 142L')
    assert page.locator('[data-df="2"] .stem-area').get_attribute('d').startswith('M34 14L')


def scales(page):
    axis = page.locator('.stem-axis svg')
    field = page.locator('[name=axis]')
    expect(axis.locator('g text')).to_have_text('-0.6')
    page.mouse.move(*coords(axis, 34, 54))
    page.mouse.down()
    page.mouse.move(*coords(axis, 210, 54))
    expect(field).to_have_value('-0.6')
    expect(axis.locator('g text')).to_have_text('0')
    page.mouse.up()
    expect(field).to_have_value('0')
    page.touchscreen.tap(*coords(axis, 386, 54))
    expect(field).to_have_value('2')
    field.fill('-4')
    expect(axis.locator('g')).to_be_hidden()
    field.fill('1e')
    expect(axis.locator('g')).to_be_hidden()
    field.fill('+2e-1')
    expect(axis.locator('g text')).to_have_text('0.2')
    field.fill('0.2')
    expect(axis.locator('g text')).to_have_text('0.2')
    field.evaluate("el => { el.readOnly = true; }")
    page.touchscreen.tap(*coords(axis, 34, 54))
    expect(field).to_have_value('0.2')

    lo, hi = page.get_by_label('First endpoint'), page.get_by_label('Upper bound')
    lo.fill('3')
    hi.fill('-1')
    expect(page.get_by_role('status')).to_contain_text('greater')
    expect(page.locator('.stem-band.stem-complete')).to_have_count(0)
    lo.fill('-2')
    expect(page.get_by_role('status')).to_be_empty()
    expect(page.locator('.stem-band.stem-complete')).to_have_count(1)
    expect(page.locator('.stem-range text')).to_have_text(['-2', '-1'])


def scatters(page):
    fixed = page.locator('#given')
    expect(fixed.locator('circle')).to_have_count(3)
    expect(fixed.locator('.stem-fit-line')).to_be_visible()
    fixed.get_by_role('button').press('Enter')
    expect(fixed.get_by_role('button', name='Show residuals', exact=True)).to_have_attribute('aria-pressed', 'true')
    # Vertical SVG segments have zero width, including nonzero residuals.
    gaps = fixed.locator('.stem-residual')
    expect(gaps).to_have_count(3)
    assert gaps.evaluate_all("els => els.every(el => getComputedStyle(el).display !== 'none')")
    assert gaps.last.evaluate('el => el.y1.baseVal.value < el.y2.baseVal.value')
    fixed.get_by_role('button').tap()
    assert gaps.evaluate_all("els => els.every(el => getComputedStyle(el).display === 'none')")
    fit = page.locator('#fit')
    expect(fit.get_by_role('button')).to_be_disabled()
    fit.locator('[name=a]').fill('5')
    fit.locator('[name=b]').fill('-2')
    line = fit.locator('.stem-fit-line')
    expect(fit.get_by_role('button')).to_be_enabled()
    assert float(line.get_attribute('y1')) < float(line.get_attribute('y2')) <= 243
    fit.locator('[name=b]').fill('0')
    assert line.get_attribute('y1') == line.get_attribute('y2')
    fit.locator('[name=a]').fill('11')
    expect(line).to_have_css('display', 'none')
    fit.locator('[name=a]').fill('')
    expect(fit.get_by_role('button')).to_be_disabled()

    plot = page.locator('#place svg')
    one, two = page.locator('[name=one]'), page.locator('[name=two]')
    page.mouse.move(*coords(plot, 80, 243))
    page.mouse.down()
    page.mouse.move(*coords(plot, 250, 16))
    expect(one).to_have_value('')
    page.mouse.up()
    expect(one).to_have_value('8')
    expect(two).to_have_value('')
    page.touchscreen.tap(*coords(plot, 250, 129.5))
    expect(two).to_have_value('3')
    page.touchscreen.tap(*coords(plot, 422, 130))
    expect(page.locator('[name=three]')).to_have_value('')
    # Cancel a drag before release. The marker must return to the saved position.
    before = plot.locator('circle').first.get_attribute('cy')
    page.mouse.move(*coords(plot, 80, 243))
    page.mouse.down()
    plot.dispatch_event('pointercancel', {'pointerId': 1})
    page.mouse.up()
    expect(one).to_have_value('8')
    expect(plot.locator('circle').first).to_have_attribute('cy', before)
    two.fill('9')
    expect(plot.locator('circle').nth(1)).to_be_hidden()


def check(page):
    page.set_content(markup())
    page.add_style_tag(path=ROOT / 'assess2/stemwidgets.css')
    page.evaluate("""() => {
        window.imathasAssess = {init() {
            document.querySelector('#area1').checked = true;
            document.querySelector('[name=axis]').value = '-0.6';
        }};
        window.changes = [];
        document.addEventListener('change', e => changes.push(e.target.name));
    }""")
    page.add_script_tag(path=ROOT / 'javascript/stemwidgets.js')
    page.evaluate('imathasAssess.init()')
    areas(page)
    scales(page)
    scatters(page)
    expect(page.locator('#invalid svg')).to_have_count(0)
    expect(page.locator('#invalid label').first).to_be_visible()
    expect(page.locator('svg [d*="NaN"],svg [d*="Infinity"]')).to_have_count(0)
    page.locator('#fit').evaluate("""el => el.outerHTML =
        '<div id="fit" class="stem-scatter" data-x="0|2" data-y="3|4"></div>'""")
    expect(page.locator('#fit circle')).to_have_count(2)
    page.evaluate('imathasAssess.init()')
    expect(page.locator('.stem-axis svg')).to_have_count(1)
    expect(page.locator('.stem-axis g text')).to_have_text('-0.6')
    charts = page.locator('#narrow label svg')
    expect(charts.first).to_have_attribute('viewBox', '0 0 370 185')
    expect(charts.last).to_have_attribute('viewBox', '0 0 80 40')
    assert page.locator('#explorable').get_attribute('viewBox') is None
    for width in (320, 390, 1280):
        page.set_viewport_size({'width': width, 'height': 844})
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        graph = charts.first.bounding_box()
        assert graph['width'] <= 290 and abs(graph['width'] - 2 * graph['height']) < 1
        if width == 320:
            assert page.locator('#narrow table').bounding_box()['width'] <= 290
    page.emulate_media(media='print')
    expect(page.locator('#normal label').first).to_be_visible()
    expect(page.locator('#normal .stem-regions')).to_be_hidden()


if __name__ == '__main__':
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=shutil.which('google-chrome'))
        page = browser.new_page(viewport={'width': 390, 'height': 844}, has_touch=True)
        errors = []
        page.on('pageerror', lambda exc: errors.append(str(exc)))
        page.on('console', lambda msg: errors.append(msg.text) if msg.type == 'error' else None)
        page.set_default_timeout(4500)
        check(page)
        assert not errors, errors
        browser.close()
        print('Distribution, interval and scatter plot controls passed')
