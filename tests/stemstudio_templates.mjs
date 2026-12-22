import {templates} from '../javascript/stemstudio-templates.js';
import {classroomTemplates} from '../javascript/stemstudio-classroom-templates.js';
import {practice} from '../javascript/stemstudio-practice.js';
import {checkPractice} from './stemstudio_practice.mjs';
import {matchesFigure} from '../javascript/stemstudio-figure-preview.js';
import {readFileSync, existsSync} from 'node:fs';
import assert from 'node:assert/strict';
const {figures,sections}=JSON.parse(readFileSync(new URL('../img/studio/catalog.json',import.meta.url)));
assert.ok(Object.keys(figures).length>=900);
assert.ok(sections.length>=220);
for (const [id,[title,subject,description,params]] of Object.entries(figures)) {
    assert.ok(title && subject && description && /^[a-z0-9-]+$/.test(id),id);
    const file=new URL('../img/studio/'+id+'.png',import.meta.url);
    assert.equal(readFileSync(file).readUInt32BE(),0x89504e47,id);
    if (id.startsWith('shelf-')) assert.ok(existsSync(new URL('../img/studio/sources/'+id+'.json',import.meta.url)));
    else assert.ok(Object.keys(params).length>0,id);
}
for (const section of sections) for (const id of section[4]) assert.ok(figures[id],id);
const records=templates();
assert.equal(new Set(records.map(t=>t.title)).size,records.length);
assert.equal(new Set(records.map(t=>t.question.prompt)).size,records.length);
const prompts=new Set(records.filter(t=>!t.question.variants).map(t=>t.question.prompt));
for (const entry of records) {
    assert.ok(entry.subject && entry.unit && entry.topic && entry.level && entry.objective);
    const q=entry.question;
    if (!q.variants) continue;
    const values=q.variants.split('\n').map(row=>row.split(',').map(Number));
    assert.ok(q.prompt.includes('{{value}}'));
    assert.equal(new Set(values.map(row=>row[0])).size,values.length);
    assert.equal(Number(q.number),values[0][1],entry.title);
    assert.ok(values.every(row=>row.length===2 && row.every(Number.isFinite)));
    for (const [value] of values) {
        const prompt=q.prompt.replaceAll('{{value}}',String(value));
        assert.ok(!prompts.has(prompt),'Repeated student version in '+entry.title+' · '+prompt);
        prompts.add(prompt);
    }
}
// Teacher-authored examples can use the same difficulty labels as the generated sets.
const classroom=classroomTemplates();
const generated=practice();
const atomic=records.find(t=>t.title==='Atomic number').question;
assert.equal(atomic.diagram.source,'periodic-table');
assert.equal(atomic.diagram.params.highlight,'Na');
assert.match(atomic.prompt,/chlorine atom \(Cl\)/);
assert.equal(atomic.number,'17');
assert.match(atomic.diagram.alt,/Cl 17/);
// Recompute these keys from the givens a learner sees. A positive answer
// requires the force and displacement to point in the same direction.
const interest=records.find(t=>t.title==='Simple interest').question;
assert.match(interest.prompt,/5% simple interest per year/);
for (const pair of interest.variants.split('\n')) {
    const [deposit,key]=pair.split(',').map(Number);
    assert.equal(key,deposit*5*2/100);
}
checkPractice(generated);
const firstGroup=records.length-generated.length;
assert.ok(firstGroup-classroom.length>=67 && classroom.length>=140 && generated.length>=450);
assert.deepEqual(records.slice(firstGroup),generated);
assert.deepEqual(records.slice(firstGroup-classroom.length,firstGroup),classroom);
assert.deepEqual(new Set(classroom.map(t=>t.subject)),new Set(records.map(t=>t.subject)));
const types=new Set(classroom.map(t=>t.question.type));
for (const type of ['figurepoints','figuretarget','figuregrid','figuretriangle','plantcell','table',
    'multans','choices','matching','multipart','numfunc','chemeqn']) assert.ok(types.has(type),type);
for (const entry of classroom) {
    const q=entry.question;
    assert.equal(q.title,entry.title);
    assert.ok(['Foundation','Practice','Challenge'].includes(entry.level));
    assert.ok(matchesFigure(entry,null,entry.title)>0);
    for (const picture of [q.diagram,q.targetImage]) {
        if (!picture) continue;
        const preset=figures[picture.source || picture.id];
        assert.ok(preset && picture.alt,entry.title);
        if (picture.source) {
            assert.equal(picture.id,'starter-'+picture.source);
            assert.ok(existsSync(new URL('../img/studio/'+picture.id+'.png',import.meta.url)),entry.title);
            for (const param of Object.keys(picture.params)) assert.ok(param in preset[3],param);
        }
    }
    if (q.parts) assert.equal(q.parts.reduce((total,p)=>total+p.points,0),q.points,entry.title);
    if (q.table) {
        const rows=q.table.rows;
        assert.ok(rows.every(r=>r.length===rows[0].length));
        assert.equal(rows.flat().filter(c=>typeof c==='object').length,q.points,entry.title);
    }
}
for (const [search,title] of [['chemistry table ions','Symbols and ion charges'],
    ['geometry answer on figure','Angles on parallel lines'], ['physics graph velocity','Read a position–time graph']]) {
    const found=classroom.filter(t=>matchesFigure(t,null,search)>0).map(t=>t.title);
    assert.ok(found.includes(title),search);
}
// Separate selections must not inherit prior teacher edits.
const selected=classroom.find(t=>t.title==='Angles on parallel lines');
selected.question.parts[0].number='999';
selected.question.parts[0].pin.x=0;
assert.deepEqual(templates(),records);
assert.ok(records.slice(0,firstGroup).some(t=>t.question.type==='figuretriangle'));
assert.ok(records.slice(0,firstGroup).some(t=>t.question.type==='plantcell'));
assert.deepEqual(records.slice(0,firstGroup).filter(t=>t.question.type==='figuremolecule')
    .map(t=>t.question.molecule),['NH3','PCl5']);
console.log(JSON.stringify((process.argv.includes('--classroom')?classroomTemplates():records).map(entry=>entry.question)));
