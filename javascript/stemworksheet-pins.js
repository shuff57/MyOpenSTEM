// Worksheet projects keep the original picture and the editable coordinates.
// Student files get a single flattened picture. A label covered by a writing
// space must not be recoverable by moving a shape or extracting the image.
export function answerPins(frame, where) {
    const pins = Array.from(frame.querySelectorAll(':scope > .studio-answer-pin'));
    if (!pins.length) return [];
    const positions = pins.map((pin, i) => {
        const x = parseFloat(pin.style.left);
        const y = parseFloat(pin.style.top);
        if (![x, y].every(n => Number.isFinite(n) && n >= 0 && n <= 100) ||
            !pin.style.left.endsWith('%') || !pin.style.top.endsWith('%') ||
            pin.textContent.trim().replace(/\s+/g, ' ') !== (i + 1) + ' __________') {
            throw new Error('Check answer position ' + (i + 1) + ' in ' + where + '. Restore its number and blank or use a paper replacement.');
        }
        return {x, y};
    });
    if (frame.querySelectorAll(':scope > img').length !== 1 || frame.querySelector('img, .studio-answer-pin').tagName !== 'IMG') {
        throw new Error('Keep one picture with the numbered answer fields in ' + where + '.');
    }
    return positions;
}

// The same normalized field dimensions and edge clamping are used for the
// drag handles in the teacher editor and all printable pictures.
export function pinBounds({x, y}, width, height) {
    const w = Math.min(width * .25, height * .245);
    const h = Math.min(width * .1, height * .091);
    return {left: Math.min(width - w, Math.max(0, width * x / 100 - w / 2)),
        top: Math.min(height - h, Math.max(0, height * y / 100 - h / 2)), w, h};
}

export function checkPictureUse(uses, identity, pins, masks, where) {
    const layout = JSON.stringify([pins, masks || pins]);
    const prior = uses.get(identity);
    if (prior && prior.layout !== layout) {
        throw new Error('The same picture in ' + prior.where + ' and ' + where +
            ' has different answer positions. Use the same positions or print the copies separately to keep covered labels hidden.');
    }
    uses.set(identity, {layout, where});
}

// A cover may obscure the symbol that identifies an unknown in a drawing.
// Echo a single, explicit symbol from the visible task only. Never consult
// the answer, figure parameters, original pixels or a private description.
export function spaceVariable(instruction) {
    return /^\s*1\.\s+(?:find|solve for|determine)\s+([a-z])(?:\s+to the nearest [a-z-]+)?[.?!]?\s*$/i
        .exec(instruction)?.[1] || '';
}

export async function markedPicture(figure, pins, where, masks = pins, variable = '') {
    const img = new Image();
    img.src = 'data:image/png;base64,' + figure.data;
    await img.decode();
    const scale = Math.max(1, 1250 / Math.max(img.naturalWidth, img.naturalHeight));
    const canvas = document.createElement('canvas');
    const width = canvas.width = Math.round(img.naturalWidth * scale);
    const height = canvas.height = Math.round(img.naturalHeight * scale);
    const ctx = canvas.getContext('2d', {alpha: false});
    ctx.drawImage(img, 0, 0, width, height);
    // Apply the original opaque covers first. A moved field must never
    // uncover an answer or erase the number from another moved field.
    ctx.fillStyle = 'white';
    for (const mask of masks) {
        const {left, top, w, h} = pinBounds(mask, width, height);
        ctx.fillRect(Math.floor(left), Math.floor(top), Math.ceil(left + w) - Math.floor(left), Math.ceil(top + h) - Math.floor(top));
    }
    const boxes = pins.map(pin => pinBounds(pin, width, height));
    for (const [i, {left, top, w, h}] of boxes.entries()) {
        if (boxes.slice(0, i).some(b => Math.abs(b.left - left) < w && Math.abs(b.top - top) < h)) {
            throw new Error('Two answer fields overlap in ' + where + '. Edit the figure to move them apart.');
        }
        ctx.fillStyle = 'white';
        ctx.fillRect(left, top, w, h);
        ctx.strokeStyle = '#273d4d';
        ctx.fillStyle = '#273d4d';
        if (pins.length === 1) {
            // A boundary crossing a white field should end at a visible box.
            ctx.lineWidth = h * .034;
            ctx.strokeRect(left + 1, top + 1, w - 2, h - 2);
        }
        ctx.lineWidth = h * .044;
        ctx.font = 'bold ' + h * (variable ? .49 : .56) + 'px Arial, sans-serif';
        ctx.textBaseline = 'middle';
        const number = variable ? '1. ' + variable + ' =' : (i + 1) + '.';
        ctx.fillText(number, left + h * .12, top + h / 2);
        ctx.beginPath();
        ctx.moveTo(left + h * .25 + ctx.measureText(number).width, top + h * .81);
        ctx.lineTo(left + w - h * .11, top + h * .81);
        ctx.stroke();
    }
    return {mimeType: 'image/png', data: canvas.toDataURL('image/png').split(',')[1]};
}

export function pinDescription(pins, variable = '') {
    return ' Numbered answer spaces, measured from the left and top of the image. ' +
        pins.map(({x, y}, i) => (i + 1) + (variable ? ' for ' + variable : '') +
            ' at ' + x + '% across and ' + y + '% down.').join(' ');
}
