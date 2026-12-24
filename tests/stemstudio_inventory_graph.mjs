// Set PHP_BIN to the local PHP CLI when it is outside PATH. No model or network.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import test from 'node:test';
import {graphSpec,graphDraft,graphDrawing,graphTime,graphTickPlan} from '../javascript/stemstudio-graph-redraw-model.js';

import {graphQuestionFromDrawing} from '../javascript/stemstudio-graph-activity.js';

const crop={id:'studio-'+'a'.repeat(64),alt:'Synthetic source crop'};
const base={
    x:{label:'Time (min)',min:0,max:10,step:1,divisions:2},
    y:{label:'Distance (km)',min:0,max:60,step:10,divisions:5},
    title:'Distance from home',grid:true,markers:true,
    points:[{x:0,y:0,label:'A'},{x:2,y:20,label:'B',guide:'both'},{x:6,y:20,label:'C',guide:'x'},
        {x:8,y:60,label:'D',guide:'y'},{x:10,y:0,label:'E'}]
};
const signed={
    x:{label:'Elapsed time (s)',min:'−1.2',max:2.4,step:0.6,divisions:3},
    y:{label:'Velocity (m/s)',min:-30,max:30,step:10,divisions:5},
    title:'',grid:false,markers:false,
    points:[{x:-1.2,y:4.375},{x:'−.124',y:23.1,label:'F',guide:'both'},
        {x:1.231,y:-12.25,label:'G',guide:'y'},{x:2.4,y:-29.999}]
};
const largest={...base,x:{...base.x,divisions:4},y:{...base.y,max:80},
    points:Array.from({length:20},(_,i)=>({x:i/2,y:i%2?50:20,label:String(i+1),guide:i>0 && i<=7?'both':''}))};

function imported(rows) {
    return JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['tests/stemstudio_inventory_graph.php','--parity'],
        {cwd:new URL('../',import.meta.url),input:JSON.stringify(rows),encoding:'utf8',maxBuffer:8*1024*1024}));
}

function compare(rows) {
    const results=imported(rows);
    assert.equal(results.length,rows.length);
    for (const [i,row] of rows.entries()) {
        const {source,params,alt}=graphSpec(row);
        assert.deepEqual(results[i],{id:source,params,alt},'Serialized editor geometry changed for example '+i);
        const diagram={...results[i],source:results[i].id,id:'studio-'+'b'.repeat(64),originalCrop:crop};
        const item=JSON.parse(JSON.stringify({worksheetImport:true,diagram}));
        // Projecting back across zero can yield JS -0. Saved editor values
        // and the geometry it regenerates must still be identical.
        const reopened=graphDrawing(item);
        assert.ok(reopened,'Cannot edit example '+i);
        assert.deepEqual(JSON.parse(JSON.stringify(reopened)),{crop,model:graphDraft(row).model});
        assert.deepEqual(graphSpec(reopened.model),{source,params,alt});
    }
}

test('native inventory and editor share exact geometry, original crop, controls and dashed guides',()=>{
    const rows=[base,signed,largest];
    for (const markers of [true,false]) for (const grid of [true,false]) {
        rows.push({...base,markers,grid},{...signed,markers,grid});
    }
    const minimal={x:{label:' t ',min:0,max:1,step:1},y:{label:'Heat   (°C)',min:-1,max:1,step:1},
        grid:false,markers:false,points:[{x:0,y:-1},{x:1,y:1}]};
    rows.push(minimal,{...minimal,title:'0',points:[{x:0,y:0,label:'0'},{x:1,y:0,label:'β'}]},
        {...signed,title:'Time  and “test” speeds',x:{...signed.x,label:' t   (seconds) '}},
        {...base,x:{...base.x,label:'Time (s)'},y:{...base.y,label:'Acceleration (m/s²)'}});
    // Coordinates right on, or next to, an eighth-decimal rounding tie.
    for (const x of [0.001,0.003,0.007,0.123,1.001,3.777]) {
        rows.push({...minimal,x:{label:'X',min:0,max:4.096,step:1.024},points:[{x,y:0},{x:4.096,y:1}]});
    }
    compare(rows);
});

test('preserve decimal ticks and place labels around flat, turning and descending segments',()=>{
    const rows=[];
    for (let i=0;i<64;i++) {
        const step=(i%5+1)*0.125;
        const min=(i%6-3)*step;
        const divisions=[1,5][i%2];
        rows.push({x:{label:'Seconds',min,max:min+step*6,step,divisions},
            y:{label:'Reading (mV)',min:-5,max:5,step:1,divisions:4},
            title:i%2?'Class trial':'',grid:i%3!==1,markers:i%4!==2,
            points:Array.from({length:7},(_,j)=>({x:min+j*step,
                y:((i*117+j*631)%9999-4999)/1000,label:j%2?'':String(j),
                guide:j===1?'both':j===4?'x':''}))});
    }
    compare(rows);
});

test('reject bad scales, misleading guides, crowded points and geometry that cannot reopen',()=>{
    const axis=patch=>({...base,x:{...base.x,...patch}});
    const point=patch=>({...base,points:[{...base.points[0],...patch},...base.points.slice(1)]});
    const over=structuredClone(largest);
    over.points[8].guide='x';
    const invalid=[over,axis({step:3}),axis({step:0}),axis({max:0}),axis({divisions:3}),axis({divisions:8}),
        axis({min:99989,max:99999,step:0.5,divisions:1}),axis({label:'T'.repeat(27)}),
        {...base,y:{...base.y,label:'W'.repeat(26)}},{...base,title:'W'.repeat(42)},
        point({x:2}),point({x:2.1}),point({x:-1}),point({x:1.999,y:19.999}),
        point({guide:'x'}),point({guide:'y'}),point({guide:'both'}),point({guide:'project'}),
        point({label:'A\u202e'}),point({label:'<i>A</i>'}),point({label:'\n'}),point({label:'🟦'.repeat(5)}),
        {...base,points:[{x:0,y:0}]},{...base,points:Array(21).fill(base.points[0])},{...base,markers:'true'}];
    for (const bad of [true,[],{},null,'','1e2','0x10','1/2','0.0001',100000,'3.0012']) invalid.push(point({y:bad}));
    for (const row of invalid) assert.throws(()=>graphSpec(row));
    assert.deepEqual(imported(invalid),invalid.map(()=>null));
});

const segments={
    x:{label:'Elapsed time (s)',min:0,max:14,step:1,divisions:5},
    y:{label:'Rate (m/s)',min:0,max:90,step:10,divisions:5},
    grid:true,markers:false,points:[{x:0,y:0},{x:3,y:60,segmentLabel:'A'},
        {x:7,y:60,segmentLabel:'B',guide:'x',label:'Q'},{x:10,y:20,segmentLabel:'C'},{x:14,y:50,segmentLabel:'D'}]
};

test('segment letters are independent of point names and survive a dense grid round trip',()=>{
    const sparse={...segments,x:{...segments.x,divisions:1},y:{...segments.y,divisions:1}};
    const compact={...segments,x:{...segments.x,max:140,step:10},points:[{x:0,y:5},
        {x:30,y:40,segmentLabel:'P'},{x:40,y:40,segmentLabel:'R'},{x:110,y:75,segmentLabel:'T'}]};
    const small=JSON.parse(graphSpec(compact).params.diagram);
    assert.deepEqual(small.nodes.s2,[338,331]);
    assert.equal(small.labels.find(l=>l.node==='x70').size,22);
    compare([segments,compact,{...segments,markers:true},sparse,{...sparse,grid:false},
        {...segments,x:sparse.x},{...segments,y:sparse.y},{...base,x:{...base.x,divisions:5}}]);
    const {params,source}=graphSpec(segments);
    const d=JSON.parse(params.diagram);
    assert.deepEqual(d.scales.map(s=>s.end),[70,45]);
    assert.ok(Object.keys(d.nodes).length<=200 && params.diagram.length<=24000);
    assert.equal(d.points.length,0);
    assert.deepEqual(d.labels.filter(l=>l.halo).map(l=>[l.node,l.text]),
        [['p2','Q'],['s1','A'],['s2','B'],['s3','C'],['s4','D']]);
    for (const change of [g=>g.nodes.s1[0]++,g=>g.labels.at(-1).offset[1]++,g=>g.scales[1].end--]) {
        const altered=structuredClone(d);
        change(altered);
        const diagram={source,id:'studio-'+'b'.repeat(64),originalCrop:crop,params:{...params,diagram:JSON.stringify(altered)}};
        assert.equal(graphDrawing({worksheetImport:true,diagram}),null);
    }
});

test('ambiguous letters, crowded segments, oversized grids and over-budget drawings fall back',()=>{
    const edit=(i,patch)=>({...segments,points:segments.points.map((p,j)=>j===i?{...p,...patch}:p)});
    const short=[{x:0,y:30},{x:0.8,y:30,segmentLabel:'A'}];
    // A steep near-reversal on both sides leaves no clear side to label.
    const crowded=[{x:0,y:85},{x:0.2,y:40},{x:1.2,y:40,segmentLabel:'A'},{x:1.4,y:0}];
    const invalid=[{...segments,points:crowded},edit(0,{segmentLabel:'E'}),edit(1,{segmentLabel:'D'}),edit(1,{segmentLabel:'Q'}),
        edit(4,{label:'b'}),{...segments,points:short},{...segments,grid:false},
        {...segments,y:{...segments.y,max:100}},
        // Any letter midpoint would cost a 201st node here.
        {...largest,points:largest.points.map((p,i)=>i===12?{...p,segmentLabel:'K'}:p)}];
    for (const segmentLabel of ['A1','a','?','1','<','A\n','💡',null,false,2]) invalid.push(edit(2,{segmentLabel}));
    for (const row of invalid) assert.throws(()=>graphSpec(row));
    assert.deepEqual(imported(invalid),invalid.map(()=>null));
});

const clock={
    x:{label:'Local time',clockLabels:['06:00','06:30','07:00','07:30','08:00','08:30'],divisions:10,tail:5},
    y:{label:'Distance from the pier (km)',min:0,max:150,step:30,divisions:10},
    grid:true,markers:false,points:[{x:'06:00',y:0},{x:'06:45',y:60},{x:'07:30',y:60},{x:'08:30',y:105}]
};
const morning={...base,x:{label:'Time',clockLabels:['9am','10am','11am','12noon','1pm'],divisions:4},
    points:[{x:'9:15am',y:0},{x:'11am',y:25,guide:'both'},{x:'12:00pm',y:20},{x:'12:45pm',y:0}]};

test('clock graphs retain literal labels and minute spacing through noon and a partial grid tail',()=>{
    compare([clock,morning,{...morning,grid:false},
        {...morning,x:{...morning.x,clockLabels:['9am','10am','11am','noon','1pm']}},
        {...morning,x:{...morning.x,clockLabels:['09 AM','10 AM','11 AM','12 noon','1 PM']}},
        {...morning,x:{...morning.x,clockLabels:['11:15am','11:45am','12:15pm'],divisions:2,tail:1},
            points:[{x:'11:25am',y:30},{x:'12:30pm',y:40}]}]);
    const {model,drawing}=graphDraft(clock);
    assert.equal(model.x.max,525);
    assert.deepEqual(drawing.nodes.x55e,[884,74]);
    assert.deepEqual(drawing.labels.filter(l=>l.node?.startsWith('x')).map(l=>l.text),clock.x.clockLabels);
    assert.deepEqual(drawing.nodes.p1,[drawing.nodes.x15[0],351.2]);
    assert.equal(graphTime(model.x,405),'06:45');
    const half=graphDraft(morning).model;
    assert.equal(graphTime(half.x,720),'12noon');
    assert.equal(graphTime(half.x,750),'12:30pm');
    assert.equal(graphTime(half.x,570),'9:30am');
    for (const m of [half,model]) {
        assert.deepEqual(graphTickPlan(m),[]);
        for (const mode of ['x','y','both']) assert.throws(()=>graphQuestionFromDrawing(m,mode),/numeric axes/);
    }
});

test('clock axes decline ambiguous dates, guesses, irregular ticks, fractions of minutes and missing times',()=>{
    const axis=x=>({...morning,x:{...morning.x,...x}});
    const point=x=>({...morning,points:[{x,y:0},...morning.points.slice(1)]});
    const invalid=[axis({clockLabels:[]}),axis({clockLabels:['9am','10am','11am','12pm','1am']}),
        axis({clockLabels:['09:00','10:00','11am','12noon','1pm']}),
        axis({clockLabels:['9am','10am','12noon','1pm']}),axis({clockLabels:['9am','10am','10am','1pm']}),
        axis({clockLabels:['23:00','23:30'],tail:4}),axis({divisions:7}),axis({divisions:0}),
        axis({tail:4}),axis({tail:-1}),axis({tail:0.5}),axis({min:9}),axis({clockLabels:null}),
        {...morning,x:{label:'Local time',clockLabels:['22:50','23:50'],divisions:4,tail:1},
            points:[{x:'22:50',y:0},{x:'23:50',y:50}]},
        {...clock,y:{...clock.y,max:180}},{...clock,x:{...clock.x,tail:4},
            points:[clock.points[0],{x:'08:45',y:30}]},
        {...base,y:morning.x}];
    for (const x of [null,555,'9','9:15','09:75am','00:15am','9:15pm','9am EST','9 am\n','9noon','9:15:30am']) invalid.push(point(x));
    for (const row of invalid) assert.throws(()=>graphSpec(row));
    assert.deepEqual(imported(invalid),invalid.map(()=>null));
});
