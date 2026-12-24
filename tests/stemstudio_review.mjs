import assert from 'node:assert/strict';
import {reviewFilter,suggestFigures,progressText,reviewMessage,holdReason,importSummary,pageRecovery} from '../javascript/stemstudio-review.js';
const items=[{worksheetImport:true,points:1},{worksheetImport:true,points:1,verified:true},{worksheetImport:true,points:1,approved:true},{}];
const cards=items.map(()=>({classList:{toggle(name,on){this.on=on;}},querySelector(){return this.badge;},badge:{}}));
// An automatic check is not the teacher's approval.
assert.deepEqual(reviewFilter(items,true,cards),{active:true,pending:2});
assert.deepEqual(cards.map(c=>c.hidden),[false,false,true,true]);
assert.equal(cards[0].badge.textContent,'Needs review');
assert.equal(cards[1].badge.textContent,'Needs review');
items[0].approved=items[1].approved=true;
assert.deepEqual(reviewFilter(items,true,cards),{active:false,pending:0});
assert.ok(cards.every(c=>!c.hidden));
const savedCheck={worksheetImport:true,answerCheck:'blind',answerSeal:'prior',verified:false,answerVerified:false};
for (const term of ['standard deviation','Std. dev.','SD','standard-deviation']) {
    const prompt='Find the sample '+term+' of −3, 2, 7.';
    const source={...savedCheck,prompt,type:'choices',sourceWarning:'Check the unit.'};
    const message=reviewMessage(source);
    assert.match(message,/Check the unit\..*n for a population.*n − 1 for a sample.*square root.*only one option/u);
    assert.equal(source.sourceWarning,'Check the unit.');
    assert.equal(reviewMessage({...source,approved:true}),'Check the unit.');
    assert.equal(reviewMessage({...source,verified:true}),'Check the unit.');
    assert.match(reviewMessage({worksheetImport:true,type:'multipart',parts:[{prompt}]}),/standard deviation/);
}
assert.equal(reviewMessage({worksheetImport:true,prompt:'How many SD cards fit in the box?'}),'');
assert.match(reviewMessage({...savedCheck,type:'choices',prompt:'Find the mode of 3, 3, 5, 5.'}),/full list.*tie.*one option/);
assert.equal(reviewMessage({worksheetImport:true,prompt:'Find the range of the function f.'}),'');
assert.equal(reviewMessage({worksheetImport:true,prompt:'Calculate the average acceleration.'}),'');
assert.equal(reviewMessage({worksheetImport:true,prompt:'What does this symbol mean?'}),'');
assert.match(reviewMessage({...savedCheck,type:'number'}),/Check each saved answer/);
assert.match(reviewMessage({...savedCheck,type:'choices'}),/exactly one option/);
assert.equal(reviewMessage({...savedCheck,approved:true}),'');
assert.equal(reviewMessage({...savedCheck,verified:true,answerVerified:true}),'');
assert.equal(reviewMessage({...savedCheck,answerSeal:undefined}),'');
// Every import no automatic check finished says why, in words.
const held={worksheetImport:true,type:'essay',referenceKey:'1.60 J',verified:false,answerVerified:false};
assert.match(holdReason(held),/^Held for your review: no automatic check has confirmed this answer/);
assert.match(holdReason({...held,answerVerified:true}),/passed its automatic check.*not fully checked/);
assert.match(holdReason({...held,referenceKey:' '}),/no answer key/);
assert.match(holdReason({...held,type:'number',number:''}),/no answer key/);
assert.match(holdReason({...held,type:'number',number:0}),/no automatic check/);
for (const type of ['table','multipart','string','choices']) assert.ok(holdReason({worksheetImport:true,type}));
assert.equal(holdReason({...held,approved:true}),'');
assert.equal(holdReason({...held,verified:true}),'');
assert.equal(holdReason({...held,worksheetImport:false}),'');
const entries=[{id:'shelf-1',title:'Lab thermometer'},{id:'spring',title:'Spring force'},{id:'native-wave',title:'Wave graph'}];
for(const [index,prompt] of ['Read the thermometer','Measure the spring force','Compare both waves'].entries())
    assert.equal(suggestFigures(entries,{prompt})[0].id,entries[index].id);
assert.equal(progressText(null),'');
const partialPages={first:4,last:7,through:5};
assert.deepEqual(pageRecovery(partialPages),{read:2,total:4,next:6,last:7,saved:'pages 4–5',remaining:'pages 6–7'});
assert.equal(pageRecovery({...partialPages,through:4}).saved,'page 4');
assert.equal(pageRecovery({...partialPages,through:6}).remaining,'page 7');
assert.equal(pageRecovery({...partialPages,through:3}).saved,'');
for (const change of [{first:0},{through:2},{through:7},{last:24},{through:'5'},{last:Infinity}])
    assert.equal(pageRecovery({...partialPages,...change}),null);
assert.equal(progressText({stage:'inventory',partialPages,questions:0,seconds:6}),
    'Checking page 6 · 2 of 4 selected pages read · 0m 06s');
assert.match(progressText({stage:'conversion',partialPages,questions:0,seconds:21}),/Recovery copy for pages 4–5/);
assert.match(progressText({stage:'verification',keys:5,questions:7,seconds:123}),/independently · 5 of 7 keys available · 2m 03s/);
const grid={questions:2,fields:90,keyed:77};
assert.equal(importSummary(2,grid,true),'2 questions imported · 77 of 90 answer fields with keys');
assert.equal(importSummary(1,{questions:1,fields:1,keyed:1}),'1 question · 1 answer field with a key');
assert.equal(importSummary(1,{questions:1,fields:1,keyed:0},true),'1 question imported · 1 answer field without a key');
assert.equal(importSummary(1,grid),'1 question');
const planned={questions:1,fields:9,keyed:0,pendingTables:1};
assert.equal(importSummary(1,planned,true),
    '1 question imported · 0 of 9 planned answer fields with keys · 1 table still uses one written response');
assert.equal(progressText({stage:'answers',seconds:5,...planned}),
    'Writing answer keys · 1 question · 0 of 9 planned answer fields with keys · 0m 05s');
assert.match(importSummary(2,{...grid,pendingTables:2}),/2 tables still use one written response each$/);
assert.equal(importSummary(1,{questions:1,fields:1,keyed:0,missingTableKeys:1}),'1 question · 1 table cell needs a key');
assert.equal(importSummary(2,{...grid,missingTableKeys:13},true),
    '2 questions imported · 77 of 90 answer fields with keys · 13 table cells need keys');
assert.match(importSummary(2,{...grid,missingTableKeys:14}),/with keys$/);
assert.equal(progressText({stage:'verification',...grid,missingTableKeys:13,seconds:61}),
    'Checking answers independently · 2 questions · 77 of 90 answer fields with keys · 1m 01s');
for (const bad of [null,undefined,{...grid,keyed:91},{...grid,keyed:-1},{...grid,keyed:'Private key'}])
    assert.equal(importSummary(2,bad,true),'2 questions imported');
assert.equal(progressText({stage:'answers',seconds:5,...grid,keyed:0,keys:1}),
    'Writing answer keys · 2 questions · 0 of 90 answer fields with keys · 0m 05s');
assert.equal(progressText({stage:'source',seconds:100,...grid,keys:1}),
    'Comparing with the worksheet · 2 questions · 77 of 90 answer fields with keys · 1m 40s');
assert.equal(progressText({stage:'redraw',seconds:3,questions:0,fields:0,keyed:0}),'Rebuilding figure · 0m 03s');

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

// The checked save normalizes source labels and verification. A repair may
// replace a different row, even if both uploads have the same source title.
const rows=[1,2].map(i=>({worksheetImport:true,sourceLabel:' Scan ',sourcePage:1,
    title:'Example',prompt:'Read this scale',number:String(i),diagram:{id:'same-image'}}));
state.draft={questions:rows};
rows.forEach((q,i)=>cropSources.set(q,files[i]));
session.reset();
const normalized=()=>rows.map(item=>({...item,sourceLabel:'Scan',approved:false,verified:false,sourceWarning:'Review'}));
session.adoptCheckedDraft({questions:normalized()});
session.acknowledge();
assert.deepEqual(associations(),files);
assert.equal(JSON.stringify(state.draft).includes('pdf'),false);
const repaired=normalized();
repaired[1].number='3';
session.adoptCheckedDraft({questions:repaired});
session.change();
assert.deepEqual(associations(),[files[0],undefined]);
byId('undo-draft').onclick();
assert.deepEqual(associations(),files);
session.adoptCheckedDraft({questions:normalized().reverse()});
assert.deepEqual(associations(),[undefined,undefined]);
session.reset();
session.adoptCheckedDraft({questions:[rows[0],rows[1]]});
session.adoptCheckedDraft({questions:[normalized()[0]]});
assert.deepEqual(associations(),[undefined]);
session.reset();

const missing='No answer was supplied. Verify the prompt and add a key or use manual grading.';
const original='Visible crop. '+missing+' Check the units.';
const question=Object.freeze({type:'number',number:'0',sourceWarning:original,answerVerified:true});
const checked='Visible crop. This key was checked. Check the units.';
const pending='Visible crop. Check the prompt and answer against the original worksheet. Check the units.';
assert.equal(reviewMessage(question),'Visible crop. This key was checked. Check the original prompt. Check the units.');
assert.equal(reviewMessage({...question,verified:true}),checked);
assert.equal(reviewMessage({...question,number:0,verified:true,answerVerified:undefined}),checked);
assert.equal(reviewMessage({...question,answerVerified:false}),pending);
assert.equal(reviewMessage({...question,answerVerified:false,verified:true}),pending);
for (const number of ['', '  ', '[blank]', '___', 'null', null, undefined, NaN, false])
    assert.equal(reviewMessage({...question,number,referenceKey:'Prior note'}),original);
assert.equal(reviewMessage({...question,type:'essay',referenceKey:'  '}),original);
assert.equal(reviewMessage({...question,type:'essay',referenceKey:'Written solution',verified:true}),checked);
assert.equal(reviewMessage({...question,sourceWarning:'Check the units.'}),'Check the units.');
assert.equal(reviewMessage({...question,sourceWarning:undefined}),'');
{
    const sourceWarning='Check source. Fill every empty answer cell before assigning.';
    const first={answer:'unknown'},second={answer:''};
    const item={type:'table',worksheetImport:true,sourceWarning,table:{rows:[
        ['a','b','c'],['R',first,second],['S',{answer:'null',grading:'text'},{answer:'0'}]]}};
    assert.match(reviewMessage(item),/2 remaining blanks/);
    first.grading='written';
    assert.match(reviewMessage(item),/last blank/);
    second.grading='written';
    assert.match(reviewMessage(structuredClone(item)),/Check source\. Review the answer keys and 2 teacher-graded responses/);
    assert.equal(item.sourceWarning,sourceWarning);
    first.grading='text';
    second.grading='number';
    second.answer='1';
    assert.match(reviewMessage(item),/completed answer keys/);
}
assert.equal(question.sourceWarning,original);
