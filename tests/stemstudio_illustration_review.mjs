import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {templates} from '../javascript/stemstudio-templates.js';
import {markFigureAnswerReview,matchingAnswers} from '../javascript/stemstudio-illustration-review.js';
import {needsReview} from '../javascript/stemstudio-review.js';

const catalog=JSON.parse(readFileSync(new URL('../img/studio/catalog.json',import.meta.url))).figures;
const records=templates();
const starter=title=>structuredClone(records.find(r=>r.title===title).question);
const wave=()=>starter('Wavelength');
const square=()=>starter('Complete a Punnett square');
const swap={2:'t',3:'T'};
function update(q,params) {
    const source=q.diagram.source || q.diagram.id;
    markFigureAnswerReview(q,{source,params,controls:catalog[source]?.[3]});
    q.diagram={...q.diagram,id:'studio-'+'c'.repeat(64),source,params};
    return q;
}
const proposal=(q,params)=>matchingAnswers(JSON.parse(JSON.stringify(update(q,params))));
const held=q=>assert.equal(needsReview(q),true);
for (const q of [square(),wave(),{...wave(),diagram:{id:'native-wave'}}]) {
    assert.equal(needsReview(q),false);
    const base=q.diagram.id;
    const params=base==='waves'?{wl:4,color:true}:base==='native-wave'?{wavelength:4,'#111827':'#347676'}:{3:'t'};
    assert.equal(proposal(q,params),undefined);
    assert(!Object.hasOwn(q,'figureAnswerReview'));
}
// The translated triangle starts blue. After exchanging the two colors
// the blue triangle is the pre-image, so the original directions conflict.
const translation=starter('A reflection after a translation');
const answers=structuredClone(translation.parts);
const paint={pre_colour:'#1f5fbf',image_colour:'#8a8f99'};
assert.equal(proposal(translation,paint),undefined);
held(translation);
assert.deepEqual(translation.parts,answers);
delete translation.figureAnswerReview;
assert.equal(needsReview(update(translation,{...paint,image_colour:'#8A8F99'})),false);
held(update(translation,{}));
// Distinct series can identify a field even without a color name.
for (const [id,key,params] of [
    ['coordinate-grid','eq2_color',{equations:'y = x\ny = 2x'}],
    ['number-line','ineq2_color',{inequality:'x < 2',inequality2:'x > 4'}]
]) {
    const item={...wave(),prompt:'Read the second graph.',diagram:{id,params}};
    held(update(item,{...params,[key]:'#123456'}));
}
// A cosmetic edit is harmless until the question uses color as information.
const curve=()=>({...wave(),prompt:'Find the first plateau.',diagram:{id:'heating-cooling-curve',alt:'A heating curve.'}});
const tint={curve_color:'#ff0000'};
assert.equal(needsReview(update({...curve(),librarySection:'Blue group'},tint)),false);
held(update({...curve(),prompt:'Find the first plateau on the blue curve.'},tint));
held(update({...curve(),diagram:{...curve().diagram,alt:'A blue line rises in three stages.'}},tint));
held(update({...wave(),prompt:'Identify the coloured arrow.'},{color:true}));
held(update({...wave(),diagram:{id:'native-wave',alt:'A black wave.'}},{'#111827':'#347676'}));
const named={type:'multipart',prompt:'Read the graph.',diagram:curve().diagram,
    parts:[{type:'string',prompt:'Curve ___',blankanswer:'blue'},{type:'number',prompt:'Read the value.',number:'2'}]};
held(update(named,tint));
assert.deepEqual(proposal(square(),swap),{answers:['Tt','TT','tt','Tt'],
    alt:'Columns from left to right show t then T. Rows from top to bottom show T then t.'});
assert.deepEqual(proposal(square(),{4:'t',5:'T'}).answers,['Tt','tt','TT','Tt']);
const repeated=update(square(),swap);
assert.deepEqual(proposal(repeated,{...swap,4:'t',5:'T'}).answers,['tt','Tt','Tt','TT']);
assert.equal(proposal(repeated,{}),undefined);
held(repeated);
for (const change of [
    q=>q.parts[2].blankalt2='custom', q=>q.parts[0].blankanswer='Custom',
    q=>q.parts[0].prompt='Lower ___', q=>q.parts[1].casesensitive='0',
    q=>q.parts.reverse(), q=>q.parts[1].pin.x=78, q=>q.parts.pop(),
    q=>q.diagram.labels='TT, Tt, tt, tT',q=>q.prompt+=' Include a reason.'
]) {
    const q=square();
    change(q);
    const original=structuredClone(q.parts);
    assert.equal(proposal(q,swap),undefined);
    assert.deepEqual(q.parts,original);
    held(q);
}
for (const params of [{...swap,0:'tt'},{...swap,4:'B'},{3:'T'},{2:''}]) {
    const q=update(square(),params);
    assert.equal(matchingAnswers(q),undefined);
    held(q);
}
const legacy={...wave(),diagram:{id:'native-wave',alt:'Displacement versus distance. Crests at 1 m and 5 m reach 3 cm.'}};
assert.deepEqual(proposal(legacy,{wavelength:2,amplitude:1.5}),
    {number:'2',alt:'Displacement versus distance. Crests at 0.5 m and 2.5 m reach 1.5 cm.'});
const q=update(wave(),{wl:2});
assert.deepEqual(matchingAnswers(q),{number:'2',alt:'Wave with adjacent crests at 0.5 and 2.5 meters.'});
q.diagram.alt='Keep this text';
assert.deepEqual(proposal(q,{wl:3}),{number:'3',alt:null});
q.number='8';
assert.equal(matchingAnswers(q),undefined);
held(q);
for (const changes of [{against:'Time'},{xt:'km'},{wl:2.761},{wl:'2'},{kind:'Longitudinal'},{wl:Infinity}]) {
    const item=update(wave(),{wl:2,...changes});
    assert.equal(matchingAnswers(item),undefined);
    held(item);
}
for (const changes of [{number:'5'},{variants:'10,4'},{prompt:'What is the period?'},{referenceKey:'4'}]) {
    const item=update({...wave(),...changes},{wl:2});
    assert.equal(matchingAnswers(item),undefined);
    held(item);
}
for (const [id,p] of [['native-heating',{high:90}],['native-wave',{18:'Seconds',wavelength:2}],
    ['geometry-diagram',{diagram:'{}'}],['shelf-01234567890123456789',{7:'new'}]]) {
    const item=update({...wave(),diagram:{id}},p);
    assert.equal(matchingAnswers(item),undefined);
    held(item);
}
for (const bad of [false,0,null,{},[],{source:'native-punnett',columns:[],rows:'Tt'}]) {
    const malformed=update(square(),swap);
    malformed.figureAnswerReview=bad;
    assert.equal(matchingAnswers(malformed),undefined);
    held(malformed);
}
const generic=update(square(),swap);
markFigureAnswerReview(generic);
delete generic.diagram;
held(generic);
assert.equal(generic.figureAnswerReview,true);
assert.equal(matchingAnswers(generic),undefined);
for (const item of [{type:'essay'},{type:'multipart',parts:[{type:'essay'}]},
    {...wave(),worksheetImport:true,approved:true}]) {
    markFigureAnswerReview(item);
    assert(!Object.hasOwn(item,'figureAnswerReview'));
}
console.log('Editable figure reviews preserve manual keys, pin meaning and repeated edits.');
