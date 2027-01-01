import {zoomControl} from './stemstudio-figure-preview.js?v=2';
import {isActivity, startActivityPreview} from './stemstudio-activities.js?v=10';

// Only the server stores a durable copy. Keep undo history private to this tab.
export function draftSession({state, cropSources, byId, node, button, api, renderDraft, invalidateDraft, renderEngineCheck, navigation, onSaveIssue, onApprovalIssues, triangleSettingsValid}) {
    const undo=[], redo=[];
    const status=byId('sync');
    let current, saved, stored, timer, pending, lastInput, lastTime, previewTimer, request=0;
    let issue, generation=0;
    // Keep the source associations for the previous order, including after
    // deletion or reorder. Local files never enter serialized draft data.
    let refs=[];
    const remember=()=>({json:current,place:navigation?.position(),files:refs.map(item=>cropSources?.get(item))});
    const snapshot=()=>JSON.stringify(state.draft);
    function controls() {
        byId('undo-draft').disabled=!undo.length;
        byId('redo-draft').disabled=!redo.length;
    }
    function reset(otherWording) {
        undo.length=redo.length=0;
        lastInput=null;
        acknowledge();
        if (otherWording) {
            // Start from the confirmed revision. Never bring back unrelated
            // history from before the conflict, even when undoing a choice.
            const {index,prompt} = otherWording;
            const previous = JSON.parse(current);
            previous.questions[index].prompt = prompt;
            undo.push({...remember(), json:JSON.stringify(previous), place:{index}});
        }
        controls();
    }
    function acknowledge() {
        ++generation;
        clearTimeout(timer);
        lastInput=null;
        issue=null;
        onSaveIssue?.(null);
        current=saved=stored=snapshot();
        refs=state.draft.questions.slice();
        status.textContent=state.draft.published?'Added to assignment':state.draftRev?'Saved':'';
        preview();
    }
    function failed(error) {
        clearTimeout(timer);
        issue=error;
        status.textContent='Not saved';
        onSaveIssue?.(error);
    }
    function schedule() {
        clearTimeout(timer);
        // An undo can match the last confirmed copy while a different copy
        // is still in flight. Wait for its revision before promising "Saved".
        if (pending || issue?.status===409) return;
        if (current===saved && !issue) { status.textContent='Saved'; return; }
        status.textContent='Unsaved changes · Autosaves shortly';
        timer=setTimeout(save,1100);
    }
    function save() {
        if (pending || issue?.status===409 || (current===saved && !issue)) return pending;
        if (state.busy) return schedule();
        clearTimeout(timer);
        const sent=current, submitted=JSON.parse(sent), revision=state.draftRev, ticket=generation;
        status.textContent='Saving…';
        pending=api('autosave',{draft:submitted,revision}).then(result=>{
            if (ticket!==generation) return;
            if (!Number.isInteger(result.revision) || result.revision!==revision+1) throw new Error('Save not confirmed.');
            state.draftRev=result.revision;
            // Undo might restore a rejected approval after an in-flight
            // reorder. Record the decision against the submitted order even
            // if it is no longer safe to annotate the live editor.
            const rejected=[];
            for (const row of result.approvalIssues || []) {
                if (!Number.isInteger(row?.index) || typeof row.reason!=='string' || !row.reason) continue;
                const item=submitted.questions[row.index];
                if (!item?.worksheetImport || item.approved!==true) continue;
                item.approved=false;
                rejected.push(row);
            }
            saved=rejected.length ? JSON.stringify(submitted) : sent;
            if (rejected.length && current===sent && snapshot()===sent) {
                for (const {index} of rejected) state.draft.questions[index].approved=false;
                onApprovalIssues?.(rejected);
                current=saved=snapshot();
                preview();
            }
            // Keep the normalized server document for conflict recovery.
            stored=result.document ? JSON.stringify(result.document) : saved;
            issue=null;
            onSaveIssue?.(null);
        }).catch(error=>{
            if (ticket===generation) failed(error);
        }).finally(()=>{
            pending=null;
            if (!issue && (ticket===generation || current!==saved)) schedule();
        });
        return pending;
    }
    function recoveryCopies() {
        const base=JSON.parse(stored);
        if (saved===stored) return {base,local:state.draft};
        const sent=JSON.parse(saved);
        const local={...state.draft};
        // Compare untouched fields with the normalized copy another tab saw.
        // A changed question list still has to be reviewed as one unit.
        for (const field of new Set([...Object.keys(sent),...Object.keys(base)])) {
            if (JSON.stringify(sent[field])!==JSON.stringify(local[field])) continue;
            if (Object.hasOwn(base,field)) local[field]=base[field];
            else delete local[field];
        }
        return {base,local};
    }
    function change() {
        if (current===undefined) return;
        const next=snapshot();
        if (current===next) return;
        const target=document.activeElement;
        const typing=target?.matches('textarea,input:not([type=checkbox])');
        if (!typing || lastInput!==target || Date.now()-lastTime>700) {
            // A new draft after publication must never restore an already added draft.
            if (!JSON.parse(current).published) undo.push(remember());
            while (undo.length>40 || undo.reduce((n,s)=>n+s.json.length,0)>10000000) undo.shift();
        }
        lastInput=typing?target:null;
        lastTime=Date.now();
        redo.length=0;
        current=next;
        refs=state.draft.questions.slice();
        controls();
        schedule();
        preview();
    }
    function restore(from,to,event) {
        if (!from.length || state.busy || !triangleSettingsValid()) return;
        to.push(remember());
        const {json,files,place}=from.pop();
        current=json;
        state.draft=JSON.parse(current);
        refs=state.draft.questions.slice();
        refs.forEach((item,i)=>{if (files[i]) cropSources.set(item,files[i]);});
        lastInput=null;
        invalidateDraft();
        controls();
        // Keep the same history action under the teacher's fingers as long
        // as it can be repeated. Never switch Enter to the opposite action.
        const repeat=from.length && event?.currentTarget;
        renderDraft(repeat ? {...place,control:repeat} : place);
        schedule();
        preview();
    }
    function preview() {
        const panel=byId('live');
        const ticket=++request;
        clearTimeout(previewTimer);
        const active=navigation?.position().index || 0;
        const item=state.draft.questions[active] || state.draft.questions[0];
        panel.hidden=!item || (!byId('live-toggle').checked && !byId('student').open);
        panel.replaceChildren();
        if (panel.hidden) return;
        const title=document.createElement('h3');
        title.textContent='Student view · Question '+(state.draft.questions.indexOf(item)+1);
        panel.append(title);
        const content=document.createElement('div');
        panel.append(content);
        if (byId('draft-questions').children[active]?.querySelector('.studio-triangle-editor[data-unsaved-settings]')) {
            content.textContent='Correct the highlighted triangle setting to update this preview.';
            return;
        }
        content.textContent='Updating…';
        previewTimer=setTimeout(async()=>{
            try {
                const {check}=await api('previewItem',{item});
                if (ticket!==request) return;
                content.replaceChildren();
                if (check.error) {
                    title.textContent='Preview unavailable · Question '+(active+1);
                    content.textContent=check.error;
                }
                else {
                    renderEngineCheck(content,check,{student:true,index:active});
                    if (['figuregrid','figuretriangle'].includes(item.type)) return;
                    if (isActivity(item)) {
                        try {
                            await startActivityPreview(content, {type:item.type,slider:item.slider===true,count:item.targets?.length});
                        } catch {
                            if (ticket!==request) return;
                            const where = item.type==='figuretarget' ? 'Edit target areas, then Try as student' : 'Try as student';
                            const notice = node('p','Static preview. To practice this draft, return to the editor and choose '+where+'. ',content);
                            const link = byId('finish').querySelector('a').cloneNode();
                            link.textContent='Preview the current assignment ↗';
                            notice.append(link);
                            content.prepend(notice);
                        }
                        return;
                    }
                    const picture=item.diagram && content.querySelector('img[alt]');
                    if (picture?.alt) {
                        // Only scale plain images. Interactive overlays position
                        // their controls relative to the whole image.
                        if (!item.pin && !item.parts && item.type!=='figuretarget' &&
                            !picture.closest('a,button,label,.studio-diagram')) {
                            picture.classList.add('studio-preview-image');
                            const viewer=node('div');
                            picture.replaceWith(viewer);
                            zoomControl(viewer,picture,node,button);
                            const help=node('span','Swipe or use arrow keys to pan.',viewer);
                            help.className='studio-pan-help';
                            help.id='studio-pan-help';
                            viewer.querySelector('[role=region]').setAttribute('aria-describedby',help.id);
                        }
                        // The image already has its accessible name. Keep the
                        // teacher's text check available outside the question.
                        const info=node('details',null,content);
                        info.className='studio-image-description';
                        node('summary','Image description',info);
                        node('p',picture.alt,info);
                    }
                }
            } catch(error) { if (ticket===request) content.textContent=error.message; }
        },480);
    }
    byId('live-toggle').onchange=preview;
    byId('undo-draft').onclick=event=>restore(undo,redo,event);
    byId('redo-draft').onclick=event=>restore(redo,undo,event);
    window.addEventListener('beforeunload',e=>{
        if (saved!==current || pending || issue ||
            byId('draft-questions').querySelector('.studio-triangle-editor[data-unsaved-settings]')) {
            e.preventDefault();
            e.returnValue='';
        }
    });
    document.addEventListener('visibilitychange',()=>{ if (document.hidden && current!==saved && !issue) save(); });
    return {change,reset,acknowledge,preview,settle:()=>pending,save,failed,recoveryCopies,
        conflict:()=>issue?.status===409};
}
