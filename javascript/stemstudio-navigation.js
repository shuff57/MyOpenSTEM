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
    const move = byId('move-to');
    const moveDialog = byId('move');
    const destination = byId('move-position');
    const student = byId('student');
    const live = byId('live');
    const nav = byId('question-nav');
    const actions = byId('draft-actions');
    const editedPrompts = new WeakSet();
    let index = Math.max(0, Number.isInteger(history.state?.studioIndex) ? history.state.studioIndex : 0);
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
        const moveLabel = 'Move question '+(index+1);
        if (move.textContent !== moveLabel) {
            move.textContent = moveLabel;
            move.setAttribute('aria-label','Move question '+(index+1)+' to a new position');
        }
        move.hidden = total<3 || filtered;
        previous.disabled = !index;
        next.disabled = index >= total-1;
        const row = list.children[index];
        const current = list.querySelector('[aria-current]');
        if (current !== row) {
            current?.removeAttribute('aria-current');
            row?.setAttribute('aria-current','step');
        }
        if (row && !row.hidden) tabStop(row);
        if (row && !row.hidden && !list.contains(document.activeElement) && list.clientHeight) {
            const top = row.getBoundingClientRect().top - list.getBoundingClientRect().top;
            if (top < 5 || top+row.offsetHeight > list.clientHeight-5) {
                list.scrollTop += top - (list.clientHeight-row.offsetHeight)/2;
            }
        }
        for (const [n, card] of Array.from(cards.children).entries()) {
            card.classList.toggle('studio-current', n===index);
            const hide = !all.checked && n!==index;
            if (!filtered && card.hidden!==hide) card.hidden = hide;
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
    // A late warning can grow the footer over a field that was already focused.
    if (window.ResizeObserver) {
        new ResizeObserver(() => {
            const field = document.activeElement;
            if (!cards.contains(field)) return;
            const rect = field.getBoundingClientRect();
            if (rect.top<innerHeight && rect.bottom>0) requestAnimationFrame(reveal);
        }).observe(actions);
    }

    function go(n, sub, control) {
        if (picker.open) picker.close();
        if (find.value) {
            find.value = '';
            filter();
        }
        if (filtered && cards.children[n]?.hidden) byId('filter-review').click();
        if (!items().length) {
            byId('new').focus();
            return;
        }
        select(Math.max(0, Math.min(n, items().length-1)));
        const card = cards.children[index];
        const target = card.querySelectorAll('fieldset')[sub] || card;
        part = target===card ? undefined : sub;
        const field = (typeof control==='string' ? target.querySelector(control) : control)
            || target.querySelector('[data-prompt]') || target.querySelector('textarea');
        if (!field) return;
        const details = field.closest('details');
        if (details) details.open = true;
        field.focus({preventScroll:true});
        target.scrollIntoView({block:'start'});
        reveal();
    }

    // One Tab stop in the vertical list, even on the 100-question limit.
    function tabStop(row) {
        const prior = list.querySelector('[tabindex="0"]');
        if (prior===row) return;
        if (prior) prior.tabIndex = -1;
        if (row) row.tabIndex = 0;
    }

    function filter() {
        const term = find.value.trim().toLowerCase();
        let count = 0;
        items().forEach((q, i) => {
            const row = list.children[i];
            const match = !term || term === String(i+1) || term === '#'+(i+1) ||
                [q.title,q.prompt,...(q.parts || []).map(p=>p.prompt)].join(' ').toLowerCase().includes(term);
            const hidden = !match;
            if (row.hidden!==hidden) row.hidden = hidden;
            if (match) count++;
        });
        tabStop(list.querySelector('[aria-current]:not([hidden])') || list.querySelector('button:not([hidden])'));
        move.disabled = Boolean(term);
        const found = byId('found');
        found.hidden = !term;
        found.textContent = count ? count+(count===1?' match':' matches') : 'No matches. Try a number or a word in the question.';
    }

    function rowFor(i) {
        const row = document.createElement('button');
        row.type = 'button';
        row.tabIndex = -1;
        row.onfocus = () => tabStop(row);
        row.draggable = true;
        row.title = 'Edit this question or drag to reorder';
        row.onclick = () => go(i);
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
        if (e.target.matches('[data-prompt]')) editedPrompts.add(e.target);
        if (e.target.matches('input,textarea,select')) lastEdit = {part, field:e.target};
    });
    function resume() {
        if (!items().length || state.busy || (!lastField && !lastEdit)) return;
        // Tabbing from an edited prompt to Preview passes through other
        // fields. Resume where the teacher typed, not at an incidental stop.
        if (lastEdit?.field.isConnected) go(index, lastEdit.part, lastEdit.field);
        else go(index, part, lastField?.isConnected ? lastField : null);
    }

    // After a structural change the new prompt has no native text history.
    // Once the teacher types, leave text undo and redo to the browser.
    byId('draft').addEventListener('keydown', e => {
        if (e.defaultPrevented || e.isComposing || e.altKey || !(e.ctrlKey || e.metaKey) ||
            e.target.closest('dialog, [contenteditable]') || state.busy) return;
        const key = e.key.toLowerCase();
        if (key!=='z' && key!=='y') return;
        if (e.target.matches('input, textarea, select') &&
            (!e.target.matches('[data-prompt]') || editedPrompts.has(e.target))) return;
        const action = byId(key==='y' || e.shiftKey ? 'redo-draft' : 'undo-draft');
        if (action.disabled) return;
        e.preventDefault();
        action.click();
    });

    // Keep Tab within the open dialog. Native Escape and the return control
    // both close it. Nested dialogs handle their own key events.
    for (const dialog of [student, picker, moveDialog, byId('conflict')]) {
        dialog.addEventListener('keydown', e => {
            if (e.key!=='Tab' || e.altKey || e.metaKey || e.ctrlKey || e.target.closest('dialog')!==dialog) return;
            const stops = [...dialog.querySelectorAll('button, input, textarea, select, a[href], summary, [tabindex]')]
                .filter(el=>el.tabIndex>=0 && !el.matches(':disabled') && el.getClientRects().length);
            // A named radio group is one Tab stop. With no selection the
            // browser enters it at opposite ends for Tab and Shift+Tab.
            const sameStop = (a,b) => a===b || (a?.type==='radio' && a.name && b.type==='radio' &&
                a.name===b.name && a.form===b.form);
            const first = stops[0], last = stops.at(-1);
            if (!sameStop(e.shiftKey ? first : last,e.target)) return;
            e.preventDefault();
            const destination = e.shiftKey ? last : first;
            (stops.find(el=>el.checked && sameStop(destination,el)) || destination).focus();
        });
    }

    // Preview the neighbors after removal from the old position, especially
    // on a phone where the teacher can no longer see the question list.
    let returnToList = false;
    function moveContext() {
        const to = destination.valueAsNumber-1;
        const hint = byId('move-context');
        byId('confirm-move').disabled = !destination.validity.valid || to===index;
        if (!destination.validity.valid) {
            hint.textContent = 'Enter a whole number from 1 to '+items().length+'.';
            return;
        }
        const others = items().filter((_,n)=>n!==index);
        const name = q => {
            const text = q.title?.trim() || q.prompt?.trim() || 'Untitled question';
            return '“'+(text.length>48 ? text.slice(0,48)+'…' : text)+'”';
        };
        const before = others[to-1], after = others[to];
        hint.textContent = before && after ? 'After '+name(before)+' and before '+name(after)+'.'
            : before ? 'Last, after '+name(before)+'.' : 'First, before '+name(after)+'.';
    }
    function openMove(n) {
        if (filtered || items().length<3) return;
        select(n);
        returnToList = picker.open;
        if (returnToList) picker.close();
        const item = items()[index];
        const title = (item.title || item.prompt || '').trim().slice(0,80);
        byId('move-heading').textContent = 'Move question '+(index+1)+(title ? ' · '+title : '');
        byId('move-range').textContent = 'New position (1 to '+items().length+')';
        destination.max = items().length;
        destination.value = index+1;
        moveContext();
        moveDialog.showModal();
        destination.select();
    }
    move.onclick = () => openMove(index);
    destination.oninput = moveContext;
    moveDialog.onclose = () => {
        if (!returnToList) return;
        byId('questions-toggle').click();
        move.focus();
    };
    byId('cancel-move').onclick = () => moveDialog.close();
    byId('move-form').onsubmit = event => {
        event.preventDefault();
        const to = destination.valueAsNumber-1;
        if (!destination.validity.valid || to===index) return;
        returnToList = false;
        moveDialog.close();
        reorder(index,to);
    };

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
            const number = find.value.trim().replace(/^#/,'');
            const exact = /^\d+$/.test(number) ? list.children[Number(number)-1] : null;
            (exact || list.querySelector('button:not([hidden])'))?.click();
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
    // The browser queues the close event. Enter can reopen the dialog before
    // that event runs, in which case its contents still belong in the dialog.
    picker.onclose = () => {
        if (!picker.open) byId('outline').prepend(indexPanel);
    };
    byId('preview-question').onclick = () => {
        byId('preview-body').append(live);
        student.showModal();
        if (live.hidden) preview();
    };
    byId('preview-back').onclick = () => student.close();
    student.onclose = () => {
        if (student.open) return;
        byId('outline').append(live);
        if (!byId('live-toggle').checked) preview();
        // If the keyboard only passed through fields while inspecting the
        // question, keep the native return to the preview button.
        if (lastEdit?.field.isConnected || matchMedia('(pointer: coarse)').matches) resume();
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

    return {position, update, go, resume, openMove};
}
