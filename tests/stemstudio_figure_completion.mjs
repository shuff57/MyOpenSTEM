// Run with node, without a server or a student session.
import assert from 'node:assert/strict';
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
console.log('Figure score labels and homework navigation passed');
