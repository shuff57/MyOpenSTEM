import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {missingPrintedNames,printedNameReview} from '../javascript/stemstudio-printed-names.js';
import {needsReview,reviewMessage} from '../javascript/stemstudio-review.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';

const base={worksheetImport:true,approved:true,points:3,type:'multipart',
    diagram:{id:'cell-diagram',alt:'Numbered features.'},
    prompt:'Label the drawing. Where two names are shown, either is acceptable.',
    parts:[{type:'string',prompt:'(a) First feature: ___',blankanswer:'Blade',points:2},
        {type:'string',prompt:'(b) Last feature: ___',blankanswer:'Stem',points:1}]};
const first=changes=>({...base,parts:[{...base.parts[0],...changes},base.parts[1]]});
const decision=printedNameReview(base)[0].decision;
const marked=first({onePrintedName:decision});
const both={...base,parts:[{...base.parts[0],blankalt1:'Lamina'}, {...base.parts[1],blankalt2:'Stalk'}]};
const single={...base,...base.parts[0],parts:undefined,prompt:'Either name is acceptable. First feature: ___'};
const cases=[
    [base,[1,2]],[both,[]],[marked,[2]],
    [{...marked,diagram:{id:'different'}},[1,2]],
    [{...marked,prompt:base.prompt+' Identify them.'},[1,2]],
    [first({onePrintedName:decision,blankanswer:'New label'}),[1,2]],
    [first({onePrintedName:decision,prompt:'Second one: ___'}),[1,2]],
    [first({onePrintedName:true}),[1,2]],
    [first({blankalt1:'\u00a0bLaDe '}),[1,2]],
    [first({blankalt2:'Lamina'}),[2]],
    [first({blankanswer:'',blankalt1:'Blade',blankalt2:'Lamina'}),[1,2]],
    [first({type:'essay'}),[2]],
    [single,[1]],[{...single,blankalt1:'Lamina'},[]],
    [{...single,onePrintedName:{answer:'Blade',prompt:single.prompt,directions:single.prompt,image:base.diagram.id}},[1]],
    [{...base,prompt:'Identify the feature. You may enter either of the two printed names.'},[1,2]],
    [{...base,prompt:'Both labels are correct.'},[1,2]],
    [{...base,prompt:'Do not use either word from the table.'},[]],
    [{...base,prompt:'Use either side of the page.'},[]],
    [{...base,prompt:'Name the plant. Do not abbreviate. Either spelling is allowed.'},[1,2]],
    [{...base,prompt:'Complete each blank.',parts:[{...base.parts[0],prompt:'Accept either term. ___'},base.parts[1]]},[1]],
    [{...base,worksheetImport:false},[]]
];

test('A missing name stops approval on the same fields in Studio and PHP',()=>{
    const rows=cases.map(([item])=>item);
    const before=structuredClone(rows);
    const php=JSON.parse(execFileSync(process.env.PHP_BIN||'php',['-r',
        "require 'includes/worksheetprintednames.php';echo json_encode(array_map('stemStudioMissingPrintedNames',json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR)));"
    ],{cwd:new URL('..',import.meta.url),input:JSON.stringify(rows)}));
    for (const [i,[item,want]] of cases.entries()) {
        assert.deepEqual(missingPrintedNames(item).map(r=>r.i+1),want,'JS '+i);
        assert.deepEqual(php[i],want,'PHP '+i);
        if (want.length) {
            assert.ok(needsReview(item));
            const issues=worksheetQuestion(item,i).issues.filter(t=>t.label==='Check accepted names');
            assert.ok(issues.every(t=>t.approvalHold && t.kind==='key' && t.field.startsWith('blank')));
            assert.deepEqual(issues.map(t=>(t.part??0)+1),want);
        }
    }
    assert.deepEqual(rows,before);
    const sourceWarning='Check the scan. The worksheet allows more than one name. Check the accepted answers for part(s) 1, 2 and add each allowed name before approving.';
    const text=reviewMessage({...both,sourceWarning});
    assert.ok(text.includes('Check the scan.') && !text.includes('1, 2'));
});
