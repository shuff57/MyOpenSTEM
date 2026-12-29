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

// Remove redundant engine spacing only where a table, figure, answer area or
// choice group already supplies it. Preserve code, inline blanks and part breaks.
export function formatPrompt(element, item) {
    for (const empty of element.querySelectorAll('span:empty:not(.afterquestion), div:empty')) empty.remove();
    element.normalize();
    for (const br of element.querySelectorAll('br')) {
        let next = br.nextSibling;
        while (next && (next.nodeName === 'BR' || next.nodeType === 3 && !next.textContent.trim())) next = next.nextSibling;
        let prev = br.previousSibling;
        while (prev && (prev.nodeName === 'BR' || prev.nodeType === 3 && !prev.textContent.trim())) prev = prev.previousSibling;
        const block = /^(IMG|PRE|TABLE|OL|UL|DIV|P|H[1-6])$/;
        if (block.test(next?.nodeName) || block.test(prev?.nodeName) || !next || !prev) br.remove();
    }
    const question = element.querySelector('.question') || element;
    if (item.lines > 0 && !item.parts.length && !question.querySelector('table td input, .studio-answer-pin')) {
        const last = question.lastChild;
        if (last?.nodeType === 3 && /^\s*_{8,}\s*$/.test(last.textContent)) {
            last.remove();
            while (question.lastChild && (question.lastChild.nodeName === 'BR' ||
                question.lastChild.nodeType === 3 && !question.lastChild.textContent.trim())) question.lastChild.remove();
        }
    }
    // Preserve leading indentation in text that the native renderer turned into br lines.
    for (const br of element.querySelectorAll('br')) {
        const text = br.nextSibling;
        if (text?.nodeType === 3) text.data = text.data.replace(/^\r?\n([ \t]+)/, (_, indent) => indent.replaceAll('\t', '    ').replaceAll(' ', '\u00a0'));
    }
}

function question(parent, item, index, key) {
    const section = add(parent, 'section', 'sheet-question');
    const where = 'question ' + (index + 1);
    section.dataset.location = where;
    add(section, 'div', 'sheet-number', (index + 1) + '.');
    const body = add(section, 'div', 'sheet-body');
    if (item.context) add(body, 'div', 'sheet-context').innerHTML = item.context;
    if (item.heading) add(body, 'div', 'sheet-heading', item.heading);
    if (item.parts.length > 1 && item.parts.length <= 8) {
        add(body, 'div', 'sheet-part-points', item.parts.map((n, i) => 'Part ' + (i + 1) + ' · ' + n + ' pt').join('     /     '));
    }
    if (key) {
        const answer = add(body, 'div', 'sheet-answer');
        const text = item.parts.length > 1 ? item.key : item.key.replace(/^Part 1\.\s*/, '');
        add(answer, 'strong', '', 'Answer   ');
        answer.append(text || 'Teacher review');
    } else {
        const prompt = add(body, 'div', 'sheet-prompt');
        prompt.innerHTML = item.html;
        formatPrompt(prompt, item);
        const work = add(body, 'div', 'sheet-work');
        for (let i = 0; i < item.lines; i++) {
            const row = add(work, 'div', 'sheet-space ' + item.space);
            if (item.space === 'grid') for (let j = 0; j < 25; j++) add(row, 'span');
        }
    }
    add(section, 'div', 'sheet-points', item.points + (item.points === 1 ? ' pt' : ' pts'));
    math(section);
    return section;
}

function page(parent, sheet, number, key) {
    const paper = add(parent, 'div', 'sheet-page' + (key ? ' key' : ''));
    const header = add(paper, 'header');
    const row = add(header, 'div', 'sheet-row');
    add(row, number === 1 ? 'h1' : 'h2', '', sheet.title);
    const label = [key ? 'TEACHER KEY' : '', sheet.label ? 'Version ' + sheet.label : ''].filter(Boolean).join('  ·  ');
    if (label) add(row, 'span', 'sheet-label', label);
    if (number === 1 && !key) {
        const fields = add(header, 'div', 'sheet-id');
        add(fields, 'span', '', 'Name');
        add(fields, 'span', '', 'Date');
    }
    const main = add(paper, 'main');
    const footer = add(paper, 'footer');
    add(footer, 'span', '', [key ? 'Teacher key' : 'Student worksheet', sheet.label && 'Version ' + sheet.label].filter(Boolean).join('  ·  '));
    add(footer, 'span', 'sheet-folio', 'Page ' + number);
    return main;
}

const overflows = main => main.scrollHeight > main.clientHeight + 1;
function paginate(parent, sheet, sections, key) {
    const pages = [];
    const next = () => {
        const main = page(parent, sheet, pages.length + 1, key);
        pages.push(main);
        return main;
    };
    let main = next();
    for (const {section, newPage} of sections) {
        if (newPage && main.querySelector('.sheet-question')) main = next();
        main.append(section);
        if (overflows(main) && main.childElementCount > 1) {
            main = next();
            main.append(section);
        }
        if (overflows(main)) {
            // Work space is allowed to continue. Never clip a prompt or leave
            // a question number by itself at the foot of the previous page.
            const work = section.querySelector('.sheet-work');
            const extra = [];
            while (overflows(main) && work?.lastElementChild) {
                extra.unshift(work.removeChild(work.lastElementChild));
            }
            if (overflows(main)) {
                throw new Error('The ' + (section.dataset.location || 'directions') + ' will not fit on one page. Shorten or split it before printing.');
            }
            if (extra.length) {
                main = next();
                const continued = add(main, 'section', 'sheet-question');
                add(continued, 'div', 'sheet-number', section.querySelector('.sheet-number').textContent);
                const body = add(continued, 'div', 'sheet-body');
                add(body, 'div', 'sheet-heading', 'Continued');
                body.append(...extra);
            }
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
    await Promise.all([styles(doc, root + '/course/stemworksheet-print.css?v=1'), styles(doc, root + '/katex/katex.min.css')]);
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
        await Promise.all([...stage.querySelectorAll('img')].map(img => img.decode()));
        stage.getBoundingClientRect();
        await doc.fonts.ready;
        count += paginate(doc.body, sheet, sections, key);
        stage.remove();
    }
    if (popup) {
        const bar = doc.querySelector('.sheet-toolbar');
        bar.textContent = (key ? 'Teacher key only' : 'Student copies only') + ' · ' + count +
            (count === 1 ? ' page' : ' pages') + ' · Letter, 100% scale, headers and footers off';
        add(bar, 'button', '', 'Print or save as PDF').onclick = () => doc.defaultView.print();
    }
    return count;
}
