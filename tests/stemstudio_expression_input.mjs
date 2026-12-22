// Offline. Run with node --test tests/stemstudio_expression_input.mjs.
import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import {runInNewContext} from 'node:vm';

const cwd=fileURLToPath(new URL('../',import.meta.url));
const read=path=>readFileSync(cwd+path,'utf8');
const source=read('javascript/AMhelpers2.js');
const code=[read('mathquill/AMtoMQ.js'),read('javascript/mathjs.js'),
    source.match(/^var greekletters = .*$/m)[0],
    ...['toMQwVars','fromMQwText','mqfillinRestoreSelects','toggleMQfillins','preSubmitString',
        'AMnumfuncPrepVar','normalizemathunicode','escapeRegExp','processByType'].map(name=>{
        const block=source.match(new RegExp('^function '+name+'\\(.*?^\\}', 'sm'));
        assert.ok(block,name);
        return block[0];
    }),
    '({fromMQwText, toMQwVars, MQtoAM, toggleMQfillins, preSubmitString, processByType})'
].join('\n');
const editor=(allParams,env={})=>runInNewContext(code,{allParams,...env});
const expr={qtype:'numfunc',vars:['x'],calcformat:''};
const label={qtype:'string',calcformat:'figurelabel'};

test('the fraction or decimal scorer receives each digit and separator unchanged',()=>{
    const exact={qtype:'calculated',calcformat:'fracordec,studioexact'};
    const {preSubmitString,MQtoAM,processByType}=editor({0:exact,1:{qtype:'calculated',calcformat:'fracordec'}});
    assert.deepEqual({...processByType(0)},{str:'',dispvalstr:'',submitstr:''});
    for (const value of ['1\t2','1 2','0.\t5','0.5','-1/-2','−3⁄6','(2)/(4)','+.5','1/2,',
            MQtoAM('\\frac{1}{2}'),MQtoAM('-\\frac{1}{2}'),MQtoAM('\\frac{-1}{2}')]) {
        assert.equal(preSubmitString('qn0',value),value);
    }
    assert.equal(preSubmitString('qn0',' '.repeat(30001)).length,30000);
    assert.equal(preSubmitString('qn1','1\t2'),'12');
});

test('only a complete multiplication command in an expression becomes a product',()=>{
    const params={0:expr,1000:label,1001:expr,1002:{qtype:'number'},1003:{qtype:'chemeqn'}};
    const {fromMQwText:convert,MQtoAM}=editor(params);
    const formula='x^{2}-6\\times x+9';
    for (const id of ['mqinput-qn0','mqinput-qn1001','qn1001']) {
        assert.equal(convert(formula,id),MQtoAM('x^{2}-6\\cdot x+9'));
        assert.equal(convert('x\\times2\\times3',id),'x*2*3');
        for (const unchanged of ['xx','2xx','x x','2\\timesx','2\\timesNew','2\\\\times x','x\\cdot x'])
            assert.equal(convert(unchanged,id),MQtoAM(unchanged),unchanged);
    }
    for (const id of [undefined,'','qn1000','mqinput-qn1000','mqinput-qn1002','mqinput-qn1003',
        'mqinput-qn9','qn0-val','mqinput-qn1001-0','qs0','other-qn0'])
        assert.equal(convert(formula,id),MQtoAM(formula),String(id));
    delete params[0];
    assert.equal(convert(formula,'mqinput-qn0'),MQtoAM(formula));
});

test('student submissions and raw teacher trials agree on mixed expression and literal pins',()=>{
    const item={type:'multipart',points:3,prompt:'Enter the expression and the printed label.',
        diagram:{id:'waves',alt:'A wave on a grid.'},parts:[
            {type:'numfunc',points:2,prompt:'Expression',variables:'x',expression:'x^2-6x+9',pin:{x:22,y:25}},
            {type:'string',points:1,prompt:'Label ___',blankanswer:'2 × 4',casesensitive:'1',pin:{x:68,y:25}}
        ]};
    const run=rows=>JSON.parse(execFileSync(process.env.PHP_BIN||'php',['tests/fixtures/stemstudio/label-layout.php'],
        {cwd,input:JSON.stringify({item,layouts:[[]],attempts:[rows]})}))[0];
    const {params}=run([]);
    const {fromMQwText:convert,preSubmitString:submit}=editor(params);
    const raw=[['x²−6×x+9','2 × 4'],['9−6✕x+x²','2 * 4'],['x^(2)-6*x+9','2 ✕ 4'],
        ['x²+6×x+9','2 × 4'],['x²−6xx+9','2 × 4']];
    const expected=[[1,1],[1,0],[1,0],[0,1],[0,1]];
    const typed=raw.map(row=>row.map((s,i)=>submit('qn'+(1000+i),s)));
    assert.deepEqual(typed[0],['x^2-6*x+9','2 × 4']);
    assert.deepEqual(typed[1],['9-6*x+x^2','2 * 4']);
    assert.deepEqual(run(raw).trial,expected);
    assert.deepEqual(run(typed).native,expected);
    const mq=['x^{2}-6\\times x+9','9+x^{2}-6\\cdot x','x^2+6\\times x+9','x^2-6xx+9'];
    const submitted=mq.map(tex=>[submit('qn1000',convert(tex,'mqinput-qn1000')),'2 × 4']);
    assert.deepEqual(run(submitted).native,[[1,1],[1,1],[0,1],[0,1]]);
});

test('embedded MathQuill fields use their own part after a disabled field',()=>{
    const fields=[1000,1001,1002].map((n,i)=>({
        id:'qn'+n,disabled:i===0,value:'',className:'',style:{},hasAttribute:()=>true,getAttribute:()=>''
    }));
    const find=id=>fields.find(f=>f.id===id);
    const holder={getAttribute:()=>fields.map((f,i)=>'innertmpfield('+i+')').join('+')};
    const root={getElementsByClassName:cls=>[cls==='mqfillin-alt'?holder:{}]};
    const innerFields=[1,2].map(()=>({
        __controller:{container:{className:'',setAttribute(){},style:{}}},
        config(c){this.edit=c.handlers.edit;},latex:()=> '6\\times x'
    }));
    function $(el) {
        return {find:selector=>$(selector),hide(){},show(){},length:0,first(){return this;},next(){return this;},
            each(fn){if (el==='.mqinnerfillin') fn(0,root);},closest:()=>({attr:()=> 'questionwrap0'}),
            val(v){find(el.slice(1)).value=v;return this;},trigger(){}};
    }
    const {toggleMQfillins,MQtoAM}=editor({1000:label,1001:expr,1002:label},{
        $,document:{getElementById:find},MQ:{StaticMath:()=>({innerFields})},
        MQeditor:{makeMQconfig:()=>({handlers:{}}),attachEditor(){}},imathasAssess:{syntaxCheckMQ(){}}
    });
    toggleMQfillins(true);
    for (const field of innerFields) field.edit(field);
    assert.deepEqual(fields.map(f=>f.value),['',MQtoAM('6\\cdot x'),MQtoAM('6\\times x')]);
});
