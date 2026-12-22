// Exercise the real assessment entry parameters, preparation and both
// grading routes on fresh diagrams. Use the legacy path as a control.
import {test} from 'node:test';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import {runInNewContext} from 'node:vm';
import assert from 'node:assert/strict';
import {figureQuestion,newFigureField} from '../javascript/stemstudio-figure-question.js';

const cwd=fileURLToPath(new URL('../',import.meta.url));
const source=readFileSync(new URL('../javascript/AMhelpers2.js',import.meta.url),'utf8');
const math=readFileSync(new URL('../javascript/mathjs.js',import.meta.url),'utf8');
const body=['normalizemathunicode','preSubmitString','AMnumfuncPrepVar','escapeRegExp'].map(name=>{
    const block=source.match(new RegExp('^function '+name+'\\(.*?^\\}', 'sm'));
    assert.ok(block,name);
    return block[0];
}).join('\n');
const prepare=allParams=>runInNewContext([math,source.match(/^var greekletters = .*$/m)[0],body,'preSubmitString'].join('\n'),{allParams});
const pin=(x,key,points=2)=>({type:'string',pin:{x,y:30},points,prompt:'___',
    blankanswer:key,casesensitive:'1'});
const base={title:'Reading a diagram',diagram:{id:'waves',alt:'A wave on a grid.'},points:2};
const pair=(left,right)=>({...base,type:'multipart',prompt:'Label each mark.',
    parts:[pin(21,left,.01),pin(69,right,1.99)]});
function run(item,attempts=[]) {
    const result=JSON.parse(execFileSync(process.env.PHP_BIN||'php',['tests/stemstudio_figure_question.php','--json'],
        {cwd,input:JSON.stringify({item,attempts,withParams:true})}));
    assert.equal(result.error,undefined);
    return result;
}
function check(item,rows,expected) {
    const {params,names}=run(item);
    const submit=prepare(params);
    const saved=rows.map(row=>row.map((value,i)=>submit(names[i],value)));
    assert.deepEqual(saved,rows);
    const {earned}=run(item,saved);
    assert.deepEqual(earned,expected);
}

test('pasted symbols and alternate answers earn precisely their pinned shares',()=>{
    const item=pair('2 × 4','±v');
    item.parts[0].blankalt1='2 by 4';
    check(item,[['2 × 4','±v'],['2 * 4','+-v'],['2 × 4','+-v'],['2 * 4','±v'],
        [' 2\u00a0×\u20094','\u00a0±v '],['2\tby 4','±v'],['2 BY 4','±V'],['2by 4','±v']],
        [2,0,.01,1.99,2,2,0,1.99]);
    // A Greek prefix inside a word is literal unless the teacher supplies an alternate.
    const units=pair('μmol','ϕ symbol');
    const answers=[['μmol','ϕ symbol'],['mumol','phi symbol'],['μmol','φ symbol'],['µmol','ϕ symbol']];
    check(units,answers,[2,0,.01,1.99]);
    units.parts[0].blankalt1='mumol';
    units.parts[0].blankalt2='µmol';
    check(units,answers,[2,.01,.01,2]);
    check(pair('H₂O','β'),[['H₂O','β'],['H_2O','beta'],['H2O','Beta']],[2,2,0]);
});

test('a single text pin preserves symbols, while existing strings keep their math preparation',()=>{
    check({...base,...pin(40,'±v')},[['±v'],['+-v'],['±V']],[2,0,0]);
    const legacy=prepare({0:{qtype:'string'},1:{qtype:'number',calcformat:'figurelabel'}});
    assert.equal(legacy('qn0',' 2 × 4, ±v '),'2 * 4, +-v');
    assert.equal(legacy('qn1',' 2 × 4 '),'2 * 4');
});

// Move one label below, then all answers below, then put them back.
// Each revision starts from the previous saved draft in the PHP fixture.
function layouts(item,below,typed,submitted,scores) {
    const run=attempts=>JSON.parse(execFileSync(process.env.PHP_BIN||'php',['tests/fixtures/stemstudio/label-layout.php'],
        {cwd,input:JSON.stringify({item,layouts:below,attempts})}));
    const attempts=run().map(({params},step)=>{
        const submit=prepare(params);
        const values=typed.map(row=>row.map((value,i)=>{
            const id=item.parts?1000+i:0;
            const type=(item.parts||[item])[i].type;
            assert.equal(params[id].qtype,type);
            assert.equal(params[id].calcformat==='figurelabel',!!item.diagram && type==='string',
                'answer '+(i+1)+' at revision '+(step+2));
            return submit('qn'+id,value);
        }));
        assert.deepEqual(values,submitted);
        return values;
    });
    assert.equal(attempts.length,below.length);
    for (const {trial,native} of run(attempts)) {
        assert.deepEqual(trial,scores);
        assert.deepEqual(native,scores);
    }
}

test('moving labels preserves the teacher and student scores in a mixed picker question',()=>{
    const rows=['number','string','numfunc','string'].map((type,i)=>({
        ...newFigureField(type),answer:['-4','±v','2*x','2 × 4'][i],pin:{x:15+23*i,y:30},matchCase:true
    }));
    const {question}=figureQuestion({...base,prompt:'Complete each field.',rows});
    const incorrect=['4','+-v','-2*x','2 * 4'];
    const partial=['-4','±V','x+x','2 × 4'];
    layouts(question,[[],[1],[0,1,2,3],[]],
        [['−4','±v','2 × x','2 × 4'],incorrect,partial],
        [['-4','±v','2 * x','2 × 4'],incorrect,partial],
        [[1,1,1,1],[0,0,0,0],[1,0,1,1]]);
});

test('an imported diagram retains the text key and its alternate below the image',()=>{
    const item={...pair('ϕ','2 × 4'),worksheetImport:true,approved:false,sourceLabel:'Page 1'};
    item.parts[1].blankalt1='2 by 4';
    const rows=[['ϕ','2 × 4'],['phi','2 * 4'],['ϕ','2\tby 4']];
    layouts(item,[[],[1],[0,1],[]],rows,rows,[[1,1],[0,0],[1,1]]);
});

test('single diagram labels keep their symbols while ordinary text retains math conversion',()=>{
    const rows=[['±v'],['+-v']];
    layouts({...base,...pin(40,'±v'),prompt:'Enter the missing label ___.'},[[],[0],[]],rows,rows,[[1],[0]]);
    const text={type:'string',prompt:'Enter the product ___',points:1,blankanswer:'2 * 4'};
    layouts(text,[[]],[['2 × 4'],['3 × 4']],[['2 * 4'],['3 * 4']],[[1],[0]]);
});
