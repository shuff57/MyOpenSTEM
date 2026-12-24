// The server keeps no page images. Each review request sends the teacher's own
// copy of the worksheet again, from this tab's File for that card.
const REVIEW=['approved','verified','answerVerified','verification','answerSeal','answerCheck','sourceCheck',
    'sourceWarning','compileHold'];

// What a student or the answer key depends on, with a stable key order. Review
// marks may change without making a comparison or a proposed fix stale.
export function cardContent(item) {
    const stable=value=>Array.isArray(value) ? value.map(stable) :
        value && typeof value==='object' ? Object.fromEntries(Object.keys(value).sort()
            .filter(key=>!REVIEW.includes(key)).map(key=>[key,stable(value[key])])) : value;
    return JSON.stringify(stable(item));
}

export function pageSource(item,cropSources) {
    const page=item.sourcePage;
    if (!Number.isInteger(page) || page<1) {
        return {problem:'This question has no source page, so there is nothing to compare it with.',reconnect:false};
    }
    const file=cropSources.get(item);
    if (!file) return {problem:'Reconnect the worksheet file first. Page '+page+' is needed.',reconnect:true};
    return {file,page};
}

export function pageForm(fields,file) {
    const form=new FormData();
    for (const [key,value] of Object.entries(fields)) form.set(key,String(value));
    if (file) form.set('file',file);
    return form;
}

const dollars=new Intl.NumberFormat('en-US',{style:'currency',currency:'USD',maximumFractionDigits:4});
export const costText=nano=>nano>0 ? 'AI cost '+(nano<100000 ? 'under '+dollars.format(.0001) : dollars.format(nano/1e9)) : '';

// Publication logged a teacher's hand edits. Send the page each one came from.
// The log is a convenience: a failure here is never the teacher's problem.
// One at a time: each upload can be the whole worksheet.
export async function sendCorrectionPages(api,corrections,files) {
    for (const {caseId,index} of Array.isArray(corrections) ? corrections : []) {
        if (files[index]) await api('correctionPage',pageForm({caseId},files[index])).catch(()=>{});
    }
}
