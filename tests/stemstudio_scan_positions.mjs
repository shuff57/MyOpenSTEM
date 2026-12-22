import assert from 'node:assert/strict';
import {worksheetPins} from '../javascript/stemstudio-pins.js';
import {reorderLayout} from '../javascript/stemstudio-shared-blank.js';

const base={type:'multipart',worksheetImport:true,diagram:{id:'original'},
    parts:[{type:'essay'},{type:'number'},{type:'string'},{type:'numfunc'}],
    responseLayout:{cropId:'original',owner:0,figureBox:[100,100,900,900],fields:[
        {kind:'written',box:[]},{kind:'value',box:[170,200,330,300]},
        {kind:'label',box:[705,700,795,800]},{kind:'value',box:[]}
    ]}};
const original=structuredClone(base);
const left={x:18.75,y:18.75,width:20},right={x:81.25,y:81.25};
assert.deepEqual(worksheetPins(base),[null,left,right,null]);
assert.deepEqual(base,original);
for (const change of [
    q=>delete q.worksheetImport,q=>q.diagram.id='other',q=>q.diagram.source='redraw',
    q=>delete q.responseLayout.cropId,q=>q.parts[1].pin={x:1,y:2},q=>q.parts.splice(2,1),
    q=>q.responseLayout.fields[1].box=['170',200,330,300],q=>q.responseLayout.fields[2].box=[200,210,300,310],
    q=>q.responseLayout.fields[1].box=[80,90,270,380],q=>q.responseLayout.fields[2].box=[600,600,600,700],
    q=>q.responseLayout.owner=1,q=>q.responseLayout.owner=2,q=>q.responseLayout.owner=8,
    q=>q.responseLayout.figureBox=[500,0,400,100],q=>q.responseLayout.fields[1].box=undefined
]) {
    const item=structuredClone(base);
    change(item);
    assert.equal(worksheetPins(item),undefined,change.toString());
}
base.responseLayout.fields[2].box=[];
base.responseLayout.owner=2;
assert.deepEqual(worksheetPins(base),[null,left,null,null]);
reorderLayout(base,1,3);
[base.parts[1],base.parts[3]]=[base.parts[3],base.parts[1]];
assert.deepEqual(worksheetPins(base),[null,null,null,left]);
assert.equal(base.responseLayout.owner,4);
base.parts[3].type='essay';
assert.equal(worksheetPins(base),undefined);
console.log('Original crop, typed positions, subset, ownership, malformed boxes and reorder checks passed');
