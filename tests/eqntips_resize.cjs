// From the repository root: node tests/eqntips_resize.cjs (playwright-core and Chromium).
const assert = require('node:assert/strict');
const { chromium } = require('playwright-core');

async function check(page, width, tip, field) {
  await page.setViewportSize({ width, height: 700 });
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  const state = await page.evaluate(([tip, field]) => {
    const anchor = document.querySelector(field);
    const input = anchor.getBoundingClientRect();
    const panel = document.querySelector(tip);
    const box = panel.getBoundingClientRect();
    return {
      focus: anchor.contains(document.activeElement), value: document.querySelector('#qn0').value,
      latex: field === '#qn0' ? null : MQ(anchor).latex(),
      scrollY, width: document.documentElement.scrollWidth, left: box.left, right: box.right,
      gap: box.top - input.bottom - parseFloat(getComputedStyle(panel).marginTop),
      inputLeft: input.left
    };
  }, [tip, field]);
  const detail = JSON.stringify({ width, tip, field, state });
  assert.equal(state.width, width, detail);
  assert(state.left >= 0 && state.right <= width && state.right > state.left, detail);
  assert(state.scrollY > 0 && Math.abs(state.gap) < 1, detail);
  if (width === 1280) assert(Math.abs(state.left - state.inputLeft) < 1, detail);
  assert(state.focus, detail);
  assert.equal(state.value, field === '#qn0' ? '123.45' : '12+3', detail);
  if (field !== '#qn0') assert.equal(state.latex, '12+3', detail);
}

async function run(browser, math) {
  const page = await browser.newPage({ offline: true, viewport: { width: 1280, height: 700 } });
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.setContent(`<!doctype html><body class="stem-paper-shell">
    <div id="app" class="assess-player" style="height:2000px;padding-top:calc(900px + 5vw);text-align:center">
      <input type="text" id="qn0" size="12"><button>Next</button>
    </div>
    <div id="ehdd" class="ehdd"><span id="ehddtext"></span>
      <span onclick="showeh(curehdd)">More about typing answers</span></div>
    <div id="eh" class="eh"></div>
    <script>var _ = s => s, initstack = [], mathRenderer = '', imasroot = '', staticroot = '';</script>`);
  for (const path of ['assess2/vue/css/style.css', 'mathquill/mathquill-basic.css', 'mathquill/mqeditor.css'])
    await page.addStyleTag({ path });
  for (const path of ['javascript/jquery.min.js', 'javascript/mathparser_min.js', 'mathquill/mathquill.min.js',
    'javascript/assess2_min.js']) await page.addScriptTag({ path });
  await page.evaluate(math => {
    MQeditor.setConfig({ layoutstyle: 'OSK' });
    imathasAssess.init({ 0: { qtype: math ? 'calculated' : 'number', helper: math, calcformat: '',
      tip: 'Numeric input', longtip: 'Extended tip '.repeat(18) } }, math);
    scrollTo(0, 700);
  }, math);
  const field = math ? '#mqinput-qn0' : '#qn0';
  await page.locator(field).click();
  if (math) await page.locator(field).evaluate(el => MQ(el).typedText('12+3'));
  else await page.keyboard.type('123.45');
  for (const width of [390, 320, 1280]) await check(page, width, '#ehdd', field);
  await page.locator('#ehdd [onclick]').click();
  await check(page, 320, '#eh', field);
  await page.waitForTimeout(300); // Let the 250 ms blur timer from clicking More expire.
  await check(page, 390, '#eh', field);
  if (!math) {
    await page.locator(field).click();
    await check(page, 390, '#ehdd', field);
    await page.keyboard.press('Tab');
    await page.setViewportSize({ width: 320, height: 700 });
    await page.locator('#ehdd').waitFor({ state: 'hidden', timeout: 1500 });
    assert(await page.locator('button').evaluate(el => el === document.activeElement));
    await page.keyboard.press('Shift+Tab');
    await page.evaluate(() => { document.querySelector('#qn0').remove(); updateehpos(); });
    assert(await page.locator('#ehdd').isHidden());
  }
  assert.deepEqual(errors, []);
  await page.close();
}

(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
  try {
    await run(browser, false);
    await run(browser, true);
    console.log('Equation tips followed typed and MathQuill entries through resize.');
  } finally {
    await browser.close();
  }
})();
