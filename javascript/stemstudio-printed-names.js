import {holdApproval} from './stemstudio-approval-holds.js?v=1';

// Keep in step with worksheetprintednames.php. The promise in the current
// question matters after a teacher edit, when the source seal is gone.
const text=value=>typeof value==='string'?value.replace(/[‘’]/gu,"'").replace(/[*\x60\p{Cf}]/gu,'')
    .replace(/\s+/gu,' ').trim():'';
const names='(?:name|label|term|spelling|word)';
const credit='(?:(?:is|are|will be) (?:acceptable|accepted|correct|allowed|valid)|(?:may|can) be used)';
const given='(?:printed |listed |shown )?';
const condition=new RegExp('\\b(?:where|if|when) (?:two|both) '+given+names+
    's (?:are )?(?:shown|printed|given|listed|appear),? either(?: one| '+names+')? '+credit+'\\b','giu');
const choice=new RegExp('\\b(?:(?:either '+given+names+'|both '+given+names+'s) '+credit+
    '|(?:you (?:may|can) (?:give|enter|write|use)|accept) either (?:of the two )?'+given+names+'s?)\\b','iu');
function nameMode(prompt) {
    let mode='';
    for (const sentence of text(prompt).split(/(?<=[.?!;]) +/u)) {
        if (/\b(?:do not|don't|not|never|unacceptable|incorrect|neither|instead of)\b/iu.test(sentence)) continue;
        const other=sentence.replace(condition,'');
        if (choice.test(other)) return 'choice';
        if (other!==sentence) mode='conditional';
    }
    return mode;
}

// Never populate an alternate from an adjacent label. When the worksheet
// itself says that only some targets have two names, a teacher can confirm
// a specific single-name target on the current drawing.
export function printedNameReview(item) {
    if (item?.worksheetImport!==true || !['multipart','string'].includes(item.type)) return [];
    const parts=item.type==='multipart'?item.parts:[item];
    if (!Array.isArray(parts) || parts.length>40) return [];
    const global=nameMode(item.prompt);
    const image=item.diagram?.id??item.figure;
    const reviews=[];
    parts.forEach((part,i)=>{
        if (part?.type!=='string') return;
        const local=nameMode(part.prompt);
        if (!global && !local) return;
        const answer=text(part.blankanswer);
        const values=new Set([answer,part.blankalt1,part.blankalt2].map(s=>text(s).toLowerCase()).filter(Boolean));
        if (answer && values.size>1) return;
        const decision=answer && typeof image==='string' && image && global!=='choice' && local!=='choice'?
            {answer,image,prompt:part.prompt??'',directions:item.prompt??''}:null;
        const confirmed=!!decision && Object.entries(decision).every(([k,v])=>part.onePrintedName?.[k]===v);
        const field=!answer?'blankanswer':text(part.blankalt1) && !text(part.blankalt2)?'blankalt2':'blankalt1';
        reviews.push({part,i,decision,confirmed,field});
    });
    return reviews;
}

export function missingPrintedNames(item) {
    return printedNameReview(item).filter(row=>!row.confirmed);
}

export function printedNameControls({item,card,approval,node,button,field,change,clearReview}) {
    const panels=new Map();
    let notice;
    const refresh=()=>{
        const reviews=printedNameReview(item);
        const pending=reviews.filter(row=>!row.confirmed);
        holdApproval(approval,'printedNames',pending.length>0);
        if (pending.length) {
            if (approval.checked || item.approved || item.verified || item.answerVerified) clearReview();
            if (!notice) {
                notice=node('div');
                notice.className='studio-error';
                node('p',null,notice).setAttribute('role','status');
                button('Review accepted names',notice,()=>{
                    const first=missingPrintedNames(item)[0];
                    const input=first && panels.get(first.part)?.input;
                    if (!input) return;
                    for (let p=input.parentElement;p && p!==card;p=p.parentElement) if (p.tagName==='DETAILS') p.open=true;
                    input.focus({preventScroll:true});
                    input.scrollIntoView({block:'center',inline:'nearest'});
                });
                approval.parentElement.before(notice);
            }
            const message=item.type==='multipart'?'Check the accepted names in '+
                pending.map(({i})=>'Part '+(i+1)).join(', ')+'.':'Check the accepted names for this label.';
            if (notice.firstElementChild.textContent!==message) notice.firstElementChild.textContent=message;
        } else if (notice) {
            notice.remove();
            notice=null;
        }
        for (const [part,panel] of panels) if (!reviews.some(r=>r.part===part)) {
            panel.root.remove();
            panels.delete(part);
        }
        for (const row of reviews) {
            const {part,i,decision,confirmed}=row;
            const section=item.type==='multipart'?card.querySelector('.studio-parts')?.children[i]:card;
            const controls=section?.querySelector('.studio-fields');
            if (!controls) continue;
            let panel=panels.get(part);
            if (!panel) {
                const root=node('div');
                root.className='studio-name-review';
                const hint=node('p',null,root);
                const mark=field(root,'I checked the picture. Only one name is printed for this label.',false,on=>{
                    const active=printedNameReview(item).find(r=>r.part===part);
                    if (on && active?.decision) part.onePrintedName=active.decision;
                    else delete part.onePrintedName;
                    change();
                },{type:'checkbox'});
                controls.after(root);
                panel={root,hint,mark};
                panels.set(part,panel);
            }
            panel.input=controls.querySelector('[data-review-field="'+row.field+'"]');
            panel.mark.parentElement.hidden=!decision;
            panel.mark.checked=confirmed;
            panel.hint.hidden=confirmed;
            panel.hint.className='studio-error';
            panel.hint.textContent=!text(part.blankanswer)?'Add the first accepted name in Correct text.':
                'The directions allow either name. Add the other name in Alternate answer or revise the directions.';
        }
    };
    return refresh;
}
