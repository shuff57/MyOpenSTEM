/* Loaded inside one question's initstack closure. The visible box is authoritative. */
function plantcellStart(c) {
    const host = document.getElementById(c.id);
    if (!host || host.dataset.ready) return;
    const box = c.count ? document.getElementById('qn' + c.qn) : null;
    const many = c.count > 1;
    let writing = false;
    const mount = plantcellModel(c.parts);
    const model = mount(host, {mode: c.count ? 'identify' : 'explore', multiple: many}, choice => {
        if (!c.count) return;
        if (!box || box.disabled || box.readOnly) {
            sync(box ? box.value : c.saved.join(', '));
            return;
        }
        const ids = choice.parts || [choice.part];
        const next = c.parts.flatMap((item,i) => ids.includes(item.id) ? [i+1] : []).join(', ');
        if (next === box.value) return;
        warning.textContent = '';
        writing = true;
        box.value = next;
        box.dispatchEvent(new Event('input', {bubbles:true}));
        box.dispatchEvent(new Event('change', {bubbles:true}));
        writing = false;
    });
    host.dataset.ready = '1';
    if (!c.count) return;

    const warning = document.createElement('div');
    warning.setAttribute('role','status');
    host.appendChild(warning);
    function sync(text) {
        const values = text.split(',').map(s => s.trim());
        const valid = (many || values.length === 1) && new Set(values).size === values.length
            && values.every(v => v.length === 1 && '1234567'.includes(v));
        model.restore(valid ? values.map(v => 'p' + v) : []);
        warning.textContent = valid || !text.trim() ? '' : (many
            ? 'Use different part numbers from 1 to 7, separated by commas.'
            : 'Use one part number from 1 to 7.');
    }
    if (box) {
        /* An empty box may be a newer autosave than the previous submission. */
        sync(box.value);
        const refresh = () => { if (!writing) sync(box.value); };
        box.addEventListener('input', refresh);
        box.addEventListener('change', refresh);
    } else {
        sync(c.saved.join(', '));
    }
}
