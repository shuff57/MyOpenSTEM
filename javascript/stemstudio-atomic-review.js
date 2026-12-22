import {worksheetRow} from './stemstudio-cell-grading.js?v=10';
import {fitsDraft} from './stemstudio-draft-size.js?v=1';

// The server interprets the givens. Keep even a misaddressed numeric
// suggestion out of the symbol, element name and other text columns.
const particles=/\b(?:neutrons?|protons?|electrons?)\b|(?:^|\s|#)(?:p[⁺+]|e[⁻−-]|n[⁰0])(?=$|\s|\()/iu;
const numbers=/\b(?:atomic|mass|nucleon) ?(?:#|no\b|number\b)|\batomic (?:mass|weight)\b/iu;
const shorthand=/^(?:(?:number of|no\.? of|# of|#)\s*)?(?:mass|[azn])\s*(?:\(|$)/iu;

function atomicTable(item) {
    const headers=item?.table?.rows?.[0];
    if (item?.worksheetImport!==true || item.type!=='table' || !Array.isArray(headers) ||
        !headers.every(h=>typeof h==='string')) return false;
    const text=headers.join(' | ').replace(/\s+/gu,' ');
    return particles.test(text) || numbers.test(text) || /\b(?:isotopes?|isotopic|nuclide|nuclear)\b/iu.test(text) ||
        (/\b(?:symbol|element|ion)\b/iu.test(text) && headers.some(h=>shorthand.test(h.trim())));
}

function plainAnswer(cell,before) {
    if (typeof before!=='string' || !cell || Array.isArray(cell) || cell.answer!==before) return false;
    return Object.entries(cell).every(([key,value])=>key==='answer' ||
        (key==='weight' && Number.isInteger(value) && value>=1 && value<=99) ||
        ((key==='accept' || key==='options') && Array.isArray(value) && !value.length));
}

function proposal(table,{issue,checked,changes}) {
    if (typeof issue!=='string' || (issue && !issue.trim()) || !Number.isInteger(checked) || checked>80 ||
        !Array.isArray(changes) || checked<changes.length) throw Error();
    const rows=table.rows.map(row=>row.slice());
    const seen=new Set(),lines=[];
    for (const {row,col,before,answer,element,basis} of changes) {
        const id=row+'.'+col;
        if (!Number.isInteger(row) || row<1 || !Array.isArray(rows[row]) || rows[row].length!==rows[0].length ||
            !Number.isInteger(col) || col<0 || col>=rows[0].length ||
            seen.has(id) || !plainAnswer(rows[row][col],before) || typeof answer!=='string' ||
            !/^(?:0|[1-9]\d{0,2})$/.test(answer) || answer===before ||
            typeof element!=='string' || !element.trim() || typeof basis!=='string' || !basis.trim()) throw Error();
        const heading=rows[0][col].trim().replace(/\s+/gu,' ');
        if (!particles.test(heading) && !numbers.test(heading) && !shorthand.test(heading)) throw Error();
        seen.add(id);
        const source=worksheetRow(table,row);
        const location=(source==='Row '+row?'':source+' · ')+'Table row '+row;
        lines.push(location+' · '+rows[0][col]+' · '+element+' · '+(before.trim() || 'blank')+' → '+answer+'. '+basis);
        rows[row][col]={...rows[row][col],answer};
    }
    return {rows,lines};
}

export function atomicReview({state,item,card,review,node,button,api,apply}) {
    if (!atomicTable(item)) return;
    const panel=node('details',null,review);
    panel.className='studio-expression-review studio-atomic-review';
    node('summary','Review atomic values',panel);
    const status=node('p','',panel);
    status.setAttribute('role','status');
    const body=node('div',null,panel);
    let generation=0;
    function reset() {
        ++generation;
        panel.open=false;
        body.replaceChildren();
        status.textContent='';
    }
    for (const event of ['input','change','studio-edit']) card.addEventListener(event,reset);

    panel.addEventListener('toggle',async()=>{
        const request=++generation;
        body.replaceChildren();
        if (!panel.open) return;
        const draft=state.draft, index=draft?.questions?.indexOf(item)??-1;
        const snapshot=JSON.stringify(draft);
        function current() {
            if (!panel.open || !panel.isConnected || generation!==request) return false;
            if (index<0 || state.draft!==draft || draft.published || draft.questions?.[index]!==item ||
                JSON.stringify(draft)!==snapshot) {
                body.replaceChildren();
                status.textContent='The draft changed. Close and reopen this review to check the current table.';
                return false;
            }
            if (state.busy) {
                status.textContent='Wait for the current action to finish, then try again.';
                return false;
            }
            return true;
        }
        if (!current()) return;
        status.textContent='Checking numeric answers against the printed atomic data…';
        try {
            const result=await api('atomicOptions',{item});
            if (!current()) return;
            const {rows,lines}=proposal(item.table,result);
            status.textContent=result.issue || ('Checked '+result.checked+' numeric '+(result.checked===1?'cell. ':'cells. ')+
                (lines.length?'Compare the proposed values with the worksheet.':'No changes suggested. Review the remaining answers.'));
            if (!lines.length) return;
            const list=node('ul',null,body);
            for (const line of lines) node('li',line,list);
            if (result.issue) return;
            node('p','Only the listed answers will change. Check the table and directions before approving.',body);
            button('Use checked values',body,()=>{
                if (!current()) return;
                const questions=draft.questions.slice();
                questions[index]={...item,table:{...item.table,rows}};
                if (!fitsDraft({...draft,questions},state.draftRev)) {
                    status.textContent='The revised draft is too large to save. Shorten it before applying.';
                    return;
                }
                reset();
                apply(rows);
            });
        } catch {
            if (current()) status.textContent='Could not check these values. Review the answers and grading rules, then reopen this check.';
        }
    });
}
