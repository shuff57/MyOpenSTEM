"""Offline pixel-level checks for the shared Edit print selector. No fonts or book assets."""
from base64 import b64encode
import os
from pathlib import Path

from playwright.sync_api import sync_playwright


MODULE = Path(__file__).resolve().parents[1] / 'javascript/stemstudio-print-detail.js'
CHECK = """async url => {
    const {pickInk}=await import(url);
    const canvas=document.createElement('canvas');
    canvas.width=canvas.height=360;
    const ctx=canvas.getContext('2d',{willReadFrequently:true});
    const rect=(x,y,w,h)=>ctx.fillRect(x,y,w,h);
    function ring(x,y,w,h) {
        rect(x,y,w,2); rect(x,y+h-2,w,2); rect(x,y,2,h); rect(x+w-2,y,2,h);
    }
    function letter(x,y=0) {
        rect(x,y,2,16); rect(x+8,y,2,16); rect(x,y+7,10,2);
    }
    let count=0;
    function check(name,draw,points,box,turns=[0]) {
        for (const turn of turns) {
            ctx.setTransform(1,0,0,1,0,0);
            ctx.fillStyle='white'; rect(0,0,360,360); ctx.fillStyle='black';
            // Exact quarter-turns avoid platform-specific resampling.
            const a=turn?0:1;
            ctx.setTransform(a,turn,-turn,a,150,150);
            draw();
            const pixel=([x,y])=>[150+a*x-turn*y,150+turn*x+a*y];
            let expected=null;
            if (box) {
                const [x,y,w,h]=box;
                const [l,t]=pixel([x,y]),[r,b]=pixel([x+w,y+h]);
                expected=[Math.min(l,r)-2,Math.min(t,b)-2,Math.abs(l-r)+4,Math.abs(t-b)+4];
            }
            const before=canvas.toDataURL();
            for (const [x,y] of points) for (const scale of [1,4]) {
                const [u,v]=pixel([x+.5,y+.5]);
                const got=pickInk(canvas,Math.floor(u),Math.floor(v),scale);
                if (JSON.stringify(got)!==JSON.stringify(expected))
                    throw Error(name+' turn '+turn+' at '+x+','+y+' expected '+expected+' got '+got);
                count++;
            }
            if (canvas.toDataURL()!==before) throw Error(name+' changed the source');
        }
    }
    // First, middle and last letters. The next word must stay outside.
    check('separate words',()=>{
        for (const x of [0,12,24,36,52,64]) letter(x);
    },[[0,6],[20,11],[44,4]],[0,0,46,16],[0,1,-1]);
    check('two-letter label',()=>{letter(0);letter(12);},
        [[0,8],[20,7]],[0,0,22,16],[0,1,-1]);
    check('subscript',()=>{
        ring(0,0,10,16);ring(12,8,7,11);ring(21,0,10,16);
    },[[1,6],[12,13],[25,15]],[0,0,31,19],[0,1,-1]);
    check('decimal and unit',()=>{
        ring(0,0,10,16);rect(12,13,3,3);ring(17,0,10,16);letter(34);
    },[[0,5],[13,14],[25,7]],[0,0,27,16]);
    check('isotope symbol',()=>{
        ring(0,0,28,40);ring(-18,-8,10,16);ring(-18,28,10,16);
    },[[0,20],[14,1]],[0,0,28,40]);
    check('small isotope numbers',()=>{
        ring(0,0,28,40);ring(-18,-8,10,14);ring(-18,28,10,14);
    },[[0,20],[14,1]],[0,0,28,40]);
    check('inside outline',()=>{
        ring(-12,-9,34,34);rect(0,6,10,2);rect(4,2,2,10);
    },[[4,7]],[0,2,10,10]);
    // Narrow digits can have wider side bearings than the round digit.
    check('repeated digit',()=>{
        rect(0,0,4,10);rect(8,0,4,10);ring(15,0,7,10);
    },[[1,4],[9,5],[15,5]],[0,0,22,10]);
    check('terminal comma',()=>{
        letter(0);letter(12);rect(24,12,4,6);rect(23,17,3,2);
    },[[0,3],[12,5],[24,15]],[0,0,28,19]);
    // A neighbouring shape and the point on its far side stay separate.
    const shape=()=>{ring(0,0,8,8);ring(10,-45,69,48);ring(81,0,6,8);};
    check('left vertex',shape,[[0,3]],[0,0,8,8]);
    check('right vertex',shape,[[81,4]],[81,0,6,8]);
    check('word crossed at its end',()=>{
        for (const x of [0,12,24,36]) letter(x);
        rect(44,-130,2,265);
    },[[1,2],[12,7]],null,[0,1,-1]);
    check('crossing axes',()=>{
        for (const x of [-12,0,12]) letter(x);
        letter(0,-18);letter(0,18);
    },[[0,7]],null);
    check('intersecting rule',()=>{letter(0);rect(-140,7,320,2);},[[0,7]],null);
    check('blank paper',()=>{},[[1,4]],null);
    return count;
}"""


def main():
    with sync_playwright() as pw:
        browser = getattr(pw, os.environ.get('BROWSER', 'chromium')).launch()
        page = browser.new_page(service_workers='block')
        page.route('**/*', lambda route: route.abort())
        # As in vector_canvas, import in memory even with an opaque origin.
        source = MODULE.read_bytes() + b'\nexport {pickInk};'
        count = page.evaluate(CHECK, 'data:text/javascript;base64,' + b64encode(source).decode('ascii'))
        print(browser.browser_type.name, count, 'print selection checks passed')
        browser.close()


if __name__ == '__main__':
    main()
