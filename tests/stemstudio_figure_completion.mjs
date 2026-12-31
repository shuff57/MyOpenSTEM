// Run with node, without a server or a student session.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { creditStatus, firstOpenHomework, scoreStatus } from '../assess2/vue-src/src/mixins/scoreStatus.js';

function question (rawscore, exact = true) {
  return {
    exact_completion: exact, rawscore, canretry_primary: true, try: 1, tries_max: 3,
    parts: [{ rawscore, try: 1 }], answeights: [1]
  };
}

for (const raw of [100 / 101, 1 / 101, 1100 / 1101, 1 / 1101]) {
  const plot = question(raw);
  for (const singlescore of [true, false]) {
    const status = scoreStatus({ ...plot, singlescore }, true);
    assert.equal(status.general, 'partial');
    assert.equal(status.firstincorrect, 0);
  }
  assert.equal(scoreStatus(plot, false).general, 'neutral');
  assert.equal(firstOpenHomework([question(1), plot, question(0)]), 1);
  assert.equal(firstOpenHomework([{ ...plot, canretry_primary: false }]), -1);
  assert.equal(firstOpenHomework([{ ...plot, withdrawn: 1 }]), -1);
  assert.equal(firstOpenHomework([{ ...plot, parts: [{ req_manual: true }] }]), -1);
}
assert.equal(creditStatus(question(0), 0), 'incorrect');
assert.equal(creditStatus(question(1), 1), 'correct');
assert.equal(firstOpenHomework([question(1), question(100 / 101, false)]), -1);
assert.equal(scoreStatus(question(1 / 101, false), true).general, 'incorrect');
assert.equal(scoreStatus(question(100 / 101, false), true).general, 'correct');
assert.equal(scoreStatus(question(0.99, false), true).general, 'partial');
assert.equal(scoreStatus(question(0.01, false), true).general, 'partial');

// Exercise the standalone embed's submit callback. The LMS receives the
// unrounded result even when the student sees only a correctness label.
const support = readFileSync(new URL('../javascript/assess2supp.js', import.meta.url), 'utf8');
function feedback (score, exact, mode = 2, attempts = 1) {
  let shown;
  const write = value => { shown = value; };
  const $ = () => ({ html: write, text: write, val () {} });
  const disp = { hidescoreval: mode, jsparams: { partatt: [attempts], maxtries: 4 } };
  $.ajax = () => ({
    done (callback) { callback({ jwt: 'result', disp }); return this; },
    always (callback) { callback(); }
  });
  const context = { $, _: s => s, window: { location: { pathname: '/' } },
    document: { getElementById: () => ({ value: '' }) } };
  runInNewContext(support, context);
  Object.assign(context, {
    dopresubmit: () => ({ append () {} }),
    parseJwt: () => ({ score, exact_completion: exact, errors: [] }),
    showerrors () {}, showandinit () {}, sendupscores () {}
  });
  context.submitq(0);
  return shown;
}
for (const score of [1 / 201, 200 / 201]) {
  assert.equal(feedback(score, true), 'Partially Correct - Try Again');
  assert.equal(feedback(score, true, 2, 4), 'Partially Correct');
}
assert.equal(feedback(1, true), 'Correct');
assert.equal(feedback(0, true), 'Incorrect - Try Again');
assert.equal(feedback(1 / 201, true, 0), 'Score: 0.005');
assert.equal(feedback(200 / 201, true, 0), 'Score: 0.995');
assert.equal(feedback(1 / 201, false), 'Incorrect - Try Again');
assert.equal(feedback(200 / 201, false), 'Correct');
console.log('Figure score labels, embed feedback and homework navigation passed');
