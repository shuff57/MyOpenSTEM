import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import '../assessment/libs/figuresegments.js?v=2';
import {publicSegments,segmentsFromPlot,segmentEditor,validSegmentQuestion} from './stemstudio-segment-activity.js?v=2';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';

const stale='The question changed. Reopen it to edit segments.';
const limit='A draft can contain up to 100 questions. Make room before adding a question.';
const copyWarning='This question shows the completed line. Remove the original if the line would give away its answer.';
const signature=q=>JSON.stringify([publicSegments(q),q.prompt,q.scoring,q.targets]);

// Students need to see the entire line to answer. Keep this separate from
// any plotting task. Its private grading rules and source never travel here.
function launchEditor({root,card,host,node,button,item,byId,message,state,session,source,active,append,
    invalidateDraft,renderDraft}) {
    let opened;
    const label=append?'Make a segment question':'Edit segment question';
    const launch=button(label,host,event=>{
        if (opened?.open || state.busy || session?.guardPendingFigure(event)) return;
        const draft=state.draft;
        const index=draft.questions.indexOf(item);
        const snapshot=JSON.stringify(item);
        const current=()=>state.draft===draft && !draft.published && card.isConnected &&
            index>=0 && draft.questions[index]===item && JSON.stringify(item)===snapshot && (!active || active());
        if (!current()) return message(stale,true);
        if (append && draft.questions.length>=100) return message(limit,true);
        let initial;
        try { initial=source(); }
        catch (e) { return message(e.message,true); }

        const dialog=node('dialog',null,root);
        opened=dialog;
        dialog.className='studio-figure-file studio-redraw';
        dialog.setAttribute('aria-label',label);
        dialog.style.cssText='scroll-padding-bottom:7rem;padding-bottom:0;overflow-wrap:anywhere';
        for (const type of ['input','change']) dialog.addEventListener(type,event=>event.stopPropagation());
        const title=node('h2',label,dialog);
        title.tabIndex=-1;
        title.autofocus=true;
        if (append) node('p','Create a separate question for review. '+copyWarning,dialog);
        const view=segmentEditor(dialog,initial);
        const status=node('p',null,dialog);
        status.tabIndex=-1;
        status.setAttribute('role','alert');
        status.className='studio-error';
        protectDialogChanges(dialog,view.dirty,status);
        const footer=node('div',null,dialog);
        footer.className='studio-actions';
        footer.style.cssText='display:grid;grid-template-columns:max-content minmax(0,max-content);position:sticky;bottom:0;z-index:1;margin:0;padding:.6rem 0;background:var(--stem-surface,#fff);border-top:1px solid var(--stem-border,#d6cbbb)';
        const close=()=>dialog.close();
        button('Cancel',footer,close);
        const save=button(append?'Add segment question':'Save changes',footer,submit);
        save.className='studio-primary';
        save.style.whiteSpace='normal';

        function problem(text) {
            status.textContent=text;
            status.focus();
        }
        function submit() {
            if (!dialog.open || save.disabled) return;
            if (!current()) {
                close();
                return message(stale,true);
            }
            if (state.busy) return problem('Wait for the draft to finish saving, then try again.');
            const answer=view.read();
            if (!answer) return;
            if (!append && signature(answer)===signature(item)) return close();
            const questions=draft.questions.slice();
            let next;
            if (append) {
                if (questions.length>=100) return problem(limit);
                if (questions.some(q=>q.type==='figurepoints' && q.graph?.mode==='segments' &&
                    validSegmentQuestion(q) && signature(q)===signature(answer)))
                    return problem('This segment question is already in the draft.');
                next={...answer,title:'Read a line graph',worksheetImport:true,approved:false,sourceWarning:copyWarning};
                if (typeof item.sourceLabel==='string' && item.sourceLabel.trim())
                    next.sourceLabel=Array.from(item.sourceLabel.trim()).slice(0,254).join('');
                questions.push(next);
            } else questions[index]={...item,...answer};
            if (!fitsDraft({...draft,questions},state.draftRev))
                return problem('This would exceed the draft size limit. Make room in the draft first.');
            save.disabled=true;
            close();
            if (append) {
                append(next);
                message('Segment question added for review. '+copyWarning);
            } else {
                Object.assign(item,answer);
                card.dispatchEvent(new Event('studio-edit'));
                invalidateDraft();
                renderDraft();
                message(item.worksheetImport?'Segment question updated. Check it again before approving.':'Segment question updated.');
            }
            const target=byId('draft-questions').children[append?draft.questions.indexOf(next):index];
            target?.querySelector(append?'[data-review-field="prompt"]':'[data-edit-segments]')?.focus({preventScroll:true});
            target?.scrollIntoView({block:'start'});
        }
        card.addEventListener('studio-remove',close);
        dialog.onclose=()=>{
            card.removeEventListener('studio-remove',close);
            view.destroy();
            dialog.remove();
        };
        dialog.showModal();
    });
    launch.setAttribute('aria-haspopup','dialog');
    launch.disabled=!!state.draft.published;
    return launch;
}

export function offerPlotSegments(options) {
    const {source,card}=options;
    const seed=()=>segmentsFromPlot(source());
    const launch=launchEditor({...options,source:seed});
    function refresh() {
        try { seed(); launch.hidden=false; }
        catch { launch.hidden=true; }
    }
    refresh();
    card.addEventListener('studio-plot-change',refresh);
    return launch;
}

export function editSegmentQuestion(options) {
    const {item,card,node}=options;
    if (!validSegmentQuestion(item)) {
        node('p','Check the line, segment choices and grading in the original activity.',card).className='studio-error';
        return;
    }
    const answers=item.targets.map(([i,w])=>item.labels.slice(i-1,i+1)+(item.scoring==='segment'?' × '+w:''));
    node('p','Teacher key · '+answers.join(', ')+' · '+(item.graph.pick==='one'?'Pick one':
        item.scoring==='all'?'Exact set only':'Shares per segment. An incorrect selection earns zero.'),card);
    const launch=launchEditor({...options,source:()=>item,host:card});
    launch.dataset.editSegments='';
}
