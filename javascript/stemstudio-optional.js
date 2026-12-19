// Keep individual points in the draft so switching rules is reversible.
export function optionalScoring(item, card, {node, field, invalidateDraft, renderDraft}) {
    const section = node('div', null, card);
    section.className = 'studio-best-of';
    const count = item.parts.length;
    const required = item.bestOf;
    const choices = {all: 'All parts, individual points'};
    for (let i=1; i<count; i++) choices['any'+i] = 'Any '+i+' of '+count;
    const select = field(section, 'Full credit for', required ? 'any'+required : 'all', value => {
        const parent = card.parentElement;
        const index = Array.from(parent.children).indexOf(card);
        if (value === 'all') delete item.bestOf;
        else item.bestOf = Number(value.slice(3));
        card.dispatchEvent(new Event('studio-edit'));
        invalidateDraft();
        renderDraft();
        parent.children[index]?.querySelector('.studio-best-of select')?.focus({preventScroll:true});
    }, {choices});
    const hint = node('p', '', section);
    hint.id = 'studio-scoring-' + Array.from(card.parentElement.children).indexOf(card);
    select.setAttribute('aria-describedby', hint.id);
    const describe = () => {
        const unsupported = item.parts.some(p=>p.type!=='number' || p.units || p.sigfigs);
        for (const option of select.options) option.disabled = unsupported && option.value!=='all';
        if (unsupported) {
            hint.textContent = 'To allow a choice of parts, use numeric answers and clear required units and significant figures. You can specify units in each prompt.';
        } else if (required) {
            hint.textContent = 'Any '+required+' correct '+(required===1?'answer earns':'answers earn')+' full credit. '+
                (required>1?'Each correct answer earns 1/'+required+' of the total, up to full credit. ':'')+
                'Blanks and extra wrong answers cost nothing. The gradebook records one score. Select all parts to restore individual points.';
        } else {
            hint.textContent = 'Each part counts toward the grade. To let students skip parts, choose how many correct answers earn full credit.';
        }
    };
    describe();
    card.addEventListener('input',describe);
}
