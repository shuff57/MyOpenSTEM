import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import test from 'node:test';
import {pageReference} from '../javascript/stemstudio-review.js';

test('Only a visible, unique text coordinate resolves an imported label citation',()=>{
    const grid='Drum | Lid | Mass (g)\nBay | Dark blue | 17\nDeck | Green | 26';
    const times='Time (s) | Tone\n0.5 | Soft\n1 | Loud';
    const ask='From the chart, give the lid for Bay.';
    const label={kind:'label',box:[]},value={kind:'value',box:[]};
    const single=(prompt,field=label)=>({type:'string',prompt,responseLayout:{fields:[field]}});
    const pair=(prompt,a,b)=>({type:'multipart',prompt,parts:[{prompt:a},{prompt:b}],responseLayout:{fields:[value,label]}});
    const together='Use the table to answer both parts.\n'+grid;
    const cases=[
        [pair(together,'Read the mass for Deck.','State the lid for Bay.'),null],
        [pair(together,'Read the mass for Deck.','Copy the lid listed for Bay: ___'),null],
        [single('Tube | Concentration (mg/mL)\nOne | 0.5\nTwo | 2\nRead the table to find the concentration at One.',value),null],
        [single(grid+'\nUse the chart to find the sum of the masses at Bay and Bay.',value),'local'],
        [pair(together.replace('Bay','Deck'),'Read the mass for Deck.','State the lid for Bay.'),'local'],
        [pair(together,'Read the mass for Deck.','State the lid for Dock.'),'local'],
        [pair(together,'Read the mass for Deck.','Use the graph to state the lid for Bay.'),'local'],
        [pair(together,'Read the mass for Bay.','Use the table to state the lid for Deck.'),null],
        [pair(together.replace('Green','Use the graph'),'Read the mass for Bay.','State the lid for Bay.'),'local'],
        [pair(together.replace('both parts','the following questions'),'Read the mass for Bay.','State the lid for Deck.'),null],
        [single(grid+'\n'+ask),null],
        [single(times+'\nFrom the table, give the tone at 0.5 s.'),null],
        [single(times+'\n0.50 | Low\nFrom the table, give the tone at 0.5 s.'),'local'],
        [single(ask+'\r\n'+grid+'\r\n___'),null],
        [single(grid+'\n2) State the lid at Deck using the table. ___'),null],
        [single(grid+'\nUse the chart to find the lid for Bay. ___'),null],
        [single(grid.replace('Bay','01').replace('Deck','1')+'\n'+ask.replace('Bay','01')),null],
        [pair(grid,'Read the mass for Deck.',ask),null],
        [pair('Read each part carefully.',grid+'\nRead the mass for Deck.',ask),null],
        [{...pair('',ask,grid+'\nRead the mass for Deck.'),responseLayout:{fields:[label,value]}},'local',0],
        [single(grid+'\n'+ask,value),'local'],
        [single(grid.replace('Green','DARK BLUE')+'\n'+ask),'local'],
        [single(grid.replace('Deck','Bay')+'\n'+ask),'local'],
        [single(grid.replace('Lid | Mass (g)','Lid | Lid')+'\n'+ask),'local'],
        [single(grid.replace('17','___')+'\n'+ask),'local'],
        [single(grid.replace('17','Use the diagram.')+'\n'+ask),'local'],
        [single(grid+'\n'+ask+' Use the diagram.'),'local'],
        [single(grid+'\n'+ask.replace('chart','chart 3')),'local'],
        [single(grid+'\n'+ask.replace('chart','graph')),'local'],
        [single(grid+'\n'+ask.replace('Bay','Top')),'local'],
        [single(grid+'\n'+ask.replace('lid','mass')),null], // Numeric source remains visible.
        [single(grid+'\n'+ask+' Refer to page 7.'),'external'],
        [single(grid+'\n'+grid+'\n'+ask),'local'],
        [single(ask),'local']
    ];
    const items=cases.map(([q])=>({worksheetImport:true,sourcePage:1,...q}));
    const program="require_once 'includes/worksheetresponseplan.php';"+
        "echo json_encode(array_map('stemStudioPageReferenceKind',json_decode(stream_get_contents(STDIN),true)));";
    const server=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['-r',program],{input:JSON.stringify(items)}));
    for (const [i,q] of items.entries()) {
        const [,expected,part]=cases[i];
        const before=structuredClone(q);
        const ref=pageReference(q);
        assert.equal(server[i],expected,'PHP '+q.prompt);
        assert.equal(ref ? (ref.local?'local':'external') : null,expected,'JS '+q.prompt);
        assert.equal(ref?.part,part);
        assert.deepEqual(q,before);
    }
});
