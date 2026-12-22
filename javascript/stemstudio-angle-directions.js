import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import {angleSuggestion} from './stemstudio-angle-answer.js?v=10';
import {angleConditions,angleTotals,bareAngleCrop,singleAnglePrompt,angleWithCondition,angleTeacherTask} from './stemstudio-angle-context.js?v=2';
import {zoomControl} from './stemstudio-figure-preview.js?v=6';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';

// An original page can contain several exercises with identical prompts but
// different directions. Group only for comparison. Never preselect a row.
const cropId=id=>typeof id==='string' && /^studio-[a-f0-9]{64}$/.test(id);
function identity(q) {
    if (!cropId(q?.diagram?.id) || Object.keys(q.diagram).some(k=>!['id','alt','kind','pdfObjects'].includes(k)) ||
        (Object.hasOwn(q.diagram,'kind') && q.diagram.kind!=='static-image') ||
        !Number.isInteger(q.sourcePage) || q.sourcePage<1 || q.sourcePage>9999) return;
    return JSON.stringify([q.sourcePage,q.sourceLabel,q.title,q.prompt,q.diagram.id,q.diagram.alt,q.responseLayout]);
}

// A dedicated File identity is issued only for a successful upload. A
// reattached file, an identical name, or a restored draft is not proof.
export function anglePages(sources) {
    const uploads=new WeakMap();
    function register(upload,questions) {
        if (!upload || !questions.length || questions.some(q=>sources.get(q)!==upload)) return;
        const rows=new Map();
        for (const q of questions) {
            const signature=identity(q);
            if (!signature) continue;
            const id=q.diagram.id;
            rows.set(id,rows.has(id)?null:signature);
        }
        uploads.set(upload,rows);
    }
    function groups(questions) {
        const seen=new Map(),pages=[];
        for (const q of questions) {
            const source=sources.get(q);
            if (!uploads.has(source) || !cropId(q?.diagram?.id)) continue;
            if (!seen.has(source)) seen.set(source,new Map());
            const counts=seen.get(source),id=q.diagram.id;
            counts.set(id,(counts.get(id)??0)+1);
        }
        for (const [index,q] of questions.entries()) {
            const source=sources.get(q);
            const stamp=identity(q);
            if (!stamp || uploads.get(source)?.get(q.diagram.id)!==stamp ||
                seen.get(source)?.get(q.diagram.id)!==1 || !bareAngleCrop(q) ||
                singleAnglePrompt(q.prompt)?.requiredKind || !angleSuggestion(q)) continue;
            let group=pages.find(group=>group.source===source && group.page===q.sourcePage);
            if (!group) pages.push(group={source,page:q.sourcePage,rows:[]});
            group.rows.push({index,item:q});
        }
        return pages.filter(group=>group.rows.length>1);
    }
    return {register,groups};
}

export function withAngleDirection(q,kind) {
    if (!Object.hasOwn(angleConditions,kind) || !identity(q) || !bareAngleCrop(q)) return;
    const key=angleSuggestion(q);
    if (!key || Number(key)>=angleTotals[kind]) return;
    const prompt=angleWithCondition(q.prompt,kind);
    const next={...q,prompt,approved:false,verified:false,answerVerified:false};
    for (const field of ['sourceCheck','answerCheck','answerSeal','verification']) delete next[field];
    if (angleSuggestion(next)===key && singleAnglePrompt(prompt)?.requiredKind===kind) return next;
}

// Use the same PDF rasterization service as Crop from worksheet. A local
// image stays in the browser. Keep the source page outside the saved draft.
async function readPage(source,page,image,api) {
    if (!source.size || source.size>20971520) throw Error();
    let url;
    try {
        if (source.type==='application/pdf' || /\.pdf$/i.test(source.name)) {
            const data=new FormData();
            data.set('file',source);
            data.set('page',page);
            const result=await api('cropPreview',data);
            if (!Number.isInteger(result.pages) || result.pages<page || typeof result.png!=='string' ||
                !result.png.startsWith('iVBORw0KGgo')) throw Error();
            image.src='data:image/png;base64,'+result.png;
        } else {
            if (page!==1 || !['image/jpeg','image/png','image/webp'].includes(source.type)) throw Error();
            image.src=url=URL.createObjectURL(source);
        }
        await image.decode();
        if (!image.naturalWidth || image.naturalWidth*image.naturalHeight>16000000) throw Error();
    } finally { if (url) URL.revokeObjectURL(url); }
}

export function angleDirections({root,byId,node,button,field,state,api,guardPendingFigure,cropSources,
        imageUrl,invalidateDraft,renderDraft,message}) {
    const pages=anglePages(cropSources);
    const launch=button('Review angle directions',byId('review-tools'),open);
    launch.setAttribute('aria-haspopup','dialog');
    launch.hidden=true;
    function refresh() {
        launch.hidden=state.draft.published || !pages.groups(state.draft.questions).length;
    }
    function register(upload,questions) {
        pages.register(upload,questions);
        refresh();
    }
    function open(event) {
        if (state.busy || state.draft.published || guardPendingFigure(event)) return;
        const draft=state.draft,pagesAtOpen=pages.groups(draft.questions);
        if (!pagesAtOpen.length) return refresh();
        const snapshot=JSON.stringify(draft.questions);
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-redraw';
        dialog.setAttribute('aria-label','Review angle directions');
        dialog.style.overflowWrap='anywhere';
        const header=node('div',null,dialog);
        header.className='studio-section-heading';
        const title=node('h2','Review angle directions',header);
        title.tabIndex=-1;
        title.autofocus=true;
        button('Cancel',header,()=>dialog.close());
        const warning=node('p',null,dialog);
        warning.setAttribute('role','alert');
        node('p','Read the original page. Choose the questions covered by one direction. If the page only names a topic, you can supply your own condition. Check each student prompt before applying.',dialog);
        let group,pageImage,pageUrl,ready=false,rows=[];
        const pageOptions={'':'Choose a page'};
        for (const [i,g] of pagesAtOpen.entries()) {
            const first=g.rows[0].index+1,last=g.rows.at(-1).index+1;
            const detail=last-first+1===g.rows.length?'Questions '+first+'–'+last:
                g.rows.length+' questions from '+first;
            pageOptions[i]='Page '+g.page+' · '+detail;
        }
        const picker=field(dialog,'Original worksheet page',pagesAtOpen.length===1?'0':'',choose,{choices:pageOptions});
        picker.parentElement.hidden=pagesAtOpen.length===1;
        const body=node('div',null,dialog);
        const own=field(dialog,'Supply my own condition',false,()=>{
            printed.value='';
            for (const row of rows) row.pick.checked=false;
            update();
        },{type:'checkbox'});
        own.parentElement.prepend(own);
        const printed=field(dialog,'Printed direction','',()=>{
            for (const row of rows) row.pick.checked=false;
            update();
        },{choices:{'':'Choose a direction',...angleConditions}});
        for (const select of [picker,printed]) select.style.cssText='width:100%;max-width:100%;min-height:44px';
        const list=node('div',null,dialog);
        list.className='studio-redraw-grid';
        const confirm=field(dialog,'I checked the heading and every selected drawing on this page.',false,()=>update(false),{type:'checkbox'});
        confirm.parentElement.prepend(confirm);
        const status=node('p',null,dialog);
        status.setAttribute('role','status');
        const actions=node('div',null,dialog);
        actions.className='studio-actions';
        button('Cancel',actions,()=>dialog.close());
        const apply=button('Add direction',actions,submit);
        apply.className='studio-primary';
        const selected=()=>rows.filter(row=>row.pick.checked);
        protectDialogChanges(dialog,()=>own.checked || !!printed.value || selected().length>0,warning);
        dialog.addEventListener('close',()=>dialog.remove(),{once:true});
        function picture(parent,alt) {
            const image=node('img');
            image.alt=alt;
            const frame=node('div',null,parent);
            frame.className='studio-edit-preview';
            zoomControl(frame,image,node,button);
            return image;
        }
        function choose() {
            if (printed.value) return;
            body.replaceChildren();
            list.replaceChildren();
            rows=[];
            ready=false;
            pageImage=null;
            if (picker.value==='') return update();
            group=pagesAtOpen[Number(picker.value)];
            const {source,page}=group;
            node('h3','Original page '+page,body);
            const view=pageImage=picture(body,'Original worksheet page '+page);
            const note=node('p','Opening the original page…',body);
            note.setAttribute('role','status');
            readPage(source,page,view,api).then(()=>{
                if (!dialog.open || view!==pageImage) return;
                pageUrl=view.src;
                ready=true;
                note.textContent='Check which questions each heading covers. Never assume an angle is square from its shape.';
                update();
            },()=>{
                if (!dialog.open || view!==pageImage) return;
                note.textContent='Could not display the original page. Check these questions separately with the source.';
                update();
            });
            for (const row of group.rows) {
                const {item,index}=row;
                const panel=node('div',null,list);
                panel.style.minWidth='0';
                const image=picture(panel,item.diagram.alt || 'Drawing for question '+(index+1));
                const pick=field(panel,'Question '+(index+1),false,()=>update(),{type:'checkbox'});
                pick.parentElement.prepend(pick);
                pick.parentElement.style.minHeight='44px';
                const prompt=node('p',item.prompt,panel);
                node('small','Teacher key · '+item.referenceKey+' · '+item.points+(item.points===1?' point':' points'),panel);
                const why=node('p',null,panel);
                image.src=imageUrl(item.diagram.id);
                const entry={item,index,pick,prompt,image,why,url:image.src};
                rows.push(entry);
                image.decode().then(()=>{ entry.loaded=!!image.naturalWidth; update(false); },
                    ()=>{ entry.loaded=false; update(false); });
            }
            update();
        }
        function update(reset=true) {
            if (!dialog.open) return;
            if (reset) confirm.checked=false;
            // Do not discard a selected direction or any rows on a page switch.
            picker.disabled=picker.parentElement.hidden || !!printed.value;
            printed.disabled=!ready;
            own.disabled=!ready;
            printed.previousSibling.nodeValue=own.checked?'My condition':'Printed direction';
            confirm.nextSibling.nodeValue=own.checked?'I checked my condition against every selected drawing.':
                'I checked the heading and every selected drawing on this page.';
            for (const row of rows) {
                const next=withAngleDirection(row.item,printed.value);
                row.pick.disabled=!ready || !row.loaded || !next;
                if (row.pick.disabled) row.pick.checked=false;
                row.prompt.textContent=row.pick.checked?next.prompt:row.item.prompt;
                const why=row.loaded===false?'Drawing unavailable. Check this question separately.':
                    printed.value && !next?'Check the key. The missing angle must be less than '+angleTotals[printed.value]+'°.':
                    angleTeacherTask(row.item.prompt)!==row.item.prompt?'This replaces a topic heading. The topic alone does not establish the angle.':'';
                row.why.hidden=!why;
                row.why.textContent=why;
            }
            const n=selected().length;
            confirm.disabled=!n;
            apply.disabled=!n || !confirm.checked;
            apply.textContent=n?'Add direction to '+n+(n===1?' question':' questions'):'Add direction';
            status.textContent=ready?n+' selected. Only prompts change. Answers, points and grading stay as written. Review each changed question before assigning.'+
                (printed.value && !picker.parentElement.hidden?' Clear the direction to switch pages.':''):'';
        }
        function submit() {
            if (!dialog.open || apply.disabled || !confirm.checked || !ready) return;
            const chosen=selected();
            const present=(image,url)=>dialog.contains(image) && image.complete && image.naturalWidth && image.src===url;
            if (!present(pageImage,pageUrl) || chosen.some(row=>!present(row.image,row.url))) {
                warning.textContent='A worksheet image changed. Cancel and reopen the original page.';
                apply.disabled=true;
                return;
            }
            const current=pages.groups(draft.questions).find(g=>g.source===group.source && g.page===group.page);
            if (state.busy || state.draft!==draft || draft.published || !chosen.length || pagesAtOpen[picker.value]!==group ||
                JSON.stringify(draft.questions)!==snapshot || !current || chosen.some(row=>row.pick.disabled ||
                    !row.loaded || !current.rows.some(r=>r.index===row.index && r.item===row.item))) {
                warning.textContent='The draft changed. Cancel and reopen the original page to review these questions.';
                apply.disabled=true;
                return;
            }
            const next=draft.questions.slice();
            for (const {item,index} of chosen) {
                const edited=withAngleDirection(item,printed.value);
                if (!edited) return;
                next[index]=edited;
            }
            if (!fitsDraft({...draft,questions:next},state.draftRev)) {
                warning.textContent='This would exceed the draft size limit. Make room in the draft first.';
                return;
            }
            dialog.close();
            for (const {item,index} of chosen) cropSources.set(next[index],cropSources.get(item));
            draft.questions=next;
            invalidateDraft();
            renderDraft();
            byId('draft-questions').children[chosen[0].index]?.querySelector('[data-review-field="prompt"]')?.focus();
            message('Direction added. Check each prompt and answer. Undo restores the selected questions.');
        }
        dialog.showModal();
        if (pagesAtOpen.length===1) choose();
        else update();
    }
    return {refresh,register};
}
