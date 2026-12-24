import test from 'node:test';
import assert from 'node:assert/strict';
import {scanLine} from '../javascript/stemstudio-line-scan.js';
import {canTraceLines,lineParameters} from '../javascript/stemstudio-line-trace.js';

// Synthesize anti-aliased, independently parameterized pencil strokes.
function shape(width,height,paths,tone=246,ink=24) {
    const gray=new Uint8Array(width*height).fill(tone);
    for (const [x0,y0,x1,y1,weight=3] of paths) {
        const a=x1-x0,b=y1-y0;
        const min=(i,j)=>Math.max(0,Math.floor(Math.min(i,j)-weight));
        const max=(i,j,edge)=>Math.min(edge,Math.ceil(Math.max(i,j)+weight));
        for(let y=min(y0,y1);y<max(y0,y1,height);y++)for(let x=min(x0,x1);x<max(x0,x1,width);x++) {
            const t=Math.max(0,Math.min(1,((x-x0)*a+(y-y0)*b)/(a*a+b*b)));
            const d=Math.hypot(x-x0-a*t,y-y0-b*t);
            gray[y*width+x]=Math.min(gray[y*width+x],ink+(tone-ink)*Math.max(0,d-weight/2+.5));
        }
    }
    return {width,height,gray};
}
const separation=(a,b)=>Math.hypot(a[0]-b[0],a[1]-b[1]);
function verify(image,where,stroke) {
    const before=image.gray.slice();
    const line=scanLine(image,where);
    assert.deepEqual(image.gray,before);
    assert.ok(line,JSON.stringify({where,stroke}));
    const distance=Math.min(...[['start','end'],['end','start']].map(([a,b])=>
        Math.max(separation(stroke,line[a]),separation(stroke.slice(2),line[b]))));
    assert.ok(distance<=Math.max(4,.008*Math.max(image.width,image.height)),JSON.stringify({stroke,line}));
    assert.deepEqual(Object.keys(line).sort(),['end','start','width']);
}

test('Pick either stroke at a crossing. Reject the vertex, the endpoint and two competing parallel strokes.',()=>{
    for (const w of [184,380,890]) for (const weight of [1.4,3,5]) for (let degree=0;degree<180;degree+=15) {
        const h=Math.round(.77*w), theta=degree*Math.PI/180, x=w/2,y=h/2;
        const dx=Math.cos(theta)*.38*h,dy=Math.sin(theta)*.38*h;
        const a=[x-dx,y-dy,x+dx,y+dy,weight];
        const b=[x-dy,y+dx,x+dy,y-dx,weight];
        const image=shape(w,h,[a,b],218,62);
        verify(image,[x+dx*.6,y+dy*.6],a);
        verify(image,[x-dy*.6,y+dx*.6],b);
        assert.equal(scanLine(image,[x,y]),undefined);
        assert.equal(scanLine(image,[a[0],a[1]]),undefined);
        const pair=[-1,1].map(sign=>{
            const u=Math.cos(theta)*4*sign,v=Math.sin(theta)*4*sign;
            return [x-dx-v,y-dy+u,x+dx-v,y+dy+u,weight];
        });
        assert.equal(scanLine(shape(w,h,pair),[x,y]),undefined);
    }
});
test('Labels near the ends of two disjoint lines and faint background noise do not become new lines',()=>{
    const a=[64,53,332,81,2],b=[43,140,321,180,3];
    const image=shape(395,219,[a,b,[37,39,43,27,2],[43,27,49,39,2],[39,35,47,35,2],[27,136,27,151,2]]);
    for (let j=2;j<image.gray.length;j+=1801) image.gray[j]=118;
    verify(image,[115,60],a);
    verify(image,[160,155],b);
    assert.equal(scanLine(image,[41,34]),undefined);
    assert.equal(scanLine(image,[110,108]),undefined);
});
test('Incomplete, thick, bent, blank and ambiguous selections receive no proposal',()=>{
    for (const [name,paths,point] of [
        ['blank',[],[31,45]],
        ['short dash',[[125,111,155,111,2]],[137,111]],
        ['erasure',[[41,81,168,81,3],[188,81,336,81,3]],[83,81]],
        ['clipped',[[83,40,379,40,3]],[212,39]],
        ['dashed',Array.from({length:12},(_,i)=>[16+28*i,101,39+28*i,101,2]),[53,101]],
        ['converging',[[27,104,342,116,3],[29,115,344,105,3]],[183,109]],
        ['shallow bend',[[30,166,169,161,3],[170,161,344,174,3]],[105,163]],
        ['marker',[[31,100,329,100,15]],[151,100]],
        ['chart',Array.from({length:12},(_,i)=>[20+26*i,40,20+26*i,200,2]).concat([[20,121,308,121,3]]),[105,121]],
        ['adjacent',[[50,63,338,63,3],[50,68,336,68,3]],[98,63]]
    ]) assert.equal(scanLine(shape(380,240,paths),point),undefined,name);
    for (const image of [null,{width:120,height:240,gray:new Uint8Array(8)},
        shape(120,120,[[5,35,104,35]],131,34),shape(120,120,[[5,35,104,35]],228,179),
        {width:961,height:200,gray:new Uint8Array(961*200)}])
        assert.equal(scanLine(image,[55,35]),undefined);
    const image=shape(120,120,[[5,35,104,35]]);
    for (const p of [[],null,[8.1,Infinity],[50,NaN],[36],[-1,35],[121,35],['55',35],[55,35,44]])
        assert.equal(scanLine(image,p),undefined);
});

const size={width:360,height:240};
const base={start:[47,188],end:[300,32],width:3,style:'solid',arrows:'none',label:''};
const cross={...base,start:[47,32],end:[300,188]};
test('Only explicit marks are used, without a guessed intersection or private metadata',()=>{
    const bare=lineParameters(size,[{...base,key:'Hidden answer',angle:90},cross]);
    const diagram=JSON.parse(bare.diagram);
    assert.deepEqual(Object.keys(bare).sort(),['diagram','font','height','width']);
    assert.deepEqual(Object.keys(diagram).sort(),['nodes','segments']);
    assert.deepEqual(diagram.nodes,{A1:base.start,B1:base.end,A2:cross.start,B2:cross.end});
    assert.deepEqual(diagram.segments[0],{from:'A1',to:'B1',width:3,style:'solid',arrows:'none'});
    const input=[{...base,label:'r',nameA:'P',nameB:'Q',arrows:'end',style:'dashed'},cross];
    const snapshot=structuredClone(input);
    const annotated=JSON.parse(lineParameters(size,input).diagram);
    assert.deepEqual(annotated.labels.map(p=>[p.node,p.text]),[['A1','P'],['B1','Q']]);
    assert.equal(annotated.segments[0].label,'r');
    assert.equal(annotated.segments[0].arrows,'end');
    assert.equal(annotated.segments[0].style,'dashed');
    assert.deepEqual(input,snapshot);
    for (const extra of [{label:'<b>'},{label:'a'.repeat(33)},{nameB:"B\nC"},{nameA:'Z'.repeat(9)},
        {start:[0,-3]},{start:[Infinity,22]},{start:[36,88,12]},{start:base.end},{width:0},{width:21},
        {style:'constructor'},{style:['solid']},{arrows:['end']},{arrows:'<script>'}]) assert.throws(()=>lineParameters(size,[{...base,...extra}]));
    for (const lines of [[],[base,base],[base,{...base,start:base.end,end:base.start}],Array(13).fill(base)])
        assert.throws(()=>lineParameters(size,lines));
});
test('Raw imports only. Annotations, existing redrafts, pinned fields and sketches stay protected.',()=>{
    const diagram={id:'studio-'+'3'.repeat(64),alt:'Printed image'};
    const item={worksheetImport:true,diagram};
    assert.equal(canTraceLines(item),true);
    assert.equal(canTraceLines({...item,responseLayout:{fields:[{kind:'number',box:[]}]}}),true);
    for (const extra of [{worksheetImport:false},{pin:{x:10,y:20}},{diagram:{id:'stock'}},
        {parts:{}},{parts:[null]},{responseLayout:{fields:{}}},{sketch:{mode:'line'}},{parts:[{pin:{x:15,y:15}}]},{responseLayout:{fields:[{box:[4,4,90,90]}]}},
        ...['markup','bookRecipe','originalCrop','source','labels','pdfDrawing','pdfObjects'].map(k=>({diagram:{...diagram,[k]:{}}}))])
        assert.equal(canTraceLines({...item,...extra}),false);
});
