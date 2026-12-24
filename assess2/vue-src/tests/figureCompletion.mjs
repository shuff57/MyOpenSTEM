// node --test tests/figureCompletion.mjs after installing the Vue app dependencies.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { registerHooks } from 'node:module';
import test from 'node:test';
import { createSSRApp } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { compileScript, compileTemplate, parse } from 'vue/compiler-sfc';

// Compile the actual views in memory. Stub unrelated children and the app store
// to exercise the result logic without starting the assessment or a web server.
const stub = 'data:text/javascript,' + encodeURIComponent(
  'export default {}; export const store = {}, actions = {}, drillGoalMixin = {};'
);
const hooks = registerHooks({
  resolve (name, context, next) {
    if (name === '@/scoreStatus') return next(new URL('../src/scoreStatus.js', import.meta.url).href, context);
    if (name === './needsGrade') return next(new URL('../src/gbviewassess/needsGrade.js', import.meta.url).href, context);
    if (name.startsWith('@/') || name === './gbstore' || name.endsWith('.css')) {
      return { url: stub, shortCircuit: true };
    }
    return next(name, context);
  },
  load (url, context, next) {
    if (!url.endsWith('.vue')) return next(url, context);
    const { descriptor, errors } = parse(readFileSync(new URL(url), 'utf8'), { filename: url });
    assert.deepEqual(errors, []);
    const script = compileScript(descriptor, { id: 'test', genDefaultAs: 'component' });
    const template = compileTemplate({ source: descriptor.template.content, filename: url, id: 'test' });
    assert.deepEqual(template.errors, []);
    const source = script.content + '\n' + template.code + '\nexport default { ...component, render };';
    return { format: 'module', source, shortCircuit: true };
  }
});
const { store, actions } = await import(stub);
const { default: result } = await import('../src/components/question/ScoreResult.vue');
const { default: details } = await import('../src/components/QuestionDetailsTable.vue');
const { default: video } = await import('../src/components/VideocuedResultNav.vue');
const { default: poll } = await import('../src/components/LivepollResults.vue');
const { default: answers } = await import('../src/components/LivepollResultsGeneral.vue');
const { default: gradebook } = await import('../src/gbviewassess/GBViewAssess.vue');
const { default: work } = await import('../src/components/ShowworkInput.vue');
const { default: header } = await import('../src/components/QuestionHeaderIcons.vue');
const { default: Icons } = await import('../src/components/widgets/Icons.vue');
const { default: TooltipSpan } = await import('../src/components/widgets/TooltipSpan.vue');
const { default: summary } = await import('../src/views/Summary.vue');
const { default: SummaryScoreTotal } = await import('../src/components/summary/SummaryScoreTotal.vue');
const { default: SummaryGbScore } = await import('../src/components/summary/SummaryGbScore.vue');
hooks.deregister();

function translated (view, props) {
  const app = createSSRApp(view, props);
  app.config.globalProperties.$t = (key, args) => args ? key + '-' + args.n : key;
  return renderToString(app);
}

test('a summary reload waits for the current attempt, independently of the gradebook', async () => {
  const children = Object.fromEntries(Object.keys(summary.components).map(name => [name, { render: () => null }]));
  const view = { ...summary, components: { ...children, SummaryScoreTotal, SummaryGbScore } };
  const base = { submitby: 'by_assessment', showscores: 'total', points_possible: 6,
    retake_penalty: { n: 1 }, allowed_attempts: 2, prev_attempts: [{}], scored_attempt: { score: 5 } };
  const questions = [{ parts: [{ try: 1 }], score: 3 }, { parts: [{ try: 1 }], score: 2 }];
  let calls = 0;
  actions.getScores = () => { calls++; };
  // the finish screen reads window.stemNextDue, which assess2/index.php sets in the browser
  globalThis.window = {};
  try {
    for (const partial of [{}, { questions: [] }, { questions: [{}], score: 0 },
      { questions }, { questions: [undefined], score: 0 }, { score: null }]) {
      store.assessInfo = { ...base, ...partial };
      const before = calls;
      const html = await translated(view);
      assert.equal(calls, before + 1);
      assert.match(html, /role="status">loading/);
      assert.doesNotMatch(html, /summary-(?:scorepts|recordedscore)|%|NaN/);
    }
    const before = calls;
    for (const score of [0, 5, null]) {
      store.assessInfo = { ...base, questions, score, scored_attempt: { score } };
      const html = await translated(view);
      if (score === null) {
        assert.match(html, /summary-no_total/);
        assert.doesNotMatch(html, /%|NaN/);
      } else {
        assert.ok(html.includes(score ? '83.3%' : '0%'), html);
        assert.match(html, /summary-recordedscore/);
      }
    }
    store.assessInfo = { ...base, questions, submitby: 'by_question' };
    assert.match(await translated(view), /83\.3%/);
    store.assessInfo = { ...base, questions, score: null, showscores: 'none' };
    assert.doesNotMatch(await translated(view), /summary-recordedscore|%|NaN/);
    assert.equal(calls, before);
  } finally {
    delete actions.getScores;
    delete store.assessInfo;
    delete globalThis.window;
  }
});

test('the count of right answers stays off a total that is still waiting for the teacher', async () => {
  const base = { submitby: 'by_assessment', showscores: 'total', points_possible: 2, can_view_all: true,
    retake_penalty: { n: 1 }, prev_attempts: [{}], score: 1 };
  const scored = { points_possible: 1, rawscore: 1, parts: [{ try: 1 }] };
  const essay = { points_possible: 1, rawscore: 0, parts: [{ try: 1, req_manual: true }] };
  try {
    store.assessInfo = { ...base, questions: [scored, scored] };
    assert.match(await translated(SummaryScoreTotal), /summary-right_count-2/);
    store.assessInfo = { ...base, questions: [scored, essay] };
    assert.doesNotMatch(await translated(SummaryScoreTotal), /summary-right_count/);
  } finally {
    delete store.assessInfo;
  }
});

test('work inputs use one-based labels for number and string indexes and a generic label for shared work', async () => {
  for (const showworktype of [0, 4]) {
    store.assessInfo = { showworktype };
    for (const qn of [0, '0', '1', 1, '15', 'gen', null, undefined]) {
      const html = await translated(work, { qn, id: 'work' });
      const label = /^\d+$/.test(qn) ? 'question-showwork_n-' + (Number(qn) + 1)
        : (showworktype === 4 ? 'question-uploadwork' : 'question-showwork');
      assert.ok(html.includes('aria-label="' + label + '"'), html);
    }
  }
});

test('only a displayed grade gets a recorded-score label, including an earned zero', async () => {
  const view = {
    ...header,
    components: { Icons, TooltipSpan, Dropdown: { render: () => null }, QuestionDetailsPane: { render: () => null } }
  };
  for (const showscore of [true, false]) {
    for (const tries_max of [1, 3]) {
      for (const gbscore of [undefined, null, 0, 2]) {
        const curQData = { points_possible: 5, tries_max };
        if (gbscore !== undefined) curQData.gbscore = gbscore;
        const html = await translated(view, { qn: '1', curQData, showscore });
        const recorded = showscore && tries_max > 1 && gbscore != null;
        assert.equal(html.includes('qdetails-gbscore'), recorded, html);
        assert.equal(html.includes('class="sronly"'), recorded, html);
        assert.equal(html.includes('header-possible-5'), !recorded, html);
        assert.ok(html.includes((recorded ? gbscore + '/' : '') + 'header-pts-5'), html);
        if (!recorded) assert.doesNotMatch(html, /(?:null|undefined|\d)\/header-pts-5/);
      }
    }
  }
});

function question (raw, properties = {}) {
  return {
    exact_completion: true, rawscore: raw, score: Math.round(100 * raw) / 100,
    points_possible: 1, tries_max: 2, answeights: [1],
    parts: [{ try: 1, rawscore: raw }], ...properties
  };
}

test('point rounding never hides partial figure credit or mislabels penalties', () => {
  for (const [data, expected] of [
    [question(0.995), 99.5], [question(0.002), 0.2], [question(0.5), null],
    [question(0), null], [question(1), null], [question(0.7, { score: 0 }), null],
    [question(0.002, { exact_completion: false }), null],
    [question(0.995, { score: undefined }), null],
    [question(0.002, { rawscore: undefined }), null]
  ]) {
    assert.equal(result.computed.roundedFigurePercent.call({ qdata: data }), expected);
    assert.equal(gradebook.methods.roundedFigurePercent(data), expected);
  }
});

test('tiny and near-perfect figure shares are partial and retryable in both result views', () => {
  for (const raw of [1 / 101, 100 / 101, 0.002, 0.998]) {
    const qdata = question(raw);
    for (const singlescore of [true, false]) {
      const status = result.computed.status.call({ qdata: { ...qdata, singlescore }, showScores: true });
      assert.equal(status.general, 'partial');
      assert.equal(status.firstincorrect, 0);
    }
    assert.deepEqual(details.computed.partIcons.call({ qinfo: qdata, parts: qdata.parts }), ['partial']);
    assert.equal(video.computed.status.call({ qdata, showScores: true }), 'neutral');
    assert.equal(qdata.score, Math.round(100 * raw) / 100);
  }
});

test('full, zero, hidden, unattempted, manual and conventional feedback retain their meaning', () => {
  for (const [raw, expected] of [[1, 'correct'], [0, 'incorrect'], [0.99, 'partial']]) {
    const qdata = question(raw);
    assert.equal(result.computed.status.call({ qdata, showScores: true }).general, expected);
    assert.equal(result.computed.status.call({ qdata, showScores: false }).general, 'neutral');
  }
  const qinfo = question(1);
  const parts = [{ try: 0 }, { try: 1, req_manual: true }, { try: 1 }, ...qinfo.parts];
  assert.deepEqual(details.computed.partIcons.call({ qinfo, parts }), ['unattempted', 'timer', 'attempted', 'correct']);
  assert.equal(video.computed.status.call({ qdata: qinfo, showScores: true }), 'correct');
  for (const exact_completion of [undefined, false]) {
    for (const [raw, expected] of [[0.009, 'incorrect'], [0.01, 'partial'], [0.99, 'partial'], [0.991, 'correct']]) {
      const qdata = question(raw, { exact_completion });
      assert.equal(result.computed.status.call({ qdata, showScores: true }).general, expected);
    }
    const qdata = question(0.98, { exact_completion });
    assert.equal(video.computed.status.call({ qdata, showScores: true }), 'correct');
  }
});

test('poll aggregation carries the question flag to both rendered layouts without revealing hidden answers', async () => {
  store.livepollResults = [[{ ans: ['A'], score: [0.99] }]];
  for (const exact_completion of [true, false]) {
    const qinfo = question(0.99, { exact_completion });
    const [results] = poll.computed.results.call({ qinfo, qn: 0, params: [{ qtype: 'string' }] });
    for (const qtype of ['string', 'draw']) {
      for (const showans of [true, false]) {
        const app = createSSRApp(answers, { results: { ...results, qtype, initpts: Array(12).fill(0) }, showans });
        app.config.globalProperties.$t = key => key;
        const html = await renderToString(app);
        if (!showans) assert.doesNotMatch(html, /LPshow/);
        else assert.match(html, exact_completion ? /LPshowpartial/ : /LPshowcorrect/);
      }
    }
  }
});

test('gradebook filters distinguish exact completion, rounded points and penalties', () => {
  function shown (qdata, filter) {
    return gradebook.computed.showQuestion.call({ curQuestions: [[qdata]], curQver: [0], [filter]: true })[0];
  }
  for (const raw of [0.002, 0.998, 0.999]) {
    const qdata = question(raw);
    for (const filter of ['hidePerfect', 'hide100', 'hideZero']) assert.ok(shown(qdata, filter));
    assert.ok(!shown(qdata, 'hideNonzero'));
  }
  const penalty = question(1, { score: 0.75 });
  assert.ok(shown(penalty, 'hide100'));
  assert.ok(!shown(penalty, 'hidePerfect'));
  assert.ok(!shown(question(1), 'hide100'));
  assert.ok(!shown(question(0), 'hideZero'));
  assert.ok(!shown(question(0.999, { exact_completion: false }), 'hidePerfect'));
});
