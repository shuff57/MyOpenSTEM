// Generate candidate edits from the same visible controls as Studio.
// Run with the optional --renderer mode of stemstudio_catalog_roundtrip.php.
import {readFileSync} from 'node:fs';
import {figureControlVisible,prepareFigureCatalog} from '../javascript/stemstudio-figure-controls.js';
import {studentEdits} from '../javascript/stemstudio-figure-preview.js';

const {figures}=JSON.parse(readFileSync(new URL('../img/studio/catalog.json',import.meta.url)));
prepareFigureCatalog(figures);
const edits={};
for (const [source,[,,,definitions]] of Object.entries(figures)) {
    if (!Object.keys(definitions).length) continue;
    const initial=Object.fromEntries(Object.entries(definitions).map(([name,def])=>[name,def[3]]));
    const attempts=[];
    const student=studentEdits(source,definitions);
    if (process.argv.includes('--student-copies')) {
        if (Object.keys(student).length) edits[source]=student;
        continue;
    }
    if (Object.keys(student).length) attempts.push(student);
    for (const [name,[title,type,range,value]] of Object.entries(definitions)) {
        if (!figureControlVisible(source,name,initial) || /show_answers|^answer$/.test(name)) continue;
        let next;
        if (type==='bool') next=!value;
        else if (type==='choice') next=range.split(' | ').find(v=>v!==value && !/answers?/i.test(v));
        else if (type==='color') next=value==='#b21742'?'#247b37':'#b21742';
        else if (type==='integer' || type==='number') {
            const [lo,hi]=range.split('..').map(Number);
            const step=type==='integer'?1:Math.min(1,(hi-lo)/5);
            next=value+step<=hi?value+step:value-step>=lo?value-step:undefined;
        } else if (type==='text' && /title|label|caption/i.test(title)) next='Trial';
        if (next!==undefined && next!==value) attempts.push({[name]:next});
    }
    edits[source]=attempts.slice(0,12);
}
process.stdout.write(JSON.stringify(edits));
