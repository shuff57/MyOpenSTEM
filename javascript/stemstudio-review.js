// The source check signs the original warning. Correct its presentation only.
export function reviewMessage(item) {
    const warning=item.sourceWarning || '';
    if (!item.answerVerified) return warning;
    return warning.replace('No answer was supplied. Verify the prompt and add a key or use manual grading.',
        item.verified ? 'This key was generated and checked.' :
        'This key was generated and checked. Check the original prompt.');
}

export const needsReview = q => Boolean(q.worksheetImport && !q.verified && !q.approved);

export function reviewFilter(items, only, cards) {
    const pending=items.filter(needsReview).length;
    const active=only && pending>0;
    items.forEach((q,i)=>{
        const card=cards[i];
        if (!card) return;
        const flagged=needsReview(q);
        card.hidden=active && !flagged;
        card.classList.toggle('studio-flagged',flagged);
        const badge=card.querySelector('.studio-review-badge');
        if (badge) badge.textContent=flagged?'Needs review':q.verified?'Verified':'Teacher approved';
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
