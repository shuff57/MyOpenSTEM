import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {runInNewContext} from 'node:vm';

const script = readFileSync(new URL('../javascript/stemstudio.js', import.meta.url), 'utf8');
const gradeListCode = script.slice(
    script.indexOf('    const consistencyPages = new Map();'),
    script.indexOf('    function updateGradeProgress()')
);
const grade = {uid: 7, question: 3, part: 1, responseHash: 'original'};
const first = {points: 8, feedback: 'First feedback', criteria: [{score: 8}]};
const second = {points: 9, feedback: 'Second feedback', criteria: [{score: 9}]};
const serverSuggestion = {...first, token: 'first-token', consistency: second};
const state = {gradeRevision: 2, grades: [{
    ...grade, suggestion: {...second, token: 'first-token', consistency: second}, originalSuggestion: first, selected: true
}]};
let response = {items: [grade], revision: 2, queue: [{...grade, state: 'ready', suggestion: serverSuggestion}]};
const {loadGradeItems} = runInNewContext(gradeListCode + '\n({loadGradeItems});', {
    state,
    api: async () => response,
    renderGrades: () => {},
    gradeQueueSignature: '',
});

await loadGradeItems();
assert.equal(state.grades[0].suggestion.points, 9);
assert.deepEqual(state.grades[0].originalSuggestion, first);
assert.equal(state.grades[0].selected, true);

response.queue = [{...grade, state: 'ready', suggestion: {...serverSuggestion, token: 'new-token'}}];
await loadGradeItems();
assert.equal(state.grades[0].suggestion.points, 8);
assert.equal(state.grades[0].originalSuggestion, undefined);
assert.equal(state.grades[0].selected, false);

state.grades[0].originalSuggestion = first;
state.grades[0].selected = true;
response.items = [{...grade, responseHash: 'changed'}];
await loadGradeItems();
assert.equal(state.grades[0].suggestion, undefined);
assert.equal(state.grades[0].originalSuggestion, undefined);
assert.equal(Boolean(state.grades[0].selected), false);
console.log('Studio grade review reload checks passed');

const rubricEditorCode = script.slice(script.indexOf('    function readRubricOverrides('),
    script.indexOf('    const consistencyPages'));
state.rubricOverrides = {
    7: {questionSetId: 70, strictness: 'strict', gradingGuidance: 'Require units.'}
};
state.rubricEditors = [{qid: 7, questionSetId: 70, rubric: {value: ''}, partEditors: [], partChecklists: []}];
const {readRubricOverrides} = runInNewContext(rubricEditorCode + '\n({readRubricOverrides});', {state});
const preserved = readRubricOverrides()[7];
assert.equal(preserved.strictness, 'strict');
assert.equal(preserved.gradingGuidance, 'Require units.');
state.rubricEditors[0].questionSetId = 71;
assert.equal(readRubricOverrides()[7], undefined);
console.log('Studio rubric editing preserves native Question Settings without migrating them to a replacement question');
