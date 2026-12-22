import assert from 'node:assert/strict';
import test from 'node:test';
import {readyWorksheetPixels} from '../javascript/stemstudio-raster.js';

// A decoder can return a valid size and a canvas containing just the
// white background. A second capture must never use another worksheet.
function fixture(...shades) {
    let reads=0;
    const ctx={
        fillRect(){},drawImage(){},
        getImageData(){
            const data=new Uint8ClampedArray(4*48*32).fill(255);
            data.fill(shades[reads++],0,3);
            return {data};
        }
    };
    return {reads:()=>reads,img:{
        complete:true,naturalWidth:48,naturalHeight:32,src:'original',isConnected:true,
        ownerDocument:{createElement:()=>({getContext:()=>ctx})}
    }};
}

test('retry only the first blank frame and keep the manual tracing canvas',async t=>{
    const frames=[];
    const original=globalThis.requestAnimationFrame;
    globalThis.requestAnimationFrame=cb=>frames.push(cb);
    t.after(()=>{
        if (original===undefined) delete globalThis.requestAnimationFrame;
        else globalThis.requestAnimationFrame=original;
    });
    const ink=fixture(22);
    assert.equal((await readyWorksheetPixels(ink.img)).gray[0],22);
    assert.equal(await readyWorksheetPixels(null),null);
    assert.equal(frames.length,0);
    for (const shade of [0,255]) {
        const {img,reads}=fixture(255,shade);
        const result=readyWorksheetPixels(img);
        assert.equal(reads(),1);
        frames.shift()();
        assert.equal((await result).gray[0],shade);
        assert.equal(reads(),2);
        assert.equal(frames.length,0);
    }
    for (const change of [{src:'other'},{isConnected:false}]) {
        const {img,reads}=fixture(255,0);
        const result=readyWorksheetPixels(img);
        Object.assign(img,change);
        frames.shift()();
        assert.equal(await result,null);
        assert.equal(reads(),1);
    }
});
