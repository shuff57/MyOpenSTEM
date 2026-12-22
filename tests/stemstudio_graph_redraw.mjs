import assert from 'node:assert/strict';
import test from 'node:test';
import {frame,graphDraft,graphDrawing,graphPixel,graphSnap,graphSpec,graphTickPlan} from '../javascript/stemstudio-graph-redraw-model.js';

const crop={id:'studio-'+'a'.repeat(64),alt:'The original image'};
const item={worksheetImport:true,prompt:'Use the distance–time graph to find the speed.',diagram:crop,
    referenceKey:'Private teacher text',number:'1234',approved:true};
const example={
    x:{label:'Time (min)',min:0,max:10,step:1,divisions:2},
    y:{label:'Distance (km)',min:0,max:60,step:10,divisions:5},
    title:'Distance from home',grid:true,markers:true,
    points:[{x:0,y:0,label:'A'},{x:2,y:20,label:'B'},{x:6,y:20,label:'C'},{x:8,y:60,label:'D'},{x:10,y:0,label:'E'}]
};
const saved=(m=example)=>({...graphSpec(m),originalCrop:crop,id:'studio-'+'b'.repeat(64)});
const drawing=m=>JSON.parse(graphSpec(m).params.diagram);

test('A matching prompt suggests a graph, an explicit teacher action can open an unlabelled crop',()=>{
    assert.deepEqual(graphDrawing(item),{crop,model:null});
    for (const text of ['Speed vs. time','Position-time','Distance against time','Line chart','Use the graph']) {
        assert.ok(graphDrawing({...item,prompt:text}),text);
        assert.ok(graphDrawing({...item,prompt:'',diagram:{...crop,alt:text}}));
    }
    const unlabelled={...item,prompt:'Find x.'};
    assert.equal(graphDrawing(unlabelled),null);
    assert.deepEqual(graphDrawing(unlabelled,true),{crop,model:null});
    for (const prompt of ['Read the bar graph','Two values in the pie chart graph','Read the scatter graph'])
        assert.equal(graphDrawing({...item,prompt}),null);
    for (const change of [{worksheetImport:false},{variants:'a,b'},{qid:42},{figure:'wave'},{diagram:null},{diagram:{id:'bad'}},
        {diagram:{...crop,markup:{}}},{diagram:{...crop,source:'motion-graphs'}},{diagram:{...crop,source:'geometry-diagram'}}]) {
        assert.equal(graphDrawing({...item,...change},true),null);
    }
});

test('verSHion receives the scale, units, literal flat and descending runs and exactly the printed labels',()=>{
    const spec=graphSpec(example);
    const g=JSON.parse(spec.params.diagram);
    assert.equal(spec.source,'geometry-diagram');
    assert.equal(spec.alt,'Line graph of Distance (km) against Time (min).');
    assert.deepEqual(g.nodes.p0,[frame.left,frame.bottom]);
    assert.deepEqual(g.nodes.p4,[frame.right,frame.bottom]);
    assert.equal(g.nodes.p1[1],g.nodes.p2[1]);
    assert.equal(g.nodes.p3[1],frame.top);
    assert.equal(g.nodes.x4[0],g.nodes.p1[0]);
    assert.equal(g.nodes.y10[1],g.nodes.p1[1]);
    assert.ok(Math.abs(g.nodes.y11[1]-g.nodes.y10[1]+(frame.bottom-frame.top)/30)<1e-7);
    assert.deepEqual(g.labels.filter(l=>l.node?.startsWith('p')).map(l=>l.text),['A','B','C','D','E']);
    assert.deepEqual(g.labels.filter(l=>l.node?.startsWith('y')).map(l=>l.text),['0','10','20','30','40','50','60']);
    assert.equal(g.labels.find(l=>l.node==='worksheetGraphY').rotate,-90);
    assert.deepEqual(g.segments.filter(s=>s.from.startsWith('p')).map(s=>[s.from,s.to]),
        [['p0','p1'],['p1','p2'],['p2','p3'],['p3','p4']]);
    assert.equal(g.points.length,5);
    assert.doesNotMatch(JSON.stringify(spec),/answer|Private|1234|approved|referenceKey|equation/);
    assert.equal(item.approved,true);
    assert.equal(item.diagram,crop);
});

test('Signed and off-grid decimal values survive a save and reopen, including unmarked lines and hidden grids',()=>{
    for (const grid of [true,false]) for (const markers of [true,false]) {
        const m={x:{label:'Elapsed time (s)',min:-1.2,max:2.4,step:0.6,divisions:3},
            y:{label:'Speed (m/s)',min:-30,max:30,step:10,divisions:5},
            grid,markers,title:'',points:[{x:-1.2,y:4.375,label:''},{x:-0.124,y:23.1,label:'F'},
                {x:1.231,y:-12.25,label:'G'},{x:2.4,y:-29.999,label:''}]};
        const diagram=JSON.parse(JSON.stringify(saved(m)));
        assert.deepEqual(graphDrawing({...item,diagram}),{crop,model:m});
        const g=drawing(m);
        assert.equal(g.points.length,markers?4:0);
        assert.equal(g.nodes.x0e[1],grid?frame.top:frame.bottom);
        assert.deepEqual(graphSnap(m,...graphPixel(m,m.points[1])),{x:-0.2,y:24});
        assert.deepEqual(graphSnap(m,-10,900),{x:-1.2,y:-30});
        assert.deepEqual(graphSnap(m,1800,-5),{x:2.4,y:30});
    }
});

test('Teachers can add dashed projections to either axis and move them with their points',()=>{
    const m=structuredClone(example);
    m.points[1].guide='both';
    m.points[2].guide='x';
    m.points[3].guide='y';
    for (const [x,y] of [[2,20],[3.625,12.25]]) {
        Object.assign(m.points[1],{x,y});
        const g=drawing(m);
        assert.deepEqual(g.nodes.gx1,[g.nodes.p1[0],frame.bottom]);
        assert.deepEqual(g.nodes.gy1,[frame.left,g.nodes.p1[1]]);
        assert.deepEqual(g.segments.filter(s=>s.style==='dashed').map(s=>[s.from,s.to]),
            [['gx1','p1'],['gy1','p1'],['gx2','p2'],['gy3','p3']]);
        assert.deepEqual(graphDrawing({...item,diagram:saved(m)}).model,m);
    }
    for (const guide of ['x','y','both','unknown',1,{}]) {
        m.points[0].guide=guide;
        assert.throws(()=>graphSpec(m));
    }
    const diagram=saved(example);
    const g=JSON.parse(diagram.params.diagram);
    g.nodes.gx1=[156,frame.bottom];
    diagram.params.diagram=JSON.stringify(g);
    assert.equal(graphDrawing({...item,diagram}),null);
});

test('Changes from the generic editor, damaged diagrams and absent originals are never overwritten',()=>{
    const original=saved();
    assert.deepEqual(graphDrawing({...item,diagram:original}),{crop,model:example});
    for (const change of [
        d=>delete d.originalCrop,d=>d.originalCrop.id='not-a-crop',d=>d.params.height++,d=>d.params.font='Serif',
        d=>d.params.diagram='{}',d=>d.params.diagram='{bad json',
        d=>d.params.diagram=d.params.diagram.replace('Distance (km)','Height (m)'),
        d=>d.params.diagram=d.params.diagram.replace('"p0":[156','"p0":[130'),
        d=>d.params.diagram=d.params.diagram.replace('#12569b','#000000'),
        d=>d.params.diagram=d.params.diagram.replace('"points":[','"points":[{"node":"p1"},')
    ]) {
        const diagram=structuredClone(original);
        change(diagram);
        const match=graphDrawing({...item,diagram},true);
        // A straightforward axis relabel is itself valid, with no lost fields.
        if (diagram.params.diagram.includes('Height (m)')) assert.equal(match.model.y.label,'Height (m)');
        else assert.equal(match,null,String(change));
    }
});

test('Only ordered finite points with readable ticks and safe labels can be applied',()=>{
    const axis=x=>({...example,x:{...example.x,...x}});
    const p=points=>({...example,points});
    for (const value of [null,undefined,'',true,[],NaN,Infinity,'-Infinity','1e2','0x10','−1⁄2','0.0001','100000','1\n2']) {
        assert.throws(()=>graphSpec(axis({min:value})));
        assert.throws(()=>graphSpec(p([{x:0,y:0},{x:1,y:value}])));
    }
    for (const raw of [null,p([]),p([{x:1,y:5}]),p([{x:0,y:1},{x:0,y:2}]),
        p([{x:8,y:5},{x:1,y:5}]),p([{x:0,y:0},{x:0.001,y:0}]),p([{x:0,y:0},{x:11,y:3}]),
        p([{x:0,y:0},{x:10,y:-0.01}]),p([{x:0,y:0},{x:10,y:3,label:'<b>x</b>'}]),
        p([{x:0,y:0},{x:1,y:4,label:'\u202e'}]),p(new Array(21).fill({x:1,y:4})),p(new Array(2)),
        axis({label:'  '}),axis({label:'T'.repeat(27)}),axis({max:0}),axis({step:0}),axis({step:3}),
        axis({step:0.001}),axis({divisions:0}),axis({divisions:3}),axis({divisions:2.5}),
        axis({divisions:5}),axis({min:99989,max:99999,step:0.5,divisions:1}),{...example,markers:'true'}]) {
        assert.throws(()=>graphSpec(raw));
    }
    assert.doesNotThrow(()=>graphDraft({...axis({label:''}),points:[]}));
    const manual=graphDraft({...axis({min:'−1',max:'9'}),points:[{x:'−.5',y:'0.25'}]});
    assert.deepEqual(manual.model.points,[{x:-0.5,y:0.25,label:''}]);
});

test('The largest grid with twenty plotted vertices stays inside the native geometry and Studio payload limits',()=>{
    const m={...example,x:{...example.x,divisions:4},y:{...example.y,max:80,divisions:5},
        points:Array.from({length:20},(_,i)=>({x:i/2,y:i%2?50:20,label:String(i+1)}))};
    const d=saved(m);
    const g=JSON.parse(d.params.diagram);
    assert.ok(Object.keys(g.nodes).length<=200);
    assert.ok(g.labels.length+g.segments.length+g.points.length<=500);
    assert.ok(d.params.diagram.length<=24000);
    assert.ok(Buffer.byteLength(JSON.stringify(d.params))<=60000);
    assert.deepEqual(graphDrawing({...item,diagram:d}).model,m);
    for (let i=1;i<=7;i++) m.points[i].guide='both';
    assert.equal(Object.keys(drawing(m).nodes).length,200);
    assert.deepEqual(graphDrawing({...item,diagram:saved(m)}).model,m);
    m.points[8].guide='x';
    assert.throws(()=>graphSpec(m),/number of dashed guides/);
});

test('a plotting grid can gain exact ticks without moving points or removing existing ticks',()=>{
    const chart=structuredClone(example);
    chart.y.divisions=2;
    chart.points[1]={x:2.25,y:17.5,label:'B',guide:'both'};
    chart.points[2].x=5.75;
    const original=structuredClone(chart);
    const plan=graphTickPlan(chart);
    assert.deepEqual(plan,[{key:'x',index:1,value:2.25,spaces:4},{key:'y',index:1,value:17.5,spaces:4}]);
    assert.deepEqual(chart,original);
    for (const {key,spaces} of plan) chart[key].divisions=spaces;
    assert.deepEqual(graphTickPlan(chart),[]);
    assert.deepEqual(graphDrawing({...item,diagram:saved(chart)}).model,chart);
    const old=drawing(original),newer=drawing(chart);
    for (const key of Object.keys(old.nodes)) {
        const m=key.match(/^([xy])(\d+)(e?)$/);
        const after=m?m[1]+(Number(m[2])*2)+m[3]:key;
        assert.deepEqual(newer.nodes[after],old.nodes[key],key);
    }
});

test('tick planning respects signed thousandths, every row, minor ticks and the 40-space limit',()=>{
    const chart=structuredClone(example);
    chart.x={label:'Position (m)',min:-.4,max:.6,step:.25,divisions:2};
    chart.points=chart.points.map((p,i)=>({...p,x:[-.4,-.35,-.1,.125,.6][i]}));
    assert.deepEqual(graphTickPlan(chart),[{key:'x',index:1,value:-.35,spaces:10}]);
    chart.points[3].x=.124;
    assert.equal(graphTickPlan(chart)[0].spaces,null);
    const dense=structuredClone(example);
    dense.points[1].x=2.2;
    // Five subdivisions would require deleting all existing half ticks.
    // Ten subdivisions would put a hundred spaces on this ten-step axis.
    assert.deepEqual(graphTickPlan(dense),[{key:'x',index:1,value:2.2,spaces:null}]);
    dense.points[1].x=2.141;
    assert.equal(graphTickPlan(dense)[0].spaces,null);
    assert.equal(graphDrawing({...item,diagram:saved(dense)}).model.points[1].x,2.141);
    assert.throws(()=>graphTickPlan({...dense,x:{...dense.x,min:20}}),/increasing scale/);
});
