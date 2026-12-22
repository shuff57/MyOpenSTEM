import {flowerParts} from './stemstudio-flower.js?v=1';
import {templates} from './stemstudio-templates.js?v=21';

const cellParts=Object.freeze({vacuole:'Central vacuole',chloroplast:'Chloroplast',nucleus:'Nucleus',
    mitochondrion:'Mitochondrion',cytoplasm:'Cytoplasm',membrane:'Cell membrane',wall:'Cell wall'});
export const specimenParts=type=>type==='flower3d'?flowerParts:type==='plantcell'?cellParts:null;

// Use fresh library data, never a teacher's current title or edited key.
// Keep just the 3D entries and do not treat a custom prompt as a starter.
let starters;
const wording=text=>typeof text==='string'?text.replace(/\s+/gu,' ').trim():'';
export function specimenStarterConflict(item) {
    if (!specimenParts(item.type)) return;
    starters??=new Map(templates().filter(({question})=>specimenParts(question.type))
        .map(({question:q})=>[wording(q.prompt),{type:q.type,targets:q.targets}]));
    const starter=starters.get(wording(item.prompt));
    if (starter && (starter.type!==item.type || !Array.isArray(item.targets) ||
        starter.targets.length!==item.targets.length || !starter.targets.every(id=>item.targets.includes(id))))
        return starter;
}

// Import, editing and worksheet review must agree on what the model can grade.
export function validTargets({type,targets}) {
    const parts=specimenParts(type);
    return !!parts && Array.isArray(targets) && targets.length>0 && targets.length<=Object.keys(parts).length &&
        new Set(targets).size===targets.length && targets.every(id=>typeof id==='string' && Object.hasOwn(parts,id));
}
export function shareTargets(item) {
    const {targets,partial,partWeights}=item;
    return partial===true && validTargets(item) && targets.length>=2 && !!partWeights &&
        typeof partWeights==='object' && !Array.isArray(partWeights) &&
        Object.keys(partWeights).length===targets.length && targets.every(id=>Object.hasOwn(partWeights,id));
}
export const validShare=n=>Number.isInteger(n) && n>=1 && n<=100;
// Old unweighted drafts can omit the partial-credit preference.
export const incompatibleShares=item=>(Object.hasOwn(item,'partial') && typeof item.partial!=='boolean') ||
    (Object.hasOwn(item,'partWeights') && !shareTargets(item));

// Each model has its own ordered anatomy. Changing the order would attach
// correct responses to the wrong part numbers. Keep the text fallback if a
// cached catalog and model disagree. A failed load may be retried.
const assets=new Map();
export function loadSpecimen(type) {
    const names=specimenParts(type);
    if (!names) throw Error('Choose a supported 3D model.');
    if (assets.has(type)) return assets.get(type);
    const folder=new URL('../assessment/libs/'+type+'/',import.meta.url);
    const key=type+'Model';
    const library=new Promise((resolve,reject)=>{
        if (typeof window[key]==='function') return resolve(window[key]);
        const script=document.createElement('script');
        script.src=new URL(type==='flower3d'?'model.js?v=8':'model.js?v=11',folder);
        script.onload=()=>typeof window[key]==='function'?resolve(window[key]):reject(Error('Model unavailable.'));
        script.onerror=reject;
        document.head.append(script);
    });
    const catalog=fetch(new URL('parts.json',folder)).then(response=>{
        if (!response.ok) throw Error('Part descriptions unavailable.');
        return response.json();
    });
    const pending=Promise.all([library,catalog]).then(([make,data])=>{
        const order=Object.keys(names);
        if (!Array.isArray(data) || data.length!==order.length || data.some((p,i)=>
            p?.id!==order[i] || typeof p.clue!=='string' || !p.clue.trim() || typeof p.color!=='string'))
            throw Error('The model and its part descriptions do not match.');
        const ids=new Map(order.map((id,i)=>['p'+(i+1),id]));
        const numbers=new Map([...ids].map(([n,id])=>[id,n]));
        // The player and practice dialog never receive real names, private
        // IDs, target choices or weights. The named mode is for teachers.
        const parts=data.map(({clue,color},i)=>({id:'p'+(i+1),clue,color}));
        const named=data.map((p,i)=>({...parts[i],name:names[p.id],description:p.description}));
        return {make,parts,named,ids,numbers};
    }).catch(error=>{assets.delete(type); throw error;});
    assets.set(type,pending);
    return pending;
}

// The named author view and the accessible checklist edit the same key.
// Restore updates the model without firing a second edit or undo step.
export function specimenPicker({type,node,button,card,group,selected,choose}) {
    const details=node('details',null,card);
    group.before(details);
    details.className='studio-specimen';
    node('summary','Choose answers on the 3D model',details);
    node('p','Teacher answer key. Select a structure to include it, or select it again to remove it.',details);
    const status=node('p',null,details);
    status.setAttribute('role','status');
    const host=node('div',null,details);
    const retry=button('Retry 3D model',details,open);
    retry.hidden=true;
    let generation=0,model,numbers;
    const selection=()=>selected().map(id=>numbers.get(id));
    function clear() {
        generation++;
        model?.destroy();
        model=numbers=null;
        host.replaceChildren();
    }
    async function open() {
        clear();
        if (!details.open || !details.isConnected) return;
        retry.hidden=true;
        status.hidden=false;
        status.textContent='Loading the 3D model…';
        const request=generation;
        const current=()=>request===generation && details.open && details.isConnected;
        try {
            const data=await loadSpecimen(type);
            if (!current()) return;
            numbers=data.numbers;
            model=data.make(data.named)(host,{mode:'author',multiple:true,parts:selection()},choice=>{
                if (!current() || !Array.isArray(choice.parts) || !choice.parts.every(n=>data.ids.has(n))) return;
                choose(choice.parts.map(n=>data.ids.get(n)));
            });
            status.hidden=true;
        } catch {
            if (!current()) return;
            host.replaceChildren();
            status.textContent='The 3D model could not load. Choose correct structures in the checklist below or try again.';
            retry.hidden=false;
        }
    }
    details.ontoggle=()=>details.open?open():clear();
    card.addEventListener('studio-remove',clear,{once:true});
    return ()=>model?.restore(selection());
}
