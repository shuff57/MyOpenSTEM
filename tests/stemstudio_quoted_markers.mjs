// Match the layout validator, native marker offsets and the editor's
// preallocation of a string answer, without sending a request to a provider.
import assert from 'node:assert/strict';
import test from 'node:test';
import {execFileSync} from 'node:child_process';
import {promptBlanks,sharedBlank,worksheetQuestionText} from '../javascript/stemstudio-review.js';
import {textAnswerPrompt} from '../javascript/stemstudio-part-answers.js';
import {referenceExamples} from '../javascript/stemstudio-shared-blank.js';

const literal='The symbol "___" is the placeholder on the screen. How many underscores does it contain?';
const story='Read the sentence “The sample was ___ before heating.” Count the words before the placeholder.';
const number=prompt=>({worksheetImport:true,type:'number',prompt,number:'3',points:1});

test('Only a real response changes on conversion. JS and PHP agree before grading',()=>{
    const rows=[];
    for (const br of ['\n','\r\n','\r','\u0085','\u2028','\u2029']) {
        for (const prompt of [literal,story,'b. Read this text: “Σ 🍎 [blank] β.”'+br+'Count the words before the gap.',
            "Log code '__' means not recorded."+br+"Which color appears twice?"]) {
            for (const space of ['',' ___',' [blank]']) {
                const original=prompt+space;
                const active=worksheetQuestionText(original);
                const normalized=original.replace(/\r\n?|[\u0085\u2028\u2029]/g,'\n');
                const expected=normalized.replace(/_{2,}|\[blank\]/i,s=>' '.repeat(s.length));
                assert.equal(active,expected);
                assert.equal([...promptBlanks(active)].length,space?1:0);
                assert.equal(sharedBlank(number(original)),undefined);
                assert.deepEqual(referenceExamples(number(original)),[]);
                assert.equal(textAnswerPrompt(original),prompt+' ___');
                rows.push([original,expected,prompt+' ___']);
            }
        }
    }
    const native=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['-r',
        'require "includes/worksheetparts.php"; $rows=json_decode(stream_get_contents(STDIN),true); '+
        'echo json_encode(array_map(static function($row){ $s=$row[0]; return [$s,stemStudioWorksheetSlotText($s)[1],'+
        'stemStudioWorksheetLabelPrompt($s)]; },$rows));'],{input:JSON.stringify(rows)}));
    assert.deepEqual(native,rows);
});

test('A quotation alone does not hide an answer. More than one real answer still blocks approval',()=>{
    for (const prompt of ['Fill in the story: “She read ___ volumes.”',
        'Read the sentence “The sample was ___ before heating.” Complete it.',
        'The symbol "___" is the chemical symbol for iron. Which element does it identify?',
        'Read the sentence “The answer is ___.” Count the words in your response.',
        'Read the sentence “A ___ B." Count the words.',
        'Example: “Fe ___.” Write the oxygen symbol.', 'The screen shows the example "___". How many underscores does it contain?']) {
        assert.equal(worksheetQuestionText(prompt),prompt);
        assert.equal(textAnswerPrompt(prompt),prompt);
        assert.equal(sharedBlank(number(prompt+' ___')).merged,2);
    }
    const original=literal+' [blank]  Second ___';
    assert.equal(textAnswerPrompt(original),undefined);
    assert.deepEqual(sharedBlank(number(original)),{start:original.lastIndexOf('___'),length:3,merged:2});
    assert.equal(referenceExamples(number('The screen shows the example "___". How many underscores does it contain? ___')).length,1);
    for (const text of ['The code “___” means not recorded. [blank]',
        'The code “___” means not recorded. Day two was ___ . How many readings were missing?',
        'The symbol “___” is the placeholder for ___. What symbol would fit?']) {
        assert.equal(worksheetQuestionText(text),text);
        assert.equal(sharedBlank(number(text)).merged,2);
    }
});
