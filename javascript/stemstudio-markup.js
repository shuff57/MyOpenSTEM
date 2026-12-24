import {validDetail,drawDetail,detailPicker} from './stemstudio-print-detail.js?v=1';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';

// Keep the original crop and editable marks in the teacher draft. Only the
// flattened PNG and the teacher's description belong in the student question.
const palette = {blue:'#13469d',magenta:'#9f1c4b',green:'#00634e',black:'#181919'};
const tools = {label:'Label',callout:'Callout',arrow:'Arrow',line:'Line',ellipse:'Oval',cover:'White cover'};
const validId = id => /^studio-[a-f0-9]{64}$/.test(id);
const clamp = x => Math.min(1,Math.max(0,x));
const number = n => Math.round(n*1000)/1000;

const selectionPixels=layers=>layers.reduce((total,m)=>total+(m.tool==='detail'?m.source[2]*m.source[3]:0),0);

function readMarks(marks) {
    if (!marks || !validId(marks.original) || !Array.isArray(marks.layers) || marks.layers.length>40 ||
        marks.layers.some(m=> !m || !Object.hasOwn(palette,m.color) || (m.tool==='detail' ?
            !validDetail(m) : !Object.hasOwn(tools,m.tool) ||
            ![m.x,m.y,m.u,m.v].every(x=>Number.isFinite(x) && x>=0 && x<=1) ||
            ![1,2,3].includes(m.size) || typeof m.text!=='string' || m.text.length>80 ||
            (m.tool==='callout' && !['point','arrow'].includes(m.anchor)) ||
            typeof m.dashed!=='boolean')) || selectionPixels(marks.layers)>4000000) throw Error('These marks could not be opened. The saved image is unchanged.');
    return structuredClone(marks.layers);
}

// (u,v) is the teacher's exact target on the original crop. Resizing text
// can move the visible label box in from an edge, never the target. Compute
// the line intersection in image pixels so wide and tall crops behave alike.
function drawCallout(ctx,m,unit) {
    const {width:w,height:h}=ctx.canvas;
    const size=Math.max(9,(13+5*m.size)*unit);
    const pad=4*unit,edge=unit*2;
    ctx.font='600 '+size+'px system-ui, sans-serif';
    ctx.textAlign='center';
    ctx.textBaseline='middle';
    const value=m.text.trim();
    const maxWidth=Math.max(1,w-2*edge-4*pad);
    const width=ctx.measureText(value).width;
    const halfWidth=Math.min(width,maxWidth)/2+2*pad;
    const halfHeight=size*.64+pad;
    const x=Math.min(w-edge-halfWidth,Math.max(edge+halfWidth,m.x*w));
    const y=Math.min(h-edge-halfHeight,Math.max(edge+halfHeight,m.y*h));
    const u=m.u*w,v=m.v*h,dx=u-x,dy=v-y;
    const dist=Math.hypot(dx,dy),tip=unit*(7+m.size*2);
    const t=Math.min(1,halfWidth/Math.abs(dx),halfHeight/Math.abs(dy));
    const error=!value?'Enter a label for the callout.':
        width>maxWidth || 2*(halfHeight+edge)>h?'Shorten the label or choose a smaller size.':
        dist*(1-t)<tip+3*unit?'Move the anchor and label farther apart.':'';
    const ink=palette[m.color];
    if (t<1) {
        // A white outline keeps the leader legible on dark illustrations.
        const arrow=m.anchor==='arrow';
        const r=Math.min(tip,dist*(1-t));
        const stop=arrow?1-.65*r/dist:1;
        for (const halo of [true,false]) {
            ctx.save();
            ctx.strokeStyle=ctx.fillStyle=halo?'white':ink;
            ctx.lineWidth=unit*(m.size+1+(halo?3:0));
            ctx.beginPath();
            ctx.moveTo(x+t*dx,y+t*dy);
            ctx.lineTo(x+stop*dx,y+stop*dy);
            if (m.dashed) ctx.setLineDash([unit*8,unit*6]);
            ctx.stroke();
            ctx.setLineDash([]);
            ctx.beginPath();
            if (arrow) {
                const a=Math.atan2(dy,dx);
                ctx.moveTo(u,v);
                for (const side of [a-.46,a+.46]) ctx.lineTo(u-r*Math.cos(side),v-r*Math.sin(side));
                ctx.closePath();
                ctx.lineJoin='round';
                if (halo) {ctx.lineWidth=unit*3;ctx.stroke();}
            } else {
                ctx.arc(u,v,unit*(3+m.size+(halo?1.5:0)),0,2*Math.PI);
            }
            ctx.fill();
            ctx.restore();
        }
    }
    ctx.beginPath();
    ctx.roundRect(x-halfWidth,y-halfHeight,halfWidth*2,halfHeight*2,unit*4);
    ctx.fillStyle='white';
    ctx.fill();
    ctx.strokeStyle=ink;
    ctx.lineWidth=unit*1.8;
    ctx.stroke();
    ctx.fillStyle=ink;
    ctx.fillText(value,x,y,maxWidth);
    return {x:x/w,y:y/h,width:2*halfWidth/w,height:2*halfHeight/h,error};
}

function draw(ctx,m,inspect) {
    if (m.tool==='detail') return drawDetail(ctx,m,palette[m.color],inspect);
    const {width:w,height:h}=ctx.canvas;
    const [x,y,u,v]=[m.x*w,m.y*h,m.u*w,m.v*h];
    const unit=Math.max(0.45,Math.min(w,h)/500);
    ctx.save();
    ctx.strokeStyle=ctx.fillStyle=palette[m.color];
    ctx.lineWidth=unit*(m.size+1);
    ctx.lineCap='round';
    let box;
    if (m.tool==='callout') box=drawCallout(ctx,m,unit);
    else if (m.tool==='label') {
        const size=Math.max(8,(13+5*m.size)*unit);
        ctx.font='600 '+size+'px system-ui, sans-serif';
        ctx.textBaseline='middle';
        const width=Math.min(w*.95,ctx.measureText(m.text).width);
        const left=Math.max(0,Math.min(w-width,x-width/2));
        const top=Math.min(h-size*.65,Math.max(size*.65,y));
        ctx.strokeStyle='white';
        ctx.lineWidth=size*.22;
        ctx.lineJoin='round';
        ctx.strokeText(m.text,left,top,w*.95);
        ctx.fillText(m.text,left,top,w*.95);
    } else if (m.tool==='cover') {
        ctx.fillStyle='white';
        ctx.fillRect(x,y,u-x,v-y);
    } else {
        if (m.dashed) ctx.setLineDash([unit*8,unit*6]);
        ctx.beginPath();
        if (m.tool==='ellipse') ctx.ellipse((x+u)/2,(y+v)/2,Math.abs(x-u)/2,Math.abs(y-v)/2,0,0,Math.PI*2);
        else {ctx.moveTo(x,y);ctx.lineTo(u,v);}
        ctx.stroke();
        if (m.tool==='arrow') {
            const a=Math.atan2(v-y,u-x);
            const r=Math.min(Math.hypot(u-x,v-y)*0.6,unit*(10+m.size*3));
            ctx.beginPath();
            ctx.moveTo(u,v);
            for (const t of [a-.46,a+.46]) ctx.lineTo(u-r*Math.cos(t),v-r*Math.sin(t));
            ctx.fill();
        }
    }
    ctx.restore();
    return box;
}

export async function markImage({root,node,button,field,api,imageUrl,item,active,apply}) {
    const figure=item.diagram;
    const snapshot=JSON.stringify(figure);
    const current=()=>active() && item.diagram===figure && JSON.stringify(figure)===snapshot;
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-markup';
    dialog.setAttribute('aria-label','Edit worksheet image');
    const header=node('div',null,dialog);
    header.className='studio-section-heading';
    const heading=node('h2','Edit worksheet image',header);
    const cancel=button('Cancel',header,()=>dialog.close());
    const status=node('p','Loading the original image…',dialog);
    status.setAttribute('role','status');
    let busy=false;
    dialog.oncancel=e=>{if(busy)e.preventDefault();};
    dialog.onclose=()=>dialog.remove();
    dialog.showModal();
    const image=new Image();
    const original=figure.markup?.original ?? figure.id;
    let layers;
    try {
        layers=figure.markup ? readMarks(figure.markup) : [];
        if (!validId(original)) throw Error('Original image unavailable.');
        image.src=imageUrl(original);
        await image.decode();
        if (image.naturalWidth*image.naturalHeight>16000000) throw Error('The image exceeds 16 megapixels.');
        for (const m of layers) if (m.tool==='detail' &&
            (m.source[0]+m.source[2]>image.naturalWidth || m.source[1]+m.source[3]>image.naturalHeight))
            throw Error('A printed detail is outside this image. Reopen the original crop.');
    } catch (e) {
        status.textContent=e.name==='EncodingError'?'Could not open the original crop. The saved image is unchanged.':e.message;
        return;
    }
    if (!dialog.open) return;
    const panel=node('div',null,dialog);
    const toolsBar=node('div',null,panel);
    toolsBar.className='studio-actions';
    const grid=node('div',null,panel);
    grid.className='mark-grid';
    const stage=node('div',null,grid);
    const placement=node('div',null,stage);
    placement.className='studio-actions mark-callout-controls';
    placement.setAttribute('role','group');
    placement.setAttribute('aria-label','Position the callout');
    const ends=['Place label','Place anchor'].map((title,i)=>button(title,placement,()=>{
        choose(i);
        handles[i].focus();
    }));
    const viewport=node('div',null,stage);
    viewport.className='mark-viewport';
    const board=node('div',null,viewport);
    board.className='mark-board';
    const canvas=node('canvas',null,board);
    canvas.width=image.naturalWidth;
    canvas.height=image.naturalHeight;
    canvas.setAttribute('aria-label','Worksheet image');
    const ctx=canvas.getContext('2d');
    const options=node('div',null,grid);
    const warning=node('p',null,options);
    warning.className='studio-error';
    warning.setAttribute('role','status');
    let index=layers.length-1,chosen=0,drag=null,previousField=null;
    let box;
    let viewOnly=false,reviewing=false,changedPrint=-1;
    // A selection reads the visible result of earlier marks, which can
    // later be deleted or moved. Remember each input for this editing
    // session only. Source rectangles are immutable across Undo and Redo.
    const seen=new WeakMap();
    function checkPrint(source,pixels) {
        let signature=2166136261;
        const words=new Uint32Array(pixels.buffer,pixels.byteOffset,pixels.length/4);
        for (let i=0;i<words.length;i++) signature=Math.imul(signature^words[i],16777619);
        if (!seen.has(source)) seen.set(source,signature);
        return seen.get(source)===signature;
    }
    const history=[],future=[];
    function remember(field) {
        if (!field || previousField!==field) {
            history.push({layers:layers.map(m=>({...m})),index,chosen});
            if (history.length>60) history.shift();
        }
        previousField=field;
        future.length=0;
    }
    function restore(from,to) {
        if (!from.length) return;
        to.push({layers,index,chosen});
        ({layers,index,chosen}=from.pop());
        previousField=null;
        refresh(chosen);
    }
    for (const [tool,title] of Object.entries(tools)) {
        const b=button(title,toolsBar,()=>{
            if (layers.length>=40) return;
            remember();
            const y=0.35+0.08*(layers.length%4);
            const named=tool==='label' || tool==='callout';
            const m={tool,color:'blue',x:tool==='label' ? .5 : .3,y,u:.7,v:y+.18,text:named?'Label':'',size:2,dashed:false};
            if (tool==='callout') m.anchor='point';
            layers.push(m);
            index=layers.length-1;
            refresh(tool==='callout'?1:0);
            if (named) {text.focus();text.select();}
            else handles[1].focus();
        });
        b.dataset.add=tool;
    }
    const editPrint=button('Edit print',toolsBar,()=>choosePrint(false));
    const reviewPrint=button('Review changed print',options,()=>choosePrint(true));
    function choosePrint(review) {
        if (viewOnly || busy || drag || picker.active() ||
            (review?changedPrint<0:layers.length>=40)) return;
        reviewing=review;
        if (reviewing) {
            index=changedPrint;
            // Select from the same stage of the drawing that supplies
            // this edit. The current mark and later ones stay in history.
            ctx.clearRect(0,0,canvas.width,canvas.height);
            ctx.drawImage(image,0,0);
            for (let i=0;i<index;i++) draw(ctx,layers[i]);
        }
        for (const b of toolsBar.querySelectorAll('button')) b.disabled=b!==zoom;
        for (const h of handles) h.hidden=true;
        save.disabled=options.hidden=placement.hidden=true;
        picking(true);
        picker.open(zoom,reviewing?layers[index]:null);
    }
    editPrint.dataset.add='detail';
    const picker=detailPicker({node,button,board,stage,canvas,dialog,
        complete:m=>{
            const other=reviewing?layers.filter((_,i)=>i!==index):layers;
            if (selectionPixels([...other,m])>4000000)
                return 'Choose a smaller area or delete another print edit. Selections total up to 4 megapixels.';
            remember();
            if (reviewing) layers[index].source=m.source;
            else {
                layers.push(m);
                index=layers.length-1;
            }
        },
        leave:accepted=>{
            picking(false);
            toolsBar.insertBefore(zoom,preview);
            preview.disabled=false;
            refresh(chosen);
            const m=layers[index];
            if (!accepted) (reviewing?reviewPrint:editPrint).focus();
            else if (m.action==='replace') text.focus();
            else if (m.action==='hide') detailAction.focus();
            else handles[0].focus();
        }
    });
    const undo=button('Undo',toolsBar,()=>restore(history,future));
    const redo=button('Redo',toolsBar,()=>restore(future,history));
    const zoom=button('Zoom in',toolsBar,()=>{
        zoom.textContent=viewport.classList.toggle('mark-zoom')?'Fit image':'Zoom in';
        if (picker.active()) picker.zoomed();
    });
    const preview=button('Student preview',toolsBar,()=>{
        viewOnly=!viewOnly;
        preview.textContent=viewOnly?'Resume editing':'Student preview';
        preview.setAttribute('aria-pressed',String(viewOnly));
        options.inert=viewOnly;
        refresh(chosen);
    });
    function choose(i) {
        chosen=i;
        ends.forEach((b,n)=>b.setAttribute('aria-pressed',String(n===i)));
        handles.forEach((b,n)=>b.style.zIndex=box && n===i?'1':'');
    }
    function position(i) {
        const m=layers[index];
        return i?{x:m.u,y:m.v}:box || m;
    }
    const handles=[0,1].map(i=>{
        const b=button('',board,()=>{});
        b.className='mark-handle';
        b.onfocus=()=>choose(i);
        b.onclick=()=>choose(i);
        b.onkeydown=e=>{
            const delta={ArrowUp:[0,-1],ArrowDown:[0,1],ArrowLeft:[-1,0],ArrowRight:[1,0]}[e.key];
            if (!delta || !layers[index]) return;
            e.preventDefault();
            const {x,y}=position(i);
            const step=e.shiftKey?10:1;
            move(i,x+step*delta[0]/(box?canvas.width:200),y+step*delta[1]/(box?canvas.height:200));
        };
        b.onpointerdown=e=>{
            if (!e.isPrimary || e.button!==0 || viewOnly || !layers[index]) return;
            choose(i);
            const {x,y}=position(i);
            drag={id:e.pointerId,x:e.clientX,y:e.clientY,start:x,top:y,rect:canvas.getBoundingClientRect(),
                redo:future.slice(),oldest:history.length===60?history[0]:null};
            b.setPointerCapture(e.pointerId);
        };
        const track=e=>{
            if (drag?.id!==e.pointerId) return;
            if (e.clientX===drag.x && e.clientY===drag.y && previousField!==drag) return;
            const x=drag.start+(e.clientX-drag.x)/drag.rect.width;
            const y=drag.top+(e.clientY-drag.y)/drag.rect.height;
            move(i,x,y,drag);
        };
        b.onpointermove=track;
        b.onpointerup=e=>{
            if (drag?.id!==e.pointerId) return;
            track(e);
            previousField=drag=null;
        };
        b.onpointercancel=b.onlostpointercapture=e=>{
            if (drag?.id!==e.pointerId) return;
            if (previousField===drag) {
                // A cancelled touch must not appear in Redo or replace the
                // redo stack the teacher had before touching the handle.
                const {redo,oldest}=drag;
                ({layers,index,chosen}=history.pop());
                if (oldest) history.unshift(oldest);
                future.splice(0,future.length,...redo);
                previousField=null;
                refresh(chosen);
            }
            drag=null;
        };
        return b;
    });
    function move(i,x,y,group) {
        const m=layers[index];
        if (!m || viewOnly) return;
        const [left,top]=i?['u','v']:['x','y'];
        if (m.tool==='detail' && box) {
            x=Math.min(1-box.width/2,Math.max(box.width/2,x));
            y=Math.min(1-box.height/2,Math.max(box.height/2,y));
        }
        const place=box?value=>Math.round(clamp(value)*1e6)/1e6:value=>number(clamp(value));
        x=place(x);y=place(y);
        if (x===m[left] && y===m[top]) return;
        remember(group);
        m[left]=x;m[top]=y;
        paint();
    }
    canvas.onclick=e=>{
        if (viewOnly || picker.active() || !layers[index] || layers[index].action==='hide') return;
        const rect=canvas.getBoundingClientRect();
        move(chosen,(e.clientX-rect.left)/rect.width,(e.clientY-rect.top)/rect.height);
    };
    const select=field(options,'Edit mark','',v=>{index=Number(v);previousField=null;refresh();},{choices:{}});
    function change(key,value,group) {
        remember(group);
        layers[index][key]=value;
        if (key==='text') select.options[index].textContent=name(layers[index],index);
        paint();
    }
    const detailAction=field(options,'Printed detail','move',value=>{
        const m=layers[index];
        if (m?.tool!=='detail' || m.action===value) return;
        remember();
        m.action=value;
        if (value!=='replace') m.text='';
        refresh();
        if (value==='replace') text.focus();
        else if (value!=='hide') handles[0].focus();
    },{choices:{move:'Move',copy:'Copy',replace:'Replace text',hide:'Hide print'}});
    const text=field(options,'Label text','',v=>change('text',v,text));
    text.maxLength=80;
    text.onblur=()=>{previousField=null;};
    const anchor=field(options,'Callout anchor','point',v=>change('anchor',v),{choices:{point:'Point',arrow:'Arrow'}});
    const color=field(options,'Ink','',v=>change('color',v),{choices:{blue:'Blue',magenta:'Berry',green:'Green',black:'Black'}});
    const size=field(options,'Size','',v=>change('size',Number(v)),{choices:{1:'Small',2:'Medium',3:'Large'}});
    const dashed=field(options,'Dashed',false,v=>change('dashed',v),{type:'checkbox'});
    const remove=button('Delete mark',options,()=>{
        remember(); layers.splice(index,1); index=Math.min(index,layers.length-1);refresh();
        (layers.length?select:undo).focus();
    });
    const reset=button('Restore original',options,()=>{remember();layers=[];index=-1;refresh();});
    const note=node('p','The original stays in the teacher draft. A white cover is a visual edit only. Never use it to hide personal information.',panel);
    const alt=field(panel,'Image description for students',figure.alt,()=>paint(),{rows:2});
    alt.maxLength=500;
    const save=button('Apply image changes',dialog,submit);
    save.className='studio-primary';
    function picking(on) {
        heading.textContent=on?(reviewing?'Review print':'Select print'):'Edit worksheet image';
        dialog.classList.toggle('select-print',on);
        toolsBar.hidden=status.hidden=cancel.hidden=save.hidden=note.hidden=alt.parentElement.hidden=on;
    }
    const initial=JSON.stringify(layers);
    const initialAlt=alt.value;
    protectDialogChanges(dialog,()=>busy || JSON.stringify(layers)!==initial || alt.value!==initialAlt,status);
    function name(m,i) {
        const title=m.tool==='detail'?({move:'Move print',copy:'Copy print',replace:'Replace text',hide:'Hide print'})[m.action]:tools[m.tool];
        return (i+1)+' · '+title+(m.text?' · '+m.text:'');
    }
    function paint() {
        ctx.clearRect(0,0,canvas.width,canvas.height);
        ctx.drawImage(image,0,0);
        let error='';
        box=undefined;
        changedPrint=-1;
        layers.forEach((layer,i)=>{
            const result=draw(ctx,layer,(source,pixels)=>{
                if (changedPrint<0 && !checkPrint(source,pixels)) changedPrint=i;
            });
            if (result?.emptySource && changedPrint<0) changedPrint=i;
            if (i===index) box=result;
            if (!error && result?.error) error=(layer.tool==='detail'?'Print edit ':'Callout ')+(i+1)+' · '+result.error;
        });
        reviewPrint.hidden=changedPrint<0;
        if (changedPrint>=0) {
            error='An earlier change affects print edit '+(changedPrint+1)+'. Review its selection or undo the change.';
        }
        warning.hidden=!error;
        if (warning.textContent!==error) warning.textContent=error;
        const m=layers[index];
        const detail=m?.tool==='detail';
        handles.forEach((b,i)=>{
            b.hidden=!m || viewOnly || picker.active() || (detail && (i===1 || m.action==='hide')) ||
                (i===1 && m.tool==='label');
            if (b.hidden) return;
            const {x,y}=position(i);
            b.classList.toggle('mark-print',detail);
            b.classList.toggle('mark-callout-label',!!box && !detail && i===0);
            b.classList.toggle('mark-callout-anchor',!!box && i===1);
            b.style.width=box && !i?'max(44px,'+box.width*100+'%)':'';
            b.style.height=box && !i?'max(44px,'+box.height*100+'%)':'';
            b.style.left=x*100+'%';
            b.style.top=y*100+'%';
            b.setAttribute('aria-label',detail?'Move printed detail':box?(i?'Move callout anchor':'Move callout label'):
                m.tool==='label'?'Move label':i?'Move end':'Move start');
            b.setAttribute('aria-description',box?
                Math.round(x*canvas.width)+' pixels across, '+Math.round(y*canvas.height)+' pixels down. Arrow keys move one pixel. Shift moves ten.':
                Math.round(x*100)+'% across, '+Math.round(y*100)+'% down');
        });
        editPrint.disabled=busy || picker.active() || layers.length>=40 || viewOnly || !!error;
        save.disabled=busy || picker.active() || !!error || !alt.value.trim() || layers.some(m=>m.tool==='detail'?
            !validDetail(m):m.tool==='label'?!m.text.trim():
            (m.tool==='cover'||m.tool==='ellipse')?(m.x===m.u||m.y===m.v):(m.x===m.u&&m.y===m.v)) ||
            (JSON.stringify(layers)===initial && alt.value.trim()===figure.alt);
        undo.disabled=viewOnly || picker.active() || !history.length;
        redo.disabled=viewOnly || picker.active() || !future.length;
    }
    function refresh(end=0) {
        const m=layers[index];
        const callout=m?.tool==='callout';
        options.hidden=!layers.length;
        placement.hidden=!callout || viewOnly;
        select.replaceChildren(...layers.map((layer,i)=>new Option(name(layer,i),i)));
        select.value=String(index);
        for (const b of toolsBar.querySelectorAll('[data-add]')) b.disabled=layers.length>=40 || viewOnly;
        const detail=m?.tool==='detail',replace=detail && m.action==='replace';
        detailAction.parentElement.hidden=!detail;
        if (detail) detailAction.value=m.action;
        text.parentElement.hidden=m?.tool!=='label' && !callout && !replace;
        anchor.parentElement.hidden=!callout;
        color.parentElement.hidden=size.parentElement.hidden=m?.tool==='cover' || (detail && !replace);
        dashed.parentElement.hidden=detail || ['label','cover'].includes(m?.tool);
        if (m) {text.value=m.text;color.value=m.color;size.value=m.size;dashed.checked=m.dashed;anchor.value=m.anchor??'point';}
        status.textContent=viewOnly?'Student view · Only the final drawing and its description are shared.':
            detail?(m.action==='hide'?'Print hidden with white paper. Delete this edit to restore it.':
                (replace?'Type the new label. ':'')+'Drag the selection or tap its new position. Arrows move one pixel. Shift moves ten. Check the student preview for any covered work.'):
            callout?'Choose the label or anchor, then tap the image. Drag or move with arrow keys. Shift moves ten pixels.':
            m?'Drag a handle or move it with arrow keys. Shift takes a larger step. Tap the image to reposition the selected handle.':
            'Choose Edit print to change an existing word or symbol. Or add a new mark below.';
        paint();
        choose(detail?0:end);
    }
    async function submit() {
        if (save.disabled || busy) return;
        busy=save.disabled=cancel.disabled=panel.inert=true;
        status.textContent='Saving the drawing…';
        try {
            if (!current()) throw Error('The draft changed. Reopen this image.');
            let id=original;
            if (initial===JSON.stringify(layers)) id=figure.id;
            else if (layers.length) {
                const blob=await new Promise(resolve=>canvas.toBlob(resolve));
                if (!blob || blob.size>4000000) throw Error('The edited PNG exceeds 4 MB. Try a smaller crop.');
                const form=new FormData();
                form.set('file',blob,'drawing.png');
                ({id}=await api('saveIllustration',form));
                if (!validId(id)) throw Error('Image save failed. Try again.');
            }
            if (!current() || !dialog.open) throw Error('The question changed. Reopen this image.');
            const next={...figure,id,alt:alt.value.trim()};
            if (layers.length || id!==figure.id) delete next.pdfObjects;
            if (layers.length) next.markup={original,layers};
            else delete next.markup;
            dialog.close();
            apply(next);
        } catch (err) {
            status.textContent=err.message;
            busy=save.disabled=cancel.disabled=panel.inert=false;
        }
    }
    refresh();
}
