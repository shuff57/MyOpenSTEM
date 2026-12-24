import test from 'node:test';
import assert from 'node:assert/strict';
import {graphScan,scaledTrace} from '../javascript/stemstudio-graph-scan.js';
import {readWorksheetPixels} from '../javascript/stemstudio-raster.js';

const axes={x:{min:0,max:10,step:1,divisions:1},y:{min:0,max:40,step:10,divisions:2}};
const points=[[0,0],[2,20],[6,20],[10,40]];

// Independent printed-graph fixture. Grid, line, labels and chart proportions
// deliberately differ from the native editor. All coordinates are synthetic.
function graph(series,{width=600,height=400,weight=3,grid=null,markers=0,labels=false}={}) {
    const gray=new Uint8Array(width*height).fill(255);
    const dot=(x,y,r,col)=>{
        for (let j=Math.max(0,Math.ceil(y-r));j<=Math.min(height-1,y+r);j++)
            for (let i=Math.max(0,Math.ceil(x-r));i<=Math.min(width-1,x+r);i++)
                if ((i-x)**2+(j-y)**2<=r*r) gray[j*width+i]=Math.min(gray[j*width+i],col);
    };
    const edge=(a,b,thickness=2,col=0)=>{
        const count=2*Math.max(Math.abs(a[0]-b[0]),Math.abs(a[1]-b[1]));
        for (let i=0;i<=count;i++) dot(
            a[0]+(b[0]-a[0])*i/count,a[1]+(b[1]-a[1])*i/count,thickness/2,col);
    };
    const to=(x,y)=>[width*(.1+.08*x),height*(.9-.02*y)];
    edge(to(0,0),to(0,40));
    edge(to(0,0),to(10,0));
    if (grid!==null) {
        for (let i=1;i<=10;i++) edge(to(i,0),to(i,40),1,grid);
        for (let i=1;i<=8;i++) edge(to(0,i*5),to(10,i*5),1,grid);
    }
    for (const values of series) {
        values.forEach(([u,v],i)=>{
            const a=to(u,v);
            if (i) edge(to(...values[i-1]),a,weight,45);
            if (markers) dot(...a,markers,35);
            if (labels) {
                const [x,y]=a;
                edge([x-6,y-16],[x,y-27]);
                edge([x,y-27],[x+6,y-16]);
                edge([x-3,y-21],[x+3,y-21]);
            }
        });
    }
    return {width,height,gray};
}

test('recover bends, rest intervals, signed directions and clipped endpoint dots',()=>{
    for (const expected of [points,[[0,40],[3,15],[10,0]],[[0,0],[2,20],[6,20],[8,40],[10,0]],
        [[0,15],[10,35]],[[1,10],[4,5],[6,25],[9,25]]]) {
        for (const options of [{},{width:320,height:220,weight:2},{grid:185,markers:4,labels:true},
            {width:960,height:636,weight:5,grid:204,markers:7,labels:true}]) {
            const scan=graphScan(graph([expected],options));
            const fixture=JSON.stringify({expected,options,scan});
            assert.ok(scan,fixture);
            assert.deepEqual(scaledTrace(scan,axes),expected.map(([x,y])=>({x,y,label:''})),fixture);
        }
    }
});

// Tall worksheet with arrow overruns, fine uneven gray grid, dashed guides
// and a short letter-like stroke immediately alongside the final intercept.
function portrait({xStep,yStep,top,left,spur}) {
    const width=left+10*xStep+32,height=top+12*yStep+70;
    const gray=new Uint8Array(width*height).fill(255);
    const bottom=height-70,right=left+10*xStep;
    const line=(x,y,u,v,col,r=0)=>{
        const n=Math.max(Math.abs(x-u),Math.abs(y-v));
        for (let i=0;i<=n;i++) {
            const px=Math.round(x+(u-x)*i/n),py=Math.round(y+(v-y)*i/n);
            for (let j=-r;j<=r;j++) for (let k=-r;k<=r;k++) {
                const at=(py+j)*width+px+k;
                gray[at]=Math.min(col,gray[at]);
            }
        }
    };
    for (let i=1;i<=10;i++)
        line(left+i*xStep,top,left+i*xStep,bottom,i%3===2?232:215);
    for (let i=1;i<=12;i++)
        line(left,bottom-i*yStep,right,bottom-i*yStep,i%4===1?224:201);
    const end=top-23;
    line(left,bottom,left,end,50);
    line(left,bottom-1,right+14,bottom-1,40);
    line(left,bottom,right+14,bottom,147);
    line(left-5,end+10,left,end,45);
    line(left,end,left+5,end+10,45);
    const expected=[[0,0],[1,4],[3,7],[4,10],[5,10],[7,7],[9,0]];
    let last;
    for (const [x,y] of expected) {
        const pixel=[left+x*xStep,bottom-y*yStep];
        if (last) line(...last,...pixel,58,1);
        last=pixel;
        if (x && y) for (let i=bottom-5;i>pixel[1]+10;i-=12)
            line(pixel[0],i,pixel[0],i-5,120);
    }
    if (spur) {
        line(last[0],bottom,last[0]+8,bottom-30,80,1);
        line(last[0]+8,bottom-30,last[0]+15,bottom-30,80,1);
    }
    return {image:{width,height,gray},expected,top,right};
}

test('portrait grids recover steep strokes and stop at the intercept',()=>{
    for (const options of [{xStep:40,yStep:49,top:53,left:112},
        {xStep:44,yStep:53,top:62,left:73,spur:true}]) {
        const {image,expected,top,right}=portrait(options);
        const trace=graphScan(image);
        assert.ok(trace);
        assert.ok(Math.abs(trace.frame.top-top)<=2 && Math.abs(trace.frame.right-right)<=2,JSON.stringify(trace.frame));
        assert.deepEqual(scaledTrace(trace,{x:{min:0,max:10,step:1},y:{min:0,max:12,step:2,divisions:2}})
            .map(p=>[p.x,p.y]),expected,JSON.stringify(trace));
    }
});

test('no suggestion on empty, unreliable or ambiguous input',()=>{
    for (const input of [null,{},graph([]),graph([],{grid:80}),graph([[[2,5],[4,35]]]),
        graph([points,[[0,40],[10,0]]]),graph([[[0,5],[5,5],[10,5]]]),
        {width:80,height:80,gray:new Uint8Array(6400)}, {width:1000,height:1000,gray:new Uint8Array(1000000)}])
        assert.equal(graphScan(input),null);
});

test('calibration is explicit and never silently merges two x values',()=>{
    const input=graphScan(graph([points]));
    const raw=JSON.stringify(input);
    const calibrated=scaledTrace(input,{x:{min:-50,max:50,step:10},y:{min:-.5,max:.5,step:.25}});
    assert.deepEqual(calibrated.map(p=>[p.x,p.y]),[[-50,-.5],[-30,0],[10,0],[50,.5]]);
    assert.throws(()=>scaledTrace(input,{...axes,x:{min:0,max:8,step:3}}),/intervals/);
    assert.throws(()=>scaledTrace(input,{...axes,x:{min:0,max:2,step:1}}),{
        message:/between tick/,issue:{index:1,key:'X',lo:0,hi:1}});
    assert.throws(()=>scaledTrace({...input,points:[input.points[0],input.points[0]]},axes),{
        message:/share one/,issue:{index:1,key:'X',shared:true}});
    assert.equal(JSON.stringify(input),raw);
});

test('canvas denial, broken images and pixel limits decline without writing anything',()=>{
    assert.equal(readWorksheetPixels(null),null);
    assert.equal(readWorksheetPixels({complete:true,naturalWidth:8000,naturalHeight:8000}),null);
    assert.equal(readWorksheetPixels({complete:true,naturalWidth:800,naturalHeight:600,
        ownerDocument:{createElement(){throw Error('No canvas');}}}),null);
});
