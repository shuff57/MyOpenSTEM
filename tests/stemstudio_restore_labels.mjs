import assert from 'node:assert/strict';
import test from 'node:test';
import {restoredLabelGroup,confirmedLabelGroup} from '../javascript/stemstudio-restore-labels.js';
import {labelContextProblems} from '../javascript/stemstudio-label-context.js';

const source={name:'one.png'}, reupload={name:'one.png'};
const uploads=new WeakSet([source,reupload]);
const prompt='The drawing shows numbered structures. Write the name of each part.\n\n[blank]';
function fixture(count=10) {
    const slots=Array.from({length:count},(_,i)=>i+1);
    const rows=slots.map(n=>({title:'Page 1 · '+n,type:'essay',prompt,points:n,sourceWarning:'Review the diagram.',
        verified:false,answerVerified:false,verification:'',worksheetImport:true}));
    rows.push(rows.shift()); // The carrier and marker 1 need not appear first.
    rows[1].diagram={id:'cell-diagram',alt:'Worksheet figure · 1'};
    rows[1].referenceKey=slots.reverse().map(n=>n+'. Term '+n).join('\n');
    return rows;
}
function match(rows,files=rows.map(()=>source)) {
    const before=structuredClone(rows);
    const sources=new WeakMap(rows.map((q,i)=>[q,files[i]]));
    const groups=rows.flatMap(q=>restoredLabelGroup(rows,q,sources,uploads) || []);
    assert.deepEqual(rows,before);
    for (const item of rows) assert.equal(confirmedLabelGroup(rows,item,sources,uploads),undefined);
    return groups;
}
function reject(changes) {
    const rows=fixture();
    changes(rows);
    assert.deepEqual(match(rows),[]);
}

test('Use exact printed title numbers and keys, independent of order and source names',()=>{
    for (const n of [2,3,10,26]) {
        const rows=fixture(n);
        if (n===3) rows[1].diagram.pdfObjects={version:1,cropCheck:'12345678'};
        assert.equal(labelContextProblems(rows).size,n);
        const groups=match(rows);
        assert.equal(groups.length,1);
        const [batch]=groups;
        assert.equal(batch.source,source);
        assert.equal(batch.diagram,rows[1].diagram);
        assert.equal(batch.page,1);
        assert.equal(batch.stem,prompt.split('\n')[0]);
        assert.deepEqual(batch.rows.map(({number,index,answer,q})=>[number,index,answer,q.points]),
            Array.from({length:n},(_,i)=>[i+1,(i+n-1)%n,'Term '+(i+1),i+1]));
    }
    assert.deepEqual(match(fixture(27)),[]);
    const rows=fixture();
    const extra={...rows[0],prompt:'A different question?',title:'Page 1 · 11'};
    assert.equal(match([extra,...rows]).length,1);
    assert.equal(match([...rows.slice(0,4),extra,...rows.slice(4)]).length,0);
});

test('A temporary source association alone, duplicate row or same-name file does not grant permission',()=>{
    const q=fixture();
    assert.equal(match(q,[]).length,0);
    assert.equal(match(q,q.map(()=>({name:source.name}))).length,0);
    for (const slot of [0,1,8,9]) assert.equal(match(q,q.map((_,i)=>i===slot?reupload:source)).length,0);
    assert.equal(match([...q,...fixture()]).length,0);
    const copies=fixture();
    const result=match([...q,...copies],[...q.map(()=>source),...copies.map(()=>reupload)]);
    assert.deepEqual(result.map(x=>x.source),[source,reupload]);
    assert.equal(restoredLabelGroup(q,q[1],new Map(q.map(item=>[item,source])),uploads),undefined);
    assert.equal(restoredLabelGroup(q,q[1],new WeakMap(q.map(item=>[item,source])),new Set([source])),undefined);
    assert.equal(match([...q,q[0]]).length,0);
    const all=Array.from({length:101},()=>({})); all.splice(0,q.length,...q);
    assert.equal(match(all).length,0);
});

test('Source metadata, competing diagrams or keys, and protected teacher work block the entire set',()=>{
    for (const delta of [{sourcePage:1},{sourceLabel:'one.png'},{sourcePage:null},{sourceLabel:''},
        {diagram:{id:'cell-diagram'}},{diagram:{id:'other'}},{diagram:null},{referenceKey:''},{referenceKey:'Correction'},
        {type:'string',blankanswer:'Alternate'},{title:'Page 1 · 10'},{title:'Page 1 · 05'},{title:'Page 2 · 5'},
        {title:'Page 1 - 5'},{title:'Question 5'},{prompt:'Different.'},{prompt:' '+prompt},{worksheetImport:false},
        {approved:true},{verified:true},{answerVerified:true},{verification:'Previously checked'},
        {answerSeal:'signed'},{answerCheck:{}},{sourceCheck:{}},{rubric:'Keep teacher rubric.'},{qid:12},
        {units:'min'},{points:0},{points:1.5},{points:9999},{points:'3'},{variants:'a,3'},{parts:[]},{pin:{}},
        {reference:'Other answer'},{sourceWarning:{}},{sourceWarning:'Shared diagram restored by printed number.'}])
        reject(rows=>Object.assign(rows[3],delta));
    for (const delta of [{id:'../private'},{id:14},{id:''},{source:'editable'},{markup:{}},{labels:'A, B'},
        {kind:'graph'},{alt:42},{params:{}}]) reject(rows=>Object.assign(rows[1].diagram,delta));
    reject(rows=>{rows[0].referenceKey=rows[1].referenceKey;delete rows[1].referenceKey;});
    reject(rows=>{delete rows[1].diagram;});
    reject(rows=>{delete rows[1].referenceKey;});
    reject(rows=>rows.forEach(q=>{q.points=1000;}));
    reject(rows=>rows.push({...rows[0],prompt:'Outside the set.'}));
});

test('Reject incomplete or ambiguous answer maps and assignments that ask for something else',()=>{
    for (const change of ['','Term 1','1.','01. First','11. Eleventh','2. Duplicate','A. Letter',
        '1. Term 2','1. term 2','1. Left or right','1. Both / neither','1. 7','1. Blank','1. [blank]',
        '1. Not visible','1. Cannot determine','1. No answer','1. No diagram was supplied',
        '1. Label + work','1. First 2. Second','1. X\tY','1. <span>','1. '+('x'.repeat(121))])
        reject(rows=>{rows[1].referenceKey=rows[1].referenceKey.replace('1. Term 1',change);});
    for (const extra of ['Choose any label.','Label only one.','Explain your work.','Describe each function.',
        'Part 1.','There is no #2.','Bonus.','Identify the lettered parts.','Label each table. ___','[blank]',
        '1. Term 1','Answer key','1 is Term 1','Describe their functions.',
        'Name the 4 numbered parts.','Label parts 1–4.','Draw a field.','Discuss the labels.'])
        reject(rows=>rows.forEach(q=>{q.prompt=extra+'\n'+q.prompt;}));
    for (const wording of ['Draw a rectangle.','What is the time?','Name anything.','Label these once.'])
        reject(rows=>rows.forEach(q=>{q.prompt=wording+'\n[blank]';}));
    reject(rows=>rows.forEach(q=>{q.prompt='x'.repeat(1970)+'\n'+q.prompt;}));
    reject(rows=>{rows[1].referenceKey='x'.repeat(2001);});
});

test('A genuine printed gap and a matching explicit word bank can be reviewed, without using bank order',()=>{
    const set=fixture(3);
    for (const q of set) {
        q.prompt='There is no #2.\n'+q.prompt;
        q.title=q.title.replace(/\d+$/,s=>String(+s<2?+s:+s+1));
    }
    set[1].referenceKey='4. Cortex\n1. Cuticle\n3. Mesophyll (inner)';
    assert.deepEqual(match(set)[0].rows.map(({number,answer})=>[number,answer]),
        [[1,'Cuticle'],[3,'Mesophyll (inner)'],[4,'Cortex']]);
    for (const q of set) q.prompt='There is no #4. '+q.prompt;
    assert.equal(match(set).length,0);
    const bank=fixture(3);
    for (const q of bank) q.prompt='Label the diagram.\nWord bank: Term 2, Term 3, Term 1\n___';
    assert.equal(match(bank).length,1);
    for (const q of bank) q.prompt=q.prompt.replace('Term 2','Unrelated');
    assert.equal(match(bank).length,0);
});
