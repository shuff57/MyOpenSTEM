import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import {graphDrawing} from './stemstudio-graph-redraw-model.js?v=4';
import {graphQuestionFromDrawing,publicGraph} from './stemstudio-graph-activity.js?v=6';
import {offerPlotSegments} from './stemstudio-segment-question.js?v=4';

const instruction='Remove the original question if it would give away the answer.';
const limit='A draft can contain up to 100 questions. Make room before adding a graph.';
const stale='The original question changed. Reopen it to make a graphing question.';

// Build a new activity from the canonical drawing. Never copy the imported
// item, its image, previous answer, verification state or review evidence.
export function offerGraphQuestion({root,node,button,field,item,actions,active,append,state,byId,message}) {
    if (!graphDrawing(item)?.model) return;
    const card=actions.closest('fieldset');
    if (card) offerPlotSegments({root,node,button,item,card,host:actions,active,append,state,byId,message,
        source:()=>graphQuestionFromDrawing(graphDrawing(item)?.model,'y')});
    let opened;
    const launch=button('Make a graphing question',actions,()=>{
        if (opened?.open || !active()) return;
        const draft=state.draft;
        if (draft.published) return message(stale,true);
        if (draft.questions.length>=100) return message(limit,true);
        const index=draft.questions.indexOf(item);
        const model=graphDrawing(item)?.model;
        if (index<0 || !model) return message(stale,true);
        let copy;
        try { copy=graphQuestionFromDrawing(model,'y'); }
        catch (e) { return message(e.message,true); }

        const snapshot=JSON.stringify(item);
        const current=()=>active() && state.draft===draft && !draft.published &&
            draft.questions[index]===item && JSON.stringify(item)===snapshot;
        const dialog=node('dialog',null,root);
        opened=dialog;
        dialog.className='studio-figure-file studio-redraw';
        dialog.setAttribute('aria-label','Make a graphing question');
        dialog.style.cssText='scroll-padding-bottom:6rem;padding-bottom:0;overflow-wrap:anywhere';
        for (const event of ['input','change']) dialog.addEventListener(event,e=>e.stopPropagation());
        const title=node('h2','Make a graphing question',dialog);
        title.tabIndex=-1;
        title.autofocus=true;
        node('p','Add a separate 1-point question. The original stays in your draft. '+instruction,dialog);
        const columns=node('div',null,dialog);
        columns.className='studio-redraw-grid';
        const editor=node('div',null,columns);
        editor.style.minWidth='0';
        const mode=field(editor,'Coordinates to grade','y',render,
            {choices:{y:'Y only · show X',x:'X only · show Y',both:'Both coordinates'}});
        const help=node('p',null,editor);
        const prompt=field(editor,'New student prompt','',()=>{check.checked=false; update();},{rows:4});
        prompt.required=true;
        prompt.maxLength=2000;
        prompt.placeholder='Give students the data or rule to plot and explain the point order.';
        node('small','Include everything students need. They will not see the worksheet image or the answer key.',editor);
        const jump=button('Try student view',editor,()=>{
            preview.scrollIntoView({block:'start'});
            host.querySelector('svg')?.focus({preventScroll:true});
        });
        const key=node('section',null,editor);
        key.className='studio-review';
        node('h3','Answer key · Teacher only',key);
        const relabelled=model.points.some((p,i)=>p.label!==copy.labels[i]);
        node('p',relabelled?'New letters follow the drawing from left to right. Check each one against your instructions.':
            'Points connect in the same order as the drawing.',key);
        const list=node('ol',null,key);
        list.style.cssText='padding-left:1.45rem;line-height:1.6;font-variant-numeric:tabular-nums';
        model.points.forEach(({x,y,label},i)=>{
            const from=relabelled && label && label!==copy.labels[i]?' (was “'+label+'”)':'';
            node('li',copy.labels[i]+' · ('+x+', '+y+')'+from,list);
        });
        node('p','Each point starts with an equal share. After adding, choose individual weights, givens or partial credit.',editor);
        const signature=()=>JSON.stringify([mode.value,prompt.value]);
        let approved;
        const check=field(editor,'I checked the label order, coordinates and instructions.',false,value=>{
            approved=value?signature():null;
            update();
        },{type:'checkbox'});
        check.parentElement.prepend(check);
        check.parentElement.style.minHeight='44px';
        const preview=node('section',null,columns);
        preview.style.minWidth='0';
        preview.setAttribute('aria-label','Student preview');
        node('h3','Student preview',preview);
        const text=node('p',null,preview);
        text.style.whiteSpace='pre-wrap';
        const host=node('div',null,preview);
        node('small','Try the graph here. Practice moves are discarded.',preview);
        const back=button('Edit instructions',preview,()=>prompt.focus());
        function updateLayout() {
            jump.hidden=back.hidden=editor.offsetTop===preview.offsetTop;
        }
        let layout;
        const resize=new ResizeObserver(()=>{
            cancelAnimationFrame(layout);
            layout=requestAnimationFrame(updateLayout);
        });
        const status=node('p',null,dialog);
        status.setAttribute('role','status');
        status.tabIndex=-1;
        const footer=node('div',null,dialog);
        footer.className='studio-actions';
        footer.style.cssText='display:grid;grid-template-columns:max-content minmax(0,max-content);position:sticky;bottom:0;z-index:1;margin-top:0;padding:.6rem 0;background:var(--stem-surface,#fff);border-top:1px solid var(--stem-border,#d6cbbb)';
        button('Cancel',footer,()=>dialog.close());
        let submitted=false,ready=false;
        const add=button('Add graphing question',footer,submit);
        add.className='studio-primary';
        add.style.whiteSpace='normal';

        function update() {
            const value=prompt.value.trim();
            text.textContent=value || 'Your instructions will appear here.';
            const valid=ready && value.length>0 && value.length<=2000;
            check.disabled=!valid;
            if (!valid) check.checked=false;
            if (!check.checked) approved=null;
            add.disabled=submitted || !check.checked || !valid;
            status.classList.toggle('studio-error',!ready);
            if (ready) status.textContent=!value?'Write the new student prompt.':
                !valid?'Use up to 2,000 characters.':check.checked?'Ready to add for review.':'Review the point order and coordinates before adding.';
        }
        function render() {
            check.checked=ready=false;
            host.replaceChildren();
            try {
                copy=graphQuestionFromDrawing(model,mode.value);
                const {x,y}=copy.graph;
                help.textContent=mode.value==='both'?'Students place both coordinates for each point.':
                    'Students enter '+(mode.value==='y'?y.label:x.label)+'. '+(mode.value==='y'?x.label:y.label)+' is given.';
                globalThis.FigurePoints.mount(host,publicGraph(copy));
                ready=true;
            } catch (e) { status.textContent=e.message; }
            update();
        }
        function problem(text) {
            check.checked=false;
            update();
            status.textContent=text;
            status.className='studio-error';
            status.focus();
        }
        function submit() {
            if (submitted || !dialog.open || add.disabled || !ready || !check.checked) return;
            if (!current()) {
                dialog.close();
                return message(stale,true);
            }
            if (draft.questions.length>=100) return problem(limit);
            if (approved!==signature()) {
                render();
                return problem('The instructions or grading changed. Check the preview again.');
            }
            const next={...copy,prompt:prompt.value.trim(),title:'Plot a line graph',points:1,
                worksheetImport:true,approved:false,
                sourceWarning:'Check the prompt, point labels and grading against the drawing. '+instruction};
            if (typeof item.sourceLabel==='string' && item.sourceLabel.trim())
                next.sourceLabel=Array.from(item.sourceLabel.trim()).slice(0,254).join('');
            if (!next.prompt || next.prompt.length>2000) return update();
            if (draft.questions.some(q=>q.type==='figurepoints' && q.prompt===next.prompt &&
                q.labels===next.labels && q.scoring===next.scoring &&
                JSON.stringify([q.graph,q.targets])===JSON.stringify([next.graph,next.targets]))) {
                return problem('This graph and prompt are already in the draft.');
            }
            const document={...draft,questions:[...draft.questions,next]};
            if (!fitsDraft(document,state.draftRev)) {
                return problem('This would exceed the draft size limit. Make room before adding the graph.');
            }
            submitted=add.disabled=true;
            dialog.close();
            append(next);
            const card=byId('draft-questions').children[draft.questions.indexOf(next)];
            card?.querySelector('[data-review-field="prompt"]')?.focus({preventScroll:true});
            card?.scrollIntoView({block:'start'});
            message('Graphing question added for review. Check its grading before approving. '+instruction);
        }
        const close=()=>dialog.close();
        card?.addEventListener('studio-remove',close);
        dialog.onclose=()=>{
            resize.disconnect();
            cancelAnimationFrame(layout);
            card?.removeEventListener('studio-remove',close);
            dialog.remove();
        };
        dialog.showModal();
        render();
        updateLayout();
        resize.observe(columns);
    });
    launch.disabled=!!state.draft.published;
    launch.setAttribute('aria-haspopup','dialog');
    return launch;
}
