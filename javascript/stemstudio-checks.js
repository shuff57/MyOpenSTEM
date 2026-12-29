// Keep the server's check results separate from save state. An incomplete
// question can be saved, and a successful check does not save a draft.
export function draftChecks({byId, state, navigation, node, renderEngineCheck}) {
    const note = byId('check-note');
    const next = byId('next-issue');
    const review = byId('review-all');
    const preview = byId('preview');
    const cards = byId('draft-questions');
    const order = byId('order');
    let issues = [];

    function clear() {
        for (const {hint, field, row} of issues) {
            hint.remove();
            row.removeAttribute('aria-describedby');
            row.classList.remove('studio-has-issue');
            if (field) {
                field.removeAttribute('aria-invalid');
                field.removeAttribute('aria-describedby');
            }
        }
        issues = [];
        byId('check-progress').textContent = '';
        note.textContent = '';
        note.classList.remove('studio-error');
        next.hidden = review.hidden = true;
        review.onclick = null;
        byId('activity-review')?.remove();
        byId('activity-library-note')?.remove();
        preview.replaceChildren();
        byId('publish').disabled = byId('save-library').disabled = byId('repair').disabled = true;
    }

    function flag({index, error}) {
        const card = cards.children[index];
        const item = state.draft.questions[index];
        const row = order.children[index];
        const hint = node('p', error);
        hint.className = 'studio-issue';
        hint.id = 'studio-issue-'+index;
        hint.tabIndex = -1;
        // Only assign blame to a control when there is a concrete failure
        // there. Other messages give the teacher the whole question to inspect.
        const points = card.querySelector('[data-points]');
        const prompt = card.querySelector('[data-prompt]');
        let field;
        if (!points.value || !points.validity.valid) {
            field = points;
            hint.textContent = 'Enter a whole number from 1 to 9,998 for Points.';
        } else if (!item.worksheetImport && item.type!=='multipart' && !prompt.value.trim()) {
            field = prompt;
        }
        if (field) {
            field.setAttribute('aria-invalid','true');
            field.setAttribute('aria-describedby',hint.id);
        }
        card.querySelector('legend').after(hint);
        row.classList.add('studio-has-issue');
        row.setAttribute('aria-describedby',hint.id);
        issues.push({index, hint, field, row});
    }

    function showIssue(issue) {
        navigation.go(issue.index, undefined, issue.field || issue.hint);
    }

    next.onclick = () => {
        const current = navigation.position().index;
        showIssue(issues.find(issue=>issue.index>current) || issues[0]);
    };

    function show(checks) {
        clear();
        const count = state.draft.questions.length;
        if (!Array.isArray(checks) || !count || checks.length!==count ||
            !checks.every((check,i) => check?.index===i && (check.error || check.html))) {
            throw new Error('Some check results are missing. Check the draft again.');
        }
        const details = node('details', null, preview);
        const summary = node('summary', count===1 ? 'Review the checked question' : 'Review all '+count+' questions', details);
        review.onclick = () => {
            details.open = true;
            renderAll();
            const target = byId('activity-review') || summary;
            target.focus({preventScroll:true});
            target.scrollIntoView({block:'start'});
        };
        // Large drafts should only lay out the full review on request.
        details.ontoggle = renderAll;
        function renderAll() {
            if (!details.open || details.childElementCount>1) return;
            for (const check of checks) {
                const card = node('article', null, details);
                const points = check.error ? '' : ' · '+check.points+(check.points===1 ? ' point' : ' points');
                node('h3', 'Question '+(check.index+1)+points, card);
                renderEngineCheck(card, check, {student:true});
                const edit = node('button','Edit question '+(check.index+1),card);
                edit.type = 'button';
                edit.onclick = () => {
                    details.open = false;
                    navigation.go(check.index);
                };
            }
        }
        checks.filter(check=>check.error).forEach(flag);
        if (issues.length) {
            note.textContent = issues.length===1 ? 'Question '+(issues[0].index+1)+' needs attention before adding the draft.'
                : issues.length+' questions need attention before adding the draft.';
            note.classList.add('studio-error');
            next.hidden = issues.length===1;
        } else {
            note.textContent = (count===1 ? '1 question checked.' : count+' questions checked.') +
                (state.draft.published ? '' : ' Draft only.');
            review.hidden = false;
        }
    }

    function focus(origin) {
        if (byId('draft').hidden) return;
        if (issues.length) showIssue(issues[0]);
        else origin.focus({preventScroll:true});
    }

    return {show, clear, focus};
}
