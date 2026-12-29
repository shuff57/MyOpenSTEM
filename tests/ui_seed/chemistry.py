"""Exercise optional chemistry models using original, ungraded browser fixtures."""
import shutil
from pathlib import Path
from tempfile import TemporaryDirectory

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[2]


def number(index):
    return f'<input type="text" class="text" name="qn{index}" aria-label="Value {index}">'


def choices(index, options, kind='radio'):
    return ''.join(f'<input type="{kind}" name="qn{index}' + (f'[{j}]' if kind == 'checkbox' else '') +
                   f'" value="{j}" id="item{index}-{j}"><label for="item{index}-{j}">{text}</label>'
                   for j, text in enumerate(options))


def fixture():
    bonds = ['≡ triple', '– single', '= double']
    return f"""
      <div class="question">
        <div class="stem-chem" data-kind="balance" id="balance"
             data-equation="Ca²⁺(aq) + OH⁻(aq) → Ca(OH)₂(s)">
          {number(1)} {number(2)} {number(3)}
        </div>
        <div class="stem-chem" data-kind="balance" data-display="compare" id="totals"
             data-equation="H₂ + O₂ → H₂O">{number(4)} {number(5)} {number(6)}</div>
        <div class="stem-chem" data-kind="trace" data-equation="Co + Cl₂ → CoCl₂"
             data-elements="Co|Cl" id="trace">{number(7)} {number(8)}</div>
        <div class="stem-chem" data-kind="ions" id="ions">
          {choices(9, ['Cl⁻', 'K⁺', 'Br⁻'], 'checkbox')}
        </div>
        <div class="stem-chem" data-kind="solution" data-solute="MgCl₂" id="solution">
          {choices(10, ['Neutral atoms', 'Mg²⁺(aq) + 2Cl⁻(aq)', 'An intact solid'])}
        </div>
        <div class="stem-chem" data-kind="lewis" data-atoms="C|O" data-species="CO₂"
             data-layout="symmetric" id="lewis">
          {number(11)}
          <select name="qn12" aria-label="Bond">
            <option value="NA">Choose one</option><option value="0">≡ triple</option>
            <option value="1">– single</option><option value="2">= double</option>
          </select>
          {number(13)} {number(14)}
        </div>
        <div class="stem-chem" data-kind="lewis" data-atoms="N|N" data-species="N₂" id="radio">
          {number(15)} {choices(16, bonds)} {number(17)} {number(18)}
        </div>
        <div class="stem-chem" data-kind="lewis" data-species="H₂O" data-atoms="O"
             data-layout="hydrogen" id="hydrogen">{number(19)} {number(20)} {number(21)}</div>
        <div class="stem-chem" data-kind="geometry" data-species="H₂O" data-centers="O"
             data-model="build" id="shape">{number(22)} {number(23)} {number(24)}</div>
        <div class="stem-chem" data-kind="geometry" data-species="CF₄|SF₆" data-centers="C|S"
             id="species">{number(25)} {number(26)}</div>
        <div class="stem-chem" data-kind="pressure" data-units="atm|torr" id="pressure">
          <span class="stem-entry" data-places="3">{number(27)}</span>
          <span class="stem-entry" data-places="0">{number(28)}</span>
        </div>
        <div class="stem-chem" data-kind="manometer" data-reference="750" id="column">
          <div class="stem-axis" data-min="600" data-max="900" data-step="1" data-precision="0">
            {number(29)}
          </div>
        </div>
        <div class="stem-chem" data-kind="balloon" data-format="scientific" data-unit="L"
             id="balloon">{number(30)} {number(31)}</div>
        <div class="stem-chem" data-kind="contact" data-areas="3|6" id="area">{number(32)}</div>
        <div class="stem-chem" data-kind="gauge" data-unit="kPa" data-initial="120" id="gauge">
          <div class="stem-axis" data-min="0" data-max="240" data-step="1" data-precision="0">
            {number(33)}
          </div>
        </div>
        <div class="stem-chem" data-kind="samples" data-volumes="40|20" data-unit="psi" id="samples">
          <div class="stem-scatter" data-x="0.025|0.050" data-ymin="0" data-ymax="24" data-step="0.25"
               data-xlabel="1/V" data-ylabel="P">{number(34)} {number(35)}</div>
        </div>
        <div class="stem-chem" data-kind="trace" data-equation="2Li + Cl₂ → 2LiCl" id="checklist">
          <fieldset class="stem-case"><legend>What is conserved?</legend>
            {choices(43, ['Atom count', 'Term count'], 'checkbox')}
          </fieldset>
        </div>
        <div id="invalid">
          <div class="stem-chem" data-kind="balance" data-equation="Fe( → Fe">{number(36)} {number(37)}</div>
          <div class="stem-chem" data-kind="balance" data-equation="C + O₂ → CO₂">{number(38)}</div>
          <div class="stem-chem" data-kind="pressure" data-units="atm|km">{number(39)} {number(40)}</div>
          <div class="stem-chem" data-kind="constructor">{number(41)}</div>
          <div class="stem-chem" data-kind="lewis" data-atoms="C|O">{number(42)}</div>
        </div>
      </div>"""


def values(root):
    return root.locator('input.text').evaluate_all('els => els.map(e => e.value)')


def equations(page):
    balance = page.locator('#balance')
    assert values(balance) == ['', '', '']
    expect(balance.locator('.sc-coefficient')).to_have_text(['□'] * 3)
    expect(balance.locator('.sc-counter button').first).to_be_disabled()
    for n in (0, 1, 2):
        balance.locator('.sc-term').nth(n).tap()
        balance.get_by_role('button', name='Increase').press('Enter')
    expect(balance.locator('.sc-note')).to_contain_text('differ')
    balance.locator('.sc-term').nth(1).tap()
    balance.get_by_role('button', name='Increase').tap()
    assert values(balance) == ['1', '2', '1']
    expect(balance.locator('.sc-even')).to_have_count(4)
    expect(balance.locator('.sc-row').last.locator('.sc-n')).to_have_text(['=', '='])
    balance.locator('.sc-clear').tap()
    assert values(balance) == ['1', '', '1']
    balance.locator('input').nth(1).fill('0')
    expect(balance.locator('.sc-note')).to_contain_text('positive whole')
    balance.locator('input').nth(1).fill('2')
    expect(balance.locator('.sc-note')).to_contain_text('Both sides agree')
    balance.locator('input').nth(1).evaluate('el => el.readOnly = true')
    expect(balance.locator('.sc-counter button:enabled')).to_have_count(0)
    totals = page.locator('#totals')
    # The real player may set values without dispatching any DOM events.
    totals.locator('input').evaluate_all("""els => {
        els.forEach((e, j) => { e.value = [2, 1, 2][j]; });
        window.imathasAssess.init();
    }""")
    expect(totals.locator('.sc-n')).to_have_text(['='] * 4)
    trace = page.locator('#trace')
    trace.locator('.sc-symbol').last.tap()
    expect(trace.locator('mark')).to_have_text(['Cl₂', 'Cl₂'])
    trace.locator('.sc-counter button').first.tap()
    assert values(trace) == ['', '0']
    checklist = page.locator('#checklist')
    checklist.locator('label').first.click()
    checklist.locator('.sc-symbol').last.tap()
    expect(checklist.locator('.sc-caption')).to_have_text('Cl · 1 selected')
    expect(checklist.locator('input').first).to_be_checked()
    chip = page.locator('#ions .sc-particle').first
    chip.tap()
    expect(page.locator('#ions input').first).to_be_checked()
    page.locator('#ions label').first.click()
    expect(chip).to_have_attribute('aria-pressed', 'false')
    salt = page.locator('#solution .sc-particle').nth(1)
    expect(salt.locator('.sc-sign')).to_have_text(['2+', '−', '−'] * 2)
    salt.tap()
    expect(page.locator('#solution input').nth(1)).to_be_checked()
    expect(page.locator('#solution input:checked')).to_have_count(1)


def structures(page):
    lewis = page.locator('#lewis')
    lewis.locator('.sc-bond').first.tap()
    lewis.locator('.sc-bond').last.press('Space')
    expect(lewis.locator('select')).to_have_value('2')
    expect(lewis.locator('.sc-line:visible')).to_have_count(4)
    lewis.locator('.sc-atom').last.tap()
    lewis.locator('.sc-pair-control').first.tap()
    assert values(lewis) == ['', '0', '1']
    expect(lewis.locator('.sc-pair:visible')).to_have_count(2)
    lewis.locator('.sc-clear').tap()
    expect(lewis.locator('select')).to_have_value('NA')
    assert values(lewis) == ['', '0', '1']
    radio = page.locator('#radio')
    for value in ['1', '2', '0', '1']:
        radio.locator('.sc-bond').tap()
        expect(radio.locator('input:checked')).to_have_value(value)
    h = page.locator('#hydrogen')
    for site in (3, 0, 3):
        h.locator(f'.sc-h.sc-slot-{site}').tap()
    expect(h.locator('.sc-h.sc-slot-0')).to_have_attribute('aria-pressed', 'true')
    assert values(h) == ['', '1', '']
    shape = page.locator('#shape')
    for f in shape.locator('input').all()[:2]:
        f.fill('2')
    expect(shape.locator('.sc-lobe')).to_have_count(2)
    expect(shape.locator('.sc-stick')).to_have_count(2)
    orbit = shape.locator('.sc-orbit')
    start = orbit.inner_html()
    orbit.press('ArrowLeft')
    assert orbit.inner_html() != start
    shape.locator('.sc-rotate button').first.tap()
    assert orbit.inner_html() == start
    shape.locator('.sc-rotate button').last.tap()
    expect(shape.locator('.sc-lobe')).to_have_count(0)
    assert values(shape) == ['2', '2', '']
    species = page.locator('#species')
    species.locator('.sc-domains button').nth(2).tap()
    species.get_by_role('button', name='SF₆').tap()
    species.locator('.sc-domains button').last.tap()
    assert values(species) == ['4', '6']
    expect(species.locator('.sc-stick')).to_have_count(6)
    expect(species.locator('.sc-center-label')).to_have_text('S')

def gases(page):
    pressure = page.locator('#pressure')
    slider = pressure.get_by_role('slider')
    slider.press('ArrowRight')
    assert values(pressure) == ['0.001', '']
    pressure.locator('.sc-units button').last.tap()
    slider.press('End')
    assert values(pressure) == ['0.001', '1200']
    slider.press('Delete')
    assert values(pressure) == ['0.001', '']
    pressure.locator('input').last.fill('1700')
    expect(pressure.locator('.sc-note')).to_contain_text('Outside')
    expect(pressure.locator('input').last).to_have_value('1700')
    column = page.locator('#column')
    column.locator('input').fill('800')
    surfaces = column.locator('.sc-meniscus')
    assert float(surfaces.first.get_attribute('y1')) > float(surfaces.last.get_attribute('y1'))
    column.locator('input').fill('700')
    assert float(surfaces.first.get_attribute('y1')) < float(surfaces.last.get_attribute('y1'))
    balloon = page.locator('#balloon')
    balloon.locator('.sc-counter button').first.tap()
    balloon.locator('.sc-surface').press('Home')
    assert values(balloon) == ['1.00', '-1']
    expect(balloon.locator('.sc-note')).to_contain_text('10^(-1)')
    area = page.locator('#area')
    area.get_by_role('slider').press('PageUp')
    assert values(area) == ['10']

    gauge = page.locator('#gauge')
    gauge.scroll_into_view_if_needed()
    surface = gauge.locator('.sc-surface')
    rect = surface.bounding_box()
    x, y = rect['x'] + rect['width'] / 2, rect['y'] + rect['height'] / 3
    page.mouse.move(x, y)
    page.mouse.down()
    page.mouse.move(x - 25, y)
    assert values(gauge) == ['']
    page.keyboard.press('Escape')
    page.mouse.up()
    assert values(gauge) == ['']
    page.touchscreen.tap(x, y)
    assert values(gauge) == ['120']
    gauge.locator('input').evaluate('el => el.disabled = true')
    expect(surface).to_have_attribute('aria-disabled', 'true')
    surface.press('End')
    page.touchscreen.tap(x + 40, y)
    assert values(gauge) == ['120']
    samples = page.locator('#samples')
    samples.locator('.sc-units button').last.tap()
    samples.locator('.sc-surface').press('ArrowRight')
    assert values(samples) == ['', '0.25']
    samples.locator('input').first.fill('5.5')
    expect(samples.locator('.sc-surface')).to_have_attribute('aria-valuetext', '5.5 psi')


def run(page, path, student):
    layout = 'id="app" class="assess-player"' if student else 'class="questionwrap"'
    css = ('imascore.css', 'myopenstem-theme.css', 'myopenstem-paper.css', 'myopenstem-frame.css',
           'assess2/stemwidgets.css', 'assess2/vue-src/src/player.css')
    styles = ''.join(f'<link rel="stylesheet" href="{(ROOT / f).as_uri()}">' for f in css)
    path.write_text(f"""<!doctype html><meta charset="utf-8">{styles}
        <body class="stem-paper-shell"><form {layout}></form>
        <script>window.imathasAssess = {{init() {{}}}}</script>
        <script src="{(ROOT / 'javascript/stemwidgets.js').as_uri()}"
            data-chem-js="{(ROOT / 'javascript/stemchemistry.js').as_uri()}"
            data-chem-css="{(ROOT / 'assess2/stemchemistry.css').as_uri()}"></script>""", encoding='utf-8')
    page.goto(path.as_uri())
    assert not page.evaluate('Boolean(window.stemChemistry)')
    initial = page.evaluate("""html => {
        const form = document.querySelector('form');
        form.onsubmit = e => { e.preventDefault(); throw Error('Unexpected submit'); };
        form.innerHTML = html;
        return [...new FormData(form)];
    }""", fixture())
    expect(page.locator('.sc-model')).to_have_count(17)
    expect(page.locator('#invalid .sc-model')).to_have_count(0)
    expect(page.locator('#invalid input:visible')).to_have_count(7)
    page.evaluate('window.imathasAssess.init()')
    assert page.evaluate("[...new FormData(document.querySelector('form'))]") == initial
    expect(page.locator('script[src*="stemchemistry"]')).to_have_count(1)
    expect(page.locator('link[href*="stemchemistry"]')).to_have_count(1)
    expect(page.locator('.sc-model [name], .sc-model button:not([type=button])')).to_have_count(0)
    equations(page)
    structures(page)
    gases(page)
    for width in (1280, 320):
        page.set_viewport_size({'width': width, 'height': 960})
        assert page.evaluate('document.documentElement.scrollWidth') <= width
        clipped = page.locator('.sc-model button:visible, .sc-pair:visible').evaluate_all("""els =>
            els.filter(e => {
                const b = e.getBoundingClientRect();
                return b.left < 0 || b.right > innerWidth ||
                    (e.tagName === 'BUTTON' && (b.width < 43 || b.height < 43));
            }).map(e => e.className)""")
        assert not clipped, clipped


if __name__ == '__main__':
    with TemporaryDirectory() as tmp, sync_playwright() as p:
        browser = p.chromium.launch(executable_path=shutil.which('google-chrome') or shutil.which('chromium'))
        page = browser.new_page(has_touch=True)
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.set_default_timeout(5000)
        for student in (True, False):
            run(page, Path(tmp) / 'examples.html', student)
            assert not errors, errors
        browser.close()
    print('Chemistry inputs, selection, restore, motion, keyboard, touch and fallback passed')
