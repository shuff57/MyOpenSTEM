import {templates} from '../javascript/stemstudio-templates.js';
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
for (const entry of records) {
    assert.ok(entry.subject && entry.unit && entry.topic && entry.level && entry.objective);
    const q=entry.question;
    if (!q.variants) continue;
    const values=q.variants.split('\n').map(row=>row.split(',').map(Number));
    assert.ok(q.prompt.includes('{{value}}'));
    assert.equal(new Set(values.map(row=>row[0])).size,values.length);
    assert.equal(Number(q.number),values[0][1],entry.title);
    assert.ok(values.every(row=>row.length===2 && row.every(Number.isFinite)));
}
// The three practice levels must reconstruct the same information.
for(let i=65;i<records.length;i+=3) {
    const group=records.slice(i,i+3);
    assert.deepEqual(group.map(t=>t.level),['Foundation','Practice','Challenge']);
    const [a,b,c]=group.map(t=>t.question.variants.split('\n').map(row=>row.split(',').map(Number)));
    a.forEach(([value,key],index)=>{
        assert.deepEqual(b[index],[value-1,key]);
        assert.deepEqual(c[index],[value*2+1,key]);
    });
}
console.log(JSON.stringify(records.map(entry=>entry.question)));
