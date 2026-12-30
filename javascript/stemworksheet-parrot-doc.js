// Structured Test Parrot documents. Keep the native block model so the
// verSHion reader can distinguish tables, code, equations and pictures.
const mark = {B: 'bold', STRONG: 'bold', EM: 'italic', I: 'italic', SUB: 'subscript', SUP: 'superscript',
    CODE: 'inline-code', KBD: 'inline-code', SAMP: 'inline-code', S: 'strike', U: 'underline'};
const paragraph = content => ({type: 'paragraph', content});
export function text(value, marks = []) {
    const node = {type: 'text', text: value};
    if (marks.length) node.marks = marks;
    // The desktop reader treats paired dollars and stars as markup.
    if (!marks.includes('inline-code') && /[$*]/.test(value)) {
        node.text = value.replace(/[$*]/g, '\\$&');
        node.worksheetEscaped = true;
    }
    return node;
}

export function fragmentOf(html) {
    const template = document.createElement('template');
    template.innerHTML = html || '';
    return template.content;
}

function barInArgument(source) {
    if (!source.includes('|')) return false;
    for (const match of source.matchAll(/\\verb\*?([^a-zA-Z\s])(.*?)\1/g)) {
        if (match[1] === '|' || match[2].includes('|')) return true;
    }
    const literal = /\\(?:text[a-z]*|[mh]box|operatorname\*?|begin\s*\{(?:d?array|tabular)\})\s*\{/g;
    for (const token of source.matchAll(literal)) {
        let depth = 1;
        for (let i = token.index + token[0].length; i < source.length && depth; i++) {
            if (source[i] === '|') return true;
            if (source[i] === '\\' && /[{}\\]/.test(source[i + 1] || '')) i++;
            else if (source[i] === '{') depth++;
            else if (source[i] === '}') depth--;
        }
    }
    return false;
}

function equation(source, where) {
    if (source.includes('\n') && /(?:^|[^\\])(?:\\\\)*%/.test(source)) {
        throw new Error(where + ' has a multiline equation with a TeX comment. Remove the comment for verSHion.');
    }
    if (barInArgument(source)) {
        throw new Error(where + ' has a vertical bar inside a TeX command. Write it with a bar command or keep the editable worksheet.');
    }
    // The desktop reader splits adjacent pipe rows into a table before it
    // recognizes math. Its typesetter understands the TeX bar commands.
    // Consume both slashes of a row break before looking for an escaped bar.
    return source.replace(/\s*\r?\n\s*/gu, ' ').replace(/\\\\|\\\||\|\||\|/g, (bar, offset, value) => {
        if (bar === '\\\\') return bar;
        return (bar === '|' ? '\\vert' : '\\Vert') + (/[A-Za-z]/.test(value[offset + bar.length] || '') ? '{}' : '');
    });
}

function tokens(value, marks = [], keepWhitespace = false, where = 'An answer') {
    if (marks.includes('inline-code')) return [text(value, marks)];
    return value.split(/(\\\(.+?\\\)|\\\[.+?\\\])/su).filter(Boolean).map(token => {
        if (token.startsWith('\\(') && token.endsWith('\\)')) return {type: 'inline-math', source: equation(token.slice(2, -2), where)};
        if (token.startsWith('\\[') && token.endsWith('\\]')) return {type: 'display-math', source: equation(token.slice(2, -2), where)};
        return text(keepWhitespace ? token : token.replace(/\s+/gu, ' '), marks);
    });
}

export function answerDocument(value, where = 'An answer') {
    const content = value ? [paragraph([])] : [];
    for (const token of tokens(value, [], true, where)) {
        if (token.type !== 'text') content.at(-1).content.push(token);
        else token.text.split(/\r?\n/).forEach((line, i) => {
            if (i) content.push(paragraph([]));
            if (line) content.at(-1).content.push({...token, text: line});
        });
    }
    return {type: 'document', content};
}

// verSHion flattens tables to pipe-delimited rows, replacing pipes in cell
// content with slashes. Its equation parser accepts the TeX bar commands.
function protectTable(node, where) {
    if (node.text?.includes('|')) {
        throw new Error(where + ' has a vertical bar in a table that verSHion would change. Use the editable worksheet or move it outside the table.');
    }
    for (const child of node.content || []) protectTable(child, where);
}

// The desktop reader removes divider and panel-control lines when it joins
// blocks inside a single table cell or list item (formats.rs, one_line).
const controlLine = line => ['---', ':::', '::: side', '::: next', '::: center'].includes(line.trim());

// Keep literal source code intact. Adjacent lines of code or options with
// bars can be interpreted as a table, including inside a multipart question.
export function checkPipeRows(documents, where) {
    function lines(node) {
        // A table's own rows belong together. Represent them as one line
        // so we can detect an unrelated row abutting either edge.
        if (node.type === 'table') {
            if (node.content.some(row => row.content.length > 1 || row.content.some(cell => cell.colspan > 1))) return '|';
            // A one-column table of empty or divider-only blocks disappears.
            // Do not let it hide adjacent bar rows on either side of the table.
            const visible = block => lines(block).split('\n').some(line => line.trim() && !controlLine(line));
            return node.content.some(row => row.content.some(cell => cell.content.some(visible))) ? 'cell' : '';
        }
        if (node.type === 'hard-break') return '\n';
        if (node.type === 'rule') return '---';
        if (node.type === 'text') return node.text;
        if (node.type.endsWith('-math') || node.type.endsWith('-image')) return 'item';
        if (node.type === 'document' || node.type === 'panel') {
            // flatten_block trims each block and skips empty ones before
            // flatten_doc joins the retained chunks with a blank line.
            return node.content.map(child => lines(child).trimEnd()).filter(Boolean).join('\n\n');
        }
        if (node.type === 'blockquote') {
            return node.content.map(lines).join('\n').split('\n').filter(line => line.trim()).join('\n');
        }
        if (node.type === 'list-item') {
            const list = child => ['bullet-list', 'ordered-list'].includes(child.type);
            const first = node.content.filter(child => !list(child)).map(lines).join(' ').replaceAll('\n', ' ');
            return [first.trim() || '•', ...node.content.filter(list).map(lines).filter(Boolean)].join('\n');
        }
        const join = ['bullet-list', 'ordered-list'].includes(node.type) ? '\n' : '';
        return (node.content || []).map(lines).join(join);
    }
    const rows = documents.map(lines).join('\n').split('\n');
    if (rows.some((s, i) => i > 0 && s.includes('|') && rows[i - 1].includes('|'))) {
        throw new Error(where + ' has adjacent lines with vertical bars. verSHion may turn them into a table. Keep the editable worksheet or separate those lines.');
    }
}

function listLabel(index, kind) {
    let s = '';
    if (kind.toLowerCase() === 'a') {
        for (let i = index; i > 0; i = Math.floor((i - 1) / 26)) s = String.fromCharCode(65 + (i - 1) % 26) + s;
    } else {
        for (const [n, token] of [[1000,'M'],[900,'CM'],[500,'D'],[400,'CD'],[100,'C'],[90,'XC'],[50,'L'],
            [40,'XL'],[10,'X'],[9,'IX'],[5,'V'],[4,'IV'],[1,'I']]) {
            while (index >= n) { s += token; index -= n; }
        }
    }
    return (kind === kind.toLowerCase() ? s.toLowerCase() : s) + '. ';
}

function imageNode(node, media, figures) {
    const hash = /^#stem-worksheet-figure-([a-f0-9]{64})$/.exec(node.getAttribute('src'))?.[1];
    const image = figures?.[hash];
    if (!image) throw new Error('Cannot include a missing picture in a verSHion package.');
    const id = 'sha256:' + hash;
    const extension = image.mimeType === 'image/jpeg' ? 'jpg' : 'png';
    media.set(id, {id, filename: hash + '.' + extension, mimeType: image.mimeType, data: image.data});
    const asset = {type: 'block-image', asset: id, alt: node.alt};
    if (/^worksheet-(?:grid|plane|wave|heating|punnett)$/.test(node.className)) asset.worksheetKind = node.className;
    // Only the sanitized student description or a built-in label reaches
    // this point. Store it on the occurrence, separately from generic alt.
    if (node.alt && (node.alt !== 'Figure' || node.dataset.studentDescription)) asset.worksheetStudentAlt = node.alt;
    if (node.classList.contains('worksheet-pinned')) asset.worksheetAnswerSpaces = Number(node.dataset.answerSpaces);
    return asset;
}

export function parrotWriter(figures, media, notes, where, writtenChoices = false) {
    const flattened = entry => {
        const parts = entry.content.filter(n => entry.type === 'table-cell' || !['ordered-list', 'bullet-list'].includes(n.type));
        let joined = parts.length > 1;
        function inspect(node) {
            if (node.type === 'rule' || node.text?.split('\n').some(controlLine)) {
                notes.add(where + ' includes a divider or panel marker in a cell or list. verSHion can omit that line.');
            }
            if (node.type === 'code-block' && node.content.some(c => c.type === 'hard-break') ||
                node.marks?.includes('inline-code') && node.text.includes('\n')) {
                throw new Error(where + ' has multiline code inside a table or list. Move it outside for verSHion.');
            }
            if (node.type === 'hard-break' || ['ordered-list', 'bullet-list', 'panel', 'blockquote', 'table'].includes(node.type) &&
                node.content.length > 1) joined = true;
            node.content?.forEach(inspect);
        }
        parts.forEach(inspect);
        if (joined) notes.add(where + ' uses line breaks in cells or lists. verSHion joins those lines.');
    };
    function blocks(element) {
        const content = [];
        let line = [];
        const flush = (type = 'paragraph', extra = {}) => {
            const empty = n => n.type === 'hard-break' || n.type === 'text' && !n.text.trim();
            while (line.length && empty(line.at(-1))) line.pop();
            const start = line.findIndex(n => !empty(n));
            if (start !== -1) {
                if (line[start].type === 'text') line[start].text = line[start].text.trimStart();
                if (line.at(-1).type === 'text') line.at(-1).text = line.at(-1).text.trimEnd();
                content.push({type, content: line.slice(start), ...extra});
            }
            line = [];
        };
        function visit(node, marks = []) {
            if (node.nodeType === Node.TEXT_NODE) {
                line.push(...tokens(node.data, marks, false, where));
                return;
            }
            const tag = node.tagName;
            if (tag === 'U') notes.add(where + ' has underlined text. Check its emphasis in verSHion.');
            if (tag === 'BR') {
                if (line.at(-1)?.type === 'hard-break') flush();
                else if (line.length) line.push({type: 'hard-break'});
                return;
            }
            if (tag === 'IMG') {
                flush();
                content.push(imageNode(node, media, figures));
                return;
            }
            if (tag === 'HR') {
                flush();
                content.push({type: 'rule'});
                return;
            }
            if (tag === 'PRE') {
                flush();
                if (node.querySelector('img, table')) throw new Error('Move pictures or tables outside the code block for verSHion.');
                const code = node.cloneNode(true);
                for (const br of code.querySelectorAll('br')) br.replaceWith('\n');
                const lines = code.textContent.split('\n').flatMap((s, i) =>
                    [...(i ? [{type: 'hard-break'}] : []), text(s, ['inline-code'])]);
                content.push({type: 'code-block', content: lines});
                return;
            }
            if (tag === 'TABLE') {
                flush();
                if (node.caption) content.push(...blocks(node.caption));
                if (node.querySelector('table') || [...node.querySelectorAll('td,th')].some(cell => cell.rowSpan !== 1 || cell.colSpan !== 1)) {
                    throw new Error(where + ' has merged or nested table cells. Use a simple table for verSHion or keep the editable worksheet.');
                }
                const rows = Array.from(node.rows, row => {
                    const cells = Array.from(row.cells, cell => ({
                        type: 'table-cell', header: cell.tagName === 'TH', colspan: cell.colSpan,
                        rowspan: cell.rowSpan, content: blocks(cell)
                    }));
                    return {type: 'table-row', header: cells.every(cell => cell.header), content: cells};
                });
                const table = {type: 'table', content: rows};
                rows.forEach(row => row.content.forEach(flattened));
                protectTable(table, where);
                content.push(table);
                return;
            }
            if (tag === 'OL' || tag === 'UL') {
                flush();
                const list = {type: tag === 'OL' ? 'ordered-list' : 'bullet-list',
                    content: Array.from(node.children, li => ({type: 'list-item', content: blocks(li)}))};
                if (tag === 'OL' && node.type) list.listType = node.type;
                if (node.start > 1) list.start = node.start;
                const nested = node.parentElement?.closest('li');
                if (!nested && /^[aAiI]$/.test(list.listType || '')) {
                    if (list.content.every(li => li.content.length === 1 && li.content[0].type === 'paragraph')) {
                        // The desktop parser numbers every ordered list. Put
                        // custom labels in visible text and restore on reopen.
                        const items = list.content.map((li, i) => {
                            const label = listLabel((list.start || 1) + i, list.listType);
                            return paragraph([{...text(label), worksheetLabel: true}, ...li.content[0].content]);
                        });
                        content.push({type: 'panel', worksheetList: list.listType, start: list.start || 1, content: items});
                        return;
                    }
                    if (node.parentElement?.matches('[role="group"], [role="radiogroup"]') &&
                        (writtenChoices || !node.querySelector('img'))) {
                        // The desktop reader numbers complex lists. Keep each
                        // letter with the blocks referenced by the written key.
                        // Leave unpaired pictures nested for the transfer check.
                        list.content.forEach((li, i) => {
                            if (li.content[0]?.type !== 'paragraph') li.content.unshift(paragraph([]));
                            li.content[0].content.unshift(text(listLabel((list.start || 1) + i, list.listType)));
                            content.push(...li.content);
                        });
                        return;
                    }
                    notes.add(where + ' has a complex lettered list. Check its numbering in verSHion.');
                }
                if (nested && tag === 'OL') {
                    let depth = 0;
                    for (let li = nested; li?.parentElement?.tagName === 'OL'; li = li.parentElement.closest('li')) depth++;
                    if (list.start > 1 || (list.listType || '1') !== ['1', 'a', 'i'][depth % 3]) {
                        notes.add(where + ' has a nested list. Check its numbering in verSHion.');
                    }
                }
                list.content.forEach(flattened);
                content.push(list);
                return;
            }
            if (tag === 'BLOCKQUOTE') {
                flush();
                content.push({type: 'blockquote', content: blocks(node)});
                return;
            }
            const block = /^(?:P|DIV|H[1-6]|DL|DT|DD)$/.test(tag);
            if (block) flush();
            const childMarks = Object.hasOwn(mark, tag) ? [...new Set([...marks, mark[tag]])] : marks;
            for (const child of node.childNodes) visit(child, childMarks);
            if (block && tag.startsWith('H')) flush('heading', {level: Number(tag[1])});
            else if (block) flush();
        }
        for (const child of element.childNodes) visit(child);
        flush();
        return content;
    }
    return element => ({type: 'document', content: blocks(element)});
}
