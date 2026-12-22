// node tests/stemstudio_science_starters.mjs
// Reconstruct the answers from the student givens and the editable drawing.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {prepareFigureCatalog} from '../javascript/stemstudio-figure-controls.js';
import {templates} from '../javascript/stemstudio-templates.js';

const {figures}=JSON.parse(readFileSync(new URL('../img/studio/catalog.json',import.meta.url)));
prepareFigureCatalog(figures);
const starters=templates();
function read(title,id) {
    const q=starters.find(t=>t.title===title).question;
    assert.equal(q.diagram.id,id);
    const settings=Object.fromEntries(Object.entries(figures[id][3]).map(([k,v])=>[k,v[3]]));
    return [q,{...settings,...q.diagram.params}];
}

const [acid,curve]=read('Read a titration curve','titration-curve');
assert.equal(curve.source,'Concentrations');
assert.match(acid.prompt,/one-to-one mole ratio/);
const concentration=Number(acid.prompt.match(/([\d.]+) mol\/L/)[1]);
assert.equal(concentration,curve.titrant,'The stated base concentration must match the plotted titration');
const mmol=curve.volume*curve.molarity; // mL × mol/L = mmol
assert.match(acid.parts[0].prompt,/equivalence in mL/);
assert.match(acid.parts[1].prompt,/acid in millimoles/);
assert.equal(Number(acid.parts[0].number),Math.round(mmol/concentration));
assert.equal(Number(acid.parts[1].number),mmol);

const [hike,map]=read('Elevation from contours','topo-contours');
assert.equal(map.unit,'m');
assert.equal(map.labels,true);
assert.match(hike.diagram.alt,new RegExp('contour interval (?:is )?'+map.interval+' m','i'));
assert.match(hike.prompt,/constant slope/);
const [header,...rows]=hike.table.rows;
assert.deepEqual(header,['Start (m)','Direction','Trail length (m)','Walked (m)','Elevation (m)']);
assert.deepEqual(new Set(rows.map(row=>row[1])),new Set(['Uphill','Downhill']));
const samples=map.grid.trim().split(/\s+/).map(Number);
for (const [start,direction,length,walked,key] of rows) {
    const rise=direction==='Uphill'?map.interval:-map.interval;
    const end=Number(start)+rise;
    assert.equal(Number(start)%map.interval,0);
    assert.ok(Math.min(...samples)<=end && end<=Math.max(...samples));
    const fraction=Number(walked)/Number(length);
    assert.ok(fraction>0 && fraction<1,'The hiker must be between adjacent contours');
    assert.equal(Number(key.answer),Number(start)+rise*fraction);
}

// The printed rows show the longest chain. The rabbit also feeds the fox
// directly, so the two paths transfer energy a different number of times.
const [web,food]=read('Follow energy through a food web','food-web');
const [energy,other]=read('Two energy paths to the fox','food-web');
assert.equal(food.links,other.links);
const links=food.links.split('\n').map(link=>link.split(' -> '));
const prey=links.filter(([,to])=>to==='Fox').map(([from])=>from);
assert.deepEqual(new Set(prey),new Set([web.correct,web.correct2]));
for (const q of [web,energy]) assert.match(q.prompt,/trophic level depends on the path/i);
assert.match(energy.prompt,/5,000 kJ.*10%.*arrow/);
for (const path of [['Grass','Rabbit','Fox'],['Grass','Grasshopper','Frog','Fox']]) {
    let remaining=5000;
    for (let i=1;i<path.length;i++) {
        assert.ok(links.some(([from,to])=>from===path[i-1] && to===path[i]));
        remaining/=10;
    }
    const part=energy.parts.find(p=>p.prompt.includes(path[1].toLowerCase()));
    assert.equal(Number(part.number),remaining);
}

const moon=starters.find(t=>t.title==='Phases of the Moon').question;
assert.match(moon.prompt,/quarter phases.*increasing or decreasing/i);
const phases=Object.fromEntries([1,2,3,4].map(i=>[moon['item'+i],moon['match'+i]]));
assert.deepEqual(phases,{'New Moon':'Almost none','First quarter':'Half and increasing',
    'Full Moon':'Almost all','Third quarter':'Half and decreasing'});

const [sleep,study]=read('Random assignment in a sleep study','experiment-flow');
assert.match(study.question,/more sleep/i);
assert.equal(study.groups,'8 hours of sleep\nTheir usual sleep');
assert.match(sleep.prompt,/all .*usually sleep fewer than eight hours/i);
assert.match(sleep.prompt,/two thirds.*random/i);
const n=Number.parseInt(study.sample,10);
assert.ok(sleep.prompt.includes(study.sample));
assert.deepEqual(sleep.parts.slice(0,2).map(p=>Number(p.number)),[2*n/3,n/3]);
// Students should have to compare observations, not read the conclusion.
const ramp=starters.find(t=>t.title==='Check a claim with data').question;
assert.match(ramp.prompt,/same cart.*two ramp heights.*level floor/);
assert.doesNotMatch(ramp.prompt,/farther|further|longer|shorter/);
const trials=[...ramp.prompt.matchAll(/From (\d+) cm, it rolled (\d+), (\d+) and (\d+) cm/g)]
    .map(match=>match.slice(1).map(Number));
assert.equal(trials.length,2);
const [[low,...a],[high,...b]]=trials;
assert.ok(low<high && Math.max(...a)<Math.min(...b));
assert.match(ramp.correct,/In these trials .*farther from the higher ramp/);
console.log('Science starters agree with the diagrams, unit conversions and stated assumptions.');
