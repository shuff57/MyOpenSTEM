import {recordTableModes,rememberTableModes} from './stemstudio-cell-grading.js?v=13';
import {pointProblem} from './stemstudio-credits.js?v=1';

// Only the server stores a durable copy. Keep undo history private to this tab.
export function draftSession({state, cropSources, byId, api, message, renderDraft, invalidateDraft, renderEngineCheck,
    showApprovalIssues}) {
    const undo=[], redo=[];
    const status=byId('sync');
    const pendingFigures=new WeakMap();
    const pendingFigure=item=>pendingFigures.get(item);
    const invalidIndex=()=>state.draft.questions.findIndex(pendingFigure);
    const warning='Correct the highlighted triangle setting before continuing.';
    const scaleWarning='Apply or discard changes to the graph scales before continuing.';
    const angleWarning='Correct the highlighted protractor setting or restore the saved settings before continuing.';
    const pendingName=item=>item.graph?'graph scales':item.type==='figureangle'?'protractor setting':'triangle setting';
    let syncText='';
    function sync(text=syncText) {
        syncText=text;
        const i=invalidIndex();
        status.textContent=i<0 ? text : 'Unsaved '+pendingName(state.draft.questions[i])+' in question '+(i+1)+
            (text.startsWith('Unsaved · ') ? ' · '+text : '');
    }
    function setPendingFigure(item,view) {
        if (view) pendingFigures.set(item,view);
        else pendingFigures.delete(item);
        if (!view && invalidIndex()<0 && [warning,scaleWarning,angleWarning].includes(byId('message').textContent)) message('');
        sync();
        if (item===state.draft.questions[active]) preview();
    }
    function guardPendingFigure(event,questions=state.draft.questions) {
        const question=questions.find(pendingFigure);
        const view=pendingFigure(question);
        if (view && (question.graph || view.angle)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (view.root.closest('fieldset[hidden]')) byId('filter-review').click();
            view.check();
            message(view.angle?angleWarning:scaleWarning,true);
            return true;
        }
        const invalid=view?.root.querySelector('[aria-invalid=true]');
        if (!invalid) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (invalid.closest('fieldset[hidden]')) byId('filter-review').click();
        invalid.focus();
        invalid.reportValidity();
        message(warning,true);
        return true;
    }
    let current, saved, timer, pending, lastInput, lastTime, previewTimer, request=0;
    let active=0;
    // Keep the source associations for the previous order, including after
    // deletion or reorder. Local files never enter serialized draft data.
    let refs=[];
    let savedModes;
    const remember=()=>({json:current,active,files:refs.map(item=>cropSources?.get(item)),
        restoreModes:rememberTableModes(refs)});
    const snapshot=()=>JSON.stringify(state.draft);
    // Save and Repair preserve order, but return new objects. Carry the
    // in-tab File only across unchanged rows of that very request. A title,
    // image or page number alone cannot distinguish two separate uploads.
    function adoptCheckedDraft(draft) {
        const previous=state.draft.questions;
        const comparable=item=>{
            const copy={...item};
            for (const key of ['approved','answerVerified','verified','verification','sourceWarning','answerSeal','answerCheck'])
                delete copy[key];
            if (typeof copy.sourceLabel==='string') copy.sourceLabel=copy.sourceLabel.trim();
            return JSON.stringify(copy);
        };
        if (draft.questions.length===previous.length) {
            draft.questions.forEach((next,i)=>{
                const file=cropSources?.get(previous[i]);
                if (file && comparable(previous[i])===comparable(next)) cropSources.set(next,file);
            });
        }
        state.draft=draft;
    }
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
        savedModes=undefined;
        refs=state.draft.questions.slice();
        sync(state.draft.published?'Added to assessment':state.draftRev?'Saved':'');
        preview();
    }
    function schedule() {
        clearTimeout(timer);
        if (current===saved) { sync('Saved'); return; }
        sync('Unsaved changes');
        timer=setTimeout(save,1100);
    }
    async function save() {
        if (current===saved) return;
        if (state.busy || pending) return schedule();
        const sent=current, submitted=JSON.parse(sent), revision=state.draftRev;
        sync('Saving…');
        pending=api('autosave',{draft:submitted,revision}).then(result=>{
            if (!Number.isInteger(result.revision)) throw new Error('Save not confirmed.');
            if (state.draftRev!==revision) return;
            state.draftRev=result.revision;
            // Match the stored approval even if an edit arrived in flight.
            // Undo can otherwise restore the rejected check as already saved.
            const issues=[];
            for (const issue of result.approvalIssues || []) {
                if (!Number.isInteger(issue?.index) || typeof issue.reason!=='string' || !issue.reason) continue;
                const item=submitted.questions[issue.index];
                if (!item?.worksheetImport || item.approved!==true) continue;
                item.approved=false;
                issues.push(issue);
            }
            saved=issues.length ? JSON.stringify(submitted) : sent;
            savedModes=result.tableModes;
            // Never replace editors or replay an old index against new rows.
            if (issues.length && current===sent && snapshot()===sent) {
                for (const {index} of issues) state.draft.questions[index].approved=false;
                current=saved;
                showApprovalIssues(issues);
                preview();
            }
            if (current===saved) sync('Saved');
            else schedule();
        }).catch(error=>{sync('Unsaved · '+error.message);}).finally(()=>{pending=null;});
        await pending;
    }
    function change() {
        if (current===undefined) return;
        const next=snapshot();
        const moved=state.draft.questions.indexOf(refs[active]);
        // Identical copies can swap places without changing the saved JSON.
        // Keep their local edits and preview attached to the correct object.
        if (current===next) {
            if (refs.some((item,i)=>item!==state.draft.questions[i])) {
                if (moved>=0) active=moved;
                refs=state.draft.questions.slice();
                sync();
                preview();
            }
            return;
        }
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
        active=moved>=0 ? moved : Math.min(active,Math.max(0,state.draft.questions.length-1));
        refs=state.draft.questions.slice();
        controls();
        schedule();
        preview();
    }
    function restore(from,to) {
        if (!from.length || state.busy) return;
        to.push(remember());
        const {json,files,active:index,restoreModes}=from.pop();
        current=json;
        active=index;
        state.draft=JSON.parse(current);
        refs=state.draft.questions.slice();
        refs.forEach((item,i)=>{if (files[i]) cropSources.set(item,files[i]);});
        // A save may have completed after this entry was recorded. There
        // will be no subsequent autosave when Undo restores that exact JSON.
        if (current===saved && savedModes) recordTableModes(state.draft,savedModes);
        else restoreModes(refs);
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
        if (pendingFigure(item)) {
            content.textContent=item.graph?'Apply or discard graph scale changes to update the preview.':
                'Correct the highlighted '+pendingName(item)+' to update the preview.';
            return;
        }
        const credit=item.worksheetImport && pointProblem(item);
        if (credit) {
            content.textContent=credit.message;
            return;
        }
        content.textContent='Updating…';
        previewTimer=setTimeout(async()=>{
            try {
                const {check}=await api('previewItem',{item});
                if (ticket!==request) return;
                content.replaceChildren();
                if (check.error) content.textContent=check.error;
                else renderEngineCheck(content,check,item);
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
        if (saved!==current || pending || invalidIndex()>=0) { e.preventDefault(); e.returnValue=''; }
    });
    document.addEventListener('visibilitychange',()=>{ if (document.hidden && current!==saved) save(); });
    // The server must hold exactly this draft before it can work on one card.
    async function flush() {
        await pending;
        if (current!==saved) {
            clearTimeout(timer);
            await save();
        }
        if (current!==saved) throw new Error('Your draft is not saved yet. Save it, then try again.');
    }
    return {flush,change,reset,acknowledge,adoptCheckedDraft,pendingFigure,setPendingFigure,guardPendingFigure,settle:()=>pending};
}
