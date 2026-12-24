import assert from 'node:assert/strict';
import {needsReview} from '../javascript/stemstudio-review.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';
import {plotMarks,plotPolicy,plotProblem} from '../javascript/stemstudio-plot-grading.js';

const legacy=Object.freeze({type:'plot',points:7,plotMode:'dot',coordinates:'1,2;−4,10'});
const question=(plotMode,coordinates)=>({...legacy,plotMode,coordinates,plotGrading:{scoring:'mark',tolerance:0}});
assert.equal(plotPolicy(legacy).policy,'standard');
assert.equal(plotPolicy({...legacy,coordinates:'1,2;01,02'}).error,undefined);
assert.equal(plotPolicy({...legacy,plotGrading:null}).policy,'invalid');
assert.equal(plotPolicy({...legacy,plotGrading:{scoring:'other'}}).policy,'invalid');
assert.deepEqual(plotMarks(legacy).map(m=>m.id),['dot:1,2','dot:-4,10']);
for (const [mode,coords] of [
    ['dot','-0,2;0,02'],['line','1,2,3,4;0,1,-2,-1'],['line','-4,3,-4,6;-4,6,-4,5'],
    ['line','-4,3,3,3;8,3,-10,3'],['lineseg','1,2,3,4;3,4,1,2'],['vector','1,2,3,4;1,2,3,4']
]) assert.match(plotPolicy(question(mode,coords)).error,/repeats/);
for (const [mode,coords] of [
    ['dot','-10,2;−9,2'],['line','1,2,3,4;0,2,-2,0'],['line','-4,3,-4,6;-3,6,-3,5'],
    ['lineseg','1,2,3,4;3,4,2,3'],['vector','1,2,3,4;3,4,1,2']
]) assert.equal(plotPolicy(question(mode,coords)).error,undefined);
for (const pair of ['',null,'1','1,','2,3;','2,3,4','+3,4','--1,1','12,2','2,-11','1.5,2','1 0,1',
    '1e0,2','1,\u00a02',Array.from({length:13},(_,i)=>[i-6,2].join(',')).join(';')]) {
    assert.equal(plotPolicy(question('dot',pair)).coordinates,true);
}
assert.throws(()=>plotMarks(question('vector','2,3,2,3')),/distinct/);
assert.throws(()=>plotMarks(question('unknown','1,2')),/drawing tool/);
const policy=plotGrading=>plotPolicy({...legacy,plotGrading});
const mark=Object.freeze({scoring:'mark',tolerance:.29,weights:Object.freeze([3,1])});
assert.deepEqual(policy(mark).rows.map(m=>[m.share,m.points]),[['3/4','5.25 points'],['1/4','1.75 points']]);
assert.match(policy(mark).note,/2\/3/);
assert.match(policy({...mark,weights:[2,1]}).rows[0].points,/≈4.667/);
assert.ok(policy({...mark,weights:[1,100]}).rows[0].points);
for (const bad of [null,'',[],[3],[3,2,1],[1,0],[1,101],[1,'1'],[1,.5],Array(2)]) {
    assert.ok(policy({...mark,weights:bad}).error);
}
for (const tolerance of [-.1,.001,.502,.51,2,'0',null,undefined,NaN,Infinity]) {
    assert.ok(policy({...mark,tolerance}).error);
}
for (let i=0;i<=50;i++) assert.equal(policy({...mark,tolerance:i/100}).error,undefined);
assert.ok(policy({...mark,extra:true}).error);
assert.ok(policy({...mark,scoring:'all'}).error);
assert.ok(plotPolicy({...legacy,coordinates:'1,2',plotGrading:{...mark,weights:[1]}}).error);
const all=policy({scoring:'all',tolerance:0});
assert.equal(all.error,undefined);
assert.match(all.summary,/Exact/);
assert.match(all.note,/earn zero/);
assert.equal(all.rows[0].share,undefined);
assert.ok(!Object.hasOwn(legacy,'plotGrading'));
console.log('Plot authoring preserves legacy grading, geometry identity, private shares and strict controls.');

const stale={...legacy,prompt:'Plot both points.',worksheetImport:true,approved:true,verified:true};
assert.equal(needsReview({...stale,plotGrading:mark}),false);
assert.equal(needsReview({...stale,coordinates:'1,2;1,2'}),false);
for (const malformed of [
    {...stale,plotGrading:{...mark,tolerance:.51}},
    {...stale,plotGrading:{...mark,weights:[101,1]}},
    {...stale,plotGrading:{...mark,weights:[1,'']}},
    {...stale,plotGrading:mark,coordinates:'1,2;1,2'}
]) {
    const before=JSON.stringify(malformed);
    assert.ok(needsReview(malformed));
    const review=worksheetQuestion(malformed,0);
    assert.equal(review.status,'Needs review');
    assert.ok(review.issues.some(q=>q.field===plotProblem(malformed) && q.approvalHold));
    assert.equal(JSON.stringify(malformed),before);
    assert.ok(!JSON.stringify(review).includes('1,2'));
}
