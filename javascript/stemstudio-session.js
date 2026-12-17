// Only the server stores a durable copy. Keep undo history private to this tab.
export function draftSession({state, cropSources, byId, api, renderDraft, invalidateDraft, renderEngineCheck}) {
    const undo=[], redo=[];
    const status=byId('sync');
    let current, saved, timer, pending, lastInput, lastTime, previewTimer, request=0;
    let active=0;
    // Keep the source associations for the previous order, including after
    // deletion or reorder. Local files never enter serialized draft data.
    let refs=[];
    const remember=()=>({json:current,files:refs.map(item=>cropSources?.get(item))});
    const snapshot=()=>JSON.stringify(state.draft);
    function controls() {
        byId('undo-draft').disabled=!undo.length;
        byId('redo-draft').disabled=!redo.length;
    }
    function reset() {
        undo.length=redo.length=0;
        lastInput=null;
        acknowledge();
        controls();
    }
    function acknowledge() {
        clearTimeout(timer);
        current=saved=snapshot();
        refs=state.draft.questions.slice();
        status.textContent=state.draft.published?'Added to assessment':state.draftRev?'Saved':'';
        preview();
    }
    function schedule() {
        clearTimeout(timer);
        if (current===saved) { status.textContent='Saved'; return; }
        status.textContent='Unsaved changes';
        timer=setTimeout(save,1100);
    }
    async function save() {
        if (current===saved) return;
        if (state.busy || pending) return schedule();
        const sent=current;
        status.textContent='Saving…';
        pending=api('autosave',{draft:JSON.parse(sent),revision:state.draftRev}).then(result=>{
            if (!Number.isInteger(result.revision)) throw new Error('Save not confirmed.');
            state.draftRev=result.revision;
            saved=sent;
            if (current===sent) status.textContent='Saved';
            else schedule();
        }).catch(error=>{status.textContent='Unsaved · '+error.message;}).finally(()=>{pending=null;});
        await pending;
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
    function restore(from,to) {
        if (!from.length || state.busy) return;
        to.push(remember());
        const {json,files}=from.pop();
        current=json;
        state.draft=JSON.parse(current);
        refs=state.draft.questions.slice();
        refs.forEach((item,i)=>{if (files[i]) cropSources.set(item,files[i]);});
        lastInput=null;
        invalidateDraft();
        renderDraft();
        controls();
        schedule();
        preview();
    }
    function preview() {
        const panel=byId('live');
        const ticket=++request;
        clearTimeout(previewTimer);
        const item=state.draft.questions[active] || state.draft.questions[0];
        panel.hidden=!item || !byId('live-toggle').checked;
        panel.replaceChildren();
        if (panel.hidden) return;
        const title=document.createElement('h3');
        title.textContent='Student view · Question '+(state.draft.questions.indexOf(item)+1);
        panel.append(title);
        const content=document.createElement('div');
        panel.append(content);
        content.textContent='Updating…';
        previewTimer=setTimeout(async()=>{
            try {
                const {check}=await api('previewItem',{item});
                if (ticket!==request) return;
                content.replaceChildren();
                if (check.error) content.textContent=check.error;
                else renderEngineCheck(content,check);
            } catch(error) { if (ticket===request) content.textContent=error.message; }
        },480);
    }
    byId('draft-questions').addEventListener('focusin',event=>{
        const next=[...byId('draft-questions').children].findIndex(card=>card.contains(event.target));
        if (next>=0 && next!==active) { active=next; preview(); }
    });
    byId('live-toggle').onchange=preview;
    byId('undo-draft').onclick=()=>restore(undo,redo);
    byId('redo-draft').onclick=()=>restore(redo,undo);
    window.addEventListener('beforeunload',e=>{
        if (saved!==current || pending) { e.preventDefault(); e.returnValue=''; }
    });
    document.addEventListener('visibilitychange',()=>{ if (document.hidden && current!==saved) save(); });
    return {change,reset,acknowledge,settle:()=>pending};
}
