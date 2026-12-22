import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import test from 'node:test';
import {questionReference,needsReview,reviewMessage} from '../javascript/stemstudio-review.js';
import {holdApproval} from '../javascript/stemstudio-approval-holds.js';
import {relatedPrompt,checkRewrittenPrompt,contextSuggestion,printedTableGivens,selfPartPrompts} from '../javascript/stemstudio-question-reference.js';

const origin={type:'number',worksheetImport:true,title:'Page 1 · 1',points:1,approved:true,verified:true,
    sourcePage:1,sourceLabel:'worksheet.pdf',prompt:'A seedling grew 3 cm over 5 days.',number:'PRIVATE'};
const item={...origin,title:'Page 1 · 2',prompt:'Using your answer from question 1, double it.'};

test('Prompt and part checks match the native question gate',()=>{
    const fixture=fileURLToPath(new URL('./stemstudio_question_reference.php',import.meta.url));
    const examples=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',[fixture,'--examples']));
    assert.ok(Object.keys(examples).length>20);
    for (const [prompt,required] of Object.entries(examples)) {
        assert.equal(Boolean(questionReference({...item,prompt})),required,prompt);
        const multipart={...origin,type:'multipart',parts:[{prompt:'Pollen production',points:.5},{prompt,points:.5}]};
        assert.equal(needsReview(multipart),required,prompt);
        if (required) assert.equal(questionReference(multipart).part,1);
        assert.equal(questionReference({...item,worksheetImport:false,prompt}),undefined);
    }
});

test('The shortcut selects only the live dependency, even after CRLF normalization',()=>{
    const prompt='🌱 Observations\r\nIn exercise #3a, repeat your measurement from question 2.';
    const found=questionReference({...item,prompt});
    assert.equal(prompt.replace(/\r\n/g,'\n').slice(found.start,found.start+found.length),'In exercise #3a');
    const short='🌱 Using your answer to Q2, determine its square.';
    const ref=questionReference({...item,prompt:short});
    assert.equal(short.slice(ref.start,ref.start+ref.length),'answer to Q2');
    const other='Check the diagram. ';
    const sourceWarning=other+'Check the reference to another problem and include its required information here.';
    assert.equal(reviewMessage({...item,sourceWarning}),sourceWarning);
    assert.ok(reviewMessage({...origin,sourceWarning}).startsWith(other+'Check the revised prompt'));
});

test('Look up original student wording by unique worksheet label, never by current position',()=>{
    const context=(rows,files)=>relatedPrompt(item,rows,'Using your answer from question 1',files);
    assert.equal(context([item,origin]),origin.prompt);
    assert.equal(context([origin,item]),origin.prompt);
    assert.equal(context([item,origin,{...origin}]),undefined);
    for (const change of [{sourceLabel:'other'},{sourcePage:2},{title:'Page 1 · 10'},
        {prompt:'Answer key: x'}, {worksheetImport:false}])
        assert.equal(context([{...origin,...change},item]),undefined);
    const file={},other={};
    assert.equal(context([origin,item],new WeakMap([[origin,file],[item,other]])),undefined);
    assert.equal(context([origin,item],new WeakMap([[origin,file]])),undefined);
    assert.equal(context([origin,item],new WeakMap([[item,file]])),undefined);
    assert.equal(context([origin,item],new WeakMap([[origin,file],[item,file]])),origin.prompt);
    assert.equal(context([{...origin,prompt:'A question\nAnswer: seven.'},item]),undefined);
});

function splitQuestion() {
    return {...item,type:'multipart',title:'Page 1 · (7a)',prompt:'Use the measurements.',points:5,
        referenceKey:'PRIVATE parent',parts:[
            {type:'number',points:2,prompt:'A bead weighs 4 g. Double the mass. ___ g',number:'PRIVATE number'},
            {type:'essay',points:2,prompt:'Another bead weighs 6 g. Describe its shape.',
                referenceKey:'PRIVATE result',rubric:'PRIVATE rubric'},
            {type:'number',points:1,prompt:'Using the value from question 7a, find the mass of three beads. ___ g',
                number:'PRIVATE target'}]};
}

test('A reference to the same printed item offers only public prompts, never a guessed answer or part',()=>{
    const q=splitQuestion(), before=structuredClone(q);
    assert.equal(relatedPrompt(q,[q],'Using the value from question 7a'),undefined);
    assert.deepEqual(selfPartPrompts(q,[q]),q.parts.slice(0,2).map(({prompt},index)=>({index,prompt})));
    assert.deepEqual(q,before);
    for (const change of [{prompt:'Answer key: PRIVATE'}, {prompt:'Given. Solution: PRIVATE'},
        {prompt:''},{prompt:{toString(){throw Error('private object');}}},
        {sourcePage:2},{sourceLabel:'Worksheet.pdf'},{qid:4},{sourceDetached:true},{pin:{x:12,y:33}}]) {
        const test=splitQuestion();
        Object.assign(test.parts[0],change);
        assert.deepEqual(selfPartPrompts(test,[test]),[{index:1,prompt:test.parts[1].prompt}]);
    }
    const another=splitQuestion();
    another.parts.push({type:'essay',prompt:'Use question 5.'});
    assert.deepEqual(selfPartPrompts(another,[another]),selfPartPrompts(q,[q]));
    another.parts[0].prompt='Use question 5.';
    assert.deepEqual(selfPartPrompts(another,[another]),[]); // the first outstanding reference takes priority
    for (const phrase of ['7','7b','7A','7a.2','7a–9','7a/8']) {
        const target=splitQuestion();
        target.parts[2].prompt='Use the answer to question '+phrase+'.';
        assert.deepEqual(selfPartPrompts(target,[target]),[],phrase);
    }
    for (const change of [{sourcePage:0},{sourceLabel:''},{sourceDetached:true},{qid:7},{type:'essay'},
        {bestOf:1},{worksheetImport:false},{title:'Page 1 · 7a · copy'}]) {
        const target={...splitQuestion(),...change};
        assert.deepEqual(selfPartPrompts(target,[target]),[]);
    }
});

test('Self-reference choices respect unique page labels, confirmed uploads and saved ownership',()=>{
    const q=splitQuestion(), duplicate={...splitQuestion(),title:'Page 1 · 7A.'};
    const row=[q], file={},other={},files=new WeakMap([[q,file]]);
    assert.deepEqual(selfPartPrompts(q,[q,duplicate]),[]);
    assert.equal(selfPartPrompts(q,[q,{...duplicate,sourcePage:2}]).length,2);
    assert.deepEqual(selfPartPrompts(q,[]),[]);
    assert.deepEqual(selfPartPrompts(q,row,files),[]);
    assert.deepEqual(selfPartPrompts(q,row,files,{confirmedSource:()=>other}),[]);
    assert.equal(selfPartPrompts(q,row,files,{confirmedSource:()=>file}).length,2);
    files.set(q.parts[0],other);
    assert.deepEqual(selfPartPrompts(q,row,files,{confirmedSource:()=>file}),[{index:1,prompt:q.parts[1].prompt}]);
    files.set(q.parts[2],other);
    assert.deepEqual(selfPartPrompts(q,row,files,{confirmedSource:()=>file}),[]);
    const draft={questions:row,sourceLinks:[{}]};
    assert.deepEqual(selfPartPrompts(q,row,null,{draft}),[]);
    assert.deepEqual(selfPartPrompts(q,row,null,{draft,sameSavedSource:()=>false}),[]);
    const policy={draft,sameSavedSource:items=>items.length===1 && items[0]===q};
    assert.equal(selfPartPrompts(q,row,null,policy).length,2);
    draft.published=[5];
    assert.deepEqual(selfPartPrompts(q,row,null,policy),[]);
});

test('Printed punctuation is harmless only for a unique, complete number with the same source and page',()=>{
    const prior=label=>({...origin,title:'Page 1 · '+label,type:'table'});
    const context=(rows,target=item,phrase='See question 1')=>relatedPrompt(target,rows,phrase);
    for (const label of ['1)','1.','1:','(1)','  1. ']) {
        const row=prior(label);
        assert.equal(context([item,row]),row.prompt);
        assert.equal(context([item,row,origin]),undefined);
        assert.equal(context([item,row,prior('(1)')]),undefined);
        assert.equal(context([row]),undefined);
        for (const patch of [{sourcePage:2},{sourceLabel:'another.pdf'},{qid:1},{sourceDetached:true},{prompt:''}])
            assert.equal(context([item,{...row,...patch}]),undefined);
        const file={}, other={};
        const files=new WeakMap([[row,file],[item,file]]);
        assert.equal(relatedPrompt(item,[item,row],'See question 1',files,
            {confirmedSource:q=>q===row?other:file}),undefined);
    }
    for (const label of ['1a)','1.2','11.','1–3','1. step two','1 · rows 2–3','(1','(1.','1) 2)'])
        assert.equal(context([item,prior(label)]),undefined,label);
    assert.equal(context([item,prior('1A.')],item,'See question 1a'),origin.prompt);
    assert.equal(context([item,prior('1.')],item,'See question 1a'),undefined);
    assert.equal(context([item],item,'See question 2'),undefined);
    for (const patch of [{sourcePage:0},{sourcePage:'1'},{sourceLabel:' '},{worksheetImport:false}]) {
        const target={...item,...patch};
        assert.equal(context([target,{...prior('1)'),...patch}],target),undefined);
    }
});

test('A native table contributes only its printable string facts, preserving row and column identity',()=>{
    const hidden={answer:'PRIVATE answer',label:'PRIVATE label',options:['PRIVATE option'],accept:['PRIVATE alternative'],
        roundedSuggestion:'PRIVATE suggestion',selection:'PRIVATE selection',toString(){throw Error('Read a private object');}};
    const rows=[['Sample','Mass',' mass ','','Reading'],
        ['A','0',hidden,'-2.4',{}], [hidden,hidden,'___','[blank]','  '],
        ['B','1.40','3.00',hidden,'7\n mL']];
    const q={...origin,type:'table',referenceKey:'PRIVATE',table:{rows,roundedSource:'PRIVATE'}};
    assert.deepEqual(printedTableGivens(q),[
        {row:1,text:'Row 1. Sample: A · Mass (column 2): 0 · Column 4: -2.4'},
        {row:3,text:'Row 3. Sample: B · Mass (column 2): 1.40 · mass (column 3): 3.00 · Reading: 7 mL'}
    ]);
    assert.deepEqual(printedTableGivens({...q,type:'essay'}),[]);
    const given=rows=>printedTableGivens({...q,table:{rows}});
    assert.deepEqual(given([['Item','Answer'],['Tray',hidden],['Seed','PRIVATE']]),[
        {row:1,text:'Row 1. Item: Tray'},{row:2,text:'Row 2. Item: Seed'}
    ]);
    for (const malformed of [null,{},[],[['Header']],[[hidden],['A']],[['H'],['A','B']],
        [['H'],[hidden]],[['H'],['🪴'.repeat(301)]],[['Answer key'],['sensitive']],
        [['Item','Value'],['Solution','PRIVATE']],
        [['H'],['Solution: sensitive']],[['H'],['A\nAnswer: sensitive']],
        [Array(13).fill('A'),Array(13).fill('B')],Array(42).fill(['A'])])
        assert.deepEqual(given(malformed),[]);
    const limit=[Array(12).fill('H'),...Array.from({length:40},()=>[...Array(11).fill('🪴'.repeat(300)),hidden])];
    assert.equal(given(limit).length,40);
    assert.ok(given(limit).every(row=>!row.text.includes('PRIVATE')));
});

test('The replacement keeps the whole question and each independently answerable space',()=>{
    const initial='Using the answer to Q2, find the time ___ s.';
    for (const text of ['',initial,'Read the graph.','Two times ___ ___','___\nSolution: 4','a'.repeat(1998)+'___'])
        assert.ok(checkRewrittenPrompt(initial,text),text);
    assert.equal(checkRewrittenPrompt(initial,'🌱'.repeat(1997)+'___'),'');
    assert.equal(checkRewrittenPrompt(initial,'The runner covers 24 m at 6 m/s. Time [blank] s.'),'');
    assert.ok(checkRewrittenPrompt(initial,'From question 3, find ___ seconds.'));
});

function contextCards(request='In problem 3b, what distance would a train cover at 18 m/s?',
    context='A train moved at 8 m/s for 5 seconds. Find the distance.') {
    const base={type:'essay',worksheetImport:true,points:2,sourcePage:1,sourceLabel:'Travel · Page 1',
        referenceKey:'PRIVATE',answerSeal:'expired',approved:false};
    const source={...base,title:'Page 1 · 3b',prompt:context};
    const target={...base,title:'Page 1 · 4',prompt:'Context from exercise 3b (for reference only)\n'+
        context+'\n\nQuestion\n'+request};
    return [source,target];
}

test('A detached suggestion replaces only the single citation inside an exact prior context',()=>{
    for (const citation of ['In problem 3b','In EXERCISE #3b','in question 3b']) {
        const rows=contextCards('🌱 '+citation+', what distance would a train cover at 18 m/s?');
        const before=structuredClone(rows);
        const suggestion=contextSuggestion(rows[1],rows[0],rows);
        const replacement=citation.startsWith('I')?'In the context above':'in the context above';
        assert.equal(suggestion.text,rows[1].prompt.replace(citation,replacement));
        assert.equal(suggestion.text.slice(suggestion.start,suggestion.start+suggestion.length),replacement);
        assert.equal(JSON.stringify(suggestion).includes('PRIVATE'),false);
        assert.deepEqual(rows,before);
    }
    const [prior,later]=contextCards();
    for (const rows of [[later,prior],[later],[prior,later,{...prior}],[prior,later,{...later}],
        [prior,later,{...prior,title:prior.title+')'}],[prior,later,{...later,title:later.title+'.'}]])
        assert.equal(contextSuggestion(later,prior,rows),undefined);
    for (const idx of [0,1]) for (const patch of [
        {sourcePage:2},{sourceLabel:'Other · Page 1'},{sourceDetached:true},{qid:3},{approved:true},
        {diagram:{id:'crop'}},{type:'number'},{rubric:'changed'},{points:0},{referenceKey:''},{referenceKey:'?'},
        {sourceWarning:'Check diagram.'},{prompt:'Another prompt'}]) {
        const rows=contextCards();
        Object.assign(rows[idx],patch);
        assert.equal(contextSuggestion(rows[1],rows[0],rows),undefined);
    }
    for (const [prior,later] of [
        contextCards('Use your answer in question 3b.'),
        contextCards('What was the distance calculated in question 3b?'),
        contextCards('In question 3b, what measurement was taken in problem 5?'),
        contextCards('In question 3b, draw a graph.'),
        contextCards('In question 4, how far?'),
        contextCards('In question 3b, what is the time? ___'),
        contextCards(undefined,'There was a train. How far did it go?'),
        contextCards(undefined,'A train moved at 8 m/s for 5 seconds. Answer: 40 m.'),
        contextCards(undefined,'A train moved ___ meters in 5 s and another 8 s.')])
        assert.equal(contextSuggestion(later,prior,[prior,later]),undefined);
});

test('A detached or mixed-source pair never supplies a context from a different upload',()=>{
    const [prior,later]=contextCards();
    const rows=[prior,later], draft={questions:rows,sourceLinks:[{}]};
    const context=(filters,files)=>relatedPrompt(later,rows,'In problem 3b',files,{draft,...filters});
    assert.equal(context({}),undefined);
    assert.equal(context({sameSavedSource:()=>false}),undefined);
    const proof={sameSavedSource:([a,b])=>a===prior && b===later};
    assert.equal(context(proof),prior.prompt);
    const file={},other={},files=new WeakMap([[prior,file],[later,file]]);
    assert.equal(context({confirmedSource:()=>file},files),prior.prompt);
    assert.equal(context({confirmedSource:()=>null},files),undefined);
    files.set(prior,other);
    assert.equal(context(proof,files),undefined);
    for (const row of rows) {
        row.sourceDetached=true;
        assert.equal(context(proof),undefined);
        delete row.sourceDetached;
    }
    draft.sourceLinks={malformed:true};
    assert.equal(context(proof),undefined);
    draft.sourceLinks=[];
    draft.published=[10,11];
    assert.equal(context(proof),undefined);
});

test('Independent approval conditions release only their own holds',()=>{
    const input={};
    for (const reason of ['blank','cylinder','angle','thermometer']) {
        holdApproval(input,'question',true);
        holdApproval(input,reason,false);
        assert.equal(input.disabled,true);
        holdApproval(input,reason,true);
        holdApproval(input,'question',false);
        assert.equal(input.disabled,true);
        holdApproval(input,reason,false);
        assert.equal(input.disabled,false);
    }
});
