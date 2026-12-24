import assert from 'node:assert/strict';
import test from 'node:test';
import {trailingLines,trailingProposal} from '../javascript/stemstudio-request-parts.js';
import {questionReference} from '../javascript/stemstudio-review.js';
import {pointProblem} from '../javascript/stemstudio-credits.js';

const first={type:'number',points:0.49,prompt:'Height: ___ m',number:'9',units:'m',tolerance:'0.1'};
const follow='Sketch a comparison\nusing values from\nquestion 8.';
const last={type:'essay',points:'0.51',prompt:'Width: [blank]\nm\n'+follow,referenceKey:'Private width'};
const q={type:'multipart',worksheetImport:true,points:1,parts:[first,last],prompt:'Measure the rectangle.',
    referenceKey:'Private combined key',diagram:{id:'ruler-reading',alt:'A printed scale.'}};
const withLast=change=>({...q,parts:[first,{...last,...change}]});

test('Choose the start and the key owner explicitly. Printed units and the citation survive.',()=>{
    for (const nl of ['\n','\r\n','\r','\u2028']) {
        const item=withLast({prompt:last.prompt.replaceAll('\n',nl)});
        const before=structuredClone(item);
        const source=trailingLines(item);
        assert.deepEqual(source.starts,[1,2,3]);
        assert.equal(source.keyed,true);
        assert.ok(!JSON.stringify(source).includes('Private'));
        for (const bad of [null,-1,'2',0,1.5,4,5]) assert.equal(trailingProposal(item,bad,'original'),undefined);
        for (const bad of [undefined,null,0,'both','']) assert.equal(trailingProposal(item,2,bad),undefined);
        for (const owner of ['original','follow']) {
            const plan=trailingProposal(item,2,owner);
            assert.equal(plan.index,2);
            assert.deepEqual(plan.parts,[first,
                {type:'essay',points:0.26,prompt:'Width: [blank]\nm',referenceKey:owner==='original'?last.referenceKey:''},
                {type:'essay',points:0.25,prompt:follow,referenceKey:owner==='follow'?last.referenceKey:''}]);
            assert.equal(pointProblem({...item,...plan}),undefined);
            assert.equal(questionReference({...item,...plan}).part,2);
        }
        assert.deepEqual(item,before);
    }
});

test('Append a single unplaced field without changing any earlier coordinates, grading or image',()=>{
    const cropId='studio-'+'a'.repeat(64);
    const layout={owner:0,figureBox:[40,30,900,800],cropId,
        fields:[{kind:'value',box:[125,125,200,170]},{kind:'written',box:[]}]};
    const item={...q,diagram:{id:cropId,alt:'Printed rectangle',allowPartialPins:true},responseLayout:layout,
        parts:[{...first,pin:{x:31,y:40}}, {...last,referenceKey:'',prompt:'Width: ___ m\nExplain your estimate.'}]};
    const before=structuredClone(item);
    const result=trailingProposal(item,1);
    assert.deepEqual(result.parts[0],item.parts[0]);
    assert.deepEqual(result.parts.slice(1).map(p=>p.referenceKey),['','']);
    assert.deepEqual(result.responseLayout,{...layout,fields:[...layout.fields,{kind:'written',box:[]}]});
    assert.deepEqual(item,before);
    for (const change of [{owner:1},{owner:2},{fields:layout.fields.slice(0,1)},
        {fields:[layout.fields[0],{kind:'label',box:[]}]},{fields:[layout.fields[0],{kind:'written',box:[200,200,290,260]}]}])
        assert.equal(trailingLines({...item,responseLayout:{...layout,...change}}),undefined);
});

test('Respect native capacity, optional grading, approval, placements, field keys and the minimum cent',()=>{
    for (const [length,type,eligible] of [[7,'number',true],[8,'number',false],[11,'string',true],[12,'essay',false]]) {
        const parts=Array.from({length:length-1},()=>({type,points:1,prompt:'A measurement'}));
        parts.push({...last,points:1});
        assert.equal(!!trailingProposal({...q,parts,points:length},2,'original'),eligible);
    }
    const cents=n=>({...q,parts:[{...first,points:(100-n)/100},{...last,points:n/100}]});
    assert.equal(trailingLines(cents(1)),undefined);
    assert.deepEqual(trailingProposal(cents(2),2,'original').parts.map(p=>p.points),[0.98,0.01,0.01]);
    for (const change of [{type:'essay'},{worksheetImport:false},{approved:true},{verified:true},{points:2},{qid:3},
        {bestOf:1},{variants:[]},{sharedResponses:['Response A']},{prompt:'Unlinked ___'},
        {referenceKey:['private']},{prompt:'Optional extra.'},{diagram:{id:'shape',labels:['A','B']}}])
        assert.equal(trailingLines({...q,...change}),undefined);
    for (const change of [{pin:{}},{rubric:'Grade separately'},{sketch:{mode:'freehand'}},{referenceKey:{}},
        {type:'number'},{blankanswer:'private'},{prompt:'Explain your comparison.'},
        {prompt:'Width ___ m\nUse the diagram shown.'},{prompt:'Width ___ and height ___\nCompare.'},
        {prompt:'__\nOptional: Explain.'},{prompt:'Width ___ using data from\nquestion 4. Sketch the shape.'},
        {prompt:'Width ___\nExplain '+'x'.repeat(2000)},{prompt:'Width ___\n'+'Draw.\n'.repeat(36)}])
        assert.equal(trailingLines(withLast(change)),undefined,JSON.stringify(change));
});
