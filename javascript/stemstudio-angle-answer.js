import {zoomControl} from './stemstudio-figure-preview.js?v=6';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';
import {numericAngleSource,numericLimits} from './stemstudio-numeric-key.js?v=3';

import {angleInstruction,angleContextControl,angleContextIssue,singleAnglePrompt,angleTotals,angleTeacherTask} from './stemstudio-angle-context.js?v=2';
export {angleInstruction};

export function numericAngle(item,prompt,number,tolerance) {
    const text=prompt.trim();
    const next={...item,type:'number',number,tolerance,prompt:text.replace(/\s+/g,' ').toLowerCase().endsWith(angleInstruction.toLowerCase())?
        text:text+'\n'+angleInstruction,
        verified:false,answerVerified:false,approved:false};
    for (const key of ['referenceKey','answerCheck','answerSeal','sourceCheck','verification']) delete next[key];
    return next;
}

// A short answer in degrees is a suggestion for the teacher. The crop
// alone may omit a heading or a right-angle mark needed to solve it.
export function angleSuggestion(item) {
    if (!numericAngleSource(item) || item.prompt.length>1800) return null;
    const task=singleAnglePrompt(angleTeacherTask(item.prompt));
    const key=item.referenceKey.trim().match(/^(?:([a-z])\s*=\s*)?([1-9]\d{0,2})\s*°\.?$/i);
    if (!task || !key || (key[1] && key[1]!==task.variable) || Number(key[2])>360 ||
        (task.requiredKind && Number(key[2])>=angleTotals[task.requiredKind])) return null;
    return key[2];
}

export function angleAnswerTool({item,card,review,node,button,field,apply}) {
    const open=button('Grade angle as a number',review,()=>{
        const value=angleSuggestion(item);
        const source=JSON.stringify(item);
        const image=card.querySelector('.studio-art .studio-board img');
        if (!value || !image || !card.isConnected) return;
        const dialog=node('dialog',null,card);
        // This is a proposal until the teacher explicitly applies it.
        dialog.addEventListener('input',event=>event.stopPropagation());
        dialog.addEventListener('change',event=>event.stopPropagation());
        dialog.className='studio-figure-file studio-label-review';
        dialog.setAttribute('aria-label','Grade angle as a number');
        const heading=node('h2','Grade angle as a number',dialog);
        heading.tabIndex=-1;
        heading.autofocus=true;
        node('p','Check the original directions. If the crop omits a condition such as a right angle, add it to the student prompt. Keep a written answer if students must show work.',dialog);
        const picture=node('div',null,dialog);
        picture.className='studio-label-picture';
        zoomControl(picture,image.cloneNode(false),node,button);
        const prompt=field(dialog,'Student prompt',item.prompt,()=>{},{rows:3});
        prompt.maxLength=1900;
        let checkedPrompt;
        const context=angleContextControl({node,field,parent:dialog,item,prompt,change:value=>{
            checkedPrompt=value;
            updateLimits();
        }});
        node('p','Students will also see “'+angleInstruction+'”',dialog);
        const answer=field(dialog,'Correct angle in degrees',value,()=>{},{type:'number',min:0,max:360});
        const tolerance=field(dialog,'Absolute tolerance in degrees',0,()=>{},{type:'number',min:0,max:360});
        node('p','Zero requires the exact value. You can change this later under Units and precision.',dialog);
        const range=node('p',null,dialog);
        range.setAttribute('role','status');
        const error=node('p','',dialog);
        error.setAttribute('role','alert');
        function updateLimits() {
            const limits=numericLimits(answer.value,tolerance.value,'°');
            range.textContent=limits.range?'Full credit · '+limits.range:'';
            error.textContent=limits.issue || '';
            answer.setAttribute('aria-invalid',String(limits.field==='number'));
            tolerance.setAttribute('aria-invalid',String(limits.field==='tolerance'));
            return limits;
        }
        answer.oninput=tolerance.oninput=updateLimits;
        updateLimits();
        protectDialogChanges(dialog,()=>!!checkedPrompt || prompt.value!==item.prompt || answer.value!==value ||
            tolerance.value!=='0',error,'Keep written answer');
        const actions=node('div',null,dialog);
        actions.className='studio-actions';
        button('Keep written answer',actions,()=>dialog.close());
        button('Use numeric grading',actions,()=>{
            if (!card.isConnected || JSON.stringify(item)!==source || angleSuggestion(item)!==value) {
                error.textContent='This question changed. Reopen the review to check the current answer.';
                return;
            }
            if (!image.complete || !image.naturalWidth) {
                error.textContent='Restore the missing worksheet figure before switching grading.';
                return;
            }
            if (!prompt.value.trim() || prompt.value.length>1900) {
                error.textContent='Check the student prompt. Use up to 1,900 characters.';
                prompt.focus();
                return;
            }
            const limits=updateLimits();
            if (limits.issue) {
                (limits.field==='number'?answer:tolerance).focus();
                return;
            }
            const concern=angleContextIssue(item,prompt.value,limits.number,checkedPrompt);
            if (concern) {
                error.textContent=concern.issue;
                const input=concern.field==='context'?context:concern.field==='prompt'?prompt:answer;
                input.focus();
                return;
            }
            const next=numericAngle(item,prompt.value,limits.number,limits.tolerance);
            dialog.close();
            apply(next);
        }).className='studio-primary';
        dialog.onclose=()=>dialog.remove();
        dialog.showModal();
    });
    open.setAttribute('aria-haspopup','dialog');
    const update=()=>{open.hidden=!angleSuggestion(item);};
    update();
    card.addEventListener('input',update);
    card.addEventListener('change',update);
    card.addEventListener('studio-edit',update);
}
