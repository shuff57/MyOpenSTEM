import {fitsDraft} from './stemstudio-draft-size.js?v=1';

export function hasCoefficientFields(item) {
    if (!item?.worksheetImport || item.type!=='multipart' || !Array.isArray(item.parts)) return false;
    const reaction=typeof item.prompt==='string' && /\bBalance\b/iu.test(item.prompt) && /→|->/u.test(item.prompt);
    return item.parts.some(part=>{
        if (!part) return false;
        if (Object.hasOwn(part,'coefficientFor')) return true;
        const label=part.prompt;
        return typeof label==='string' && label.includes('Coefficient of ') &&
            (reaction || label.startsWith('Enter the smallest whole-number coefficients once each, including any 1s. ') ||
                label.startsWith('Use whole-number coefficients consistent with the printed values, including any 1s. '));
    });
}

// The comparison is private to this card. The same local solver runs again
// at save, trial and publication, even if the teacher skips this preview.
export function balanceReview({state,item,card,review,node,button,api,apply}) {
    if (!hasCoefficientFields(item)) return;
    const panel=node('details',null,review);
    panel.className='studio-expression-review studio-balance-review';
    node('summary','Review coefficients',panel);
    const status=node('p','',panel);
    status.setAttribute('role','status');
    const body=node('div',null,panel);
    let generation=0;

    const reset=()=>{
        ++generation;
        panel.open=false;
        body.replaceChildren();
        status.textContent='';
    };
    for (const event of ['input','change','studio-edit']) card.addEventListener(event,reset);

    panel.addEventListener('toggle',async()=>{
        const request=++generation;
        body.replaceChildren();
        if (!panel.open) return;
        const original=JSON.stringify(item);
        const current=()=>panel.open && panel.isConnected && generation===request && !state.draft?.published &&
            state.draft?.questions?.includes(item) && JSON.stringify(item)===original;
        status.textContent='Counting atoms on both sides…';
        try {
            const {fields,equation,directions,issue}=await api('balanceOptions',{item});
            if (!current()) return;
            if (issue && !fields) {
                status.textContent=issue;
                return;
            }
            if (!equation || !Array.isArray(fields) || fields.length!==item.parts.length ||
                fields.some((field,i)=>!field?.formula || !/^[1-9]\d{0,2}$/.test(field.number) ||
                    (item.parts[i].coefficientFor && field.formula!==item.parts[i].coefficientFor))) throw Error();
            const changed=fields.filter(f=>f.change);
            status.textContent=changed.length?'Compare the saved answers with the balanced equation.':
                'The coefficients balance every element in the printed equation.';
            node('strong',equation.replace(' -> ',' → '),body);
            node('p',directions,body);
            if (!changed.length) return;
            const list=node('ul',null,body);
            fields.forEach((f,i)=>{
                if (!f.change) return;
                const previous=String(item.parts[i].number??'').trim() || 'blank';
                node('li','Part '+(i+1)+' · '+f.formula+' · '+previous+' → '+f.number,list);
            });
            node('p','Only the answers listed here will change. Your printed values, points, tolerances and worksheet reference stay the same. Check the new answers before approving.',body);
            button('Use balanced coefficients',body,()=>{
                if (state.busy || !current()) return;
                const parts=item.parts.map((p,i)=>fields[i].change?{...p,number:fields[i].number}:p);
                const questions=state.draft.questions.map(q=>q===item?{...q,parts}:q);
                if (!fitsDraft({...state.draft,questions},state.draftRev)) {
                    status.textContent='The revised draft is too large to save. Shorten the draft before applying.';
                    return;
                }
                apply(parts);
            });
        } catch {
            if (current()) status.textContent='Could not check this equation. Close and reopen the review to try again.';
        }
    });
}
