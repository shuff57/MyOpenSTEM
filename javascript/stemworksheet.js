import {numberedKeys, partCount, splitParts} from './stemworksheet-parts.js?v=7';
import {renderPages} from './stemworksheet-pages.js?v=12';
import {addBlankPlots} from './stemworksheet-plots.js?v=1';
import {worksheetNavigation} from './stemworksheet-navigation.js?v=1';
import {editableContent, editedHtml, paintWorksheetDrawings, resolveMedia} from './stemworksheet-media.js?v=10';
import {checkWorksheetFigures, figureActions, restoreWorksheetCovers, unverifiedPictures, WorksheetFigureWarning} from './stemworksheet-figures.js?v=12';

const issues = {
    interactive: 'This activity needs an interactive tool.',
    preview: 'This question could not be rendered completely.',
    review: 'This imported question still needs review in the draft.',
    figure: 'The original figure is unavailable.'
};
const spaces = {lines: 'Ruled lines', blank: 'Blank space', grid: 'Square grid'};
const id = () => Array.from(crypto.getRandomValues(new Uint8Array(8)), n => n.toString(16).padStart(2, '0')).join('');
const jsonFile = data => new Blob([JSON.stringify(data)], {type: 'application/json'});
const baseName = title => title.replace(/[^\p{L}\p{N} _-]/gu, '').trim().slice(0, 100) || 'Worksheet';
const formOf = (item, version) => version ? item.versions[version - 1] : item;
const blockedText = html => /class="[^"]*\bworksheet-(?:unsupported|missing-figure)\b/.test(html || '');
const needsPaper = item => item.issue || blockedText(item.context);
const pictureFields = {html: 'studentPictures', context: 'contextPictures',
    directionsHtml: 'directionsPictures', endingHtml: 'endingPictures'};
const shortText = item => {
    const template = document.createElement('template');
    template.innerHTML = item.html;
    return template.content.textContent.replace(/\s+/gu, ' ').trim().slice(0, 110) || item.title || 'Untitled question';
};

// Keep the native indices for unchanged parts, even while the teacher
// types in another part. Dropping one index from a JS array would write
// a null into JSON, so use a sparse object when only some parts remain.
function trackChoices(data, partLabel) {
    if (!data.choiceSets) return () => {};
    const sets = data.choiceSets;
    const keys = numberedKeys(data.key, partLabel, partCount(data));
    const count = partCount(data) || keys.length || 1;
    function lists() {
        const template = document.createElement('template');
        template.innerHTML = data.html;
        const root = template.content;
        const parts = count === 1 ? [root] : splitParts(root, count)?.parts;
        const options = node => Array.from(node.querySelectorAll('[role="group"] > ol, [role="group"] > ul'),
            list => list.outerHTML).join('');
        // Some native prompts group multiple parts in one table. They
        // have no reliable boundaries, so track their lists together.
        return parts ? parts.map(options) : Array(count).fill(options(root));
    }
    const original = lists();
    const key = data.key;
    return () => {
        const current = lists();
        const updated = numberedKeys(data.key, partLabel, count);
        const keep = Object.keys(sets).filter(i => original[i] && original[i] === current[i] &&
            (key === data.key || (keys[i] !== undefined && keys[i].trim() === updated[i]?.trim())));
        if (!keep.length) delete data.choiceSets;
        else if (keep.length === Object.keys(sets).length) data.choiceSets = sets;
        else data.choiceSets = Object.fromEntries(keep.map(i => [i, sets[i]]));
    };
}

// A pictured choice can have an empty caption, and two choices can even
// use identical pixels. Follow a complete permutation by editor occurrence.
// Never infer a new selection from similar captions or a partial move.
function trackPictureKey(editor, data, confirmed = false) {
    if (data.pictureKeyReview || !data.key || data.key === 'Teacher review') return;
    const lists = () => [...editor.querySelectorAll(':is([role="group"], [role="radiogroup"]) > :is(ol, ul)')];
    const initial = lists();
    const pictured = initial.some(list => list.querySelector('img'));
    if (!pictured && !confirmed) return;
    // Match the printed choice label, including the picture's position.
    // Never use descriptions or infer a selection from free-form key text.
    function plain(node) {
        if (node.nodeType === Node.TEXT_NODE) return node.data;
        if (node.nodeName === 'IMG') return ' [Figure] ';
        const space = /^(P|DIV|LI|TR|BR)$/.test(node.nodeName) ? ' ' : '';
        return Array.from(node.childNodes, plain).join('') + space;
    }
    const options = list => Array.from(list?.children || [], option => {
        const images = Array.from(option.querySelectorAll('img'), img => img.dataset.worksheetOccurrence);
        const label = plain(option).replace(/\s+/gu, ' ').trim();
        const caption = option.textContent.replace(/\s+/gu, ' ').trim();
        return {option, label, caption, pictured: !!images.length,
            images: JSON.stringify(images), id: JSON.stringify([images, label])};
    });
    if (partCount(data) > 1 || initial.length !== 1 ||
        initial[0].children.length < 2 || initial[0].children.length > 26) {
        // Never remap just one letter in a multipart or written answer.
        const snapshot = () => JSON.stringify(lists().filter(list => list.querySelector('img'))
            .map(list => options(list).map(item => item.id)));
        const original = snapshot();
        return () => {
            if (snapshot() !== original) data.pictureKeyReview = true;
            else delete data.pictureKeyReview;
        };
    }
    const multiple = initial[0].parentElement.getAttribute('role') === 'group';
    const before = options(initial[0]);
    // Keep the original captions through intermediate typing, saves and
    // reopens. Only complete moves change their order. Confirmation resets them.
    const original = data.pictureKeyCaptions ?? before.map(item => item.caption);
    const rows = data.key.split('\n').map(row => /^([A-Z]): (.+)$/.exec(row));
    const index = letter => letter.charCodeAt(0) - 65;
    const exact = rows.every(row => row && row[2] === before[index(row[1])]?.label);
    const letters = exact ? rows.map(row => row[1]).join('') : '';
    if (confirmed && multiple && exact && new Set(letters).size === rows.length) data.choiceSets = [[letters]];
    if (!pictured) return;
    const sets = data.choiceSets;
    const keyed = exact && original.length === before.length &&
        (multiple ? sets?.[0]?.length === 1 && sets[0][0] === letters : rows.length === 1);
    return () => {
        const current = lists();
        const after = options(current.length === 1 ? current[0] : null);
        const same = before.length === after.length;
        if (same && before.every((item, i) => item.id === after[i].id)) {
            if (sets) data.choiceSets = sets;
            delete data.pictureKeyReview;
            return;
        }
        const order = before.map(item => after.findIndex(candidate => candidate.id === item.id));
        // Text-only choices must move with their list items. Exchanging
        // their text in place does not establish which answer was intended.
        const permutation = same && !order.includes(-1) && new Set(order).size === before.length &&
            order.every((to, i) => before[i].pictured || before[i].option === after[to].option);
        // A single caption edit can update the generated key. Treat a
        // caption exchanged with another choice as an ambiguous picture edit.
        function sameChoice(i) {
            const old = before[i], next = after[i];
            if (old.id === next?.id) return true;
            if (!same || !next.label || old.option !== next.option || old.images !== next.images) return false;
            return before.every((item, j) => {
                if (j === i) return true;
                if (item.id !== after[j].id) return false;
                return !item.caption || (item.caption !== old.caption && item.caption !== next.caption);
            });
        }
        if (keyed && same && (permutation || rows.every(([, letter]) => sameChoice(index(letter))))) {
            const selected = rows.map(([, letter]) => permutation ? order[index(letter)] : index(letter));
            if (permutation) selected.sort((a, b) => a - b);
            const baseline = permutation ? after.map((_, i) => original[order.indexOf(i)]) : original;
            // Either half of a swap can pass through a blank or temporary
            // value. Check both directions against the original captions.
            const exchanged = selected.some(i => {
                const from = baseline[i], to = after[i].caption;
                return from !== to && after.some((item, j) =>
                    i !== j && ((from && from === item.caption) || (to && to === baseline[j])));
            });
            const moved = selected.map(i => String.fromCharCode(65 + i));
            const updated = selected.map((i, j) => moved[j] + ': ' + after[i].label).join('\n');
            if (!exchanged && updated.length <= 10000) {
                data.key = updated;
                if (multiple) data.choiceSets = [[moved.join('')]];
                if (baseline.some((text, i) => text !== after[i].caption)) data.pictureKeyCaptions = baseline;
                else delete data.pictureKeyCaptions;
                delete data.pictureKeyReview;
                return true;
            }
        }
        data.pictureKeyReview = true;
        delete data.choiceSets;
    };
}

function download(blob, name) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = name;
    document.body.append(a);
    a.click();
    a.remove();
    window.setTimeout(() => URL.revokeObjectURL(a.href), 30000);
}

function requireSize(data) {
    if (jsonFile(data).size > 2500000) throw new Error('This worksheet exceeds 2.5 MB. Use fewer versions, questions or images.');
}

export function worksheetStudio({root, byId, node, button, field, run, api, message, getDraft, busy, figureTools}) {
    let sheet = null, revision = 0, version = 0, saved = '', last = '';
    let ticket = 0, timer, typing, ready = false;
    const undo = [], redo = [];
    const panel = byId('worksheet');
    const viewport = byId('sheet-viewport');
    const status = byId('sheet-status');
    const list = byId('sheet-items');
    const directions = byId('sheet-directions');
    const richDirections = node('div');
    const closing = node('div');
    directions.parentElement.after(richDirections);
    list.after(closing);
    const previewState = byId('preview-state');
    const pictureNotice = node('div', null, byId('worksheet-tools'));
    const pictureLocations = node('p', '', pictureNotice);
    pictureLocations.className = 'ws-warning';
    pictureLocations.setAttribute('role', 'status');
    const reviewed = new Set();
    let pictureSources, shown = [], library, loadingLibrary = false;
    const picturesChecked = field(pictureNotice, 'I checked these pictures for visible answers.', false, checked => {
        for (const picture of shown) {
            if (checked) reviewed.add(picture.version);
            else reviewed.delete(picture.version);
        }
        refresh(0);
    }, {type: 'checkbox'});
    const reviewNext = button('', pictureNotice, () => {
        const selector = byId('sheet-version');
        selector.value = reviewNext.dataset.version;
        selector.onchange();
        selector.focus();
    });
    pictureNotice.hidden = true;
    const inspect = button('Open preview to check pictures', pictureNotice, () => navigation.previewQuestion());
    inspect.hidden = true;
    const navigation = worksheetNavigation({
        byId, node, button, edit: editQuestion,
        visibility(visible) {
            inspect.hidden = visible || !shown.length;
            if (visible && ready) picturesChecked.disabled = false;
        }
    });
    const matchingNotice = node('p', 'Older verSHion releases can omit matching directions and put choices in answer order. Print from Studio unless verSHion supports MyOpenSTEM worksheet layout.');
    matchingNotice.className = 'ws-warning';
    matchingNotice.id = 'studio-matching-notice';
    byId('vershion').parentElement.before(matchingNotice);
    const action = (label, fn) => run(label, fn, sheet ? 'sheet-feedback' : 'message');
    const clearFeedback = () => {
        byId('sheet-feedback').textContent = byId('sheet-update').textContent = '';
    };
    const dirty = () => sheet && last !== saved;
    panel.addEventListener('focusout', () => { typing = null; });
    const record = (stack, snapshot, which = version, reverse = version) => {
        stack.push({snapshot, version: which, reverse});
        while (stack.length > 25 || stack.reduce((n, s) => n + s.snapshot.length, 0) > 10000000) stack.shift();
    };
    const remember = (previousVersion = version) => {
        const snapshot = JSON.stringify(sheet);
        if (last && snapshot !== last) {
            clearFeedback();
            const active = document.activeElement;
            const editing = active?.matches('input:not([type=checkbox]),textarea,[contenteditable=true]');
            redo.length = 0;
            if (!editing || active !== typing) record(undo, last, previousVersion);
            typing = editing ? active : null;
        }
        last = snapshot;
        status.textContent = dirty() ? 'Unsaved changes' : revision ? 'Saved' : '';
        byId('undo').disabled = !undo.length;
        byId('redo').disabled = !redo.length;
    };

    async function output(target, which = version, imageUses = new Map(), previewOnly = false) {
        const format = target === 'key-docx' ? 'key' : target;
        if (!previewOnly && format !== 'json' && format !== 'key' && unverifiedPictures(sheet, library).some(picture =>
            (picture.version === null || picture.version === which) && !reviewed.has(picture.version))) {
            throw new WorksheetFigureWarning('Check the pictures in the student preview before exporting.');
        }
        const body = {worksheet: sheet, output: format, version: which};
        if (format === 'vershion') body.reviewPictureChoices = true;
        requireSize(body);
        if (figureTools && format !== 'key') await checkWorksheetFigures(figureTools, sheet, which, format === 'json', imageUses);
        const {worksheet} = await api('checkWorksheet', body);
        if (!worksheet?.questions) throw new Error('Could not verify this worksheet.');
        // The Word key uses only text, math and scores. A missing prompt
        // image must not prevent a teacher from downloading the answers.
        if (target === 'key-docx') return worksheet;
        return resolveMedia(worksheet, format === 'json' || format === 'vershion', format === 'vershion', imageUses);
    }

    async function preview(request) {
        let stage;
        try {
            const project = await output('print', version, new Map(), true);
            if (request !== ticket || panel.hidden) return;
            stage = node('div', null, viewport);
            stage.className = 'ws-stage';
            const iframe = node('iframe', null, stage);
            iframe.title = 'Paginated student worksheet';
            iframe.width = 816;
            iframe.height = 1056;
            await renderPages(iframe.contentDocument, [project], root.dataset.root);
            if (request !== ticket || panel.hidden) return;
            navigation.attach(iframe, sheet.questions);
            previewState.textContent = '';
            ready = true;
            picturesChecked.disabled = !navigation.visible();
            stage = null;
        } catch (error) {
            if (request !== ticket) return;
            previewState.textContent = error.message;
            if (error instanceof WorksheetFigureWarning) {
                for (const name of ['print', 'docx', 'vershion']) byId(name).disabled = true;
            }
            navigation.clear();
        } finally {
            stage?.remove();
        }
    }

    function refresh(delay = 240) {
        const request = ++ticket;
        clearTimeout(timer);
        ready = false;
        if (!sheet || panel.hidden) return;
        const selected = sheet.questions.filter(q => q.include);
        updateOutline();
        matchingNotice.hidden = !selected.some(item => /\bmatchans\b/.test(formOf(item, version).html));
        if (matchingNotice.hidden) byId('vershion').removeAttribute('aria-describedby');
        else byId('vershion').setAttribute('aria-describedby', matchingNotice.id);
        const problems = selected.filter(q => [q, ...(q.versions || [])].some(needsPaper));
        const instructions = blockedText(sheet.directionsHtml) || blockedText(sheet.endingHtml);
        const issue = byId('sheet-issues');
        issue.hidden = !problems.length;
        issue.textContent = problems.length ? problems.length + (problems.length === 1 ? ' question needs' : ' questions need') +
            ' a paper version. Open each flagged item to replace it or uncheck it.' : '';
        const all = byId('all-items');
        all.checked = selected.length > 0 && selected.length === sheet.questions.length;
        all.indeterminate = selected.length > 0 && !all.checked;
        byId('sheet-count').textContent = selected.length + ' of ' + sheet.questions.length + ' selected';
        const blocked = !selected.length || problems.length || !sheet.title.trim() || instructions;
        for (const name of ['print', 'key', 'key-docx', 'docx', 'vershion']) byId(name).disabled = !!blocked;
        // Keep the student preview available for inspection. This check is
        // local to the open file and is never saved as a review decision.
        const unknown = unverifiedPictures(sheet, library);
        if (!library && !loadingLibrary && figureTools && unknown.some(picture => picture.source)) {
            // Start conservatively. Reclassify only after the matching
            // catalog is available. The preview reports any load failure.
            loadingLibrary = true;
            figureTools.load().then(catalog => {
                library = catalog;
                refresh(0);
            }, () => { loadingLibrary = false; });
        }
        const sources = JSON.stringify(unknown);
        if (pictureSources !== sources) {
            pictureSources = sources;
            reviewed.clear();
        }
        // A check covers only the visible version and shared directions.
        // Never let someone confirm unseen versions from the first preview.
        shown = unknown.filter(picture => picture.version === null || picture.version === version);
        inspect.hidden = !shown.length || navigation.visible();
        const other = byId('sheet-all-versions').checked && unknown.find(picture =>
            picture.version !== null && picture.version !== version && !reviewed.has(picture.version));
        pictureNotice.hidden = !shown.length && !other;
        picturesChecked.parentElement.hidden = !shown.length;
        picturesChecked.checked = !!shown.length && shown.every(picture => reviewed.has(picture.version));
        picturesChecked.disabled = true; // Wait for this version's preview.
        const locations = [...new Set(shown.map(picture => picture.where))];
        const caution = locations.length ? 'Check the pictures and their student descriptions for answers in ' + locations.join(', ') + '.' : '';
        pictureLocations.textContent = [caution, other ? 'Review each version before printing all versions.' : ''].filter(Boolean).join(' ');
        reviewNext.hidden = !other;
        if (other) {
            reviewNext.textContent = 'Review version ' + String.fromCharCode(65 + other.version);
            reviewNext.dataset.version = other.version;
            byId('print').disabled = true;
        }
        if (shown.length && !picturesChecked.checked) {
            for (const name of ['print', 'docx', 'vershion']) byId(name).disabled = true;
        }
        if (blocked) {
            navigation.clear();
            previewState.textContent = instructions ? 'Replace the flagged directions to preview and print.' :
                !sheet.title.trim() ? 'Enter a worksheet title.' :
                !selected.length ? 'Select at least one question.' : 'Resolve the flagged items to preview and print.';
            return;
        }
        viewport.setAttribute('aria-busy', 'true');
        byId('edit-on-page').hidden = true;
        previewState.textContent = 'Updating pages…';
        timer = setTimeout(() => preview(request), delay);
    }

    function change(rebuild = false) {
        remember();
        if (rebuild) render();
        else refresh();
    }

    function setProject(project, fromServer = false) {
        const previousVersion = version;
        if (project) restoreWorksheetCovers(project);
        sheet = project;
        reviewed.clear();
        navigation.reset();
        version = 0;
        typing = null;
        if (fromServer) {
            undo.length = redo.length = 0;
            saved = last = project ? JSON.stringify(project) : '';
        }
        byId('sheet-start').open = !project;
        if (project) remember(previousVersion);
        render();
    }

    function updateOutline() {
        // Printed ordinals skip excluded rows. Row controls continue to use
        // the editor order so an excluded item can still be moved or restored.
        let printed = 0, first;
        sheet.questions.forEach((item, index) => {
            const row = list.children[index];
            const number = row.querySelector('.ws-number');
            const value = item.include ? 'Question ' + (++printed) : 'Not printed';
            if (number.textContent !== value) {
                number.textContent = value;
                row.querySelector('.ws-location').textContent = '';
            }
            const forms = [item, ...(item.versions || [])];
            const pending = forms.flatMap((form, i) => form.pictureKeyReview ? [i] : []);
            const flag = row.querySelector('.ws-key-flag');
            const letters = pending.map(i => String.fromCharCode(65 + i)).join(', ');
            flag.hidden = !pending.length;
            flag.textContent = 'Review picture answer' + (sheet.versionCount > 1 ? ' · ' + letters : '');
            if (item.include && pending.length && (!first || (first.which !== version && pending.includes(version)))) {
                first = {id: item.id, number: printed, which: pending.includes(version) ? version : pending[0]};
            }
            const preview = row.querySelector('.ws-see');
            if (preview) preview.hidden = !item.include;
        });
        const check = byId('review-key');
        check.hidden = !first;
        if (first) {
            const letter = sheet.versionCount > 1 ? ', version ' + String.fromCharCode(65 + first.which) : '';
            check.textContent = 'Review the picture answer for question ' + first.number + letter;
            check.onclick = () => {
                if (first.which !== version) {
                    const selector = byId('sheet-version');
                    selector.value = first.which;
                    selector.onchange();
                }
                editQuestion(first.id, true);
            };
        } else check.onclick = null;
        const suffix = sheet.versionCount > 1 ? ' · ' + String.fromCharCode(65 + version) : '';
        byId('vershion').textContent = 'verSHion package' + suffix;
        byId('docx').textContent = 'Student DOCX' + suffix;
        byId('key-docx').textContent = 'Teacher key DOCX' + suffix;
    }

    function editQuestion(id, review = false) {
        const row = list.children[sheet.questions.findIndex(q => q.id === id)];
        if (!row) return false;
        navigation.editView();
        const title = row.querySelector('.ws-item-name');
        if (title.getAttribute('aria-expanded') !== 'true') title.click();
        navigation.focusQuestion(id);
        const answer = row.querySelector('.ws-answer');
        if (answer && review) answer.open = true;
        const target = review && answer ? answer.querySelector('textarea') : title;
        target.focus({preventScroll: true});
        target.scrollIntoView({block: review ? 'center' : 'start'});
        return true;
    }

    function focusRow(index, delta) {
        const row = list.children[index];
        const arrows = row?.querySelectorAll('.ws-move');
        const move = delta && arrows?.[delta < 0 ? 0 : 1];
        const target = move ? (move.disabled ? row.querySelector('.ws-move:enabled') : move) : row?.querySelector('.ws-item-name');
        (target || byId('undo')).focus();
    }

    function move(index, to, delta) {
        if (to === index || to < 0 || to >= sheet.questions.length) return;
        sheet.questions.splice(to, 0, sheet.questions.splice(index, 1)[0]);
        change(true);
        focusRow(to, delta);
        navigation.focusQuestion(sheet.questions[to].id);
        byId('sheet-update').textContent = 'Moved question ' + (index + 1) + ' to position ' + (to + 1) + ' of ' + sheet.questions.length + '.';
    }

    function reorder(row, index, handle) {
        handle.draggable = true;
        handle.ondragstart = event => {
            event.dataTransfer.setData('application/x-myopenstem-question', sheet.questions[index].id);
            event.dataTransfer.effectAllowed = 'move';
        };
        row.ondragover = event => {
            if (!event.dataTransfer.types.includes('application/x-myopenstem-question')) return;
            event.preventDefault();
            const rect = row.getBoundingClientRect();
            row.classList.toggle('ws-after', event.clientY > rect.top + rect.height / 2);
            row.classList.add('ws-drop');
        };
        row.ondragleave = () => row.classList.remove('ws-drop');
        row.ondrop = event => {
            event.preventDefault();
            row.classList.remove('ws-drop');
            const from = sheet.questions.findIndex(i => i.id === event.dataTransfer.getData('application/x-myopenstem-question'));
            const gap = index + Number(row.classList.contains('ws-after'));
            if (from >= 0) move(from, gap - Number(from < gap));
        };
    }

    function spacing(parent, target, apply) {
        const kind = field(parent, 'Response space', target.space, value => { target.space = value; apply(); }, {choices: spaces});
        const lines = field(parent, 'Lines', target.lines, value => {
            if (lines.validity.valid && value !== '') {
                target.lines = Number(value);
                apply();
            }
        }, {type: 'number', max: 20, step: '1'});
        kind.parentElement.className = 'ws-space';
        lines.required = true;
        lines.onchange = () => { if (!lines.reportValidity()) lines.value = target.lines; };
    }

    function editPrompt(parent, data, property, label, onChange) {
        const title = node('div', label, parent);
        title.className = 'ws-field-label';
        const editable = node('div', null, parent);
        editable.className = 'studio-editable';
        editable.contentEditable = 'true';
        editable.setAttribute('role', 'textbox');
        editable.setAttribute('aria-label', label);
        editable.setAttribute('aria-multiline', 'true');
        editableContent(editable, data[property], sheet.figures);
        // A content ID cannot distinguish identical images in two choices.
        // Keep the original occurrence on each editor node through moves and
        // native undo. Neither this index nor the data URL goes into the file.
        const pictureField = pictureFields[property];
        const original = data[pictureField];
        const images = editable.querySelectorAll('img');
        images.forEach((img, i) => img.dataset.worksheetOccurrence = i);
        // A standalone embedded picture may have no student description.
        // Only the teacher supplies it. Never copy the source's own label.
        const image = images.length === 1 ? images[0] : null;
        const asset = image?.dataset.worksheetFigure;
        if (property === 'html' && asset && !sheet.figures[asset]?.stock && !data.diagram?.source && !data.masks &&
            !image.matches('[class*="worksheet-"]') && !original?.[0]?.answerSpaces &&
            !editable.contains(image.closest('li, [role=group], [role=radiogroup], .studio-diagram'))) {
            const entry = {asset, alt: data.diagram?.alt || '', ...original?.[0]};
            const description = field(parent, 'Student description for this picture', entry.alt || '', value => {
                entry.alt = value.trim();
                syncDescription();
                data.html = editedHtml(editable);
                change();
            }, {rows: 2});
            description.maxLength = 500;
            description.placeholder = 'Describe the visible information without giving away the answer.';
            function syncDescription() {
                const current = editable.querySelector('img');
                const same = current?.dataset.worksheetFigure === asset;
                description.parentElement.hidden = !same;
                // Once edited, migrate a source-less upload's old description
                // to the same position-bound record used by imported pictures.
                delete data.diagram;
                if (same && entry.alt) data[pictureField] = [{...entry}];
                else delete data[pictureField];
                if (same) {
                    current.alt = entry.alt || 'Figure';
                    current.toggleAttribute('data-student-description', !!entry.alt);
                }
            }
            editable.addEventListener('input', syncDescription);
        } else if (original?.length) {
            const labels = node('div', null, parent);
            const describe = pictures => {
                labels.replaceChildren();
                for (const [i, picture] of pictures.entries()) {
                    if (picture?.alt) node('p', 'Student description for picture ' + (i + 1) + ' — ' + picture.alt, labels);
                }
            };
            describe(original);
            if (images.length === original.length) {
                editable.addEventListener('input', () => {
                    const pictures = Array.from(editable.querySelectorAll('img'), img => original[img.dataset.worksheetOccurrence]);
                    if (pictures.length) data[pictureField] = pictures;
                    else delete data[pictureField];
                    describe(pictures);
                });
            }
        } else if (property === 'html' && image && !data.diagram?.source && data.diagram?.alt) {
            node('p', 'Student description for picture 1 — ' + data.diagram.alt, parent);
        }
        editable.onpaste = event => {
            event.preventDefault();
            document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
        };
        editable.ondrop = event => event.preventDefault();
        editable.oninput = () => {
            data[property] = editedHtml(editable);
            onChange(editable);
        };
        return editable;
    }

    function editDirections(parent, data, property, label) {
        const update = element => {
            if (property === 'directionsHtml') data.directions = element.innerText.trim();
            change();
        };
        if (!blockedText(data[property])) {
            editPrompt(parent, data, property, label, update);
            return;
        }
        node('p', label + ' need a printable replacement. The original contains unavailable or interactive content.',
            parent).className = 'ws-warning';
        const input = field(parent, 'Paper directions', '', () => {}, {rows: 3});
        button('Use paper directions', parent, () => {
            if (!input.value.trim()) return input.focus();
            data[property] = node('p', input.value).outerHTML.replaceAll('\n', '<br>');
            delete data[pictureFields[property]];
            if (property === 'directionsHtml') data.directions = input.value;
            change(true);
        });
    }

    async function updatePicture(index, {id, figure, ...changes}, dialog) {
        const original = last;
        const which = version;
        const copy = structuredClone(sheet);
        const updated = formOf(copy.questions[index], which);
        Object.assign(updated, changes);
        if (figure) {
            copy.figures ??= {};
            copy.figures[id] = figure;
            // Replacing a large picture should not require room for both
            // copies. Keep an attachment still used by any other position.
            const references = JSON.stringify({...copy, figures: null});
            for (const key of Object.keys(copy.figures)) {
                if (!references.includes('#stem-worksheet-figure-' + key)) delete copy.figures[key];
            }
        }
        const body = {worksheet: copy, output: 'json'};
        requireSize(body);
        const {worksheet} = await api('checkWorksheet', body);
        const current = formOf(worksheet.questions[index], which);
        if (current.issue) throw new Error('The updated figure cannot be printed. The previous figure is unchanged.');
        if (current.html.includes('studio-answer-pin')) {
            await resolveMedia({questions: [{html: current.html}], figures: worksheet.figures});
        }
        if (!dialog.open || version !== which || last !== original) return false;
        sheet = worksheet;
        change(true);
        requestAnimationFrame(() => list.children[index]?.querySelector('.ws-item-name')?.focus({preventScroll: true}));
        return true;
    }

    function itemControls(parent, item, index, label) {
        const data = formOf(item, version);
        const preview = button('Show on page', parent, () => navigation.previewQuestion(item.id));
        preview.className = 'ws-see';
        preview.hidden = !item.include;
        const fields = node('div', null, parent);
        fields.className = 'ws-fields';
        spacing(fields, item, () => change());
        field(parent, 'Start on a new page', item.pageBreak, checked => {
            item.pageBreak = checked;
            change();
        }, {type: 'checkbox'});
        field(parent, 'Printed heading (optional)', item.heading, value => {
            item.heading = value;
            change();
        }).maxLength = 254;
        if (sheet.versionCount > 1) node('small', 'Text and key below apply to version ' + String.fromCharCode(65 + version) + ' only.', parent);
        if (data.context) editDirections(parent, data, 'context', 'Shared directions');
        if (data.issue) {
            const warning = node('p', issues[data.issue] + ' Leave it out or write a complete paper replacement here.', parent);
            warning.className = 'ws-warning';
            let text = '';
            const replacement = field(parent, 'Paper replacement', '', value => { text = value.trim(); }, {rows: 4});
            button('Use replacement', parent, () => {
                if (!text) return replacement.focus();
                const p = node('p', text);
                data.html = p.outerHTML.replaceAll('\n', '<br>');
                data.key = '';
                delete data.choiceSets;
                delete data.pictureKeyReview;
                delete data.pictureKeyCaptions;
                delete data.wholeScoreParts;
                data.issue = '';
                delete data.diagram;
                delete data.studentPictures;
                item.lines ||= 2;
                change(true);
            });
        } else {
            let checkChoices, checkPictureKey;
            const editor = editPrompt(parent, data, 'html', 'Question text', () => {
                checkChoices();
                // Refresh the current order without replacing the original captions.
                if (checkPictureKey?.()) trackOrder();
                if (answerText.value !== data.key) answerText.value = data.key;
                showReview();
                label.textContent = shortText(data);
                change();
            });
            function trackOrder(confirmed = false) {
                checkPictureKey = trackPictureKey(editor, data, confirmed);
                checkChoices = trackChoices(data, root.dataset.worksheetPartLabel);
            }
            trackOrder();
            figureActions({root, tools: figureTools, node, field, button, run, parent, data, figures: sheet.figures,
                where: 'question ' + (index + 1), change, update: (changes, dialog) => updatePicture(index, changes, dialog)});
            const answer = node('details', null, parent);
            answer.className = 'ws-answer';
            node('summary', 'Teacher key', answer);
            const answerText = field(answer, 'Answer for this version', data.key, value => {
                data.key = value;
                checkChoices();
                checkPictureKey = trackPictureKey(editor, data);
                remember();
            }, {rows: 3});
            answerText.maxLength = 10000;
            let review;
            function showReview() {
                if (!data.pictureKeyReview) {
                    review?.remove();
                    review = null;
                } else if (!review) {
                    answer.open = true;
                    review = node('div', null, answer);
                    node('p', 'Picture choices changed. Check the answer letters against the current choices.', review).className = 'ws-warning';
                    button('Confirm answer for these choices', review, () => {
                        delete data.pictureKeyReview;
                        delete data.pictureKeyCaptions;
                        trackOrder(true);
                        showReview();
                        change();
                    });
                }
            }
            showReview();
        }
        const actions = node('div', null, parent);
        actions.className = 'ws-actions';
        button('Duplicate', actions, () => {
            sheet.questions.splice(index + 1, 0, {...structuredClone(item), id: id()});
            change(true);
            focusRow(index + 1);
            navigation.focusQuestion(sheet.questions[index + 1].id);
            byId('sheet-update').textContent = 'Copied to position ' + (index + 2) + '.';
        }).disabled = sheet.questions.length >= 150;
        button('Remove', actions, () => {
            sheet.questions.splice(index, 1);
            change(true);
            focusRow(Math.min(index, sheet.questions.length - 1));
            byId('sheet-update').textContent = 'Removed question ' + (index + 1) + '. Undo to restore it.';
        });
    }

    function render() {
        byId('desk').hidden = byId('worksheet-tools').hidden = byId('sheet-bar').hidden = !sheet;
        byId('sheet-empty').hidden = !!sheet;
        byId('load-sheet').classList.toggle('studio-primary', !sheet);
        byId('load-sheet').textContent = sheet ? 'Reload questions' : 'Load questions';
        if (!sheet) return;
        byId('sheet-title').value = sheet.title;
        directions.value = sheet.directions;
        directions.parentElement.hidden = !!sheet.directionsHtml;
        richDirections.replaceChildren();
        closing.replaceChildren();
        if (sheet.directionsHtml) editDirections(richDirections, sheet, 'directionsHtml', 'Directions');
        if (sheet.endingHtml) editDirections(closing, sheet, 'endingHtml', 'Closing directions');
        byId('sheet-versions').hidden = sheet.versionCount <= 1;
        const selector = byId('sheet-version');
        selector.replaceChildren();
        for (let i = 0; i < sheet.versionCount; i++) node('option', 'Version ' + String.fromCharCode(65 + i), selector).value = i;
        selector.value = version;
        const open = new Set(Array.from(list.querySelectorAll('.ws-item-name[aria-expanded=true]'), el => el.dataset.id));
        list.replaceChildren();
        sheet.questions.forEach((item, index) => {
            const data = formOf(item, version);
            const row = node('li', null, list);
            row.className = 'ws-item';
            const head = node('div', null, row);
            head.className = 'ws-item-head';
            const include = node('label', null, head);
            include.className = 'ws-include';
            const select = node('input', null, include);
            select.type = 'checkbox';
            select.setAttribute('aria-label', 'Include item ' + (index + 1));
            select.checked = item.include;
            select.onchange = () => { item.include = select.checked; change(); };
            const info = node('div', null, head);
            const place = node('small', null, info);
            place.id = 'ws-place-' + item.id;
            select.setAttribute('aria-describedby', place.id);
            node('span', '', place).className = 'ws-number';
            node('span', '', place).className = 'ws-location';
            const title = button(shortText(data), info, () => {
                expand(details.hidden);
                if (!details.hidden) navigation.focusQuestion(item.id);
            });
            title.className = 'ws-item-name';
            title.setAttribute('aria-describedby', place.id);
            title.dataset.id = item.id;
            title.setAttribute('aria-expanded', 'false');
            const unresolved = [item, ...(item.versions || [])].findIndex(needsPaper);
            const subtitle = unresolved >= 0 ? 'Needs paper version' + (sheet.versionCount > 1 ? ' · ' + String.fromCharCode(65 + unresolved) : '') :
                data.points + (data.points === 1 ? ' pt' : ' pts');
            node('small', subtitle, info).className = unresolved >= 0 ? 'ws-warning' : '';
            node('small', '', info).className = 'ws-key-flag ws-warning';
            reorder(row, index, title);
            for (const [direction, delta] of [['up', -1], ['down', 1]]) {
                const arrow = button(delta < 0 ? '↑' : '↓', head, () => move(index, index + delta, delta));
                arrow.className = 'ws-move';
                arrow.title = 'Move item ' + (index + 1) + ' ' + direction;
                arrow.setAttribute('aria-describedby', place.id);
                arrow.setAttribute('aria-label', arrow.title);
                arrow.disabled = index + delta < 0 || index + delta >= sheet.questions.length;
            }
            const details = node('div', null, row);
            details.className = 'ws-options';
            details.id = 'ws-edit-' + item.id;
            details.hidden = true;
            title.setAttribute('aria-controls', details.id);
            function expand(show) {
                details.hidden = !show;
                title.setAttribute('aria-expanded', String(show));
                if (show && !details.childElementCount) itemControls(details, item, index, title);
            }
            if (open.has(item.id)) expand(true);
        });
        refresh(0);
    }

    const bulk = {space: 'lines', lines: 2};
    spacing(byId('sheet-spacing'), bulk, () => {});
    button('Apply', byId('sheet-spacing'), () => {
        for (const item of sheet.questions) if (item.include) Object.assign(item, bulk);
        change(true);
    });

    const replace = () => !sheet || window.confirm('Replace this worksheet in the editor? You can undo this until you leave the page. Your online assignment stays unchanged.');
    byId('load-sheet').onclick = () => {
        if (!replace()) return;
        action('Preparing worksheet questions…', async () => {
            const source = byId('sheet-source').value;
            const count = Number(byId('version-count').value);
            const draft = source === 'draft' ? getDraft() : undefined;
            if (draft && !draft.questions.length) throw new Error('Add a question to the draft first.');
            const {worksheet, drawings, blankPlots} = await api('worksheetSource',
                {source, draft, versionCount: count, drawings: 1, checkPlotLabels: true, blankPlots: true});
            // The server already validated the ordinary, held worksheet.
            // A failure while enhancing it must not cost the other questions.
            let project = worksheet;
            if (drawings?.length) {
                try {
                    const painted = await paintWorksheetDrawings(worksheet, drawings);
                    if (painted !== worksheet) {
                        const checked = await api('checkWorksheet', {worksheet: painted, output: 'json'});
                        if (!checked.worksheet?.questions) throw new Error('Missing worksheet');
                        requireSize(checked.worksheet);
                        project = checked.worksheet;
                    }
                } catch {
                    // Keep the original warnings for paper replacements.
                }
            }
            const notices = [];
            if (drawings?.length && project === worksheet) {
                notices.push('Drawings could not be verified. Review the flagged questions before printing.');
            }
            if (blankPlots?.length) {
                // Keep already verified drawings if a paper scale does not fit.
                let missing = blankPlots;
                try {
                    const result = await addBlankPlots(project, blankPlots);
                    if (result.added) {
                        requireSize({worksheet: result.sheet, output: 'json'});
                        const checked = await api('checkWorksheet', {worksheet: result.sheet, output: 'json'});
                        if (!checked.worksheet?.questions) throw new Error('Missing worksheet');
                        requireSize(checked.worksheet);
                        project = checked.worksheet;
                        notices.push('Blank graphs added. Check the scales and edit any on-screen directions for paper.');
                    }
                    missing = result.skipped;
                } catch {
                    // The original fields are intact. Name the positions needing review.
                }
                if (missing.length) {
                    const labels = missing.map(({slot, version}) => (slot + 1) +
                        (count > 1 ? String.fromCharCode(65 + version) : ''));
                    notices.push('Check the graphs or activities for ' + labels.join(', ') + '. Add missing figures or readings before printing.');
                }
            }
            requireSize(project);
            setProject(project);
            if (notices.length) return 'Questions loaded. ' + notices.join(' ');
            return 'Questions loaded. Uncheck any to leave out. Select a prompt to edit its text and response space.';
        });
    };
    byId('open-sheet').onclick = () => byId('import').click();
    byId('import').onchange = event => {
        const [file] = event.target.files;
        event.target.value = '';
        if (!file || !replace()) return;
        action('Opening the worksheet…', async () => {
            if (file.size > 2500000) throw new Error('Choose a worksheet file of up to 2.5 MB.');
            let body;
            try { body = JSON.parse(await file.text()); }
            catch { throw new Error('Choose a MyOpenSTEM worksheet or a verSHion package in JSON format.'); }
            const {worksheet} = await api('openWorksheet', body);
            setProject(worksheet);
            return 'Opened a private worksheet copy. Save to keep it here.';
        });
    };
    byId('sheet-title').oninput = event => { sheet.title = event.target.value; change(); };
    byId('sheet-directions').oninput = event => {
        sheet.directions = event.target.value;
        sheet.directionsHtml = '';
        delete sheet.directionsPictures;
        change();
    };
    byId('all-items').onchange = event => {
        for (const item of sheet.questions) item.include = event.target.checked;
        change(true);
    };
    byId('sheet-all-versions').onchange = () => refresh(0);
    byId('sheet-version').onchange = () => {
        version = Number(byId('sheet-version').value);
        navigation.reset(true);
        render();
    };
    function restoreHistory(from, to) {
        if (!from.length) return;
        const button = document.activeElement;
        const previous = from.pop();
        record(to, last, previous.reverse, previous.version);
        reviewed.clear();
        sheet = JSON.parse(previous.snapshot);
        version = Math.min(previous.version, sheet.versionCount - 1);
        last = previous.snapshot;
        clearFeedback();
        typing = null;
        remember();
        render();
        if (button.disabled) byId(to === redo ? 'redo' : 'undo').focus({preventScroll: true});
    }
    byId('undo').onclick = () => restoreHistory(undo, redo);
    byId('redo').onclick = () => restoreHistory(redo, undo);
    byId('save-sheet').onclick = () => action('Saving your private worksheet…', async () => {
        const body = {worksheet: sheet, revision};
        requireSize(body);
        const {saved: result} = await api('saveWorksheet', body);
        revision = result.revision;
        sheet = result.document;
        last = saved = JSON.stringify(sheet);
        remember();
        render();
        return 'Worksheet saved for this assessment.';
    });
    for (const name of ['download', 'docx', 'key-docx', 'vershion']) {
        byId(name).onclick = () => action('Preparing your file…', async () => {
            const format = name === 'download' ? 'json' : name;
            const project = await output(format);
            const fileName = baseName(project.title) + (project.label ? ' - ' + project.label : '');
            if (format === 'docx') {
                const {studentWord} = await import('./stemworksheet-word.js?v=14');
                download(await studentWord(project, root.dataset.root), fileName + ' - Student.docx');
                return 'Student Word file downloaded. Check page flow in Word before printing.';
            }
            if (format === 'key-docx') {
                const {teacherWord} = await import('./stemworksheet-word.js?v=14');
                download(await teacherWord(project, root.dataset.root), fileName + ' - TEACHER KEY.docx');
                return 'Teacher Word key downloaded. Keep it private and check the answers before use.';
            }
            if (format === 'json') {
                const file = {format: 'myopenstem/worksheet', version: 2, worksheet: project};
                requireSize(file);
                // Local images became attachments after the first validation.
                // Check the exact package with the reader, including its image
                // count, combined base64 budget and rewritten prompt lengths.
                await api('openWorksheet', file);
                download(jsonFile(file), fileName + ' - TEACHER.worksheet.json');
                return 'Editable teacher worksheet downloaded. Keep it private.';
            }
            const {vershionPackage} = await import('./stemstudio-vershion.js?v=29');
            const {file, notes} = await vershionPackage(project, root.dataset.worksheetPartLabel, message => window.confirm(message));
            requireSize(file);
            download(jsonFile(file), fileName + ' - TEACHER.parrot.json');
            return ['Teacher package downloaded.', ...notes].join(' ');
        });
    }
    for (const format of ['print', 'key']) {
        byId(format).onclick = () => {
            if (busy()) return;
            const popup = window.open('', '_blank');
            if (!popup) return message('Allow popups to open the print view.', true, 'sheet-feedback');
            popup.opener = null;
            popup.document.body.textContent = 'Preparing pages…';
            action('Preparing the print view…', async () => {
                try {
                    const all = sheet.versionCount > 1 && byId('sheet-all-versions').checked;
                    const sheets = [];
                    if (all) {
                        const imageUses = new Map();
                        for (let i = 0; i < sheet.versionCount; i++) sheets.push(await output(format, i, imageUses));
                    } else sheets.push(await output(format));
                    await renderPages(popup.document, sheets, root.dataset.root, {key: format === 'key', popup: true});
                    return format === 'key' ? 'Separate teacher key opened.' : 'Student print view opened.';
                } catch (error) {
                    popup.close();
                    throw error;
                }
            });
        };
    }

    new MutationObserver(() => refresh(0)).observe(panel, {attributes: true, attributeFilter: ['hidden']});
    window.addEventListener('beforeunload', event => {
        if (dirty()) { event.preventDefault(); event.returnValue = ''; }
    });
    return {
        restore({document, revision: rev}) {
            revision = rev;
            if (document && !document.versionCount) {
                // Version 1 used internal question descriptions as print titles.
                // Leave them in the private editor until a teacher adds a heading.
                document.versionCount = 1;
                for (const q of document.questions) Object.assign(q, {include: true, space: 'lines', heading: '', context: ''});
            }
            setProject(document, true);
        }
    };
}
