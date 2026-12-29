// Treat changes as a local proposal until Apply. The draft's review status,
// answer positions and saved image must survive searches, previews and resets.
const words = text => text.normalize('NFKD').toLowerCase().replace(/[^\p{L}\p{N}]+/gu,' ').trim();
export function matchesFigure(entry, params, query) {
    const search = words(query);
    if (!search) return 1;
    const name = words([entry.title,entry.id].join(' '));
    const description = words([entry.subject,entry.unit,entry.topic,entry.level,entry.objective,
        entry.section,entry.chapter,entry.description,entry.question?.prompt,entry.source].join(' '));
    const options = words(Object.values(params || {}).map(([label,kind,range,,meta])=>
        [label,meta?.display,kind==='choice'?range:''].join(' ')).join(' '));
    let score = name.includes(search) ? 15 : 0;
    for (const term of search.split(' ')) {
        if (name.includes(term)) score+=5;
        else if (description.includes(term)) score+=3;
        else if (options.includes(term)) score++;
        else return 0;
    }
    return score;
}

// These conditional edits are exported from figures::answer_rule and
// show_answers. A few generators also have a separate printed answer line.
export function studentEdits(id, params, values={}) {
    const edits = {};
    for (const [key,[label,kind,,initial,meta]] of Object.entries(params)) {
        const current = values[key] ?? initial;
        if (meta?.student) {
            const [from,to]=meta.student;
            if (current!==to && (!from.length || from.includes(current))) edits[key]=to;
        } else if (kind==='bool' && current && /\banswer(?:s| key)?\b/i.test(label)) {
            // 'key' alone can also refer to a chart legend or a musical key.
            edits[key]=false;
        }
    }
    return edits;
}

// Only the latest edit may update the preview. Collapse a burst of typing and
// allow just one active render, even with a slow connection.
export function previewQueue(render, ready, failed, delay=700) {
    let timer, revision=0, busy=false, pending;
    function cancel() {
        clearTimeout(timer);
        pending=null;
        revision++;
    }
    async function flush() {
        if (busy || !pending) return;
        const {ticket,value}=pending;
        pending=null;
        busy=true;
        try {
            const result=await render(value);
            if (ticket===revision) ready(result);
        } catch (error) {
            if (ticket===revision) failed(error);
        } finally {
            busy=false;
            flush();
        }
    }
    return {
        cancel,
        schedule(value) {
            cancel();
            timer=setTimeout(()=>{ pending={ticket:revision,value}; flush(); },delay);
        }
    };
}

// Keep the picture large enough to read on phones without making the
// entire editor scroll sideways. Arrow keys pan the enlarged picture.
export function zoomControl(parent,img,node,button) {
    const viewport=node('div',null,parent);
    viewport.className='studio-figure-window';
    viewport.setAttribute('role','region');
    viewport.setAttribute('aria-label','Figure preview');
    viewport.appendChild(img);
    const zoom=button('Zoom in',parent,()=>{
        const enlarged=viewport.classList.toggle('studio-enlarged');
        zoom.textContent=enlarged?'Fit figure':'Zoom in';
        viewport.tabIndex=enlarged?0:-1;
        if (enlarged) {
            viewport.scrollLeft=(viewport.scrollWidth-viewport.clientWidth)/2;
            viewport.scrollTop=(viewport.scrollHeight-viewport.clientHeight)/2;
            viewport.focus({preventScroll:true});
        }
    });
    zoom.className='studio-zoom';
}

export function figurePreview({details, node, button, img, render, reset, local=false, initial='Current figure', onReady=()=>{},
    onLabels=()=>{}, savedParams=null}) {
    // Searches and proposed edits must not invalidate an approved import.
    details.addEventListener('input',event=>event.stopPropagation());
    const area=node('div',null,details);
    area.className='studio-edit-area';
    const stage=node('div',null,area);
    stage.className='studio-edit-preview';
    const sample=node('img');
    zoomControl(stage,sample,node,button);
    const tools=node('div',null,stage);
    tools.className='studio-actions';
    const status=node('span',initial,tools);
    status.setAttribute('role','status');
    let candidate,current;
    const compare=button('Show original',tools,()=>{
        const original=compare.getAttribute('aria-pressed')!=='true';
        compare.setAttribute('aria-pressed',String(original));
        compare.textContent=original?'Show changes':'Show original';
        sample.src=original?img.src:candidate;
        status.textContent=original?initial:'Preview · not applied';
    });
    const body=node('div',null,area);
    body.className='studio-edit-controls';
    const actions=node('div',null,details);
    actions.className='studio-actions';
    const discard=button('Reset changes',actions,()=>{
        reset();
        clear();
    });
    function show(text,error=false) {
        status.className=error?'studio-error':'';
        status.textContent=text;
    }
    let refreshLabels=true;
    const queue=previewQueue(async ({params,original})=>{
        if (!details.isConnected || !details.open) return;
        return {result:await render(params),original};
    },response=>{
        if (!response?.result) return;
        const {result,original}=response;
        if (result.labels) onLabels(result.labels,original);
        if (original) {
            refreshLabels=false;
            return;
        }
        sample.src=candidate=result.src || result;
        compare.hidden=false;
        onReady(true);
        show('Preview · not applied');
    },error=>show('Preview unavailable. '+error.message+' Original kept.',true),local?120:700);
    function clear() {
        queue.cancel();
        candidate=null;
        refreshLabels=true;
        sample.alt=img.alt;
        sample.src=img.src;
        compare.hidden=true;
        compare.textContent='Show original';
        compare.setAttribute('aria-pressed','false');
        discard.hidden=true;
        show(initial);
        onReady(true);
    }
    function update(values) {
        clear();
        discard.hidden=false;
        onReady(false);
        if (body.querySelector(':invalid')) {
            show('Check the highlighted fields to preview changes.',true);
            return;
        }
        show('Updating preview…');
        if (details.open) queue.schedule({params:{...values}});
    }
    details.addEventListener('toggle',()=>{
        if (!details.open) queue.cancel();
        else if (!discard.hidden && !candidate) update(current);
        else if (discard.hidden && refreshLabels && savedParams) {
            // Refresh contextual control labels for a reopened sparse draft.
            // Reuse the queue so an older response cannot overwrite an edit.
            const params=savedParams();
            if (params && Object.keys(params).length) queue.schedule({params:{...params},original:true});
        }
    });
    clear();
    return {body,actions,clear,changed(values){ current=values;update(values); },
        validate(cancel=true) {
            const invalid=body.querySelector(':invalid');
            if (invalid) {
                details.open=true;
                invalid.reportValidity();
                return false;
            }
            if (cancel) queue.cancel();
            return true;
        },
        failure(error) {
            details.open=true;
            show('Changes not applied. '+error.message+' Check the settings and try again.',true);
        }
    };
}

// Only editable data crosses the boundary. Never consume an embedded drawing,
// a key, a verification status or the saved views from a textbook draft.
export function readFigureSpec(text, figures) {
    const record=v=>v && typeof v==='object' && !Array.isArray(v);
    let raw;
    try { raw=JSON.parse(text); } catch { throw new Error('Choose a valid Figure Studio JSON file.'); }
    if (raw?.id==='plant-cell-3d') throw new Error('Use the interactive plant cell question for this 3D model.');
    if (!record(raw) || typeof raw.id!=='string' || !record(raw.params)) {
        throw new Error('Choose an editable verSHion figure with an id and params.');
    }
    const id=raw.id;
    const settings=Object.hasOwn(figures,id) && figures[id][3];
    if (!settings || !Object.keys(settings).length) throw new Error('This figure is unavailable in the installed catalog.');
    const params=checkedFigureParams(id,raw.params,settings);
    return {id,params,hasViews:Array.isArray(raw.views) && raw.views.length>0};
}

// Also validate saved drafts. Filtering away an unknown key would silently
// overwrite a newer or incompatible diagram the next time Apply is clicked.
export function checkedFigureParams(id, saved, settings) {
    // PHP decodes an empty JSON object into an empty array on draft reload.
    if (!saved || typeof saved!=='object' || (Array.isArray(saved) && saved.length)) {
        throw new Error('Expected saved figure settings.');
    }
    const params={};
    for (const [key,value] of Object.entries(saved)) {
        // The renderer always enables new dot-plot layout. Old plots and
        // unsupported private fields must be rejected instead of guessed.
        if (id==='dot-plot' && key==='dot_layout' && value===true) continue;
        if (!Object.hasOwn(settings,key)) throw new Error('Unsupported figure setting: '+key.slice(0,80));
        const [label,kind,,,meta]=settings[key];
        const valid=kind==='bool' ? typeof value==='boolean' :
            kind==='number' || kind==='integer' ? Number.isFinite(value) && value>=meta.min && value<=meta.max &&
                (kind==='number' || Number.isInteger(value)) :
            typeof value==='string' && (kind==='choice' ? meta.options.includes(value) :
                kind==='color' ? /^#[a-f0-9]{6}$/i.test(value) :
                ['text','multiline'].includes(kind) && Array.from(value).length<=(kind==='text'?500:24000));
        if (!valid) throw new Error('Check the saved value for '+(label || key)+'.');
        params[key]=value;
    }
    if (id==='geometry-diagram' && Object.hasOwn(params,'diagram')) {
        let geometry;
        try { geometry=JSON.parse(params.diagram); } catch { /* Report invalid drawings below. */ }
        if (!geometry || typeof geometry!=='object' || Array.isArray(geometry)) throw new Error('The diagram must contain a valid JSON object.');
    }
    return params;
}

export function saveFigureSpec(id, params) {
    const link=document.createElement('a');
    link.download=id+'.figure.json';
    const data=new Blob([JSON.stringify({id,params},null,2)],{type:'application/json'});
    link.href=URL.createObjectURL(data);
    link.click();
    setTimeout(()=>URL.revokeObjectURL(link.href),60000);
}
