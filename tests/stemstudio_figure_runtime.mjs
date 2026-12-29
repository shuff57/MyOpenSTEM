// Offline. Pass the path of a local package. No web app or question files are used.
import assert from 'node:assert/strict';
import {execFileSync,spawnSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {studentEdits} from '../javascript/stemstudio-figure-preview.js';

const root=process.argv[2];
assert.ok(root,'Usage: node tests/stemstudio_figure_runtime.mjs RUNTIME_DIR');
const binary=resolve(root,'figures');
const studio=new URL('../img/studio/',import.meta.url);
const {figures,vershion}=JSON.parse(readFileSync(new URL('catalog.json',studio)));
assert.deepEqual(JSON.parse(readFileSync(resolve(root,'source.json'))),vershion);
const {contract}=vershion;
const options={env:{CHEAPIMPORT_CLIP_CHECK:'1'},maxBuffer:8*1024*1024,timeout:15000};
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
    const thumbnail=readFileSync(new URL(id+'.png',studio));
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

// An invalid request must fail before writing even a partial image to stdout.
for (const [id,params,token=contract] of [
    ['unknown-figure',{}],['lab-apparatus',{amount:10}],['lab-apparatus',{volume:51}],
    ['lab-apparatus',{volume:'2'}],['lab-apparatus',{instrument:'unknown'}],
    ['lab-apparatus',{show_answers:1}],['lab-apparatus',{},'old-contract'],
    ['volume-reading',{mag_marks:2.5}],['bar-chart',{title:'a'.repeat(501)}],
    ['bar-chart',{data:'x'.repeat(24001)}],['bar-chart',{data:'🌱'.repeat(20000)}],
    ['titration-curve',{curve_color:'invalid'}],['bar-chart',[]],['bar-chart','{'],
    ['coordinate-grid',{polygons:'A: 1,1 5,1'}],['geometry-diagram',{diagram:'{'}],
    ['coordinate-grid',{xmin:12,xmax:9}],['scatterplot',{axes_mode:'Manual',ymin:5,ymax:3}],
    ['scatterplot',{pts:'bad'}],
    ['molecular-structure',{source:'N',drawing:''}]
]) {
    const proc=spawnSync(binary,['render',id,token],{...options,input:typeof params==='string'?params:JSON.stringify(params)});
    assert.ifError(proc.error);
    assert.equal(proc.status,1,id+' expected rejection');
    assert.equal(proc.stdout.length,0,id+' no partial PNG');
}
console.log('Invalid settings, IDs, contracts and malformed drawings rejected');
