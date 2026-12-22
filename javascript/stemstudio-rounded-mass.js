import {worksheetRow,tableModes} from './stemstudio-cell-grading.js?v=10';

// The importer supplies a proposal, never a grade. A teacher can adopt the
// convention for an unchanged table, or enter the missing keys by hand.
export const instruction = 'If neither an isotope nor a neutron count is given, round the element’s standard atomic weight to the nearest whole number to estimate its mass number. Subtract the atomic number from that estimate to find the neutron count.';

// Compare all rows, including given text, alternative answers and weights.
// Key order inside a cell can change on a draft round trip.
export const signature = rows => JSON.stringify(rows, (_, value) =>
    value && typeof value === 'object' && !Array.isArray(value)
        ? Object.fromEntries(Object.entries(value).sort(([a],[b]) => a.localeCompare(b))) : value);

function proposals(rows) {
    if (!Array.isArray(rows) || !Array.isArray(rows[0]) || rows[0].some(h => typeof h !== 'string')) return [];
    const headers = rows[0].map(h => h.trim().toLowerCase());
    const mass = headers.indexOf('mass number'), neutrons = headers.indexOf('neutrons');
    const atomic = headers.indexOf('atomic number'), symbol = headers.findIndex(h => h === 'symbol' || h === 'element symbol');
    if ([mass,neutrons,atomic,symbol].includes(-1) || new Set(headers).size !== headers.length) return [];
    const read = cell => typeof cell === 'string' ? cell : cell?.answer;
    const result = [];
    for (let r = 1; r < rows.length; r++) {
        const row = rows[r];
        if (!Array.isArray(row) || row.length !== headers.length) return [];
        if (!row.some(c => c?.roundedSuggestion !== undefined)) continue;
        if (row.some((c,i) => i !== mass && i !== neutrons && c?.roundedSuggestion !== undefined)) return [];
        const pair = [mass,neutrons].map(c => row[c]);
        if (pair.some(c => c?.answer !== '' || c.options?.length || c.accept?.length ||
            typeof c.roundedSuggestion !== 'string' || !/^(?:0|[1-9]\d{0,2})$/.test(c.roundedSuggestion))) return [];
        const [m,n] = pair.map(c => c.roundedSuggestion);
        const element = read(row[symbol]), z = read(row[atomic]);
        if (!/^[A-Z][a-z]?$/.test(element) || !/^[1-9]\d{0,2}$/.test(z) || Number(m) - Number(z) !== Number(n)) return [];
        result.push({r,element,mass,neutrons,m,n});
    }
    return result;
}

function estimates(item) {
    const plan = proposals(item.table?.roundedSource);
    const directions = item.table?.roundedDirections;
    if (!plan.length || typeof directions !== 'string' || !/\bperiodic table\b/i.test(directions) ||
        /\b(?:isotopes?|ions?|charge|never|not|without|don['’]t|round(?:ing|ed)?|nearest|truncate|decimal|significant)\b/i.test(directions)) return [];
    return plan;
}

function needsReview(item,plan) {
    const modes=tableModes(item);
    return !!modes && plan.some(({r,mass,neutrons})=>[mass,neutrons].some(c=>
        modes[r+'.'+c]==='reviewEstimate'));
}

export function roundedMassPlan(item) {
    const plan=estimates(item);
    return needsReview(item,plan)?[]:plan;
}

const mounted = new WeakMap();

export function mountRoundedMassReview({item,wrap,node,button,invalidateDraft,renderDraft}) {
    // The row/column tools rebuild this wrapper in place.
    mounted.get(wrap)?.abort();
    const card = wrap.closest('fieldset');
    if (!card || item.type !== 'table' || item.worksheetImport !== true) return;
    const plan = estimates(item);
    if (!plan.length) return;
    const directions = item.table.roundedDirections;
    const prompt = directions+'\n'+instruction;
    const original = signature(item.table.roundedSource);
    const details = node('details', null, wrap);
    details.dataset.roundedMass = '';
    const summary = node('summary', '', details);
    const content = node('div', null, details);
    node('p', 'Standard atomic weights are averages. These classroom estimates do not identify a unique isotope. Check that this convention fits the worksheet before filling the key.', content);
    const heading = node('strong', '', content);
    node('p', instruction, content);
    const list = node('ul', null, content);
    for (const {r,element,m,n} of plan) {
        const row = worksheetRow(item.table,r);
        node('li', row+' · '+element+' · Mass number '+m+' · Neutrons '+n, list);
    }
    const status = node('p', '', details);
    status.setAttribute('role', 'status');
    const apply = button('Use rounded estimates', details, () => {
        if (!details.open || !details.isConnected || !card.contains(details)) return;
        const parent = card.parentElement;
        const index = Array.from(parent.children).indexOf(card);
        // Separate this edit from recent typing in browsers that leave
        // keyboard focus in the last input when a button is clicked.
        apply.focus({preventScroll:true});
        if (!refresh()) return;
        for (const {r,mass,neutrons} of plan) {
            for (const col of [mass,neutrons]) {
                const cell = item.table.rows[r][col];
                cell.answer = cell.roundedSuggestion;
                delete cell.roundedSuggestion;
            }
        }
        delete item.table.roundedSource;
        delete item.table.roundedDirections;
        item.prompt = prompt;
        item.approved = item.verified = item.answerVerified = false;
        item.verification = '';
        delete item.sourceCheck;
        delete item.answerCheck;
        delete item.answerSeal;
        invalidateDraft();
        renderDraft();
        const first = plan[0];
        parent.children[index]?.querySelector('[aria-label="Answer, row '+first.r+', column '+(first.mass+1)+'"]')?.focus();
    });
    const tooLong = Array.from(prompt).length > 2000;
    function refresh() {
        const stale = item.type !== 'table' || item.worksheetImport !== true ||
            item.prompt !== directions || item.table?.roundedDirections !== directions ||
            original !== signature(item.table?.rows) || original !== signature(item.table?.roundedSource);
        const manual = !stale && needsReview(item,plan);
        const label = stale ? 'Rounded estimates unavailable' : manual ? 'Check grading for these estimates' :
            'Review rounded mass estimates · '+(2*plan.length)+' answers';
        if (summary.textContent!==label) summary.textContent=label;
        content.hidden = stale;
        heading.textContent = manual ? 'For your reference only' : 'Student directions to add';
        status.textContent = stale ? 'The imported table or directions changed. Enter the remaining keys by hand or undo the edits.' :
            manual ? 'These estimates need teacher review under the worksheet directions. In Review answers, choose a written response or set an explicit grading rule for each cell.' :
            tooLong ? 'Adding the directions would exceed the 2,000-character limit. Edit the prompt and enter these keys by hand.' :
            'Only these blank keys will be filled. Review the question again before approving it.';
        apply.disabled = stale || manual || tooLong;
        return !apply.disabled;
    }
    const controller = new AbortController();
    mounted.set(wrap,controller);
    wrap.addEventListener('studio-table-modes',refresh,{signal:controller.signal});
    for (const event of ['input','change']) card.addEventListener(event, refresh, {signal:controller.signal});
    refresh();
}
