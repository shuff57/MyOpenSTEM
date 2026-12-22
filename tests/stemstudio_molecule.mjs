// Offline teacher module, real student parser, shared verSHion model catalog.
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import '../assessment/libs/figuremolecule.js';
import {newMoleculeQuestion,moleculeQuestion,moleculeCredit,moleculeConfig} from '../javascript/stemstudio-molecule.js';

const read=path=>readFileSync(new URL(path,import.meta.url),'utf8');
const models=JSON.parse(read('../assessment/libs/figuremolecule.json'));
const question=(patch={})=>({...newMoleculeQuestion(),...patch});
const credit=(q,text)=>moleculeCredit(q,text,models);
const format='figure-activity-12';
const shape={check:'shape',weight:2};
const angle={check:'angle',weight:3,tolerance:.1};
const pair={check:'pair',weight:3,target:90};

test('Teacher module works inline. Fresh questions have independent rules and canonical data.',()=>{
    assert.doesNotMatch(read('../javascript/stemstudio-molecule.js'),/^\s*import\b|<\/(?:script|style)/im);
    const a=question(), b=question();
    a.criteria[0].weight=40;
    const file={format,...b};
    assert.equal(b.criteria[0].weight,2);
    assert.deepEqual(moleculeQuestion(file,models),b);
    const restored=moleculeQuestion({...b,points:9998,worksheetImport:true,approved:false,
        librarySection:'Private',sourceWarning:'Keep out',verification:{notes:'teacher'}},models);
    assert.deepEqual(restored,{...b,points:9998});
    restored.criteria[0].weight=99;
    assert.equal(b.criteria[0].weight,2);
    const noTitle=question({prompt:'  Inspect the model.  '});
    delete noTitle.title;
    assert.equal(moleculeQuestion(noTitle,models).prompt,'Inspect the model.');
    assert.equal(moleculeQuestion(noTitle,models).title,'');
    const utf=question({title:'🧪'.repeat(254),prompt:'🧪'.repeat(2000)});
    assert.deepEqual(moleculeQuestion({...utf,format},models),utf);
});

test('Import rejects edited envelopes, malformed common fields, invalid catalog entries and unknown keys.',()=>{
    const bad=x=>assert.throws(()=>moleculeQuestion(x,models),Error);
    for (const x of [null,{},[],32,question({type:'plantcell'}),question({format:'figure-activity-11'}),
        question({format,points:2}),question({format,title:' '}),question({format,worksheetImport:true}),
        question({title:'x'.repeat(255)}),question({prompt:'🧪'.repeat(2001)}),question({prompt:'\u0085 \t'}),
        question({prompt:'a\0b'}),question({prompt:'\ud800'}),question({prompt:false}),question({model:{}}),
        question({molecule:'nh3'}),question({molecule:'NaN'}),question({showLonePairs:'false'}),
        question({partial:null}),question({target:90}),question({solution:'4,3,1,1,2,107'})]) bad(x);
    for (const points of ['1',0,1.5,9999,NaN,true]) bad(question({points}));
    for (const k of Object.keys(question())) {
        const file=question({format});
        delete file[k];
        bad(file);
    }
    const m=models.find(m=>m.name==='NH3');
    for (const malformed of [null,[],[m,m],[{...m,pairs:[]}],[{...m,shape:'Missing'}],
        [{...m,open:[NaN,0]}],[{...m,pairs:[[1,2,107],[2,1,107],[2,3,107]]}]])
        assert.throws(()=>moleculeQuestion(question(),malformed),Error);
});

test('Rules are unique, exact and model-dependent. Partial and strict preserve all original shares.',()=>{
    const edit=criteria=>question({molecule:'PCl5',criteria});
    const reject=criteria=>assert.throws(()=>moleculeQuestion(edit(criteria),models),Error);
    for (const c of [null,{},[],[null],[{}],[shape,shape],[angle,pair],[angle,shape,angle],
        [{check:'constructor',weight:2}],[{check:'lone'}],[{...shape,expected:'Bent'}],
        [{...angle,target:120}],[{...pair,tolerance:1}],[{check:'pair',weight:2}],
        [{check:'angle',weight:3}],Array(5).fill(angle)]) reject(c);
    for (const w of [0,-1,1.1,101,'2',false,NaN]) reject([{...shape,weight:w}]);
    for (const t of [-.1,.01,10.1,Infinity,'1',null,false]) reject([{...angle,tolerance:t}]);
    for (const target of [0,'90',99,119.99,181,null]) reject([{...pair,target}]);
    assert.throws(()=>moleculeQuestion(question({criteria:[{...pair,target:107}]}),models));
    for (const partial of [true,false]) for (const tolerance of [0,.1,4.7,10]) {
        const q={...edit([{...shape,weight:100},{...angle,weight:1,tolerance}]),partial};
        assert.deepEqual(moleculeQuestion(q,models),q);
    }
});

test('Only the selected public fields and optionally the requested angle enter a new learner config.',()=>{
    const clone=structuredClone(models), m=clone.find(m=>m.name==='NH3');
    m.private='Never copy';
    m.atoms[0].secret='Hidden';
    const q=question({sourceLabel:'Secret',librarySection:'Never copy'});
    const config=moleculeConfig(q,clone);
    const ref=models.find(m=>m.name==='NH3');
    assert.deepEqual(config,{model:{name:ref.name,open:ref.open,atoms:ref.atoms,lone:[]},
        checks:['shape','geometry','lone','angle']});
    config.model.open[0]++;
    config.model.atoms[0].pos[0]++;
    assert.deepEqual(m.open,ref.open);
    assert.deepEqual(m.atoms[0].pos,ref.atoms[0].pos);
    const visible=moleculeConfig({...q,showLonePairs:true},models);
    assert.deepEqual(visible.model.lone,ref.lone);
    visible.model.lone[0][0]=300;
    assert.notEqual(ref.lone[0][0],300);
    const find=moleculeConfig(question({molecule:'SF6',criteria:[pair]}),models);
    assert.deepEqual(find.checks,['pair']);
    assert.equal(find.target,90);
    assert.doesNotMatch(JSON.stringify(find),/pairs|tolerance|partial|weight|criteria|shape|geometry|degrees/);
});

test('Invalid, hidden and replayed slots give zero. Incomplete valid responses keep only earned shares.',()=>{
    const q=question();
    for (const text of ['','  ','-,-,-,-,-,-','4,3,1,1,1,107','4,3,1,0,2,107','4,3,1,1,4,107',
        '4,3,1,1,2,01','4,3,1,1,2,107.0000','4,3,1,1,2,+107','4,3,1,1,2,１07','4,3,1,1,2,107°',
        '4,3,1,1,2,107.','4,3,1,1,2,107e0','4,3,1,1,2,180.001','4,3,1,1,2,107,-',
        '4,3,1,1,2,107\0','4,3,1,1,2,107\u00a0',' '.repeat(123)+'4,3,1,1,2,107',null,[],true])
        assert.equal(credit(q,text),0,String(text));
    for (const text of ['4,3,1,-,-,-','4,3,1,-,2,107','4,3,1,1,-,-','4,3,1,1,2,-','4,3,1,1,2,0'])
        assert.equal(credit(q,text),4/6);
    assert.equal(credit(q,'4,-,-,-,-,-'),2/6);
    assert.equal(credit({...q,partial:false},'4,3,1,1,2,105.9'),0);
    assert.equal(credit({...q,partial:false},' 4 , 3,1,2,1, 106.000 \n'),1);
    const one=question({criteria:[shape]});
    assert.equal(credit(one,'4,-,-,-,-,-'),1);
    assert.equal(credit(one,'4,3,1,1,2,107'),0);
    const pairOnly=question({molecule:'SF6',criteria:[shape,pair]});
    assert.equal(credit(pairOnly,'7,-,-,1,2,90'),0);
    assert.equal(credit(pairOnly,'7,-,-,1,-,-'),2/5);
});

test('All models, central lone count zero, every unordered angle, strict boundary and alternative valid pairs.',()=>{
    assert.equal(models.length,9);
    const {shapes,geometries}=globalThis.FigureMolecule;
    for (const m of models) {
        const q=question({molecule:m.name});
        const prefix=[shapes.indexOf(m.shape)+1,geometries.indexOf(m.geometry)+1,m.lone.length].join(',')+',';
        assert.equal(credit(q,prefix+'-,-,-'),4/6);
        const values=[...new Set(m.pairs.map(p=>p[2]))];
        const numeric=question({molecule:m.name,criteria:[angle]});
        for (const [i,j,a] of m.pairs) for (const ids of [i+','+j,j+','+i]) {
            assert.equal(credit(q,prefix+ids+','+a),1);
            for (const delta of [-101,-100,0,100,101]) {
                const v=(Math.round(a*1000)+delta)/1000;
                const text='-,-,-,'+ids+','+v.toFixed(3);
                assert.equal(credit(numeric,text),Number(v<=180 && Math.abs(delta)<=100),m.name+' '+text);
            }
            if (values.length>1) for (const target of values) {
                const find=question({molecule:m.name,criteria:[{...pair,target}]});
                assert.equal(credit(find,'-,-,-,'+ids+',-'),Number(a===target));
            }
        }
    }
});
