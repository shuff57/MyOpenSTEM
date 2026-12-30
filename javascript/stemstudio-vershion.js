import {addChoiceHints, choiceInstruction, numberedKeys, partCount, splitParts} from './stemworksheet-parts.js?v=7';
import {formatPrompt} from './stemworksheet-pages.js?v=12';
import {answerDocument, checkPipeRows, fragmentOf, parrotWriter, text} from './stemworksheet-parrot-doc.js?v=9';

// verSHion imports one bank and an exam in the same Test Parrot package.
// The teacher-only file includes correct choices and suggested answers.
const bankId = 'worksheet';
const groupSelector = '[role="radiogroup"], [role="group"]';
// Studio surrounds converted TeX with spaces in a prompt, but not in a key.
// Ignore whitespace only when comparing a key with the visible options.
const normalized = value => value.replace(/\s+/gu, '');
const simpleMath = /^(?:\p{N}+|[\p{L}\p{N}]+\p{Sm}[\p{L}\p{N}]+)$/u;
const pointLabel = n => '(' + n + (n === 1 ? ' point)' : ' points)');

function choiceRecord(group, key, id, write, sets, reviewPictures) {
    if (!key || key === 'Teacher review') return null;
    const multiple = group.getAttribute('role') === 'group';
    const lists = group.querySelectorAll(':scope > ol, :scope > ul');
    if (lists.length !== 1) return null;
    const options = Array.from(lists[0].children);
    if (options.length < 2 || options.length > 26) return null;
    const labels = options.map(option => normalized(option.textContent));
    const correct = new Set();
    const captions = [];
    const hasPictures = !!lists[0].querySelector('img');
    let rows = multiple ? key.trim().split('\n') : [key];
    // A structured verSHion choice stores one correct set. Preserve every
    // alternative in a written-response key, including older unmarked keys.
    if (sets && (!multiple || sets.length !== 1 || sets[0].length !== rows.length)) return null;
    if (!sets && multiple && !hasPictures) rows = rows.filter(row => row.trim());
    if (!sets && rows.length > 1 && rows.some(row => /^(?:or|— .+ —)$/i.test(row.trim()))) return null;
    for (const [position, row] of rows.entries()) {
        const match = /^([A-Z]):\s*([\s\S]*)$/.exec(row);
        if (sets && (!match || match[1] !== sets[0][position])) return null;
        if (multiple && hasPictures && !match) return null;
        // Older select-all keys stored literal text. If the complete line is
        // an option too, its letter could falsely identify a different one.
        const literal = labels.indexOf(normalized(row));
        const index = match ? match[1].charCodeAt(0) - 65 : literal;
        const pictured = match && options[index]?.querySelector('img');
        const label = match?.[2] ?? row;
        const caption = pictured ? label.replace(/\[Figure(?::[^\]]*)?\]/g, '') : label;
        const value = normalized(caption);
        // Old keys omit the locale. A word between selections might be
        // a translated separator, even with a letter. The option can have
        // a picture while the old key names only its caption.
        if (!sets && position > 0 && position < rows.length - 1) {
            if (!pictured && !simpleMath.test(value)) return null;
            if (pictured && value && label === caption) captions.push(match[1]);
        }
        if (multiple && !sets && match && literal >= 0) {
            if (hasPictures || labels[index] === normalized(match[2]) || labels.lastIndexOf(normalized(row)) !== literal) return null;
            correct.add(literal);
            continue;
        }
        if (index < 0 || index >= options.length || (!match && labels.lastIndexOf(value) !== index)) return null;
        if ((!pictured && !value) || value !== labels[index]) return null;
        correct.add(index);
    }
    if (!correct.size) return null;
    if (captions.length) {
        if (!reviewPictures) return null;
        reviewPictures([...correct].map(i => String.fromCharCode(65 + i)), captions);
    }
    const choices = options.map((node, i) => ({
        id: id + '-choice-' + (i + 1), content: write(node), correct: correct.has(i), locked: true
    }));
    return {type: 'multiple-choice', choices, allowMultiple: multiple};
}

function matchingRecord(group, key, id, write) {
    if (group.querySelectorAll('.match > ol').length !== 1 || group.querySelectorAll('.matchans').length !== 1) return null;
    const left = Array.from(group.querySelectorAll('.match > ol > li'));
    const right = Array.from(group.querySelectorAll('.matchans > li'));
    const order = key.trim().toLowerCase().split(/\s+/);
    if (group.querySelector('img') || left.length < 2 || right.length < 2 || right.length > 26 || order.length !== left.length ||
        !order.every(value => /^[a-z]$/.test(value) && value.charCodeAt(0) - 97 < right.length)) return null;
    const wordBank = right.map((option, i) => {
        const clone = option.cloneNode(true);
        clone.querySelector('.matchletter')?.remove();
        return {id: id + '-option-' + (i + 1), content: write(clone)};
    });
    const words = wordBank.map(word => JSON.stringify(word.content));
    if (new Set(words).size !== words.length || wordBank.some(word => !word.content.content.length)) return null;
    const prompts = left.map((prompt, i) => {
        const copy = prompt.cloneNode(true);
        if (copy.firstChild?.nodeType === Node.TEXT_NODE) copy.firstChild.data = copy.firstChild.data.replace(/^\s*_{3,}\s*/, '');
        return {id: id + '-prompt-' + (i + 1), content: write(copy), answer: wordBank[order[i].charCodeAt(0) - 97].id};
    });
    return {type: 'matching', prompts, wordBank};
}

function inFlowBlank(stem, key) {
    if (!key || key.includes('\n') || key.includes(' / ') || key === 'Teacher review') return false;
    const count = node => ((node.text || node.source || '').match(/_{3,}/g)?.length || 0) +
        (node.content || []).reduce((n, child) => n + count(child), 0);
    if (count(stem) !== 1) return false;
    const candidates = [];
    for (const block of stem.content) {
        if (block.type !== 'paragraph' || block.worksheetSection) continue;
        for (const node of block.content) {
            if (node.type === 'text' && !node.marks && /_{3,}/.test(node.text)) candidates.push([block, node]);
        }
    }
    if (candidates.length !== 1) return false;
    const [block, node] = candidates[0];
    const sides = node.text.split(/_{3,}/);
    if (sides.length !== 2 || !sides.join('').trim()) return false;
    block.content.splice(block.content.indexOf(node), 1, {...node, text: sides[0]},
        {type: 'blank', content: answerDocument(key).content[0].content}, {...node, text: sides[1]});
    return true;
}

function answerRecord(fragment, key, id, write, notes, where, {part = false, sets, reviewPictures}) {
    const groups = fragment.querySelectorAll(groupSelector);
    let structured;
    if (groups.length === 1) {
        const group = groups[0];
        const options = group.querySelectorAll(':scope > ol > li, :scope > ul > li');
        if ([...options].some(option => !option.textContent.trim() && !option.querySelector('img'))) {
            throw new Error(where + ' has an empty choice. Add text or a picture and check the answer before exporting to verSHion.');
        }
        structured = group.querySelector('.match') ? !part && matchingRecord(group, key, id, write) :
            choiceRecord(group, key, id, write, sets, reviewPictures);
        if (structured) {
            if (!sets && structured.allowMultiple && structured.choices.filter(choice => choice.correct).length > 2) {
                notes.add(where + ' uses an older key without saved selections. Check the selected choices in verSHion.');
            }
            // Keep column headings and any other prose around the lists.
            const selector = structured.type === 'matching' ? '.match > ol, .matchans' : ':scope > ol, :scope > ul';
            group.querySelectorAll(selector).forEach(list => list.remove());
        }
    }
    if (!structured && groups.length) {
        addChoiceHints(fragment, 'written');
        notes.add(where + ' has a choice or matching key that could not be paired. The list stays printable as a written response. Check the suggested answer in verSHion.');
    }
    const stem = write(fragment);
    return {id, stem, ...(structured || {type: 'short-answer', suggestedAnswer: answerDocument(key || 'Teacher review', where + ' answer')})};
}

// The package reader keeps one picture per stem or answer and no pictures
// inside part stems. A failed handoff must never turn into a missing figure.
function checkTransfer(record, index, part = false) {
    const where = 'Question ' + (index + 1);
    // The exam joins the introduction, all parts and their options with
    // single line breaks. Only top-level choices print independently.
    if (!part) {
        const joined = [record.stem];
        for (const p of record.parts || []) joined.push(p.stem, ...(p.choices || []).map(c => c.content));
        checkPipeRows(joined, where);
        record.choices?.forEach(c => checkPipeRows([c.content], where));
    }
    if (record.prompts) checkPipeRows([...record.prompts, ...record.wordBank].map(c => c.content), where);
    function count(node) {
        if (node.type === 'block-image' || node.type === 'inline-image') return 1;
        return (node.content || []).reduce((n, child) => n + count(child), 0);
    }
    if (count(record.stem) > (part ? 0 : 1) || record.choices?.some(choice => count(choice.content) > (part ? 0 : 1))) {
        throw new Error('Question ' + (index + 1) + ' has pictures verSHion cannot keep together. Use the editable worksheet, or keep one picture per main prompt and choice.');
    }
    // Our writer emits independent picture blocks. A block inside a table,
    // quote or list has no corresponding editable picture slot on desktop.
    for (const doc of [record.stem, ...(record.choices || []).map(choice => choice.content)]) {
        if (count(doc) && !doc.content.some(block => block.type === 'block-image')) {
            throw new Error(where + ' has a nested picture. Move it to a separate paragraph for verSHion or keep the editable worksheet.');
        }
    }
    record.parts?.forEach(p => checkTransfer(p, index, true));
}

export async function vershionPackage(sheet, partLabel = 'Part %d', confirmSelections) {
    if (!sheet.questions.length) throw new Error('Add a question before exporting to verSHion.');
    const media = new Map();
    const notes = new Set();
    const instructions = parrotWriter(sheet.figures, media, notes, 'Directions');
    const directions = sheet.directionsHtml ? instructions(fragmentOf(sheet.directionsHtml)) : answerDocument(sheet.directions);
    const questions = sheet.questions.map((item, index) => {
        const where = 'Question ' + (index + 1);
        if (item.pictureKeyReview) {
            throw new Error(where + ' has changed picture choices. Check and confirm the answer under Teacher key before exporting to verSHion.');
        }
        const write = parrotWriter(sheet.figures, media, notes, where, !!item.wholeScoreParts);
        const body = fragmentOf(item.html);
        body.querySelectorAll('.seqsep, .question-part-points').forEach(node => node.remove());
        if (body.querySelector('.studio-answer-pin')) {
            throw new Error('Question ' + (index + 1) + ' has answer fields on a picture. Use the editable worksheet to preserve their positions.');
        }
        const lead = [];
        if (!index) lead.push(...directions.content.map(node => ({...node, worksheetSection: 'directions'})));
        if (item.context) lead.push(...write(fragmentOf(item.context)).content.map(node => ({...node, worksheetSection: 'context'})));
        if (item.heading) lead.push({type: 'heading', level: 3, worksheetSection: 'heading',
            content: [text(item.heading)]});
        const keys = numberedKeys(item.key, partLabel, partCount(item));
        const count = partCount(item) || keys.length;
        const key = count <= 1 && keys.length === 1 ? keys[0] : item.key;
        const split = !item.wholeScoreParts && count > 1 && count <= 30 && (!item.key || keys.length === count)
            ? splitParts(body, count) : null;
        if (split?.parts.some(part => part.querySelector('[role] img'))) {
            throw new Error(where + ' has pictures in a part’s choices. Keep the editable worksheet or move those pictures to the main prompt for verSHion.');
        }
        let question;
        if (item.wholeScoreParts) {
            // A multipart record could assign independent credit. Keep every
            // prompt and blank together, even if just one part has choices.
            formatPrompt(body, item, 'written');
            question = {id: item.id, type: 'short-answer', stem: write(body), worksheetWholeScoreParts: item.wholeScoreParts,
                suggestedAnswer: answerDocument(item.key || 'Teacher review', where + ' answer')};
            const instruction = 'Manual grading required. Use the original scoring rule for one overall score.';
            question.suggestedAnswer.content.unshift({type: 'paragraph', content: [text(instruction)], worksheetManualGrading: true});
            notes.add(where + ' needs manual grading in verSHion. Use the original scoring rule for one overall score.');
        } else if (split && !split.parts.some(part => part.querySelector('img'))) {
            const parts = split.parts.map((part, i) => {
                const record = answerRecord(part, keys[i] || '', item.id + '-part-' + (i + 1), write, notes, where,
                    {part: true, sets: item.choiceSets?.[i]});
                if (item.parts.length) {
                    record.points = item.parts[i];
                    record.stem.content.unshift({...answerDocument(pointLabel(record.points)).content[0], worksheetPartPoints: true});
                }
                return record;
            });
            question = {id: item.id, type: 'multipart', stem: write(split.intro), parts};
        } else {
            const reviewPictures = confirmSelections && ((letters, captions) => {
                const location = where + (sheet.label ? ' in version ' + sheet.label : '');
                const pictured = (captions.length === 1 ? 'pictured choice ' : 'pictured choices ') + captions.join(', ');
                const list = letters.join(', ');
                const prompt = location + '\nA caption for ' + pictured + ' may mean “or” in the key.\n\n' +
                    'Must students select ' + list + ' together?\n\n' +
                    'OK means yes. This file will require exactly ' + list + ' together.\n' +
                    'Cancel means no or unsure. No file will be downloaded.';
                if (confirmSelections(prompt) !== true) {
                    throw new Error('Export canceled. Check ' + location + ', ' + pictured +
                        '. For alternative answers, reload the original assignment item or check the key and print from Studio.');
                }
            });
            question = answerRecord(body, key, item.id, write, notes, where, {sets: item.choiceSets?.[0], reviewPictures});
            if (count > 1) {
                if (item.parts.length) {
                    const summary = item.parts.map((p, i) => partLabel.replace('%d', i + 1) + ' ' + pointLabel(p)).join(' · ');
                    lead.push({...answerDocument(summary).content[0], worksheetPointSummary: item.parts});
                }
                notes.add(where + ' stays together as one printable response. Check its part scoring in verSHion.');
            }
        }
        question.stem.content.unshift(...lead);
        if (index === sheet.questions.length - 1 && sheet.endingHtml) {
            question.stem.content.push(...instructions(fragmentOf(sheet.endingHtml)).content.map(node => ({...node, worksheetSection: 'ending'})));
            notes.add('Closing directions appear at the end of the last prompt, before its choices, parts or answer space in verSHion.');
        }
        if (question.type === 'short-answer' && count <= 1 && !body.querySelector(groupSelector) &&
            inFlowBlank(question.stem, key)) {
            question.type = 'fill-in-the-blank';
            delete question.suggestedAnswer;
        }
        // The desktop reader checks generated point labels verbatim.
        if (item.roundedParts) notes.add(where + ' has part values rounded to four decimal places. Use the question total.');
        if (!item.points) notes.add(where + ' is ungraded. Check its point value in verSHion.');
        if (question.type === 'matching') {
            notes.add('Older verSHion releases omit matching directions and put the choices in answer order. Print from Studio unless your verSHion build supports MyOpenSTEM worksheet layout.');
        }
        checkTransfer(question, index);
        const documents = [question.stem, ...(question.choices || []).map(choice => choice.content)];
        if (documents.some(doc => doc.content.some(block => block.worksheetAnswerSpaces))) {
            notes.add('Numbered spaces are embedded in their pictures. Keep the editable worksheet to reposition them.');
        }
        // Desktop prints both controls as lettered lists. Check the original
        // blocks for ambiguous table rows before inserting this removable cue.
        for (const record of question.parts || [question]) {
            if (record.type !== 'multiple-choice') continue;
            record.stem.content.push({type: 'paragraph', worksheetChoiceHint: true,
                content: [text(choiceInstruction(record.allowMultiple), ['italic'])]});
        }
        return {...question, points: item.points};
    });
    if (sheet.questions.some(item => item.lines || item.pageBreak)) {
        notes.add('Select the imported test in verSHion to see writing space and page breaks. Older builds may reset them. Check pagination before printing.');
    }
    if (media.size) notes.add('Figures transfer to verSHion as embedded pictures.');
    if (sheet.label) notes.add('This package contains only version ' + sheet.label + '. Save the editable worksheet to keep all versions.');
    const generator = {name: 'MyOpenSTEM', version: '3'};
    const label = sheet.label ? ' · Version ' + sheet.label : '';
    const name = [...sheet.title].slice(0, 254 - label.length).join('') + label;
    return {notes: [...notes], file: {
        format: 'test-parrot/package', formatVersion: '0.1.0', generator, requiredFeatures: [],
        questionBanks: [{id: bankId, record: {
            format: 'test-parrot/question-bank', formatVersion: '0.10.0', generator, requiredFeatures: [],
            bank: {name, questions}, media: [...media.values()]
        }}],
        exams: [{format: 'test-parrot/exam', formatVersion: '0.5.0', name, directions: sheet.directions,
            header: {first: 'Name: ___________________ Date: ___________'},
            positions: sheet.questions.map(item => ({question: {bank: bankId, question: item.id},
                workLines: item.lines, pageBreak: item.pageBreak, space: item.space}))}]
    }};
}
