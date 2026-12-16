import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {prepareFigureControls,figureControlVisible} from '../javascript/stemstudio-figure-controls.js';
const catalog=JSON.parse(readFileSync(new URL('../img/studio/catalog.json',import.meta.url))).figures;
for (const key of ['unloaded_length','loaded_length','no_load_label']) {
    assert.equal(catalog.spring[3][key][1],'text');
    assert.ok(figureControlVisible('spring',key,{}));
    assert.ok(!figureControlVisible('spring',key,{picture:'One spring'}));
}
for (const key of ['clock_hours','connect_points','circle_point']) assert.ok(catalog.scatterplot[3][key]);
const plot={axes_mode:'Manual',x_from:'0',x_to:'250',x_count_by:'10',y_from:'0',y_to:'6',y_count_by:'0.25'};
prepareFigureControls('scatterplot',plot);
assert.deepEqual([plot.xmin,plot.xmax,plot.xstep,plot.ymin,plot.ymax,plot.ystep],[0,250,10,0,6,.25]);
plot.xmax=300;
prepareFigureControls('scatterplot',plot);
assert.equal(plot.xmax,300);
assert.ok(!figureControlVisible('scatterplot','x_from',plot));
assert.ok(figureControlVisible('scatterplot','xmax',plot));
plot.axes_mode='Automatic';
assert.ok(figureControlVisible('scatterplot','x_from',plot));
assert.ok(!figureControlVisible('scatterplot','xmax',plot));
assert.ok(figureControlVisible('coordinate-grid','xmax',plot));
for (const bad of ['',' ','NaN','0','-1']) {
    const v={axes_mode:'Manual',x_from:'0',x_to:'10',x_count_by:bad};
    prepareFigureControls('scatterplot',v);
    assert.ok(!Object.hasOwn(v,'xstep'));
}
console.log('Figure controls passed');

// Exercise the actual editor's asynchronous catalog, change handlers and save payload.
const {builder}=await import('../javascript/stemstudio-builder.js');
const controls=new Map(),actions=new Map();
let saved,invalidated=false;
globalThis.fetch=async()=>({ok:true,json:async()=>({figures:catalog})});
const editor=builder({
    root:{dataset:{engine:'1',root:''},querySelector:()=>({})},
    byId:()=>({}),node:()=>({}),state:{},
    field:(_parent,label,value,change)=>{
        const input={value,change,parentElement:{}};
        controls.set(label,input);
        return input;
    },
    button:(label,_parent,click)=>actions.set(label,click),
    run:(_title,fn)=>fn(),api:async (name,payload)=>{
        assert.equal(name,'renderFigure');
        saved=structuredClone(payload);
        return {id:'studio-edited'};
    },
    message:msg=>assert.fail(msg),invalidateDraft:()=>{invalidated=true;}
});
const figure={id:'studio-before',source:'spring',params:{picture:'Before and after',unloaded_length:'12 cm',loaded_length:'15 cm'}};
editor.figureEditor({type:'essay',diagram:figure},{dispatchEvent:()=>{}});
await new Promise(resolve=>setImmediate(resolve));
const loaded=controls.get(catalog.spring[3].loaded_length[0]);
assert.equal(loaded.value,'15 cm');
loaded.change('16 cm');
controls.get('Positions').change('One spring');
assert.ok(loaded.parentElement.hidden);
controls.get('Positions').change('Before and after');
assert.ok(!loaded.parentElement.hidden);
await actions.get('Apply figure changes')();
assert.equal(saved.params.unloaded_length,'12 cm');
assert.equal(saved.params.loaded_length,'16 cm');
assert.equal(figure.params.loaded_length,'16 cm');
assert.equal(figure.id,'studio-edited');
assert.ok(invalidated);
console.log('Teacher figure editor save payload passed');

const shapes=catalog['coordinate-grid'][3];
assert.equal(shapes.polygons[1],'multiline');
assert.equal(shapes.shape_fill[1],'bool');
const grid={id:'studio-original',source:'coordinate-grid',params:{equations:'',polygons:'A: 0,0 1,1 2,0',show_answers:false}};
editor.figureEditor({type:'essay',diagram:grid},{dispatchEvent:()=>{}});
await new Promise(resolve=>setImmediate(resolve));
const polygon=controls.get(shapes.polygons[0]);
assert.equal(polygon.value,grid.params.polygons);
assert.ok(!polygon.parentElement.hidden);
const edited=polygon.value+'\nB: -1,1 -2,2 -3,1';
polygon.change(edited);
const fill=controls.get(shapes.shape_fill[0]);
controls.get(shapes.shape_shade[0]).change(true);
assert.ok(fill.parentElement.hidden);
controls.get(shapes.shape_shade[0]).change(false);
assert.ok(!fill.parentElement.hidden);
fill.change(false);
assert.ok(!figureControlVisible('scatterplot','break_x',{axes_mode:'Manual',xmin:0}));
assert.ok(figureControlVisible('scatterplot','break_y',{axes_mode:'Manual',ymin:10}));
assert.ok(!figureControlVisible('scatterplot','break_y',{axis_style:'None',y_from:'10'}));
await actions.get('Apply figure changes')();
assert.equal(saved.params.polygons,edited);
assert.equal(saved.params.shape_fill,false);
assert.equal(saved.params.show_answers,false);
assert.equal(grid.params.polygons,edited);
console.log('Closed shapes retained in student-mode editor');
