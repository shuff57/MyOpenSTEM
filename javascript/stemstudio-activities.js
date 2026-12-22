import '../assessment/libs/figurepoints.js?v=8';
import {pointEditor,validPoints} from './stemstudio-points.js?v=1';
import {graphEditor,validGraphQuestion} from './stemstudio-graph-activity.js?v=4';
import {validSegmentQuestion} from './stemstudio-segment-activity.js?v=2';
import {editSegmentQuestion,offerPlotSegments} from './stemstudio-segment-question.js?v=4';
import '../assessment/libs/figuregrid.js?v=5';
import {gridEditor,validGrid} from './stemstudio-grid.js?v=1';
import '../assessment/libs/figuretriangle.js?v=2';
import '../assessment/libs/figureangle.js?v=3';
import '../assessment/libs/figuremolecule.js?v=6';
import {moleculeQuestion} from './stemstudio-molecule.js?v=1';
import {editMoleculeDirections} from './stemstudio-molecule-directions.js?v=1';
import {moleculeModels} from './stemstudio-molecule-models.js?v=1';
import {angleEditor,validAngle} from './stemstudio-protractor.js?v=2';
import {validateLabelActivity} from './stemstudio-label-activity.js?v=12';
import {activityPng,uploadPng,readImageActivity,readWorksheetHomework,checkWorksheetKeys} from './stemstudio-image-activity.js?v=3';
import {triangleEditor,validTriangle} from './stemstudio-triangle.js?v=2';
import {loadSpecimen,specimenParts,specimenPicker,specimenStarterConflict,validTargets,shareTargets,validShare,incompatibleShares} from './stemstudio-specimen.js?v=10';

import {checkedActivity,isActivity} from './stemstudio-activity-data.js?v=3';
export {isActivity};

export async function readActivity(file, api, room=100) {
    if (file.size > 44000000) throw Error('Choose an activity smaller than 44 MB.');
    const source=await file.text();
    let input;
    try { input = JSON.parse(source); } catch { throw Error('Choose a Figure Studio activity JSON file.'); }
    checkWorksheetKeys(source);
    if (input?.format==='worksheet-homework-1') {
        if (file.size>5500000) throw Error('Choose a worksheet homework file up to 5.5 MB.');
        return readWorksheetHomework(input,api,{validAngle,validateLabelActivity},room);
    }
    if (input?.type==='figuretarget' || input?.type==='figurelabels' ||
        (input?.type==='figureangle' && input.format==='figure-activity-10'))
        return readImageActivity(input,api,{validAngle,validateLabelActivity});
    const item=checkedActivity(input,{validTargets,shareTargets,validShare,validPoints,validGraphQuestion,
        validSegmentQuestion,validGrid,validAngle,validTriangle,readMolecule:q=>moleculeQuestion(q,moleculeModels)});
    if (item.type!=='figureviews') return item;
    const {views}=item;
    // Decode all images before uploading any of them.
    const images = [];
    for (const view of views) images.push(await activityPng(view.png));
    item.views = [];
    for (const [i,image] of images.entries()) {
        const id = await uploadPng(image, api);
        if (item.views.some(v => v.id === id)) throw Error('Choose visually distinct drawings.');
        item.views.push({id,alt:views[i].alt,credit:views[i].credit});
    }
    return item;
}

export function activityTools({root,byId,node,button,field,api,run,editor,state,invalidateDraft,session,message,renderDraft}) {
    let specimenNotice=0;
    const file = byId('activity-file');
    byId('activity').onclick = () => file.click();
    file.onchange = () => {
        const source = file.files[0];
        file.value = '';
        if (!source) return;
        run('Opening figure activity…',async () => {
            if (!state.draft.published && state.draft.questions.length >= 100) throw Error('Start another draft after 100 questions.');
            const room=state.draft.published?100:100-state.draft.questions.length;
            const result=await readActivity(source,api,room);
            if (Array.isArray(result)) {
                editor.appendMany(result,null,{focusFirst:true});
                const total=result.reduce((sum,q)=>sum+q.points,0);
                return result.length+(result.length===1?' question added':' questions added')+' · '+
                    total+(total===1?' point. ':' points. ')+'Check each question and its credit before assigning.';
            }
            editor.append(result);
            return 'Activity added to your draft. Check the question, answer choices and credit before assigning.';
        });
    };
    return function editActivity(item, card, promptInput, pointsInput, titleInput) {
        if (item.type==='figuremolecule') {
            const host=node('div',null,card);
            const view=editMoleculeDirections({root:host,item,promptInput,titleInput,pointsInput,change:invalidateDraft});
            card.addEventListener('studio-remove',()=>view.destroy(),{once:true});
            return;
        }
        if (item.type==='figureangle') {
            const held=session.pendingFigure(item);
            if (!held && !validAngle(item)) {
                node('p','This protractor activity is incomplete. Check the source and its answer key.',card).className='studio-error';
                return;
            }
            const view=held || angleEditor({item,card,node,button,field,changed:invalidateDraft,
                imageUrl:editor.imageUrl,promptInput,pointsInput,
                pendingChanged:pending=>session.setPendingFigure(item,pending ? view : null)});
            if (held) {
                card.append(view.root);
                view.bind(promptInput,pointsInput);
            }
            card.addEventListener('studio-remove',()=>{
                if (!session.pendingFigure(item) || !state.draft.questions.includes(item)) view.destroy();
            },{once:true});
            return;
        }
        if (item.type==='figurepoints') {
            if (item.graph?.mode==='segments')
                return editSegmentQuestion({root,byId,card,item,node,button,state,invalidateDraft,session,message,renderDraft});
            if (Object.hasOwn(item,'graph')) {
                if (!validGraphQuestion(item)) {
                    node('p','This line graph is incomplete. Check the original activity and its scales.',card).className='studio-error';
                    return;
                }
                offerPlotSegments({root,byId,card,host:card,item,node,button,state,session,message,
                    append:editor.append,source:()=>item});
                const held=session.pendingFigure(item);
                if (held) {
                    card.append(held.root);
                    held.bind(promptInput,pointsInput);
                } else {
                    const view=graphEditor(card,item,invalidateDraft,promptInput,pointsInput,
                        pending=>session.setPendingFigure(item,pending?view:null));
                }
                return;
            }
            if (!validPoints(item)) {
                node('p','This plot is incomplete. Reimport a valid activity.',card).className='studio-error';
                return;
            }
            return pointEditor(card,item,invalidateDraft,promptInput,pointsInput);
        }
        if (item.type==='figuregrid') {
            if (!validGrid(item)) {
                node('p','This grid is incomplete. Reimport a valid activity.',card).className='studio-error';
                return;
            }
            return gridEditor(card,item,invalidateDraft,promptInput);
        }
        if (item.type==='figuretriangle') {
            if (!validTriangle(item)) {
                node('p','This triangle is incomplete. Reimport a valid graded construction.',card).className='studio-error';
                return;
            }
            // Keep the actual inputs when another question causes a redraw.
            // An incomplete number (such as "-") cannot round-trip through JSON.
            const held=session.pendingFigure(item);
            const view=held || triangleEditor(card,item,invalidateDraft,pending=>{
                session.setPendingFigure(item,pending ? view : null);
            });
            if (held) card.append(view.root);
            card.addEventListener('studio-remove',()=>{
                if (!session.pendingFigure(item) || !state.draft.questions.includes(item)) view.destroy();
            },{once:true});
            return;
        }
        if (item.type==='figuretarget') return editor.editTarget(item,card);
        const parts=specimenParts(item.type);
        // Opening a malformed saved draft must not silently change its answer key.
        if (parts && (!Array.isArray(item.targets) || (item.targets.length && !validTargets(item)))) {
            const warning=node('div',null,card);
            node('p','The saved answers do not match this model. Reset the selection to choose new answers.',warning);
            button('Reset model answers',warning,()=>{
                item.targets=[];
                item.partial=false;
                delete item.partWeights;
                warning.remove();
                editActivity(item,card,promptInput,pointsInput,titleInput);
                invalidateDraft();
            }).dataset.reviewField='targets';
            return;
        }
        if (parts && incompatibleShares(item)) {
            const warning=node('div',null,card);
            node('p','The saved shares do not match the selected structures. Reset the shares to edit and preview this question.',warning);
            button('Reset grading shares',warning,()=>{
                delete item.partWeights;
                if (typeof item.partial!=='boolean') item.partial=false;
                warning.remove();
                editActivity(item,card,promptInput,pointsInput,titleInput);
                invalidateDraft();
            }).dataset.reviewField=item.targets.length?'shares':'targets';
            return;
        }
        const practice = button('Try as student',card,()=>tryActivity(item,node,button));
        const group = node('div',null,card);
        group.className = 'studio-fields';
        if (parts) {
            group.setAttribute('role','group');
            group.setAttribute('aria-label','Correct structures');
            const selected=node('p',null,card);
            selected.setAttribute('role','status');
            group.before(selected);
            const boxes=new Map();
            const syncModel=specimenPicker({type:item.type,node,button,card,group,selected:()=>item.targets,
                choose:ids=>{
                    item.targets=ids;
                    for (const [id,box] of boxes) box.checked=ids.includes(id);
                    update();
                    invalidateDraft();
                }});
            const partial = field(card,'Allow partial credit for a correct subset with no extra selections',item.partial,
                value=>{item.partial=value; update(); invalidateDraft();},{type:'checkbox'});
            const shares={...item.partWeights};
            const share = id => Object.hasOwn(shares,id) ? shares[id] : 1;
            // Keep fieldset children stable while toggling guidance and
            // grading choices. Chromium can otherwise collapse the open 3D model.
            const custom = field(node('div',null,card),'Set a different share for each structure',!!item.partWeights,
                ()=>{update();invalidateDraft();},{type:'checkbox'});
            const panel=node('div',null,card);
            const wrapper=node('div');
            // Keep a tapped part and its checklist row in the same place.
            group.after(wrapper);
            const notice=node('div',null,wrapper);
            notice.className='studio-book-review';
            const problem=node('p',null,notice);
            problem.id='studio-specimen-issue-'+(++specimenNotice);
            problem.setAttribute('role','status');
            const actions=node('div',null,notice);
            actions.className='studio-actions';
            const restore=button('Restore starter answers',actions,()=>{
                const expected=specimenStarterConflict(item);
                if (!expected || expected.type!==item.type || !card.isConnected || state.draft.published ||
                    !state.draft.questions.includes(item)) return;
                // Shares belong to structure IDs. Never transfer a removed
                // structure's credit to another part by position.
                item.targets=[...expected.targets];
                for (const [id,box] of boxes) box.checked=item.targets.includes(id);
                syncModel();
                update();
                invalidateDraft();
                promptInput.focus();
            });
            button('Edit prompt',actions,()=>promptInput.focus());
            const review=()=>{
                const expected=specimenStarterConflict(item);
                const invalid=item.partWeights && !Object.values(item.partWeights).every(validShare);
                practice.disabled=!item.targets.length || !!expected || !!invalid;
                notice.hidden=!expected;
                if (!expected) {
                    if (problem.textContent) problem.textContent='';
                    if (promptInput.getAttribute('aria-describedby')===problem.id) promptInput.removeAttribute('aria-describedby');
                    return;
                }
                restore.hidden=expected.type!==item.type;
                const names=expected.targets.map(id=>specimenParts(expected.type)[id]).join(' and ');
                const text=restore.hidden?'This starter prompt belongs to a different 3D model. Edit the prompt for this model.':
                    'The starter prompt asks for '+names+'. Restore those answers or edit the prompt to match your key.';
                if (problem.textContent!==text) problem.textContent=text;
                promptInput.setAttribute('aria-describedby',problem.id);
            };
            promptInput.addEventListener('input',review);
            const update = () => {
                const count=item.targets.length;
                selected.textContent=!count?'Answer key empty. Choose at least one correct structure.':
                    count===1?'Answer key · 1 structure. Students choose one numbered part.':
                    'Answer key · '+count+' structures. Students choose numbered parts. Check that the prompt asks for '+count+' selections.';
                partial.disabled = item.targets.length < 2;
                // A single target always scores exactly. Preserve the stored
                // preference when opening a draft or toggling between 1 and 2.
                partial.checked=item.partial===true && !partial.disabled;
                custom.parentElement.hidden=!partial.checked;
                panel.replaceChildren();
                if (!partial.checked || !custom.checked) {
                    delete item.partWeights;
                    review();
                    return;
                }
                node('p','Set relative shares from 1 to 100. For example, 3 shares and 1 share split the points 75% and 25%.',panel);
                const fields=node('div',null,panel);
                fields.className='studio-fields';
                const summary=node('p',null,panel);
                summary.setAttribute('role','status');
                const inputs=new Map();
                const score=()=>{
                    item.partWeights=Object.fromEntries(item.targets.map(id=>[id,share(id)]));
                    for (const [id,input] of inputs) input.setAttribute('aria-invalid',String(!validShare(share(id))));
                    const weights=Object.values(item.partWeights);
                    review();
                    const sum=weights.every(validShare) ? weights.reduce((a,b)=>a+b,0) : 0;
                    summary.textContent=!sum?'Use whole numbers from 1 to 100.':
                        item.targets.map(id=>parts[id]+' '+Math.round(1000*item.partWeights[id]/sum)/10+'%').join(' · ');
                };
                for (const id of item.targets) {
                    const input=field(fields,parts[id]+' shares',share(id),value=>{
                        shares[id]=value==='' ? null : Number(value);score();invalidateDraft();
                    },{type:'number',min:1,max:100,step:1});
                    input.dataset.reviewField='shares';
                    inputs.set(id,input);
                }
                score();
            };
            for (const [key,name] of Object.entries(parts)) {
                const box=field(group,name,item.targets.includes(key),value=>{
                    item.targets = value ? [...item.targets,key] : item.targets.filter(id=>id!==key);
                    syncModel();
                    update();
                    invalidateDraft();
                },{type:'checkbox'});
                box.dataset.reviewField='targets';
                box.parentElement.prepend(box);
                box.parentElement.style.minHeight='44px';
                boxes.set(key,box);
            }
            update();
        } else {
            field(card,'Let students preview figures with a slider',item.slider === true,
                value=>{item.slider=value; invalidateDraft();},{type:'checkbox'});
            node('p','Students choose one figure. Give equivalent answers 100% and set partial credit for other choices.',card);
            const update = () => {
                practice.disabled = !item.views.some(v=>v.credit===100) || !item.views.some(v=>v.credit<100) ||
                    item.views.some(v=>!Number.isInteger(v.credit) || v.credit<0 || v.credit>100 || !/^studio-[0-9a-f]{64}$/.test(v.id));
            };
            update();
            item.views.forEach((v,i)=>{
                const column = node('div',null,group);
                const image = node('img',null,column);
                image.style.cssText = 'width:100%;height:160px;object-fit:contain;background:white';
                if (/^studio-[0-9a-f]{64}$/.test(v.id)) image.src = '../assessment/qimages/'+v.id+'.png';
                image.alt = v.alt;
                field(column,'Figure '+(i+1)+' · credit (%)',v.credit,value=>{
                    v.credit = value === '' ? null : Number(value);
                    update();
                    invalidateDraft();
                },{type:'number',min:0,max:100,step:1});
                field(column,'Image description',v.alt,value=>{
                    v.alt = image.alt = value;
                    invalidateDraft();
                },{rows:2}).maxLength=500;
                button('Enlarge figure '+(i+1),column,()=>{
                    const modal=node('dialog',null,card);
                    const big=image.cloneNode();
                    big.style.cssText='display:block;max-width:100%;max-height:75vh;object-fit:contain';
                    modal.append(big);
                    button('Close',modal,()=>modal.close());
                    modal.onclose=()=>modal.remove();
                    modal.showModal();
                });
            });
        }
    };
}

// This teacher-only rehearsal never submits an answer or writes to a draft.
async function tryActivity(item, node, button) {
    const modal = node('dialog',null,document.body);
    modal.setAttribute('aria-label','Practice the question');
    modal.style.cssText='width:min(680px,92vw);max-height:90vh;box-sizing:border-box;border:1px solid #91ab9e;border-radius:12px;padding:16px';
    const close = button('Close',modal,()=>modal.close());
    close.style.minHeight='44px';
    node('p',item.prompt,modal);
    const body=node('div',null,modal);
    const result=node('p',null,modal);
    result.setAttribute('role','status');
    let model;
    modal.onclose=()=>{model?.destroy(); modal.remove();};
    modal.showModal();
    if (specimenParts(item.type)) {
        try {
            const {make,parts,ids:original}=await loadSpecimen(item.type);
            if (!modal.open) return;
            let ids=[];
            node('p',item.targets.length===1?'Select one part.':'Select '+item.targets.length+' parts.',body);
            model=make(parts)(node('div',null,body),{mode:'identify',multiple:item.targets.length>1,
                requested:item.targets.length},selection=>{
                ids=(selection.parts || [selection.part]).map(id=>original.get(id));
                result.textContent='';
            });
            const check=button('Check selection',body,()=>{
                if (!ids.length) { result.textContent='Select a part first.'; return; }
                const correct=ids.every(id=>item.targets.includes(id));
                const shares=list=>item.partWeights ? list.reduce((sum,id)=>sum+item.partWeights[id],0) : list.length;
                const earned=correct && (item.partial || ids.length===item.targets.length) ? shares(ids) : 0;
                result.textContent='Practice score · '+Math.round(1000*earned/shares(item.targets))/10+'%';
            });
            check.style.minHeight='44px';
        } catch { result.textContent='The model could not load. Close and retry.'; }
    } else {
        if (item.slider === true) {
            practiceSlider(item.views,body,result,node,button);
            return;
        }
        const bar=node('div',null,body);
        bar.style.cssText='display:flex;gap:6px;flex-wrap:wrap';
        const img=node('img',null,body);
        img.style.cssText='display:block;width:100%;max-height:50vh;object-fit:contain;background:white';
        let active;
        const choose=button('Choose this figure',body,()=>{
            result.textContent='Figure '+(active+1)+' · practice score '+item.views[active].credit+'%';
        });
        choose.style.minHeight='44px';
        const tabs=item.views.map((view,i)=>{
            const tab=button('Figure '+(i+1),bar,()=>{
                active=i;
                img.src='../assessment/qimages/'+view.id+'.png';
                img.alt=view.alt;
                result.textContent='';
                tabs.forEach((el,j)=>{
                    el.setAttribute('aria-pressed',String(i===j));
                    el.style.fontWeight=i===j?'bold':'normal';
                });
            });
            tab.style.minHeight='44px';
            return tab;
        });
        tabs[0].click();
    }
}

function practiceSlider(views,body,result,node,button) {
    node('p','Move the slider to compare figures. Choose one answer.',body);
    const heading=node('strong',null,body);
    const img=node('img',null,body);
    img.style.cssText='display:block;width:100%;height:min(38vh,320px);object-fit:contain;background:white';
    const range=node('input',null,body);
    range.type='range';
    range.min=1;
    range.max=views.length;
    range.step=1;
    range.value=1;
    range.setAttribute('aria-label','Preview a figure');
    range.style.cssText='display:block;width:100%;min-height:44px;margin:0;accent-color:#124f44;cursor:pointer';
    const labels=node('div',null,body);
    labels.style.cssText='display:flex;justify-content:space-between;padding:0 4px 12px';
    labels.setAttribute('aria-hidden','true');
    views.forEach((_,i)=>node('span',String(i+1),labels));
    const actions=node('div',null,body);
    actions.style.cssText='display:flex;flex-wrap:wrap;gap:8px';
    let chosen=null;
    const choose=button('',actions,()=>{
        chosen=range.valueAsNumber;
        result.textContent='Figure '+chosen+' · practice score '+views[chosen-1].credit+'%';
        range.focus();
        updateChoice();
    });
    const clear=button('Clear answer',actions,()=>{
        chosen=null;
        result.textContent='';
        range.focus();
        updateChoice();
    });
    for (const action of [choose,clear]) {
        action.style.cssText='min-height:44px;border-radius:8px;padding:6px 12px;border:1px solid #124f44;font:inherit';
    }
    choose.style.cssText+=';flex:1;background:#124f44;color:white';
    clear.style.cssText+=';background:white;color:#124f44';
    function updateChoice() {
        const n=range.valueAsNumber;
        choose.disabled=chosen===n;
        choose.textContent=(choose.disabled?'Chosen':'Choose')+' figure '+n;
        clear.disabled=chosen===null;
    }
    function preview() {
        const n=range.valueAsNumber;
        const view=views[n-1];
        heading.textContent='Figure '+n+' of '+views.length;
        range.setAttribute('aria-valuetext',heading.textContent+'. '+view.alt);
        img.src='../assessment/qimages/'+view.id+'.png';
        img.alt=view.alt;
        updateChoice();
    }
    range.addEventListener('input',preview);
    preview();
}
