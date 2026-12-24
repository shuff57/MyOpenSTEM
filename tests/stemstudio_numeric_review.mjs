import assert from 'node:assert/strict';
import test from 'node:test';
import {numericChoice,numericProposals} from '../javascript/stemstudio-numeric-review.js';

const source=Object.freeze({type:'essay',worksheetImport:true,title:'Worksheet',points:5,
    sourcePage:3,sourceLabel:'Part 2',verified:true,answerVerified:true,answerSeal:'checked',approved:false});
const angle=Object.freeze({...source,prompt:'Find angle x.',referenceKey:'x = 85°',
    diagram:Object.freeze({id:'worksheet-angle',alt:'Two intersecting lines'})});
const length=Object.freeze({...source,prompt:'How far did the cyclist travel?',referenceKey:'24.50 km'});

test('The review queue skips held, ambiguous and already graded responses without reordering the draft',()=>{
    const unsafe=[null,undefined,{},...[angle,length].flatMap(item=>[
        {type:'number'}, {worksheetImport:false}, {approved:true}, {points:0}, {points:2.5}, {points:9999},
        {referenceKey:null}, {prompt:null}, {diagram:{id:'diagram',labels:[]}}, {sourceGroup:'linked'},
        {rubric:'Use the correct method'}, {hintNotes:'Provide a hint'}, {gradingRules:{}},
        {partial:false}, {tolerance:'0'}, {targets:[]}, {fields:[]}, {units:'m'}, {responsePlan:{}},
        {referenceKey:item.referenceKey+' or another response'}, {prompt:item.prompt+' Explain your work.'}
    ].map(change=>({...item,...change}))),
    {...angle,diagram:null},{...angle,referenceKey:'y = 85°'},{...length,referenceKey:'24 min'}];
    const rows=numericProposals([angle,...unsafe,length]);
    assert.deepEqual(rows.map(row=>row.index),[0,unsafe.length+1]);
    assert.equal(rows[0].item,angle);
    assert.equal(rows[1].item,length);
    assert.deepEqual(rows.map(row=>row.tolerance),['0','0']);
});

test('Teacher corrections invalidate old checks, leave originals intact and preserve the figure and points',()=>{
    const [first,second]=numericProposals([angle,length]);
    const {next,range}=numericChoice({...first,prompt:'Find x using the marked parallel lines.',number:'85.5',tolerance:'.25'});
    assert.equal(range,'85.25° through 85.75°, including both limits');
    assert.equal(next.number,'85.5');
    assert.equal(next.tolerance,'0.25');
    assert.equal(next.diagram,angle.diagram);
    assert.equal(next.points,5);
    assert.equal(next.sourcePage,3);
    assert.equal('referenceKey' in next,false);
    assert.equal(angle.referenceKey,'x = 85°');
    const measured=numericChoice({...second,tolerance:'0.0001'});
    assert.equal(measured.next.number,'24.50');
    assert.equal(measured.next.units,'km');
    assert.equal(measured.range,'24.4999 km through 24.5001 km, including both limits');
    for (const item of [next,measured.next]) {
        assert.equal(item.type,'number');
        assert.equal(item.approved,false);
        assert.equal(item.verified,false);
        assert.equal(item.answerVerified,false);
        assert.equal('answerSeal' in item,false);
    }
});

test('Reject invalid teacher edits and a tolerance covering the entire angle range',()=>{
    const [first,second]=numericProposals([angle,length]);
    for (const row of [first,second]) {
        for (const tolerance of ['','-0.5','0.00153','1,2','+1','1e3','1°','NaN','Infinity'])
            assert.equal(numericChoice({...row,tolerance}).field,'tolerance',tolerance);
    }
    assert.equal(numericChoice({...first,prompt:'  '}).field,'prompt');
    assert.equal(numericChoice({...first,number:'360.0001'}).field,'number');
    assert.equal(numericChoice({...first,number:'180',tolerance:'180'}).field,'tolerance');
    assert.equal(numericChoice({...first,number:'0',tolerance:'0'}).range,'Exactly 0°');
});

test('Cropped angle questions need the missing heading or a visible-marks decision for the current wording',()=>{
    const [row]=numericProposals([angle]);
    assert.equal(numericChoice(row).field,'context');
    const checked={...row,checkedPrompt:row.prompt};
    const {next}=numericChoice(checked);
    assert.equal(next.approved,false);
    assert.ok(!Object.hasOwn(next,'checkedPrompt'));
    assert.equal(numericChoice({...checked,prompt:'Find x.'}).field,'context');
    for (const [text,limit] of [['The outer angle is a right angle.',90],['The three angles form a straight line.',180],
        ['The angles meet around a point.',360]]) {
        const prompt=text+' Find x.';
        assert.equal(numericChoice({...row,prompt,number:String(limit)}).field,'number');
        assert.equal(numericChoice({...row,prompt,number:'0'}).field,'number');
        assert.ok(numericChoice({...row,prompt}).next.prompt.startsWith(prompt));
    }
});
