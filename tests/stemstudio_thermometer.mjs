import assert from 'node:assert/strict';
import test from 'node:test';
import {thermometerReading,thermometerSpec,thermometerKeyCheck} from '../javascript/stemstudio-thermometer.js';

const crop={id:'studio-'+'a'.repeat(64),alt:'Worksheet image'};
const question={worksheetImport:true,type:'number',diagram:crop,number:'-23',
    prompt:'Write the temperature shown on each thermometer.\n___ °C'};
const read=overrides=>thermometerReading({...question,...overrides});

test('Only direct temperature readings from original worksheet images qualify',()=>{
    assert.deepEqual(read({}),{level:-23,unit:'C'});
    assert.deepEqual(read({prompt:'What temperature does this thermometer show? ___ °F',
        number:'+79.50',units:'degF'}),{level:79.5,unit:'F'});
    assert.deepEqual(read({number:0,units:'degC'}),{level:0,unit:'C'});
    assert.equal(read({number:'-100'}).level,-100);
    assert.equal(read({number:250}).level,250);
    for (const override of [
        {worksheetImport:false},{type:'essay'},{type:'choices'},{variants:'1,2'},
        {diagram:null},{diagram:{id:'missing'}},{diagram:{...crop,source:'geometry-diagram'}},
        {diagram:{...crop,markup:{layers:[]}}},{prompt:1},{prompt:'Read the thermometer.'},
        {prompt:'Read the temperature on this digital thermometer. ___ °C'},
        {prompt:'Convert the temperature on this thermometer from °F to °C.'},
        {prompt:'Find the temperature change shown on this thermometer. ___ °C'},
        {prompt:question.prompt+' and explain why.'}
    ]) assert.equal(read(override),null,JSON.stringify(override));
    // C and F mean coulombs and farads in the required-units grader.
    for (const units of ['C','F','°C','Celsius','degF','degc','K',{}]) assert.equal(read({units}),null,String(units));
    for (const number of [null,'',' ','−23',true,[-23],{},NaN,Infinity,'23 °C','1e1','−','-26.99','-100.1',250.1])
        assert.equal(read({number}),null,String(number));
});

test('A signed scale preserves its level and unit without printing a solution',()=>{
    for (const [level,unit,start,end,minor,major] of [
        [-23,'C',-30,30,1,10],[0,'C',-60,60,1,10],[250,'F',220,280,1,10],
        [-100,'C',-100,-40,1,10],[12.5,'C',10,12.5,0.5,1],
        [0.2,'C',0.2,0.3,0.1,0.1],[-0.2,'C',-0.3,-0.2,0.1,0.1],
        [0,'C',-1.5,0,0.1,0.1]
    ]) {
        const result=thermometerSpec({level,unit},start,end,minor,major);
        assert.equal(result.source,'geometry-diagram');
        assert.doesNotMatch(result.alt,/\d/);
        assert.match(result.alt,unit==='C'?/Celsius/:/Fahrenheit/);
        const drawing=JSON.parse(result.params.diagram);
        assert.deepEqual(drawing.labels.map(l=>l.text),['°'+unit]);
        const [s]=drawing.scales;
        assert.deepEqual([s.start,s.end,s.level,s.minor,s.major],[start,end,level,minor,major]);
        const [x1,y1]=drawing.nodes[s.from], [x2,y2]=drawing.nodes[s.to];
        assert.equal(x1,x2);
        assert.ok(y1>y2 && y2>=0 && y1<result.params.height);
        assert.ok((y1-y2)*minor/(end-start)>=6.99);
        assert.ok(s.fill && s.column_width>0 && s.fill_toward!=='end');
    }
});

test('Invalid or visually indistinguishable levels cannot produce proposals',()=>{
    for (const [level,start,end,minor,major] of [
        [NaN,-30,30,1,10],[0,NaN,30,1,10],[0,-30,Infinity,1,10],[0,'-30',30,1,10],
        [-23,-10,110,1,10],[31,-30,30,1,10],[0,30,-30,1,10],[0,0,0,1,10],
        [0,-30,30,0,10],[0,-30,30,1,0.5],[0,-30,30,0.15,3],[0,-30,30,3,10],
        [0,-30.5,30,1,10],[0,-30,30.5,1,10],[0,-60,61,1,10],
        [0,-8,8,1,1],[0,-2,2,1,10],[-26.99,-40,20,1,10],[-23.5,-30,30,1,10]
    ]) assert.throws(()=>thermometerSpec({level,unit:'C'},start,end,minor,major),Error);
    assert.throws(()=>thermometerSpec({level:0,unit:'K'},-30,30,1,10),Error);
});

// Simulate input and committed drawing edits independently of the browser
// suite, so an edit cannot silently rewrite a teacher's original numeric key.
function review() {
    const spec=thermometerSpec({level:-23,unit:'C'},-30,30,1,10);
    const item={...question,diagram:{...spec,originalCrop:crop}};
    const drawing=JSON.parse(spec.params.diagram);
    const card=new EventTarget(), approval={disabled:false}, numberInput=new EventTarget();
    numberInput.focus=()=>{};
    numberInput.addEventListener('input',()=>{
        item.number=numberInput.value;
        card.dispatchEvent(new Event('input'));
    });
    const sync={},note={setAttribute(){}};
    thermometerKeyCheck({card,item,approval,numberInput,review:{},
        node:tag=>tag==='span'?note:{},button:(label,parent,click)=>Object.assign(sync,{click})});
    function apply() {
        spec.params.diagram=JSON.stringify(drawing);
        card.dispatchEvent(new Event('studio-edit'));
    }
    return {item,drawing,approval,sync,apply,note};
}

test('Changing a reading requires an explicit key edit and approval',()=>{
    const {item,drawing,approval,sync,apply}=review();
    assert.equal(approval.disabled,false);
    drawing.scales[0].level=-17;
    apply();
    assert.equal(item.number,'-23');
    assert.ok(approval.disabled && !sync.disabled);
    sync.click();
    assert.equal(item.number,'-17');
    assert.equal(approval.disabled,false);
    item.prompt='Find the change since the previous reading.';
    drawing.scales[0].level=0;
    apply();
    assert.equal(approval.disabled,false);
    assert.equal(item.number,'-17');
});

test('Wrong or missing units, variants and off-tick edits block approval and key sync',()=>{
    for (const edit of [
        ({drawing})=>drawing.labels=[],
        ({drawing})=>drawing.labels[0].text='°F',
        ({item})=>item.units='degF',
        ({item})=>item.variants='10,12',
        ({drawing})=>drawing.scales[0].level=-22.5,
        ({drawing})=>drawing.scales[0].level=-22.99
    ]) {
        const form=review();
        edit(form);
        form.apply();
        assert.ok(form.approval.disabled && form.sync.disabled,String(edit));
        form.sync.click();
        assert.equal(form.item.number,'-23');
    }
    // An existing editable scale can go above the original proposal limit.
    const form=review();
    Object.assign(form.drawing.scales[0],{start:220,end:280,level:251});
    form.apply();
    assert.ok(form.approval.disabled,'Out-of-date key after a level edit');
});

test('Teacher sees the exact default and when a custom tolerance accepts another tick',()=>{
    const {item,apply,note,approval}=review();
    assert.match(note.textContent,/Exact tick/);
    item.tolerance='0.5';
    apply();
    assert.match(note.textContent,/±0.5/);
    assert.doesNotMatch(note.textContent,/adjacent/);
    item.tolerance='1';
    apply();
    assert.match(note.textContent,/adjacent tick/);
    assert.equal(approval.disabled,false);
    assert.equal(item.tolerance,'1');
    item.prompt='Convert to kelvin.';
    apply();
    assert.equal(note.textContent,'');
});
