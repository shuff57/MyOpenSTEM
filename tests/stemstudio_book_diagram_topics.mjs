// node tests/stemstudio_book_diagram_topics.mjs [--json]
// Reconstruct the expected answers from the published diagram observations
// and the new task givens. --json emits just these eight editable questions.
import assert from 'node:assert/strict';
import {bookTopics} from '../javascript/stemstudio-book-topics.js';
import {templates} from '../javascript/stemstudio-templates.js';
import {describeTemplate,templateQuery} from '../javascript/stemstudio-template-discovery.js';
import {matchesFigure} from '../javascript/stemstudio-figure-preview.js';

const topics=bookTopics(), catalog=templates().map(describeTemplate);
const checked=[];
function search(text) {
    const terms=templateQuery('CHEM 11 '+text);
    return catalog.map(entry=>[entry.title,matchesFigure(entry,null,terms)])
        .filter(([,rank])=>rank>0).sort((a,b)=>b[1]-a[1]).map(([title])=>title);
}
function activity(slug,section,queries,formats,points) {
    const id='book-chem-11-'+slug;
    const matches=topics.filter(t=>t.question.diagram?.id===id);
    assert.equal(matches.length,1,slug);
    const {title,subject,unit,objective,question:q}=matches[0];
    assert.equal(subject,'Chemistry');
    assert.equal(unit,'CHEM 11 · '+section);
    assert.ok(objective.length>40);
    assert.equal(q.title,title);
    assert.equal(q.points,points);
    assert.deepEqual(Object.keys(q.diagram).sort(),['alt','id']);
    assert.ok(q.diagram.alt.length>50 && q.diagram.alt.length<=500);
    const listed=catalog.filter(e=>e.title===title);
    assert.equal(listed.length,1,title);
    assert.deepEqual(listed[0].question,q);
    assert.deepEqual(listed[0].formats,formats);
    for (const query of queries) assert.equal(search(query)[0],title,query);
    checked.push(q);
    return q;
}

const mixed=['multipart','number','selection'], calculated=['multipart','number'];
function parts(q,weights,numbers,reason) {
    assert.equal(q.type,'multipart');
    assert.deepEqual(q.parts.map(p=>p.points),weights);
    assert.equal(q.points,weights.reduce((a,b)=>a+b,0));
    const measured=q.prompt.includes('three significant figures');
    assert.equal(numbers.length+(reason?1:0),q.parts.length);
    for (const [i,value] of numbers.entries()) {
        const field=q.parts[i];
        assert.equal(field.type,'number');
        assert.equal(field.number,measured?value.toPrecision(3):String(value),q.title);
        if (measured) {
            assert.equal(field.sigfigs,'3');
            assert.ok(!Object.hasOwn(field,'tolerance'));
        } else {
            assert.equal(field.tolerance,'0');
            assert.ok(!Object.hasOwn(field,'sigfigs'));
        }
    }
    if (reason) {
        const {type,correct,wrong1,wrong2,wrong3}=q.parts.at(-1);
        assert.equal(type,'choices');
        assert.equal(new Set([correct,wrong1,wrong2,wrong3]).size,4);
        assert.match(correct,reason);
        assert.ok(!q.prompt.includes(correct) && !q.diagram.alt.includes(correct));
    }
}

const names=activity('molecular-prefixes','3.2',['molecular prefixes','covalent naming'],['table'],6);
assert.match(names.diagram.alt,/NO₂.*one nitrogen and two oxygen.*N₂O₄.*two nitrogen and four oxygen/);
assert.doesNotMatch(names.diagram.alt,/trioxide|pentoxide|N₂O[₃₅]/i);
assert.match(names.prompt,/whole molecules.*entire sample/);
assert.equal(names.type,'table');
assert.equal(names.table.exact,true);
const cell=n=>({answer:String(n)});
const first=4, second=21/(2+5);
assert.deepEqual(names.table.rows,[
    ['Compound','Molecules','N atoms','O atoms','Total atoms'],
    ['Dinitrogen trioxide',String(first),cell(first*2),cell(first*3),cell(first*(2+3))],
    ['Dinitrogen pentoxide',cell(second),cell(second*2),cell(second*5),'21']
]);

const acids=activity('acid-name-patterns','3.2',['acid nomenclature','acid naming'],['selection'],4);
assert.equal(acids.type,'matching');
assert.match(acids.diagram.alt,/HCl\(g\).*hydrogen chloride.*HCl\(aq\).*hydrochloric acid.*sulfate.*sulfuric.*sulfite.*sulfurous/);
const reagents=[
    ['HBr(g)','Hydrogen bromide'],['HBr(aq)','Hydrobromic acid'],
    ['HNO₃(aq) (nitrate)','Nitric acid'],['HNO₂(aq) (nitrite)','Nitrous acid']
];
for (const [i,[formula,answer]] of reagents.entries()) {
    assert.equal(acids['item'+(i+1)],formula);
    assert.equal(acids['match'+(i+1)],answer);
    assert.ok(![acids.prompt,acids.diagram.alt].join(' ').toLowerCase().includes(answer.toLowerCase()));
}
assert.ok(!search('hydrobromic').includes(acids.title),'Matching key leaked into search');

const blocks=activity('thermal-equilibrium','2.3',['thermal equilibrium','heat capacity'],mixed,4);
assert.match(blocks.diagram.alt,/warmer block to the cooler block.*one temperature/);
assert.match(blocks.prompt,/only with each other.*68 °C.*90 J\/°C.*20 °C.*150 J\/°C.*exact.*constant/);
assert.match(blocks.parts[2].prompt,/twice the mass.*cool metal/);
const common=capacity=>(90*68+capacity*20)/(90+capacity);
const final=common(150), gain=150*(final-20);
assert.ok(20<final && final<68 && common(300)<final);
assert.equal(gain,90*(68-final));
parts(blocks,[2,1,1],[final,gain],/^It falls.*more energy per degree/);

const ions=activity('mass-moles-entities','4.3',['Avogadro','molar mass'],calculated,3);
assert.match(ions.diagram.alt,/divide mass.*molar mass.*Multiply moles.*Avogadro/);
assert.match(ions.prompt,/anhydrous CaCl₂.*111\.0 g\/mol.*6\.022 × 10²³.*Round only the final answers to three significant figures/);
assert.match(ions.parts[0].prompt,/8\.88 g.*in mol/);
assert.match(ions.parts[1].prompt,/chloride ions.*10²² ions/);
assert.match(ions.parts[2].prompt,/Mass in g.*1\.50 × 10²³ chloride ions/);
const avogadro=6.022e23, moles=8.88/111, chloridePerUnit=2;
parts(ions,[1,1,1],[moles,moles*avogadro*chloridePerUnit/1e22,1.50e23/chloridePerUnit/avogadro*111]);

const tray=activity('limiting-particle-counts','4.4',['limiting reactant','limiting reagent','stoichiometry'],calculated,4);
assert.match(tray.diagram.alt,/six H₂ and four Cl₂.*eight HCl.*above.*two H₂.*All Cl₂/);
assert.match(tray.prompt,/entire right-hand column.*above the shaded box.*five molecules.*ran out.*Keep all the original product/);
assert.doesNotMatch(tray.prompt,/H₂|Cl₂|HCl/,'Excess species and halogen can change');
// Both supported excess settings leave a different molecule in the tray.
// Advance the two reactions separately and verify conservation of atoms.
for (const [h,x] of [[6,4],[4,6]]) {
    const reacted=Math.min(h,x);
    const extraH=h<x?5:0, extraX=x<h?5:0;
    const next=Math.min(h-reacted+extraH,x-reacted+extraX);
    const product=2*(reacted+next), leftover=5-next;
    assert.equal(product+leftover,h+x+5);
    parts(tray,[1,1,2],[product,leftover,100*product/(product+leftover)]);
}

const metal=activity('valence-transfer','5.1',['valence electrons','ionic bonding','redox'],mixed,3);
assert.match(metal.diagram.alt,/one outer electron.*seven outer electrons.*Na⁺.*Cl⁻.*eight outer electrons/);
assert.match(metal.prompt,/same nonmetal.*magnesium.*12 protons.*loses two electrons/);
assert.match(metal.parts[1].prompt,/three magnesium atoms/);
assert.doesNotMatch(metal.prompt,/sodium|chlorine|chloride/i);
const donated=2, accepted=8-7;
parts(metal,[1,1,1],[12-donated,3*donated/accepted],/^The metal is oxidized and the nonmetal is reduced\./);

const flasks=activity('dilution-comparison','6.2',['serial dilution','molarity'],calculated,3);
assert.match(flasks.diagram.alt,/Adding solvent.*larger volume.*same amount/);
assert.match(flasks.prompt,/measured volumes.*20\.0 mL.*50\.0 mL.*10\.0 mL.*25\.0 mL.*0\.0240 mol\/L.*three significant figures/);
assert.match(flasks.parts[2].prompt,/Percentage.*originally put into A.*ends up in B/);
const mmolB=0.0240*25, concentrationA=mmolB/10, mmolA=concentrationA*50;
parts(flasks,[1,1,1],[concentrationA,mmolA/20,100*mmolB/mmolA]);

const gas=activity('boyle-comparison','7.1',['Boyle','gas laws','inverse volume'],mixed,3);
assert.match(gas.diagram.alt,/volume increases on the left.*straight line through the origin.*reciprocal volume.*low-pressure end/);
assert.match(gas.prompt,/96 kPa absolute.*2\.5 L.*1\.5 L.*constant temperature.*exact/);
assert.match(gas.parts[1].prompt,/Slope.*kPa·L/);
const p1=96, v1=2.5, v2=1.5, p2=p1*v1/v2;
const slope=(p2-p1)/(1/v2-1/v1);
assert.ok(v2<v1 && 1/v2>1/v1 && Math.abs(slope-p1*v1)<1e-10);
parts(gas,[1,1,1],[p2,p1*v1],/^Left on the volume plot and right on the reciprocal volume plot\./);

assert.equal(new Set(checked.map(q=>q.diagram.id)).size,8);
const clean=structuredClone(checked);
names.table.rows[1][2].answer='999';
acids.match1='My own name';
flasks.parts[1].number='7';
gas.diagram.alt='Other graph';
const fresh=bookTopics();
assert.deepEqual(clean.map(q=>fresh.find(e=>e.title===q.title).question),clean);
if (process.argv.includes('--json')) console.log(JSON.stringify(clean));
else console.log('Eight CHEM 11 diagram starters passed search, independent answers, weights and copy checks.');
