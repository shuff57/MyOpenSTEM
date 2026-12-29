import {answerDocument, fragmentOf, parrotWriter} from './stemworksheet-parrot-doc.js?v=1';

// verSHion imports one bank and an exam in the same Test Parrot package.
// The teacher-only file includes correct choices and suggested answers.
const bankId = 'worksheet';
const groupSelector = '[role="radiogroup"], [role="group"]';
const normalized = text => text.replace(/\s+/gu, ' ').replace(/\\\(\s*/g, '\\(').replace(/\s*\\\)/g, '\\)').trim();
const pointLabel = n => '(' + n + (n === 1 ? ' point)' : ' points)');

function sliceBetween(root, start, end) {
    const range = document.createRange();
    range.selectNodeContents(root);
    if (start) range.setStartAfter(start);
    if (end) range.setEndBefore(end);
    return range.cloneContents();
}

function splitParts(root, count) {
    const headings = Array.from(root.querySelectorAll('.question > strong, .question > b'))
        .filter(node => /^Part\s+\d+$/i.test(node.textContent.trim()));
    if (headings.length === count && headings.every((heading, i) => Number(heading.textContent.trim().match(/\d+$/)[0]) === i + 1)) {
        return {intro: sliceBetween(root, null, headings[0]),
            parts: headings.map((heading, i) => sliceBetween(root, heading, headings[i + 1]))};
    }
    // Do not guess where a part ends in a table or pinned diagram. Its cells
    // are meaningful together, even when there is one answer box per cell.
    if (root.querySelector('table, .studio-answer-pin')) return null;
    const ends = Array.from(root.querySelectorAll('.afterquestion'));
    if (ends.length !== count) return null;
    const parts = ends.map((end, i) => sliceBetween(root, ends[i - 1], i === count - 1 ? null : end));
    if (parts.some(part => !part.textContent.replaceAll('_', '').trim())) return null;
    return {intro: fragmentOf(''), parts};
}

function numberedKeys(key, partLabel) {
    const pattern = partLabel.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace('%d', '([1-9]\\d*)');
    const matches = Array.from(key.matchAll(new RegExp('^(?:' + pattern + '|Part ([1-9]\\d*))\\.[ \\t]*', 'gim')));
    if (matches[0]?.index !== 0 || !matches.every((match, i) => Number(match[1] ?? match[2]) === i + 1)) return [];
    return matches.map((match, i) => key.slice(match.index + match[0].length, matches[i + 1]?.index).trim());
}

function choiceRecord(group, key, id, write) {
    const multiple = group.getAttribute('role') === 'group';
    const options = Array.from(group.querySelectorAll(':scope > ol > li, :scope > ul > li'));
    if (options.length < 2 || options.length > 26) return null;
    const labels = options.map(option => normalized(option.textContent));
    const correct = new Set();
    for (const row of multiple ? key.split('\n').filter(Boolean) : [key]) {
        const match = /^([A-Z]):\s*([\s\S]*)$/.exec(row);
        const value = normalized(match ? match[2] : row);
        const index = match ? match[1].charCodeAt(0) - 65 : labels.indexOf(value);
        if (index < 0 || !value || labels[index] !== value || (!match && labels.lastIndexOf(value) !== index)) return null;
        correct.add(index);
    }
    if (!correct.size || correct.size === options.length) return null;
    const choices = options.map((node, i) => ({
        id: id + '-choice-' + (i + 1), content: write(node), correct: correct.has(i), locked: true
    }));
    return {type: 'multiple-choice', choices, allowMultiple: multiple};
}

function matchingRecord(group, key, id, write) {
    const left = Array.from(group.querySelectorAll('.match > ol > li'));
    const right = Array.from(group.querySelectorAll('.matchans > li'));
    const order = key.trim().toLowerCase().split(/\s+/);
    if (group.querySelector('img') || !right.length || order.length !== left.length ||
        !order.every(value => /^[a-z]$/.test(value) && value.charCodeAt(0) - 97 < right.length)) return null;
    const wordBank = right.map((option, i) => {
        const clone = option.cloneNode(true);
        clone.querySelector('.matchletter')?.remove();
        return {id: id + '-option-' + (i + 1), content: write(clone)};
    });
    const prompts = left.map((prompt, i) => {
        const copy = prompt.cloneNode(true);
        if (copy.firstChild?.nodeType === Node.TEXT_NODE) copy.firstChild.data = copy.firstChild.data.replace(/^\s*_{3,}\s*/, '');
        return {id: id + '-prompt-' + (i + 1), content: write(copy), answer: wordBank[order[i].charCodeAt(0) - 97].id};
    });
    return {type: 'matching', prompts, wordBank};
}

function inFlowBlank(stem, key) {
    if (!key || key.includes('\n') || key.includes(' / ') || key === 'Teacher review') return false;
    const candidates = [];
    for (const block of stem.content) {
        if (block.type !== 'paragraph') continue;
        for (const node of block.content) {
            if (node.type === 'text' && !node.marks && /_{3,}/.test(node.text)) candidates.push([block, node]);
        }
    }
    if (candidates.length !== 1) return false;
    const [block, node] = candidates[0];
    const sides = node.text.split(/_{3,}/);
    if (sides.length !== 2 || !sides.join('').trim()) return false;
    block.content.splice(block.content.indexOf(node), 1, {type: 'text', text: sides[0]},
        {type: 'blank', content: answerDocument(key).content[0].content}, {type: 'text', text: sides[1]});
    return true;
}

function answerRecord(fragment, key, id, write, notes, part = false) {
    const groups = fragment.querySelectorAll(groupSelector);
    let structured;
    if (groups.length === 1) {
        const group = groups[0];
        structured = group.querySelector('.match') ? !part && matchingRecord(group, key, id, write) :
            choiceRecord(group, key, id, write);
        if (structured) group.remove();
    }
    if (!structured && groups.length) {
        // Keep the complete list and the teacher's key together. The native
        // reader renumbers ordered lists, so use explicit option labels here.
        for (const list of fragment.querySelectorAll('ol[type="A"]')) {
            const labeled = Array.from(list.children, (li, i) => {
                const p = document.createElement('div');
                p.append(String.fromCharCode(65 + i) + '. ', ...li.childNodes);
                return p;
            });
            list.replaceWith(...labeled);
        }
        notes.add('Check unrecognized choice or matching keys. These lists remain printable as written responses.');
    }
    const stem = write(fragment);
    if (!structured && !part && !groups.length && inFlowBlank(stem, key)) structured = {type: 'fill-in-the-blank'};
    return {id, stem, ...(structured || {type: 'short-answer', suggestedAnswer: answerDocument(key || 'Teacher review')})};
}

// The package reader keeps one picture per stem or answer and no pictures
// inside part stems. A failed handoff must never turn into a missing figure.
function checkImages(record, index, part = false) {
    function count(node) {
        if (node.type === 'block-image' || node.type === 'inline-image') return 1;
        return (node.content || []).reduce((n, child) => n + count(child), 0);
    }
    if (count(record.stem) > (part ? 0 : 1) || record.choices?.some(choice => count(choice.content) > 1)) {
        throw new Error('Question ' + (index + 1) + ' has pictures verSHion cannot keep together. Use the editable worksheet, or keep one picture per main prompt and choice.');
    }
    record.parts?.forEach(p => checkImages(p, index, true));
}

export async function vershionPackage(sheet, partLabel = 'Part %d') {
    if (!sheet.questions.length) throw new Error('Add a question before exporting to verSHion.');
    const media = new Map();
    const notes = new Set();
    const write = parrotWriter(sheet.figures, media, notes);
    const directions = sheet.directionsHtml ? write(fragmentOf(sheet.directionsHtml)) : answerDocument(sheet.directions);
    const questions = sheet.questions.map((item, index) => {
        const body = fragmentOf(item.html);
        body.querySelectorAll('.seqsep, .question-part-points').forEach(node => node.remove());
        if (body.querySelector('.studio-answer-pin')) {
            throw new Error('Question ' + (index + 1) + ' has answer fields on a picture. Use the editable worksheet to preserve their positions.');
        }
        const lead = [];
        if (!index) lead.push(...directions.content.map(node => ({...node, worksheetSection: 'directions'})));
        if (item.context) lead.push(...write(fragmentOf(item.context)).content.map(node => ({...node, worksheetSection: 'context'})));
        if (item.heading) lead.push({type: 'heading', level: 3, worksheetSection: 'heading',
            content: [{type: 'text', text: item.heading}]});
        const keys = numberedKeys(item.key, partLabel);
        const count = item.parts.length || keys.length;
        const split = count > 1 && count <= 30 && (!item.key || keys.length === count) ? splitParts(body, count) : null;
        let question;
        if (split && !split.parts.some(part => part.querySelector('img'))) {
            const parts = split.parts.map((part, i) => {
                const record = answerRecord(part, keys[i] || '', item.id + '-part-' + (i + 1), write, notes, true);
                if (item.parts.length) {
                    record.points = item.parts[i];
                    record.stem.content.unshift({...answerDocument(pointLabel(record.points)).content[0], worksheetPartPoints: true});
                }
                return record;
            });
            question = {id: item.id, type: 'multipart', stem: write(split.intro), parts};
        } else {
            question = answerRecord(body, keys.length === 1 ? keys[0] : item.key, item.id, write, notes);
            if (count > 1) {
                if (item.parts.length) lead.push(...answerDocument(item.parts.map((p, i) => partLabel.replace('%d', i + 1) +
                    ' ' + pointLabel(p)).join(' · ')).content);
                notes.add('Some multipart prompts stay together as one printable response. Check their scoring in verSHion.');
            }
        }
        question.stem.content.unshift(...lead);
        if (index === sheet.questions.length - 1 && sheet.endingHtml) {
            question.stem.content.push(...write(fragmentOf(sheet.endingHtml)).content.map(node => ({...node, worksheetSection: 'ending'})));
            notes.add('Closing directions are included in the last prompt in verSHion.');
        }
        checkImages(question, index);
        return {...question, points: item.points};
    });
    if (sheet.questions.some(item => item.lines || item.pageBreak)) {
        notes.add('verSHion imports question order. Keep the editable worksheet for exact work space and page breaks.');
    }
    if (media.size) notes.add('Figures transfer to verSHion as embedded pictures.');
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
