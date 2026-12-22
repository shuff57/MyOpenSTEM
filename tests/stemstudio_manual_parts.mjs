import assert from 'node:assert/strict';
import test from 'node:test';
import {canPreviewRequests,printedLines,printedProposal} from '../javascript/stemstudio-request-parts.js';

const item={type:'essay',worksheetImport:true,points:1,title:'Lab',sourcePage:2,
    sourceLabel:'Practice · Page 2',sourceWarning:'Check scale.',
    prompt:'Use both scales.\n(a) Length: [blank] cm\n(b) Time = ______________\ns\nCompare the two methods.',
    referenceKey:'Private notes',responseLayout:{owner:0,figureBox:[],fields:[{kind:'written',box:[]}]}};

test('The teacher chooses boundaries. Original units, lettering and private key are not inferred or rewritten.',()=>{
    for (const nl of ['\n','\r\n','\r','\v','\f','\u0085','\u2028','\u2029']) {
        const before={...item,prompt:item.prompt.replaceAll('\n',nl)};
        const original=structuredClone(before);
        assert.equal(canPreviewRequests(before),false);
        assert.equal(printedLines(before).rows.length,5);
        const plan=printedProposal(before,[1,2,4]);
        assert.deepEqual(plan.parts,[
            {type:'essay',points:0.34,prompt:'(a) Length: [blank] cm',referenceKey:''},
            {type:'essay',points:0.33,prompt:'(b) Time = ______________\ns',referenceKey:''},
            {type:'essay',points:0.33,prompt:'Compare the two methods.',referenceKey:''}
        ]);
        assert.equal(plan.prompt,'Use both scales.');
        assert.equal(plan.points,1);
        assert.equal(JSON.stringify(plan).includes('Private'),false);
        assert.deepEqual(original,before);
    }
});

test('Joined label and units, same wording on distinct lines, and a measurement followed by prose',()=>{
    for (const [lines,starts,want] of [
        [['A.','Plant height:','[BLANK] cm','B.','Plant height:','[blank] cm'],[0,3],
            ['A.\nPlant height:\n[BLANK] cm','B.\nPlant height:\n[blank] cm']],
        [['Read the ruler.','1) __ cm','2) ___ cm'],[1,2],['1) __ cm','2) ___ cm']],
        [['Stem ___ mm','Stem ___ mm'],[0,1],['Stem ___ mm','Stem ___ mm']],
        [['A trolley rolls downhill.','Speed: _____ m/s','Predict what would change on ice.'],[1,2],
            ['Speed: _____ m/s','Predict what would change on ice.']],
        [['The plant grew 8 mm.','Describe a fair test.','Gain: [blank] mm'],[1,2],
            ['Describe a fair test.','Gain: [blank] mm']],
        [['Label A','___','Label B','___'],[0,2],['Label A\n___','Label B\n___']],
        [['Use values 5 and 8.','1. Difference: [blank]','2. Sum: __','3. Mean: ____'],[1,2,3],
            ['1. Difference: [blank]','2. Sum: __','3. Mean: ____']]
    ]) {
        const source={...item,prompt:lines.join('\n')};
        const result=printedProposal(source,starts);
        assert.deepEqual(result.parts.map(p=>p.prompt),want);
        assert.equal(result.prompt,lines.slice(0,starts[0]).join('\n') || 'Complete each part.');
        assert.ok(result.parts.every(p=>p.type==='essay' && p.referenceKey===''));
    }
});

test('Unassigned, merged, duplicate, reversed or missing selections cannot be applied',()=>{
    for (const starts of [null,[],[0],[1],[2,4],[0,4],[1,4],[1,2,2],[2,1],[1,-1],[0,1.1],['1',2],[1,13]]) {
        assert.ok(printedProposal(item,starts).error,JSON.stringify(starts));
    }
    const tooMany={...item,prompt:item.prompt+'\n'+Array(10).fill('Describe your method.').join('\n')};
    assert.match(printedProposal(tooMany,Array.from({length:13},(_,i)=>i)).error,/12/);
});

test('Already reviewed, keyed, positioned, optional or ambiguous tasks remain intact',()=>{
    for (const change of [{worksheetImport:false},{approved:true},{verified:true},{points:0},{points:2.5},
        {points:9999},{type:'number'},{parts:[]},{qid:25},{rubric:'Existing criteria'},{hintNotes:'Notes'},
        {variants:[]},{sketch:{}},{number:'3'},{equation:'2x+3=3'},{blankalt1:'alternate'},{pin:{}},
        {tableCells:[]},{table:{}},{sharedResponses:[]},{bestOf:1},{correct:'Key'},{figure:'heating'},
        {diagram:{id:'Picture',labels:['Petal','Ovule']}},{diagram:{id:'Draft',bookReview:true}},
        {responseLayout:{owner:1,fields:[{kind:'written',box:[]}]}},
        {responseLayout:{owner:0,fields:[{kind:'label',box:[]}]}},
        {responseLayout:{owner:0,fields:[{kind:'written',box:[3,4,5,6]}]}},
        {responseLayout:{owner:0,figureBox:[3,4,5,6],fields:[{kind:'written',box:[]}]}},
        {responseLayout:{owner:0,fields:[{kind:'written',box:[]},{kind:'written',box:[]}]}},
        ...['Length: __ cm','Mass: __ g\nUse the nearest gram.','First [blank] mm and second ____ mm\nDescribe.',
            'C | D\n___ | ___','Optional\nA ___\nB ___','Take either value.\nA ___\nB ___',
            'Use {{value}}.\nA ___\nB ___','Read the sentence “Hello ____.”\nCount the words.',
            'A ___\nB ___\n'+'X'.repeat(2000),Array(13).fill('A ___').join('\n')].map(prompt=>({prompt}))]) {
        const source={...item,...change};
        assert.equal(printedLines(source),undefined,JSON.stringify(change));
        assert.ok(printedProposal(source,[0,1]).error);
    }
});

test('One cent resolution, all supported counts and credit totals; no replacement of an original image',()=>{
    for (const n of [2,3,4,5,6,7,8,9,10,11,12]) for (const points of [1,3,'+5',9998]) {
        const rows=Array.from({length:n},(_,i)=>String(i+1)+'. Length: ____ cm');
        const diagram={id:'original-image',alt:'Numbered ruler ticks'};
        const candidate={...item,points,prompt:rows.join('\n'),diagram};
        const result=printedProposal(candidate,rows.map((_,i)=>i));
        assert.deepEqual(result.parts.map(p=>p.prompt),rows);
        assert.equal(result.parts.reduce((sum,p)=>sum+Math.round(p.points*100),0),Number(points)*100);
        assert.equal(result.points,Number(points));
        assert.equal(candidate.diagram,diagram);
    }
});

test('Illustrated labels keep their directions and original art together',()=>{
    const prompt='Identify the numbered structures in this flower diagram.\n1. [blank]\n2. _________';
    const diagram={id:'flower-101',alt:'A flower with two printed numbers.'};
    const original={...item,prompt,diagram};
    assert.match(printedProposal({...item,prompt},[1,2]).error,/Attach/);
    assert.match(printedProposal(original,[0,2]).error,/shared directions/);
    const proposal=printedProposal(original,[1,2]);
    assert.equal(proposal.prompt,prompt.split('\n')[0]);
    assert.equal(original.diagram,diagram);
    assert.deepEqual(proposal.parts.map(p=>p.prompt),['1. [blank]','2. _________']);
});
