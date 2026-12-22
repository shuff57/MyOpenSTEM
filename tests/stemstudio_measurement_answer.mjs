import assert from 'node:assert/strict';
import test from 'node:test';
import {measurementSuggestion} from '../javascript/stemstudio-measurement-answer.js';

const source=Object.freeze({
    title:'Read the graph',points:2,type:'essay',worksheetImport:true,verified:false,
    prompt:'The graph records a cycle trip and a rest.\nHow long did the rest last?',
    referenceKey:'16 minutes',diagram:Object.freeze({id:'native-wave',alt:'A graph with a scale'}),
    sourcePage:2,sourceLabel:'Travel worksheet'
});
const rejected=change=>assert.equal(measurementSuggestion({...source,...change}),null,JSON.stringify(change));
const distance='How far did the rider travel?';

test('One complete reference is private and suggests an explicit, equivalent-unit grading rule',()=>{
    const initial=JSON.stringify(source);
    assert.deepEqual(measurementSuggestion(source),{
        number:'16',units:'min',prompt:source.prompt+'\nInclude units with your answer. Equivalent measurements are accepted.'
    });
    assert.equal(JSON.stringify(source),initial);
    assert.equal(measurementSuggestion({...source,prompt:distance,referenceKey:'200 m'}).units,'m');
    assert.equal(measurementSuggestion({...source,prompt:'3. How many minutes elapsed?',referenceKey:'16min'}).units,'min');
});

test('Matching single measurements accept supported spellings and keep decimal values',()=>{
    for (const [name,words] of Object.entries({
        min:['min','minute','minutes'],h:['h','hour','hours'],s:['s','second','seconds'],
        m:['m','metre','meter','metres','meters'],cm:['cm','centimeters','centimetres'],
        mm:['mm','millimeters','millimetres'],km:['km','kilometers','kilometres'],
        g:['g','grams'],kg:['kg','kilograms'],L:['L','liters','litres'],mL:['mL','milliliters','millilitres']
    })) for (const label of words) {
        const prompt='How many '+label+' were measured?';
        const result=measurementSuggestion({...source,diagram:undefined,prompt,referenceKey:'12.50\u00a0'+label});
        assert.equal(result?.units,name,label);
        assert.equal(result?.number,'12.50',label);
        assert.equal(result.prompt.includes('12.50'),false);
    }
    for (const [query,unit] of [['What is the total length of the path?','cm'],
        ['What is the distance traveled?','km'],['What was the duration of the test?','s'],
        ['What is the mass of the sample?','kg'],['What is the volume of the sample?','mL']])
        assert.equal(measurementSuggestion({...source,prompt:query,referenceKey:'3 '+unit})?.units,unit);
});

test('Reject a multi-step, explanatory, comparative, conditional or ambiguous task',()=>{
    for (const prompt of ['Explain the graph. How long did the rest last?', 'Show your work. How long did the trip last?',
        'How long did the trip last? Include units.', 'What is the duration? Why?', 'Describe how long it took?',
        'How long did the trip last and what was the distance?', 'How long did each stage take?',
        'How long did the first or second trip last?', 'How long did the rest last? ___',
        'Record a diagram. How long did it take?', 'How long did it take in seconds?',
        'How long did it take (hours)?', 'How long did it take in days?',
        'What is the volume of the sample?', 'How long is the path?', 'How many meters are shown?',
        'Find the average speed. How long did the rest last?', 'How long did it take to the nearest minute?',
        'If you have time, explain. How long did the rest last?', 'What did the chart record?',distance,
        'How long did it take? How far was the trip?', 'How long did it take in minutes only?',
        'How long did it take, in min/s?', 'How long did it take [blank]?', 'How long did it take; give evidence?',
        'The average speed is {{speed}}. How long did it take?', 'a'.repeat(1990)+'. How long did it take?',
        undefined,null,0,{},[]]) rejected({prompt});
});

test('Hold unknown unit requests and requests to show reasoning in both conversion tools',()=>{
    for (const [prompt,referenceKey] of [
        ['What is the mass in mg?','3 kg'],['What is the mass [micrograms]?','3 g'],
        ['What is the length in µm?','3 cm'],['What is the length ( μm )?','3 cm'],
        ['What is the volume in cubic centimeters?','3 L'],['What is the volume in cm³?','3 mL'],
        ['What is the total length using feet?','3 m'],['What is the mass to milligrams?','3 kg'],
        ['Support your answer with a calculation. How long did it take?','3 min'],
        ['Include a derivation. What is the distance?','3 km']
    ]) rejected({prompt,referenceKey});
    for (const [prompt,referenceKey] of [
        ['What is the volume in the tank?','3 L'],['How far did the rider travel to school?','3 km'],
        ['How long did the walker take to get home?','3 min'],
        ['How long did the train take to reach the station?','3 min'],['What is the mass (kg)?','3 kg']
    ]) assert.ok(measurementSuggestion({...source,prompt,referenceKey}),prompt);
});

test('A magnitude without a recognized unit, a worked answer or a second suggestion never qualifies',()=>{
    for (const referenceKey of ['16','16 m','16 MIN','16 mins','16 minutes.','16 °C','16 °','16 cm²','16 kg',
        '~16 min','≈ 16 min','about 16 minutes','16 minutes if there is no traffic','16 minutes or 960 s',
        '16 ± 0.5 minutes','16 min\n17 min','16\nmin','16 minutes\n','16-17 min','16/2 min','1.6e1 min','+16 min',
        '016 min','-0.5 min','-1 min','1600000 min','16.00001 min','1,6 min','1,600 min','0x10 min','16 1/min',
        '16 min = 960 seconds','16 min\u0000','16 min<script>',null,undefined,16,[],{}]) rejected({referenceKey});
});

test('Guard teacher work, controls left by old item types, existing approvals and answer areas',()=>{
    for (const change of [{approved:true},{worksheetImport:false},{worksheetImport:'1'},{type:'number'},{type:'multipart'},
        {parts:[]},{rubric:'Score reasoning.'},{hintNotes:'Look at the axes.'},{pin:{x:1,y:2}},{number:'16'},
        {tolerance:'0'},{units:'min'},{sigfigs:'2'},{blankalt1:'other'},{blankanswer:''},{variants:'1,2'},
        {bestOf:1},{qid:2},{diagram:{id:'native-wave',labels:'Start,Finish'}},{diagram:{id:''}},{diagram:{id:'../a'}},
        {points:0},{points:2.5},{points:10000},{points:'3'},{unrecognizedField:true}]) rejected(change);
});
