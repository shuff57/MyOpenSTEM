import assert from 'node:assert/strict';
import test from 'node:test';
import {canPreviewRequests,requestProposal} from '../javascript/stemstudio-request-parts.js';

const parts=['(a) Find the height.', '(b) Find the width.'].map(prompt=>({type:'essay',points:1.5,prompt}));
const text=parts.map(part=>part.prompt).join('\n');
const item={type:'essay',worksheetImport:true,points:'3',prompt:'Use the chart.\r\n'+text,
    diagram:{id:'example',alt:'Chart'},referenceKey:'A single reference'};
const reply={prompt:'Use the chart.',parts,notice:'Check both requests.'};

test('Preview retains the labels and awards only written credit, preserving the private original',()=>{
    const original=structuredClone(item);
    const proposed=requestProposal(item,{...reply,parts:parts.map(p=>({...p,number:'8',referenceKey:'private'}))});
    assert.deepEqual(proposed.parts,parts);
    assert.equal(proposed.prompt,reply.prompt);
    assert.equal(proposed.points,3);
    assert.deepEqual(item,original);
    assert.equal(requestProposal({...item,prompt:text},{...reply,prompt:''}).prompt,'Complete each part.');
    for (const prompt of ['Calculate.\n1. 2 + 3\n2. 4 + 5','(i) Name the organ. (ii) State its role.',
        'Part A: What is the mode? Part B: Find the median.']) {
        assert.ok(canPreviewRequests({...item,prompt}));
    }
});

test('An existing field address, scoring rules, or answer options prevent a suggested split',()=>{
    for (const change of [{worksheetImport:false},{type:'number'},{type:'multipart'},{points:2.5},
        {pin:{}},{rubric:'Teacher notes'},{variants:[]},{qid:23},{sketch:{}},{tableCells:[]},
        {responseLayout:{owner:1,fields:[{kind:'written',box:[]}]}},
        {responseLayout:{owner:0,fields:[{kind:'value',box:[5,10,20,30]}]}},
        {responseLayout:{owner:0,fields:[{kind:'drawing',box:[]}]}},
        {prompt:'What is nine minus seven? (a) 3 (b) 2 (c) 6'},
        {prompt:'Read the data. a) 3 b) 7 c) 9. How many samples?'},
        {prompt:'Choose one. '+text},{prompt:'Example ___\n'+text},{prompt:'Read the word bank. '+text}]) {
        assert.equal(canPreviewRequests({...item,...change}),false);
    }
});

test('No missing, reordered, re-keyed, or reweighted part can replace a response',()=>{
    for (const change of [{prompt:'Added instructions.'},{parts:[parts[0]]},
        {parts:[...parts].reverse()},{parts:[parts[0],{...parts[1],type:'number'}]},
        {parts:[parts[0],{...parts[1],points:1}]},{parts:[parts[0],null]},
        {parts:[parts[0],{...parts[1],prompt:'(b) Find the area.'}]}]) {
        assert.equal(requestProposal(item,{...reply,...change}),null);
    }
});
