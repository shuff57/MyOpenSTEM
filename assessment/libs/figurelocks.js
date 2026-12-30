/* Native figure players write to an ordinary answer input. A read-only
   question or a disabled fieldset must stop mouse and keyboard writes as
   soon as it locks, even before the change reaches the observer. */
(()=>{
    if (typeof document==='undefined' || globalThis.FigureLocks) return;
    function locked(input) {
        return !input || !input.isConnected || input.readOnly || input.matches(':disabled') ||
            Boolean(input.closest('[data-readonly-question]'));
    }

    /* One observer per document. Weak entries allow removed questions to
       be collected. Only inspect fields inside changed subtrees. */
    const watchers=new WeakMap();
    function affected(node,changed) {
        if (node.nodeType!==1) return;
        if (watchers.has(node)) changed.add(node);
        for (const input of node.querySelectorAll('input,textarea')) {
            if (watchers.has(input)) changed.add(input);
        }
    }
    const observer=new MutationObserver(records=>{
        const changed=new Set();
        for (const record of records) {
            const node=record.target;
            if (record.type==='attributes') {
                if (record.attributeName==='data-readonly-question' || node.matches('fieldset')) affected(node,changed);
                else if (watchers.has(node)) changed.add(node);
            } else {
                for (const child of record.addedNodes) affected(child,changed);
                for (const child of record.removedNodes) affected(child,changed);
                /* A disabled fieldset exempts descendants of its first legend. */
                if (node.nodeName==='FIELDSET' && node.disabled) affected(node,changed);
            }
        }
        for (const input of changed) {
            const entry=watchers.get(input);
            const state=locked(input);
            if (!entry || entry.state===state) continue;
            entry.state=state;
            for (const refresh of entry.callbacks) refresh();
        }
    });
    observer.observe(document,{attributes:true,attributeFilter:['disabled','readonly','data-readonly-question'],
        childList:true,subtree:true});

    function watch(input,refresh) {
        if (!input) return ()=>{};
        let entry=watchers.get(input);
        if (!entry) {
            entry={state:locked(input),callbacks:new Set()};
            watchers.set(input,entry);
        }
        entry.callbacks.add(refresh);
        return ()=>{
            entry.callbacks.delete(refresh);
            if (!entry.callbacks.size && watchers.get(input)===entry) watchers.delete(input);
        };
    }
    globalThis.FigureLocks={locked,watch};
})();
