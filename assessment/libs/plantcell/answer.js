/* The visible box is authoritative in both the player and Studio. */
function plantcellStart(c, host = document.getElementById(c.id),
        box = c.count ? document.getElementById('qn' + c.qn) : null) {
    if (!host || host.dataset.ready) return;
    const many = c.count > 1, flower = c.flower === true;
    const limit = flower ? 10 : 7;
    const allowed = Array.from({length:limit}, (_,i) => String(i+1));
    const locks = window.FigureLocks;
    let writing = false, disposed = false;
    let restored, latest;
    const locked = () => !!(c.count && (!box || !box.isConnected || (locks ? locks.locked(box) :
        box.readOnly || box.matches(':disabled') || box.closest('[data-readonly-question]'))));
    const current = () => box ? box.value : (c.saved || []).join(', ');
    const mount = flower ? flower3dModel(c.parts) : plantcellModel(c.parts);
    const model = mount(host, {mode: c.count ? 'identify' : 'explore', multiple: many,
        requested: c.count, readOnly: locked()}, (choice, original) => {
        if (!c.count || disposed) return;
        /* Also guard events in the same task as a server lock, before
           the MutationObserver has updated the controls. */
        if (!host.isConnected || locked() || current() !== latest) {
            sync(current());
            return;
        }
        const ids = choice.parts || [choice.part];
        const next = original ? restored.text :
            c.parts.flatMap((item,i) => ids.includes(item.id) ? [i+1] : []).join(', ');
        if (next === box.value) return;
        showFormat(original ? restored : null);
        writing = true;
        latest = box.value = next;
        box.dispatchEvent(new Event('input', {bubbles:true}));
        box.dispatchEvent(new Event('change', {bubbles:true}));
        writing = false;
        if (current() !== latest) sync(current());
    });
    host.dataset.ready = '1';
    if (!c.count) return model;

    const warning = document.createElement('div');
    warning.setAttribute('role','status');
    const directions = host.previousElementSibling;
    const descriptions = [];
    let assignedId;
    if (box) {
        /* Sanitized Studio previews omit IDs and the same question can
           appear more than once. Bind only this specimen's directions. */
        let prefix = host.id || 'plant-response', n = 0;
        while (document.getElementById(prefix + '-format') || document.getElementById(prefix + '-directions')) {
            prefix = 'plant-response-' + (++n);
        }
        warning.id = prefix + '-format';
        const existing = (box.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
        const marker = 'studio-specimen-' + (flower ? 'flower3d' : 'plantcell') + '-' + c.count;
        if (directions?.classList.contains(marker)) {
            if (!directions.id) directions.id = assignedId = prefix + '-directions';
            if (!existing.includes(directions.id)) descriptions.push(directions.id);
        }
        if (!existing.includes(warning.id)) descriptions.push(warning.id);
        box.setAttribute('aria-describedby', existing.concat(descriptions).join(' '));
    }
    host.appendChild(warning);
    function showFormat(state) {
        warning.textContent = state?.warning || '';
        if (state?.pending) {
            /* A complete-looking selection must not mask invalid text on
               reload or Undo. This status is next to the numbered controls. */
            const info = host.querySelector('.fl-plant-info');
            if (info) info.textContent = (locked() ? 'Answer locked · ' : '') +
                'Incomplete list · ' + state.pending + ', …';
        }
    }
    function sync(text) {
        const tooLong = flower && (text.length > 512 || new TextEncoder().encode(text).length > 512);
        /* The assessment also converts zero-width spaces on submission.
           Keep the original box value for autosave and native matching. */
        const parsed = text.replace(/\u200B/g,' ');
        const values = tooLong ? [] : parsed.split(',').map(s => s.trim());
        /* A single trailing comma starts the next choice. Show the
           preceding parts for editing only. Do not submit or repair the
           typed value until the learner makes a change on the model. */
        const open = many && values.length > 1 && values.at(-1) === '';
        if (open) values.pop();
        const valid = values.length > 0 && (many || values.length === 1) && new Set(values).size === values.length
            && values.every(v => allowed.includes(v));
        model.restore(valid ? values.map(v => 'p' + v) : [], text.length > 0);
        const pending = valid && open ? values.join(', ') : '';
        let message = '';
        if (pending) {
            message = locked() ? 'The answer ended with a comma.' :
                'Edit your choices on the model or remove the last comma.';
        } else if (!valid && parsed.trim()) {
            message = many ? 'Use different part numbers from 1 to ' + limit + ', separated by commas.' :
                'Use one part number from 1 to ' + limit + '.';
        }
        /* Each external edit starts a new model history. A first undo back
           to this state should restore even a partially typed answer. */
        restored = {text, warning: message, pending};
        showFormat(restored);
        latest = text;
    }
    /* An empty box may be a newer autosave than the previous submission. */
    sync(current());
    const refresh = () => { if (!writing) sync(current()); };
    let stopWatching;
    if (box) {
        box.addEventListener('input', refresh);
        box.addEventListener('change', refresh);
        const lockChanged = () => {
            if (disposed) return;
            model.setReadOnly(locked());
            refresh();
        };
        if (locks) {
            stopWatching = locks.watch(box, lockChanged);
        } else {
            /* A standalone preview can load this script without the shared watcher. */
            const observer = new MutationObserver(lockChanged);
            observer.observe(box, {attributes:true, attributeFilter:['readonly','disabled']});
            stopWatching = () => observer.disconnect();
        }
    }
    const destroy = model.destroy;
    model.destroy = () => {
        if (disposed) return;
        disposed = true;
        restored = latest = null;
        stopWatching?.();
        box?.removeEventListener('input', refresh);
        box?.removeEventListener('change', refresh);
        if (assignedId && directions.id === assignedId) directions.removeAttribute('id');
        if (box && descriptions.length) {
            const rest = (box.getAttribute('aria-describedby') || '').split(/\s+/).filter(id=>id && !descriptions.includes(id));
            if (rest.length) box.setAttribute('aria-describedby', rest.join(' '));
            else box.removeAttribute('aria-describedby');
        }
        warning.remove();
        delete host.dataset.ready;
        destroy();
    };
    return model;
}
if (typeof window !== 'undefined') window.plantcellStart = plantcellStart;
