// Offline. Run from the repository root with PHP_BIN set when needed:
// node --experimental-default-type=module --test tests/stemstudio_numeric_blanks.mjs
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import test from 'node:test';
import {needsReview,reviewMessage,sharedBlank,questionReference} from '../javascript/stemstudio-review.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';
import {resolveBlank,splitTypedBlanks} from '../javascript/stemstudio-shared-blank.js';

const number={type:'number',number:'12',points:2,tolerance:'0',worksheetImport:true,approved:true,
    prompt:'At 3 m/s, find each distance. After 2 s ___ m. After 4 s [blank] m.'};
const expression={type:'numfunc',points:1,expression:'2x',variables:'x',domainmin:'-2',domainmax:'10',
    worksheetImport:true,approved:true,prompt:'Simplify. a) x+x = ___   b) 3x+x = [blank]   c) x+x+x = ___'};
const context='Context from exercise 2 (for reference only)\nFind both distances ___ m and ___ m.\n\nQuestion\n';
const work='Formula | Substitution | Answer\n___ | [blank] | ___';
const oldWarning='Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.';
const symbol={type:'string',points:1,worksheetImport:true,approved:true,blankanswer:'Na',
    casesensitive:true,blankalt1:'sodium',blankalt2:'Sodium',prompt:'Write the symbols. Oxygen ___, sodium [blank].'};

test('PHP normalizer, compiler and teacher review enforce the same imported scalar boundary',()=>{
    const rows=[];
    for (const item of [number,expression]) {
        for (const prompt of [item.prompt,work+'\n'+item.prompt,context+item.prompt,
            'a ___ and b [BLANK]', 'Use the same number in both blanks. ___ × ___ = 16. Then find ___',
            'Time | Height\n1 | ___\n2 | ___', 'm∠1 = ___°\nm∠8 = [blank]°']) {
            rows.push([{...item,prompt,verified:true},true]);
        }
        for (const prompt of [work,'Find the length ___ m.\n'+work,context+'Double the distance for 5 s ___ m.',
            context.replaceAll('\n','\r')+'Double the distance for 5 s ___ m.',
            context.replace(' from exercise 2','')+'Double the distance for 5 s [blank] m.',
            'Use the same value in both blanks. ___ + ___ = 24.', 'Find the value ___ and use it again.',
            'Read (Response A), then double (Response A). Answer ___.']) rows.push([{...item,prompt},false]);
        rows.push([{...item,worksheetImport:false},false]);
        for (const br of ['\n','\r\n','\r','\u2028']) {
            const prompt=work.replace('\n',br)+br+'Distance 1 ___ m'+br+'Distance 2 [BLANK] m';
            const q={...item,prompt};
            const {start,length}=sharedBlank(q);
            assert.equal(prompt.replace(/\r\n?/g,'\n').slice(start,start+length),'[BLANK]');
            rows.push([q,true]);
        }
    }
    rows.push([{worksheetImport:true,approved:true,type:'multipart',points:2,prompt:'Find the distances.',
        parts:[{type:'number',number:'6',points:1,prompt:'After 2 s ___ m'},
            {type:'number',number:'12',points:1,prompt:'After 4 s ___ m'}]},false]);
    for (const field of [number,expression]) {
        const {worksheetImport,approved,...part}=field;
        const group={worksheetImport,approved,type:'multipart',points:part.points+1,prompt:'Complete both parts.',
            parts:[{type:'number',number:'2',points:1,prompt:'What is 1+1?'},part]};
        const single=prompt=>({...group,parts:[group.parts[0],{...part,prompt}]});
        rows.push([group,true],[{...group,worksheetImport:false},false],
            [single('Use the same value in both blanks. ___ + ___ = 24.'),false],
            [single(context+'Double the value ___.'),false],
            [single(work+'\nFind the two lengths ___ and ___.'),true]);
        const issue=worksheetQuestion(group,0).issues.find(x=>x.label==='Separate the printed blanks');
        assert.equal(issue.part,1);
        assert.equal(part.prompt.slice(issue.start,issue.start+issue.length),'[blank]');
    }
    rows.push([{...number,type:'essay',referenceKey:'6 m and 12 m'},false]);
    rows.push([symbol,true],[{...symbol,prompt:'Give the symbol for oxygen. ___'},false],
        [{...symbol,prompt:'Oxygen ___ and sodium ___.'},true],
        [{type:'multipart',points:2,worksheetImport:true,approved:true,prompt:'Complete both parts.',parts:[
            {type:'number',number:'12',points:1,prompt:'What is 6+6?'},
            {...symbol,worksheetImport:false}]},true]);
    const results=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['-r',
        'require "includes/sanitize.php"; require "includes/stemstudio.php"; require "includes/stemstudioauthor.php"; '+
        'require "includes/stemstudioconversion.php"; $CFG["GEN"]["filesigsecret"]=[random_bytes(32)]; '+
        '$out=[]; foreach (json_decode(stream_get_contents(STDIN),true) as $q) {'+
        '$saved=stemStudioNormalizeDraft(["questions"=>[$q]])["questions"][0]; $error=""; '+
        'try { stemStudioCompileQuestion($q,true); } catch (InvalidArgumentException $e) { $error=$e->getMessage(); } '+
        '$out[]=[stemStudioMergedTypedPrompt($q), $saved["approved"],$error]; } echo json_encode($out);'
    ],{input:JSON.stringify(rows.map(([q])=>q))}));
    rows.forEach(([q,blocked],i)=>{
        const [held,approved,error]=results[i];
        assert.equal(held,blocked,q.prompt);
        assert.equal(approved,!blocked,q.prompt);
        if (blocked) assert.match(error,/one graded field/,q.prompt);
        else assert.equal(error,'',q.prompt);
        assert.equal(Boolean(sharedBlank(q)),blocked,q.prompt);
        assert.equal(needsReview(q),blocked,q.prompt);
        const review=worksheetQuestion(q,0);
        assert.equal(review.issues.some(x=>x.label==='Separate the printed blanks'),blocked,q.prompt);
        if (q.worksheetImport && ['number','numfunc'].includes(q.type))
            assert.doesNotMatch(reviewMessage({...q,sourceWarning:oldWarning}),/approve it as written/);
        if (blocked) {
            assert.equal(review.status,'Needs review');
        }
    });
});

test('copied context attribution never hides an actual question dependency, including old line endings',()=>{
    const cases=[];
    for (const br of ['\r\n','\r','\n']) {
        const prefix=context.replaceAll('\n',br);
        for (const local of ['Double the distance for 5 s ___ m.', 'Using the answer to question 1, double it ___ m.'])
            cases.push({...number,prompt:prefix+local});
    }
    const expected=[false,true,false,true,false,true];
    const php=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['-r',
        'require "includes/stemstudio.php"; require "includes/stemstudioauthor.php"; '+
        'echo json_encode(array_map("stemStudioDependsOnProblem",json_decode(stream_get_contents(STDIN),true)));'
    ],{input:JSON.stringify(cases)}));
    assert.deepEqual(php,expected);
    assert.deepEqual(cases.map(row=>Boolean(questionReference(row))),expected);
    assert.deepEqual(cases.map(row=>needsReview(row)),expected);
    assert.ok(cases.every(row=>!sharedBlank(row)));
});

test('teacher explicitly maps a key, retains the point total, and never duplicates settings',()=>{
    for (const [q,keys] of [[{...number,units:'m'},['number','units','tolerance']],
        [expression,['expression','variables','domainmin','domainmax']]]) {
        const snapshot=structuredClone(q);
        const result=splitTypedBlanks(q,'Response B');
        assert.deepEqual(q,snapshot);
        assert.equal(result.parts.length,sharedBlank(q).merged);
        assert.equal(result.parts.reduce((s,p)=>s+Math.round(p.points*100),0),q.points*100);
        assert.equal(result.index,0);
        assert.ok(result.parts.every(p=>p.type===q.type));
        for (const name of keys) {
            assert.equal(result.parts[1][name],q[name]);
            assert.ok(result.parts.filter((_,i)=>i!==1).every(p=>!p[name]));
        }
        assert.equal(sharedBlank({...q,...result,type:'multipart'}),undefined);
        assert.equal(splitTypedBlanks(q,'Response Z'),undefined);
    }
    const grid=splitTypedBlanks({...number,prompt:work+'\n'+number.prompt},'Response A');
    assert.ok(grid.prompt.startsWith(work));
    assert.equal(grid.index,1);
});

test('complex or stale drafts keep manual correction, never lose existing work via a batch action',()=>{
    for (const guard of [{qid:42},{pin:{x:30,y:40}},{parts:[{prompt:'Old part'}]},{variants:'2,4\n3,6'},
        {prompt:number.prompt+' {{value}}'},{prompt:context+number.prompt},{prompt:'___ '.repeat(9)},{table:{rows:[]}}]) {
        const q={...number,...guard};
        assert.ok(sharedBlank(q));
        assert.equal(splitTypedBlanks(q,'Response A'),undefined);
        assert.equal(resolveBlank(q,'workspace'),undefined);
    }
});

test('split only the affected part, including its own hundredths, key, reference and settings',()=>{
    const group={type:'multipart',worksheetImport:true,approved:true,prompt:'Complete both sets.',points:2,
        parts:[{type:'number',prompt:number.prompt,number:'12',points:0.67,tolerance:'0',referenceKey:'teacher note'},
            {type:'numfunc',prompt:expression.prompt,expression:'2x',variables:'x',domainmin:'-2',domainmax:'10',points:1.33}]};
    const snapshot=structuredClone(group);
    assert.equal(sharedBlank(group).part,0);
    assert.equal(resolveBlank(group,'workspace'),undefined);
    const first=splitTypedBlanks(group,'Response B');
    assert.deepEqual(group,snapshot);
    assert.deepEqual(first.parts.map(p=>p.points),[0.34,0.33,1.33]);
    assert.equal(first.parts[0].number,'');
    assert.equal(first.parts[0].referenceKey,undefined);
    assert.equal(first.parts[1].referenceKey,'teacher note');
    assert.equal(first.parts[1].tolerance,'0');
    assert.deepEqual(first.parts[2],group.parts[1]);
    const updated={...group,...first};
    assert.equal(sharedBlank(updated).part,2);
    assert.equal(splitTypedBlanks(updated,'Response A'),undefined);
    const last=splitTypedBlanks(updated,'Response D');
    assert.deepEqual(last.parts.map(p=>p.points),[0.34,0.33,0.45,0.44,0.44]);
    assert.deepEqual(last.parts.slice(0,2),first.parts.slice(0,2));
    assert.deepEqual(last.parts.slice(2).map(p=>p.expression),['','2x','']);
    assert.deepEqual(last.parts.slice(2).map(p=>p.domainmin),[undefined,'-2',undefined]);
    assert.deepEqual(last.sharedResponses,['Response A','Response B','Response C','Response D','Response E']);
    assert.equal(sharedBlank({...updated,...last}),undefined);
    assert.equal(last.index,2);
    assert.equal(last.points,2);
    for (const guard of [{bestOf:1},{responseLayout:{owner:1}},{prompt:'x'.repeat(1999)},
        {parts:[{...group.parts[0],pin:{x:30,y:40}},group.parts[1]]},
        {parts:[{...group.parts[0],points:0.01},{...group.parts[1],points:1.99}]},
        {parts:Array.from({length:8},()=>({...group.parts[0],points:0.25}))}])
        assert.equal(splitTypedBlanks({...group,...guard},'Response A'),undefined);
});

test('text variants remain attached to one field, up to the native diagram and short-text limits',()=>{
    for (const [diagram,limit] of [[undefined,12],[{id:'classroom'},26]]) {
        const q={...symbol,diagram,prompt:'Enter each symbol. '+'___ '.repeat(limit)};
        const group=splitTypedBlanks(q,'Response B');
        assert.equal(group.parts.length,limit);
        assert.equal(group.parts.reduce((s,p)=>s+Math.round(p.points*100),0),100);
        assert.ok(group.parts.every(p=>p.type==='string' && p.prompt.endsWith('. ___')));
        for (const key of ['blankanswer','blankalt1','blankalt2','casesensitive']) {
            assert.equal(group.parts[1][key],symbol[key]);
            assert.ok(group.parts.every((p,i)=>i===1 || !p[key]));
        }
        assert.equal(sharedBlank({...q,...group,type:'multipart'}),undefined);
        assert.equal(splitTypedBlanks({...q,prompt:q.prompt+'___'},'Response A'),undefined);
    }
});
