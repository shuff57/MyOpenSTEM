import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import test from 'node:test';
import {sharedBlank,needsReview} from '../javascript/stemstudio-review.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';
import {resolveBlank} from '../javascript/stemstudio-shared-blank.js';

const prompt='Mass (Response A) g. Length (Response B) cm.';
const parts=[{type:'number',points:2,prompt:'Response B. Length in centimetres.',number:'5'},
    {type:'number',points:1,prompt:'Response A. Mass in grams.',number:'4'}];
const item={worksheetImport:true,approved:true,type:'multipart',points:3,sharedResponses:['Response A','Response B'],prompt,parts};
const unlabelled=parts.map(p=>({...p,prompt:p.prompt.slice(12)}));
const off='Record both measurements.';

test('only registered response links need one prompt marker and one owner, in any part order',()=>{
    const valid=[
        item,{...item,parts:[...parts].reverse()},
        {...item,prompt:'Mass (Response A) g. Width (Response B) cm.'},
        {...item,prompt:'Mass (Response A) g.',parts:[{...parts[0],prompt:'Response B. Length (Response B) cm.'},parts[1]]},
        {...item,prompt:off,parts:unlabelled}, // Both ends deliberately removed.
        {...item,worksheetImport:false,prompt:off},
        {...item,worksheetImport:false,prompt:prompt+' (Response A)'},
        {...item,sharedResponses:undefined,prompt:prompt+' (Response A)'},
        {...item,sharedResponses:undefined,parts:unlabelled},
        {...item,prompt:prompt+' (Response C) (Response C)'}
    ];
    const invalid=[
        {...item,prompt:off},
        {...item,prompt:'Length (Response B) cm.'},
        {...item,prompt:prompt+' (Response A)'},
        {...item,prompt:prompt.replace('Response B','Response A')},
        {...item,parts:[parts[0],{...parts[1],prompt:'Response A. Also (Response B).'}]},
        {...item,parts:[parts[1],parts[1]]}
    ];
    const checks=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['-r',String.raw`
        require "includes/sanitize.php";
        require 'includes/stemstudio.php';
        require 'includes/stemstudioauthor.php';
        require 'includes/stemstudioconversion.php';
        $CFG['GEN']['filesigsecret']=[random_bytes(32)];
        $rows=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
        $out=[];
        foreach ($rows as $q) {
            $blocked=false;
            try { stemStudioCompileQuestion($q,true); }
            catch (InvalidArgumentException $e) { $blocked=true; }
            $saved=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
            $out[]=[stemStudioUnassignedPrompt($q),$blocked,!empty($saved['approved'])];
        }
        echo json_encode($out,JSON_THROW_ON_ERROR);
    `],{cwd:new URL('..',import.meta.url),input:JSON.stringify([...valid,...invalid])}));
    [...valid,...invalid].forEach((q,i)=>{
        const blocked=i>=valid.length, why='fixture '+i;
        assert.equal(!!sharedBlank(q),blocked,why);
        assert.equal(needsReview(q),blocked,why);
        assert.deepEqual(checks[i].slice(0,2),[blocked,blocked],why);
        if (q.worksheetImport) assert.equal(checks[i][2],!blocked,why);
        if (blocked) {
            assert.ok(sharedBlank(q).repair,why);
            assert.ok(worksheetQuestion(q,0).issues.some(t=>t.field==='prompt' && t.approvalHold && t.length>0),why);
            for (const key of ['essay','part0','workspace','all-essay']) assert.equal(resolveBlank(q,key),undefined,why);
        }
    });
});

test('a detached marker can be explicitly relinked or retired with the existing controls',()=>{
    const unlinked={...item,parts:[parts[0],unlabelled[1]]};
    assert.equal(sharedBlank(unlinked).name,'Response A');
    const relink=resolveBlank(unlinked,'part1');
    assert.deepEqual(relink.parts,parts);
    assert.equal(sharedBlank({...unlinked,...relink}),undefined);
    const retired=resolveBlank(unlinked,'workspace');
    assert.deepEqual(retired.parts,unlinked.parts);
    assert.equal(sharedBlank({...unlinked,...retired}),undefined);
});
