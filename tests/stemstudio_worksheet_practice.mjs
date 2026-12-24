import assert from 'node:assert/strict';
import test from 'node:test';
import {practiceOption,practiceControl,linePlayer,practiceNotice} from '../javascript/stemstudio-worksheet-practice.js';
import {worksheetQuestion} from '../javascript/stemstudio-worksheet-review.js';
import {previewActivity} from '../javascript/stemstudio-activity-preview.js';
import {trialControls} from '../javascript/stemstudio-trial.js';

const line={type:'essay',worksheetImport:true,points:2,referenceKey:'SECRET',approved:true,
    prompt:'Graph the line y = 2x + 1 by plotting the y-intercept and one other point.',
    diagram:{source:'coordinate-grid',id:'sheet',alt:'A blank grid',params:{xmin:-8,xmax:8,ymin:-5,ymax:5}},
    linePractice:true,lineVersions:{count:8,examples:['y = 2x + 1','y = 2x + 2'],requireIntercept:true}};
const number={type:'number',worksheetImport:true,points:1,prompt:'8 + 5',number:'13',numericPractice:true,
    numericVersions:{count:6,examples:['8 + 5','9 + 5']}};
const control=()=>Object.assign(new EventTarget(),{dataset:{},style:{},contains:()=>true,isConnected:true,
    setAttribute(name,v){this[name]=v;},removeAttribute(name){delete this[name];},classList:{add(){},remove(){}}});

test('An enabled line is one automatically graded field. Turning off restores the original reference.',()=>{
    const before=structuredClone(line);
    const q=worksheetQuestion(line,0,{editable:true});
    assert.equal(q.automatic,1);
    assert.equal(q.manual,0);
    assert.equal(q.figure,'Interactive line');
    assert.equal(q.fields[0].field,'linePractice');
    assert.match(q.fields[0].note,/8 versions/);
    assert.doesNotMatch(JSON.stringify(q),/SECRET|2x/);
    assert.deepEqual(before,line);
    const off={...line,linePractice:false};
    const manual=worksheetQuestion(off,0);
    assert.equal(manual.manual,1);
    assert.equal(manual.fields[0].field,'referenceKey');
    assert.equal(linePlayer(off),undefined);
    const warning='Check the source. No answer was supplied. Verify the prompt and add a key or use manual grading.';
    assert.equal(practiceNotice(off,warning),warning);
    assert.match(practiceNotice(line,warning),/^Check the source\. Check the equation/);
    assert.equal(worksheetQuestion(number,0).fields[0].field,'numericPractice');
    assert.equal(worksheetQuestion({...number,numericPractice:false},0).fields[0].field,'number');
    assert.equal(worksheetQuestion({...number,numericPractice:false,variants:'8,13\n9,14'},0).fields[0].field,'variants');
});

test('Only explicit version metadata enables a worksheet toggle',()=>{
    for (const delta of [{worksheetImport:false},{type:'string'},{diagram:{source:'image'}},{linePractice:1},
        {lineVersions:{}},{lineVersions:{...line.lineVersions,count:1}},{lineVersions:{...line.lineVersions,examples:[42]}}]) {
        assert.equal(practiceOption({...line,...delta}),undefined);
    }
    assert.equal(practiceOption({...number,variants:'8,13\n9,14'}).enabled,false);
});

test('Teacher preview preserves numbering and uses half-unit coordinates and open frames when enabled', t=>{
    const original=globalThis.window;
    t.after(()=>{if (original===undefined) delete globalThis.window;else globalThis.window=original;});
    let mounted;
    globalThis.window={FigurePoints:{attach:(host,box,spec)=>{mounted=spec;}}};
    for (const [xnum,labelStride] of [
        ['No numbers',0],['Every line',1],['Every 2nd line',2],['Every 5th line',5],['Every 10th line',10]
    ]) {
        const item={...line,diagram:{...line.diagram,params:{...line.diagram.params,xnum,ynum:xnum}}};
        const host={tagName:'DIV'},box=Object.assign(control(),{name:'qn0',closest:()=>({previousElementSibling:host})});
        previewActivity(Object.assign(control(),{querySelector:()=>box}),item);
        assert.deepEqual(mounted,{labels:'AB',line:[8,5],labelStride});
        assert.deepEqual(globalThis.FigurePoints.decode('0,1;1,3',mounted),[[0,1],[1,3]]);
        assert.equal(globalThis.FigurePoints.decode('0,-2;2,3.5',mounted),null);
        item.lineVersions={...item.lineVersions,subdivisions:2,openFrame:true};
        previewActivity(Object.assign(control(),{querySelector:()=>box}),item);
        assert.deepEqual(mounted,{labels:'AB',line:[8,5],labelStride,subdivisions:2,openFrame:true});
        assert.deepEqual(globalThis.FigurePoints.decode('0,-2;2,3.5',mounted),[[0,-2],[2,3.5]]);
        for (const value of ['0,-2;2,3.5000000000000001','0,-2;2,3.49','0,-2;8.5,3.5','0,-2;2,3.5;'])
            assert.equal(globalThis.FigurePoints.decode(value,mounted),null);
        item.lineVersions={...item.lineVersions,subdivisions:'2',openFrame:1};
        assert.deepEqual(linePlayer(item),{labels:'AB',line:[8,5],labelStride});
    }
    for (const labelStride of [undefined,null,-1,3,'5',true])
        assert.equal(globalThis.FigurePoints.valid({labels:'AB',line:[8,5],labelStride}),false);
    for (const subdivisions of [undefined,null,0,3,'2',true])
        assert.equal(globalThis.FigurePoints.valid({labels:'AB',line:[8,5],subdivisions}),false);
    for (const openFrame of [undefined,null,0,1,'true'])
        assert.equal(globalThis.FigurePoints.valid({labels:'AB',line:[8,5],openFrame}),false);
});

test('A change clears approval via studio-edit and preserves the source. Manual pairs block a second randomizer.',()=>{
    for (const original of [line,number]) {
        const item=structuredClone(original);
        const card=control(),texts=[];
        let toggle,events=[];
        const option=practiceOption(item);
        card.addEventListener('studio-edit',()=>{item.approved=false;events.push('edit');});
        practiceControl({option,item,card,index:2,node:(tag,text)=>{texts.push(text);return control();},
            field:(panel,label,value,change)=>toggle={...control(),value,change},active:()=>card.isConnected,
            change:()=>events.push('render')});
        assert.equal(toggle.value,true);
        assert.match(texts.join(' '),/Automatic grading/);
        if (option.line) assert.match(texts.join(' '),/y-intercept/);
        assert.ok(texts.join(' ').includes(option.versions.examples[1]));
        toggle.change(false);
        assert.deepEqual(item,{...original,[option.key]:false,approved:false});
        assert.deepEqual(events,['edit','render']);
        card.isConnected=false;
        toggle.change(true);
        assert.equal(item[option.key],false);
    }
    const item={...number,numericPractice:false};
    const card=control();
    let toggle;
    practiceControl({option:practiceOption(item),item,card,index:0,node:control,
        field:(panel,label,value,change)=>toggle={...control(),change},active:()=>true,change:()=>{}});
    item.variants='8,13\n9,14';
    card.dispatchEvent(new Event('input'));
    assert.ok(toggle.disabled);
    toggle.change(true);
    assert.equal(item.numericPractice,false);
    item.variants='';
    card.dispatchEvent(new Event('input'));
    toggle.change(true);
    assert.equal(item.numericPractice,true);
});

test('Native line trial keeps the private source out of the player and scores through the original card',async t=>{
    const original=globalThis.window;
    t.after(()=>{if (original===undefined) delete globalThis.window;else globalThis.window=original;});
    let mounted,request;
    globalThis.window={FigurePoints:{attach:(host,box,spec)=>{mounted=spec;}}};
    const host={tagName:'DIV'},box=Object.assign(control(),{name:'qn0',type:'text',value:'',
        closest:()=>({previousElementSibling:host})});
    const rendered=Object.assign(control(),{querySelector:()=>box,querySelectorAll:()=>[box]});
    previewActivity(rendered,line);
    assert.deepEqual(mounted,{labels:'AB',line:[8,5]});
    assert.ok(globalThis.FigurePoints.valid(mounted));
    const buttons={};
    trialControls({source:line,rendered,card:control(),node:control,
        button:(text,parent,fn)=>buttons[text]={...control(),click:fn},
        api:async(action,payload)=>{request={action,payload};return {parts:[{points:2,credit:1}]};}});
    box.value='0,1;1,3';
    await buttons['Check trial score'].click();
    assert.deepEqual(request,{action:'trialItem',payload:{item:line,responses:{qn0:box.value}}});
});
