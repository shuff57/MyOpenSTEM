import test from 'node:test';
import assert from 'node:assert/strict';
import {graphScan,scaledTrace} from '../javascript/stemstudio-graph-scan.js';

const axes={x:{min:0,max:13,step:1},y:{min:0,max:12,step:1}};
const frame={left:38,right:285,top:24,bottom:468};

// One horizontal tick spans 19 px. A single terminal interval can
// therefore rise or fall 333 px while adding very little width.
function worksheet(points) {
    const {left,top,right,bottom}=frame;
    const width=right+19,height=bottom+26;
    const gray=new Uint8Array(width*height).fill(252);
    for (let y=top;y<=bottom;y++) for (let x=left;x<=right;x++) {
        if ((x-left)%19===0 || (bottom-y)%37===0) gray[y*width+x]=209;
        if (x===left || y===bottom) gray[y*width+x]=20;
    }
    // Measure the pen width normal to the line, including nearly vertical runs.
    const plotted=points.map(([x,y])=>[left+x*19,bottom-y*37]);
    for (let i=1;i<plotted.length;i++) {
        const [a,b]=plotted[i-1],[c,d]=plotted[i];
        const u=c-a,v=d-b;
        for (let y=Math.min(b,d);y<=Math.max(b,d);y++) for (let x=a;x<=c;x++) {
            const t=Math.max(0,Math.min(1,((x-a)*u+(y-b)*v)/(u*u+v*v)));
            if (Math.hypot(x-a-t*u,y-b-t*v)<=.72) gray[y*width+x]=13;
        }
    }
    return {width,height,gray};
}

for (const first of [false,true]) {
    test('never drop the steep '+(first?'first':'last')+' interval of a thin line',()=>{
        const orient=pts=>first?pts.map(([x,y])=>[13-x,y]).reverse():pts;
        const shorter=[[0,3],[3,6],[7,3],[12,11]];
        const plain=orient(shorter);
        const complete=orient([...shorter,[13,2]]);
        const coordinates=trace=>scaledTrace(trace,axes).map(({x,y})=>[x,y]);
        // An ordinary line stopping one tick short of the edge remains valid.
        const baseline=graphScan(worksheet(plain),frame);
        assert.ok(baseline);
        assert.deepEqual(coordinates(baseline),plain);
        // Ask for manual tracing if the complete stroke cannot be recovered.
        const proposal=graphScan(worksheet(complete),frame);
        if (proposal) assert.deepEqual(coordinates(proposal),complete);
    });
}
