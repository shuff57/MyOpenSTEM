import {partCount} from './stemworksheet-parts.js?v=7';
import {formatPrompt, keyDetails, points, pointsTotal} from './stemworksheet-pages.js?v=12';

function add(parent, tag, text) {
    const el = parent.ownerDocument.createElement(tag);
    if (text !== undefined) el.textContent = text;
    parent.append(el);
    return el;
}

const xml = value => value.replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f\ufffe\uffff]/g, '')
    .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
const raw = value => ({t: 'RawBlock', c: ['openxml', value]});

// Writer can put a heading on a page by itself if the following unsplittable
// row exceeds a sheet. Measure in a fixed-width document, independent of the
// editor viewport. Leave room for Word's paragraph spacing and font changes.
function flowingRows(blocks, questions) {
    const holder = document.createElement('div');
    holder.style.cssText = 'position:fixed;visibility:hidden;left:-10000px;top:0;width:6.2in';
    holder.setAttribute('aria-hidden', 'true');
    const shadow = holder.attachShadow({mode: 'closed'});
    const style = document.createElement('style');
    style.textContent = 'section{display:flow-root;font:12pt/1.35 serif;overflow-wrap:anywhere}' +
        'p,pre,li{margin:5pt 0}pre{font:11pt/1.25 monospace;white-space:pre-wrap}td,th{padding:4pt}';
    shadow.append(style);
    const copies = blocks.map(block => {
        const copy = block.cloneNode(true);
        for (const img of copy.querySelectorAll('img')) {
            const box = document.createElement('div');
            box.style.height = img.height + 'px';
            img.replaceWith(box);
        }
        shadow.append(copy);
        return copy;
    });
    document.body.append(holder);
    try {
        return copies.map((copy, i) => {
            const lineTwips = questions[i].space === 'grid' ? 360 : 460;
            return copy.offsetHeight / 96 + questions[i].lines * lineTwips / 1440 > 7.5;
        });
    } finally {
        holder.remove();
    }
}

function workLines(item) {
    const rule = '<w:bottom w:val="single" w:sz="4" w:space="1" w:color="8997A1"/>';
    // Adjacent paragraphs with identical borders share a single outer rule in
    // Word and Writer. Set the between rule as well so every line is visible.
    const border = item.space === 'lines' ? '<w:pBdr>' + rule + rule.replace('bottom', 'between') + '</w:pBdr>' : '';
    const line = '<w:p><w:pPr>' + border + '<w:spacing w:before="0" w:after="40" w:line="420" w:lineRule="exact"/></w:pPr><w:r><w:t> </w:t></w:r></w:p>';
    if (!item.lines) return [];
    if (item.space !== 'grid') return [raw(line.repeat(item.lines))];
    const edges = ['top', 'bottom', 'left', 'right', 'insideH', 'insideV'].map(side =>
        '<w:' + side + ' w:val="single" w:sz="4" w:color="98A5AF"/>').join('');
    const row = '<w:tr><w:trPr><w:trHeight w:val="360" w:hRule="exact"/></w:trPr>' +
        '<w:tc><w:tcPr><w:tcW w:w="360" w:type="dxa"/></w:tcPr><w:p/></w:tc>'.repeat(23) + '</w:tr>';
    return [raw('<w:tbl><w:tblPr><w:tblW w:w="8280" w:type="dxa"/><w:tblBorders>' + edges +
        '</w:tblBorders></w:tblPr><w:tblGrid>' + '<w:gridCol w:w="360"/>'.repeat(23) + '</w:tblGrid>' +
        row.repeat(item.lines) + '</w:tbl>')];
}

function numberedEntries(block, prompt) {
    const pictures = prompt.querySelectorAll('img');
    for (const [index, image] of pictures.entries()) {
        if (!image.dataset.answerSpaces) continue;
        const option = image.closest('[role="group"] > ol[type="A" i] > li, [role="radiogroup"] > ol[type="A" i] > li');
        const label = option ? ', choice ' + String.fromCharCode(65 + [...option.parentElement.children].indexOf(option))
            : pictures.length > 1 ? ', picture ' + (index + 1) : '';
        const positions = Array.from({length: Number(image.dataset.answerSpaces)}, (_, i) => (i + 1) + '. __________');
        add(block, 'p', 'For keyboard entry' + label + '    ' + positions.join('     '));
    }
}

function directions(parent, html) {
    const section = add(parent, 'div');
    section.innerHTML = html;
    numberedEntries(section, section);
    return section;
}

async function wordWriter(root) {
    const base = root + '/javascript/weavon/';
    const {createWeavon} = await import(base + 'weavon.js');
    return createWeavon(fetch(base + 'weavon_wasm.wasm'));
}

const mathSymbol = /\\(?:alpha|beta|gamma|delta|epsilon|zeta|eta|theta|iota|kappa|lambda|mu|nu|xi|omicron|pi|rho|sigma|tau|upsilon|phi|chi|psi|omega|varepsilon|vartheta|varpi|varrho|varsigma|varphi|infty|circ|prime)(?![a-z])/gi;

// A label like “f(x) = ____” puts the blank in the surrounding prose.
// Writer inserts a missing operand in an equation ending in "=". Keep the
// expression editable and put just that sign in the adjoining Word run.
// Work on inline math nodes only, including ones inside tables and lists.
function studentWordMath(_, node) {
    if (node?.t !== 'Math' || node.c[0].t !== 'InlineMath') return node;
    const tex = node.c[1].trimEnd();
    if (!tex.endsWith('=')) return node;
    const left = tex.slice(0, -1).trimEnd();
    // A sign can itself be the argument of a command. Leave that syntax
    // intact. Ignore spacing commands only when checking the last operand.
    if (/\{[<>]\}$/.test(left)) return node;
    // A final "=" can supply the second argument in \overset{?}=.
    // Only detach it after a complete annotation. Count balanced groups
    // so a nested accent inside the first argument cannot fool the check.
    const incomplete = /\\(?:overset|underset|stackrel|[dt]?frac|binom)(?![a-zA-Z]|@@)/;
    if (incomplete.test(left)) {
        let groups = left.replace(/@/g, '?').replace(/\\[{}]|\s+/g, '');
        for (let i = 0; i < 8 && groups.includes('{'); i++) groups = groups.replace(/\{[^{}]*\}/g, '@');
        if (incomplete.test(groups)) return node;
    }
    const operand = left.replace(mathSymbol, ' x').replace(/\\[,;:! ]/g, '').trimEnd();
    if (!/(?:[\p{L}\p{N})}\]'|!′″]|\\%|\\right\.)$/u.test(operand) || /\\[a-zA-Z]+$/.test(operand)) return node;
    node.c[1] = left;
    return {t: 'Span', c: [['', [], []], [node, {t: 'Str', c: '\u00a0='}]]};
}

// Convert only the student projection. Weavon preserves native Word math,
// table cells and list structure. Inject actual Word page and response rules.
export async function studentWord(sheet, root) {
    const weavon = await wordWriter(root);
    const doc = document.implementation.createHTMLDocument();
    const body = doc.body;
    add(body, 'h1', sheet.title + (sheet.label ? ' · Version ' + sheet.label : ''));
    add(body, 'p', 'Name __________________________   Date ______________   Total ' + pointsTotal(sheet) + ' pts');
    if (sheet.directionsHtml) directions(body, sheet.directionsHtml);
    const blocks = [];
    for (const item of sheet.questions) {
        const block = add(body, 'section');
        if (item.context) directions(block, item.context);
        const prompt = add(block, 'div');
        prompt.innerHTML = item.html;
        formatPrompt(prompt, item, 'word');
        if (prompt.querySelector('img.worksheet-plane')) {
            // Only the public prompt can suggest the number of entries. A
            // graph's grading data or required object count is private.
            const pairs = prompt.textContent.match(/\(\s*[−+-]?\d+\s*,\s*[−+-]?\d+\s*\)/g);
            const count = Math.min(12, pairs?.length || 1);
            add(block, 'p', 'For keyboard entry, describe positions relative to the origin. Add lines as needed.');
            for (let i = 1; i <= count; i++) add(block, 'p', 'Entry ' + i + '   _______________________________________');
        }
        numberedEntries(block, prompt);
        blocks.push(block);
    }
    const ending = sheet.endingHtml ? directions(body, sheet.endingHtml) : null;
    // Weavon reads bare pre as formatted prose with nonbreaking spaces.
    // The explicit code element preserves copied indentation as ordinary spaces.
    for (const pre of doc.querySelectorAll('pre:not(:has(img, table))')) {
        for (const br of pre.querySelectorAll('br')) br.replaceWith('\n');
        const text = pre.textContent;
        pre.replaceChildren();
        add(pre, 'code', text);
    }
    const media = {};
    for (const [i, img] of Array.from(doc.images).entries()) {
        const path = 'media/figure-' + (i + 1) + '.png';
        if (!img.src.startsWith('data:image/png;base64,')) throw new Error('A figure could not be embedded.');
        media[path] = Uint8Array.from(atob(img.src.split(',')[1]), c => c.charCodeAt(0));
        const image = new Image();
        image.src = img.src;
        await image.decode();
        const maxHeight = img.classList.contains('worksheet-plane') ? 452 : img.classList.contains('worksheet-pinned') ? 333 : 270;
        const scale = Math.min(1, 530 / image.naturalWidth, maxHeight / image.naturalHeight);
        img.width = Math.round(image.naturalWidth * scale);
        img.height = Math.round(image.naturalHeight * scale);
        img.setAttribute('src', path);
        if (!img.closest('p, li, td, th')) {
            const paragraph = doc.createElement('p');
            img.replaceWith(paragraph);
            paragraph.append(img);
        }
    }
    const read = input => JSON.parse(weavon.convert({input, from: 'html+tex_math_single_backslash', to: 'json'}), studentWordMath);
    const flow = flowingRows(blocks, sheet.questions);
    blocks.forEach(block => block.remove());
    ending?.remove();
    const ast = read(body.innerHTML);
    blocks.forEach((block, i) => {
        const item = sheet.questions[i];
        const heading = (i + 1) + '. ' + (item.heading ? item.heading + '  ' : '') +
            '(' + item.points + (item.points === 1 ? ' point)' : ' points)');
        const start = item.pageBreak && i > 0 ? '<w:pageBreakBefore/>' : '';
        const row = together => '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/></w:tblPr><w:tblGrid><w:gridCol w:w="9000"/></w:tblGrid>' +
            '<w:tr><w:trPr>' + (together ? '<w:cantSplit/>' : '') + '</w:trPr><w:tc><w:tcPr><w:tcW w:w="5000" w:type="pct"/></w:tcPr>';
        const separator = '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="10" w:lineRule="exact"/></w:pPr></w:p>';
        const endRow = separator + '</w:tc></w:tr></w:tbl>';
        const work = workLines(item);
        if (work.length && flow[i]) {
            // A response area that starts on the following page must still
            // identify the question it belongs to. Keep its lines together.
            const label = 'Work for question ' + (i + 1) + (partCount(item) > 1 ? ' (all parts)' : '');
            work.unshift(raw(row(true) + '<w:p><w:r><w:t>' + label + '</w:t></w:r></w:p>'));
            work.push(raw(endRow));
        } else if (work.length && partCount(item) > 1) add(block, 'p', 'Work for all parts');
        else if (work.length && block.querySelector('img[data-answer-spaces]')) add(block, 'p', 'Work');
        // Writer can move a long wrapper containing nested tables a page
        // away from its heading. Let those prompts flow directly. A long
        // code listing needs its splittable row to start under the heading.
        const tables = block.querySelector('table');
        const direct = flow[i] && tables && !block.querySelector('pre');
        const contents = read(block.innerHTML).blocks;
        if (!direct) contents.unshift(raw(row(!flow[i])));
        // Word joins adjacent tables, including one inside a prompt div.
        if (flow[i] && tables && work.length) contents.push(raw(separator));
        ast.blocks.push(raw('<w:p><w:pPr><w:pStyle w:val="Heading2"/><w:keepNext/><w:keepLines/>' + start +
            '<w:spacing w:before="200" w:after="70"/><w:outlineLvl w:val="1"/></w:pPr>' +
            '<w:r><w:rPr><w:b/><w:color w:val="1B374B"/><w:sz w:val="24"/></w:rPr><w:t>' +
            xml(heading) + '</w:t></w:r></w:p>'), ...contents, ...work);
        if (!direct) ast.blocks.push(raw(endRow));
    });
    if (ending) ast.blocks.push(...read(ending.innerHTML).blocks);
    const result = weavon.convertBytesWithLog({input: JSON.stringify(ast), from: 'json', to: 'docx', media});
    return new Blob([result.output], {type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'});
}

// Key text can contain indented programs, literal markup and equations.
// Build inlines directly. The only raw markup is fixed Word layout.
function keyInlines(text) {
    const inlines = [];
    let start = 0;
    const literal = value => {
        if (value) inlines.push({t: 'Str', c: value});
    };
    for (const token of text.matchAll(/\\\(([\s\S]+?)\\\)|\\\[([\s\S]+?)\\\]|\n|\t/g)) {
        literal(text.slice(start, token.index));
        if (token[0] === '\n') inlines.push({t: 'LineBreak'});
        else if (token[0] === '\t') inlines.push({t: 'RawInline', c: ['openxml', '<w:r><w:tab/></w:r>']});
        else inlines.push({t: 'Math', c: [{t: token[2] === undefined ? 'InlineMath' : 'DisplayMath'}, token[1] ?? token[2]]});
        start = token.index + token[0].length;
    }
    literal(text.slice(start));
    return inlines;
}

// Keep pasted minus and degree signs editable inside equations. Leave
// text arguments alone, including nested braces and escaped delimiters.
function keyMath(tex) {
    // A text command with its opening brace is the only token longer
    // than two characters. Escaped braces do not change the nesting.
    let literal = 0;
    return tex.replace(/\\(?:text[a-z]*|mbox|hbox|operatorname)\*?\s*\{|\\.|[{}−°]/g, token => {
        if (token.length > 2 || (literal && token === '{')) literal++;
        if (literal) {
            if (token === '}') literal--;
            return token;
        }
        if (token === '−') return '-';
        if (token === '°') return '\\text{°}';
        return token;
    });
}

// In generated math, a comparison between two complete operands can look
// like {x}{<}{5}. Writer keeps the operands in the same equation. Recognise
// those groups for validation only. Do not treat a command argument such
// as the denominator of \frac{x}{<} as an independent comparison.
function comparisonLayout(layout) {
    if (!/\{[<>]\}/.test(layout) || layout.includes('@') || layout.includes('{}')) return layout;
    let reduced = layout.replace(mathSymbol, '@')
        .replace(/\\(?:leq?|geq?|neq?)(?![a-zA-Z])/g, '=')
        .replace(/\\(?:cdot|times|div|pm|angle)(?![a-zA-Z])/g, '*');
    // Fold only complete atoms. Require both ends of an expression
    // inside a group, and both arguments of a fraction. Leave unknown
    // commands, empty operands and excessive nesting to the strict check.
    for (let i = 0; i < 10; i++) {
        const next = reduced
            .replace(/\{\\(?:sin|cos|tan|log|ln)\}[_^]@@/g, '@')
            .replace(/@(?:!|\\%)/g, '@')
            .replace(/\{(?:[a-zA-Z]@?|\d+(?:\.\d+)?|[+-]?@+(?:[-+^_*]@+)*)\}/g, '@')
            .replace(/\([+-]?@+(?:[-+^_*]@+)*\)|\|[+-]?@+(?:[-+^_*]@+)*\|/g, '@')
            .replace(/\\(?:frac@@|sqrt(?:\[@\])?@|(?:sin|cos|tan|log|ln|overline|bar|hat|vec)@)/g, '@');
        if (next === reduced) break;
        reduced = next;
    }
    if (reduced.includes('\\')) return layout;
    // A superscript can cause the source converter to close the left
    // group after an operator or relation. Only accept this at row start
    // with a complete expression on the right, never in a script.
    return reduced
        .replace(/^(?:\{@\^@[-+]\})*\{[+-]?@+(?:[-+^_*]@+)*\{([<>])\}\}(?=[+-]?@)/, '@$1')
        .replace(/@\{([<>])\}(?=[+-]?@)/g, '@$1');
}

function unsupportedKeyMath(tex) {
    // The converter can silently omit tags, colours, table rules or
    // material inserted by a custom array column specification.
    if (/\\(?:tag|hline|cline|multicolumn|color|textcolor|colorbox|fcolorbox)(?![a-zA-Z])/.test(tex) ||
        /\\begin\s*\{[dt]?array\}(?!\s*\{[lcr\s]+\})/.test(tex) ||
        /\\begin\s*\{(?:align(?:ed)?(?:at)?|flalign|split)\*?\}/.test(tex)) return true;
    // Writer prints error glyphs for a bare relation at either end
    // of a row, cell or group, and placeholders for baseless scripts.
    // A literal phrase such as \text{>5} stays together. A relation
    // by itself in the same command still needs operands in Writer.
    const layout = tex.replace(/\\(?:text[a-z]*|mbox|hbox)\s*\{([^{}]*)\}/g,
        (all, phrase) => phrase.trim().length > 1 ? ' T ' : all)
        .replace(/\\\\\*?\s*(?:\[[^\]]*\])?/g, '&')
        .replace(/\\[gl]t(?![a-zA-Z])/g, token => token === '\\gt' ? '>' : '<')
        // An invisible delimiter is still a group boundary in Word.
        .replace(/\\left\./g, '(').replace(/\\right\./g, ')')
        .replace(/\\(?:quad|qquad|enspace|thinspace|displaystyle|textstyle|left|right)(?![a-zA-Z])/g, '')
        .replace(/\\[,;:! ]|\\hspace\*?\{[^{}]*\}|[\s~]+/g, '')
        .replace(/\\begin\{[dt]?array\}\{[lcr]+\}|\\begin\{[a-zA-Z]+\*?\}/g, '{')
        .replace(/\\end\{[a-zA-Z]+\*?\}/g, '}');
    const checked = comparisonLayout(layout).replace(/\{\}/g, '');
    return /\{\s*\}\s*[\^_]/.test(tex) || /(?:^|[&({\[])[=<>^_]|[=<>](?:[&})\]]|$)/.test(checked);
}

// Use the server's key projection for one version. Never include the
// worksheet, source data, prompt media or inactive versions as attachments.
export async function teacherWord(sheet, root) {
    const invalid = text => /[\u0000-\u0008\u000b\u000c\u000e-\u001f\ufffe\uffff]/.test(text);
    if (invalid(sheet.title) || sheet.questions.some(item => invalid(item.heading) || invalid(item.key))) {
        throw new Error('Remove unsupported control characters from the worksheet title, headings or teacher key.');
    }
    const weavon = await wordWriter(root);
    const ast = JSON.parse(weavon.convert({input: '', from: 'html', to: 'json'}));
    const bold = text => ({t: 'Strong', c: [{t: 'Str', c: text}]});
    const line = {t: 'LineBreak'};
    // A repeating table header keeps the private label on continued pages.
    // Writer can drop the last lines of a page-tall unsplittable row.
    // Limit that layout to short entries and let longer answers flow.
    ast.blocks.push(raw('<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/>' +
        '<w:tblBorders><w:insideH w:val="single" w:sz="4" w:color="B8C6CF"/></w:tblBorders>' +
        '<w:tblCellMar><w:top w:w="100" w:type="dxa"/><w:bottom w:w="100" w:type="dxa"/></w:tblCellMar>' +
        '</w:tblPr><w:tblGrid><w:gridCol w:w="9000"/></w:tblGrid>'));
    function row(inlines, header = false, together = true) {
        const repeat = header ? '<w:tblHeader/>' : '';
        const keep = together ? '<w:cantSplit/>' : '';
        ast.blocks.push(raw('<w:tr><w:trPr>' + keep + repeat + '</w:trPr>' +
            '<w:tc><w:tcPr><w:tcW w:w="5000" w:type="pct"/></w:tcPr>'),
            {t: 'Para', c: inlines}, raw('</w:tc></w:tr>'));
    }
    const title = ['TEACHER KEY', sheet.label && 'Version ' + sheet.label, points(pointsTotal(sheet)) + ' total'];
    row([bold(title.filter(Boolean).join('  ·  ')), line, bold(sheet.title)], true);
    function equationError(number) {
        const location = number ? ' in question ' + number : '';
        return new Error('Word could not convert a teacher key equation' + location +
            '. Check the notation or print the key instead.');
    }
    const shortLimit = 640;
    const formulaLocations = new Map();
    for (const [i, item] of sheet.questions.entries()) {
        const {text, scoring} = keyDetails(item);
        const content = [bold('Question ' + (i + 1) + '  ·  ' + points(item.points))];
        if (item.heading) content.push({t: 'Str', c: '   '}, ...keyInlines(item.heading));
        if (scoring) {
            // A long score breakdown can span pages. Start it on the
            // question line so the label doesn't end a page by itself.
            content.push(!item.heading && scoring.length > shortLimit ? {t: 'Str', c: '   '} : line, {t: 'Str', c: scoring});
        }
        content.push(line, ...keyInlines(text));
        for (const run of content) {
            if (run.t !== 'Math') continue;
            const tex = keyMath(run.c[1]);
            run.c[1] = tex;
            if (unsupportedKeyMath(tex)) throw equationError(i + 1);
            if (!formulaLocations.has(tex)) formulaLocations.set(tex, i + 1);
        }
        const entry = [item.heading, scoring, text].join('\n');
        const brief = entry.length <= shortLimit && (entry.match(/[\n\t]|\\\\|\\\[/g) || []).length <= 12;
        row(content, false, brief);
    }
    ast.blocks.push(raw('</w:tbl>'));
    const result = weavon.convertBytesWithLog({input: JSON.stringify(ast), from: 'json', to: 'docx'});
    const failed = result.log.find(entry => entry.type === 'CouldNotConvertTeXMath');
    if (failed) throw equationError(formulaLocations.get(failed.contents));
    return new Blob([result.output], {type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'});
}
