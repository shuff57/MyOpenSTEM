// Offline from the project root. Set PHP_BIN if the renderer uses a wrapper.
// node --test tests/stemstudio_angle_splits.mjs
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import test from 'node:test';
import {printedProposal} from '../javascript/stemstudio-request-parts.js';
import {resolveBlank,splitTypedBlanks} from '../javascript/stemstudio-shared-blank.js';
import {sharedBlank} from '../javascript/stemstudio-review.js';

const straight='The angles lie on a straight line.';
const right='The two angles form a right angle.';
const section='Use these directions only for the responses marked here.';
const lines=['Angle r: ___°','Angle s: [blank]°','Angle t: ___°'];
const essay=prompt=>({worksheetImport:true,type:'essay',points:3,prompt,referenceKey:'PRIVATE'});
const reorder=q=>({...q,parts:[...q.parts].reverse()});
const remove=(q,i)=>({...q,parts:q.parts.filter((_,n)=>n!==i),points:q.points-q.parts[i].points});
const apply=(q,{prompt,points,parts,sharedResponses})=>({...q,type:'multipart',prompt,points,parts,
    ...(sharedResponses?{sharedResponses}:{})});

test('keep leading angle facts above the first check including wrapped source lines',()=>{
    for (const nl of ['\n','\r\n','\r','\u2028']) for (const heading of [right,straight,
        'The 3 angles meet around a point.','In this diagram,\nthe outer angle is a right angle.',
        'The angles form a\nstraight line.']) {
        const prompt=['Use the printed measurements.',heading,...lines].join('\n');
        const item=essay(prompt.replaceAll('\n',nl)),before=structuredClone(item);
        const first=1+heading.split('\n').length;
        for (let start=0;start<first;start++)
            assert.match(printedProposal(item,[start,first+1,first+2]).error,/shared directions/);
        const result=printedProposal(item,[first,first+1,first+2]);
        assert.equal(result.prompt,'Use the printed measurements.\n'+heading);
        assert.deepEqual(result.parts.map(p=>p.prompt),lines);
        assert.ok(result.parts.every(p=>p.referenceKey==='' && p.points===1));
        assert.equal(remove(reorder(result),2).prompt,result.prompt);
        assert.deepEqual(item,before);
    }
});

test('separate drawings keep their own facts, captions and units without assigning ranges',()=>{
    const first=['Diagram A',straight,lines[0]],second=['Diagram B',right,lines[1]];
    const item=essay([...first,...second].join('\n'));
    const separate=printedProposal(item,[0,3]);
    assert.deepEqual(reorder(separate).parts.map(p=>p.prompt),[second.join('\n'),first.join('\n')]);
    for (const starts of [[2,5],[0,5],[2,3],[0,3,5]])
        assert.match(printedProposal(item,starts).error,/each angle statement/);
    const local=printedProposal(essay(['Length: ___ cm',right,lines[1]].join('\n')),[0,1]);
    assert.equal(local.parts[1].prompt,right+'\n'+lines[1]);
    for (const topic of ['Angles on a straight line','Find all angles.','The angles might form a right angle.',
        'The angles form a right angle only in Diagram B.','The angles on a straight line are shown below.',
        right+' Find r.','The plants grew in sunlight.']) {
        const ordinary=printedProposal(essay([topic,...lines].join('\n')),[0,2,3]);
        assert.equal(ordinary.parts[0].prompt,topic+'\n'+lines[0]);
    }
});

function nested(lead=straight) {
    return {worksheetImport:true,type:'multipart',points:3,prompt:'Use the two diagrams.',parts:[
        {type:'number',prompt:'Length in cm',points:1,number:'12'},
        {type:'number',prompt:[lead,...lines.slice(0,2)].join('\n'),points:2,
            number:'55',referenceKey:'PRIVATE',tolerance:'0'}]};
}
function split(item=nested()) {
    const q=apply(item,splitTypedBlanks(item,'Response B'));
    q.parts[1].number='125';
    return q;
}

test('a local angle premise follows the named markers, independent of outer part order',()=>{
    const item=nested(),before=structuredClone(item);
    const q=split(item);
    assert.deepEqual(item,before);
    assert.equal(q.prompt,item.prompt+'\n\n'+section+'\n'+straight+'\nAngle r: (Response A)°\nAngle s: (Response B)°');
    assert.deepEqual(q.parts[0],item.parts[0]);
    assert.deepEqual(q.parts.map(p=>p.points),[1,1,1]);
    assert.deepEqual(q.parts.map(p=>p.referenceKey),[undefined,undefined,'PRIVATE']);
    assert.doesNotMatch(q.prompt,/Parts \d+|PRIVATE/);
    assert.equal(sharedBlank(reorder(q)),undefined);
    assert.equal(sharedBlank(remove(q,0)),undefined);
    const lost=remove(q,1);
    assert.equal(sharedBlank(lost).name,'Response A');
    const repaired=apply(lost,resolveBlank(lost,'workspace'));
    assert.ok(repaired.prompt.includes(straight+'\nAngle r: (ungraded workspace)°\nAngle s: (Response B)°'));
    assert.equal(sharedBlank(repaired),undefined);
    assert.equal(splitTypedBlanks({...item,prompt:'x'.repeat(1910)}),undefined);
    const contextual=split(nested('Angles on a straight line'));
    assert.ok(!contextual.prompt.includes(section));
    assert.ok(split(nested(right+' Write both values in degrees.')).prompt.includes(section));
    for (const join of [' ','\r\n','\v','\u0085','\u2028']) {
        const directions='Use Diagram B.'+join+right;
        assert.ok(split(nested(directions)).prompt.includes(section+'\n'+directions));
    }
    assert.ok(!splitTypedBlanks({...item.parts[1],worksheetImport:true}).prompt.includes(section));
});

test('two independently split local groups keep separate printed givens after deletion and reorder',()=>{
    const a=nested(),b=nested(right);
    const both={...a,points:4,parts:[a.parts[1],b.parts[1]]};
    const one=apply(both,splitTypedBlanks(both,'Response B'));
    const two=apply(one,splitTypedBlanks(one,'Response D'));
    assert.equal(two.prompt.split(section).length,3);
    assert.equal(sharedBlank(reorder(two)),undefined);
    assert.deepEqual(two.sharedResponses,['Response A','Response B','Response C','Response D']);
    assert.ok(two.prompt.includes(straight+'\nAngle r: (Response A)°\nAngle s: (Response B)°'));
    assert.ok(two.prompt.includes(right+'\nAngle r: (Response C)°\nAngle s: (Response D)°'));
    assert.equal(sharedBlank(remove(reorder(two),1)).name,'Response C');
});

test('saved split directions reach the native student and paper prompts without private references',()=>{
    const input=essay([straight,...lines].join('\n'));
    const written=apply(input,printedProposal(input,[1,2,3]));
    const typed=split(),orphan=remove(typed,1);
    const rows=[written,remove(reorder(written),2),typed,reorder(typed),remove(typed,0),
        apply(orphan,resolveBlank(orphan,'workspace')),orphan];
    const script=`
        require_once 'includes/sanitize.php';
        require_once 'includes/stemstudio.php';
        require_once 'includes/stemstudioauthor.php';
        require_once 'includes/stemstudioconversion.php';
        require_once 'includes/stemstudioworksheet.php';
        $DBH=new PDO('sqlite::memory:');
        $CFG['GEN']['filesigsecret']=random_bytes(32);
        $myrights=40;
        $_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
        $_SERVER['HTTP_HOST']='localhost';
        $_SERVER['REMOTE_ADDR']='127.0.0.1';
        $imasroot='';
        $out=[];
        foreach (json_decode(stream_get_contents(STDIN),true) as $row) {
            $draft=stemStudioNormalizeDraft(['questions'=>[$row]]);
            $item=stemStudioRecoverWorksheetFields($draft)['questions'][0];
            if (stemStudioUnassignedPrompt($item)) {
                $out[]='unassigned';
                continue;
            }
            $item['approved']=true;
            $native=stemStudioCompileQuestion($item,true);
            $student=stemStudioRender($DBH,$native,7,true,false);
            $html=$student['html'];
            $paper=stemStudioWorksheetHtml($html);
            $out[]=[$item['prompt'],$student['errors']??[],substr_count($html,'name="qn'),$html,$paper];
        }
        echo json_encode($out);
    `;
    const results=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['-d','display_errors=stderr','-r',script],{input:JSON.stringify(rows)}));
    assert.equal(results.pop(),'unassigned');
    assert.equal(results.length,rows.length-1);
    for (const [i,[prompt,errors,fields,online,paper]] of results.entries()) {
        assert.equal(prompt,rows[i].prompt);
        assert.deepEqual(errors,[]);
        assert.equal(fields,rows[i].parts.length);
        for (const html of [online,paper]) {
            assert.doesNotMatch(html,/PRIVATE/);
            assert.equal(html.split(straight).length,2);
            assert.equal(html.includes(section),i>=2);
            if (i>=2) assert.ok(html.includes('(Response B)'));
        }
    }
});
