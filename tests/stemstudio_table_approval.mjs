// Recheck the outline and review filter before the editor normalizes a saved draft.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {needsReview,resetTableApproval,reviewFilter} from '../javascript/stemstudio-review.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';

const samples=[];
for (const answer of ['','  ','?','???','__','[blank]','null','[[]]','{}','[]','Unknown','unresolved','0','-1.5']) {
    for (const mode of [{},{grading:'text'},{grading:'written'},{options:[answer,'other']}]) {
        samples.push({answer,...mode});
    }
}
samples.push({answer:'?',grading:'number',tolerance:'0'},{answer:'0',grading:'number',tolerance:'0'});
const questions=samples.map(cell=>({type:'table',points:3,prompt:'Complete the table.',worksheetImport:true,
    approved:true,verified:true,answerVerified:true,verification:'Earlier check',answerSeal:'prior',answerCheck:'fields',
    sourceCheck:{version:1},table:{rows:[['Item','Response'],['A',{answer:'0'}],['B',cell]]}}));
const blocked=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['-r',
    'require "includes/worksheetcellgrading.php";'+
    'echo json_encode(array_map("stemStudioUnresolvedTableKeys",json_decode(stream_get_contents(STDIN),true)));'],
    {cwd:new URL('..',import.meta.url),input:JSON.stringify(questions)}));
assert.equal(reviewFilter(questions,true,[]).pending,blocked.filter(Boolean).length);
for (const [index,item] of questions.entries()) {
    const held=blocked[index],row=worksheetQuestion(item,index);
    assert.equal(needsReview(item),held);
    assert.equal(row.status,held?'Needs review':'Automatically approved');
    assert.equal(row.issues.some(issue=>issue.kind==='key' && issue.answer===1 && issue.approvalHold),held);
    const original=structuredClone(item);
    resetTableApproval(item);
    assert.deepEqual(item,held?{...original,approved:false,verified:false,answerVerified:false,verification:''}:original);
}
console.log('Review filter, field targets and native table approval agree on',questions.length,'saved tables.');
