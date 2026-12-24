import assert from 'node:assert/strict';
import test from 'node:test';
import {angleScan} from '../javascript/stemstudio-angle-scan.js';

function paper(width=320,height=width,tone=255) {
    const gray=new Uint8Array(width*height).fill(tone);
    const image={width,height,gray};
    function line(x,y,a,b,weight=3) {
        const length=(x-a)**2+(y-b)**2;
        const low=(p,q)=>Math.max(0,Math.floor(Math.min(p,q)-weight));
        const high=(p,q,max)=>Math.min(max,Math.ceil(Math.max(p,q)+weight));
        for (let j=low(y,b);j<high(y,b,height);j++) for (let i=low(x,a);i<high(x,a,width);i++) {
            const t=Math.min(1,Math.max(0,((i-x)*(a-x)+(j-y)*(b-y))/length));
            const d=Math.hypot(x+t*(a-x)-i,y+t*(b-y)-j);
            const value=27+Math.max(0,d-weight/2+0.5)*215;
            gray[j*width+i]=Math.min(gray[j*width+i],value);
        }
    }
    const ray=(a,b,angle,r,weight)=>line(a,b,a+r*Math.cos(angle*Math.PI/180),b+r*Math.sin(angle*Math.PI/180),weight);
    return {image,line,ray};
}

const distance=(a,b)=>Math.abs((a-b+540)%360-180);
function verify(image,x,y,bearings) {
    const original=image.gray.slice();
    const result=angleScan(image);
    assert.deepEqual(image.gray,original);
    assert.ok(result,'Missed '+JSON.stringify({width:image.width,bearings}));
    assert.deepEqual(Object.keys(result).sort(),['clockwise','rays','sectors','start','vertex']);
    assert.ok(Math.hypot(result.vertex[0]-x,result.vertex[1]-y)<Math.max(3,image.width/150));
    assert.equal(result.sectors,bearings.length-1);
    assert.equal(result.rays.length,bearings.length);
    for (const angle of bearings) assert.ok(result.rays.some(b=>distance(b,angle)<2),JSON.stringify(result));
    assert.ok(distance(45*result.start,result.rays[0])<=7);
    const span=result.rays.slice(1).reduce((sum,a,i)=>sum+
        (360+(a-result.rays[i])*(result.clockwise?1:-1))%360,0);
    assert.ok(span<=186);
    return result;
}

test('Find adjacent rays under rotations, reflections, altered contrast and varying resolutions',()=>{
    for (const size of [184,380,890]) for (let first=0;first<360;first+=45) for (const sign of [-1,1]) {
        const {image,ray}=paper(size,size,228);
        const x=0.51*size,y=0.48*size,angles=[first,first+sign*31,first+sign*90];
        for (const [i,angle] of angles.entries()) ray(x,y,angle,(0.43-0.03*i)*size,size/100);
        verify(image,x,y,angles);
    }
});

test('Unequal ray lengths, a scanned rotation, tiny disconnected text, smudges and multiple sectors',()=>{
    for (const clockwise of [true,false]) {
        const {image,ray,line}=paper(460,290);
        const x=230,y=clockwise?51:239;
        const angles=[3,43,91,143,183].map(n=>clockwise?n:-n);
        for (const [i,angle] of angles.entries()) ray(x,y,angle,184+(i%2)*21,3);
        const base=clockwise?76:211;
        line(355,base,366,base+10,2);
        line(366,base,355,base+10,2);
        for (let i=0;i<image.gray.length;i+=641) image.gray[i]=70;
        const match=verify(image,x,y,angles);
        assert.equal(match.start,0);
        assert.equal(match.clockwise,clockwise);
    }
});

test('A square or an arc near the vertex does not imply a fact or produce an extra ray',()=>{
    const {image,line,ray}=paper(390,310);
    ray(60,269,0,277,4);
    ray(60,269,270,245,4);
    ray(60,269,310,260,4);
    line(60,241,88,241,2);
    line(88,241,88,269,2);
    for (let i=310;i<360;i++) {
        const at=deg=>[60+52*Math.cos(deg*Math.PI/180),269+52*Math.sin(deg*Math.PI/180)];
        line(...at(i),...at(i+1),2);
    }
    const match=verify(image,60,269,[0,270,310]);
    assert.equal(match.start,0);
    assert.equal(match.clockwise,false);
});

test('Small printed fans with arrowheads, arcs, disconnected labels and a pale joint',()=>{
    for (const mirror of [false,true]) for (const weight of [0.7,1.4,2.3,3.1]) {
        for (const [tilt,...layout] of [[0,0,29,90],[0,0,18,51,90],[0,0,47,180],[0,0,48,106,180],
            [1,0,29,90],[1,0,18,51,90],[1,0,48,106,180]]) {
            const flat=layout.at(-1)===180;
            const width=flat?293:168,height=flat?108:154;
            const {image,line}=paper(width,height);
            const x=flat?width*0.49:mirror?width-7.5:7.51,y=height-7.83;
            const bearings=layout.map(deg=>tilt+(mirror?180+deg:-deg));
            const at=(a,r)=>[x+Math.cos(a*Math.PI/180)*r,y+Math.sin(a*Math.PI/180)*r];
            for (const [i,a] of bearings.entries()) {
                const outer=i===0 || i===bearings.length-1;
                const radius=flat?(outer?width*0.45:height*0.85):
                    outer?(i===0?width:height)-15.4:height*0.84;
                line(...at(a,flat?3:0),...at(a,radius),weight);
                for (const side of [-1,1]) line(...at(a,radius),...at(a+side*240/radius,radius-8),weight);
                if (!i) continue;
                const b=bearings[i-1],r=flat?26:38;
                for (let j=Math.min(a,b);j<Math.max(a,b);j++) line(...at(j,r),...at(j+1,r),weight*0.67);
                const [px,py]=at((a+b)/2,flat?54:73);
                for (const j of [-7,0,7]) {
                    line(px+j-2,py-4,px+j+2,py+5,1.6);
                    line(px+j+2,py-4,px+j-2,py+5,1.6);
                }
                line(px+11,py-8,px+12,py-7,2.5);
            }
            const match=verify(image,x,y,bearings);
            assert.equal(match.start,mirror && !flat?4:0);
            assert.equal(match.clockwise,mirror && !flat);
        }
    }
});

test('Decline unlabelled corners, crossings, multiple objects, clipped rays, grids and uncertain orientations',()=>{
    for (const angles of [[30],[90,180],[0,90,180,270],[0,40,180,220],[0,120,240],
        [20,65,110],[0,30,60,90,120,180],[0,4,90]]) {
        const {image,ray}=paper();
        for (const angle of angles) ray(160,160,angle,137);
        assert.equal(angleScan(image),null,JSON.stringify(angles));
    }
    for (const make of [
        ({line})=>{ line(40,60,280,60);line(280,60,160,230);line(160,230,40,60); },
        ({line})=>{ for (let i=30;i<305;i+=30) { line(20,i,300,i,2);line(i,20,i,300,2); } },
        ({ray})=>{ for (const x of [50,185]) for (const angle of [0,47,90]) ray(x,60,angle,115); },
        ({ray})=>{ for (const angle of [0,40,90]) ray(8,60,angle,335); },
        ({line})=>{ for (let x=34;x<310;x+=28) for (let y=32;y<300;y+=30) line(x,y,x+12,y+13); }
    ]) {
        const p=paper();
        make(p);
        assert.equal(angleScan(p.image),null);
    }
});

test('Refuse empty, oversized and malformed rasters without using a DOM',()=>{
    for (const raster of [null,{},paper().image,paper(64,64,80).image,paper(12).image,paper(961).image,
        {width:200,height:200,gray:new Uint8Array(40)},{width:200,height:200,gray:[]}])
        assert.equal(angleScan(raster),null);
});
