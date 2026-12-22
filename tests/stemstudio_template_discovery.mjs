import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {templates} from '../javascript/stemstudio-templates.js';
import {entries as textbook} from '../javascript/stemstudio-book-catalog.js';
import {matchesFigure} from '../javascript/stemstudio-figure-preview.js';
import {catalogQuery,describeTemplate,figureVariants,questionFormats,searchableEntry,templateQuery} from '../javascript/stemstudio-template-discovery.js';

const bank=templates();
const catalog=bank.map(describeTemplate);
const results=query=>catalog.filter(entry=>matchesFigure(entry,null,templateQuery(query)));
const titles=entries=>entries.map(e=>e.title);
const matches=(query,predicate)=>assert.deepEqual(titles(results(query)),titles(bank.filter(predicate)),query);

// Probe names teachers use and insist that incidental numbers in the prompt
// never count as a course identifier.
for (const [subject,names] of [
    ['Algebra 1 / IM1',['Algebra I','Algebra 1','Alg1','Algebra Ⅰ','Integrated Math 1','Integrated Mathematics I','IM1','IM 1','IM-1','Math 1','Math I','Math One']],
    ['Geometry / IM2',['Geometry','Integrated Mathematics II','Integrated Math 2','IM 2','Math 2']],
    ['Algebra 2 / IM3',['Algebra II','Alg 2','Integrated Math III','IM3','IM 3','Math 3']],
    ['Physics',['physics','Phys','Physics I','Physics 1']], ['Chemistry',['chemistry','Chem','Chemistry 1','Chem I']]
]) for (const name of names) matches(name,e=>e.subject===subject);

for (const name of ['Integrated Math','Integrated Mathematics']) {
    matches(name,e=>/\bIM[123]\b/.test(e.subject));
}
assert.ok(titles(results('biology graphing')).includes('Line graph of plant growth'));
for (const [query,canonical] of [['stats','statistics'],['chemistry graphs','chemistry graph'],['IM1 graphs','IM1 graph']]) {
    assert.ok(results(query).length,query);
    assert.deepEqual(titles(results(query)),titles(results(canonical)),query);
}
const hasChoice=q=>q.type==='choices'||!!q.parts?.some(p=>p.type==='choices');
for (const query of ['multiple choice','MCQ','multiple choices']) matches(query,e=>hasChoice(e.question));
// "Select a driven gear" at Challenge level also contains both "select"
// and the substring "all" but asks for points on a graph.
for (const query of ['select all that apply','select all','multi-select','multiselect','multiple select']) {
    matches(query,e=>e.question.type==='multans');
}
const pins=q=>!!(q.pin || q.parts?.some(p=>p.pin));
const interactive=q=>pins(q)||['figuretriangle','figurepoints','figuremolecule','plantcell','flower3d','figureangle','figuregrid','figuretarget','trig','plot'].includes(q.type);
matches('interactive figures',e=>interactive(e.question));
for (const term of ['interactive 3D molecule','molecular geometry','chemistry bond angles']) {
    matches(term,e=>e.question.type==='figuremolecule');
}
for (const term of ['ammonia','NH₃','VSEPR']) assert.ok(results(term).some(e=>e.question.molecule==='NH3'),term);
assert.ok(results('VSEPR').some(e=>e.question.molecule==='PCl5'));
for (const term of ['PCl5','phosphorus pentachloride']) matches(term,e=>e.question.molecule==='PCl5');
matches('interactive protractor',e=>e.question.type==='figureangle');
assert.ok(titles(results('interactive 3D flower')).includes('From flower to fruit'));
matches('answers on a figure',e=>pins(e.question));
matches('answer on diagram',e=>pins(e.question));
matches('multi-part',e=>e.question.type==='multipart');
matches('tables',e=>e.question.type==='table');
matches('chemistry tables',e=>e.subject==='Chemistry' && e.question.type==='table');
matches('randomized',e=>!!e.question.variants);
assert.ok(titles(results('periodic table')).includes('Atomic number'));
assert.ok(titles(results('Algebra I graphing')).includes('Graph a linear function'));
assert.ok(titles(results('Physics multipart circuits')).includes('Voltage drops in series'));
for (const entry of catalog) {
    const q=entry.question;
    assert.ok(matchesFigure(entry,null,templateQuery(entry.title)),entry.title);
    assert.ok(entry.formats.every(k=>Object.hasOwn(questionFormats,k)),entry.title);
    assert.equal(entry.formats.includes('interactive'),interactive(q),entry.title);
    assert.equal(entry.formats.includes('pinned'),pins(q),entry.title);
    assert.equal(entry.formats.includes('table'),q.type==='table',entry.title);
    assert.equal(entry.formats.includes('multipart'),q.type==='multipart',entry.title);
    assert.equal(entry.formats.includes('selection'),hasChoice(q)||['multans','matching'].includes(q.type),entry.title);
    assert.equal(entry.formats.includes('variants'),!!q.variants,entry.title);
    assert.ok(entry.formatSummary.endsWith(q.points+' point'+(q.points===1?'':'s')),entry.title);
    if (q.table) assert.ok(entry.formatSummary.includes(q.points+' answer cells'),entry.title);
    if (q.parts) assert.ok(entry.formatSummary.includes(q.parts.length+' parts'),entry.title);
    if (q.variants) assert.ok(entry.formatSummary.includes(q.variants.split('\n').length+' versions'),entry.title);
}
// Figure and curriculum searches share course aliases. Keep both native
// and bookSHelf illustrations under the names a teacher would expect.
const {figures}=JSON.parse(readFileSync(new URL('../img/studio/catalog.json',import.meta.url)));
const assets=Object.entries(figures).map(([id,[title,subject,description,settings]])=>{
    const item=Object.freeze({id,title,subject,description});
    const entry=searchableEntry(item);
    assert.ok(matchesFigure(entry,settings,catalogQuery(title)),id+' lost its title search');
    return {entry,settings};
});
for (const [subjects,queries] of [
    [['Integrated Math 1','Algebra 1 / IM1'],['Math 1','IM1','Integrated Math I','Algebra I']],
    [['Geometry'],['IM 2','Math II']],
    [['Introduction To Stats','Statistics'],['Stats','Statistics']],
    [['Physics'],['Physics','Phys 1']], [['Chemistry'],['Chemistry','Chem']]
]) {
    const ids=assets.filter(({entry})=>subjects.includes(entry.subject)).map(({entry})=>entry.id);
    assert.ok(ids.length);
    for (const query of queries) {
        const found=assets.filter(({entry,settings})=>matchesFigure(entry,settings,catalogQuery(query)));
        assert.deepEqual(found.map(({entry})=>entry.id),ids,query);
    }
}
const example={a:['A chart','Biology'],b:['A chart','Biology'],c:['A chart','Physics']};
assert.deepEqual([...figureVariants(example)],[['a','Version 1 of 2'],['b','Version 2 of 2']]);
// A teacher may copy the course name into any picker mode. Requiring
// "chemistry" and "11" separately would count a question about 11 grams.
const chem11=textbook.map(e=>({id:'book-chem-11-'+e.slug,title:e.title,source:'bookSHelf'}));
const ids=chem11.map(e=>e.id).sort();
assert.equal(new Set(ids).size,13);
const aliases=['CHEM 11','Chemistry 11','Chem11','CHEM-11','Chemistry11','bookSHelf CHEM 11'];
const hits=(query,list)=>list.filter(({entry,settings})=>matchesFigure(entry,settings,catalogQuery(query)))
    .map(({entry})=>entry.id).sort();
for (const term of aliases) {
    assert.deepEqual(results(term).map(e=>e.question.diagram?.id).sort(),ids,term);
    assert.deepEqual(hits(term,assets),[],term);
}
for (const subject of ['Chemistry','CHEM 11']) {
    const rows=chem11.map(e=>({entry:searchableEntry(Object.freeze({...e,subject}))}));
    for (const term of [...aliases,'Chemistry','Chem','textbook']) assert.deepEqual(hits(term,rows),ids,term);
    for (const {entry} of rows) {
        assert.equal(entry.subject,subject);
        const starter=bank.find(e=>e.question.diagram?.id===entry.id);
        assert.ok(results(entry.title).some(e=>e.title===starter.title),entry.title);
        assert.ok(hits(starter.title,rows).includes(entry.id),starter.title);
    }
    assert.deepEqual(hits('CHEM11 digital balance',rows),['book-chem-11-definition-measurement']);
    assert.deepEqual(hits('CHEM 11 photosynthesis',rows),[]);
}
for (const query of ['IM3','Algebra II','Integrated Math 3']) {
    assert.deepEqual(hits(query,assets),['complex-plane','conic-sections','coordinate-grid','sequences-series']);
}
assert.deepEqual(hits('Algebra II complex',assets),['complex-plane']);
assert.deepEqual(hits('IM3 series',assets),['sequences-series']);
assert.deepEqual(hits('IM3 pendulum',assets),[]);
for (const course of ['Physical science','physical sciences','Phys Sci']) {
    assert.deepEqual(hits(course+' pendulum',assets),['pendulum']);
    assert.deepEqual(hits(course+' net force',assets),['free-body-diagram']);
    assert.deepEqual(hits(course+' density',assets),['volume-by-displacement']);
    assert.deepEqual(hits(course+' complex plane',assets),[]);
    matches(course,e=>e.subject==='Physical science');
}
const subjects=new Set(catalog.map(e=>e.subject));
assert.ok(subjects.size>=19);
for (const name of subjects) {
    const group=catalog.filter(e=>e.subject===name);
    const family=format=>group.filter(e=>e.formats.includes(format));
    assert.ok(family('multipart').length,name+' lacks multipart');
    assert.ok(family('interactive').length>=2,name+' needs interactive models');
    const tables=family('table');
    assert.ok(new Set(tables.map(e=>e.topic)).size>=2,name+' needs two table topics');
    assert.ok(new Set(tables.map(e=>e.question.table.rows[0].join('|'))).size>=2,name+' needs two table structures');
    const figures=family('pinned');
    assert.ok(new Set(figures.map(e=>e.question.diagram.id)).size>=2,name+' needs two on-figure activities');
    assert.ok(new Set(figures.map(e=>e.topic)).size>=2,name+' needs two on-figure topics');
    assert.ok(family('variants').some(e=>new Set(e.question.variants.split('\n').map(row=>row.split(',')[1])).size>=4),
        name+' needs a starter with four distinct randomized answers');
}
// Recompute each new randomized exercise independently of the displayed key.
const versionRules = {
    'Arc length from a central angle':v=>6*v/180,
    'Layers of lake sediment':v=>v*0.4/10,
    'Harvesting rainwater':v=>36*v,
    'Blood flow in a heart model':v=>70*v/1000,
    'Wavelength shift of a spectral line':v=>(v-500)/500,
    'Correct a balance offset':v=>v-0.4,
    'Time one oscillation':v=>v/20
};
for (const [title,solve] of Object.entries(versionRules)) {
    const rows=bank.find(e=>e.title===title).question.variants.split('\n');
    assert.equal(rows.length,4,title);
    for (const row of rows) {
        const [value,key]=row.split(',').map(Number);
        assert.ok(Math.abs(solve(value)-key)<1e-8,title+' for '+value);
    }
}
assert.deepEqual(bank,templates());
console.log(catalog.length+' template descriptions, titles, course names and format searches passed');
