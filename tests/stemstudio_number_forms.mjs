// The student box must not call an imported field's accepted spelling a format
// error, and hand-authored boxes keep their warnings. Run: node tests/stemstudio_number_forms.mjs
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

const source=readFileSync(new URL('../javascript/AMhelpers2.js',import.meta.url),'utf8');
const piece=(name,next)=>source.slice(source.indexOf('function '+name+'('),source.indexOf('function '+next+'('));
// The general numeric hint uses jQuery to list unwanted characters. These
// cases exercise the presence of the warning, independently of its markup.
const $=()=>({text:value=>({html:()=>value})});
$.each=(values,visit)=>values.forEach((value,index)=>visit(index,value));
const context={_:s=>s,commasep:true,$};
vm.createContext(context);
vm.runInContext(piece('isWorksheetNumberForm','processNumber')+piece('processNumber','processCalculated'),context);
const warning=(value,format)=>context.processNumber(value,format).err;

let checks=0;
for (const [format,quiet,loud] of [
    // The hint never says which axis or which name a field wants.
    ['studioform=yint',['(0, 4)','(4, 0)','y = 4','b=4','4'],['y = four','(0, 4','53degree','4/1','w = 4']],
    ['studioform=slope;frac',['m = -1','-1/1','Slope = 2'],['(0, 4)','x = 1','1/2/3']],
    ['studioform=name:w;angle',['53degree','53 degrees','w = 53','w = 53degree'],['x = 53','W = 53','53degreeC','(0, 53)']],
    // "six" and the counted noun "students", encoded in the token.
    ['studioform=words;noun:73747564656e7473',['six','Six.','68 students','six students','68 Students'],
        ['68 dogs','students','6:1','68students','sixty students']],
    // A column that counts squares, and an angle the directions name.
    ['studioform=noun:73717561726573;noun:737175617265',['10 squares','1 square'],['10 boxes','10 m','10squares']],
    ['studioform=angle',['58degree','58 degrees','58 deg'],['58 radians','58degreeC']],
    ['studioform=angle;vertex:K',['∠K = 58°','m∠K=58degree','m ∠ K = 58'],['∠J=58°','∠k=58','58 radians','K = 58']],
    ['studioform=angle;vertex:ABC',['m∠ABC = 75°'],['m∠ACB=75','∠B=75','∠ABC=75° C']],
    ['studioform=ratio',['5:1','5 : 1','5 to 1'],['1:5','five:1','5:2']],
    // A box whose unit is printed on the page also takes it typed.
    ['studioform=unit',['5','5 cm','5cm','5 centimeters','-2.5 m/s^2','$5','25%','5 kg'],['cm 5','five cm','1 1/2 cm']],
    ['',[' 4 '],['(0, 4)','y = 4','53degree','-1/1','six','68 students','5:1']],
]) {
    for (const value of quiet) { assert.equal(warning(value,format),'',format+' '+value); ++checks; }
    for (const value of loud) { assert.notEqual(warning(value,format),'',format+' '+value); ++checks; }
}
// The files students load are built from the same rule.
const unitRule=source.match(/has\('unit'\) && (\/.*?\/)\.test\(str\)/)[1];
for (const name of ['AMhelpers2_min.js','assess2_min.js']) {
    assert.ok(readFileSync(new URL('../javascript/'+name,import.meta.url),'utf8').includes(unitRule.slice(1,40)),
        name+' was not rebuilt'); ++checks;
}
console.log(checks+' imported number format hint checks passed');
