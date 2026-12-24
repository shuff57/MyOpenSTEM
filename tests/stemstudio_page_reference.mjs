import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import test from 'node:test';
import {needsReview,reviewMessage,pageReference} from '../javascript/stemstudio-review.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';

test('A removed or replaced reading needs a teacher check on a non-imported starter too',()=>{
    for (const change of [{diagram:{bookReview:true,id:'crop',alt:'Replacement'}},{removedBookFigure:true}]) {
        const item={...change,type:'number',number:'7.92',points:1,prompt:'Give the mass.'};
        assert.equal(needsReview(item),true);
        assert.ok(worksheetQuestion(item,0).issues.some(i=>i.field==='bookReview' && i.approvalHold));
    }
});

test('Page reference review matches the native source gate even for a stale positive flag',()=>{
    const php=fileURLToPath(new URL('./stemstudio_page_reference.php',import.meta.url));
    const fixtures=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',[php,'--examples']));
    for (const [prompt,required] of Object.entries(fixtures)) {
        const source={sourcePage:8,worksheetImport:true,verified:true,points:1,prompt,type:'number'};
        assert.equal(needsReview(source),required,prompt);
        assert.equal(/another page|referenced figure or data/.test(reviewMessage(source)),required,prompt);
        const multipart={...source,type:'multipart',prompt:'Complete the two parts.',
            parts:[{prompt:'Part a',points:.5},{prompt,points:.5}]};
        assert.equal(needsReview(multipart),required,prompt);
        assert.equal(!!pageReference(multipart),required,prompt);
        assert.equal(needsReview({...source,worksheetImport:false}),false);
        assert.equal(needsReview({...source,approved:true}),false);
    }
});

test('A caption cannot restrict a shared diagram or move it to an unrelated part',()=>{
    const source={worksheetImport:true,verified:true,sourcePage:2,type:'multipart',points:2,
        diagram:{id:'local'},prompt:'Complete both parts.',parts:[
            {type:'essay',points:1,prompt:'Double 24.'},
            {type:'essay',points:1,prompt:'From the triangle diagram, what is the measure of angle C?'}]};
    for (const owner of [0,1,2]) {
        const q={...source,responseLayout:{owner}};
        assert.equal(needsReview(q),owner===1);
        if (owner===1) assert.equal(pageReference(q).part,1);
        assert.equal(worksheetQuestion(q,0).issues.some(i=>i.field==='figureScope'),owner===1);
        for (const prompt of ['Use the triangle shown to answer both questions.','Use the diagram for both parts.']) {
            const shown={...q,prompt};
            assert.equal(needsReview(shown),owner!==0);
            if (owner) assert.equal(pageReference(shown).part,undefined);
        }
        const remote={...q,prompt:'Use the triangle on page 1.'};
        assert.ok(pageReference(remote) && !pageReference(remote).local);
    }
});

test('An answer pin outside a figure caption holds even a teacher-approved question',()=>{
    const item={worksheetImport:true,verified:true,approved:true,type:'multipart',points:2,
        diagram:{id:'local',alt:'Marks',allowPartialPins:true},prompt:'Complete both parts.',
        parts:[{type:'number',points:1,prompt:'Double 24.',number:'48'},
            {type:'number',points:1,prompt:'Count the tiles.',number:'3',pin:{x:50,y:20}}]};
    for (const owner of [0,1,2]) {
        const q={...item,responseLayout:{owner}};
        const hold=worksheetQuestion(q,0).issues.find(i=>i.field==='figureScope');
        assert.equal(needsReview(q),owner===1);
        assert.equal(!!hold?.approvalHold,owner===1);
        if (hold) assert.match(hold.label,/Part 2/);
    }
});

test('the review action selects the external page within the correct part',()=>{
    const text='Refer to page 8.\r\nRead the chart on\r\npage 7.';
    const q={worksheetImport:true,sourcePage:8,type:'multipart',points:2,prompt:'Read each question.',
        parts:[{type:'essay',points:1,prompt:'Explain.'},{type:'essay',points:1,prompt:text}]};
    const issue=item=>worksheetQuestion(item,0).issues.find(i=>i.label==='Check the reference to another page');
    const {part,start,length}=issue(q);
    assert.equal(part,1);
    assert.equal(text.replaceAll('\r\n','\n').slice(start,start+length),'chart on\npage 7');
    assert.equal(issue({...q,approved:true}),undefined);
});

test('only local artwork belonging to the question or part can travel with it',()=>{
    const q={worksheetImport:true,sourcePage:8,type:'multipart',points:2,prompt:'Read each question.',
        diagram:{id:'local'},responseLayout:{owner:2},parts:[{prompt:'Count the tiles.'},
            {prompt:'First count.\u2028Use Figure 1 (page 8).'}]};
    assert.equal(pageReference(q),undefined);
    q.responseLayout.owner=1;
    assert.deepEqual(pageReference(q),{part:1,local:true,start:'First count.\nUse '.length,length:'Figure 1 (page 8)'.length});
    q.responseLayout.owner=0;
    assert.equal(pageReference(q),undefined);
    q.parts[1].prompt='Use the graph printed on this page.';
    assert.equal(pageReference(q),undefined);
    assert.equal(pageReference({...q,diagram:null}).part,1);
    q.parts[1].prompt='Use Figure 1 (page 8), then Fig. 2 on p. 9.';
    const {part,start,length}=pageReference(q);
    assert.equal(part,1);
    assert.equal(q.parts[1].prompt.slice(start,start+length),'Fig. 2 on p. 9');
    const table={worksheetImport:true,sourcePage:8,type:'table',table:{rows:[['Time','Reading'],['1','3']]},
        prompt:'Use the table on this page.'};
    assert.equal(pageReference(table),undefined);
    assert.ok(pageReference({...table,prompt:'Read the graph on page 8.'}));
});

test('An instruction to fill the local table still leaves other references addressable',()=>{
    const grid={type:'table',worksheetImport:true,sourcePage:3,
        table:{rows:[['Day','Length'],['1',{answer:'4'}],['2',{answer:'6'}]]}};
    for (const prompt of ['Fill in the table.','4. Fill in the missing entries in\nthe table.','Enter each value in the table:',
        'Fill every blank cell in the table.','Write one sum in each empty box in the table.']) {
        assert.equal(pageReference({...grid,prompt}),undefined);
        assert.ok(pageReference({...grid,prompt,type:'essay'}));
        assert.ok(pageReference({...grid,prompt,table:{rows:[['Day','Length'],['1','4']]}}));
        for (const extra of ['Use the graph above.','Use the table on page 4.','Look at the figure.']) {
            const notice=pageReference({...grid,prompt:prompt+' '+extra});
            assert.equal(!!notice.local,!extra.includes('page'));
            assert.ok(notice.start>prompt.length);
        }
    }
    for (const prompt of ['Read the table.','Fill in the table above.','Write the answer in the table on the previous page.'])
        assert.ok(pageReference({...grid,prompt}));
});

test('Directed citations need a shared or correctly assigned figure, including wrapped lines',()=>{
    const q={worksheetImport:true,type:'multipart',responseLayout:{owner:1},diagram:{id:'source'},
        parts:[{prompt:'Find the time.'},{prompt:'First read.\r\nUse the graph\u2028above. Find the slope.'}]};
    assert.deepEqual(pageReference(q),{part:1,local:true,start:'First read.\n'.length,length:'Use the graph\nabove'.length});
    for (const owner of [0,2]) assert.equal(pageReference({...q,responseLayout:{owner}}),undefined);
    delete q.diagram;
    q.parts[0].prompt='Draw a line graph.';
    assert.equal(pageReference(q),undefined);
    q.parts.reverse();
    assert.equal(pageReference(q).part,0);
    const native={worksheetImport:true,type:'figurepoints',prompt:'Use the graph above.'};
    assert.equal(pageReference(native),undefined);
    assert.ok(pageReference({...native,prompt:'Use Figure 1 on the next page.'}));
});

test('A numbered problem dependency keeps its own correction tool and approval hold',()=>{
    for (const prompt of ['Use the same graph as in Question 2.','Read the same diagram from problem #3.']) {
        const q={worksheetImport:true,type:'number',verified:true,approved:true,prompt,points:1};
        assert.equal(pageReference(q),undefined);
        assert.ok(needsReview(q));
        assert.ok(worksheetQuestion(q,0).issues.some(i=>i.label==='Replace the reference to another question'));
        assert.ok(pageReference({...q,prompt:prompt+' See Fig. 3.'}));
    }
});

test('Correcting a page reference retires only its own notice',()=>{
    const source={sourcePage:8,worksheetImport:true,verified:false,type:'essay',points:1,
        prompt:'Refer to the figure on page 7.',sourceWarning:'Check the units.'};
    const warning=reviewMessage(source);
    assert.match(warning,/another page/);
    const saved={...source,sourceWarning:warning};
    assert.equal(reviewMessage(saved),warning);
    assert.equal(reviewMessage({...saved,prompt:'Use the attached figure.'}),'Check the units.');
    assert.equal(saved.sourceWarning,warning);
});

test('A nearby graphic gets its own editable notice, even for a stale saved page warning',()=>{
    const q={worksheetImport:true,type:'multipart',sourcePage:8,points:2,sourceWarning:'Check the units.',
        parts:[{type:'number',points:1,prompt:'See page 7.'},{type:'number',points:1,prompt:'Use the graph above.'}]};
    const old=reviewMessage(q);
    assert.match(old,/another page/);
    assert.doesNotMatch(old,/Attach the figure/);
    assert.equal(pageReference(q).part,0);
    q.sourceWarning=old;
    q.parts[0].prompt='Find the time.';
    const local=reviewMessage(q);
    assert.match(local,/Attach the figure to the question or part/);
    assert.doesNotMatch(local,/another page/);
    assert.equal(q.sourceWarning,old);
    const issue=worksheetQuestion(q,0).issues.find(i=>i.label==='Check the referenced figure or data');
    assert.equal(issue.part,1);
    assert.equal(issue.field,'prompt');
    q.sourceWarning=local;
    assert.equal(reviewMessage(q),local);
    assert.equal(reviewMessage({...q,approved:true}),'Check the units.');
    q.diagram={id:'local'};
    assert.equal(reviewMessage(q),'Check the units.');
    delete q.diagram;
    assert.equal(reviewMessage(q),local);
    q.parts[1].prompt='Read the chart on this page.';
    assert.equal(reviewMessage(q),local);
    q.parts[1].prompt='Use the chart on page 9.';
    assert.equal(reviewMessage(q),old);
});
