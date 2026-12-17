const dollars = new Intl.NumberFormat('en-US', {
    style:'currency', currency:'USD', minimumFractionDigits:2, maximumFractionDigits:6
});

export function costLabels(usage, reused = false) {
    const money = nano => nano > 0 && nano < 1000 ? '<$0.000001' : dollars.format(nano / 1e9);
    const total = money(usage.total);
    const last = usage.latest === null ? 'Waiting for usage' : money(usage.latest);
    const details = [];
    if (reused) details.push('Reused verified questions · $0.00 added');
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
export function importCounter(fetchUsage, render, schedule = setTimeout, cancel = clearTimeout) {
    let timer, generation = 0, uploading = false;
    function stop() {
        generation++;
        cancel(timer);
    }
    function poll() {
        const current = generation;
        timer = schedule(async () => {
            if (generation !== current) return;
            try {
                const {usage,progress} = await fetchUsage();
                if (generation !== current) return;
                render(usage,false,progress);
                if (uploading || usage?.running || progress) poll();
            } catch {
                if (generation === current && uploading) poll();
            }
        }, 4000);
    }
    return {
        begin() { stop(); uploading = true; poll(); },
        update(usage, reused = false, progress = null) {
            stop();
            uploading = false;
            render(usage, reused, progress);
            if (usage?.running || progress) poll();
        }
    };
}
