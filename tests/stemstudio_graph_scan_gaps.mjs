import test from 'node:test';
import assert from 'node:assert/strict';
import {graphScan,scaledTrace} from '../javascript/stemstudio-graph-scan.js';

const axes={x:{min:0,max:11,step:1},y:{min:0,max:10,step:1}};
const data=[[0,5],[3,9],[7,3],[11,5]];
const frame={left:47,right:487,top:36,bottom:326};

// An independent worksheet grid. Remove only the plotted stroke in a gap,
// preserving the grid, axes and any separate annotations.
function sheet(points,{gap,second,shade=40,guides=false,grid=209}={}) {
    const width=523,height=359;
    const gray=new Uint8Array(width*height).fill(255);
    function line([x,y],[u,v],color,thick=false,interrupted=false) {
        const n=Math.ceil(Math.max(Math.abs(x-u),Math.abs(y-v)));
        for (let i=0;i<=n;i++) {
            const a=Math.round(x+(u-x)*i/n),b=Math.round(y+(v-y)*i/n);
            if (interrupted && gap && a>=gap[0] && a<gap[1]) continue;
            const r=thick?1:0;
            for (let j=b-r;j<=b+r;j++) for (let k=a-r;k<=a+r;k++) {
                const index=j*width+k;
                gray[index]=Math.min(gray[index],color);
            }
        }
    }
    const p=([x,y])=>[47+x*40,326-y*29];
    for (let i=0;i<=11;i++) line(p([i,0]),p([i,10]),i?grid:24);
    for (let i=0;i<=10;i++) line(p([0,i]),p([11,i]),i?grid:24);
    for (let i=1;i<points.length;i++) line(p(points[i-1]),p(points[i]),53,true,true);
    if (second) line(p(second[0]),p(second[1]),shade,true);
    if (guides) {
        const [x,y]=p(points[1]);
        for (let q=47;q<x-7;q+=11) line([q,y],[q+6,y],90);
        for (let q=y+8;q<319;q+=11) line([x,q],[x,q+5],90);
        line([x-11,y-12],[x-6,y-23],34,true);
        line([x-6,y-23],[x+1,y-12],34,true);
    }
    return {width,height,gray};
}

test('a break hiding the start or end of a slope must not invent an endpoint',()=>{
    for (const gap of [[119,137],[397,415]]) {
        const image=sheet(data,{gap});
        assert.equal(graphScan(image),null);
        assert.equal(graphScan(image,frame),null);
    }
});

test('a visibly off-grid bend needs subdivisions before snapping to a coarse tick',()=>{
    const points=[[0,2],[6,5.25],[11,8]];
    const trace={frame,points:points.map(([x,y])=>({x:47+40*x,y:326-29*y}))};
    assert.throws(()=>scaledTrace(trace,axes),/between tick/);
    const refined={...axes,y:{...axes.y,divisions:4}};
    assert.deepEqual(scaledTrace(trace,refined).map(p=>[p.x,p.y]),points);
    const offX={frame,points:trace.points.map((p,i)=>i===1?{x:p.x-4,y:326-29*5}:p)};
    assert.throws(()=>scaledTrace(offX,axes),/between tick/);
});

// A resampled gray grid has alternating dark and pale bands. At a single
// contrast threshold just two of its horizontal rules may be visible.
function fadedGrid({second,gap,edge=true}={}) {
    const image=sheet(data,{gap,second,shade:190,grid:255});
    const {width,gray}=image;
    function rule(x,y,level) {
        const i=y*width+x;
        gray[i]=Math.min(gray[i],level);
    }
    for (let i=1;i<(edge?12:11);i++) for (let y=36;y<326;y++) {
        rule(47+40*i,y,i%4===0?184:217);
        rule(48+40*i,y,i%4===0?218:236);
    }
    for (let i=1;i<(edge?11:10);i++) for (let x=47;x<487;x++) {
        rule(x,326-29*i,i%4===0?184:217);
        rule(x,327-29*i,i%4===0?218:236);
    }
    return image;
}

test('distinguish resampled graph paper from a second series without erasing the ink',()=>{
    // Without the outer rules an automatic frame may stop at the
    // previous grid line even though the plotted stroke continues.
    assert.equal(graphScan(fadedGrid({edge:false})),null);
    for (const bounds of [null,frame]) {
        const image=fadedGrid(),pixels=image.gray.slice();
        const result=graphScan(image,bounds);
        assert.ok(result);
        assert.deepEqual(scaledTrace(result,axes).map(p=>[p.x,p.y]),data);
        assert.deepEqual(image.gray,pixels);
        for (const second of [[[0,5.5],[11,5.5]],[[1,9],[10,4]],[[0,6],[11,6]],[[0,4],[11,4]]]) {
            assert.equal(graphScan(fadedGrid({second}),bounds),null);
        }
        for (const shade of [40,190]) {
            const thin=fadedGrid();
            for (let x=47;x<=487;x++) thin.gray[(326-6*29)*thin.width+x]=shade;
            assert.equal(graphScan(thin,bounds),null);
        }
        assert.equal(graphScan(fadedGrid({gap:[105,120]}),bounds),null);
    }
});

test('decline separate branches and a short or faint second series',()=>{
    for (const image of [
        sheet([[4,2],[11,9]],{second:[[0,3],[3.8,8]]}),
        sheet(data,{second:[[0,9],[3,2]]}),
        sheet(data,{second:[[0,10],[11,1]],shade:163})
    ]) assert.equal(graphScan(image),null);
});

test('do not omit a visible interval of rest beyond a break',()=>{
    for (const [points,gaps] of [
        [[[0,1],[7,8],[11,8]],[[321,334],[401,414]]],
        [[[0,8],[4,8],[11,1]],[[201,214],[81,94]]]
    ]) {
        for (const bounds of [null,frame]) {
            const intact=graphScan(sheet(points),bounds);
            assert.deepEqual(scaledTrace(intact,axes).map(p=>[p.x,p.y]),points);
            for (const gap of gaps) assert.equal(graphScan(sheet(points,{gap}),bounds),null,JSON.stringify(gap));
        }
    }
});

test('a dashed guide cannot extend an interior plateau back to the origin',()=>{
    const points=[[1,8],[4,8],[8,5],[11,4]];
    for (const bounds of [null,frame]) {
        const trace=graphScan(sheet(points,{guides:true}),bounds);
        if (trace) assert.deepEqual(scaledTrace(trace,axes).map(p=>[p.x,p.y]),points);
        const solid=graphScan(sheet(points),bounds);
        assert.deepEqual(scaledTrace(solid,axes).map(p=>[p.x,p.y]),points);
    }
});

test('decline a second flat series or faint crossing even if the first line is complete',()=>{
    for (const second of [[[0,5],[11,5]],[[3,9],[7,9]],[[0,10],[11,1]]]) {
        for (const shade of [40,156,190]) for (const bounds of [null,frame]) {
            const image=sheet([[0,1],[7,8],[11,8]],{second,shade});
            assert.equal(graphScan(image,bounds),null,JSON.stringify({second,shade}));
        }
    }
});

test('distinguish a thin constant series from a dashed guide beside a long plateau',()=>{
    const points=[[1,1],[3,6],[11,6]];
    const image=sheet(points,{guides:true});
    const original=graphScan(image,frame);
    assert.deepEqual(scaledTrace(original,axes).map(p=>[p.x,p.y]),points);
    const y=frame.bottom-4*29;
    for (let x=frame.left;x<=frame.right;x++) image.gray[y*image.width+x]=40;
    assert.equal(graphScan(image,frame),null);
});

test('keep a single line on a regularly ruled dark or pale grid',()=>{
    for (const grid of [135,165,193,211]) {
        const trace=graphScan(sheet(data,{grid}));
        assert.deepEqual(scaledTrace(trace,axes).map(p=>[p.x,p.y]),data);
    }
});

test('keep legitimate interior endpoints, reference dashes, labels and small grid gaps',()=>{
    for (const points of [data,[[1,2],[5,8],[8,7],[10,2]]]) {
        const image=sheet(points,{gap:[220,224],guides:true});
        const before=image.gray.slice();
        for (const bounds of [null,frame]) {
            const trace=graphScan(image,bounds);
            assert.ok(trace);
            assert.deepEqual(scaledTrace(trace,axes).map(p=>[p.x,p.y]),points);
        }
        assert.deepEqual(image.gray,before);
    }
});
