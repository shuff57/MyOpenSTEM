// Teacher-selected drawings and their association with source rows.
// No DOM, uploads or renderer needed.
import test from 'node:test';
import assert from 'node:assert/strict';
import {flowerPlan,flowerReviewIssue} from '../javascript/stemstudio-flower-plan.js';
import {flowerQuestionIssue,guidedFlower,rawCrop} from '../javascript/stemstudio-flower-sheet.js';
import {flowerSpec} from '../javascript/stemstudio-flower-drawing.js';
import {restoredMarker} from '../javascript/stemstudio-label-key.js';
import {separateLabelGroup} from '../javascript/stemstudio-separate-labels.js';

const original={id:'studio-'+'a'.repeat(64),alt:'Flower with three numbered lines'};
const stem='Identify each numbered part in this flower diagram.';
const copy=x=>structuredClone(x);
const blank=(n,answer)=>({prompt:n+' ___',type:'string',blankanswer:answer,points:n});
const multipart=()=>({prompt:stem,type:'multipart',diagram:copy(original),worksheetImport:true,points:6,
    parts:[blank(3,'Pistil (carpel)'),blank(1,'Stigma'),blank(2,'Petal')]});
function labels() {
    return multipart().parts.map(({prompt,blankanswer,points})=>{
        const n=prompt[0];
        return {sourcePage:1,sourceLabel:'drawing.pdf · Page 1',sourceWarning:restoredMarker+' Labels: 1, 2, 3.',
            prompt:stem+'\nLabel '+n+': ___',title:'Page 1 · '+n,diagram:copy(original),
            type:'essay',worksheetImport:true,referenceKey:n+'. '+blankanswer,points};
    });
}
function request(questions,index=0) {
    const source={};
    return {draft:{questions},item:questions[index],confirmedUploads:new Set([source]),
        cropSources:new WeakMap(questions.map(q=>[q,source]))};
}
function drawn(qs,set='c') {
    const plan=flowerPlan(request(qs));
    const image={...flowerSpec(plan.value),id:'studio-'+'b'.repeat(64),
        originalCrop:copy(original),flowerSet:set.repeat(32)};
    return qs.map(q=>({...copy(q),diagram:copy(image)}));
}

test('the first eligible card opens one complete set in printed order without editing its keys',()=>{
    const qs=labels(),before=copy(qs);
    const args=request(qs);
    const plan=flowerPlan(args);
    assert.deepEqual(plan.rows.map(r=>r.number),[1,2,3]);
    assert.deepEqual(plan.cards.map(r=>r.index),[0,1,2]);
    assert.deepEqual(plan.value.labels,{stigma:1,petal:2,pistil:3});
    assert.equal(flowerReviewIssue(plan,plan.value,'A section with three numbered lines.'),'');
    for(const text of ['', '  ','<b>','[blank]','3 is the carpel.','Trace the PETAL.', 'x'.repeat(501)])
        assert.ok(flowerReviewIssue(plan,plan.value,text),text);
    const wrong=copy(plan.value);
    [wrong.labels.stigma,wrong.labels.petal]=[wrong.labels.petal,wrong.labels.stigma];
    assert.match(flowerReviewIssue(plan,wrong,'Follow each line.'),/Number 1/);
    assert.equal(flowerPlan({...args,item:qs[1]}),undefined);
    assert.equal(flowerPlan({...args,draft:{questions:qs,published:[1]}}),undefined);
    assert.deepEqual(qs,before);
});
test('a file name, an image match and an edit link never establish source identity',()=>{
    const qs=labels(),other=labels();
    assert.equal(flowerPlan({draft:{questions:qs},item:qs[0]}),undefined);
    const saved={draft:{questions:qs},item:qs[0],sameSavedSource:rows=>rows.length===3};
    assert.ok(flowerPlan(saved));
    const args=request(qs),again=request(other);
    args.draft.questions=qs.concat(other);
    for (const row of other) args.cropSources.set(row,again.cropSources.get(row));
    assert.equal(flowerPlan(args).cards.length,3);
    assert.equal(flowerPlan({...args,item:other[0]}),undefined);
    assert.equal(flowerPlan({...args,confirmedUploads:new Set(),sameSavedSource:()=>true}),undefined);
    const otherSource=again.cropSources.get(other[0]);
    args.confirmedUploads.add(otherSource);
    assert.equal(flowerPlan({...args,item:other[0]}).cards[0].index,3);
    args.cropSources.set(qs[2],otherSource);
    assert.equal(flowerPlan(args),undefined);
    assert.equal(flowerPlan({...args,item:other[0]}),undefined);
});
test('reopened identical drawings remain independent, without granting grading authority',()=>{
    const one=drawn(labels(),'d'),two=drawn(labels(),'e'),all=one.concat(two);
    assert.equal(one[0].diagram.id,two[0].diagram.id);
    for (const [i,q] of all.entries()) {
        const plan=flowerPlan({draft:{questions:all},item:q});
        assert.equal(plan.cards.length,3);
        assert.equal(plan.cards[0].index,i<3?0:3);
        assert.ok(plan.existing);
        assert.equal(flowerQuestionIssue(q),undefined);
        assert.equal(separateLabelGroup(all,q,new WeakMap(),new Set(),()=>true),undefined);
    }
    const from=q=>flowerPlan({draft:{questions:all},item:q});
    one[1].diagram.flowerSet=two[1].diagram.flowerSet;
    assert.equal(from(one[0]),undefined);
    assert.equal(from(two[0]),undefined);
});
test('incomplete, protected, misleading or changed rows cannot trigger a group edit',()=>{
    for (const patch of [
        {approved:true},{verified:true},{answerVerified:true},{answerSeal:'old'},{pin:{x:1,y:1}},
        {sourcePage:2},{sourceLabel:'other'},{referenceKey:'2. Stigma'},{referenceKey:'Anther or petal'},
        {sourceWarning:restoredMarker+' Labels: 1, 3.'},{title:'Page 1 · 9'},{responseLayout:{}},
        {type:'string',blankanswer:'Petal'},{type:'string',blankanswer:'Stigma',blankalt1:'Style'},
        {diagram:{...original,markup:{}}},{diagram:{...original,kind:'vector'}},{diagram:{...original,alt:'Plant cell'}},
        {diagram:{...original,id:'studio-'+'0'.repeat(64)}},{points:0},{sourceDetached:true},{qid:400}
    ]) {
        const rows=labels();
        Object.assign(rows[1],patch);
        assert.equal(flowerPlan(request(rows)),undefined,JSON.stringify(patch));
    }
    const rows=labels();
    Object.assign(rows[1],{type:'string',blankanswer:'Stigma',blankalt1:'estigma',casesensitive:''});
    assert.ok(flowerPlan(request(rows)));
    rows.splice(1,0,{type:'essay',prompt:'Another question'});
    assert.equal(flowerPlan(request(rows)),undefined);
});
test('a combined card retains numbered gaps, alternate languages, and visible label safeguards',()=>{
    const q=multipart();
    q.parts[0].blankalt1='Gineceo';
    assert.ok(flowerReviewIssue(flowerPlan(request([q])),flowerPlan(request([q])).value,'3. Gineceo.'));
    const [p]=drawn([q]);
    assert.ok(guidedFlower(p.diagram));
    assert.equal(flowerQuestionIssue(p),undefined);
    p.parts.reverse();
    assert.equal(flowerQuestionIssue(p),undefined);
    assert.ok(flowerPlan(request([p])));
    for (const [field,value] of [['prompt','9 ___'],['prompt','1 ___'],['blankanswer','Stigma'],['blankalt2','Stem']]) {
        const bad=copy(p);
        bad.parts[0][field]=value;
        assert.equal(flowerQuestionIssue(bad).field,field);
        assert.equal(flowerPlan(request([bad])),undefined);
    }
    p.parts[0].blankanswer='Pétalo';
    assert.equal(flowerQuestionIssue(p),undefined);
    assert.equal(flowerPlan(request([p])),undefined);
    q.parts[0].prompt='7 ___';
    const [gaps]=drawn([q]);
    assert.equal(flowerQuestionIssue(gaps),undefined);
    assert.equal(guidedFlower(gaps.diagram).labels.pistil,7);
    q.parts[0].pin={x:1,y:1};
    assert.equal(flowerPlan(request([q])),undefined);
});
test('optional PDF suggestions never count as a drawing, key or saved original',()=>{
    const qs=labels();
    for (const q of qs) q.diagram.pdfObjects={version:1,width:400,height:120,paths:[],labels:[]};
    assert.ok(flowerPlan(request(qs)));
    assert.equal(flowerPlan({draft:{questions:qs},item:qs[0]}),undefined);
    const [edited]=drawn(qs);
    assert.ok(!Object.hasOwn(edited.diagram,'pdfObjects'));
    edited.diagram.originalCrop.pdfObjects=qs[0].diagram.pdfObjects;
    assert.equal(flowerQuestionIssue(edited).field,'figure');
    assert.equal(flowerPlan(request([edited])),undefined);
});

test('changing the serialized drawing invalidates even a cached template',()=>{
    const [p]=drawn([multipart()]);
    assert.ok(rawCrop(p.diagram.originalCrop));
    const model=guidedFlower(p.diagram);
    assert.equal(model.labels.petal,2);
    assert.throws(()=>{model.labels.petal=8;},TypeError);
    const geometry=JSON.parse(p.diagram.params.diagram);
    geometry.labels[1].text=geometry.labels[0].text;
    p.diagram.params.diagram=JSON.stringify(geometry);
    assert.equal(guidedFlower(p.diagram),null);
    assert.equal(flowerQuestionIssue(p).field,'figure');
    assert.equal(flowerPlan(request([p])),undefined);
});
