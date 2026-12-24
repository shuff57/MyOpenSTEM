// Run the real score request and autosave queue against an in-memory transport.
// Control when the reply and every timer fire, including a very quick retry.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const file = readFileSync(new URL('../src/basicstore.js', import.meta.url), 'utf8');
const body = file.slice(file.indexOf('export const store')).replaceAll('export const ', 'const ');

function session () {
  const scheduled = new Map();
  const transport = {
    done (fn) { this.respond = fn; return this; },
    fail (fn) { this.reject = fn; return this; },
    always (fn) { this.finally = fn; return this; }
  };
  const window = {
    $: () => ({ find: () => ({ each () {}, toArray: () => [] }) }),
    setTimeout (fn, ms) { scheduled.set(fn, ms); return fn; },
    clearTimeout (fn) { scheduled.delete(fn); },
    MQeditor: { resetEditor () {} },
    imathasAssess: { clearTips () {}, preSubmit: () => false }
  };
  window.$.ajax = ({ data }) => {
    assert.deepEqual(JSON.parse(data.get('toscoreqn')), { 0: [0] });
    return transport;
  };
  const document = { getElementById: () => null };
  const app = new Function('window', 'document', 'reactive',
    body + '\nreturn {store,actions,lastLoadedTimes};')(window, document, x => x);
  const { store, actions, lastLoadedTimes } = app;
  lastLoadedTimes[0] = new Date();
  store.assessInfo = { displaymethod: 'drill', questions: [{}, {}] };
  store.timeActivated[0] = new Date();
  store.timeActive[0] = 0;
  actions.getChangedQuestions = () => ({ 0: [0] });
  actions.getVerificationData = () => ({});
  actions.addAutosaveData = (_data, skip) => assert.deepEqual(skip, ['0']);
  actions.processSettings = data => data;
  actions.copySettings = () => {};
  actions.getHasShowworkAfter = () => false;
  actions.handleError = error => { store.errorMsg = error; };
  actions.doAutosave(0, 0, 1);
  actions.submitQuestion([0]);
  assert.equal(store.inTransit, true);
  return {
    store, actions, scheduled, window,
    finish (response) {
      if (response) transport.respond(response);
      else transport.reject({}, 'network error');
      transport.finally();
      assert.equal(store.inTransit, false);
    },
    advance () {
      for (const [fn, delay] of [...scheduled]) {
        if (delay <= 100) {
          scheduled.delete(fn);
          fn();
        }
      }
    }
  };
}

test('a score acknowledgement retires the previous edit and never clears the next retry', () => {
  const s = session();
  s.finish({});
  assert.deepEqual(s.store.autosaveQueue, {});
  s.actions.doAutosave(0, 0, 2);
  s.advance();
  assert.deepEqual(s.store.autosaveQueue, { 0: [0] });
  assert.equal(s.store.autosaveTimeactive[0], 2);
  assert.deepEqual([...s.scheduled.values()], [3000]);
});

test('review an incomplete sketch on manual submit without consuming an attempt or stopping the timer', () => {
  for (const endattempt of [false, true]) {
    const s = session();
    s.finish({});
    s.actions.doAutosave(0, 0, 2);
    const checks = [];
    s.window.imathasDraw = {
      reportIncompleteSketch (qns) { checks.push(qns); return true; }
    };
    s.store.somethingDirty = true;
    assert.equal(s.actions.submitQuestion(0, false), false);
    s.store.assessInfo.submitby = 'by_assessment';
    const before = s.store.confirmObj;
    s.actions.submitAssessment();
    assert.equal(s.store.confirmObj, before);
    assert.deepEqual(checks, [0, undefined]);
    assert.equal(s.store.inTransit, false);
    assert.equal(s.store.somethingDirty, true);
    assert.deepEqual(s.store.autosaveQueue, { 0: [0] });
    if (endattempt) s.actions.submitQuestion([0], true);
    else s.actions.handleDrillTimeout(0);
    assert.equal(s.store.inTransit, true);
    assert.equal(checks.length, 2);
  }
});

test('a slow score keeps the original until acknowledged and allows an edit in transit', () => {
  const s = session();
  s.advance();
  assert.deepEqual(s.store.autosaveQueue, { 0: [0] });
  s.actions.doAutosave(0, 1, 3);
  s.finish({});
  s.advance();
  assert.deepEqual(s.store.autosaveQueue, { 0: [1] });
});

test('failed submissions leave unsaved work in the queue with a live autosave timer', () => {
  for (const response of [null, { error: 'unavailable' }]) {
    const s = session();
    s.finish(response);
    s.advance();
    assert.ok(s.store.errorMsg);
    assert.deepEqual(s.store.autosaveQueue, { 0: [0] });
    assert.deepEqual([...s.scheduled.values()], [3000]);
  }
});
