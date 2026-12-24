// Teacher-only starter directions. Never infer a molecule or an expected
// angle from free text, and never put a grading rule in the wording file.
import {moleculeEditor,moleculeQuestion} from './stemstudio-molecule.js?v=1';
import {moleculeModels} from './stemstudio-molecule-models.js?v=1';

const wording=text=>typeof text==='string'?text.replace(/[\s\uFEFF]+/gu,' ').trim():'';
const signature=item=>JSON.stringify([item.molecule,item.criteria.map(c=>
    c.check==='pair'?'pair:'+c.target:c.check).sort()]);
const formula=name=>name.replace(/[0-9]/g,d=>'₀₁₂₃₄₅₆₇₈₉'[d]);

export function starterDirections(items) {
    const starters=new Map();
    const error=Error('Check the molecule starter list.');
    if (!Array.isArray(items) || !items.length || items.length>64) throw error;
    for (const row of items) {
        if (!row || Object.keys(row).length!==4 || !wording(row.prompt) || !wording(row.title) ||
            !Array.isArray(row.criteria) || !row.criteria.length || row.criteria.length>4 ||
            starters.has(wording(row.prompt))) throw error;
        // Validate the shape of a student task with the shared editor's
        // model and pair-angle checks. No official weights are needed.
        const criteria=row.criteria.map(c=>{
            if (!c || Object.keys(c).length!==(c.check==='pair'?2:1)) throw error;
            return {...c,weight:1,...(c.check==='angle'?{tolerance:0}:{})};
        });
        const q=moleculeQuestion({...row,type:'figuremolecule',points:1,partial:false,showLonePairs:false,criteria},moleculeModels);
        starters.set(wording(q.prompt),{signature:signature(q),molecule:q.molecule,title:q.title});
    }
    return starters;
}

let registry;
async function readDirections() {
    const abort=new AbortController();
    const timer=setTimeout(()=>abort.abort(),8000);
    try {
        const path=new URL('../assessment/libs/figuremolecule-starters.json?v=1',import.meta.url);
        const response=await fetch(path,{signal:abort.signal,mode:'same-origin',redirect:'error'});
        if (!response.ok || !response.body || Number(response.headers.get('content-length'))>65536)
            throw Error('Molecule starter list unavailable.');
        const decoder=new TextDecoder('utf-8',{fatal:true});
        const reader=response.body.getReader();
        let total=0, source='';
        for (;;) {
            const {value,done}=await reader.read();
            if (done) break;
            total+=value.byteLength;
            if (total>65536) throw Error('Molecule starter list too large.');
            source+=decoder.decode(value,{stream:true});
        }
        return starterDirections(JSON.parse(source+decoder.decode()));
    } finally {
        abort.abort();
        clearTimeout(timer);
    }
}

function instructions(item) {
    const tasks={
        shape:'Identify the molecular shape.',
        geometry:'Identify the electron geometry.',
        lone:'Give the number of lone pairs on the central atom.',
        angle:'Choose two outer atoms and enter their bond angle at the central atom in degrees.'
    };
    return ['Use the '+formula(item.molecule)+' model.',...item.criteria.map(c=>c.check==='pair'?
        'Choose two outer atoms whose bonds form a '+c.target+'° angle at the central atom.':tasks[c.check])].join(' ');
}

// Wire only accepted changes from the shared editor. Canceling a switch,
// trying an answer or editing the weights never rewrites the question.
export function editMoleculeDirections({root,item,promptInput,titleInput,pointsInput,change}) {
    const view=moleculeEditor({root,item,models:moleculeModels,change:()=>{
        review();
        change();
    }});
    const trial=root.querySelector('.smm-main[aria-haspopup="dialog"]');
    if (!trial) return view; // The shared editor already explains damaged rules.
    const panel=document.createElement('div');
    panel.className='studio-book-review';
    panel.dataset.moleculeDirections='';
    root.prepend(panel);
    const explain=document.createElement('p');
    explain.setAttribute('role','status');
    const preview=document.createElement('p');
    const actions=document.createElement('div');
    actions.className='studio-actions';
    panel.append(explain,preview,actions);
    const button=(text,fn)=>{
        const b=document.createElement('button');
        b.type='button';
        b.textContent=text;
        b.onclick=fn;
        actions.append(b);
        return b;
    };
    let catalog,failed=false,closed=false,offer=null;
    let previous=wording(item.prompt), before=signature(item);
    const apply=button('Use matching instructions',()=>{
        if (closed || !root.isConnected || !offer || promptInput.value!==item.prompt ||
            signature(item)!==offer.signature || (titleInput && titleInput.value!==(item.title??''))) return;
        // One undo entry includes the replacement of a generated title.
        if (offer.title) titleInput.value=item.title=offer.title;
        promptInput.value=offer.prompt;
        promptInput.dispatchEvent(new Event('input',{bubbles:true}));
        promptInput.focus();
    });
    const edit=button('Edit prompt',()=>promptInput.focus());
    const rename=button('Edit title',()=>titleInput.focus());
    const retry=button('Retry instruction check',load);
    // Rejecting a change to the last required answer refreshes the shared
    // editor without committing an edit. Retain the host's trial safeguard.
    const guard=new MutationObserver(()=>{
        if (closed || trial.disabled) return;
        const starter=catalog?.get(wording(item.prompt));
        if (!catalog || (starter && starter.signature!==signature(item))) trial.disabled=true;
    });
    guard.observe(trial,{attributes:true,attributeFilter:['disabled']});
    function review() {
        if (closed) return;
        offer=null;
        const text=wording(item.prompt);
        const current=signature(item);
        if (text!==previous) {
            previous=text;
            before=current;
        }
        const known=catalog?.get(text);
        const conflict=known && known.signature!==current;
        const oldTitle=titleInput && catalog && [...catalog.values()].some(row=>
            row.title===item.title && item.molecule!==row.molecule);
        const custom=!known && current!==before;
        if (!catalog || conflict) trial.disabled=true;
        const display=!!catalog && !!(conflict || oldTitle || custom);
        panel.hidden=!display && !failed;
        if (panel.hidden) return;
        preview.hidden=apply.hidden=edit.hidden=!display;
        retry.hidden=!failed;
        rename.hidden=!display || !oldTitle;
        if (!display) {
            explain.textContent='Starter instructions could not be checked. Retry to enable Try as student. Check and preview still validates your draft.';
            return;
        }
        const title=oldTitle?'Molecular geometry':'';
        const prompt=instructions(item);
        offer={title,prompt,signature:current};
        const note=conflict?'The starter prompt no longer matches this molecule, angle or set of answers. Update it or restore the original settings before assigning.':
            oldTitle?'The starter title names a different molecule. Check the title and prompt.':
            'The molecule or requested answers changed. Check your custom prompt before assigning. You can keep your wording.';
        if (explain.textContent!==note) explain.textContent=note;
        const next=(title?'Suggested title “'+title+'”. ':'')+'Suggested prompt “'+prompt+'”';
        if (preview.textContent!==next) preview.textContent=next;
    }
    const refresh=()=>{view.refresh();review();};
    async function load() {
        const fromRetry=failed;
        retry.disabled=true;
        const request=registry??=readDirections();
        try {
            catalog=await request;
            failed=false;
        } catch {
            if (registry===request) registry=null;
            failed=true;
        }
        if (closed) return;
        retry.disabled=false;
        refresh();
        if (fromRetry && (document.activeElement===document.body || document.activeElement===retry))
            (failed?retry:panel.hidden?trial:apply).focus();
    }
    const inputs=[promptInput,titleInput,pointsInput].filter(Boolean);
    for (const input of inputs) input.addEventListener('input',refresh);
    review();
    load();
    return {refresh,destroy(){
        closed=true;
        guard.disconnect();
        for (const input of inputs) input.removeEventListener('input',refresh);
        panel.remove();
        view.destroy();
    }};
}
