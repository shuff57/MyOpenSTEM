// Optional arguments: check_editor.py output and check_construction.py output.
import assert from 'node:assert/strict';
import {existsSync,readFileSync} from 'node:fs';
import {spawnSync} from 'node:child_process';
import {plottingCopy} from '../javascript/stemstudio-plot-copy.js';
import {readActivity} from '../javascript/stemstudio-activities.js';
import {join} from 'node:path';

const file = data => new Blob([JSON.stringify(data)]);
const base = {title:'Leaf cell',prompt:'Choose a part',format:'figure-activity-1',type:'plantcell',
    targets:['nucleus'],partial:false};
const unexpected = () => assert.fail('No upload expected');
const triangle={title:'Triangle',prompt:'Move B',points:1,format:'figure-activity-3',type:'figuretriangle',
    triangle:{base:10,offset:5,height:7},solution:{offset:3,height:4},criteria:[{measure:'area',weight:1,tolerance:.1}],
    partial:true,showMeasurements:false};
const {format:version,...details}=triangle;
assert.deepEqual(await readActivity(file(triangle),unexpected),details);
for (const patch of [{format:base.format},{criteria:[]},{criteria:[...triangle.criteria,...triangle.criteria]},
    {control:'bad'},{solution:{offset:-11,height:2}},{triangle:{...triangle.triangle,height:0.001}},
    {partial:1},{showMeasurements:'false'},{points:0},{points:2},{verified:true},{prompt:' '}])
    await assert.rejects(readActivity(file({...triangle,...patch}),unexpected),/starting triangle/);
if (process.argv[3]) {
    const spec=JSON.parse(readFileSync(join(process.argv[3],'geometry-diagram-construction.activity.json'),'utf8'));
    const item=await readActivity(file(spec),unexpected);
    const result=spawnSync(process.env.PHP_BIN || 'php',['tests/stemstudio_activity_roundtrip.php'],
        {input:JSON.stringify({item,uploads:[]}),encoding:'utf8'});
    assert.equal(result.status,0,result.stderr+result.stdout);
    console.log(result.stdout.trim());
}
const plot={format:'figure-activity-5',type:'figurepoints',title:'Sample sites',points:1,
    prompt:'Plot P and Q.',labels:'PQ',targets:[[0,0,1],[-4,3,2]],min:-5,max:5,scoring:'axis'};
const {format:plotFormat,...plotItem}=plot;
assert.deepEqual(await readActivity(file(plot),unexpected),plotItem);
for (const patch of [{format:'figure-activity-4'},{labels:'PP'},{labels:'Q'},{labels:'pQ'},{scoring:'partial'},
    {targets:[[1,2,1],[1,2,0]]},{min:0},{min:-4},{max:11},{points:2},{verified:true},{prompt:''}])
    await assert.rejects(readActivity(file({...plot,...patch}),unexpected),/Check each point/);
const printed={type:'essay',worksheetImport:true,referenceKey:'P(3,3)',prompt:'Workout\nPlot the points:\n(a) P $(0,0)$\n(b) Q (−4,3)'};
assert.deepEqual(plottingCopy(printed).targets,[[0,0,1],[-4,3,1]]);
for (const bad of ['(a) P (1,2)\n(c) R (2,3)','P (3,2)\nP (1,1)','P (11,0)','P (3.5,2)',
    'P (1,2)\nJoin P to Q.','P (1,2)$','(a) P (2,3)\nQ (3,3)\nNow find the slope.'])
    assert.equal(plottingCopy({...printed,prompt:'Plot the points:\n'+bad}),undefined);
if (process.argv[5]) {
    const item=await readActivity(new Blob([readFileSync(join(process.argv[5],'coordinate-grid-points.activity.json'))]),unexpected);
    const result=spawnSync(process.env.PHP_BIN || 'php',['tests/stemstudio_activity_roundtrip.php'],
        {input:JSON.stringify({item,uploads:[]}),encoding:'utf8'});
    assert.equal(result.status,0,result.stderr+result.stdout);
    console.log(result.stdout.trim());
}
const grid={type:'figuregrid',format:'figure-activity-4',title:'Garden',prompt:'Reshape the bed',points:1,
    grid:[3,7,8,13,13,3],solution:[3,8,8,13,13,3],partial:true,showMeasurements:false,
    criteria:[{measure:'area',weight:3,tolerance:0},{measure:'perimeter',weight:1,tolerance:0}]};
const {format:gridFormat,...gridItem}=grid;
assert.deepEqual(await readActivity(file(grid),unexpected),gridItem);
for (const patch of [{grid:[1,2,3,2]},{solution:[3,8,8,13,13,9]},{solution:[2,8,8,4,0,1]},
    {format:version},{criteria:[grid.criteria[0],grid.criteria[0]]},{criteria:[{...grid.criteria[0],weight:0}]},
    {criteria:[{...grid.criteria[0],tolerance:0.5}]},{showMeasurements:null},{points:2},{answerSeal:'bad'}])
    await assert.rejects(readActivity(file({...grid,...patch}),unexpected),/grid outlines/);
if (process.argv[4]) {
    const item=await readActivity(new Blob([readFileSync(join(process.argv[4],'geometry-diagram-grid.activity.json'))]),unexpected);
    const result=spawnSync(process.env.PHP_BIN || 'php',['tests/stemstudio_activity_roundtrip.php'],
        {input:JSON.stringify({item,uploads:[]}),encoding:'utf8'});
    assert.equal(result.status,0,result.stderr+result.stdout);
    console.log(result.stdout.trim());
}
const cell=await readActivity(file({...base,verified:true,control:'not allowed'}),unexpected);
assert.deepEqual(cell,{title:base.title,prompt:base.prompt,points:1,type:'plantcell',targets:base.targets,partial:false});
const weighted={...base,targets:['nucleus','chloroplast'],partial:true,partWeights:{chloroplast:3,nucleus:1}};
const v2='figure-activity-2';
await assert.rejects(readActivity(file({...base,format:v2,targets:weighted.targets,partial:true}),unexpected));
for (const format of [base.format,v2]) {
    for (const partWeights of [weighted.partWeights,{nucleus:100,chloroplast:1}]) {
        const item=await readActivity(file({...weighted,format,partWeights,verified:true,control:'not allowed'}),unexpected);
        assert.deepEqual(item,{...cell,targets:weighted.targets,partial:true,partWeights});
    }
    for (const patch of [{partial:false},{partial:1},{partial:undefined},{targets:['nucleus'],partWeights:{nucleus:1}},
        {targets:['wall','nucleus']},{targets:['nucleus','nucleus']},
        ...[null,false,'3',[],[1,3],{},{nucleus:3},{nucleus:3,wall:1},{...weighted.partWeights,wall:1},
            ...[true,'3',null,0,-1,.5,101,[],{}].map(nucleus=>({chloroplast:3,nucleus}))].map(partWeights=>({partWeights}))]) {
        await assert.rejects(readActivity(file({...weighted,format,...patch}),unexpected),/shares/);
    }
}
for (const patch of [{targets:[]},{targets:['wall','wall']},{targets:['constructor']},{partial:1},
    {type:'number'},{format:'legacy'},{type:'figureviews',views:[]},{prompt:''}]) {
    await assert.rejects(readActivity(file({...base,...patch}),unexpected));
}
const png='data:image/png;base64,' + readFileSync(new URL('../img/studio/cell-diagram.png',import.meta.url)).toString('base64');
const damaged=Buffer.from(png.slice(22),'base64');
damaged[damaged.indexOf('IDAT')+4] ^= 1;
const targetImage = {png,alt:'A cell in cross-section'};
const zone = {x:0,y:100,rx:1,ry:50,credit:100};
const target = {type:'figuretarget',format:base.format,title:base.title,prompt:base.prompt,points:1,targetImage,zones:[zone]};
const rectangle = {...zone,x:42,y:55,rx:4,ry:7,shape:'rectangle'};
let calls=0;
const id='studio-'+'a'.repeat(64);
const upload = async (action,data)=>{
    calls++;
    assert.equal(action,'saveIllustration');
    assert.deepEqual([...data.keys()],['file']);
    const image=data.get('file');
    assert.equal(image.type,'image/png');
    assert.equal(Buffer.from(await image.arrayBuffer()).toString('base64'), png.slice(22));
    return {id};
};
for (const patch of [
    {points:0},{points:2},{points:'1'},{points:undefined},{id},{type:'target'},{verified:true},{approved:true},
    {answer:'1,2'},{control:'ignored'},{slider:false},{views:[]},{targetImage:null},{targetImage:{id,alt:'grid'}},
    ...[{id},{alt:'  '},{alt:'a'.repeat(501)},{url:'other'},{png:'data:text/html,unsafe'},
        {png:png.slice(0,22)+damaged.toString('base64')},{png:png.slice(0,42)},{png:png.slice(0,-44)},{png:png+'!!!!'}].map(p=>({targetImage:{...targetImage,...p}})),
    {zones:[]},{zones:[null]},{zones:{}},{zones:Array(9).fill(zone)},{zones:[{...zone,credit:99}]},
    ...[{x:1.5},{x:101},{x:-1},{y:undefined},{y:-1},{y:101},{rx:'1'},{rx:0},{ry:-1},{rx:51},{ry:51},
        {credit:0},{credit:101},{credit:0.5},{credit:false},{label:'secret'},{id}].map(p=>({zones:[zone,{...zone,...p}]}))
]) await assert.rejects(readActivity(file({...target,...patch}),upload));
for (const format of [base.format,v2]) {
    for (const patch of [{shape:'oval'},{shape:'circle'},{shape:'Rectangle'},{shape:null},{shape:[]},
        {angle:0},{label:'secret'},{rx:0},{ry:51},{credit:'40'},{x:0.5}]) {
        await assert.rejects(readActivity(file({...target,format,zones:[rectangle,{...rectangle,...patch}]}),upload));
    }
}
await assert.rejects(readActivity(file({...target,zones:[zone,rectangle]}),upload));
await assert.rejects(readActivity(file({...target,format:v2}),upload));
await assert.rejects(readActivity(file({...target,format:v2,zones:[rectangle],partWeights:weighted.partWeights}),upload));
assert.equal(calls,0,'Invalid targets must be rejected before upload');
for (const count of [1,8]) {
    const zones=Array.from({length:count},(_,i)=>i?{x:100,y:0,rx:50,ry:1,credit:i}:zone);
    const item=await readActivity(file({...target,zones}),upload);
    assert.deepEqual(item,{type:target.type,title:target.title,prompt:target.prompt,points:1,
        targetImage:{alt:targetImage.alt,id},zones});
}
assert.equal(calls,2);
for (const zones of [[rectangle],[zone,{...rectangle,credit:40}],[rectangle,{...zone,credit:40}]]) {
    const item=await readActivity(file({...target,format:v2,zones}),upload);
    assert.deepEqual(item.zones,zones);
}
assert.equal(calls,5);
for (const badId of ['cell-diagram',[id],id+'.png',null]) {
    await assert.rejects(readActivity(file(target),()=>({id:badId})),/upload/);
}
const question={...base,type:'figureviews',views:[{credit:0,alt:'cell',png},{credit:100,alt:'leaf',png}]};
for (const field of [{id:'leaf-cross-section'},{source:'cell-diagram'},{params:{show_answers:false}},
    {show_answers:false},{answer_key:false},{mode:'student'},{targetImage:{png}},{diagram:{png}}]) {
    await assert.rejects(readActivity(file({...question,...field}),unexpected),/student drawings/);
    const views=[{...question.views[0],...field},question.views[1]];
    await assert.rejects(readActivity(file({...question,views}),unexpected),/student drawings/);
}
for (const activity of [question,target]) {
    await assert.rejects(readActivity(file({...activity,partWeights:weighted.partWeights}),unexpected),/shares/);
    await assert.rejects(readActivity(file({...activity,format:v2}),unexpected),/graded activity/);
    await assert.rejects(readActivity(file({...activity,format:v2,partWeights:weighted.partWeights}),unexpected),/graded activity/);
}
for (const patch of [{credit:100},{credit:-1},{credit:33.3},{png:'data:text/html,unsafe'},{alt:''}]) {
    const views=[{...question.views[0],...patch},question.views[1]];
    await assert.rejects(readActivity(file({...question,views}),unexpected));
}
for (const slider of ['false','true',1,null,{},[]]) {
    await assert.rejects(readActivity(file({...question,slider}),unexpected),/slider/);
}
await assert.rejects(readActivity(file({...base,slider:true}),unexpected),/slider/);
for (const option of [{},{slider:true},{slider:false}]) {
    for (const count of [2,8]) {
        let uploads=0;
        const views=Array.from({length:count},(_,i)=>question.views[i%2]);
        const item=await readActivity(file({...question,...option,views}),()=>({id:'studio-'+String(++uploads).padStart(64,'0')}));
        assert.equal(uploads,count);
        assert.equal(item.slider,option.slider ?? false);
        assert.deepEqual(item.views.map(v=>v.credit),views.map(v=>v.credit));
    }
}
await assert.rejects(readActivity(file(question),()=>({id:'studio-'+'a'.repeat(64)})),/distinct/);
if (process.argv[2]) {
    const examples = ['plant-cell-3d','slope-triangle'];
    if (existsSync(join(process.argv[2],'volume-reading.activity.json'))) examples.push('volume-reading');
    if (existsSync(join(process.argv[2],'Winter morning.activity.json'))) examples.push('Winter morning');
    for (const name of examples) {
        const input = readFileSync(join(process.argv[2],name+'.activity.json'));
        const uploads = [];
        const item = await readActivity(new Blob([input]), async(action, data)=>{
            assert.equal(action,'saveIllustration');
            const bytes = Buffer.from(await data.get('file').arrayBuffer());
            uploads.push(bytes.toString('base64'));
            return {id:'studio-'+String(uploads.length).padStart(64,'0')};
        });
        if (name==='volume-reading') assert.equal(item.slider,true);
        if (name==='plant-cell-3d') assert.deepEqual(item.partWeights,JSON.parse(input).partWeights);
        const result=spawnSync(process.env.PHP_BIN || 'php',['tests/stemstudio_activity_roundtrip.php'],
            {input:JSON.stringify({item,uploads}),encoding:'utf8'});
        assert.equal(result.status,0,result.stderr+result.stdout);
        console.log(result.stdout.trim());
    }
}
console.log('Figure activity import checks passed');
