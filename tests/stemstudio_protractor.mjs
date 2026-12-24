import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {newAngleQuestion,validAngle,angleCredit} from '../javascript/stemstudio-protractor.js';

const authored=(overrides={})=>({...newAngleQuestion(),...overrides});
const exercise=(settings={})=>authored({angle:{...newAngleQuestion().angle,...settings}});
const image={id:'angles',alt:'Two rays meet near the lower edge of the image.'};
const measure=(values={})=>({...exercise({mode:'measure'}),targetImage:image,...values});

test('The shared editor embeds as an offline module and returns independent defaults',async()=>{
    const source=readFileSync(new URL('../javascript/stemstudio-protractor.js',import.meta.url),'utf8');
    assert.doesNotMatch(source,/<\/script\b|^\s*import\b/im);
    const api=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
    assert.deepEqual(Object.keys(api),['angleCredit','angleEditor','anglePrompt','newAngleQuestion','validAngle']);
    assert.equal(api.anglePrompt(88),'Draw an 88° angle.');
    assert.equal(api.anglePrompt(180),'Draw a 180° angle.');
    const item=api.newAngleQuestion();
    assert.equal(validAngle(item),true);
    assert.equal(item.prompt,'Draw a 60° angle.');
    assert.equal(item.target,60);
    assert.equal(angleCredit(item,String(item.angle.start)),0);
    item.angle.start=60;
    assert.equal(newAngleQuestion().angle.start,30);
    assert.equal(validAngle(authored({title:'',prompt:'',points:0,worksheetImport:true,sourcePage:2})),true);
    assert.equal(validAngle(authored({format:'figure-activity-8'})),true);
    assert.equal(validAngle(authored({format:'figure-activity-7'})),false);
});

test('Public angle settings have exactly six well-typed fields and must be reachable',()=>{
    for (const side of ['left','right']) for (const scale of ['single','double','ticks'])
        for (const step of [1,5]) for (const readout of [true,false])
            assert.ok(validAngle(exercise({side,scale,step,readout})));
    for (let start=0;start<=180;start++) for (const step of [1,5]) {
        assert.equal(validAngle(exercise({start,step})),start%step===0);
        assert.equal(validAngle({...exercise({step}),target:start}),start%step===0);
    }
    for (const key of Object.keys(newAngleQuestion().angle)) {
        const item=authored();
        delete item.angle[key];
        assert.equal(validAngle(item),false);
    }
    for (const setting of [{start:181},{start:-1},{start:3.5},{start:'60'},{step:'1'},{step:2},
        {mode:'free'},{mode:'measure'},{scale:'hidden'},{side:'up'},{readout:1},{readout:null},
        {target:64},{answer:'60'},{near:{tolerance:5,percent:50}}]) assert.equal(validAngle(exercise(setting)),false);
    for (const bad of [null,{},[],{...authored(),type:'number'},authored({angle:null}),authored({targetImage:image}),
        ...['diagram','parts','targets','figure','variants','answer','partial','solution','rubric','referenceKey'].map(k=>authored({[k]:null}))]) {
        assert.equal(validAngle(bad),false,JSON.stringify(bad));
        assert.equal(angleCredit(bad,'60'),0);
    }
});

test('Images are local and described only for measurement with 1° resolution',()=>{
    for (const id of ['angles','native-wave','studio-'+'a'.repeat(64)]) {
        const item=measure({targetImage:{id,alt:'🌡'.repeat(500)}});
        assert.ok(validAngle(item));
        assert.equal(angleCredit(item,'60 °'),1);
    }
    for (const id of ['',1,'https://x','../a','a.b','A','x'.repeat(91),'i\n'])
        assert.equal(validAngle(measure({targetImage:{...image,id}})),false);
    for (const alt of [undefined,null,2,'',' \u00a0','\u0085','a\0b','\x01','bad\ud800','🌡'.repeat(501)])
        assert.equal(validAngle(measure({targetImage:{...image,alt}})),false);
    for (const targetImage of [null,{},image.id,{...image,answer:'60'},{...image,src:'remote'}])
        assert.equal(validAngle(measure({targetImage})),false);
    assert.equal(validAngle({...exercise({mode:'measure',step:5}),targetImage:image}),false);
});

test('Full and partial grading bands cannot silently accept every answer or collapse into each other',()=>{
    for (let target=0;target<=180;target++) {
        const edge=Math.max(target,180-target);
        assert.ok(validAngle(authored({target,tolerance:edge-1})));
        assert.equal(validAngle(authored({target,tolerance:edge})),false);
        const item=authored({target,tolerance:edge-1,near:{tolerance:180,percent:99}});
        assert.ok(validAngle(item));
        assert.equal(angleCredit(item,target>90?'0':'180'),.99);
    }
    for (const target of [-1,181,60.5,true,'60',NaN,null]) assert.equal(validAngle(authored({target})),false);
    for (const tolerance of [-1,120,180,1.5,'0',false,null]) assert.equal(validAngle(authored({tolerance})),false);
    for (const percent of [0,100,.5,'5',true,null])
        assert.equal(validAngle(authored({near:{tolerance:10,percent}})),false);
    for (const tolerance of [3,4,181,50.5,false,'60',null])
        assert.equal(validAngle(authored({tolerance:4,near:{tolerance,percent:50}})),false);
    for (const near of [false,null,[],{},undefined,{tolerance:5,percent:1,other:0}])
        assert.equal(validAngle(authored({near})),false);
});

test('Only canonical whole degrees, optional whitespace and one optional degree sign score',()=>{
    const item=authored({near:{tolerance:180,percent:50}});
    for (const answer of ['60','60°',' 60 ° ','\n\t60\u00a0°\uFEFF','\u200760\u000b°\u2029'])
        assert.equal(angleCredit(item,answer),1);
    for (const answer of ['0','180 °',' 1','59','61']) assert.equal(angleCredit(item,answer),.5);
    for (const answer of ['',null,false,true,'  ','-0','+60','060','00°','0.0','.60','60.0','6e1','6 0',
        '60 deg','60°°','60º','°','181','00180','60\0','６０','٦٠','\u008560','60\u200b','60 or 60',
        '60\n60','9'.repeat(4096),['60'],{},60]) assert.equal(angleCredit(item,answer),0,JSON.stringify(answer));
    assert.equal(angleCredit({...item,angle:{...item.angle,step:5}},'59'),0);
});

test('Every response at each target and resolution gets the right inclusive band',()=>{
    for (const step of [1,5]) for (let target=0;target<=180;target+=step) {
        const item={...exercise({step}),target,tolerance:3,near:{tolerance:11,percent:37}};
        for (let value=0;value<=180;value++) {
            const distance=Math.abs(target-value);
            const expected=value%step!==0 ? 0 : distance<=3 ? 1 : distance<=11 ? .37 : 0;
            assert.equal(angleCredit(item,String(value)),expected);
        }
    }
});
