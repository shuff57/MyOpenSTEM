import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {setTimeout as wait} from 'node:timers/promises';
import {fileURLToPath} from 'node:url';
import {matchesFigure,studentEdits,previewQueue} from '../javascript/stemstudio-figure-preview.js';
execFileSync('python3',['-B',fileURLToPath(new URL('../util/studio_figures.py',import.meta.url)),'check'],{stdio:'inherit'});
const lock=JSON.parse(readFileSync(new URL('../img/studio/vershion.lock.json',import.meta.url)));
const {figures,figureImages}=JSON.parse(readFileSync(new URL('../img/studio/catalog.json',import.meta.url)));
function score(id,query) {
    const [title,subject,description,params]=figures[id];
    return matchesFigure({id,title,subject,description},params,query);
}
assert.ok(score('cell-diagram','plant cell'));
assert.ok(score('lab-apparatus','burette'));
assert.ok(score('coordinate-grid','Coordinate grid'));
assert.ok(score('volume-reading','volume-reading')>score('lab-apparatus','volume reading'));
assert.equal(score('cell-diagram','no_such_thing'),0);
const {prepareFigureCatalog,figureDisplayLabels,figureInput}=await import('../javascript/stemstudio-figure-controls.js');
prepareFigureCatalog(figures,figureImages);
assert.throws(()=>prepareFigureCatalog(figures,{...figureImages,spring:'spring'}));
assert.throws(()=>prepareFigureCatalog({old:['','','',{size:['Size','integer','1..2',1]}]}));
assert.equal(figureDisplayLabels(figures['titration-curve'][3]).molarity,'Acid molarity (M)');
assert.equal(figureDisplayLabels(figures['titration-curve'][3],{}).molarity,'Analyte molarity (M)');
assert.equal(figureDisplayLabels(figures['inclined-plane'][3]).fric_lab,'Friction label');
assert.deepEqual([...figureInput(['A','choice','',0,{options:['10','1','A | B']}]).choices.keys()],['10','1','A | B']);
assert.equal(figures['cell-diagram'][3].cell[3],'Plant cell');
assert.equal(figures['coordinate-grid'][3].equations[3],'');
assert.equal(figures['volume-reading'][3].mag_show[3],'Instrument and magnifier');
const changes=(id,values)=>studentEdits(id,figures[id][3],values);
assert.deepEqual(changes('cell-diagram'),{show_answers:false});
assert.deepEqual(changes('cell-diagram',{show_answers:false}),{});
assert.deepEqual(changes('volume-reading',{answer:true}),{answer:false});
assert.deepEqual(changes('micropipette-reading',{answer:true}),{answer:false});
assert.deepEqual(changes('bohr-model',{nucleus:'Balls',empty:false}),{nucleus:'Blank',empty:true});
assert.deepEqual(changes('pedigree',{genotypes:'Answers',answer:true}),{genotypes:'Blanks',answer:false});
assert.deepEqual(changes('punnett-square',{filled:true,geno_ratio_style:'Shown',pheno_ratio_style:'None'}),
    {filled:false,geno_ratio_style:'Blank line'});
for (const id of ['periodic-table','pedigree','stem-and-leaf','music-staff']) {
    assert.ok(!('key' in changes(id,{key:true})),id+' legend is not an answer key');
}
for (const [id,[,,,settings]] of Object.entries(figures)) {
    const edits=changes(id);
    assert.deepEqual(changes(id,edits),{},id+' should stop suggesting student edits after applying them');
    for (const [key,value] of Object.entries(edits)) {
        const [,type,,,meta]=settings[key];
        if (type==='bool') assert.equal(typeof value,'boolean');
        else assert.ok(type==='choice' && meta.options.includes(value),id+' '+key+' '+value);
    }
}
// Stale, skipped, failed and cancelled renders must never replace the latest edit.
const starts=[],finished=[],failures=[],requests=[];
const q=previewQueue(value=>new Promise((resolve,reject)=>{
    starts.push(value);
    requests.push({resolve,reject});
}),value=>finished.push(value),error=>failures.push(error.message),0);
q.schedule('a');
q.schedule('b');
await wait(10);
q.schedule('c');
await wait(10);
q.schedule('d');
await wait(10);
assert.deepEqual(starts,['b']);
requests[0].resolve('b');
await wait(10);
assert.deepEqual(starts,['b','d']);
assert.deepEqual(finished,[]);
requests[1].resolve('d');
await wait(10);
assert.deepEqual(finished,['d']);
q.schedule('e');
await wait(10);
q.cancel();
requests[2].reject(new Error('ignored'));
await wait(10);
assert.deepEqual(failures,[]);
q.schedule('f');
await wait(10);
requests[3].reject(new Error('show'));
await wait(10);
assert.deepEqual(failures,['show']);
console.log('Catalog search, student controls and isolated preview queue passed');

const {readFigureSpec}=await import('../javascript/stemstudio-figure-preview.js');
const parse=spec=>readFigureSpec(JSON.stringify(spec),figures);
assert.deepEqual(parse({id:'cell-diagram',params:{cell:'Animal cell'},views:[{}],verified:true,answer:9}),
    {id:'cell-diagram',params:{cell:'Animal cell'},hasViews:true});
assert.deepEqual(parse({id:'dot-plot',params:{dot_layout:true}}).params,{});
for (const invalid of [
    null,{}, {id:'cell-diagram',params:[]}, {id:'plant-cell-3d'}, {id:'toString',params:{}},
    {id:'unknown',params:{}}, {id:'cell-diagram',params:{cell:'Imaginary'}},
    {id:'geometry-diagram',params:{diagram:'{}]'}},{id:'geometry-diagram',params:{diagram:'null'}},
    {id:'cell-diagram',params:{show_answers:'true'}}, {id:'cell-diagram',params:{foo:2}},
    {id:'volume-reading',params:{reading:-1}}, {id:'volume-reading',params:{mag_marks:2.5}},
    {id:'volume-reading',params:{reading:'5'}},{id:'dot-plot',params:{dot_layout:false}}
]) assert.throws(()=>parse(invalid));
assert.throws(()=>readFigureSpec('{"id":"cell-diagram","params":{"__proto__":"x"}}',figures));
const ids=[];
for (const [id,[,,,params]] of Object.entries(figures)) {
    if (!Object.keys(params).length) continue;
    const values=Object.fromEntries(Object.entries(params).map(([key,meta])=>[key,meta[3]]));
    assert.deepEqual(parse({id,params:values}).params,values,id);
    const labels=Object.values(figureDisplayLabels(params));
    assert.ok(labels.every(label=>label.trim().length),id+' blank labels');
    assert.equal(new Set(labels).size,labels.length,id+' duplicate captions');
    for (const param of Object.values(params)) {
        const [,kind,,,meta]=param, input=figureInput(param);
        if (kind==='choice') assert.deepEqual([...input.choices.keys()],meta.options);
        if (kind==='multiline') assert.ok(input.rows>1);
        if (kind==='number' || kind==='integer') {
            assert.deepEqual([input.min,input.max,input.step],[meta.min,meta.max,kind==='integer'?1:'any']);
        }
    }
    ids.push(id);
}
assert.deepEqual(ids,Object.keys(lock.ids));
const count=ids.length;
console.log(count+' editable opening specs accepted');

// With a trusted local bookSHelf build, also compare every opening value and
// every paired student drawing against the WASM renderer. Pass its web folder:
// FIGURE_LAB_WEB=.../web node tests/stemstudio_figure_preview.mjs
if (process.env.FIGURE_LAB_WEB) {
    const base=process.env.FIGURE_LAB_WEB+'/figure_lab';
    const bindings=readFileSync(base+'.js','utf8')+'\nexport default wasm_bindgen;';
    const {default:engine}=await import('data:text/javascript;base64,'+Buffer.from(bindings).toString('base64'));
    engine.initSync({module:readFileSync(base+'_bg.wasm')});
    const catalog=JSON.parse(engine.catalog());
    assert.equal(catalog.length,count);
    const visible=svg=>svg.replace(/<svg[^>]*>/g,'').replace(/<(title|desc)>.*?<\/\1>/gs,'');
    let pairs=0;
    for (const {id,paired} of catalog) {
        const draw=(params,mode)=>JSON.parse(engine.draw(id,params?JSON.stringify(params):'',mode,''));
        const {params}=parse({id,params:draw(null,'edit').params});
        const settings=figures[id][3];
        const controls=Object.fromEntries(Object.entries(settings).map(([k,d])=>[k,d[3]]));
        assert.deepEqual(controls,params,id+' opening state differs from the renderer');
        if (paired) {
            const edited={...params,...changes(id,params)};
            assert.equal(visible(draw(edited,'edit').svg),visible(draw(params,'student').svg),id+' student drawing differs');
            pairs++;
        }
    }
    console.log(count+' opening states and '+pairs+' student drawings agree with Figure Studio');
}
