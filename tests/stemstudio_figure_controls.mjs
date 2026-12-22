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
let replacement,charges=0,saved,invalidated=false,notice;
const questions=[];
const liveCard=()=>({isConnected:true,dispatchEvent(){},addEventListener(){}});
globalThis.fetch=async()=>({ok:true,json:async()=>({figures:{...catalog},sections:[]})});
const editor=builder({
    renderDraft:()=>{},importMeter:()=>({begin(){},update(){charges++;}}),
    root:Object.assign(new EventTarget(),{dataset:{engine:'1',redraw:'1',root:''},querySelector:()=>({})}),
    byId:()=>new EventTarget(),node:()=>({appendChild(){},addEventListener(){},setAttribute(){},querySelector(){return null;},
        decode:async()=>{},showModal(){this.open=true;},close(){this.open=false;}}),state:{draft:{questions}},
    field:(_parent,label,value,change)=>{
        const input={value,change,parentElement:{}};
        controls.set(label,input);
        return input;
    },
    button:(label,_parent,click)=>{actions.set(label,click);return {dataset:{},focus(){},setAttribute(){}};},
    run:(_title,fn)=>fn(),api:async (name,payload)=>{
        if (name==='redrawCrop') {
            assert.deepEqual(payload,{id:original.id});
            return {usage:{},diagram:replacement};
        }
        assert.equal(name,'renderFigure');
        saved=structuredClone(payload);
        return {id:'studio-edited'};
    },
    message:(msg,error)=>{notice=msg;if (error && !msg.includes('not replaced')) assert.fail(msg);},
    invalidateDraft:()=>{invalidated=true;}
});
const figure={id:'studio-before',source:'spring',params:{picture:'Before and after',unloaded_length:'12 cm',loaded_length:'15 cm'}};
questions.push({type:'essay',diagram:figure});
editor.figureEditor(questions.at(-1),liveCard());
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
questions.push({type:'essay',diagram:grid});
const gridCard=liveCard();
editor.figureEditor(questions.at(-1),gridCard);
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

assert.ok(actions.has('Regenerate figure'));
// A draft redraw can detach just the card while keeping the same question.
polygon.change('C: 0,0 1,1 2,0');
const updating=actions.get('Apply figure changes')();
gridCard.isConnected=false;
assert.match(await updating,/not replaced/);
assert.equal(grid.params.polygons,edited);
questions.pop();
assert.match(await actions.get('Regenerate figure')(),/not replaced/);

const original={id:'studio-'+'a'.repeat(64),alt:'Question'};
const imported={type:'essay',worksheetImport:true,diagram:original,pin:{x:5,y:50}};
questions.push(imported);
let resets=0;
editor.figureEditor(imported,{isConnected:true,dispatchEvent:()=>{resets++;},addEventListener(){}});
const redraw=actions.get('Redraw crop with AI');
assert.match(await redraw(),/Original retained/);
assert.equal(imported.diagram,original);
assert.equal(resets,0);
replacement={id:'studio-'+'b'.repeat(64),source:'spring',params:{},alt:'Question'};
await redraw();
assert.equal(imported.diagram,original);
assert.equal(resets,0);
actions.get('Keep worksheet image')();
await redraw();
await new Promise(resolve=>setImmediate(resolve));
actions.get('Use redraw')();
assert.deepEqual(imported.diagram,{...replacement,originalCrop:original});
assert.equal(imported.pin,undefined);
assert.equal(resets,1);
await redraw();
assert.match(notice,/not replaced/);
assert.equal(charges,2,'Reopening and stale controls must not issue another request');

for (const instrument of ['Cylinder','Beaker','Burette','Balance','Thermometer']) {
    const active = ['mass','temperature','volume'].filter(k=>figureControlVisible('lab-apparatus',k,{instrument}));
    assert.deepEqual(active,[instrument==='Balance'?'mass':instrument==='Thermometer'?'temperature':'volume']);
}
for (const model of ['Reaction','Liquid level','Heat transfer']) {
    assert.equal(figureControlVisible('science-comparison','count',{model}),model==='Reaction');
    assert.equal(figureControlVisible('science-comparison','initial',{model}),model==='Liquid level');
}

const editable={id:'studio-geometry',source:'geometry-diagram',params:{diagram:JSON.stringify({
    nodes:{A:[1,2]},labels:[{text:'17 mm',at:[50,60]}],scales:[{start:1,end:50,level:15}]
})}};
questions.push({type:'essay',diagram:editable});
editor.figureEditor(questions.at(-1),liveCard());
await new Promise(resolve=>setImmediate(resolve));
controls.get('Liquid level 1').change('25');
controls.get('Diagram label 1').change('18 mm');
const jsonInput=controls.get(catalog['geometry-diagram'][3].diagram[0]);
const parsed=JSON.parse(jsonInput.value);
assert.equal(parsed.scales[0].level,25);
assert.equal(parsed.labels[0].text,'18 mm');
parsed.nodes.A=[18,42];
jsonInput.value=JSON.stringify(parsed);
jsonInput.change(jsonInput.value);
assert.equal(controls.get('Point X').value,18);
assert.equal(controls.get('Point Y').value,42);
controls.get('Diagram label 1').change('20 mm');
await actions.get('Apply figure changes')();
assert.deepEqual(JSON.parse(saved.params.diagram).nodes.A,[18,42]);
assert.equal(JSON.parse(editable.params.diagram).labels[0].text,'20 mm');
console.log('Diagram label and scale edits retained after advanced changes');
