// Set ANGLE_ACTIVITY to a verSHion draw export to exercise that file too.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {readActivity,isActivity} from '../javascript/stemstudio-activities.js';
import {angleCredit,validAngle,newAngleQuestion} from '../javascript/stemstudio-protractor.js';
import {templates} from '../javascript/stemstudio-templates.js';

const base={format:'figure-activity-8',type:'figureangle',points:1,title:'Supplementary angles',
    prompt:'Draw an angle supplementary to 125°.',
    angle:{mode:'draw',start:30,side:'left',scale:'single',step:5,readout:true},
    target:55,tolerance:5,near:{tolerance:10,percent:40}};
const unexpected=()=>assert.fail('A drawing activity cannot upload or fetch an image.');
const read=activity=>readActivity(new Blob([JSON.stringify(activity)]),unexpected);
const reject=patch=>assert.rejects(read({...base,...patch}),/starting angle/);
const withAngle=patch=>({angle:{...base.angle,...patch}});

test('A data-only v8 file imports only the authored settings, preserving native credit',async()=>{
    const exports=[base,{format:base.format,...newAngleQuestion()}];
    if (process.env.ANGLE_ACTIVITY) exports.push(JSON.parse(readFileSync(process.env.ANGLE_ACTIVITY,'utf8')));
    for (const data of exports) {
        const {format,...expected}=data;
        const item=await read(data);
        assert.deepEqual(item,expected);
        assert.equal(format,'figure-activity-8');
        assert.equal(isActivity(item),true);
        assert.equal(validAngle(item),true);
        assert.equal(angleCredit(item,''),0);
        for (let value=0;value<=180;value++) {
            const gap=Math.abs(value-item.target);
            const credit=value%item.angle.step!==0 ? 0 : gap<=item.tolerance ? 1 :
                item.near && gap<=item.near.tolerance ? item.near.percent/100 : 0;
            assert.equal(angleCredit(item,String(value)),credit);
        }
        item.angle.start=180;
        assert.deepEqual((await read(data)).angle,data.angle);
    }
    const starters=templates().map(record=>record.question).filter(q=>q.type==='figureangle');
    assert.ok(starters.length>=2);
    for (const starter of starters) {
        assert.ok(validAngle(starter));
        assert.equal(angleCredit(starter,String(starter.angle.start)),0);
        assert.equal(angleCredit(starter,String(starter.target)),1);
    }
});

test('Unapproved metadata, private payloads and measurement images never enter a draw import',async()=>{
    for (const key of ['approved','verified','worksheetImport','librarySection','sourcePage','sourceWarning',
        'referenceKey','answer','control','qtext','pin','targetImage','image','diagram','partial','grading','parts',
        'targets','solution','script','params','constructor','__proto__']) await reject({[key]:'unexpected'});
    for (const key of Object.keys(base).filter(key=>key!=='type' && key!=='near')) await reject({[key]:undefined});
    for (const patch of [{format:'figure-activity-7'},{format:'figure-activity-9'},{format:8},
        {title:' '},{title:'x'.repeat(255)},{prompt:'\t'},{prompt:'x'.repeat(2001)},
        {points:2},{points:'1'},withAngle({mode:'measure',step:1}),withAngle({mode:'unknown'}),
        {...withAngle({mode:'measure',step:1}),targetImage:{id:'angles',alt:'Two rays.'}},
        withAngle({script:'x'}),withAngle({solution:15}),withAngle({target:55}),withAngle({tolerance:1})])
        await reject(patch);
    await assert.rejects(readActivity(new Blob(['{']),unexpected),/JSON/);
    await assert.rejects(readActivity({size:44000001,text:unexpected},unexpected),/44 MB/);
});

test('No snap, range or partial credit repairs are made on import',async()=>{
    for (const patch of [{angle:null},withAngle({side:'middle'}),withAngle({scale:'none'}),withAngle({step:3}),
        withAngle({step:'5'}),withAngle({readout:1}),withAngle({start:31}),withAngle({start:185}),
        {target:54},{target:185},{target:'55'},{target:0,tolerance:180},{target:90,tolerance:90},
        {tolerance:-1},{tolerance:2.5},{near:null},{near:false},{near:{}},{near:{percent:1,tolerance:5}},
        {near:{tolerance:10,percent:0}},{near:{tolerance:10,percent:100}},{near:{tolerance:181,percent:40}},
        {near:{tolerance:10,percent:'40'}},{near:{tolerance:10,percent:40,weight:3}}]) await reject(patch);
    for (const target of [0,180]) {
        const item=await read({...base,target,tolerance:179,near:{tolerance:180,percent:1}});
        assert.equal(angleCredit(item,String(target)),1);
        assert.equal(angleCredit(item,String(180-target)),.01);
    }
});
