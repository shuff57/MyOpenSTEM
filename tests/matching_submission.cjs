// node tests/matching_submission.cjs — exercise the player's change detector without a server.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const fields = [
  { name: 'qn1000', type: 'text', value: '' },
  ...['0', '1', '2'].map((value, i) => ({ name: 'qn1001-' + i, type: 'select-one', value }))
];
const jsparams = { 1000: { qtype: 'number' }, 1001: { qtype: 'matching' } };
const question = { jsparams, usedautosave: [] };
const source = fs.readFileSync(require.resolve('../assess2/vue-src/src/basicstore.js'), 'utf8');
const { store, actions } = vm.runInNewContext(
  source.replace(/^import .*$/gm, '').replace(/^export /gm, '') + '\n({ store, actions })',
  { reactive: value => value, watch: () => {}, document: { querySelectorAll: () => fields.slice(1) }, window: {
    $: () => ({ find: () => ({ each: fn => fields.forEach((el, i) => fn(i, el)) }) })
  } }
);
store.assessInfo = { questions: [question] };
function load(draft) {
  store.initValues = {};
  question.usedautosave = draft ? [1] : [];
  fields.forEach(el => actions.setInitValue(0, el.name, el.value));
}
function changed(forSubmission = true) {
  return Array.from(actions.getChangedQuestions([0], { forSubmission })[0] || []);
}

load(false);
fields[0].value = '0';
assert.deepEqual(changed(), [0]); // untouched submitted match
fields[2].value = fields[3].value = '-';
assert.deepEqual(changed(), [0, 1]); // only deletions, but option zero remains
load(true);
assert.deepEqual(changed(), [1]); // restored partial draft
fields[0].value = '1';
fields[1].value = '-';
assert.deepEqual(changed(), [0]);
assert.deepEqual(changed(false), [0]);
fields[0].value = '';
assert.equal(Object.keys(actions.getChangedQuestions()).length, 0);
jsparams[1001].scoreOnClear = true;
assert.deepEqual(changed(), [1]);
load(false);
assert.deepEqual(changed(), []); // untouched rows still use no try
delete jsparams[1001].scoreOnClear;
jsparams[1001].submitblank = 1;
assert.deepEqual(changed(), [1]);
assert.deepEqual(changed(false), []);
delete jsparams[1001].submitblank;
jsparams.submitall = 1;
assert.deepEqual(changed(), [0, 1]);
delete jsparams.submitall;
fields[3].value = '0';
assert.deepEqual(changed(), [1]); // intentional wrong answer
fields[3].value = '-';
jsparams[1000].qtype = 'string';
fields[0].value = '-';
assert.deepEqual(changed(), [0]);
// A fully cleared quiz draft still has to save, but cannot complete the question.
actions.ensureAutosave = () => {};
question.parts_entered = [0, 1];
actions.doAutosave(0, 1, 1);
assert.deepEqual(Array.from(store.autosaveQueue[0]), [1]);
assert.deepEqual(question.parts_entered, [0]);
actions.markAutosavesDone();
assert.deepEqual(question.parts_entered, [0]);
fields[2].value = '0';
actions.doAutosave(0, 1, 2);
actions.markAutosavesDone();
assert.deepEqual(question.parts_entered, [0, 1]);
jsparams[1001].scoreOnClear = true;
fields[2].value = '-'; // back to the initial blank after the interim save
actions.doAutosave(0, 1, 3);
actions.markAutosavesDone();
assert.deepEqual(question.parts_entered, [0]);
console.log('Matching submission passed');
