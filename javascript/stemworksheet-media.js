import {nativeIllustration} from './stemstudio-native.js';
import {answerPins, checkPictureUse, markedPicture, pinDescription, spaceVariable} from './stemworksheet-pins.js?v=4';

// Worksheet media is resolved in a detached template. Only the server-approved
// public image paths and content-addressed PNG/JPEG attachments are supported.
const marker = '#stem-worksheet-figure-';
const assetId = src => /^#stem-worksheet-figure-([a-f0-9]{64})$/.exec(src)?.[1];
export const stockImage = (src, figures) => /\/img\/studio\/([a-z0-9-]+)\.png$/.exec(src)?.[1] || figures?.[assetId(src)]?.stock;
const templateOf = html => {
    const template = document.createElement('template');
    template.innerHTML = html;
    return template;
};

export function editableContent(element, html, figures) {
    const template = templateOf(html);
    for (const img of template.content.querySelectorAll('img')) {
        const id = assetId(img.getAttribute('src'));
        if (!id) continue;
        const figure = figures?.[id];
        if (!figure) throw new Error('A figure is missing. Reopen the worksheet with its images.');
        img.dataset.worksheetFigure = id;
        img.src = 'data:' + figure.mimeType + ';base64,' + figure.data;
    }
    for (const pin of template.content.querySelectorAll('.studio-answer-pin')) pin.contentEditable = 'false';
    element.replaceChildren(template.content);
}

export function editedHtml(element) {
    const copy = element.cloneNode(true);
    for (const img of copy.querySelectorAll('img')) {
        if (img.dataset.worksheetFigure) img.setAttribute('src', marker + img.dataset.worksheetFigure);
        delete img.dataset.worksheetFigure;
        delete img.dataset.worksheetOccurrence;
    }
    for (const pin of copy.querySelectorAll('.studio-answer-pin')) pin.removeAttribute('contenteditable');
    return copy.innerHTML;
}

// A drawing can decode successfully even when all the ink is covered.
// Check the final composite on white paper, including degenerate paths.
function hasMarks(ctx, width, height) {
    const {data} = ctx.getImageData(0, 0, width, height);
    for (let i = 4; i < data.length; i += 4) {
        if (data[i] !== data[0] || data[i + 1] !== data[1] || data[i + 2] !== data[2]) return true;
    }
    return false;
}

// Draw only the visible pixels. Do not copy EXIF, original URLs, SVG markup,
// embedded text or other ancillary chunks into student files.
export async function picture(blob, {requireMarks = false} = {}) {
    const url = URL.createObjectURL(blob);
    try {
        const img = new Image();
        img.src = url;
        await img.decode();
        const scale = Math.min(blob.type === 'image/svg+xml' ? 2 : 1, 2200 / Math.max(img.naturalWidth, img.naturalHeight));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(img.naturalWidth * scale));
        canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
        const ctx = canvas.getContext('2d', {alpha: false});
        ctx.fillStyle = 'white';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        if (requireMarks && !hasMarks(ctx, canvas.width, canvas.height)) throw new Error('Blank drawing');
        const data = canvas.toDataURL('image/png').split(',')[1];
        if (!data) throw new Error();
        return {mimeType: 'image/png', data};
    } finally {
        URL.revokeObjectURL(url);
    }
}

export async function mediaId(figure) {
    const bytes = Uint8Array.from(atob(figure.data), c => c.charCodeAt(0));
    if (!crypto.subtle) throw new Error('Use HTTPS to save a worksheet with embedded figures.');
    const digest = await crypto.subtle.digest('SHA-256', bytes);
    return Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
}

// A point can cover the ink, or have the same color as text painted over
// it. Check the approved drawing's geometry and each label separately at
// the PNG scale. Do not change the SVG used for the final composite.
async function clearPointPlot(source) {
    const svg = new DOMParser().parseFromString(source, 'image/svg+xml').documentElement;
    const width = Number(svg.getAttribute('width')), height = Number(svg.getAttribute('height'));
    const shapes = [...svg.querySelectorAll('*')].filter(el => el.localName !== 'g');
    const labels = shapes.filter(el => el.localName === 'text');
    const points = shapes.filter(el => el.localName === 'circle');
    if (svg.localName !== 'svg' || !Number.isInteger(width) || !Number.isInteger(height) ||
        width < 32 || height < 32 || width > 1024 || height > 1024 || width * height > 160000 ||
        !labels.length || labels.length > 12 || !points.length || points.length > 12) return false;

    // A first white background is the paper itself. Keep its border and
    // every other mark, including white circles and earlier paint.
    const first = shapes[0];
    if (first.localName === 'rect' && /^#(?:fff|ffffff)$|^white$/i.test(first.getAttribute('fill'))) {
        first.setAttribute('fill', 'none');
    }
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d', {willReadFrequently: true});
    async function layer(only, x, y, w, h, skip = null) {
        for (const el of shapes) {
            const show = only ? el === only : el !== skip && el.localName !== 'text';
            if (show) el.removeAttribute('display');
            else el.setAttribute('display', 'none');
        }
        svg.setAttribute('width', w);
        svg.setAttribute('height', h);
        svg.setAttribute('viewBox', [x, y, w, h].join(' '));
        const xml = new XMLSerializer().serializeToString(svg);
        const url = URL.createObjectURL(new Blob([xml], {type: 'image/svg+xml'}));
        try {
            const image = new Image();
            image.src = url;
            await image.decode();
            if (image.naturalWidth !== w || image.naturalHeight !== h) throw new Error('Plot dimensions');
            canvas.width = 2 * w;
            canvas.height = 2 * h;
            ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
            return ctx.getImageData(0, 0, canvas.width, canvas.height).data;
        } finally {
            URL.revokeObjectURL(url);
        }
    }
    const paint = await layer(null, 0, 0, width, height);
    const occupied = new Uint8Array(width * height * 4);
    for (let p = 0; p < occupied.length; p++) occupied[p] = paint[p * 4 + 3];
    if (!occupied.some(Boolean)) return false;
    const stride = 2 * width;
    // Axes alone can satisfy the whole-image ink test. Each marker must
    // leave a distinct, dark mark on paper in all four quadrants. Compare
    // the composite with and without it so matching paint, erased points
    // and white gaps in an axis cannot stand in for a visible point.
    function paper(data, i, channel) {
        return 255 - (255 - data[i + channel]) * data[i + 3] / 255;
    }
    for (const point of points) {
        const single = await layer(point, 0, 0, width, height);
        const other = await layer(null, 0, 0, width, height, point);
        const cx = 2 * Number(point.getAttribute('cx')), cy = 2 * Number(point.getAttribute('cy'));
        const ink = [0, 0, 0, 0], visible = [0, 0, 0, 0];
        for (let p = 0; p < occupied.length; p++) {
            const i = p * 4;
            if (!single[i + 3]) continue;
            const col = p % stride, row = Math.floor(p / stride);
            if (!col || !row || col === stride - 1 || row === 2 * height - 1) return false;
            // Ignore light interiors and anti-aliased edges. This also
            // allows a hollow point with a contrasting dark outline.
            if (paper(single, i, 0) + 2 * paper(single, i, 1) + paper(single, i, 2) > 4 * 170) continue;
            const q = (col + 0.5 < cx ? 0 : 1) + (row + 0.5 < cy ? 0 : 2);
            ink[q]++;
            let difference = 0, covered = 0;
            for (let c = 0; c < 3; c++) {
                const value = paper(paint, i, c);
                difference = Math.max(difference, Math.abs(value - paper(other, i, c)));
                covered = Math.max(covered, Math.abs(value - paper(single, i, c)));
            }
            if (difference >= 64 && covered <= 24) visible[q]++;
        }
        if (visible.some((n, q) => n < 5 || n < ink[q] / 2)) return false;
    }
    for (const label of labels) {
        // The server limits plain labels to 24 characters at up to 24px.
        // Render the whole run on either side of its anchor so a cut between
        // glyphs cannot quietly turn 150 into 50 or remove a minus sign.
        const length = label.textContent.length;
        if (!length || length > 24) return false;
        const pad = 64 * (length + 1);
        const x = Math.floor(Number(label.getAttribute('x'))) - pad;
        const y = Math.floor(Number(label.getAttribute('y'))) - 64;
        const mask = await layer(label, x, y, 2 * pad, 128);
        const ink = [];
        for (let i = 0; i < mask.length / 4; i++) {
            if (!mask[4 * i + 3]) continue;
            const col = i % canvas.width, row = Math.floor(i / canvas.width);
            const px = col + 2 * x, py = row + 2 * y;
            if (!col || !row || col === canvas.width - 1 || row === canvas.height - 1 ||
                px < 1 || py < 1 || px >= stride - 1 || py >= 2 * height - 1) return false;
            const p = py * stride + px;
            for (let k = p - stride; k <= p + stride; k += stride) {
                if (occupied[k - 1] || occupied[k] || occupied[k + 1]) return false;
            }
            ink.push(p);
        }
        if (!ink.length) return false;
        for (const p of ink) occupied[p] = 1;
    }
    return true;
}

// Only the authenticated worksheetSource response supplies drawings. Paint
// the server's rebuilt geometry once, before validation and before undo
// history. A failed or oversized drawing leaves the original warning intact.
export async function paintWorksheetDrawings(worksheet, drawings) {
    const next = structuredClone(worksheet);
    const figures = {...next.figures};
    const painted = new Map();
    let bytes = Object.values(figures).reduce((sum, f) => sum + f.data.length, 0);
    let changed = false;
    for (const {slot, version, token, svg, pointPlot, html, key, choiceSets} of drawings.slice(0, 150)) {
        const question = next.questions[slot];
        const item = version ? question?.versions?.[version - 1] : question;
        if (!item || item.issue !== 'interactive' || !assetId(token) || !html.includes(token)) continue;
        let id = painted.get(token);
        if (!id) {
            let png;
            try {
                if (pointPlot !== undefined && !await clearPointPlot(pointPlot)) continue;
                png = await picture(new Blob([pointPlot ?? svg], {type: 'image/svg+xml'}), {requireMarks: true});
                id = await mediaId(png);
            } catch {
                continue;
            }
            if (!figures[id]) {
                if (Object.keys(figures).length >= 150 || bytes + png.data.length > 2000000) continue;
                bytes += png.data.length;
                figures[id] = png;
            }
            painted.set(token, id);
        }
        item.html = html.replace(token, marker + id);
        item.key = key;
        if (choiceSets) item.choiceSets = choiceSets;
        item.issue = '';
        changed = true;
    }
    if (!changed) return worksheet;
    next.figures = figures;
    if (new Blob([JSON.stringify({worksheet: next, output: 'json'})]).size > 2500000) return worksheet;
    return next;
}

// The default wave's tick labels touch the curve. Use Studio's own editable
// plot for paper and position its distance labels below the plotting area.
export function positionWaveTicks(svg) {
    for (const tick of svg.querySelectorAll('text[y="284"]')) tick.setAttribute('y', '521');
}

export function nativePicture(id, params = {}) {
    let source = nativeIllustration(id, params);
    if (id === 'native-wave') {
        const svg = new DOMParser().parseFromString(source, 'image/svg+xml').documentElement;
        positionWaveTicks(svg);
        source = new XMLSerializer().serializeToString(svg);
    }
    return picture(new Blob([source], {type: 'image/svg+xml'}));
}

// Describe the same measurements that a reader can take from the curve.
// Do not reuse source alt text, which sometimes states the requested result.
export function waveDescription({amplitude = 3, wavelength = 4} = {}) {
    const step = Math.min(0.5, wavelength / 4);
    const values = Array.from({length: Math.floor(8 / step) + 1}, (_, i) =>
        Number((amplitude * Math.sin(2 * Math.PI * i * step / wavelength)).toFixed(2)));
    return 'Displacement in centimeters at distances starting at zero meters, every ' +
        Number(step.toFixed(4)) + ' m in order: ' + values.join(', ') + '. The smooth curve connects the samples.';
}

async function readPicture(src, figures) {
    const id = assetId(src);
    if (id) {
        const image = figures?.[id];
        if (!image) throw new Error();
        return picture(new Blob([Uint8Array.from(atob(image.data), c => c.charCodeAt(0))], {type: image.mimeType}));
    }
    if (src.endsWith('/img/quickscience/waves.png')) return nativePicture('native-wave');
    const url = new URL(src, location.href);
    if (url.origin !== location.origin || url.search || url.hash ||
        !/\/(?:img\/(?:studio|quickscience)|assessment\/qimages|filter\/graph\/imgs)\/[\w.-]+\.(?:png|jpe?g|webp|gif)$/i.test(url.pathname) &&
        !/\/img\/stem-worksheet-(?:coordinates|grid)\.svg$/.test(url.pathname)) throw new Error();
    const response = await fetch(url, {mode: 'same-origin', redirect: 'error'});
    if (!response.ok) throw new Error();
    return picture(await response.blob());
}

// Render the editable sector table offline. Leader lines end outside the
// circle and use separate rows, so even narrow slices remain identifiable.
function piePicture(table, where) {
    const rows = Array.from(table.rows).slice(1).map(row => ({
        label: row.cells[0]?.textContent.trim(),
        value: Number(row.cells[2]?.textContent.trim().replace(/%$/, ''))
    }));
    const sum = rows.reduce((n, row) => n + row.value, 0);
    if (rows.length < 2 || rows.length > 8 || !Number.isFinite(sum) || Math.abs(sum - 100) > 0.41 ||
        rows.some((row, i) => row.value < 0 || row.value > 100 || row.label !== String.fromCharCode(65 + i))) {
        throw new Error('Check the sector letters and percentages in ' + where + '. Percentages should total 100.');
    }
    const canvas = document.createElement('canvas');
    canvas.width = 760;
    canvas.height = 600;
    const ctx = canvas.getContext('2d', {alpha: false});
    ctx.fillStyle = 'white';
    ctx.fillRect(0, 0, 760, 600);
    ctx.translate(380, 300);
    ctx.strokeStyle = '#172028';
    ctx.lineWidth = 3;
    let angle = -Math.PI / 2;
    const labels = [];
    rows.forEach(({label, value}, i) => {
        if (!value) return;
        const end = angle + value / sum * Math.PI * 2;
        ctx.beginPath();
        ctx.moveTo(0, 0);
        ctx.arc(0, 0, 235, angle, end);
        ctx.closePath();
        ctx.fillStyle = ['#e2ebf2', '#9aafbf', '#faf9f1', '#bed1d2'][i % 4];
        ctx.fill();
        ctx.stroke();
        const a = (angle + end) / 2;
        labels.push({label, x: Math.cos(a), y: Math.sin(a)});
        angle = end;
    });
    ctx.font = 'bold 40px Arial, sans-serif';
    ctx.fillStyle = '#172028';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    for (const side of [-1, 1]) {
        const group = labels.filter(p => Math.sign(p.x) === side).sort((a, b) => a.y - b.y);
        let last = -320;
        group.forEach(({label, x, y}, i) => {
            const baseline = Math.min(270 - (group.length - i - 1) * 52, Math.max(last + 52, y * 265));
            ctx.beginPath();
            ctx.moveTo(215 * x, 215 * y);
            ctx.lineTo(265 * x, 265 * y);
            ctx.lineTo(side * 316, baseline);
            ctx.stroke();
            ctx.fillText(label, side * 343, baseline);
            last = baseline;
        });
    }
    return {mimeType: 'image/png', data: canvas.toDataURL('image/png').split(',')[1]};
}

// Called only with a validated copy, never the live editor state. Student
// documents use data URLs. Teacher projects deduplicate by content hash.
export async function resolveMedia(sheet, portable = false, exchange = false, imageUses = new Map()) {
    const cache = new Map();
    const figures = {};
    async function embed(figure, stock) {
        if (!portable) return 'data:image/png;base64,' + figure.data;
        const id = await mediaId(figure);
        if (stock && !exchange) figures[id] = {...figure, stock};
        else figures[id] ??= figure;
        return marker + id;
    }
    async function rewrite(html, where, pictures, masks) {
        if (!html || !html.includes('<img') && !html.includes('worksheet-pie') && !html.includes('studio-answer-pin')) return html;
        const template = templateOf(html);
        for (const [index, img] of template.content.querySelectorAll('img').entries()) {
            const src = img.getAttribute('src');
            try {
                if (!cache.has(src)) cache.set(src, await readPicture(src, sheet.figures));
            } catch (error) {
                throw new Error('Cannot include the image in ' + where + '. Replace it or leave the question out.', {cause: error});
            }
            let image = cache.get(src);
            const pins = (!portable || exchange) && img.parentElement ? answerPins(img.parentElement, where) : [];
            if (!portable || exchange) {
                // Compare decoded pixels, including a photo reused through
                // different local paths, attachments or worksheet versions.
                if (masks && masks.length !== pins.length) {
                    throw new Error('The original numbered spaces in ' + where + ' changed. Restore the fields or replace the picture.');
                }
                checkPictureUse(imageUses, image.data, pins, masks, where);
            }
            if (pins.length) {
                const diagram = img.closest('.studio-diagram');
                const initial = diagram?.firstChild;
                const single = pins.length === 1 && initial?.nodeType === Node.TEXT_NODE;
                const variable = single ? spaceVariable(initial.data) : '';
                image = await markedPicture(image, pins, where, masks, variable);
                // Descriptions of the original may name a now-covered label.
                img.alt = (img.classList.contains('worksheet-punnett') ? 'Two by two Punnett square.' : 'Diagram.') +
                    pinDescription(pins, variable);
                img.className = 'worksheet-pinned';
                img.dataset.answerSpaces = pins.length;
                img.parentElement.querySelectorAll(':scope > .studio-answer-pin').forEach(el => el.remove());
                if (single) initial.data = initial.data.replace(/^\s*1\.\s+/, 'Space 1 · ');
                if (diagram && pins.length > 1) {
                    const instruction = document.createElement('p');
                    instruction.textContent = 'On paper, write in the numbered spaces.';
                    img.parentElement.before(instruction);
                }
            } else if ((!portable || exchange) && img.classList.contains('worksheet-wave') && !img.dataset.studentDescription) {
                img.alt = waveDescription();
            }
            const target = await embed(image, stockImage(src, sheet.figures));
            img.setAttribute('src', target);
            // A private save can re-encode an imported picture. Retain the
            // description for this occurrence under its new content ID.
            if (portable && !exchange && pictures?.[index]) pictures[index].asset = assetId(target);
        }
        if (!portable || exchange) {
            if (template.content.querySelector('.studio-answer-pin')) {
                throw new Error('A numbered answer field in ' + where + ' has lost its picture. Restore it before exporting.');
            }
            for (const table of template.content.querySelectorAll('table.worksheet-pie')) {
                const image = document.createElement('img');
                image.setAttribute('src', await embed(piePicture(table, where)));
                image.alt = 'Pie chart. Sector labels and percentages follow in the table.';
                image.className = 'worksheet-pie-picture';
                table.before(image);
            }
        }
        return template.innerHTML;
    }
    sheet.directionsHtml = await rewrite(sheet.directionsHtml, 'the directions', sheet.directionsPictures);
    sheet.endingHtml = await rewrite(sheet.endingHtml, 'the closing directions', sheet.endingPictures);
    for (const [index, item] of sheet.questions.entries()) {
        for (const variant of [item, ...(item.versions || [])]) {
            const label = 'question ' + (index + 1);
            variant.html = await rewrite(variant.html, label, variant.studentPictures, variant.masks);
            if (!portable || exchange) delete variant.masks;
            variant.context = await rewrite(variant.context, label, variant.contextPictures);
        }
    }
    delete sheet.figures;
    if (Object.keys(figures).length) sheet.figures = figures;
    return sheet;
}
