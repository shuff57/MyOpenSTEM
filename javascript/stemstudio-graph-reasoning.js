import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import {graphDrawing,graphTime} from './stemstudio-graph-redraw-model.js?v=4';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';

// Keep the actual drawing and its private worksheet image. This changes the
// response fields on one card. It never infers an answer from a slope or key.
const core=['type','prompt','points','referenceKey','rubric'];
const allowed=new Set([...core,'parts','diagram','worksheetImport','title','librarySection','sourcePage',
    'sourceLabel','sourceWarning','sourceCheck','answerCheck','answerSeal','verified','answerVerified','verification','approved']);
const basic=['essay','string','number','choices','multans'];
const stale='The question changed. Close this review and reopen the current graph.';
const warning='Check the graph, correct choices, written response and point values before approving.';
const plain=text=>typeof text==='string' && text.trim() && !/\0|\{\{|_{2,}|\[\s*blank\s*\]/i.test(text);
// Ignore invisible paste artifacts only for comparison. Preserve the
// teacher's spelling, symbols, subscripts and units in the actual choice.
const normalize=s=>s.normalize('NFKC').replace(/\p{Default_Ignorable_Code_Point}/gu,'').trim().replace(/\s+/g,' ').toLowerCase();
const cents=value=>{
    const n=Number(value);
    return /^(?:\d+(?:\.\d{1,2})?|\.\d{1,2})$/.test(String(value).trim()) &&
        n>0 && n<=9998 && Math.round(n*100)/100===n ? Math.round(n*100) : 0;
};
const points=n=>n/100+(n===100?' point':' points');

function unsupportedOptions(p) {
    if (!['choices','multans'].includes(p.type)) return false;
    const valid=p.type==='choices'?/^(?:correct|wrong[1-3])$/:/^(?:correct[2-6]?|wrong[1-6])$/;
    return Object.keys(p).some(k=>/^(?:correct|wrong)\d*$/.test(k) && !valid.test(k) && p[k]);
}

// A static graph has no verified vertices, units or labels. Offer only a
// result followed by a separate request for an explanation. Use student
// directions alone. A reference may discuss several different answers.
function cropChoice(item) {
    if (item.type!=='essay' || !plain(item.prompt) ||
        Object.keys(item.diagram).some(k=>!['id','alt','pdfObjects'].includes(k)) ||
        !plain(item.diagram.alt) || !/\b(?:graph|line[ -]chart)\b/i.test(item.prompt) ||
        /\b(?:graph paper|draw|plot|sketch|label|calculate|mark|match|circle|round)\b/i.test(item.prompt) ||
        ['referenceKey','rubric','hintNotes'].some(k=>Object.hasOwn(item,k) && typeof item[k]!=='string')) return '';
    const question=item.prompt.trim().match(/^([^?]+)\?\s*(.+)$/s);
    if (!question) return '';
    const reason=question[2];
    if (!/^(?:explain|justify)\b[^.!?]*[.!]?$/i.test(reason) &&
        !/^(?:why(?: or why not)?|how (?:do|can|could|did) (?:you|we) (?:know|tell))\?$/i.test(reason)) return '';
    if (/\b(?:and|also|then|name|record|select|find|list|write)\b/i.test(reason)) return '';
    const ask=question[1].split(/[.!]\s+|\n/).at(-1).trim();
    if (/\b(?:or|and|why|explain|justify|you|we|what|where|how)\b/i.test(ask)) return '';
    if (/^(?:did|is|was|are|were|do|does|has|have|could|would|can)\s+\S/i.test(ask)) return 'binary';
    if (/^when\b.+\b(?:fastest|slowest|steepest|flattest)\b/i.test(ask) ||
        /^which (?:time )?(?:intervals?|segments?)\s+\S/i.test(ask)) return 'custom';
    return '';
}

function candidates(item) {
    if (item?.worksheetImport!==true || !['essay','multipart'].includes(item.type) ||
        !Number.isInteger(item.points) ||
        !cents(item.points) || !item.diagram || item.diagram.labels || item.diagram.allowPartialPins ||
        typeof item.prompt!=='string' || (item.prompt && !plain(item.prompt)) ||
        (item.sourceWarning!==undefined && typeof item.sourceWarning!=='string')) return [];
    const drawing=graphDrawing(item);
    if (!drawing || (!drawing.model && !cropChoice(item))) return [];
    if (Object.keys(item).some(k=>!allowed.has(k) && (drawing.model || k!=='hintNotes'))) return [];
    if (item.type==='essay') return !item.parts && plain(item.prompt) ? [0] : [];
    const parts=item.parts;
    if (!Array.isArray(parts) || parts.length<2 || parts.length>=8 || item.rubric ||
        parts.some(p=>!basic.includes(p?.type) || !cents(p.points) || p.pin || p.variants ||
            p.qid || p.diagram || p.parts || p.responseLayout || unsupportedOptions(p)) ||
        parts.reduce((sum,p)=>sum+cents(p.points),0)!==100*item.points) return [];
    // Inserting another field would shift positional references.
    const mentionsPart=/\bparts?\s+(?:\d+|[A-Z]\b)|\b(?:previous|next|following|prior|above)\s+(?:answer|part)\b/i;
    if ([item,...parts].some(p=>mentionsPart.test(p.prompt) || mentionsPart.test(p.referenceKey || ''))) return [];
    // Reopening a split must not invite another split of its explanation.
    // Both parts are already editable in the normal question editor.
    const splitBefore=item.sourceWarning?.includes(warning);
    return parts.flatMap((p,i)=>p.type==='essay' && cents(p.points)>=2 && plain(p.prompt) &&
        !(splitBefore && ['choices','multans'].includes(parts[i-1]?.type)) &&
        Object.keys(p).every(k=>core.includes(k)) ? [i] : []);
}

function intervals({x,points}) {
    const labels=points.map(p=>p.label.trim());
    const named=labels.every(Boolean) && new Set(labels.map(normalize)).size===points.length;
    return {named,options:points.slice(1).map((p,i)=>named ?
        labels[i]+' to '+labels[i+1] : x.label+' from '+graphTime(x,points[i].x)+' to '+graphTime(x,p.x))};
}

function refersToOptions(value) {
    if (/\b(?:all|none|both|either|neither) (?:of )?(?:the )?(?:(?:answers|choices|options) )?(?:above|below|preceding|following)\b/.test(value))
        return true;
    // A and B can be graph points. Require an explicit reference to the
    // shuffled answer list, with complete letter or number labels.
    const list=value.match(/\b(?:answers?|choices?|options?) (.+)$/);
    if (!list) return false;
    const labels=list[1].replace(/\.$/,'').replace(/ (?:only|(?:is|are) (?:true|false|correct))$/,'');
    return labels.split(/ *, *(?:(?:and|or|nor) )?| *& *| (?:and|or|nor) /).every(label=>
        /^(?:(?:answer|choice|option) )?(?:[a-z]|\d{1,2}|\((?:[a-z]|\d{1,2})\))$/.test(label));
}

// The native single-choice editor has three distractor fields. Never let a
// fifth visible option survive in a draft and disappear in the assessment.
function choicePart(options,prompt,score) {
    const right=[],wrong=[],seen=new Set();
    for (const {name,role} of options) {
        if (role==='omit') continue;
        const text=name.trim(),value=normalize(text);
        if (!plain(text) || !value || [...text].length>250 || /[\x00-\x1f\x7f]/.test(text))
            throw Error('Give every included option a label of 1 to 250 characters.');
        if (seen.has(value)) throw Error('Give each included option a different label.');
        if (refersToOptions(value))
            throw Error('Options can appear in any order. Replace references to other options with their meaning.');
        seen.add(value);
        if (role==='right') right.push(text);
        else if (role==='wrong') wrong.push(text);
        else throw Error('Choose how each option is graded.');
    }
    if (!right.length || !wrong.length) throw Error('Choose at least one correct answer and one distractor.');
    if (right.length===1 && wrong.length>3)
        throw Error('For one correct answer, use at most four options. Leave out extra options or keep this question written.');
    if (right.length>6 || wrong.length>6)
        throw Error('Use up to six correct answers and six distractors. Leave out extra options or keep this question written.');
    const choice={type:right.length>1?'multans':'choices',prompt,points:score/100};
    right.forEach((text,i)=>{choice[i?'correct'+(i+1):'correct']=text;});
    wrong.forEach((text,i)=>{choice['wrong'+(i+1)]=text;});
    return {choice,right,wrong};
}

function split(item,index,{ask,explain,automatic,options}) {
    if (!candidates(item).includes(index)) throw Error(stale);
    const multi=item.type==='multipart';
    const original=multi?item.parts[index]:item;
    const total=cents(original.points),score=cents(automatic);
    if (!score || score>=total) throw Error('Leave at least 0.01 point for each part. Use up to two decimal places.');
    if (!plain(ask) || !plain(explain)) throw Error('Write both student prompts without answer blanks.');
    const prompt=(multi?original.prompt+'\n':'')+ask.trim();
    if ([...prompt].length>2000 || [...explain.trim()].length>2000)
        throw Error('Use up to 2,000 characters per part, including the original instructions.');
    const {choice,right,wrong}=choicePart(options,prompt,score);
    const written={type:'essay',prompt:explain.trim(),points:(total-score)/100};
    for (const k of ['referenceKey','rubric']) if (Object.hasOwn(original,k)) written[k]=original[k];
    const copy=structuredClone(item);
    if (!multi) {
        copy.parts=[];
        delete copy.referenceKey;
        delete copy.rubric;
    }
    copy.type='multipart';
    copy.parts.splice(index,multi?1:0,choice,written);
    copy.approved=copy.verified=copy.answerVerified=false;
    copy.verification='';
    for (const k of ['sourceCheck','answerSeal','answerCheck']) delete copy[k];
    if (!copy.sourceWarning?.includes(warning)) copy.sourceWarning=[copy.sourceWarning,warning].filter(Boolean).join(' ');
    return {copy,choice,right,wrong,written};
}

// Each target keeps its own unsaved controls while the teacher compares parts.
function editor({host,node,field,button,model,item,index,notify}) {
    const multi=item.type==='multipart';
    const part=multi?item.parts[index]:item;
    const total=cents(part.points);
    const wrap=node('div',null,host);
    if (multi) {
        node('strong','Part '+(index+1)+' · '+points(total),wrap);
        node('p',part.prompt,wrap).style.whiteSpace='pre-wrap';
        node('small','These directions stay with the choice. Other parts keep their points. Check the new part order in the preview.',wrap);
    }
    const key=part.referenceKey || item.referenceKey;
    if (key || part.rubric || item.hintNotes) {
        const details=node('details',null,wrap);
        node('summary','Teacher reference and rubric',details);
        if (key) node('p',key,details).style.whiteSpace='pre-wrap';
        if (part.rubric) node('p',part.rubric,details).style.whiteSpace='pre-wrap';
        if (item.hintNotes) node('p',item.hintNotes,details).style.whiteSpace='pre-wrap';
        node('small','Existing grading notes stay private. Review them in the editor after the split.',details);
    }
    node('h3','Automatically scored choice',wrap);
    const kind=model?'':cropChoice(item);
    if (kind) node('p',kind==='binary'?
        'Check that the question has a clear yes or no answer. Set the grade for both options.':
        'Enter the intervals as printed, with units or point labels. Include all ties. Keep the response written if every interval matches or the graph is unclear.',wrap);
    const instruction=kind==='binary'?'Choose Yes or No.':kind==='custom'?'Choose the matching interval or intervals.':'';
    const ask=field(wrap,'Choice prompt',instruction,null,{rows:2});
    ask.placeholder='Ask what students should select.';
    ask.maxLength=2000;
    const initial=model?intervals(model):null;
    const mode=kind?null:field(wrap,'Answer options',initial.options.length>=2?'interval':'binary',null,
        {choices:{...(initial.options.length>=2?{interval:'Graph intervals'}:{}),binary:'Yes or no',custom:'Write my own'}});
    const groups={};
    const chooser=node('div',null,wrap);
    const summary=node('p',null,wrap);
    summary.setAttribute('role','status');
    function group(kind,values) {
        const list=node('div',null,chooser),rows=[];
        list.setAttribute('role','group');
        list.setAttribute('aria-label','Grade the options');
        if (kind==='interval' && !initial.named) node('small','Some points lack unique labels. Intervals use the horizontal axis values. Check them against the drawing.',list);
        node('small','Options may appear in any order. Mark every correct answer. Students must select the exact set for credit.',list);
        const addRow=name=>{
            const position=rows.length+1;
            const row=node('div',null,list);
            row.style.cssText='display:grid;grid-template-columns:minmax(0,1fr) minmax(0,7.75rem);align-items:center;gap:.4rem;margin:.45rem 0';
            const custom=kind==='custom';
            const input=custom?field(row,'Option '+position,''):node('span',name,row);
            if (custom) input.maxLength=250;
            const role=field(row,'',model?'wrong':'',null,{choices:{...(model?{}:{'':'Choose…'}),wrong:'Distractor',right:'Correct',
                ...(kind==='binary'?{}:{omit:'Leave out'})}});
            role.style.cssText='min-height:44px;width:100%;padding-inline:.35rem';
            role.setAttribute('aria-label','Grade '+(custom?'option '+position:name));
            rows.push(()=>({role:role.value,name:custom?input.value:name}));
            return input;
        };
        values.forEach(addRow);
        if (kind==='custom') {
            const add=button('Add option',list,()=>{
                if (rows.length>=12) return;
                const input=addRow('');
                list.append(add);
                add.disabled=rows.length===12;
                input.focus();
                notify();
            });
        }
        groups[kind]={list,options:()=>rows.map(read=>read())};
    }
    if (initial?.options.length>=2) group('interval',initial.options);
    if (model || kind==='binary') group('binary',['Yes','No']);
    if (model || kind==='custom') group('custom',['','']);
    const currentMode=()=>mode?.value || kind;
    node('h3','Teacher-graded explanation',wrap);
    const explain=field(wrap,'Explanation prompt','Explain your choice using evidence from the graph.',null,{rows:3});
    explain.maxLength=2000;
    const score=field(wrap,'Points for the choice',model?Math.floor(total/2)/100:'',null,
        {type:'number',min:.01,max:(total-1)/100,step:.01});
    score.inputMode='decimal';
    const shares=node('p',null,wrap);
    shares.setAttribute('role','status');
    function refresh() {
        for (const [name,{list}] of Object.entries(groups)) list.hidden=name!==currentMode();
        const options=groups[currentMode()]?.options() || [];
        try {
            const {right,wrong}=choicePart(options,'',1);
            summary.textContent=right.length===1?'Pick one of '+(wrong.length+1)+' options.':
                'Select all that apply · '+right.length+' correct out of '+(right.length+wrong.length)+'.';
        } catch(e) { summary.textContent=e.message; }
        const n=cents(score.value);
        shares.textContent=!n || n>=total?'Use positive points for both parts. Total available · '+points(total)+'.':
            points(n)+' automatic + '+points(total-n)+' written = '+points(total)+'.';
    }
    refresh();
    return {wrap,refresh,read:()=>split(item,index,{ask:ask.value,explain:explain.value,
        automatic:score.value,options:groups[currentMode()]?.options() || []})};
}

export function offerGraphReasoning({root,node,button,field,card,actions,item,active,state,byId,message,
        changed,api,renderEngineCheck,zoomControl,imageUrl,cropSources,cropImage}) {
    if (!candidates(item).length || state.draft.published) return;
    const raw=!item.diagram.source;
    if (raw && !cropImage) return;
    const readable=img=>img?.isConnected && img.complete && img.naturalWidth>0 && img.naturalHeight>0 &&
        cropImage.getAttribute('src')===imageUrl(item.diagram.id) && img.src===cropImage.src;
    const label='Grade a choice and explanation';
    let pending;
    const launch=button(label,actions,open);
    launch.setAttribute('aria-haspopup','dialog');
    if (raw) {
        launch.hidden=true;
        cropImage.decode().then(()=>{
            if (!active() || !readable(cropImage)) return;
            const refresh=()=>{launch.hidden=!candidates(item).length;};
            refresh();
            card.addEventListener('input',refresh);
        },()=>{
            if (active()) node('small','Restore the missing graph before splitting this response.',actions).className='studio-error';
        });
    }
    return launch;

    function open() {
        if (pending?.open || state.busy) return;
        const draft=state.draft,at=draft.questions.indexOf(item);
        const indexes=candidates(item);
        const snapshot=JSON.stringify(item),file=cropSources?.get(item);
        const current=()=>active() && (!raw || readable(cropImage)) && !draft.published && state.draft===draft && at>=0 &&
            draft.questions[at]===item && JSON.stringify(item)===snapshot && cropSources?.get(item)===file;
        if (!current() || !indexes.length) return message(stale,true);
        const {model,crop}=graphDrawing(item);
        const dialog=pending=node('dialog',null,root);
        dialog.className='studio-figure-file studio-redraw studio-numeric-review';
        dialog.setAttribute('aria-label',label);
        dialog.style.cssText='padding-bottom:0;scroll-padding-block:1rem 8rem';
        const heading=node('h2',label,dialog);
        heading.tabIndex=-1;
        heading.autofocus=true;
        const edit=node('div',null,dialog);
        node('p','Keep this graph and its original directions. Split one written response into a choice and an explanation. The question stays worth '+points(item.points*100)+'.',edit);
        const grid=node('div',null,edit);
        grid.className='studio-redraw-grid';
        const pictures=node('div',null,grid);
        const sources=raw?[['Original worksheet image',crop]]:[['Reviewed graph',item.diagram],['Original worksheet image',crop]];
        const images=sources.map(([name,figure])=>{
            const box=node('div',null,pictures);
            box.className='studio-edit-preview';
            node('h3',name,box);
            const img=node('img');
            img.alt=figure.alt || name;
            img.src=imageUrl(figure.id);
            zoomControl(box,img,node,button);
            return img;
        });
        const panel=node('div',null,grid);
        if (item.prompt) {
            node('strong','Student directions',panel);
            node('p',item.prompt,panel).style.whiteSpace='pre-wrap';
        }
        let index=indexes[0],form,dirty=false,reviewed,ticket=0;
        const forms=new Map();
        const select=indexes.length<2?null:field(panel,'Written response',index,null,
            {choices:Object.fromEntries(indexes.map(i=>[i,'Part '+(i+1)+' · '+points(cents(item.parts[i].points))]))});
        if (select) node('small','Only the selected part will be split. Review other parts separately.',panel);
        const preview=node('div',null,dialog);
        preview.hidden=true;
        const status=node('p',raw?'Loading the worksheet graph…':'Loading the graph and worksheet image…',dialog);
        status.setAttribute('role','alert');
        status.tabIndex=-1;
        const footer=node('div',null,dialog);
        footer.className='studio-actions';
        footer.style.cssText='display:flex;flex-wrap:wrap;gap:.4rem;position:sticky;bottom:0;z-index:2;margin-top:.4rem;padding:.55rem 0;background:var(--stem-paper,#fff);border-top:1px solid var(--stem-border,#d6cbbb)';
        button('Cancel',footer,()=>dialog.close());
        const back=button('Edit choices',footer,()=>{
            edit.hidden=next.hidden=false;
            preview.hidden=back.hidden=apply.hidden=true;
            preview.replaceChildren();
            reviewed=null;
            status.textContent='';
            next.disabled=false;
            heading.focus({preventScroll:true});
            dialog.scrollTop=0;
        });
        const next=button('Preview split',footer,showPreview);
        const apply=button('Apply split',footer,commit);
        next.className=apply.className='studio-primary';
        next.disabled=apply.disabled=apply.hidden=back.hidden=true;
        let ready=false;
        const notify=()=>{
            dirty=true;
            ticket++;
            index=select?Number(select.value):indexes[0];
            if (!indexes.includes(index)) return;
            showEditor();
            if (ready) {
                status.textContent='';
                next.disabled=false;
            }
        };
        function showEditor() {
            if (!forms.has(index)) forms.set(index,editor({host:panel,node,field,button,model,item,index,notify}));
            form=forms.get(index);
            for (const view of forms.values()) view.wrap.hidden=view!==form;
            form.refresh();
        }
        showEditor();
        for (const type of ['input','change']) {
            edit.addEventListener(type,notify);
            dialog.addEventListener(type,event=>event.stopPropagation());
        }
        protectDialogChanges(dialog,()=>dirty,status);
        const close=()=>dialog.close();
        card.addEventListener('studio-remove',close);
        dialog.onclose=()=>{
            card.removeEventListener('studio-remove',close);
            dialog.remove();
        };
        dialog.showModal();
        Promise.all(images.map(img=>img.decode())).then(()=>{
            if (!dialog.open) return;
            ready=true;
            next.disabled=false;
            status.textContent='';
        },()=>problem('The graph or original worksheet image is unavailable. Restore the missing image before splitting this question.'));

        function problem(text) {
            if (!dialog.open) return;
            status.className='studio-error';
            status.textContent=text;
            status.focus({preventScroll:true});
            status.scrollIntoView({block:'center'});
        }
        function proposal() {
            if (!current() || !ready || !indexes.includes(index) || (raw && !readable(images[0]))) throw Error(stale);
            if (state.busy) throw Error('Wait for the current save to finish, then try again.');
            const data=form.read();
            const questions=draft.questions.slice();
            questions[at]=data.copy;
            if (!fitsDraft({...draft,questions},state.draftRev))
                throw Error('This would exceed the draft size limit. Make room in the draft first.');
            return data;
        }
        async function showPreview() {
            if (!dialog.open || next.disabled || edit.hidden) return;
            const token=++ticket;
            try {
                const {copy,choice,right,wrong,written}=proposal();
                next.disabled=true;
                status.className='';
                status.textContent='Checking the student view…';
                const {check}=await api('previewItem',{item:copy});
                if (!dialog.open || token!==ticket) return;
                if (!current()) throw Error(stale);
                if (check?.error || !check?.html) throw Error(check?.error || 'The student view is unavailable.');
                preview.replaceChildren();
                const title=node('h3','Student preview',preview);
                title.tabIndex=-1;
                const sample=node('div',null,preview);
                renderEngineCheck(sample,{...check,index:at},copy);
                const rendered=sample.querySelector('.studio-question-preview');
                const key='qn'+(1000+index);
                const fields=[...rendered?.querySelectorAll('input[data-trial-field]') || []]
                    .filter(box=>box.dataset.trialField.split('[')[0]===key);
                const sourceImage=rendered?.querySelector('img');
                if (fields.length!==right.length+wrong.length || !sourceImage ||
                        !rendered.querySelector('textarea[data-trial-field="qn'+(1001+index)+'"]'))
                    throw Error('The preview could not display all choices and the explanation. Check the options before trying again.');
                if (raw) {
                    const decoded=await sourceImage.decode().then(()=>true,()=>false);
                    if (!dialog.open || token!==ticket) return;
                    if (!current()) throw Error(stale);
                    if (!decoded || !readable(sourceImage))
                        throw Error('The student preview must show the same worksheet graph. Check the image and try again.');
                }
                const recap=node('section',null,preview);
                recap.className='studio-review';
                node('h3','Teacher key',recap);
                node('p','Part '+(index+1)+' · '+points(cents(choice.points))+' for '+
                    (right.length===1?'choosing ':'selecting exactly ')+right.join(', ')+'.',recap);
                node('p','Part '+(index+2)+' · '+points(cents(written.points))+' for your review of the explanation.',recap);
                const scope=select?'Only part '+(index+1)+' will be split. Edits to other parts in this dialog will be discarded. ':'';
                node('p',scope+'Review the updated question before approval.',recap);
                const signoff=raw?'I checked the graph is legible and shows no answer. I verified every option, including ties, and both point values.':
                    'I checked the graph, options, labels, explanation and points.';
                const confirm=field(recap,signoff,false,
                    value=>{apply.disabled=!value;},{type:'checkbox'});
                confirm.parentElement.prepend(confirm);
                confirm.parentElement.style.minHeight='44px';
                reviewed={confirm,signature:JSON.stringify(copy),token,sourceImage};
                status.textContent='';
                status.className='';
                next.hidden=edit.hidden=true;
                preview.hidden=back.hidden=apply.hidden=false;
                apply.disabled=true;
                title.focus({preventScroll:true});
                dialog.scrollTop=0;
            } catch(e) {
                if (token!==ticket) return;
                next.disabled=false;
                problem(e.message);
            }
        }
        function commit() {
            if (!dialog.open || apply.disabled || preview.hidden || !reviewed?.confirm.checked) return;
            let copy;
            try {
                ({copy}=proposal());
                if (raw && !readable(reviewed.sourceImage)) throw Error(stale);
                if (reviewed.token!==ticket || JSON.stringify(copy)!==reviewed.signature)
                    throw Error('The choices changed. Edit the choices and preview them again.');
            } catch(e) { return problem(e.message); }
            apply.focus({preventScroll:true});
            apply.disabled=true;
            dialog.close();
            // Keep the item itself as the key in the private crop-source map.
            card.dispatchEvent(new Event('studio-edit'));
            delete item.rubric;
            if (!Object.hasOwn(copy,'referenceKey')) delete item.referenceKey;
            Object.assign(item,copy);
            changed();
            const target=byId('draft-questions').children[at];
            const part=target?.querySelectorAll('.studio-parts > fieldset')[index];
            part?.querySelector('[data-review-field="prompt"]')?.focus();
            message('Question '+(at+1)+' · '+points(cents(copy.parts[index].points))+' automatic, '+
                points(cents(copy.parts[index+1].points))+' written. Review both parts before approval. Undo restores the original question and graph.');
        }
    }
}
