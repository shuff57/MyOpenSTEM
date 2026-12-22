import assert from 'node:assert/strict';
import {costLabels, importCounter} from '../javascript/stemstudio-cost.js';

const done = {latest:68139500, total:1597894800, calls:6, pages:1, running:false, partial:false};
const live = {...done, running:true};
assert.equal(costLabels(done).total, '$1.597895');
assert.match(costLabels(done).detail, /Latest import · \$0.06814 · 1 page · 6 priced calls/);
assert.match(costLabels(done,true).detail, /Reused latest import · \$0.00 added/);
assert.doesNotMatch(costLabels(done,true).detail, /verified/i);
assert.match(costLabels({...live,latest:null}).detail, /Waiting/);
assert.match(costLabels({...done,partial:true}).detail, /Partial usage/);
assert.equal(costLabels({...done,total:100}).total,'<$0.000001');
let callback, finish;
const events = [];
const counter = importCounter(() => new Promise(resolve => { finish = resolve; }),
    (usage,reused) => events.push([usage,reused]), cb => {callback = cb;}, () => {callback = null;});
counter.begin();
const old = callback();
counter.update(done,true);
finish({usage:live});
await old;
assert.deepEqual(events,[[done,true]]);
assert.equal(callback,null);
counter.update(live);
const poll = callback();
finish({usage:done});
await poll;
assert.equal(events.at(-1)[0],done);
assert.equal(events.length,3);
console.log('Counter formatting, recovery and stale response checks passed');
const progress={stage:'verification',questions:8,keys:7,fields:23,keyed:20,seconds:20};
const observed=[];
const progressCounter=importCounter(async()=>({usage:null,progress:null}),
    (...args)=>observed.push(args),fn=>{callback=fn;},()=>{callback=null;});
progressCounter.update(null,false,progress);
assert.deepEqual(observed[0],[null,false,progress]);
await callback();
assert.deepEqual(observed[1],[null,false,null]);

// A reloaded tab has no pending POST to clear a stalled progress display.
function polling(responses) {
    const history=[], timers=new Map(), page=Object.assign(new EventTarget(), {hidden:false,defaultView:new EventTarget()});
    let id=0;
    const meter=importCounter(async()=>{
        const next=responses.shift();
        if (next instanceof Error) throw next;
        return next;
    },(...args)=>history.push(args),(fn,delay)=>{ timers.set(++id,{fn,delay}); return id; },key=>timers.delete(key),page);
    function tick(ms=4000) {
        assert.equal(timers.size,1);
        const [key,{fn,delay}]=timers.entries().next().value;
        assert.equal(delay,ms);
        timers.delete(key);
        return fn();
    }
    return {meter,page,tick,history,timers};
}
for (const args of [[live],[null,false,progress]]) {
    const {meter,tick,history,timers}=polling([new Error('Timeout'),{usage:live},new Error('Network'),{usage:done}]);
    meter.update(...args);
    await tick();
    await tick(8000);
    await tick();
    await tick(8000);
    assert.equal(history.at(-1)[0],done);
    assert.equal(timers.size,0);
}
for (const status of [403,429,502]) {
    const {meter,tick,history,timers}=polling(Array(3).fill(Object.assign(new Error('Read failed'),{status})));
    meter.update(live);
    await tick();
    if (status===502) { await tick(8000); await tick(16000); }
    assert.deepEqual(history.at(-1),[null,false,null,true]);
    assert.equal(timers.size,0);
}
{
    let reject;
    const pending=new Promise((resolve,fail)=>{ reject=fail; });
    const {meter,tick,history,timers,page}=polling([pending,{usage:live}]);
    meter.update(live);
    const old=tick();
    meter.update(done,true);
    reject(new Error('Late failure'));
    await old;
    assert.deepEqual(history.at(-1),[done,true,null]);
    assert.equal(timers.size,0);
    meter.update(live);
    page.hidden=true;
    page.dispatchEvent(new Event('visibilitychange'));
    assert.equal(timers.size,0);
    page.hidden=false;
    page.dispatchEvent(new Event('visibilitychange'));
    await tick();
    page.defaultView.dispatchEvent(Object.assign(new Event('pagehide'),{persisted:true}));
    assert.equal(timers.size,0);
    page.defaultView.dispatchEvent(new Event('pageshow'));
    assert.equal(timers.size,1);
    page.defaultView.dispatchEvent(Object.assign(new Event('pagehide'),{persisted:false}));
    meter.begin();
    page.defaultView.dispatchEvent(new Event('pageshow'));
    assert.equal(timers.size,0);
}
console.log('Transient progress recovery, bounded polling and page lifecycle passed');
