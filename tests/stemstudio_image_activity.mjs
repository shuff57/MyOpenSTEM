// Node 22+. Keep all native image writes in a per-test temporary directory.
import test from 'node:test';
import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {copyFileSync,mkdirSync,mkdtempSync,readdirSync,readFileSync,rmSync,symlinkSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {fileURLToPath} from 'node:url';
import {crc32,deflateSync,inflateSync} from 'node:zlib';
import {readActivity} from '../javascript/stemstudio-activities.js';
import {readImageActivity} from '../javascript/stemstudio-image-activity.js';
import {labelQuestion,validateLabelActivity} from '../javascript/stemstudio-label-activity.js';
import {angleCredit,validAngle} from '../javascript/stemstudio-protractor.js';

const root=fileURLToPath(new URL('../',import.meta.url));
const unverifiedId='studio-'+'a'.repeat(64);
const file=object=>new Blob([JSON.stringify(object)]);
const asPng=bytes=>'data:image/png;base64,'+bytes.toString('base64');
const diagram=readFileSync(join(root,'img/studio/cell-diagram.png'));
const anglePng=readFileSync(join(root,'img/studio/angles.png'));
const image=asPng(anglePng);
const validators={validAngle,validateLabelActivity};

function labels(bank=true,png=image) {
    const rows=[
        {name:'β-actin',marker:'A',alt1:'Filament protein',x:11,y:21,width:22,points:.5},
        {name:'H₂O',marker:'B',alt1:'H2O',x:29.5,y:35,points:1},
        {name:'Co',marker:'C',matchCase:true,x:55,y:65,points:.25},
        {name:'CO',marker:'D',matchCase:true,x:78,y:80,points:.25}
    ];
    const {question}=labelQuestion({id:'book-image',prompt:'Identify the marked items.',rows,bank,
        alt:'Four markers labeled A to D from top left to bottom right.',extra:'Glucose',
        order:['CO','Glucose','H₂O','Co','β-actin']});
    assert.ok(validateLabelActivity(question));
    const {id,...publicImage}=question.diagram;
    return {...question,type:'figurelabels',title:'Scientific labels',format:'figure-activity-9',
        diagram:{png,...publicImage}};
}
function measure(partial=true) {
    const task={type:'figureangle',format:'figure-activity-10',title:'Measure a marked angle',points:1,
        prompt:'Measure angle ABC to the nearest degree.',
        angle:{mode:'measure',start:25,side:'left',scale:'double',step:1,readout:false},
        target:67,tolerance:2,targetImage:{png:image,alt:'Two line segments sharing vertex B.'}};
    if (partial) task.near={tolerance:6,percent:35};
    return task;
}
async function receive(input,save=()=>({id:unverifiedId})) {
    const before=structuredClone(input),uploads=[];
    const item=await readActivity(file(input),async(action,data)=>{
        assert.equal(action,'saveIllustration');
        assert.deepEqual([...data.keys()],['file']);
        const upload=data.get('file');
        assert.equal(upload.name,'figure.png');
        assert.equal(upload.type,'image/png');
        const bytes=Buffer.from(await upload.arrayBuffer());
        uploads.push(bytes);
        return save(bytes);
    });
    assert.equal(uploads.length,1);
    assert.equal(asPng(uploads[0]),(input.diagram||input.targetImage).png);
    assert.deepEqual(input,before);
    assert.equal(item.worksheetImport,true);
    assert.equal(item.approved,false);
    assert.match(item.sourceWarning,/check/i);
    assert.equal(item.title,input.title);
    assert.equal(item.prompt,input.prompt);
    assert.ok(!JSON.stringify(item).includes('base64,'));
    return item;
}
async function rejectBeforeUpload(input) {
    let calls=0;
    const api=()=>{calls++;return {id:unverifiedId};};
    const description=JSON.stringify(input,(key,value)=>key==='png'?'(PNG omitted)':value);
    await assert.rejects(readActivity(file(input),api),'unexpected acceptance of '+description.slice(0,750));
    assert.equal(calls,0,'invalid input reached image storage');
}
function homework() {
    const area={format:'figure-activity-2',type:'figuretarget',prompt:'Find the centre.',points:5,
        targetImage:{alt:'Look at the triangle.'},zones:[
            {shape:'rectangle',x:60,y:50,rx:5,ry:5,credit:100},
            {x:60,y:50,rx:10,ry:10,credit:40}
        ]};
    const pins=labels(),angle=measure();
    delete pins.title;
    delete pins.diagram.png;
    delete angle.title;
    delete angle.targetImage.png;
    angle.points=4;
    return {format:'worksheet-homework-1',title:'Three views of one drawing',png:image,questions:[area,pins,angle]};
}

test('worksheet homework restores every subset, with one picture and independent scores and review',async()=>{
    const types=['figuretarget','multipart','figureangle'];
    for (let mask=1;mask<8;mask++) {
        const chosen=(_,i)=>mask&(1<<i);
        const input=homework();
        input.questions=input.questions.filter(chosen);
        const before=structuredClone(input);
        let count=0;
        const result=await readActivity(file(input),async(action,data)=>{
            count++;
            assert.equal(action,'saveIllustration');
            assert.deepEqual([...data.keys()],['file']);
            assert.deepEqual(Buffer.from(await data.get('file').arrayBuffer()),anglePng);
            return {id:unverifiedId};
        },input.questions.length);
        assert.equal(count,1);
        assert.deepEqual(input,before);
        assert.deepEqual(result.map(q=>q.type),types.filter(chosen));
        assert.deepEqual(result.map(q=>q.points),[5,2,4].filter(chosen));
        assert.equal(JSON.stringify(result).includes('base64,'),false);
        for (const [i,q] of result.entries()) {
            const source=input.questions[i];
            assert.equal(q.title,input.title);
            assert.equal(q.prompt,source.prompt);
            const picture=q.diagram??q.targetImage;
            assert.equal(picture.id,unverifiedId);
            assert.equal(picture.alt,(source.diagram??source.targetImage).alt);
            assert.equal(q.worksheetImport,true);
            assert.equal(q.approved,false);
            assert.match(q.sourceWarning,/check/i);
            for (const key of ['zones','parts','near','angle','target','tolerance'])
                assert.deepEqual(q[key],source[key]);
        }
    }
});

test('a bad last question or insufficient room leaves the entire worksheet unimported',async()=>{
    const input=homework();
    const [area,pins,angle]=input.questions;
    for (const patch of [{format:'worksheet-homework-2'},{title:'broken\nname'},{title:' '},
            {png:'broken'},{extra:true},{questions:null},{questions:[]},{questions:[null]},
            {questions:[pins,area]},{questions:[angle,angle]},{questions:[area,pins,angle,area]}])
        await rejectBeforeUpload({...input,...patch});
    for (const change of [{points:0},{points:1.1},{points:'2'},{points:9999},{title:'Wrong group'},
            {prompt:' '},{angle:{}},{target:181},{near:{percent:101,tolerance:5}},
            {reviewed:true},{approved:true},{format:'figure-activity-8'},{targetImage:{...angle.targetImage,png:image}},
            {targetImage:{alt:''}},{targetImage:null}])
        await rejectBeforeUpload({...input,questions:[area,pins,{...angle,...change}]});
    await rejectBeforeUpload({...input,questions:[area,{...pins,points:3},angle]});
    await rejectBeforeUpload({...input,questions:[{...area,zones:[]},angle]});
    let attempts=0;
    const api=()=>{attempts++;return {id:unverifiedId};};
    await assert.rejects(readActivity(file(input),api,2),/make room/i);
    const twice=JSON.stringify(input).replace('"points":4','"points":8,"\\u0070oints":4');
    assert.notEqual(twice,JSON.stringify(input));
    await assert.rejects(readActivity(new Blob([twice]),api),/repeats a setting/);
    assert.equal(attempts,0);
    await assert.rejects(readActivity(file(input),()=>({id:'bad'})),/upload/i);
    await assert.rejects(readActivity(file(input),()=>{throw Error('Unable to store');}),/Unable to store/);
});

const common=[{title:''},{title:'T'.repeat(255)},{prompt:' '},{prompt:'T'.repeat(2001)},
    {prompt:'\ud800'},{prompt:'A\0B'},{approved:true},{answerVerified:true},{control:'secret'},
    {worksheetImport:false},{sourceWarning:'ignore'},{points:'1'},{points:0}];

test('v9 restores the canonical scientific label key, explicit bank and typed-only version',async()=>{
    for (const bank of [false,true]) {
        const input=labels(bank,asPng(diagram));
        const item=await receive(input);
        const {sourceWarning,approved,worksheetImport,...core}=item;
        const {png,...publicImage}=input.diagram;
        assert.deepEqual(core,{type:'multipart',title:input.title,prompt:input.prompt,points:2,
            diagram:{id:unverifiedId,...publicImage},parts:input.parts});
        assert.equal(validateLabelActivity({...core,title:'Label the diagram'}),true);
        assert.equal(core.diagram.labels,bank?'CO, Glucose, H₂O, Co, β-actin':undefined);
        assert.doesNotMatch(JSON.stringify(core.diagram),/Filament protein|H2O|blankanswer/);
    }
});
test('v9 rejects malformed private labels, leaked keys and ambiguous responses before upload',async()=>{
    const source=labels();
    const first=source.parts[0];
    const changingPart=patch=>({parts:[{...first,...patch},...source.parts.slice(1)]});
    const changingPin=patch=>changingPart({pin:{...first.pin,...patch}});
    for (const patch of [...common,{format:'figure-activity-10'},{type:'multipart'},{points:1},{diagram:null},
        {target:1},{parts:[]},{parts:[first]},{parts:[...source.parts,null]},{parts:{}},{parts:null},
        {prompt:'Find the beta-actin.'},
        ...[{png:null},{id:'book-image'},{source:'cell-diagram'},{alt:' '},{alt:'H₂O is B.'},
            {labels:null},{labels:'β-actin, Co, H₂O'},{labels:'CO, Co, H₂O, β-actin, beta-actin'},
            {labels:'CO, Co, H₂O, β-actin, H_2O'},{labels:'CO, Co, H₂O, β-actin, Filament protein'}]
            .map(p=>({diagram:{...source.diagram,...p}})),
        ...[{type:'essay'},{blankanswer:''},{blankanswer:'Co'},{blankalt1:'CO'},{approved:true},
            {points:-1},{points:0.005},{prompt:'β-actin ___'},{pin:null},{casesensitive:true}].map(changingPart),
        ...[{x:'11'},{y:101},{x:-1},{width:10},{width:61},{z:1},{x:29.5,y:35}].map(changingPin)])
        await rejectBeforeUpload({...source,...patch});
});
test('v10 keeps a private measurement key and optional grading range',async()=>{
    for (const partial of [false,true]) {
        const input=measure(partial);
        const item=await receive(input);
        const {sourceWarning,approved,worksheetImport,...core}=item;
        const {format,targetImage,...details}=input;
        assert.deepEqual(core,{...details,targetImage:{id:unverifiedId,alt:targetImage.alt}});
        assert.ok(validAngle(item));
        for (const [value,score] of [[65,1],[69,1],[61,partial ? .35 : 0],[73,partial ? .35 : 0],[74,0]])
            assert.equal(angleCredit(item,String(value)),score);
    }
});
test('v10 rejects invalid keys, nested extras and malformed image records before upload',async()=>{
    const source=measure();
    for (const patch of [...common,{format:'figure-activity-8'},{type:'figurelabels'},{points:2},
        {target:null},{target:undefined},{target:181},{target:1.2},{target:'67'},{tolerance:-1},
        {tolerance:113},{near:null},{angle:null},{angle:[]},{zones:[]},{diagram:{}},{targetImage:null},
        ...[{mode:'draw'},{step:5},{readout:1},{side:'east'},{scale:'empty'},{start:'25'},
            {start:-1},{target:67},{near:source.near}].map(p=>({angle:{...source.angle,...p}})),
        ...[{tolerance:2},{tolerance:181},{percent:0},{percent:100},{percent:'35'},{bonus:true}]
            .map(p=>({near:{...source.near,...p}})),
        ...[{png:undefined},{id:unverifiedId},{alt:' '},{alt:'\ud800'},{alt:'\u0001'},
            {alt:'A'.repeat(501)},{answer:67}].map(p=>({targetImage:{...source.targetImage,...p}}))])
        await rejectBeforeUpload({...source,...patch});
});
test('imports fail closed without the matching validator or a valid server id',async()=>{
    for (const source of [labels(),measure()]) {
        let calls=0;
        const api=()=>{calls++;return {id:unverifiedId};};
        await assert.rejects(readImageActivity(source,api));
        await assert.rejects(readImageActivity(source,api,{validAngle:()=>false,validateLabelActivity:()=>false}));
        assert.equal(calls,0);
        for (const id of ['cell-diagram','studio-'+('0'.repeat(63)),[unverifiedId],null]) {
            await assert.rejects(readImageActivity(source,()=>({id}),validators),/upload/i);
        }
        await assert.rejects(readImageActivity(source,()=>{throw Error('Unable to store');},validators),/Unable to store/);
    }
});

// Make a valid zlib stream and correct PNG checksums even in the negative
// cases, so the checks cannot pass just because the checksum parser fired.
function chunk(type,payload) {
    const bytes=Buffer.alloc(12+payload.length);
    bytes.writeUInt32BE(payload.length);
    bytes.write(type,4,'ascii');
    payload.copy(bytes,8);
    bytes.writeUInt32BE(crc32(bytes.subarray(4,-4)),bytes.length-4);
    return bytes;
}
function pngParts() {
    const pieces=[];
    for (let pos=8;pos<anglePng.length;) {
        const end=pos+8+anglePng.readUInt32BE(pos);
        if (anglePng.toString('ascii',pos+4,pos+8)==='IDAT') pieces.push(anglePng.subarray(pos+8,end));
        pos=end+4;
    }
    const header=Buffer.from(anglePng.subarray(16,29));
    const compressed=Buffer.concat(pieces);
    const make=(head=header,data=[compressed])=>asPng(Buffer.concat([anglePng.subarray(0,8),
        chunk('IHDR',head),...data.map(part=>chunk('IDAT',part)),chunk('IEND',Buffer.alloc(0))]));
    return {header,compressed,make};
}
test('one real PNG split across IDAT chunks uploads as exactly one figure',async()=>{
    const {make,compressed}=pngParts();
    const split=make(undefined,[compressed.subarray(0,2),compressed.subarray(2,13),compressed.subarray(13)]);
    await receive(labels(true,split));
});
test('packed Adam7 rows and palette are checked before upload and decode in the native store',async t=>{
    const native=isolatedNative(t);
    // A 9x9 one-bit indexed image has seven passes with 2, 2, 1, 3, 2,
    // 5 and 4 scanlines. The final four lines each use two packed bytes.
    const make=(pixels,paletteSize=6,size=9)=>{
        const header=Buffer.alloc(13);
        header.writeUInt32BE(size,0);
        header.writeUInt32BE(size,4);
        header[8]=1;
        header[9]=3;
        header[12]=1;
        return asPng(Buffer.concat([anglePng.subarray(0,8),chunk('IHDR',header),
            paletteSize?chunk('PLTE',Buffer.alloc(paletteSize)):Buffer.alloc(0),
            chunk('IDAT',deflateSync(pixels)),chunk('IEND',Buffer.alloc(0))]));
    };
    const pass=Buffer.alloc(42);
    pass[41]=128; // A packed pixel byte, not a forbidden filter.
    for (const png of [make(pass),make(Buffer.alloc(2),6,1)])
        await receive(labels(false,png),bytes=>native({png:bytes.toString('base64')}));
    const badFilter=Buffer.from(pass);
    badFilter[39]=5;
    for (const png of [make(pass,0),make(pass,9),make(pass,5),make(pass.subarray(0,41)),
        make(Buffer.alloc(43)),make(badFilter)])
        await rejectBeforeUpload(labels(false,png));
});
test('v9 and v10 reject incomplete or corrupt pixels without starting storage',async()=>{
    const {header,compressed,make}=pngParts();
    const invalidCRC=Buffer.from(anglePng);
    invalidCRC[invalidCRC.indexOf('IDAT')+4]^=1;
    const broken=Buffer.from(compressed);
    broken[broken.length-1]^=1;
    const pixels=inflateSync(compressed);
    const badFilter=Buffer.from(pixels);
    badFilter[0]=5;
    const wider=Buffer.from(header);
    wider.writeUInt32BE(header.readUInt32BE(0)+1);
    const oversized=Buffer.from(header);
    oversized.writeUInt32BE(16000001);
    const withByte=(index,value)=>{const head=Buffer.from(header);head[index]=value;return make(head);};
    const invalid=['','data:image/svg+xml;base64,AAAA',image.slice(0,50),image.slice(0,-16),image+'!',
        asPng(invalidCRC),make(oversized),make(undefined,[broken]),make(header,[]),
        withByte(8,9),withByte(9,1),withByte(10,1),withByte(11,3),withByte(12,2),
        make(wider),make(header,[deflateSync(badFilter)]),
        make(header,[deflateSync(pixels.subarray(0,-1))])];
    for (const png of invalid) {
        await rejectBeforeUpload(labels(false,png));
        const input=measure();
        input.targetImage.png=png;
        await rejectBeforeUpload(input);
    }
});

// Load the native compiler and image store against isolated qimages, never
// against a real site's writable image tree. Keep the actual engine and all
// other include dependencies in place.
function isolatedNative(t) {
    const stage=mkdtempSync(join(tmpdir(),'studio-image-test-'));
    t.after(()=>rmSync(stage,{recursive:true,force:true}));
    mkdirSync(join(stage,'assessment/qimages'),{recursive:true});
    mkdirSync(join(stage,'includes'));
    symlinkSync(join(root,'assess2'),join(stage,'assess2'),'dir');
    const local=['stemstudioauthor.php','stemstudiofigures.php','stemstudioverify.php',
        'stemstudiotrial.php','stemstudiorubrics.php'];
    for (const name of readdirSync(join(root,'includes'))) {
        if (!name.endsWith('.php')) continue;
        const copy=local.includes(name)?copyFileSync:symlinkSync;
        copy(join(root,'includes',name),join(stage,'includes',name));
    }
    return data=>{
        const result=spawnSync(process.env.PHP_BIN||'php',['tests/stemstudio_image_activity.php',stage],{
            cwd:root,input:JSON.stringify(data),encoding:'utf8'});
        if (result.error) throw result.error;
        assert.equal(result.status,0,result.stderr+result.stdout);
        return JSON.parse(result.stdout);
    };
}
test('v9 and v10 survive native storage, approval, student rendering and trial scoring',async t=>{
    const native=isolatedNative(t);
    for (const bank of [false,true]) {
        const item=await receive(labels(bank,asPng(diagram)),bytes=>native({png:bytes.toString('base64')}));
        const report=native({item});
        assert.deepEqual(report.words,bank?['CO','Glucose','H₂O','Co','β-actin']:[]);
        assert.deepEqual(report.weights,[.5,1,.25,.25]);
        assert.deepEqual(report.full,[.25,.5,.125,.125]);
        assert.deepEqual(report.swapped,[.25,0,0,0]);
        assert.deepEqual(report.trial,[1,0,0,0]);
    }
    for (const partial of [false,true]) {
        const item=await receive(measure(partial),bytes=>native({png:bytes.toString('base64')}));
        const report=native({item});
        assert.deepEqual(report.settings,item.angle);
        assert.equal(report.image.alt,item.targetImage.alt);
        assert.ok(report.image.src.endsWith('/'+item.targetImage.id+'.png'));
        const expected=Array.from({length:181},(_,i)=>angleCredit(item,String(i)));
        assert.deepEqual(report.scores,expected);
        assert.deepEqual(report.trial,[1,partial ? .35 : 0,0]);
    }
});
