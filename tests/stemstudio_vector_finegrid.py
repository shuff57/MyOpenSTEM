"""BROWSER=chromium python3 -B tests/stemstudio_vector_finegrid.py

Synthetic chart with light rules centered on exact pixel boundaries.
Use the actual offline Canvas renderer. No site or source sheet is needed.
"""
from base64 import b64encode
import os
from pathlib import Path

from playwright.sync_api import sync_playwright


CHECK = r"""async uri=>{
    const {drawVector,compareVector,assertVisibleLabels}=await import(uri);
    let checks=0;
    function check(ok,reason) {
        if (!ok) throw Error(reason);
        checks++;
    }
    function chart(sharp=false) {
        const paths=[];
        const line=(x,y,X,Y,axis=false)=>{
            paths.push({d:[['M',x,y],['L',X,Y]],fill:null,cap:'butt',join:'miter',rule:'nonzero',
                stroke:axis?'#292925':sharp?'#d9d9d3':'#c9c9bf',lineWidth:axis?1.8:sharp?1:.68});
        };
        for (let j=0;j<13;j++) {
            const at=24+j*26+(sharp?.5:0);
            line(at,24,at,336);
            line(24,at,336,at);
        }
        line(24,180,336,180,true);
        line(180,24,180,336,true);
        paths.push({d:[['M',123,71],['L',133,71],['L',133,81],['L',123,81],['Z']],
            fill:'#3d5a80',stroke:null,lineWidth:0,cap:'butt',join:'miter',rule:'nonzero'});
        return {version:1,width:360,height:360,paths,
            labels:[{text:'A',x:143,y:66,width:12,height:17,color:'#3d5a80'}]};
    }
    const paint=drawing=>{
        const c=document.createElement('canvas');
        drawVector(c,drawing);
        return c;
    };
    const base=chart(), page=paint(chart(true)), candidate=paint(base);
    const score=(a,b,paths)=>compareVector(a,b,paths);
    const passes=q=>Math.min(q.precision,q.recall)>=(q.minimum??.9);
    const matched=score(page,candidate,base.paths);
    assertVisibleLabels(candidate,base,page);
    check(matched.minimum>.9 && passes(matched),'Tight bidirectional grid comparison '+JSON.stringify(matched));
    check(passes(score(candidate,page,base.paths)),'Reverse direction');
    check(!passes(score(page,candidate)), 'An unrelated pair of canvases must not get a softer check');
    check(!passes(score(page,candidate,base.paths.slice(0,6))), 'Not enough long rules');
    const bad=(reason,change)=>{
        const other=chart();
        change(other);
        const c=paint(other);
        check(!passes(score(page,c,other.paths)),reason);
        check(!passes(score(c,page,base.paths)),'Reverse '+reason);
    };
    bad('missing horizontal rule',q=>q.paths.splice(5,1));
    bad('missing vertical rule',q=>q.paths.splice(8,1));
    bad('missing all pale rules',q=>q.paths.splice(0,26));
    bad('moved rule',q=>q.paths[5].dy=8);
    bad('extra horizontal rule',q=>q.paths.push({...q.paths[5],dy:12}));
    bad('extra vertical rule',q=>q.paths.push({...q.paths[4],dx:12}));
    bad('sub-threshold sum',q=>q.paths.forEach(p=>{if(p.stroke==='#c9c9bf')p.lineWidth=.22;}));
    bad('missing axis',q=>q.paths.splice(26,1));
    bad('missing mark',q=>q.paths.pop());
    bad('moved mark',q=>q.paths.at(-1).dx=20);
    bad('added mark',q=>q.paths.push({...q.paths.at(-1),dy:36}));
    bad('missing label',q=>q.labels=[]);
    bad('added label',q=>q.labels.push({...q.labels[0],x:214}));
    bad('moved label',q=>q.labels[0].x+=18);
    const flat=paint(base);
    const ctx=flat.getContext('2d');
    ctx.fillStyle='#e8e8e8';
    ctx.fillRect(0,0,360,360);
    check(!passes(score(page,flat,base.paths)), 'Flat shading is not a split line');
    return {checks,recall:matched.recall,precision:matched.precision};
}"""


if __name__=='__main__':
    path = Path(__file__).resolve().parents[1] / 'javascript' / 'stemstudio-vector-drawing.js'
    uri = 'data:text/javascript;base64,' + b64encode(path.read_bytes()).decode('ascii')
    engine = os.environ.get('BROWSER','chromium')
    with sync_playwright() as pw:
        browser = getattr(pw,engine).launch()
        page = browser.new_page(offline=True)
        page.route('**/*',lambda route: route.abort())
        result = page.evaluate(CHECK,uri)
        browser.close()
    print(engine, result, 'projected rule and missing object checks passed')
