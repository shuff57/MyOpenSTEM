// node tests/stemstudio_book_answers.mjs [--json]
// Use the real local generator and recipe. --json exports only the five
// synthetic revised scoring models without the original image or positions.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {bookTopics} from '../javascript/stemstudio-book-topics.js';
import {textbookAnswers} from '../javascript/stemstudio-book-answers.js';
import {entries,book,revision} from '../javascript/bookshelf/c4f4890232/figures.js';
import {allProblems,initialValues,changedParams} from '../javascript/bookshelf/c4f4890232/controls.js';
import {applyRecipe,drawFor,relinkLabels} from '../javascript/bookshelf/c4f4890232/recipes.js';
import * as wasm from '../javascript/bookshelf/c4f4890232/wasm/vershion_figures_wasm.js';

wasm.initSync({module:readFileSync(new URL('../javascript/bookshelf/c4f4890232/wasm/vershion_figures_wasm_bg.wasm',import.meta.url))});
const revised=[];
function fixture(slug) {
    const entry=entries.find(e=>e.slug===slug);
    const schema=JSON.parse(wasm.param_schema(entry.generator));
    const before=Object.freeze(initialValues(schema,entry.params).values);
    const fresh=()=>bookTopics().find(e=>e.question.diagram.id==='book-chem-11-'+slug).question;
    const edit=patch=>{
        const values={...before,...patch};
        for (const key of Object.keys(patch)) Object.assign(values,relinkLabels(entry.recipe,key,before,values));
        return values;
    };
    const render=values=>{
        assert.deepEqual(allProblems(schema,values),{});
        const input=drawFor(wasm,entry.recipe,entry.generator,JSON.stringify(changedParams(schema,values)));
        return applyRecipe(entry.recipe,input,entry);
    };
    const offer=(patch,q=fresh())=>textbookAnswers(q,entry,before,edit(patch));
    const original=fresh(), unchanged=offer({});
    assert.deepEqual(unchanged.changes,[]);
    assert.equal(unchanged.apply(original),true);
    assert.deepEqual(original,fresh());
    return {entry,schema,before,fresh,edit,render,offer};
}
const rock=fixture('density-by-displacement');
const balance=fixture('definition-measurement');
const cylinder=fixture('meniscus-at-eye-level');
const neon=fixture('meteorite-neon-spectrum');
const salts=fixture('solubility-observations');

function keys(q) {
    if (q.table) return q.table.rows.slice(1).flatMap(row=>row.slice(1).map(cell=>cell.answer));
    return q.parts.filter(p=>p.type==='number').map(p=>p.number);
}

// No change until Apply. A separately loaded copy can receive the same
// proposal. Points, labels, custom descriptions and moved pins stay intact.
function exercise(f,patch,want,visible) {
    const {before,entry,schema}=f;
    const after=Object.freeze(f.edit(patch));
    const picture=f.render(after);
    assert.notEqual(picture,f.render(before));
    for (const label of visible) assert.ok(picture.includes('>'+label+'<'),label);
    const item=f.fresh();
    item.diagram.alt='Teacher description';
    item.title='Teacher title';
    item.points=9;
    if (item.parts) {
        item.parts[0].points=4;
        if (item.parts[0].pin) item.parts[0].pin.x=78;
    } else Object.assign(item.table.rows[1][1],{weight:2,label:'Sample A'});
    // Organizing or clearing the section must not disable a reading edit.
    // Both edits are independent of the printed material and its key.
    for (const section of ['CHEM 11 · Practice','']) {
        const filed=f.fresh();
        filed.librarySection=section;
        const step=textbookAnswers(filed,entry,before,after);
        assert.ok(step,entry.slug);
        filed.sourceLabel='CHEM 11 · Measurements';
        assert.equal(step.apply(filed),true);
        assert.equal(filed.librarySection,section);
        assert.equal(filed.sourceLabel,'CHEM 11 · Measurements');
        assert.deepEqual(keys(filed),want);
    }
    item.librarySection='Unit 1';
    item.sourceLabel='CHEM 11';
    const copy=structuredClone(item);
    const proposal=textbookAnswers(item,entry,before,after);
    assert.deepEqual(item,copy);
    assert.deepEqual(proposal.changes.map(({from,to})=>[from,to]),
        keys(item).flatMap((old,i)=>old===want[i]?[]:[[old,want[i]]]));
    assert.equal(new Set(proposal.changes.map(c=>c.label)).size,proposal.changes.length);
    assert.ok(proposal.changes.every(c=>typeof c.label==='string' && c.label.length>0));
    // Display values are never a writable reference to the queued keys.
    proposal.changes[0].to='9000';
    assert.equal(proposal.apply(copy),true);
    assert.deepEqual(keys(copy),want);
    const expected=structuredClone(item);
    if (expected.parts) want.forEach((v,i)=>{ expected.parts[i].number=v; });
    else want.forEach((v,i)=>{ expected.table.rows[1+Math.floor(i/2)][1+i%2].answer=v; });
    assert.deepEqual(copy,expected);
    assert.equal(proposal.apply(copy),false);

    const plain=f.fresh();
    assert.equal(proposal.apply(plain),true);
    delete plain.diagram;
    for (const part of plain.parts || []) delete part.pin;
    revised.push(plain);
    // A saved variant with sparse generator parameters supports the reverse
    // edit. A different recipe or an intervening drawing blocks reuse.
    const saved={book,revision,slug:entry.slug,params:changedParams(schema,after)};
    copy.diagram={id:'studio-'+'a'.repeat(64),alt:'Updated description',bookRecipe:saved};
    const back=textbookAnswers(copy,entry,after,before);
    assert.ok(back,entry.slug);
    const stale=structuredClone(copy);
    stale.diagram.id='studio-'+'b'.repeat(64);
    assert.equal(back.apply(stale),false);
    for (const patch of [{slug:'unknown'},{book:'other'},{revision:revision.slice(0,10)},{params:{}}]) {
        const invalid=structuredClone(copy);
        Object.assign(invalid.diagram.bookRecipe,patch);
        assert.equal(textbookAnswers(invalid,entry,after,before),null);
        assert.equal(back.apply(invalid),false);
        assert.deepEqual(keys(invalid),want);
    }
    assert.equal(back.apply(copy),true);
    assert.deepEqual(keys(copy),keys(item));
}

// First displacement is 5.60 mL. 12.60 / 5.60 is exactly 2.25.
exercise(rock,{before:10.05,after:15.65,color:'Red'},['2.3','2.1'],['10.05 mL','15.65 mL']);
exercise(balance,{mass:25.635},['8.735','34.1'],['25.635 g']);
exercise(cylinder,{volume:27.6},['11.0','0.110'],['27','28','Eye level']);
exercise(neon,{custom:'20:90, 21:1.2, 22:8.80'},['240','91.20','-0.0120'],['90%','1.2%','8.8%']);
exercise(salts,{data:'KNO₃, 50, 50\nNaCl, 40, 33\nCe₂(SO₄)₃, 4, 19'},
    ['0','Saturated','0','Unsaturated','7.5','Saturated'],['≈50','≈33','≈19']);

function answers(f,patch) {
    const q=f.fresh();
    assert.equal(f.offer(patch,q).apply(q),true);
    return keys(q);
}
assert.deepEqual(rock.offer({color:'Gray'}).changes,[]);
assert.deepEqual(rock.offer({before:11,after:15.5}).changes,[]);
assert.deepEqual(answers(balance,{mass:20.8}),['3.9','18.8']); // 18.75%
assert.deepEqual(answers(cylinder,{volume:2.5}),['1.00','0.0100']);
assert.deepEqual(answers(cylinder,{volume:25.1}),['10.0','0.100']);
assert.deepEqual(answers(cylinder,{volume:37.9}),['15.2','0.152']);
assert.ok(cylinder.fresh().parts.slice(0,2).every(p=>p.sigfigs==='3' && !p.tolerance));
assert.deepEqual(answers(neon,{custom:'20:99.98,21:0.01,22:0.01'}),['2','99.99','-0.0001']);
assert.deepEqual(answers(salts,{data:'KNO₃, 0, 120\nNaCl, 0, 0\nCe₂(SO₄)₃, 120, 0'}),
    ['60','Saturated','0','Saturated','0','Unsaturated']);

// A custom prompt, any changed key (even one the suggestion does not
// touch), a manual grading rule, or a stale table prevents every write.
function stale(f,patch,mutations) {
    for (const change of mutations) {
        const q=f.fresh(), plan=f.offer(patch,q);
        change(q);
        const edited=structuredClone(q);
        assert.equal(f.offer(patch,q),null);
        assert.equal(plan.apply(q),false);
        assert.deepEqual(q,edited);
    }
}
stale(rock,{after:15.6},[
    q=>q.librarySection={},q=>q.sourceLabel=['extra'],q=>q.parts[0].librarySection='unexpected',
    q=>{q.librarySection='Unit 1';q.sourceLabel='CHEM 11';q.parts[0].number='1';},
    q=>q.prompt+=' Extra', q=>q.parts[1].number='2.50',q=>q.parts[1].prompt+=' Extra',
    q=>q.parts[2].wrong2='Another option',q=>q.parts[2].wrong4='Extra',q=>q.parts[2].correct='Other',
    q=>q.parts[1].units='g',q=>q.parts[0].tolerance='1',q=>q.parts[1].variants='2,3',
    q=>q.parts.pop(),q=>q.parts.reverse(),q=>q.diagram.id=neon.fresh().diagram.id,
]);
stale(salts,{data:'KNO₃, 50, 50\nNaCl, 36, 37\nCe₂(SO₄)₃, 11, 3'},[
    q=>q.table.rows[2][1].answer='0',q=>q.table.rows[3][2].answer='Saturated',
    q=>q.table.exact=false,q=>q.table.rows[0][1]='Solid',q=>q.table.rows[2][0]='Salt',
    q=>q.table.rows[3][2].options.reverse(),q=>q.table.rows[3][1].grading='written',
    q=>q.table.rows.push(['Extra']),q=>q.table.rows[2].pop(),
]);
for (const [f,invalid] of [
    [rock,[{before:0},{after:10},{after:9},{after:25.05},{after:24.55},{after:21},{before:10.051},
        {size:'50 mL'},{unit:'L'},{lab_after:'99 mL'},{color:'Invisible'},{object:'Marbles'}]],
    [balance,[{mass:16.90},{mass:16.8},{mass:1000},{mass:'19'},{mass:19.1234},{instrument:'Cylinder'}]],
    [cylinder,[{volume:0},{volume:50.1},{volume:25.01},{volume:NaN},{show_answers:true}]],
    [neon,[{relative:true},{values:false},{leave_out:1},...['20:90,21:1,22:8','20:90,21:1,21:9',
        '20:90,21:0,22:10','20:90,21:1.001,22:8.999','20:90,22:1,21:9','20:90,21:5,22:5,23:1',
        '20:90,21:5,22:5%'].map(custom=>({custom}))]],
    [salts,[{name1:'30 °C'},{scale_max:90},...['KNO₃, 2, 3','KNO₃, 2, 3\nNaCl, 4, 5\nNaCl, 6, 7',
        ...['121','3.5','-1','2, 3'].map(v=>'KNO₃, '+v+', 1\nNaCl, 4, 5\nCe₂(SO₄)₃, 6, 7')].map(data=>({data}))]],
]) {
    for (const patch of invalid) assert.equal(f.offer(patch),null,JSON.stringify(patch));
    assert.equal(textbookAnswers(f.fresh(),f.entry,{},f.before),null);
    assert.equal(textbookAnswers(f.fresh(),f.entry,f.before,{...f.before,extra:1}),null);
    assert.equal(textbookAnswers(f.fresh(),{slug:'unknown'},f.before,f.before),null);
}
if (process.argv.includes('--json')) console.log(JSON.stringify(revised));
else console.log('Five CHEM 11 answer proposals, local WASM renders, saved variants and stale-edit guards passed.');
