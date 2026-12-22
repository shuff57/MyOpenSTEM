// node --experimental-default-type=module tests/stemstudio_separate_labels.mjs
import assert from 'node:assert/strict';
import {separateLabelGroup} from '../javascript/stemstudio-separate-labels.js';
import {wordBankGroup,shortLabelName,copiedLabelAnswer} from '../javascript/stemstudio-label-key.js';

assert.equal(shortLabelName('Leaf (blade)'),'Leaf');
assert.equal(shortLabelName('Upper petal (corolla lobe)'),'Upper petal');
assert.equal(shortLabelName('Écorce (cortex)'),'Écorce');
for (const value of ['Leaf','Leaf (blade) tip','Leaf (tip) (outer)','Leaf ()','Leaf (A/B)',
    'Iron (III)','NaCl (aq)','Copper (2+)','Limb (left or right)','Label 2 (known)','A (alpha)',
    'Result (unknown)','Leaf (new\nname)','Leaf (nested (inside))',null]) {
    assert.equal(shortLabelName(value),undefined);
}
assert.equal(copiedLabelAnswer('Label 2: Leaf.',['Leaf (blade)']),true);
assert.equal(copiedLabelAnswer('Label 2: Blade.',['Leaf (blade)']),true);
assert.equal(copiedLabelAnswer('Label 2: corolla lobe.',['Upper petal (corolla lobe)']),true);
assert.equal(copiedLabelAnswer('Diverging arrows.',['Leaf (blade)']),false);

const source={name:'same.png'},another={name:'same.png'};
const tokens=new WeakSet([source,another]);
const question=n=>({
    type:'essay',worksheetImport:true,sourcePage:1,sourceLabel:'same.png · Page 1',title:'Page 1 · '+n,
    points:n,diagram:{id:'cell-diagram',alt:'Cell with numbered arrows'},referenceKey:'Term '+n,
    prompt:'Identify each numbered structure.\nLabel '+n+': ___',
    sourceWarning:'Shared diagram restored by printed number. Labels: 1, 2, 3.'
});
const fixture=()=>[3,1,2].map(question);
function inspect(rows,uploads=rows.map(()=>source),combine=false) {
    const copies=structuredClone(rows);
    const sources=new WeakMap(rows.map((row,i)=>[row,uploads[i]]));
    const merge=combine?row=>wordBankGroup(rows,row,sources,tokens):undefined;
    const groups=rows.map(row=>separateLabelGroup(rows,row,sources,tokens,merge)).filter(Boolean);
    assert.deepEqual(rows,copies);
    return groups;
}
const group=inspect(fixture())[0];
assert.deepEqual(group.rows.map(row=>[row.index,row.number,row.q.points]),[[1,1,1],[2,2,2],[0,3,3]]);
assert.equal(inspect(fixture(),[another,source,source]).length,0);
assert.equal(inspect(fixture(),[]).length,0);
assert.equal(inspect(fixture(),Array(3).fill({name:'same.png'})).length,0);
assert.equal(inspect([...fixture(),...fixture()]).length,0);
assert.equal(inspect([...fixture(),...fixture()],[source,source,source,another,another,another]).length,2);
// A numbered drawing can have no word bank and use "Name". Require the
// recovery notice on all ten rows, in addition to a single confirmed upload.
const marker='Shared diagram restored by printed number. Labels: 1, 2, 3, 4, 5, 6, 7, 8, 9, 10.';
const restored=Array.from({length:10},(_,i)=>({...question(i+1),
    prompt:'Name each numbered structure in the drawing.\nLabel '+(i+1)+': ___',
    sourceWarning:marker+' Check the figure.'}));
assert.deepEqual(inspect(restored)[0].rows.map(row=>row.number),[1,2,3,4,5,6,7,8,9,10]);
assert.equal(inspect(restored,[]).length,0);
assert.equal(inspect(restored,restored.map((_,i)=>i===9?another:source)).length,0);
assert.equal(inspect(restored.slice(0,-1)).length,0);
assert.equal(inspect(restored.map(q=>({...q,sourceWarning:''}))).length,0);
// Even a real upload and exact restoration notices do not prove that a
// teacher inspected a legacy import with no original page metadata.
const legacy=restored.map(({sourcePage,sourceLabel,...q})=>q);
assert.equal(inspect(legacy).length,0);
assert.equal(inspect(legacy,undefined,true).length,0);
assert.equal(inspect(legacy.map(q=>({...q,approved:true}))).length,0);
assert.equal(inspect(restored.map(q=>({...q,prompt:'Explain it. '+q.prompt}))).length,0);
const revised=stem=>restored.map((q,i)=>({...q,prompt:stem+'\nLabel '+(i+1)+': ___'}));
for (const wording of ['labeled','labelled','numbered'])
    assert.equal(inspect(revised('Name the '+wording+' features.')).length,1);
for (const edit of ['Find the area.','Name the shape.','Measure the numbered shapes.'])
    assert.equal(inspect(revised(edit)).length,0);
for (const warning of [undefined,marker+marker,marker.replace('3, 4','4, 3'),marker.replace(', 10',''),marker+'1']) {
    assert.equal(inspect(restored.map((q,i)=>i===9?{...q,sourceWarning:warning}:q)).length,0);
}
for (const change of [
    {sourcePage:2},{sourceLabel:'Other'}, {worksheetImport:false},{title:'Page 1 · 4'},
    {prompt:'Label the item.\nLabel 2: ___'},{prompt:'Identify each numbered structure.\nLabel 3: ___'},
    {diagram:{id:'other'}},{diagram:{id:'cell-diagram',markup:{}}},{sourceWarning:'No recovered numbers'},
    {sourceWarning:['Unknown']},{sourceWarning:'Shared diagram restored by printed number. Labels: 1, 2, 3.4'}
]) {
    const rows=fixture();
    Object.assign(rows[1],change);
    assert.equal(inspect(rows).length,0,JSON.stringify(change));
}
for (const keep of [
    {qid:1},{approved:true},{verified:true},{answerVerified:true},{answerSeal:'signature'},
    {type:'string',blankanswer:'Already graded'},{rubric:'Teacher rubric'},{pin:{x:10,y:20}},
    {referenceKey:'First or second'},{referenceKey:'First\nSecond'},{referenceKey:'[blank]'},{referenceKey:'First 2. Second'},
    {referenceKey:'4. Wrong marker'},{referenceKey:'3.'},{referenceKey:'3.\nStem'},{referenceKey:'No diagram was supplied.'},
    {referenceKey:'Unknown'},{referenceKey:'3. Stem,2.Root'},{referenceKey:'Cannot determine the answer.'},
    {blankalt1:'Old answer'}, {points:0},{unknownTeacherField:'Teacher value'}
]) {
    const rows=fixture();
    Object.assign(rows[0],keep);
    const groups=inspect(rows);
    assert.equal(groups.length,1);
    assert.deepEqual(groups[0].rows.map(row=>row.eligible),[true,true,false]);
    assert.equal(inspect(rows.map(q=>({...q,...keep}))).length,0);
}
const gap=[1,3,4].map(n=>({...question(n),sourceWarning:'Shared diagram restored by printed number. Labels: 1, 3, 4.'}));
assert.equal(inspect(gap).length,0);
for (const q of gap) q.prompt='There is no #2.\n'+q.prompt;
assert.equal(inspect(gap).length,1);
for (const task of ['Explain your reasoning.', 'Choose 2 of these.', 'Label any two.', 'Identify only #1.'])
    assert.equal(inspect(gap.map(q=>({...q,prompt:task+'\n'+q.prompt}))).length,0);

const named=fixture().map(q=>({...q,prompt:q.prompt.replace('Identify each numbered structure.',
    'Name each numbered part of the drawing.')}));
delete named[0].referenceKey;
named[1].referenceKey='1. Stem';
const combined=inspect(named,undefined,true);
assert.equal(combined.length,1);
assert.ok(combined[0].combined);
assert.equal(combined[0].rows[0].suggestion,'Stem');
assert.equal(combined[0].rows[0].q.referenceKey,'1. Stem');
assert.equal(combined[0].rows[2].eligible,false);
for (const extra of ['Name the 4 numbered parts.', 'Label parts 1–3 and 4–5.', 'Except for the first.', 'Calculate its area.'])
    assert.equal(inspect(named.map(q=>({...q,prompt:extra+'\n'+q.prompt})),undefined,true).length,0);
const copies=[...named,...structuredClone(named)];
assert.equal(inspect(copies,[source,source,source,another,another,another],true).filter(group=>group.combined).length,2);
const mixed=new WeakMap([[named[0],source],[named[1],another],[named[2],source]]);
assert.equal(wordBankGroup(named,named[0],mixed,tokens),undefined);
console.log('Separate label source identity, printed positions, gaps, protected rows and repeated uploads passed.');
