// Run offline from the project root with node --experimental-default-type=module tests/stemstudio_figure_guidance.mjs.
// Uses the real picker projector and SQLite native rendering, scoring and worksheet export.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {figureQuestion,newFigureField} from '../javascript/stemstudio-figure-question.js';

const base={diagram:{id:'waves',alt:'A crest between points A and B.'},prompt:'Read the marked regions.',title:'PRIVATE TITLE'};
const row=(i,type,answer,direction,extra={})=>({...newFigureField(type),answer,direction,
    pin:{x:15+34*(i%3),y:15+32*Math.floor(i/3),width:15},...extra});
const rows=[
    row(0,'numfunc','sqrt(3)','Height.',{points:1.25}),
    row(1,'string','Co','Element symbol.',{points:0.75,matchCase:true}),
    row(2,'number','1.2e-6','Displacement.',{tolerance:'1.5e-7'}),
    row(3,'numfunc','A-3','Final amount.',{variables:'A'}),
    row(4,'string','PrivateKeySample','Group name.'),
    row(5,'number','-0.75','Offset.'),
    row(6,'numfunc','3*t','Final formula.',{variables:'T,t'}),
    row(7,'string','Co','Second element.',{matchCase:true}),
];
const constants=['pi/3','sin(pi/4)','sqrt(2)','1/7','2 + 3','exp(2)','0','cos(0)'].map((v,i)=>
    row(i,'numfunc',v,'Value '+(i+1)+'.',{variables:['x','i','t','x','X','x','y','s'][i]}));
const simplified=['x-x+3','x^0','0*x+2','sin(x)^2+cos(x)^2'].map((v,i)=>row(i,'numfunc',v,'Simplify.'));
function php(name,flag,payload) {
    const result=JSON.parse(execFileSync(process.env.PHP_BIN||'php',['tests/stemstudio_'+name+'.php',flag],
        {input:JSON.stringify(payload),maxBuffer:4000000}));
    assert.ok(!result.error,result.error);
    return result;
}
function project(fields) {
    const result=figureQuestion({...base,rows:fields});
    assert.ok(result.question,result.error);
    return result.question;
}
const items=[rows,constants,simplified].map(project);
const attempts=[
    ['3^(1/2)','Co','1.05e-6','-3+A','privatekeysample','-0.7500','t+t+t','Co'],
    ['3','CO','1.049999e-6','a-3','other','-0.75000000000000001','3*T','co'],
    [],
    ['sqrt(3)','co','1.35e-6','A-3','other','0','3*t','Co']
];
const paper=php('paper_graph','--starter-batch-json',items).worksheet.questions;
assert.equal(paper.length,items.length);
for (const [i,item] of items.entries()) {
    const trial=php('figure_question','--json',{item,attempts:i?[]:attempts});
    assert.deepEqual(trial.item,item);
    const sheet=paper[i];
    assert.deepEqual(sheet.parts,trial.weights);
    assert.equal(sheet.key.split('\n').length,trial.weights.length);
    assert.equal(sheet.title,'');
    assert.equal((sheet.html.match(/______________/g)||[]).length,trial.weights.length);
    for (const html of [trial.html,sheet.html]) {
        assert.doesNotMatch(html,/PrivateKeySample|PRIVATE|Write your answer using x\./);
        assert.ok(html.includes(base.diagram.alt));
        if (!i) {
            assert.match(html,/Write your answer using A\./);
            assert.match(html,/If your answer contains variables, use T, t\./);
            for (const field of rows) assert.equal(html.split(field.direction).length,2);
        } else if (i===1) assert.doesNotMatch(html,/answer (?:using|contains variables)/);
    }
    if (!i) {
        assert.deepEqual(trial.scores,[Array(8).fill(1),Array(8).fill(0),Array(8).fill(0),[1,0,1,1,0,0,1,1]]);
        assert.deepEqual(trial.earned,[8,0,0,5.25]);
        assert.match(sheet.key,/Part 2\. Co\n/);
        assert.match(sheet.key,/Part 5\. PrivateKeySample\n/);
        assert.match(sheet.key,/Part 8\. Co$/);
    }
}
// No variant pairs exist in this editor, even for mixed or text-only pins.
for (const [field,changes] of [['prompt',{prompt:'At {{value}} seconds.'}],['alt',{diagram:{...base.diagram,alt:'At {{value}}.'}}]]) {
    for (const fields of [rows,[rows[0]],[{...rows[1],points:1}]])
        assert.equal(figureQuestion({...base,rows:fields,...changes}).field,field);
}
for (const field of ['answer','direction']) for (const index of [0,1,2]) {
    const edits=structuredClone(rows);
    edits[index][field]='{{value}}';
    const result=figureQuestion({...base,rows:edits});
    assert.equal(result.field,field);
    assert.equal(result.index,index);
}
console.log('Picker variable hints, variant placeholders, mixed native credit and private print keys passed.');
