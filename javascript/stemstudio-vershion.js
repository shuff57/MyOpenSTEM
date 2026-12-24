// verSHion's Test Parrot import creates an exam and a question bank from one package.
const bankId = 'worksheet';
const blockTags = new Set(['P', 'DIV', 'SECTION', 'H1', 'H2', 'H3', 'H4', 'BLOCKQUOTE', 'TR']);
const choiceGroup = '[role="radiogroup"], [role="group"], ol.studio-paper-choices';

function textOf(node) {
    if (node.nodeType === Node.TEXT_NODE) return node.textContent.replace(/\s+/gu, ' ');
    const content = () => Array.from(node.childNodes, textOf).join('');
    if (node.tagName === 'BR') return '\n';
    if (node.tagName === 'TD' || node.tagName === 'TH') {
        return content() + (node.closest('.studio-paper-labels') ? '\n' : ' | ');
    }
    if (node.tagName === 'SUP' || node.tagName === 'SUB') {
        return (node.tagName === 'SUP' ? '^{' : '_{') + content() + '}';
    }
    if (node.tagName === 'OL' || node.tagName === 'UL') {
        const labels = node.tagName === 'OL' && (node.style.listStyleType === 'upper-alpha' || node.type === 'A');
        return '\n' + Array.from(node.children, (li, i) => {
            const label = labels ? String.fromCharCode(65 + i) + '.' : node.tagName === 'OL' ? (i + 1) + '.' : '•';
            return label + ' ' + contentOf(li);
        }).join('\n') + '\n';
    }
    return blockTags.has(node.tagName) ? '\n' + content() + '\n' : content();
}

function contentOf(node) {
    return textOf(node).split('\n').map(line => line.trim()).filter(Boolean).join('\n');
}

function documentOf(text, figure) {
    const content = text.trim().split(/\n\s*\n/).filter(Boolean).map(paragraph => {
        const inlines = paragraph.split(/(\\\(.+?\\\)|\\\[.+?\\\]|\n)/su).filter(Boolean).map(token => {
            if (token === '\n') return {type: 'hard-break'};
            if (/^(?:\\\(.+?\\\)|\\\[.+?\\\])$/su.test(token)) {
                return {type: 'inline-math', source: token.slice(2, -2)};
            }
            return {type: 'text', text: token};
        });
        return {type: 'paragraph', content: inlines};
    });
    if (figure) content.push(figure);
    return {type: 'document', content};
}

function sliceBetween(root, start, end, includeEnd = false) {
    const range = document.createRange();
    range.selectNodeContents(root);
    if (start) range.setStartAfter(start);
    if (end) {
        if (includeEnd) range.setEndAfter(end);
        else range.setEndBefore(end);
    }
    return range.cloneContents();
}

function splitParts(root, count, partLabel) {
    const names = Array.from({length: count}, (_, i) => partLabel.replace('%d', i + 1));
    const headings = Array.from(root.querySelectorAll('.question > strong, .question > b, .studio-paper-heading > strong'))
        .filter(node => node.parentElement.classList.contains('studio-paper-heading') || /^Part\s+\d+$/i.test(node.textContent.trim()));
    const labels = root.querySelector('table.studio-paper-labels');
    if (labels) {
        const cells = Array.from(labels.querySelectorAll('td'));
        if (cells.length + headings.length !== count || root.querySelectorAll('table.studio-paper-labels').length !== 1 ||
            headings.some(h => !(labels.compareDocumentPosition(h) & Node.DOCUMENT_POSITION_FOLLOWING))) return null;
        // A teacher can put e.g. parts 1 and 3 on a figure, leaving part 2
        // beneath it. Original part numbers, never DOM order, own the keys.
        const parts = Array(count).fill(null);
        for (const cell of cells) {
            const text = contentOf(sliceBetween(cell, null, null));
            const i = names.findIndex(name => text.startsWith(name + '. ') || text.startsWith(name + ' '));
            if (i < 0 || parts[i]) return null;
            const fragment = document.createDocumentFragment();
            fragment.append(text.slice(names[i].length).replace(/^\.?\s+/, ''));
            parts[i] = fragment;
        }
        for (const [i, heading] of headings.entries()) {
            const index = names.indexOf(heading.textContent.trim());
            if (index < 0 || parts[index]) return null;
            parts[index] = sliceBetween(root, heading, headings[i + 1]);
        }
        const intro = [contentOf(sliceBetween(root, null, labels)), contentOf(sliceBetween(root, labels, headings[0]))]
            .filter(Boolean).join('\n\n');
        return {intro, parts};
    }
    if (headings.length === count && headings.every((heading, i) =>
        heading.textContent.trim() === names[i] || heading.textContent.trim() === 'Part ' + (i + 1))) {
        return {
            intro: contentOf(sliceBetween(root, null, headings[0])),
            parts: headings.map((heading, i) => sliceBetween(root, heading, headings[i + 1]))
        };
    }
    // Older worksheets and sequential questions mark the end of each engine answer box.
    const ends = Array.from(root.querySelectorAll('.afterquestion'));
    if (ends.length !== count) return null;
    const firstBreak = root.querySelector('.seqsepwrap > div br + br');
    const firstChoice = root.querySelector('[role="radiogroup"]');
    const start = firstChoice && (firstBreak?.compareDocumentPosition(firstChoice) & Node.DOCUMENT_POSITION_FOLLOWING)
        ? firstBreak : null;
    return {
        intro: start ? contentOf(sliceBetween(root, null, start)) : '',
        parts: ends.map((end, i) => sliceBetween(root, ends[i - 1] ?? start, i === count - 1 ? null : end, true))
    };
}

function numberedKeys(key, partLabel) {
    const pattern = partLabel.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace('%d', '([1-9]\\d*)');
    const matches = Array.from(key.matchAll(new RegExp('^(?:' + pattern + '|Part ([1-9]\\d*))\\.[ \\t]*', 'gim')));
    if (matches[0]?.index !== 0 || !matches.every((match, i) => Number(match[1] ?? match[2]) === i + 1)) return [];
    return matches.map((match, i) => key.slice(match.index + match[0].length, matches[i + 1]?.index).trim());
}

// A native table has a single prompt and numbered cells. Splitting on the
// engine's end-of-answer spans would divide rows and orphan printed givens.
// Keep the grid in the common stem and carry the keys in ordinary Parrot parts.
function tableRecord(body, item, keys, figure) {
    const tables = body.querySelectorAll('table.studio-paper-table');
    if (tables.length !== 1) return null;
    const table = tables[0];
    const cells = Array.from(table.querySelectorAll('.studio-paper-part'));
    const count = item.parts.length || keys.length;
    const addressed = count && cells.length === count && (!item.key || keys.length === count) &&
        cells.every((marker, index) => marker.textContent.trim() === (index + 1) + '.');
    const stem = documentOf(contentOf(sliceBetween(body, null, table)));
    const content = Array.from(table.rows, row => ({
        type: 'table-row',
        header: row.parentElement.tagName === 'THEAD',
        content: Array.from(row.cells, cell => {
            const marker = cell.querySelector('.studio-paper-part');
            const text = contentOf(sliceBetween(cell, marker, null));
            const value = marker ? marker.textContent.trim() + '\n\n' + text : text;
            return {type: 'table-cell', header: cell.tagName === 'TH', content: documentOf(value).content};
        })
    }));
    stem.content.push({type: 'table', content});
    stem.content.push(...documentOf(contentOf(sliceBetween(body, table, null)), figure).content);
    if (!addressed || count === 1) {
        return {id: item.id, type: 'short-answer', stem, suggestedAnswer: documentOf(item.key || 'Teacher review')};
    }
    const parts = cells.map((_, i) => {
        const id = item.id + '-cell-' + (i + 1);
        const label = document.createTextNode('Cell ' + (i + 1));
        const fragment = document.createDocumentFragment();
        fragment.append(label);
        return answerRecord(fragment, keys[i] ?? '', id, item.parts[i]);
    });
    return {id: item.id, type: 'multipart', stem, parts};
}

function answerRecord(fragment, key, id, points, prefix = '') {
    const groups = fragment.querySelectorAll(choiceGroup);
    const group = groups.length === 1 ? groups[0] : null;
    const fromFile = group?.matches('ol.studio-paper-choices');
    const options = Array.from(group?.querySelectorAll(fromFile ? ':scope > li' : 'label') ?? [], contentOf);
    const normalize = text => text.replace(/\s+/gu, ' ').replace(/\\\(\s*/g, '\\(').replace(/\s*\\\)/g, '\\)').trim();
    const selected = key.split(/\r?\n/).map(line => {
        const match = /^([A-Z]):\s*(.*)$/.exec(line);
        const matching = options.flatMap((option, i) => normalize(option) === normalize(match?.[2] ?? line) ? [i] : []);
        const index = match ? match[1].charCodeAt(0) - 65 : matching.length === 1 ? matching[0] : -1;
        return matching.includes(index) ? index : -1;
    });
    const choice = (fromFile || group?.matches('[role="radiogroup"]') && selected.length === 1 ||
        group?.matches('[role="group"]') && !group.querySelector('.match') && selected.length > 1) &&
        options.length >= 2 && options.every(Boolean) && !selected.includes(-1) && new Set(selected).size === selected.length;
    if (choice) group.remove();
    let prompt = contentOf(fragment);
    if (points !== undefined) {
        const value = Number(points);
        const label = '(' + value + (value === 1 ? ' point)' : ' points)');
        if (!prompt.endsWith(label) && !prompt.startsWith(label + '\n')) {
            if (!choice && prompt.includes('\n')) prompt = label + '\n' + prompt;
            else prompt += (prompt ? ' ' : '') + label;
        }
    }
    const record = {id, stem: documentOf([prefix, prompt].filter(Boolean).join('\n\n'))};
    if (points !== undefined) record.points = Number(points);
    if (choice) return {...record, type: 'multiple-choice', choices: options.map((text, i) => ({
        id: id + '-choice-' + (i + 1), content: documentOf(text), correct: selected.includes(i)
    }))};
    return {...record, type: 'short-answer', suggestedAnswer: documentOf(key || 'Teacher review')};
}

async function figureAsset(url, label) {
    try {
        const response = await fetch(url, {mode: 'same-origin'});
        if (!response.ok) throw new Error();
        const objectUrl = URL.createObjectURL(await response.blob());
        let png;
        try {
            const image = new Image();
            image.src = objectUrl;
            await image.decode();
            // Print on white, including transparent PNGs and the SVG plotting grid.
            const scale = Math.min(url.pathname.endsWith('.svg') ? 2 : 1, 1800 / Math.max(image.naturalWidth, image.naturalHeight));
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
            canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
            const ctx = canvas.getContext('2d', {alpha: false});
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
            png = canvas.toDataURL('image/png').split(',')[1];
        } finally {
            URL.revokeObjectURL(objectUrl);
        }
        const bytes = Uint8Array.from(atob(png), char => char.charCodeAt(0));
        const digest = await crypto.subtle.digest('SHA-256', bytes);
        const hash = Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
        return {id: 'sha256:' + hash, filename: hash + '.png', mimeType: 'image/png', data: png};
    } catch (error) {
        throw new Error('Unable to include the figure ' + label + '.', {cause: error});
    }
}

export async function vershionPackage(sheet, partLabel = 'Part %d') {
    if (!sheet.questions.length) throw new Error('Add a question before exporting to verSHion.');
    const media = new Map();
    const assets = new Map();
    const notes = new Set();
    const questions = [];
    for (const [index, item] of sheet.questions.entries()) {
        const template = document.createElement('template');
        template.innerHTML = item.html;
        const body = template.content;
        body.querySelectorAll('.seqsep, .question-part-points').forEach(node => node.remove());
        let figure;
        for (const img of body.querySelectorAll('img')) {
            const alt = img.alt.trim();
            const src = img.getAttribute('src');
            const url = src && URL.canParse(src, location.href) ? new URL(src, location.href) : null;
            const id = /^#stem-worksheet-figure-([a-f0-9]{64})$/.exec(src)?.[1];
            const embedded = sheet.figures?.[id];
            if (id && !embedded) throw new Error('A figure is missing from question ' + (index + 1) + '. Add the question again from the shelf.');
            if (!figure && (embedded || (!id && url?.origin === location.origin)) && !img.closest(choiceGroup)) {
                let asset;
                if (embedded) {
                    const extension = embedded.mimeType === 'image/jpeg' ? 'jpg' : 'png';
                    asset = {id: 'sha256:' + id, filename: id + '.' + extension, ...embedded};
                } else {
                    if (!assets.has(url.href)) assets.set(url.href, await figureAsset(url, alt || url.pathname));
                    asset = assets.get(url.href);
                }
                media.set(asset.id, asset);
                figure = {type: 'block-image', asset: asset.id, alt};
                // Preserve graph-paper scale on reopening. High resolution
                // figures are twice the intended display size. Carry only a
                // bounded integer, never arbitrary HTML or a style string.
                const width = /^([0-9]+)px$/.exec(img.style.width);
                if (img.closest('.studio-diagram') && width && +width[1]>=96 && +width[1]<=960)
                    figure.widthPx = +width[1];
                img.remove();
            } else {
                img.replaceWith(document.createTextNode(' [Figure: ' + (alt || 'See the original worksheet') + '] '));
                notes.add('Some figures were included as descriptions.');
            }
        }
        const leadIn = index === 0 ? documentOf(sheet.directions).content : [];
        if (item.title) {
            leadIn.push({type: 'heading', level: 3, content: [{type: 'text', text: item.title}]});
        }
        const keys = numberedKeys(item.key, partLabel);
        const count = item.parts.length || keys.length;
        let question = tableRecord(body, item, keys, figure);
        const split = !question && count > 1 && (!item.key || keys.length === count) ? splitParts(body, count, partLabel) : null;
        if (question) {
            if (count > 1 && !question.parts) notes.add('Some edited tables use a combined answer key. Check their numbering before printing.');
        } else if (split) {
            const stem = documentOf(split.intro, figure);
            const parts = split.parts.map((part, i) => answerRecord(part, keys[i] ?? '', item.id + '-part-' + (i + 1), item.parts[i]));
            question = {id: item.id, type: 'multipart', stem, parts};
        } else {
            const pointSummary = item.parts.map((points, i) => partLabel.replace('%d', i + 1) + ': ' + points).join(' · ');
            question = answerRecord(body, keys.length === 1 ? keys[0] : item.key, item.id, undefined, pointSummary);
            if (figure) question.stem.content.push(figure);
            if (count > 1) notes.add('Some multipart questions were exported as a single printable question.');
        }
        question.stem.content.unshift(...leadIn);
        questions.push({...question, points: item.points});
    }
    if (sheet.questions.some(item => item.lines || item.pageBreak)) {
        notes.add('The package carries the questions. Use the MyOpenSTEM worksheet export to include work lines and page breaks.');
    }
    const generator = {name: 'MyOpenSTEM', version: '2'};
    const name = sheet.title;
    return {notes: Array.from(notes), file: {
        format: 'test-parrot/package', formatVersion: '0.1.0', generator, requiredFeatures: [],
        questionBanks: [{id: bankId, record: {
            format: 'test-parrot/question-bank', formatVersion: '0.10.0', generator, requiredFeatures: [],
            bank: {name, questions}, media: Array.from(media.values())
        }}],
        exams: [{format: 'test-parrot/exam', formatVersion: '0.5.0', name,
            header: {first: 'Name: ___________________ Date: ___________'},
            positions: questions.map(({id}) => ({question: {bank: bankId, question: id}}))}]
    }};
}
