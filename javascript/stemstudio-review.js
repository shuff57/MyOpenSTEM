// The source check signs the original warning. Correct its presentation only.
export function reviewMessage(item) {
    const warning=item.sourceWarning || '';
    if (!item.answerVerified) return warning;
    return warning.replace('No answer was supplied. Verify the prompt and add a key or use manual grading.',
        item.verified ? 'This key was generated and checked.' :
        'This key was generated and checked. Check the original prompt.');
}

// A successful independent check is evidence for the teacher. Only the
// teacher's own decision clears a card for publication or the library.
export const awaitsApproval = q => Boolean(q.worksheetImport && q.approved !== true);
export const needsReview = q => awaitsApproval(q) && q.verified !== true;

export function reviewCounts(items) {
    const imports = items.filter(q => q.worksheetImport);
    const pending = imports.filter(awaitsApproval).length;
    const review = imports.filter(needsReview).length;
    return {review, ready:pending-review, approved:imports.length-pending};
}

export function reviewSummary(items) {
    const {review,ready,approved} = reviewCounts(items);
    const messages=[];
    if (review) messages.push(review + (review===1 ? ' needs review' : ' need review'));
    if (ready) messages.push(ready + ' awaiting approval');
    if (approved) messages.push(approved + ' approved');
    return messages.join(' · ');
}

// Only display additional radio choices when the import explicitly asks
// for them. A legacy radio card can retain values from a select-all edit.
export function choiceFields(item, fields) {
    const base=fields[item.type] || {};
    if (item.type!=='choices' || ![4,5,6].includes(item.choiceSlots)) return base;
    const extended={...base};
    for (let i=4;i<=item.choiceSlots;i++) extended['wrong'+i]=fields.multans['wrong'+i];
    return extended;
}

export function clearWorksheetCheck(item) {
    item.verified=item.answerVerified=item.approved=false;
    for (const key of ['answerSeal','answerCheck','sourceCheck','verification']) delete item[key];
}

// Keep the editor in step with studioMultipartPartLimit. A long labeling
// exercise can include one-blank written parts with no pin or automatic key.
export function partLimit(item) {
    if (item.bestOf) return 6;
    if (item.parts.some(p=>p.type!=='essay' && p.type!=='string')) return 8;
    if (!item.diagram?.id || item.parts.some(p=>p.type==='essay' &&
        (p.pin!=null || typeof p.prompt!=='string' || p.prompt.match(/_{2,}|\[blank\]/gi)?.length!==1))) return 12;
    return 26;
}

export function reviewFilter(items, only, cards) {
    const pending=items.filter(awaitsApproval).length;
    const active=only && pending>0;
    items.forEach((q,i)=>{
        const card=cards[i];
        if (!card) return;
        const waiting=awaitsApproval(q);
        const flagged=needsReview(q);
        card.hidden=active && !waiting;
        card.classList.toggle('studio-flagged',flagged);
        card.classList.toggle('studio-awaiting',waiting && !flagged);
        const badge=card.querySelector('.studio-review-badge');
        if (badge) badge.textContent=flagged?'Needs review':waiting?'Awaiting approval':'Teacher approved';
    });
    return {active,pending};
}

export function progressText(progress) {
    if (!progress) return '';
    const stage={redraw:'Rebuilding figure',conversion:'Reading pages and building figures',answers:'Writing answer keys',
        verification:'Checking answers independently',source:'Comparing with the worksheet'}[progress.stage] || 'Importing';
    const seconds=progress.seconds;
    return [stage,progress.questions ? progress.keys+' of '+progress.questions+' keys available' : '',
        Math.floor(seconds/60)+'m '+String(seconds%60).padStart(2,'0')+'s'].filter(Boolean).join(' · ');
}

// Rank locally. No worksheet text leaves the editor when browsing replacements.
export function suggestFigures(entries, item) {
    const tokens=text=>new Set((text.toLowerCase().match(/[a-z0-9]{3,}/g)||[])
        .map(w=>w.replace(/s$/,'')).filter(w=>!['the','and','for','with','from','each','what','find','figure','diagram','question','shown','use','worksheet','thi','that','page'].includes(w)));
    const words=tokens([item.prompt,item.diagram?.alt,...(item.parts||[]).map(p=>p.prompt)].join(' '));
    return entries.map(e=>{
        const title=tokens(e.title+' '+e.id);
        const description=tokens(e.description || '');
        let score=0;
        for (const term of words) score+=title.has(term)?5:description.has(term)?1:0;
        return {e,score};
    }).sort((a,b)=>b.score-a.score).map(({e})=>e);
}
