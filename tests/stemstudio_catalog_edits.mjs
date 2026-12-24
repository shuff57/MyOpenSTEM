// Private subprocess of stemstudio_catalog_edits.py. Exercise the same editor,
// visibility, change handler, validation and save payload as a teacher, with a
// local DOM adapter. No source text or settings belong on the public console.
import {readFileSync} from 'node:fs';
import {isDeepStrictEqual as same} from 'node:util';
import {builder} from '../javascript/stemstudio-builder.js';
import {figureControlVisible,prepareFigureCatalog} from '../javascript/stemstudio-figure-controls.js';
import {readFigureSpec,studentEdits} from '../javascript/stemstudio-figure-preview.js';

const {figures}=JSON.parse(readFileSync(new URL('../img/studio/catalog.json',import.meta.url)));
prepareFigureCatalog(figures);
globalThis.document={activeElement:null};
// Exercise the review focus callback after a material edit. This Node
// fixture has no active browser element or display refresh loop.
globalThis.document.body=null;
globalThis.requestAnimationFrame=fn=>setImmediate(fn);
globalThis.fetch=async url=>{
    if (!url.startsWith('/img/studio/catalog.json?')) throw Error();
    // The editor appends the textbook shelves to each fetched catalog.
    return {ok:true,json:async()=>({figures:{...figures},sections:[]})};
};

function alternate(kind,range,value,label) {
    if (kind==='bool') return !value;
    if (kind==='choice') return range.split(' | ').find(v=>v!==value && !/answers?/i.test(v));
    if (kind==='color') return value==='#b21742'?'#247b37':'#b21742';
    if (kind==='integer' || kind==='number') {
        const [min,max]=range.split('..').map(Number);
        const step=kind==='integer'?1:Math.min(1,(max-min)/5);
        if (value+step<=max) return value+step;
        if (value-step>=min) return value-step;
    }
    if (kind==='text' && /title|label|caption|name/i.test(label)) return value==='Trial'?'Example':'Trial';
}

// Use the parameter group and its index, not a label-keyed map: labels can
// repeat in a single drawing. Each candidate starts from an independent copy.
async function openEditor(spec) {
    const item=structuredClone(spec.question ?? {type:'essay',diagram:{
        source:spec.id,params:spec.params,id:'studio-'+'0'.repeat(64)}});
    const figure=item.diagram;
    if (!/^studio-[0-9a-f]{64}$/.test(figure.id) || figure.source!==spec.id || !same(figure.params,spec.params) ||
        ['markup','bookRecipe','pdfDrawing','pdfObjects'].some(key=>Object.hasOwn(figure,key))) throw Error();
    const savedLayout=structuredClone([item.responseLayout,item.pin,item.parts?.map(part=>part.pin),figure.allowPartialPins]);
    const groups=new Map(),quick=new Map();
    let apply,advanced,output,changed=false;
    const node=(tag,text,parentElement=null)=>Object.assign(new EventTarget(),{dataset:{},style:{},parentElement,
        contains(target) {
            for (let el=target;el;el=el.parentElement) if (el===this) return true;
            return false;
        },
        appendChild(){},append(){},replaceChildren(){},after(){},
        setAttribute(){},removeAttribute(){},closest(){return null;},querySelector(){return null;},focus(){}});
    const editor=builder({
        root:Object.assign(new EventTarget(),{dataset:{engine:'1',root:''},querySelector:()=>({})}),
        state:{draft:{questions:[item]}},byId:node,node,
        field(parent,label,value,change) {
            const input=Object.assign(node(),{label,value,change,parentElement:{}});
            if (parent.className==='studio-geometry' ||
                (parent.className==='studio-fields studio-params' && label==='Diagram label 1'))
                quick.set(label,input);
            if (parent.className==='studio-fields studio-params') {
                if (!groups.has(parent)) groups.set(parent,[]);
                groups.get(parent).push(input);
            }
            return input;
        },
        button(label,parent,click) {
            if (label==='Apply figure changes') apply=click;
            if (label==='Advanced geometry') advanced=click;
            return node();
        },
        run:(_,fn)=>fn(),api:async(action,payload)=>{
            if (action!=='renderFigure' || payload.preview) throw Error();
            output=structuredClone(payload);
            return {id:'studio-'+'1'.repeat(64)};
        },
        invalidateDraft:()=>{changed=true;},message:()=>{}
    });
    editor.figureEditor(item,Object.assign(node(),{isConnected:true}));
    if (advanced) await advanced();
    await new Promise(resolve=>setImmediate(resolve));
    const definitions=Object.values(figures[spec.id][3]);
    const inputs=[...groups.values()].find(group=>group.length===definitions.length &&
        group.every((input,i)=>input.label===definitions[i][0]));
    if (!inputs || !apply) throw Error();
    return {inputs,quick,advanced:!!advanced,async save(){
        await apply();
        if (!changed || !output || output.id!==spec.id || !same(figure.params,output.params)) throw Error();
        if (!same(savedLayout,[item.responseLayout,item.pin,item.parts?.map(part=>part.pin),figure.allowPartialPins])) throw Error();
        const saved=readFigureSpec(JSON.stringify(output),figures);
        if (!same(saved.params,output.params)) throw Error();
        return saved.params;
    }};
}

async function candidates(spec) {
    const original=readFigureSpec(JSON.stringify(spec),figures);
    if (!same(original.params,spec.params)) return null;
    const defs=figures[spec.id][3];
    const opening=await openEditor(spec);
    const initial=await opening.save();
    const prior=studentEdits(spec.id,defs,initial);
    const changes=[];
    for (const [i,[key,[label,kind,range,defaultValue]]] of Object.entries(defs).entries()) {
        if (!figureControlVisible(spec.id,key,initial)) continue;
        const current=initial[key]??defaultValue;
        const next=alternate(kind,range,current,label);
        if (next===undefined || next===current) continue;
        const student=studentEdits(spec.id,defs,{...initial,[key]:next});
        if (Object.keys(student).some(name=>!Object.hasOwn(prior,name))) continue;
        changes.push({i,key,next});
    }
    // Prefer a drawing change to resizing its canvas. Keep renderer work bounded.
    const priority=key=>/^(theme|flip|font|orientation)$/.test(key)?0:/^(width|height)$/.test(key)?2:1;
    changes.sort((a,b)=>priority(a.key)-priority(b.key));
    const edits=[];
    for (const {i,key,next} of changes.slice(0,12)) {
        const editor=await openEditor(spec);
        const input=editor.inputs[i];
        if (input.parentElement.hidden || input.disabled || !input.change) continue;
        input.value=next;
        input.change(next);
        const params=await editor.save();
        if (same(params,{...initial,[key]:next})) edits.push({control:key,params});
    }
    // Changing the canvas size or font can leave an unlabelled construction
    // untouched. Try the teacher's point, segment and label controls as well.
    if (spec.id==='geometry-diagram') {
        for (const [control,label] of [['point','Point X'],['style','Line style'],['label','Diagram label 1']]) {
            const editor=await openEditor(spec);
            const input=editor.quick.get(label);
            if (!input || input.parentElement.hidden || input.disabled) continue;
            const value=input.value;
            const next=control==='point'?Number(value)+(Number(value)>9992?-8:8):
                control==='style'?(value==='dashed'?'solid':'dashed'):(value==='X'?'Y':'X');
            input.change(next);
            const params=await editor.save();
            if (params.diagram!==initial.diagram && same(params,{...initial,diagram:params.diagram}))
                edits.push({control,params});
        }
    }
    return {initial,edits,advanced:opening.advanced};
}

async function main() {
    const mode=process.argv[2];
    if (!mode) return;
    if (process.stdout.isTTY) throw Error();
    if (mode==='--catalog') {
        const specs=Object.entries(figures).filter(([,row])=>Object.keys(row[3]).length)
            .map(([id,[,,,defs]])=>({id,params:Object.fromEntries(Object.entries(defs).map(([k,v])=>[k,v[3]]))}));
        process.stdout.write(JSON.stringify(specs));
    } else if (mode==='--edits') {
        const result=[];
        for (const spec of JSON.parse(readFileSync(0,'utf8'))) {
            try { result.push(await candidates(spec)); }
            catch { result.push(null); }
        }
        process.stdout.write(JSON.stringify(result));
    } else throw Error();
}
main().catch(()=>{process.exitCode=2;});
