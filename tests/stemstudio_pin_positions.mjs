// PHP_BIN=php node tests/stemstudio_pin_positions.mjs
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';

const cases=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',
    ['tests/stemstudio_pin_positions.php','--json'],{cwd:new URL('..',import.meta.url)}));
function issues(item) {
    const original=structuredClone(item);
    const report=worksheetQuestion(item,0);
    assert.deepEqual(item,original);
    assert.doesNotMatch(JSON.stringify(report),/rectangle|shape|height/i);
    return report.issues.filter(issue=>issue.kind==='figure');
}
for (const [q,collision] of cases) {
    const result=issues(q);
    assert.equal(result.length,collision?1:0);
    if (collision) {
        assert.equal(result[0].field,'pin');
        assert.equal(result[0].part,2);
        assert.equal(result[0].name,'Part 3');
        assert.match(result[0].label,/part 1\b/);
    }
}
const [[q]]=cases;
q.parts[1].pin={...q.parts[0].pin};
assert.deepEqual(issues(q).map(issue=>issue.part),[1,2]);
q.parts[0].pin.x=75;
const [remaining]=issues(q);
assert.equal(remaining.part,2);
assert.match(remaining.label,/part 2\b/);
console.log(cases.length+' compiler and review position cases plus three-way collisions passed');
