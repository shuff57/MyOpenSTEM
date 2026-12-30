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
    // Leave at least 7.5 px for pencil marks and enough space for
    // labels. Prime step counts still get guides. The last interval can
    // be shorter, so both endpoints are always explicit.
    const pitch = !panel.x || count <= 27 ? 1 : [2, 3, 4, 5].find(n => count % n === 0 && count <= 27 * n) || Math.ceil(count / 27);
    const major = [5, 4, 6, 7, 3].map(n => count / n).find(n => !(n % pitch)) ||
        Math.max(pitch, Math.round(count / (5 * pitch)) * pitch);
    const zero = -min / step;
    const anchor = min < 0 && max > 0 && Math.abs(zero - Math.round(zero)) < 1e-6 ? Math.round(zero) : 0;
    const ticks = [];
    for (let i = 0; i <= count; i++) {
        const edge = !i || i === count;
        if (!edge && (i - anchor) % pitch) continue;
        const spaced = Math.min(i, count - i) * 8 >= count;
        ticks.push({i, labelled: edge || (spaced && !((i - anchor) % major))});
    }
    return {count, ticks, value: i => number(min + i * step)};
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
        const {count, ticks, value} = scale(panel);
        const span = width / panels.length;
        const left = span * column + 57, right = span * (column + 1) - 27;
        const top = 41, bottom = height - 64;
        const mid = (left + right) / 2;
        const stride = (right - left) / (x.length - 1);
        text(ylabel, mid, 17, span - 44, 'center', true);
        text(xlabel, mid, height - 16, span - 44, 'center', true);
        // Minor lines give room for pencil estimates. Keep exact entries
        // in the corresponding numbered fields even on a very fine scale.
        for (const {i, labelled: bold} of ticks) {
            const y = bottom - (bottom - top) * i / count;
            line(left, y, right, y, value(i) === '0' ? ink : bold ? '#78858b' : '#b3bdc1', bold ? 1.35 : 0.9);
            if (bold) text(value(i), left - 8, y, 45, 'right');
        }
        for (const [i, entry] of x.entries()) {
            const cx = left + i * stride;
            line(cx, top, cx, bottom, '#79868b', 1.2);
            text(number(entry), cx, bottom + 20, Math.min(48, stride - 5));
        }
        const gap = ticks[1].i;
        const regular = ticks.every(({i}, j) => i === j * gap);
        const guides = regular ? ' Horizontal guides every ' + number(gap * panel.step) + '.' :
            ' Horizontal guides at ' + ticks.map(({i}) => value(i)).join(', ') + '.';
        return 'Blank grid. Horizontal axis' + (xlabel ? ' ' + xlabel : '') + ' at ' + x.map(number).join(', ') +
            '. Vertical axis' + (ylabel ? ' ' + ylabel : '') + ' from ' + value(0) + ' to ' + value(count) + '.' + guides;
    }
    function ruler(panel) {
        const {count, ticks, value} = scale(panel);
        const {label, marker, vertical} = panel;
        const start = vertical ? height - 19 : 49, end = vertical ? 46 : width - 49;
        const axis = vertical ? width / 2 : 85;
        const at = i => start + (end - start) * i / count;
        if (label) text(label, width / 2, 18, width - 36, 'center', true);
        if (vertical) line(axis, start, axis, end);
        else line(start, axis, end, axis);
        for (const {i, labelled: big} of ticks) {
            const tick = big ? 13 : 6;
            if (vertical) {
                line(axis - tick, at(i), axis, at(i));
                if (big) text(value(i), axis - 20, at(i), 85, 'right');
            } else {
                line(at(i), axis, at(i), axis + tick);
                if (big) text(value(i), at(i), axis + 33, 90);
            }
        }
        let description = (label ? label + '. ' : '') + (vertical ? 'Vertical number line' : 'Number line') +
            ' from ' + value(0) + ' to ' + value(count) + ' with ' + count + ' equal intervals.';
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
    for (const {slot, version, panels} of plots) {
        const question = next.questions[slot];
        const item = version ? question?.versions?.[version - 1] : question;
        try {
            if (!panels || !item || item.issue || item.studentPictures?.length || item.diagram || item.masks?.length ||
                item.contextPictures?.length || item.html.includes('<img') || item.context?.includes('<img') ||
                (!slot && sheet.directionsHtml?.includes('<img')) ||
                (slot === next.questions.length - 1 && sheet.endingHtml?.includes('<img'))) throw new Error('Plot not available');
            const {figure, alt} = paper(panels);
            const id = await mediaId(figure);
            if (!figures[id]) {
                if (Object.keys(figures).length >= 150 || bytes + figure.data.length > 2000000) throw new Error('Figure limit');
                figures[id] = figure;
                bytes += figure.data.length;
            }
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
