import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import test from 'node:test';
import {pageReference} from '../javascript/stemstudio-review.js';

test('Review holds ambiguous visible rows and columns without changing the source table',()=>{
    const php=fileURLToPath(new URL('./stemstudio_visual_collisions.php',import.meta.url));
    const cases=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',[php,'--examples']));
    for (const [prompt,review] of cases) {
        const q={worksheetImport:true,type:'number',sourcePage:1,prompt};
        const last=prompt.lastIndexOf('\n');
        const data=prompt.slice(0,last),task=prompt.slice(last+1);
        const questions=[q,{...q,type:'multipart',prompt:data,parts:[{prompt:task},{prompt:'Explain.'}]}];
        if (data.includes('|') && !/\[\s*(?:blank\s*)?\]/iu.test(data)) {
            const rows=data.split('\n').map(line=>line.split('|').map(s=>s.replace(/^[ \t]+|[ \t]+$/g,'')));
            questions.push({...q,type:'table',prompt:task,table:{rows}});
        }
        for (const item of questions) {
            const before=structuredClone(item);
            assert.equal(!!pageReference(item)?.local,review,prompt);
            assert.deepEqual(item,before);
        }
    }
});
