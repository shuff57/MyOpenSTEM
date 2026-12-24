import assert from 'node:assert/strict';
import test from 'node:test';
import {readActivity} from '../javascript/stemstudio-activities.js';
import {newGraphQuestion,validGraphQuestion} from '../javascript/stemstudio-graph-activity.js';
import {newSegmentQuestion,publicSegments,segmentCredit,segmentsFromPlot,validSegmentQuestion}
    from '../javascript/stemstudio-segment-activity.js';

const load=q=>readActivity(new Blob([JSON.stringify(q)]),assert.fail);
const example=()=>({...newSegmentQuestion(),title:'Fastest segments',format:'figure-activity-11'});

test('segment files keep keys, rules, weights and import metadata out of public data',async()=>{
    const q=example();
    const {format,...item}=q;
    assert.deepEqual(await load(q),item);
    assert.equal((await load({...q,prompt:'Which parts show motion? 🚲'})).prompt,'Which parts show motion? 🚲');
    assert.ok(!validGraphQuestion(item));
    const student=publicSegments({...q,referenceKey:'private',answerSeal:'private'});
    assert.deepEqual(student,{labels:q.labels,graph:q.graph});
    student.graph.vertices[0][0]=100;
    student.graph.x.label='Secret';
    assert.deepEqual(q,example());
    const changes=[
        q=>{q.title='Plot\0';},q=>{q.prompt='bad\ud800';},q=>{q.title='a\ud83d';q.prompt='\udeb2b';},
        q=>{q.scoring='point';},q=>{q.type='figuregrid';},q=>{q.format='figure-activity-6';},
        q=>{q.title='  ';},q=>{q.prompt='';},q=>{q.points=2;},q=>{q.approved=true;},q=>{q.answer='AB';},
        q=>{q.labels='AACDEF';},q=>{q.labels='AB';},q=>{q.graph.y.max=30;},q=>{q.graph.x.label='<x>';},
        q=>{q.graph.pick='one';},q=>{q.graph.pick='both';},q=>{q.graph.mode='plot';},
        q=>{q.graph.locks=[];},q=>{q.graph.x.goal=5;},q=>{q.graph.vertices[1].push(3);},
        q=>{q.graph.vertices[1][0]=0;},q=>{q.graph.vertices[0][1]=1.1;},q=>{q.graph.vertices.pop();},
        q=>{q.targets=[];},q=>{q.targets[0]=[0,1];},q=>{q.targets[0]=[6,1];},q=>{q.targets.reverse();},
        q=>{q.targets[1]=[1,1];},q=>{q.targets[0]=[1,'1'];},q=>{q.targets[1]=[4,101];},
        q=>{q.targets[1]=[4,0];},q=>{q.targets[1]=[4,1.5];},q=>{q.targets[1]=[4,1,1];},
        q=>{q.scoring='all';q.targets[0][1]=4;}
    ];
    for (const change of changes) {
        const invalid=example();
        change(invalid);
        await assert.rejects(load(invalid),undefined,String(change));
    }
});

test('a separate segment question starts with unkeyed public vertices and no prior responses',()=>{
    const original={...newGraphQuestion(),points:5,title:'Private title',approved:true,sourceLabel:'p3',answer:'secret'};
    const seed=segmentsFromPlot(original);
    assert.equal(seed.points,1);
    assert.equal(seed.prompt,'');
    assert.deepEqual(seed.targets,[]);
    assert.ok(!validSegmentQuestion(seed));
    assert.deepEqual(seed.graph.vertices,original.targets.map(([x,y])=>[x,y]));
    assert.doesNotMatch(JSON.stringify(seed),/secret|Private|locks|approved|sourceLabel/);
    seed.graph.x.label='Test';
    assert.notEqual(seed.graph.x.label,original.graph.x.label);
    assert.throws(()=>segmentsFromPlot({...original,graph:{...original.graph,connect:false}}),/connected/);
    original.targets[1][0]=0;
    assert.throws(()=>segmentsFromPlot(original),/farther right/);
});

test('trial credit uses interval indices and keeps weighted shares until the last calculation',()=>{
    const q=newSegmentQuestion();
    q.targets[0][1]=2;
    assert.equal(segmentCredit(q,[4,1]),1);
    assert.equal(segmentCredit(q,[1]),2/3);
    assert.equal(segmentCredit(q,[4]),1/3);
    assert.equal(30*segmentCredit(q,[4]),10);
    assert.equal(+(9998*segmentCredit(q,[4])).toFixed(4),3332.6667);
    for (const attempt of [[1,2],[1,1],[1,2,3,4,5],[1,4,4],['1'],[],null])
        assert.equal(segmentCredit(q,attempt),0);
    q.targets[0][1]=1;
    q.scoring='all';
    assert.equal(segmentCredit(q,[1]),0);
    assert.equal(segmentCredit(q,[1,4]),1);
    q.graph.pick='one';
    assert.ok(!validSegmentQuestion(q));
    q.targets.pop();
    assert.ok(validSegmentQuestion(q));
    assert.equal(segmentCredit(q,[1]),1);
    assert.equal(segmentCredit(q,[1,4]),0);
});
