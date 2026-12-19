// Keep the original crop and editable marks in the teacher draft. Only the
// flattened PNG and the teacher's description belong in the student question.
const palette = {blue:'#13469d',magenta:'#9f1c4b',green:'#00634e',black:'#181919'};
const tools = {label:'Label',arrow:'Arrow',line:'Line',ellipse:'Oval',cover:'White cover'};
const validId = id => /^studio-[a-f0-9]{64}$/.test(id);
const clamp = x => Math.min(1,Math.max(0,x));
const number = n => Math.round(n*1000)/1000;

function readMarks(marks) {
    if (!marks || !validId(marks.original) || !Array.isArray(marks.layers) || marks.layers.length>40 ||
        marks.layers.some(m=> !m || !Object.hasOwn(tools,m.tool) || !Object.hasOwn(palette,m.color) ||
            ![m.x,m.y,m.u,m.v].every(x=>Number.isFinite(x) && x>=0 && x<=1) ||
            ![1,2,3].includes(m.size) || typeof m.text!=='string' || m.text.length>80 ||
            typeof m.dashed!=='boolean')) throw Error('These marks could not be opened. The saved image is unchanged.');
    return structuredClone(marks.layers);
}

function draw(ctx,m) {
    const {width:w,height:h}=ctx.canvas;
    const [x,y,u,v]=[m.x*w,m.y*h,m.u*w,m.v*h];
    const unit=Math.max(0.45,Math.min(w,h)/500);
    ctx.save();
    ctx.strokeStyle=ctx.fillStyle=palette[m.color];
    ctx.lineWidth=unit*(m.size+1);
    ctx.lineCap='round';
    if (m.tool==='label') {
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
}

export async function markImage({root,node,button,field,api,imageUrl,item,active,apply}) {
    const figure=item.diagram;
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-markup';
    dialog.setAttribute('aria-label','Edit worksheet image');
    const header=node('div',null,dialog);
    header.className='studio-section-heading';
    node('h2','Edit worksheet image',header);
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
    let index=layers.length-1,chosen=0,drag=null,previousField=null;
    let viewOnly=false;
    const history=[],future=[];
    function remember(field) {
        if (!field || previousField!==field) {
            history.push({layers:structuredClone(layers),index});
            if (history.length>60) history.shift();
        }
        previousField=field;
        future.length=0;
    }
    function restore(from,to) {
        if (!from.length) return;
        to.push({layers,index});
        ({layers,index}=from.pop());
        previousField=null;
        refresh();
    }
    for (const [tool,title] of Object.entries(tools)) {
        const b=button(title,toolsBar,()=>{
            if (layers.length>=40) return;
            remember();
            const y=0.35+0.08*(layers.length%4);
            layers.push({tool,color:'blue',x:tool==='label' ? .5 : .3,y,u:.7,v:y+.18,text:tool==='label'?'Label':'',size:2,dashed:false});
            index=layers.length-1;
            refresh();
            if (tool==='label') {text.focus();text.select();}
            else handles[1].focus();
        });
        b.dataset.add=tool;
    }
    const undo=button('Undo',toolsBar,()=>restore(history,future));
    const redo=button('Redo',toolsBar,()=>restore(future,history));
    const zoom=button('Zoom in',toolsBar,()=>{
        zoom.textContent=viewport.classList.toggle('mark-zoom')?'Fit image':'Zoom in';
    });
    const preview=button('Student preview',toolsBar,()=>{
        viewOnly=!viewOnly;
        preview.textContent=viewOnly?'Resume editing':'Student preview';
        preview.setAttribute('aria-pressed',String(viewOnly));
        options.inert=viewOnly;
        refresh();
    });
    const handles=[0,1].map(i=>{
        const b=button('',board,()=>{});
        b.className='mark-handle';
        b.onfocus=()=>{chosen=i;};
        b.onkeydown=e=>{
            const delta={ArrowUp:[0,-1],ArrowDown:[0,1],ArrowLeft:[-1,0],ArrowRight:[1,0]}[e.key];
            if (!delta || !layers[index]) return;
            e.preventDefault();
            const m=layers[index],step=e.shiftKey ? .05 : .005;
            const [x,y]=i?['u','v']:['x','y'];
            move(i,m[x]+step*delta[0],m[y]+step*delta[1]);
        };
        b.onpointerdown=e=>{
            if (!e.isPrimary || e.button!==0) return;
            const m=layers[index];
            chosen=i;
            drag={id:e.pointerId,x:e.clientX,y:e.clientY,start:i?m.u:m.x,top:i?m.v:m.y,rect:canvas.getBoundingClientRect()};
            b.setPointerCapture(e.pointerId);
        };
        const track=e=>{
            if (drag?.id!==e.pointerId) return;
            const x=drag.start+(e.clientX-drag.x)/drag.rect.width;
            const y=drag.top+(e.clientY-drag.y)/drag.rect.height;
            move(i,x,y,drag);
        };
        b.onpointermove=track;
        b.onpointerup=e=>{track(e);drag=null;};
        b.onpointercancel=b.onlostpointercapture=e=>{
            if (drag?.id!==e.pointerId) return;
            if (previousField===drag) restore(history,future);
            drag=null;
        };
        return b;
    });
    function move(i,x,y,group) {
        const m=layers[index];
        if (!m || viewOnly) return;
        const [left,top]=i?['u','v']:['x','y'];
        x=number(clamp(x));y=number(clamp(y));
        if (x===m[left] && y===m[top]) return;
        remember(group);
        m[left]=x;m[top]=y;
        paint();
    }
    canvas.onclick=e=>{
        if (viewOnly || !layers[index]) return;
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
    const text=field(options,'Label text','',v=>change('text',v,text));
    text.maxLength=80;
    text.onblur=()=>{previousField=null;};
    const color=field(options,'Ink','',v=>change('color',v),{choices:{blue:'Blue',magenta:'Berry',green:'Green',black:'Black'}});
    const size=field(options,'Size','',v=>change('size',Number(v)),{choices:{1:'Small',2:'Medium',3:'Large'}});
    const dashed=field(options,'Dashed',false,v=>change('dashed',v),{type:'checkbox'});
    const remove=button('Delete mark',options,()=>{
        remember(); layers.splice(index,1); index=Math.min(index,layers.length-1);refresh();
        (layers.length?select:undo).focus();
    });
    const reset=button('Restore original',options,()=>{remember();layers=[];index=-1;refresh();});
    node('p','The original stays in the teacher draft. A white cover is a visual edit only. Never use it to hide personal information.',panel);
    const alt=field(panel,'Image description for students',figure.alt,()=>paint(),{rows:2});
    alt.maxLength=500;
    const save=button('Apply image changes',dialog,submit);
    save.className='studio-primary';
    const initial=JSON.stringify(layers);
    function name(m,i) {return (i+1)+' · '+tools[m.tool]+(m.text?' · '+m.text:'');}
    function paint() {
        ctx.clearRect(0,0,canvas.width,canvas.height);
        ctx.drawImage(image,0,0);
        for (const m of layers) draw(ctx,m);
        const m=layers[index];
        handles.forEach((b,i)=>{
            b.hidden=!m || viewOnly || (i===1 && m.tool==='label');
            if (b.hidden) return;
            const x=i?m.u:m.x,y=i?m.v:m.y;
            b.style.left=x*100+'%';
            b.style.top=y*100+'%';
            b.setAttribute('aria-label',m.tool==='label'?'Move label':i?'Move end':'Move start');
            b.setAttribute('aria-description',Math.round(x*100)+'% across, '+Math.round(y*100)+'% down');
        });
        save.disabled=busy || !alt.value.trim() || layers.some(m=>m.tool==='label'?!m.text.trim():
            (m.tool==='cover'||m.tool==='ellipse')?(m.x===m.u||m.y===m.v):(m.x===m.u&&m.y===m.v)) ||
            (JSON.stringify(layers)===initial && alt.value.trim()===figure.alt);
        undo.disabled=viewOnly || !history.length;
        redo.disabled=viewOnly || !future.length;
    }
    function refresh() {
        const m=layers[index];
        chosen=0;
        options.hidden=!layers.length;
        select.replaceChildren(...layers.map((layer,i)=>new Option(name(layer,i),i)));
        select.value=String(index);
        for (const b of toolsBar.querySelectorAll('[data-add]')) b.disabled=layers.length>=40 || viewOnly;
        text.parentElement.hidden=m?.tool!=='label';
        color.parentElement.hidden=size.parentElement.hidden=m?.tool==='cover';
        dashed.parentElement.hidden=['label','cover'].includes(m?.tool);
        if (m) {text.value=m.text;color.value=m.color;size.value=m.size;dashed.checked=m.dashed;}
        status.textContent=viewOnly?'Student view · Only the final drawing and its description are shared.':
            m?'Drag a handle or move it with arrow keys. Shift takes a larger step. Tap the image to reposition the selected handle.':
            'Add a label, arrow, line, oval or cover. The original image stays available.';
        paint();
    }
    async function submit() {
        if (save.disabled || busy) return;
        busy=save.disabled=cancel.disabled=panel.inert=true;
        status.textContent='Saving the drawing…';
        try {
            if (!active()) throw Error('The draft changed. Reopen this image.');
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
            if (!active() || !dialog.open) throw Error('The question changed. Reopen this image.');
            const next={...figure,id,alt:alt.value.trim()};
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
