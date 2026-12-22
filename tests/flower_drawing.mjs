// Run with node --experimental-default-type=module --test tests/flower_drawing.mjs.
// Set VERSHION_BIN to also exercise the native geometry-diagram renderer.
import assert from 'node:assert/strict';
import test from 'node:test';
import {spawnSync} from 'node:child_process';
import {createHash} from 'node:crypto';
import {mkdtempSync,readFileSync,rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {flowerParts,flowerControls,flowerLabels,flowerHandles,flowerSpec,readFlowerDrawing}
    from '../javascript/stemstudio-flower-drawing.js';

const parts=Object.keys(flowerParts);
const defaults=Object.fromEntries(flowerControls.map(c=>[c.key,c.initial]));
const labels=Object.fromEntries(parts.map((key,i)=>[key,88+i]));
const full={settings:defaults,labels},blank={settings:defaults,labels:{}};
const positions=flowerLabels(blank);
const extremes=Array.from({length:8},(_,mask)=>({
    settings:Object.fromEntries(flowerControls.map((c,i)=>[c.key,mask&(1<<i)?c.max:c.min])),labels
}));
const geometry=value=>JSON.parse(flowerSpec(value).params.diagram);

test('An unlabeled original and every subset of printed numbers can be reopened independently',()=>{
    assert.deepEqual(parts,['petal','sepal','anther','filament','stamen','stigma','style','ovary','ovule','pistil','stem','receptacle']);
    assert.deepEqual(Object.keys(positions).sort(),parts.slice().sort());
    assert.deepEqual(geometry(blank).labels,[]);
    assert.deepEqual(geometry(blank).ellipses,[]);
    for (let mask=0;mask<(1<<parts.length);mask++) {
        const chosen=Object.fromEntries(parts.flatMap((k,i)=>mask&(1<<i)?[[k,i+1]]:[]));
        const value={settings:defaults,labels:chosen};
        const {params}=flowerSpec(value);
        const restored=readFlowerDrawing(params);
        assert.deepEqual(restored,value);
        assert.notEqual(restored.settings,defaults);
        assert.notEqual(restored.labels,chosen);
    }
    const reversed={settings:defaults,labels:Object.fromEntries(Object.entries(labels).reverse())};
    assert.deepEqual(flowerSpec(reversed),flowerSpec(full));
    const copy=flowerLabels(full);
    copy.style[0]=0;
    assert.deepEqual(flowerLabels(full),positions);
    const h=flowerHandles(full);
    h[0].x=0;
    assert.notEqual(flowerHandles(full)[0].x,0);
});

test('Visible primitives only, no part terms or grading data in the learner figure',()=>{
    for (const value of [blank,full,...extremes]) {
        const spec=flowerSpec(value);
        assert.equal(spec.source,'geometry-diagram');
        assert.ok(spec.alt.length>0 && spec.alt.length<=500);
        assert.deepEqual(Object.keys(spec.params).sort(),['diagram','font','height','width']);
        assert.ok(spec.params.diagram.length<=24000);
        assert.deepEqual(readFlowerDrawing(JSON.parse(JSON.stringify(spec.params))),value);
        assert.doesNotMatch(JSON.stringify(spec),new RegExp(parts.join('|')+'|target|answer|referenceKey|https?:|<svg','i'));
        const {nodes,labels:text,points,ellipses,paths}=geometry(value);
        assert.ok(Object.keys(nodes).length<=200);
        assert.ok(text.length+points.length+ellipses.length+paths.length<=500);
        const referenced=new Set([...paths.flatMap(p=>p.nodes),...ellipses.map(e=>e.center),
            ...points.map(p=>p.node),...text.map(t=>t.node)]);
        assert.deepEqual(referenced,new Set(Object.keys(nodes)));
        for (const [id,[x,y]] of Object.entries(nodes)) {
            assert.match(id,/^[A-Za-z0-9]{1,40}$/);
            assert.ok(x>0 && x<spec.params.width && y>0 && y<spec.params.height);
        }
        for (const {text:n,node} of text) {
            assert.match(n,/^[1-9][0-9]?$/);
            const part=parts.find(p=>value.labels[p]===Number(n));
            assert.deepEqual(nodes[node],positions[part]);
            assert.ok(ellipses.some(e=>e.center===node && e.rx>=33 && e.rx===e.ry));
        }
    }
});

test('Every integer setting moves its visible handle by the declared vector',()=>{
    const initial=flowerHandles(full);
    assert.equal(initial.length,3);
    for (const c of flowerControls) {
        const origin=initial.find(h=>h.key===c.key);
        assert.equal(c.step,1);
        assert.ok(origin.dx || origin.dy);
        for (let n=c.min;n<=c.max;n+=c.step) {
            const value={settings:{...defaults,[c.key]:n},labels};
            const point=flowerHandles(value).find(h=>h.key===c.key);
            assert.equal(point.x,origin.x+(n-c.initial)*origin.dx);
            assert.equal(point.y,origin.y+(n-c.initial)*origin.dy);
            const {nodes,paths}=geometry(value);
            assert.ok(paths.some(p=>p.nodes.some(id=>nodes[id][0]===point.x && nodes[id][1]===point.y)));
            assert.deepEqual(readFlowerDrawing(flowerSpec(value).params),value);
            assert.deepEqual(flowerLabels(value),positions);
        }
    }
});

function distance([x,y],[[a,b],[c,d]]) {
    const t=Math.max(0,Math.min(1,((x-a)*(c-a)+(y-b)*(d-b))/((c-a)**2+(d-b)**2)));
    return Math.hypot(x-a-t*(c-a),y-b-t*(d-b));
}
function cross([a,b],[c,d],[x,y]) {
    return (c-a)*(y-b)-(d-b)*(x-a);
}
function clearance([a,b],[c,d]) {
    if (cross(a,b,c)*cross(a,b,d)<0 && cross(c,d,a)*cross(c,d,b)<0) return 0;
    return Math.min(distance(a,[c,d]),distance(b,[c,d]),distance(c,[a,b]),distance(d,[a,b]));
}

test('Leader lines stay clear of other numbers and branches through all extrema',()=>{
    for (const [x,y] of Object.values(positions)) {
        assert.ok(x>=40 && x<=780 && y>=40 && y<=740);
        for (const [other,xy] of Object.entries(positions)) {
            if (xy[0]===x && xy[1]===y) continue;
            assert.ok(Math.hypot(xy[0]-x,xy[1]-y)>85,other);
        }
    }
    for (const {settings} of [full,...extremes]) {
        const seen=[];
        for (const key of parts) {
            const g=geometry({settings,labels:{[key]:1}});
            const ink=g.labels[0].color;
            const tips=g.points.filter(p=>p.color===ink).map(p=>p.node);
            const segments=[];
            for (const p of g.paths.filter(p=>p.color===ink)) {
                for (let i=1;i<p.nodes.length;i++) segments.push([p.nodes[i-1],p.nodes[i]]);
            }
            assert.equal(tips.length,key==='stamen'?2:key==='pistil'?3:1);
            for (const tip of tips) assert.ok(segments.flat().includes(tip));
            const here=segments.map(pair=>pair.map(id=>g.nodes[id]));
            for (const segment of here) {
                for (const [other,xy] of Object.entries(positions)) {
                    if (other!==key) assert.ok(distance(xy,segment)>44,key+' line near '+other);
                }
                for (const other of seen) assert.ok(clearance(segment,other)>15,key+' overlaps a different line');
            }
            seen.push(...here);
        }
    }
});

test('Unexpected settings, duplicate or ambiguous labels and unrelated geometry are refused',()=>{
    const extra=Object.create({title:'other'});
    for (const value of [null,{},[],undefined,{settings:defaults},{settings:{},labels},
        {...full,privateKey:1},{...full,settings:{...defaults,zoom:2}},
        ...[[],extra,null,{unknown:2},{constructor:1},{style:1,pistil:1},
            JSON.parse('{"__proto__":3}'),{[Symbol()]:1}].map(labels=>({settings:defaults,labels})),
        ...[0,100,-1,2.5,NaN,Infinity,'2',true,null,[1],{},undefined].map(n=>({settings:defaults,labels:{style:n}}))
    ]) {
        assert.throws(()=>flowerSpec(value));
        assert.throws(()=>flowerHandles(value));
        assert.throws(()=>flowerLabels(value));
    }
    for (const {key,min,max} of flowerControls) {
        for (const x of [min-1,max+1,min+.5,String(min),true,null,Infinity,NaN]) {
            assert.throws(()=>flowerSpec({settings:{...defaults,[key]:x},labels}));
        }
    }
    const p=flowerSpec(full).params;
    for (const q of [null,{},[],full,{...p,width:900},{...p,height:'780'},{...p,font:'Serif'},
        {...p,key:'private'},...[null,'{','{}','[]',' '.repeat(24001),{},[],0].map(diagram=>({...p,diagram}))]) {
        assert.equal(readFlowerDrawing(q),null);
    }
    for (const edit of [
        g=>g.paths[0].width++,g=>g.nodes.n0[0]++,g=>g.nodes.n2[0]++,g=>g.ellipses.pop(),
        g=>g.points.pop(),g=>g.labels.push(g.labels[0]),g=>g.labels[0].text='00',
        g=>g.labels[0].text=g.labels[1].text,g=>g.secret='unexpected',g=>g.nodes.other=[1,2]
    ]) {
        const g=JSON.parse(p.diagram);
        edit(g);
        assert.equal(readFlowerDrawing({...p,diagram:JSON.stringify(g)}),null);
    }
});

if (process.env.VERSHION_BIN) test('Native PNGs differ for every extreme and each single step',()=>{
    const dir=mkdtempSync(join(tmpdir(),'flower-drawing-'));
    const seen=new Set();
    try {
        for (const value of [blank,full,...extremes,...flowerControls.map(c=>({
            settings:{...defaults,[c.key]:c.initial+1},labels
        }))]) {
            const {params,source}=flowerSpec(value);
            const out=join(dir,'render-'+seen.size+'.png');
            const render=spawnSync(process.env.VERSHION_BIN,[],{timeout:15000,encoding:'utf8',env:{
                PATH:process.env.PATH,HOME:dir,XDG_DATA_HOME:dir,TMPDIR:dir,
                VERSHION_RENDER_FIG:source,VERSHION_FIG_PARAMS:JSON.stringify(params),VERSHION_OUT:out
            }});
            assert.equal(render.status,0,String(render.error || render.stderr));
            const bytes=readFileSync(out);
            assert.equal(bytes.subarray(0,8).toString('hex'),'89504e470d0a1a0a');
            const w=bytes.readUInt32BE(16),h=bytes.readUInt32BE(20);
            assert.ok(w>=params.width && h>=params.height);
            assert.equal(w*params.height,h*params.width);
            const hash=createHash('sha256').update(bytes).digest('hex');
            assert.ok(!seen.has(hash));
            seen.add(hash);
        }
        assert.equal(seen.size,13);
    } finally {
        rmSync(dir,{recursive:true,force:true});
    }
});
