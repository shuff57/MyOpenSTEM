import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import {matchingCropRows} from './stemstudio-crop.js?v=17';
import {graphDrawing} from './stemstudio-graph-redraw.js?v=12';
import {zoomControl} from './stemstudio-figure-preview.js?v=6';

// Keep an independent copy. A teacher can later edit or restore one question
// without a graph change silently invalidating the rest of the worksheet.
export function graphTargets(item,questions,sources,source) {
    if (!source || sources.get(item)!==source || !questions.includes(item)) return [];
    const current=graphDrawing(item);
    if (!current?.model) return [];
    return matchingCropRows(current.crop.id,item.sourcePage,questions,sources,source)
        .filter(({item:q})=>!q.variants && !q.qid && !['figuretarget','figureviews','plantcell','flower3d',
            'figuregrid','figurepoints','figuretriangle','figureangle','figuremolecule'].includes(q.type));
}

export function offerGraphCopies({root,node,button,field,card,actions,item,imageUrl,active,source,
        draft,sources,applied,message}) {
    if (!graphTargets(item,draft.questions,sources,source).length) return;
    const open=button('Use graph on related questions',actions,()=>{
        const rows=graphTargets(item,draft.questions,sources,source);
        const stale='The draft changed. Reopen the graph to check the related questions.';
        if (!active() || !rows.length) return message(stale,true);
        const before=JSON.stringify(item);
        const {id,alt,params,source:generator,originalCrop}=item.diagram;
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-redraw studio-share-graph';
        dialog.setAttribute('aria-label','Use graph on related questions');
        const heading=node('h2','Use graph on related questions',dialog);
        heading.tabIndex=-1;
        heading.autofocus=true;
        node('p','These questions use the same worksheet image on page '+item.sourcePage+
            '. Each copy stays editable on its own.',dialog);
        const preview=node('div',null,dialog);
        preview.className='studio-redraw-grid';
        const ready=[['Original image',originalCrop],['Your graph',{id,alt}]].map(([title,figure])=>{
            const group=node('div',null,preview);
            group.className='studio-edit-preview';
            node('h3',title,group);
            const image=node('img');
            image.src=imageUrl(figure.id);
            image.alt=figure.alt || title;
            zoomControl(group,image,node,button);
            return image.decode();
        });
        node('p','Prompts, keys, scoring rules and points stay the same. Review the selected questions again and replace any answer markers.',dialog);
        const list=node('fieldset',null,dialog);
        node('legend','Questions to update',list);
        const all=field(list,'Select all '+rows.length+' questions',false,v=>{
            for (const row of rows) row.pick.checked=v;
            update();
        },{type:'checkbox'});
        all.parentElement.hidden=rows.length===1;
        for (const row of rows) {
            const q=row.item;
            row.before=JSON.stringify(q);
            const markers=(q.type==='multipart'?q.parts || []:[q]).filter(p=>p.pin).length;
            const title=(q.title || q.prompt || 'Untitled').trim().slice(0,160);
            row.pick=field(list,'Question '+(row.index+1)+' · '+title+
                (q.approved || q.verified?' · approved':'')+
                (markers?' · '+markers+' marker'+(markers===1?'':'s')+' to replace':''),false,update,{type:'checkbox'});
            if (q.diagram.alt) node('small',q.diagram.alt,list);
        }
        const useAlt=field(dialog,'Use this graph description on every copy',false,null,{type:'checkbox'});
        useAlt.disabled=!alt?.trim();
        node('p',alt || 'Each question keeps its image description.',dialog);
        const status=node('p','Loading images…',dialog);
        status.setAttribute('role','status');
        const tools=node('div',null,dialog);
        tools.className='studio-actions';
        button('Cancel',tools,()=>dialog.close());
        let loaded=false;
        function update() {
            const n=rows.filter(row=>row.pick.checked).length;
            all.checked=n===rows.length;
            all.indeterminate=!!n && !all.checked;
            apply.textContent=n?'Copy graph to '+n+' question'+(n===1?'':'s'):'Copy graph';
            apply.disabled=!loaded || !n;
        }
        const apply=button('Copy graph',tools,()=>{
            if (!dialog.open || apply.disabled) return;
            const selected=rows.filter(row=>row.pick.checked);
            const current=graphTargets(item,draft.questions,sources,source);
            if (!active() || JSON.stringify(item)!==before || selected.some(row=>
                !current.some(v=>v.item===row.item && v.index===row.index) ||
                JSON.stringify(row.item)!==row.before)) {
                dialog.close();
                return message(stale,true);
            }
            const copies=selected.map(({item:q,index})=>({q,index,drawing:{
                id,source:generator,params:structuredClone(params),
                alt:useAlt.checked || !q.diagram.alt?.trim()?alt:q.diagram.alt
            }}));
            // Stay inside the draft save limit before changing any question.
            const updated=new Map(copies.map(({q,drawing})=>[q,{...q,diagram:{...drawing,originalCrop:q.diagram}}]));
            const next={...draft,questions:draft.questions.map(q=>updated.get(q)||q)};
            if (!fitsDraft(next,0,copies.length*100)) {
                status.textContent='This would exceed the draft size limit. Select fewer questions.';
                return;
            }
            dialog.close();
            applied(copies);
        });
        apply.className='studio-primary';
        update();
        const close=()=>dialog.close();
        card.addEventListener('studio-remove',close);
        dialog.onclose=()=>{
            card.removeEventListener('studio-remove',close);
            dialog.remove();
        };
        dialog.showModal();
        Promise.all(ready).then(()=>{
            if (!dialog.open) return;
            loaded=true;
            status.textContent='';
            update();
        }).catch(()=>{status.textContent='One image could not load. Check the drawing and original image before copying.';});
    });
    open.setAttribute('aria-haspopup','dialog');
}
