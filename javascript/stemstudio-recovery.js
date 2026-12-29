// Question order, parts, rubrics and source evidence are a single unit. There
// are no stable question IDs with which to merge two edited lists safely.
export function combineDrafts(base, local, remote) {
    if (![base,local,remote].every(draft=>Array.isArray(draft?.questions) && !draft.published)) return null;
    const merged = {};
    for (const field of new Set([...Object.keys(base), ...Object.keys(local), ...Object.keys(remote)])) {
        const original = JSON.stringify(base[field]);
        const mine = JSON.stringify(local[field]);
        const theirs = JSON.stringify(remote[field]);
        if (mine !== theirs && mine !== original && theirs !== original) return null;
        const source = mine === original ? remote : local;
        if (Object.hasOwn(source, field)) merged[field] = source[field];
    }
    return merged;
}

// There is no need to match or merge lists when the entire draft is
// identical apart from one prompt. Exclude ambiguous duplicates, imports,
// checked sources and structured items. The teacher chooses the whole text.
function promptDifference(base, local, remote) {
    if (![base,local,remote].every(draft=>Array.isArray(draft?.questions) && !draft.published &&
        draft.questions.length===base.questions.length)) return -1;
    const index = base.questions.findIndex((q,i)=>q.prompt!==local.questions[i]?.prompt);
    if (index<0) return -1;
    const original = base.questions[index];
    if (!['essay','number','numfunc','string','choices','multans','matching','chemeqn'].includes(original.type) ||
        original.worksheetImport || original.diagram || original.variants || original.parts ||
        original.sourceLabel || original.sourceCheck || 'approved' in original || 'verified' in original) return -1;
    const values = [base,local,remote].map(draft=>draft.questions[index]?.prompt);
    if (!values.every(text=>typeof text==='string' && text.trim()) || new Set(values).size!==3) return -1;
    const signature = item=>JSON.stringify({...item,prompt:''});
    const key = signature(original);
    if (base.questions.some((q,i)=>i!==index && signature(q)===key)) return -1;
    const exceptPrompt = draft=>JSON.stringify({...draft,questions:draft.questions.map((q,i)=>
        i===index ? {...q,prompt:''} : q)});
    const otherFields = exceptPrompt(base);
    return [local,remote].every(draft=>exceptPrompt(draft)===otherFields) ? index : -1;
}

export function draftRecovery({byId, api, state, session, navigation, renderDraft, invalidateDraft}) {
    const warning = byId('save-warning');
    const retry = byId('retry-draft');
    const review = byId('review-draft');
    const dialog = byId('conflict');
    const explanation = byId('conflict-note');
    const combine = byId('combine');
    const close = byId('keep-editing');
    const separate = byId('open-saved');
    const wording = byId('wording');
    const saveWording = byId('save-wording');
    let request = 0;
    const link = new URL(location.href);
    link.searchParams.set('tab', 'draft');
    link.hash = '';
    separate.href = link.href;

    function report(error) {
        warning.hidden = !error;
        byId('draft-alert').hidden = !error;
        const conflict = error?.status === 409;
        byId('save-draft').disabled = conflict || !state.draft.questions.length || Boolean(state.draft.published);
        byId('check').disabled = conflict || !state.draft.questions.length;
        if (!error) return;
        review.hidden = !conflict;
        retry.hidden = conflict;
        byId('save-reason').textContent = conflict
            ? 'Another tab saved a different version. Your edits are still here. Review both before leaving.'
            : error.status === 422 ? error.message
            : error.status === 403 ? 'Your session may have ended. Keep this tab open and sign in again in a new tab.'
            : 'Couldn’t confirm the save. Keep this tab open, check your connection and try again.';
    }

    retry.onclick = async () => {
        retry.disabled = true;
        await session.save();
        retry.disabled = false;
        if (!byId('draft').hidden) {
            const next = warning.hidden ? byId('save-draft') : retry.hidden ? review : retry;
            next.focus({preventScroll:true});
        }
    };
    close.onclick = () => dialog.close();
    function clearChoices() {
        combine.hidden = separate.hidden = wording.hidden = saveWording.hidden = true;
        saveWording.disabled = true;
        combine.onclick = saveWording.onclick = null;
        for (const choice of wording.querySelectorAll('input')) choice.checked = false;
        byId('wording-mine').textContent = byId('wording-saved').textContent = '';
    }
    wording.onchange = () => { saveWording.disabled = !wording.querySelector(':checked'); };

    async function accept(latest, draft, message, {alreadySaved=false, otherWording}={}) {
        // Even an explicit choice of wording is conditional on the exact
        // revision the teacher saw. A third writer may have saved since then.
        combine.disabled = saveWording.disabled = wording.disabled = close.disabled = true;
        dialog.oncancel = event => event.preventDefault();
        try {
            const {revision, document:stored} = alreadySaved ? latest : await api('autosave', {draft, revision:latest.revision});
            if (revision !== latest.revision + (alreadySaved ? 0 : 1)) throw new Error();
            draft = stored ?? draft;
            if (JSON.stringify(draft.questions) === JSON.stringify(state.draft.questions)) {
                draft.questions = state.draft.questions; // retain tab-only crop sources
            }
            state.draft = draft;
            state.draftRev = revision;
            session.reset(otherWording);
            invalidateDraft();
            renderDraft();
            byId('check-note').textContent = message;
            dialog.close();
            if (otherWording) navigation.go(otherWording.index);
            else byId('save-draft').focus({preventScroll:true});
        } catch (error) {
            clearChoices();
            explanation.textContent = error.status === 409
                ? 'The saved draft changed again. Keep editing, then review the latest version.'
                : 'Couldn’t confirm the save. Your edits are still here. Check your connection and review again.';
        } finally {
            combine.disabled = wording.disabled = close.disabled = false;
            dialog.oncancel = null;
            if (dialog.open) close.focus();
        }
    }

    function choosePrompt(latest, index) {
        const saved = latest.document.questions[index].prompt;
        explanation.textContent = 'Only this prompt differs. Choose one version to keep. Undo can restore the other wording in this tab.';
        byId('wording-title').textContent = 'Question '+(index+1);
        byId('wording-mine').textContent = state.draft.questions[index].prompt;
        byId('wording-saved').textContent = saved;
        wording.hidden = saveWording.hidden = separate.hidden = false;
        if (document.activeElement===close) wording.querySelector('input').focus();
        saveWording.onclick = () => {
            const choice = wording.querySelector(':checked');
            if (!choice) return;
            const questions = state.draft.questions.slice();
            const keepSaved = choice.value==='saved';
            const otherWording = {index,prompt:keepSaved ? questions[index].prompt : saved};
            if (keepSaved) questions[index] = {...questions[index],prompt:saved};
            const message = (keepSaved ? 'Kept the saved wording' : 'Saved your wording')+' for question '+(index+1)+'.';
            accept(latest,{...state.draft,questions},message,{otherWording});
        };
    }

    review.onclick = async () => {
        clearChoices();
        explanation.textContent = 'Looking up the saved draft…';
        dialog.showModal();
        // A close followed by a new review may race a slow read.
        const ticket = ++request;
        try {
            const {draft: latest} = await api('load');
            if (ticket !== request || !dialog.open) return;
            if (!Number.isInteger(latest?.revision) || !Array.isArray(latest.document?.questions)) throw new Error();
            const {base,local} = session.recoveryCopies();
            const merged = combineDrafts(base, local, latest.document);
            if (!merged) {
                const index = promptDifference(base,local,latest.document);
                if (index>=0) return choosePrompt(latest,index);
                explanation.textContent = 'These versions need a closer look. Open the saved draft in a new tab and copy over the edits you want to keep. This tab will keep your version.';
                separate.hidden = false;
                return;
            }
            const identical = JSON.stringify(merged) === JSON.stringify(latest.document);
            const title = merged.title !== state.draft.title ? ' The saved title is “' + merged.title + '”.' : '';
            explanation.textContent = identical
                ? 'The saved version already includes your changes. Continuing with it starts a new undo history.'
                : 'The changes are in different parts of the draft.' + title + ' You can save both in one draft. This starts a new undo history.';
            combine.textContent = identical ? 'Continue with saved copy' : 'Save both changes';
            combine.hidden = false;
            const name = merged.title || 'Untitled draft';
            const short = name.length>52 ? name.slice(0,52)+'…' : name;
            const message = (identical ? 'Using the saved copy of “' : 'Both edits saved in “')+short+'”.';
            combine.onclick = () => accept(latest,merged,message,{alreadySaved:identical});
        } catch {
            if (ticket === request) explanation.textContent = 'Couldn’t open the saved version. Check your connection and review again.';
        }
    };
    return report;
}
