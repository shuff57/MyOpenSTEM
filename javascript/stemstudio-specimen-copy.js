import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import {specimenParts,loadSpecimen} from './stemstudio-specimen.js?v=12';
import {separateLabelGroup} from './stemstudio-separate-labels.js?v=11';

// These are independent identification tasks. Worksheet numbers are useful
// to the teacher for comparison, but have no place in an activity's key.
const groupAnswers=new Map([
    ['stamen',['anther','filament']],
    ['pistil',['stigma','style','ovary']],
    ['carpel',['stigma','style','ovary']],
    ['pistil (carpel)',['stigma','style','ovary']],
    ['carpel (pistil)',['stigma','style','ovary']]
]);
const functions={
    petal:'Select the broad part that helps attract pollinators.',
    sepal:'Select the part that helps protect the unopened bud.',
    anther:'Select the part in which pollen develops.',
    filament:'Select the part that supports the pollen-bearing lobes.',
    stigma:'Select the surface that receives pollen.',
    style:'Select the column that connects the pollen-receiving surface to the chamber below.',
    ovary:'Select the chamber whose wall can develop into the fruit wall.',
    ovule:'Select the structure that can develop into a seed after fertilization.',
    receptacle:'Select the expanded base where the flower parts attach.',
    stalk:'Select the narrow support that carries water and sugars to the flower.',
    vacuole:'Select the large compartment that stores water and helps maintain pressure.',
    chloroplast:'Select the part that captures light for photosynthesis.',
    nucleus:'Select the compartment that houses most of this cell’s DNA.',
    mitochondrion:'Select a structure where cellular respiration produces ATP.',
    cytoplasm:'Select the material that surrounds the organelles inside the cell membrane.',
    membrane:'Select the thin boundary that controls what enters and leaves the cell.',
    wall:'Select the rigid outer layer that supports the cell.'
};
const normalize=s=>typeof s==='string' ? s.toLowerCase().trim().replace(/[.]$/,'').replace(/[ \t]+/g,' ') : '';

export function specimenRecipe(type,reference) {
    const names=specimenParts(type);
    const name=normalize(reference);
    if (!names || !name) return;
    if (type==='flower3d' && groupAnswers.has(name)) {
        const targets=groupAnswers.get(name).slice();
        return {targets,prompt:targets.length===2 ? 'Select the two parts of a stamen.' :
            'Select the three main parts of a pistil.'};
    }
    const part=Object.keys(names).find(id=>normalize(names[id])===name);
    if (!part) return;
    return {targets:[part],prompt:'Select the '+name+'.',functionPrompt:functions[part]};
}

export function specimenFor(item) {
    if (item?.worksheetImport!==true || !['essay','string'].includes(item.type) ||
        !item.diagram?.id || item.qid || item.variants || item.rubric || item.parts ||
        typeof item.prompt!=='string' || typeof item.diagram.id!=='string') return;
    const context=[item.prompt,item.title,item.diagram.alt].filter(s=>typeof s==='string').join(' ');
    const flower=/\b(?:flowers?|floral|stamens?|pistils?)\b/i.test(context);
    const cell=/\b(?:plant|leaf)\s+cells?\b/i.test(context);
    if (flower===cell) return;
    return flower ? 'flower3d' : 'plantcell';
}

const caution='Check the new key and remove any older question that gives the answer away.';
const stale='The source or draft changed. Open the 3D question tool again.';

export function offerSpecimenCopies({root,node,button,field,item,card,actions,active,state,byId,message,
        cropSources,confirmedUploads,appendMany,imageUrl,zoomControl}) {
    const type=specimenFor(item);
    if (!type) return;
    const names=specimenParts(type);
    const noun=type==='flower3d'?'flower':'plant cell';
    const title='Make a 3D '+noun+' question';
    const launch=button(title,actions,open);
    launch.setAttribute('aria-haspopup','dialog');
    launch.disabled=!!state.draft.published;
    const group=draft=>separateLabelGroup(draft.questions,item,cropSources,confirmedUploads);
    let pending;
    function open() {
        if (pending?.open || !active()) return;
        const draft=state.draft;
        if (draft.published || !draft.questions.includes(item) || specimenFor(item)!==type) return message(stale,true);
        const batch=group(draft);
        const sources=batch?.rows || [{q:item,index:draft.questions.indexOf(item),eligible:true}];
        const before=sources.map(r=>JSON.stringify(r.q));
        const current=()=>active() && state.draft===draft && !draft.published &&
            sources.every(({q,index},i)=>draft.questions[index]===q && JSON.stringify(q)===before[i]) &&
            (!batch || (group(draft)?.source===batch.source && group(draft)?.rows.length===sources.length));
        const dialog=node('dialog',null,root);
        pending=dialog;
        dialog.className='studio-figure-file studio-redraw studio-specimen-copy';
        dialog.setAttribute('aria-label',title);
        for (const event of ['input','change']) dialog.addEventListener(event,e=>e.stopPropagation());
        const heading=node('h2',title,dialog);
        heading.tabIndex=-1;
        heading.autofocus=true;
        node('p','Keep the original and add one point per new question. The 3D model has its own shape and numbering.',dialog);
        const navigation=node('div',null,dialog);
        navigation.className='studio-specimen-nav';
        const columns=node('div',null,dialog);
        columns.className='studio-redraw-grid';
        const reference=node('section',null,columns);
        reference.className='studio-edit-preview';
        node('h3','Original worksheet',reference);
        const image=node('img');
        image.alt=item.diagram.alt || 'Uploaded diagram';
        zoomControl(reference,image,node,button);
        const sourceState=node('p','Loading the worksheet…',reference);
        sourceState.setAttribute('role','status');
        node('p',batch?.stem || item.prompt,reference);
        const model=node('section',null,columns);
        const modelLabel=node('h3','Compare the 3D model',model);
        const selected=node('p',null,model);
        selected.setAttribute('role','status');
        let highlighted;
        const back=button('Back to questions',model,()=>jumpTo(highlighted?.pick || firstQuestion()));
        back.hidden=true;
        const stage=node('div',null,model);
        const modelStatus=node('p','Loading the model…',model);
        modelStatus.setAttribute('role','status');
        const list=node('fieldset',null,dialog);
        node('legend','New questions · Teacher key',list);
        node('p','Select the questions to add. You can adjust points, partial credit and grading weights afterward.',list);
        function jumpTo(control) {
            control.scrollIntoView({block:'center'});
            control.focus({preventScroll:true});
        }
        const entries=[], skipped=[];
        const bank=[...Object.values(names),...(type==='flower3d'?['Stamen','Pistil']:[])];
        for (const row of sources) {
            const original=row.q.type==='string'?row.q.blankanswer:row.q.referenceKey;
            const result=specimenRecipe(type,original);
            if (!row.eligible || !result || specimenFor(row.q)!==type) {
                if (batch) skipped.push('Label '+row.number);
                continue;
            }
            entries.push({label:batch?'Label '+row.number:'Written key',original,result,source:row.q});
        }
        if (skipped.length) node('p','Needs individual review or has existing settings · '+skipped.join(', '),list);
        const matched=entries.length;
        // A custom task still starts with an explicit teacher choice. Unknown
        // text never becomes a key, even when it resembles part of a name.
        if (!matched) {
            node('p','Choose the structure to ask about. No answer has been carried over.',list);
            entries.push({label:'New question',original:null,result:null,source:item});
        }
        const all=field(list,'Include all matched questions',false,checked=>{
            for (const row of entries) row.pick.checked=checked;
            edited();
        },{type:'checkbox'});
        all.parentElement.hidden=entries.length===1;
        all.parentElement.prepend(all);
        const proposals=node('div',null,list);
        proposals.className='studio-specimen-choices';
        for (const [index,row] of entries.entries()) {
            const content=node('div',null,proposals);
            content.className='studio-specimen-proposal';
            row.pick=field(content,row.label+(row.original?' · '+row.original:''),false,edited,{type:'checkbox'});
            row.pick.parentElement.prepend(row.pick);
            if (!row.result) {
                row.target=field(content,'Structure to find','',value=>{
                    row.result=specimenRecipe(type,value);
                    row.pick.disabled=!row.result;
                    row.pick.checked=!!row.result;
                    showKey(row);
                    edited();
                    if (row.result) inspect(row,false);
                },{choices:Object.fromEntries([['','Choose a structure…'],...bank.map(name=>[name,name])])});
                row.pick.disabled=true;
            }
            row.key=node('p',null,content);
            row.key.className='studio-specimen-match';
            row.prompt=field(content,'New student prompt'+(matched>1?' '+(index+1):''),'',edited,{rows:3});
            row.prompt.maxLength=2000;
            const tools=node('div',null,content);
            tools.className='studio-actions';
            row.inspect=button('Show match on model',tools,()=>inspect(row));
            row.reword=button('Ask about function',tools,()=>{
                row.prompt.value=row.result.functionPrompt;
                edited();
                row.prompt.focus();
            });
            row.restore=button('Ask by name',tools,()=>{
                row.prompt.value=row.result.prompt;
                edited();
                row.prompt.focus();
            });
            showKey(row);
        }
        const firstQuestion=()=>matched>1?all:(entries[0].target || entries[0].pick);
        button(matched?'Review '+matched+' match'+(matched===1?'':'es'):'Choose a structure',navigation,()=>jumpTo(firstQuestion()));
        button('Go to model',navigation,()=>jumpTo(stage.querySelector('canvas') || modelLabel));
        modelLabel.tabIndex=-1;
        const check=field(dialog,'I checked the original, the 3D matches and the new prompts.',false,value=>{
            confirmed=value?signature():null;
            update();
        },{type:'checkbox'});
        check.parentElement.prepend(check);
        const bottom=node('div',null,dialog);
        bottom.className='studio-specimen-submit';
        const status=node('p',null,bottom);
        status.setAttribute('role','status');
        status.tabIndex=-1;
        const buttons=node('div',null,bottom);
        buttons.className='studio-actions';
        button('Cancel',buttons,()=>dialog.close());
        const add=button('Add for review',buttons,submit);
        let player,data,confirmed,loaded=false,submitted=false;
        const chosen=()=>entries.filter(row=>row.pick.checked && row.result);
        const signature=()=>JSON.stringify(chosen().map(row=>[row.label,row.result.targets,row.prompt.value.trim()]));
        function showKey(row) {
            const example=row.result;
            row.key.textContent=example?'3D key · '+example.targets.map(t=>names[t]).join(' + '):'';
            row.prompt.value=example?.prompt || '';
            row.prompt.disabled=row.inspect.disabled=row.restore.disabled=!example;
            row.reword.hidden=!example?.functionPrompt;
        }
        function inspect(row,jump=true) {
            if (!row?.result || !player || !dialog.open) return;
            player.reset();
            player.restore(row.result.targets.map(id=>data.numbers.get(id)));
            highlighted=row;
            back.textContent='Back to '+row.label.toLowerCase();
            back.hidden=!jump;
            selected.textContent=row.label+' · '+row.key.textContent;
            if (jump) {
                model.scrollIntoView({block:'start'});
                stage.querySelector('canvas')?.focus({preventScroll:true});
            }
        }
        function edited() {
            check.checked=false;
            confirmed=null;
            update();
        }
        function update() {
            const rows=chosen();
            all.checked=rows.length===entries.length;
            all.indeterminate=!!rows.length && !all.checked;
            const n=rows.length;
            const problem=!player?'Wait for the model to load.':!loaded?'Check the worksheet image first.':
                !n?'Select at least one question.':draft.questions.length+n>100?'Choose fewer questions. A draft can hold 100.':
                rows.some(r=>!r.prompt.value.trim() || r.prompt.value.length>2000)?'Give each selected question a short prompt.':'';
            add.disabled=submitted || !!problem || !check.checked || confirmed!==signature();
            check.disabled=!!problem;
            add.textContent=n?'Add '+n+' question'+(n===1?'':'s')+' for review':'Add for review';
            status.textContent=problem || n+' selected · '+n+' new point'+(n===1?'':'s');
        }
        function warn(text) {
            edited();
            status.textContent=text;
            status.focus();
        }
        function submit() {
            if (submitted || !dialog.open || !player || !loaded || add.disabled) return;
            if (!current()) {
                dialog.close();
                return message(stale,true);
            }
            if (!check.checked || confirmed!==signature()) return warn('The prompts or selection changed. Check them again.');
            update();
            if (add.disabled) return;
            const newItems=chosen().map(({prompt,result,source})=>{
                const next={type,title:'Interactive 3D '+noun,points:1,prompt:prompt.value.trim(),
                    targets:[...result.targets],partial:result.targets.length>1,worksheetImport:true,approved:false,
                    sourceWarning:'This model uses its own shape and numbering. '+caution};
                if (typeof source.sourceLabel==='string' && source.sourceLabel.trim())
                    next.sourceLabel=Array.from(source.sourceLabel.trim()).slice(0,254).join('');
                if (Number.isSafeInteger(source.sourcePage) && source.sourcePage>0) next.sourcePage=source.sourcePage;
                return next;
            });
            const seen=new Set();
            for (const q of [...draft.questions,...newItems]) {
                if (q.type!==type || !Array.isArray(q.targets)) continue;
                const key=normalize(q.prompt);
                if (seen.has(key) && newItems.includes(q)) return warn('A question with this prompt is already in the draft. Give each question a distinct prompt.');
                seen.add(key);
            }
            const proposal={...draft,questions:[...draft.questions,...newItems]};
            if (!fitsDraft(proposal,state.draftRev))
                return warn('This would exceed the draft size limit. Make room or choose fewer questions.');
            submitted=add.disabled=true;
            dialog.close();
            const first=draft.questions.length;
            appendMany(newItems);
            const next=byId('draft-questions').children[first];
            next?.querySelector('[data-review-field="prompt"]')?.focus({preventScroll:true});
            next?.scrollIntoView({block:'start'});
            message('Added '+newItems.length+' new 3D question'+(newItems.length===1?'':'s')+' for review. '+caution);
        }
        image.onload=()=>{
            loaded=image.naturalWidth>0;
            sourceState.textContent=loaded?'':'The original could not be loaded. Reopen it and try again.';
            update();
        };
        image.onerror=()=>{
            loaded=false;
            sourceState.textContent='The worksheet image could not load. Check the original before making a copy.';
            edited();
        };
        image.src=imageUrl(item.diagram.id);
        const close=()=>dialog.close();
        card.addEventListener('studio-remove',close);
        dialog.onclose=()=>{
            card.removeEventListener('studio-remove',close);
            player?.destroy();
            dialog.remove();
        };
        dialog.showModal();
        update();
        loadSpecimen(type).then(info=>{
            if (!dialog.open) return;
            data=info;
            modelLabel.textContent='Student model';
            player=data.make(data.parts)(stage,{mode:'identify',multiple:true},()=>{
                selected.textContent='Practice selection only. The teacher key below stays the same.';
            });
            modelStatus.textContent='Try the numbered parts or choose “Show match on model” below. This preview never changes your key.';
            button('Clear practice selection',model,()=>{player.reset();selected.textContent='';});
            inspect(entries.find(row=>row.result),false);
            update();
        }).catch(()=>{
            if (!dialog.open) return;
            player?.destroy();
            player=null;
            stage.replaceChildren();
            modelStatus.textContent='The 3D model could not load. Close this window and try again.';
            update();
        });
    }
}
