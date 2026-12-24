import assert from 'node:assert/strict';
import test from 'node:test';
import {execFileSync} from 'node:child_process';
import {sharedBlank,needsReview} from '../javascript/stemstudio-review.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';
import {resolveBlank,reorderLayout} from '../javascript/stemstudio-shared-blank.js';

const stem={worksheetImport:true,type:'multipart',prompt:'Find the total ___ min.',approved:true,points:3,
    parts:[{type:'number',number:'4',points:1,prompt:'Morning'},{type:'number',number:'5',points:2,prompt:'Evening'}]};
test('approval cannot conceal a shared response, even with surrounding work grids',()=>{
    const signed={...stem,verified:true};
    assert.ok(needsReview(signed));
    assert.equal(worksheetQuestion(signed,0).status,'Needs review');
    for (const delimiter of ['\r','\n','\r\n','\u2028']) {
        const prompt='Work | Answer'+delimiter+'____ | ___';
        assert.equal(sharedBlank({...signed,prompt}),undefined);
        for (const symbol of ['[BLANK]','___']) {
            const item={...signed,prompt:prompt+delimiter+'Time '+symbol+' s, speed ___ m/s.'};
            const result=resolveBlank(item,'number');
            assert.equal(result.prompt,prompt+delimiter+'Time (Response A) s, speed ___ m/s.');
            assert.equal(result.parts[2].number,'');
            const fixed=resolveBlank({...item,...result},'string');
            assert.equal(fixed.prompt,prompt+delimiter+'Time (Response A) s, speed (Response B) m/s.');
            assert.equal(fixed.parts[3].prompt,'Response B. ___');
            assert.equal(sharedBlank({...item,...fixed}),undefined);
        }
    }
    assert.equal(sharedBlank({...stem,worksheetImport:false}),undefined);
    assert.equal(sharedBlank({...stem,type:'essay'}),undefined);
});

test('each allocation respects the teacher choice, total and previous keys',()=>{
    const before=structuredClone(stem);
    const equal=resolveBlank(stem,'string','equal');
    assert.deepEqual(equal.parts.map(p=>p.points),[1,1,1]);
    assert.equal(equal.points,3);
    const sixth=resolveBlank({...stem,points:1},'essay','equal');
    assert.deepEqual(sixth.parts.map(p=>p.points),[.34,.33,.33]);
    const preserve=resolveBlank(stem,'essay');
    assert.deepEqual(preserve.parts.map(p=>p.points),[1,2,1]);
    assert.equal(preserve.points,4);
    const rest=resolveBlank({...stem,points:5},'number');
    assert.equal(rest.points,5);
    assert.equal(rest.parts[2].points,2);
    const link=resolveBlank(stem,'part1');
    assert.equal(link.parts[1].prompt,'Response A. Evening');
    assert.equal(link.parts[1].number,'5');
    assert.deepEqual(resolveBlank(stem,'workspace').parts,stem.parts);
    assert.equal(resolveBlank(stem,'part8'),undefined);
    assert.equal(resolveBlank({...stem,bestOf:1},'number'),undefined);
    assert.deepEqual(before,stem);
});

test('one deliberate edit creates separate responses only for remaining shared blanks',()=>{
    const item={...stem,prompt:'Work | Answer\n___ | ___\nTime ___ minutes. Distance [blank] metres.'};
    const before=structuredClone(item);
    for (const type of ['number','string','essay']) {
        const all=resolveBlank(item,'all-'+type);
        assert.equal(all.index,2);
        assert.equal(all.points,5);
        assert.equal(all.added,true);
        assert.equal(all.prompt,'Work | Answer\n___ | ___\nTime (Response A) minutes. Distance (Response B) metres.');
        assert.deepEqual(all.sharedResponses,['Response A','Response B']);
        assert.deepEqual(all.parts.slice(0,2),stem.parts);
        assert.deepEqual(all.parts.slice(2).map(p=>p.type),[type,type]);
        assert.deepEqual(all.parts.map(p=>p.points),[1,2,1,1]);
        assert.deepEqual(all.excerpts.map(e=>e.prompt.slice(e.start,e.start+e.length)),['___','[blank]']);
        if (type==='number') assert.ok(all.parts.slice(2).every(p=>p.number===''));
        if (type==='string') assert.ok(all.parts.slice(2).every(p=>p.blankanswer===''));
        assert.equal(sharedBlank({...item,...all}),undefined);
        assert.equal(resolveBlank({...item,...all},'all-'+type),undefined);
        const divided=resolveBlank({...item,points:1,prompt:item.prompt+' Extra ___.'},'all-'+type,'equal');
        assert.equal(divided.points,1);
        assert.deepEqual(divided.parts.map(p=>p.points),[.2,.2,.2,.2,.2]);
        const unused=resolveBlank({...item,points:8},'all-'+type);
        assert.equal(unused.points,8);
        assert.deepEqual(unused.parts.map(p=>p.points),[1,2,2.5,2.5]);
    }
    assert.deepEqual(item,before);
    assert.equal(resolveBlank(stem,'all-essay'),undefined);
    assert.equal(resolveBlank({...item,bestOf:1},'all-essay'),undefined);
    assert.equal(resolveBlank({...item,parts:Array(7).fill(stem.parts[0])},'all-number'),undefined);
    assert.equal(resolveBlank({...item,prompt:'(Response C) ___ ___',sharedResponses:['Response C']},'all-string'),undefined);
    assert.equal(resolveBlank(item,'all-workspace'),undefined);
    assert.equal(resolveBlank(item,'all-part1'),undefined);
    assert.throws(()=>resolveBlank({...item,prompt:'x'.repeat(1989)+' ___ ___'},'all-essay'),/Shorten/);
});

test('printed boxes and one-based figure ownership follow a part reorder',()=>{
    const fields=[{kind:'value',box:[2,3,9,6]},{kind:'written',box:[]}];
    for (const owner of [0,1,2]) {
        const item={...stem,responseLayout:{owner,fields:structuredClone(fields),figureBox:[0,0,20,20]}};
        reorderLayout(item,0,1);
        assert.equal(item.responseLayout.owner,[0,2,1][owner]);
        assert.deepEqual(item.responseLayout.fields,[fields[1],fields[0]]);
        reorderLayout(item,1,0);
        assert.deepEqual(item.responseLayout,{owner,fields,figureBox:[0,0,20,20]});
    }
    const odd={...stem,responseLayout:{owner:1,fields:[fields[0]]}};
    reorderLayout(odd,0,1);
    assert.equal(odd.responseLayout,undefined);
});

test('restored links, nested scopes and older group directions preserve each response',()=>{
    const labels=stem.parts.map((p,i)=>({...p,prompt:'Blank '+(i+1)+' ___'}));
    const plain={...stem,prompt:'From ___ to ___',parts:labels};
    assert.equal(sharedBlank(plain),undefined);
    assert.ok(sharedBlank({...plain,prompt:'Parts 1–2\n'+plain.prompt}));
    const legacy={...stem,prompt:'Measurements',parts:[{...stem.parts[0],prompt:'Mass: [blank] g\nVolume?'},stem.parts[1]],
        sourceWarning:'Check the blank in the shared directions against the worksheet.'};
    assert.deepEqual(sharedBlank(legacy),{part:0,start:6,length:7});
    const linked={...legacy,...resolveBlank(legacy,'number')};
    assert.equal(sharedBlank(linked),undefined);
    const unmarked={...linked,sharedResponses:undefined,parts:linked.parts.slice(0,2)};
    assert.equal(sharedBlank(unmarked),undefined);
    const orphan={...linked,parts:linked.parts.slice(0,2)};
    assert.equal(sharedBlank(orphan).name,'Response A');
    assert.equal(sharedBlank({...orphan,...resolveBlank(orphan,'part1')}),undefined);
    assert.equal(sharedBlank({...linked,parts:[...linked.parts,linked.parts[2]]}).duplicate,true);
    const fixed=resolveBlank(orphan,'workspace');
    assert.ok(fixed.parts[0].prompt.startsWith('Mass: (ungraded workspace) g'));
    assert.equal(sharedBlank({...orphan,...fixed}),undefined);
});

test('a balanced equation uses stable formula links, even after sorting or relabeling',()=>{
    const prompt='Balance the equation: ___ H2 + ___ O2 → ___ H2O';
    const parts=['H2O','H2','O2'].map((coefficientFor,i)=>({prompt:'My label '+i,type:'number',coefficientFor}));
    assert.equal(sharedBlank({...stem,prompt,parts}),undefined);
    assert.ok(sharedBlank({...stem,prompt,parts:[parts[1],parts[1],parts[2]]}));
    assert.ok(sharedBlank({...stem,prompt,parts:parts.slice(0,2)}));
    assert.ok(sharedBlank({...stem,prompt:'Total: ___ mol. '+prompt,parts}));
});

test('native coefficient layouts survive saves, while unowned or ambiguous slots stay in review',()=>{
    const native=(code,rows)=>JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['-r',
        'require "includes/stemstudio.php"; require "includes/stemstudioauthor.php"; '+
        'require "includes/stemstudioconversion.php"; $CFG["GEN"]["filesigsecret"]=[random_bytes(32)]; '+
        '$rows=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR); '+code],{
        cwd:new URL('..',import.meta.url),input:JSON.stringify(rows)}));
    const water='___ H₂ + ___ O₂ → ___ H₂O';
    const partial='2 HCl + ___ Mg(OH)₂ → ___ MgCl₂ + ___ H₂O';
    const prompts=[
        'Balance this equation using the smallest whole-number coefficients. '+water,
        'Balance each chemical equation. Enter the 3 missing coefficients:\r\n'+partial,
        'Balance the following equation with integer coefficients: '+water+' ___ : ___ : ___',
        'Balance these equations using least positive integer coefficients.'+
            ' Write all three coefficients: [blank] Fe + ___ O2 -> ___ Fe2O3',
        'Balance this equation. Fill in two missing coefficients: 2 H₂ + ___ O₂ → ___ H₂O',
        'Balance each equation using the lowest whole number coefficients: '+water,
        'Balance the equations below: 4) ____ H₂ + ______ O₂ → _______ H₂O',
        'Directions: Please balance each of the following chemical reactions given below. '+
            '____ H₂ + ____ O₂ → ____ H₂O _______ : ______ : ____',
        'Balance these equations by writing the correct coefficients. Ensure the number of atoms on both sides matches. '+water
    ];
    const plans=native(
        'foreach ($rows as $prompt) { $q=["prompt"=>$prompt,"worksheetImport"=>true,"type"=>"essay","points"=>3]; '+
        'stemStudioPlanBalance($q); $questions[]=$q; } '+
        'echo json_encode(stemStudioNormalizeDraft(["questions"=>$questions])["questions"],JSON_THROW_ON_ERROR);',prompts);
    assert.deepEqual(plans.map(q=>q.parts.map(p=>p.number)),
        [['2','1','2'],['1','1','2'],['2','1','2'],['4','3','2'],['1','2'],['2','1','2'],
            ['2','1','2'],['2','1','2'],['2','1','2']]);
    for (const q of plans) {
        assert.ok(!q.approved && !q.verified);
        assert.equal(worksheetQuestion(q,0).status,'Needs review');
        assert.equal(sharedBlank(q),undefined);
        assert.equal(resolveBlank(q,'number'),undefined);
    }
    const q=plans[0];
    const linked=[...plans,{...q,parts:q.parts.map(({coefficientFor,...part})=>part)},
        {...q,parts:[...q.parts].reverse().map(p=>({...p,prompt:'Edited label'}))}];
    const invalid=[
        {...q,parts:q.parts.slice(1)},
        {...q,parts:[q.parts[0],q.parts[0],q.parts[2]]},
        {...q,parts:q.parts.map((p,i)=>i===2?{...p,type:'essay'}:p)},
        {...q,parts:q.parts.map((p,i)=>i===1?{...p,coefficientFor:undefined,prompt:'New label'}:p)},
        ...['Balance the equation. Fill in four coefficients: ',
            'Balance each equation with fractional coefficients: ',
            'Show all work. Balance this equation: ','Do not enter coefficients. Balance the equation: ',
            'Explain the change. Balance this equation: ','Charge ___ . Balance the equation: ',
            'Find the mass. Balance the equations below: ','Balance each equation below and classify: ',
            'Balance the equations below. Enter four coefficients: ']
            .map(intro=>({...q,prompt:intro+water})),
        ...[water+' ___ : ___',water+' ______ : ____',water+' _____ : ____ : ____ : ____',partial+' ___ : ___ : ___ : ___',water+' + ___ H₂',water+' + H₂',
            '2 H2 + ___ H₂ + ___ O₂ → ___ H₂O','___ H₂ + ___ O₂ → ___ H₂O⁻',
            '___ H₂ + ___ O₂ → ___ H₂O + 1Xx','___ H₂ + ___ O₂ → ___ H₂O + 1C0',
            '___ H₂ + ___ O₂ → ___ H₂O + 1Na+',water+' + 1Cl⁻',water+' -> 1CaO']
            .map(text=>({...q,prompt:'Balance the equation: '+text})),
        {...plans[4],prompt:'Balance the equation: 2 H₂ + ___ O₂ → 2 H₂O',parts:plans[4].parts.slice(0,1)}
    ];
    const checks=native(
        'foreach ($rows as &$item) $item["approved"]=true; unset($item); '+
        '$saved=stemStudioNormalizeDraft(["questions"=>$rows]); '+
        'echo json_encode(array_map(fn($q)=>[stemStudioUnassignedPrompt($q),$q["approved"]],$saved["questions"]),JSON_THROW_ON_ERROR);',
        [...linked,...invalid]);
    [...linked,...invalid].forEach((row,i)=>{
        const hold=i>=linked.length;
        assert.deepEqual(checks[i],[hold,!hold],row.prompt);
        assert.equal(!!sharedBlank(row),hold,row.prompt);
    });
});
