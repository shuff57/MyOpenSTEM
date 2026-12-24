// The snapshot on an older assessment can predate saved per-question
// sources. Apply the same fresh review to direct and server-side copies.
export function clearPublishedReview(question) {
    if (question.worksheetImport && question.sourcePage!=null) question.sourceDetached=true;
    for (const key of ['qid','qset','questionSetId','questionsetid','published','publish','approved',
        'verified','answerVerified','verification','sourceCheck','answerCheck','answerSeal',
        'check','checks','seal','html','preview','qtext','control','qcontrol']) delete question[key];
    if (Array.isArray(question.parts)) question.parts.forEach(clearPublishedReview);
    return question;
}

export async function publishedPicker({root,state,node,field,button,api,check,append}) {
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-published-picker';
    dialog.setAttribute('aria-label','Reuse assigned questions');
    dialog.addEventListener('close',()=>dialog.remove(),{once:true});
    const heading=node('div',null,dialog);
    heading.className='studio-section-heading';
    node('h2','Reuse assigned questions',heading);
    button('Close',heading,()=>dialog.close());
    node('p','Copy a question you added to this assessment in Studio. You’ll get the original picture, answers and grading settings. Later changes in the assessment editor stay with the assigned question.',dialog);
    const search=field(dialog,'Find by title','',render,{type:'search'});
    search.autofocus=true;
    search.disabled=true;
    const status=node('p','Loading assigned questions…',dialog);
    status.setAttribute('role','status');
    const list=node('ol',null,dialog);
    const more=button('Show more',dialog,()=>render(search.value,shown+25));
    more.hidden=true;
    const start=state.draft;
    const active=()=>dialog.open && dialog.isConnected;
    const ensureDraft=()=>{
        if (state.draft!==start) throw new Error('The draft changed. Close this list and reopen it on the current draft.');
        check();
    };
    let questions=[],shown=0,busy=false;
    function render(term='',limit=25) {
        const needle=term.toLocaleLowerCase().trim();
        const items=questions.filter(q=>q.title.toLocaleLowerCase().includes(needle) || '#'+q.id===needle);
        const previous=limit>25?shown:0;
        if (!previous) list.replaceChildren();
        shown=Math.min(limit,items.length);
        for (const q of items.slice(previous,shown)) {
            const row=node('li',null,list);
            row.className='studio-published-row';
            const info=node('div',null,row);
            node('strong',q.title,info);
            const details=node('small','#'+q.id+' · '+q.points+' '+(q.points===1?'point':'points')+' assigned',info);
            details.id='studio-assigned-'+q.id;
            const copy=button('Copy to draft',row,()=>select(q));
            copy.setAttribute('aria-label','Copy to draft · '+q.title);
            copy.setAttribute('aria-describedby',details.id);
        }
        status.classList.remove('studio-error');
        status.textContent=!questions.length?'No editable copies here yet. New questions you assign in Studio will appear here.':
            !items.length?'No titles match. Try another search.':'Showing '+shown+' of '+items.length+'.';
        more.hidden=shown===items.length;
        if (previous) list.children[previous]?.querySelector('button')?.focus();
    }
    function report(err) {
        status.textContent=err.message || 'Could not load the question. Close and reopen the list to try again.';
        status.classList.add('studio-error');
        status.scrollIntoView({block:'nearest'});
    }
    async function select(q) {
        if (busy || !active()) return;
        try {
            ensureDraft();
            busy=list.inert=more.disabled=search.disabled=true;
            status.textContent='Opening the editable copy…';
            const {question}=await api('copyPublished',{id:q.id});
            if (!active()) return;
            ensureDraft();
            if (!question?.type) throw new Error('The editable copy is unavailable. Close and reopen this list.');
            const fresh=clearPublishedReview(question);
            dialog.close();
            append(fresh);
        } catch(err) {
            if (active()) report(err);
        } finally {
            busy=list.inert=more.disabled=search.disabled=false;
        }
    }
    dialog.showModal();
    try {
        ensureDraft();
        const result=await api('publishedQuestions',{});
        if (!active()) return;
        ensureDraft();
        if (!Array.isArray(result.questions)) throw new Error('The list could not be loaded. Reopen it to try again.');
        questions=result.questions;
        render();
        if (questions.length) {
            search.disabled=false;
            search.focus({preventScroll:true});
        }
    } catch(err) {
        if (active()) report(err);
    }
}
