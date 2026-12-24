// node --experimental-default-type=module --test tests/stemstudio_template_reuse.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import {templates} from '../javascript/stemstudio-templates.js';
import {matchesFigure} from '../javascript/stemstudio-figure-preview.js';
import {describeTemplate,questionFormats,templateQuery} from '../javascript/stemstudio-template-discovery.js';

const entries=templates().map(describeTemplate);
const found=(entry,text)=>!!matchesFigure(entry,null,templateQuery(text));

test('every starter can be found by its tile, course, format or printed first version',()=>{
    const subjects=new Set();
    for (const entry of entries) {
        subjects.add(entry.subject);
        const q=entry.question;
        const visible=q.prompt.replace('{{value}}',q.variants?.split(',')[0]??'');
        for (const text of [entry.subject,entry.title,entry.topic,entry.unit,visible,entry.formatSummary,
            ...entry.formats.map(k=>questionFormats[k])]) {
            assert.ok(found(entry,text),entry.title+' · '+text);
        }
        const types=[q.type,...(q.parts??[]).map(part=>part.type)];
        for (const [key,list] of Object.entries({number:['number'],text:['string'],
            expression:['numfunc','chemeqn'],selection:['choices','multans','matching']})) {
            assert.equal(entry.formats.includes(key),types.some(type=>list.includes(type)),entry.title+' · '+key);
        }
        assert.equal(entry.formats.length,new Set(entry.formats).size);
    }
    assert.ok(subjects.size>=19);
});

test('search includes public prompts and response types without disclosing the grading fields',()=>{
    const fixed={type:'number',prompt:'A trial uses {{value}} grams.',points:1,number:'810371',
        variants:'7643,810371\n9181,429053'};
    const mixed={type:'multipart',points:3,prompt:'Answer these questions.',parts:[
        {type:'numfunc',points:1,prompt:'Find the speed.',expression:'privateexpression'},
        {type:'choices',points:1,prompt:'Choose the vessel.',correct:'privatechoice',wrong1:'privateother'},
        {type:'string',points:1,prompt:'Label the ___',blankanswer:'privatekey',blankalt1:'privatealias'}
    ]};
    for (const question of [fixed,mixed]) {
        const original=structuredClone(question);
        const entry=describeTemplate({subject:'Physics',title:'Lab',question});
        for (const key of ['810371','429053','privateexpression','privatechoice','privateother','privatekey','privatealias'])
            assert.ok(!found(entry,key),key);
        if (question===fixed) assert.ok(found(entry,'A trial uses 7643 grams.'));
        else for (const text of ['physics speed','vessel','expressions or equations','choice or matching','short text'])
            assert.ok(found(entry,text),text);
        assert.deepEqual(question,original);
    }
});
