import assert from 'node:assert/strict';
import test from 'node:test';
import {angleScan} from '../javascript/stemstudio-angle-scan.js';

// A cropped synthetic figure. Only the pixels are sent to the scanner.
function worksheet({tilt=0,weight=2.4,gap=null,extra='',mirror=false}={}) {
    const width=350,height=224,gray=new Uint8Array(width*height).fill(246);
    const center=[174,174],radians=Math.PI/180;
    const bearings=[180,233,289,360].map(deg=>(mirror?540-deg:deg)+tilt);
    const position=(a,r)=>[center[0]+Math.cos(a*radians)*r,center[1]+Math.sin(a*radians)*r];
    function line([x,y],[u,v],w=weight) {
        for (let j=0;j<height;j++) for (let i=0;i<width;i++) {
            const dx=u-x,dy=v-y;
            const p=Math.min(1,Math.max(0,((i-x)*dx+(j-y)*dy)/(dx*dx+dy*dy)));
            const edge=Math.max(0,Math.hypot(i-x-p*dx,j-y-p*dy)-w/2+.5);
            gray[j*width+i]=Math.min(gray[j*width+i],32+edge*210);
        }
    }
    for (const [i,angle] of bearings.entries()) {
        const length=i===0||i===3?151:136;
        const end=position(angle,length);
        if (gap?.index===i) {
            line(center,position(angle,gap.start));
            line(position(angle,gap.start+gap.size),end);
        } else if (extra==='leader' && i===2) line(position(angle,49),end);
        else if (extra==='split' && i===2) line([193,174],end);
        else line(center,end);
        for (const side of [-1,1]) line(end,position(angle+side*2,length-9),1.5);
    }
    if (extra==='parallel') line([23,130],[325,130]);
    if (extra==='chord') line(position(233,75),position(289,78));
    if (extra==='arc') for (let a=233;a<289;a+=2)
        line(position(a,38),position(a+2,38),1.6);
    return {image:{width,height,gray},center,bearings};
}

function verify(options) {
    const {image,center,bearings}=worksheet(options),before=image.gray.slice();
    const scan=angleScan(image);
    const context=JSON.stringify({options,scan});
    assert.deepEqual(image.gray,before);
    assert.ok(scan,context);
    assert.deepEqual(Object.keys(scan).sort(),['clockwise','rays','sectors','start','vertex']);
    assert.equal(scan.sectors,3,context);
    assert.equal(scan.rays.length,bearings.length,context);
    assert.ok(Math.hypot(scan.vertex[0]-center[0],scan.vertex[1]-center[1])<2,context);
    for (const b of bearings)
        assert.ok(scan.rays.some(r=>Math.abs((r-b+540)%360-180)<1.8),context);
}

test('a short interruption across a shaft retains every ray, including on tilted or mirrored scans',()=>{
    for (const index of [0,1,2,3]) for (const tilt of [-3,0,4])
        for (const mirror of [false,true]) verify({gap:{index,start:41,size:10},tilt,mirror});
    verify({gap:{index:1,start:57,size:9},weight:1.5});
});

test('a leader, separate vertex, crossing chord or second baseline needs manual matching',()=>{
    for (const extra of ['leader','split','parallel','chord'])
        assert.equal(angleScan(worksheet({extra}).image),null,extra);
    verify({extra:'arc'});
});
