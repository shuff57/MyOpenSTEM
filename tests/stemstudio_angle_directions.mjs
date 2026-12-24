import test from 'node:test';
import assert from 'node:assert/strict';
import {anglePages,withAngleDirection} from '../javascript/stemstudio-angle-directions.js';
import {angleDirectionIssue,angleConditions,singleAnglePrompt} from '../javascript/stemstudio-angle-context.js';
import {angleSuggestion} from '../javascript/stemstudio-angle-answer.js';
import {angleDrawing,angleRedrawKeyCheck} from '../javascript/stemstudio-angle-redraw.js';
import {numericChoice,numericProposals} from '../javascript/stemstudio-numeric-review.js';

const row=(i=0)=>({
    type:'essay',worksheetImport:true,points:2+i,sourcePage:1,sourceLabel:'Upload · Page 1',title:'Figure '+(i+1),
    diagram:{id:'studio-'+String(i).padStart(64,'0'),alt:'Original drawing '+(i+1)},
    prompt:i===15?'Exam question: Calculate the value of \\(y\\).':'Find the missing angle y.',
    referenceKey:'y = '+(26+6*i)+'°',verified:true,answerVerified:true,approved:false,answerSeal:'old',
    answerCheck:'old',sourceCheck:{version:1},verification:'Previous check',sourceWarning:'Check the marks.'
});

test('Restoring a page heading keeps all sixteen teacher proposals, keys, weights and image identities',()=>{
    const items=Array.from({length:16},(_,i)=>row(i));
    const original=structuredClone(items);
    assert.equal(numericProposals(items).length,16);
    const revised=items.map((q,i)=>withAngleDirection(q,i<9?'right':'straight'));
    assert.deepEqual(items,original);
    const rows=numericProposals(revised);
    assert.equal(rows.length,16);
    for (const [i,q] of revised.entries()) {
        const kind=i<9?'right':'straight';
        assert.ok(q.prompt.startsWith(angleConditions[kind]+' '));
        assert.equal(angleDrawing(q).requiredKind,kind);
        assert.equal(q.type,'essay');
        assert.equal(q.diagram,items[i].diagram);
        for (const name of ['points','title','referenceKey','sourceWarning','sourcePage','sourceLabel'])
            assert.equal(q[name],items[i][name]);
        for (const name of ['approved','verified','answerVerified']) assert.equal(q[name],false);
        for (const name of ['sourceCheck','answerCheck','answerSeal','verification']) assert.equal(name in q,false);
        assert.equal(withAngleDirection(q,'point'),undefined);
        const numeric=numericChoice(rows[i]).next;
        assert.equal(numeric.number,String(26+6*i));
        assert.equal(numeric.approved,false);
        assert.equal(angleDrawing(numeric).requiredKind,kind);
    }
});

test('Reject ambiguous prompts, contradictory givens, incompatible keys and edited crops',()=>{
    const q=row();
    for (const prefix of ['The two angles form a right angle.','The 3 angles form a straight line.',
        'The four angles meet around a point.','The outer angle is a right angle.']) {
        const prompt=prefix+' '+q.prompt;
        const a={...q,prompt};
        assert.equal(angleSuggestion(a),'26');
        assert.equal(singleAnglePrompt(prompt).requiredKind,angleDrawing(a).requiredKind);
        assert.equal(withAngleDirection(a,'right'),undefined);
    }
    for (const prefix of ['The diagrams look square.','A right angle is shown.','The triangles form a straight line.',
        'The outer angle is a right angle. The angles lie on a straight line.','The five angles meet around a point.']) {
        const a={...q,prompt:prefix+' '+q.prompt};
        assert.equal(angleSuggestion(a),null);
        assert.equal(angleDrawing(a),undefined);
        assert.equal(withAngleDirection(a,'right'),undefined);
    }
    for (const change of [{referenceKey:'90°'},{referenceKey:'99°'},{referenceKey:'z = 26°'},
        {rubric:'Show work'},{approved:true},{type:'number'},{prompt:'Find y. Explain your reasoning.'},
        {hintNotes:'One hint'},{diagram:{...q.diagram,markup:{layers:[]}}},
        {diagram:{...q.diagram,originalCrop:q.diagram}},{diagram:{...q.diagram,labels:'ABC'}},
        {diagram:{...q.diagram,source:'geometry-diagram'}},{sourcePage:null},{sourcePage:0}]) {
        assert.equal(withAngleDirection({...q,...change},'right'),undefined);
    }
    for (const [kind,total] of [['right',90],['straight',180],['point',360]]) {
        const item={...q,prompt:angleConditions[kind]+' '+q.prompt};
        assert.equal(angleDirectionIssue(item),'');
        assert.equal(angleDirectionIssue({...item,type:'number',number:'26.0'}),'');
        assert.ok(angleDirectionIssue({...item,type:'number',number:'28'}));
        assert.ok(angleDirectionIssue({...item,type:'number',number:'0x1a'}));
        assert.ok(angleDirectionIssue({...item,referenceKey:total+' degrees'}));
        for (const value of [0,-1,total,total+.1]) {
            assert.ok(angleDirectionIssue({...item,referenceKey:value+'°'}));
            assert.ok(angleDirectionIssue({...item,type:'number',number:String(value),referenceKey:''}));
        }
        const invalid={...item,referenceKey:total+'°'};
        const events={},approval={};
        angleRedrawKeyCheck({item:invalid,approval,card:{addEventListener(k,f){events[k]=f;}},node:()=>({setAttribute(){}})});
        assert.equal(approval.disabled,true);
        invalid.referenceKey='26°';
        events.input();
        assert.equal(approval.disabled,false);
    }
});

test('Repeated uploads, missing provenance, changed IDs and duplicate copies cannot merge',()=>{
    const captures=new WeakMap(),pages=anglePages(captures);
    const one={},two={};
    const rows=[row(),row(1),{...row(2),sourcePage:2},{...row(3),sourcePage:2}];
    rows[0].diagram.pdfObjects={version:1,cropCheck:'12345678'};
    const again=structuredClone(rows);
    rows.forEach(q=>captures.set(q,one));
    again.forEach(q=>captures.set(q,two));
    pages.register(two,rows);
    assert.deepEqual(pages.groups(rows),[]);
    pages.register(one,rows);
    assert.deepEqual(pages.groups(again),[]);
    pages.register(two,again);
    assert.deepEqual(pages.groups([...rows,...again]).map(g=>g.rows.map(r=>r.index)),[[0,1],[2,3],[4,5],[6,7]]);
    const duplicate=structuredClone(rows[0]);
    captures.set(duplicate,one);
    assert.deepEqual(pages.groups([rows[0],duplicate,rows[1]]),[]);
    for (const change of [{prompt:'Find angle y.'},{sourcePage:2},{title:'Manual correction'},
        {diagram:{...rows[0].diagram,id:row(17).diagram.id}},{diagram:{...rows[0].diagram,alt:'Other'}}]) {
        const copy={...rows[0],...change};
        captures.set(copy,one);
        assert.deepEqual(pages.groups([rows[1],copy]),[]);
    }
    const undo=structuredClone(rows);
    undo.forEach(q=>captures.set(q,one));
    assert.equal(pages.groups(undo).length,2);
});
