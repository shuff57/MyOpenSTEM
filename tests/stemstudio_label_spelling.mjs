// Offline companion to stemstudio_label_spelling.php.
import test from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {runInNewContext} from 'node:vm';
import {nativeAnswer,labelQuestion,missingBankLabels,validateLabelActivity} from '../javascript/stemstudio-label-activity.js';
import {labelContextProblems} from '../javascript/stemstudio-label-context.js';

const equivalent=[['K+','K⁺'],['Na⁺','Na+'],['Cl⁻','Cl-'],['Cl−','Cl⁻'],['π','pi'],['β-actin','beta-actin'],['H₂O','H_2O']];
const different=[['Nucleus','νcleus'],['Epidermis','Eπdermis'],['Stimulus','Stiμlus'],
    ['μm','mum'],['Na⁺','Na⁻'],['H₂O','H2O'],['100','0100']];
const row=(name,x)=>({name,x,y:50,points:1});

test('Word bank coverage and distractors follow the new diagram comparison',()=>{
    assert.deepEqual(missingBankLabels([{type:'string',blankanswer:'μm'}],'Μm'),[1]);
    assert.deepEqual(missingBankLabels([{type:'string',blankanswer:'μm'}],'μM'),[]);
    for (const [primary,other] of [...equivalent,...different]) {
        const same=equivalent.some(([a,b])=>a===primary && b===other);
        const opts={id:'cell-diagram',alt:'Numbered markers.',prompt:'Identify each position.',
            rows:[row(primary,30),row('Leaf',70)],bank:true};
        const q=labelQuestion(opts).question;
        assert.ok(validateLabelActivity(q));
        assert.equal(q.parts[0].blankanswer,primary);
        assert.equal(nativeAnswer(primary).toUpperCase()===nativeAnswer(other).toUpperCase(),same);
        assert.deepEqual(missingBankLabels(q.parts,other+', Leaf'),same?[]:[1]);
        assert.equal(!!labelQuestion({...opts,extra:other}).error,same);
        assert.equal(!!labelQuestion({...opts,rows:[row(primary,30),row(other,70)]}).error,same);
    }
});

test('Conflict holds use the same key grammar as the compiler for both diagram and plain fields',()=>{
    const php="require 'includes/worksheetlabelcontext.php';"+
        "$sets=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);"+
        "echo json_encode(array_map(fn($pair)=>array_keys(stemStudioLabelContextProblems($pair)),$sets));";
    const rows=[],expected=[];
    for (const [a,b,same,diagram] of [
        ...equivalent.map(pair=>[...pair,true,true]),...different.map(pair=>[...pair,false,true]),
        ['μm','Μm',false,true],['μm','μM',true,true],['μm','Μm',true,false],
        ['Na⁺','Na+',false,false],['Nucleus','νcleus',true,false]
    ]) {
        const pair=[a,b].map(blankanswer=>({type:'string',points:1,worksheetImport:true,
            prompt:'Name the part in the diagram. Label 1: ___',blankanswer,
            ...diagram?{diagram:{id:'cell-diagram',alt:'Marked drawing.'}}:{figure:'wave'}}));
        rows.push(pair);
        expected.push(same?[]:[0,1]);
        assert.deepEqual(Array.from(labelContextProblems(pair).keys()),expected.at(-1));
    }
    const native=execFileSync(process.env.PHP_BIN||'php',['-d','allow_url_fopen=0','-r',php],{
        cwd:new URL('..',import.meta.url),input:JSON.stringify(rows)});
    assert.deepEqual(JSON.parse(native),expected);
});

test('Native student preparation preserves raw label spellings before scoring',()=>{
    const helpers=readFileSync(new URL('../javascript/AMhelpers2.js',import.meta.url),'utf8');
    const source=helpers.match(/^function preSubmitString\(.*?^\}/sm)[0];
    const params={qtype:'string',calcformat:'figurelabel'};
    const prepare=runInNewContext(source+'\npreSubmitString',{allParams:{0:params,1000:params}});
    for (const term of [...equivalent.flat(),...different.flat()]) {
        for (const id of ['qn0','qn1000']) assert.equal(prepare(id,term),term);
    }
});

test('Only an explicit alternate on the same pin accepts both micro spellings',()=>{
    for (const [name,alt1] of [['μm','µm'],['µm','μm']]) {
        const plain={id:'cell-diagram',alt:'Two numbered markers.',prompt:'Identify each position.',
            rows:[row(name,30),row('Leaf',70)],bank:true,order:['Leaf',name]};
        const opts={...plain,rows:[{...plain.rows[0],alt1},plain.rows[1]]};
        for (const [model,allow] of [[plain,false],[opts,true]]) {
            const {question:item}=labelQuestion(model);
            assert.ok(validateLabelActivity(item));
            assert.equal(item.parts[0].blankalt1,allow?alt1:undefined);
            assert.equal(item.diagram.labels,'Leaf, '+name);
            assert.deepEqual(missingBankLabels(item.parts,alt1+', Leaf'),allow?[]:[1]);
            const attempts=[[[name,'Leaf'],[alt1,'Leaf'],['mum',name],['Μm',alt1]]];
            const [result]=JSON.parse(execFileSync(process.env.PHP_BIN||'php',
                ['-d','allow_url_fopen=0','tests/fixtures/stemstudio/label-layout.php'],{
                    cwd:new URL('..',import.meta.url),input:JSON.stringify({item,layouts:[[]],attempts})}));
            assert.deepEqual(result.native,[[1,1],[Number(allow),1],[0,0],[0,0]]);
            assert.deepEqual(result.trial,result.native);
            for (const key of [name,alt1]) {
                for (const leak of [{prompt:'Find '+key},{alt:'Marker 1 is '+key},{extra:key},
                        {rows:[model.rows[0],{...model.rows[1],alt2:key}]}]) {
                    assert.ok(labelQuestion({...model,...leak}).error);
                }
            }
        }
        assert.ok(labelQuestion({...opts,rows:[{...opts.rows[0],alt2:alt1},opts.rows[1]]}).error);
        assert.ok(labelQuestion({...opts,rows:[{...opts.rows[0],name:'Unit',alt2:name},opts.rows[1]]}).question);
    }
    for (const [name,alt1] of [...equivalent,['μm','μM']]) {
        assert.ok(labelQuestion({id:'cell-diagram',alt:'Two numbered markers.',prompt:'Identify each position.',
            rows:[{...row(name,30),alt1},row('Leaf',70)]}).error);
    }
});
