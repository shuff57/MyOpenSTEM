import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {angleContext,angleTeacherTask,bareAngleCrop,angleContextIssue,singleAnglePrompt,angleDirectionIssue} from '../javascript/stemstudio-angle-context.js';
import {sourceFigureIssue} from '../javascript/stemstudio-figure-context.js';
import {anglePages,withAngleDirection} from '../javascript/stemstudio-angle-directions.js';
import {angleSuggestion} from '../javascript/stemstudio-angle-answer.js';
import {numericProposals,numericChoice} from '../javascript/stemstudio-numeric-review.js';

const rows=JSON.parse(readFileSync(new URL('./stemstudio_angle_context_cases.json',import.meta.url)));
const sample=(i=1)=>({type:'essay',worksheetImport:true,points:2,sourcePage:2,title:'A topic cannot set the scope',
    prompt:'Find the missing angle x.',diagram:{kind:'static-image',id:'studio-'+String(i).padStart(64,'0'),alt:'Original'},
    responseLayout:{owner:0,figureBox:[46,85,281,340],fields:[{kind:'value',box:[]}]},
    referenceKey:'x = 38°',verified:true,approved:false,sourceCheck:{version:1},answerSeal:'old'});

test('Printed facts and uncertain directions agree with PHP across all shared fixtures',()=>{
    for (const {input,expected} of rows) {
        assert.deepEqual(angleContext(input),expected,input);
        if (!expected) continue;
        const uncertain=['mixed','unclear'].includes(expected.kind);
        assert.equal(bareAngleCrop({...sample(),prompt:input}),uncertain,input);
        if (uncertain) assert.equal(angleContextIssue(sample(),input,38)?.field,'context',input);
        else {
            const strict=singleAnglePrompt(input);
            if (strict) {
                assert.equal(strict.requiredKind,expected.kind,input);
                assert.equal(strict.requiredCount??null,expected.count,input);
            }
        }
    }
});
test('A label, blank, topic, markup or answer format cannot grant a relationship',()=>{
    const q=sample();
    for (const prompt of ['(a) Find angle r.','Angle practice.\nFind angle r.', 'Find angle r. ___',
        '1.Find angle r: ____°','3) Determine m∠ABC = ___','2. Find \\(\\angle ABC\\).',
        'Find x. Give the angle in degrees as a number without the degree sign.']) {
        assert.ok(bareAngleCrop({...q,prompt,referenceKey:''}),prompt);
    }
    const part={type:'number',prompt:'Find angle r.',number:14};
    assert.ok(bareAngleCrop({...q,type:'multipart',prompt:'Angles',parts:[part]}));
    assert.ok(!bareAngleCrop({...q,type:'multipart',prompt:'The two angles form a right angle.',parts:[part]}));
    assert.ok(!bareAngleCrop({...q,prompt:'Find x.',referenceKey:'42'}));
    assert.ok(!bareAngleCrop({...q,prompt:'Evaluate sin(45°).'}));
});
test('A blank or unnamed angle still needs its diagram and must respect an explicit total',()=>{
    const prefix='The two angles form a right angle.';
    for (const [target,letter] of [['Find angle x. ___','x'],['Find angle y in degrees. [blank]','y'],
        ['m∠A = ___°','A'],['Angle x: [BLANK] degrees','x'],['Find the missing angle.'],
        ['What is the measure of the missing angle? ___°'],['\\(m\\angle ABC\\) = [blank]°']]) {
        const q={...sample(),type:'number',prompt:target,number:'112',referenceKey:''};
        assert.equal(bareAngleCrop(q),true,target);
        assert.equal(sourceFigureIssue({...q,diagram:null,responseLayout:null}),'required',target);
        const prompt=prefix+' '+target;
        assert.deepEqual(angleContext(prompt),{prefix,target,kind:'right',count:2});
        assert.equal(bareAngleCrop({...q,prompt}),false,target);
        assert.match(angleDirectionIssue({...q,prompt}),/90°/,target);
        for (const referenceKey of ['112°','112','−3°','m∠'+(letter??'x')+' = 112°'])
            assert.match(angleDirectionIssue({...q,prompt,type:'essay',referenceKey}),/90°/,target);
        for (const referenceKey of ['64','The example uses 112°. Here the answer is 64°.'])
            assert.equal(angleDirectionIssue({...q,prompt,type:'essay',referenceKey}),'',target);
        assert.equal(angleDirectionIssue({...q,prompt,number:'64'}),'',target);
        if (!letter) {
            assert.equal(singleAnglePrompt(prompt),undefined,target);
            assert.equal(angleSuggestion({...sample(),prompt,referenceKey:'64°'}),null,target);
            continue;
        }
        assert.deepEqual(singleAnglePrompt(prompt),{variable:letter,requiredKind:'right',requiredCount:2});
        const written={...sample(),prompt:target,referenceKey:letter+' = 64°'};
        const revised=withAngleDirection(written,'right');
        assert.equal(revised.prompt,'The outer angle is a right angle. '+target);
        assert.equal(revised.verified,false);
        assert.equal(revised.approved,false);
        assert.equal(angleSuggestion(revised),'64');
        assert.equal(withAngleDirection({...written,referenceKey:'112°'},'right'),undefined);
        assert.ok(angleDirectionIssue({...revised,referenceKey:'z = 64°'}));
    }
    for (const prompt of ['In triangle ABC two angles are 38 and 78 degrees. Find the missing angle.',
        'm∠A = 40°.', 'Find the cost. [blank]', 'The angle at A is 40°. Find angle B.']) {
        assert.equal(sourceFigureIssue({worksheetImport:true,type:'number',prompt}),'',prompt);
        assert.equal(singleAnglePrompt(prompt),undefined,prompt);
    }
});
test('Only an explicit teacher choice can replace an isolated topic and it always requires approval',()=>{
    const q=sample();
    for (const title of ['Angles on a straight line and angles in a right angle','Right angles and straight lines',
        'Angles around a point','Angles in a right angle\nAngles on a straight line','Complementary and supplementary angles']) {
        const item={...q,prompt:title+'\n'+q.prompt};
        assert.equal(singleAnglePrompt(item.prompt),undefined,title);
        assert.equal(angleTeacherTask(item.prompt),q.prompt,title);
        assert.equal(angleSuggestion(item),'38');
        assert.equal(numericChoice(numericProposals([item])[0]).field,'context');
        const next=withAngleDirection(item,'right');
        assert.equal(next.prompt,'The outer angle is a right angle. '+q.prompt);
        assert.equal(next.verified,false);
        assert.equal(next.approved,false);
        assert.equal(next.referenceKey,q.referenceKey);
        assert.deepEqual(next.responseLayout,q.responseLayout);
        assert.ok(!next.sourceCheck && !next.answerSeal);
    }
    for (const prefix of ['Only questions 2–4: Right angles','The two angles form a right angle. Note angle P = 30°.',
        'Right angles and straight lines. The angles lie on a straight line.','A right angle is shown.','Angle x is twice angle y.']) {
        const prompt=prefix+'\n'+q.prompt;
        assert.equal(angleTeacherTask(prompt),prompt);
        assert.equal(withAngleDirection({...q,prompt},'right'),undefined);
    }
});
test('Reviewing the original requires the same response layout, even if the new box would be valid',()=>{
    const q=[sample(1),sample(2)],file={},sources=new Map(q.map(row=>[row,file]));
    const pages=anglePages(sources);
    pages.register(file,q);
    assert.equal(pages.groups(q).length,1);
    q[0].responseLayout.figureBox[1]++;
    assert.deepEqual(pages.groups(q),[]);
});
