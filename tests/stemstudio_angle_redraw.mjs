import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';
import test from 'node:test';
import {angleDrawing,angleAnswerChange,angleRedrawSpec,angleRedrawKeyCheck} from '../javascript/stemstudio-angle-redraw.js';

const crop={id:'studio-'+'a'.repeat(64),alt:'A private description y = 72°'};
const essay={worksheetImport:true,type:'essay',prompt:'Find the missing angle y.',referenceKey:'y = 72°',diagram:crop};
const numeric={worksheetImport:true,type:'number',prompt:'Find y.',number:'72',diagram:crop};
const initial={kind:'right',variable:'y',givens:[18],position:1,start:0,clockwise:false};
const saved=spec=>({...spec,id:'studio-'+'b'.repeat(64),originalCrop:crop});

test('Only a named single unknown qualifies. No relationship or givens are guessed.',()=>{
    assert.deepEqual(angleDrawing(essay),{variable:'y',key:72,crop});
    assert.deepEqual(angleDrawing({...essay,prompt:'Exam question: Calculate the value of \\(y\\).'}),angleDrawing(essay));
    assert.equal(angleDrawing(numeric),undefined);
    assert.deepEqual(angleDrawing(numeric,true),angleDrawing(essay));
    assert.deepEqual(angleDrawing({...numeric,prompt:'Find y.\nGive the angle in degrees as a number without the degree sign.'}),angleDrawing(essay));
    for (const [prefix,requiredKind] of [['The outer angle is a right angle.','right'],['The angles form a right angle.','right'],
        ['The angles lie on a straight line.','straight'],['The angles meet around a point.','point']]) {
        const prompt=prefix+' Find y.\nGive the angle in degrees as a number without the degree sign.';
        assert.deepEqual(angleDrawing({...numeric,prompt}),{...angleDrawing(essay),requiredKind});
    }
    for (const [phrase,requiredKind,requiredCount] of [
        ['two angles form a right angle','right',2],['3 angles form a right angle','right',3],
        ['THREE angles lie on a straight line','straight',3],['four angles form a straight line','straight',4],
        ['4 angles meet around a point','point',4]
    ]) {
        const prompt='The '+phrase+'. Find y.';
        assert.deepEqual(angleDrawing({...essay,prompt}),{...angleDrawing(essay),requiredKind,requiredCount});
        assert.deepEqual(angleDrawing({...numeric,prompt}),angleDrawing({...essay,prompt}));
    }
    for (const change of [
        {worksheetImport:false},{type:'multipart'},{parts:[]},{variants:'1,2'},{qid:7},{figure:'native'},
        {prompt:'Find angles y and z.'},{prompt:'Find y in the triangle.'},{prompt:'Calculate the area of y.'},
        {prompt:'The five angles meet around a point. Find y.'},{prompt:'The 1 angles form a right angle. Find y.'},
        {prompt:'Find y. Show your work.'},{prompt:'Solve ∠ABC.'},{prompt:'Find the missing length y.'},
        {referenceKey:'x = 72°'},{referenceKey:'72° or 73°'},{referenceKey:'72'},
        {referenceKey:'72.01°'},{referenceKey:'360°'},{referenceKey:'0°'},{referenceKey:['72°']},
        {diagram:null},{diagram:{...crop,source:'triangle'}},{diagram:{...crop,markup:{}}},
        {diagram:{...crop,labels:'x, y'}},{diagram:{...crop,id:'other'}},{diagram:{...crop,originalCrop:crop}}
    ]) assert.equal(angleDrawing({...essay,...change},true),undefined,JSON.stringify(change));
    for (const change of [{units:'rad'},{number:'1e2'},{number:72.001},{number:'72°'},
        {number:['72']},{number:-1},{number:360},{referenceKey:'y = 71°'}])
        assert.equal(angleDrawing({...numeric,...change},true),undefined,JSON.stringify(change));
});

test('Corrections are private proposals with the original type and a single named unknown',()=>{
    for (const blank of [undefined,null,'','  ']) {
        const text={...essay,referenceKey:blank};
        const number={...numeric,number:blank};
        assert.deepEqual(angleDrawing(text),{variable:'y',key:null,crop});
        assert.deepEqual(angleDrawing(number,true),angleDrawing(text));
        assert.equal(angleDrawing(number),undefined);
        assert.deepEqual(angleAnswerChange(text,72),{referenceKey:'y = 72°'});
        assert.deepEqual(angleAnswerChange(number,72),{number:'72'});
        assert.equal(text.referenceKey,blank);
        assert.equal(number.number,blank);
    }
    assert.deepEqual(angleAnswerChange({...numeric,referenceKey:'72 degrees'},72.5),{referenceKey:'y = 72.5°',number:'72.5'});
    assert.deepEqual(angleAnswerChange({...numeric,tolerance:'0.2',points:3,pin:{x:55,y:35}},71.5),{number:'71.5'});
    assert.equal(angleAnswerChange({...numeric,number:'',referenceKey:'72°'},73),undefined);
    for (const value of [0,72,NaN,360,-1,0.01,'71',null,undefined]) assert.equal(angleAnswerChange(essay,value),undefined);
    for (const change of [{referenceKey:'z = 72°'},{referenceKey:'72° or 73°'},{referenceKey:false},
        {rubric:'Give partial credit.'},{hintNotes:'Revisit.'},{sketch:{}},{variants:'x = 1'},{parts:[]},
        {type:'number',number:'0'},{type:'number',number:'72',units:'rad'},{type:'number',number:'72',sigfigs:1},
        {prompt:'Find the angles y and z.'},{type:'number',number:'73'}])
        assert.equal(angleAnswerChange({...essay,...change},71),undefined);
});

test('A native angle label hides the answer. Student text never inherits the crop alt.',()=>{
    const {spec,missing}=angleRedrawSpec(initial);
    assert.equal(missing,72);
    assert.equal(spec.source,'geometry-diagram');
    assert.equal(Object.hasOwn(spec,'missing'),false);
    assert.doesNotMatch(spec.alt,/72|private|answer/i);
    const drawing=JSON.parse(spec.params.diagram);
    assert.deepEqual(drawing.angles.map(a=>a.label),['18°','y°',undefined]);
    assert.equal(drawing.angles.at(-1).right,true);
    assert.deepEqual(Object.keys(drawing),['nodes','segments','angles']);
    assert.equal(drawing.angles[1].arcs,1);
    assert.equal(drawing.angles[0].arcs,0);
    assert.equal(angleRedrawSpec({...initial,givens:[18.4,20.9]}).missing,50.7);
    for (const change of [
        {kind:''},{kind:'triangle'},{kind:'__proto__'},{kind:'toString'},{kind:'other'},
        {givens:[]},{givens:new Array(2)},{givens:[12,12,12,12]},{givens:[0]},{givens:[-3]},
        {givens:[90]},{givens:[50,40]},{givens:[89.9]},{givens:[0.2]},{givens:[12.33]},
        {givens:[NaN]},{givens:[Infinity]},{givens:['18']},{givens:[null]},
        {kind:'point',givens:[180]},{kind:'point',givens:[120,60]},
        {variable:'72'},{variable:'x='},{variable:'<b>'},{variable:'π'},{position:-1},{position:2},
        {start:-1},{start:8},{start:1.1},{clockwise:'false'}
    ]) assert.throws(()=>angleRedrawSpec({...initial,...change}),Error,JSON.stringify(change));
});

test('Only an explicitly marked given becomes a right-angle square',()=>{
    const settings={...initial,kind:'straight',givens:['square',18]};
    const {spec,missing}=angleRedrawSpec(settings);
    const numeric90=angleRedrawSpec({...settings,givens:[90,18]});
    assert.equal(missing,72);
    assert.equal(numeric90.missing,72);
    const {angles}=JSON.parse(spec.params.diagram);
    assert.deepEqual(angles[0],{vertex:'worksheetAngle',from:'ray0',to:'ray1',right:true,radius:23,color:'#20364b'});
    assert.deepEqual(angles.map(a=>a.label),[undefined,'y°','18°']);
    assert.match(spec.alt,/a right angle marked with a square, y°, 18°\.$/);
    assert.doesNotMatch(spec.alt,/72|90/);
    assert.match(numeric90.spec.alt,/90°, y°, 18°\.$/);
    assert.equal(JSON.parse(numeric90.spec.params.diagram).angles[0].right,undefined);
    assert.deepEqual(angleDrawing({...essay,diagram:saved(spec)}).settings,settings);
    for (const givens of [['square','square'],['square',90],['square',0],['square',90.1],
        ['square','18'],['SQUARE',18],[{right:true},18]]) assert.throws(()=>angleRedrawSpec({...settings,givens}));
    assert.throws(()=>angleRedrawSpec({...initial,givens:['square']}));
    const same=angleRedrawSpec({...settings,givens:['square']});
    assert.equal(same.missing,90);
    assert.deepEqual(JSON.parse(same.spec.params.diagram).angles.map(a=>a.label),[undefined,'y°']);
    for (const change of [{label:'90°'},{label:'y°'},{arcs:1},{from:'ray2'},{radius:2},{right:false}]) {
        const g=JSON.parse(spec.params.diagram);
        Object.assign(g.angles[0],change);
        const edited=saved({...spec,params:{...spec.params,diagram:JSON.stringify(g)}});
        assert.equal(angleDrawing({...essay,diagram:edited}),undefined);
    }
});

test('Round-trip every orientation, unknown position and order through the independent PHP check',()=>{
    const examples=[];
    for (const [kind,givens] of [['right',[18]],['right',[34.6,22.1]],['straight',[104]],
        ['straight',[20,40,50]],['point',[127,68]],['point',[60]],['point',[238]],
        ['point',[80.4,115.2,98.3]],['right',[45]],['straight',[83,17]],['straight',[130,40]],
        ['straight',['square']],['straight',['square',18]],['straight',[18,'square']],
        ['straight',[27,'square',31]],['straight',[27,31,'square']],['straight',[90,36]],
        ['point',['square']],['point',[68,'square']],['point',['square',38,'square']],
        ['point',['square','square','square']]]) {
        for (let start=0;start<8;start++) for (const clockwise of [false,true]) for (let position=0;position<=givens.length;position++) {
            const settings={kind,givens,variable:'y',position,start,clockwise};
            const {spec,missing}=angleRedrawSpec(settings);
            const item=clockwise?{...essay,referenceKey:'y = '+missing+'°',diagram:saved(spec)}:
                {...numeric,number:String(missing),diagram:saved(spec)};
            const result=angleDrawing(item);
            assert.deepEqual(result.settings,settings);
            assert.equal(result.missing,missing);
            const {width,height,diagram}=spec.params;
            assert.ok(width>=100 && width<=1600 && height>=100 && height<=1600);
            const {angles,nodes,segments}=JSON.parse(diagram);
            assert.ok(angles[position].label==='y°' && angles[position].reflex===(missing>180));
            assert.equal(segments.length,givens.length+(kind==='point'?1:2));
            for (const [x,y] of Object.values(nodes)) assert.ok(x>0 && x<width && y>0 && y<height);
            const evidence={right:'square',straight:'line',point:'full-turn'}[kind];
            examples.push({item,settings:{...settings,evidence}});
            if (!start && !position) {
                const relationship={right:'form a right angle',straight:'lie on a straight line',point:'meet around a point'}[kind];
                const n=givens.length+1;
                const prompt='The '+[null,null,'two','three','four'][n]+' angles '+relationship+'. '+item.prompt;
                const counted={...item,prompt};
                assert.equal(angleDrawing(counted).requiredCount,n);
                examples.push({item:counted,settings:{...settings,evidence:'printed'}});
            }
        }
    }
    const file=fileURLToPath(new URL('./stemstudio_angle_redraw.php',import.meta.url));
    const check=spawnSync(process.env.PHP_BIN||'php',[file,'--generated'],{input:JSON.stringify(examples),encoding:'utf8'});
    assert.equal(check.status,0,check.error?.message || check.stderr);
    assert.equal(check.stdout.trim(),examples.length+' generated drawings checked');
});

test('Guard grading without overwriting teacher descriptions or custom diagrams',()=>{
    const item={...essay,diagram:saved(angleRedrawSpec(initial).spec)};
    const listeners={},approval={},note={};
    const card={addEventListener(event,fn){ listeners[event]=fn; }};
    angleRedrawKeyCheck({card,item,approval,node:()=>({...note,set textContent(value){ note.text=value; },setAttribute(){}})});
    assert.equal(approval.disabled,false);
    item.referenceKey='y = 70°';
    listeners.input();
    assert.equal(approval.disabled,true);
    assert.match(note.text,/72°.*70°/);
    item.referenceKey='y = 72°';
    listeners.input();
    assert.equal(approval.disabled,false);
    item.prompt='The angles lie on a straight line. Find y.';
    listeners.input();
    assert.equal(approval.disabled,true);
    assert.match(note.text,/conflicts/);
    item.prompt='The three angles form a right angle. Find y.';
    listeners.input();
    assert.equal(approval.disabled,true);
    assert.match(note.text,/specifies 3 angles/);
    item.prompt='The 2 angles form a right angle. Find y.';
    listeners.input();
    assert.equal(approval.disabled,false);
    item.prompt=essay.prompt;
    item.diagram.alt='My description';
    assert.equal(angleDrawing(item),undefined);
    listeners.input();
    assert.equal(approval.disabled,false);
    item.diagram.alt=angleRedrawSpec(initial).spec.alt;
    const changed=JSON.parse(item.diagram.params.diagram);
    changed.segments[0].color='#008800';
    changed.segments[0].width=4;
    item.diagram.params.diagram=JSON.stringify(changed);
    listeners['studio-edit']();
    assert.equal(approval.disabled,false);
    assert.equal(angleDrawing(item),undefined);
    changed.nodes.ray1[0]+=1;
    item.diagram.params.diagram=JSON.stringify(changed);
    listeners['studio-edit']();
    assert.equal(approval.disabled,true);
    assert.equal(angleDrawing(item),undefined);
});
