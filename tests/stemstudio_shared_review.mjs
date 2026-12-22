import assert from 'node:assert/strict';
import test from 'node:test';
import {sharedBlank} from '../javascript/stemstudio-review.js';
import {reviewSharedBlanks} from '../javascript/stemstudio-shared-blank.js';

const prompt='Work | Answer\n___ | ___\nInitial reading ___%. Final reading [blank]%.';
const parts=['Explain the result.','Compare the change.','Discuss measurement uncertainty.']
    .map((prompt,i)=>({type:'essay',points:i ? .33 : .34,prompt,referenceKey:'Private '+i}));
const item={type:'multipart',worksheetImport:true,points:1,prompt,parts,diagram:{id:'ruler-reading',alt:'Reading scale'}};

test('two deliberate written additions retain every original task and divide exactly one point',()=>{
    const original=structuredClone(item);
    const result=reviewSharedBlanks(item,['essay','essay']);
    assert.equal(result.points,1);
    assert.equal(result.index,3);
    assert.equal(result.added,true);
    assert.equal(result.prompt,'Work | Answer\n___ | ___\nInitial reading (Response A)%. Final reading (Response B)%.');
    assert.deepEqual(result.parts.map(p=>p.points),[.2,.2,.2,.2,.2]);
    assert.deepEqual(result.parts.slice(0,3),parts.map(p=>({...p,points:.2})));
    assert.ok(result.parts.slice(3).every(p=>p.type==='essay' && !p.referenceKey));
    assert.equal(sharedBlank({...item,...result}),undefined);
    assert.equal(reviewSharedBlanks({...item,...result},['essay','essay']),undefined);
    assert.deepEqual(item,original);
});

test('explicit links, additional fields and ungraded examples may be mixed without relabelling existing parts',()=>{
    const exercise={...item,prompt:'Sample setup ___ (ungraded). First value ___. Final value ___.',parts:[
        {type:'number',prompt:'Final reading.',points:.34,number:'5',tolerance:'0'},...parts.slice(1)
    ]};
    const result=reviewSharedBlanks(exercise,['workspace','essay','part0']);
    assert.equal(result.prompt,'Sample setup (ungraded workspace) (ungraded). First value (Response A). Final value (Response B).');
    assert.deepEqual(result.sharedResponses,['Response A','Response B']);
    assert.equal(result.index,3);
    assert.equal(result.added,true);
    assert.equal(result.parts.length,4);
    assert.deepEqual(result.parts[0],{...exercise.parts[0],points:.25,prompt:'Response B. Final reading.'});
    assert.equal(sharedBlank({...exercise,...result}),undefined);
    const ambiguous={...item,prompt:'Trial ___. Trial ___.'};
    for (const plan of [[],['part1'],['','part0'],['part1','part1'],['essay','part3'],['part01','essay'],['number','workspace']])
        assert.equal(reviewSharedBlanks(ambiguous,plan),undefined);
    const kept=reviewSharedBlanks(ambiguous,['part1','workspace']);
    assert.deepEqual(kept.sharedResponses,['Response A']);
    assert.equal(kept.parts[1].referenceKey,parts[1].referenceKey);
    assert.equal(kept.parts.length,3);
    assert.deepEqual(kept.parts.map(p=>p.points),[.34,.33,.33]);
    assert.equal(sharedBlank({...ambiguous,...kept}),undefined);
});

test('existing layouts, literal examples, linked fields, optional parts and partial repairs stay out',()=>{
    const crowded=Array.from({length:11},(_,i)=>({...parts[1],points:i===0 ? .1 : .09}));
    for (const change of [
        {worksheetImport:false},{qid:1},{variants:'x'},{responseLayout:{owner:0}},{pin:{x:9,y:9}},
        {parts:[{...parts[0],pin:{x:5,y:5}},...parts.slice(1)]},{points:2},{bestOf:1},{parts:crowded},
        {prompt:'Context (for reference only)\nExample ___\n\nQuestion\nScore ___.'},
        {prompt:'Example: “Data ___.” Count the underscores. Record ___.'},
        {prompt:'Only one response ___.'},{prompt:'Trial ___. '.repeat(9)},
        {prompt:'Already (Response A). Then ___ and ___.',sharedResponses:['Response A']},
        {prompt:'Two quantities ___ and ___.',parts:[{...parts[0],points:.5,prompt:'Blank 1 ___'},
            {...parts[1],points:.5,prompt:'Blank 2 ___'}]},
        {parts:[{type:'number',prompt:'Velocity ___, speed ___.',number:'4',points:.34},...parts.slice(1)]}
    ]) assert.equal(reviewSharedBlanks({...item,...change},['essay','essay']),undefined,JSON.stringify(change));
    assert.throws(()=>reviewSharedBlanks({...item,prompt:'x'.repeat(1989)+' ___ ___'},['essay','essay']),/Shorten/);
});
