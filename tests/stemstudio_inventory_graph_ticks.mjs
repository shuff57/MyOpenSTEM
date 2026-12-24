// Offline inventory input only. The reopened editor still uses ordinary
// numeric bounds, which must reproduce the exact submitted graph.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import test from 'node:test';
import {graphSpec,graphDrawing} from '../javascript/stemstudio-graph-redraw-model.js';

function importGraphs(rows) {
    return JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['tests/stemstudio_inventory_graph.php','--parity'],
        {cwd:new URL('../',import.meta.url),input:JSON.stringify(rows),encoding:'utf8'}));
}

const reading={
    x:{label:'Elapsed time (min)',tickLabels:[0,5,10,15,20,25,30],divisions:10},
    y:{label:'Temperature (°C)',tickLabels:['−1','-0.5','0','0.5','1','1.5','2'],divisions:5},
    title:'Room temperature trial',grid:true,markers:true,
    points:[{x:0,y:-0.8},{x:7.5,y:-0.1},{x:17,y:1.4,guide:'both'},{x:30,y:1.4}]
};

test('printed scales preserve fractional readings, signed labels and every small grid space',()=>{
    const clock={...reading,x:{label:'Time',clockLabels:['09:00','09:15','09:30'],divisions:3},
        points:[{x:'09:00',y:-0.8},{x:'09:15',y:-0.1},{x:'09:30',y:1.4}]};
    const results=importGraphs([reading,clock]);
    const numeric={label:reading.x.label,min:0,max:30,step:5,divisions:10};
    const y={label:reading.y.label,min:-1,max:2,step:0.5,divisions:5};
    const crop={id:'studio-'+'a'.repeat(64),alt:'Synthetic thermometer chart'};
    for (const [i,row] of [reading,clock].entries()) {
        const expected=graphSpec({...row,x:i===0?numeric:clock.x,y});
        const {source,params,alt}=expected;
        assert.deepEqual(results[i],{id:source,params,alt});
        const diagram={source,params,alt,id:'studio-'+'b'.repeat(64),originalCrop:crop};
        const reopened=graphDrawing({worksheetImport:true,diagram});
        assert.deepEqual(reopened.crop,crop);
        assert.deepEqual(graphSpec(reopened.model),expected);
    }
    const {nodes,labels}=JSON.parse(results[0].params.diagram);
    assert.deepEqual(nodes.p1,[nodes.x15[0],nodes.y9[1]]);
    assert.deepEqual(nodes.p2,[nodes.x34[0],nodes.y24[1]]);
    assert.deepEqual(labels.filter(l=>l.node?.startsWith('y')).map(l=>l.text),['−1','−0.5','0','0.5','1','1.5','2']);
});

test('inconsistent printed scales and speculative metadata keep the scan',()=>{
    const axis=patch=>({...reading,x:{...reading.x,...patch}});
    const invalid=[axis({min:0,max:30,step:5}),axis({step:5}),axis({divisions:undefined}),
        axis({divisions:3}),axis({answer:7.5}),axis({tail:1}),axis({clockLabels:['09:00','09:30']}),
        {...reading,grid:false},axis({tickLabels:[0,5,10,15,20,25]})];
    for (const tickLabels of [[],[0],null,'0,15,30',{left:0,right:30},[0,5,15,20,25,30],[0,15,15,30],
        [30,15,0],[0,14.999,30],[0,15.0001,30],[0,'15.0',30],[0,'15 min',30],[0,null,30],
        [0,true,30],[0,{answer:15},30],[0,'1.5e1',30],[-50000,50000],Array.from({length:22},(_,i)=>2*i)])
        invalid.push(axis({tickLabels}));
    assert.deepEqual(importGraphs(invalid),invalid.map(()=>null));
});
