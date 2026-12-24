// In-memory controls mirroring the sanitized native preview. No browser,
// account, network or model is required. PHP trials also test the real HTML.
import assert from 'node:assert/strict';
import test from 'node:test';
import {trialControls} from '../javascript/stemstudio-trial.js';

const matching={type:'matching',points:3,item1:'Zero',match1:'0',item3:'Pair',match3:'2',item4:'Trio',match4:'3'};
function field(name,type,value) {
    return {name,type,value,checked:false,dataset:{},style:{},nextElementSibling:{tagName:'LABEL',style:{}},
        removeAttribute(key){delete this[key];},setAttribute(key,value){this[key]=value;},closest(){return null;},
        dispatchEvent(){},focus(){this.focused=true;},scrollIntoView(){}};
}
function selects(key,count=3) {
    return Array.from({length:count},(_,i)=>({
        ...field(key+'-'+i,'select-one','-'),
        options:Array.from({length:count+1},(_,j)=>({value:j?String(j-1):'-'}))
    }));
}
function attach(source,boxes,parts) {
    const buttons=new Map(),events=new Map(),requests=[];
    const container=()=>({dataset:{},style:{},isConnected:true,contains:()=>true,replaceChildren(){},
        classList:{add(){},remove(){}},setAttribute(key,value){this[key]=value;}});
    const rendered={...container(),contains:field=>boxes.includes(field),querySelectorAll:()=>boxes,
        addEventListener:(name,fn)=>events.set(name,fn)};
    const elements={};
    const node=(tag,text)=>elements[tag]={...container(),textContent:text};
    const button=(text,parent,fn)=>{
        const box={...container(),click:fn};
        buttons.set(text,box);
        return box;
    };
    const api=async(action,payload)=>{
        assert.equal(action,'trialItem');
        assert.equal(payload.item,source);
        requests.push(payload.responses);
        return {parts};
    };
    trialControls({source,card:container(),rendered,api,node,button});
    return {buttons,requests,elements,change:target=>events.get('change')({target,stopPropagation(){}})};
}

test('Each pair sends its own displayed select name, with one trial score and reset',async()=>{
    const boxes=selects('qn0');
    const {buttons,requests,elements,change}=attach(matching,boxes,[{credit:0.667,points:3}]);
    assert.ok(buttons.has('Check trial score'));
    for (const [i,box] of boxes.entries()) {
        assert.equal(box.dataset.trialField,'qn0-'+i);
        assert.ok(!box.name && box.form.endsWith('-detached'));
        assert.ok(box.id && box.id===box.nextElementSibling.htmlFor);
    }
    const other=selects('qn0');
    attach(matching,other);
    assert.equal(new Set([...boxes,...other].map(box=>box.id)).size,6);
    boxes[1].value=boxes[2].value='0';
    change(boxes[1]);
    await buttons.get('Check trial score').click();
    assert.deepEqual(requests,[{'qn0-0':'-','qn0-1':'0','qn0-2':'0'}]);
    assert.match(elements.p.textContent,/66\.7%/);
    assert.equal(elements.details.hidden,true);
    boxes[0].value='2';
    change(boxes[0]);
    assert.match(elements.p.textContent,/Response changed/);
    buttons.get('Reset response').click();
    assert.deepEqual(boxes.map(box=>box.value),['-','-','-']);
    assert.equal(boxes[0].focused,true);
});

test('Multipart checkboxes, matching pairs, radios and manual responses keep independent groups',async()=>{
    const radio=[field('qn1000','radio','0'),field('qn1000','radio','1')];
    const pairs=selects('qn1001');
    const checks=[0,1,2].map(i=>field('qn1002['+i+']','checkbox',String(i)));
    const written=field('qn1003','textarea','');
    const draft={type:'multipart',points:7,parts:[{type:'choices'},matching,{type:'multans'},{type:'essay'}]};
    const {buttons,requests,elements}=attach(draft,[...radio,...pairs,...checks,written],
        [{points:1,credit:1},{points:3,credit:0.67},{points:1,credit:1},{points:2,credit:null}]);
    radio[0].checked=checks[0].checked=checks[2].checked=true;
    pairs[0].value='1';
    pairs[2].value='0';
    await buttons.get('Check trial score').click();
    assert.deepEqual(requests,[{qn1000:'0','qn1001-0':'1','qn1001-1':'-','qn1001-2':'0',
        qn1002:['0','2'],qn1003:''}]);
    assert.match(elements.p.textContent,/4\.01 of 5 points/);
    assert.match(elements.p.textContent,/teacher reviews 2 points/i);
    assert.equal(elements.details.hidden,false);
    assert.equal([...buttons.keys()].filter(n=>n.startsWith('Part ')).length,4);
    buttons.get('Part 2').click();
    assert.equal(pairs[1].focused,true);
});

test('Switching groups preserves the right selects. A removed or disabled row invalidates the response',async()=>{
    const first=selects('qn1000'),last=selects('qn1001',2);
    const boxes=[...first,...last];
    const source={type:'multipart',points:5,parts:[matching,{type:'matching',points:2}]};
    const {buttons,requests,elements,change}=attach(source,boxes,[{credit:0.33,points:3},{credit:0.5,points:2}]);
    const check=buttons.get('Check trial score');
    for (const [box,value] of [[first[2],'0'],[last[0],'1'],[first[0],'2'],[last[0],'-'],[last[1],'0']]) {
        box.value=value;
        change(box);
    }
    await check.click();
    assert.deepEqual(requests,[{'qn1000-0':'2','qn1000-1':'-','qn1000-2':'0','qn1001-0':'-','qn1001-1':'0'}]);
    assert.equal(elements.details.hidden,false);
    first[2].disabled=true;
    await check.click();
    assert.equal(requests.length,1);
    assert.equal(elements.details.hidden,true);
    assert.match(elements.p.textContent,/Refresh/);
    first[2].disabled=false;
    const pending=check.click();
    boxes.pop();
    await pending;
    assert.equal(requests.length,2);
    assert.match(elements.p.textContent,/Refresh/);
    await check.click();
    assert.equal(requests.length,2);
    assert.equal(elements.details.hidden,true);
});

test('Figure trials show the question rounding without rounding each score to tenths',async()=>{
    async function score(credit,points,type='plantcell') {
        const box=field('qn0','text','2');
        const {buttons,elements,change}=attach({type,points},[box],[{credit,points}]);
        await buttons.get('Check trial score').click();
        const result=elements.p.textContent;
        box.value='3';
        change(box);
        assert.doesNotMatch(elements.p.textContent,/rounds/);
        return result;
    }
    assert.match(await score(1/3,5),/Question credit rounds to 1\.67 points before penalties.*total rounds to tenths/);
    assert.match(await score(83/1001,9998),/rounds to 829 points before penalties/);
    assert.match(await score(1/8,1),/rounds to 0\.13 points/);
    assert.match(await score(.37,5),/1\.85 of 5 points.*total rounds to tenths/);
    assert.match(await score(1/1001,1),/partial answer rounds to 0 points/);
    assert.match(await score(1000/1001,1),/partial answer rounds to 1 point before penalties/);
    for (const fraction of [0,0.5,1]) assert.doesNotMatch(await score(fraction,5),/rounds/);
    assert.doesNotMatch(await score(1/3,5,'number'),/rounds/);
});

function symbolicBox(name,multipart) {
    const box=field(name,'text','');
    const preview={
        matches:selector=>selector==='button.btn[type="button"]',
        querySelector:selector=>selector==='span.sr-only'?{}:null,
        remove(){this.removed=true;}
    };
    box.nextElementSibling=multipart?
        {matches:selector=>selector==='span.afterquestion',nextElementSibling:preview}:preview;
    return {box,preview};
}

test('Symbolic trial fields preserve text and remove only their inactive print-preview buttons',async()=>{
    for (const [type,answer] of [['numfunc','2*x + x²'],['chemeqn','O₂ + 2H₂ → 2H₂O']]) {
        const {box,preview}=symbolicBox('qn0',false);
        const {buttons,requests}=attach({type,points:2},[box],[{credit:1,points:2}]);
        assert.equal(preview.removed,true);
        box.value=answer;
        await buttons.get('Check trial score').click();
        assert.deepEqual(requests,[{qn0:answer}]);
        buttons.get('Reset response').click();
        assert.equal(box.value,'');
    }
    const other=symbolicBox('qn0',false);
    other.preview.querySelector=()=>null;
    attach({type:'numfunc',points:2},[other.box]);
    assert.ok(!other.preview.removed);
});

test('Expression, matching and reaction fields share one consistent weighted trial',async()=>{
    const first=symbolicBox('qn1000',true),last=symbolicBox('qn1002',true),pairs=selects('qn1001');
    const item={type:'multipart',points:9,parts:[{type:'numfunc'},matching,{type:'chemeqn'}]};
    const {buttons,requests,elements}=attach(item,[first.box,...pairs,last.box],
        [{points:2,credit:1},{points:3,credit:1},{points:4,credit:0}]);
    assert.ok(first.preview.removed && last.preview.removed);
    first.box.value='x(x + 2)';
    last.box.value='2H2 + O2 ->';
    pairs.forEach((box,i)=>{box.value=String(i);});
    await buttons.get('Check trial score').click();
    assert.deepEqual(requests,[{qn1000:'x(x + 2)','qn1001-0':'0','qn1001-1':'1','qn1001-2':'2',qn1002:'2H2 + O2 ->'}]);
    assert.match(elements.p.textContent,/5 of 9 points/);
    first.box.value='²'.repeat(2001);
    await buttons.get('Check trial score').click();
    assert.match(elements.p.textContent,/4,000 bytes/);
    assert.equal(requests.length,1);
});

test('Incomplete, duplicate or foreign preview fields never activate a partial question',()=>{
    for (const alter of [
        boxes=>boxes.pop(),
        boxes=>boxes[0].name='qn0',
        boxes=>boxes[1].name='qn0-0',
        boxes=>boxes[1].name='qn0-01',
        boxes=>boxes[1].name='qn1-1',
        boxes=>boxes[1].disabled=true,
        boxes=>boxes[1].options[1].value='3',
        boxes=>boxes[1].type='text'
    ]) {
        const boxes=selects('qn0');
        alter(boxes);
        assert.equal(attach(matching,boxes).buttons.size,0);
        assert.ok(boxes.every(box=>!box.dataset.trialField));
    }
    for (const name of ['qn0[]','qn0','qn0[0]','qn0-1','qn0[2]']) {
        const boxes=[field('qn0[0]','checkbox','0'),field(name,'checkbox','1'),field('qn0[2]','checkbox','2')];
        assert.equal(attach({type:'multans'},boxes).buttons.size,0);
    }
});

test('Best-of keeps all numeric fields and accepts exactly one automatic score',async()=>{
    const source={type:'multipart',points:7,bestOf:3,parts:[1,2,1,2,1].map(points=>({type:'number',points}))};
    const fields=()=>source.parts.map((_,i)=>field('qn'+(1000+i),'text',''));
    const boxes=fields();
    const {buttons,requests,elements}=attach(source,boxes,[{points:7,credit:0.667}]);
    assert.match(elements.small.textContent,/3 of 5.*one score/);
    boxes[1].value='0';
    boxes[4].value='2.5';
    const check=buttons.get('Check trial score');
    await check.click();
    assert.deepEqual(requests,[{qn1000:'',qn1001:'0',qn1002:'',qn1003:'',qn1004:'2.5'}]);
    assert.match(elements.p.textContent,/4\.669 of 7 points \(66\.7%\)/);
    assert.equal(elements.details.hidden,true);
    boxes[0].disabled=true;
    await check.click();
    assert.equal(requests.length,1);
    assert.match(elements.p.textContent,/Refresh/);
    for (const parts of [source.parts.map(p=>({points:p.points,credit:1})),[{points:7,credit:null}],[{points:1,credit:1}]]) {
        const attempt=attach(source,fields(),parts);
        await attempt.buttons.get('Check trial score').click();
        assert.match(attempt.elements.p.textContent,/Could not match/);
        assert.equal(attempt.elements.details.hidden,true);
    }
    for (const bestOf of [0,5,1.5,'3',true,null]) assert.equal(attach({...source,bestOf},fields()).buttons.size,0);
    for (const bad of [{type:'string'},{units:'m'},{sigfigs:'2'},{variants:'1,2'}]) {
        const parts=source.parts.map((p,i)=>i===4?{...p,...bad}:p);
        assert.equal(attach({...source,parts},fields()).buttons.size,0);
    }
    assert.equal(attach(source,fields().slice(1)).buttons.size,0);
});
