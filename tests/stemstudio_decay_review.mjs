import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import test from 'node:test';
import {decayConflict,elementSymbols} from '../javascript/stemstudio-elements.js';
import {needsReview,reviewMessage} from '../javascript/stemstudio-review.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';

const original={type:'essay',worksheetImport:true,approved:true,points:1,
    prompt:'Complete the decay equation. ²²⁶₈₈Ra → ___ + ⁴₂He',
    sourceWarning:'An atomic number and element symbol disagree in the decay answer. Check the reference before assigning.'};
const wrong='²²²₈₆Po; alpha decay', right='²²²₈₆Rn; alpha decay';

test('match the native symbols and reference hold, including examples and pasted notation',()=>{
    const cases=[];
    assert.equal(elementSymbols.size,118);
    for (const [atom,z] of elementSymbols) {
        for (const offset of [0,1]) {
            const referenceKey='{}^{240}_{'+(z+offset)+'}\\mathrm{'+atom+'}';
            cases.push([{...original,referenceKey},!!offset]);
        }
    }
    for (const arrow of ['→','->','⇒','\\to','\\longrightarrow','\\rightarrow']) {
        for (const source of ['²²⁶₈₈Ra','^{226}_{88}\\text{Ra}']) {
            cases.push([{...original,referenceKey:source+' '+arrow+' ²²²₈₆Rn + ⁴₂He'},false],
                [{...original,referenceKey:source+' '+arrow+' ²²²₈₆Po + ⁴₂He'},true],
                [{...original,referenceKey:source+' '+arrow+' ⁴₂He + {}^{222}_{86}Po'},true],
                [{...original,referenceKey:'²²⁶₈₇Ra '+arrow+' ²²²₈₆Rn + ⁴₂He'},true]);
        }
    }
    cases.push([{...original,referenceKey:wrong},true],[{...original,referenceKey:right},false],
        [{...original,referenceKey:'Do not use ²²²₈₆Po in this equation.'},false],
        [{...original,prompt:'Discuss decay.',referenceKey:wrong},false],
        [{...original,prompt:'Examine this example.',referenceKey:wrong},false],
        [{...original,worksheetImport:false,referenceKey:wrong},false],
        [{...original,type:'multipart',parts:[{type:'essay'},{type:'essay',referenceKey:wrong}]},true]);
    const native=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['-r',
        'require "includes/worksheetisotope.php"; echo json_encode(array_map("stemStudioDecayElementConflict",json_decode(stream_get_contents(STDIN),true)));'],
        {input:JSON.stringify(cases.map(([q])=>q))}));
    for (const [i,[q,expected]] of cases.entries()) {
        assert.equal(native[i],expected,'native case '+i);
        assert.equal(!!decayConflict(q),expected,'editor case '+i);
    }
});

test('a stale approval cannot hide a bad private key or reveal the key in the review map',()=>{
    const base={...original,type:'multipart',points:2,prompt:'Describe this decay.',parts:[
        {type:'essay',prompt:'State your reasoning.',points:1},
        {type:'essay',prompt:'Write the equation.',points:1,referenceKey:'²²⁶₈₈Ra → '+wrong}]};
    assert.equal(needsReview(base),true);
    const row=worksheetQuestion(base,2);
    assert.equal(row.status,'Needs review');
    const target=row.issues.find(i=>i.field==='referenceKey' && i.approvalHold);
    assert.equal(target.part,1);
    assert.equal(JSON.stringify(row).includes(wrong),false);
    assert.equal(reviewMessage(base),'');
    base.parts[1].referenceKey='²²⁶₈₈Ra → '+right;
    assert.equal(needsReview(base),false);
    assert.equal(decayConflict(base),undefined);
    assert.match(reviewMessage(base),/revised reference/);
});
