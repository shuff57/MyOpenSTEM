// Worksheet media is resolved in a detached template. Only the server-approved
// public image paths and content-addressed PNG/JPEG attachments are supported.
const marker = '#stem-worksheet-figure-';
const assetId = src => /^#stem-worksheet-figure-([a-f0-9]{64})$/.exec(src)?.[1];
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
    element.replaceChildren(template.content);
}

export function editedHtml(element) {
    const copy = element.cloneNode(true);
    for (const img of copy.querySelectorAll('img[data-worksheet-figure]')) {
        img.setAttribute('src', marker + img.dataset.worksheetFigure);
        delete img.dataset.worksheetFigure;
    }
    return copy.innerHTML;
}

// Draw only the visible pixels. Do not copy EXIF, original URLs, SVG markup,
// embedded text or other ancillary chunks into student files.
export async function picture(blob) {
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

async function readPicture(src, figures) {
    const id = assetId(src);
    if (id) {
        const image = figures?.[id];
        if (!image) throw new Error();
        return picture(new Blob([Uint8Array.from(atob(image.data), c => c.charCodeAt(0))], {type: image.mimeType}));
    }
    const url = new URL(src, location.href);
    if (url.origin !== location.origin || url.search || url.hash ||
        !/\/(?:img\/(?:studio|quickscience)|assessment\/qimages|filter\/graph\/imgs)\/[\w.-]+\.(?:png|jpe?g|webp|gif)$/i.test(url.pathname) &&
        !url.pathname.endsWith('/img/stem-worksheet-grid.svg')) throw new Error();
    const response = await fetch(url, {mode: 'same-origin', redirect: 'error'});
    if (!response.ok) throw new Error();
    return picture(await response.blob());
}

// Called only with a validated copy, never the live editor state. Student
// documents use data URLs. Teacher projects deduplicate by content hash.
export async function resolveMedia(sheet, portable = false) {
    const cache = new Map();
    const figures = {};
    async function rewrite(html, where) {
        if (!html?.includes('<img')) return html;
        const template = templateOf(html);
        for (const img of template.content.querySelectorAll('img')) {
            const src = img.getAttribute('src');
            try {
                if (!cache.has(src)) {
                    const figure = await readPicture(src, sheet.figures);
                    if (portable) {
                        const id = await mediaId(figure);
                        figures[id] = figure;
                        cache.set(src, marker + id);
                    } else cache.set(src, 'data:image/png;base64,' + figure.data);
                }
                img.setAttribute('src', cache.get(src));
                // Alt text from old graphs may contain the values to be read.
                if (!portable) img.alt = 'Figure';
            } catch (error) {
                throw new Error('Cannot include the image in ' + where + '. Replace it or leave the question out.', {cause: error});
            }
        }
        return template.innerHTML;
    }
    sheet.directionsHtml = await rewrite(sheet.directionsHtml, 'the directions');
    for (const [index, item] of sheet.questions.entries()) {
        for (const variant of [item, ...(item.versions || [])]) {
            const label = 'question ' + (index + 1);
            variant.html = await rewrite(variant.html, label);
            variant.context = await rewrite(variant.context, label);
        }
    }
    delete sheet.figures;
    if (Object.keys(figures).length) sheet.figures = figures;
    return sheet;
}
