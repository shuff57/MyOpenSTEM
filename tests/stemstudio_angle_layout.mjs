// Offline. node --test tests/stemstudio_angle_layout.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import {numericAngleSource,numericSource} from '../javascript/stemstudio-numeric-key.js';
import {angleSuggestion} from '../javascript/stemstudio-angle-answer.js';
import {numericChoice,numericProposals} from '../javascript/stemstudio-numeric-review.js';
import {measurementSuggestion} from '../javascript/stemstudio-measurement-answer.js';

const crop='studio-'+'c'.repeat(64);
function imported() {
    return {type:'essay',worksheetImport:true,points:3,approved:false,title:'Page 2 · 6',sourcePage:2,
        sourceLabel:'Geometry · Page 2',sourceWarning:'Check the original drawing.',
        prompt:'Find the missing angle r.',referenceKey:'r = 37°',
        diagram:{id:crop,alt:'Three rays marked at a shared vertex.'},
        responseLayout:{owner:0,figureBox:[34,170,460,555],fields:[{kind:'value',box:[]}]},
        verified:false,answerVerified:false,sourceCheck:{version:1},answerCheck:'blind',answerSeal:'previous'};
}

test('one unplaced angle retains its original inventory address through manual review and reload',()=>{
    for (const legacy of [false,true]) {
        const item=imported();
        if (legacy) {
            item.diagram.kind='static-image';
            item.responseLayout.cropId=item.diagram.id;
        }
        const original=structuredClone(item);
        assert.equal(numericSource(item),false);
        assert.equal(numericAngleSource(item),true);
        assert.equal(angleSuggestion(item),'37');
        const [row]=numericProposals([item]);
        assert.equal(numericChoice(row).field,'context');
        row.prompt='The outer angle is a right angle. '+row.prompt;
        const {next}=numericChoice(row);
        assert.deepEqual(item,original);
        assert.equal(next.type,'number');
        assert.equal(next.number,'37');
        assert.equal(next.points,item.points);
        assert.match(next.prompt,/^The outer angle is a right angle\. Find the missing angle r\./);
        for (const key of ['approved','verified','answerVerified']) assert.equal(next[key],false);
        for (const key of ['sourceCheck','referenceKey','answerSeal','answerCheck']) assert.equal(key in next,false);
        const saved=JSON.parse(JSON.stringify(next));
        assert.deepEqual(saved.responseLayout,item.responseLayout);
        assert.deepEqual(saved.diagram,item.diagram);
        assert.equal(numericAngleSource(saved),false);
    }
});

test('layout support does not widen measurement eligibility or replace legacy source rules',()=>{
    const planned=imported();
    const measure={...planned,prompt:'How far did the cyclist travel?',referenceKey:'24.50 km'};
    assert.equal(numericSource(measure),false);
    assert.equal(measurementSuggestion(measure),null);
    assert.deepEqual(numericProposals([measure]),[]);
    delete measure.responseLayout;
    assert.ok(measurementSuggestion(measure));
    delete planned.responseLayout;
    planned.diagram.id='worksheet-angle';
    assert.ok(numericSource(planned));
    assert.ok(numericAngleSource(planned));
    assert.equal(angleSuggestion(planned),'37');
    assert.equal(numericAngleSource({...planned,diagram:null}),false);
});

test('reject ambiguous response ownership, edits to the artwork and unsupported question data',()=>{
    const item=imported(), image=item.diagram, layout=item.responseLayout;
    const field=layout.fields[0];
    const reject=value=>{
        assert.equal(numericAngleSource(value),false);
        assert.equal(angleSuggestion(value),null);
    };
    for (const bad of [null,[],{},'value',false,undefined]) reject({...item,responseLayout:bad});
    for (const patch of [{owner:1},{owner:-1},{owner:'0'},{owner:null},{owner:undefined},
        {cropId:'studio-'+'a'.repeat(64)},{cropId:''},{cropId:null},{arbitrary:true},
        {fields:null},{fields:[]},{fields:[field,field]},{fields:[null]},{fields:{0:field}}])
        reject({...item,responseLayout:{...layout,...patch}});
    for (const patch of [{kind:'written'},{kind:'label'},{kind:'drawing'},{kind:null},{kind:'VALUE'},
        {box:[100,300,190,400]},{box:undefined},{box:null},{box:{}},{owner:0},{pin:{x:33,y:40}}])
        reject({...item,responseLayout:{...layout,fields:[{...field,...patch}]}});
    for (const patch of [{kind:'plot'},{kind:''},{kind:null},{source:'geometry-diagram'},{params:{}},
        {pdfDrawing:{}},{pdfObjects:null},{pdfObjects:[]},{markup:{layers:[]}},{originalCrop:image},
        {bookRecipe:{}},{labels:'r,s'},{labels:''},{alt:'   '},{alt:null},{alt:'a'.repeat(501)},
        {id:'stock-diagram'},{id:crop.slice(1)},{id:crop+'a'},{id:crop.toUpperCase()}])
        reject({...item,diagram:{...image,...patch}});
    for (const patch of [{approved:true},{worksheetImport:false},{sourcePage:0},{sourcePage:2.5},
        {sourcePage:10000},{sourcePage:'2'},{sourcePage:undefined},{sourceDetached:true},{parts:[]},
        {type:'number'},{pin:{x:10,y:10}},{variants:'2,6'},{rubric:'Explain'},{qid:10},
        {figure:'wave'},{points:0},{points:1.5},{sourcePointsReview:true},{grading:'custom'}])
        reject({...item,...patch});
});

test('match original page crop bounds without applying pending vector changes',()=>{
    const item=imported();
    item.diagram.pdfObjects={version:1,cropCheck:'12345678'};
    for (const figureBox of [[0,0,1000,1000],[988,990,1000,1000]]) {
        const source={...item,responseLayout:{...item.responseLayout,figureBox}};
        const copy=structuredClone(source);
        assert.equal(numericAngleSource(source),true);
        assert.equal(angleSuggestion(source),'37');
        assert.deepEqual(source,copy);
    }
    for (const figureBox of [undefined,null,[],[0,0,40],[0,0,40,60,90],['0',0,40,60],
        [0,.5,40,60],[0,0,11,10],[0,0,12,9],[90,50,80,70],[0,50,30,40],
        [0,0,1001,60],[-1,0,80,60],[0,0,NaN,40],[0,0,20,Infinity],new Array(4)])
        assert.equal(numericAngleSource({...item,responseLayout:{...item.responseLayout,figureBox}}),false);
});
