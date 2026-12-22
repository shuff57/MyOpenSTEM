import {singleAnglePrompt,nakedAngle} from './stemstudio-angle-context.js?v=2';

export const activities=['plantcell','flower3d','figureviews','figuretarget','figuregrid','figurepoints','figuretriangle','figureangle','figuremolecule'];
export const noDiagram=value=>/^No (?:cell )?diagram was supplied\b/i.test(value || '');
const sourceBox=box=>Array.isArray(box) && box.length===4 &&
    box.every(n=>Number.isInteger(n) && n>=0 && n<=1000) && box[0]<box[2] && box[1]<box[3];

// A printed caption and the fields on the image must describe the same parts.
// Allow editing the caption in older imports even without scanned field boxes.
export function figureScope(item) {
    const owner=item.responseLayout?.owner;
    if (!item.worksheetImport || item.type!=='multipart' || !item.diagram?.id || !Array.isArray(item.parts) ||
        !Number.isInteger(owner) || owner<0 || owner>item.parts.length) return null;
    const conflict=owner && item.parts.findIndex((part,i)=>i+1!==owner && part?.pin!=null)+1;
    return {owner,conflict};
}

// Only the textbook editor can pair new readings with matching keys.
// Other routes keep the answers for review, including a remove and insert.
export function textbookReference(diagram) {
    return !!(diagram?.bookRecipe || diagram?.bookReview || /^book-chem-11-/.test(diagram?.id));
}
export function reviewReplacement(item,next) {
    if (item.removedBookFigure || textbookReference(item.diagram) || textbookReference(next)) {
        next.bookReview=true;
        delete item.removedBookFigure;
    }
}

// Match the named references in worksheetreferences.php. A visual that
// failed its review is absent from the draft, so it cannot be shown to a
// student accidentally. A question with all its givens can still stand alone.
export function namedPictureRequest(item) {
    const prompt=row=>typeof row?.prompt==='string'?row.prompt.replace(/[‘’]/g,"'").replace(/[*\x60\p{Cf}]/gu,'')
        .replace(/\s+/gu,' ').trim():'';
    const rows=Array.isArray(item.parts)?item.parts:[];
    const text=[item,...rows].map(prompt).join(' ');
    if (/^(?:(?:first|then|next|now),? )?(?:draw|sketch|construct|create|plot|make your own)\b|\b(?:you (?:will |are (?:going )?to |must |should |can )?(?:draw|make|plot|sketch|construct|create)|you drew|you made|you plotted|to be drawn|you constructed|your own|from memory|suppose|imagine)\b|\||\b(?:of |where )?(?:[yf]|f\(x\)) *= *[^_ ]/iu.test(text)) return false;
    // Keep case significant in tags even though the instruction and noun
    // may be capitalized. "Graph paper" and "graph A" are different.
    const use=/\b(?:read|use|using|study|consult|observe|inspect|examine|refer to|see|look at|trace|from|according to|shown in|shown on|displayed on|read the (?:red )?(?:index|mark|value|reading) on) (?:the )?(?:(?:given|printed|supplied|shared) )?$/iu;
    const graphics=/\b(?:(?:dot|line|bar|scatter|pie|food) )?(panel|figure|fig\.?|diagram|image|drawing|chart|plot|graph|map|table|circuit|apparatus|instrument|probe|scale|gauge|meter|thermometer|web|model|tank|station|panels|figures|diagrams|graphs|charts|plots|webs|circuits) /giu;
    let first;
    for (const match of text.matchAll(graphics)) {
        const tail=text.slice(match.index+match[0].length);
        const direct=use.test(text.slice(0,match.index));
        if (match[1].toLowerCase().endsWith('s') && !/^apparatus$/i.test(match[1])) {
            if (direct && /^[A-Z0-9]{1,4}(?:, | and )[A-Z0-9]{1,4}\b/u.test(tail)) return true;
        } else if (/^(?:[A-Z]{1,3}\d{0,3}|\d{1,3}[A-Za-z]?)(?![\p{L}\p{N}_-]|[.:]\d)/u.test(tail)) {
            if (direct) return true;
            first??=match[1];
        }
    }
    return /^(?:gauge|instrument|meter|scale|probe|thermometer)$/i.test(first||'') &&
        /\b(?:read the (?:red )?(?:index|mark)|(?:reading|display) *: *_+)/iu.test(text) &&
        !/\b(?:reads?|displays?|measures?|is|shows?) (?:a )?[+\-−]?\d/iu.test(text);
}

// Match the PHP compiler. A teacher can deliberately remove a decorative
// image. A direction to read that image still needs a picture or a rewrite.
// A student's blank drawing board is never evidence of a missing source.
export function sourceFigureIssue(item) {
    if (!item?.worksheetImport || item.diagram?.id || item.figure || activities.includes(item.type)) return '';
    if (nakedAngle(item)) return 'required';
    const layout=item.responseLayout;
    const missing=item.missingImage || /\bmissing figure\b/i.test(item.sourceWarning || '') || noDiagram(item.referenceKey) ||
        (Number.isInteger(layout?.owner) && layout.owner>0) || sourceBox(layout?.figureBox) ||
        (Array.isArray(layout?.fields) && layout.fields.some(field=>sourceBox(field?.box)));
    if (!missing) return '';
    if (item.missingImage && namedPictureRequest(item)) return 'required';
    const parts=item.type==='multipart' && Array.isArray(item.parts)?item.parts:[];
    for (const row of [item,...parts]) {
        if (typeof row?.prompt!=='string') continue;
        const text=row.prompt.trim().replace(/\s+/g,' ');
        if (/\b(?:use|using|from|read|see|refer to|look at|shown in|according to|based on) (?:the |this )(?:given |following |provided )?(?:graph|diagram|figure|illustration|picture|image|drawing|plot|chart)\b(?! (?:you|that you|to be drawn)\b| of (?:y|f\(x\)) ?=)/i.test(text) ||
            /\b(?:graph|diagram|figure|illustration|picture|image|drawing|plot|chart) (?:above|below|shown|at (?:the )?(?:left|right))\b/i.test(text)) return 'required';
        if (!parts.length && !item.variants && singleAnglePrompt(text.replace(/\bEnter the angle as a number without the degree sign\.$/i,''))) return 'required';
    }
    return 'review';
}
