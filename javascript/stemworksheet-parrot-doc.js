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

function tokens(value, marks = [], keepWhitespace = false) {
    if (marks.includes('inline-code')) return [text(value, marks)];
    return value.split(/(\\\(.+?\\\)|\\\[.+?\\\])/su).filter(Boolean).map(token => {
        if (token.startsWith('\\(') && token.endsWith('\\)')) return {type: 'inline-math', source: token.slice(2, -2)};
        if (token.startsWith('\\[') && token.endsWith('\\]')) return {type: 'display-math', source: token.slice(2, -2)};
        return text(keepWhitespace ? token : token.replace(/\s+/gu, ' '), marks);
    });
}

export function answerDocument(value) {
    return {type: 'document', content: value ? value.split(/\r?\n/).map(line => paragraph(tokens(line, [], true))) : []};
}

// verSHion flattens tables to pipe-delimited rows, replacing pipes in cell
// content with slashes. Its equation parser accepts the TeX bar commands.
function protectTable(node, where) {
    if (node.text?.includes('|') || node.source?.includes('|') && /\\(?:begin|verb|text|operatorname)\b/.test(node.source)) {
        throw new Error(where + ' has a vertical bar in a table that verSHion would change. Use the editable worksheet or move it outside the table.');
    }
    if (node.source?.includes('|')) {
        node.source = node.source.replace(/\\\||\|\||\|/g, (bar, offset, source) =>
            (bar === '|' ? '\\vert' : '\\Vert') + (/[A-Za-z]/.test(source[offset + bar.length] || '') ? '{}' : ''));
    }
    for (const child of node.content || []) protectTable(child, where);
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
    return asset;
}

export function parrotWriter(figures, media, notes, where) {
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
                line.push(...tokens(node.data, marks));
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
                if (node.closest('td, th, li') && code.textContent.includes('\n')) {
                    throw new Error(where + ' has multiline code inside a table or list. Move it outside for verSHion.');
                }
                const lines = code.textContent.split('\n').flatMap((s, i) =>
                    [...(i ? [{type: 'hard-break'}] : []), text(s, ['inline-code'])]);
                content.push({type: 'code-block', content: lines});
                return;
            }
            if (tag === 'TABLE') {
                flush();
                if (node.caption) content.push(...blocks(node.caption));
                if (node.querySelector('table, [rowspan], [colspan]')) {
                    notes.add(where + ' has merged or nested table cells. Check the result in verSHion.');
                }
                const rows = Array.from(node.rows, row => {
                    const cells = Array.from(row.cells, cell => ({
                        type: 'table-cell', header: cell.tagName === 'TH', colspan: cell.colSpan,
                        rowspan: cell.rowSpan, content: blocks(cell)
                    }));
                    return {type: 'table-row', header: cells.every(cell => cell.header), content: cells};
                });
                const table = {type: 'table', content: rows};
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
                if (/^[aAiI]$/.test(list.listType || '')) {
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
                    notes.add(where + ' has a complex lettered list. Check its numbering in verSHion.');
                }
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
    return element => {
        if (element.querySelector('td br, th br, li br, td p + p, th p + p, li p + p')) {
            notes.add(where + ' uses line breaks in cells or lists. verSHion joins those lines.');
        }
        return {type: 'document', content: blocks(element)};
    };
}
