// Check the two saved recipe generations together, without a browser. The
// classroom test compares edited SVGs and PNGs to the independent book run.
import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
import {readFileSync} from 'node:fs';
import {entries,textbookRevision} from '../javascript/stemstudio-book-catalog.js';
import * as wasm from '../javascript/bookshelf/c4f4890232/wasm/vershion_figures_wasm.js';
import {bookFile,bookRenderer,readBookFile,savedTextbook,studentDrawing,textbookEntry,textbookId}
    from '../javascript/stemstudio-book-recipes.js';

wasm.initSync({module:readFileSync(new URL('../javascript/bookshelf/c4f4890232/wasm/vershion_figures_wasm_bg.wasm',import.meta.url))});
const digest=svg=>createHash('sha256').update(svg).digest('hex');
const changes=new Map([
    ['molecular-prefixes',{right_second:5,right_name:'dinitrogen pentoxide'}],
    ['acid-name-patterns',{anion_1_from:'nitrate',anion_1_name:'nitric acid'}],
    ['thermal-equilibrium',{before_note:'Unequal temperatures',warm:'Hot'}],
    ['mass-moles-entities',{count_unit:'particles'}],
    ['limiting-particle-counts',{halogen:'Br',excess:'Halogen'}],
    ['valence-transfer',{metal:'K',nonmetal:'F'}],
    ['dilution-comparison',{factor:'1.5',solute:'copper sulfate'}],
    ['boyle-comparison',{right:'Pressure vs. 1/V'}]
]);
const gaps={'thermal-equilibrium':'Warm block','dilution-comparison':'Volume factor','boyle-comparison':'Right graph'};
const animated=new Set(['limiting-particle-counts','valence-transfer','dilution-comparison','boyle-comparison']);
assert.equal(entries.length,13);
assert.equal(new Set(entries.map(textbookId)).size,13);
let invalid=0;
for (const entry of entries) {
    const r=bookRenderer(entry,wasm);
    const base=r.restore(entry.params);
    assert.equal(digest(base.svg),entry.svgHash);
    const revision=textbookRevision(entry);
    const id=textbookId(entry);
    assert.equal(textbookEntry({id}),entry);
    for (const key of ['markup','source','pdfObjects','pdfDrawing']) {
        assert.equal(textbookEntry({id,[key]:{}}),null);
    }
    const change=changes.get(entry.slug);
    if (!change) {
        assert.match(revision,/^c4f4890232/);
        continue;
    }
    assert.match(revision,/^aa7d3563c8/);
    assert(base.original);
    assert.deepEqual(base.gaps,[]);
    const edited=r.draw({...base.fields,...change});
    assert(!edited.original);
    assert.deepEqual(edited.params,change);
    assert.deepEqual(edited.gaps,gaps[entry.slug]?[gaps[entry.slug]]:[]);
    for (const drawing of [base,edited]) {
        const still=studentDrawing(entry,drawing);
        assert.equal(still!==drawing.svg,animated.has(entry.slug));
        assert.doesNotMatch(still,/animation:|<animate\b/);
        assert.throws(()=>studentDrawing(entry,{svg:'<style>line {animation:spin 1s}</style>'}));
        const file=JSON.parse(JSON.stringify(bookFile(entry,drawing,drawing.alt)));
        const parsed=readBookFile({...file,revision});
        assert.equal(parsed.entry,entry);
        assert.deepEqual(r.restore(parsed.params),drawing);
        assert.throws(()=>readBookFile({...file,revision:textbookRevision(entries[0])}));
    }
    const picture=savedTextbook(entry,edited,'studio-'+digest(edited.svg),edited.alt);
    assert.equal(textbookEntry(picture),entry);
    assert.equal(picture.bookRecipe.revision,revision);
    assert.deepEqual(r.restore(picture.bookRecipe.params),edited);
    assert.equal(textbookEntry({...picture,bookRecipe:{...picture.bookRecipe,revision:textbookRevision(entries[0])}}),null);
    assert.throws(()=>r.restore({...change,shapes:[]}));
    assert.throws(()=>r.draw({...base.fields,extra:'x'}));
    for (const {key,kind} of r.form) {
        const bad=kind.type==='text' ? ['',' ','a\nb','<b>','a\u202eb','\ud800','a'.repeat(501),42]
            : kind.type==='int' ? [NaN,Infinity,-1,1.5,'2'] : [undefined,null,{},'unsupported',1.5];
        for (const value of bad) {
            assert.throws(()=>r.restore({...change,[key]:value}),entry.slug+' '+key);
            invalid++;
        }
    }
    assert.deepEqual(r.restore(entry.params),base);
}
console.log('13 pinned textbook drawings, 8 changed recipes, 4 print states and '+invalid+' invalid controls passed.');
