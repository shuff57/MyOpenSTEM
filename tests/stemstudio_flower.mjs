import assert from 'node:assert/strict';
import test from 'node:test';
import {readFileSync} from 'node:fs';
import {isActivity,readActivity} from '../javascript/stemstudio-activities.js';
import {flowerParts,newFlowerQuestion} from '../javascript/stemstudio-flower.js';
import {loadSpecimen,specimenParts} from '../javascript/stemstudio-specimen.js';
import {templates} from '../javascript/stemstudio-templates.js';

const ids=['petal','sepal','anther','filament','stigma','style','ovary','ovule','receptacle','stalk'];
const sample={format:'figure-activity-7',...newFlowerQuestion()};
const weighted={...sample,targets:['stalk','sepal'],partWeights:{sepal:1,stalk:3}};
const read=item=>readActivity(new Blob([JSON.stringify(item)]),()=>assert.fail('No upload for a local 3D model'));

test('Flower activities use a stable, independent ten-part catalog and fresh biology starters',()=>{
    assert.ok(isActivity(sample));
    assert.deepEqual(Object.keys(flowerParts),ids);
    const catalog=JSON.parse(readFileSync(new URL('../assessment/libs/flower3d/parts.json',import.meta.url),'utf8'));
    assert.deepEqual(catalog.map(p=>[p.id,p.name]),Object.entries(flowerParts));
    assert.deepEqual(specimenParts('flower3d'),flowerParts);
    assert.equal(specimenParts('plantcell').stalk,undefined);
    assert.equal(specimenParts('flower3d').nucleus,undefined);
    assert.equal(specimenParts('constructor'),null);
    const starters=templates().filter(s=>s.question.type==='flower3d');
    assert.equal(starters.length,2);
    assert.deepEqual(starters[0].question,newFlowerQuestion());
    starters[0].question.targets.push('ovary');
    assert.deepEqual(newFlowerQuestion().targets,['anther','filament']);
    assert.deepEqual(templates().find(s=>s.title===starters[0].title).question,newFlowerQuestion());
});

test('The 3D flower format keeps grading choices, all ten structures and two-digit part numbers',async()=>{
    for (const item of [sample,weighted,{...sample,partial:false,targets:['stalk']},
        {...sample,targets:ids},{...sample,targets:ids,partWeights:Object.fromEntries(ids.map((id,i)=>[id,100-i]))}]) {
        const {format,...expected}=item;
        assert.deepEqual(await read(item),expected);
    }
});

test('A cross-model activity, damaged selection or incompatible grading rules cannot alter a draft',async()=>{
    for (const patch of [
        {format:'figure-activity-1'},{format:'figure-activity-2'},{format:'figure-activity-6'},
        {type:'plantcell'},{targets:[]},{targets:['nucleus']},{targets:['constructor']},{targets:[10]},
        {targets:['Stalk']},{targets:['petal','petal']},{targets:[...ids,'unknown']},{targets:'petal'},
        {partial:1},{partial:undefined},{points:0},{points:2},{points:'1'}, {title:' '},{prompt:''},
        {title:'A'.repeat(255)},{prompt:'A'.repeat(2001)},{diagram:{}},{answerSeal:'test'},{approved:true},
        {control:'skip'},{views:[]},{partWeights:{anther:1,filament:1,petal:1}}
    ]) await assert.rejects(read({...sample,...patch}));
    for (const patch of [{partial:false},{targets:['stalk'],partWeights:{stalk:1}},
        ...[{},[],true,null,{sepal:1},{sepal:1,anther:2},{sepal:1,stalk:2,ovary:3},
            ...[null,0,-1,1.5,101,false,'2',[],{}].map(stalk=>({sepal:1,stalk}))].map(partWeights=>({partWeights}))])
        await assert.rejects(read({...weighted,...patch}),/shares/);
    for (const type of ['plantcell','flower3d']) {
        const wrong=type==='plantcell'?'anther':'chloroplast';
        await assert.rejects(read({...sample,type,targets:[wrong],format:type==='plantcell'?'figure-activity-1':sample.format}));
    }
});

test('A mismatched model catalog fails closed, can be retried, and never exposes names to a graded viewer',async()=>{
    const oldFetch=globalThis.fetch;
    let calls=0;
    const catalog=ids.map(id=>({id,name:id,color:'#123456',clue:'A clue',description:'Teacher notes'}));
    globalThis.window={flower3dModel() {}};
    globalThis.fetch=async url=>{
        assert.match(url.pathname,/\/assessment\/libs\/flower3d\/parts\.json$/);
        const rows=++calls===1?[...catalog].reverse():catalog;
        return {ok:true,json:async()=>rows};
    };
    try {
        await assert.rejects(loadSpecimen('flower3d'),/do not match/);
        const [a,b]=await Promise.all([loadSpecimen('flower3d'),loadSpecimen('flower3d')]);
        assert.equal(a,b);
        assert.equal(calls,2);
        assert.equal(a.ids.get('p10'),'stalk');
        assert.equal(a.numbers.get('stalk'),'p10');
        assert.equal(a.named[9].name,'Flower stalk');
        assert.deepEqual(a.parts,ids.map((_,i)=>({id:'p'+(i+1),color:'#123456',clue:'A clue'})));
    } finally {
        globalThis.fetch=oldFetch;
        delete globalThis.window;
    }
});
