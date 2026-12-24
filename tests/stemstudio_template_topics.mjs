// Run with node --test tests/stemstudio_template_topics.mjs.
import test from 'node:test';
import assert from 'node:assert/strict';
import {templates} from '../javascript/stemstudio-templates.js';
import {describeTemplate,templateQuery} from '../javascript/stemstudio-template-discovery.js';
import {matchesFigure} from '../javascript/stemstudio-figure-preview.js';

const entries=templates().map(describeTemplate);
const score=(entry,query)=>matchesFigure(entry,null,templateQuery(query));
function results(query) {
    const search=templateQuery(query);
    return entries.map(entry=>({entry,rank:matchesFigure(entry,null,search)}))
        .filter(hit=>hit.rank>0).sort((a,b)=>b.rank-a.rank).map(hit=>hit.entry.title);
}
const fixture=(title,question={})=>describeTemplate({title,subject:'Testing',
    question:{type:'string',prompt:'Read the topic.',points:1,...question}});

test('Everyday lesson searches favor the relevant activity over an incidental mention',()=>{
    for (const [query,title] of [
        ['Algebra I solving equations','Solve a linear equation'],
        ['IM1 linear functions','Graph a linear function'],
        ['Algebra II quadratics','Quadratic roots'],
        ['area of triangles','Interactive triangle area'],
        ['volume of a cylinder','Cylinder volume'],
        ['PHYSICS ohms law','Ohm’s law'],
        ['Newton’s laws','Newton’s second law'],
        ['chem balancing chemical equations','Balance an equation'],
        ['chemistry molarity','Molar concentration'],
        ['Biology Punnett squares','Complete a Punnett square'],
        ['cellular respiration','Matter in two cell processes'],
        ['Biology cell membrane matching','Cell functions'],
        ['Anatomy pulmonary arteries','Blood vessels in two circuits'],
        ['Chem magnesium tables','Symbols and ion charges']
    ]) assert.equal(results(query)[0],title,query);
    // A topic about the membrane takes precedence over one matching pair
    // that mentions it. The matching activity remains discoverable as well.
    assert.deepEqual(results('Biology cell membrane').slice(0,3),[
        'Red blood cells in three saline solutions','A membrane that lets urea through','Cell functions'
    ]);
    const linear=results('linear functions');
    assert.ok(linear.includes('Graph a linear function'));
    assert.ok(!linear.some(title=>title.startsWith('Quadratic functions')));
    assert.ok(!results('ions').includes('Systems of equations'));
    assert.deepEqual(results('quadratics labqxz'),[]);
});

test('Plural and singular, case, course aliases, and possessives agree',()=>{
    for (const [query,canonical] of [
        ['punnett squares','Punnett square'],['quadratics','quadratic'],
        ['ohms law',"Ohm's law"],['ohm law','Ohm’s law'],['NEWTONS LAWS','Newton’s law'],
        ['Phys forces','Physics force'],['isotopes','isotope'],['solving equations','solve equation'],
        ['Integrated Math 1 linear functions','alg I linear function'],
        ['Chem balancing equations','Chemistry balance equation'],
        ['cell organelles','cell organelle'],['anatomy pulmonary arteries','anatomy pulmonary artery']
    ]) {
        assert.ok(results(canonical).length,canonical);
        assert.deepEqual(results(query),results(canonical),query);
    }
});

test('Whole words outrank prefixes and short units, numerals and symbols do not match arbitrary substrings',()=>{
    const acceleration=fixture('Acceleration 120 millimeters');
    assert.equal(score(acceleration,'ac'),0);
    assert.ok(score(acceleration,'acc')>0);
    assert.equal(score(acceleration,'ccel'),0);
    assert.equal(score(acceleration,'12'),0);
    assert.ok(score(acceleration,'120')>0);
    assert.equal(score(acceleration,'mi'),0);
    assert.ok(score(fixture('12 mi'),'12 mi')>0);
    assert.equal(score(fixture('Nonlinear functions'),'linear functions'),0);
    assert.equal(score(fixture('Non-linear functions'),'linear functions'),0);
    assert.ok(score(fixture('Nonlinear functions'),'non-linear functions')>0);
    assert.equal(score(fixture('Known applications'),'ions'),0);
    assert.ok(score(fixture('Force'),'force')>score(fixture('Forces in a spring'),'force'));
    assert.ok(score(fixture('Thermal energy'),'energy')>score(fixture('Heat',{prompt:'Name the energy source.'}),'energy'));
    assert.ok(score(fixture('Air pressure'),'air')>score(fixture('Aircraft'),'air'));
    assert.ok(score(fixture('Átomo y energía'),'atomo energia')>0);
    assert.equal(score(fixture('gas'),'gases'),score(fixture('gas'),'gas'));
    assert.equal(score(fixture('Chemistry'),'mass'),0);
    assert.equal(score(fixture('Photosynthesis'),'???'),1);
});

test('Only public matching prompts and table givens enter the lesson index',()=>{
    const pair={type:'matching',prompt:'Connect the parts.',item1:'Femur',item4:'Tibia',
        match1:'privatepair',match4:'privateleg',item5:'outofrange'};
    const questions=[pair,{type:'multipart',parts:[pair]},
        {type:'table',table:{rows:[['Vocabulary','Category'],['Mandible',
            {answer:'privateterm',options:['privateterm','privatedistractor'],
                accept:['privatealias'],roundedSuggestion:'privateestimate'}]]}}];
    for (const q of questions) {
        const before=structuredClone(q);
        const entry=fixture('Anatomy practice',q);
        for (const word of q.type==='table'?['vocabulary','mandible','dropdown']:['femur','tibia'])
            assert.ok(score(entry,word)>0,word);
        for (const hidden of ['privatepair','privateleg','outofrange','privateterm','privatedistractor',
            'privatealias','privateestimate']) assert.equal(score(entry,hidden),0,hidden);
        assert.deepEqual(q,before);
        assert.ok(!('templateIndex' in entry.question));
    }
});
