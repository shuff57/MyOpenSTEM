import {previewQueue,zoomControl} from './stemstudio-figure-preview.js?v=6';

const phases=['New moon','Waxing crescent','First quarter','Waxing gibbous',
    'Full moon','Waning gibbous','Last quarter','Waning crescent'];
const studioId=id=>/^studio-[a-f0-9]{64}$/.test(id);

// verSHion earth/sky.rs::phase_path renders all eight positions together.
// For one worksheet disk, use its same projected ellipse and lit side in
// geometry-diagram. At this radius 48 chords differ from each arc by <0.1 px.
export function moonSpec(phase) {
    if (!Number.isInteger(phase) || phase<0 || phase>=phases.length) throw Error('Select a Moon phase.');
    const dark='#223045',light='#fff9e2',radius=160;
    const nodes={worksheetMoon:[180,180]}, paths=[];
    const disk={center:'worksheetMoon',rx:radius,ry:radius,color:dark,width:4,fill:phase===4?light:dark};
    let alt=phase===4?'The entire disk is illuminated.':'The entire disk is dark.';
    if (phase!==0 && phase!==4) {
        const side=phase<4?1:-1;
        const terminator=Math.cos(phase*Math.PI/4);
        const points=[];
        const round=n=>Number(n.toFixed(2));
        const point=(angle,scale)=>{
            const name='p'+points.length;
            nodes[name]=[round(180+radius*side*scale*Math.sin(angle)),round(180-radius*Math.cos(angle))];
            points.push(name);
        };
        for (let i=0;i<=48;i++) point(i*Math.PI/48,1);
        if (Math.abs(terminator)>1e-8) for (let i=47;i>0;i--) point(i*Math.PI/48,terminator);
        paths.push({nodes:[...points,points[0]],width:0.2,color:dark,fill:light});
        const fraction=['','A narrow sliver','Half','Most'][Math.min(phase,8-phase)];
        alt=fraction+' of the disk is illuminated, starting from the '+(side>0?'right':'left')+' edge.';
    }
    return {source:'geometry-diagram',alt,params:{width:360,height:360,font:'Sans',
        diagram:JSON.stringify({nodes,ellipses:[disk],paths})}};
}

// Match only our own unmodified drawing. A generic geometry edit could
// introduce annotations or alter the silhouette and must not be overwritten.
export function moonDrawing(item) {
    const figure=item?.diagram;
    if (!item?.worksheetImport || item.type!=='essay' || item.variants ||
        !studioId(figure?.id) || figure.markup) return null;
    if (!figure.source) {
        if (!/^(?:label|identify|name) (?:each |this |the )?(?:phase(?:s)? of the moon|moon phase(?:s)?)\b/i
            .test(String(item.prompt).trim().replace(/\s+/g,' '))) return null;
        return {crop:figure,phase:null};
    }
    const params=figure.params;
    if (figure.source!=='geometry-diagram' || !studioId(figure.originalCrop?.id) ||
        Number(params?.width)!==360 || Number(params.height)!==360 ||
        typeof params.diagram!=='string' || !params.diagram.includes('worksheetMoon')) return null;
    const phase=phases.findIndex((_,i)=>params.diagram===moonSpec(i).params.diagram);
    return phase<0?null:{crop:figure.originalCrop,phase};
}

function conflict(item,phase) {
    const key=String(item.referenceKey||'').trim().toLowerCase().replace(/\.$/,'').replace(/^third quarter$/,'last quarter');
    const found=phases.findIndex(name=>name.toLowerCase()===key);
    return found>=0 && phase!==found ? 'The drawing shows '+phases[phase].toLowerCase()+
        ', but the teacher reference says '+phases[found].toLowerCase()+'. Review the reference before approving.' : '';
}

export function moonControls({root,node,field,button,api,imageUrl,item,card,actions,active,apply}) {
    const current=moonDrawing(item);
    if (!current) return;
    const {crop,phase}=current;
    if (phase!==null) {
        const warning=node('span',null,actions);
        warning.className='studio-error';
        warning.setAttribute('role','status');
        const check=()=>{ warning.textContent=conflict(item,phase); };
        card.addEventListener('input',check);
        check();
    }
    button(phase===null?'Build editable Moon phase':'Edit Moon phase',actions,()=>{
        if (!active()) return;
        const {prompt,referenceKey,diagram}=item;
        const original=JSON.stringify(diagram);
        const valid=()=>active() && item.prompt===prompt && item.referenceKey===referenceKey &&
            JSON.stringify(item.diagram)===original;
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-redraw';
        dialog.setAttribute('aria-label','Match the Moon phase');
        node('h2','Match the Moon phase',dialog);
        node('p','Choose the picture that matches the worksheet. Waxing is lit on the right and waning on the left. Applying clears approval and keeps your teacher reference.',dialog);
        const choices={'':'Choose a phase'};
        phases.forEach((label,i)=>{ choices['p'+i]=label; });
        const select=field(dialog,'Moon phase',phase===null?'':'p'+phase,update,{choices});
        const grid=node('div',null,dialog);
        grid.className='studio-redraw-grid';
        const images=['Worksheet image','Student drawing'].map(label=>{
            const group=node('div',null,grid);
            group.className='studio-edit-preview';
            group.setAttribute('role','group');
            group.setAttribute('aria-label',label);
            node('h3',label,group);
            const image=node('img');
            image.alt=label;
            zoomControl(group,image,node,button);
            return image;
        });
        images[0].alt=crop.alt || 'Worksheet image';
        images[0].src=imageUrl(crop.id);
        if (item.pin) node('p','Changing the drawing clears the answer position.',dialog);
        const status=node('p',null,dialog);
        status.setAttribute('role','status');
        const buttons=node('div',null,dialog);
        buttons.className='studio-actions';
        button('Cancel',buttons,()=>dialog.close());
        let ready;
        const stale='Question changed. Close and reopen the comparison.';
        const use=button('Apply Moon phase',buttons,async()=>{
            if (!ready || use.disabled || !dialog.open) return;
            if (!valid()) { status.textContent=stale; return; }
            const spec=ready;
            use.disabled=select.disabled=true;
            status.textContent='Saving drawing…';
            try {
                const {id}=await api('renderFigure',{id:spec.source,params:spec.params});
                if (!dialog.open || spec!==ready) return;
                if (!valid()) { status.textContent=stale; return; }
                if (!studioId(id)) throw Error('Could not save the drawing. Please try again.');
                dialog.close();
                apply(crop,{...spec,id});
            } catch (error) {
                status.textContent=error.message;
                use.disabled=select.disabled=false;
            }
        });
        use.className='studio-primary';
        const queue=previewQueue(async index=>{
            const spec=moonSpec(index);
            const {png}=await api('renderFigure',{id:spec.source,params:spec.params,preview:true});
            images[1].src='data:image/png;base64,'+png;
            images[1].alt=spec.alt;
            await Promise.all(images.map(img=>img.decode()));
            return {spec,index};
        },({spec,index})=>{
            if (!dialog.open) return;
            images[1].hidden=false;
            ready=spec;
            status.textContent=conflict(item,index) || (index===phase?'Current drawing. Choose a different phase to edit.':
                'Compare both images. You can restore the original later.');
            use.disabled=index===phase;
        },()=>{ status.textContent='Could not display both images. Choose another phase or cancel and try again.'; },200);
        function update() {
            queue.cancel();
            ready=null;
            use.disabled=images[1].hidden=true;
            if (!select.value) { status.textContent='Select a phase to preview it.'; return; }
            status.textContent='Drawing Moon…';
            queue.schedule(Number(select.value.slice(1)));
        }
        dialog.onclose=()=>{ queue.cancel(); dialog.remove(); };
        dialog.showModal();
        update();
    });
}
