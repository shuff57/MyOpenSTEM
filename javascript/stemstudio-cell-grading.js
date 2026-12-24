// Match stemStudioUnconfirmedTableCell. Approving the entire worksheet does
// not turn a placeholder into an answer. Literal text and dropdown options
// are deliberate grading choices and keep their ordinary meanings.
export function suggestedTableMarker(item,cell) {
    return !!item.worksheetImport && !['text','written'].includes(cell?.grading) && !cell?.options?.length &&
        /^(?:review|unknown|undetermined|unresolved|unreadable|not enough information|null|\?+|_{2,}|\[blank\]|\[\]|\{\}|\[\[\]\])$/i
            .test(String(cell?.answer??'').trim());
}

// Bind server-derived grading to the exact question it checked. Keep it out
// of author data, exports, Undo and approvals. In particular a delayed save
// cannot label the cells of a newer table, even after a row or card moves.
const checkedTables=new WeakMap();
const signature=item=>JSON.stringify([item.prompt,item.table]);
export function recordTableModes(draft,modes,live=draft) {
    let changed=false;
    for (const [index,rows] of Object.entries(modes || {})) {
        const sent=draft?.questions?.[index], item=live?.questions?.[index];
        if (sent?.type!=='table' || item?.type!=='table' || !item.worksheetImport) continue;
        const key=signature(sent);
        if (item!==sent && key!==signature(item)) continue;
        checkedTables.set(item,{key,rows:Object.freeze({...rows})});
        changed=true;
    }
    return changed;
}
export function tableModes(item) {
    const entry=checkedTables.get(item);
    if (entry && entry.key===signature(item)) return entry.rows;
}

// An edit may already have mutated the previous question object when Undo
// records it. Retain only references to the checked signatures and immutable
// row codes. Validate against the restored values, never a title or file.
export function rememberTableModes(questions) {
    const known=[];
    questions.forEach((item,i)=>{
        const entry=checkedTables.get(item);
        if (entry) known.push([i,entry]);
    });
    return restored=>{
        for (const [i,entry] of known) {
            const item=restored[i];
            if (item?.type==='table' && item.worksheetImport && signature(item)===entry.key)
                checkedTables.set(item,entry);
        }
    };
}

const suggestions={
    review:['manual','Check format','Students write the full response for you to grade. Check the format and units before choosing an automatic rule.'],
    written:['manual','Written response','Students write a response for you to grade.'],
    code:['automatic','Exact code','Students must match the code, including capitalization and leading zeros.'],
    genotype:['automatic','Exact genotype','Students must match uppercase and lowercase letters. If either allele order is valid, add the other spelling in Also accept.'],
    places:['automatic','Fixed decimal places','Students must enter the stated number of decimal places. Any unit printed beside the answer is already supplied.'],
    exact:['automatic','Exact number','The value must match exactly. Equivalent numeric spellings are accepted.'],
    rounded:['automatic','Exact rounded value','Only the rounded value in the key is accepted. To accept more precise answers, choose Number, keep only the number and enter a tolerance.'],
    unsure:['automatic','Check rounding','Studio cannot tell whether this key is exact or rounded, so only the exact value is accepted. To accept close answers, choose Number, keep only the number and enter a tolerance.'],
    automatic:['automatic','Automatic','Studio checks the answer using the column and the key. Try alternatives in the student preview.']
};
export function cellSuggestion(modes,r,c) {
    const code=modes?.[r+'.'+c];
    if (!Object.hasOwn(suggestions,code)) return null;
    const [mode,note,help]=suggestions[code];
    return {mode,note,help};
}

// A split table repeats its worked examples before the source row range.
// Keep local indexes for edits. Ignore stale metadata after structural edits.
export function worksheetRow(table,r) {
    const source=table?.sourceRows;
    const mapped=Number.isInteger(source?.first) && Number.isInteger(source.last) &&
        Number.isInteger(source.examples) && source.examples>=0 && source.first>0 &&
        source.first<=source.last && source.last<=40 && source.last-source.first+source.examples+2===table.rows?.length;
    return mapped && r>source.examples && r<table.rows.length ?
        'Worksheet row '+(source.first+r-source.examples-1):'Row '+r;
}

// Some printed tables repeat a complete set of columns side by side.
// Use the givens from this group only when both the headings and the
// arrangement of printed and answer cells repeat exactly. Otherwise show
// all givens with their column positions. Never use a key as a clue.
export function tableAnswerContext(table,r,c) {
    const headers=table.rows[0].map(text=>text.trim());
    const row=table.rows[r],n=headers.length;
    const repeated=new Set(headers).size!==n;
    let start=0,end=n;
    if (repeated && row.length===n && headers.every(Boolean)) {
        for (let width=2;width<=n/2;width++) {
            if (n%width || new Set(headers.slice(0,width)).size!==width) continue;
            if (!headers.every((h,i)=>h===headers[i%width] && typeof row[i]===typeof row[i%width])) continue;
            start=c-c%width;
            end=start+width;
            break;
        }
    }
    const label=i=>headers[i] ? headers[i]+(repeated?' (column '+(i+1)+')':'') : 'Column '+(i+1);
    const givens=[];
    for (let i=start;i<end;i++) {
        if (typeof row[i]==='string' && row[i].trim()) givens.push(label(i)+' = '+row[i].trim());
    }
    return {heading:label(c),givens};
}

// A single set of grading controls follows the active cell. Each grid cell
// owns its answer input, so switching views never duplicates a draft value.
export function cellGrading({node,button,review,changed,item}) {
    const names={'':'Use suggested rule',number:'Number with tolerance',text:'Case-sensitive text',written:'Written response'};
    const wrap=node('div');
    wrap.className='studio-cell-grading';
    const mode=node('select',null,node('label','Grade this answer as',wrap));
    mode.dataset.reviewField='grading';
    for (const [value,name] of Object.entries(names)) mode.add(new Option(name,value));
    const tolerance=node('input',null,node('label','Absolute tolerance',wrap));
    tolerance.dataset.reviewField='tolerance';
    tolerance.type='text';
    tolerance.inputMode='decimal';
    const note=node('div',null,wrap);
    note.setAttribute('role','status');
    let current;
    function refresh() {
        if (!current || review.hidden) return;
        const {cell}=current;
        mode.value=cell.grading || '';
        const choices=!!cell.options?.length,alternatives=!!cell.accept?.length;
        const badList=Object.hasOwn(cell,'accept') && (!Array.isArray(cell.accept) || cell.accept.length>8 ||
            cell.accept.some(a=>typeof a!=='string' || !a.trim() || [...a.trim()].length>120 || /[\x00-\x1f\x7f]/.test(a)));
        const written=mode.value==='written',numeric=mode.value==='number';
        for (const option of mode.options) {
            option.disabled=option.value!==mode.value && (!!option.value && choices ||
                option.value==='written' && alternatives);
        }
        tolerance.parentElement.hidden=!numeric;
        if (tolerance.value!==(cell.tolerance??'')) tolerance.value=cell.tolerance??'';
        const error=choices && mode.value?'Clear dropdown choices to keep this rule.':
            badList?'Edit Also accept. Enter up to eight alternatives of 120 characters or fewer.':
            choices && alternatives && cell.accept.some(a=>a.trim()!==String(cell.answer).trim())?
                'A dropdown has one correct choice. Clear Also accept or remove the dropdown choices.':
            written && alternatives?'Clear alternatives to use a written response.':
            !written && !choices && [cell.answer,...(cell.accept || [])].some(a=>/[*·⋅]or[*·⋅]/i.test(a))?
                'Remove the *or* separator. Enter alternatives in Also accept, separated by commas.':
            numeric && alternatives && cell.accept.some(a=>!/^[-+−]?(?:\d+(?:\.\d+)?|\.\d+)$/.test(a.trim()))?
                'Use decimal numbers in Also accept or choose a different grading rule.':
            numeric && (!tolerance.value.trim() || !Number.isFinite(Number(tolerance.value)) ||
                Number(tolerance.value)<0)?'Enter a tolerance of zero or more.':'';
        note.classList.toggle('studio-error',!!error);
        const advice=!mode.value && !choices && cellSuggestion(tableModes(item),current.r,current.c);
        const message=error || (choices?'The dropdown determines the answer. Clear its choices to change the rule.':
            written?'Students write a response for review. The reference is optional and stays in the teacher draft.':
            numeric?'Use decimal values. Zero requires an exact value. The tolerance applies to each listed answer. Put units in the heading.':
            mode.value==='text'?'Match the listed spellings and capitalization. No automatic synonyms.':
            advice?.help || 'Studio uses the directions, heading and key to suggest a rule. Check the student preview.')+
            (alternatives && !written?' Clear alternatives to switch to a written response.':'');
        if (note.textContent!==message) note.textContent=message;
    }
    function register(row,index,open,describeEquation) {
        const {cell,r,c,td,fields}=row;
        const edit=button('',td,()=>{open(index);mode.focus();});
        edit.className='studio-cell-rule';
        row.refreshRule=()=>{
            describeEquation();
            const written=cell.grading==='written';
            const name=written?'Teacher reference (optional)':'Answer';
            const input=fields.querySelector('[data-review-field="answer"]');
            input.parentElement.firstChild.textContent=name;
            input.setAttribute('aria-label',name+', row '+r+', column '+(c+1));
            for (const key of ['options','accept']) {
                const control=fields.querySelector('[data-review-field="'+key+'"]');
                // Keep conflicting saved entries reachable until the
                // teacher clears them. A dropdown has a single key.
                const empty=!Object.hasOwn(cell,key) || (key==='accept' && Array.isArray(cell.accept) && !cell.accept.length);
                control.parentElement.hidden=empty &&
                    (key==='options'?!!cell.grading:written || !!cell.options?.length);
            }
            edit.textContent=cell.grading?names[cell.grading]:'Edit grading';
            edit.setAttribute('aria-label',edit.textContent+', row '+r+', column '+(c+1));
            if (current===row) refresh();
        };
        row.refreshRule();
    }
    mode.onchange=()=>{
        if (!current) return;
        const {cell}=current;
        if (mode.value) cell.grading=mode.value;
        else delete cell.grading;
        if (mode.value==='number') cell.tolerance??='0';
        else delete cell.tolerance;
        current.refreshRule();
        changed();
    };
    tolerance.oninput=()=>{
        if (current?.cell.grading!=='number') return;
        current.cell.tolerance=tolerance.value;
        refresh();
        changed();
    };
    const mountBlanks=context=>blankKeys({...context,node,button,review,changed});
    return {wrap,register,mountBlanks,refresh,show:row=>{current=row;refresh();}};
}

const mounted=new WeakMap();

// A blank with any authored grading rule needs its own decision. Do not
// discard a tolerance, switch a dropdown or treat an alternative as a key.
function retainedRule(cell) {
    if (Object.hasOwn(cell,'options')) return 'Dropdown choices';
    if (Object.hasOwn(cell,'accept') && (!Array.isArray(cell.accept) || cell.accept.length))
        return 'Alternative answers';
    if (Object.hasOwn(cell,'grading') || Object.hasOwn(cell,'tolerance')) return 'Custom grading';
    return '';
}

function blankKeys({item,card,tools,answers,showAnswer,renderDraft,node,button,review,changed}) {
    // Structural edits rebuild the table inside the same wrapper.
    const table=review.parentElement;
    mounted.get(table)?.abort();
    if (!answers.length) return;
    const controller=new AbortController();
    mounted.set(table,controller);
    const missing=()=>answers.filter(({cell})=>cell.grading!=='written' &&
        typeof cell.answer==='string' && (!cell.answer.trim() || suggestedTableMarker(item,cell)));
    const reviewLabel=()=>answers.some(({cell})=>suggestedTableMarker(item,cell))
        ? 'Review unresolved keys' : 'Review blank keys';
    const launch=button('',tools,open);
    launch.setAttribute('aria-haspopup','dialog');
    let checkSelection;
    function refresh() {
        const count=missing().length;
        launch.hidden=!count;
        const text=reviewLabel()+' ('+count+')';
        // A prior field can dispatch change during a tap. Replacing the
        // button's text node at that moment interrupts the click in WebKit.
        if (launch.textContent!==text) launch.textContent=text;
        checkSelection?.();
    }
    for (const event of ['input','change','studio-edit'])
        card.addEventListener(event,refresh,{signal:controller.signal});
    refresh();
    function open() {
        const blanks=missing();
        if (!blanks.length || !launch.isConnected || table.querySelector('dialog[open]') || item.type!=='table') return;
        const parent=card.parentElement,index=Array.from(parent.children).indexOf(card);
        const original=JSON.stringify(item),rows=item.table.rows;
        const dialog=node('dialog',null,table);
        dialog.className='studio-figure-file studio-redraw';
        dialog.style.maxWidth='min(94vw,42rem)';
        const name=reviewLabel();
        dialog.setAttribute('aria-label',name);
        const heading=node('div',null,dialog);
        heading.className='studio-section-heading';
        heading.style.flexWrap='nowrap';
        const title=node('h2',name,heading);
        title.style.fontSize='clamp(1.125rem,4vw,1.45rem)';
        title.tabIndex=-1;
        title.autofocus=true;
        button('Cancel',heading,()=>dialog.close());
        const explain=text=>{node('p',text,dialog).style.marginBlock='.5rem';};
        explain('Enter a key for automatic grading or select written responses to grade by hand. Shares stay the same.');
        if (blanks.some(({cell})=>suggestedTableMarker(item,cell)))
            explain('Check imported placeholders before assigning. Choose Case-sensitive text in a cell if the placeholder is the intended answer.');
        const proposal=table.querySelector('details[data-rounded-mass]');
        let compare;
        if (proposal?.querySelector('button:enabled')) {
            compare=button('Review rounded mass estimates',dialog,()=>{
                if (!valid() || !proposal.querySelector('button:enabled')) return;
                dialog.close();
                proposal.open=true;
                proposal.querySelector('summary').focus();
            });
            compare.style.whiteSpace='normal';
            explain('Check the rounding convention first. Edits disable estimates until undone.');
        }
        const count=blanks.filter(({cell})=>!retainedRule(cell)).length;
        if (count<blanks.length)
            explain('Open cells with choices, alternatives or custom grading individually. Their rules stay in place.');
        const choices=[];
        const allLabel=node('label',null,dialog);
        allLabel.className='studio-inline';
        allLabel.style.minHeight='44px';
        const all=node('input',null,allLabel);
        all.type='checkbox';
        node('strong','Select all eligible cells',allLabel);
        allLabel.hidden=!count;
        const list=node('div',null,dialog);
        list.setAttribute('role','list');
        list.setAttribute('aria-label','Cells without a key');
        list.style.cssText='max-height:min(44dvh,25rem);overflow:auto;padding:.25rem';
        for (const entry of blanks) {
            const {cell,r,c}=entry;
            const blocked=retainedRule(cell);
            const row=node('div',null,list);
            row.setAttribute('role','listitem');
            row.style.cssText='display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:.6rem;border-top:1px solid var(--stem-border,#ccc);padding:.35rem 0';
            const name=worksheetRow(item.table,r)+', column '+(c+1);
            const label=node('label',null,row);
            label.className='studio-inline';
            label.style.cssText='min-height:44px;min-width:0;margin:0';
            const box=node('input',null,label);
            box.type='checkbox';
            box.disabled=!!blocked;
            const text=node('span',null,label);
            const header=rows[0][c].trim();
            const {givens}=tableAnswerContext(item.table,r,c);
            text.style.overflowWrap='anywhere';
            const shares=cell.weight>1?' · '+cell.weight+' shares':'';
            node('strong',(header || 'Column '+(c+1))+shares,text);
            const placeholder=suggestedTableMarker(item,cell)?'Imported placeholder':'';
            const detail=node('small',[name,...givens,cell.label,placeholder,blocked].filter(Boolean).join(' · '),text);
            detail.style.display='block';
            if (!blocked) {
                choices.push({entry,box});
                box.onchange=update;
            }
            const enter=button('Enter key',row,()=>{
                if (!valid()) return;
                dialog.close();
                showAnswer(answers.indexOf(entry));
            });
            enter.setAttribute('aria-label','Enter key, '+name);
        }
        const controls=node('div',null,dialog);
        // A long table can have 160 fields and buttons in the list.
        // Keep the action one Tab from Select all.
        if (blanks.length>8) list.before(controls);
        controls.style.cssText='position:sticky;background:var(--stem-paper,#fff);padding-block:.3rem';
        controls.style[blanks.length>8?'top':'bottom']='0';
        const status=node('div',null,controls);
        status.setAttribute('role','status');
        const actions=node('div',null,controls);
        actions.className='studio-actions';
        actions.style.marginTop='.4rem';
        const apply=button('Use written review',actions,()=>{
            if (!valid()) return;
            const selected=choices.filter(({box})=>box.checked);
            if (!selected.length) return;
            dialog.close();
            // One deliberate edit, separate from recent typing. The normal
            // draft path clears approval and seals and records a single Undo.
            launch.focus({preventScroll:true});
            for (const {entry} of selected) entry.cell.grading='written';
            changed();
            renderDraft();
            const next=missing()[0] || selected[0].entry;
            parent.children[index]?.querySelector('.studio-table-editor')?.studioReviewAnswer(answers.indexOf(next));
        });
        apply.className='studio-primary';
        apply.hidden=!count;
        const total=answers.reduce((sum,{cell})=>sum+(cell.weight??1),0);
        let stale=false;
        function valid() {
            if (!dialog.open || !dialog.isConnected) return false;
            if (!stale && parent.children[index]===card && item.table?.rows===rows &&
                blanks.every(({cell,r,c})=>rows[r]?.[c]===cell) && JSON.stringify(item)===original) return true;
            stale=true;
            all.disabled=apply.disabled=true;
            if (compare) compare.disabled=true;
            list.inert=true;
            status.textContent='Question changed. Close and review the current blank keys.';
            return false;
        }
        function update() {
            if (!valid()) return;
            const selected=choices.filter(({box})=>box.checked);
            const shares=selected.reduce((sum,{entry})=>sum+(entry.cell.weight??1),0);
            all.indeterminate=!!selected.length && selected.length<count;
            all.checked=!!count && selected.length===count;
            apply.disabled=!selected.length;
            status.textContent=count ? selected.length+' of '+count+' selected · '+shares+' of '+total+' shares in this change.' :
                'Open each blank to check its settings and enter a key.';
        }
        all.onchange=()=>{
            for (const {box} of choices) box.checked=all.checked;
            update();
        };
        checkSelection=valid;
        dialog.onclose=()=>{ if (checkSelection===valid) checkSelection=null; dialog.remove(); };
        dialog.showModal();
        update();
    }
}
