// Run against the actual native parser as well as the standalone book player.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import '../assessment/libs/figuresegments.js';

const {parse,encode,valid}=globalThis.FigureSegments;
const x={label:'Time (s)',min:0,max:10,step:1,divisions:2};
const y={label:'Height (m)',min:-2,max:2,step:0.5,divisions:2};
const vertices=[[0,-2],[0.5,0],[1,0],[8,0.25],[10,2]];
const graph={mode:'segments',pick:'many',x,y,vertices};
const many={labels:'ZKAPD',graph};
const one={...many,graph:{...graph,pick:'one'}};
const dense={labels:'ABCDEFGHIJKLMNOP'.slice(0,12),graph:{...graph,
    x:{...x,min:-99999.999,max:-99999.959,step:0.002},
    vertices:Array.from({length:12},(_,i)=>[(-99999999+i)/1000,0])}};
const change=patch=>({...many,graph:{...graph,...patch}});
const badModels=[
    ...['ZKAAD','ZKA!D','ZKApD','ZKAP','ZKAPD\n','ZKAṔD',null,17].map(labels=>({...many,labels})),
    ...[{mode:'plot'},{pick:'two'},{connect:true},{targets:[[1,1]]},{vertices:null},
        {x:{...x,label:'  '}},{y:{...y,max:2.25}},{x:{...x,step:'1'}},{x:{...x,min:-11}},
        {y:{...y,divisions:3}},{y:{...y,extra:1}},{x:{...x,label:'a'.repeat(27)}},
        {x:{...x,label:'\u200B'}},{x:{...x,label:'<span>'}},{x:{...x,label:'a\nb'}},
        {x:{...x,max:100000}},{x:{...x,step:0}},{x:{...x,divisions:5}},{x:null}].map(change),
    ...[[0.5,0],[0,-1],[1.1,0],[1,-2.25],[1,2.25],[1,0.125],[1,0.25001],['1',1],
        [1,2,3],null,false,[1]].map(pair=>change({vertices:vertices.map((v,i)=>i===2?pair:v)})),
    change({vertices:vertices.slice(1)}),
    {labels:'AB',graph:{...graph,vertices:vertices.slice(0,2)}},
    {labels:'ABCDEFGHIJKLM',graph:{...graph,vertices:Array.from({length:13},(_,i)=>[i/2,0])}}
];
const goodModels=[many,one,dense,change({x:{...x,label:'  Daily\u00a0\u00a0distance  '}})];
for (const m of goodModels) assert.equal(valid(m),true,JSON.stringify(m));
for (const m of badModels) {
    assert.equal(valid(m),false,JSON.stringify(m));
    assert.equal(parse('ZK',m),null);
    assert.equal(encode([],m),null);
}
assert.equal(valid(null),false);
assert.equal(valid(change({vertices:[[0,0],[1,0],[2,NaN],[3,1],[4,0]]})),false);
assert.equal(encode([2,1],many),'ZK,KA');
assert.equal(encode([2,1],one),null);
for (const bad of [null,'ZK',1,[-1],[0],['1'],[1,1],[1,5],[1.01],[null],Array(1)]) {
    assert.equal(encode(bad,many),null);
}

const cases=[];
const check=(text,want)=>{cases.push([text,want]);};
check('',[]);
check('   \n\t\r',[]);
check('DZ',null);
check('kz',[1]);
check('Dp, kz, ak',[1,2,4]);
check('KZ, pA',[1,3]);
check('  pd,Ap ,Ka,Zk ',[1,2,3,4]);
for (const c of [' ','\r','\t','\n','\v','\f','\u00A0','\u1680','\u2009','\u200B','\u2028','\u2029',
    '\u202F','\u205F','\u3000','\uFEFF']) {
    check(c,[]);
    check(c+'Ka'+c,[2]);
    check(c+'Zk'+c+','+c+'Ap'+c,[1,3]);
    check('Z'+c+'k',null);
}
for (const c of ['\0','\x08','\x0e','\u0085','\u200C','\u200D','\u2060','\u202E','\u00ad']) {
    check(c+'ZK',null);
    check('ZK'+c+',KA',null);
}
for (const text of [null,0,false,[],{},'K','ZK,','KZ,KZ','ZK,kz','aK,Pd,ka','ZK,,KA','ZK KA','ZK;KA',
    ',KA','ZK-PD','BA','KK','AKPD','ZP','ZK','KA','ＫＡ','ZK\0',' ZK, 1','ZK\nPD','K A','K/A']) check(text,null);
check(' '.repeat(198)+'ZK',[1]);
check(' '.repeat(199)+'ZK',null);
check('\u200B'.repeat(66)+'ZK',[1]);
check('\u200B'.repeat(66)+'ZK ',null);
for (const [text,want] of cases) {
    assert.deepEqual(parse(text,many),want,JSON.stringify(text));
    assert.deepEqual(parse(text,one),want?.length>1?null:want,JSON.stringify(text));
}

// Every possible subset of the longest graph, even if selected in reverse.
for (let mask=0;mask<2048;mask++) {
    const chosen=Array.from({length:11},(_,i)=>i+1).filter(n=>mask&(1<<(n-1)));
    const input=Object.freeze([...chosen].reverse());
    const canonical=chosen.map(n=>dense.labels.slice(n-1,n+1)).join(',');
    assert.equal(encode(input,dense),canonical);
    assert.deepEqual(parse(canonical,dense),chosen);
    assert.deepEqual(parse([...canonical].reverse().join('').toLowerCase(),dense),chosen);
}

const models=[...goodModels,...badModels],raw=cases.map(([t])=>t);
const native=JSON.parse(execFileSync(process.env.PHP_BIN||'php',['-r',String.raw`
    require "assessment/libs/figuresegments.php";
    [$models,$texts]=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    echo json_encode([
        array_map(fn($m)=>figuresegmentsmodel($m["labels"],$m["graph"])!==null,$models),
        array_map(fn($t)=>figuresegmentsparse($t,"ZKAPD","many"),$texts),
        array_map(fn($t)=>figuresegmentsparse($t,"ZKAPD","one"),$texts)
    ],JSON_THROW_ON_ERROR);`],{cwd:new URL('..',import.meta.url),input:JSON.stringify([models,raw])}));
assert.deepEqual(native,[models.map(valid),raw.map(t=>parse(t,many)),raw.map(t=>parse(t,one))]);
console.log(models.length,'models,',2*raw.length,'answer cases matched native grading, 2048 subsets round-tripped');
