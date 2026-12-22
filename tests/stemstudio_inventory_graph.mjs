// Set PHP_BIN to the local PHP CLI when it is outside PATH. No model or network.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import test from 'node:test';
import {graphSpec,graphDraft,graphDrawing} from '../javascript/stemstudio-graph-redraw-model.js';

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
    const invalid=[over,axis({step:3}),axis({step:0}),axis({max:0}),axis({divisions:3}),axis({divisions:5}),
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
