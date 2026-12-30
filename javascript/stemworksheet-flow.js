// Split only when the entire section cannot fit on a fresh sheet of paper.
// The browser measures the real formatted prefix at each candidate boundary.
// Keep formulas, pictures, table cells, short parts and individual options intact.
const blocks = /^(?:P|DIV|PRE|BLOCKQUOTE|OL|UL|TABLE|DL|DT|DD|H[1-6]|IMG|HR)$/;
const blank = node => node.nodeType === 3 && !node.textContent.trim();
const keepNext = node => node.matches?.('h1,h2,h3,h4,h5,h6,dt,.sheet-heading,.sheet-choice-hint,.sheet-part-points') ||
    (['B', 'STRONG'].includes(node.nodeName) && /^Part \d+\b/.test(node.textContent));
const atomic = '.katex,.katex-display,.sheet-space,.sheet-part,.sheet-heading,.sheet-choice-hint,.sheet-part-points,.studio-diagram,.studio-chart';

// Prefer a break before a short table, or before a choice prompt and its
// options. Keep the ordinary row and list cuts as a fallback for tall groups.
function compactGroups(body, height) {
    const groups = [];
    function content(prev) {
        // Skip only empty editor paragraphs, never a picture or a control.
        while (prev && (blank(prev) || (prev.nodeName === 'P' && !prev.textContent.trim() &&
            !prev.querySelector(':not(br)')))) prev = prev.previousSibling;
        return prev;
    }
    const previous = node => content(node.previousSibling);
    const wrapper = 'div:not(.sheet-context, .sheet-heading, .sheet-part-points, .sheet-work)';
    for (const block of body.querySelectorAll('table, ol, ul')) {
        if (block.parentElement.closest('li, table')) continue;
        let start = block;
        if (block.tagName !== 'TABLE') {
            const hint = previous(block);
            if (!hint?.matches?.('.sheet-choice-hint') &&
                !(hint?.nodeName === 'P' && /^Circle (?:one|all that apply)\.\s+Answer\s+_{8,}$/.test(hint.textContent.trim()))) continue;
            start = hint;
        }
        const instruction = start;
        // Native prompts and tables may be wrapped in several divs.
        // Reopened choice lists instead follow a written instruction.
        while (start.parentNode !== body && !previous(start)) start = start.parentNode;
        // Follow only the final paragraph through layout wrappers. Earlier
        // paragraphs and any preceding response still have their own cuts.
        let prompt = previous(start);
        while (prompt?.matches?.(wrapper)) {
            const last = content(prompt.lastChild);
            if (!last?.matches?.('p, ' + wrapper)) break;
            prompt = last;
        }
        if (prompt?.matches?.('p, ' + wrapper) &&
            !prompt.querySelector('img,.afterquestion,ol,ul,div,p,pre,table') && !/_{3}/.test(prompt.textContent)) {
            start = prompt;
        } else {
            for (let node = prompt; node && !blocks.test(node.nodeName); node = previous(node)) {
                if (node.nodeName === 'BR' || node.matches?.('.afterquestion') || /_{3}/.test(node.textContent)) break;
                start = node;
            }
        }
        const range = body.ownerDocument.createRange();
        range.setStartBefore(start);
        range.setEndAfter(block);
        const full = range.getBoundingClientRect().height;
        if (full <= height * .65) {
            groups.push({start, block});
            continue;
        }
        // A short lead-in should not be left behind just because it
        // tips the response over the limit. A long passage can still
        // split before a table or a written answer instruction.
        range.setStartBefore(instruction);
        const response = range.getBoundingClientRect().height;
        if (full - response > height * .1) start = instruction;
        // For a tall response, keep only its opening with the lead-in.
        // All of the original row and option boundaries remain available.
        if (start !== block || response <= height * .65) {
            groups.push({start, block, openingOnly: response > height * .65});
        }
    }
    return groups;
}

// A short caption can belong to the context or to the prompt. Count
// rendered lines so that a reading passage, table or answered part never
// counts as a lone graph. Count text runs on the same line just once.
function figureIntroduction(body, original) {
    if (!original || !body.querySelector('.sheet-context img, .sheet-prompt img')) return false;
    const prompt = body.querySelector('.sheet-prompt');
    if (prompt && (prompt.textContent.trim() === original.textContent.trim() ||
        prompt.querySelector('table, ol, ul, hr, .sheet-part, .sheet-choice-hint, .afterquestion'))) return false;
    const doc = body.ownerDocument;
    const measure = doc.createRange();
    let lines = 0, bottom = -Infinity;
    for (const block of body.querySelectorAll('.sheet-context, .sheet-prompt')) {
        const walker = doc.createTreeWalker(block, NodeFilter.SHOW_TEXT);
        while (walker.nextNode()) {
            if (blank(walker.currentNode)) continue;
            measure.selectNodeContents(walker.currentNode);
            for (const rect of measure.getClientRects()) {
                if (!rect.width || !rect.height) continue;
                if (rect.top >= bottom && ++lines > 2) return false;
                bottom = Math.max(bottom, rect.bottom);
            }
        }
    }
    return true;
}

function tableCuts(table, cuts) {
    const rows = [...table.rows];
    const header = table.tHead ? [...table.tHead.rows] :
        rows[0]?.cells.length && [...rows[0].cells].every(cell => cell.tagName === 'TH') ? [rows[0]] : [];
    let boundary = header.length + 1;
    for (const [index, row] of rows.entries()) {
        if (index >= boundary && row.parentElement !== table.tFoot) cuts.push({node: row, header});
        for (const cell of row.cells) boundary = Math.max(boundary, index + cell.rowSpan);
    }
}

function listCuts(list, cuts) {
    const entries = [...list.children].filter(node => node.tagName === 'LI');
    const step = list.classList.contains('sheet-short-choices') ? 2 : 1;
    for (let i = step; i < entries.length; i += step) {
        const start = list.tagName === 'OL' ? list.start + i : null;
        cuts.push({node: entries[i], start});
    }
}

function boundaries(parent, cuts, code = false) {
    if (parent.classList?.contains('sheet-work')) {
        // A split grid is unusable for plotting. A ruled continuation
        // should have room for more than a single orphaned line.
        if (!parent.querySelector('.grid')) {
            for (let i = 2; i <= parent.children.length - 2; i++) cuts.push({node: parent.children[i]});
        }
        return;
    }
    let previous;
    for (const node of parent.childNodes) {
        if ((blank(node) && !code) || (node.nodeType !== 3 && node.nodeType !== 1)) continue;
        if (previous && !keepNext(previous) && (previous.nodeName === 'BR' ||
            blocks.test(previous.nodeName) || blocks.test(node.nodeName)) &&
            !/^\s*_{3,}\s*$/.test(node.textContent)) {
            cuts.push({node});
        }
        previous = node;
        if (node.nodeType === 3) {
            // Keep indentation after a line break. Split long prose only
            // between words, leaving enough text on each side to read.
            for (const gap of node.data.matchAll(code ? /\n/g : /\s+/gu)) {
                const offset = gap.index + gap[0].length;
                if (code ? offset < node.length : offset >= 72 && offset <= node.length - 72) cuts.push({node, offset});
            }
        } else if (node.matches(atomic)) continue;
        else if (node.tagName === 'TABLE') tableCuts(node, cuts);
        else if (node.matches('ol,ul')) listCuts(node, cuts);
        else boundaries(node, cuts, code || node.matches('pre,code,kbd,samp'));
    }
}

export const overflows = main => main.scrollHeight > main.clientHeight + 1;

export function splitPageSection(section, main) {
    const doc = main.ownerDocument;
    const number = section.querySelector(':scope > .sheet-number');
    const body = number ? section.querySelector(':scope > .sheet-body') : section;
    const where = section.dataset.location?.replace(/^question/, 'Question') || 'The directions';
    const fail = () => new Error(where + ' contains a block too tall for a page. Shorten the unbroken text, table row or list item.');
    if (main.clientHeight < 150) throw fail();
    for (const img of body.querySelectorAll('img')) {
        // Cloned data URLs may not decode until after the current layout pass.
        const rect = img.getBoundingClientRect();
        img.style.width = rect.width + 'px';
        img.style.height = rect.height + 'px';
    }
    const groups = compactGroups(body, main.clientHeight);
    const source = doc.createDocumentFragment();
    source.append(...body.childNodes);
    const cuts = [];
    boundaries(source, cuts);
    const range = doc.createRange();
    function showPrefix({node, offset}) {
        range.selectNodeContents(source);
        if (offset) range.setEnd(node, offset);
        else range.setEndBefore(node);
        body.replaceChildren(range.cloneContents());
    }
    function lastFittingCut(low = -1) {
        let high = cuts.length;
        while (high - low > 1) {
            const mid = Math.floor((high + low) / 2);
            showPrefix(cuts[mid]);
            if (overflows(main)) high = mid;
            else low = mid;
        }
        return low;
    }
    const low = lastFittingCut();
    if (low < 0) {
        // An indivisible first block may fit below the next page's header.
        if (main.childElementCount === 1) throw fail();
        body.replaceChildren(source);
        return section;
    }
    // Build ranges after moving the source into the fragment. Moving
    // their endpoints would otherwise collapse live ranges in the DOM.
    const ranges = groups.map(({start, block, openingOnly}) => {
        const span = doc.createRange();
        span.setStartBefore(start);
        if (openingOnly) span.setEnd(block, 0);
        else span.setEndAfter(block);
        return span;
    });
    // Test the actual cut, not position zero inside the following node.
    // The latter can sit inside a group when a wrapper starts with it.
    const point = doc.createRange();
    let preferred = low;
    while (preferred >= 0) {
        const {node, offset} = cuts[preferred];
        if (offset) point.setStart(node, offset);
        else point.setStartBefore(node);
        point.collapse(true);
        if (!ranges.some(span => span.compareBoundaryPoints(Range.START_TO_START, point) < 0 &&
            span.compareBoundaryPoints(Range.END_TO_END, point) > 0)) break;
        preferred--;
    }
    if (preferred < 0 && main.childElementCount > 1) {
        // Only cuts inside the first group fit under the previous item.
        body.replaceChildren(source);
        return section;
    }
    let cut = cuts[preferred < 0 ? low : preferred];
    showPrefix(cut);
    if (preferred >= 0 && preferred < low && (overflows(main) || (!body.textContent.trim() && !body.querySelector('img')))) {
        // An empty paragraph is not a useful first fragment.
        if (main.childElementCount > 1) {
            body.replaceChildren(source);
            return section;
        }
        cut = cuts[low];
        showPrefix(cut);
    }
    // A table and graph may each fit on a fresh page but not together.
    // In that case let the table split before detaching it from the graph.
    const original = source.querySelector('.sheet-prompt');
    if (figureIntroduction(body, original)) {
        if (cut !== cuts[low]) {
            cut = cuts[low];
            showPrefix(cut);
        }
        if (main.childElementCount > 1 && figureIntroduction(body, original)) {
            // With two large graphs, a fresh page may still hold just
            // the first one. Move only if we can reach the prompt.
            const before = doc.createRange();
            before.setStart(main, 0);
            before.setEndBefore(section);
            const earlier = before.extractContents();
            try {
                body.replaceChildren(source.cloneNode(true));
                let together = !overflows(main);
                if (!together) {
                    const fresh = lastFittingCut(low);
                    showPrefix(cuts[fresh]);
                    together = !figureIntroduction(body, original);
                }
                if (together) {
                    body.replaceChildren(source);
                    return section;
                }
            } finally {
                main.prepend(earlier);
            }
            showPrefix(cut);
        }
    }
    range.selectNodeContents(source);
    if (cut.offset) range.setStart(cut.node, cut.offset);
    else range.setStartBefore(cut.node);
    const tail = range.extractContents();
    if (cut.start != null) tail.querySelector('ol').start = cut.start;
    if (cut.header?.length) {
        const repeat = tail.querySelector('table').createTHead();
        for (const row of cut.header) repeat.append(row.cloneNode(true));
    }
    const next = section.cloneNode(false);
    const more = number ? body.cloneNode(false) : next;
    if (number) next.append(number.cloneNode(true), more);
    const title = doc.createElement('div');
    title.className = 'sheet-heading';
    title.textContent = !number ? 'Directions continued' :
        tail.firstElementChild?.classList.contains('sheet-work') ? 'Work space continued' : 'Continued';
    more.append(title, tail);
    return next;
}
