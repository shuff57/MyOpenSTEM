import test from 'node:test';
import assert from 'node:assert/strict';
import {graphScan,scaledTrace} from '../javascript/stemstudio-graph-scan.js';

const model={x:{min:0,max:12,step:1},y:{min:0,max:10,step:1}};
const rising=[[0,9],[2,3],[6,5],[10,7],[12,1]];
const level=[[0,1],[2,7],[6,7],[10,7],[12,1]];

// Draw the same worksheet with and without a sample on the straight run.
// Keep the axes, grid and tick locations independent of the plotted line.
function sheet(points,{marks='dots',missing=false,ink=213,r=4,tilt=false,branch=false,gridRadius=.6}={}) {
    const width=463,height=344,gray=new Uint8Array(width*height).fill(255);
    const p=([x,y])=>[43+x*32,301-y*27];
    function line([a,b],[u,v],radius=1,color=28) {
        const dx=u-a,dy=v-b;
        for (let y=Math.floor(Math.min(b,v)-radius);y<=Math.ceil(Math.max(b,v)+radius);y++)
            for (let x=Math.floor(Math.min(a,u)-radius);x<=Math.ceil(Math.max(a,u)+radius);x++) {
                const t=Math.min(1,Math.max(0,((x-a)*dx+(y-b)*dy)/(dx*dx+dy*dy || 1)));
                const d=Math.hypot(x-a-t*dx,y-b-t*dy);
                const value=color+(255-color)*Math.min(1,Math.max(0,d-radius+.5));
                gray[y*width+x]=Math.min(gray[y*width+x],value);
            }
    }
    for (let i=1;i<=12;i++) {
        line(p([i,0]),p([i,10]),gridRadius,ink);
        line(p([i,0]),p([i,-.22]));
    }
    for (let i=1;i<=10;i++) {
        line(p([0,i]),p([12,i]),gridRadius,ink);
        if (!missing || i!==9) line(p([0,i]),p([-.2,i]));
    }
    line(p([0,0]),p([0,10]));
    if (tilt) {
        line([43,301],[222,301],.55);
        line([146,300],[328,300],.55);
        line([245,299],[427,299],.55);
    } else line(p([0,0]),p([12,0]));
    if (branch) line(p([0,8]),p([3,3]));
    for (let i=1;i<points.length;i++) line(p(points[i-1]),p(points[i]),1.35);
    for (const [i,pt] of points.entries()) {
        const a=p(pt);
        if (marks==='dots' || marks!=='none' && i!==2) line(a,a,r);
    }
    const [x,y]=p(points[2]);
    if (marks==='cross' || marks==='tick') line([x,y-6],[x,y+6]);
    if (marks==='cross') line([x-6,y],[x+6,y]);
    if (marks==='ring') {
        for (let i=0;i<32;i++) {
            const at=j=>[x+r*Math.cos(j*Math.PI/16),y+r*Math.sin(j*Math.PI/16)];
            line(at(i),at(i+1),.7);
        }
    }
    if (marks==='x') {
        line([x-5,y-5],[x+5,y+5]);
        line([x-5,y+5],[x+5,y-5]);
    }
    return {width,height,gray};
}

const coords=trace=>scaledTrace(trace,model).map(({x,y})=>[x,y]);

test('a dot covering tick 9 must not trim the scale to tick 8',()=>{
    const trace=graphScan(sheet(rising,{marks:'ends'}));
    assert.ok(trace);
    assert.ok(Math.abs(trace.frame.top-31)<=1);
    assert.deepEqual(coords(trace),rising.filter((_,i)=>i!==2));
    assert.equal(graphScan(sheet(level,{marks:'none',missing:true})),null);
    const ending=[[0,2],[2,7],[7,7],[10,4],[11,0]];
    const bottom=graphScan(sheet(ending));
    assert.ok(bottom);
    assert.ok(Math.abs(bottom.frame.right-427)<=1);
    assert.deepEqual(coords(bottom),ending);
});

test('ink covering the last tick must not rescale the plot to the preceding one',()=>{
    const points=[[0,8],[3,7],[7,3],[12,9]];
    const image=sheet(points,{marks:'none'});
    const trace=graphScan(image);
    assert.deepEqual(coords(trace),points);
    for (let y=30;y<=36;y++) for (let x=36;x<=42;x++) image.gray[y*image.width+x]=28;
    assert.equal(graphScan(image),null);
    assert.deepEqual(coords(graphScan(image,trace.frame)),points);
});

test('retain solid dots on level, rising and falling segments',()=>{
    for (const points of [level,rising,rising.map(([x,y])=>[x,10-y]),
        [[0,2],[2,8],[4,8],[6,8],[8,8],[12,4]]]) {
        const input=sheet(points);
        const before=input.gray.slice();
        const trace=graphScan(input);
        assert.ok(trace);
        assert.deepEqual(coords(trace),points);
        assert.deepEqual(input.gray,before);
    }
});

test('a dot ending inside the plot can confirm the style of an intermediate sample',()=>{
    for (const points of [
        [[0,9],[2,3],[6,5],[10,7]],
        [[0,2],[2,8],[6,8],[10,8]]
    ]) {
        assert.deepEqual(coords(graphScan(sheet(points))),points);
        for (const marks of ['ends','tick','cross','x']) {
            assert.deepEqual(coords(graphScan(sheet(points,{marks}))),points.filter((_,i)=>i!==2));
        }
    }
});

test('ticks, grid crossings and crosshairs must not create new samples',()=>{
    for (const marks of ['none','ends','tick','cross','x','ring']) {
        for (const ink of [156,215,255]) {
            const trace=graphScan(sheet(level,{marks,ink}));
            assert.ok(trace,JSON.stringify({marks,ink}));
            assert.deepEqual(coords(trace),level.filter((_,i)=>i!==2));
        }
    }
});

test('hold a partial tilted baseline instead of rescaling the visible prefix',()=>{
    const image=sheet(level,{tilt:true,marks:'none'});
    assert.equal(graphScan(image),null);
});

test('detect a second branch even when a dense gray grid hides it from the lighter pass',()=>{
    for (const branch of [false,true,'faint','interrupted']) {
        const image=sheet(level,{branch:branch===true,marks:'none'});
        for (let y=31;y<=301;y+=2) for (let x=43;x<=427;x++) {
            if (branch==='interrupted' && y===141) continue;
            const i=y*image.width+x;
            image.gray[i]=Math.min(image.gray[i],170);
        }
        if (branch==='faint') for (let x=55;x<221;x++)
            for (const y of [92,93,94]) {
                const i=y*image.width+x;
                image.gray[i]=Math.min(image.gray[i],184);
            }
        const trace=graphScan(image);
        if (branch) assert.equal(trace,null);
        else assert.deepEqual(coords(trace),level.filter((_,i)=>i!==2));
    }
});

test('hold steep photo endpoints if the frame clips the stroke or requires extrapolation',()=>{
    const frame={left:43,right:427,top:31,bottom:301};
    for (const end of [11.81,12,12.21]) {
        const points=[[0,1],[4,5],[10,1],[end,9]];
        const aligned=sheet(points,{marks:'none'});
        aligned.matrix=[1,.03,-.02,1,0,0];
        const trace=graphScan(aligned,frame);
        if (end===12) assert.deepEqual(coords(trace),points);
        else assert.equal(trace,null);
    }
});

test('distinguish darker filled dots from thick grid crossings',()=>{
    const scan=(points,marks)=>graphScan(sheet(points,{marks,ink:145,gridRadius:1}));
    for (const points of [level,rising]) for (const marks of ['dots','ends','tick','cross','x']) {
        const trace=scan(points,marks);
        assert.deepEqual(coords(trace),marks==='dots'?points:points.filter((_,i)=>i!==2));
    }
    // An open ring is not a sample. On the rising line both edges of
    // the ring map to the same X and must block the automatic proposal.
    assert.deepEqual(coords(scan(level,'ring')),level.filter((_,i)=>i!==2));
    assert.throws(()=>coords(scan(rising,'ring')),/share one X tick/);
});
