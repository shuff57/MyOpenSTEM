// "Fix this question": the teacher says what is wrong, sees the current and the
// new version with their keys, and chooses. Nothing changes before that choice.
import {cardContent,pageSource,pageForm,costText} from './stemstudio-page-source.js?v=1';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';

const TYPES=['number','numfunc','chemeqn','string','choices','multans','matching','essay','multipart','table'];

export function fixTool({root,byId,node,button,field,state,session,api,message,cropSources,renderTex,openSource,
    invalidateDraft,renderDraft}) {
    // The server's render, shown for comparison only: no ids, names, handlers
    // or working controls, so it cannot act on the draft or clash with it.
    function preview(parent,html) {
        const template=document.createElement('template');
        template.innerHTML=html;
        for (const el of template.content.querySelectorAll('script,iframe,object,embed,form,link,style')) el.remove();
        for (const el of template.content.querySelectorAll('*')) {
            for (const {name} of [...el.attributes]) {
                if (name.startsWith('on') || ['id','name','for','aria-describedby','aria-labelledby','autofocus'].includes(name)) {
                    el.removeAttribute(name);
                }
            }
            if (el.matches('.question[role=region]')) {
                el.removeAttribute('role');
                el.removeAttribute('aria-label');
            }
            if (el.matches('input,select,textarea,button')) el.disabled=true;
        }
        const box=node('div',null,parent);
        box.className='studio-question-preview';
        box.append(template.content);
        renderTex?.(box);
        window.rendermathnode?.(box);
    }

    // One entry of a list, saying so when the other version differs here.
    function entry(list,text,changed) {
        const value=node('dd',text,list);
        if (changed) node('strong',' (changed)',value);
    }

    function side(parent,title,view) {
        const column=node('section',null,parent);
        const heading=node('h3',title,column);
        heading.id='studio-fix-'+title.replace(/\W+/g,'-').toLowerCase();
        column.setAttribute('aria-labelledby',heading.id);
        if (view.error) node('p','Does not pass Check: '+view.error,column).className='studio-error';
        if (view.html) preview(column,view.html);
        node('h4','What earns credit',column);
        if (view.credit.problem) node('p',view.credit.problem,column).className='studio-fix-note';
        for (const box of view.credit.boxes) {
            if (box.label) node('h5',box.label,column);
            const facts=node('dl',null,column);
            facts.className='studio-fix-credit';
            for (const row of box.rows) {
                node('dt',row.name,facts);
                for (const value of row.values) entry(facts,value.text,value.changed);
            }
        }
        node('h4','Answer key and grading',column);
        const list=node('dl',null,column);
        for (const row of view.keys) {
            node('dt',row.label,list);
            entry(list,row.value,row.changed);
        }
        if (!view.keys.length) node('p','No answer key.',column);
    }

    function open(item,index) {
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-fix-dialog';
        const title=node('h2','Fix question '+(index+1),dialog);
        title.id='studio-fix-title';
        dialog.setAttribute('aria-labelledby',title.id);
        const ask=node('form',null,dialog);
        ask.noValidate=true;
        node('p','Page '+item.sourcePage+', this question and your note are sent to the AI. Nothing changes until you choose the new version.',ask);
        const note=field(ask,'What is wrong?','',null,{rows:3});
        note.name='note';
        note.maxLength=1000;
        note.required=true;
        note.placeholder='The second number should be negative…';
        const figure=field(ask,'The figure is wrong or missing',false,null,{type:'checkbox'});
        figure.name='figure';
        const result=node('div',null,dialog);
        const status=node('p','',dialog);
        status.setAttribute('role','status');
        const error=node('p','',dialog);
        error.setAttribute('role','alert');
        error.className='studio-error';
        const actions=node('div',null,dialog);
        actions.className='studio-actions';
        let caseId=null,proposal=null,decided=false,waiting=false,sent='';
        const decide=accepted=>{
            if (decided || !caseId) return;
            decided=true;
            api('fixDecision',pageForm({caseId,accepted:accepted?1:0})).catch(()=>{});
        };
        const cancel=button('Cancel',actions,()=>{
            if (proposal) decide(false);
            dialog.close();
        });
        const submit=node('button','Get a fix',actions);
        submit.type='button';
        submit.className='studio-primary';
        // The same card, with the same content, or nothing is replaced.
        const place=()=>{
            const at=state.draft.questions.indexOf(item);
            if (!state.draft.published && at>=0 && cardContent(item)===sent) return at;
            error.textContent='This question changed after the fix was requested, so nothing was replaced. Close and try again.';
            return -1;
        };
        // A new crop is stored only now, so a rejected one is never published.
        const storeFigure=async({id,data})=>{
            const bytes=Uint8Array.from(atob(data),char=>char.charCodeAt(0));
            const stored=await api('saveIllustration',pageForm({},new Blob([bytes],{type:'image/png'})));
            if (stored.id!==id) throw new Error('The new figure could not be saved.');
        };
        const accept=button('Use this version',actions,async()=>{
            if (waiting || !proposal?.acceptable || place()<0) return;
            if (proposal.newFigure) {
                waiting=true;
                accept.disabled=true;
                error.textContent='';
                status.textContent='Saving the new figure…';
                try {
                    await storeFigure(proposal.newFigure);
                } catch (failure) {
                    status.textContent='';
                    error.textContent=failure.message+' Your question is unchanged.';
                    return;
                } finally {
                    waiting=false;
                    accept.disabled=false;
                    // A disabled button loses focus.
                    if (dialog.open) accept.focus();
                }
                // The teacher may have closed the dialog or edited meanwhile.
                if (!dialog.open || !proposal) return;
            }
            const at=place();
            if (at<0) return;
            const next=proposal.after;
            next.approved=false;
            if (cropSources.has(item)) cropSources.set(next,cropSources.get(item));
            decide(true);
            proposal=null;
            dialog.close();
            state.draft.questions[at]=next;
            invalidateDraft();
            renderDraft();
            const card=byId('draft-questions').children[at];
            card?.querySelector('[data-fix]')?.focus();
            card?.scrollIntoView({block:'nearest'});
            message('Question '+(at+1)+' now uses the new version. Compare it and approve it. Undo brings the old one back.');
        });
        accept.className='studio-primary';
        accept.hidden=true;

        async function request() {
            if (waiting) return;
            error.textContent='';
            if (!note.value.trim()) {
                note.setAttribute('aria-invalid','true');
                error.textContent='Say what is wrong with this question.';
                note.focus();
                return;
            }
            note.removeAttribute('aria-invalid');
            const source=pageSource(item,cropSources);
            if (source.problem) {
                error.textContent=source.problem;
                return;
            }
            waiting=true;
            submit.disabled=true;
            status.textContent='Saving your draft…';
            try {
                await session.flush();
                const at=state.draft.questions.indexOf(item);
                if (at<0) throw new Error('This question is no longer in the draft.');
                sent=cardContent(item);
                status.textContent='Rewriting from page '+source.page+'. This can take a minute…';
                const reply=await api('fixQuestion',pageForm({revision:state.draftRev,index:at,page:source.page,
                    note:note.value.trim(),figure:figure.checked?1:0},source.file));
                if (!dialog.open) return;
                proposal=reply.unchanged ? null : reply;
                caseId=reply.caseId;
                ask.hidden=true;
                submit.hidden=true;
                accept.hidden=!proposal?.acceptable;
                cancel.textContent=proposal ? 'Keep the current question' : 'Close';
                if (reply.summary) node('p','The AI says: '+reply.summary,result);
                for (const text of reply.notes || []) node('p',text,result).className='studio-fix-note';
                const columns=node('div',null,result);
                columns.className='studio-fix-columns';
                side(columns,'Current question',reply.beforeView);
                if (proposal) side(columns,'New version',reply.afterView);
                const offered=proposal?.acceptable;
                if (proposal && !offered) {
                    node('p','The new version cannot be used, because what one of the versions accepts could not be shown. Your question is unchanged.',
                        result).className='studio-error';
                }
                status.textContent=[offered ? 'New version ready. Check it, then choose.' : 'Your question is unchanged.',
                    costText(reply.cost?.nano)].filter(Boolean).join(' · ');
                title.focus();
            } catch (failure) {
                if (!dialog.open) return;
                status.textContent='';
                error.textContent=failure.message+' Your question is unchanged.';
            } finally {
                waiting=false;
                submit.disabled=false;
            }
        }
        submit.addEventListener('click',request);
        ask.addEventListener('submit',event=>{ event.preventDefault(); request(); });
        title.tabIndex=-1;
        // Escape must not throw away a typed note or a paid-for proposal.
        protectDialogChanges(dialog,()=>!!proposal || !ask.hidden && !!note.value.trim(),actions,
            'Cancel or Keep the current question');
        dialog.addEventListener('close',()=>dialog.remove(),{once:true});
        dialog.showModal();
        note.focus();
    }

    // Mirrors stemStudioFixable: interactive activities, generated versions and
    // answer-some-parts questions are edited in their own cards.
    const fixable=item=>item.bestOf==null && !item.variants && !item.linePractice && !item.numericPractice &&
        [item,...(Array.isArray(item.parts) ? item.parts : [])].every(row=>TYPES.includes(row.type));

    return function mount(item,actions,parent) {
        if (!fixable(item)) return;
        const opener=button('Fix this question',actions,event=>{
            if (session.guardPendingFigure(event,[item])) return;
            const source=pageSource(item,cropSources);
            if (!source.problem) {
                problem.textContent='';
                reconnect.hidden=true;
                open(item,state.draft.questions.indexOf(item));
                return;
            }
            problem.textContent=source.problem;
            reconnect.hidden=!source.reconnect;
        });
        opener.dataset.fix='';
        opener.setAttribute('aria-haspopup','dialog');
        const missing=node('div',null,parent);
        missing.dataset.sourceProblem='';
        const problem=node('span','',missing);
        problem.setAttribute('role','status');
        const reconnect=button('Choose the worksheet file',missing,()=>openSource(item));
        reconnect.hidden=true;
    };
}
