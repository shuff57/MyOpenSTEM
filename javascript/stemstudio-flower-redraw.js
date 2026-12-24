import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import * as flower from './stemstudio-flower-drawing.js?v=1';
import {flowerEditor} from './stemstudio-flower-controls.js?v=1';
import {flowerPlan,flowerReviewIssue} from './stemstudio-flower-plan.js?v=5';
import {guidedFlower,rawCrop} from './stemstudio-flower-sheet.js?v=1';

const stale='The questions or worksheet changed. Close this window and review the current draft.';
const focus=control=>{
    control?.focus({preventScroll:true});
    control?.scrollIntoView({block:'nearest',inline:'nearest'});
};

function association() {
    // An edit association for these copies only. Never a source credential.
    return Array.from(crypto.getRandomValues(new Uint8Array(16)),v=>v.toString(16).padStart(2,'0')).join('');
}

export function offerFlowerDrawing({root,node,button,field,item,card,actions,state,byId,message,active,
        cropSources,confirmedUploads,sameSavedSource,changed,previewImage,api,replaceDrawing,imageUrl,zoomControl,append}) {
    const current=guidedFlower(item.diagram);
    if (root.dataset.engine!=='1' || state.draft?.published ||
        (!current && (!item.worksheetImport || !rawCrop(item.diagram)))) return;
    const cards=byId('draft-questions');
    const plan=()=>flowerPlan({draft:state.draft,item,cropSources,confirmedUploads,sameSavedSource});
    let pending;
    const launch=button('',actions,open);
    launch.dataset.flowerDrawing='';
    launch.setAttribute('aria-haspopup','dialog');
    function refresh() {
        const work=plan();
        launch.hidden=!work;
        launch.textContent=work?.copy?'Make an editable flower copy':current?'Edit flower drawing':'Draw an editable flower';
    }
    refresh();
    root.addEventListener('studio-upload-linked',refresh);
    // Update before the next press. If an invalid number hides this action
    // only when the textarea loses focus, the next button moves mid-click.
    cards.addEventListener('input',refresh);
    cards.addEventListener('change',refresh);
    card.addEventListener('studio-remove',()=>{
        root.removeEventListener('studio-upload-linked',refresh);
        cards.removeEventListener('input',refresh);
        cards.removeEventListener('change',refresh);
        if (pending?.open) pending.close();
    },{once:true});

    function open() {
        if (pending?.open || !active()) return;
        const work=plan();
        if (!work) {
            refresh();
            return message(stale,true);
        }
        const draft=state.draft;
        const {cards:rows,value,existing,copy}=work;
        const count=rows.length, multiple=count>1;
        const origin=rows[0].crop;
        const restoring=multiple && existing;
        const before=rows.map(({q,index})=>({text:JSON.stringify(q),card:cards.children[index],source:cropSources?.get(q)}));
        const currentPlan=()=>{
            if (!active() || draft!==state.draft || !dialog.open) return false;
            const updated=plan();
            return updated?.cards.length===count && updated.copy===copy && updated.set===work.set && updated.source===work.source &&
                updated.cards.every(({q,index},i)=>rows[i].q===q && rows[i].index===index &&
                    before[i].card?.isConnected && before[i].card===cards.children[index] &&
                    before[i].source===cropSources?.get(q) && before[i].text===JSON.stringify(q));
        };
        const dialog=node('dialog',null,root);
        pending=dialog;
        dialog.className='studio-figure-file studio-flower-art';
        dialog.setAttribute('aria-label',launch.textContent);
        for (const name of ['input','change']) dialog.addEventListener(name,e=>e.stopPropagation());
        const head=node('div',null,dialog);
        head.className='studio-section-heading';
        const title=node('h2',launch.textContent,head);
        title.tabIndex=-1;
        title.autofocus=true;
        const cancel=button('Cancel',head,close);
        if (copy) {
            node('strong','Question '+(rows[0].index+1)+' will keep its original image, answers and pins.',dialog);
            node('p','Numbers follow the original lines from top to bottom on the left, then on the right. '+
                'Check the numbers on the new drawing. Both questions will have the same answers and points. '+
                'Remove one to assign this task once.',dialog);
        } else {
            node('strong',multiple?'Questions '+(rows[0].index+1)+'–'+(rows.at(-1).index+1)+' share this drawing.':
                'This edit changes only question '+(rows[0].index+1)+'.',dialog);
            node('p',existing?'Check the drawing against the original. The questions, answers and points will stay the same.':
                'This is a new illustration. Compare the structures and numbers with your original. Your prompts, answers and points stay the same.',dialog);
        }
        const nav=node('div',null,dialog);
        nav.className='studio-flower-nav';
        const view=node('div',null,dialog);
        view.className='studio-flower-view';
        const source=node('section',null,view);
        const label=node('h3','Original image',source);
        const image=node('img');
        image.alt=origin.alt || 'Original image for comparison';
        zoomControl(source,image,node,button);
        const originalStatus=node('p','Loading the original image…',source);
        const drawing=node('section',null,view);
        const heading=node('h3','Editable drawing',drawing);
        const host=node('div',null,drawing);
        const review=node('section',null,dialog);
        review.className='studio-flower-check';
        const reviewTitle=node('h3','Check before applying',review);
        for (const [name,target] of [['Original',label],['Drawing',heading],['Review',reviewTitle]]) {
            target.tabIndex=-1;
            button(name,nav,()=>{
                target.focus({preventScroll:true});
                target.scrollIntoView({block:'start',inline:'nearest'});
            });
        }
        const initialAlt=existing ? item.diagram.alt??'' : flower.flowerSpec(value).alt;
        const alt=field(review,'Image description for students',initialAlt,null,{rows:2});
        alt.maxLength=500;
        const suggestion=button('Use suggested description',review,()=>{
            if (!latest?.ready) return;
            alt.value=flower.flowerSpec(latest.value).alt;
            custom=false;
            reset();
            focus(alt);
        });
        const verify=field(review,copy?'I checked the illustration and answers against the original':
            multiple?'I checked the numbers and answers against the original for all '+count+' questions':
            'I checked the illustration and answer against the original',false,null,{type:'checkbox'});
        const notice=node('p',null,review);
        notice.setAttribute('role','status');
        const foot=node('div',null,review);
        foot.className='studio-actions';
        let back;
        if (restoring) back=button('Restore originals…',foot,()=>ask(true));
        button('Cancel editing',foot,close);
        const apply=button(copy?'Add numbered copy':multiple?'Apply to '+count+' questions':'Apply drawing',foot,()=>commit(false));
        apply.className='primary';
        const prompt=node('section',null,dialog);
        prompt.hidden=true;
        prompt.className='studio-flower-prompt';
        const question=node('strong',null,prompt);
        const stay=button('Keep editing',prompt,()=>ask(null));
        const accept=button('',prompt,()=>{
            if (restore) commit(true);
            else dialog.close();
        });
        let editor,restore=null,latest,custom=existing,loaded=false,busy=false,blocked=false,problem='';
        let originalForm;
        const dirty=()=>latest?.dirty || alt.value!==initialAlt;
        function update() {
            const issue=flowerReviewIssue(work,latest?.value,alt.value.trim());
            suggestion.disabled=busy || !latest?.ready;
            verify.disabled=!loaded || busy || blocked || !!issue || !latest?.ready;
            apply.disabled=verify.disabled || !verify.checked || (existing && !dirty());
            if (back) back.disabled=busy || !loaded || blocked;
            cancel.disabled=busy;
            notice.textContent=busy?'Saving the drawing…':problem || (!loaded?'Check the original image before applying.':
                latest?.error || (latest?.ready ? issue : 'Wait for the updated drawing.') ||
                (existing && !dirty()?'Change the drawing or its description to apply.':
                    !verify.checked?'Review the drawing and confirm the answers.':'You can undo this edit from the draft.'));
            notice.className=problem || latest?.error || (latest?.ready && issue)?'studio-error':'';
        }
        function reset() {
            if (!blocked) problem='';
            verify.checked=false;
            update();
        }
        function ask(next) {
            if (busy) return;
            if (next!==null) originalForm=document.activeElement;
            restore=next;
            prompt.hidden=next===null;
            for (const child of dialog.children) if (child!==prompt) child.inert=next!==null;
            if (next===null) return focus(originalForm);
            question.textContent=next?'Restore the worksheet image on all '+count+' questions? Current drawings and any unsaved edits will be replaced.':
                'Discard your changes to this flower?';
            accept.textContent=next?'Restore '+count+' originals':'Discard changes';
            focus(stay);
        }
        function close() {
            if (busy) return;
            if (restore!==null) return ask(null);
            if (!dirty()) return dialog.close();
            ask(false);
        }
        dialog.addEventListener('cancel',e=>{e.preventDefault();close();});
        dialog.addEventListener('close',()=>{
            editor?.destroy();
            dialog.remove();
            if (launch.isConnected) launch.focus({preventScroll:true});
        },{once:true});
        alt.oninput=()=>{custom=true;reset();};
        verify.onchange=update;
        image.onload=()=>{
            loaded=!!image.naturalWidth;
            originalStatus.hidden=loaded;
            update();
        };
        image.onerror=()=>{
            loaded=false;
            originalStatus.hidden=false;
            originalStatus.textContent='The original image could not load. Reopen the question and check its source.';
            reset();
        };
        image.src=imageUrl(origin.id);
        dialog.showModal();
        const hints=copy?work.rows.map((row,i)=>({...row,name:item.parts[i].prompt.replace('___',row.name)})):work.rows;
        editor=flowerEditor({host,api:flower,initial:value,rows:hints,
            render:params=>previewImage('geometry-diagram',params),
            change:status=>{
                latest=status;
                if (!custom && status.ready) alt.value=flower.flowerSpec(status.value).alt;
                reset();
            }});
        function fail(reason,permanent=false) {
            busy=false;
            if (restore!==null) ask(null);
            blocked=permanent;
            problem=reason;
            for (const area of [view,review,head,prompt]) area.inert=false;
            verify.checked=false;
            update();
            notice.tabIndex=-1;
            focus(notice);
        }
        async function commit(original) {
            if (busy || blocked || !loaded || !dialog.open || original!==(restore===true)) return;
            if (!currentPlan()) return fail(stale,true);
            const snapshot=editor.getState(),description=alt.value.trim();
            if (!original && (!verify.checked || apply.disabled || !snapshot.ready ||
                flowerReviewIssue(work,snapshot.value,description))) return;
            const spec=original?null:flower.flowerSpec(snapshot.value);
            const set=work.rows?(work.set??item.diagram.flowerSet??association()):null;
            const next=original?null:{...spec,id:'studio-'+'0'.repeat(64),alt:description,...(set?{flowerSet:set}:{})};
            let added;
            const fits=()=>{
                if (copy) return fitsDraft({...draft,questions:[...draft.questions,added]},state.draftRev,300);
                const replacement=new Map(rows.map(({q,crop})=>[q,original?crop:worksheet(q,crop,next)]));
                const questions=draft.questions.map(q=>replacement.has(q)?{...q,diagram:replacement.get(q)}:q);
                return fitsDraft({...draft,questions},state.draftRev,count*300);
            };
            if (copy) {
                // Only the independent copy can lose pins. The old side-by-side
                // reference no longer describes the numbered drawing.
                added=structuredClone(item);
                delete added.referenceKey;
                // A restored image would leave the numbered prompts without
                // markers. Remember only the crop this restriction concerns.
                added.unnumberedFlowerCrop=origin.id;
                added.approved=added.verified=added.answerVerified=false;
                for (const [i,p] of added.parts.entries()) p.prompt='Label '+(i+1)+' ___';
                replaceDrawing(added,origin,next,false);
            }
            if (!fits())
                return fail('This edit would exceed the draft size limit. Move some questions to a separate draft.');
            busy=true;
            for (const area of [view,review,head,prompt]) area.inert=true;
            update();
            if (!original) {
                try {
                    const {id}=await api('renderFigure',{id:spec.source,params:spec.params});
                    if (typeof id!=='string' || !/^studio-[a-f0-9]{64}$/.test(id)) throw Error();
                    next.id=id;
                } catch {
                    return fail('The drawing could not be saved. Your questions are unchanged. Check the preview and try again.');
                }
            }
            if (!currentPlan() || (!original && (alt.value.trim()!==description || !verify.checked ||
                JSON.stringify(editor.getState().value)!==JSON.stringify(snapshot.value)))) return fail(stale,true);
            if (copy) {
                added.diagram.id=next.id;
                if (!fits()) return fail(stale,true);
                dialog.close();
                if (cropSources?.has(item)) cropSources.set(added,cropSources.get(item));
                append(added);
                return message('Numbered flower added. Review its answers and points. Undo removes the copy.');
            }
            dialog.close();
            const index=state.draft.questions.indexOf(item);
            for (const [i,{q,crop}] of rows.entries()) {
                before[i].card.dispatchEvent(new Event('studio-edit'));
                if (q.worksheetImport) replaceDrawing(q,crop,original?q.diagram:structuredClone(next),original);
                else q.diagram=structuredClone(next);
            }
            changed();
            const updated=byId('draft-questions').children[index];
            focus(updated?.querySelector('[data-flower-drawing]:not([hidden])') ||
                updated?.querySelector('[data-review-field="figure"]'));
            message((original?'Original image restored':'Flower drawing saved')+
                (multiple?' for '+count+' questions. ':'. ')+'Review the answers before assigning. Undo restores the previous version.');
        }
        function worksheet(q,crop,next) {
            return q.worksheetImport?{...next,originalCrop:{id:crop.id,alt:crop.alt}}:next;
        }
    }
}
