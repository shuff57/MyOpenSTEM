"""Exercise interactive statistics submissions with synthetic student fields."""
import shutil
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

from probability import picks

ROOT = Path(__file__).resolve().parents[2]


def axis(name, attributes, lo=0, hi=10, step=0.1):
    return f"""<div id="{name}" class="stem-axis" data-precision="1" data-min="{lo}"
        data-max="{hi}" data-step="{step}" {attributes}>
        <div><input type="text" name="{name}"></div></div>"""


def setup(page):
    models = picks(['<span data-model="t" data-df="9">Student t</span>',
                    '<span data-model="normal" data-mean="3" data-sd="2">Normal</span>',
                    '<span data-model="scale">Other</span>'], 'distribution', 'radio')
    page.set_content(f"""
      <div id="app" class="assess-player">
      <form class="question">
        <div data-source="model">{models}</div>
        <div class="stem-tail" data-tail="hypothesis">
          {picks(['Two tails', 'Left tail', 'Right tail'], 'side', 'radio')}
        </div>
        {axis('test', 'data-kind="selected" data-model-from="model" data-shade="choice" data-tail="hypothesis"', -8, 8)}
        <span data-source="df"><input type="text" name="df"></span>
        {axis('chi', 'data-kind="chi" data-df-from="df" data-shade="right"')}
        {axis('vertical', 'data-orientation="vertical" data-marker="5"')}
        <div class="stem-marks" data-min="-4" data-max="4" data-step="0.01"
             data-inputs="first|second" data-labels="Mean|Median" data-points="-1,0,2,2"></div>
        <span data-source="second"><input type="text" name="y"></span>
        <span data-source="first"><input type="text" name="x"></span>
        <div data-source="survey">{picks(['0.5', '<span data-proportion="0.2">Pilot</span>'], 'pilot', 'radio')}</div>
        {axis('size', 'data-proportion-from="survey" data-critical="2" data-goal="5" data-compare="10"', 1, 800, 1)}
        {axis('hits', 'data-trials="20" data-faces="6" data-above="3"', 0, 20, 1)}
        <div class="stem-sampling" data-mean="5" data-sd="1" data-n="10" data-step="0.1"
             data-center="1" data-points="4,5,6">
          <div><input type="text" name="center"></div><div><input type="text" name="spread"></div>
        </div>
        <div class="stem-bins" data-edges="0|5|10|15" data-frequencies="1|2|4"></div>
        <div class="stem-observations" data-points="2,3,3,4,6"><input type="text" name="count"></div>
        <div class="stem-series" id="steps" data-type="steps" data-labels="0|1|2" data-max="1" data-step="0.01">
          <input type="text" name="step0"><input type="text" name="step1"><input type="text" name="step2">
        </div>
        <div data-source="once"><input type="text" name="observed"></div>
        <div class="stem-series" id="bars" data-type="bars" data-shared="1" data-labels="A|B|C"
             data-observed="3,@once,7" data-max="12" data-step="0.5"><input type="text" name="expected"></div>
        <div data-source="trials"><input type="text" name="n" value="500"></div>
        <div data-source="chance"><input type="text" name="p" value="0.8"></div>
        <div class="stem-events" data-view="counts" data-trials-from="trials" data-chance-from="chance">
          {picks(['398','400','397','399'], 'counts')}
        </div>
        <div class="stem-events" data-view="spinner" data-order="Red|Blue|Gold">
          {picks(['Gold','Red','Blue'], 'colors')}
        </div>
        <div class="stem-scatter" data-source="fit" data-x="1|2|3|4" data-y="3|5|7|12"
             data-refit="1" data-intercept="1" data-slope="2" data-step="0.001">
          <input type="text" name="intercept"><input type="text" name="slope">
        </div>
        {axis('radius', 'data-residuals-from="fit" data-marker="0" data-mode="distance"', -6, 6)}
      </form>
      <form class="question" id="other">
        <span data-source="df"><input type="text" name="untouched" value="27"></span>
        {axis('broken', 'data-kind="t" data-df-from="missing"')}
        {axis('bad-trial', 'data-trials="11" data-faces="6" data-below="2"')}
        <div class="stem-events" data-view="die">{picks(['1','3'], 'bad')}</div>
        <div class="stem-sampling" data-sd="0" data-mean="1" data-n="2" data-step="0.1">
          <input type="text" name="fallback">
        </div>
      </form></div>
    """)
    page.add_style_tag(path=ROOT / 'assess2/stemwidgets.css')
    page.evaluate("""() => {
      window.imathasAssess = {init() {
        for (const [name, value] of Object.entries({count: 3, step1: 0.6, intercept: 2, slope: 1})) {
          document.querySelector('input[name=' + name + ']').value = value;
        }
      }};
      document.addEventListener('submit', e => { e.preventDefault(); throw Error('unexpected submit'); });
    }""")
    page.add_script_tag(path=ROOT / 'javascript/stemwidgets.js')
    expect(page.locator('#size .stem-editor')).to_have_count(1)
    expect(page.locator('#other .stem-editor')).to_have_count(0)
    expect(page.locator('#other input[type=text]:visible')).to_have_count(4)
    expect(page.locator('#other input[type=checkbox]:visible')).to_have_count(2)


def values(page):
    return page.evaluate("""() => [...document.querySelectorAll('input')].map(
        input => [input.name, input.value, input.checked])""")


def position(locator, x, y):
    locator.evaluate("el => el.scrollIntoView({block:'center'})")
    box = locator.bounding_box()
    return box['x'] + box['width'] * x, box['y'] + box['height'] * y


def axes(page):
    test = page.locator('#test')
    line = test.locator('.stem-curve-line')
    area = test.locator('.stem-area')
    expect(line).to_have_attribute('d', '')
    test.locator('input').fill('4')
    page.locator('input#distribution1').check()
    page.locator('.stem-tail .stem-region').filter(has_text='Two tails').click()
    assert line.get_attribute('d') and area.get_attribute('d').count('M') == 2
    normal = area.get_attribute('d')
    page.locator('input#distribution0').check()
    assert area.get_attribute('d') != normal
    page.locator('input#distribution2').check()
    expect(line).to_have_attribute('d', '')
    expect(area).to_have_attribute('d', '')
    expect(test.locator('input')).to_have_value('4')

    chi = page.locator('#chi')
    chi.locator('input').fill('3')
    expect(chi.locator('.stem-curve-line')).to_have_attribute('d', '')
    page.locator('[name=df]').fill('4')
    assert chi.locator('.stem-area').get_attribute('d')
    page.locator('[name=df]').clear()
    expect(chi.locator('.stem-area')).to_have_attribute('d', '')
    expect(page.locator('[name=untouched]')).to_have_value('27')

    vertical = page.locator('#vertical')
    page.touchscreen.tap(*position(vertical.locator('svg'), .25, .5))
    expect(vertical.locator('input')).to_have_value('5')
    vertical.locator('.stem-end').press('ArrowUp')
    expect(vertical.locator('input')).to_have_value('5.1')

    marks = page.locator('.stem-marks')
    marks.locator('.stem-end').first.press('Home')
    expect(page.locator('[name=x]')).to_have_value('-4')
    expect(page.locator('[name=y]')).to_have_value('')
    marks.locator('.stem-end').last.click()
    page.touchscreen.tap(*position(marks.locator('.stem-grip circle').first, .5, .5))
    expect(page.locator('[name=y]')).to_have_value('-4')
    page.locator('[name=x]').evaluate('el => el.readOnly = true')
    expect(marks.locator('.stem-end').first).to_be_disabled()
    marks.locator('.stem-more').click()
    expect(page.locator('[name=y]')).to_have_value('-3.99')
    marks.locator('.stem-clear').click()
    expect(page.locator('[name=x]')).to_have_value('-4')
    expect(page.locator('[name=y]')).to_have_value('')


def simulations(page):
    plan = page.locator('#size')
    plan.locator('input').fill('400')
    expect(plan.locator('.stem-curve-line')).to_have_attribute('d', '')
    page.locator('#pilot0').check()
    expect(plan.locator('.stem-planning-note strong')).to_have_text('Margin ≈ 5 percentage points')
    page.locator('#pilot1').check()
    expect(plan.locator('.stem-planning-note strong')).to_have_text('Margin ≈ 4 percentage points')
    expect(plan.locator('input')).to_have_value('400')
    for selector, prediction, result in [('#hits', '0', 'Runs 50'), ('.stem-sampling', '0.3', 'Samples 100')]:
        root = page.locator(selector).first
        run = root.locator('.stem-run').last
        expect(run).to_be_disabled()
        if selector == '.stem-sampling':
            root.locator('[name=center]').fill('5')
            expect(run).to_be_disabled()
        root.locator('input').last.fill(prediction)
        before = values(page)
        run.click()
        expect(root.locator('.stem-experiment-results')).to_contain_text(result)
        assert root.locator('.stem-trial-bin').count()
        root.locator('.stem-reset').click()
        expect(root.locator('.stem-trial-bin')).to_have_count(0)
        assert values(page) == before
        root.locator('.stem-clear').click()
        expect(run).to_be_disabled()

    bins = page.locator('.stem-bins')
    before = values(page)
    bins.locator('.stem-bin').first.click()
    bins.locator('summary').click()
    expect(bins.locator('.stem-bin-choice').first).to_have_attribute('aria-pressed', 'true')
    bins.locator('.stem-bin-choice').last.press('Space')
    expect(bins.locator('.stem-bin').last).to_have_attribute('aria-pressed', 'true')
    bins.locator('.stem-clear').click()
    expect(bins.locator('[aria-pressed=true]')).to_have_count(0)
    assert values(page) == before

    obs = page.locator('.stem-observations')
    obs.locator('summary').click()
    for button in obs.locator('details button').all()[1:3]:
        button.click()
    expect(obs.locator('input')).to_have_value('2')
    expect(obs.locator('svg circle.stem-complete')).to_have_count(2)
    obs.locator('input').fill('4')
    expect(obs.locator('svg circle.stem-complete')).to_have_count(0)
    expect(obs.locator('.stem-selection-size')).to_contain_text('Only the count is saved')
    obs.locator('.stem-clear').click()
    expect(obs.locator('input')).to_have_value('')


def tables_and_events(page):
    steps = page.locator('#steps')
    page.touchscreen.tap(*position(steps.locator('svg'), .55, .46))
    expect(steps.locator('[name=step0]')).to_have_value('')
    expect(steps.locator('[name=step2]')).to_have_value('')
    height = float(steps.locator('[name=step1]').input_value())
    assert .47 < height < .53
    steps.locator('.stem-end').press('ArrowUp')
    assert abs(float(steps.locator('[name=step1]').input_value()) - height - .01) < 1e-8
    expect(steps.locator('circle.stem-closed')).to_have_count(1)
    steps.locator('[name=step1]').evaluate('el => el.disabled = true')
    steps.locator('[name=step0]').fill('0')
    steps.locator('.stem-clear').click()
    expect(steps.locator('[name=step0]')).to_have_value('')
    assert steps.locator('[name=step1]').input_value()

    bars = page.locator('#bars')
    expect(bars.locator('rect.stem-observed')).to_have_count(2)
    page.locator('[name=observed]').fill('4')
    expect(bars.locator('rect.stem-observed')).to_have_count(3)
    page.touchscreen.tap(*position(bars.locator('svg'), .8, .46))
    expect(bars.locator('input')).to_have_value('6')
    expect(bars.locator('rect.stem-height-value')).to_have_count(3)
    expect(page.locator('[name=observed]')).to_have_value('4')

    counts = page.locator('.stem-events[data-view=counts]')
    labels = counts.locator('.stem-pick')
    assert labels.all_text_contents() == ['397', '398', '399', '400']
    assert labels.last.locator('.stem-event-track > span').evaluate('b => parseFloat(b.style.height)') == 100
    labels.last.press('Space')
    expect(page.locator('#counts1')).to_be_checked()
    expect(page.locator('#counts3')).not_to_be_checked()
    page.locator('[name=p]').fill('0.1')
    expect(page.locator('#counts1')).to_be_checked()
    page.locator('#counts1').evaluate('el => el.disabled = true')
    expect(labels.last).to_be_disabled()
    wheel = page.locator('.stem-events[data-view=spinner]')
    wheel.locator('svg path').first.dispatch_event('click')
    expect(page.locator('#colors1')).to_be_checked()
    expect(wheel.locator('.stem-pick').first).to_have_attribute('aria-pressed', 'true')


def fit_and_restore(page):
    fit = page.locator('div.stem-scatter')
    before = values(page)
    fit.locator('summary').click()
    fit.locator('.stem-omit').last.click()
    expect(fit.locator('.stem-omitted')).to_have_count(1)
    assert values(page) == before
    fit.locator('.stem-end').last.press('ArrowUp')
    expect(fit.locator('[name=slope]')).to_have_value('2.001')
    expect(fit.locator('[name=intercept]')).to_have_value('')
    page.touchscreen.tap(*position(fit.locator('svg').first, .4, .4))
    assert fit.locator('[name=slope]').input_value() != '2.001'
    expect(fit.locator('[name=intercept]')).to_have_value('')
    fit.locator('.stem-clear').click()
    page.evaluate('window.imathasAssess.init()')
    expect(fit.locator('.stem-end strong')).to_have_text(['2', '1'])
    expect(page.locator('.stem-observations .stem-selection-size')).to_contain_text('Count · 3')
    expect(page.locator('.stem-observations svg circle.stem-complete')).to_have_count(0)
    expect(page.locator('#steps circle.stem-closed')).to_have_count(1)
    expect(page.locator('#radius svg circle:visible')).to_have_count(4)
    expect(page.locator('#radius input')).to_have_value('')
    assert not page.locator('svg [d*="NaN"], svg [d*="undefined"], svg [transform*="NaN"]').count()


def solution_curves(page):
    """The player can add the solution after submission, with graded fields locked."""
    before = values(page)
    pair = """
    <div class="stem-curve-pair">
      <div class="stem-density" data-kind="normal" data-label="One" data-mean="4" data-sd="2"
           data-cuts="3|5" data-shade="middle">
        <p class="stem-plot-alt">One value, between 3 and 5.</p></div>
      <div class="stem-density" data-kind="normal" data-label="Mean of four" data-mean="4" data-sd="1"
           data-cuts="3|5" data-shade="tails">
        <p class="stem-plot-alt">A mean, outside 3 to 5.</p></div>
    </div>"""
    page.locator('form.question').first.evaluate("""(form, markup) => {
        form.insertAdjacentHTML('beforeend', markup);
        form.addEventListener('change', () => {throw Error('solution changed a response');});
        form.addEventListener('input', () => {throw Error('solution edited a response');});
    }""", '<div class="stem-walkthrough">' + pair + pair.replace('data-sd="1"', 'data-sd="0"') + '</div>')
    good, bad = page.locator('.stem-curve-pair').all()
    buttons = good.get_by_role('button')
    expect(buttons).to_have_text(['One', 'Mean of four'])
    expect(buttons.first).to_have_attribute('aria-pressed', 'true')
    expect(good.locator('.stem-plot-alt:visible')).to_have_text('One value, between 3 and 5.')
    expect(good.locator('.stem-shaded:visible')).to_have_count(1)
    assert good.evaluate("""p => {
      const plots = [...p.querySelectorAll('.stem-density')];
      const cuts = el => [...el.querySelectorAll('.stem-cutoff')].map(x => x.getAttribute('x1')).join();
      return cuts(plots[0]) === cuts(plots[1]) && [...p.querySelectorAll('button')].every((b, i) =>
        b.type === 'button' && document.getElementById(b.getAttribute('aria-controls')) === plots[i] &&
        document.getElementById(b.getAttribute('aria-describedby')) === plots[i].querySelector('.stem-plot-alt'));
    }""")
    buttons.last.press('Space')
    expect(buttons.last).to_have_attribute('aria-pressed', 'true')
    expect(good.locator('.stem-shaded:visible')).to_have_count(2)
    expect(good.locator('.stem-plot-alt:visible')).to_have_text('A mean, outside 3 to 5.')
    buttons.first.tap()
    expect(buttons.first).to_have_attribute('aria-pressed', 'true')
    expect(bad.locator('button, svg')).to_have_count(0)
    expect(bad.locator('.stem-plot-alt:visible')).to_have_count(2)
    assert before == values(page)


def check(browser):
    page = browser.new_page(viewport={'width': 650, 'height': 900}, has_touch=True)
    errors = []
    page.on('pageerror', lambda exc: errors.append(str(exc)))
    page.on('console', lambda msg: errors.append(msg.text) if msg.type == 'error' else None)
    page.set_default_timeout(4000)
    setup(page)
    axes(page)
    simulations(page)
    tables_and_events(page)
    fit_and_restore(page)
    solution_curves(page)
    for width in (320, 390, 1280):
        page.set_viewport_size({'width': width, 'height': 900})
        page.evaluate('() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)))')
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
    assert not errors, errors
    page.close()


if __name__ == '__main__':
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=shutil.which('google-chrome'))
        check(browser)
        browser.close()
        print('Interactive statistics, sampling, event and linked response checks passed')
