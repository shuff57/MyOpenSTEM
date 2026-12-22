// Verify the actual picker output using the same SQLite save and native
// scoring as the browser checks. This is not an import or verification.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {figureQuestion,newFigureField} from '../javascript/stemstudio-figure-question.js';
import {entries as books} from '../javascript/stemstudio-book-catalog.js';

const art={id:'waves',alt:'Crests are at one and five meters.'};
const base={diagram:art,title:'PRIVATE TITLE',prompt:'Complete each marked field.'};
const field=(i,type,answer)=>({...newFigureField(type),answer,pin:{x:10+18*(i%5),y:10+15*Math.floor(i/5)},
    internal:'PRIVATE DATA',approved:true,answerSeal:'PRIVATE SEAL'});
const number=field(0,'number','−0.75'),text=field(1,'string','amber'),expr=field(2,'numfunc','2*x+3');
const sample=[number,text,expr], before=JSON.stringify(sample);
let checks=0;
function exercise(rows,correct,wrong,options={}) {
    const result=figureQuestion({...base,rows,...options});
    assert.ok(result.question,result.error);
    const item=result.question;
    const fields=item.parts || [item];
    assert.equal(fields.length,rows.length);
    assert.equal(JSON.stringify(item).includes('PRIVATE DATA'),false);
    assert.ok(!fields.some(f=>f.approved || f.answerSeal));
    const attempts=[correct,wrong,[],...(rows.length>1?[correct.map((v,i)=>i?wrong[i]:v)]:[])];
    const native=JSON.parse(execFileSync(process.env.PHP_BIN||'php',['tests/stemstudio_figure_question.php','--json'],{
        input:JSON.stringify({item,attempts})}));
    assert.ok(!native.error,native.error);
    assert.deepEqual(native.item,item);
    assert.equal(native.revision,2);
    assert.deepEqual(native.scores,attempts.map((_,i)=>rows.map((r,j)=>Number(!i || i===3 && !j))));
    const points=rows.reduce((n,r)=>n+Math.round(100*r.points),0)/100;
    assert.equal(item.points,points);
    assert.ok(!/PRIVATE|amber|2\*x\+3|___/.test(native.html));
    assert.equal(native.scoredParts,rows.length);
    assert.deepEqual(fields.map(f=>f.pin),rows.map(r=>r.pin));
    checks+=attempts.length*rows.length;
}
exercise([number],['-0.750'],['-.751']);
exercise([text],['AMBER'],['amBerz'],{prompt:'Name the region ___.'});
exercise([expr],['3+2x'],['3-2x']);
exercise([{...number,tolerance:'0.05'}],['-0.70'],['-0.699']);
exercise([{...text,matchCase:true}],['amber'],['Amber']);
exercise([{...expr,variables:'x, y',answer:'x+y'}],['y+x'],['x-y']);
for (let n=2;n<=8;n++) {
    const parts=Array.from({length:n},(_,i)=>({...sample[i%3],points:i?0.1:1-(n-1)/10,
        direction:'Read mark '+(i+1)+'.',pin:{x:10+i*10,y:20+i%2*40,width:12.25}}));
    parts[0].points=Number(parts[0].points.toFixed(2));
    exercise(parts,parts.map((_,i)=>['-0.75','Amber','2*(x+1)+1'][i%3]),
        parts.map((_,i)=>['-0.76','Indigo','3*x+2'][i%3]));
}
assert.equal(JSON.stringify(sample),before);
const long=Array.from({length:26},(_,i)=>field(i,'string','term '+String.fromCharCode(65+i)));
exercise(long,long.map(r=>r.answer),long.map(r=>'other '+r.answer));

for (const [field,rows,replacement={}] of [
    ['prompt',[number],{prompt:'   '}],['alt',[number],{diagram:{...art,alt:'  '}}],
    ['image',[number],{diagram:{...art,id:'../art'}}],['image',[number],{diagram:{...art,source:'waves'}}],
    ['rows',[]],['rows',[...long,text]],['type',[...long.slice(1),number]],
    ['pin',[{...text,pin:null}]],['pin',[{...text,pin:{x:10,y:101}}]],
    ['x',[{...text,invalid:{x:'79.995'}}]],['width',[{...text,invalid:{width:'65'}}]],
    ['pin',[number,{...text,pin:{x:10.001,y:10.002}}]],['width',[{...number,pin:{...number.pin,width:60.01}}]],
    ['answer',[{...text,answer:'blue *or* red'}]],['answer',[{...text,answer:'x'.repeat(121)}]],
    ['answer',[{...number,answer:'1.3 cm'}]],['tolerance',[{...number,tolerance:'-1'}]],
    ['variables',[{...expr,variables:'x,x'}]],['variables',[{...expr,variables:'e'}]],
    ['prompt',[text],{prompt:'___ and ___'}],['prompt',[number],{prompt:'Value ___'}],
    ['points',[{...number,points:0.5}]],['points',[{...text,points:0.012},expr]],
    ['type',[{...text,type:'essay'}]]
]) assert.equal(figureQuestion({...base,rows,...replacement}).field,field);
const hidden={...art,id:'studio-'+'a'.repeat(64),source:'waves',params:{show_answers:false},
    labels:'PRIVATE BANK',bookReview:true,originalCrop:{id:'PRIVATE'}};
const saved=figureQuestion({...base,diagram:hidden,rows:sample}).question;
hidden.params.show_answers=true;
assert.equal(saved.diagram.params.show_answers,false);
assert.deepEqual(Object.keys(saved.diagram),['id','alt','source','params']);
const catalog=JSON.parse(readFileSync('img/studio/catalog.json','utf8'));
const images=new Set([...Object.keys(catalog.figures),...books.map(e=>'book-chem-11-'+e.slug),
    'native-wave','native-punnett','native-heating']);
assert.ok(images.size>=924);
for (const id of images) {
    const result=figureQuestion({...base,diagram:{id,alt:'A marked figure.'},rows:sample});
    assert.equal(result.question?.diagram.id,id);
}
console.log(images.size,'picker IDs,',checks,'native and trial input scores, boundaries and private metadata passed.');
