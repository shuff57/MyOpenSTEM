// From the repo root with PHP (pdo_sqlite, gettext), playwright-core with
// locator.ariaSnapshot(), and axe-core. Set CHROMIUM_PATH for system Chromium.
// php tests/solution_controls.php | node tests/solution_controls.cjs
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright-core');
const questions = JSON.parse(fs.readFileSync(0, 'utf8'));

async function scan(page) {
  const issues = await page.evaluate(async () => {
    const result = await axe.run(document.querySelector('main'));
    return result.violations.map(v => [v.id, v.nodes.map(n => n.target)]);
  });
  assert.deepEqual(issues, []);
}

async function panel(page, id, expanded) {
  const button = page.locator(`[aria-controls="${id}"]`);
  const target = page.locator('#' + id);
  assert.equal(await button.count(), 1, id);
  assert.equal(await target.count(), 1, id);
  assert.equal(await button.getAttribute('aria-expanded'), String(expanded), id);
  assert.equal(await target.getAttribute('aria-hidden'), String(!expanded), id);
  assert.equal(await target.getAttribute('aria-expanded'), null, id);
  assert.equal(await target.isVisible(), expanded, id);
  assert.equal(await target.evaluate(el => el.classList.contains('hidden')), !expanded, id);
}

async function run(browser, width) {
  const page = await browser.newPage({ offline: true, viewport: { width, height: 760 } });
  const errors = [];
  page.on('pageerror', e => errors.push(e.stack));
  await page.setContent(`<!doctype html><html lang="en"><title>Practice</title>
    <body><main id="app" class="assess-player"><h1>Practice</h1>
      ${Object.entries(questions).map(([n, html]) => `<div id="q${n}">${html}</div>`).join('')}
    </main><script>var initstack = [], mathRenderer = 'Katex', AMTcgiloc = '', imasroot = '', staticroot = '',
      resizes = [], sendresizemsg = () => resizes.push(
        Array.from(document.querySelectorAll('.dsbox:not(.hidden)'), el => el.id));</script>`);
  for (const path of ['imascore.css', 'assess2/vue/css/style.css']) await page.addStyleTag({ path });
  for (const path of ['javascript/jquery.min.js', 'javascript/general.js', 'javascript/mathparser_min.js',
    'mathquill/mathquill.min.js', 'javascript/assess2_min.js', 'javascript/ASCIIMathTeXImg_min.js',
    'katex/katex.min.js', 'katex/auto-render.js',
    require.resolve('axe-core/axe.min.js')]) await page.addScriptTag({ path });

  await page.evaluate(() => {
    setupKatexAutoRender();
    rendermathnode(document.querySelector('main'));
    imathasAssess.init({}, false);
  });
  await page.locator('#qn8').fill('17');
  async function check(first, second, count) {
    await scan(page);
    await panel(page, 'dsbox6', first);
    await panel(page, 'dsbox7', second);
    for (const id of ['dsbox6', 'dsbox7']) assert.equal(await page.locator('#' + id + ' math').count(), 1);
    assert.equal(await page.locator('#q8 [aria-controls], #q8 .dsbox, #q9 .dsbtn, #q9 .dsbox').count(), 0);
    assert.equal(await page.locator('#qn8').inputValue(), '17');
    const expected = [['dsbox6'], ['dsbox6', 'dsbox7'], ['dsbox7'], [], ['dsbox6'], [], []];
    assert.deepEqual(await page.evaluate(() => resizes), expected.slice(0, count));
  }
  async function press(qn, key) {
    const button = page.locator(`#q${qn} input.dsbtn`);
    await button.press(key);
    assert(await button.evaluate(el => el === document.activeElement));
  }
  await check(false, false, 0);
  await press(6, 'Enter');
  await check(true, false, 1);
  await press(7, 'Space');
  await check(true, true, 2);
  await press(6, 'Space');
  await check(false, true, 3);
  await page.evaluate(() => imathasAssess.init({}, false));
  await check(false, true, 3);
  await press(7, 'Enter');
  await check(false, false, 4);

  // The gradebook can reveal a single question's answers before another render.
  await page.addScriptTag({ path: 'javascript/gb-scoretools.js' });
  await page.evaluate(() => toggleshowallans(true, '#q7'));
  await check(false, true, 4);
  await page.evaluate(html => {
    document.querySelector('#q6').innerHTML = html;
    rendermathnode(document.querySelector('#q6'));
    imathasAssess.init({}, false);
  }, questions[6]);
  await check(false, true, 4);
  assert(await page.locator('#ans7').isVisible());
  assert(await page.locator('#ans6').isHidden());
  await page.evaluate(() => toggleshowallans(false, '#q7'));
  await check(false, false, 4);
  assert(await page.locator('#ans7').isHidden());
  await press(6, 'Space');
  await check(true, false, 5);
  await press(6, 'Enter');
  await check(false, false, 6);
  await page.locator('#q7 .keybtn').press('Enter');
  assert(await page.locator('#ans7').evaluate(el => el === document.activeElement));
  assert.notEqual(await page.locator('#ans7').getAttribute('aria-hidden'), 'true');
  await check(false, false, 7);

  // The legacy one-way initializer is private and removed by minification.
  // Expose it in this page only, without changing the public player API.
  const source = fs.readFileSync('javascript/AMhelpers2.js', 'utf8');
  await page.addScriptTag({ content: source.replace('function initShowAnswer()',
    'window.initLegacy = initShowAnswer; function initShowAnswer()') });
  await page.evaluate(() => {
    document.querySelector('main').innerHTML = `
      <input type="button" class="sabtn" value="Answer"><span id="ans1" class="hidden">A</span>
      <input type="button" class="dsbtn" value="Solution"><div id="soln1" class="hidden">B</div>
      <input type="button" class="dsbtn" value="Next solution"><div id="soln2" class="hidden">C</div>`;
    initLegacy();
  });
  for (const id of ['ans1', 'soln2']) {
    const button = page.locator(`[aria-controls="${id}"]`);
    await panel(page, id, false);
    await button.press('Enter');
    await panel(page, id, true);
    await page.evaluate(() => initLegacy());
    await panel(page, id, true);
    await button.press('Space');
    await panel(page, id, true);
    await panel(page, 'soln1', false);
    await scan(page);
  }
  // Older gradebook pages load a different bundle and replace the answer buttons.
  await page.goto('about:blank');
  await page.setContent(`<!doctype html><html lang="en"><title>Grade</title><main></main>
    <script>var initstack = [], imasroot = '', staticroot = '', mathRenderer = '';</script>`);
  await page.addStyleTag({ path: 'imascore.css' });
  for (const path of ['javascript/jquery.min.js', 'javascript/assessment_min.js', 'javascript/gb-scoretools.js',
    require.resolve('axe-core/axe.min.js')])
    await page.addScriptTag({ path });
  for (const action of ['showanstoggle', 'preprint']) {
    await page.evaluate(() => {
      document.querySelector('main').innerHTML = `
        <button id="showanstoggle" onclick="showallans()">Show All Answers</button>
        <button id="preprint" onclick="preprint()">Prepare for Printing</button>
        <div><input class="sabtn" type="button" value="Show Answer">
          <span class="hidden" id="ans1">Legacy example</span></div>`;
      initShowAnswer();
    });
    await panel(page, 'ans1', false);
    await page.locator('#' + action).press('Enter');
    assert(await page.locator('#ans1').isVisible());
    assert.match(await page.locator('main').ariaSnapshot(), /Legacy example/);
    await scan(page);
  }
  assert.deepEqual(errors, []);
  await page.close();
  console.log(`Solution controls passed at ${width}px (axe-core ${require('axe-core').version})`);
}

(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH });
  try {
    for (const width of [1280, 390]) await run(browser, width);
  } finally {
    await browser.close();
  }
})();
