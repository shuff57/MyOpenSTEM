"""Offline timed V2 layout regression. Run with Playwright and the Vue app dependencies.

BROWSER=chromium python3 -B tests/stemstudio_timer_layout.py
Set VUE_NODE_MODULES to use a separate installation of the Vue app dependencies.
"""
import json
import os
from pathlib import Path
import re

from playwright.sync_api import sync_playwright


ROOT = Path(__file__).resolve().parents[1]
SRC = ROOT / 'assess2/vue-src/src'
MODULES = Path(os.environ.get('VUE_NODE_MODULES', SRC.parent / 'node_modules'))
COMPONENTS = SRC / 'components'


def component(name):
    """Use Vue's full browser compiler on the actual templates, without a Vite build."""
    source = (COMPONENTS / (name + '.vue')).read_text()
    template = source.split('<template>', 1)[1].rsplit('</template>', 1)[0]
    script = source.split('<script>', 1)[1].split('</script>', 1)[0]
    script = script.replace("import Icons from '@/components/widgets/Icons.vue';", '')
    var = name.split('/')[-1]
    return script.replace('export default', 'const ' + var + ' =') + '\n' + var + '.template = ' + json.dumps(template) + ';'


def styles():
    css = [(SRC / 'assess2.css').read_text()]
    for name in ('widgets/Icons', 'Timer', 'AssessHeader', 'DrillNavHeader', 'LivepollNav'):
        css.extend(re.findall(r'<style[^>]*>(.*?)</style>', (COMPONENTS / (name + '.vue')).read_text(), re.S))
    css.append((SRC / 'player.css').read_text())
    return '\n'.join(css)


# Each parent uses the real header classes, with unrelated actions and content stubbed.
HEADERS = {
    'assessment': '''<div class="assess-header headerpane" id="assess-header">
      <div class="assess-header-title" style="flex-grow:1"><h1>Graph the measurements</h1>
        <div class="assess-header-status">Question 1 of 10</div></div>
      <timer class="assess-header-timer"/>
      <div class="flexgroup assess-header-actions"><span class="assess-save">
        <button type="button" class="secondary">Save work</button></span>
        <button type="button" class="primary">Submit</button></div>
      <div class="assess-header assess-header-tools"><button>Tools</button></div></div>''',
    'work': '''<div class="assess-header headerpane"><div style="flex-grow:1"><h1>Show work</h1></div>
      <timer/><div><button class="primary">Save</button></div></div>''',
    'drill': '''<div id="drill-question-header"><div id="drill-question-select">Question 2</div>
      <div id="drill-timer-area"><timer/></div></div>''',
    'poll': '''<div class="subheader"><div style="flex-grow:1"></div><timer/></div>''',
}
FRAME = '''() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(() => resolve())))'''
METRICS = '''() => {
  const box = document.querySelector('canvas').getBoundingClientRect();
  const header = document.querySelector('#app > div').getBoundingClientRect();
  return [box.left, box.top + scrollY, header.height].map(n => Math.round(n * 100) / 100);
}'''


def verify(page, layout, width, paper):
    page.set_viewport_size({'width': width, 'height': 820})
    page.set_content('<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">'
                     '<style>html {overflow-anchor:none} body {margin:0; min-height:2100px; padding-top:64px}'
                     'canvas {display:block; touch-action:none; margin-top:90px}</style>'
                     '<div id="app"></div><div id="statusmsg" role="status"></div>')
    page.add_style_tag(content=styles())
    page.add_script_tag(path=str(ROOT / 'javascript/jquery.min.js'))
    page.add_script_tag(path=str(MODULES / 'vue/dist/vue.global.prod.js'))
    header = HEADERS[layout].replace('<timer', '<timer v-if="timed" :total="900" :end="expires" :grace="0"')
    page.add_script_tag(content='(() => {\n' + component('widgets/Icons') + component('Timer') + '''
      document.querySelector('#app').classList.toggle('assess-player', ''' + json.dumps(paper) + ''');
      const app = Vue.createApp({
        components: { Timer },
        data: () => ({timed: false, expires: Date.now() + 900000}),
        template: ''' + json.dumps(header + '<canvas width="200" height="180"></canvas>') + '''
      });
      app.config.globalProperties.$t = key => key === 'timer-min' ? ' min' : key;
      window.vm = app.mount('#app');
      document.querySelector('canvas').addEventListener('pointerdown', e => {
        window.point = e.clientY - e.currentTarget.getBoundingClientRect().top;
      });
    })()''')
    page.evaluate('window.scrollTo(0,0)')
    page.evaluate(FRAME)
    untimed = page.evaluate(METRICS)
    page.evaluate('vm.timed = true')
    page.evaluate(FRAME)
    timer = page.locator('#timerbox')
    assert timer.count() == 1
    before = page.evaluate(METRICS)
    threshold = round(timer.bounding_box()['y']) + 12
    target = round(before[1] - threshold + 85)
    # Aim using the original geometry, immediately crossing the sticky threshold.
    page.evaluate('y => { window.point = null; window.scrollTo(0,y) }', threshold)
    page.touchscreen.tap(round(before[0]) + 80, target)
    page.evaluate(FRAME)
    assert timer.evaluate("el => getComputedStyle(el).position === 'fixed'")
    after = page.evaluate(METRICS)
    assert before == after, (layout, width, paper, before, after, page.evaluate('window.point'))
    point = page.evaluate('window.point')
    assert point is not None and abs(point - 85) <= 1, (layout, width, paper, point)
    timer.focus()
    for key, hidden in [('Enter', True), ('Space', False)]:
        page.keyboard.press(key)
        assert timer.evaluate('el => document.activeElement === el')
        assert bool(timer.locator(':scope > .sronly').count()) == hidden
        assert page.evaluate(METRICS) == before
    if layout == 'assessment':
        # Keep the header off-screen through a rotation so the new timer slot
        # can be compared to its normal-flow size at the same viewport.
        page.evaluate('window.scrollTo(0,500)')
        page.set_viewport_size({'width': 320 if width > 320 else 1180, 'height': 820})
        page.evaluate(FRAME)
        rotated = page.evaluate(METRICS)
        assert timer.evaluate("el => getComputedStyle(el).position === 'fixed'")
        page.evaluate('window.scrollTo(0,0)')
        page.evaluate(FRAME)
        assert page.evaluate(METRICS) == rotated, (width, paper, rotated, page.evaluate(METRICS))
        page.set_viewport_size({'width': width, 'height': 820})
    page.evaluate('window.scrollTo(0,0)')
    page.evaluate(FRAME)
    assert timer.evaluate("el => getComputedStyle(el).position !== 'fixed'")
    assert page.evaluate(METRICS) == before
    page.evaluate('window.scrollTo(0,500)')
    page.evaluate(FRAME)
    page.evaluate('vm.timed = false')
    page.evaluate(FRAME)
    assert timer.count() == 0 and page.evaluate(METRICS) == untimed
    page.evaluate('vm.timed = true')
    page.evaluate(FRAME)
    assert timer.evaluate("el => getComputedStyle(el).position === 'fixed'")
    assert page.evaluate(METRICS) == before
    page.evaluate('vm.timed = false')


if __name__ == '__main__':
    engine = os.environ.get('BROWSER', 'chromium')
    with sync_playwright() as playwright:
        browser = getattr(playwright, engine).launch()
        context = browser.new_context(has_touch=True, service_workers='block')
        context.route('**/*', lambda route: route.abort())
        page = context.new_page()
        errors = []
        page.on('pageerror', lambda error: errors.append(error))
        for width in (320, 1180):
            for layout in HEADERS:
                verify(page, layout, width, True)
            verify(page, 'assessment', width, False)
        assert not errors, errors
        browser.close()
    print(engine, 'timer layout, touch and keyboard checks passed')
