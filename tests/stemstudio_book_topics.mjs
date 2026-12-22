// node tests/stemstudio_book_topics.mjs [--json]
// Recompute the keys from the observations on each CHEM 11 book figure.
// --json passes these five native questions to the offline browser fixtures.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {bookTopics} from '../javascript/stemstudio-book-topics.js';
import {templates} from '../javascript/stemstudio-templates.js';
import {describeTemplate,templateQuery} from '../javascript/stemstudio-template-discovery.js';
import {matchesFigure} from '../javascript/stemstudio-figure-preview.js';

const topics=bookTopics().slice(0,5);
const all=templates();
const catalog=all.map(describeTemplate);
const search=query=>{
    const words=templateQuery(query);
    return catalog.map(e=>[e.title,matchesFigure(e,null,words)]).filter(([,rank])=>rank>0)
        .sort((a,b)=>b[1]-a[1]).map(([title])=>title);
};
const titles=topics.map(e=>e.title);
assert.equal(new Set(titles).size,5);
assert.deepEqual(all.filter(e=>titles.includes(e.title)),topics);
assert.deepEqual(search('bookSHelf'),bookTopics().map(e=>e.title));
assert.deepEqual(search('CHEM 11').slice(0,5),titles);

function activity(slug,query) {
    const id='book-chem-11-'+slug;
    const entry=topics.find(e=>e.question.diagram.id===id);
    assert.ok(entry,slug);
    assert.equal(entry.subject,'Chemistry');
    assert.equal(search('CHEM 11 '+query)[0],entry.title);
    const q=entry.question;
    assert.equal(q.title,entry.title);
    assert.deepEqual(Object.keys(q.diagram).sort(),['alt','id']);
    assert.ok(q.diagram.alt.length<=500 && q.diagram.alt.trim());
    const png=readFileSync(new URL('../img/studio/'+id+'.png',import.meta.url));
    assert.equal(png.readUInt32BE(),0x89504e47);
    assert.ok(png.readUInt32BE(16)>=320 && png.readUInt32BE(20)>0,id);
    const parts=q.parts || q.table.rows.flat().filter(c=>typeof c==='object');
    assert.equal(q.points,parts.reduce((sum,p)=>sum+(p.points??1),0));
    return q;
}

function calculated(q,expected,reason) {
    const numbers=q.parts.filter(p=>p.type==='number');
    assert.deepEqual(numbers.map(p=>Number(p.number)),expected,q.title);
    assert.ok(numbers.every(p=>q.prompt.includes('three significant figures')
        ? p.sigfigs==='3' && !Object.hasOwn(p,'tolerance') : p.tolerance==='0'));
    const choices=q.parts.filter(p=>p.type==='choices');
    if (!reason) return assert.equal(choices.length,0);
    assert.equal(choices.length,1);
    const {correct,wrong1,wrong2,wrong3}=choices[0];
    assert.equal(new Set([correct,wrong1,wrong2,wrong3]).size,4);
    assert.match(correct,reason);
}

const tenth=value=>Number(value.toFixed(1));
const rock=activity('density-by-displacement','density');
assert.match(rock.diagram.alt,/10\.0 mL before.*14\.5 mL.*fully submerged/);
assert.match(rock.prompt,/12\.60 g.*0\.5 mL air bubble.*nearest 0\.1 g\/mL/);
const displacement=14.5-10.0;
calculated(rock,[tenth(12.60/displacement),tenth(12.60/(displacement+0.5))],/displaces extra water.*without changing/);

const hydrate=activity('definition-measurement','hydrate');
assert.match(hydrate.diagram.alt,/24\.82 g/);
assert.match(hydrate.prompt,/dry salt alone.*16\.90 g/);
// Subtract in hundredths of a gram before taking the percentage.
const wet=2482, dry=1690;
calculated(hydrate,[(wet-dry)/100,tenth(100*(wet-dry)/wet)],/Too low.*loss would be smaller/);
assert.deepEqual(hydrate.parts.map(p=>p.points),[1,2,1]);

const solution=activity('meniscus-at-eye-level','dilution');
assert.match(solution.diagram.alt,/bottom.*three tenths.*24 mL.*25 mL/);
assert.match(solution.prompt,/0\.400 mol\/L.*nearest 0\.1 mL.*100\.0 mL/);
assert.match(solution.parts[0].prompt,/in mmol$/);
assert.match(solution.parts[1].prompt,/in mol\/L$/);
const ml=24+0.3*(25-24);
const mmol=0.400*ml;
calculated(solution,[Number(mmol.toFixed(2)),Number((mmol/100).toFixed(4))],/lower.*fewer moles/);

const neon=activity('meteorite-neon-spectrum','neon');
assert.match(neon.diagram.alt,/20, 21 and 22.*91\.84%, 0\.47% and 7\.69%/);
assert.match(neon.prompt,/meteorite neon spectrum.*20,000.*10 protons.*m\/z 21 as m\/z 20/);
assert.doesNotMatch(neon.prompt,/markers/i,'A teacher can move the answers below the figure');
assert.match(neon.parts[0].prompt,/11 neutrons/);
const counts=[91.84,0.47,7.69].map(pct=>Math.round(20000*pct/100));
const total=counts.reduce((sum,count)=>sum+count,0);
assert.equal(total,20000);
const reported=[counts[0]+counts[1],0,counts[2]];
const mean=ions=>ions.reduce((sum,n,i)=>sum+(20+i)*n,0)/total;
assert.ok(mean(reported)<mean(counts));
assert.match(neon.parts[2].prompt,/reported mean minus actual mean.*four decimal places/);
calculated(neon,[counts[10+11-20],reported[0]*100/total,Number((mean(reported)-mean(counts)).toFixed(4))]);
// The unlabelled strip to the right of the tall peak lies between 51% and 94%
// of the image width. The nearest printed abundance starts at 70% height.
for (const [i,{pin}] of neon.parts.entries()) {
    assert.ok(pin.x-pin.width/2>51 && pin.x+pin.width/2<94);
    assert.ok(pin.y>10 && pin.y<60);
    if (i) assert.ok(pin.y-neon.parts[i-1].pin.y>=20);
}
assert.deepEqual(neon.parts.map(p=>p.points),[1,1,2]);

const cooling=activity('solubility-observations','solubility tables');
assert.match(cooling.diagram.alt,/100 g.*20 °C and 60 °C.*30 and 110.*36 and 37.*11 and 3/);
assert.match(cooling.prompt,/60 °C.*saturated.*50 g of water.*20 °C.*equilibrium/);
assert.equal(cooling.table.exact,true);
const bars=[['KNO₃',30,110],['NaCl',36,37],['Ce₂(SO₄)₃',11,3]];
assert.equal(cooling.table.rows.length,bars.length+1);
for (const [i,[salt,cold,hot]] of bars.entries()) {
    const [label,mass,state]=cooling.table.rows[i+1];
    assert.equal(label,salt);
    const initial=hot*50/100,capacity=cold*50/100;
    const dissolved=Math.min(initial,capacity);
    assert.equal(Number(mass.answer),initial-dissolved);
    assert.equal(state.answer,dissolved===capacity?'Saturated':'Unsaturated');
    assert.deepEqual(state.options,['Saturated','Unsaturated']);
}

// A teacher may change an answer, an image description or a dropdown
// in one selection without changing the starter or a second selection.
const copy=bookTopics();
rock.diagram.alt='Changed';
hydrate.parts[0].number='99';
cooling.table.rows[1][2].options.reverse();
assert.deepEqual(bookTopics(),copy);
if (process.argv.includes('--json')) console.log(JSON.stringify(copy.slice(0,5).map(e=>e.question)));
else console.log('Five CHEM 11 starters passed figure, search, answer, weighting and copy checks.');
