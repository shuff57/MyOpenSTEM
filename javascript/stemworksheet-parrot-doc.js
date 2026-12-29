// Structured Test Parrot documents. Keep the native block model so the
// verSHion reader can distinguish tables, code, equations and pictures.
const mark = {B: 'bold', STRONG: 'bold', EM: 'italic', I: 'italic', SUB: 'subscript', SUP: 'superscript',
    CODE: 'inline-code', KBD: 'inline-code', SAMP: 'inline-code', S: 'strike', U: 'underline'};
const paragraph = content => ({type: 'paragraph', content});
const text = (value, marks = []) => marks.length ? {type: 'text', text: value, marks} : {type: 'text', text: value};

export function fragmentOf(html) {
    const template = document.createElement('template');
    template.innerHTML = html || '';
    return template.content;
}

function tokens(value, marks = []) {
    if (marks.includes('inline-code')) return [text(value, marks)];
    return value.split(/(\\\(.+?\\\)|\\\[.+?\\\])/su).filter(Boolean).map(token => {
        if (token.startsWith('\\(') && token.endsWith('\\)')) return {type: 'inline-math', source: token.slice(2, -2)};
        if (token.startsWith('\\[') && token.endsWith('\\]')) return {type: 'display-math', source: token.slice(2, -2)};
        return text(token.replace(/\s+/gu, ' '), marks);
    });
}

export function answerDocument(value) {
    return {type: 'document', content: value.split(/\r?\n/).map(line => paragraph(tokens(line)))};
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

export function parrotWriter(figures, media, notes) {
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
                if (node.querySelector('table, [rowspan], [colspan]')) {
                    notes.add('Check merged or nested table cells after importing into verSHion.');
                }
                const rows = Array.from(node.rows, row => {
                    const cells = Array.from(row.cells, cell => ({
                        type: 'table-cell', header: cell.tagName === 'TH', colspan: cell.colSpan,
                        rowspan: cell.rowSpan, content: blocks(cell)
                    }));
                    return {type: 'table-row', header: cells.every(cell => cell.header), content: cells};
                });
                content.push({type: 'table', content: rows});
                return;
            }
            if (tag === 'OL' || tag === 'UL') {
                flush();
                const list = {type: tag === 'OL' ? 'ordered-list' : 'bullet-list',
                    content: Array.from(node.children, li => ({type: 'list-item', content: blocks(li)}))};
                if (tag === 'OL' && node.type) list.listType = node.type;
                if (node.start > 1) list.start = node.start;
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
