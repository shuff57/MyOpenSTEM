// Optional argument: the directory produced by bookSHelf's figure_lab/check_editor.py.
import assert from 'node:assert/strict';
import {existsSync,readFileSync} from 'node:fs';
import {spawnSync} from 'node:child_process';
import {readActivity} from '../javascript/stemstudio-activities.js';
import {join} from 'node:path';

const file = data => new Blob([JSON.stringify(data)]);
const base = {title:'Leaf cell',prompt:'Choose a part',format:'figure-activity-1',type:'plantcell',
    targets:['nucleus'],partial:false};
const unexpected = () => assert.fail('No upload expected');
const cell=await readActivity(file({...base,verified:true,control:'not allowed'}),unexpected);
assert.deepEqual(cell,{title:base.title,prompt:base.prompt,points:1,type:'plantcell',targets:base.targets,partial:false});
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
assert.equal(calls,0,'Invalid targets must be rejected before upload');
for (const count of [1,8]) {
    const zones=Array.from({length:count},(_,i)=>i?{x:100,y:0,rx:50,ry:1,credit:i}:zone);
    const item=await readActivity(file({...target,zones}),upload);
    assert.deepEqual(item,{type:target.type,title:target.title,prompt:target.prompt,points:1,
        targetImage:{alt:targetImage.alt,id},zones});
}
assert.equal(calls,2);
for (const badId of ['cell-diagram',[id],id+'.png',null]) {
    await assert.rejects(readActivity(file(target),()=>({id:badId})),/upload/);
}
const question={...base,type:'figureviews',views:[{credit:0,alt:'cell',png},{credit:100,alt:'leaf',png}]};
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
        const result=spawnSync(process.env.PHP_BIN || 'php',['tests/stemstudio_activity_roundtrip.php'],
            {input:JSON.stringify({item,uploads}),encoding:'utf8'});
        assert.equal(result.status,0,result.stderr+result.stdout);
        console.log(result.stdout.trim());
    }
}
console.log('Figure activity import checks passed');
