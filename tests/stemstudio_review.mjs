import assert from 'node:assert/strict';
import {reviewFilter,suggestFigures,progressText,reviewMessage} from '../javascript/stemstudio-review.js';
const items=[{worksheetImport:true},{worksheetImport:true,verified:true},{worksheetImport:true,approved:true},{}];
const cards=items.map(()=>({classList:{toggle(name,on){this.on=on;}},querySelector(){return this.badge;},badge:{}}));
assert.deepEqual(reviewFilter(items,true,cards),{active:true,pending:1});
assert.deepEqual(cards.map(c=>c.hidden),[false,true,true,true]);
assert.equal(cards[0].badge.textContent,'Needs review');
items[0].approved=true;
assert.deepEqual(reviewFilter(items,true,cards),{active:false,pending:0});
assert.ok(cards.every(c=>!c.hidden));
const entries=[{id:'shelf-1',title:'Lab thermometer'},{id:'spring',title:'Spring force'},{id:'native-wave',title:'Wave graph'}];
for(const [index,prompt] of ['Read the thermometer','Measure the spring force','Compare both waves'].entries())
    assert.equal(suggestFigures(entries,{prompt})[0].id,entries[index].id);
assert.equal(progressText(null),'');
assert.match(progressText({stage:'verification',keys:5,questions:7,seconds:123}),/independently · 5 of 7 keys available · 2m 03s/);

// Editing and rolling back a mixed-file draft must never send the original
// document to autosave or attach the second worksheet to the first question.
const {draftSession}=await import('../javascript/stemstudio-session.js');
globalThis.window={addEventListener(){}};
globalThis.document={addEventListener(){}};
const elements=new Map();
function byId(id) {
    if (!elements.has(id)) elements.set(id,{addEventListener(){},replaceChildren(){}});
    return elements.get(id);
}
const state={draft:{questions:[{title:'One'},{title:'Two'}]}};
const files=[{name:'first.pdf'},{name:'second.pdf'}];
const cropSources=new WeakMap(state.draft.questions.map((item,i)=>[item,files[i]]));
const session=draftSession({state,cropSources,byId,invalidateDraft(){},renderDraft(){},api:()=>assert.fail('Unexpected save')});
session.reset();
state.draft.questions.reverse();
session.change();
state.draft.questions.pop();
session.change();
const associations=()=>state.draft.questions.map(q=>cropSources.get(q));
byId('undo-draft').onclick();
assert.deepEqual(associations(),[files[1],files[0]]);
byId('undo-draft').onclick();
assert.deepEqual(associations(),files);
byId('redo-draft').onclick();
byId('redo-draft').onclick();
assert.deepEqual(associations(),[files[1]]);
assert.equal(JSON.stringify(state.draft).includes('pdf'),false);
session.reset();

const original='Visible crop. No answer was supplied. Verify the prompt and add a key or use manual grading. Check the units.';
const question={sourceWarning:original,answerVerified:true};
assert.equal(reviewMessage(question),'Visible crop. This key was generated and checked. Check the original prompt. Check the units.');
assert.equal(reviewMessage({...question,verified:true}),'Visible crop. This key was generated and checked. Check the units.');
assert.equal(reviewMessage({...question,answerVerified:false}),original);
assert.equal(question.sourceWarning,original);
