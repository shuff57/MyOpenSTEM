import {flowerControls,flowerParts} from './stemstudio-flower-drawing.js?v=1';
import {flowerPart,rawCrop,guidedFlower,matchesFlowerLabels} from './stemstudio-flower-sheet.js?v=1';
import {restoredLabels,restoredMarker,validLabelPositions,copiedLabelAnswer} from './stemstudio-label-key.js?v=13';
import {labelForDrawing} from './stemstudio-separate-labels.js?v=11';

const initial=()=>({settings:Object.fromEntries(flowerControls.map(c=>[c.key,c.initial])),labels:{}});
const split=/\nLabel [1-9]\d{0,2}: ___$/;
const context=q=>{
    const text=[q.prompt,q.title,q.diagram?.alt].join(' ');
    return /\b(?:flowers?|floral|stamens?|pistils?)\b/i.test(text) && !/\b(?:plant|leaf) cells?\b/i.test(text);
};
const inactive=q=>q.approved || q.verified || q.answerVerified || q.verification || q.answerSeal || q.sourceDetached ||
    q.variants || q.rubric || q.pin || q.qid || q.responseLayout || q.parts?.some?.(p=>p.pin);
const supported=part=>{
    const key=flowerPart(part?.blankanswer);
    if (!key || [part.blankalt1,part.blankalt2].some(a=>flowerPart(a) && flowerPart(a)!==key)) return;
    return key;
};
const known=row=>typeof row.name==='string' && row.part && row.number>0 && row.number<=99;
const unique=rows=>new Set(rows.map(r=>r.part)).size===rows.length;
const rowParts=rows=>Object.fromEntries(rows.map(r=>[r.part,r.number]));
const selected=(q,index)=>({q,index,crop:q.diagram.originalCrop??q.diagram});

function single(item,index,existing) {
    // One multipart card already has a teacher-selected key. Match printed
    // numbers, including any gaps. Never move or delete an answer box.
    let rows=null;
    if (item.type==='multipart') {
        if (!Array.isArray(item.parts) || !item.parts.length || item.parts.length>12) return;
        rows=item.parts.map(p=>({part:supported(p),name:p?.blankanswer,
            number:p?.type==='string' && Number(p.prompt?.match?.(/^([1-9]\d?) ___$/)?.[1])}));
        if (!rows.every(known) || !unique(rows) || new Set(rows.map(r=>r.number)).size!==rows.length) return;
    } else if (!['essay','string'].includes(item.type) || item.parts || split.test(item.prompt)) return;
    if (rows && existing && (rows.length!==Object.keys(existing.labels).length ||
        rows.some(r=>existing.labels[r.part]!==r.number))) return;
    const value=existing??initial();
    if (!existing && rows) value.labels=rowParts(rows);
    return {cards:[selected(item,index)],value,rows,existing:!!existing};
}

// A teacher's linked copies can be edited together after reopening. A link
// is only a drawing association. It must never authorize a crop, answer,
// upload or grading conversion. Each copy still has to match in full.
function shared(questions,item,sources,confirmed,together,existing) {
    const slot=labelForDrawing(item);
    if (!slot) return;
    const source=sources?.get(item), set=item.diagram.flowerSet;
    if (existing && !set) return;
    if (source && !confirmed?.has(source)) return;
    const cards=[], rows=[];
    for (const [index,q] of questions.entries()) {
        const member=set && q?.diagram?.flowerSet===set;
        // A different file with the same name, content or numbers is separate.
        if (!member && (sources?.get(q)!==source || q?.sourcePage!==item.sourcePage ||
            !q?.prompt?.startsWith?.(slot.stem+'\n'))) continue;
        if (set && !member) {
            // Two separately imported worksheets can render byte-identical
            // drawings. After reopening their linked sets remain independent.
            // Each selected set still has to account for every printed number.
            if (q?.diagram?.flowerSet && guidedFlower(q.diagram)) continue;
            if (sources?.get(q) || q?.diagram?.id===item.diagram.id) return;
            continue;
        }
        const label=labelForDrawing(q);
        if (!label || inactive(q) || q.sourcePage!==item.sourcePage || q.sourceLabel!==item.sourceLabel ||
            sources?.get(q)!==source || label.stem!==slot.stem || q.diagram.id!==item.diagram.id ||
            (cards.length && index!==cards.at(-1).index+1) ||
            (!existing && !rawCrop(q.diagram))) return;
        const {suggestion,number}=label;
        const part=flowerPart(suggestion);
        if (!part || number>99 || (q.type==='string' && part!==supported(q))) return;
        cards.push({...selected(q,index),number,suggestion});
        rows.push({number,part,name:suggestion});
    }
    if (cards.length<2 || cards.length>12 || !unique(rows) || !cards.some(r=>r.q===item)) return;
    if (!set && !source && !together?.(cards.map(r=>r.q))) return;
    if (set && !matchesFlowerLabels(item.diagram,cards)) return;
    if (!set && cards[0].q!==item) return;
    rows.sort((a,b)=>a.number-b.number);
    const numbers=rows.map(r=>r.number);
    if (!validLabelPositions(slot.stem,numbers)) return;
    if (cards.some(({q})=>q.sourceWarning?.includes(restoredMarker)) &&
        cards.some(({q})=>restoredLabels(q)!==numbers.join(', '))) return;
    const bank=slot.stem.match(/\bword (?:bank|list):\s*([^\n|]+)/i);
    if (bank?.[1].includes(',')) {
        const terms=bank[1].split(',').map(flowerPart);
        if (new Set(terms).size!==rows.length || terms.length!==rows.length ||
            rows.some(r=>!terms.includes(r.part))) return;
    }
    // A precise set of independent botanical references is useful even if
    // the source prompt only says "Name each numbered part of the drawing".
    if (!cards.some(r=>context(r.q)) && rows.filter(r=>!['stem','style'].includes(r.part)).length<3) return;
    if (cards.some(({q})=>/\b(?:leaf|plant) cells?\b/i.test([q.prompt,q.diagram.alt].join(' ')))) return;
    const value=existing??initial();
    if (!existing) value.labels=rowParts(rows);
    return {cards,rows,value,existing:!!existing,source,set};
}

export function flowerPlan({draft,item,cropSources,confirmedUploads,sameSavedSource}) {
    const figures=draft?.questions;
    if (!Array.isArray(figures) || draft.published || figures.length>100 || !item?.diagram ||
        typeof item.prompt!=='string' || inactive(item)) return;
    const index=figures.indexOf(item);
    if (index<0) return;
    const existing=guidedFlower(item.diagram);
    if (!existing && (!item.worksheetImport || !rawCrop(item.diagram))) return;
    if (split.test(item.prompt) || (item.diagram.flowerSet && item.type!=='multipart'))
        return shared(figures,item,cropSources,confirmedUploads,sameSavedSource,existing);
    if (!existing && (!context(item) || item.sourceWarning?.includes?.(restoredMarker) ||
        figures.some(q=>q!==item && q?.diagram?.id===item.diagram.id))) return;
    return single(item,index,existing);
}

export function flowerReviewIssue(plan,value,description) {
    if (!value) return 'Check the numbered lines and wait for the current preview.';
    if (plan.rows) {
        const wrong=plan.rows.find(row=>value.labels[row.part]!==row.number);
        if (wrong) return 'Number '+wrong.number+' no longer matches the answer for '+flowerParts[wrong.part]+
            '. Check the source and correct the drawing or the question first.';
    }
    if (typeof description!=='string' || !description.trim() || description.length>500 || /[<>|]|\[blank\]|_{2,}/i.test(description))
        return 'Describe the drawing and how to follow its markers in up to 500 characters.';
    const answers=plan.cards.flatMap(({q})=>[q,...(q.parts??[])])
        .flatMap(q=>[q.referenceKey,q.blankanswer,q.blankalt1,q.blankalt2])
        .concat((plan.rows??[]).map(r=>r.name));
    const words=description.normalize().toLowerCase().replace(/[^\p{L}\p{N}]+/gu,' ').trim().split(' ');
    if (copiedLabelAnswer(description,answers) ||
        Object.keys(value.labels).some(k=>words.includes(k) || (k==='pistil' && words.includes('carpel')) ||
            (k==='stem' && words.some(w=>['stalk','pedicel'].includes(w)))))
        return 'Leave the selected part names and answers out of the student description.';
    return '';
}
