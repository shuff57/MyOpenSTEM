import {angleSuggestion,angleInstruction,numericAngle} from './stemstudio-angle-answer.js?v=10';
import {measurementSuggestion,applyMeasurement} from './stemstudio-measurement-answer.js?v=6';
import {zoomControl} from './stemstudio-figure-preview.js?v=6';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';
import {numericLimits} from './stemstudio-numeric-key.js?v=3';
import {angleContextControl,angleContextIssue} from './stemstudio-angle-context.js?v=2';

const countLabel=n=>n+(n===1?' change':' changes');

// The individual angle and measurement tools remain the authority for
// eligibility. Never infer a machine-scored question from a bare number.
export function numericProposals(questions) {
    return questions.flatMap((item,index)=>{
        const angle=angleSuggestion(item);
        const measurement=angle?null:measurementSuggestion(item);
        if (!angle && !measurement) return [];
        return [{item,index,angle,measurement,units:measurement?.units || 'degrees',
            number:angle || measurement.number,prompt:item.prompt,tolerance:'0'}];
    });
}

export function numericChoice(row) {
    const {item,measurement}=row;
    if (!row.prompt.trim() || row.angle && row.prompt.length>1900)
        return {issue:'Check the student prompt. Use up to 1,900 characters.',field:'prompt'};
    const limits=numericLimits(measurement?.number ?? row.number,row.tolerance,measurement?.units ?? '°');
    if (limits.issue) return limits;
    const {number,tolerance,range}=limits;
    if (row.angle) {
        const concern=angleContextIssue(item,row.prompt,number,row.checkedPrompt);
        if (concern) return {...concern,range};
    }
    const next=measurement?applyMeasurement({...item},measurement,tolerance):numericAngle(item,row.prompt,number,tolerance);
    return {next,range};
}

export function numericReview({byId,state,root,node,field,button,guardPendingFigure,cropSources,invalidateDraft,renderDraft,message}) {
    const cards=byId('draft-questions');
    const launch=button('',byId('review-tools'),event=>{
        if (state.busy || state.draft.published || guardPendingFigure(event)) return;
        const draft=state.draft;
        const rows=numericProposals(draft.questions);
        if (rows.length<2) return refresh();
        const signature=JSON.stringify(draft.questions);
        const valid=()=>draft===state.draft && !state.busy && !draft.published &&
            rows.every(({index,item})=>draft.questions[index]===item) && JSON.stringify(draft.questions)===signature;
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-redraw studio-numeric-review';
        dialog.setAttribute('aria-label','Review numeric grading');
        const heading=node('div',null,dialog);
        heading.className='studio-section-heading';
        node('h2','Review numeric grading',heading);
        button('Cancel',heading,()=>dialog.close());
        const banner=node('p',null,dialog);
        banner.setAttribute('role','alert');
        const main=node('div',null,dialog);
        const dirty=()=>rows.some(r=>r.choice || r.checkedPrompt || r.prompt!==r.item.prompt ||
            r.tolerance!=='0' || r.number!==(r.angle || r.measurement.number));
        protectDialogChanges(dialog,dirty,banner);
        dialog.addEventListener('close',()=>dialog.remove(),{once:true});

        const guard=()=>{
            if (dialog.open && valid()) return true;
            banner.textContent='The draft changed. Cancel and reopen numeric grading to review the current questions.';
            banner.tabIndex=-1;
            banner.focus();
            return false;
        };
        const actions=parent=>{
            const group=node('div',null,parent);
            group.className='studio-actions';
            return group;
        };
        function openSection(text) {
            main.replaceChildren();
            const title=node('h3',text,main);
            title.tabIndex=-1;
            title.focus({preventScroll:true});
            dialog.scrollTop=0;
        }
        function step(at) {
            if (!guard()) return;
            if (at===rows.length) return summary();
            const row=rows[at],{item,index,angle,units}=row;
            openSection('Question '+(index+1)+' · '+(at+1)+' of '+rows.length);
            node('p',item.points+(item.points===1?' point':' points')+' · Check the drawing, directions and teacher key. Keep written grading if students must show their work.',main);
            const grid=node('div',null,main);
            const picture=item.diagram && cards.children[index]?.querySelector('.studio-art .studio-board img');
            let image;
            if (picture) {
                grid.className='studio-redraw-grid';
                const preview=node('div',null,grid);
                preview.className='studio-label-picture';
                image=picture.cloneNode(false);
                image.loading='eager';
                zoomControl(preview,image,node,button);
            }
            const edit=node('div',null,grid);
            const controls={};
            const change=key=>value=>{
                row[key]=value;
                delete row.choice;
                update();
            };
            if (angle) {
                controls.prompt=field(edit,'Student prompt',row.prompt,change('prompt'),{rows:3});
                controls.prompt.maxLength=1900;
                controls.context=angleContextControl({node,field,parent:edit,item,prompt:controls.prompt,
                    checkedPrompt:row.checkedPrompt,change:change('checkedPrompt')});
                node('p','Students will also see “'+angleInstruction+'”',edit);
            } else {
                node('strong','Student prompt',edit);
                node('p',row.measurement.prompt,edit).style.whiteSpace='pre-wrap';
            }
            if (item.sourceWarning) node('p',item.sourceWarning,edit).className='studio-review';
            node('p','Teacher reference · '+item.referenceKey,edit);
            if (angle) {
                controls.number=field(edit,'Correct angle in degrees',row.number,change('number'));
                controls.number.inputMode='decimal';
            } else {
                node('p','Students must include units. Equivalent measurements count after conversion.',edit);
            }
            controls.tolerance=field(edit,'Absolute tolerance in '+units,row.tolerance,change('tolerance'));
            controls.tolerance.inputMode='decimal';
            const range=node('p',null,edit);
            range.setAttribute('role','status');
            const warning=node('p',null,edit);
            warning.setAttribute('role','alert');
            const links=actions(main);
            button('Previous',links,()=>step(at-1)).disabled=!at;
            button('Review choices',links,summary);
            const buttons=actions(main);
            button('Keep written and continue',buttons,()=>{
                row.choice=null;
                row.written=true;
                delete row.checkedPrompt;
                row.prompt=item.prompt;
                row.number=row.angle || row.measurement.number;
                row.tolerance='0';
                step(at+1);
            });
            const use=button('Use number and continue',buttons,()=>{
                const {issue,field:key,next}=numericChoice(row);
                if (issue || !ready()) {
                    update();
                    controls[key]?.focus();
                    return;
                }
                if (!guard()) return;
                row.written=false;
                row.choice=next;
                step(at+1);
            });
            use.className='studio-primary';
            const ready=()=>!item.diagram || Boolean(image?.complete && image.naturalWidth);
            function update() {
                const {issue,field:key,range:limits}=numericChoice(row);
                for (const [name,input] of Object.entries(controls)) input.setAttribute('aria-invalid',String(key===name));
                range.textContent=limits?(row.choice?'Selected · ':'Full credit · ')+limits:'';
                use.disabled=!ready() || !!issue;
                warning.textContent=!ready()?(image && !image.complete?'Loading worksheet figure…':
                    'Worksheet figure unavailable. Restore it before switching grading.'):(issue || '');
            }
            if (image) image.onload=image.onerror=update;
            update();
        }
        function summary() {
            if (!guard()) return;
            const selected=rows.filter(r=>r.choice);
            openSection('Review choices · '+countLabel(selected.length));
            node('p','Only selected questions switch to numeric grading. They keep their points and drawings and need your approval. Undo restores all changes together.',main);
            const list=node('ol',null,main);
            rows.forEach((row,i)=>{
                const line=node('li',null,list);
                const n=row.index+1;
                const credit=row.choice?numericChoice(row).range:
                    row.written?'Keep written':'No change · written';
                node('span','Question '+n+' · '+credit,line);
                button('Change question '+n,line,()=>step(i));
            });
            const apply=button('Apply '+countLabel(selected.length),actions(main),()=>{
                if (!selected.length || !guard()) return;
                // Every choice is based on the same untouched draft. One
                // notification creates one undo step and one autosave.
                for (const {item,index,choice} of selected) {
                    if (cropSources.has(item)) cropSources.set(choice,cropSources.get(item));
                    draft.questions[index]=choice;
                }
                dialog.close();
                invalidateDraft();
                renderDraft();
                const index=selected[0].index;
                const input=cards.children[index]?.querySelector('[data-tolerance]');
                input?.closest('details')?.setAttribute('open','');
                input?.focus();
                message('Numeric grading added. Check the student view and approve the changed questions.');
            });
            apply.className='studio-primary';
            apply.disabled=!selected.length;
        }
        dialog.showModal();
        step(0);
    });
    launch.setAttribute('aria-haspopup','dialog');
    function refresh() {
        const n=state.draft.published?0:numericProposals(state.draft.questions).length;
        launch.hidden=n<2;
        launch.textContent='Review numeric grading ('+n+')';
    }
    launch.hidden=true;
    return refresh;
}
