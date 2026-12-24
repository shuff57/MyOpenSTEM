import test from 'node:test';
import assert from 'node:assert/strict';
import {specimenFor,specimenRecipe} from '../javascript/stemstudio-specimen-copy.js';
import {specimenParts} from '../javascript/stemstudio-specimen.js';

test('Match by anatomy and ignore worksheet numbering',()=>{
    for (const type of ['flower3d','plantcell']) {
        for (const [id,name] of Object.entries(specimenParts(type))) {
            const result=specimenRecipe(type,' '+name.toUpperCase()+'.');
            assert.deepEqual(result.targets,[id]);
            assert.ok(result.prompt && result.functionPrompt);
        }
        for (const ref of ['1','p2','1: anther','Petal or sepal','Flower','stem','unknown','stigma. stigma',null,{},'constructor']) {
            assert.equal(specimenRecipe(type,ref),undefined);
        }
    }
    const stamen=specimenRecipe('flower3d','Stamen');
    assert.deepEqual(stamen.targets,['anther','filament']);
    stamen.targets.pop();
    assert.equal(specimenRecipe('flower3d','Stamen').targets.length,2);
    assert.deepEqual(specimenRecipe('flower3d','Pistil (carpel)').targets,['stigma','style','ovary']);
    assert.equal(specimenRecipe('plantcell','Pistil'),undefined);
    assert.equal(specimenRecipe('flower3d','Nucleus'),undefined);
});
test('Offer a general model only where the question names one',()=>{
    const q={type:'essay',worksheetImport:true,diagram:{id:'drawing'},prompt:'Identify two flower parts.'};
    assert.equal(specimenFor(q),'flower3d');
    assert.equal(specimenFor({...q,prompt:'Label this plant cell.'}),'plantcell');
    for (const change of [{prompt:'Find the number of cells in the leaf.'},{prompt:'Flower or plant cell?'},
        {prompt:'Find the missing angle.'},{prompt:null},{type:'figurepoints'},{type:'table'},{diagram:{}},
        {worksheetImport:false},{variants:'A|B'},{qid:55},{rubric:'Justify the classification.'}]) {
        assert.equal(specimenFor({...q,...change}),undefined);
    }
});
