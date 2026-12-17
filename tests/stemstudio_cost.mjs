import assert from 'node:assert/strict';
import {costLabels, importCounter} from '../javascript/stemstudio-cost.js';

const done = {latest:68139500, total:1597894800, calls:6, pages:1, running:false, partial:false};
const live = {...done, running:true};
assert.equal(costLabels(done).total, '$1.597895');
assert.match(costLabels(done).detail, /Latest import · \$0.06814 · 1 page · 6 priced calls/);
assert.match(costLabels(done,true).detail, /\$0.00 added/);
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
const progress={stage:'verification',questions:8,keys:7,seconds:20};
const observed=[];
const progressCounter=importCounter(async()=>({usage:null,progress:null}),
    (...args)=>observed.push(args),fn=>{callback=fn;},()=>{callback=null;});
progressCounter.update(null,false,progress);
assert.deepEqual(observed[0],[null,false,progress]);
await callback();
assert.deepEqual(observed[1],[null,false,null]);
