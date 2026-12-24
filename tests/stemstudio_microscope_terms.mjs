import test from 'node:test';
import assert from 'node:assert/strict';
import {microscopeTerms} from '../javascript/stemstudio-microscope-labels.js';

const diagram=(...answers)=>({
    prompt:'Identify the parts of a light microscope.',type:'multipart',worksheetImport:true,
    diagram:{id:'science-drawing'},responseLayout:{owner:0,fields:answers.map(()=>({kind:'label',box:[]}))},
    parts:answers.map((blankanswer,i)=>({prompt:'Label '+(i+1)+': ___',type:'string',blankanswer}))
});

test('the answer determines the suggested spelling regardless of numbering or order',()=>{
    const row=diagram('Coarse focus knob','Slide','EYEPiece','Condenser','Iris diaphragm');
    const before=structuredClone(row);
    assert.deepEqual(microscopeTerms(row),[
        {index:0,alternate:'coarse adjustment knob'},{index:1,alternate:'microscope slide'},{index:2,alternate:'ocular lens'}]);
    assert.deepEqual(row,before);
    row.parts.reverse();
    assert.deepEqual(microscopeTerms(row),[
        {index:2,alternate:'ocular lens'},{index:3,alternate:'microscope slide'},{index:4,alternate:'coarse adjustment knob'}]);
});

test('generic captions, restrictive directions and incomplete or duplicate positions stay untouched',()=>{
    const base=diagram('Eyepiece','Stage');
    base.sourceLabel='microscope.pdf';
    base.title='Microscope parts';
    base.diagram.alt='The parts of a light microscope';
    for (const edit of [
        q=>q.prompt='Name each part.',
        q=>q.prompt='Parts of a microscope. Use only the terms provided.',
        q=>q.prompt='Identify the parts of a microscope and explain their functions.',
        q=>q.prompt='Label the parts of an electron microscope.',
        q=>q.diagram.labels='Eyepiece, Stage',
        q=>delete q.diagram,
        q=>q.worksheetImport=false,
        q=>q.responseLayout.owner=1,
        q=>q.responseLayout.cropId='other',
        q=>q.responseLayout.fields.pop(),
        q=>q.responseLayout.fields[1].kind='value',
        q=>q.responseLayout.fields.forEach(f=>f.box=[1,2,3,4]),
        q=>q.parts[1].blankanswer='',
        q=>q.parts[0].type='essay',
        q=>q.parts[0].prompt='2. ___',
        q=>q.parts[0].prompt='A: use the exact name ___',
        q=>q.parts[0].prompt='1 ____ 2 ___',
        q=>q.parts.forEach((p,i)=>p.pin={x:30+i*.001,y:20})
    ]) {
        const q=structuredClone(base);
        edit(q);
        assert.deepEqual(microscopeTerms(q),[],String(edit));
    }
});

test('no overlapping accepted names, neighboring aliases or teacher overrides',()=>{
    for (const answers of [
        ['Objective','Objective lens'],['Ocular lens','Eyepieces'],['Revolving nosepiece','Condenser turret'],
        ['Power switch','Lamp switch'],['Stage','Mechanical stage'],['Iris diaphragm lever','Condenser'],
        ['Nosepiece','Stage clip'],['Slide holder','Slide clip']
    ]) assert.deepEqual(microscopeTerms(diagram(...answers)),[],JSON.stringify(answers));
    for (const field of ['blankalt1','blankalt2','casesensitive']) {
        const q=diagram('Ocular lenses','Stage');
        q.parts[0][field]='1';
        assert.deepEqual(microscopeTerms(q),[]);
    }
    const q=diagram('Eyepiece tube','Ocular lenses','Head');
    q.parts[2].blankalt2=' Eyepieces ';
    assert.deepEqual(microscopeTerms(q),[{index:0,alternate:'ocular tube'}]);
});
