const dollars = new Intl.NumberFormat('en-US', {
    style:'currency', currency:'USD', minimumFractionDigits:2, maximumFractionDigits:6
});

export function costLabels(usage, reused = false) {
    const money = nano => nano > 0 && nano < 1000 ? '<$0.000001' : dollars.format(nano / 1e9);
    const total = money(usage.total);
    const last = usage.latest === null ? 'Waiting for usage' : money(usage.latest);
    const details = [];
    if (reused) details.push('Reused latest import · $0.00 added');
    if (usage.running || usage.latest !== null) {
        details.push((usage.running ? 'Import so far' : 'Latest import') + ' · ' + last);
        if (usage.pages) details.push(usage.pages + (usage.pages === 1 ? ' page' : ' pages'));
        details.push(usage.calls + (usage.calls === 1 ? ' priced call' : ' priced calls'));
    }
    if (usage.estimated) details.push('Includes estimated OpenAI charges');
    if (usage.partial) details.push('Partial usage · actual cost may be higher');
    return {total, detail:details.join(' · ')};
}

// Ignore responses from an earlier request after a new upload finishes.
export function importCounter(fetchUsage, render, schedule = setTimeout, cancel = clearTimeout, page = globalThis.document) {
    let timer, generation = 0, uploading = false, watching = false, failures = 0;
    let suspended = false, disposed = false;
    function stop() {
        generation++;
        cancel(timer);
    }
    function poll() {
        if (!watching || page?.hidden || suspended || disposed) return;
        const current = generation;
        timer = schedule(async () => {
            if (generation !== current) return;
            let result;
            try {
                result = await fetchUsage();
            } catch (error) {
                if (generation !== current) return;
                // Retry only the status read. A reload, unlike a live POST,
                // has no final response to restart a missed progress update.
                if (!(error?.status >= 400 && error.status < 500) && ++failures <= 2) return poll();
                watching = false;
                render(null, false, null, true);
                return;
            }
            if (generation !== current) return;
            failures = 0;
            const {usage,progress} = result;
            watching = Boolean(uploading || usage?.running || progress);
            render(usage,false,progress);
            if (generation === current) poll();
        }, 4000 * 2 ** failures);
    }
    function visibility() { stop(); poll(); }
    function hide(event) {
        if (!event.persisted) return dispose();
        suspended = true;
        stop();
    }
    function show() {
        if (!suspended) return;
        suspended = false;
        poll();
    }
    function dispose() {
        disposed = true;
        stop();
        page?.removeEventListener('visibilitychange', visibility);
        page?.defaultView?.removeEventListener('pagehide', hide);
        page?.defaultView?.removeEventListener('pageshow', show);
    }
    page?.addEventListener('visibilitychange', visibility);
    page?.defaultView?.addEventListener('pagehide', hide);
    page?.defaultView?.addEventListener('pageshow', show);
    return {
        begin() {
            if (disposed) return;
            stop();
            failures = 0;
            uploading = watching = true;
            poll();
        },
        update(usage, reused = false, progress = null) {
            if (disposed) return;
            stop();
            failures = 0;
            uploading = false;
            watching = Boolean(usage?.running || progress);
            render(usage, reused, progress);
            poll();
        },
        dispose
    };
}
