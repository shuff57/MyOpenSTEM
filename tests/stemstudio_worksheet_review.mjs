// node --experimental-default-type=module tests/stemstudio_worksheet_review.mjs
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {worksheetQuestion,tableGradingMode} from '../javascript/stemstudio-worksheet-review.js';

const review=(value,options)=>{
    const item=structuredClone({worksheetImport:true,prompt:'Instruction',points:value.parts?.length || 1,...value});
    if (item.parts) item.parts=item.parts.map(part=>({points:1,...part}));
    const copy=structuredClone(item);
    const report=worksheetQuestion(item,7,options);
    assert.deepEqual(item,copy);
    assert.doesNotMatch(JSON.stringify(report),/SECRET/);
    return report;
};
const issues=(item,options)=>review(item,options).issues.map(issue=>issue.kind);
const key=item=>review(item).issues.find(issue=>issue.kind==='key')?.field;

const essay={type:'essay',prompt:'SECRET',referenceKey:'SECRET',sourceWarning:'SECRET',title:'SECRET',verified:true};
assert.deepEqual(issues(essay),['review']); // An automatic check is not the teacher's approval.
assert.deepEqual(issues({...essay,approved:true}),[]);
assert.equal(review(essay).manual,1);
assert.equal(review(essay).fields[0].note,'Reference');
assert.equal(review({...essay,referenceKey:'',rubric:'SECRET'}).fields[0].note,'Rubric');
assert.equal(review({...essay,referenceKey:'___'}).fields[0].note,'No reference or rubric');
assert.deepEqual(issues({...essay,verified:false,answerVerified:true}),['review']);
assert.deepEqual(issues({...essay,verified:false,approved:true,prompt:'  '}),['prompt']);
assert.equal(review({...essay,verified:false,approved:true}).status,'Teacher approved');
for (const number of [0,'0',' -2.0 ']) assert.equal(key({type:'number',number}),undefined);
for (const number of [undefined,'','  ','___','[blank]','null',NaN,null,false])
    assert.equal(key({type:'number',number,referenceKey:'SECRET'}),'number');
for (const [type,field] of [['string','blankanswer'],['numfunc','expression'],['chemeqn','equation'],['plot','coordinates']]) {
    assert.equal(key({type} ),field);
    assert.equal(key({type,[field]:'SECRET'}),undefined);
}
for (const prompt of ['Missing here','___ ___','_____','   '])
    assert.deepEqual(issues({type:'string',prompt,blankanswer:'SECRET'}),['prompt','review']);
assert.deepEqual(issues({type:'string',prompt:'1 ___',blankanswer:'SECRET'}),['review']);
assert.deepEqual(issues({type:'number',number:'',prompt:'{{value}} + 1',variants:'1,2\n2,3'}),['review']);
assert.equal(key({type:'number',number:'9',variants:'1,\n2,3'}),'variants');
assert.deepEqual(issues({type:'number',variants:'1,2\n2,3'}),['prompt','review']);
assert.deepEqual(issues({type:'number',prompt:'{{value}} + 1',number:'2',variants:'',approved:true}),['prompt']);
assert.deepEqual(issues({type:'number',prompt:'1 + 1',number:'2',variants:'',approved:true}),[]);
const fixedPart={type:'number',prompt:'1 + 1',number:'2'};
const withPairs={...fixedPart,prompt:'{{value}} + 1',variants:'1,2\n2,3'};
const nested=review({type:'multipart',approved:true,parts:[fixedPart,withPairs]});
assert.deepEqual(nested.issues.map(({part,field})=>[part,field]),[[1,'variants']]);
assert.equal(key({type:'choices'}),'correct');
assert.deepEqual(issues({type:'choices',correct:'SECRET'}),['options','review']);
assert.deepEqual(issues({type:'multans',correct3:'SECRET',correct6:'SECRET2',wrong6:'SECRET3'}),['review']);
assert.equal(key({type:'multans',correct:'SECRET',wrong1:'SECRET'}),'correct2');
assert.equal(key({type:'matching',item1:'SECRET',match1:'SECRET',item2:'SECRET'}),'match2');
assert.deepEqual(issues({type:'matching',item2:'SECRET',match2:'SECRET',item4:'SECRET2',match4:'SECRET2'}),['review']);
assert.deepEqual(issues({type:'trig',wave:'sin',amplitude:'1',midline:0,prompt:''}),['review']);
assert.equal(review({type:'trig',gradeaxes:'1',gradebounds:'1'}).automatic,5);
assert.equal(review({type:'figurepoints',targets:[[3,1],[3,2]]}).automatic,1);
for (const [type,first,second] of [['flower3d','anther','filament'],['plantcell','chloroplast','wall']]) {
    const approved={type,approved:true,targets:[first,second],sourceLabel:'SECRET',sourcePage:8};
    assert.deepEqual(issues(approved),[]); // Older unweighted questions may omit partial.
    assert.equal(review(approved).page,8);
    assert.equal(review(approved).fields[0].field,'targets');
    for (const targets of [undefined,null,[],[first,first],[first,'SECRET'],['constructor'],['1']]) {
        const item={...approved,targets};
        assert.deepEqual(issues(item),['key']);
        assert.equal(key(item),'targets');
        assert.equal(review(item).fields[0].missing,true);
    }
    const valid={...approved,partial:true,partWeights:{[first]:100,[second]:1}};
    assert.deepEqual(issues(valid),[]);
    assert.deepEqual(issues({...valid,approved:false}),['review']);
    for (const change of [{partial:false},{partial:'yes'},{targets:[first]},
        ...[null,[],{}, {[first]:1},{[first]:1,[second]:2,SECRET:3},
            ...[null,'2',1.1,0,101].map(value=>({[first]:1,[second]:value}))].map(partWeights=>({partWeights}))]) {
        const item={...valid,...change};
        assert.deepEqual(issues(item),['options']);
        assert.equal(review(item).issues[0].field,'shares');
        assert.deepEqual(issues({...item,approved:false}),['options','review']);
    }
}
assert.equal(review({type:'???'}).unknown,1);
assert.deepEqual(issues({...essay,approved:true,sourceWarning:'Missing figure. Crop from worksheet before assigning.'}),['figure']);
assert.deepEqual(issues({...essay,approved:true,missingImage:true,diagram:{id:'SECRET',alt:''}}),['description']);
assert.equal(review({...essay,diagram:{id:'SECRET',alt:'SECRET'}},{editable:false}).figure,'Static image');
assert.equal(review({...essay,diagram:{id:'SECRET',alt:'SECRET'}},{editable:true}).figure,'Editable drawing');
assert.equal(review({...essay,diagram:{id:'SECRET',alt:'SECRET'}},{unavailable:true}).figure,'Image unavailable');
const mixed={type:'multipart',prompt:'',referenceKey:'SECRET',sourcePage:4,parts:[
    {type:'essay',prompt:'Explain'}, {type:'number',prompt:'',number:' '},
    {type:'string',prompt:'___',blankanswer:'SECRET'}]};
const report=review(mixed);
assert.deepEqual([report.automatic,report.manual,report.index,report.page],[2,1,7,4]);
assert.equal(report.fields[0].note,'Shared reference');
assert.deepEqual(report.issues.map(i=>[i.kind,i.part]),[['prompt',1],['key',1],['review',undefined]]);
const options=review({type:'multipart',prompt:'',bestOf:2,parts:[0,1,2,3].map(number=>({type:'number',number,prompt:'SECRET'}))});
assert.equal(options.automatic,4);
assert.equal(options.required,2);
const parent={type:'multipart',approved:true,verified:true,prompt:'Find AC: ___ cm. Give the shorter sides.',
    parts:[{type:'number',prompt:'AB',number:'5'},{type:'number',prompt:'BC',number:'12'}]};
assert.deepEqual(issues(parent),['prompt','review']);
assert.equal(review(parent).status,'Needs review');
assert.equal(review(parent).issues[0].field,'prompt');
assert.equal(review(parent).issues[0].part,undefined);
assert.deepEqual(issues({...parent,prompt:'All sides in cm.'}),[]);
assert.deepEqual(issues({...parent,prompt:'Show work.\nFormula | Substitution | Answer\n___ | ___ | ___'}),[]);
assert.deepEqual(issues({...parent,prompt:'AC [blank]\nFormula | Answer\n___ | ___'}),['prompt','review']);
const table={type:'table',prompt:'',table:{rows:[
    ['Given','A','B'],['SECRET',{answer:'0'},'SECRET'],['SECRET',{answer:'SECRET',options:['A','B']},{answer:''}]]}};
assert.deepEqual(issues(table),['options','key','review']);
assert.equal(review(table).automatic,2);
assert.equal(review(table).unknown,1);
assert.deepEqual(review(table).issues.slice(0,2).map(i=>[i.name,i.answer,i.field]),
    [['Row 2, column 2',1,'options'],['Row 2, column 3',2,'answer']]);
const block=sourceRows=>review({type:'table',table:{sourceRows,rows:[
    ['Item','A','B'],['Worked','Given','Example'],['First','Given',{answer:'SECRET'}],['Last',{answer:''},'Given']]}});
const range={first:11,last:12,examples:1};
assert.deepEqual(block(range).fields.map(({name,answer})=>[name,answer]),
    [['Worksheet row 11, column 3',0],['Worksheet row 12, column 2',1]]);
assert.equal(block(range).issues[0].name,'Worksheet row 12, column 2');
for (const bad of [{last:13},{first:0,last:1},{first:40,last:41},{examples:0},{last:'12'},{examples:-1}])
    assert.equal(block({...range,...bad}).fields[0].name,'Row 2, column 3');
assert.deepEqual(issues({type:'table',table:{rows:[['Heading'],['Given']]}}),['structure','review']);
assert.equal(review({type:'table',table:{rows:[['A','B'],...Array.from({length:40},()=>[{answer:'0'},{answer:'SECRET'}])]}}).automatic,80);
// Compare the displayed defaults with PHP's actual classification, including
// numerical work and formulas which would be easy to mistake for prose.
const cells=['0','-7.02','11.4 g/cm³','171/15','137 − 56','NaCl','SO4 2-','H₂O','CaCl₂',
    'm = D × V','m = D / V','Protects and supports the cell','iron(III) phosphide',
    'Has roots, stems.','short text','E. coli','SO4²⁻','x = y/z','7 kg per mol']
    .map(answer=>({answer,header:'Answer'}));
cells.push({answer:'one two three four',options:['one two three four','B']},
    {grading:'written',answer:'0'},{grading:'written',answer:''},{grading:'text',answer:'one two three four'},
    {grading:'number',answer:'0',tolerance:'0'});
const php=execFileSync(process.env.PHP_BIN || 'php',['-r',
    'require "includes/worksheettable.php"; '+
    'echo json_encode(array_map(fn($cell)=>stemStudioTableCellKind($cell)["kind"],json_decode(stream_get_contents(STDIN),true)));'],
    {cwd:new URL('..',import.meta.url),input:JSON.stringify(cells)});
const kinds=JSON.parse(php);
cells.forEach((cell,i)=>assert.equal(tableGradingMode(cell),kinds[i]==='prose'?'manual':'automatic',cell.answer));
assert.equal(tableGradingMode({answer:'  '}),'unknown');
for (const marker of ['undetermined','unknown','?','[blank]']) {
    const item=cell=>({type:'table',table:{rows:[['Column'],[cell]]}});
    assert.equal(key(item({answer:marker})),'answer');
    assert.equal(key({...item({answer:marker}),approved:true}),'answer');
    assert.equal(key(item({answer:marker,grading:'text'})),undefined);
    assert.equal(key(item({answer:marker,grading:'written'})),undefined);
    assert.equal(key(item({answer:marker,options:[marker,'known']})),undefined);
}
assert.equal(tableGradingMode({answer:'137 − 56',header:'Isotope'}),'unknown');
for (const answer of ['', '0','SECRET']) {
    const response={answer,grading:'written'};
    assert.equal(tableGradingMode(response),'manual');
    const result=review({type:'table',prompt:'',approved:true,table:{rows:[['A'],[response]]}});
    assert.equal(result.manual,1);
    assert.deepEqual(result.issues,[]);
}
const rule=(cell)=>review({type:'table',prompt:'',approved:true,table:{rows:[['A'],[cell]]}});
for (const tolerance of ['0',0,'0.03','.01','1e-3'])
    assert.deepEqual(rule({grading:'number',answer:'−9.1',tolerance}).issues,[]);
for (const tolerance of ['','NaN','-1','0x1','Infinity','1e400'])
    assert.equal(rule({grading:'number',answer:'−9.1',tolerance}).issues[0].field,'tolerance');
assert.equal(rule({grading:'number',answer:'9 cm',tolerance:'0'}).issues[0].kind,'number');
assert.equal(rule({grading:'text',answer:'a very long term here'}).automatic,1);
assert.equal(rule({grading:'text',answer:'a',options:['a','b']}).issues[0].field,'grading');
assert.equal(rule({grading:'written',answer:'',accept:['a']}).issues[0].field,'grading');
assert.equal(rule({grading:'number',answer:'',tolerance:'0'}).issues[0].kind,'key');
assert.deepEqual(rule({grading:'text',answer:'null'}).issues,[]);
assert.deepEqual(rule({grading:'text',answer:'[]'}).issues,[]);
assert.equal(rule({grading:'text',answer:'SECRET *or* B'}).issues[0].field,'answer');
assert.equal(rule({grading:'text',answer:'SECRET',accept:['a *or* b']}).issues[0].field,'accept');
assert.equal(rule({grading:'text',answer:'SECRET',accept:Array(9).fill('a')}).issues[0].field,'accept');
assert.equal(rule({grading:'text',answer:'SECRET',tolerance:'0'}).issues[0].field,'grading');
assert.equal(rule({grading:'written',answer:'a'.repeat(121)}).issues[0].field,'answer');
assert.deepEqual(rule({grading:'written',answer:'a'.repeat(120)}).issues,[]);
assert.equal(rule({grading:'number',answer:'0',tolerance:'1',accept:['2','4 g']}).issues[0].field,'accept');
assert.deepEqual(rule({grading:'number',answer:'0',tolerance:'1',accept:['−.2','+4']}).issues,[]);
const absent=review({...essay,referenceKey:'No cell diagram was supplied.'});
assert.equal(absent.figure,'Missing figure');
assert.equal(absent.fields[0].note,'No reference or rubric');
console.log('Worksheet review metadata, grading modes, missing prompts, variants, keys, references, figures and 80-cell indexing passed.');
