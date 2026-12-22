import test from 'node:test';
import assert from 'node:assert/strict';
import {lightGraph} from '../javascript/stemstudio-graph-light.js';
import {levelGraph} from '../javascript/stemstudio-graph-level.js';
import {graphScan,scaledTrace} from '../javascript/stemstudio-graph-scan.js';
import {graphSpec} from '../javascript/stemstudio-graph-redraw-model.js';

const axes={x:{min:0,max:12,step:1,label:'Time (s)'},y:{min:0,max:10,step:1,label:'Height (m)'}};
const values=[[0,1],[2,8],[7,2],[10,7],[12,5]];

// Synthetic line chart with ink, fine rules and short ticks. For oblique
// photos the top-right tick may move independently of the two printed axes.
function chart({angle=0,keystone=0,series=[values],grid=214,width=434,height=344}={}) {
    const gray=new Uint8Array(width*height).fill(255);
    const rotation=angle*Math.PI/180;
    const xy=([x,y])=>{
        const u=(x-6)*width*.059+x*y*keystone/120,v=(5-y)*height*.072;
        return [width/2+Math.cos(rotation)*u-Math.sin(rotation)*v,
            height/2+Math.sin(rotation)*u+Math.cos(rotation)*v];
    };
    function line(p,q,weight=2,ink=24) {
        const [x,y]=xy(p),[a,b]=xy(q);
        const n=Math.ceil(3*Math.hypot(a-x,b-y)),r=weight/2+.5;
        for (let i=0;i<=n;i++) {
            const u=x+(a-x)*i/n,v=y+(b-y)*i/n;
            for (let l=Math.ceil(u-r);l<=u+r;l++) for (let j=Math.ceil(v-r);j<=v+r;j++) {
                const opacity=Math.max(0,Math.min(1,r-Math.hypot(u-l,v-j)));
                const index=j*width+l;
                gray[index]=Math.min(gray[index],Math.round(255-(255-ink)*opacity));
            }
        }
    }
    for (let x=1;x<=12;x++) {
        line([x,0],[x,10],1,grid);
        line([x,0],[x,-.28]);
    }
    for (let y=1;y<=10;y++) {
        line([0,y],[12,y],1,grid);
        line([0,y],[-.34,y]);
    }
    line([0,0],[12,0]);
    line([0,0],[0,10]);
    for (const [k,path] of series.entries())
        for (let i=1;i<path.length;i++) line(path[i-1],path[i],2.5,k===0?47:153);
    return {image:{width,height,gray},xy};
}

function exposure({width,height,gray},style) {
    const out=new Uint8Array(gray.length);
    for (let i=0;i<out.length;i++) {
        const u=i%width/width,v=Math.floor(i/width)/height;
        const gain=style==='gray'?.68:style==='band'?.93-.47*Math.exp(-40*(u-.41-.17*v)**2):
            style==='edge'?.45+.5/(1+Math.exp((.37+.25*v-u)*62)):style==='glare'?.44:.43+.46*u;
        const base=style==='glare'?58+45*u:4;
        out[i]=Math.min(255,Math.round(base+gain*gray[i]+(i%7-3)));
    }
    return {width,height,gray:out};
}

function trace(image) {
    const lit=lightGraph(image);
    assert.ok(lit);
    const aligned=levelGraph(lit);
    return {lit,aligned,scan:graphScan(aligned||lit,aligned?.frame)};
}

test('ordinary white paper and unreadable samples leave manual tools unchanged',()=>{
    const {image}=chart();
    for (const invalid of [null,{},image,{...image,gray:new Uint8Array(1)},
        {width:1000,height:100,gray:new Uint8Array(100000)},
        {...image,gray:image.gray.slice().fill(0)},{...image,gray:image.gray.slice().fill(129)}])
        assert.equal(lightGraph(invalid),null);
});

test('local exposure correction preserves source pixels and the visual coordinate system',()=>{
    for (const angle of [0,1.7,-2]) for (const style of ['gray','shade','band','edge','glare']) {
        const {image,xy}=chart({angle});
        const input=exposure(image,style),source=input.gray.slice();
        const {lit,aligned,scan}=trace(input);
        const which=style+' at '+angle+' degrees';
        assert.deepEqual(input.gray,source);
        assert.notEqual(lit.gray,input.gray);
        assert.equal(lit.width,input.width);
        assert.equal(lit.height,input.height);
        assert.equal(lit.gray.length,input.gray.length);
        assert.equal(!!aligned,angle!==0,which);
        assert.ok(scan,which);
        const points=scaledTrace(scan,axes);
        assert.deepEqual(points.map(p=>[p.x,p.y]),values,which);
        assert.equal(graphSpec({...axes,points}).source,'geometry-diagram');
        const [a,b,c,d,e,f]=aligned?.matrix??[1,0,0,1,0,0];
        const {left,right,top,bottom}=scan.frame;
        for (const p of values) {
            const [x,y]=xy(p);
            // Transform the unmodified image, as the review overlay does.
            const px=a*(x+.5)+c*(y+.5)+e-.5,py=b*(x+.5)+d*(y+.5)+f-.5;
            assert.ok(Math.abs(px-left-p[0]*(right-left)/12)<1.6,which);
            assert.ok(Math.abs(py-bottom+p[1]*(bottom-top)/10)<1.6,which);
        }
    }
});

test('a shadow over a sharp bend cannot become an extra accepted vertex',()=>{
    // A narrow band near the bottom of the V can split the fitted corner
    // into two pixels on one X tick. Hold the trace if those are unresolved.
    const {image}=chart({angle:3});
    const {scan}=trace(exposure(image,'band'));
    assert.ok(scan);
    if (scan.points.length>values.length)
        assert.throws(()=>scaledTrace(scan,axes),/Two points share one X tick/);
    else assert.deepEqual(scaledTrace(scan,axes).map(p=>[p.x,p.y]),values);
});

test('a lighter second series still blocks one-line extraction in a shadow',()=>{
    for (const style of ['gray','glare','band','edge']) {
        const {image}=chart({series:[values,[[0,9],[12,1]]]});
        assert.equal(trace(exposure(image,style)).scan,null,style);
    }
});

test('extreme perspective never invents a new endpoint at the right edge',()=>{
    const path=[[0,1],[2,8],[10,2],[12,9]];
    for (const keystone of [0,-5.6,8]) {
        const {image}=chart({width:296,height:368,angle:2,series:[path],keystone,grid:225});
        const {aligned,scan}=trace(exposure(image,'shade'));
        assert.ok(aligned);
        if (!keystone) assert.deepEqual(scaledTrace(scan,axes).map(p=>[p.x,p.y]),path);
        else assert.equal(scan,null,String(keystone));
    }
});
