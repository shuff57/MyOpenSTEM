import test from 'node:test';
import assert from 'node:assert/strict';
import {labelQuestion, missingBankLabels, mixLabelTerms, savedLabelRows, validateLabelActivity} from '../javascript/stemstudio-label-activity.js';

function example(changes={}) {
    return {
        id:'cell-diagram',prompt:'Name each numbered structure.',alt:'A leaf cell with two markers.',
        rows:[
            {name:'Wall',alt1:'Cell wall',x:10,y:50,marker:'A',points:.25,width:26},
            {name:'Nucleus',matchCase:true,x:89.5,y:35,marker:'B',points:1.75}
        ],...changes
    };
}
const propose=(changes={})=>labelQuestion(example(changes));
test('Optional banks can reuse a term, include distractors and cover a key with an accepted spelling',()=>{
    const parts=[
        {type:'string',blankanswer:'Co',casesensitive:'1'},
        {type:'string',blankanswer:'CO',casesensitive:'1'},
        {type:'string',blankanswer:'Cobalt',blankalt1:'Co'},
        {type:'string',blankanswer:'Water',blankalt2:'H₂O'},
        {type:'string',blankanswer:'β-actin'},
        {type:'essay',referenceKey:'Private'},
        {type:'number',number:'42'}];
    const snapshot=structuredClone(parts);
    assert.deepEqual(missingBankLabels(parts,'Co,Fe,H_2O,beta-actin'),[2]);
    assert.deepEqual(missingBankLabels(parts,'co,Fe,H_2O,beta-actin'),[1,2]);
    assert.deepEqual(missingBankLabels(parts,'Fe,BETA-actin,H_2O,CO,Co'),[]);
    for (const [blankanswer,label] of [['é','É'],['μm','µm'],['C₆H₁₂O₆','C6H_1_2O6']])
        assert.deepEqual(missingBankLabels([{type:'string',blankanswer}],label),[1]);
    for (const empty of ['','   , ',undefined]) assert.deepEqual(missingBankLabels(parts,empty),[]);
    assert.deepEqual(parts,snapshot);
});
test('Saved capitalization settings agree across bank coverage, editing and copied keys',()=>{
    for (const [flag,strict] of [[true,true],[1,true],['1',true],[' 1 ',true],
            [false,false],[0,false],['0',false],['true',false],[undefined,false]]) {
        const {question}=propose();
        Object.assign(question.parts[0],{blankanswer:'Co',blankalt1:'Cobalt',casesensitive:flag});
        const original=structuredClone(question);
        const rows=savedLabelRows(question,question.diagram.id);
        assert.equal(rows[0].matchCase,strict);
        assert.equal(rows[0].alt1,'Cobalt');
        const copied=propose({rows}).question;
        assert.equal(copied.parts[0].casesensitive,strict?'1':undefined);
        for (const q of [question,copied]) {
            assert.deepEqual(missingBankLabels(q.parts,'CO, Nucleus'),strict?[1]:[]);
            assert.deepEqual(missingBankLabels(q.parts,'Cobalt, Nucleus'),[]);
        }
        assert.deepEqual(question,original);
    }
});
test('Typed-only keeps keys and alternatives out of the public diagram',()=>{
    const {question:q}=propose({extra:'SHOULD NOT APPEAR',order:['Wall','Nucleus','SECRET']});
    assert.deepEqual(q.diagram,{id:'cell-diagram',alt:example().alt});
    assert.equal(q.type,'multipart');
    assert.equal(q.points,2);
    assert.deepEqual(q.parts[0],{type:'string',points:.25,blankanswer:'Wall',blankalt1:'Cell wall',
        prompt:'A ___',pin:{x:10,y:50,width:26}});
    assert.equal(q.parts[1].casesensitive,'1');
    assert.equal(q.parts[1].pin.x,89.5);
});
test('Bank order is independent of position and private alternatives stay out',()=>{
    const extra='Chloroplast,\nPlastid';
    const {question:q,order}=propose({bank:true,extra});
    assert.deepEqual(q.diagram.labels.split(', ').sort(),['Chloroplast','Nucleus','Plastid','Wall']);
    assert.deepEqual(propose({bank:true,extra,order}).question,q);
    for (const inputs of [['A','B'],['B','A']]) {
        assert.deepEqual(mixLabelTerms(inputs,[],()=>0),['B','A']);
        assert.deepEqual(mixLabelTerms(inputs,[],()=>.99),['A','B']);
    }
    assert.ok(propose({bank:true,order:['Nucleus','PRIVATE']}).question.diagram.labels.indexOf('PRIVATE')<0);
});
test('Native symbol aliases cannot earn credit as apparent distractors',()=>{
    for (const [name,alias] of [['α','alpha'],['β-actin','beta-actin'],['Ω','omega'],['Σ','sigma'],
        ['Na−','Na-'],['H₂O','H_2O'],['Ca²','Ca^2'],['50°','50degree'],['m·s','m*s'],
        ['3÷4','3/4'],['O’Connor',"O'Connor"],['n→∞','n→oo'],['infty','oo'],['√2','sqrt2']]) {
        const model=example({bank:true,extra:alias});
        model.rows[0].name=name;
        assert.match(labelQuestion(model).error,/distractor repeats/,name);
        model.extra='Vacuole';
        const saved=labelQuestion(model).question;
        assert.equal(saved.parts[0].blankanswer,name);
        assert.ok(saved.diagram.labels.split(', ').includes(name));
        saved.diagram.labels+=', '+alias;
        assert.equal(validateLabelActivity(saved),false);
        model.rows[1].alt2=alias;
        assert.match(labelQuestion(model).error,/already an answer/);
    }
    const model=example();
    model.rows[0].name='H₂O';
    model.rows[0].alt1='H2O';
    assert.equal(labelQuestion(model).question.parts[0].blankalt1,'H2O');
    model.rows[0].name='alpha ·or· beta';
    assert.ok(labelQuestion(model).error);
    model.rows[0].name='β-actin';
    model.prompt='Identify the beta-actin.';
    assert.ok(labelQuestion(model).error);
});
test('Only a complete saved exercise can be reopened offline',()=>{
    for (const opts of [{},{bank:true,extra:'Vacuole, Golgi apparatus'}]) {
        const {question:q}=propose(opts);
        assert.equal(validateLabelActivity(q),true);
        for (const extra of [{points:3},{type:'number'},{format:'private'},{title:'Other'},
            {diagram:{...q.diagram,labels:'Wall, PRIVATE'}},{diagram:{...q.diagram,answer:'SECRET'}},
            {parts:[{...q.parts[0],prompt:'Wall ___'},q.parts[1]]},
            {parts:[{...q.parts[0],pin:{x:'10',y:50,width:26}},q.parts[1]]}]) {
            assert.equal(validateLabelActivity({...q,...extra}),false,JSON.stringify(extra));
        }
    }
    for (const value of [null,false,{},[],{type:'multipart',diagram:{id:'xyz'},parts:[null,null]}])
        assert.equal(validateLabelActivity(value),false);
});
test('Case-sensitive grading can distinguish chemical labels only if both grade case',()=>{
    const model=example({bank:true});
    model.rows[0].name='Co';
    model.rows[1].name='CO';
    assert.match(labelQuestion(model).error,/Match capitalization/);
    model.rows[0].matchCase=true;
    const {question}=labelQuestion(model);
    assert.equal(validateLabelActivity(question),true);
    assert.deepEqual(question.diagram.labels.split(', ').sort(),['CO','Co']);
    assert.ok(question.parts.every(part=>part.casesensitive==='1'));
    model.rows[1].matchCase=false;
    assert.match(labelQuestion(model).error,/Match capitalization/);
    model.rows[1].matchCase=true;
    model.rows[1].name='Water';
    model.extra='CO';
    assert.ok(labelQuestion(model).question);
    model.rows[0].matchCase=false;
    assert.match(labelQuestion(model).error,/distractor repeats/);
});
test('No accidental publication of a key, duplicate distractor or extra answer',()=>{
    for (const options of [{alt:'A = Wall'}, {prompt:'Find the NUCLEUS.'}, {prompt:'The cell-wall is at A.'},
        {alt:''}, {alt:'x'.repeat(501)}, {prompt:' '}, {prompt:'x'.repeat(2001)}, {id:'../wrong'},
        {bank:true,extra:'Cell wall'}, {bank:true,extra:'Vesicle, vesicle'},
        {bank:true,extra:' \nNucleus'}, {bank:true,extra:'A'.repeat(121)},
        {bank:true,extra:['A','B','C','D'].map(c=>c.repeat(98)).join(',')}]) {
        assert.ok(propose(options).error,JSON.stringify(options));
    }
});
test('Two to 26 positions, inside image, distinct names, points and markers',()=>{
    for (const change of [{x:''},{x:-1},{x:0.001},{x:[12]},{y:100.1},{x:10,y:50},{points:0},{points:[1.75]},{points:1.751},
        {points:1},{points:9999},{name:'   '},{name:'wall'},{name:'Cell   WALL'},{name:'A'},
        {name:'X'.repeat(121)},{name:'a,b'},{alt1:'Wall'},{alt2:'Nucleus'},{marker:'a'},
        {marker:'Nucleus'},{name:'*or* inner'}, {name:'___'}]) {
        const model=example();
        Object.assign(model.rows[1],change);
        assert.ok(labelQuestion(model).error,JSON.stringify(change));
    }
    const rows=Array.from({length:26},(_,i)=>({name:'Term '+i,x:i*4,y:i*4,points:1}));
    assert.equal(propose({rows}).question.parts.length,26);
    assert.ok(propose({rows:rows.slice(0,1)}).error);
    assert.ok(propose({rows:[...rows,rows[0]]}).error);
});
test('Existing key is private input only. A changed student image cannot inherit stale positions.',()=>{
    const {question:q}=propose();
    const before=structuredClone(q);
    const same=savedLabelRows(q,q.diagram.id);
    assert.deepEqual(labelQuestion(example({rows:same})).question,q);
    const changed=savedLabelRows(q,'another-id');
    assert.ok(changed.every(row=>row.x==='' && row.y==='' && !row.width && !row.marker));
    assert.deepEqual(changed.map(row=>row.name),['Wall','Nucleus']);
    changed[0].name='OTHER';
    assert.deepEqual(q,before);
    assert.equal(savedLabelRows({...q,bestOf:1},q.diagram.id),undefined);
    assert.equal(savedLabelRows({...q,type:'essay'},q.diagram.id),undefined);
    q.parts[0].prompt={match:1};
    assert.equal(validateLabelActivity(q),false);
    q.parts[0].type='number';
    assert.equal(savedLabelRows(q,q.diagram.id),undefined);
});
