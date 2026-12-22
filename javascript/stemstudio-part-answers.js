import {promptBlanks,worksheetQuestionText} from './stemstudio-review.js?v=37';
import {estimatedReading,partDecimal,partRange} from './stemstudio-numeric-key.js?v=3';

// A failed keying step may still leave a usable diagram and a full set of
// printed prompts. Work on a detached form until the teacher applies it.
export function missingPartAnswers(item) {
    return item.worksheetImport && item.diagram?.id && item.type==='multipart' &&
        !item.approved && !item.bestOf && !item.referenceKey &&
        Array.isArray(item.parts) && item.parts.length>=2 && item.parts.length<=8 &&
        item.parts.every(p=>p.type==='essay' && p.prompt?.trim() && !p.referenceKey &&
            Object.keys(p).every(k=>['type','prompt','points','referenceKey'].includes(k)));
}

// Never turn a rubric, a bank of alternate answers from an earlier type,
// or a shared essay key into an automatic answer. The teacher chooses each
// conversion and supplies or confirms that part's own short key.
const convertible=p=>p.type==='essay' && !Object.hasOwn(p,'sketch') && p.prompt?.trim() && !p.rubric?.trim() && !p.hintNotes && !p.qid &&
    !p.pin && !['blankanswer','blankalt1','blankalt2','casesensitive','number','units','tolerance','sigfigs']
        .some(k=>Object.hasOwn(p,k));

// Reuse the printed writing space. Neither a copied example nor an empty
// work grid belongs to the new key. A teacher must split multiple responses.
export function textAnswerPrompt(prompt='') {
    const active=worksheetQuestionText(prompt);
    const [blank,second]=promptBlanks(active);
    if (second) return;
    if (!blank) {
        const lastLine=active.trimEnd().split('\n').at(-1);
        return prompt.trimEnd()+(lastLine.includes('|')?'\n___':' ___');
    }
    // Review offsets follow textarea line breaks. Map back to the saved
    // text so surrounding words and CRLF line endings stay unchanged.
    let start=prompt.replace(/\r\n?/g,'\n').length-active.length+blank.start;
    for (let i=prompt.indexOf('\r\n'); i>=0 && i<start; i=prompt.indexOf('\r\n',i+2)) ++start;
    return prompt.slice(0,start)+'___'+prompt.slice(start+blank.length);
}

export function convertibleParts(item) {
    return item.worksheetImport && item.diagram?.id && item.type==='multipart' && !item.bestOf &&
        Array.isArray(item.parts) && item.parts.length>=2 && item.parts.length<=12 && item.parts.some(convertible);
}

export function reviewPartAnswers({root,node,button,field,zoomControl,imageUrl,item,active,apply}) {
    if (!active() || !convertibleParts(item)) return;
    const original=JSON.stringify(item);
    const missing=missingPartAnswers(item);
    const title=missing?'Set answers by part':'Convert written answers';
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-label-review';
    dialog.setAttribute('aria-label',title);
    dialog.onclose=()=>dialog.remove();
    const heading=node('h2',title,dialog);
    heading.tabIndex=-1;
    heading.autofocus=true;
    node('p',missing?'Add a key for each part. You can keep a written response or choose automatic grading.':
        'Choose how to grade each written response. You can place short answers on the image after applying. Drawings and parts with rubrics keep their original grading.',dialog);
    node('p',item.prompt,dialog).style.whiteSpace='pre-wrap';
    const image=node('img');
    image.src=imageUrl(item.diagram.id);
    image.alt=item.diagram.alt || '';
    const picture=node('div',null,dialog);
    picture.className='studio-label-picture';
    zoomControl(picture,image,node,button);
    const error=node('p');
    error.setAttribute('role','alert');
    const rows=item.parts.map((part,i)=>{
        if (!convertible(part)) return null;
        const group=node('fieldset',null,dialog);
        group.style.minWidth='0';
        const name='Part '+(i+1);
        node('legend',name+' · '+part.points+' pts',group);
        node('p',part.prompt,group).style.whiteSpace='pre-wrap';
        const choices={essay:'Grade by hand',string:'Grade short text'};
        if (item.parts.length<=8) choices.number='Grade a number';
        const mode=field(group,'Grading for part '+(i+1),'essay',null,{choices});
        const answer=field(group,'Answer for part '+(i+1),part.referenceKey||'',null,{rows:2});
        answer.maxLength=2000;
        const initial=answer.value;
        const help=node('small',null,group);
        const estimate=estimatedReading((item.prompt||'')+'\n'+part.prompt);
        const numeric=node('div',null,group);
        const margin=field(numeric,'Absolute tolerance for part '+(i+1),'',null);
        margin.inputMode='decimal';
        const range=node('p',null,numeric);
        range.setAttribute('role','status');
        range.style.overflowWrap='anywhere';
        range.id='studio-part-range-'+i;
        margin.setAttribute('aria-describedby',range.id);
        function update() {
            error.textContent='';
            answer.required=missing || mode.value!=='essay';
            answer.setCustomValidity('');
            numeric.hidden=mode.value!=='number';
            margin.required=estimate && !numeric.hidden;
            const empty=!margin.value.trim();
            const badTarget=partDecimal(answer.value)===null;
            const badMargin=!empty && partDecimal(margin.value,true)===null;
            const issue=badMargin?'Enter a nonnegative decimal with up to 12 digits on each side of the decimal point.':
                estimate && empty?'Enter how far the estimate may differ, or 0 for an exact answer.':'';
            margin.setCustomValidity(numeric.hidden?'':issue);
            range.textContent=numeric.hidden?'':issue || (badTarget?'Enter a decimal target without units.':
                empty?'Leave blank for the default grading rule, or enter 0 for an exact answer.':
                partRange(answer.value,margin.value));
            help.textContent=mode.value==='number' ?
                'Enter a decimal number only. Check any required units in the draft.' :
                mode.value==='string'?'Enter one short answer. Add alternate spellings and set case sensitivity in the draft.':
                'Enter a private reference for the teacher. The student writes a response.';
        }
        mode.onchange=answer.oninput=margin.oninput=update;
        update();
        return {answer,mode,initial,margin,update};
    });
    const controls=node('div',null,dialog);
    controls.className='studio-actions';
    controls.append(error);
    button('Cancel',controls,()=>dialog.close());
    button('Apply answers',controls,()=>{
        if (!active() || original!==JSON.stringify(item) || !convertibleParts(item)) {
            error.textContent='This question changed. Close and reopen it before adding answers.';
            return;
        }
        const parts=item.parts.slice();
        for (const [i,row] of rows.entries()) {
            if (!row) continue;
            const {answer,mode,initial,margin}=row;
            const type=mode.value;
            if (!missing && type==='essay' && answer.value===initial) continue;
            const value=answer.value.trim();
            const number=partDecimal(value);
            const invalid=type==='number' && number===null;
            if (type==='number') row.update();
            const prose=type==='string' && ([...value].length>120 || /[\r\n]|\s\*or\*\s/i.test(value));
            const prompt=textAnswerPrompt(item.parts[i].prompt);
            if (type!=='essay' && prompt===undefined) {
                error.textContent='Part '+(i+1)+' has several blanks. Split them or keep the written response.';
                mode.focus();
                return;
            }
            answer.setCustomValidity(answer.required && !value?'Enter an answer.':invalid?'Use a number without units, with up to 12 digits on each side of the decimal point.':
                prose?'Use one line of up to 120 characters. Add alternatives in the draft.':'');
            if (!answer.reportValidity()) return;
            const part=parts[i]={...item.parts[i],type};
            delete part.referenceKey;
            if (type==='number') {
                if (!margin.reportValidity()) return;
                part.number=number;
                if (margin.value.trim()) part.tolerance=partDecimal(margin.value,true);
            } else if (type==='essay') part.referenceKey=value;
            else {
                if ([...prompt].length>2000) {
                    error.textContent='Part '+(i+1)+' needs a single blank. Check its prompt in the editor.';
                    mode.focus();
                    return;
                }
                part.prompt=prompt;
                part.blankanswer=value;
            }
        }
        dialog.close();
        if (JSON.stringify(parts)!==JSON.stringify(item.parts)) apply(parts);
    }).className='studio-primary';
    dialog.showModal();
}
