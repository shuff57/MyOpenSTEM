// Run from a local checkout with PHP_BIN for CLI syntax/validation checks.
// Real rendering and teacher handoff are exercised in stemstudio_bank_roundtrip.py.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import {readFigureSpec,saveFigureSpec} from '../javascript/stemstudio-figure-preview.js';

const {figures}=JSON.parse(readFileSync(new URL('../img/studio/catalog.json',import.meta.url)));
const parse=(params,id='dot-plot')=>readFigureSpec(JSON.stringify({id,params}),figures).params;
const cases=[];
for (const [key,axis,spelling] of [
    ['axis_min',-1.5,'−1 1/2'], ['axis_min',0,'-0.00'], ['axis_max',0,'+00.0'],
    ['axis_max',1.75,'001 003 / 004'], ['axis_min',-0.5,'– 01 / 02'], ['axis_step',1/3,'1/3'],
    ['axis_step',0.25,'+.2500'], ['axis_step',0.25,' 1 / 4 '], ['axis_max',3,'3.'],
    ['axis_min',-0.25,'-0 1/4'], ['axis_min',0,'000/05'], ['axis_min',-0.5,' −1/2 '],
    ['axis_step',0.125,'+001.25e−01'], ['axis_max',1.25,'"1\t1/4"'], ['axis_step',0.001,'0.001'],
    ['axis_max',10000,'+10000'], ['axis_step',0.5,'1\u00a0/\u00a02'], ['axis_min',1,'1'.padStart(500,'0')]
]) {
    const name=key+'_text';
    // The spelling is deliberately first. Validation uses the whole spec.
    const params={[name]:spelling,[key]:axis,dot_fraction_list:true};
    assert.deepEqual(parse({...params,dot_layout:true}),params);
    assert.deepEqual(parse(params),params);
    cases.push([name,params,true]);
}
for (const [key,axis,spelling] of [
    ['axis_min',1.5,'−1 1/2'], ['axis_step',0.25,'1/3'], ['axis_max',1,'1.00001'],
    ['axis_min',0,null], ['axis_min',0,['0']], ['axis_min',0,0], ['axis_min',0,false],
    ['axis_min',0,''], ['axis_min',0,'   '], ['axis_min',0,'0/0'], ['axis_min',0,'-.'],
    ['axis_min',0,'0.0\n'], ['axis_max',1,'1.00evil'], ['axis_max',1,'1\u0000'],
    ['axis_min',0,'0x0'], ['axis_step',0.25,'+1/4'], ['axis_step',0.25,'1/-4'],
    ['axis_step',0.25,'1/4/1'], ['axis_step',0.25,'1 1.5/6'], ['axis_step',0.25,'0250000000/1000000000'],
    ['axis_step',0.25,'1/4'.padStart(501)], ['axis_step',0.25,'1/4'.padStart(260,'\u00a0')],
    ['axis_min',undefined,'0'], ['axis_max',null,'1'], ['axis_max','1','1']
]) {
    const name=key+'_text', params={[key]:axis,[name]:spelling};
    assert.throws(()=>parse(params));
    cases.push([name,params,false]);
}
for (const key of ['dot_fraction_list','dot_layout']) {
    cases.push([key,{[key]:true},true]);
    for (const value of [false,1,0,'true',null,[true]]) {
        assert.throws(()=>parse({[key]:value}));
        cases.push([key,{[key]:value},false]);
    }
    assert.throws(()=>parse({[key]:true},'protractor'));
}
for (const key of ['axis_title_text','axis_max_text2','data_text','constructor','dot_data']) {
    const params={[key]:'1',axis_max:1};
    assert.throws(()=>parse(params));
    cases.push([key,params,false]);
}
assert.throws(()=>parse({axis_min:0,axis_min_text:'0'},'number-line'));
assert.throws(()=>parse({axis_step:0,axis_step_text:'0'}));
assert.throws(()=>parse({axis_max:10001,axis_max_text:'10001'}));

let blob;
const oldTimeout=globalThis.setTimeout, oldCreate=URL.createObjectURL;
globalThis.document={createElement:()=>({click(){}})};
globalThis.setTimeout=()=>{};
URL.createObjectURL=value=>{blob=value;return 'blob:test';};
const settings=Object.freeze({axis_min:-0.25,axis_min_text:'−1/4',dot_fraction_list:true});
saveFigureSpec('dot-plot',settings);
const transfer=JSON.parse(await blob.text());
assert.deepEqual(transfer,{id:'dot-plot',params:{...settings,dot_layout:true}});
assert.deepEqual(parse(transfer.params),settings);
saveFigureSpec('protractor',{angle:77});
assert.deepEqual(JSON.parse(await blob.text()),{id:'protractor',params:{angle:77}});
delete globalThis.document;
globalThis.setTimeout=oldTimeout;
URL.createObjectURL=oldCreate;

const result=execFileSync(process.env.PHP_BIN || 'php',['-r',String.raw`
    require 'includes/stemstudio.php';
    require 'includes/stemstudioconversion.php';
    $cases=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    foreach ($cases as [$key,$params,$expected]) {
        if (stemStudioDotPlotOption($key,$params)!==$expected) {
            throw new RuntimeException("Unexpected axis reading for ".$key." ".json_encode($params));
        }
        if ($expected) continue;
        try {
            stemStudioRenderPng(['id'=>'dot-plot','params'=>$params]);
            throw new RuntimeException('Accepted invalid notation in the renderer');
        } catch (InvalidArgumentException $error) {}
    }
    foreach (['axis_min_text'=>'0','dot_fraction_list'=>true,'dot_layout'=>true] as $key=>$value) {
        try {
            stemStudioRenderPng(['id'=>'protractor','params'=>[$key=>$value]]);
            throw new RuntimeException('Accepted a dot-plot setting on another drawing');
        } catch (InvalidArgumentException $error) {}
    }
    echo count($cases);
`],{input:JSON.stringify(cases),cwd:fileURLToPath(new URL('..',import.meta.url))});
assert.equal(Number(result),cases.length);
console.log(cases.length+' dot-plot notation cases matched across native PHP and Studio');

// FIGURE_LAB_WEB=.../web also checks what the pinned verSHion build can reopen.
if (process.env.FIGURE_LAB_WEB) {
    const base=process.env.FIGURE_LAB_WEB+'/figure_lab';
    const bindings=readFileSync(base+'.js','utf8')+'\nexport default wasm_bindgen;';
    const {default:engine}=await import('data:text/javascript;base64,'+Buffer.from(bindings).toString('base64'));
    engine.initSync({module:readFileSync(base+'_bg.wasm')});
    let count=0;
    for (const [key,params,valid] of cases) {
        if (!valid) continue;
        const spec=JSON.parse(engine.draw('dot-plot',JSON.stringify(params),'edit',''));
        assert.equal(spec.params[key],params[key],key+' must be a real verSHion spelling');
        count++;
    }
    console.log(count+' accepted saved options reopened in verSHion');
}
