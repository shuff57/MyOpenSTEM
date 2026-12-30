// Whole-question scoring has response slots but no part awards.
export const partCount = item => item.wholeScoreParts ?? item.parts?.length ?? 0;
export const choiceInstruction = multiple => multiple ? 'Circle all that apply.' : 'Circle one.';

// A written response in a teacher package also needs the selection
// instructions, since its lists no longer have native choice controls.
export function addChoiceHints(element, format) {
    for (const choices of element.querySelectorAll('[role="radiogroup"], [role="group"]')) {
        if (!choices.querySelector(':scope > ol, :scope > ul') || choices.querySelector('.match')) continue;
        const list = choices.querySelector(':scope > ol, :scope > ul');
        const hint = element.ownerDocument.createElement('p');
        hint.className = 'sheet-choice-hint';
        const multiple = choices.getAttribute('role') === 'group';
        const instruction = element.ownerDocument.createElement('em');
        instruction.textContent = choiceInstruction(multiple);
        hint.append(instruction);
        if (format === 'word' && list.matches('ol[type="A" i]')) {
            hint.append(multiple ? '   Or type the letters here. __________________' : '   Or type the letter here. ______');
        } else if (format === 'written') {
            // Keep the line in the instruction. An unmarked inline blank
            // could become a fill-in-the-blank question on re-export.
            instruction.append('   Answer __________________');
        }
        choices.prepend(hint);
        if (list.children.length >= 4 && !list.querySelector('img, table, br, ul, ol, pre') &&
            [...list.children].every(li => li.textContent.trim().length < 72)) list.classList.add('sheet-short-choices');
    }
}

// The editor and the verSHion writer must agree on which key and choice list belong to each part.
function sliceBetween(root, start, end) {
    const range = document.createRange();
    range.selectNodeContents(root);
    if (start) range.setStartAfter(start);
    if (end) range.setEndBefore(end);
    return range.cloneContents();
}

export function splitParts(root, count) {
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
    return {intro: document.createDocumentFragment(), parts};
}

export function numberedKeys(key, partLabel = 'Part %d', count = 0) {
    const pattern = partLabel.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace('%d', '([1-9]\\d*)');
    // Indentation before a heading belongs to the layout, not to the
    // preceding answer. Preserve significant spaces inside written keys.
    const number = match => Number(match[1] ?? match[2]);
    const headers = new RegExp('^[^\\S\\r\\n]*(?:' + pattern + '|Part ([1-9]\\d*))\\.[ \\t]?', 'gim');
    // The server normalizes CRLF and CR to LF. JavaScript multiline
    // anchors also match Unicode separators inside a written paragraph.
    const matches = Array.from(key.matchAll(headers)).filter(match =>
        (!match.index || key[match.index - 1] === '\n') && (!count || number(match) <= count));
    if (!matches.length || key.slice(0, matches[0].index).trim()) return [];
    const complete = rows => (!count || rows.length === count) &&
        rows.every((match, i) => number(match) === i + 1);
    // An indented line within a written response may quote a heading.
    // Keep it in the response if the original flush-left headings already
    // give a complete numbered sequence with the expected part count.
    const aligned = matches.filter((match, i) => !i || !/^\s/.test(match[0]));
    const headings = complete(matches) ? matches : complete(aligned) ? aligned : [];
    return headings.map((match, i) => key.slice(match.index + match[0].length, headings[i + 1]?.index).replace(/[\n\r]+$/, ''));
}
