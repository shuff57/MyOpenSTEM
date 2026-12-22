import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import {copiedLabelAnswer,labelSpellingChoice,missingLabelDescription,restoredAnswer,restoredLabels,restoredMarker,
    validLabelPositions} from './stemstudio-label-key.js?v=13';
import {confirmedLabelGroup} from './stemstudio-restore-labels.js?v=8';
import {guidedFlower,matchesFlowerLabels,rawCrop} from './stemstudio-flower-sheet.js?v=1';

// The existing split-label tool combines essays. This path keeps one question
// per printed number. Never match on the order of the answers or a filename.
const editableFields=new Set(['type','worksheetImport','sourceLabel','sourcePage','sourceWarning','index',
    'referenceKey','approved','verified','answerVerified','verification','prompt','title','points','diagram',
    'librarySection']);
const shortAnswer=text=>typeof text==='string' && text.trim() && text.trim().length<=120 &&
    !/[\r\n\t|<>]|\bor\b|_{2,}|\[blank\]|^(?:null|\?+|_)$|(?:^|\s)\d+[.):]\s/i.test(text.trim());

function protectedReason(q,suggestion) {
    if (q.approved || q.verified || q.answerVerified || q.verification) return 'Already approved or verified.';
    if (q.type!=='essay') return 'Already has a different response type.';
    if (q.rubric) return 'Written response with a teacher rubric.';
    if (!Number.isInteger(q.points) || q.points<1 || q.points>9998) return 'Check the points individually.';
    if (!shortAnswer(suggestion)) return 'Needs one short written reference.';
    if (Object.keys(q).some(key=>!editableFields.has(key))) return 'Has individual settings.';
    return '';
}

function numbered(q) {
    if (!q || q.worksheetImport!==true || !Number.isInteger(q.sourcePage) || q.sourcePage<=0 ||
        typeof q.sourceLabel!=='string' || !q.sourceLabel.trim() || typeof q.prompt!=='string' ||
        typeof (q.sourceWarning??'')!=='string' ||
        typeof q.diagram?.id!=='string' || !q.diagram.id || typeof (q.diagram.alt??'')!=='string' ||
        (q.diagram.kind??'static-image')!=='static-image' ||
        (Object.keys(q.diagram).some(k=>!['id','alt','kind'].includes(k)) && !rawCrop(q.diagram) &&
            (!q.diagram.flowerSet || !guidedFlower(q.diagram)))) return;
    const match=q.prompt.match(/^([\s\S]+)\nLabel ([1-9]\d{0,2}): ___$/);
    // A recovered drawing can say "Name" without a word bank. Reject unrelated
    // edits even if the numbered recovery notice is still on every question.
    const named=match && q.sourceWarning?.includes(restoredMarker) && /\bname\b/i.test(match[1]) &&
        /\b(?:labels?|labelled|labeled|numbered)\b/i.test(match[1]);
    if (!match || q.title!=='Page '+q.sourcePage+' · '+match[2] || q.prompt.length>2000 ||
        /\[blank\]|_{2,}|\b(?:explain|describe|justify|optional|bonus|extra credit|(?:choose|complete|label|identify|answer|do)\s+(?:any|only|at least|(?:\d+|one|two|three|four|five)\s+(?:out\s+)?of))\b/i.test(match[1]) ||
        (!named && !/\b(?:label|identify|word bank|word list)\b/i.test(match[1]))) return;
    return {stem:match[1],number:Number(match[2])};
}

// A teacher can make a drawing after setting separate answers. Inspect the
// original row and its active key without making a typed row eligible for
// another conversion. Individual spellings stay on that teacher's question.
export function labelForDrawing(q) {
    const slot=numbered(q);
    if (!slot) return;
    const suggestion=restoredAnswer(q.referenceKey,String(slot.number));
    if (q.type==='string') {
        const {blankanswer,blankalt1,blankalt2,casesensitive,...row}=q;
        if (protectedReason({...row,type:'essay'},suggestion) || !shortAnswer(blankanswer) ||
            ![blankalt1,blankalt2].every(s=>s===undefined || s==='' || shortAnswer(s)) ||
            (casesensitive!==undefined && !['','0','1'].includes(casesensitive))) return;
    } else if (protectedReason(q,suggestion)) return;
    return {...slot,suggestion};
}

// A confirmed upload is an opaque identity in this tab's WeakMap. The same
// file can be submitted twice, and a locally reopened file carries no proof.
export function separateLabelGroup(questions,item,cropSources,confirmedUploads,canCombine) {
    const slot=numbered(item);
    const source=cropSources?.get(item);
    if (!Array.isArray(questions) || !source || !confirmedUploads?.has(source)) return;
    // A reviewed legacy upload establishes identity only. It does not grant
    // permission to skip the current key, eligibility or context checks.
    const reviewed=slot?null:confirmedLabelGroup(questions,item,cropSources,confirmedUploads);
    if (!slot && reviewed?.source!==source) return;
    const stem=slot?.stem??reviewed.stem;
    const rows=[];
    if (reviewed) {
        // confirmedLabelGroup returns printed order. The first card is the
        // entry point even when its printed number is not the lowest.
        rows.push(...reviewed.rows);
        rows.sort((a,b)=>a.index-b.index);
    } else {
        for (const [index,q] of questions.entries()) {
            if (cropSources.get(q)!==source || q?.sourcePage!==item.sourcePage ||
                typeof q.prompt!=='string' || !q.prompt.startsWith(stem+'\n')) continue;
            const match=numbered(q);
            if (!match || match.stem!==stem || q.sourceLabel!==item.sourceLabel ||
                q.diagram.id!==item.diagram.id || (rows.length && index!==rows.at(-1).index+1)) return;
            rows.push({q,index,number:match.number});
        }
    }
    if (rows.length<2 || rows.length>26) return;
    for (const row of rows) {
        const {q,number}=row;
        const suggestion=restoredAnswer(q.referenceKey,String(number));
        const reason=protectedReason(q,suggestion);
        if (reviewed && (reason || suggestion!==q.referenceKey)) return;
        Object.assign(row,{suggestion,reason,eligible:!reason});
    }
    const first=rows.find(row=>row.eligible);
    if (!first || (rows[0].q!==item && first.q!==item)) return;
    // The combined review is the single entry point whenever it is safe
    // to merge, even when its first label has no suggestion of its own.
    const combined=!reviewed && !!canCombine?.(rows[0].q);
    if ((combined?rows[0]:first).q!==item) return;
    rows.sort((x,y)=>x.number-y.number);
    const numbers=rows.map(row=>row.number);
    if (!validLabelPositions(stem,numbers)) return;
    if (rows.some(({q})=>q.diagram.flowerSet) && !matchesFlowerLabels(item.diagram,rows)) return;
    if ((reviewed || rows.some(({q})=>q.sourceWarning?.includes(restoredMarker))) &&
        !rows.every(({q})=>restoredLabels(q)===numbers.join(', '))) return;
    const bank=stem.match(/\bword bank:\s*([^\n|]+)/i);
    if (bank?.[1].includes(',') && bank[1].split(',').length!==rows.length) return;
    return {rows,source,stem,combined};
}

export function offerSeparateLabels({root,node,button,field,zoomControl,imageUrl,item,card,panel,state,changed,
    cropSources,confirmedUploads,canCombine,refreshCombined}) {
    if (!numbered(item) && !confirmedLabelGroup(state.draft?.questions,item,cropSources,confirmedUploads)) return;
    const group=()=>state.draft && !state.draft.published &&
        separateLabelGroup(state.draft.questions,item,cropSources,confirmedUploads,canCombine);
    const open=button('Grade labels separately',panel,()=>review());
    open.setAttribute('aria-haspopup','dialog');
    const refresh=()=>{
        refreshCombined();
        open.hidden=group()?.combined!==false;
    };
    root.addEventListener('studio-upload-linked',refresh);
    const cards=root.querySelector('#studio-draft-questions');
    cards?.addEventListener('change',refresh);
    card.addEventListener('studio-remove',()=>{
        root.removeEventListener('studio-upload-linked',refresh);
        cards?.removeEventListener('change',refresh);
    },{once:true});
    refresh();
    return parent=>{
        if (!group()?.combined) return;
        const choice=node('p',null,parent);
        choice.className='studio-section-heading';
        const alternate=button('Grade labels separately',choice,()=>review(parent));
        alternate.setAttribute('aria-haspopup','dialog');
        node('small','To keep one question per label, choose this before editing the shared answers.',choice);
        return alternate;
    };

    function review(parent) {
        const batch=group();
        if (!batch || batch.combined!==!!parent || !card.isConnected || !cards) return refresh();
        const draft=state.draft;
        const {rows,source,stem}=batch;
        const original=rows.map(({q,index})=>({snapshot:JSON.stringify(q),card:cards.children[index]}));
        function active() {
            const now=group();
            return state.draft===draft && now?.source===source && now.rows.length===rows.length &&
                now.rows.every(({q,index},i)=>rows[i].q===q && rows[i].index===index &&
                    original[i].card?.isConnected && original[i].card===cards.children[index] &&
                    original[i].snapshot===JSON.stringify(q));
        }
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-label-review';
        dialog.setAttribute('aria-label','Grade labels separately');
        dialog.onclose=()=>dialog.remove();
        const heading=node('h2','Grade labels separately',dialog);
        heading.tabIndex=-1;
        heading.autofocus=true;
        node('p','Choose labels for automatic grading. Each keeps its own question, points and private reference. You can undo this edit.',dialog);
        node('p',stem,dialog).style.whiteSpace='pre-wrap';
        const image=node('img');
        const picture=node('div',null,dialog);
        picture.className='studio-label-picture';
        zoomControl(picture,image,node,button);
        let target;
        const jump=button('',picture,()=>{
            if (!target) return;
            const options=target.closest('details');
            if (options) options.open=true;
            target.focus({preventScroll:true});
            target.scrollIntoView({block:'center'});
        });
        jump.style.marginInlineStart='.4rem';
        function check(parent,text) {
            const input=field(parent,text,false,null,{type:'checkbox'});
            input.parentElement.prepend(input);
            input.parentElement.style.minHeight='44px';
            return input;
        }
        const eligible=rows.filter(row=>row.eligible);
        const alt=eligible[0].q.diagram.alt || '';
        const shared=eligible.every(({q})=>(q.diagram.alt || '')===alt);
        const replace=shared?null:check(dialog,'Use one description for selected questions');
        const description=field(dialog,'Student image description for selected questions',
            shared && !missingLabelDescription(alt)?alt:'',null,{rows:2});
        description.maxLength=500;
        description.parentElement.hidden=!shared;
        node('small','Describe the numbered drawing without revealing answers. Unselected questions keep their own descriptions.',dialog);
        const all=check(dialog,eligible.length===1?'Select the remaining label':'Select all '+eligible.length+' eligible labels');
        node('small','The suggestions are unverified. A slash is literal. Enter other accepted spellings separately.',dialog);
        for (const row of rows) {
            const {number,q,index}=row;
            const name='Label '+number;
            const box=node('fieldset',null,dialog);
            box.style.minWidth='0';
            node('legend',name+' · Question '+(index+1)+' · '+q.points+(q.points===1?' point':' points'),box);
            if (!row.eligible) {
                node('small',row.reason+' This question stays unchanged.',box);
                continue;
            }
            if (!shared) node('small','Current image description · '+(q.diagram.alt || 'Missing'),box);
            row.pick=check(box,'Grade label '+number+' automatically');
            row.note=node('small','Suggested answer · '+row.suggestion,box);
            const keys=node('div',null,box);
            row.keys=keys;
            row.answer=field(keys,'Answer for label '+number,row.suggestion,null);
            const spelling=node('div',null,keys);
            const other=node('details',null,keys);
            node('summary','Accepted spellings and case',other).style.minHeight='44px';
            row.alt1=field(other,'Alternate 1 for label '+number,'',null);
            row.alt2=field(other,'Alternate 2 for label '+number,'',null);
            row.exact=check(other,'Match case for label '+number);
            row.inputs=[row.answer,row.alt1,row.alt2];
            row.spelling=labelSpellingChoice({host:spelling,position:number,node,answer:row.answer,exact:()=>row.exact.checked,
                alternates:()=>[row.alt1.value,row.alt2.value],changed:()=>{ checkedKeys.checked=false; update(); }});
            for (const input of row.inputs) {
                input.maxLength=120;
                input.style.minHeight='44px';
            }
        }
        const checkedAlt=check(dialog,'I reviewed the selected image descriptions for students');
        const checkedKeys=check(dialog,'I checked each selected number and answer against the drawing');
        const status=node('p','',dialog);
        status.setAttribute('role','status');
        status.id='studio-separate-label-status';
        const actions=node('div',null,dialog);
        actions.className='studio-actions';
        button('Cancel',actions,()=>dialog.close());
        const apply=button('Apply grading',actions,commit);
        apply.className='studio-primary';
        let stale=false;
        const chosen=()=>eligible.filter(row=>row.pick.checked);
        const values=row=>{
            const [answer,first,second]=row.inputs.map(input=>input.value.trim());
            const added=row.spelling.value();
            return [answer,first||added?.blankalt1||'',second||added?.blankalt2||''];
        };
        const studentAlt=row=>shared || replace.checked ? description.value.trim() : row.q.diagram.alt || '';
        function warning(selected) {
            if (stale) return ['The questions changed. Cancel and reopen to review the current questions.'];
            if (!image.complete || !image.naturalWidth) return ['The drawing must load before you can apply grading.'];
            if (!selected.length) return ['Select at least one label for automatic grading.',all,'Choose labels'];
            const answers=rows.flatMap(({q,suggestion})=>[suggestion,q.referenceKey,q.blankanswer,q.blankalt1,q.blankalt2])
                .concat(selected.flatMap(values)).filter(shortAnswer);
            for (const row of selected) {
                const label='Label '+row.number;
                const alt=studentAlt(row);
                const altControl=description.parentElement.hidden?replace:description;
                if (missingLabelDescription(alt) || alt.length>500)
                    return [label+' needs a description of the drawing for students.',altControl,'Describe image'];
                if (copiedLabelAnswer(alt,answers))
                    return ['Remove the copied answer from the student image description.',altControl,'Describe image'];
                const entries=values(row);
                const forms=new Set();
                for (const [i,entry] of entries.entries()) {
                    if (i && !entry) continue;
                    const input=row.inputs[i];
                    if (!shortAnswer(entry)) return [label+' needs one short answer per field.',input,'Fix label '+row.number];
                    const text=entry.normalize().replace(/\s+/g,' ');
                    const form=row.exact.checked?text:text.toLowerCase();
                    if (forms.has(form)) return [label+' has duplicate accepted answers.',input,'Fix label '+row.number];
                    forms.add(form);
                }
            }
            if (!checkedAlt.checked || !checkedKeys.checked)
                return ['Confirm the image descriptions and selected answers below the labels.',
                    checkedAlt.checked?checkedKeys:checkedAlt,'Review '+selected.length];
            return [];
        }
        function update() {
            const selected=chosen();
            all.checked=selected.length===eligible.length;
            all.indeterminate=!!selected.length && !all.checked;
            for (const row of eligible) {
                row.keys.hidden=!row.pick.checked;
                row.note.hidden=row.pick.checked;
            }
            description.parentElement.hidden=!shared && !replace.checked;
            image.alt=shared || replace.checked ? description.value : alt;
            const [message,next,action]=warning(selected);
            if (target && next!==target) target.removeAttribute('aria-describedby');
            target=next;
            if (target) target.setAttribute('aria-describedby',status.id);
            jump.hidden=!target;
            jump.textContent=action || '';
            const text=message || selected.length+' selected. Check the changed questions before assigning.';
            if (text!==status.textContent) status.textContent=text;
            status.className=message && selected.length?'studio-error':'';
            apply.disabled=!!message;
        }
        all.onchange=()=>{
            for (const row of eligible) {
                row.pick.checked=all.checked;
                if (!all.checked) row.spelling.reset();
            }
            checkedAlt.checked=checkedKeys.checked=false;
            update();
        };
        for (const row of eligible) {
            row.pick.onchange=()=>{ row.spelling.reset(); checkedAlt.checked=checkedKeys.checked=false; update(); };
            for (const answer of row.inputs)
                answer.oninput=()=>{ row.spelling.reset(); checkedKeys.checked=false; update(); };
            row.exact.onchange=()=>{ row.spelling.reset(); checkedKeys.checked=false; update(); };
        }
        if (replace) replace.onchange=()=>{ checkedAlt.checked=false; update(); };
        description.oninput=()=>{ checkedAlt.checked=false; update(); };
        checkedAlt.onchange=checkedKeys.onchange=update;
        image.onload=image.onerror=update;
        image.src=imageUrl(item.diagram.id);
        update();
        dialog.showModal();

        function commit() {
            update();
            if (!dialog.open || apply.disabled) return;
            if (!active()) {
                stale=true;
                for (const row of eligible) row.spelling.reset();
                checkedKeys.checked=false;
                update();
                return;
            }
            const changes=new Map();
            for (const row of chosen()) {
                const [blankanswer,blankalt1,blankalt2]=values(row);
                const next={type:'string',blankanswer};
                if (blankalt1) next.blankalt1=blankalt1;
                if (blankalt2) next.blankalt2=blankalt2;
                if (row.exact.checked) next.casesensitive='1';
                if (studentAlt(row)!==(row.q.diagram.alt || '')) next.diagram={...row.q.diagram,alt:studentAlt(row)};
                changes.set(row.q,next);
            }
            const proposal={...draft,questions:draft.questions.map(q=>changes.has(q)?{...q,...changes.get(q)}:q)};
            if (!fitsDraft(proposal,state.draftRev,changes.size*100)) {
                status.textContent='This would exceed the draft size limit. Choose fewer labels.';
                return;
            }
            dialog.close();
            parent?.close();
            // Keep question identities so source comparisons and Undo still
            // use the same upload. Invalidate only the changed review states.
            for (const {q,index} of rows) if (changes.has(q)) {
                cards.children[index].dispatchEvent(new Event('studio-edit'));
                Object.assign(q,changes.get(q));
            }
            changed();
            cards.children[rows.find(row=>changes.has(row.q)).index]?.querySelector('[data-review-field="blankanswer"]')?.focus();
        }
    }
}
