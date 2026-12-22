import test from 'node:test';
import assert from 'node:assert/strict';
import {sourceMembership, appendSourceLinks, sourceRequest} from '../javascript/stemstudio-source-links.js';
import {clearPublishedReview} from '../javascript/stemstudio-published.js';

function link(n=1,count=3) {
    return {batch:n.toString(16).padStart(32,'0'),match:'2'.repeat(64),rows:Array(count).fill('3'.repeat(64))};
}
function card(i) {
    return {worksheetImport:true,sourceLabel:' Page ',sourcePage:1,prompt:'Read '+i+'.',
        diagram:{id:'crop'+i,alt:'Original'},parts:[{points:3,number:String(i)}],approved:false};
}
function setup() {
    const questions=[card(1),card(2),card(3)];
    const group={...link(),indices:[0,1,2]};
    const draft={title:'Blank',questions,sourceLinks:[link()]};
    const membership=sourceMembership();
    membership.remember(questions,[group]);
    const sources=new Map();
    function indices(selected) {
        return membership.find(draft,selected,sources)?.rows.map(row=>row.index);
    }
    return {questions,group,draft,sources,membership,indices};
}

test('an assigned copy cannot inherit an identical deleted card’s source',()=>{
    const {questions,draft,sources,membership,indices}=setup();
    const copy=clearPublishedReview(structuredClone(questions[0]));
    questions.push(copy);
    assert.deepEqual(indices(questions[0]),[0,1,2]);
    questions.shift();
    assert.equal(copy.sourcePage,1);
    assert.equal(indices(copy),undefined);
    assert.deepEqual(indices(questions[0]),[0,1]);
    assert.equal(membership.together(draft,[questions[0],copy],sources),false);
});

test('review can group only unique unchanged members of one saved upload',()=>{
    const {questions,draft,sources,membership}=setup();
    const [one,two,three]=questions;
    const together=(...items)=>membership.together(draft,items,sources);
    assert.equal(together(three,two,one),true);
    assert.equal(together(one,one),false);
    assert.equal(together(three,card(2)),false);
    assert.equal(together(),false);
    sources.set(two,'manual comparison');
    assert.equal(together(three,two,one),false);
    assert.equal(together(one,three),true);
    sources.clear();
    two.sourcePage=2;
    assert.equal(together(one,two),false);
    two.sourcePage=1;
    questions.push(card(2));
    assert.equal(together(one,two),false);
    questions.pop();
    assert.equal(together(one,two),true);
    const other=card(4);
    questions.push(other);
    draft.sourceLinks.push(link(2,2));
    membership.remember(questions,[{...link(2,2),indices:[3]}]);
    assert.equal(together(one,other),false);
    membership.remember(questions,[{...link(2,2),indices:[1]}]);
    assert.equal(together(one,two),false);
    assert.equal(together(other,two),false);
    assert.equal(together(one,three),true);
});

test('reconnect follows only unchanged saved content through reorder and undo',()=>{
    const {questions,group,draft,indices,sources}=setup();
    const [one,two,three]=questions;
    assert.deepEqual(indices(one),[0,1,2]);
    draft.questions=[{...three,diagram:{alt:'Original',id:'crop3'}},one,two];
    Object.assign(one,{approved:true,sourceLabel:'Page',verified:true,answerSeal:'fresh'});
    assert.deepEqual(indices(one),[0,1,2]);
    assert.equal(indices(three),undefined);
    sources.set(two,'manual');
    assert.deepEqual(indices(one),[0,1]);
    assert.equal(indices(two),undefined);
    draft.questions[0].diagram.alt='Teacher edit';
    assert.deepEqual(indices(one),[1]);
    draft.questions[0].diagram.alt='Original';
    assert.deepEqual(indices(one),[0,1]);
    for (const changed of [
        {sourcePage:2},{sourceLabel:'new'},{prompt:'Edited'},{parts:[{number:'1',points:2}]},
        {sourceCheck:{valid:false}},{worksheetImport:false}
    ]) {
        draft.questions[1]={...one,...changed};
        assert.equal(indices(draft.questions[1]),undefined);
        assert.deepEqual(indices(draft.questions[0]),[0]);
    }
    draft.questions[1]=one;
    draft.published=[12];
    assert.equal(indices(one),undefined);
    delete draft.published;
    draft.sourceLinks=[{...link(),match:'5'.repeat(64)}];
    assert.equal(indices(one),undefined);
    draft.sourceLinks=[group];
    assert.deepEqual(indices(one),[0,1]);
});

test('a repeated prompt has no identity by card position or upload title',()=>{
    const {questions,membership,indices}=setup();
    questions.push(structuredClone(questions[0]));
    assert.equal(indices(questions[0]),undefined);
    assert.deepEqual(indices(questions[1]),[1,2]);
    membership.remember(questions,[{...link(2),indices:[1]}]);
    assert.equal(indices(questions[1]),undefined);
    assert.deepEqual(indices(questions[2]),[2]);
    questions.splice(3);
    assert.deepEqual(indices(questions[0]),[0,2]);
});

test('keep only bounded complete links and only in private draft writes',()=>{
    const draft={title:'測定',questions:[card(1)]};
    appendSourceLinks(draft,[{},null,link(500,0),link(500,101),{...link(1),file:'never retain',key:'private'}]);
    assert.deepEqual(draft.sourceLinks,[link(1)]);
    appendSourceLinks(draft,[link(1),link(2,100),link(3,100)]);
    assert.deepEqual(draft.sourceLinks,[link(2,100),link(3,100)]);
    appendSourceLinks(draft,Array.from({length:101},(_,i)=>link(i+10,1)));
    assert.equal(draft.sourceLinks.length,100);
    assert.deepEqual(draft.sourceLinks[0],link(11,1));
    const body={revision:3,draft};
    for (const action of ['autosave','repair','saveDraft'])
        assert.deepEqual(JSON.parse(sourceRequest(body,action)),body);
    for (const action of ['publish','saveLibrary','previewItem','check','generate']) {
        const clean=JSON.parse(sourceRequest(body,action));
        assert.deepEqual(clean,{revision:3,draft:{title:'測定',questions:[card(1)]}});
    }
    draft.long='é'.repeat(1245000);
    assert.equal(JSON.parse(sourceRequest(body,'autosave')).draft.sourceLinks,undefined);
    assert.equal(draft.sourceLinks.length,100);
});
