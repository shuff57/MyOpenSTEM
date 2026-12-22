import test from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {labelContextProblems} from '../javascript/stemstudio-label-context.js';
import {reviewFilter} from '../javascript/stemstudio-review.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';

const base={worksheetImport:true,type:'essay',approved:true,points:1,
    prompt:'The structures are numbered. Name each structure.\n\n[blank]'};
const q=(n,change={})=>({...base,title:'Page 4 · '+n,...change});
const picture={id:'cell-diagram',alt:'Structure diagram'};
const first={diagram:picture,referenceKey:'1. PRIVATE X\n2. PRIVATE Y'};
const native="require 'includes/worksheetlabelcontext.php';"+
    "$q=json_decode(stream_get_contents(STDIN),true,128,JSON_THROW_ON_ERROR);"+
    "echo json_encode((object)array_map(fn($m)=>preg_match('/^Question (\\d+) asks for the same position/',$m,$hit)?(int)$hit[1]-1:"+
    "(str_contains($m,'needs its drawing')?'figure':(str_contains($m,'same printed label')?'repeat':'prompt')),stemStudioLabelContextProblems($q)),JSON_THROW_ON_ERROR);";
const check=(rows,answers)=>{
    const before=structuredClone(rows);
    const result=labelContextProblems(rows);
    assert.deepEqual(Object.fromEntries(result),answers);
    assert.deepEqual(JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['-r',native],{
        cwd:new URL('..',import.meta.url),input:JSON.stringify(rows)})),
        Object.fromEntries(Object.entries(answers).map(([index,value])=>[index,value?.part!==undefined?'repeat':value?.other??value])));
    const cards=rows.map(()=>({classList:{toggle(){}},querySelector(){return this.badge;},badge:{}}));
    assert.deepEqual(reviewFilter(rows,true,cards),{active:result.size>0,pending:result.size});
    for (const [index,labelIssue] of result) {
        const review=worksheetQuestion(rows[index],index,{labelIssue});
        const field=labelIssue.field || labelIssue;
        assert.ok(review.issues.find(x=>x.kind===(field==='pin'?'figure':field) && x.field===field));
        assert.ok(review.issues.find(x=>x.kind==='review'));
        assert.equal(review.status,'Needs review');
        assert.equal(cards[index].hidden,false);
        assert.equal(cards[index].badge.textContent,'Needs review');
        assert.doesNotMatch(JSON.stringify(review),/PRIVATE/);
    }
    assert.deepEqual(rows,before);
};
test('a teacher title alone cannot identify a response after publication',()=>{
    check([q(2,first),q(1)],{0:'prompt',1:'figure'});
    check([q(1,{diagram:picture}),q(2,{diagram:picture})],{0:'prompt',1:'prompt'});
    check([q(1),q(2)],{0:'figure',1:'figure'});
    check([q(1,first),q(2,{prompt:base.prompt.replace(/\n/g,'\r\n')})],{0:'prompt',1:'figure'});
    check([q(7,{prompt:'Label the diagram. Use the word bank.\n___'})],{0:'figure'});
});
test('the same visible label with disjoint accepted spellings holds both typed cards only',()=>{
    const a=q(1,{type:'string',diagram:picture,blankanswer:'PRIVATE A',
        prompt:base.prompt.replace('[blank]','Label 1: ___')});
    const b={...a,title:'Copied question',blankanswer:'PRIVATE B',prompt:a.prompt.replace('Label 1:','#1)')};
    const clash={0:{field:'prompt',other:1},1:{field:'prompt',other:0}};
    check([a,b],clash);
    check([b,a],clash);
    check([a,b,{...a,blankalt2:b.blankanswer}],clash);
    check([a,{...b,blankalt1:' private   a '}],{});
    check([{...a,blankalt1:'CELL WALL'},{...b,blankalt2:'cell wall'}],{});
    check([{...a,blankanswer:'β'},{...b,blankanswer:'Beta'}],{});
    check([{...a,blankanswer:'Ion',casesensitive:'1'},{...b,blankanswer:'ion',casesensitive:'1'}],clash);
    check([{...a,blankanswer:'Ion',casesensitive:'1'},{...b,blankanswer:'ion'}],{});
    for (const change of [
        {prompt:b.prompt.replace('#1)','#2)')}, {diagram:{...picture,id:'different'}},
        {prompt:b.prompt.replace('Name','Describe')}, {blankanswer:''}, {type:'essay',referenceKey:'PRIVATE B'},
        {diagram:{...picture,labels:'A,B,C'}}, {worksheetImport:false}
    ]) check([a,{...b,...change}],{});
    const optional='Use the word bank and choose any word for arrow 1 in the picture. ___';
    check([{...a,prompt:optional},{...b,prompt:optional}],{});
    for (const prompt of ['Identify arrow 2 in the picture. ___','Name the structure at arrow 2. ___','Label 1: ___']) {
        check([{...a,prompt},{...b,prompt}],clash);
        check([{...a,prompt},{...b,prompt:prompt.replace(/\d/,'4')}],{});
    }
});
test('two separate imported cards at the same rounded anchor need compatible text keys',()=>{
    const a=q(1,{type:'string',diagram:picture,prompt:base.prompt.replace('[blank]','___'),
        blankanswer:'PRIVATE A',pin:{x:23.005,y:35}});
    const b={...a,blankanswer:'PRIVATE B',pin:{x:'23.01',y:'35',width:27}};
    check([a,b],{0:{field:'pin',other:1},1:{field:'pin',other:0}});
    check([a,{...b,pin:{x:23.02,y:35}}],{});
    check([a,{...b,blankalt2:'PRIVATE A'}],{});
    const prompt='Identify this structure. ___';
    check([{...a,prompt},{...b,prompt}],{0:{field:'pin',other:1},1:{field:'pin',other:0}});
    check([{...a,prompt,pin:undefined},{...b,prompt,pin:undefined}],{});
    const ordinary='Name any structure in this diagram. ___';
    check([{...a,prompt:ordinary},{...b,prompt:ordinary}],{});
});
test('a complete independent question and a deliberately combined written prompt are allowed',()=>{
    check([q(2,first)],{});
    check([q(1,{diagram:picture}),q(2,{diagram:{id:'different'}})],{});
    check([q(2,{diagram:picture,prompt:base.prompt.replace('[blank]','Label 2: ___')}),
        q(1,{diagram:picture,prompt:base.prompt.replace('[blank]','Label 1: ___')})],{});
    check([q(1,{prompt:'Identify the independent variable.\n[blank]'}),
        q(2,{prompt:'Put the words in alphabetical order. Word bank: x, y.\n___'})],{});
    check([q(1,{worksheetImport:false}),q(2,{worksheetImport:false})],{});
    check([q(1,{type:'number'}),q(2,{type:'figurepoints'})],{});
});
test('editing a private title cannot release two indistinguishable label tasks with different keys',()=>{
    for (const type of ['essay','string']) {
        const key=type==='essay'?'referenceKey':'blankanswer';
        const make=(n,title)=>q(n,{type,title,diagram:picture,[key]:'PRIVATE '+n,
            prompt:base.prompt.replace('[blank]','___')});
        for (const [a,b] of [['Page 4 · 1','Custom title'],['New title','Other'],['Same','Same'],['',undefined]]) {
            const rows=[make(1,a),make(2,b)];
            check(rows,{0:'prompt',1:'prompt'});
            check(rows.reverse(),{0:'prompt',1:'prompt'});
        }
        const source=make(1,'Page 4 · 1');
        check([source,{...source}],{});
        check([source,{...source,title:'A copy',points:3}],{});
        check([source,{...source,title:'Page 4 · 2'}],{0:'prompt',1:'prompt'});
        check([source,{...make(2,'New title'),diagram:{id:'another-figure'}}],{});
    }
});
test('a numbered spot still needs a drawing, including after conversion to typed answers',()=>{
    for (const prompt of [
        'The structures are numbered. Name each structure.\nLabel 2: ___',
        'Use the word bank to label the diagram.\r\n#2) [blank]',
        'Use the word bank to label the diagram. Label #2: ___',
        'The structures are numbered. Name each structure. Label 2:___',
        'Identify arrow 2 in the picture.\n___',
        'Use the word bank to label the parts of a flower.\nWord bank: stigma, petal.\nLabel 2: ___',
        'Use the word bank to label the drawing.\n2. [blank]']) {
        for (const type of ['string','essay']) {
            const visible=q(2,{title:'Leaf',prompt,type});
            check([visible],{0:'figure'});
            check([{...visible,diagram:picture}],{});
            check([{...visible,figure:'wave'}],{});
        }
    }
    const marked=q(2,{diagram:picture,prompt:base.prompt.replace('[blank]','Label 2: ___')});
    check([q(1,{diagram:picture}),marked],{0:'prompt'});
    check([q(1,{diagram:picture}),{...marked,prompt:marked.prompt.replace(/\s+Label /,' Label #')}],{0:'prompt'});
    check([q(1,{diagram:picture}),q(2,{diagram:picture,prompt:base.prompt.replace(/\s+/g,' ')})],
        {0:'prompt',1:'prompt'});
    check([q(1,{...first,pin:{x:25,y:40}}),q(2,{diagram:picture,pin:{x:75,y:35}})],{});
});
test('closing punctuation cannot detach a label from its picture or its position',()=>{
    const a=q(1,{type:'string',blankanswer:'PRIVATE A',diagram:picture,
        prompt:'Name each numbered structure in the drawing. Label 1: ___'});
    for (const suffix of ['.', ' ?', '!']) {
        check([{...a,prompt:a.prompt+suffix,diagram:undefined}],{0:'figure'});
        check([a,{...a,prompt:a.prompt+suffix,blankanswer:'PRIVATE B'}],
            {0:{field:'prompt',other:1},1:{field:'prompt',other:0}});
    }
});
test('grouped worksheet labels follow their printed numbers across copies and reordering',()=>{
    const first={type:'string',points:1,prompt:'1 ___',blankanswer:'PRIVATE A'};
    const second={...first,prompt:'Label 2: ___.',blankanswer:'PRIVATE B'};
    const item=q(1,{type:'multipart',points:2,diagram:picture,parts:[first,second],
        prompt:'Use the drawing to name each numbered structure.'});
    const bad={...second,prompt:'#2) ___',blankanswer:'PRIVATE C'};
    const copy={...item,parts:[bad,first]};
    check([copy,{...item,points:3,diagram:{id:'other'},parts:[second,first,bad]}],
        {1:{field:'prompt',first:0,part:2}});
    check([{...item,points:3,parts:[first,second,first]}],{});
    check([{...item,parts:[second,{...bad,blankalt1:second.blankanswer}]}],{});
    check([{...item,parts:[second,{...bad,type:'essay'}]}],{});
    check([item,copy],{0:{field:'prompt',other:1},1:{field:'prompt',other:0}});
    check([item,{...copy,diagram:undefined}],{1:'figure'});
    check([item,{...copy,parts:[{...bad,blankalt2:second.blankanswer},first]}],{});
    check([item,{...copy,diagram:{id:'other'}}],{});
    check([item,{...copy,parts:[{...bad,prompt:'3 ___'},first]}],{});
    check([item,{...copy,parts:[{...bad,type:'essay'},first]}],{});
    for (const prompt of ['Identify the parts of speech in this sentence.', 'Name any two plant organs.',
        'Identify the unknowns in the numbered equations.', 'Supply the two values.'])
        check([{...item,prompt,diagram:undefined}],{});
    check([{...item,worksheetImport:false,diagram:undefined}],{});
});
test('image-free assignments stay valid when the task is self-contained',()=>{
    for (const prompt of [
        'Identify each numbered part of speech in the sentence.\n[blank]',
        'Use the word bank to label the parts of a sentence.\nWord bank: verb, noun.\nLabel 1: ___',
        'Identify the figure of speech.\nLabel 1: ___',
        'The structures are numbered. Name each structure in the paragraph.\n___',
        'Name one organelle in a plant cell.\n___',
        'Use this word bank to name a pigment. Green pigment in a leaf\nLabel 2: ___']) {
        check([q(2,{title:'Teacher copy',prompt,sourceWarning:'Shared diagram restored by printed number.'})],{});
    }
});
