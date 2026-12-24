// Run from the repository root with PHP_BIN set if necessary. Both the
// importer and the teacher review screen use these original synthetic cards.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import test from 'node:test';
import {pageReference} from '../javascript/stemstudio-review.js';

const readings='Station | Depth (m)\nMarsh | 4\nInlet | 8';
const paired='Time (h) | Sensor count\n0 | 12\n1 | 17\n2 | 11';
const lookup='From the chart, find the depth at Inlet.';
const value={kind:'value',box:[]},draw={kind:'drawing',box:[]};
const one=prompt=>({prompt,type:'number',responseLayout:{fields:[value]}});
const parts=(prompt,first,second,kind=value)=>({prompt,type:'multipart',parts:[{prompt:first},{prompt:second}],
    responseLayout:{fields:[kind,value]}});
const embedded={type:'table',table:{rows:[['Station','Depth (m)','Change'],['Marsh','4',{answer:'1'}],['Inlet','8',{answer:'4'}]]}};
const tests=[
    [one(readings+'\n'+lookup),null],
    [one(lookup+'\n'+readings),null],
    [one(readings.replaceAll('\n','\r\n')+'\r\nUse the table to report the depth for Marsh.'),null],
    [parts(readings,'Give the first depth.',lookup),null],
    [parts('Read the log.',readings+'\nGive the first depth.',lookup),null],
    [parts('Read the log.',lookup,readings+'\nGive the first depth.'),'local',0],
    [parts(paired,'Use the chart to find the sensor count at 1 h.',
        'Use the table to find the difference between the counts at 2 h and 0 h.'),null],
    [one(paired+'\nUse the chart to find the sensor count at 1 s.'),'local'],
    [{...embedded,prompt:lookup},null],
    [{...embedded,prompt:'From the chart, find the change at Inlet.'},'local'],
    [{...embedded,prompt:'Read the graph to find the depth at Inlet.'},'local'],
    [one(readings+'\n'+lookup.replace('depth','flow')),'local'],
    [one(readings+'\n'+lookup.replace('Inlet','Dock')),'local'],
    [one(readings+'\n'+lookup.replace('chart','bar chart')),'local'],
    [one(readings+'\n'+lookup.replace('chart','chart 2')),'local'],
    [one(readings+'\n'+lookup+' Refer to page 4.'),'external'],
    [one(readings+'\n'+lookup+' Use the map above. Refer to the diagram.'),'local'],
    [one(readings+'\nTomorrow\n'+readings.replace('8','6')+'\n'+lookup),'local'],
    [one(readings+'\nInlet | 9\n'+lookup),'local'],
    [one(readings.replace('8','___')+'\n'+lookup),'local'],
    [one(readings.replace('8','8 | 7')+'\n'+lookup),'local'],
    [one('Based on the table, give the largest reading.'),'local'],
    [one('What speed does the graph show for the final lap?'),'local'],
    [one('Use the graph you just drew to find the peak.'),'local'],
    [parts('The points are (1,3) and (2,5).','Plot the graph.','Use the graph you just drew to find the slope.',draw),null],
    [parts('The points are (1,3) and (2,5).','Use the graph you just drew to find the slope.','Plot the graph.'),'local',0],
    [parts('Counts are 2, 4 and 3.','Make a bar chart.','What difference does the chart show between the first two?',draw),null],
    [parts('Count marked tiles.','Draw a line graph.','Use the bar chart to find the maximum.',draw),'local',1],
    [one('Use the graph of y = 3x + 2 to find y at x = 1.'),null],
    [one('Six sheets of graph paper cost 18 coins. Find the cost of one.'),null],
];
test('Table lookups require visible, unambiguous data in scope in PHP and review',()=>{
    const items=tests.map(([card])=>({worksheetImport:true,sourcePage:2,...card}));
    const program="require_once 'includes/worksheetresponseplan.php';"+
        "echo json_encode(array_map('stemStudioPageReferenceKind',json_decode(stream_get_contents(STDIN),true)));";
    const server=JSON.parse(execFileSync(process.env.PHP_BIN || 'php',['-r',program],{input:JSON.stringify(items)}));
    for (const [i,q] of items.entries()) {
        const [,expected,part]=tests[i];
        const ref=pageReference(q);
        assert.equal(server[i],expected,'PHP '+JSON.stringify(q));
        assert.equal(ref ? (ref.local?'local':'external') : null,expected,'JS '+JSON.stringify(q));
        assert.equal(ref?.part,part,'Review focus '+JSON.stringify(q));
    }
});
