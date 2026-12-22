import {fitsDraft} from './stemstudio-draft-size.js?v=1';

// Ask the local compiler only on demand. Nothing here can approve a key.
// Use the existing edit handlers so changes have one undo step and a save.
export function expressionReview({state,item,card,review,node,button,promptInput,typeInput,api,clearReview,root}) {
    const details=node('details',null,review);
    details.className='studio-expression-review';
    node('summary','How this expression is graded',details);
    const status=node('p','',details);
    status.setAttribute('role','status');
    const actions=node('div',null,details);
    let generation=0;
    const close=()=>{
        generation++;
        details.open=false;
        actions.replaceChildren();
        status.textContent='';
    };
    for (const name of ['input','change','studio-edit']) card.addEventListener(name,close);

    details.addEventListener('toggle',async()=>{
        const id=++generation;
        actions.replaceChildren();
        if (!details.open) return;
        const old=JSON.stringify(item);
        const current=()=>details.isConnected && details.open && generation===id &&
            !state.draft.published && state.draft.questions.includes(item) && JSON.stringify(item)===old;
        status.textContent='Checking the directions and key…';
        try {
            const {notice,description,suggestion}=await api('expressionOptions',{item});
            if (!current()) return;
            if (!description) throw Error();
            status.textContent=description;
            const apply=(manual)=>{
                if (!current() || state.busy) return;
                const value=manual?{...item,type:'essay',referenceKey:item.referenceKey?.trim()||item.expression}:
                    {...item,prompt:suggestion.prompt};
                const questions=state.draft.questions.map(q=>q===item?value:q);
                if (!fitsDraft({...state.draft,questions},state.draftRev)) {
                    status.textContent='This change would exceed the draft limit. Shorten the draft first.';
                    return;
                }
                const index=state.draft.questions.indexOf(item);
                if (notice && item.sourceWarning?.includes(notice)) {
                    const rest=item.sourceWarning.replace(notice,'').trim();
                    if (rest) item.sourceWarning=rest;
                    else delete item.sourceWarning;
                }
                clearReview();
                if (manual) {
                    typeInput.value='essay';
                    typeInput.dispatchEvent(new Event('change',{bubbles:true}));
                    const next=root.querySelector('#studio-draft-questions')?.children[index];
                    next?.querySelector('[data-review-field="referenceKey"]')?.focus();
                } else {
                    promptInput.value=value.prompt;
                    promptInput.dispatchEvent(new Event('input',{bubbles:true}));
                    promptInput.focus();
                }
            };
            if (suggestion) {
                node('strong','Student prompt after this change',actions);
                const prompt=node('p',suggestion.prompt,actions);
                prompt.style.whiteSpace='pre-wrap';
                prompt.style.overflowWrap='anywhere';
                button(suggestion.action,actions,()=>apply(false));
            }
            if (notice) {
                node('p','Free response keeps the private reference for manual grading. Review the question again after changing it.',actions);
                button('Use Free response',actions,()=>apply(true));
            }
        } catch {
            if (current()) status.textContent='Could not check this expression. Check the prompt and key, then close and reopen these grading details.';
        }
    });
}
