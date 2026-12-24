// node tests/stemstudio_vector_drawing.mjs
// Pixel rendering and hit tests in real browsers live in stemstudio_vector_canvas.py.
import assert from 'node:assert/strict';
import {validateDrawing,drawVector,compareVector} from '../javascript/stemstudio-vector-drawing.js';

const line={d:[['M',1,2],['L',3.5,7],['C',5,6,10,12,18,21],['Z']],
    fill:null,stroke:'#A0B1C2',lineWidth:0.5,cap:'square',join:'bevel',rule:'evenodd',
    clip:[-1,0,45,36],dx:-0.25,dy:1};
const label={text:'H₂O · 25°C',x:22,y:18,width:31.5,height:12,color:'#003399'};
const source={version:1,width:48,height:40,paths:[line],labels:[label]};
const clean=validateDrawing(source);
assert.deepEqual(clean,{...source,paths:[{...line,stroke:'#a0b1c2'}]});
assert.deepEqual(validateDrawing(JSON.parse(JSON.stringify(clean))),clean);
clean.paths[0].d[1][1]=17;
clean.paths[0].clip[1]=20;
clean.labels[0].text='A';
assert.equal(line.d[1][1],3.5);
assert.equal(line.clip[1],0);
assert.equal(label.text,'H₂O · 25°C');
const path=patch=>({...source,paths:[{...line,...patch}]});
const word=patch=>({...source,labels:[{...label,...patch}]});
for (const cap of ['butt','round','square']) for (const join of ['round','bevel','miter'])
    validateDrawing(path({cap,join,fill:'#ffbb11',rule:'nonzero'}));
validateDrawing(path({stroke:null,fill:'#123456',lineWidth:0,dx:-2000,dy:2000}));
for (const miterLimit of [1,4,4.125,10,100]) {
    const corner=path({stroke:'#a0b1c2',join:'miter',miterLimit});
    assert.deepEqual(validateDrawing(JSON.parse(JSON.stringify(corner))),corner);
}
for (const miterLimit of [0,-1,.99,100.1,NaN,Infinity,null,'4',undefined,false,[1],{}])
    assert.throws(()=>validateDrawing(path({join:'miter',miterLimit})),/corner/);
assert.throws(()=>validateDrawing(path({join:'round',miterLimit:4})),/corner/);
assert.throws(()=>validateDrawing(path({join:'miter',stroke:null,fill:'#abcdef',miterLimit:4})),/corner/);
const outlined=validateDrawing(word({whiteOutline:true}));
assert.equal(outlined.labels[0].whiteOutline,true);
assert.deepEqual(validateDrawing(JSON.parse(JSON.stringify(outlined))),outlined);
for (const value of [false,1,'true',null,{},[],undefined])
    assert.throws(()=>validateDrawing(word({whiteOutline:value})),/outline/);
assert.throws(()=>validateDrawing(path({whiteOutline:true})));
const fragment=validateDrawing(path({moveClip:true}));
assert.equal(fragment.paths[0].moveClip,true);
assert.deepEqual(validateDrawing(JSON.parse(JSON.stringify(fragment))),fragment);
delete fragment.paths[0].clip;
assert.throws(()=>validateDrawing(fragment),/clipping rectangle/);
for (const moveClip of [false,null,0,1,'true',{},[]]) assert.throws(()=>validateDrawing(path({moveClip})));
const gray={plotShade:true,fill:'#000000',stroke:null,lineWidth:0,fillOpacity:.039,clip:[5,4,70,64],
    cap:'butt',join:'miter',rule:'nonzero',d:[['M',5,4],['L',75,4],['L',75,68],['L',5,68],['Z']]};
const scene=opts=>({...source,width:100,height:80,paths:[line,{...gray,...opts}]});
assert.deepEqual(validateDrawing(scene()).paths[1],gray);
for (const patch of [{fillOpacity:.029},{fillOpacity:.121},{fillOpacity:null},{stroke:'#000000',lineWidth:.1},
    {fill:'#ffffff'},{moveClip:true},{dx:2},{d:gray.d.slice(0,4)},{d:[['M',5,5],...gray.d.slice(1)]},
    {plotShade:1},{plotShade:false},{clip:[1,2,20,25]}]) assert.throws(()=>validateDrawing(scene(patch)));
assert.throws(()=>validateDrawing({...scene(),paths:[gray]}));
validateDrawing(word({text:'𝑥'.repeat(32),x:0,y:40}));
for (const rotation of [90,-90]) {
    const upright=validateDrawing(word({rotation}));
    assert.deepEqual(upright.labels[0],{...label,rotation});
    assert.deepEqual(validateDrawing(JSON.parse(JSON.stringify(upright))),upright);
}
for (const rotation of [false,'90',null,NaN,0,45,90.01,180,270])
    assert.throws(()=>validateDrawing(word({rotation})),/vertical reading direction/);
validateDrawing(word({text:'∠A · 45° · e\u0301'}));
validateDrawing({...source,width:8,height:8,labels:[],paths:[]});
validateDrawing({...source,width:2000,height:2000,labels:Array(64).fill(label),paths:Array(400).fill(line)});
const span=n=>({...line,d:[['M',0,0],...Array(n-1).fill(['L',1,2])]});
const many=n=>({...source,paths:[span(2200),span(n)]});
assert.equal(validateDrawing(many(800)).paths[0].d.length,2200);

const bad=[null,{},'raw markup',[],{...source,version:2},{...source,width:'48'},{...source,width:7},
    {...source,height:2001},{...source,height:12.5},{...source,labels:null},{...source,paths:new Array(2)},
    {...source,paths:Array(401).fill(line)},{...source,labels:Array(65).fill(label)},many(801),
    {...source,svg:'<svg/>'},{...source,source:'/etc/example'},Object.create(source),
    {...source,...JSON.parse('{"__proto__":{"unsafe":1}}')},
    path({d:'M0 0H1'}),path({d:[]}),path({d:[['M',0,0],['Z']]}),path({d:[['L',0,0],['L',1,1]]}),
    path({fill:null,stroke:null}),path({fill:'rgb(1,2,3)'}),path({stroke:'#f01'}),path({stroke:'url(#paint)'}),
    path({lineWidth:0}),path({lineWidth:'1'}),path({lineWidth:257}),path({cap:'invalid'}),path({rule:'html'}),
    path({join:'arcs'}),path({clip:[1,2,3]}),path({clip:[1,2,-3,4]}),path({clip:[1,2,3,0]}),
    path({dx:2001}),path({dy:null}),path({transform:'translate(0,1)'}),path({fill:'#000000',opacity:0}),
    word({font:'sans-serif'}),word({url:'https://invalid.example'}),word({color:'red'}),word({x:-1}),
    word({y:41}),word({width:'16'}),word({height:4001}),word({height:0}),word({width:-2})];
for (const op of [['H',1],['A',1,2],['C',1,2,3,4],['L','1',1],['L',0,8193],['Z',1],['M',0],['m',0,1],null])
    bad.push(path({d:[['M',0,0],['L',1,1],op]}));
for (const n of [NaN,Infinity,-Infinity,true,null,'1']) {
    bad.push(word({x:n}),path({dy:n}),path({lineWidth:n}),path({clip:[n,1,2,3]}),path({d:[['M',0,0],['L',1,n]]}));
}
for (const text of [false,{},'','\t','a\nb','a\0b','\u202Eabc','\udc00','𝑥'.repeat(33),'%PDF-1.4',
    '\u2800','\u3164','\u034f','\ufe0f',' \u0301 ',
    '<script>','<svg/onload=x>','style=x','url(#red)','&#60;','data:text/html,...','javascript:x',
    'https://example.test','mailto:example@test','www.example.test']) bad.push(word({text}));
for (const paint of ['fill','stroke']) {
    const key=paint+'Opacity';
    const both={fill:'#abcdef',stroke:'#002244'};
    for (const value of [.2,.251,.2512398,.5,.753,.753192673,1]) {
        const picture=path({...both,[key]:value});
        assert.deepEqual(validateDrawing(JSON.parse(JSON.stringify(picture))),picture);
    }
    for (const value of [NaN,Infinity,-Infinity,true,false,'0.753',null,undefined,{},[.75],-1,0,.199999,1.000001])
        assert.throws(()=>validateDrawing(path({...both,[key]:value})),/opacity/);
    assert.throws(()=>validateDrawing(path({...both,[paint]:null,[key]:.75})),/opacity/);
    const second=path({...both,[key]:.5});
    Object.defineProperty(second.paths[0],key,{get:()=>{ throw Error('Must not read accessor'); }});
    assert.throws(()=>validateDrawing(second),/unsupported/);
    bad.push(word({[key]:.7}),{...source,[key]:.7});
}
bad.push(path({strokeOpacity:.8,opacity:.8}),path({strokeOpacity:.7,blend:'normal'}),
    path({'stroke-opacity':.7}),path({groupOpacity:.7}));
const shaded=path({fill:'#cc6633',stroke:'#001177',fillOpacity:.251,strokeOpacity:.753,dash:[9,7],dashOffset:2});
const moved=validateDrawing(structuredClone(shaded));
moved.paths[0].dx=4;
assert.deepEqual(validateDrawing(moved),path({...shaded.paths[0],dx:4}));
assert.deepEqual(validateDrawing({...source,paths:[{...line,stroke:'#a0b1c2'}]}).paths[0],{...line,stroke:'#a0b1c2'});
const dots=path({cap:'round',dash:[0,6],dashOffset:0});
const dashed=path({dash:[1,3,7],dashOffset:-2});
const restored=validateDrawing(JSON.parse(JSON.stringify(dashed)));
assert.deepEqual(restored.paths[0].dash,[1,3,7]);
assert.equal(restored.paths[0].dashOffset,-2);
validateDrawing(dots).paths[0].dash[1]=3;
assert.equal(dots.paths[0].dash[1],6);
for (const dash of [null,[],0,'2 3',[0],[0,0],[0,6],[4,0],[1,'2'],[NaN],[.49],[-2],[8193],new Array(2),Array(17).fill(1)])
    bad.push(path({dash,dashOffset:0}));
for (const dashOffset of [null,undefined,'0',Infinity,-8193]) bad.push(path({dash:[2],dashOffset}));
bad.push(path({dashOffset:1}),path({dash:[2]}),path({dash:[2],dashOffset:0,stroke:null,fill:'#012345'}),
    path({dash:[.5],dashOffset:0,d:[['M',0,0],...Array(50).fill([['L',1800,0],['L',0,0]]).flat()]}));
let reads=0;
const accessor={...line};
Object.defineProperty(accessor,'stroke',{get(){reads++; return '#000000';}});
bad.push({...source,paths:[accessor]});
const extra=[['M',0,0],['L',2,1]];
extra.html='untrusted';
bad.push(path({d:extra}));
for (const value of bad) assert.throws(()=>validateDrawing(value),err=>err instanceof Error && err.message.length>12);
assert.equal(reads,0);
const previous={width:20,height:40};
assert.throws(()=>drawVector(previous,word({text:'<script>'})));
assert.deepEqual(previous,{width:20,height:40},'A rejected edit should leave the previous canvas alone');

// The compact form must encode the same closed cubic at every center.
// Coordinates and per-point colors remain independent after undo or copying.
{
    const X=[-4,-4,-2.2,0,2.2,4,4,4,2.2,0,-2.2,-4];
    const Y=[0,-2.2,-4,-4,-4,-2.2,0,2.2,4,4,4,2.2];
    const d=[['M',-4,0],['C',-4,-2.2,-2.2,-4,0,-4],['C',2.2,-4,4,-2.2,4,0],
        ['C',4,2.2,2.2,4,0,4],['C',-2.2,4,-4,2.2,-4,0],['Z'],['M',-4,0]];
    const marks=[[12.115,16.11,0,0],[12.115,16.11,1,0,'#AA2233','#555EEE']];
    const marker={d,fill:'#245377',stroke:'#101011',lineWidth:1,cap:'round',join:'round',rule:'nonzero',
        markX:[X,X.map(n=>n===2.2?2.22:n)],markY:[Y],marks,clip:[5,5,36,30]};
    const scene=patch=>({...source,paths:[{...marker,...patch}],labels:[]});
    const clean=validateDrawing(scene());
    assert.deepEqual(clean.paths[0].marks[1],[12.115,16.11,1,0,'#aa2233','#555eee']);
    assert.deepEqual(validateDrawing(JSON.parse(JSON.stringify(clean))),clean);
    clean.paths[0].marks[1][1]=11;
    clean.paths[0].markX[1][4]=9;
    clean.paths[0].markY[0][5]=0;
    assert.deepEqual(marks[1],[12.115,16.11,1,0,'#AA2233','#555EEE']);
    assert.equal(marker.markX[1][4],2.22);
    assert.equal(Y[5],-2.2);
    for (const length of [5,6,7]) validateDrawing(scene({d:d.slice(0,length)}));
    validateDrawing(scene({marks:[[5,35,63,0],[41,5,1,0,'#ABCDEF',null]],fill:null,markX:Array(64).fill(X)}));
    const half={...marker,marks:Array(1800).fill(marks[0])};
    validateDrawing({...source,paths:[half,half]});
    assert.throws(()=>validateDrawing({...source,paths:[half,half,marker]}));
    const invalid=[
        {marks:null},{marks:[]},{marks:Array(3601).fill(marks[0])},{markX:null},{markY:[]},
        {markX:[X.slice(1)]},{markY:[X]},{markX:Array(65).fill(X)},{markX:[X,X.map(n=>n*1.02)]},
        {markX:[X,X.map(n=>n*1.01)]},{markX:[X,X.map(n=>n===0 ? .04 : n)]},{markY:[Y,Array(12).fill(0)]},
        {markX:[X,X.map(n=>n===2.2?Infinity:n)]},{markX:[X,X.map((n,i)=>i===1?-3.99:n)]},
        {d:d.slice(0,4)},{d:[...d.slice(0,6),['M',0,-4]]},{d:[...d.slice(0,4),['C',-2.2,4,-4,2.2,-4,.01]]},
        {stroke:null},{lineWidth:.49},{lineWidth:4.01},{join:'miter'},{cap:'square'},{dash:[1,1]},
        {dx:0},{dy:1},{moveClip:true},{clip:[16,5,25,28]},{fill:null},
        ...[[1,16,0,0],[42,6,0,0],[15,36,0,0],[NaN,12,0,0],[12,15,0],
            [10,11,.1,0],[10,11,2,0],[10,11,0,-1],[10,11,0,1],[10,11,'1',0],[10,11,0,0,null],
            [10,11,0,0,'#000000',null],[10,11,0,0,null,'#000000'],[10,11,0,0,'red','#000000'],
            [10,11,0,0,'#001122','#112233',3]].map(row=>({marks:[row]}))
    ];
    for (const [index,patch] of invalid.entries())
        assert.throws(()=>validateDrawing(scene(patch)),'Bad point description '+index);
    for (const key of ['marks','markX','markY']) {
        const missing=scene();
        delete missing.paths[0][key];
        assert.throws(()=>validateDrawing(missing));
    }
    for (const location of ['marks','markX','markY']) {
        const copy=structuredClone(scene());
        const row=copy.paths[0][location][0];
        Object.defineProperty(row,'0',{get(){reads++;return 0;}});
        assert.throws(()=>validateDrawing(copy));
        assert.equal(reads,0);
    }
}

// Synthetic RGBA values test independent missing/added marks and all four
// edges. Unpainted, fully transparent pixels are not visible ink.
const empty={recall:0,precision:0},full={recall:1,precision:1};
function raster(points) {
    const data=new Uint8ClampedArray(16*16*4);
    for (const [x,y,color=[0,0,0,255]] of points) data.set(color,4*(16*y+x));
    return {width:16,height:16,getContext:()=>({getImageData:()=>({data})})};
}
const both=raster([[0,0],[15,15]]);
const one=raster([[0,0]]);
assert.deepEqual(compareVector(both,both),full);
assert.deepEqual(compareVector(both,raster([[2,2],[13,13]])),full);
assert.deepEqual(compareVector(both,one),{recall:0.5,precision:1});
assert.deepEqual(compareVector(one,both),{recall:1,precision:0.5});
for (const point of [[3,0],[0,15],[15,0],[15,1],[0,0,[255,255,255,255]],[0,0,[0,0,0,12]]])
    assert.deepEqual(compareVector(one,raster([point])),empty);
assert.deepEqual(compareVector(one,raster([[0,0,[255,255,0,255]]])),full);
assert.deepEqual(compareVector(raster([]),raster([])),empty);
assert.deepEqual(compareVector(raster([]),both),empty);
assert.deepEqual(compareVector(one,{...one,height:17}),empty);
assert.deepEqual(compareVector(one,{...one,getContext:()=>null}),empty);
const tooLarge={width:2001,height:2000,getContext(){reads++;}};
assert.deepEqual(compareVector(tooLarge,tooLarge),empty);
assert.equal(reads,0);
console.log('Vector data, budgets, detached edits, '+bad.length+' invalid inputs and two-way ink coverage passed.');
