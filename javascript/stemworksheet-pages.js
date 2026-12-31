import {addChoiceHints, choiceInstruction, partCount} from './stemworksheet-parts.js?v=7';
import {overflows, splitPageSection} from './stemworksheet-flow.js?v=2';

function add(parent, tag, name, text) {
    const el = parent.ownerDocument.createElement(tag);
    if (name) el.className = name;
    if (text != null) el.textContent = text;
    parent.append(el);
    return el;
}

async function styles(doc, url) {
    const link = add(doc.head, 'link');
    const loaded = new Promise((resolve, reject) => {
        link.onload = resolve;
        link.onerror = () => reject(new Error('The print styles could not load. Reload the page and try again.'));
    });
    link.rel = 'stylesheet';
    link.href = new URL(url, location.href).href;
    return loaded;
}

function math(element) {
    const walker = element.ownerDocument.createTreeWalker(element, NodeFilter.SHOW_TEXT);
    const texts = [];
    while (walker.nextNode()) {
        const text = walker.currentNode;
        if (!text.parentElement.closest('pre, code, kbd, samp') && /\\[([]/.test(text.data)) texts.push(text);
    }
    for (const text of texts) {
        const pieces = [];
        let start = 0;
        for (const token of text.data.matchAll(/\\\(([\s\S]+?)\\\)|\\\[([\s\S]+?)\\\]/g)) {
            const span = element.ownerDocument.createElement('span');
            try {
                window.katex.render(token[1] ?? token[2], span, {
                    displayMode: token[2] !== undefined, trust: false, throwOnError: true, maxSize: 12, maxExpand: 1000
                });
            } catch {
                throw new Error('Check the equation in ' + (element.dataset.location || 'the directions') + ' before printing.');
            }
            pieces.push(text.data.slice(start, token.index), span);
            start = token.index + token[0].length;
        }
        if (pieces.length) text.replaceWith(...pieces, text.data.slice(start));
    }
}

export const points = n => n + (n === 1 ? ' pt' : ' pts');
const partPoints = (item, n) => (item.roundedParts ? '≈ ' : '') + points(n);
const partSummary = item => item.parts.map((n, i) => 'Part ' + (i + 1) + ' · ' + partPoints(item, n)).join('  /  ');
export const pointsTotal = sheet => Number(sheet.questions.reduce((total, q) => total + q.points, 0).toFixed(4));

// A tagged Chromium PDF can lose exponent and grouping relationships when
// it flattens math. Supply speech for the printed glyphs, leaving navigable
// MathML in place on screen. Never use the source annotation as a label.
async function printMathLabels(doc) {
    const formulas = new Map();
    for (const equation of doc.querySelectorAll('.katex')) {
        const semantic = equation.querySelector('.katex-mathml');
        const visible = equation.querySelector('.katex-html');
        const math = semantic?.querySelector('math')?.cloneNode(true);
        if (!math || !visible || math.querySelector('mphantom, [mathcolor], [mathbackground]')) continue;
        math.querySelectorAll('annotation, annotation-xml').forEach(node => node.remove());
        const xml = math.outerHTML;
        if (!formulas.has(xml)) formulas.set(xml, []);
        formulas.get(xml).push({semantic, visible});
    }
    if (!formulas.size) return;
    let worker;
    try {
        worker = new Worker(new URL('./stemworksheet-speech.js?v=1', import.meta.url));
        const labels = await new Promise(resolve => {
            const timer = setTimeout(() => resolve([]), 3500);
            const finish = speech => { clearTimeout(timer); resolve(speech); };
            worker.onerror = () => finish([]);
            worker.onmessage = ({data}) => {
                if (data.cmd === 'Ready') worker.postMessage([...formulas.keys()]);
                if (data.cmd === 'Worksheet') finish(data.speech);
            };
        });
        if (!labels.length) return;
        const groups = [...formulas.values()];
        const switchLabels = printing => labels.forEach((label, i) => {
            if (!label) return;
            for (const {semantic, visible} of groups[i]) {
                if (printing) {
                    semantic.setAttribute('aria-hidden', 'true');
                    visible.removeAttribute('aria-hidden');
                    visible.setAttribute('role', 'img');
                    visible.setAttribute('aria-label', label);
                } else {
                    semantic.removeAttribute('aria-hidden');
                    visible.setAttribute('aria-hidden', 'true');
                    visible.removeAttribute('role');
                    visible.removeAttribute('aria-label');
                }
            }
        });
        doc.defaultView.addEventListener('beforeprint', () => switchLabels(true));
        doc.defaultView.addEventListener('afterprint', () => switchLabels(false));
    } catch {
        // A browser blocking local workers can still print the original math.
    } finally {
        worker?.terminate();
    }
}

// Remove redundant engine spacing only where a table, figure, answer area or
// choice group already supplies it. Preserve code, inline blanks and part breaks.
export function formatPrompt(element, item, format = 'print') {
    for (const empty of element.querySelectorAll('span:empty:not(.afterquestion), div:empty')) empty.remove();
    element.normalize();
    for (const br of element.querySelectorAll('br')) {
        if (br.closest('pre, code, kbd, samp')) continue;
        let next = br.nextSibling;
        while (next && (next.nodeName === 'BR' || next.nodeType === 3 && !next.textContent.trim())) next = next.nextSibling;
        let prev = br.previousSibling;
        while (prev && (prev.nodeName === 'BR' || prev.nodeType === 3 && !prev.textContent.trim())) prev = prev.previousSibling;
        const block = /^(IMG|PRE|TABLE|OL|UL|DIV|P|H[1-6])$/;
        if (block.test(next?.nodeName) || block.test(prev?.nodeName) || !next || !prev) br.remove();
    }
    addChoiceHints(element, format);
    const headings = [...element.querySelectorAll('.question > strong, .question > b')]
        .filter(node => /^Part \d+$/.test(node.textContent.trim()));
    if (partCount(item) > 1 && headings.length === partCount(item) &&
        headings.every((node, i) => node.textContent.trim() === 'Part ' + (i + 1))) {
        headings.forEach((node, i) => {
            if (item.parts.length) add(node, 'small', 'sheet-part-points', ' (' + partPoints(item, item.parts[i]) + ')');
            // Studio inserts two breaks on either side of an answer box. A
            // short part can keep its label, prompt and blank on the same line.
            const content = [];
            let end = node.nextSibling;
            while (end && end !== headings[i + 1] && !end.classList?.contains('afterquestion')) {
                content.push(end);
                end = end.nextSibling;
            }
            // A sheet-part stays together during pagination. Leave longer
            // prose available to the normal page splitter.
            if (content.reduce((size, n) => size + n.textContent.length, 0) > 300) return;
            const paragraphs = content.filter(n => n.nodeName === 'P');
            // A reopened part can already have its blank in the prompt
            // paragraph. Unwrap only that single, self-contained response.
            const inline = content.length === 1 && paragraphs.length === 1 &&
                end?.classList?.contains('afterquestion') && /_{8,}\s*$/.test(paragraphs[0].textContent);
            const separate = paragraphs.length === 2 && /^\s*_{8,}\s*$/.test(paragraphs[1].textContent);
            if ((inline || separate) && !paragraphs.some(p => p.querySelector('img, br, code'))) {
                for (const p of paragraphs) {
                    if (p === paragraphs[1]) p.prepend(' ');
                    const children = [...p.childNodes];
                    content.splice(content.indexOf(p), 1, ...children);
                    p.replaceWith(...children);
                }
            }
            if (!end?.classList?.contains('afterquestion') ||
                content.some(n => /^(IMG|DIV|TABLE|P|PRE|UL|OL)$/.test(n.nodeName)) ||
                !/_{8,}\s*$/.test(content.map(n => n.textContent).join(''))) return;
            const part = element.ownerDocument.createElement('p');
            part.className = 'sheet-part';
            while (node.previousSibling?.nodeName === 'BR' || node.previousSibling?.nodeType === 3 &&
                !node.previousSibling.textContent.trim()) node.previousSibling.remove();
            node.before(part);
            part.append(node, '  ', ...content);
            part.querySelector('strong + br, b + br')?.remove();
            for (const br of part.querySelectorAll('br')) {
                let next = br.nextSibling;
                while (next?.nodeName === 'BR') next = next.nextSibling;
                if (next?.nodeType === 3 && /^\s*_{8,}\s*$/.test(next.data)) br.replaceWith(' ');
            }
            while (end.nextSibling?.nodeName === 'BR') end.nextSibling.remove();
            end.remove();
        });
    } else if (item.parts.length > 1) {
        const summary = element.ownerDocument.createElement('p');
        summary.className = 'sheet-part-points';
        const numbered = element.querySelectorAll('img[data-answer-spaces]');
        const spaces = numbered.length === 1 && numbered[0].dataset.answerSpaces;
        summary.textContent = Number(spaces) === item.parts.length && item.parts.every(n => n === item.parts[0])
            ? spaces + ' spaces · ' + partPoints(item, item.parts[0]) + ' each'
            : partSummary(item);
        element.prepend(summary);
    }
    // Printed pages can reposition a leading stimulus. Preserve the source
    // reading order in the editable verSHion question.
    if (format === 'written') return;
    const question = element.querySelector('.question') || element;
    if (item.lines > 0 && !partCount(item) && !question.querySelector('table td input, .studio-answer-pin')) {
        const last = question.lastChild;
        if ((last?.nodeType === 3 || last?.nodeName === 'P' && !last.children.length) &&
            /^\s*_{8,}\s*$/.test(last.textContent)) {
            last.remove();
            while (question.lastChild && (question.lastChild.nodeName === 'BR' ||
                question.lastChild.nodeType === 3 && !question.lastChild.textContent.trim())) question.lastChild.remove();
        }
    }
    // Read a standalone instruction before a leading stimulus, especially
    // a graph with long alt text. Keep references to the source order intact.
    const [stimulus, lead, next] = [...question.childNodes].filter(node =>
        node.nodeType !== 3 || node.textContent.trim());
    if (stimulus?.matches?.('img.worksheet-wave, pre, table') && lead?.nodeType === 3 &&
        /^\s*(?:use|trace|find|calculate|determine|read|consider|examine|identify)\b/i.test(lead.data) &&
        !/\b(?:above|below|before|after|previous|following|preceding|earlier|later)\b|_{3,}/i.test(lead.data) &&
        lead.data.length <= 300 && (!next || next.matches?.('.sheet-part')) &&
        question.querySelectorAll('img, table, pre').length === 1) {
        stimulus.before(lead);
    }
    // Preserve leading indentation in text that the native renderer turned into br lines.
    for (const br of element.querySelectorAll('br')) {
        const text = br.nextSibling;
        if (!br.closest('pre, code, kbd, samp') && text?.nodeType === 3) {
            text.data = text.data.replace(/^\r?\n([ \t]+)/, (_, indent) => indent.replaceAll('\t', '    ').replaceAll(' ', '\u00a0'));
        }
    }
}

export function keyDetails(item) {
    const scoring = item.parts.length > 1 ? partSummary(item) : item.wholeScoreParts ? 'One score for all parts' : '';
    // Only remove the generated single-part label and its separator.
    // Further indentation and blank lines can be part of an answer.
    const text = partCount(item) > 1 ? item.key : item.key.replace(/^Part 1\.(?:[ \t]?\n|\s|$)/, '');
    return {text: text.trim() ? text : 'Teacher review', scoring};
}

function question(parent, item, index, key) {
    const section = add(parent, 'section', 'sheet-question');
    const where = 'question ' + (index + 1);
    section.dataset.location = where;
    add(section, 'div', 'sheet-number', (index + 1) + '.');
    const body = add(section, 'div', 'sheet-body');
    if (item.context) add(body, 'div', 'sheet-context').innerHTML = item.context;
    if (item.heading) add(body, 'div', 'sheet-heading', item.heading);
    if (key) {
        const {text, scoring} = keyDetails(item);
        if (scoring) add(body, 'div', 'sheet-part-points', scoring);
        const answer = add(body, 'div', 'sheet-answer');
        add(answer, 'strong', '', 'Answer   ');
        answer.append(text);
    } else {
        const prompt = add(body, 'div', 'sheet-prompt');
        prompt.innerHTML = item.html;
        formatPrompt(prompt, item);
        if (item.lines && (partCount(item) > 1 || prompt.querySelector('img[data-answer-spaces]'))) {
            add(body, 'div', 'sheet-part-points', partCount(item) > 1 ? 'Work for all parts' : 'Work');
        }
        const work = add(body, 'div', 'sheet-work');
        for (let i = 0; i < item.lines; i++) {
            const row = add(work, 'div', 'sheet-space ' + item.space);
            if (item.space === 'grid') for (let j = 0; j < 25; j++) add(row, 'span');
        }
    }
    add(section, 'div', 'sheet-points', points(item.points));
    math(section);
    return section;
}

function page(parent, sheet, number, key) {
    const paper = add(parent, 'div', 'sheet-page' + (key ? ' key' : ''));
    const header = add(paper, 'header');
    const row = add(header, 'div', 'sheet-row');
    add(row, number === 1 ? 'h1' : 'h2', '', sheet.title);
    const label = [key ? 'TEACHER KEY' : '', sheet.label ? 'Version ' + sheet.label : '',
        number === 1 ? points(pointsTotal(sheet)) + ' total' : ''].filter(Boolean).join('  ·  ');
    if (label) add(row, 'span', 'sheet-label', label);
    if (number === 1 && !key) {
        const fields = add(header, 'div', 'sheet-id');
        add(fields, 'span', '', 'Name');
        add(fields, 'span', '', 'Date');
    } else if (!key) {
        add(row, 'span', 'sheet-label', 'Name ________________________');
    }
    const main = add(paper, 'main');
    const footer = add(paper, 'footer');
    add(footer, 'span', '', [key ? 'Teacher key' : 'Student worksheet', sheet.label && 'Version ' + sheet.label].filter(Boolean).join('  ·  '));
    add(footer, 'span', 'sheet-folio', 'Page ' + number);
    return main;
}

// Keep all the normal type and writing space. If less outer padding is
// insufficient, a reopened written choice may also fit in the same two
// columns used by Studio. Leave prose lists and rich choices alone.
function fitIntroduction(main, section) {
    main.classList.add('sheet-intro-fit');
    if (!overflows(main)) return true;
    const lists = [...section.querySelectorAll('.sheet-prompt > p + ol[type="A"]:not(.sheet-short-choices)')]
        .filter(list => {
            // A written export has an adjacent instruction and answer line.
            if (list.previousSibling !== list.previousElementSibling) return false;
            const hint = list.previousElementSibling.textContent.trim().match(/^(.+?)\s+Answer\s+_{8,}$/)?.[1];
            return (hint === choiceInstruction(false) || hint === choiceInstruction(true)) &&
                list.type === 'A' && list.start === 1 && !list.reversed &&
                list.children.length >= 4 && list.children.length <= 6 &&
                [...list.children].every(li => li.tagName === 'LI' && !li.hasAttribute('value') &&
                    !li.children.length && li.textContent.trim() && li.textContent.trim().length <= 24);
        });
    for (const list of lists) list.classList.add('sheet-short-choices');
    if (lists.length && !overflows(main) && main.scrollWidth <= main.clientWidth + 1) return true;
    // With a single context picture, reclaim only the surrounding margins
    // and page furniture. Keep the graph, type and answer lines at full size.
    const context = section.querySelector('.sheet-context');
    if (context && !context.textContent.trim() && context.querySelector(
        ':scope > img:only-child, :scope > p:only-child > img:only-child')) {
        main.classList.add('sheet-intro-figure');
        if (!overflows(main) && main.scrollWidth <= main.clientWidth + 1) return true;
        main.classList.remove('sheet-intro-figure');
    }
    // Keep response lines, handwritten entries and empty table cells at
    // their regular spacing. Reopened tables also contain paragraphs.
    const blocks = [...section.querySelectorAll('.sheet-prompt :is(tr, li, p)')];
    if (blocks.length >= 8 && blocks.some(el => el.matches('tr, li'))) {
        // Only tighten simple data. A label can precede a writing blank
        // and a spanning cell can inherit height from other rows.
        const filled = node => node.textContent.trim() &&
            !/_{2,}|\u00a0\s*\u00a0|[\u2000-\u200b\u3000]|\\[(\[]/.test(node.textContent);
        const data = blocks.filter(el => {
            if (el.closest('.sheet-part, td, th, table:has([rowspan])') ||
                (el.tagName === 'P' && el.closest('li')) ||
                el.querySelector('.sheet-part, .afterquestion, .katex, ' +
                    ':not(td, th, p, b, strong, i, em, small, label, span, sub, sup, mark)')) return false;
            return [...(el.cells || [el]), ...el.querySelectorAll('p')].every(filled);
        });
        for (const el of data) el.classList.add('sheet-data-row');
        main.classList.add('sheet-intro-dense');
        if (!overflows(main) && main.scrollWidth <= main.clientWidth + 1) return true;
        main.classList.remove('sheet-intro-dense');
        for (const el of data) el.classList.remove('sheet-data-row');
    }
    for (const list of lists) list.classList.remove('sheet-short-choices');
    main.classList.remove('sheet-intro-fit');
    return false;
}

function paginate(parent, sheet, sections, key) {
    const pages = [];
    const next = () => {
        const main = page(parent, sheet, pages.length + 1, key);
        pages.push(main);
        return main;
    };
    let main = next();
    for (const {section: original, newPage} of sections) {
        let section = original;
        if (newPage && main.querySelector('.sheet-question')) main = next();
        main.append(section);
        if (overflows(main) && main.childElementCount > 1) {
            // Avoid leaving just the directions on page one for a near miss.
            if (pages.length === 1 && main.childElementCount === 2 &&
                main.firstElementChild.classList.contains('sheet-directions') &&
                section.classList.contains('sheet-question') && fitIntroduction(main, section)) continue;
            const rect = section.getBoundingClientRect();
            const room = main.getBoundingClientRect().bottom - rect.top;
            // Avoid a page containing only a short introduction when the
            // first question already needs more than a full page.
            if (room < main.clientHeight / 2 || rect.height <= main.clientHeight + 80) {
                main = next();
                main.append(section);
            }
        }
        while (overflows(main)) {
            section = splitPageSection(section, main);
            main = next();
            main.append(section);
        }
    }
    for (const main of pages) {
        const paper = main.parentElement;
        if (main.clientHeight < 150 || overflows(main) || paper.scrollWidth > paper.clientWidth + 1 ||
            main.scrollWidth > main.clientWidth + 1) throw new Error('Some content is too wide or tall to print. Check the title, equations and tables.');
        paper.querySelector('.sheet-folio').append(' of ' + pages.length);
    }
    return pages.length;
}

// Preview and printing run this single layout pass after images and equation
// fonts load. No editor markup, scripts, serialized project or hidden key.
export async function renderPages(doc, sheets, root, {key = false, popup = false} = {}) {
    doc.head.replaceChildren();
    doc.body.replaceChildren();
    doc.documentElement.lang = document.documentElement.lang || 'en';
    doc.title = sheets[0].title + (key ? ' - TEACHER KEY' : ' - Student worksheet') +
        (sheets.length === 1 && sheets[0].label ? ' - ' + sheets[0].label : '');
    if (popup) add(doc.body, 'div', 'sheet-toolbar', 'Preparing pages…');
    await Promise.all([styles(doc, root + '/course/stemworksheet-print.css?v=6'), styles(doc, root + '/katex/katex.min.css')]);
    let count = 0;
    for (const sheet of sheets) {
        const stage = add(doc.body, 'div', 'sheet-page');
        stage.style.position = 'absolute';
        stage.style.visibility = 'hidden';
        const source = add(stage, 'div');
        const sections = [];
        if (sheet.directionsHtml && !key) {
            const directions = add(source, 'div', 'sheet-directions');
            directions.innerHTML = sheet.directionsHtml;
            math(directions);
            sections.push({section: directions});
        }
        sheet.questions.forEach((item, index) => {
            sections.push({section: question(source, item, index, key), newPage: item.pageBreak && !key});
        });
        if (sheet.endingHtml && !key) {
            const ending = add(source, 'div', 'sheet-directions');
            ending.innerHTML = sheet.endingHtml;
            math(ending);
            sections.push({section: ending});
        }
        await Promise.all([...stage.querySelectorAll('img')].map(img => img.decode()));
        stage.getBoundingClientRect();
        await doc.fonts.ready;
        count += paginate(doc.body, sheet, sections, key);
        stage.remove();
    }
    // Pagination may clone a table header or picture into a continuation.
    await Promise.all([...doc.images].map(img => img.decode()));
    if (popup) {
        if (!key) await printMathLabels(doc);
        const bar = doc.querySelector('.sheet-toolbar');
        bar.textContent = (key ? 'Teacher key only' : 'Student copies only') + ' · ' + count +
            (count === 1 ? ' page' : ' pages') + ' · Letter, 100% scale, headers and footers off';
        add(bar, 'button', '', 'Print or save as PDF').onclick = () => doc.defaultView.print();
    }
    return count;
}
