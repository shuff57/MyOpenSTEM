// Question order, parts, rubrics and source evidence are a single unit. There
// are no stable question IDs with which to merge two edited lists safely.
export function combineDrafts(base, local, remote) {
    if (!base || !local || !remote || base.published || local.published || remote.published) return null;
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

export function draftRecovery({byId, api, state, session, renderDraft, invalidateDraft}) {
    const warning = byId('save-warning');
    const retry = byId('retry-draft');
    const review = byId('review-draft');
    const dialog = byId('conflict');
    const explanation = byId('conflict-note');
    const combine = byId('combine');
    const close = byId('keep-editing');
    const separate = byId('open-saved');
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
    review.onclick = async () => {
        combine.hidden = true;
        separate.hidden = true;
        explanation.textContent = 'Looking up the saved draft…';
        dialog.showModal();
        // A close followed by a new review may race a slow read.
        const ticket = ++request;
        try {
            const {draft: latest} = await api('load');
            if (ticket !== request || !dialog.open) return;
            const merged = combineDrafts(session.savedDraft(), state.draft, latest.document);
            if (!merged || !Number.isInteger(latest.revision)) {
                explanation.textContent = 'Both tabs changed the same part of the draft. Open the saved draft in a new tab and copy your edits into it. This tab will keep your version.';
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
            combine.onclick = async () => {
                // Recheck the revision on the server. A third writer must get
                // the same protection as the first two.
                combine.disabled = close.disabled = true;
                dialog.oncancel = event => event.preventDefault();
                try {
                    const {revision} = identical ? latest : await api('autosave', {draft:merged, revision:latest.revision});
                    if (revision !== latest.revision + (identical ? 0 : 1)) throw new Error();
                    if (JSON.stringify(merged.questions) === JSON.stringify(state.draft.questions)) {
                        merged.questions = state.draft.questions; // retain tab-only crop sources
                    }
                    state.draft = merged;
                    state.draftRev = revision;
                    session.reset();
                    invalidateDraft();
                    renderDraft();
                    const title = merged.title || 'Untitled draft';
                    const name = title.length>52 ? title.slice(0,52)+'…' : title;
                    byId('check-note').textContent = (identical ? 'Using the saved copy of “' : 'Both edits saved in “')+name+'”.';
                    dialog.close();
                    byId('save-draft').focus({preventScroll:true});
                } catch (error) {
                    combine.hidden = true;
                    explanation.textContent = error.status === 409
                        ? 'The saved draft changed again. Keep editing, then review the latest version.'
                        : 'Couldn’t confirm the save. Your edits are still here. Check your connection and review again.';
                } finally {
                    combine.disabled = close.disabled = false;
                    dialog.oncancel = null;
                }
            };
        } catch {
            if (ticket === request) explanation.textContent = 'Couldn’t open the saved version. Check your connection and review again.';
        }
    };
    return report;
}
