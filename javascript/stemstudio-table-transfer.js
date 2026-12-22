// This action replaces one imported written response in the current draft.
// The server parses worksheet cells locally. Until Apply, edits belong only
// to the returned proposal, never to the imported question or its old key.
const protectedFields = ['qid','rubric','sketch','parts','variants','pin','bestOf','tableCells','figure','hintNotes','tolerance','sigfigs','table'];

function eligible(item) {
    return item.worksheetImport === true && item.type === 'essay' && !item.approved &&
        !protectedFields.some(key => Object.hasOwn(item,key)) && typeof item.prompt === 'string' &&
        item.prompt.includes('|') && /_{2,}|\[blank\]/i.test(item.prompt);
}

const pointsText = n => n+' point'+(n===1?'':'s');
const maxPoints = 9998;

// The proposal's points count answer cells. Native questions need whole
// points, so first fix any question at its lower or upper limit, then give
// remaining points to the largest fractional shares (worksheet order on ties).
function distribute(blocks, total) {
    const result = [];
    let pending = blocks.map(({points},i)=>({i,cells:points}));
    while (pending.length) {
        const count = pending.reduce((n,b)=>n+b.cells,0);
        const shares = pending.map(({i,cells})=>({i,numerator:cells*total}));
        const limited = shares.find(b=>b.numerator<count || b.numerator>maxPoints*count);
        if (limited) {
            result[limited.i] = limited.numerator<count ? 1 : maxPoints;
            total -= result[limited.i];
            pending = pending.filter(b=>b.i!==limited.i);
            continue;
        }
        for (const {i,numerator} of shares) {
            result[i] = Math.floor(numerator/count);
            total -= result[i];
        }
        shares.sort((a,b)=>(b.numerator%count)-(a.numerator%count));
        for (let i=0; i<total; i++) result[shares[i].i]++;
        break;
    }
    return result;
}

// An incomplete or inconsistent reply must leave the written question intact.
function validate({blocks,removeGrid}) {
    const invalid = () => { throw new Error('The worksheet rows could not be matched. Keep the written response and check the table.'); };
    if (!Array.isArray(blocks) || !blocks.length || typeof removeGrid !== 'boolean') invalid();
    let last, total = 0;
    for (const block of blocks) {
        const rows = block?.table?.rows;
        const source = block?.table?.sourceRows;
        if (typeof block?.prompt !== 'string' || !block.prompt.trim() ||
            (blocks.length>1 && (typeof block.title!=='string' || !block.title.trim())) ||
            !Array.isArray(rows) || rows.length<2 || rows.length>41 || !Array.isArray(rows[0]) ||
            !rows[0].length || rows[0].length>12 || !source ||
            ![source.examples,source.first,source.last].every(Number.isInteger) || source.examples<0 ||
            source.first<=source.examples || source.last<source.first || (last && source.first!==last+1) ||
            rows.length!==source.examples+source.last-source.first+2) invalid();
        let count = 0;
        for (const [r,row] of rows.entries()) {
            if (!Array.isArray(row) || row.length!==rows[0].length) invalid();
            for (const cell of row) {
                if (typeof cell === 'string') continue;
                if (r<=source.examples || typeof cell?.answer !== 'string' || /[\r\n]/.test(cell.answer) ||
                    (Object.hasOwn(cell,'weight') && cell.weight!==1)) invalid();
                const {options,accept} = cell;
                if (options && (!Array.isArray(options) || options.length<2 || options.length>6 ||
                    options.some(v=>typeof v!=='string' || !v.trim()) || new Set(options).size!==options.length ||
                    (cell.answer && !options.includes(cell.answer)))) invalid();
                // Native choice scoring accepts one option by index. Never
                // present alternate text as accepted on a dropdown.
                if (accept && (!Array.isArray(accept) || accept.length>8 || (options && accept.length) ||
                    accept.some(a=>typeof a!=='string' || !a.trim() || Array.from(a).length>120))) invalid();
                count++;
            }
        }
        if (!count || count>80 || count!==block.points) invalid();
        last = source.last;
        total += count;
    }
    return total;
}

function transfer(item,block,split,removeGrid) {
    // In particular, keep the teacher reference, page, library section and
    // unrelated warnings. Split copies must not share mutable figure settings.
    const next = structuredClone(item);
    next.type = 'table';
    next.prompt = block.prompt;
    next.table = block.table;
    next.points = block.points;
    if (split) next.title = block.title;
    if (removeGrid) delete next.diagram;
    for (const key of ['answerCheck','answerSeal','sourceCheck','verification','responseLayout','tableCells']) delete next[key];
    const merged = 'Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.';
    next.sourceWarning = (next.sourceWarning || '').replace(merged,'').trim() || 'Review the table keys and points before assigning.';
    next.approved = next.verified = next.answerVerified = false;
    return next;
}

export function mountTableTransfer({item,card,review,node,button,field,api,message,state,cropSources,invalidateDraft,renderDraft}) {
    if (item.type!=='essay' || !item.worksheetImport) return;
    const open = button('Create answer cells',review,start);
    open.setAttribute('aria-haspopup','dialog');
    const refresh = () => { open.hidden = !eligible(item); };
    refresh();
    // The card also clears approval on input. Check eligibility afterwards.
    for (const event of ['input','change','studio-edit']) card.addEventListener(event,()=>queueMicrotask(refresh));

    async function start() {
        if (state.busy || open.disabled || !card.isConnected || !eligible(item)) return;
        const draft = state.draft;
        const index = draft.questions.indexOf(item);
        const parent = card.parentElement;
        const original = JSON.stringify(item);
        const source = cropSources.get(item);
        const current = () => !state.busy && state.draft===draft && draft.questions[index]===item &&
            parent.children[index]===card && card.isConnected && cropSources.get(item)===source &&
            eligible(item) && original===JSON.stringify(item);
        if (!current()) return;
        open.disabled = true;
        const dialog = node('dialog',null,card);
        dialog.className = 'studio-figure-file studio-label-review';
        dialog.style.scrollPaddingBlock = '0';
        dialog.setAttribute('aria-label','Create answer cells');
        // Scroll only the rows. A sticky toolbar over an input can hide
        // the current answer on a phone or at high browser zoom.
        const frame = node('div',null,dialog);
        frame.style.cssText = 'display:grid;grid-template-rows:auto minmax(0,1fr) auto auto;max-height:calc(92dvh - 3.5rem)';
        const heading = node('h2','Create answer cells',frame);
        heading.tabIndex = -1;
        heading.autofocus = true;
        const body = node('div',null,frame);
        body.tabIndex = 0;
        body.setAttribute('role','region');
        body.setAttribute('aria-label','Review worksheet rows');
        body.style.cssText = 'overflow:auto;scroll-padding-block:.75rem;padding-inline:.25rem';
        const error = node('div','',frame);
        error.className = 'studio-error';
        error.setAttribute('role','alert');
        const actions = node('div',null,frame);
        actions.className = 'studio-actions';
        actions.style.cssText = 'display:grid;grid-template-columns:minmax(0,1fr) auto;margin:0;padding-top:.5rem;border-top:1px solid var(--stem-border,#d6cbbb)';
        const status = node('small','Reading the worksheet table…',actions);
        status.setAttribute('role','status');
        const cancel = button('Cancel',actions,()=>dialog.close());
        cancel.style.justifySelf = 'start';
        // The ordinary question editor listens for bubbling edits and would
        // otherwise invalidate the original answer on a canceled proposal.
        for (const event of ['input','change']) dialog.addEventListener(event,e=>e.stopPropagation());
        const discard = () => { if (dialog.open) dialog.close(); };
        card.addEventListener('studio-remove',discard);
        dialog.onclose = () => {
            card.removeEventListener('studio-remove',discard);
            dialog.remove();
            open.disabled = false;
            if (open.isConnected && !open.hidden) open.focus({preventScroll:true});
        };
        dialog.showModal();
        function valid(expectedCount) {
            if (!dialog.open) return false;
            let reason;
            if (!current()) reason = 'This question changed. Reopen it before creating answer cells.';
            else if (draft.questions.length-1+expectedCount>100)
                reason = 'Creating '+expectedCount+' table questions would exceed the 100-question draft limit. Remove a question first.';
            if (!reason) return true;
            dialog.close();
            message(reason+' The draft was not changed.',true);
            return false;
        }

        try {
            const proposal = await api('tableTransfer',{item});
            if (!dialog.open) return;
            const total = validate(proposal);
            const {blocks,removeGrid} = proposal;
            if (!valid(blocks.length)) return;
            const split = blocks.length>1;
            const count = split ? blocks.length+' table questions' : 'one table question';
            const artwork = !item.diagram ? '' : removeGrid ? ' The cells replace the table image.' : ' The original figure stays.';
            node('p','Replace this response with '+count+'.'+artwork,body);
            const scoring = node('section',null,body);
            scoring.className = 'studio-cell-review';
            const summary = node('strong',null,scoring);
            summary.id = 'studio-transfer-total-'+index;
            const toolbar = node('div',null,scoring);
            toolbar.className = 'studio-actions';
            toolbar.style.cssText = 'align-items:end;margin-block:.5rem';
            const min = blocks.length, max = min*maxPoints;
            // Preserve a supplied total by default. Older unmarked imports
            // use one point per cell until the teacher chooses a different total.
            const sourcePoints = proposal.sourcePoints;
            if (sourcePoints!==undefined && (!Number.isInteger(sourcePoints) || sourcePoints!==item.points || sourcePoints<1 || sourcePoints>maxPoints))
                throw new Error('The original points changed. Reopen the table to check the total.');
            const points = field(toolbar,'Total points',Math.max(min,sourcePoints??total),null,{type:'number',min,max,step:1});
            points.inputMode = 'numeric';
            points.required = true;
            points.setAttribute('aria-describedby',summary.id);
            points.parentElement.style.cssText = 'margin:0;max-width:8rem';
            const preset = (label,value)=>button(label,toolbar,()=>{
                points.value = value;
                update();
            });
            if (item.points<min) {
                preset('Use minimum · '+pointsText(min),min);
                node('p','This response was worth '+pointsText(item.points)+'. Each of the '+min+' new questions needs at least 1 whole point, so the minimum total is '+pointsText(min)+'.',scoring);
            } else if (item.points!==total) preset('Keep '+pointsText(item.points),item.points);
            preset('1 point per cell',total);
            const allocations = [];
            if (split) {
                for (const block of blocks) {
                    const {first,last} = block.table.sourceRows;
                    const range = first===last ? 'Row '+first : 'Rows '+first+'–'+last;
                    const line = node('div',range+' · '+block.points+' cell'+(block.points===1?'':'s')+' · ',scoring);
                    allocations.push(node('strong',null,line));
                }
                node('small','Points are split by answer cell count. Within each question, all answer cells are worth the same.',scoring);
            } else node('small',total+' answer cells share the points equally.',scoring);
            points.addEventListener('input',update);
            if (item.referenceKey) {
                const key = field(body,'Original key (teacher only)',item.referenceKey,null,{rows:3});
                key.readOnly = true;
                key.style.cssText = 'font:normal .9rem/1.4 monospace';
            }
            node('p','Check suggested answers against the worksheet. Complete empty keys in the draft before assigning.',body);

            const entries = [], headings = [];
            let active = -1;
            for (const [b,block] of blocks.entries()) {
                const {rows,sourceRows} = block.table;
                if (split) headings.push(node('h3',null,body));
                if (!b || block.prompt!==blocks[0].prompt) node('p',block.prompt,body).style.whiteSpace='pre-wrap';
                const header = c => rows[0][c].trim() || 'Column '+(c+1);
                for (let r=1; r<rows.length; r++) {
                    if (b && r<=sourceRows.examples) continue;
                    const row = rows[r];
                    const n = r<=sourceRows.examples ? r : sourceRows.first+r-sourceRows.examples-1;
                    const example = r<=sourceRows.examples;
                    const group = node(example?'details':'section',null,body);
                    group.className = 'studio-cell-review';
                    group.style.marginBlock = '.6rem';
                    node(example?'summary':'strong','Worksheet row '+n+(example?' · Example':''),group);
                    const givens = row.flatMap((value,c) => typeof value==='string' && value.trim() ? [header(c)+' = '+value] : []);
                    if (givens.length) node('div',givens.join(' · '),group);
                    const fields = node('div',null,group);
                    fields.className = 'studio-fields';
                    for (const [c,cell] of row.entries()) {
                        if (typeof cell==='string') continue;
                        const label = 'Column '+(c+1)+(rows[0][c].trim()?' · '+header(c):'')+(cell.label?' · '+cell.label:'');
                        const choices = cell.options ? Object.fromEntries([['','Leave empty'],...cell.options.map(v=>[v,v])]) : null;
                        const input = field(fields,label,cell.answer,null,{choices});
                        input.setAttribute('aria-label','Row '+n+', '+label);
                        input.autocomplete = 'off';
                        const position = entries.push({input,cell,b,r,c})-1;
                        input.addEventListener('focus',()=>{active=position;});
                        input.addEventListener(choices?'change':'input',update);
                        if (cell.accept?.length) {
                            const note = node('small',null,input.parentElement);
                            const show = () => {
                                note.textContent = input.value.trim()===cell.answer ?
                                    'Also accepted · '+cell.accept.join(', ') : 'This edit removes the previous alternate answers.';
                            };
                            input.addEventListener(choices?'change':'input',show);
                            show();
                        }
                    }
                }
            }
            const empty = entry => !entry.input.value.trim();
            const jump = button('Next empty',actions,()=>{
                for (let i=1; i<=entries.length; i++) {
                    const entry = entries[(active+i)%entries.length];
                    if (empty(entry)) return focus(entry.input);
                }
            });
            actions.insertBefore(jump,cancel);
            jump.style.justifySelf = 'end';
            const apply = button('Apply to draft',actions,()=>{
                apply.focus({preventScroll:true});
                if (!valid(blocks.length)) return;
                const allocation = readPoints();
                if (!allocation) {
                    error.textContent = summary.textContent;
                    focus(points);
                    return;
                }
                for (const {cell,input} of entries) {
                    const answer = input.value.trim();
                    if (Array.from(answer).length>120 || /^(?:_{2,}|\[blank\]|\?+)$/i.test(answer) ||
                        (answer && cell.options && !cell.options.includes(answer))) {
                        error.textContent = 'Enter an answer up to 120 characters or leave the cell empty.';
                        input.setCustomValidity(error.textContent);
                        focus(input);
                        input.reportValidity();
                        return;
                    }
                }
                for (const {cell,input} of entries) {
                    const answer = input.value.trim();
                    if (answer!==cell.answer) delete cell.accept;
                    cell.answer = answer;
                }
                const next = blocks.map((block,i)=>transfer(item,{...block,points:allocation[i]},split,removeGrid));
                const first = entries.find(empty) || entries[0];
                dialog.close();
                if (cropSources.has(item)) for (const question of next) cropSources.set(question,source);
                draft.questions.splice(index,1,...next);
                invalidateDraft();
                renderDraft();
                const label = 'Answer, row '+first.r+', column '+(first.c+1);
                parent.children[index+first.b]?.querySelector('[aria-label="'+label+'"]')?.focus();
                message('Created '+count+' worth '+pointsText(points.valueAsNumber)+' total. '+(empty(first)?'Finish the empty keys and review before assigning.':'Review the keys and points before assigning.'));
            });
            apply.className = 'studio-primary';
            function focus(input) {
                input.focus({preventScroll:true});
                input.scrollIntoView({block:'center',inline:'nearest'});
            }
            function readPoints() {
                const value = points.valueAsNumber;
                const ok = Number.isInteger(value) && value>=min && value<=max;
                const allocation = ok ? distribute(blocks,value) : null;
                const note = !ok ? 'Enter a whole number from '+min+' to '+max+' for total points.' :
                    item.points===value ? 'Total stays at '+pointsText(value)+'.' :
                    'Total changes from '+pointsText(item.points)+' to '+pointsText(value)+'.';
                if (summary.textContent===note) return allocation;
                points.setAttribute('aria-invalid',String(!ok));
                summary.textContent = note;
                allocations.forEach((el,i)=>{
                    el.textContent = ok ? pointsText(allocation[i]) : '—';
                    headings[i].textContent = blocks[i].title+(ok ? ' · '+el.textContent : '');
                });
                return allocation;
            }
            function update(event) {
                if (event) event.target.setCustomValidity('');
                error.textContent = '';
                const missing = entries.filter(empty).length;
                jump.disabled = !missing;
                const ok = readPoints();
                const report = (ok ? pointsText(points.valueAsNumber) : 'Check total points')+' · '+
                    (missing ? missing+' empty' : total+' filled · Review required');
                if (status.textContent!==report) status.textContent = report;
            }
            update();
        } catch (err) {
            if (!dialog.open) return;
            status.textContent = '';
            error.textContent = err.message || 'The table could not be read. Your draft is unchanged.';
        }
    }
}
