import assert from 'node:assert/strict';
import test from 'node:test';
import {hasCoefficientFields,balanceReview} from '../javascript/stemstudio-balance-review.js';

const equation={worksheetImport:true,type:'multipart',prompt:'Balance the equation: 4 H2 + ___ O2 -> ___ H2O',
    parts:[{coefficientFor:'O2',number:'1',points:.25},{coefficientFor:'H2O',number:'2',points:1.75}]};
const updated={equation:'4H2 + 2O2 -> 4H2O',directions:'Use whole numbers.',
    fields:[{formula:'O2',number:'2',change:true},{formula:'H2O',number:'4',change:true}]};

test('Only linked or legacy chemistry fields get a coefficient review',()=>{
    assert.equal(hasCoefficientFields(equation),true);
    assert.equal(hasCoefficientFields({...equation,worksheetImport:false}),false);
    const unlinked={...equation,parts:[{prompt:'Coefficient of O2'},{prompt:'Coefficient of H2O'}]};
    assert.equal(hasCoefficientFields(unlinked),true);
    assert.equal(hasCoefficientFields({...unlinked,prompt:'Balance 2x + 4 = 8',parts:[{prompt:'Coefficient of x'}]}),false);
    for (const prompt of [null,[],{},4]) assert.equal(hasCoefficientFields({...equation,parts:[{prompt}]}),false);
    for (const lead of ['Enter the smallest whole-number coefficients once each, including any 1s.',
        'Use whole-number coefficients consistent with the printed values, including any 1s.']) {
        assert.equal(hasCoefficientFields({...unlinked,prompt:'___ O2 ___ H2O',parts:[{prompt:lead+' Coefficient of O2'}]}),true);
    }
});

// Deliberately finish requests in reverse order. A teacher can edit a
// formula, close the disclosure or leave the draft while a check is running.
function setup() {
    const item=structuredClone(equation);
    const state={draft:{questions:[item]},draftRev:1};
    const calls=[],changes=[],buttons=[];
    const card=new EventTarget();
    let panel;
    function node(tag) {
        if (tag!=='details') return {setAttribute(){},replaceChildren(){}};
        panel={isConnected:true,addEventListener(event,callback){this[event]=callback;}};
        return panel;
    }
    const api=action=>new Promise(resolve=>{
        assert.equal(action,'balanceOptions');
        calls.push(resolve);
    });
    balanceReview({item,state,card,node,button:(name,parent,click)=>buttons.push(click),api,apply:parts=>changes.push(parts)});
    panel.open=true;
    return {item,state,card,calls,changes,buttons,panel};
}

test('A late reply cannot offer stale values',async()=>{
    for (const invalidate of [
        x=>{x.item.prompt='Different';},x=>{x.panel.open=false;},x=>{x.panel.isConnected=false;},
        x=>{x.state.draft=null;},x=>{x.state.draft.published=true;},x=>{x.state.draft.questions=[structuredClone(x.item)];},
        x=>x.card.dispatchEvent(new Event('input')),x=>x.card.dispatchEvent(new Event('studio-edit'))
    ]) {
        const x=setup();
        const check=x.panel.toggle();
        invalidate(x);
        x.calls[0](updated);
        await check;
        assert.equal(x.buttons.length,0);
        assert.equal(x.changes.length,0);
    }
});

test('Only the newest review can apply and clicking rechecks the current draft',async()=>{
    const x=setup();
    const a=x.panel.toggle(),b=x.panel.toggle();
    x.calls[1](updated);
    x.calls[0](updated);
    await Promise.all([a,b]);
    assert.equal(x.buttons.length,1);
    x.state.busy=true;
    x.buttons[0]();
    assert.equal(x.changes.length,0);
    x.state.busy=false;
    x.buttons[0]();
    assert.deepEqual(x.changes,[equation.parts.map((part,i)=>({...part,number:updated.fields[i].number}))]);
    x.item.parts.reverse();
    x.buttons[0]();
    assert.equal(x.changes.length,1);
});

test('An unmatched field or an unresolved equation has no Apply action',async()=>{
    for (const reply of [{issue:'No unique balance.'},{...updated,fields:[...updated.fields].reverse()},
        {...updated,fields:updated.fields.slice(1)}]) {
        const x=setup();
        const check=x.panel.toggle();
        x.calls[0](reply);
        await check;
        assert.equal(x.buttons.length,0);
    }
});
