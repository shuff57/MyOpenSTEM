// node tests/stemstudio_book_recipes.mjs
// Real bookSHelf WASM and drawing helpers, with no browser or network.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createHash} from 'node:crypto';
import {book,entries,revision} from '../javascript/bookshelf/c4f4890232/figures.js';
import * as wasm from '../javascript/bookshelf/c4f4890232/wasm/vershion_figures_wasm.js';
import {bookFile,bookRenderer,readBookFile,savedTextbook,studentDrawing,textbookEntry,textbookId}
    from '../javascript/stemstudio-book-recipes.js';
import {needsReview} from '../javascript/stemstudio-review.js';
import {clearPublishedReview} from '../javascript/stemstudio-published.js';

const runtime=readFileSync(new URL('../javascript/bookshelf/c4f4890232/wasm/vershion_figures_wasm_bg.wasm',import.meta.url));
assert.ok(!runtime.includes('/home/') && !runtime.includes('/Users/'), 'private build path in figure runtime');
wasm.initSync({module:runtime});
const digest=svg=>createHash('sha256').update(svg).digest('hex');
const changes={
    'density-by-displacement':{before:14.5,after:20},
    'definition-measurement':{mass:18.99},
    'meniscus-at-eye-level':{volume:22.4},
    'neon-spectrum':{peak20:67.5,peak21:1,peak22:31.5},
    'solubility-bars':{solute0at20:20,solute0at60:72}
};
assert.equal(entries.length,5);
for (const entry of entries) {
    const r=bookRenderer(entry,wasm);
    const base=r.restore(entry.params);
    assert(base.original);
    assert.equal(digest(base.svg),entry.svgHash);
    assert.equal(studentDrawing(entry,base),base.svg);
    const initial=savedTextbook(entry,base,undefined,base.alt);
    assert.deepEqual(initial,{id:textbookId(entry),alt:entry.alt});
    assert.equal(textbookEntry(initial),entry);
    const revised=r.draw({...base.fields,...changes[entry.recipe]});
    assert(!revised.original);
    assert.notEqual(revised.svg,base.svg);
    assert.notEqual(revised.alt,entry.alt);
    assert.equal(r.restore(revised.params).svg,revised.svg);
    const id='studio-'+digest(revised.svg);
    const saved=savedTextbook(entry,revised,id,revised.alt);
    assert.equal(textbookEntry(saved),entry);
    assert.ok(Object.keys(saved.bookRecipe.params).length,'PHP must not reopen an empty object as a list');
    assert.deepEqual(r.restore(saved.bookRecipe.params),revised);
    assert.equal(saved.bookRecipe.revision,revision);
    assert.equal(saved.bookRecipe.book,book);
    assert.equal(textbookEntry({...saved,source:'other'}),null);
    assert.equal(textbookEntry({...saved,bookRecipe:{...saved.bookRecipe,revision:'older'}}),null);
    assert.equal(textbookEntry({...initial,bookRecipe:saved.bookRecipe}),null);
    assert.throws(()=>savedTextbook(entry,revised,textbookId(entry),'Wrong image'));
    const raw=JSON.parse(JSON.stringify(bookFile(entry,revised,revised.alt)));
    const restored=readBookFile({...raw,url:'https://example.invalid',reason:'private',answer:'secret',html:'<b>unsafe</b>'});
    assert.deepEqual(restored,{entry,params:revised.params,alt:revised.alt});
    assert.deepEqual(r.restore(restored.params),revised);
    assert.equal(readBookFile({...raw,alt:'x'.repeat(501)}).alt,'');
    for (const patch of [{kind:'html'},{book:'another'},{figure:'99'},{base:{...raw.base,params:{bad:true}}},
        {generator:'other'},{recipe:''},{revision:'old'},{params:[]}]) {
        assert.throws(()=>readBookFile({...raw,...patch}));
    }
    for (const extra of [{unknown:1},{unknown:[]},{unknown:'x'.repeat(501)}]) {
        assert.throws(()=>r.restore({...revised.params,...extra}));
    }
    assert.throws(()=>r.draw({...base.fields,extra:1}));
    assert.throws(()=>r.draw({...base.fields,[r.form[0].key]:NaN}));
    assert.deepEqual(r.restore(entry.params),base);
    if (entry.recipe==='density-by-displacement') {
        assert.match(revised.alt,/14\.5 mL.*20\.0 mL/);
        assert.throws(()=>r.draw({...base.fields,after:9}),/raise/);
        assert.throws(()=>r.restore({...revised.params,lab_before:'1.0 mL'}));
        assert.throws(()=>r.draw({...base.fields,color:'<script>'}));
    } else if (entry.recipe==='neon-spectrum') {
        assert.throws(()=>r.draw({...base.fields,peak21:5}),/100%/);
        assert.throws(()=>r.restore({...revised.params,custom:'21:1,20:67.5,22:31.5'}));
        assert.throws(()=>studentDrawing(entry,{...revised,fields:base.fields}));
        const max=r.draw({peak20:99.98,peak21:.01,peak22:.01});
        const padded=studentDrawing(entry,max);
        assert.match(padded,/viewBox="0 -14 502\.56 427\.12"/);
        assert.doesNotMatch(max.svg,/viewBox="0 -14/);
        const close=r.draw({peak20:33.33,peak21:33.33,peak22:33.34});
        assert.equal(studentDrawing(entry,close).match(/textLength="56"/g).length,3);
    } else if (entry.recipe==='solubility-bars') {
        assert.throws(()=>r.draw({...base.fields,solute0at20:120.2}));
        assert.throws(()=>r.draw(Object.fromEntries(Object.keys(base.fields).map(k=>[k,0]))),/zero readings/);
        assert.throws(()=>r.restore({...revised.params,data:revised.params.data.replace('NaCl','KCl')}));
    }
}
const gated={diagram:{bookReview:true}};
assert(needsReview(gated));
delete gated.diagram.bookReview;
assert(!needsReview(gated));
assert.deepEqual(clearPublishedReview({qid:44,worksheetImport:true,approved:true,sourceCheck:'old',
    parts:[{answerVerified:true,answerSeal:'old',number:24,pin:{x:20}}]}),
    {worksheetImport:true,parts:[{number:24,pin:{x:20}}]});
console.log('Matched five pinned SVG digests. Recipe edits, file and private source round trips, layout and review guards passed.');
