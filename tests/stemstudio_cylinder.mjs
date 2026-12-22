import assert from 'node:assert/strict';
import test from 'node:test';
import {cylinderInterval,cylinderControls} from '../javascript/stemstudio-cylinder.js';
const item={worksheetImport:true,type:'number',diagram:{source:'geometry-diagram'},
    prompt:'Determine the value for the minor grids on the cylinder.\n\nb)'};
const drawing={nodes:{bottom:[20,300],top:[20,20]},
    labels:[0,1,2].map(i=>({text:String(i),at:[140,306-i*100]})),
    scales:[{from:'bottom',to:'top',labels:'none',start:0,end:2.8,major:1,medium:1,minor:0.2}]};
test('ignore other operations, fixed images and teacher-created questions',()=>{
    for (const patch of [{prompt:'Read the volume.'},{prompt:item.prompt+' Find the difference.'},
        {worksheetImport:false},{type:'essay'},{diagram:{id:'block-diagram'}}])
        assert.equal(cylinderInterval({...item,...patch},drawing),undefined);
});
test('ambiguous scales and incompatible spacing require review',()=>{
    for (const patch of [{level:0},{fill:'#000000'},{labels:'tick_end'},{minor:0.3},{minor:0.0001},
        {medium:0.5},{major:2},{label_every:0.1},{minor:1},{minor:0},{start:1},{end:1.99}])
        assert.ok(cylinderInterval(item,{...drawing,scales:[{...drawing.scales[0],...patch}]}).error);
    for (const patch of [{scales:[]},{scales:[...drawing.scales,...drawing.scales]},{labels:[]},
        {labels:[{text:'0'},{text:1},{text:'2'}]},{labels:[{text:'0'},{text:'1.0'},{text:'2.2'}]}])
        assert.ok(cylinderInterval(item,{...drawing,...patch}).error);
    assert.ok(cylinderInterval({...item,variants:'x'},drawing).error);
});
test('changing subdivisions preserves major and medium ticks, labels and partial end',()=>{
    for (const [major,medium,minor] of [[1,1,0.2],[10,5,1]]) {
        const original={nodes:drawing.nodes,labels:drawing.labels.map((label,i)=>({...label,text:String(i*major)})),
            scales:[{from:'bottom',to:'top',labels:'none',start:0,end:2.8*major,minor,medium,major}]};
        const edited=structuredClone(original);
        let select,choices,writes=0;
        cylinderControls({item,drawing:edited,node:()=>({style:{},setAttribute(){}}),write:()=>writes++,
            field:(_,label,value,change,options)=>{ select=change; choices=options.choices; }});
        assert.equal(writes,0);
        for (const [choice,value] of Object.entries(choices)) {
            select(choice);
            assert.deepEqual(edited,{...original,scales:[{...original.scales[0],minor:Number(value)}]});
            assert.equal(cylinderInterval(item,edited).minor,Number(value));
        }
        assert.ok(writes>=2);
        assert.ok(!Object.values(choices).includes('2') || major!==10);
    }
});

test('text baselines follow the three major marks and endpoints remain vertical',()=>{
    assert.equal(cylinderInterval(item,drawing).minor,0.2);
    const moved=structuredClone(drawing);
    for (const top of [[25,20],[20,160],[20,330],[20,'20'],null]) {
        moved.nodes.top=top;
        assert.ok(cylinderInterval(item,moved).error);
    }
    moved.nodes.top=[20,20];
    moved.labels[0]={node:'bottom',text:'0',offset:[120,6]};
    assert.equal(cylinderInterval(item,moved).minor,0.2);
    moved.labels[1].offset=[0,1.2];
    assert.equal(cylinderInterval(item,moved).minor,0.2);
    moved.labels[1].offset=[0,3];
    assert.ok(cylinderInterval(item,moved).error);
});
