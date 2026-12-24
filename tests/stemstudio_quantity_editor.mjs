// A teacher changes an automatically graded measurement in the draft editor.
// The setting must survive the edit, the save, the reopen and the score.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import test from 'node:test';

const php=(...args)=>JSON.parse(execFileSync(process.env.PHP_BIN || 'php',
    [fileURLToPath(new URL('./stemstudio_auto_grade_gate.php',import.meta.url)),...args]));
const source=readFileSync(new URL('../javascript/stemstudio.js',import.meta.url),'utf8');
function slice(from,to) {
    const start=source.indexOf(from), end=source.indexOf(to,start);
    assert.ok(start>=0 && end>start,'The editor moved: '+from);
    return source.slice(start,end);
}
function element(tag) {
    return {tag,children:[],dataset:{},listeners:{},value:'',
        append(child) { this.children.push(child); },
        addEventListener(type,listener) { this.listeners[type]=listener; }};
}
const walk=node=>[node,...node.children.flatMap(walk)];

test('An edited measurement keeps its grading rule through save and reopen',()=>{
    const item=php('--item');
    assert.equal(item.quantityAnswer,'measure');
    assert.equal(item.quantityUnit,'miles');
    // The editor's own field builder and answer field loop.
    const editor=new Function('document','item','controls',
        'const figurePart=false,generated=false,part=false; function invalidateDraft() {}\n'+
        slice('    const fields = {','    // Bind review')+
        slice('    function node(','    function button(')+
        slice('    function field(','    let blockedDraftRevision')+
        slice('        // Only link the exact degree forms','        if (!generated && item.type===\'number\') numberPrecision'));
    const controls=element('div');
    editor({createElement:element},item,controls);
    const answer=walk(controls).find(node=>node.dataset.reviewField==='blankanswer');
    assert.equal(answer.value,'90 miles');
    answer.value='95 miles';
    answer.listeners.input();
    const saved=php('--score',JSON.stringify(item));
    assert.equal(saved.item.quantityAnswer,'measure');
    assert.equal(saved.item.quantityUnit,'miles');
    assert.equal(saved.item.blankanswer,'95 miles');
    assert.deepEqual(saved.scores,[1,1,0,0,0]);
});
