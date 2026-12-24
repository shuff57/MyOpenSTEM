import {matchTemplate} from './stemstudio-template-match.js?v=1';

// Treat changes as a local proposal until Apply. The draft's review status,
// answer positions and saved image must survive searches, previews and resets.
const words = text => text.normalize('NFKD').toLowerCase().replace(/[^\p{L}\p{N}]+/gu,' ').trim();
export function matchesFigure(entry, params, query) {
    if (entry.templateIndex) return matchTemplate(entry.templateIndex,query);
    const search = words(query);
    if (!search) return 1;
    const name = words([entry.title,entry.id].join(' '));
    const description = words([entry.subject,entry.unit,entry.topic,entry.level,entry.objective,
        entry.section,entry.chapter,entry.description,entry.question?.prompt,entry.source].join(' '));
    const options = words(Object.values(params || {}).map(([label,kind,range])=>
        kind==='choice' ? label+' '+range : label).join(' '));
    let score = name.includes(search) ? 15 : 0;
    for (const term of search.split(' ')) {
        if (name.includes(term)) score+=5;
        else if (description.includes(term)) score+=3;
        else if (options.includes(term)) score++;
        else return 0;
    }
    return score;
}

// Apply the per-figure student rules from verSHion figures::answer_rule.
// Some unlabelled copies require a blank slot instead of switching off a key.
// Leave teacher choices alone if they already suppress a solution.
const studentRules = {
    'bohr-model': [["empty", [], true], ["nucleus", ["Symbol", "Protons and neutrons", "Balls"], "Blank"]],
    'bond-energy-curve': [["answer", [], false], ["hide_names", [], true], ["guide_labels", ["Values"], "Blank lines"]],
    'heating-cooling-curve': [["seg_labels", ["States"], "Blank lines"], ["temp_labels", ["Temperatures", "m.p. and b.p."], "Blank lines"]],
    'orbital-diagram': [["answer", [], false], ["blank", [], true], ["config_blank", [], true]],
    // The key switch hides the explanation only. Result shapes, movement
    // arrows and tonicity text also disclose the outcome of the experiment.
    'osmosis': [['show',['Both','Result'],'Start'],['tri_each',['Results'],'Starts'],
        ['lab_tonic',['Text'],'None'],['lab_result',['Text'],'None'],
        ['arr_water',['Arrows'],'None'],['arr_solute',['Arrows'],'None']],
    'pedigree': [["answer", [], false], ["genotypes", ["Answers"], "Blanks"]],
    'population-growth': [["blank", [], true]],
    'punnett-square': [["geno_ratio_style", ["Shown"], "Blank line"], ["pheno_ratio_style", ["Shown"], "Blank line"]],
};

// Turning off "filled" overrides "Some blank" and removes the teacher's
// example cells. An empty or out-of-range list, however, prints every answer.
function squareHasBlanks(current) {
    if (current('cells')==='Blank') return true;
    if (current('cells')!=='Some blank') return false;
    const last=current('cross')==='Dihybrid'?16:4;
    const cells=String(current('blank_cells')??'').split(/[ ,;]+/).filter(Boolean);
    return cells.length>0 && cells.every(n=>/^[1-9]\d?$/.test(n) && Number(n)<=last);
}

export function studentEdits(id, params, values={}) {
    const edits = {};
    const current = key => values[key] ?? params[key]?.[3];
    if (id==='punnett-square' && current('filled') && !squareHasBlanks(current)) edits.filled=false;
    // The student prompt asks for the phase changes along the path. The
    // answer switch alone leaves their names and any crossing values visible.
    if (id==='phase-diagram' && (current('isobar') || current('isotherm'))) {
        if (current('lab_curves')==='Labelled') edits.lab_curves='Off';
        if (current('isobar') && ['Names','Temperatures'].includes(current('isobar_labels'))) {
            edits.isobar_labels='Blank lines';
        }
    }
    for (const [key,from,to] of studentRules[id] || []) {
        if (params[key] && current(key)!==to && (!from.length || from.includes(current(key)))) edits[key]=to;
    }
    // 'key' may be a chart legend or musical key. Only disable answer switches.
    for (const [key,[label,kind]] of Object.entries(params)) {
        if (kind==='bool' && current(key) && (key==='answer' || key==='show_answers' || /\banswer(?:s| key)?\b/i.test(label))) {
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

export function figurePreview({details, node, button, img, render, reset, local=false, initial='Current figure', onReady=()=>{}}) {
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
    discard.setAttribute('data-figure-reset','');
    function show(text,error=false) {
        status.className=error?'studio-error':'';
        status.textContent=text;
    }
    const queue=previewQueue(async params=>{
        if (!details.isConnected || !details.open) return;
        return render(params);
    },src=>{
        if (!src) return;
        sample.src=candidate=src;
        compare.hidden=false;
        onReady(true);
        show('Preview · not applied');
    },error=>show('Preview unavailable. '+error.message+' Original kept.',true),local?120:700);
    function clear() {
        queue.cancel();
        candidate=null;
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
        if (details.open) queue.schedule({...values});
    }
    details.addEventListener('toggle',()=>{
        if (!details.open) queue.cancel();
        else if (!discard.hidden && !candidate) update(current);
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

// verSHion stores typed dot-plot axis notation separately from its numeric
// controls. Accept only notation for the same value (dot_b10::read_cell).
// A decimal and the equivalent fraction can give different tick labels.
const dotAxisNotes=['axis_min_text','axis_max_text','axis_step_text'];
export function savedDotPlotOption(id,key,params) {
    if (id!=='dot-plot') return false;
    if (key==='dot_fraction_list') return params[key]===true;
    if (!dotAxisNotes.includes(key)) return false;
    const value=params[key], axis=params[key.slice(0,-5)];
    if (typeof value!=='string' || !Number.isFinite(axis) || value.length>500 ||
        new TextEncoder().encode(value).length>500 || /[^0-9eE+"%./−–\-\t\p{Zs}]/u.test(value)) return false;
    const text=value.replace(/[\t\p{Zs}]/gu,' ').trim().replace(/^"+|"+$/g,'').trim().replace(/[−–]/g,'-');
    if (!text.includes('/')) {
        return /^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?%*$/.test(text) &&
            Number(text.replace(/%+$/,''))===axis;
    }
    const match=/^(-)? *(?:([0-9]{1,9}) +)?([0-9]{1,9}) *\/ *([0-9]{1,9})$/.exec(text);
    if (!match || !Number(match[4])) return false;
    const [,minus,whole='0',top,bottom]=match;
    return (minus?-1:1)*(Number(whole)*Number(bottom)+Number(top))/Number(bottom)===axis;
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
    const params={};
    for (const [key,value] of Object.entries(raw.params)) {
        // The renderer always enables new dot-plot layout. Old plots and
        // unsupported private fields must be rejected instead of guessed.
        if (id==='dot-plot' && key==='dot_layout' && value===true) continue;
        if (id==='dot-plot' && (dotAxisNotes.includes(key) || key==='dot_fraction_list')) {
            if (!savedDotPlotOption(id,key,raw.params)) {
                throw new Error(key==='dot_fraction_list'?'Check the saved dot-plot list format.':
                    'Check that the saved notation agrees with '+(settings[key.slice(0,-5)]?.[0] || 'the number line').toLowerCase()+'.');
            }
            params[key]=value;
            continue;
        }
        if (!Object.hasOwn(settings,key)) throw new Error('Unsupported figure setting: '+key.slice(0,80));
        const [label,kind,range]=settings[key];
        const [min,max]=range.split('..').map(Number);
        const valid=kind==='bool' ? typeof value==='boolean' :
            kind==='number' || kind==='integer' ? Number.isFinite(value) && value>=min && value<=max &&
                (kind==='number' || Number.isInteger(value)) :
            typeof value==='string' && (kind==='choice' ? range.split(' | ').includes(value) :
                kind==='color' ? /^#[a-f0-9]{6}$/i.test(value) :
                ['text','multiline'].includes(kind) && Array.from(value).length<=24000);
        if (!valid) throw new Error('Check the saved value for '+label+'.');
        params[key]=value;
    }
    if (id==='geometry-diagram' && Object.hasOwn(params,'diagram')) {
        let geometry;
        try { geometry=JSON.parse(params.diagram); } catch { /* Report invalid drawings below. */ }
        if (!record(geometry)) throw new Error('The diagram must contain a valid JSON object.');
    }
    return {id,params,hasViews:Array.isArray(raw.views) && raw.views.length>0};
}

export function saveFigureSpec(id, params) {
    const link=document.createElement('a');
    link.download=id+'.figure.json';
    // The headless renderer always starts with this layout enabled. Retain
    // the marker so a native verSHion file never reopens with legacy axes.
    if (id==='dot-plot') params={...params,dot_layout:true};
    const data=new Blob([JSON.stringify({id,params},null,2)],{type:'application/json'});
    link.href=URL.createObjectURL(data);
    link.click();
    setTimeout(()=>URL.revokeObjectURL(link.href),60000);
}
