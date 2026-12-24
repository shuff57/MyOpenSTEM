import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import {partCents} from './stemstudio-credits.js?v=1';
import {pinBoard,pinHundredths} from './stemstudio-pins.js?v=8';
import {figureQuestion,newFigureField} from './stemstudio-figure-question.js?v=14';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';

const types={number:'Number',string:'Short text',numfunc:'Expression'};

// Set course details before adding a question, both for a prospective
// size check and for the actual draft. Never replace a teacher's destination.
export function setPickerSection(draft,entry,question) {
    if (!entry?.course || !entry.chapter || !entry.section) return;
    question.librarySection=entry.section.slice(0,160);
    question.sourceLabel=(entry.course+' · '+entry.section).slice(0,254);
    if (!draft.questions.length && !Object.values(draft.library || {}).some(value=>String(value??'').trim()))
        draft.library={book:entry.course,chapter:entry.chapter,section:question.librarySection};
}

// Keep the picker and its search intact underneath. No placeholder essay,
// draft edits or history entries until a complete native question is ready.
export function openFigureQuestion({root,node,button,field,state,api,entry,src,alt='',hide,
    checkLabels=false,active,apply,renderEngineCheck,trigger}) {
    const draft=state.draft,original=JSON.stringify(draft);
    const current=()=>dialog.open && active() && state.draft===draft && JSON.stringify(draft)===original;
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-place';
    const title='Place answers on the figure';
    dialog.setAttribute('aria-label',title);
    for (const type of ['input','change']) dialog.addEventListener(type,e=>e.stopPropagation());
    let added=false,selected=0,pins,busy=false,ready=false,removed,checked;
    let image={id:entry.id};
    const rows=[newFigureField()];
    const box=(parent,cls)=>{
        const div=node('div',null,parent);
        div.className=cls;
        return div;
    };
    const head=box(dialog,'studio-section-heading');
    node('h2','Place answer fields',head);
    button('Cancel',head,()=>dialog.close());
    dialog.addEventListener('close',()=>{
        dialog.remove();
        if (!added && trigger.isConnected) trigger.focus({preventScroll:true});
    },{once:true});

    const content=box(dialog,'studio-place-content');
    const prompt=field(content,'Question for students','',null,{rows:2});
    prompt.placeholder='What should students find or name?';
    prompt.maxLength=2000;
    prompt.autofocus=true;
    const grid=box(content,'studio-place-grid');
    const left=box(grid,'studio-place-figure');
    const toolbar=box(left,'studio-actions');
    const status=node('span',null,toolbar);
    status.setAttribute('role','status');
    const zoom=button('Zoom in',toolbar,()=>{
        const large=view.classList.toggle('studio-place-large');
        zoom.textContent=large?'Fit figure':'Zoom in';
        zoom.setAttribute('aria-pressed',String(large));
        view.tabIndex=large?0:-1;
        const pin=rows[selected].pin;
        view.scrollLeft=(pin?.x??50)/100*view.scrollWidth-view.clientWidth/2;
        view.scrollTop=(pin?.y??50)/100*view.scrollHeight-view.clientHeight/2;
        if (large) view.focus({preventScroll:true});
    });
    const view=box(left,'studio-place-viewport');
    view.setAttribute('role','region');
    view.setAttribute('aria-label','Answer positions');
    const img=node('img');
    img.alt=alt || entry.title;
    img.draggable=false;
    img.onload=()=>{
        ready=img.naturalWidth>0 && img.naturalHeight>0;
        if (ready) view.style.setProperty('--place-ratio',String(img.naturalWidth/img.naturalHeight));
        update();
    };
    img.onerror=()=>{
        ready=false;
        update();
        problem('Could not load this drawing. Cancel and choose the figure again.');
    };
    const hint=node('p','Tap the figure to place the selected field. Drag its marker or use the arrow keys to move it.',left);
    const description=field(left,'Image description for students',alt,v=>{img.alt=v || entry.title;},{rows:2});
    description.maxLength=500;
    description.placeholder='Describe the drawing and locations without giving away the answers.';
    const right=box(grid,'studio-place-answers');
    const nav=box(right,'studio-actions');
    const which=field(nav,'Edit answer','0',v=>select(Number(v),true),{choices:{}});
    const add=button('Add field',nav,()=>{
        if (busy || rows.length>=limit()) return;
        rows.push(newFigureField(rows[selected].type));
        rebuild(rows.length-1);
        center.focus();
    });
    const fields=box(right,'studio-place-fields');
    const input=(name,key,options)=>field(fields,name,'',v=>{rows[selected][key]=v;update();},options);
    const kind=input('Answer type','type',{choices:types});
    const key=input('Correct answer','answer');
    key.autocomplete='off';
    key.spellcheck=false;
    const points=input('Points','points',{type:'number',min:.01,step:.01});
    const tolerance=input('Absolute tolerance','tolerance');
    tolerance.placeholder='Default';
    tolerance.inputMode='decimal';
    tolerance.title='Use 0 for an exact answer, or leave blank for the default tolerance.';
    const variables=input('Variables','variables');
    variables.placeholder='x, y';
    const matchCase=input('Match capitalization','matchCase',{type:'checkbox'});
    const direction=input('Directions for this field (optional)','direction');
    direction.maxLength=2000;
    direction.placeholder='Give the height in meters.';
    const textHelp=node('small','Enter one answer. Add alternate spellings or keyboard forms on the saved question.',right);
    const expressionHelp=node('small','Expression grading compares values and may accept close approximations. '+
        'For an exact decimal, choose Number and set the tolerance to 0.',right);
    expressionHelp.id='studio-place-expression-help';
    variables.setAttribute('aria-describedby',expressionHelp.id);
    const coords=box(right,'studio-place-position');
    const placeTools=box(coords,'studio-actions');
    const center=button('Place at center',placeTools,()=>{
        move({x:50,y:50});
        pins.focus(selected);
    });
    const remove=button('Remove field',placeTools,()=>{
        if (rows.length===1 || busy) return;
        removed={index:selected,row:rows.splice(selected,1)[0]};
        rebuild(Math.min(selected,rows.length-1));
        restore.focus();
    });
    const restore=button('Restore field',placeTools,()=>{
        if (!canRestore() || busy) return;
        const {index,row}=removed;
        rows.splice(index,0,row);
        removed=null;
        rebuild(index);
        which.focus();
    });
    const place=box(coords,'studio-place-coords');
    const position=(name,axis,options)=>{
        const el=field(place,name,'',v=>{
            const row=rows[selected];
            if (axis==='width' && !row.pin) return;
            // Preserve an unfinished edit across focus and field changes.
            // The last drawable position is never a substitute for this value.
            if (!el.validity.valid || (axis!=='width' && v==='')) {
                (row.invalid??={})[axis]=v;
                return update();
            }
            if (row.invalid) {
                delete row.invalid[axis];
                if (!Object.keys(row.invalid).length) delete row.invalid;
            }
            const pin={x:50,y:50,...row.pin};
            if (v==='') delete pin.width;
            else pin[axis]=Number(v);
            move(pin,false,true);
        },{type:'number',max:100,step:.01,...options});
        return el;
    };
    const x=position('Left (%)','x'),y=position('Top (%)','y');
    const width=position('Width (%)','width',{min:12,max:60});
    width.placeholder='Auto';
    const limitText=node('small',null,right);
    // Review follows the contents the student will see and the keys being
    // checked. Switching fields or changing the points keeps that review.
    const clueState=()=>JSON.stringify([prompt.value,description.value,
        rows.map(r=>[r.type,r.direction,r.answer,r.tolerance,r.variables,r.matchCase,r.pin,r.invalid])]);
    let reviewed;
    const reviewLabel=checkLabels==='upload'?'I checked the image and description for answers and private details.':
        'I checked the visible labels for answer clues.';
    const confirm=checkLabels?field(content,reviewLabel,false,
        v=>{reviewed=v?clueState():undefined;},{type:'checkbox'}):null;
    function refreshReview() {
        if (confirm?.checked && reviewed!==clueState()) {
            confirm.checked=false;
            reviewed=undefined;
        }
    }

    const notice=node('p','',dialog);
    notice.tabIndex=-1;
    notice.className='studio-error';
    notice.setAttribute('role','alert');
    const footer=box(dialog,'studio-actions');
    const total=node('strong','',footer);
    const test=button('Preview as student',footer,()=>check(false));
    test.setAttribute('aria-haspopup','dialog');
    const submit=button('Add question',footer,()=>check(true));
    submit.className='studio-primary';
    const values=()=>JSON.stringify([prompt.value,description.value,confirm?.checked,rows]);
    const initial=values();
    protectDialogChanges(dialog,()=>initial!==values(),notice);
    const limit=()=>rows.every(p=>p.type==='string')?26:8;
    const canRestore=()=>removed && rows.length<Math.min(limit(),removed.row.type==='string'?26:8);
    function update() {
        refreshReview();
        const row=rows[selected],part=selected+1;
        const pin=row.pin;
        status.textContent='Field '+part+' of '+rows.length+(row.invalid?' · check position':pin?' · placed':' · choose a position');
        pins.refresh(selected);
        for (const [control,axis] of [[x,'x'],[y,'y'],[width,'width']]) {
            control.setAttribute('aria-invalid',String(row.invalid?.[axis]!==undefined));
            if (document.activeElement!==control) control.value=row.invalid?.[axis]??pin?.[axis]??'';
        }
        center.hidden=!!pin;
        center.disabled=!ready;
        width.disabled=!ready || !pin;
        remove.hidden=rows.length===1;
        restore.hidden=!canRestore();
        zoom.disabled=!ready;
        for (const [i,option] of Array.from(which.options).entries()) {
            const p=rows[i];
            const name=(i+1)+' · '+types[p.type]+(p.invalid?' · check position':!p.pin?' · unplaced':!p.answer.trim()?' · no key':'');
            if (option.text!==name) option.text=name;
        }
        for (const option of kind.options) option.disabled=rows.length>8 && option.value!=='string';
        key.maxLength=row.type==='string'?120:250;
        tolerance.parentElement.hidden=row.type!=='number';
        variables.parentElement.hidden=row.type!=='numfunc';
        matchCase.parentElement.hidden=row.type!=='string';
        textHelp.hidden=row.type!=='string';
        expressionHelp.hidden=row.type!=='numfunc';
        add.disabled=rows.length>=limit();
        const count=rows.length;
        limitText.textContent=count>1?'Up to eight mixed fields or 26 text fields. Crowded answers can start below the image.':'';
        hint.textContent=pin?'Drag a marker or move it with the arrow keys. Hold Shift to move five percent.':
            'Tap the figure to place this field, or use Place at center and the arrow keys.';
        const cents=rows.map(r=>partCents(r.points)),amount=cents.reduce((a,b)=>a+b,0)/100;
        total.textContent=count+(count===1?' field':' fields')+' · '+
            (cents.includes(null)?'Check points':amount+(amount===1?' point':' points'));
        submit.disabled=test.disabled=busy || !ready;
    }
    function select(index,reveal=false) {
        selected=index;
        which.value=String(index);
        const row=rows[index];
        for (const [el,name] of [[kind,'type'],[key,'answer'],[points,'points'],[tolerance,'tolerance'],
            [variables,'variables'],[direction,'direction']]) el.value=row[name];
        matchCase.checked=row.matchCase;
        update();
        if (reveal && row.pin) view.querySelector('[aria-pressed="true"]')?.scrollIntoView({block:'nearest',inline:'nearest'});
    }
    function move(pin,fromImage=false,fromCoordinate=false) {
        const row=rows[selected];
        const bounded=n=>pinHundredths(Math.max(0,Math.min(100,n)))/100;
        // Pointer and arrow events only carry the position. Keep a custom
        // width when the teacher moves an existing answer.
        if (!fromCoordinate && row.invalid) {
            delete row.invalid.x;
            delete row.invalid.y;
            if (!Object.keys(row.invalid).length) delete row.invalid;
        }
        row.pin={...pin,x:bounded(pin.x),y:bounded(pin.y)};
        if (fromImage && !row.answer) key.focus();
        update();
    }
    function rebuild(index) {
        which.replaceChildren();
        rows.forEach((_,i)=>{node('option','',which).value=String(i);});
        const board=node('div');
        board.className='studio-board';
        board.append(img);
        view.replaceChildren(board);
        pins=pinBoard({node,button,board,img,parts:rows,select,
            move:(pin,fromImage)=>move({...rows[selected].pin,...pin},fromImage)});
        select(index);
    }

    function problem(text,focus=notice) {
        notice.textContent=text;
        focus.focus();
        focus.scrollIntoView({block:'nearest'});
    }
    function preview(question,check) {
        const sample=node('dialog',null,root);
        sample.className='studio-figure-file studio-pin-preview';
        sample.setAttribute('aria-label','Student view');
        const top=box(sample,'studio-section-heading');
        node('h2','Student view',top);
        const close=button('Back to editing',top,()=>sample.close());
        close.autofocus=true;
        sample.onclose=()=>{
            sample.remove();
            if (dialog.open) test.focus({preventScroll:true});
        };
        node('p','Try the fields and check the drawing for answer clues. Your entries will be discarded.',sample);
        const result=box(sample,'studio-place-sample');
        sample.showModal();
        renderEngineCheck(result,check,question);
    }
    async function check(commit) {
        if (busy || !ready || !dialog.open) return;
        const stale='The draft changed. Cancel and reopen the figure from the current draft.';
        if (!current()) return problem(stale);
        if (!draft.published && draft.questions.length>=100) return problem('Start another draft after 100 questions.');
        const model=figureQuestion({title:entry.title,diagram:{...image,alt:description.value},prompt:prompt.value,rows});
        if (model.error) {
            if (model.index!==undefined) select(model.index,true);
            return problem(model.error,({prompt,alt:description,pin:rows[selected].pin?x:center,x,y,answer:key,points,
                type:kind,direction,variables,tolerance,width})[model.field]);
        }
        refreshReview();
        if (confirm && !confirm.checked) return problem(checkLabels==='upload'?
            'Check the image and description before continuing.':'Check the visible labels before continuing.',confirm);
        const token=values(),question=model.question;
        busy=content.inert=true;
        notice.textContent='';
        total.textContent='Checking the question…';
        test.disabled=submit.disabled=true;
        try {
            // Save a requested student render only after the teacher has
            // completed the question. Preview and Add share the same image.
            if (hide && !image.source) {
                const {id}=await api('renderFigure',{id:entry.id,params:hide});
                if (!dialog.open) return;
                if (typeof id!=='string' || !/^studio-[a-f0-9]{64}$/.test(id))
                    throw Error('Could not save the student image. Try again.');
                image={id,source:entry.id,params:structuredClone(hide)};
                Object.assign(question.diagram,image);
            }
            const next=draft.published?{title:'',questions:[]}:{...draft,questions:[...draft.questions]};
            setPickerSection(next,entry,question);
            next.questions.push(question);
            if (!fitsDraft(next,state.draftRev)) return problem('This question would exceed the draft size limit.');
            const signature=JSON.stringify(question);
            if (checked?.signature!==signature) {
                const {check:result}=await api('previewItem',{item:question});
                if (!dialog.open) return;
                if (result?.error) return problem(result.error);
                if (!result?.html || !Array.isArray(result.seeds))
                    return problem('The question could not be checked. Try again.');
                checked={signature,result};
            }
            if (!current() || token!==values()) return problem(stale);
            if (!commit) return preview(question,checked.result);
            added=true;
            dialog.close();
            apply(question);
        } catch (err) {
            if (dialog.open) problem('Could not check this question. '+err.message);
        } finally {
            busy=content.inert=false;
            if (dialog.open) update();
        }
    }
    for (const event of ['input','change']) content.addEventListener(event,e=>{
        notice.textContent='';
        if (e.target!==confirm) refreshReview();
    });
    rebuild(0);
    img.src=src;
    dialog.showModal();
    return dialog;
}
