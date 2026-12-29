"""Exercise native worksheet inputs in both preview and student layouts."""
import shutil
from pathlib import Path

from playwright.sync_api import expect, sync_playwright

from distributions import coords
from probability import picks

ROOT = Path(__file__).resolve().parents[2]
SIGNS = ['&lt;', '≠', '≥', '=', '&gt;', '≤']


def statement(name, choices):
    return f"""
      <div class="stem-relation" role="group" aria-label="{name}">
        <div class="stem-expression"><b>{name}</b><span>
          <span class="stem-symbol">Parameter</span>
          <span class="stem-operator">?</span>
          <span class="stem-value">Value</span></span></div>
        <div class="group">{picks(choices, name, 'radio')}</div>
      </div>"""


def markup():
    parameters = ['<span data-asciimath="p">p</span>, proportion', '`mu`, mean']
    table = """
      <div class="stem-work">
        <table class="stem-contingency">
          <caption>Distances</caption>
          <thead><tr><th>Point</th><th>Meters</th></tr></thead>
          <tbody>""" + ''.join(
              f'<tr><th scope="row">{letter}</th><td><input type="text" name="v{i}"></td></tr>'
              for i, letter in enumerate('ABCDE')) + '</tbody></table></div>'
    return f"""
      <div id="app" class="assess-player"><div class="question">
        <div id="pair" class="stem-hypotheses">
          <div class="stem-parameter">{picks(parameters, 'parameter', 'radio')}</div>
          <div class="stem-claim"><input type="text" name="claim"></div>
          {statement('Null', SIGNS)}
          {statement('Alternative', SIGNS[::-1])}
        </div>
        <div id="fixed" class="stem-hypotheses">
          {statement('First', SIGNS)}{statement('Second', SIGNS)}
        </div>
        <div id="invalid" class="stem-hypotheses">
          {statement('Unchanged', SIGNS)}{statement('Incomplete', SIGNS[:-1])}
        </div>
        <fieldset class="stem-case"><legend>Which side?</legend>
          <div class="stem-options">{picks(['Left', 'Right'], 'side', 'radio')}</div>
          <input type="text" name="distance">
        </fieldset>
        <div class="stem-graph" data-type="box" data-labels="A|B|C|D|E"
             data-min="0" data-max="10" data-step="1">{table}</div>
        <div id="standard" class="stem-graph" data-type="box">
          {'<input type="text">' * 5}</div>
        <div class="stem-work" id="counts" style="max-width: calc(100vw - 30px)">
          <table class="stem-contingency">
            <caption>Daily counts</caption>
            <thead><tr><th scope="col">Region</th><th scope="col">Monday</th>
              <th scope="col">Tuesday</th><th scope="col">Wednesday</th></tr></thead>
            <tbody><tr><th scope="row">A</th>
              {''.join(f'<td><input type="text" class="text" style="font-size: 16px" name="qn{i}"></td>' for i in range(3))}
            </tr></tbody>
          </table>
        </div>
      </div></div>"""


def statements(page):
    pair = page.locator('#pair')
    signs = pair.locator('.stem-operator')
    claim = pair.locator('.stem-claim input')
    expect(signs).to_have_text(['?', '?'])
    expect(page.locator('#invalid .stem-signs')).to_have_count(0)
    expect(page.locator('#invalid label').first).to_be_visible()
    page.locator('#parameter0').tap()
    expect(pair.locator('.stem-symbol')).to_have_text(['p', 'p'])
    claim.fill('<b>5</b>')
    expect(pair.locator('.stem-value')).to_have_text(['<b>5</b>'] * 2)
    expect(pair.locator('.stem-value b')).to_have_count(0)
    claim.clear()
    expect(pair.locator('.stem-value')).to_have_text(['Value', 'Value'])
    equal = pair.get_by_role('radio', name='Equal to', exact=True).first
    equal.tap()
    expect(signs).to_have_text(['=', '?'])
    equal.press('ArrowRight')
    expect(signs).to_have_text(['>', '?'])
    # The transparent radio still needs a visible keyboard focus indicator.
    first = pair.locator('.stem-signs').first
    expect(first.locator('li:has(input:focus-visible)')).to_have_css('outline-style', 'solid')
    pair.get_by_role('radio', name='Less than', exact=True).last.press('Space')
    expect(signs).to_have_text(['>', '<'])
    # In forced colors the first choice must stay marked after focus moves away.
    page.emulate_media(forced_colors='active')
    expect(first.locator('input:checked + label')).to_have_css('outline-style', 'solid')
    page.emulate_media(forced_colors='none')
    assert page.evaluate('changes.filter(n => /^(Null|Alternative)$/.test(n))') == [
        'Null', 'Null', 'Alternative']
    # The player restores native values without firing input or change events.
    page.evaluate('imathasAssess.init()')
    expect(signs).to_have_text(['≥', '≠'])
    expect(pair.locator('.stem-symbol')).to_have_text(['μ', 'μ'])
    expect(pair.locator('.stem-value')).to_have_text(['4.2', '4.2'])
    expect(page.locator('#fixed .stem-value')).to_have_text(['Value', 'Value'])
    pair.locator('input').evaluate_all('els => els.forEach(e => e.disabled = true)')
    equal.tap(force=True)
    expect(signs).to_have_text(['≥', '≠'])
    # Score marks should stay out of the grid's layout.
    pair.locator('.group').first.evaluate("e => e.classList.add('ansgrn')")
    assert pair.locator('.stem-signs').first.evaluate("""ul => {
        const heights = Array.from(ul.querySelectorAll('label'), label => label.offsetHeight);
        return new Set(heights).size === 1;
    }""")


def box_plot(page):
    plot = page.locator('.stem-graph').first
    expect(page.locator('#standard .stem-hint')).to_contain_text('min')
    expect(plot.locator('.stem-hint')).to_contain_text('A')
    for i, letter in enumerate('ABCDE'):
        expect(plot.locator('input').nth(i)).to_have_accessible_name(f'{letter}, Meters')
    svg = plot.locator('svg')
    page.touchscreen.tap(*coords(svg, 22 + 318 / 10, 74))
    expect(plot.locator('input').first).to_have_value('1')
    for i, value in enumerate(['3', '4', '7', '9'], 1):
        plot.locator('input').nth(i).fill(value)
    expect(plot.locator('.stem-handle')).to_have_count(5)
    assert plot.locator('text.stem-tick').all_text_contents()[-5:] == list('ABCDE')
    page.mouse.move(*coords(svg, 22 + 318 / 10, 32))
    page.mouse.down()
    page.mouse.move(*coords(svg, 22 + 318 / 5, 32))
    page.mouse.up()
    expect(plot.locator('input').first).to_have_value('2')
    expect(plot.locator('input').nth(1)).to_have_value('3')


def layout(page):
    # Student feedback uses a background icon. It must leave the rightmost digit readable.
    page.locator('.stem-work input').evaluate_all("""inputs => inputs.forEach((e, i) => {
        e.classList.add(i % 2 ? 'ansgrn' : 'ansred');
    })""")
    for player in (True, False):
        page.locator('#app').evaluate("(e, player) => e.classList.toggle('assess-player', player)", player)
        for width in (320, 390, 768, 1280):
            page.set_viewport_size({'width': width, 'height': 880})
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), (width, player)
            # A table can fit the viewport while squeezing its first heading down to one letter per line.
            assert page.locator('#counts').evaluate("""wrap => {
                const heading = document.createRange();
                heading.selectNodeContents(wrap.querySelector('thead th'));
                return heading.getClientRects().length === 1 && wrap.scrollWidth <= wrap.clientWidth &&
                    [...wrap.querySelectorAll('input')].every(input => input.offsetWidth >= 44);
            }"""), (width, player)
            assert page.locator('.stem-work input').evaluate_all("""inputs => inputs.every(e => {
                const style = getComputedStyle(e);
                const textTop = (e.clientHeight - parseFloat(style.fontSize) +
                    parseFloat(style.paddingTop) - parseFloat(style.paddingBottom)) / 2;
                return style.backgroundPositionY === '0%' && parseFloat(style.backgroundSize) <= textTop;
            })"""), (width, player)
            assert page.locator('#pair .stem-signs li').evaluate_all("""items => items.every(li => {
                const input = li.querySelector('input').getBoundingClientRect();
                const label = li.querySelector('label').getBoundingClientRect();
                return input.height >= 44 && input.width >= 44 &&
                    Math.abs(input.left - label.left) < 1 && Math.abs(input.width - label.width) < 1;
            })"""), (width, player)
            cols = page.locator('#pair .stem-signs').first.evaluate(
                "el => getComputedStyle(el).gridTemplateColumns.split(' ').length")
            assert cols == (3 if width == 320 else 6)


def check(page):
    page.set_content('<body class="stem-paper-shell">' + markup() + '</body>')
    for path in ('myopenstem-paper.css', 'assess2/stemwidgets.css', 'assess2/vue-src/src/player.css'):
        page.add_style_tag(path=ROOT / path)
    page.evaluate("""() => {
        window.changes = [];
        document.addEventListener('change', e => changes.push(e.target.name));
        window.imathasAssess = {init() {
            document.querySelector('#parameter1').checked = true;
            document.querySelector('[name=claim]').value = '4.2';
            document.querySelector('#Null2').checked = true;
            document.querySelector('#Alternative4').checked = true;
        }};
    }""")
    page.add_script_tag(path=ROOT / 'javascript/stemwidgets.js')
    statements(page)
    box_plot(page)
    layout(page)


if __name__ == '__main__':
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=shutil.which('google-chrome'))
        page = browser.new_page(viewport={'width': 390, 'height': 880}, has_touch=True)
        page.set_default_timeout(4800)
        errors = []
        page.on('pageerror', lambda err: errors.append(str(err)))
        page.on('console', lambda msg: errors.append(msg.text) if msg.type == 'error' else None)
        check(page)
        assert not errors, errors
        browser.close()
        print('Worksheet controls passed')
