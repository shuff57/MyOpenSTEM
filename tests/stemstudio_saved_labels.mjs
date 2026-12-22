import test from 'node:test';
import assert from 'node:assert/strict';
import {savedLabelGroup,restoredLabelGroup,reviewedLabelUpdate} from '../javascript/stemstudio-restore-labels.js';

test('Renew just the selected rows of the original upload, even after a reorder',()=>{
    const [a,b,c,d,e,f]='abcdef'.split('').map(x=>x.repeat(64));
    const batch='1'.repeat(32),match='2'.repeat(64);
    const links=[{batch:'0'.repeat(32),match,rows:[a,b]},{batch,match,rows:[c,a,b,d]}];
    const before=structuredClone(links);
    const changes=[{from:b,to:e},{from:c,to:f}];
    const proof={batch,match,changes};
    const indices=[1,2];
    assert.deepEqual(reviewedLabelUpdate(links,indices,proof),
        {index:1,link:{batch,match,rows:[f,a,e,d]},group:{batch,match,indices}});
    for (const delta of [{batch:links[0].batch},{match:c},{changes:[]},{changes:[null,changes[0]]},
        {changes:[changes[0],changes[0]]},{changes:[changes[0],{from:c,to:b}]},
        {changes:[changes[0],{from:c,to:e}]},{changes:[changes[0],{from:d,to:'bad'}]}])
        assert.equal(reviewedLabelUpdate(links,indices,{...proof,...delta}),undefined);
    assert.equal(reviewedLabelUpdate(links,[0,2],proof),undefined);
    assert.deepEqual(links,before);
});

function fixture() {
    const unrelated={type:'number',number:'8',points:5,prompt:'Double four.',approved:true,answerSeal:'preserve'};
    const rows=[3,1,2].map(n=>({type:'essay',worksheetImport:true,points:n,sourcePage:2,sourceLabel:'Lab',
        title:'Page 2 · '+n,prompt:'Name each numbered part of the diagram.\n[blank]'}));
    Object.assign(rows[0],{diagram:{id:'studio-'+'a'.repeat(64),alt:'A leaf with arrows.'},
        sourceCheck:{version:1,pageHash:'f'.repeat(64)},referenceKey:'2. Term B\n3. Term C\n1. Term A',
        verified:true,answerVerified:true,verification:'Checked',answerCheck:{old:true},answerSeal:'old'});
    return [unrelated,...rows,{...unrelated}];
}

test('A stored numbered set offers the exact map without creating a file association or changing any field',()=>{
    const rows=fixture(),before=structuredClone(rows),sources=new WeakMap();
    assert.equal(restoredLabelGroup(rows,rows[1],sources,new WeakSet()),undefined);
    const group=savedLabelGroup(rows,rows[1],sources);
    assert.equal(group.source,undefined);
    assert.equal(group.page,2);
    assert.deepEqual(group.rows.map(({q,index,number,answer})=>[q.points,index,number,answer]),
        [[1,2,1,'Term A'],[2,3,2,'Term B'],[3,1,3,'Term C']]);
    assert.deepEqual(rows,before);
    assert.equal(rows.some(q=>sources.has(q)),false);
});

test('Refuse stale evidence, manual work, extra questions and mixed live sources',()=>{
    for (const delta of [{title:'Page 2 · 2'},{prompt:'Name the organ.'},{sourceLabel:'Other'},
        {sourcePage:1},{points:0},{points:1.5},{referenceKey:'Mine'},{approved:true},{answerVerified:true},
        {diagram:fixture()[1].diagram},{sourceDetached:true},{pin:{}},{rubric:'Keep it'},{answerSeal:'teacher'},
        {sourceCheck:{version:1,pageHash:'2'.repeat(64)}},{sourceCheck:null},{type:'string'}]) {
        const rows=fixture();
        Object.assign(rows[2],delta);
        assert.equal(savedLabelGroup(rows,rows[1],new WeakMap()),undefined);
    }
    for (const value of ['2. Second\n3. Third','2. Leaf\n2. Root\n1. Stem','1. First\n2. Second\n3. First',
        '1. First\n2. Second\n3. Root or leaf','2. Second\n3. Third\n1. First\nExtra work.']) {
        const rows=fixture();
        rows[1].referenceKey=value;
        assert.equal(savedLabelGroup(rows,rows[1],new WeakMap()),undefined);
    }
    const rows=fixture();
    for (const q of rows.slice(1,4))
        assert.equal(savedLabelGroup(rows,rows[1],new WeakMap([[q,{}]])),undefined);
    for (const extra of [{...rows[2]},{...rows[2],prompt:'New task.'},{...rows[2],sourceLabel:'Other'}])
        assert.equal(savedLabelGroup([...rows,extra],rows[1],new WeakMap()),undefined);
    for (const delta of [{id:'stock'},{pdfObjects:{}},{params:{}},{kind:'vector'}]) {
        const rows=fixture();
        Object.assign(rows[1].diagram,delta);
        assert.equal(savedLabelGroup(rows,rows[1],new WeakMap()),undefined);
    }
});
