import assert from 'node:assert/strict';
import test from 'node:test';
import {angleDrawing,angleAnswerChange,angleRedrawSpec,angleRedrawKeyCheck} from '../javascript/stemstudio-angle-redraw.js';

const settings={kind:'straight',variable:'p',position:0,start:4,clockwise:true,givens:[67]};
const {spec}=angleRedrawSpec(settings);
const crop={id:'studio-'+'a'.repeat(64),alt:'Original'};
const item={
    type:'multipart',worksheetImport:true,prompt:'Diagram not drawn to scale.',sourceCheck:{angleBasis:'line'},
    responseLayout:{owner:0,fields:[{kind:'value',box:[]},{kind:'written',box:[]}]},
    parts:[{type:'number',number:'113',prompt:'(i) Find the angle marked p. ___°'},
        {type:'essay',prompt:'(ii) Give a reason for your answer. ___',referenceKey:'A private explanation.'}],
    diagram:{...spec,id:'studio-'+'b'.repeat(64),originalCrop:crop}
};

test('A saved angle opens with its original image and does not silently rewrite either key',()=>{
    const original=structuredClone(item);
    const view=angleDrawing(item);
    assert.deepEqual(view.settings,settings);
    assert.deepEqual(view.crop,crop);
    assert.equal(view.key,113);
    assert.equal(view.requiredKind,'straight');
    assert.equal(angleAnswerChange(item,114),undefined);
    assert.deepEqual(item,original);
    assert.equal(angleDrawing({...item,diagram:crop},true),undefined);
});
test('Changing the reason task, response positions, letter or ownership disables guided editing',()=>{
    for (const edit of [q=>q.parts.reverse(),q=>q.parts.push(q.parts[1]),q=>q.responseLayout.owner=1,
        q=>q.parts[0].prompt='(i) Find angle q.',q=>q.parts[1].prompt='(ii) Give a reason and find angle z.',
        q=>q.responseLayout.fields[1].kind='value',q=>q.responseLayout.fields[0].box=[1,2,3,4],
        q=>q.prompt='The angles form a right angle.',q=>q.parts[0].type='essay']) {
        const q=structuredClone(item);
        edit(q);
        assert.equal(angleDrawing(q),undefined);
    }
});
test('A changed numeric answer blocks approval independently of the written reason',()=>{
    const q=structuredClone(item);
    const handlers={},note={setAttribute(){}},approval={disabled:false};
    angleRedrawKeyCheck({item:q,approval,node:()=>note,card:{addEventListener:(n,fn)=>handlers[n]=fn}});
    assert.equal(note.hidden,true);
    q.parts[0].number='112';
    handlers.input();
    assert.equal(approval.disabled,true);
    assert.match(note.textContent,/113/);
    q.parts[0].number='113';
    handlers.input();
    assert.equal(note.hidden,true);
    assert.equal(approval.disabled,false);
});
