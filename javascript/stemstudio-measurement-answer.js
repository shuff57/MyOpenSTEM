import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';
import {numericSource,numericDecimal,numericLimits} from './stemstudio-numeric-key.js?v=3';

// A whole reference and a matching single request are both necessary.
// The native Number scorer checks dimensions and converts equivalent units.
const unitGroups=[
    ['time','min','minute','minutes'],['time','s','second','seconds'],['time','h','hour','hours'],
    ['length','m','meter','meters','metre','metres'],['length','cm','centimeter','centimeters','centimetre','centimetres'],
    ['length','mm','millimeter','millimeters','millimetre','millimetres'],
    ['length','km','kilometer','kilometers','kilometre','kilometres'],
    ['mass','g','gram','grams'],['mass','kg','kilogram','kilograms'],
    ['volume','mL','milliliter','milliliters','millilitre','millilitres'],
    ['volume','L','liter','liters','litre','litres']
];
const unitFor=name=>unitGroups.find(([,unit,...words])=>unit===name || words.includes(name));
const instruction='Include units with your answer. Equivalent measurements are accepted.';
export {instruction as measurementInstruction};
const extraTask=/\b(?:show|explain|justify|describe|why|reason|prove|write|sketch|draw|label|compare|estimate|round|nearest|approximately|only|either|choose|without|units?|steps?|workings?|convert|express|calculate|determine|find|list|select|state|complete|demonstrate|solve|defend|discuss|identify|give|mark|copy|correct|precision|significant|decimal|explanation|solution|evidence|method)\b/i;

function matchesPrompt(text,group) {
    if (typeof text!=='string' || !text.trim() || text.length+instruction.length+1>2000 ||
        !/^[^?]*\?\s*$/.test(text) || /_{2,}|\[blank\]|\{\{|[;=]/i.test(text) || extraTask.test(text)) return false;
    const prompt=text.trim();
    if (/\b(?:support|work|calculations?|computations?|derivations?|reasoning|proof|strategy|evaluate|demonstration|rationale)\b/i.test(prompt)) return false;
    // A narrative may precede the task. Do not interpret that narrative as
    // extra instructions or as evidence for a unit missing from the key.
    const task=prompt.match(/\b(?:how (?:long|far|many)|what (?:is|was))\b[^?!]*\?$/i);
    if (!task) return false;
    const lead=prompt.slice(0,task.index);
    if (!/(?:^|[.\n])\s*(?:\d{1,3}[.)]\s*)?$/.test(lead) ||
        /\b(?:what|how|when|where|which|who|record|annotate|tabulate|construct|plot|outline|reasoning|sentences?|paragraph|include)\b/i.test(lead)) return false;
    const question=task[0].replace(/\s+/g,' ');
    if (/[/%^]|\b(?:and|or|then|each|both|per|respectively|ratio|percent|how|what|when|where|which|who|versus|vs)\b/i.test(question.slice(4))) return false;
    // A unit request is evidence only when we understand it in full.
    // Guessing from a list of known abbreviations misses µm, mg, cm³ and
    // spelled-out compounds. A location such as "in the tank" is context.
    if (/[²³µμ]/u.test(question)) return false;
    for (const [,prefix,word] of question.matchAll(/(\b(?:in|using|to) |\(\s*|\[\s*)(\p{L}+)/giu)) {
        if (unitFor(word)===group) continue;
        if (/^(?:in|to) $/i.test(prefix) && /^(?:the|a|an|this|that|his|her|their|its|each)$/i.test(word)) continue;
        if (/^to $/i.test(prefix) && /^(?:go|get|travel|walk|reach|finish|run|complete|fill|empty|school|town|home)$/i.test(word)) continue;
        return false;
    }
    const [dimension]=group;
    const count=question.match(/^how many ([A-Za-z]+)\b/i);
    if (count) return unitFor(count[1])===group;
    if (/^how long (?:did|does|will|would|has|had|do|have|can|must)\b/i.test(question)) return dimension==='time';
    if (/^how far \S/i.test(question)) return dimension==='length';
    const kind=question.match(/^what (?:is|was) (?:the )?(?:total )?(duration|elapsed time|distance|length|height|mass|volume)\b/i);
    if (!kind) return false;
    const request=kind[1].toLowerCase();
    if (['duration','elapsed time'].includes(request)) return dimension==='time';
    if (['distance','length','height'].includes(request)) return dimension==='length';
    return dimension===request;
}

export function measurementSuggestion(item) {
    if (!numericSource(item)) return null;
    // Unit symbols are case-sensitive. Never pick the first line of a key,
    // remove qualifiers, infer a conversion, or parse a worked solution.
    const match=item.referenceKey.match(/^ *([0-9.]+)[ \u00a0]*([a-zA-Z]+) *$/);
    if (!match || !numericDecimal.test(match[1])) return null;
    const group=unitFor(match[2]);
    if (!group || !matchesPrompt(item.prompt,group)) return null;
    return {number:match[1],units:group[1],prompt:item.prompt.trimEnd()+'\n'+instruction};
}

export function applyMeasurement(item,suggestion,tolerance) {
    Object.assign(item,suggestion,{type:'number',tolerance,approved:false,verified:false,answerVerified:false});
    for (const key of ['sourceCheck','answerCheck','answerSeal','verification']) delete item[key];
    return item;
}

export function offerMeasurementAnswer({item,card,actions,state,node,button,field,changed,message,imageUrl,zoomControl}) {
    if (item?.type!=='essay' || item.worksheetImport!==true) return;
    const draft=state.draft;
    const index=draft.questions.indexOf(item);
    const active=()=>card.isConnected && actions.isConnected && !state.busy && !draft.published &&
        state.draft===draft && index>=0 && draft.questions[index]===item && draft.questions.lastIndexOf(item)===index;
    const stale='This question changed. Reopen the measurement review to check the current answer.';
    let pending=null;
    function open() {
        if (pending?.open) return;
        pending?.remove();
        const suggestion=measurementSuggestion(item);
        if (!suggestion || !active()) return message(stale,true);
        const original=JSON.stringify(item);
        const dialog=pending=node('dialog',null,card.closest('.stem-studio') || document.body);
        dialog.className='studio-figure-file studio-label-review';
        dialog.setAttribute('aria-label','Grade a measurement');
        const heading=node('h2','Grade a measurement',dialog);
        heading.tabIndex=-1;
        heading.autofocus=true;
        node('strong','Student prompt',dialog);
        node('p',suggestion.prompt,dialog).style.whiteSpace='pre-wrap';
        let image;
        if (item.diagram) {
            const picture=node('div',null,dialog);
            picture.className='studio-label-picture';
            image=node('img');
            image.alt=item.diagram.alt || 'Worksheet figure';
            zoomControl(picture,image,node,button);
        }
        if (item.sourceWarning) node('p',item.sourceWarning,dialog).className='studio-error';
        node('p','Teacher reference · '+item.referenceKey+' · '+item.points+(item.points===1?' point':' points'),dialog);
        node('p','A number without units earns no credit. Equivalent units count after conversion. Keep written grading if you need a specific unit or want to see the work.',dialog);
        const tolerance=field(dialog,'Absolute tolerance in '+suggestion.units,'0',null);
        tolerance.inputMode='decimal';
        const range=node('p',null,dialog);
        range.setAttribute('role','status');
        const reviewed=field(dialog,'I checked the prompt, value and tolerance. Require units and accept equivalent measurements.',false,null,{type:'checkbox'});
        const error=node('p',null,dialog);
        error.setAttribute('role','alert');
        const controls=node('div',null,dialog);
        controls.className='studio-actions';
        button('Keep written answer',controls,()=>dialog.close());
        protectDialogChanges(dialog,()=>tolerance.value!=='0' || reviewed.checked,error,'Keep written answer');
        let checkedValue=null;
        const apply=button('Use measurement grading',controls,()=>{
            if (pending!==dialog || !dialog.open) return;
            if (!active() || original!==JSON.stringify(item) || !measurementSuggestion(item)) {
                error.textContent=stale;
                apply.disabled=true;
                return;
            }
            if (!reviewed.checked || !ready() || !valid() || checkedValue!==tolerance.value) return refresh();
            dialog.close();
            // Keep the same object for cropSources, and the teacher's private
            // reference for comparison, even after the draft is reloaded.
            card.dispatchEvent(new Event('studio-edit'));
            applyMeasurement(item,suggestion,limits().tolerance);
            changed();
            const updated=document.querySelector('#studio-draft-questions')?.children[index];
            const input=updated?.querySelector('[data-tolerance]');
            input?.closest('details')?.setAttribute('open','');
            input?.focus();
            message('Measurement grading added. Review the student view and approve the question before assigning.');
        });
        apply.className='studio-primary';
        const limits=()=>numericLimits(suggestion.number,tolerance.value,suggestion.units);
        const valid=()=>!limits().issue;
        const ready=()=>!image || (image.complete && image.naturalWidth>0);
        function refresh() {
            checkedValue=null;
            reviewed.checked=false;
            reviewed.disabled=!valid() || !ready();
            apply.disabled=true;
            tolerance.setAttribute('aria-invalid',String(!valid()));
            error.textContent=!ready() ? (image.complete?'Restore the missing worksheet figure before switching grading.':'Loading worksheet figure…') :
                valid()?'':'Use a nonnegative decimal with up to six whole digits and four decimal places.';
            if (!valid()) { range.textContent=''; return; }
            range.textContent='Full credit · '+limits().range;
        }
        tolerance.oninput=refresh;
        reviewed.onchange=()=>{
            checkedValue=reviewed.checked?tolerance.value:null;
            apply.disabled=!reviewed.checked || !ready() || !valid();
        };
        dialog.onclose=()=>{
            dialog.remove();
            if (pending===dialog) pending=null;
        };
        if (image) {
            image.onload=image.onerror=refresh;
            image.src=imageUrl(item.diagram.id);
        }
        refresh();
        dialog.showModal();
    }
    const launch=button('Grade a measurement',actions,open);
    launch.setAttribute('aria-haspopup','dialog');
    const update=()=>{launch.hidden=Boolean(draft.published) || !measurementSuggestion(item);};
    card.addEventListener('input',update);
    card.addEventListener('change',update);
    update();
    return launch;
}
