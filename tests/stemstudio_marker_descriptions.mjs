import assert from 'node:assert/strict';
import test from 'node:test';
import {labelQuestion, validateLabelActivity} from '../javascript/stemstudio-label-activity.js';

const prompt='Name the structures.\nKeep the printed order.';
const alt='Two arrows. Follow the endpoints.';
const first={name:'Nucleus',alt1:'Cell center',x:10,y:15,marker:'B',points:.75};
const second={name:'Chloroplast',alt2:'Green body',x:12,y:62,marker:'0',points:1.25};
function compose(overrides={},other={},text=prompt) {
    return labelQuestion({id:'cell-diagram',alt,prompt:text,rows:[{...first,...overrides},{...second,...other}]});
}

test('Only public prose changes, never the grading parts, answer bank or diagram',()=>{
    const original=compose().question;
    const marked=compose({markerNote:'Round region.'},{markerNote:'A green oval.'}).question;
    const header='\n\nPrinted marker descriptions\n';
    assert.equal(marked.prompt,prompt+header+'Marker B — Round region.\nMarker 0 — A green oval.');
    assert.deepEqual({...marked,prompt},original);
    assert.ok(validateLabelActivity(marked));
    assert.ok(validateLabelActivity({...marked,parts:marked.parts.toReversed()}));
    assert.deepEqual(compose({markerNote:' '}).question,original);
    assert.equal(compose({marker:'P',markerNote:'Outer ring.'}).question.prompt,prompt+header+'Marker P — Outer ring.');
    assert.equal(compose({}, {markerNote:'A bud.'}).question.prompt,prompt+header+'Marker 0 — A bud.');
    const prose=prompt+'\n1. On the right\n2. On the left';
    assert.equal(compose({},{},prose).question.prompt,prose);
    const length=marked.prompt.length;
    assert.equal(compose({markerNote:'Round region.'},{markerNote:'A green oval.'},'x'.repeat(2000-length)+prompt).question.prompt.length,2000);
    assert.ok(compose({markerNote:'Round region.'},{markerNote:'A green oval.'},'x'.repeat(2001-length)+prompt).error);
});

test('Descriptions are optional, single-line, marker-specific and subject to every answer check',()=>{
    for (const markerNote of ['NUCLEUS', 'Cell — center', 'green body.', 'chloroplast', 'Wrong\nMarker 0 — wrong.',
                              'bad\u0001', 'bad\u2029', 123, false, {}, ['bad']]) {
        const result=compose({markerNote});
        assert.ok(result.error);
        assert.ok(!result.question);
    }
    assert.equal(compose({marker:'',markerNote:'First tip.'}).field,'marker');
    assert.ok(compose({marker:'',markerNote:''}).question);
    const item=compose({markerNote:'A small dot.'}).question;
    item.prompt=item.prompt.replace('A small dot.', 'Cell CENTER');
    assert.equal(validateLabelActivity(item),false);
});
