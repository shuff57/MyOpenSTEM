"""BROWSER=chromium python3 -B tests/stemstudio_vector_canvas.py

Exercise the real Studio renderer in a blank browser, entirely in memory.
"""
from base64 import b64encode
import os
from pathlib import Path

from playwright.sync_api import sync_playwright


CHECK = r"""async moduleURL=>{
    const {validateDrawing,drawVector,hitVector,compareVector,assertVisibleLabels}=await import(moduleURL);
    function check(ok,reason){ if (!ok) throw new Error(reason); }
    const rect=(x,y,w,h)=>[['M',x,y],['L',x+w,y],['L',x+w,y+h],['L',x,y+h],['Z']];
    const shape={fill:'#c00000',stroke:null,lineWidth:0,cap:'butt',join:'miter',rule:'evenodd'};
    const drawing=validateDrawing({
        version:1,width:144,height:96,
        paths:[
            {...shape,d:[...rect(8,8,62,58),...rect(20,20,36,36)]},
            {...shape,d:rect(75,8,42,44),fill:'#0000c0',dx:15,dy:12,clip:[90,20,25,30]},
            {...shape,d:[['M',12,84],['C',32,68,52,68,72,84]],stroke:'#000000',
                fill:null,lineWidth:2,cap:'round',join:'round'},
            {...shape,d:rect(10,12,9,12),fill:'#008040'}
        ],
        labels:[{text:'Cu',x:102,y:35,width:18,height:12,color:'#ffffff'}]
    });
    const canvas=document.createElement('canvas'),ctx=canvas.getContext('2d',{willReadFrequently:true});
    const pixel=(x,y)=>Array.from(ctx.getImageData(x,y,1,1).data).join(',');
    const white='255,255,255,255';
    const choose=(x,y,expected)=>{
        const actual=hitVector(canvas,drawing,x,y);
        const name=actual ? actual.kind+actual.index : null;
        check(name===expected,'Selection at '+x+','+y+' was '+name+' instead of '+expected);
    };
    drawVector(canvas,drawing);
    check(canvas.width===144 && canvas.height===96 && pixel(0,0)===white,'Intrinsic opaque canvas');
    check(pixel(15,10)==='192,0,0,255' && pixel(33,33)===white,'Even-odd hole');
    check(pixel(14,17)==='0,128,64,255','Visible path order');
    check(pixel(94,24)==='0,0,192,255' && pixel(120,24)===white && pixel(94,18)===white,
        'The selected shape moves relative to the fixed crop');
    check(pixel(42,72)!==white && pixel(42,79)===white,'Cubic arc');
    const labelPixels=ctx.getImageData(93,29,18,12).data;
    check(labelPixels.some((n,i)=>i%4===0 && n>128),'Readable light label over the blue path');
    const student=canvas.toDataURL();
    assertVisibleLabels(canvas,drawing);
    function rejectLabel(q,n) {
        drawVector(canvas,q);
        const saved=canvas.toDataURL();
        let error='';
        try {assertVisibleLabels(canvas,q);} catch (e) {error=e.message;}
        check(error.startsWith('Label '+n+' '),'Expected label '+n+' warning but saw '+error);
        check(saved===canvas.toDataURL(),'Checking a hidden label changed the exported picture');
    }
    choose(14,17,'path3');
    choose(15,10,'path0');
    choose(33,33,null);
    choose(102,35,'label0');
    choose(94,24,'path1');
    choose(120,24,null);
    choose(94,18,null);
    choose(42,74,'path2');
    choose(42,79,null);
    choose(-1,20,null);
    choose(NaN,20,null);
    check(student===canvas.toDataURL(),'Hit testing must leave the student raster alone');
    // Unlike a fixed mask, a cropped fragment must carry its own window.
    // The cursor and the visible, selectable section should move together.
    drawing.paths[1].moveClip=true;
    drawVector(canvas,drawing);
    check(pixel(94,46)===white && pixel(120,46)==='0,0,192,255' && pixel(120,25)===white,
        'A moving clipping edge must not expose a trimmed section');
    choose(94,46,null);
    choose(120,46,'path1');
    choose(120,25,null);
    delete drawing.paths[1].moveClip;
    // A leader can start on a filled shape. Just behind its flat endpoint
    // the visible pixel is the fill, but a close tap should select the line.
    drawing.paths.push({...shape,fill:null,stroke:'#000000',lineWidth:12,d:[['M',42,15],['L',52,15]]});
    drawVector(canvas,drawing);
    check(pixel(40,15)==='192,0,0,255','Tap tolerance changed the painted line');
    choose(40,15,'path4');
    choose(37,15,'path0');
    drawing.paths.pop();
    drawing.paths[0].rule='nonzero';
    drawVector(canvas,drawing);
    check(pixel(33,33)==='192,0,0,255','Non-zero winding');
    choose(33,33,'path0');
    drawing.paths[0].rule='evenodd';
    for (const selected of [{kind:'label',index:0},{kind:'path',index:2}]) {
        drawVector(canvas,drawing,selected);
        check(canvas.toDataURL()!==student,'Highlight missing');
        drawVector(canvas,drawing);
        check(canvas.toDataURL()===student,'Selection leaked into the student copy');
    }
    const original=document.createElement('canvas');
    original.width=canvas.width;
    original.height=canvas.height;
    original.getContext('2d').drawImage(canvas,0,0);
    const same=compareVector(original,canvas);
    check(same.recall===1 && same.precision===1,'Unchanged coverage');
    drawing.paths.splice(1,1);
    drawing.labels=[];
    drawVector(canvas,drawing);
    const less=compareVector(original,canvas);
    check(less.recall>0 && less.recall<0.90 && less.precision===1,'Missing path was not detected');
    const more=compareVector(canvas,original);
    check(more.recall===1 && more.precision===less.recall,'Extra path was not detected');

    // Direct selection beats a near miss on a later parallel edge. White
    // overpaint blocks the underlying line until it is intentionally moved.
    const thin=(y,color)=>({...shape,fill:null,stroke:color,lineWidth:2,d:[['M',12,y],['L',125,y]]});
    drawing.paths=[thin(80,'#ff0000'),thin(83,'#0000ff')];
    drawVector(canvas,drawing);
    check(pixel(100,80)==='255,0,0,255','Exposed parallel line missing');
    choose(100,80,'path0');
    choose(100,83,'path1');
    drawing.paths.push({...shape,fill:'#ffffff',d:rect(92,74,16,14)});
    drawVector(canvas,drawing);
    check(pixel(100,80)===white,'White cover should hide the underlying line');
    choose(100,80,'path2');
    drawing.paths[2].dx=24;
    drawVector(canvas,drawing);
    choose(100,80,'path0');

    // The dark angle mark, arc and small symbols remain readable. Editing
    // the fill under one label can erase it even when the overall ink rises.
    const angle={...drawing,paths:[
        {...thin(0,'#000000'),d:[['M',130,86],['L',10,86],['L',130,16.72]]},
        {...thin(0,'#000000'),d:[['M',42,86],['C',42,80,40,75,37.71,70]]},
        {...shape,d:rect(60,52,48,28),fill:'#eeeeee'}
    ],labels:[
        {text:'∠',x:18,y:20,width:12,height:14,color:'#000000'},
        {text:'30°',x:84,y:66,width:32,height:18,color:'#000000'},
        {text:'.',x:45,y:15,width:2,height:6,color:'#000000'},
        {text:'−',x:60,y:15,width:6,height:6,color:'#000000'}
    ]};
    drawVector(canvas,angle);
    assertVisibleLabels(canvas,angle);
    check(hitVector(canvas,angle,84,66).index===1,'Lost angle label');
    angle.paths[2].fill='#000000';
    rejectLabel(angle,2);
    angle.labels[1].color='#ffffff';
    drawVector(canvas,angle);
    assertVisibleLabels(canvas,angle);
    // A nearby visible word cannot be credited to an invisible one, even
    // when their boxes overlap. Moving either word can resolve the conflict.
    angle.labels.push({...angle.labels[1],text:'θ',x:98,width:12});
    drawVector(canvas,angle);
    assertVisibleLabels(canvas,angle);
    angle.labels[1].color='#000000';
    rejectLabel(angle,2);
    angle.labels[1].color='#ffffff';
    angle.labels.push({...angle.labels[1]});
    rejectLabel(angle,2);

    // Compare every pixel to the ordinary paths, including the order of
    // translucent overlapping points, a clipped rim and a raised line.
    {
        const x=[-4,-4,-2.2,0,2.2,4,4,4,2.2,0,-2.2,-4];
        const y=[0,-2.2,-4,-4,-4,-2.2,0,2.2,4,4,4,2.2];
        const X=[x,x.map(a=>a===2.2?2.18:a)],Y=[y,y.map(a=>a===-2.2?-2.21:a)];
        const outline=(u,v,i,j)=>{
            const p=k=>[u+X[i][k],v+Y[j][k]];
            return [['M',...p(0)],['C',...p(1),...p(2),...p(3)],['C',...p(4),...p(5),...p(6)],
                ['C',...p(7),...p(8),...p(9)],['C',...p(10),...p(11),...p(0)],['Z'],['M',...p(0)]];
        };
        const dots=[[8,10,0,1],[32.27,18.67,1,1],[34,20,0,0],[34,20,0,0,'#009933','#ffe719'],[49,20,1,0]];
        const style={stroke:'#000080',fill:'#ef3352',lineWidth:1.5,cap:'round',join:'round',rule:'nonzero',
            strokeOpacity:.7,fillOpacity:.4,clip:[8,6,46,32]};
        const later={...shape,fill:null,stroke:'#202020',d:[['M',28,26],['L',58,26]],lineWidth:1};
        const group={...style,d:outline(0,0,0,0),markX:X,markY:Y,marks:dots};
        const compact={...drawing,width:64,height:44,labels:[],paths:[group,later]};
        const expanded={...compact,paths:[...dots.map(([a,b,i,j,s,f])=>({...style,stroke:s||style.stroke,
            fill:f||style.fill,d:outline(a,b,i,j)})),later]};
        const rgba=c=>c.getContext('2d').getImageData(0,0,c.width,c.height).data;
        const ref=document.createElement('canvas');
        for (const size of [5,6,7]) {
            group.d=outline(0,0,0,0).slice(0,size);
            for (const [i,row] of dots.entries()) expanded.paths[i].d=outline(...row).slice(0,size);
            drawVector(ref,expanded);
            drawVector(canvas,compact);
            const expected=rgba(ref);
            check(rgba(canvas).every((p,i)=>p===expected[i]),'Grouped marks changed the picture at size '+size);
        }
        const hit=(x,y)=>hitVector(canvas,compact,x,y);
        check(hit(34,20)?.mark===3,'Topmost coincident point');
        check(hit(49,23)?.mark===4,'Near miss on the line masked a direct point hit');
        check(hit(49,26)?.index===1,'Direct line hit');
        check(!hit(7,10) && pixel(7,10)===white,'Clipped point rim');
        check(hit(8,10)?.mark===0 && pixel(8,10)!==white,'Point at clip edge');
        const unselected=rgba(ref);
        drawVector(canvas,compact,{kind:'path',index:0,mark:4});
        const changes=rgba(canvas).reduce((n,p,i)=>{
            if (p===unselected[i]) return n;
            check(Math.floor(i/4)%64>=41,'Highlight on another point');
            return n+1;
        },0);
        check(changes>0,'Selected point is missing');
        drawVector(canvas,compact);
        check(rgba(canvas).every((p,i)=>p===unselected[i]),'Highlight leaked into a clean export');
    }

    // Two equal acute angles. Test the visible tip and the same point
    // in the empty space where the source selected a bevel instead.
    const corner={...shape,fill:null,stroke:'#0044aa',lineWidth:10,
        d:[['M',28,100],['L',40,35],['L',52,100]]};
    const tips=validateDrawing({version:1,width:160,height:120,labels:[],
        paths:[corner,{...corner,dx:70,miterLimit:4}]});
    drawVector(canvas,tips);
    check(pixel(40,22)!==white && pixel(110,22)===white,'Source miter limit changed');
    check(!hitVector(canvas,tips,110,22) && hitVector(canvas,tips,40,22)?.index===0,
        'Corner limit missing or leaked into a neighbouring hit');
    check(hitVector(canvas,tips,110,37)?.index===1,'Beveled tip cannot be selected');

    const outlined={version:1,width:144,height:96,
        paths:[{...shape,d:rect(0,0,144,96),fill:'#000000'}],
        labels:[{x:72,y:48,width:84,height:31,text:'40°C',color:'#000000',whiteOutline:true}]};
    drawVector(canvas,outlined);
    check(ctx.getImageData(0,0,144,96).data.some((v,i)=>i%4===0 && v>128),'Missing label outline');
    assertVisibleLabels(canvas,outlined);
    check(hitVector(canvas,outlined,72,48)?.kind==='label','Outline changed label selection');
    rejectLabel({...outlined,labels:[{...outlined.labels[0],color:'#ffffff'}]},1);
    delete outlined.labels[0].whiteOutline;
    rejectLabel(outlined,1);

    // Exercise the full pixel cap with a single stroke at the lower corner.
    const edge={...drawing,width:2000,height:2000,paths:[{...shape,d:rect(1995,1995,5,5)}]};
    drawVector(canvas,edge);
    drawVector(original,edge);
    check(compareVector(original,canvas).recall===1,'Maximum-sized crop clipped the lower corner');
    drawVector(canvas,{...edge,paths:[]});
    const blank=compareVector(original,canvas);
    check(blank.recall===0 && blank.precision===0,'Blank drawing must fail');
    edge.labels=Array.from({length:64},(_,i)=>({text:String(i+1),x:100+i%8*250,
        y:100+Math.floor(i/8)*250,width:32,height:22,color:'#112233'}));
    drawVector(canvas,edge);
    assertVisibleLabels(canvas,edge);
    edge.labels=edge.labels.slice(0,5).map(l=>({...l,x:1000,y:1000,width:2000,height:2000}));
    rejectLabel(edge,1);
}"""


if __name__ == '__main__':
    module = Path(__file__).resolve().parents[1] / 'javascript' / 'stemstudio-vector-drawing.js'
    uri = 'data:text/javascript;base64,' + b64encode(module.read_bytes()).decode('ascii')
    engine = os.environ.get('BROWSER','chromium')
    with sync_playwright() as pw:
        browser = getattr(pw, engine).launch()
        page = browser.new_page(service_workers='block')
        page.route('**/*', lambda route: route.abort())
        page.evaluate(CHECK, uri)
        browser.close()
    print(engine, 'canvas paint, clipping, hit order, selection isolation and coverage passed')
