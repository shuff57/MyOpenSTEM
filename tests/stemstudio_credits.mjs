// PHP_BIN=php node --experimental-default-type=module --test tests/stemstudio_credits.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {wholePoints,partCents,pointProblem,partPointSummary,resetPointApproval} from '../javascript/stemstudio-credits.js';
import {needsReview,reviewFilter,reviewMessage} from '../javascript/stemstudio-review.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';

const base={worksheetImport:true,approved:true,verified:true,answerVerified:true,points:1,type:'number',
    prompt:'Find twice six.',number:'12',sourceCheck:{version:1},answerSeal:'PRIVATE'};
const multi=(points,total=1)=>({...base,type:'multipart',points:total,
    parts:points.map((value,i)=>({type:'number',prompt:'Find twice '+i+'.',number:String(i*2),points:value}))});
const split=n=>multi(Array.from({length:n},(_,i)=>(Math.floor(100/n)+(i<100%n?1:0))/100));

test('credit checks match native thresholds and keep the review queue actionable',()=>{
    const rows=[];
    for (const points of [undefined,null,true,false,{},[],0,-2,'.50',1.5,10000,'01','1.0',' 2 ','+1',1,9998,9999]) {
        for (const type of ['number','essay','table','figurepoints']) rows.push({...base,type,points});
    }
    for (const value of [undefined,null,true,false,{},[],'','PRIVATE','0x1',0,-.01,.001,.205,.01,
        '.25','0.25','0.250','+0.25',' 0.25 ','2.5e-1',.25,.29,.58,9997.99,9998,9998.01]) {
        rows.push(multi([.75,value]),multi([1,value],9999));
    }
    rows.push(multi([.29,.58,.13]),multi([.01,9997.99],9998),multi([.01,9998],9998),
        multi([1,1]),multi([.34,.33,.33]),multi([.33,.33,.33]),multi([.333,.333,.334]),
        multi([.51,.62,.07,.19,2.83,.55,1.23],'6'),multi([]),multi([1]),split(3),split(7),split(12),split(26),split(27));
    for (const bestOf of [null,0,1,2,3,'1',1.2]) rows.push({...multi([null,0,1]),bestOf});
    rows.push({...split(7),bestOf:2});
    const native=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['-r',
        'require "includes/worksheetcredit.php";'+
        'echo json_encode(array_map("stemStudioValidDraftCredit",json_decode(stream_get_contents(STDIN),true)));'],
        {cwd:new URL('..',import.meta.url),input:JSON.stringify(rows)}));
    for (const [i,item] of rows.entries()) {
        const original=structuredClone(item);
        const problem=pointProblem(item);
        assert.equal(!problem,native[i],'credit case '+i);
        assert.equal(needsReview(item),!native[i],'review case '+i);
        assert.equal(needsReview({...item,worksheetImport:false}),false);
        const row=worksheetQuestion(item,i);
        assert.equal(row.status==='Needs review',!native[i]);
        assert.doesNotMatch(JSON.stringify(row),/PRIVATE/);
        if (problem) assert.ok(row.issues.some(x=>x.field===problem.field && x.part===problem.part && x.approvalHold));
        assert.deepEqual(item,original);
        resetPointApproval(item);
        if (problem) assert.deepEqual(item,{...original,approved:false,verified:false,answerVerified:false});
        else assert.deepEqual(item,original);
    }
    assert.equal(reviewFilter(rows,true,[]).pending,native.filter(v=>!v).length);
});

test('one-point totals and uneven allocations are displayed exactly',()=>{
    assert.equal(partPointSummary(split(3)),'Part 1 · 0.34 points | Parts 2–3 · 0.33 points each');
    assert.equal(partPointSummary(split(7)),'Parts 1–2 · 0.15 points each | Parts 3–7 · 0.14 points each');
    assert.equal(partPointSummary(split(12)),'Parts 1–4 · 0.09 points each | Parts 5–12 · 0.08 points each');
    assert.equal(partPointSummary(split(26)),'Parts 1–22 · 0.04 points each | Parts 23–26 · 0.03 points each');
    assert.equal(partPointSummary(multi([1,.25,.75],2)),'Part 1 · 1 point | Part 2 · 0.25 points | Part 3 · 0.75 points');
    assert.equal(partPointSummary({...multi([1,1,1]),bestOf:2}),'');
    assert.equal(partPointSummary(multi([.333,.333,.334])),'');
    assert.equal(pointProblem(multi([.01,.999])).part,1);
    assert.equal(pointProblem(multi([.01,.98])).field,'balance');
    assert.equal(wholePoints(true),false);
    for (let cents=1;cents<=999800;cents++) assert.equal(partCents(cents/100),cents);
});

test('a source discrepancy needs an explicit teacher decision even with a prior source check',()=>{
    for (const q of [base,split(3),{...base,type:'table'}]) {
        const warning='Check the printed points and each part’s share against the worksheet. The assigned values need your review.';
        const item={...q,approved:false,sourcePointsReview:true,sourceWarning:warning};
        assert.equal(needsReview(item),true);
        assert.ok(worksheetQuestion(item,0).issues.some(x=>x.label==='Check printed points' && !x.approvalHold));
        resetPointApproval(item);
        assert.equal(item.verified,false);
        assert.equal(item.answerVerified,true);
        assert.deepEqual(item.sourceCheck,{version:1});
        assert.equal(reviewMessage(item),warning);
        item.approved=true;
        assert.equal(needsReview(item),false);
        assert.equal(worksheetQuestion(item,0).status,'Teacher approved');
        assert.equal(reviewMessage(item),'Teacher reviewed the printed points.');
        assert.equal(item.sourceWarning,warning);
    }
});
