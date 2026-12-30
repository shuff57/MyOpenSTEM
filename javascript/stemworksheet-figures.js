import {editableContent, mediaId, picture, positionWaveTicks, stockImage, waveDescription} from './stemworksheet-media.js?v=8';
import {answerPins, checkPictureUse} from './stemworksheet-pins.js?v=4';
import {nativeSettings} from './stemstudio-native.js';
import {hiddenFigureDetails} from './stemstudio-figure-description.js?v=1';

const illustration = id => Object.hasOwn(nativeSettings, id) || /^shelf-[a-f0-9]{20}$/.test(id);
const fragment = html => {
    const template = document.createElement('template');
    template.innerHTML = html;
    return template.content;
};

// The normal Studio load can return a saved project from before the original
// covers were stored. Capture them before any text edit, version switch or
// undo snapshot. Deleting a blank must not reveal the image behind it.
export function restoreWorksheetCovers(sheet) {
    for (const item of sheet.questions) {
        for (const form of [item, ...(item.versions || [])]) {
            if (form.masks?.length || !form.html?.includes('studio-answer-pin')) continue;
            const content = fragment(form.html);
            const pins = content.querySelectorAll('.studio-answer-pin');
            if (!pins.length) continue;
            const frame = pins[0].parentElement;
            try {
                const covers = frame && answerPins(frame, 'the saved question');
                if (covers?.length === pins.length && content.querySelectorAll('img').length === 1) {
                    form.masks = covers;
                    continue;
                }
            } catch {
                // Keep the text and picture in the private project for repair.
            }
            form.issue ||= 'figure';
        }
    }
}

async function settings(tools, source) {
    const library = await tools.load();
    // Current picker artwork has a content ID. Older assignments use a slug.
    const id = source.startsWith('vs-') ?
        Object.keys(library.figureImages || {}).find(key => library.figureImages[key] === source) : source;
    const params = id && Object.hasOwn(library.figures, id) && library.figures[id][3];
    if (!params || !Object.keys(params).length) return null;
    return {id, params, needsStudentCopy: values => Object.keys(tools.studentEdits(id, params, values)).length > 0};
}

export class WorksheetFigureWarning extends Error {}

function nativeSource(img) {
    const src = img.getAttribute('src') || '';
    for (const [name, path] of [['wave', 'waves'], ['heating', 'heating-curve'], ['punnett', 'punnett-square']]) {
        if (img.classList.contains('worksheet-' + name) || src.endsWith('/img/quickscience/' + path + '.png')) return 'native-' + name;
    }
}

// A local upload needs the same review as the embedded copy in a reopened
// project. Keep the source with its location so a replacement in the same
// position cannot inherit the teacher's check.
export function unverifiedPictures(sheet, library) {
    const pictures = [];
    // A refresh keeps old vs-* PNGs readable. A superseded digest no
    // longer has a trusted mapping to the generator's current switches.
    const known = new Set([...Object.keys(library?.figures || {}), ...Object.values(library?.figureImages || {})]);
    function inspect(html, where, version = null, diagram) {
        if (!html?.includes('<img')) return;
        const images = fragment(html).querySelectorAll('img');
        for (const img of images) {
            const src = img.getAttribute('src') || '';
            const stock = stockImage(src, sheet.figures);
            if (!stock && (nativeSource(img) || img.matches('.worksheet-plane, .worksheet-grid'))) continue;
            const source = stock || (images.length === 1 ? diagram?.source : undefined);
            if (source && (known.has(source) || Object.hasOwn(nativeSettings, source))) continue;
            pictures.push({where, src, version, source});
        }
    }
    inspect(sheet.directionsHtml, 'introduction');
    for (const [index, item] of sheet.questions.entries()) {
        if (!item.include) continue;
        for (const [which, form] of [item, ...(item.versions || [])].entries()) {
            const where = 'question ' + (index + 1) + (sheet.versionCount > 1 ? ' ' + String.fromCharCode(65 + which) : '');
            inspect(form.context, where, which);
            inspect(form.html, where, which, form.diagram);
        }
    }
    inspect(sheet.endingHtml, 'closing section');
    return pictures;
}

// Use the builder's switches, including for catalog pictures inside choices
// or instructions. A stock image always shows its catalog defaults. Only an
// applied rendering can reflect a change to those settings.
export async function checkWorksheetFigures(tools, sheet, version, privateFile = false, uses = new Map()) {
    // A private backup includes every version and excluded row. resolveMedia
    // retains each stock ID on its attachment, even for a group of pictures.
    // Verify the selected pictures whenever producing student-facing output.
    if (privateFile) return;
    async function inspect(html, where, diagram, masks) {
        if (!html?.includes('<img')) return;
        const images = fragment(html).querySelectorAll('img');
        for (const img of images) {
            const stock = stockImage(img.getAttribute('src'), sheet.figures);
            const source = stock || nativeSource(img) || (images.length === 1 && diagram?.source);
            if (!source) continue;
            const entry = illustration(source) ? null : await settings(tools, source);
            // The same source can be rasterized at different resolutions,
            // e.g. the stock and freshly edited copies of a native graph.
            const pins = img.parentElement ? answerPins(img.parentElement, where) : [];
            checkPictureUse(uses, 'source:' + (entry?.id || source), pins, masks, where);
            if (!entry?.needsStudentCopy(stock ? {} : diagram.params)) continue;
            const editable = images.length === 1 && (diagram?.source === entry.id || diagram?.source === source);
            const help = editable ? 'Edit the figure, use Hide answers and apply the changes, or leave it out.' :
                'Replace the picture with a student version before exporting.';
            throw new WorksheetFigureWarning(where + ' has answer labels enabled. ' + help);
        }
    }
    await inspect(sheet.directionsHtml, 'The introduction');
    for (const [index, item] of sheet.questions.entries()) {
        if (!item.include) continue;
        const forms = [item, ...(item.versions || [])];
        for (const [which, {diagram, html, context, masks}] of forms.entries()) {
            if (which !== version) continue;
            const where = 'Question ' + (index + 1) + (forms.length > 1 ? ' (version ' + String.fromCharCode(65 + which) + ')' : '');
            await inspect(context, where + ' directions');
            await inspect(html, where, diagram, masks);
        }
    }
    await inspect(sheet.endingHtml, 'The closing section');
}

export function figureActions({root, tools, node, field, button, run, parent, data, figures, where, update, change}) {
    if (!data.html.includes('<img')) return;
    const source = data.diagram?.source;
    const pins = data.html.includes('studio-answer-pin');
    if (!source && !pins) {
        // Flattened pictures can be reviewed without a live generator.
        const pictures = data.studentPictures || [data.diagram];
        for (const [index, picture] of pictures.entries()) {
            if (picture?.alt) node('p', 'Student description for picture ' + (index + 1) + ' — ' + picture.alt, parent);
        }
        return;
    }
    const content = fragment(data.html);
    if (!tools || content.querySelectorAll('img').length !== 1) return;
    const actions = node('div', null, parent);
    actions.className = 'ws-actions';
    if (source) button('Edit figure', actions, () => open(false));
    if (pins) button('Move numbered spaces', actions, () => open(true));
    const predefined = content.querySelector('img[class*="worksheet-"]');
    if (data.diagram && root.dataset.figureContract && !pins && !predefined) {
        const description = field(parent, 'Image description for students', data.diagram.alt || '', value => {
            data.diagram.alt = value;
            change();
        }, {rows: 2});
        description.maxLength = 500;
        description.placeholder = 'Describe visible information without giving the answer.';
    }

    async function open(positions) {
        const dialog = node('dialog', null, root);
        dialog.className = 'studio-figure-file studio-art ws-figure-dialog';
        const title = positions ? 'Move numbered spaces' : 'Edit worksheet figure';
        dialog.setAttribute('aria-label', title);
        const header = node('div', null, dialog);
        header.className = 'studio-section-heading';
        node('h2', title, header);
        button('Cancel', header, () => dialog.close());
        const info = node('p', 'Changes affect this worksheet version only. Check the image description, prompt and teacher key after editing.', dialog);
        const status = node('p', '', dialog);
        status.setAttribute('role', 'status');
        const showError = error => {
            status.className = 'studio-error';
            status.textContent = error.message;
            status.scrollIntoView({block: 'nearest'});
        };
        dialog.addEventListener('close', () => dialog.remove(), {once: true});
        dialog.showModal();
        const original = data.html;
        const pending = fragment(original);
        const image = pending.querySelector('img');
        if (!image || pending.querySelectorAll('img').length !== 1) {
            showError(new Error('This prompt no longer has one picture. Undo the edit to restore the original.'));
            return;
        }
        const display = node('div');
        editableContent(display, original, figures);
        const img = display.querySelector('img');
        const finish = async changes => {
            if (!dialog.open || !parent.isConnected || data.html !== original) return 'Question changed. The figure was kept.';
            const applied = await update({html: serialize(pending), ...changes}, dialog);
            if (!applied) return 'The figure was kept.';
            dialog.close();
            return 'Worksheet figure updated. Check the image description, printed result and teacher key.';
        };
        try {
            if (positions) {
                const frame = image.parentElement;
                const before = answerPins(frame, where);
                const parts = structuredClone(before).map(pin => ({pin}));
                if (!parts.length) throw new Error('Restore the numbered fields before moving them.');
                const board = node('div', null, dialog);
                board.className = 'studio-board';
                board.append(img);
                tools.answerPositions(board, img, parts, () => {}, null, () => {});
                const controls = node('div', null, dialog);
                controls.className = 'studio-actions';
                button('Apply positions', controls, () => run('Checking answer positions…', async () => {
                    const nodes = frame.querySelectorAll(':scope > .studio-answer-pin');
                    nodes.forEach((el, i) => {
                        el.style.left = parts[i].pin.x + '%';
                        el.style.top = parts[i].pin.y + '%';
                    });
                    try {
                        // A private project saved before masks were introduced
                        // can restore directly from Studio without file parsing.
                        return await finish({masks: data.masks?.length ? data.masks : before});
                    } catch (error) {
                        showError(error);
                        throw error;
                    }
                })).className = 'studio-primary';
                return;
            }
            const details = node('details', null, dialog);
            details.open = true;
            const recipe = structuredClone(data.diagram);
            const apply = async (src, params, preview) => {
                try {
                    if (!/^data:image\/(?:png;base64,|svg\+xml;charset=utf-8,)/.test(src)) throw new Error('The figure preview is unavailable.');
                    const figure = await picture(await (await fetch(src)).blob());
                    const id = await mediaId(figure);
                    image.setAttribute('src', '#stem-worksheet-figure-' + id);
                    image.removeAttribute('class');
                    const diagram = {source: recipe.source, params, alt: recipe.alt || ''};
                    if (recipe.source === 'native-wave' && (!recipe.alt || recipe.alt === waveDescription(recipe.params))) {
                        // A renamed axis invalidates the standard measurement units.
                        diagram.alt = Object.keys(params).some(k => /^\d+$/.test(k)) ? '' : waveDescription(params);
                    }
                    const message = await finish({diagram, id, figure});
                    preview.clear();
                    return message;
                } catch (error) {
                    showError(error);
                    throw error;
                }
            };
            if (illustration(source)) {
                const prepare = source === 'native-wave' ? positionWaveTicks : null;
                await tools.illustrationEditor(source, recipe, details, img, null, null, apply, prepare);
                return;
            }
            const entry = await settings(tools, source);
            if (!dialog.open) return;
            if (!entry || root.dataset.engine !== '1') {
                details.remove();
                info.textContent = entry ? 'The verSHion figure renderer is unavailable. The saved picture and settings are unchanged.' :
                    'This catalog has no editable settings for the saved picture. The original has been kept.';
                return;
            }
            recipe.source = entry.id;
            node('summary', 'Edit figure parameters', details);
            tools.parameterEditor(entry.id, recipe, details, img, {
                async applyToCopy(params, preview) {
                    let src;
                    try {
                        if (entry.needsStudentCopy(params)) throw new Error('Use Hide answers before applying this picture to a worksheet.');
                        src = await tools.previewImage(entry.id, params);
                    } catch (error) {
                        showError(error);
                        throw error;
                    }
                    // A student description of the old labels may now be a key.
                    const stock = stockImage(image.getAttribute('src'), figures);
                    if (hiddenFigureDetails(tools.studentEdits, entry.id, entry.params, stock ? {} : recipe.params, params)) {
                        recipe.alt = '';
                    }
                    return apply(src, params, preview);
                }
            });
        } catch (error) {
            showError(error);
        }
    }
}

function serialize(fragment) {
    const copy = document.createElement('div');
    copy.append(fragment.cloneNode(true));
    return copy.innerHTML;
}
