// Local, no renderer. Pair with stemstudio_figure_answer_conversion.py.
import assert from 'node:assert/strict';
import test from 'node:test';
import {textAnswerPrompt} from '../javascript/stemstudio-part-answers.js';
import {sharedBlank} from '../javascript/stemstudio-review.js';
import {referenceExamples} from '../javascript/stemstudio-shared-blank.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';

test('A teacher can explicitly keep a printed example without losing its marks or the real question',()=>{
    const q={worksheetImport:true,type:'string',points:2,blankanswer:'O',prompt:'Example: “Fe ___.”\nEnter the oxygen symbol [blank].'};
    const original=structuredClone(q);
    const [preview]=referenceExamples(q);
    assert.deepEqual(q,original);
    assert.equal(preview.prompt,'Context (for reference only)\nExample: “Fe ___.”\n\nQuestion\nEnter the oxygen symbol ___.');
    for (const br of ['\n','\r\n','\u0085','\u2028','\u2029']) {
        const prompt=preview.prompt.replaceAll('\n',br);
        for (const source of [prompt,prompt+br+'Work | Answer'+br+'___ | ___']) {
            const active={...q,prompt:source};
            assert.ok(!sharedBlank(active));
            assert.ok(!worksheetQuestion(active,0).issues.some(x=>x.label==='Use one ___'));
            assert.equal(sharedBlank({...active,prompt:source+br+'And nitrogen ___.'}).merged,2);
        }
    }
    for (const change of [{prompt:'First ___ cm. Second ___ cm.'},{pin:{x:50,y:20}},
            {worksheetImport:false},{prompt:'Example ___\n___'},{prompt:preview.prompt},
            {prompt:'Example ___\n'+('X'.repeat(1990))+' ___.'},{prompt:'Complete "___" and ___.'}]) {
        assert.deepEqual(referenceExamples({...q,...change}),[]);
    }
});

test('Reuse one writing space and preserve its surroundings, including the exact source line breaks',()=>{
    for (const br of ['\n','\r\n','\r','\u0085','\u2028','\u2029']) {
        const context=['Context from exercise 8a (for reference only)','Read Δt: ___ s.','',
            'Question','Formula | Substitution | Answer','___ | [blank] | ___',''].join(br);
        for (const marker of ['__','___','________','[blank]','[BLANK]']) {
            const prompt=context+'☀️  Name the '+br+'energy source: '+marker+'.';
            assert.equal(textAnswerPrompt(prompt),context+'☀️  Name the '+br+'energy source: ___.');
        }
        assert.equal(textAnswerPrompt(context+'Identify the cell.'),context+'Identify the cell. ___');
        assert.equal(textAnswerPrompt(context+'First __, then [blank].'),undefined);
    }
});

test('A new response outside a work grid stays distinct from the scratch cells',()=>{
    const grid='Show your work.\nFormula | Substitution | Answer\n___ | ___ | ___';
    const prompt=textAnswerPrompt(grid);
    assert.equal(prompt,grid+'\n___');
    assert.equal(sharedBlank({worksheetImport:true,type:'string',prompt}),undefined);
    assert.equal(textAnswerPrompt(prompt),prompt);
    assert.equal(textAnswerPrompt('Distance | Time\n__ | [blank]'),undefined);
});
