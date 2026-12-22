import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {sourceFigureIssue} from '../javascript/stemstudio-figure-context.js';
import {needsReview} from '../javascript/stemstudio-review.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';

const number={type:'number',number:'4',points:1,approved:true,worksheetImport:true,missingImage:true};
const box=[50,60,550,600];
const graph='Use the graph. How long did the walker rest?';
const cases=[
    ['required',{...number,prompt:graph}],
    ['required',{...number,prompt:'From graph Z4, report the heights at both times.'}],
    ['required',{...number,prompt:'Use food webs WY and YW. Find a common herbivore.'}],
    ['required',{...number,prompt:'See Fig. 2a for the answer.'}],
    ['required',{...number,prompt:'Use the printed apparatus P3.'}],
    ['required',{...number,prompt:'Probe B6 is at the window.',type:'multipart',parts:[{prompt:'Probe display: ___ °C',type:'essay'}]}],
    ['required',{...number,prompt:'Read the red index on instrument A.'}],
    ['review',{...number,prompt:'Use graph paper to sketch the ball.'}],
    ['review',{...number,prompt:'From graph 1.5 cm wide, measure one side.'}],
    ['review',{...number,prompt:'Trace circuit flow in the wire.'}],
    ['review',{...number,prompt:'Probe B6 reads 20 °C. Probe display: ___ °C'}],
    ['review',{...number,prompt:'Draw plot X, then read plot X.'}],
    ['review',{...number,prompt:'First draw your sketch. Then read panel P that you will draw.'}],
    ['review',{...number,prompt:'Look at chart A1 that you are going to make.'}],
    ['required',{...number,prompt:'Use panel P to draw the missing wire.'}],
    ['review',{...number,prompt:'From graph A of y = x + 2, find y when x = 2.'}],
    ['required',{...number,prompt:'Find the missing angle y.\nGive the angle in degrees as a number without the degree sign.'}],
    ['required',{...number,prompt:'Find the missing angle x. Enter the angle as a number without the degree sign.'}],
    ['required',{...number,prompt:'The angles meet around a point. Find z.'}],
    ['required',{...number,prompt:'Read the graph at time 3.',missingImage:false,responseLayout:{owner:1}}],
    ['required',{...number,prompt:'Measure the angle in the drawing below.',missingImage:false,responseLayout:{figureBox:box}}],
    ['required',{...number,prompt:'Refer to this diagram.',missingImage:false,responseLayout:{fields:[{box}]}}],
    ['required',{...number,prompt:'Complete the table from the graph.',missingImage:false,sourceWarning:'Missing figure.'}],
    ['required',{...number,prompt:'Use the graph for all parts.',type:'multipart',parts:[{type:'essay',prompt:'Explain.'}]}],
    ['required',{...number,prompt:'Motion.',type:'multipart',parts:[{type:'number',prompt:graph,number:'1'}]}],
    ['review',{...number,prompt:'The walker stopped at minute 3 and resumed at minute 7. How long was the stop?'}],
    ['review',{...number,type:'essay',prompt:'Use the graph you drew to explain your reasoning.'}],
    ['review',{...number,prompt:'Use the graph of y = 2x to compute y at x=2.'}],
    ['review',{...number,prompt:'Find x if 2x = 8.'}],
    ['review',{...number,prompt:'The other angle at the right angle is 86 degrees. Find x.'}],
    ['',{...number,prompt:graph,diagram:{id:'graph-diagram',alt:'Distance over time.'}}],
    ['',{...number,prompt:graph,figure:'wave'}],
    ['',{...number,prompt:graph,worksheetImport:false}],
    ['',{...number,prompt:'Draw the graph.',missingImage:false,type:'essay',sketch:{mode:'line'}}],
    ['',{...number,prompt:graph,type:'figurepoints'}],
    ['',{...number,prompt:graph,missingImage:false,responseLayout:{owner:0,figureBox:[],fields:[{box:[]}]}}]
];

test('figure review depends on the source, not the student answer format or stale approval',()=>{
    const rows=cases.map(([,row])=>row);
    const before=structuredClone(rows);
    const active=JSON.parse(execFileSync(process.env.PHP_BIN||'php',['-r',
        "require 'includes/worksheetfigurecontext.php'; echo json_encode(array_map('stemStudioRequiresSourceFigure', json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR)));"
    ],{cwd:new URL('..',import.meta.url),input:JSON.stringify(rows)}));
    for (const [i,[expected,row]] of cases.entries()) {
        assert.equal(sourceFigureIssue(row),expected,row.prompt);
        assert.equal(active[i],expected==='required',row.prompt);
        if (expected==='required') {
            assert.ok(needsReview(row));
            const review=worksheetQuestion(row,i);
            assert.ok(review.issues.some(issue=>issue.field==='figure' && issue.approvalHold));
        }
    }
    assert.deepEqual(rows,before);
});
