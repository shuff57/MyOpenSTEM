// PHP_BIN=php node tests/stemstudio_coordinate_copy.mjs
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {plottingCopy} from '../javascript/stemstudio-plot-copy.js';
import {publicGraph,graphCredit,validGraphQuestion} from '../javascript/stemstudio-graph-activity.js';

const fixed='A Cartesian grid with horizontal x and vertical y axes runs from −6 to 6 on both axes and is marked in steps of 1. A solid point P is at (−3, 2).\n';
const source={type:'essay',points:4,prompt:fixed+'On the same grid, plot Q, the reflection of P across the y-axis.',
    referenceKey:'Plot Q at (3, 2) on the same grid.',title:'Page 1',diagram:{id:'coordinate-grid',alt:'Grid'},
    worksheetImport:true,approved:true,verified:true,answerCheck:'blind',answerSeal:'private',
    sourceLabel:'Transform a point',sourcePage:4,librarySection:'Reflections',
    responseLayout:{owner:0,fields:[{kind:'drawing',box:[]}],figureBox:[120,190,540,610]}};
const original=structuredClone(source);
const copies=[];
function proposal(prompt,labels,given,answer,key='') {
    const item={...source,prompt,referenceKey:key};
    const saved=structuredClone(item);
    const copy=plottingCopy(item);
    assert.deepEqual(item,saved);
    assert.equal(copy?.type,'figurepoints');
    assert.equal(copy.labels,labels);
    assert.equal(copy.prompt,prompt);
    assert.equal(copy.points,item.points);
    assert.equal(copy.worksheetImport,true);
    assert.equal(copy.approved,false);
    assert.equal(copy.sourcePage,item.sourcePage);
    assert.equal(copy.sourceLabel,item.sourceLabel);
    assert.equal(copy.librarySection,item.librarySection);
    assert.ok(copy.sourceWarning);
    for (const property of ['verified','answerCheck','answerSeal','diagram','referenceKey','responseLayout','sourceCheck'])
        assert.ok(!Object.hasOwn(copy,property));
    assert.deepEqual(copy.targets,[[...given,1],[...answer,1]]);
    assert.deepEqual(copy.graph.locks,[given,[null,null]]);
    assert.equal(copy.graph.connect,false);
    assert.ok(validGraphQuestion(JSON.parse(JSON.stringify(copy))));
    const spec=publicGraph(copy);
    assert.deepEqual(spec,{labels,graph:copy.graph});
    assert.deepEqual(FigurePoints.decode('',spec),[given,null]);
    assert.equal(FigurePoints.encode([given,null],spec),'');
    const full=FigurePoints.encode([given,answer],spec);
    assert.deepEqual(FigurePoints.decode(full,spec),[given,answer]);
    assert.deepEqual(graphCredit(copy,[given,answer]),{earned:1,total:1,rows:[null,1]});
    assert.deepEqual(graphCredit(copy,[given,given]),{earned:0,total:1,rows:[null,0]});
    assert.deepEqual(graphCredit(copy,[given,null]),{earned:0,total:1,rows:[null,0]});
    copies.push(copy);
    return copy;
}
const mirror=proposal(source.prompt,'PQ',[-3,2],[3,2],source.referenceKey);
assert.deepEqual(source,original);
proposal(fixed+'Plot B by reflecting P over the x axis.','PB',[-3,2],[-3,-2],'B = (-3,-2)');
proposal(fixed+'Reflect P across the y-axis and plot the image as Z.','PZ',[-3,2],[3,2],'Z(3, 2)');
proposal(fixed+'Plot D by translating P 3 units right and 2 units down.','PD',[-3,2],[0,0],'(0,0)');
proposal(fixed+'Translate P by the vector (+1, -3). Plot S.','PS',[-3,2],[-2,-1]);
proposal(fixed+'Plot M, the image of P after a translation of 2 units left.','PM',[-3,2],[-5,2]);
proposal(fixed+'Plot T, the translation of P by (-3, 4).','PT',[-3,2],[-6,6]);
proposal('Grid: x from -2 to 3, y from -1 to 4, step .5. A = (−1.5, .5). Plot B (1.5, 3).',
    'AB',[-1.5,.5],[1.5,3],'Point B is at (1.5,3).');
proposal('On a coordinate grid with both axes from -1 to 1 in steps of 0.1, point C is at (0.1, -0.3). Plot E by translating C by (0.2, 0.1).',
    'CE',[.1,-.3],[.3,-.2]);
const wide=proposal('A coordinate plane ranges from -10 to 10 on both axes in steps of 1. Given A(1, 2), plot point B at (-10, 9).',
    'AB',[1,2],[-10,9]);
assert.equal(wide.graph.y.step/wide.graph.y.divisions,1);
assert.deepEqual([wide.graph.x.min,wide.graph.x.max,wide.graph.y.min,wide.graph.y.max],[-10,10,-10,10]);

for (const value of [0,1,null,'false',[],{},undefined])
    assert.equal(validGraphQuestion({...mirror,graph:{...mirror.graph,connect:value}}),false);
assert.equal(validGraphQuestion({...mirror,graph:{...mirror.graph,targets:[]}}),false);
for (const key of ['R (3,2)','Plot Q at (−3,2).','(2,3)','Q (3,2) or (4,3)','Q (3,2). Justify your choice.',false,{},42])
    assert.equal(plottingCopy({...source,referenceKey:key}),undefined);
for (const change of [{worksheetImport:false},{type:'number'},{points:.5},{points:0},{parts:[]},{pin:{x:1,y:2}},
    {rubric:'Also explain.'},{diagram:{id:'https://example.invalid/'}},{responseLayout:{owner:1,fields:[{kind:'drawing'}]}},
    {responseLayout:{owner:0,fields:[{kind:'written'}]}},{responseLayout:{owner:0,fields:[{kind:'drawing'},{kind:'value'}]}}])
    assert.equal(plottingCopy({...source,...change}),undefined);
for (const task of ['Plot Q, the reflection of R over the y-axis.','Plot Q.','Plot P at (3,2).',
    'Plot Q by translating P (-1,2).','Plot Q by translating P 2 units up and 5 units down.',
    'Plot Q at (4,1). Then draw a line.','Plot Q at (0.25,0).','Plot Q at (-3,2).',
    'Plot Q at (2,10).','Plot Q, the reflection of P across y = x.','Plot q at (4,1).',
    'Plot Q at (3,2) and R at (3,4).','Explain the reflection and plot Q.'])
    assert.equal(plottingCopy({...source,prompt:fixed+task,referenceKey:''}),undefined,task);
for (const prompt of [source.prompt.replace('steps of 1','steps of 0'),source.prompt.replace('−6 to 6','−2 to 2'),
    source.prompt.replace('−6 to 6','−60 to 60'),source.prompt.replace('−6 to 6','−6 to 6.5'),
    source.prompt.replace('horizontal x and vertical y','vertical x and horizontal y'),
    source.prompt.replace('−3, 2','−7, 2'),source.prompt.replace('−3, 2','0, 2'),
    source.prompt.replace('−3, 2','−2.5, 2'),source.prompt.replace(' and is marked in steps of 1',''),
    'Plot Q, the reflection of P across the y-axis.'])
    assert.equal(plottingCopy({...source,prompt,referenceKey:''}),undefined,prompt);

const result=execFileSync(process.env.PHP_BIN || 'php',['tests/stemstudio_coordinate_copy.php','--cases'],
    {input:JSON.stringify(copies),encoding:'utf8'});
console.log(result.trim());
console.log(copies.length+' plotting copies, public givens, numeric transformations and unsupported inputs passed');
