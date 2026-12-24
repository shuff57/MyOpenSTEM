import test from 'node:test';
import assert from 'node:assert/strict';
import {levelGraph,projectPhoto} from '../javascript/stemstudio-graph-level.js';
import {graphScan,scaledTrace} from '../javascript/stemstudio-graph-scan.js';
import {graphSpec} from '../javascript/stemstudio-graph-redraw-model.js';

const axes={x:{label:'Time (h)',min:0,max:10,step:1},
    y:{label:'Distance (m)',min:0,max:40,step:10,divisions:2}};
const bends=[[0,0],[2,25],[6,15],[8,35],[10,10]];

// Draw directly into a simulated camera plane. The two physical axes can
// depart from perpendicular. No pixels come from the correction routine.
function photo({width=550,height=344,h=3,v=h,yaw=0,pitch=0,ticks='both',arrows=false,series=[bends],grid=true}={}) {
    const gray=new Uint8Array(width*height);
    for (let i=0;i<gray.length;i++) gray[i]=Math.round(250-31*i/gray.length-i%7);
    const xRad=h*Math.PI/180,yRad=v*Math.PI/180;
    const to=(x,y)=>{
        const u=(x-5)*width*.071,w=(20-y)*height*.017;
        const d=1+yaw*(x/10-.5)+pitch*(y/40-.5);
        return [width/2+(Math.cos(xRad)*u+Math.sin(yRad)*w)/d,
            height/2+(-Math.sin(xRad)*u+Math.cos(yRad)*w)/d];
    };
    function line([x,y],[u,w],thickness=2,ink=28) {
        const count=Math.ceil(3*Math.hypot(u-x,w-y)),r=thickness/2+.5;
        for (let k=0;k<=count;k++) {
            const a=x+(u-x)*k/count,b=y+(w-y)*k/count;
            for (let i=Math.max(0,Math.ceil(a-r));i<=Math.min(width-1,a+r);i++) {
                for (let j=Math.max(0,Math.ceil(b-r));j<=Math.min(height-1,b+r);j++) {
                    const opacity=Math.min(1,Math.max(0,r-Math.hypot(a-i,b-j)));
                    const p=i+j*width;
                    gray[p]=Math.min(gray[p],Math.round(240-(240-ink)*opacity));
                }
            }
        }
    }
    for (let j=1;j<=10;j++) {
        if (grid) line(to(j,0),to(j,40),1,205);
        if (ticks!=='none' && !(ticks==='missing' && j===6)) line(to(j,0),to(j,-1.2),1.8);
    }
    for (let j=5;j<=40;j+=5) {
        if (grid) line(to(0,j),to(10,j),1,205);
        if (ticks==='both' || ticks==='missing') line(to(0,j),to(-.18,j),1.8);
    }
    const overhang=arrows?10:0;
    const right=to(10+overhang/(width*.071),0),top=to(0,40+overhang/(height*.017));
    line(to(0,0),right);
    line(to(0,0),top);
    if (arrows) {
        for (const side of [-3,3]) {
            line(right,[right[0]-5,right[1]+side],1.8);
            line(top,[top[0]+side,top[1]+5],1.8);
        }
    }
    for (const values of series) for (let k=1;k<values.length;k++)
        line(to(...values[k-1]),to(...values[k]),3,47);
    return {raster:{width,height,gray},to};
}

function near(value,expected,tolerance) {
    assert.ok(Math.abs(value-expected)<=tolerance,JSON.stringify({value,expected,tolerance}));
}

test('both signed tilts and camera skew retain tick limits and exact graded values',()=>{
    for (const opt of [{h:1.4},{h:-3.7,arrows:true},{h:3,v:5.8,arrows:true},
        {h:-4.7,v:-2.1,grid:false},{h:-.5,v:1.6},{h:6.5,width:960,height:636},
        {h:-2.5,width:460,height:628,arrows:true}]) {
        const {raster,to}=photo(opt),before=raster.gray.slice();
        const z=levelGraph(raster);
        const details=JSON.stringify(opt);
        assert.ok(z,details);
        assert.deepEqual(raster.gray,before);
        assert.notEqual(z.gray,raster.gray);
        assert.ok(Math.max(z.width,z.height)<=960);
        assert.equal(z.gray.length,z.width*z.height);
        assert.equal(z.gray[0],255);
        near(z.angle,(opt.h+(opt.v??opt.h))/2,.15);
        near(z.skew,(opt.v??opt.h)-opt.h,.2);
        const [a,b,c,d,e,f]=z.matrix;
        for (const x of [0,raster.width]) for (const y of [0,raster.height]) {
            assert.ok(a*x+c*y+e>=0 && a*x+c*y+e<=z.width,details);
            assert.ok(b*x+d*y+f>=0 && b*x+d*y+f<=z.height,details);
        }
        // Canvas uses outer pixel edges, the scanner uses pixel centers.
        for (const [i,j] of [[0,0],[0,40],[10,0],[10,40]]) {
            const [x,y]=to(i,j);
            near(a*(x+.5)+c*(y+.5)+e-.5,i?z.frame.right:z.frame.left,1.4);
            near(b*(x+.5)+d*(y+.5)+f-.5,j?z.frame.top:z.frame.bottom,1.4);
        }
        const trace=graphScan(z,z.frame);
        assert.ok(trace,details);
        const points=scaledTrace(trace,axes);
        assert.deepEqual(points,bends.map(([x,y])=>({x,y,label:''})),details);
        const spec=graphSpec({...axes,points});
        assert.equal(spec.source,'geometry-diagram');
        assert.match(spec.alt,/Distance \(m\) against Time \(h\)/);
    }
});

test('oblique photos map their printed ticks and color guide to one calibrated plane',()=>{
    for (const opt of [{yaw:.06,pitch:.055},{yaw:-.06,pitch:-.055,h:-3.5},
        {yaw:.04,pitch:-.03},{yaw:-.04,pitch:.03,h:1.5}]) {
        const {raster,to}=photo(opt),original=raster.gray.slice();
        const z=levelGraph(raster),details=JSON.stringify(opt);
        assert.ok(z?.projection && !z.matrix,details);
        assert.ok(Math.max(z.width,z.height)<=960);
        assert.deepEqual(raster.gray,original);
        const {x0,y0,dx,dy,ax,ay,bx,by,px,py,left,bottom}=z.projection;
        for (const [x,y] of [[0,0],[0,40],[10,0],[10,40],...bends]) {
            const s=x/10,t=y/40,d=1+px*s+py*t;
            const [u,v]=to(x,y);
            // Even the extrapolated top right stays within half the printed stroke.
            near(left+(s*ax+t*bx)/d,u,1.5);
            near(bottom+(s*ay+t*by)/d,v,1.5);
            if (!x || x===10) near(x0+s*dx,x?z.frame.right:z.frame.left,.51);
            if (!y || y===40) near(y0-t*dy,y?z.frame.top:z.frame.bottom,.51);
        }
        const rgba=new Uint8ClampedArray(original.length*4).fill(255);
        original.forEach((value,i)=>{rgba[4*i]=value;rgba[4*i+1]=255-value;});
        const guide=new Uint8ClampedArray(z.gray.length*4);
        projectPhoto(z,rgba,guide,4);
        assert.ok(z.gray.every((value,i)=>guide[4*i]===value && guide[4*i+3]===255));
        assert.ok(guide.some((v,i)=>i%4===1 && v<40));
        assert.deepEqual(scaledTrace(graphScan(z,z.frame),axes),bends.map(([x,y])=>({x,y,label:''})),details);
    }
});

test('perspective correction keeps uncertain readings out of the key',()=>{
    const tilted={yaw:.04,pitch:-.03};
    for (const ticks of ['missing','x','none'])
        assert.equal(levelGraph(photo({...tilted,ticks}).raster),null,ticks);
    for (const series of [[],[bends,[[0,35],[10,5]]]]) {
        const z=levelGraph(photo({...tilted,series}).raster);
        assert.ok(z?.projection);
        assert.equal(graphScan(z,z.frame),null);
    }
    const series=[bends.map(([x,y])=>[x,x===6?17:y])];
    const z=levelGraph(photo({...tilted,series}).raster);
    const trace=graphScan(z,z.frame);
    assert.ok(trace);
    assert.throws(()=>scaledTrace(trace,axes),/between tick marks/);
});

test('level crops, extreme tilt, irregular ticks and one-sided marks do not qualify',()=>{
    for (const opt of [{h:0},{h:.17},{h:13},{h:6,v:-1},{ticks:'none'},
        {ticks:'x'},{ticks:'missing'},{ticks:'none',series:[],grid:false}]) {
        assert.equal(levelGraph(photo(opt).raster),null,JSON.stringify(opt));
    }
    for (const bad of [null,{}, {width:200,height:100,gray:new Uint8Array(8)},
        {width:1000,height:120,gray:new Uint8Array(120000)},
        {width:200,height:200,gray:new Uint8Array(40000).fill(245)},
        {width:200,height:200,gray:Uint8Array.from({length:40000},(_,i)=>i%2*255)}])
        assert.equal(levelGraph(bad),null);
});

test('levelling cannot turn empty axes or two competing runs into an answer',()=>{
    for (const series of [[],[bends,[[0,35],[10,5]]]]) {
        const z=levelGraph(photo({series,arrows:true}).raster);
        assert.equal(z && graphScan(z,z.frame),null);
    }
});

test('a printed dot on an axis does not hide an otherwise regular tick',()=>{
    const {raster,to}=photo({h:-2.8,series:[[[0,20],[2,30],[5,0],[10,35]]]});
    for (const point of [[0,20],[5,0]]) {
        const [u,v]=to(...point);
        for (let x=Math.floor(u)-5;x<=u+5;x++) for (let y=Math.floor(v)-5;y<=v+5;y++) {
            if (Math.hypot(x-u,y-v)<=5) raster.gray[y*raster.width+x]=30;
        }
    }
    const z=levelGraph(raster);
    assert.ok(z);
    near(z.angle,-2.8,.15);
    near(z.frame.right-z.frame.left,raster.width*.71,1.5);
    near(z.frame.bottom-z.frame.top,raster.height*.68,1.5);
});

test('repeatable correction at the 960 pixel worksheet limit',t=>{
    const {raster}=photo({width:960,height:680,h:-3,v:-4});
    const first=levelGraph(raster);
    assert.ok(first);
    const times=[];
    for (let i=0;i<7;i++) {
        const start=performance.now();
        const again=levelGraph(raster);
        times.push(performance.now()-start);
        assert.deepEqual(again,first);
    }
    t.diagnostic('Median 960px correction '+times.sort((a,b)=>a-b)[3].toFixed(1)+' ms');
});
