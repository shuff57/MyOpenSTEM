// node tests/stemstudio_extension_topics.mjs
// --json emits just the new native questions for browser and package fixtures.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {extensionTopics} from '../javascript/stemstudio-extension-topics.js';
import {prepareFigureCatalog} from '../javascript/stemstudio-figure-controls.js';
import {describeTemplate,templateQuery} from '../javascript/stemstudio-template-discovery.js';
import {matchesFigure} from '../javascript/stemstudio-figure-preview.js';

const {figures}=JSON.parse(readFileSync(new URL('../img/studio/catalog.json',import.meta.url)));
prepareFigureCatalog(figures);
const entries=extensionTopics();
const questions=new Map(entries.map(({title,question})=>[title,question]));
assert.equal(questions.size,entries.length);
assert.equal(new Set(entries.map(e=>e.question.prompt)).size,entries.length);
for (const subject of ['Physics','Chemistry','Algebra 1 / IM1','Geometry / IM2','Statistics',
    'Biology','Financial math','Earth science']) {
    const group=entries.filter(e=>e.subject===subject);
    assert.ok(new Set(group.map(e=>e.topic)).size>=3,subject);
    assert.ok(group.some(e=>e.question.parts || e.question.graph),subject);
    assert.ok(group.some(e=>e.question.diagram || e.question.targetImage),subject);
}
for (const e of entries) {
    const q=e.question;
    assert.ok(matchesFigure(describeTemplate(e),null,templateQuery(e.title)),e.title);
    assert.ok(e.objective && e.unit && e.topic && ['Foundation','Practice','Challenge'].includes(e.level));
    assert.equal(q.title,e.title);
    const image=q.diagram || q.targetImage;
    if (image) {
        assert.ok(image.alt && figures[image.source || image.id],e.title);
        if (image.source) {
            assert.equal(image.id,'starter-'+image.source,e.title);
            for (const key of Object.keys(image.params)) assert.ok(key in figures[image.source][3],key);
        }
        assert.equal(readFileSync(new URL('../img/studio/'+image.id+'.png',import.meta.url)).readUInt32BE(),0x89504e47);
    }
    if (q.parts) {
        assert.equal(q.points,q.parts.reduce((sum,p)=>sum+p.points,0));
        const pins=q.parts.filter(p=>p.pin);
        if (pins.length && pins.length<q.parts.length) assert.equal(q.diagram.allowPartialPins,true);
    }
    if (q.graph) {
        assert.equal(q.points,q.graph.locks.flat().filter(v=>v===null).length);
        q.graph.locks.forEach((row,i)=>row.forEach((v,j)=>{
            if (v!==null) assert.equal(q.targets[i][j],v,e.title);
        }));
    }
    if (q.table) {
        const cells=q.table.rows.flat().filter(c=>typeof c==='object');
        assert.equal(q.points,cells.length);
        for (const c of cells) if (c.options) assert.ok(c.options.includes(c.answer));
    }
}
const covered=new Set();
function task(title,id) {
    const q=questions.get(title);
    assert.ok(q,title);
    covered.add(title);
    const source=q.diagram || q.targetImage;
    assert.equal(source?.id,id,title);
    const params=source?Object.fromEntries(Object.entries(figures[source.source || id][3]).map(([k,v])=>[k,v[3]])):{};
    return [q,{...params,...source?.params}];
}
const numbers=(q,...values)=>assert.deepEqual(q.parts.filter(p=>p.type==='number').map(p=>Number(p.number)),values,q.title);
const reason=(q,pattern)=>assert.match(q.parts.find(p=>p.type==='choices').correct,pattern,q.title);
const rows=q=>q.table.rows.slice(1).map(r=>r.map(c=>String(c.answer??c).replace('−','-')));
const coords=q=>q.targets.map(([x,y])=>[x,y]);
const round=(value,places=2)=>Number(value.toFixed(places));
const pairs=text=>text.split('\n').map(line=>line.split(',').map(Number));

// Recalculate from the plotted models and the information in the prompt.
const [lens,optics]=task('Where a lens forms an image','ray-diagram');
assert.deepEqual([optics.kind,optics.dist,optics.height,optics.f],['Converging lens',30,4,10]);
const v=optics.dist*optics.f/(optics.dist-optics.f);
numbers(lens,v,optics.height*v/optics.dist);
reason(lens,/rays meet at the image/);
const [ball]=task('A ball at the top of its flight');
assert.deepEqual(coords(ball),[0,1,2,3,4].map(t=>[20*t,20*t-10*t*t/2]));
const [field]=task('Moving a charge in an electric field');
for (const [r,charge,strength,direction] of rows(field)) {
    assert.equal(Number(strength),144/r**2);
    assert.equal(direction,Number(charge)>0?'Away':'Toward');
}

const [water,lewis]=task('Why water has a net dipole','lewis-vsepr');
assert.equal(lewis.molecule,'H2O');
const bonds=2,lonePairs=2;
numbers(water,2*(bonds+lonePairs),bonds+lonePairs);
reason(water,/bent shape/);
const [catalyst,profile]=task('A catalyst gives a lower energy path','reaction-energy-diagram');
const peak=Number(catalyst.prompt.match(/peak at (\d+) kJ\/mol/)[1]);
assert.ok(peak<profile.reactants+profile.ea);
numbers(catalyst,peak-profile.reactants,peak-profile.products);
reason(catalyst,/same equilibrium faster/);
const [crystals,curve]=task('Crystals left in a beaker','solubility-curves');
assert.deepEqual([curve.substance,curve.t1,curve.water],['KNO₃',40,100]);
const soluble=63.9/curve.water;
numbers(crystals,round(200*soluble),round(150-200*soluble));
assert.ok(250*soluble>150);
reason(crystals,/unsaturated/);

const [cooler]=task('How far from the target temperature?');
assert.deepEqual(coords(cooler),[0,2,4,7,10].map(x=>[x,Math.abs(x-4)]));
assert.equal(cooler.graph.connect,true);
const [line,formula]=task('When a square overtakes a line','table-of-values');
assert.equal(formula.rule,'y = 2x + 1');
for (const [input,f,g,greater] of rows(line)) {
    const x=Number(input);
    assert.deepEqual([Number(f),Number(g),greater],[2*x+1,x*x,2*x+1>x*x?'f(x)':'g(x)']);
}

// Coordinates and axes measured on the stock images. Refit the least-squares
// model and ensure only the most negative residual earns credit.
function hit(q,x,y) {
    const [zone]=q.zones;
    const dx=Math.abs(x-zone.x)/zone.rx,dy=Math.abs(y-zone.y)/zone.ry;
    return zone.shape==='rectangle'?Math.max(dx,dy)<=1:dx*dx+dy*dy<=1;
}
const [error,scatter]=task('Find the largest overprediction','residual-plot');
const data=pairs(scatter.pts),mean=i=>data.reduce((sum,row)=>sum+row[i],0)/data.length;
const mx=mean(0),my=mean(1);
const slope=data.reduce((s,[x,y])=>s+(x-mx)*(y-my),0)/data.reduce((s,[x])=>s+(x-mx)**2,0);
const residuals=data.map(([x,y])=>[x,y-my-slope*(x-mx)]);
const min=Math.min(...residuals.map(row=>row[1]));
for (const [x,r] of residuals) assert.equal(hit(error,(119+80*x)/9.6,(781-56.25*r)/11.3),r===min);

const [circle,dimensions]=task('An angle across a diameter','circle');
const length=Math.sqrt((2*dimensions.radius)**2-6**2);
numbers(circle,length,6*length/2);
reason(circle,/semicircle/);
const [mirror,translation]=task('A reflection after a translation','transformations');
const [x,y]=pairs(translation.pre)[1];
numbers(mirror,-(x+translation.dx),y+translation.dy);
reason(mirror,/preserve distances and angles/);
const [net,box]=task('Tape the cut edges of a box','solid-net');
const [height,width,depth]=[box.side,box.length,box.width].map(Number);
const folds=3*height+2*width;
numbers(net,12-5,4*(height+width+depth)-folds);
reason(net,/two boundary edges/);

const [late,tree]=task('Rain on a late arrival','probability-tree');
assert.equal(tree.first,'Rain 0.3, Dry 0.7');
assert.equal(tree.second,'Late 0.4, On time 0.6\nLate 0.1, On time 0.9');
const pLate=0.3*0.4+0.7*0.1;
numbers(late,round(pLate),round(0.3*0.4/pLate,3));
reason(late,/0\.12 divided by 0\.19/);
const [interval,ci]=task('Correct a confidence interval','confidence-interval');
assert.deepEqual([ci.n,ci.level],[30,'95%']);
const margin=round(2.045*ci.sd/Math.sqrt(ci.n),3);
numbers(interval,ci.estimate-2-margin,ci.estimate-2+margin);
reason(interval,/intervals from repeated samples/);
const [sample,population]=task('Choose a sample size for precision','sampling-distribution');
for (const [n,se,meets] of rows(sample)) {
    assert.equal(Number(se),population.sd/Math.sqrt(n));
    assert.equal(meets,Number(se)<=2?'Yes':'No');
}

const [carrier,family]=task('Find the carrier in a pedigree','pedigree');
assert.deepEqual([family.inherit,family.seed,family.changes],['Autosomal recessive',3,'']);
// II-4 is an open square in a 726 by 597 image. Its affected partner and
// both children are plausible distractors that must not score.
for (const [x,y] of [[422,178],[447,204],[472,229]]) assert.ok(hit(carrier,x/7.26,y/5.97));
for (const [x,y] of [[354,204],[354,347],[447,347],[570,204]]) assert.ok(!hit(carrier,x/7.26,y/5.97));
const [enzyme,kinetics]=task('Can the reaction rate double?','enzyme-kinetics');
const rate=kinetics.vmax*kinetics.at/(kinetics.km+kinetics.at);
assert.ok(2*rate>kinetics.vmax);
numbers(enzyme,100*rate/kinetics.vmax,rate*2);
reason(enzyme,/active sites fill/);
const [selection,pool]=task('Selection changes a gene pool','hardy-weinberg');
const p=pool.p,q=1-p,aa=pool.n*q*q/2,Aa=pool.n*2*p*q,AA=pool.n*p*p;
numbers(selection,AA+Aa+aa,2*aa+Aa);
assert.ok((2*aa+Aa)/(2*(AA+Aa+aa))<q);
reason(selection,/falls.*lower rate/);

const [saving]=task('When interest starts earning interest');
numbers(saving,round(500*1.08**2),round(500*0.08**2));
reason(saving,/interest earns interest/);
const [fee,project]=task('A fee at the start of a project','time-value');
const values=pairs(project.flows).map(([year,cash])=>cash/(1+project.rate/100)**year);
// The displayed NPV rounds the total only after discounting. The second
// part explicitly compares two displayed amounts already rounded to cents.
numbers(fee,round(values.reduce((a,b)=>a+b)-300),round(round(values[1])-round(values[4])));
reason(fee,/discounted for more years/);
const [debt]=task('Three months of credit payments');
let balance=50000;
for (const [,interest,paid,end] of rows(debt)) {
    const charge=Math.round(balance*0.02);
    balance+=charge-7500;
    assert.deepEqual([interest,paid,end].map(Number),[charge/100,(7500-charge)/100,balance/100]);
}

const [wave]=task('A seismic wave below the mantle','earth-layers');
assert.match(wave.diagram.alt,/6,371 km.*2,890 km.*5,150 km/);
numbers(wave,3400-2890,6371-3400);
reason(wave,/^P waves only$/);
const [soil]=task('Classify three soil samples','soil-texture');
const samples=rows(soil);
for (const [,sand,silt,clay] of samples) assert.equal(Number(sand)+Number(silt)+Number(clay),100);
assert.deepEqual(samples.map(row=>row.slice(1)),[
    ['60','30','10','Sandy loam'],['20','60','20','Silt loam'],['20','20','60','Clay']
]);
const [rocks,cycle]=task('Two shortcuts in the rock cycle','earth-cycles');
assert.equal(cycle.cycle,'Rock cycle');
assert.equal(cycle.extras,false);
assert.match(rocks.correct,/Igneous rock to metamorphic rock by heat and pressure/);
assert.match(rocks.correct2,/Metamorphic rock to sediment by weathering and erosion/);

// The alternate wording of each topic should still lead to both activities.
for (const query of ['inclined plane','magnetic field','electron configuration','mass spectrum',
    'mass spectra','correlation','mitosis','osmosis','tonicity']) {
    const matches=entries.filter(e=>matchesFigure(describeTemplate(e),null,templateQuery(query)));
    assert.ok(matches.length>=2,query);
}

{
    const [ramp,slope]=task('Release a crate on a ramp','inclined-plane');
    assert.deepEqual([slope.angle,slope.surface,slope.friction],[30,'Smooth','None']);
    assert.match(ramp.prompt,/6 kg.*30°.*g = 10 m\/s²/);
    const a=10*Math.sin(slope.angle*Math.PI/180);
    numbers(ramp,round(6*a),round(a));
    reason(ramp,/^It is the same\./); // Without friction the mass cancels.
    const [friction]=task('When will the crate slip?');
    assert.match(friction.prompt,/normal force of 40 N.*component of 30 N/);
    for (const [mu,max,possible] of rows(friction)) {
        const available=Number(mu)*40;
        assert.equal(Number(max),available);
        assert.equal(possible,available>=30?'Yes':'No'); // Include impending slip.
    }
    const [probe,wire]=task('Reverse the wire current and move the probe','magnetic-field');
    assert.deepEqual([wire.current,wire.sense,wire.r],[4,'out of the page',10]);
    const microteslas=(amps,cm)=>2e-7*amps/(cm/100)*1e6;
    assert.equal(round(microteslas(wire.current,wire.r)),8);
    assert.match(probe.diagram.alt,/4 A flows out.*8 microteslas.*10 cm to the right/);
    assert.match(probe.prompt,/3 A into the page.*5 cm directly to the right/);
    numbers(probe,round(microteslas(3,5)));
    reason(probe,/^Down the page$/);
    const [wires]=task('Magnetic fields between two wires');
    assert.match(wires.prompt,/5 microteslas/);
    // Out of page is positive. The sensor is on opposite sides of the two wires.
    for (const [index,[item,left,right]] of [
        ['Both currents out',1,1],['Left out, right in',1,-1],
        ['Left in, right out',-1,1],['Left out, right off',1,0]
    ].entries()) {
        const net=5*(left-right);
        assert.equal(wires['item'+(index+1)],item);
        assert.equal(wires['match'+(index+1)],net===0?'Zero field':
            Math.abs(net)+' microteslas '+(net>0?'up':'down')+' the page');
    }
}

{
    const [anion,orbital]=task('Oxygen gains one electron','orbital-diagram');
    assert.deepEqual([orbital.element,orbital.charge,orbital.config,orbital.blank,orbital.answer],
        ['8 O - Oxygen',0,false,false,false]);
    assert.match(anion.prompt,/gains one electron to form O⁻/);
    const pElectrons=parseInt(orbital.element,10)+1-4;
    numbers(anion,pElectrons,6-pElectrons);
    reason(anion,/singly occupied 2p orbital with opposite spin/);
    const [ions]=task('Different nuclei, same electron configuration');
    assert.match(ions.prompt,/1s² 2s² 2p⁶/);
    const electrons={'O²⁻':8+2,'Na⁺':11-1,'Neutral F':9,'Mg⁺':12-1};
    for (const key of ['correct','correct2','wrong1','wrong2']) {
        assert.ok(Object.hasOwn(electrons,ions[key]));
        assert.equal(electrons[ions[key]]===2+2+6,key.startsWith('correct'));
    }
    const [mass,spectrum]=task('From a magnesium spectrum to an average mass','mass-spectrum');
    assert.deepEqual([spectrum.source,spectrum.element,spectrum.relative,spectrum.values,spectrum.answer],
        ['Element','Magnesium',false,true,false]);
    assert.match(mass.prompt,/12 protons.*integer mass numbers.*two decimal places/);
    assert.match(mass.parts[0].prompt,/at least 13 neutrons/);
    const peaks=[[24,78.99],[25,10],[26,11.01]]; // Read from the printed magnesium peaks.
    assert.match(mass.diagram.alt,/24, 25 and 26.*78\.99%, 10\.00% and 11\.01%/);
    assert.equal(round(peaks.reduce((sum,[,pct])=>sum+pct,0)),100);
    numbers(mass,round(peaks.reduce((sum,[A,pct])=>sum+(A-12>=13?pct:0),0)),
        round(peaks.reduce((sum,[A,pct])=>sum+A*pct/100,0)));
    const [overlap]=task('Two ions, one peak');
    assert.match(overlap.prompt,/m\/z = 20/);
    for (const key of ['correct','correct2','wrong1','wrong2']) {
        const [,A,z]=overlap[key].match(/-(\d+) with charge (\d+)\+/);
        assert.equal(A/z===20,key.startsWith('correct'));
    }
}

{
    const [study,scatter]=task('What study logs can show','scatterplot');
    assert.deepEqual([scatter.fit,scatter.eq,scatter.rval],[true,false,false]);
    assert.match(study.prompt,/No one assigned study times/);
    const observed=pairs(scatter.pts);
    assert.equal(observed.length,12);
    assert.deepEqual(Array.from(study.diagram.alt.matchAll(/\(([\d.]+), (\d+)\)/g),
        ([,x,y])=>[Number(x),Number(y)]),observed);
    const mean=i=>observed.reduce((sum,p)=>sum+p[i],0)/observed.length;
    const xBar=mean(0), yBar=mean(1);
    assert.ok(observed.reduce((sum,[x,y])=>sum+(x-xBar)*(y-yBar),0)>0);
    assert.ok(observed.some(([x,y])=>observed.some(([x2,y2])=>x2>x && y2<y)));
    assert.match(study.correct,/positive association/);
    assert.match(study.correct2,/studied longer.*scored lower/);
    assert.match(study.wrong1,/caused/);
    assert.match(study.wrong2,/every observed score exactly/);
    const [heat]=task('A change of scale for daily temperatures');
    assert.match(heat.prompt,/x deviations is 25.*y deviations is 81.*paired deviations is −36/);
    // Centering cancels the intercept. Scaling x by b multiplies Sxy by b and Sxx by b².
    const pearson=b=>round(-36*b/Math.sqrt(25*b*b*81));
    assert.match(heat.parts[1].prompt,/20 − x/);
    numbers(heat,pearson(1),pearson(-1));
    assert.match(heat.parts[2].prompt,/1\.8x \+ 32/);
    assert.equal(pearson(1.8),pearson(1));
    reason(heat,/^It stays the same\./);
}

{
    const [delay,clock]=task('A delay at the spindle checkpoint','cell-cycle');
    assert.deepEqual([clock.show_times,clock.mitosis,clock.checkpoints],[true,true,true]);
    const hours=[clock.g1,clock.s,clock.g2,clock.m].map(Number);
    assert.deepEqual(hours,[11,8,4,1]);
    assert.match(delay.prompt,/3 extra hours/);
    assert.match(delay.parts[1].prompt,/including cytokinesis, in minutes/);
    numbers(delay,hours.reduce((total,h)=>total+h,3),(hours[3]+3)*60);
    reason(delay,/Sister chromatids separate and move to opposite poles/);
    const [mitosis]=task('Count chromosomes through mitosis');
    const n=Number(mitosis.prompt.match(/2n = (\d+)/)[1]);
    assert.match(mitosis.prompt,/anaphase count the entire undivided cell/);
    assert.deepEqual(rows(mitosis).map(([stage,c,d])=>[stage,Number(c),Number(d)]),[
        ['G1 before replication',n,n],['Metaphase',n,2*n],['Anaphase after separation',2*n,2*n],
        ['One daughter after cytokinesis',n,n]
    ]);
    const [saline,panels]=task('Red blood cells in three saline solutions','starter-osmosis');
    assert.deepEqual([panels.show,panels.tri_each,panels.tri_order,panels.lab_tonic,panels.lab_result,
        panels.arr_water,panels.answer_key,panels.show_answers],['Three-up','Starts','In order','None','None','None',false,false]);
    assert.deepEqual([panels.scene,panels.s1_name,panels.s1_in,panels.s1_cross],['Red blood cell','NaCl',0.9,false]);
    assert.match(saline.diagram.alt,/0\.9% NaCl inside.*0\.45% NaCl in A, 0\.9% in B and 1\.8% in C/);
    assert.doesNotMatch(saline.diagram.alt,/tonic|into cell|out of cell|net flow/i);
    assert.deepEqual(rows(saline),[0.45,0.9,1.8].map((outside,i)=>{
        const direction=Math.sign(outside-panels.s1_in)+1;
        return ['ABC'[i],['Hypotonic','Isotonic','Hypertonic'][direction],['Into cell','No net flow','Out of cell'][direction]];
    }));
    const [urea]=task('A membrane that lets urea through');
    const [inside,bath,permeant]=Array.from(urea.prompt.matchAll(/(\d+) mOsm\/L/g),m=>Number(m[1]));
    assert.match(urea.prompt,/Only water and urea cross the membrane/);
    assert.ok(bath<inside && bath+permeant===inside);
    reason(urea,/^It is hypotonic\./);
    // The freely diffusing urea equilibrates. The trapped solute is conserved as the cell swells.
    numbers(urea,bath+permeant,100*inside/bath);
}

assert.equal(covered.size,questions.size,'Every new starter needs an independent semantic check');
// A second selection must not inherit changes to answers, points or targets.
const fresh=extensionTopics();
lens.parts[0].pin.x=0;
debt.table.rows[1][1].answer='0';
carrier.zones[0].credit=0;
assert.deepEqual(extensionTopics(),fresh);
if (process.argv.includes('--json')) console.log(JSON.stringify(fresh.map(e=>e.question)));
else console.log(covered.size,'extension starters passed source, concept, scoring-key and edit-isolation checks.');
