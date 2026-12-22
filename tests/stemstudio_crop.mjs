import assert from 'node:assert/strict';
import {openCrop,pagePoint,selection,validCrop,applyCrop} from '../javascript/stemstudio-crop.js';

const canvas={width:1200,height:1800,getBoundingClientRect:()=>({left:100,top:80,width:400,height:600})};
assert.deepEqual(pagePoint({clientX:500,clientY:120},canvas),[1200,120]);
assert.deepEqual(pagePoint({clientX:-20,clientY:880},canvas),[0,1800]);
assert.deepEqual(selection([440,200],[15,9]),[15,9,425,191]);
for (const b of [[0,0,7,200],[0,0,12,0],[-1,8,10,20],[1,0,1200,12],[0,0,11,1801],[1,NaN,40,50],[1,2,3.2,11]])
    assert.equal(validCrop(b,canvas),false);
assert.ok(validCrop([1192,1792,8,8],canvas));
const plain={prompt:'test',figure:'wave',pin:{x:5}};
applyCrop(plain,'id','label',2);
assert.deepEqual(plain,{prompt:'test',diagram:{id:'id',alt:'label'}});
for (const before of [{diagram:{id:'book-chem-11-molecular-prefixes'}},{diagram:{bookReview:true}},
    {diagram:{bookRecipe:{slug:'molecular-prefixes'}}},{removedBookFigure:true}]) {
    applyCrop(before,'crop','Replacement drawing',2);
    assert.deepEqual(before,{diagram:{id:'crop',alt:'Replacement drawing',bookReview:true}});
}

// Exercise the dialog handlers with deterministic image decode and upload responses.
const tick=()=>new Promise(resolve=>setImmediate(resolve));
const source=new File(['pdf'],'work.pdf',{type:'application/pdf'});
globalThis.Image=class {
    naturalWidth=1200; naturalHeight=1800;
    async decode(){}
};
function setup() {
    const fields={},buttons={},canvases=[],calls=[];
    const item={type:'multipart',worksheetImport:true,sourcePage:2,approved:true,verified:true,
        answerSeal:'old',sourceCheck:{version:1},answerVerified:true,answerCheck:'blind',verification:'old',
        diagram:{id:'old',params:{},source:'spring'},parts:[{pin:{x:5},prompt:'a'},{pin:{x:20},prompt:'b'}]};
    const original=structuredClone(item);
    let dialog;
    function node(tag) {
        const el={setAttribute(){},scrollTo(){},showModal(){},close(){this.onclose();},remove(){this.removed=true;},
            setPointerCapture(){},getBoundingClientRect:canvas.getBoundingClientRect,
            getContext:()=>({clearRect(){},drawImage(...args){el.draw=args;},beginPath(){},rect(){},fill(){},strokeRect(){}}),
            toBlob(fn){fn(new Blob(['png'],{type:'image/png'}));}};
        if(tag==='dialog')dialog=el;
        if(tag==='canvas')canvases.push(el);
        return el;
    }
    function field(parent,label,value,input) {
        return fields[label]={value,input,get valueAsNumber(){return this.value===''?NaN:Number(this.value);}};
    }
    function button(label,parent,click) {return buttons[label]={click};}
    const ui={item,original,fields,buttons,canvases,calls,active:true,fail:false};
    openCrop({node,field,button,item,source,active:()=>ui.active,applied:f=>{ui.applied=f;},
        api:async(name,data)=>{
            calls.push([name,data.get('page'),data.get('file')?.name]);
            if(name==='cropPreview')return {pages:3,png:'AA=='};
            assert.equal(name,'saveIllustration');
            if(ui.fail)throw Error('failed upload');
            return {id:'new'};
        }});
    ui.dialog=dialog;
    return ui;
}
const drag=ui=>{
    const [board]=ui.canvases;
    board.onpointerdown({button:0,pointerId:1,clientX:400,clientY:280});
    board.onpointerup({pointerId:1,clientX:200,clientY:180});
    const alt=ui.fields['Image description for students'];
    alt.value='  Water level  ';
    alt.input();
};
const ui=setup();
await tick();
assert.deepEqual(ui.calls,[['cropPreview','2','work.pdf']]);
const save=ui.buttons['Use crop'];
assert.ok(save.disabled);
drag(ui);
assert.deepEqual(ui.canvases[1].draw.slice(1),[300,300,600,300,0,0,600,300]);
assert.equal(save.disabled,false);
await ui.buttons.Next.click();
assert.ok(save.disabled);
assert.ok(ui.buttons.Next.disabled);
assert.equal(ui.calls[1][1],'3');
drag(ui);
ui.buttons['Reset crop'].click();
assert.ok(save.disabled);
drag(ui);
ui.fail=true;
await save.click();
assert.deepEqual(ui.item,ui.original);
assert.ok(!ui.dialog.removed);
ui.fail=false;
await save.click();
assert.deepEqual(ui.calls.at(-1),['saveIllustration',null,'crop.png']);
assert.ok(ui.dialog.removed);
assert.equal(ui.applied,source);
assert.deepEqual(ui.item,{type:'multipart',worksheetImport:true,sourcePage:3,approved:false,verified:false,
    answerVerified:false,diagram:{id:'new',alt:'Water level'},parts:[{prompt:'a'},{prompt:'b'}]});
const canceled=setup();
await tick();
drag(canceled);
canceled.buttons.Cancel.click();
assert.deepEqual(canceled.item,canceled.original);
assert.equal(canceled.calls.length,1);
const stale=setup();
await tick();
drag(stale);
const pending=stale.buttons['Use crop'].click();
stale.active=false;
await pending;
assert.deepEqual(stale.item,stale.original);
console.log('Manual crop geometry, preview, page changes, reset, cancellation, retry, stale draft and approval checks passed');
