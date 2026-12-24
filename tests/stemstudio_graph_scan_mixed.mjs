import test from 'node:test';
import assert from 'node:assert/strict';
import {graphScan,scaledTrace} from '../javascript/stemstudio-graph-scan.js';

const frame={left:82,right:682,top:32,bottom:392};
const axes={x:{min:0,max:10,step:1},y:{min:0,max:40,step:10}};
const route=[[0,10],[3,30],[6,20],[10,30]];

// Simulate two runners on a worksheet. The renderer and trace routines are
// deliberately not used to draw the input. The second ink can be a light
// printed color or a dashed stroke interrupted before every major tick.
function chart({first=route,second=[],shade=83,dash=false,dots=[],grid=false,guides=false}={}) {
    const width=746,height=482;
    const gray=new Uint8Array(width*height).fill(255);
    const at=([x,y])=>[82+x*60,392-y*9];
    function stroke(points,tone,radius,interrupted=false) {
        for (let i=1;i<points.length;i++) {
            const [x,y]=at(points[i-1]),[u,v]=at(points[i]);
            const n=Math.ceil(Math.hypot(u-x,v-y));
            for (let j=0;j<=n;j++) {
                if (interrupted && j%15>=8) continue;
                const a=Math.round(x+(u-x)*j/n),b=Math.round(y+(v-y)*j/n);
                for (let dy=-radius;dy<=radius;dy++) for (let dx=-radius;dx<=radius;dx++) {
                    const k=(b+dy)*width+a+dx;
                    gray[k]=Math.min(tone,gray[k]);
                }
            }
        }
    }
    if (grid) {
        for (let i=1;i<=10;i++) stroke([[i,0],[i,40]],211,0);
        for (let i=10;i<=40;i+=10) stroke([[0,i],[10,i]],211,0);
    }
    stroke([[0,40],[0,0],[10,0]],18,1);
    if (guides) stroke([[0,30],[3,30],[3,0]],93,0,true);
    stroke(first,43,1);
    stroke(second,shade,1,dash);
    for (const center of dots) {
        const [x,y]=at(center);
        for (let a=-6;a<=6;a++) for (let b=-6;b<=6;b++) {
            if (a*a+b*b<=36) gray[(y+b)*width+x+a]=43;
        }
    }
    return {width,height,gray};
}

test('hold short dashed, pale crossing, level and bent second lines',()=>{
    for (const grid of [false,true]) for (const bounds of [null,frame]) {
        for (const extra of [
            {second:[[3,10],[7,0]],dash:true},
            {second:[[0,30],[10,10]],shade:201},
            {second:[[0,35],[10,35]],shade:212},
            {second:[[0,10],[3,26],[6,16],[10,26]],shade:207}
        ]) {
            const image=chart({...extra,grid}),before=image.gray.slice();
            assert.equal(graphScan(image,bounds),null,JSON.stringify({extra,grid,bounds}));
            assert.deepEqual(image.gray,before);
        }
    }
});

test('hold vertical terminal jumps and disconnected groups of filled dots',()=>{
    for (const grid of [false,true]) for (const bounds of [null,frame]) {
        for (const extra of [
            {first:[...route,[10,10]]},
            {first:[...route,[10,0]]},
            {first:[[1,30],[1,10],...route.slice(1)]},
            {dots:[[2,30],[5,10],[7,20],[9,10]]}
        ]) assert.equal(graphScan(chart({...extra,grid}),bounds),null,JSON.stringify({extra,grid,bounds}));
    }
});

test('recover the original trace beside a dashed guide, a single dot or a regular grid',()=>{
    for (const grid of [false,true]) for (const bounds of [null,frame]) {
        for (const extra of [{},{guides:true},{dots:[[1,30]]}]) {
            const trace=graphScan(chart({...extra,grid}),bounds);
            assert.ok(trace,JSON.stringify({extra,grid,bounds}));
            assert.deepEqual(scaledTrace(trace,axes).map(({x,y})=>[x,y]),route);
        }
    }
});
