// node tests/stemstudio_book_descriptions.mjs
// Exercise the pinned local generator with revised readings and reopened
// teacher copies. No uploaded files, fetch, DOM or browser required.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {entries} from '../javascript/stemstudio-book-catalog.js?v=1';
import {bookTopics} from '../javascript/stemstudio-book-topics.js';
import {bookRenderer,savedTextbook,textbookId} from '../javascript/stemstudio-book-recipes.js';
import {bookDescriptions} from '../javascript/stemstudio-book-descriptions.js';
import * as wasm from '../javascript/bookshelf/c4f4890232/wasm/vershion_figures_wasm.js';
wasm.initSync({module:readFileSync(new URL('../javascript/bookshelf/c4f4890232/wasm/vershion_figures_wasm_bg.wasm',import.meta.url))});

const edits={
    'density-by-displacement':{before:9.6,after:14.3},
    'definition-measurement':{mass:26.685},
    'meniscus-at-eye-level':{volume:23.2},
    'neon-spectrum':{peak20:88.85,peak21:.21,peak22:10.94},
    'solubility-bars':{solute0at20:29,solute0at60:111,solute1at20:35,solute1at60:40},
    'molecular-prefixes':{right_second:5,right_name:'dinitrogen pentoxide'},
    'acid-name-patterns':{anion_1_from:'nitrate',anion_1_name:'nitric acid'},
    'thermal-equilibrium':{before_note:'Unequal temperatures',warm:'Hot'},
    'mass-moles-entities':{count_unit:'particles'},
    'limiting-particle-counts':{halogen:'Br',excess:'Halogen'},
    'valence-transfer':{metal:'K',nonmetal:'F'},
    'dilution-comparison':{factor:'1.5',solute:'copper sulfate'},
    'boyle-comparison':{right:'Pressure vs. 1/V'}
};
assert.equal(Object.keys(edits).length,13);
for (const e of entries) {
    const starter=bookTopics().find(t=>t.question.diagram.id===textbookId(e)).question;
    const recipe=bookRenderer(e,wasm),base=recipe.restore(e.params);
    const d=bookDescriptions(e.recipe,starter.diagram.alt,base);
    assert.equal(d.measurement,entries.indexOf(e)<5);
    if (!d.measurement) {
        assert.equal(d.key(base),JSON.stringify(base.params));
        assert.equal(d.stale(base,base.alt,null),false);
    }
    const next=recipe.draw({...base.fields,...edits[e.recipe]});
    const copy=JSON.parse(JSON.stringify(savedTextbook(e,next,'studio-'+'2'.repeat(64),next.alt)));
    const reopened=recipe.restore(copy.bookRecipe.params);
    const old=d.key(base),current=d.key(reopened);
    assert.equal(current,d.key(next));
    assert.notEqual(old,current);
    for (const text of [base.alt,starter.diagram.alt]) {
        assert.equal(d.generated(base,' '+text+'  '),true);
        // Some drawings cannot express the change in their generated
        // wording. The dialog separately requires coverage for missing labels.
        if (next.alt===text) {
            assert.ok(next.gaps.length,e.recipe);
            continue;
        }
        assert.equal(d.stale(next,text,old),true);
        assert.equal(d.stale(reopened,text+'\u200b ',old),true);
        assert.equal(d.stale(reopened,text+' ',current),true);
    }
    assert.equal(d.generated(next,next.alt+' '),true);
    assert.equal(d.stale(next,next.alt,old),false);
    const custom='Lab A. '+next.alt;
    assert.equal(d.generated(reopened,custom),false);
    assert.equal(d.stale(reopened,custom,current),false);
    assert.equal(d.stale(base,custom,current),true);
    if (e.recipe==='density-by-displacement') {
        const recolored=recipe.draw({...next.fields,color:'Red'});
        assert.equal(d.stale(recolored,custom,current),false);
    }
    if (e.recipe==='definition-measurement') {
        for (const label of ['26.685 g','26.6850 grams','26685 mg','26,685 mg','0.026685 kg','26,685 g']) {
            assert.equal(d.stale(reopened,'Measured sample, '+label,old),false,label);
        }
        for (const label of ['24.82 g','26.68 g','26.685 mg','26.685 mL','−26.685 g','24.82 g twice, 24.82 g','26685 Mg']) {
            assert.equal(d.stale(reopened,'Measured sample, '+label,current),true,label);
        }
    }
    if (e.recipe==='meniscus-at-eye-level') {
        for (const label of ['23.2 mL','0.0232 L','23.2 millilitres'])
            assert.equal(d.stale(reopened,label,old),false,label);
        for (const label of ['23.2 L','23.2 ML','23.2 g','24.3 mL'])
            assert.equal(d.stale(reopened,label,current),true,label);
        assert.equal(d.stale(next,'Two tenths of the way from 23 to 24 mL.',current),false);
    }
}
console.log('Textbook reading changes, unit checks, descriptions and restored settings passed.');
