import test from 'node:test';
import assert from 'node:assert/strict';
import {printedLines,printedProposal} from '../javascript/stemstudio-request-parts.js';

function question(prompt,extra={}) {
    return {type:'essay',worksheetImport:true,points:1,prompt,sourcePage:2,
        sourceLabel:'Class activity',referenceKey:'Teacher-only answer',...extra};
}
const art={id:'source-image',alt:'Original diagram'};
const cases=[
    ['A seed company buys enough edging and ground cover for one bed as shown in the diagram.',
        'Perimeter: ____ m    Area: ____ m²','Describe which order changes if a fence already covers side AD.',
        'Perimeter: ____ m','Area: ____ m²',art],
    ['Read the positions from the graph.',
        'Position at 7 s: ____ m    Position at 10 s: [blank] m','In one sentence, explain how the graph shows a stop.',
        'Position at 7 s: ____ m','Position at 10 s: [blank] m',art],
    ['Find the percentages from the bar chart.',
        'Walked: ___ %\nRode a bus: ___ %','Compare these groups in words.',
        'Walked: ___ %','Rode a bus: ___ %',art],
    ['An uncovered pot goes from 985 g to 949 g over 1 h. A covered control goes from 985 g to 979 g.',
        'Uncovered loss: ____ g → Covered loss: ____ g','Explain one way to improve the comparison.',
        'Uncovered loss: ____ g','→ Covered loss: ____ g'],
    ['Use the arrows in the diagram to identify the tissues. Give each tissue’s standard one-word name.',
        'Water to leaves → ___    Sugars from leaves → ____','Describe the likely effect of a blocked sugar pathway.',
        'Water to leaves → ___','Sugars from leaves → ____',art]
];

test('Shared context and both labelled slots survive a teacher-confirmed suggestion',()=>{
    for (const [intro,record,prose,left,right,diagram] of cases) {
        for (const newline of ['\n','\r\n','\u0085','\u2028','\u2029']) {
            const prompt=[intro,record,prose].join('\n').replaceAll('\n',newline);
            const item=question(prompt,diagram?{diagram}:{});
            const original=structuredClone(item);
            const source=printedLines(item);
            assert.deepEqual(source?.suggested,[1,2,3],record);
            assert.deepEqual(source.rows.map(r=>r.text),[intro,left,right,prose]);
            const result=printedProposal(item,source.suggested);
            assert.equal(result.prompt,intro);
            assert.deepEqual(result.parts,[left,right,prose].map((prompt,i)=>({
                prompt,points:i ? .33 : .34,type:'essay',referenceKey:''
            })));
            assert.equal(JSON.stringify(result).includes('Teacher-only'),false);
            assert.deepEqual(item,original);
            assert.match(printedProposal(item,[1,3]).error,/two blanks/);
            assert.match(printedProposal(item,[2,3]).error,/shared directions/);
            const joined=printedProposal(item,[1,2]);
            assert.equal(joined.parts[1].prompt,right+'\n'+prose);
            assert.deepEqual(joined.parts.map(p=>p.points),[.5,.5]);
        }
    }
});
test('Exact offsets, arrows, narrow spaces, unit case and long source blanks',()=>{
    for (const [line,expected] of [
        ['Speed = [BLANK]\u202fm/s\tAcceleration: ___________m/s²',['Speed = [BLANK]\u202fm/s','Acceleration: ___________m/s²']],
        ['Cover: ___ cm²;   Depth: ___cm',['Cover: ___ cm²;','Depth: ___cm']],
        ['Mass: ___ mg  →  Volume: ___ mL',['Mass: ___ mg','→  Volume: ___ mL']],
        ['Stem: ____ mm\u00a0Leaf: [blank] μm',['Stem: ____ mm','Leaf: [blank] μm']],
        ['Time: ___ min   Gain: ___ %',['Time: ___ min','Gain: ___ %']]
    ]) {
        const item=question('Measure both samples.\n  '+line+'  \nDescribe what changed.',{points:5});
        const result=printedProposal(item,printedLines(item)?.suggested);
        assert.deepEqual(result.parts?.map(p=>p.prompt),[...expected,'Describe what changed.'],line);
        assert.deepEqual(result.parts.map(p=>p.points),[1.67,1.67,1.66]);
    }
});
test('Unsupported units, examples, ambiguous inline blanks and multiple requests get no suggestion',()=>{
    const [intro,record,prose]=cases[0];
    const render=(line=record,heading=intro,last=prose)=>[heading,line,last].join('\n');
    for (const prompt of [
        ...['First [blank] mm and second ____ mm','______ m    _____ m','A: ___ m or B: ___ m','A: ___ m = ___ cm',
            'Speed: ___   Distance: ___ m','Speed: ___m/s  Time: ___ fortnights','Distance: ___ mi per hour   Distance: ___ mi',
            'A: ___ g    A: ___ g','A: ___ m   B: ___ g Third: ____ s','Height: ___ cm  Width: ___ cm, where x=0',
            'Length: ___ cm     Width: ___ cm [3 points]','A: ___m+___m','Mass: ____ g or ____ kg','A: ___ m = B: ____ m',
            'Mass: ___ kg then gain: ___ mg','Left: ____ cm   Right: ____ cm ?','Width: ___ m   Height: ___ m   or vice versa',
            'Convert: ___ m → ___ cm','Height: ___ m and Width: ___ m','A: ___ m \tthen B: ___ m','Height: ___ cm per Sample: ___ m',
            'X → ___  Y → ___','X: ___ g  Y → ___','x ___ y ___','Width: ___ cm   Width: ___ mm'
        ].map(line=>render(line)),
        ...['Use the same value in both blanks.','Example answers follow.','The following values are for reference only.',
            'Choose either form.','Fill any one of the blanks.','Use this worked example.','Bonus exercise.','Optional reading.',
            'Select the one answer.','Record the best of these responses.','Do not complete the second part.',
            'Find the volume?', 'Complete one blank only.','Use just one measurement.', 'Complete one of these tasks.',
            'Answer   1 of these blanks.', 'Answer whichever is easiest.', 'The last part is not required.','Report a single value.',
            'Use the same quantity in both boxes.', 'Answer all but one.', 'Skip the last part.', 'Fill in a row of the table.',
            'Ruler 1 [4 points].','Work through this example.','Ignore a blank.', 'Work this equation.', 'Copy the equation.','Answers are given here.'].map(h=>render(record,h)),
        ...['Compare.', 'Describe both ratios. Then calculate the mean.', 'Discuss or explain the product.',
            'Explain the difference and compare their slopes.','Explain how far each rolled and calculate the time.',
            'Describe the change, giving a reason and an equation.',
            'Explain each answer and draw a graph.','Compare both and show your work.', 'Do not describe the method.',
            'Explain the graph.\nUse a pencil.','The first line is an example.','Explain: ___'].map(t=>render(record,intro,t)),
        record+'\n'+prose, intro+'\n'+record,render(record,intro,''),
        'A | B\n___ | ___\nDescribe the result.'
    ]) assert.equal(printedLines(question(prompt,{diagram:art}))?.suggested,undefined,prompt);
});
test('No preselection for stored constraints or missing drawings. Manual separate lines remain available',()=>{
    const [intro,row,end]=cases[1];
    const prompt=[intro,row,end].join('\n');
    for (const patch of [{approved:true},{verified:true},{answerVerified:true},{answerSeal:'signed'},
        {sourceDetached:true},{rubric:{}},{points:0},{type:'number'},{qid:4},{diagram:null},{diagram:{...art,labels:['one','two']}},
        {responseLayout:{owner:0,fields:[{kind:'written',box:[0,0,100,200]}]}},{sharedResponses:['one']},
        {sourceWarning:'Missing figure. Crop from worksheet before assigning.'}]) {
        assert.equal(printedLines(question(prompt,{diagram:art,...patch}))?.suggested,undefined,JSON.stringify(patch));
    }
    const plain=question('Use the axes.\nx = ____\ny = ____\nDiscuss.');
    assert.equal(printedLines(plain).suggested,undefined);
    assert.equal(printedProposal(plain,[1,2,3]).parts.length,3);
});
