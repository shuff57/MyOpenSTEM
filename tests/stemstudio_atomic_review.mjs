import assert from 'node:assert/strict';
import test from 'node:test';
import {atomicReview} from '../javascript/stemstudio-atomic-review.js';
import {fitsDraft} from '../javascript/stemstudio-draft-size.js';

const table={type:'table',worksheetImport:true,points:4,prompt:'Use the printed mass numbers.',
    table:{sourceRows:{first:18,last:19,examples:1},rows:[
        ['Element','Mass number','Neutrons','Protons'],
        ['Carbon','12','6','6'],
        ['Hydrogen','1',{answer:'1',weight:2},{answer:'',weight:3,options:[],accept:[]}],
        ['Lithium','7',{answer:'4',grading:'text'},'3']
    ]}};
const result={issue:'',checked:2,changes:[
    {row:2,col:2,element:'Hydrogen',before:'1',answer:'0',basis:'Subtract the proton count.'},
    {row:2,col:3,element:'Hydrogen',before:'',answer:'1',basis:'Use the atomic number.'}
]};

// Keep the request and click independent so a save or another edit can
// intervene while the teacher is comparing the proposed corrections.
function setup(item=structuredClone(table)) {
    const state={draft:{questions:[item]},draftRev:2};
    const card=new EventTarget(),calls=[],applied=[],buttons=[],nodes=[];
    function node(tag,textContent) {
        const el={tag,textContent,isConnected:true,setAttribute(){},replaceChildren(){},
            addEventListener(name,fn){this[name]=fn;}};
        nodes.push(el);
        return el;
    }
    const api=(action,data)=>new Promise((resolve,reject)=>calls.push({action,data,resolve,reject}));
    const button=(label,parent,click)=>buttons.push({label,click});
    atomicReview({state,item,card,node,button,api,apply:rows=>applied.push(rows)});
    const panel=nodes.find(n=>n.tag==='details');
    const open=()=>{panel.open=true;return panel.toggle();};
    const check=async reply=>{
        const pending=open();
        calls.at(-1).resolve(reply);
        await pending;
    };
    return {item,state,card,calls,buttons,applied,panel,open,check,status:nodes.find(n=>n.tag==='p'),
        text:tag=>nodes.filter(n=>n.tag===tag).map(n=>n.textContent)};
}

test('Only imported chemistry tables offer a private on-demand check',()=>{
    for (const headers of [['Neutron'],['Protons'],['Atomic Number'],['Atomic mass (amu)'],['atomic #'],
        ['Isotope notation'],['Symbol','Mass'],['p+','n⁰','e-'],['Element','A','Z']]) {
        const x=setup({...table,table:{rows:[headers]}});
        assert.deepEqual(x.text('summary'),['Review atomic values']);
        assert.equal(x.calls.length,0);
    }
    for (const edit of [{worksheetImport:false},{type:'essay'},{table:null},{table:{rows:[['Mass','Volume']]}},
        {table:{rows:[['Price','Units']]}},{table:{rows:[['Neutrons',null]]}}]) {
        assert.equal(setup({...table,...edit}).panel,undefined);
    }
});

test('Mapped local rows and reasons precede one explicit answer-only edit',async()=>{
    const x=setup();
    await x.check(result);
    assert.equal(x.calls[0].action,'atomicOptions');
    assert.deepEqual(x.calls[0].data,{item:table});
    assert.deepEqual(x.text('li'),[
        'Worksheet row 18 · Table row 2 · Neutrons · Hydrogen · 1 → 0. Subtract the proton count.',
        'Worksheet row 18 · Table row 2 · Protons · Hydrogen · blank → 1. Use the atomic number.'
    ]);
    assert.equal(x.applied.length,0);
    const [use]=x.buttons;
    assert.equal(use.label,'Use checked values');
    x.state.busy=true;
    use.click();
    assert.equal(x.applied.length,0);
    x.state.busy=false;
    use.click();
    use.click();
    const rows=structuredClone(table.table.rows);
    rows[2][2].answer='0';
    rows[2][3].answer='1';
    assert.deepEqual(x.applied,[rows]);
    assert.deepEqual(x.item,table);
});

test('Use the local row without a source range and keep a matching text value visible',async()=>{
    const x=setup();
    delete x.item.table.sourceRows;
    x.item.table.rows[0][2]='N (neutrons)';
    x.item.table.rows[2][2].answer='unknown';
    await x.check({...result,changes:[{...result.changes[0],before:'unknown'}]});
    assert.deepEqual(x.text('li'),['Table row 2 · N (neutrons) · Hydrogen · unknown → 0. Subtract the proton count.']);
    x.buttons[0].click();
    assert.deepEqual(x.applied[0][2][2],{answer:'0',weight:2});
});

test('A warning, no suggestions, or a failed request leaves a review message only',async()=>{
    for (const reply of [{...result,issue:'Check the printed values.'},{issue:'',checked:0,changes:[]},
        {issue:'',checked:2,changes:[]}]) {
        const x=setup();
        await x.check(reply);
        if (reply.issue) assert.equal(x.status.textContent,reply.issue);
        else assert.match(x.status.textContent,/No changes suggested/);
        assert.equal(x.buttons.length,0);
    }
    const x=setup(), pending=x.open();
    x.calls[0].reject(Error('Internal details'));
    await pending;
    assert.match(x.status.textContent,/Could not check/);
    assert.equal(x.buttons.length,0);
});

test('Reject a whole batch with a duplicate, malformed or stale target',async()=>{
    for (const edit of [
        {row:0},{row:1},{row:4},{row:'2'},{col:0},{col:4},{col:1.5},{col:2,before:'1'},
        {before:'0'},{before:null},{element:''},{basis:null},
        ...[0,'','-1','1000','01','1.5','1e0',' 2','2\n'].map(answer=>({answer}))
    ]) {
        const reply=structuredClone(result);
        Object.assign(reply.changes[1],edit);
        const x=setup();
        await x.check(reply);
        assert.equal(x.buttons.length,0,JSON.stringify(edit));
        assert.deepEqual(x.item,table);
    }
    for (const reply of [null,{}, {...result,issue:false},{...result,issue:' '},{...result,checked:1},{...result,checked:2.1},
        {...result,changes:[null]}, {...result,changes:{}}]) {
        const x=setup();
        await x.check(reply);
        assert.equal(x.buttons.length,0);
    }
    const x=setup();
    x.item.table.rows[0][3]='Symbol';
    await x.check(result);
    assert.equal(x.buttons.length,0,'A matching blank in a symbol column cannot receive a numeric correction');
});

test('Unsupported grading metadata and invalid weights never change',async()=>{
    for (const edit of [{grading:'written'},{grading:'text'},{label:'prefix'},{roundedSuggestion:'1'},
        {accept:['2']},{options:['1','2']},{accept:null},{options:''},{weight:0},{weight:1.5},{weight:100}]) {
        const x=setup();
        Object.assign(x.item.table.rows[2][3],edit);
        await x.check(result);
        assert.equal(x.buttons.length,0,JSON.stringify(edit));
    }
});

test('Late replies and stale actions cannot replace edits or another draft',async()=>{
    for (const invalidate of [
        x=>x.item.table.rows[2][3].answer='8',x=>x.item.prompt='New directions',
        x=>x.state.draft={...x.state.draft},x=>x.state.draft.questions=[structuredClone(x.item)],
        x=>x.state.draft.published=[42],x=>x.state.draft=null,x=>x.panel.isConnected=false,x=>x.panel.open=false,
        ...['input','change','studio-edit'].map(event=>x=>x.card.dispatchEvent(new Event(event)))
    ]) {
        const x=setup(), pending=x.open();
        invalidate(x);
        x.calls[0].resolve(result);
        await pending;
        assert.equal(x.buttons.length,0);
        const y=setup();
        await y.check(result);
        invalidate(y);
        y.buttons[0].click();
        assert.equal(y.applied.length,0);
    }
    const x=setup(), first=x.open(), second=x.open();
    x.calls[1].resolve(result);
    x.calls[0].resolve(result);
    await Promise.all([first,second]);
    assert.equal(x.buttons.length,1);
});

test('Adding even a single digit cannot exceed the save limit',async()=>{
    const x=setup();
    const {draft,draftRev:revision}=x.state;
    draft.padding='';
    draft.padding='a'.repeat(2500000-JSON.stringify({draft,revision}).length);
    assert.ok(fitsDraft(draft,revision));
    await x.check(result);
    x.buttons[0].click();
    assert.equal(x.applied.length,0);
    assert.match(x.status.textContent,/too large/);
});
