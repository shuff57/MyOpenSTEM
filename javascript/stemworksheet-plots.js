import {mediaId} from './stemworksheet-media.js?v=10';

// Plot only the public scale. The question, proposed answers and student
// fields are deliberately outside the renderer's interface.
const number = value => String(Number(value.toFixed(6))).replace('-', '−');
const ink = '#172127';

function scale(panel) {
    const {min, max, step} = panel;
    const size = (max - min) / step;
    const count = Math.round(size);
    if (![min, max, step, size].every(Number.isFinite) || step <= 0 ||
        count < 1 || count > 100 || Math.abs(size - count) > 1e-6) throw new Error('Invalid plot bounds');
    // Thin fine scales to suit the actual printed length (205, 245 or
    // 542 px). Retain both bounds, even when the last interval is shorter.
    const limit = panel.x ? 27 : panel.vertical ? 40 : 100;
    let pitch = panel.vertical ? [1, 2, 5].find(n => count <= n * limit) : Math.ceil(count / limit);
    // On fine grids, prefer a nearby divisor that gives equal intervals.
    if (panel.x && pitch >= 3 && count % pitch && !(count % (pitch + 1))) pitch++;
    const major = [5, 4, 6, 7, 3].map(n => count / n).find(n => !(n % pitch)) ||
        Math.max(pitch, Math.round(count / (5 * pitch)) * pitch);
    const zero = -min / step;
    const anchor = min < 0 && max > 0 && Math.abs(zero - Math.round(zero)) < 1e-6 ? Math.round(zero) : 0;
    const ticks = [];
    for (let i = 0; i <= count; i++) {
        const edge = !i || i === count;
        if (!edge && (i - anchor) % pitch) continue;
        const distance = Math.min(i, count - i);
        if (!edge && i !== anchor && distance * limit < count) continue;
        // A zero very near a boundary gets its own label on the other
        // side of the scale instead of colliding with the endpoint.
        const crowded = distance * 8 < count;
        const opposite = !edge && crowded && i === anchor;
        ticks.push({i, opposite, labelled: edge || opposite || (!crowded && !((i - anchor) % major))});
    }
    const value = i => number(min + i * step);
    const gap = ticks[1].i;
    let spacing = ' every ' + number(gap * step);
    if (!ticks.every(({i}, j) => i === j * gap)) {
        // Only the first and last gaps can differ. Avoid a long list of
        // decimal coordinates in the description of a pair of grids.
        spacing = ticks.length > 3
            ? ' at both ends and every ' + number(pitch * step) + ' from ' + value(gap) + ' to ' + value(ticks.at(-2).i)
            : ' at ' + ticks.map(({i}) => value(i)).join(', ');
    }
    return {count, ticks, value, spacing};
}

function paper(panels) {
    if (!panels?.length || panels.length > 2) throw new Error('Invalid plot count');
    const width = 640;
    const height = panels[0].x || panels[0].vertical ? 310 : 142;
    const canvas = document.createElement('canvas');
    canvas.width = 2 * width;
    canvas.height = 2 * height;
    const ctx = canvas.getContext('2d', {alpha: false});
    ctx.scale(2, 2);
    ctx.fillStyle = 'white';
    ctx.fillRect(0, 0, width, height);
    ctx.fillStyle = ink;
    ctx.textBaseline = 'middle';
    function text(label, x, y, room, align = 'center', title = false) {
        ctx.textAlign = align;
        ctx.font = (title ? '600 18px' : '17px') + ' Arial, sans-serif';
        if (ctx.measureText(label).width > room) throw new Error('Long plot label');
        ctx.fillText(label, x, y);
    }
    function line(x, y, endX, endY, color = ink, thickness = 1.7) {
        ctx.beginPath();
        ctx.moveTo(x, y);
        ctx.lineTo(endX, endY);
        ctx.strokeStyle = color;
        ctx.lineWidth = thickness;
        ctx.stroke();
    }
    function grid(panel, column) {
        const {x, xlabel, ylabel} = panel;
        const {count, ticks, value, spacing} = scale(panel);
        const span = width / panels.length;
        const left = span * column + 57, right = span * (column + 1) - 27;
        const top = 41, bottom = height - 64;
        const mid = (left + right) / 2;
        const stride = (right - left) / (x.length - 1);
        text(ylabel, mid, 17, span - 44, 'center', true);
        text(xlabel, mid, height - 16, span - 44, 'center', true);
        // Minor lines give room for pencil estimates. Keep exact entries
        // in the corresponding numbered fields even on a very fine scale.
        for (const {i, opposite, labelled: bold} of ticks) {
            const y = bottom - (bottom - top) * i / count;
            line(left, y, right, y, value(i) === '0' ? ink : bold ? '#78858b' : '#b3bdc1', bold ? 1.35 : 0.9);
            if (opposite) text('0', right + 12, y, 18);
            else if (bold) text(value(i), left - 8, y, 45, 'right');
        }
        for (const [i, entry] of x.entries()) {
            const cx = left + i * stride;
            line(cx, top, cx, bottom, '#79868b', 1.2);
            text(number(entry), cx, bottom + 20, Math.min(48, stride - 5));
        }
        return 'Blank grid. Horizontal axis' + (xlabel ? ' ' + xlabel : '') + ' at ' + x.map(number).join(', ') +
            '. Vertical axis' + (ylabel ? ' ' + ylabel : '') + ' from ' + value(0) + ' to ' + value(count) +
            '. Horizontal guides' + spacing + '.';
    }
    function ruler(panel) {
        const {count, ticks, value, spacing} = scale(panel);
        const {label, marker, vertical} = panel;
        const start = vertical ? height - 19 : 49, end = vertical ? 46 : width - 49;
        const axis = vertical ? width / 2 : 85;
        const at = i => start + (end - start) * i / count;
        if (label) text(label, width / 2, 18, width - 36, 'center', true);
        if (vertical) line(axis, start, axis, end);
        else line(start, axis, end, axis);
        for (const {i, opposite, labelled: big} of ticks) {
            const tick = big ? 13 : 6;
            if (vertical) {
                line(axis - tick, at(i), axis, at(i));
                if (big && !opposite) text(value(i), axis - 20, at(i), 85, 'right');
            } else {
                line(at(i), axis, at(i), axis + tick);
                if (big && !opposite) text(value(i), at(i), axis + 33, (end - start) / 8 - 4);
            }
        }
        let description = (label ? label + '. ' : '') + (vertical ? 'Vertical number line' : 'Number line') +
            ' from ' + value(0) + ' to ' + value(count) + '. Ticks' + spacing + '.';
        if (Number.isFinite(marker)) {
            const m = at((marker - panel.min) / panel.step);
            ctx.setLineDash([5, 4]);
            if (vertical) line(axis, m, axis + 52, m);
            else line(m, 56, m, axis);
            ctx.setLineDash([]);
            if (vertical) text(number(marker), axis + 61, m, 85, 'left');
            else text(number(marker), m, 43, 90);
            description += ' Dashed guide at ' + number(marker) + '.';
        }
        const nearZero = ticks.find(tick => tick.opposite);
        if (nearZero && marker !== 0) {
            const pos = at(nearZero.i);
            const x = vertical ? axis + 22 : pos, y = vertical ? pos : axis - 17;
            ctx.fillStyle = 'white';
            ctx.fillRect(x - 7, y - 9, 14, 18);
            ctx.fillStyle = ink;
            text('0', x, y, 14);
        }
        return description;
    }
    const alt = panels.map((p, i) => p.x ? grid(p, i) : ruler(p)).join(' ');
    const data = canvas.toDataURL('image/png').split(',')[1];
    if (!data || alt.length > 500) throw new Error('Cannot fit paper plot');
    return {figure: {mimeType: 'image/png', data}, alt};
}

// Only the worksheetSource response requests new plots. A saved file
// contains an ordinary image with its own description, never a directive.
export async function addBlankPlots(sheet, plots) {
    const next = structuredClone(sheet);
    const figures = {...next.figures};
    let bytes = Object.values(figures).reduce((sum, f) => sum + f.data.length, 0);
    let added = 0;
    const skipped = [];
    const rendered = new Map();
    // verSHion joins the directions to the first or last included
    // question. Either position can change after the teacher loads a set.
    const picturedDirections = sheet.directionsHtml?.includes('<img') || sheet.endingHtml?.includes('<img');
    for (const {slot, version, panels} of plots) {
        const question = next.questions[slot];
        const item = version ? question?.versions?.[version - 1] : question;
        try {
            if (!panels || !item || item.issue || item.studentPictures?.length || item.diagram || item.masks?.length ||
                item.contextPictures?.length || item.html.includes('<img') || item.context?.includes('<img') ||
                picturedDirections) throw new Error('Plot not available');
            const spec = JSON.stringify(panels);
            if (!rendered.has(spec)) {
                const {figure, alt} = paper(panels);
                const id = await mediaId(figure);
                if (!figures[id]) {
                    if (Object.keys(figures).length >= 150 || bytes + figure.data.length > 2000000) throw new Error('Figure limit');
                    figures[id] = figure;
                    bytes += figure.data.length;
                }
                rendered.set(spec, {id, alt});
            }
            const {id, alt} = rendered.get(spec);
            const img = document.createElement('img');
            img.setAttribute('src', '#stem-worksheet-figure-' + id);
            img.alt = alt;
            // Put the graph in the shared stem. A picture inside a
            // graded part would flatten a verSHion multipart question.
            item.context = (item.context || '') + '<p>' + img.outerHTML + '</p>';
            item.contextPictures = [{asset: id, alt}];
            added++;
        } catch {
            skipped.push({slot, version});
        }
    }
    if (added) next.figures = figures;
    return {sheet: added ? next : sheet, added, skipped};
}
