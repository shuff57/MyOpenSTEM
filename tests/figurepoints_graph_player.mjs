// node tests/figurepoints_graph_player.mjs
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import '../assessment/libs/figurepoints.js';

const {valid,encode,decode}=globalThis.FigurePoints;
const x={label:'Time (s)',min:-1.5,max:2.5,step:.5,divisions:2};
const y={label:'Rise (cm)',min:-.03,max:.03,step:.01,divisions:2};
const locks=[[1.5,.02],[0,null],[null,null],[null,-.015],[2,.025]];
const graph={x,y,locks};
const spec={labels:'ABCDE',graph};
const original=structuredClone(spec);
assert.equal(valid(spec),true);
assert.equal(valid({...spec,targets:[[1,2,3]],scoring:'private',answer:'private'}),true);
for (const bad of [null,[],{}, {...spec,graph:null},{...spec,min:null},{...spec,max:10}]) {
    assert.equal(valid(bad),false);
    assert.equal(decode('',bad),null);
}
for (const labels of ['','A','AABCDE','ABCD','ABCDZ\n','ABCDE ','ABCDa','ABCD2','ABCDＡ','ABCDEABCDEF','ABCDEFGHIJKLM',[],null])
    assert.equal(valid({...spec,labels}),false);
const invalid=[
    {...graph,targets:[]},{...graph,x:null},{...graph,y:[]},{...graph,locks:[]},
    {...graph,locks:locks.map(()=>[0,0])},{...graph,locks:locks.slice(1)},
    {...graph,locks:[...locks,[null,null]]},{...graph,locks:new Array(5)},
    {...graph,x:{...x,divisions:undefined}}, {...graph,y:{...y,step:NaN}},
    {...graph,x:{...x,max:Infinity}}
];
for (const pair of [[0],[null,null,null],[0,undefined],[0,'0'],[0,false],[.225,null],[0,.023],
    [1,0.0301],[0,-.04],[3,null],{},null,3])
    invalid.push({...graph,locks:[pair,...locks.slice(1)]});
for (const override of [{min:'0'},{max:99999.9991},{min:-100000},{max:0},{step:-1},{step:'1'},
    {step:0},{step:.0011},{min:2.5},{max:-4},{max:2.6},{max:9},{step:.125,divisions:2},
    {step:.125,divisions:5},{divisions:0},{divisions:11},{divisions:2.5},{divisions:'2'},
    {hidden:true},{label:''},{label:'   '},{label:'x'.repeat(27)},{label:'A\tB'},{label:'<X>'},
    {label:'A\u2028B'},{label:'A\u202eB'},{label:3}])
    invalid.push({...graph,x:{...x,...override}});
invalid.push({...graph,y:{...y,max:.12}});
for (const bad of invalid) assert.equal(valid({...spec,graph:bad}),false,JSON.stringify(bad));

const baseline=[[1.5,.02],null,null,null,[2,.025]];
for (const raw of ['', '-;-;-;-;-','1.5,.02;-;-;-;+2, .025']) {
    const state=decode(raw,spec);
    assert.deepEqual(state,baseline);
    assert.equal(encode(state,spec),'');
    state[0][0]=99;
}
const filled=[[1.5,.02],[0,.005],[-.25,.01],[-.25,-.015],[2,.025]];
const response='1.5,0.02;0,0.005;-0.25,0.01;-0.25,-0.015;2,0.025';
assert.equal(encode(filled,spec),response);
assert.deepEqual(decode(response,spec),filled);
for (const minus of ['-','−','–','—','‒','―']) {
    const raw='-; 00000, +.005 ;-.25,0.01; -0.250 , -.015 ; -'.replaceAll('-',minus);
    assert.deepEqual(decode(raw,spec),filled);
    const padding=' '.repeat(512-Buffer.byteLength(raw));
    assert.deepEqual(decode(raw+padding,spec),filled);
    assert.equal(decode(raw+padding+' ',spec),null);
}
for (const raw of [null,0,' ','-; 0,0:1; -; -; -', '-;-;-;-', '-;-;-;-;-;-', '-;-.25,.01;-;-;-',
    '1.5,0.015;-;-;-;-','-;-;-;-;2,.02','-;-;-;-;2.5,.025','-;-;-;1,.015;-', '-;0,0;-;-;-\0'])
    assert.equal(decode(raw,spec),null,String(raw));
for (const text of ['.5,0.0003','1,.001','1,0.0104','1.05,0','0.2501,.01','1e0,0','1,0e0','3,0','1,.1','1.,0',
    '1',' ,0','0,','000001,0','1,0000000','(1,0)','+ 1,0','0,0,0','NaN,0','0/0,0','1\t0,0','0|0','- .25,0'])
    assert.equal(decode('-;-;'+text+';-;-',spec),null,text);
const regular={min:-10,max:10,labels:'XZ'};
for (const gap of [' ','\t','\u000b','\u000c','\u00a0','\u2009','\u202f','\u200b','\ufeff']) {
    assert.deepEqual(decode('-;-;'+gap+'1,'+gap+'0;-;-',spec)[2],[1,0]);
    assert.deepEqual(decode('−3,'+gap+'2;'+gap+'4,-5',regular),[[-3,2],[4,-5]]);
    for (const text of ['-3,2;4,-'+gap+'5','-3,2;1'+gap+'0,-5','-3,2;Z'+gap+'4,-5','-3,2;4,-5;'+gap+'-'])
        assert.equal(decode(text,regular),null,text);
    for (const text of ['1,0.'+gap+'005','+.'+gap+'25,0','1,'+gap+'0,0','C'+gap+'1,0'])
        assert.equal(decode('-;-;'+text+';-;-',spec),null,text);
}
const pasted='-3,2;4,-5'+'\u00a0'.repeat(95)+' ';
assert.equal(Buffer.byteLength(pasted),200);
assert.deepEqual(decode(pasted,regular),[[-3,2],[4,-5]]);
assert.equal(decode(pasted+' ',regular),null);
for (let i=0;i<=16;i++) for (let j=0;j<=12;j++) {
    const pair=[(i-6)/4,(j-6)/200];
    assert.deepEqual(decode('-;-;'+pair.join(',')+';-;-',spec)[2],pair);
}
const dense={x:{label:'Elapsed time',min:-99999.999,max:-99999.959,step:.002,divisions:2},
    y:{label:'Reading',min:99999.959,max:99999.999,step:.004,divisions:4},locks:Array.from({length:12},()=>[null,null])};
const denseSpec={labels:'ABCDEFGHIJKL',graph:dense};
assert.equal(valid(denseSpec),true);
const long=Array.from({length:12},(_,i)=>[(-99999999+i)/1000,(99999959+i)/1000]);
assert.ok(encode(long).length>200);
assert.deepEqual(decode(encode(long),denseSpec),long);
assert.deepEqual(spec,original);
assert.equal(valid({labels:'Z',min:0,max:3}),true);
assert.equal(decode('.5,0',{labels:'Z',min:0,max:3}),null);
assert.equal(decode('0,0'.padEnd(201),{labels:'Z',min:0,max:3}),null);

// The lesson author and native scorer must agree on what a legal scale is.
const cases=[graph,dense,...invalid.filter(item=>JSON.stringify(item)!==JSON.stringify(graph))];
const php=execFileSync(process.env.PHP_BIN || 'php',['-r',
    'require "assessment/libs/figurepointsgraph.php";'+
    'echo json_encode(array_map(fn($g)=>figurepointsgraphmodel($g)!==null,json_decode(stream_get_contents(STDIN),true)));'],
    {cwd:new URL('..',import.meta.url),input:JSON.stringify(cases)});
const decisions=JSON.parse(php);
cases.forEach((g,i)=>{
    // PHP validates the 2–12 lock list, then checks its length against the
    // labels in the question compiler. Use a matching list for this comparison.
    const value=JSON.parse(JSON.stringify(g));
    const labels='ABCDEFGHIJKL'.slice(0,value.locks.length);
    assert.equal(valid({labels,graph:value}),decisions[i],JSON.stringify(value));
});
console.log('Graph scales, PHP parity, exact decimal ticks, fixed coordinates, raw grammar and byte limits passed.');
