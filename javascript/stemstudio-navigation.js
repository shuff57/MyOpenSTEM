// Navigation is local to this browser entry. No editor state goes into a
// question, its source checks or the saved document.
export function draftNavigation({root, byId, state, preview, reorder}) {
    const cards = byId('draft-questions');
    const list = byId('order');
    const find = byId('find');
    const picker = byId('questions-picker');
    const indexPanel = byId('question-index');
    const all = byId('show-all');
    const previous = byId('previous-question');
    const next = byId('next-question');
    const student = byId('student');
    const live = byId('live');
    const nav = byId('question-nav');
    const actions = byId('draft-actions');
    let index = history.state?.studioIndex ?? 0;
    let part, lastField, lastEdit, drag, filtered = false;
    const items = () => state.draft.questions;

    function position() {
        return {index, part};
    }

    function showCurrent() {
        const total = items().length;
        const position = byId('position');
        const progress = total ? (index+1)+' of '+total : '';
        if (position.textContent !== progress) position.textContent = progress;
        previous.disabled = !index;
        next.disabled = index >= total-1;
        const row = list.children[index];
        const current = list.querySelector('[aria-current]');
        if (current !== row) {
            current?.removeAttribute('aria-current');
            row?.setAttribute('aria-current','step');
        }
        if (row && !row.hidden && list.clientHeight && !list.contains(document.activeElement)) {
            const top = row.getBoundingClientRect().top - list.getBoundingClientRect().top;
            if (top < 5 || top+row.offsetHeight > list.clientHeight-5) {
                list.scrollTop += top - (list.clientHeight-row.offsetHeight)/2;
            }
        }
        for (const [n, card] of Array.from(cards.children).entries()) {
            card.classList.toggle('studio-current', n===index);
            if (!filtered) card.hidden = !all.checked && n!==index;
        }
        if (total && history.state?.studioIndex !== index) {
            history.replaceState({...history.state, studioIndex:index}, '');
        }
    }

    function select(n) {
        if (index === n) return;
        index = n;
        part = lastField = lastEdit = undefined;
        showCurrent();
        preview();
    }

    // Browser focus scrolling cannot account for the sticky action bar or for
    // the virtual keyboard moving over a field that already had focus.
    function reveal() {
        const field = document.activeElement;
        if (!cards.contains(field) || !field.getClientRects().length) return;
        const box = field.getBoundingClientRect();
        const viewport = window.visualViewport;
        const offset = viewport?.offsetTop || 0;
        const top = Math.max(offset, nav.getBoundingClientRect().bottom) + 8;
        const bottom = Math.min(offset+(viewport?.height || innerHeight), actions.getBoundingClientRect().top) - 8;
        if (box.top < top || box.bottom > bottom) {
            const space = Math.max(0, bottom-top-box.height);
            window.scrollBy(0, box.top-top-space/2);
        }
    }
    window.visualViewport?.addEventListener('resize', () => requestAnimationFrame(reveal));
    cards.addEventListener('focusin', () => requestAnimationFrame(reveal));

    function go(n, sub, control) {
        if (picker.open) picker.close();
        if (filtered && cards.children[n]?.hidden) byId('filter-review').click();
        if (!items().length) {
            byId('new').focus();
            return;
        }
        select(Math.max(0, Math.min(n, items().length-1)));
        const card = cards.children[index];
        const target = card.querySelectorAll('fieldset')[sub] || card;
        const field = (typeof control==='string' ? target.querySelector(control) : control)
            || target.querySelector('[data-prompt]') || target.querySelector('textarea');
        if (!field) return;
        const details = field.closest('details');
        if (details) details.open = true;
        field.focus({preventScroll:true});
        target.scrollIntoView({block:'start'});
        reveal();
    }

    function filter() {
        const term = find.value.trim().toLowerCase();
        let count = 0;
        items().forEach((q, i) => {
            const row = list.children[i];
            const text = [q.title,q.prompt,...(q.parts || []).map(p=>p.prompt)].join(' ').toLowerCase();
            const match = !term || term === String(i+1) || text.includes(term);
            row.hidden = !match;
            if (match) count++;
        });
        const found = byId('found');
        found.hidden = !term;
        found.textContent = count ? count+(count===1?' match':' matches') : 'No matches. Try a number or a word in the question.';
    }

    function rowFor(i) {
        const row = document.createElement('button');
        row.type = 'button';
        row.draggable = true;
        row.onclick = () => {
            find.value = '';
            filter();
            go(i);
        };
        row.ondragstart = e => {
            drag = i;
            e.dataTransfer.setData('text/plain',String(i));
        };
        row.ondragend = () => { drag = undefined; };
        row.ondragover = e => {
            if (drag === undefined) return;
            e.preventDefault();
            row.classList.add('drop');
        };
        row.ondragleave = () => row.classList.remove('drop');
        row.ondrop = e => {
            if (drag === undefined) return;
            e.preventDefault();
            row.classList.remove('drop');
            if (drag !== i) {
                select(drag);
                reorder(drag, i);
            }
            drag = undefined;
        };
        return row;
    }

    function update(onlyFlagged) {
        const questions = items();
        filtered = onlyFlagged;
        const total = questions.reduce((sum,q)=>sum+Number(q.points || 0),0);
        byId('question-count').textContent = '('+questions.length+')';
        byId('totals').textContent = total+(total===1?' point':' points');
        byId('draft-title').hidden = !questions.length;
        byId('new').classList.toggle('studio-primary', !questions.length);
        byId('jump').hidden = !questions.length;
        byId('show-all-label').hidden = filtered || questions.length < 2;
        if (list.childElementCount !== questions.length) {
            list.replaceChildren(...questions.map((_,i)=>rowFor(i)));
        }
        questions.forEach((q,i)=>{
            const row = list.children[i];
            const text = (i+1)+'. '+(q.title?.trim() || q.prompt?.trim() || 'Untitled question').slice(0,80);
            if (row.textContent !== text) row.textContent = text;
        });
        if (index >= questions.length) select(Math.max(0, questions.length-1));
        filter();
        showCurrent();
    }

    cards.addEventListener('focusin', e => {
        const n = Array.from(cards.children).findIndex(card=>card.contains(e.target));
        if (n < 0) return;
        select(n);
        const sub = Array.from(cards.children[n].querySelectorAll('fieldset')).findIndex(p=>p.contains(e.target));
        part = sub < 0 ? undefined : sub;
        if (e.target.matches('input,textarea,select')) lastField = e.target;
    });
    cards.addEventListener('input', e => {
        if (e.target.matches('input,textarea,select')) lastEdit = {part, field:e.target};
    });
    function resume() {
        if (!items().length || state.busy) return;
        // Tabbing from an edited prompt to Preview passes through other
        // fields. Resume where the teacher typed, not at an incidental stop.
        if (lastEdit?.field.isConnected) go(index, lastEdit.part, lastEdit.field);
        else go(index, part, lastField?.isConnected ? lastField : null);
    }

    previous.onclick = () => go(index-1);
    next.onclick = () => go(index+1);
    all.onchange = () => {
        showCurrent();
        go(index);
    };
    byId('jump').onclick = () => go(index);
    find.oninput = filter;
    find.onkeydown = e => {
        if (e.isComposing) return;
        if (e.key==='Enter') {
            e.preventDefault();
            list.querySelector('button:not([hidden])')?.click();
        } else if (e.key==='ArrowDown') {
            e.preventDefault();
            list.querySelector('button:not([hidden])')?.focus();
        } else if (e.key==='Escape' && find.value) {
            e.preventDefault();
            find.value='';
            filter();
        }
    };
    list.onkeydown = e => {
        if (!['ArrowUp','ArrowDown','Home','End'].includes(e.key)) return;
        const shown = Array.from(list.querySelectorAll('button:not([hidden])'));
        const at = shown.indexOf(e.target);
        e.preventDefault();
        if (e.key==='Home') shown[0]?.focus();
        if (e.key==='End') shown.at(-1)?.focus();
        if (e.key==='ArrowUp') (shown[at-1] || find).focus();
        if (e.key==='ArrowDown') shown[at+1]?.focus();
    };
    byId('questions-toggle').onclick = () => {
        picker.append(indexPanel);
        picker.showModal();
        // Don't open a phone keyboard over the list until the teacher searches.
        if (!matchMedia('(pointer: coarse)').matches) find.focus();
        showCurrent();
    };
    byId('close-questions').onclick = () => picker.close();
    picker.onclose = () => byId('outline').prepend(indexPanel);
    byId('preview-question').onclick = () => {
        byId('preview-body').append(live);
        student.showModal();
        if (live.hidden) preview();
    };
    byId('preview-back').onclick = () => student.close();
    student.onclose = () => {
        byId('outline').append(live);
        if (!byId('live-toggle').checked) preview();
        resume();
    };
    const tools = byId('more-tools');
    root.addEventListener('click', e=>{
        if (tools.open && !e.target.closest('#studio-more-tools summary')) tools.open = false;
    });
    tools.onkeydown = e=>{
        if (e.key === 'Escape') {
            tools.open = false;
            tools.querySelector('summary').focus();
        }
    };

    return {position, update, go, resume};
}
