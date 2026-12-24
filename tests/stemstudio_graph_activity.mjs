import assert from 'node:assert/strict';
import test from 'node:test';
import {readActivity} from '../javascript/stemstudio-activities.js';
import {graphCredit,graphQuestionFromDrawing,newGraphQuestion,publicGraph,rescaleGraphValue,validGraphQuestion}
    from '../javascript/stemstudio-graph-activity.js';
const file=q=>new Blob([JSON.stringify(q)]);
const privateQuestion=()=>({...newGraphQuestion(),title:'Graphing growth',format:'figure-activity-6'});
test('private graph imports use strict scales, public givens and independent point weights',async()=>{
    const {format,...item}=privateQuestion();
    const imported=await readActivity(file({format,...item}),assert.fail);
    assert.deepEqual(imported,item);
    const student=publicGraph({...item,referenceKey:'PRIVATE ONLY',answerSeal:'DO NOT SHARE'});
    assert.deepEqual(Object.keys(student),['labels','graph']);
    assert.deepEqual(Object.keys(student.graph),['x','y','locks']);
    assert.deepEqual(student.graph.locks,[[0,4],[1,null],[2,null],[3,null]]);
    assert.doesNotMatch(JSON.stringify(student),/PRIVATE|SHARE|targets|scoring/);
    student.graph.locks[0][0]=100;
    student.graph.x.label='modified';
    assert.deepEqual(imported,item);
    const mutations=[
        q=>{q.min=0;},q=>{q.points=5;},q=>{q.graph.y.answer='secret';},q=>{q.graph.x.step=0;},
        q=>{q.graph.y.label='';},q=>{q.graph.y.label='bad<field>';},q=>{q.graph.x.min='0';},
        q=>{q.graph.locks=q.targets.map(p=>p.slice(0,2));},q=>{q.graph.locks[3][0]=2;},
        q=>{q.targets[0][0]=0.1;},q=>{q.targets[1][2]=101;},q=>{q.targets[3][1]=7.5;},
        q=>{q.labels='ABC';},q=>{q.labels='ABCB';},q=>{q.scoring='credit';},q=>{q.graph=null;},
        q=>{q.format='figure-activity-5';},q=>{q.prompt='   ';},q=>{q.graph.locks[0].push(0);}
    ];
    for (const mutate of mutations) {
        const q=privateQuestion();
        mutate(q);
        await assert.rejects(readActivity(file(q),assert.fail),/Check/);
    }
});
test('line and scatter display change no graded coordinates or point weights',async()=>{
    const {format,...q}=privateQuestion();
    const answer=q.targets.map(([x,y])=>[x,y]);
    const score=graphCredit(q,answer);
    for (const connect of [false,true]) {
        const changed={...q,graph:{...q.graph,connect}};
        assert.equal(publicGraph(changed).graph.connect,connect);
        assert.deepEqual(await readActivity(file({format,...changed}),assert.fail),changed);
        assert.deepEqual(graphCredit(changed,answer),score);
    }
    for (const connect of [0,1,null,'false',{}]) {
        assert.equal(validGraphQuestion({...q,graph:{...q.graph,connect}}),false);
    }
});
test('rescaling a decimal graph rounds equal positions to the same tick on both axes',()=>{
    const x={label:'Time (s)',min:.1,max:.5,step:.1,divisions:1};
    const y={label:'Position (m)',min:0,max:.4,step:.1,divisions:1};
    const next={min:0,max:3,step:1,divisions:1};
    const points=[[.1,0],[.3,.2],[.5,.4]].map(([a,b])=>({
        x:rescaleGraphValue(a,x,next),y:rescaleGraphValue(b,y,next)
    }));
    const item=graphQuestionFromDrawing({x:{...x,...next},y:{...y,...next},points});
    assert.deepEqual(item.targets,[[0,0,1],[2,2,1],[3,3,1]]);
    assert.deepEqual(publicGraph(item).graph.locks,[[0,null],[2,null],[3,null]]);
    assert.equal(graphCredit(item,[[0,0],[2,2],[3,3]]).earned,3);
    const small={min:-.007,max:.003,step:.005,divisions:5};
    const shifted={min:-2.5,max:0,step:.5,divisions:1};
    assert.deepEqual([-.007,-.006,-.005,-.004,-.003,-.002,-.001,0,.001,.002,.003]
        .map(v=>rescaleGraphValue(v,small,shifted)),[-2.5,-2,-2,-1.5,-1.5,-1,-1,-.5,-.5,0,0]);
    assert.equal(rescaleGraphValue(.25,x,next),undefined);
});
test('teacher trial ignores public givens and divides only the required coordinates',()=>{
    const q=newGraphQuestion();
    q.graph.locks[2]=[null,null];
    q.graph.locks[3]=[null,8];
    q.targets[2][2]=3;
    const good=q.targets.map(t=>t.slice(0,2));
    const some=[null,[1,6],[2,9],null];
    assert.equal(graphCredit(q,good).earned,5);
    assert.deepEqual(graphCredit(q,some),{earned:1,total:5,rows:[null,1,0,0]});
    q.scoring='axis';
    assert.deepEqual(graphCredit(q,some),{earned:2.5,total:5,rows:[null,1,.5,0]});
    q.scoring='all';
    assert.equal(graphCredit(q,some).earned,0);
    assert.equal(graphCredit(q,good).earned,3);
    assert.equal(graphCredit(q,[]).earned,0);
});
test('a graphing copy uses only the selected public coordinates and retains the original order',()=>{
    const sample=newGraphQuestion();
    const points=sample.targets.map(([x,y],i)=>({x,y,label:'QZAR'[i]}));
    const source={x:sample.graph.x,y:sample.graph.y,points};
    for (const mode of ['x','y','both']) {
        const q=graphQuestionFromDrawing(source,mode);
        assert.equal(q.labels,'QZAR');
        assert.equal(q.prompt,'');
        assert.ok(validGraphQuestion(q));
        assert.deepEqual(q.graph.locks,points.map(({x,y})=>[mode==='y'?x:null,mode==='x'?y:null]));
    }
    points[0].label='unsuitable';
    assert.equal(graphQuestionFromDrawing(source).labels,'ABCD');
    points[2].y=3.141;
    assert.throws(()=>graphQuestionFromDrawing(source),/tick/);
});

test('drawing copies explain dense axes without suggesting more subdivisions or changing the drawing',()=>{
    const chart={x:{label:'Time',min:0,max:14,step:1,divisions:5},
        y:{label:'Height',min:-40,max:50,step:10,divisions:5},
        points:[{x:0,y:-40},{x:8,y:40}]};
    const before=structuredClone(chart);
    for (const mode of ['x','y','both']) assert.throws(()=>graphQuestionFromDrawing(chart,mode),error=>{
        assert.match(error.message,/40 spaces per axis.*70 on X and 45 on Y.*Reduce “Spaces”.*tick/);
        assert.doesNotMatch(error.message,/add subdivisions/i);
        return true;
    });
    assert.deepEqual(chart,before);
    chart.x.max=8;
    assert.throws(()=>graphQuestionFromDrawing(chart),/40 spaces per axis.*45 on Y/);
    chart.y.max=40;
    assert.ok(validGraphQuestion(graphQuestionFromDrawing(chart)));
    chart.points[1].x=7.9;
    assert.throws(()=>graphQuestionFromDrawing(chart),/land on a tick.*40 spaces per axis/);
});
