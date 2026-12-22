import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {setTimeout as wait} from 'node:timers/promises';
import {matchesFigure,studentEdits,previewQueue} from '../javascript/stemstudio-figure-preview.js';
const {figures}=JSON.parse(readFileSync(new URL('../img/studio/catalog.json',import.meta.url)));
function score(id,query) {
    const [title,subject,description,params]=figures[id];
    return matchesFigure({id,title,subject,description},params,query);
}
assert.ok(score('cell-diagram','plant cell'));
assert.ok(score('lab-apparatus','burette'));
assert.ok(score('coordinate-grid','Coordinate grid'));
assert.ok(score('volume-reading','volume-reading')>score('lab-apparatus','volume reading'));
assert.equal(score('cell-diagram','no_such_thing'),0);
const {prepareFigureCatalog}=await import('../javascript/stemstudio-figure-controls.js');
prepareFigureCatalog(figures);
assert.equal(figures['cell-diagram'][3].cell[3],'Plant cell');
assert.equal(figures['coordinate-grid'][3].equations[3],'');
assert.equal(figures['volume-reading'][3].mag_show[3],'Instrument and magnifier');
const changes=(id,values)=>studentEdits(id,figures[id][3],values);
assert.deepEqual(changes('cell-diagram'),{show_answers:false});
assert.deepEqual(changes('cell-diagram',{show_answers:false}),{});
assert.deepEqual(changes('volume-reading',{answer:true}),{answer:false});
assert.deepEqual(changes('micropipette-reading',{answer:true}),{answer:false});
assert.deepEqual(changes('osmosis'),{tri_each:'Starts',lab_tonic:'None',lab_result:'None',
    arr_water:'None',arr_solute:'None',answer_key:false,show_answers:false});
for (const show of ['Result','Both']) {
    const edits=changes('osmosis',{show,lab_tonic:'Blank',arr_water:'Blank boxes',key:true,lab_conc:'Text',s1_in:2.1});
    assert.equal(edits.show,'Start');
    for (const field of ['lab_tonic','arr_water','key','lab_conc','s1_in']) assert.ok(!Object.hasOwn(edits,field));
}
assert.deepEqual(changes('bohr-model',{nucleus:'Balls',empty:false}),{nucleus:'Blank',empty:true});
assert.deepEqual(changes('pedigree',{genotypes:'Answers',answer:true}),{genotypes:'Blanks',answer:false});
assert.deepEqual(changes('punnett-square',{filled:true,geno_ratio_style:'Shown',pheno_ratio_style:'Hidden'}),
    {filled:false,geno_ratio_style:'Blank line'});
const hiddenRatios={geno_ratio_style:'Blank line',pheno_ratio_style:'Blank line'};
const guidedSquare={cells:'Some blank',blank_cells:'1, 4',filled:true,cell_phenotype:true,
    shading:'Each phenotype, with a key'};
for (const values of [guidedSquare,{cells:'Some blank'},{cells:'Blank'},
    {cells:'Some blank',blank_cells:'2;3'},{cross:'Dihybrid',cells:'Some blank',blank_cells:'5 16'}]) {
    assert.deepEqual(changes('punnett-square',values),hiddenRatios,'Keep the teacher’s given cells');
    assert.deepEqual(changes('punnett-square',{...values,...hiddenRatios}),{});
}
for (const blank_cells of ['', '0', '1\n4', '5', '23', 'invalid']) {
    assert.deepEqual(changes('punnett-square',{cells:'Some blank',blank_cells}),{filled:false,...hiddenRatios},
        'The drawing would otherwise show every answer');
}
assert.deepEqual(changes('phase-diagram'),{lab_curves:'Off',show_answers:false});
for (const isobar_labels of ['Names','Temperatures']) {
    const values={isobar_labels,show_answers:false,p_line:1,chart_title:'Reading a phase diagram'};
    const edits=changes('phase-diagram',values);
    assert.deepEqual(edits,{lab_curves:'Off',isobar_labels:'Blank lines'});
    assert.deepEqual(changes('phase-diagram',{...values,...edits}),{});
}
for (const lab_curves of ['Letters','Blank for students','Off']) {
    assert.deepEqual(changes('phase-diagram',{lab_curves,isobar_labels:'Letters'}),{show_answers:false});
}
assert.deepEqual(changes('phase-diagram',{isobar:false,isobar_labels:'Names'}),{show_answers:false});
assert.deepEqual(changes('phase-diagram',{isobar:false,isotherm:true,isobar_labels:'Names'}),
    {lab_curves:'Off',show_answers:false});
for (const id of ['periodic-table','pedigree','stem-and-leaf','music-staff']) {
    assert.ok(!('key' in changes(id,{key:true})),id+' legend is not an answer key');
}
for (const [id,[,,,settings]] of Object.entries(figures)) {
    const edits=changes(id);
    assert.deepEqual(changes(id,edits),{},id+' should stop suggesting student edits after applying them');
    for (const [key,value] of Object.entries(edits)) {
        const [,type,range]=settings[key];
        if (type==='bool') assert.equal(typeof value,'boolean');
        else assert.ok(type==='choice' && range.split(' | ').includes(value),id+' '+key+' '+value);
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
let count=0;
for (const [id,[,,,params]] of Object.entries(figures)) {
    if (!Object.keys(params).length) continue;
    const values=Object.fromEntries(Object.entries(params).map(([key,meta])=>[key,meta[3]]));
    assert.deepEqual(parse({id,params:values}).params,values,id);
    count++;
}
assert.equal(count,221);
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
    // These Studio controls suppress labels left by the bundled student mode.
    // Keep the reference independent of studentEdits, including if a future
    // renderer incorporates these changes itself.
    const extraControls={
        osmosis:{tri_each:'Starts',lab_tonic:'None',lab_result:'None',arr_water:'None',arr_solute:'None'},
        'phase-diagram':{lab_curves:'Off'},
    };
    let pairs=0,adjusted=0;
    for (const {id,paired} of catalog) {
        const draw=(params,mode)=>JSON.parse(engine.draw(id,params?JSON.stringify(params):'',mode,''));
        const {params}=parse({id,params:draw(null,'edit').params});
        const settings=figures[id][3];
        const controls=Object.fromEntries(Object.entries(settings).map(([k,d])=>[k,d[3]]));
        assert.deepEqual(controls,params,id+' opening state differs from the renderer');
        if (paired) {
            function compare(values,override,mode='student') {
                const actual=visible(draw({...values,...changes(id,values)},'edit').svg);
                const reference=visible(draw(values,'student').svg);
                if (actual===reference) return;
                assert.ok(override,id+' student drawing differs');
                assert.equal(actual,visible(draw({...values,...override},mode).svg),id+' student adjustment differs');
                adjusted++;
            }
            compare(params,extraControls[id]);
            if (id==='punnett-square') {
                // The original student mode always blanks every cell. Verify
                // the given cells against a drawing with only its ratios blank.
                compare({...params,...guidedSquare},hiddenRatios,'edit');
            }
            pairs++;
        }
    }
    console.log(count+' opening states and '+pairs+' student pairs checked with Figure Studio ('+adjusted+' Studio adjustments)');
}
