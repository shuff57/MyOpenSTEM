// Offline. Pass the path of a local package. No web app or question files are used.
import assert from 'node:assert/strict';
import {execFileSync,spawnSync} from 'node:child_process';
import {mkdtempSync,readFileSync,readdirSync,rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join,resolve} from 'node:path';
import {studentEdits} from '../javascript/stemstudio-figure-preview.js';

const root=process.argv[2];
assert.ok(root,'Usage: node tests/stemstudio_figure_runtime.mjs RUNTIME_DIR');
const binary=resolve(root,'figures');
const studio=new URL('../img/studio/',import.meta.url);
const {figures,vershion,figureImages}=JSON.parse(readFileSync(new URL('catalog.json',studio)));
assert.deepEqual(JSON.parse(readFileSync(resolve(root,'source.json'))),vershion);
const {contract}=vershion;
const options={env:{CHEAPIMPORT_CLIP_CHECK:'1'},maxBuffer:8*1024*1024,timeout:15000};
execFileSync(binary,['verify',contract],options);
assert.equal(spawnSync(binary,['verify','different-contract'],options).status,1);
const engine=JSON.parse(execFileSync(binary,['catalog'],options));
assert.equal(engine.contract,contract);
assert.deepEqual(engine.figures.map(row=>row.id),Object.keys(figures).filter(id=>Object.keys(figures[id][3]).length));
const draw=(id,params,mode='render')=>execFileSync(binary,[mode,id,contract],{...options,input:JSON.stringify(params)});

let paired=0, parameters=0;
const failures=[];
for (const {id,student} of engine.figures) {
    const settings=figures[id][3];
    const defaults=Object.fromEntries(Object.entries(settings).map(([key,field])=>[key,field[3]]));
    parameters+=Object.keys(defaults).length;
    const thumbnail=readFileSync(new URL(figureImages[id]+'.png',studio));
    if (!thumbnail.equals(draw(id,{}))) failures.push(id+' thumbnail');
    if (!thumbnail.equals(draw(id,defaults))) failures.push(id+' explicit opening settings');
    if (student.length) {
        const hidden={...defaults,...studentEdits(id,settings,defaults)};
        const reference=draw(id,defaults,'student');
        if (!reference.equals(draw(id,hidden))) failures.push(id+' student copy');
        paired++;
    }
}
console.log(engine.figures.length+' PNGs, '+parameters+' explicit opening settings, '+paired+' student copies checked');
assert.deepEqual(failures,[]);
// Each axis can be marked independently, including on an unnumbered blank grid.
for (const style of ['Colour','Print']) {
    const axes={style,grid:'None',numbers:false};
    const grid=marks=>draw('coordinate-grid',{...axes,...marks});
    const legacy=grid({});
    assert.ok(legacy.equals(grid({x_tick_marks:false,y_tick_marks:false})));
    const x=grid({x_tick_marks:true});
    const y=grid({y_tick_marks:true});
    const both=grid({x_tick_marks:true,y_tick_marks:true});
    for (const [i,image] of [legacy,x,y,both].entries()) {
        for (const previous of [legacy,x,y].slice(0,i)) assert.ok(!image.equals(previous),style+' tick settings '+i);
    }
}
assert.ok(draw('scatterplot',{axes_mode:'Manual',pts:''}).length);
for (const id of ['scatterplot','residual-plot']) {
    const ordinary=draw(id,{pts:'6,8\n7,9\n8,12'});
    assert.deepEqual(draw(id,{pts:'Hours,Score\n6,8\n7,9\n8,12'}),ordinary);
    if (id==='scatterplot') assert.deepEqual(draw(id,{pts:'x,y\n(6,8), (7,9), (8,12)'}),ordinary);
}

// An invalid request must fail before writing a partial image or label file.
const invalid=[
    ['unknown-figure',{}],['lab-apparatus',{amount:10}],['lab-apparatus',{volume:51}],
    ['lab-apparatus',{volume:'2'}],['lab-apparatus',{instrument:'unknown'}],
    ['lab-apparatus',{show_answers:1}],['lab-apparatus',{},'old-contract'],
    ['volume-reading',{mag_marks:2.5}],['bar-chart',{title:'a'.repeat(501)}],
    ['bar-chart',{data:'x'.repeat(24001)}],['bar-chart',{data:'🌱'.repeat(20000)}],
    ['titration-curve',{curve_color:'invalid'}],['bar-chart',[]],['bar-chart','{'],
    ['coordinate-grid',{x_tick_marks:'true'}],['coordinate-grid',{y_tick_marks:1}],
    ['coordinate-grid',{polygons:'A: 1,1 5,1'}],['geometry-diagram',{diagram:'{'}],
    ['coordinate-grid',{xmin:12,xmax:9}],['scatterplot',{axes_mode:'Manual',ymin:5,ymax:3}],
    ['scatterplot',{pts:'bad'}],['scatterplot',{pts:'6,8\n9,broken'}],
    ['scatterplot',{pts:'6,broken\n9,3'}],['scatterplot',{pts:'x,y\n5,2\n7,a'}],
    ['scatterplot',{pts:'x,y\n(1,2), (2,3,4)'}],['scatterplot',{pts:'1,2\n'.repeat(5001)}],
    ['residual-plot',{pts:'6,8\n7,9\n9,broken'}],['bar-chart',{data:'Red, twelve\nBlue, 3'}],
    ['residual-plot',{pts:'1,2'}],['residual-plot',{pts:'1,2\n1,3'}],
    ['residual-plot',{pts:'0.1,2\n0.1,3\n0.1,4'}],
    ['scatterplot',{axes_mode:'Manual',pts:'1,2\n20,3'}],
    ['scatterplot',{x_to:'10',pts:'1,2\n20,3'}],
    ['histogram',{data:''}],['stem-and-leaf',{data:''}],
    ['graph-diagram',{spec:'?'}],['tree-diagram',{values:''}],['logic-circuit',{spec:'?'}],
    ['energy-pyramid',{levels:'not data'}],['action-potential',{resting:'bad'}],
    ['soil-texture',{sand:'90',silt:'20',clay:'40'}],['cell-cycle',{g1:'?'}],
    ['molecular-structure',{source:'N',drawing:''}]
];
const cwd=mkdtempSync(join(tmpdir(),'studio-invalid-'));
let rejected=0;
try {
    for (const [id,params,token=contract] of invalid) {
        for (const mode of id==='scatterplot'?['render','preview','student']:['render']) {
            const input=typeof params==='string'?params:JSON.stringify(params);
            const proc=spawnSync(binary,[mode,id,token],{...options,cwd,input});
            assert.ifError(proc.error);
            assert.equal(proc.status,1,mode+' '+id+' expected rejection');
            assert.equal(proc.stdout.length,0,mode+' '+id+' no partial PNG');
            if (id==='scatterplot' && params.pts==='1,2\n20,3') {
                assert.match(proc.stderr.toString(),/include every point/);
            }
            rejected++;
        }
    }
    assert.deepEqual(readdirSync(cwd),[],'Invalid previews must not leave label overrides');
} finally {
    rmSync(cwd,{recursive:true,force:true});
}
console.log(rejected+' invalid settings, IDs, contracts and malformed drawings rejected');
