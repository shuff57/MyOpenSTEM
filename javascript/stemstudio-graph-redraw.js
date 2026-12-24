import {previewQueue,zoomControl} from './stemstudio-figure-preview.js?v=6';
import {traceControls} from './stemstudio-graph-redraw-trace.js?v=9';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';
import {frame,graphDraft,graphDrawing,graphPixel,graphSnap,graphSpec,graphTickPlan,graphTime,pointLimit} from './stemstudio-graph-redraw-model.js?v=4';
import {graphPlotLimit} from './stemstudio-graph-activity.js?v=6';
export {graphDrawing,graphSpec};

// The canvas is a scratchpad for immediate feedback, including the very
// first point. Only a decoded native render can enable Apply.
function draw(canvas,{nodes,segments,labels,points}) {
    const ctx=canvas.getContext('2d');
    ctx.fillStyle='white';
    ctx.fillRect(0,0,canvas.width,canvas.height);
    for (const {from,to,width,color,style} of segments) {
        ctx.beginPath();
        ctx.setLineDash(style==='dashed'?[7,5]:[]);
        ctx.moveTo(...nodes[from]);
        // Dense grids use native scale ports for the far endpoints.
        const end=nodes[to] ?? (to.startsWith('xs:')?[nodes[from][0],frame.top]:[frame.right,nodes[from][1]]);
        ctx.lineTo(...end);
        ctx.lineWidth=width;
        ctx.strokeStyle=color;
        ctx.stroke();
    }
    ctx.setLineDash([]);
    for (const {node,radius,color} of points) {
        ctx.beginPath();
        ctx.arc(...nodes[node],radius,0,Math.PI*2);
        ctx.fillStyle=color;
        ctx.fill();
    }
    for (const {node,at=nodes[node],offset=[0,0],text,color,size,rotate=0,weight='normal',halo} of labels) {
        ctx.save();
        ctx.translate(at[0]+offset[0],at[1]+offset[1]);
        ctx.rotate(rotate*Math.PI/180);
        ctx.textAlign='center';
        ctx.font=weight+' '+size+'px Arial, sans-serif';
        if (halo) {
            ctx.strokeStyle='white';
            ctx.lineWidth=5;
            ctx.strokeText(text,0,0);
        }
        ctx.fillStyle=color;
        ctx.fillText(text,0,0);
        ctx.restore();
    }
}

export function graphRedrawControls(options) {
    const {item,actions,button,active,card,manual=false}=options;
    const current=graphDrawing(item,manual);
    if (!current) return;
    const launch=button(current.model?'Edit line graph':'Build editable line graph',actions,()=>{
        if (!active()) return;
        const latest=graphDrawing(item,true);
        if (latest) compare(options,latest);
    });
    card?.addEventListener('studio-edit',()=>{ launch.hidden=!graphDrawing(item,true); });
    return launch;
}

let tickId=0;

function compare({root,node,field,button,api,imageUrl,item,active,apply},{crop,model}) {
    const original=JSON.stringify(item);
    const valid=()=>active() && JSON.stringify(item)===original;
    const initial=model || {x:{label:'',min:0,max:10,step:1,divisions:1},
        y:{label:'',min:0,max:10,step:1,divisions:1},title:'',grid:true,markers:true,points:[]};
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-redraw';
    dialog.setAttribute('aria-label','Match a line graph');
    dialog.style.scrollPaddingBottom='5rem';
    dialog.style.paddingBottom='0';
    dialog.addEventListener('input',event=>event.stopPropagation());
    dialog.addEventListener('change',event=>event.stopPropagation());
    const heading=node('h2','Match a line graph',dialog);
    heading.tabIndex=-1;
    heading.autofocus=true;
    node('p',model?'Check the scales and each bend against the worksheet. Answers stay unchanged.':
        'Use this for one line of straight segments. Set the scales to match the worksheet, then add each bend. Answers stay unchanged.',dialog);
    const editor=node('div',null,dialog);
    const grid=node('div',null,editor);
    grid.className='studio-redraw-grid';
    const source=node('div',null,grid);
    source.className='studio-edit-preview';
    node('h3','Worksheet image',source);
    const image=node('img');
    image.alt=crop.alt || 'Original worksheet graph';
    image.src=imageUrl(crop.id);
    zoomControl(source,image,node,button);
    image.style.height='auto';
    image.style.aspectRatio=frame.width+' / '+frame.height;
    image.style.maxHeight='none';
    source.querySelector('.studio-zoom').addEventListener('click',()=>{
        image.style.aspectRatio=image.parentElement.classList.contains('studio-enlarged')?'':frame.width+' / '+frame.height;
    });
    const preview=node('div',null,grid);
    preview.style.minWidth='0';
    const mode=node('h3','Sketch',preview);
    const viewport=node('div',null,preview);
    viewport.className='studio-figure-window';
    viewport.setAttribute('role','region');
    viewport.setAttribute('aria-label','Editable line graph');
    const board=node('div',null,viewport);
    board.style.cssText='position:relative;background:white;cursor:crosshair;user-select:none';
    const canvas=node('canvas',null,board);
    canvas.width=frame.width;
    canvas.height=frame.height;
    canvas.setAttribute('aria-hidden','true');
    canvas.style.cssText='display:block;width:100%;height:auto';
    const rendered=node('img',null,board);
    rendered.style.cssText='display:none;width:100%;height:auto;pointer-events:none';
    const handles=node('div',null,board);
    const tools=node('div',null,preview);
    tools.className='studio-actions';
    const zoom=button('Zoom graph',tools,()=>{
        const large=viewport.classList.toggle('studio-enlarged');
        board.style.width=large?'max(180%, 780px)':'';
        zoom.textContent=large?'Fit graph':'Zoom graph';
        viewport.tabIndex=large?0:-1;
        if (large) {
            viewport.scrollLeft=(viewport.scrollWidth-viewport.clientWidth)/2;
            viewport.scrollTop=(viewport.scrollHeight-viewport.clientHeight)/2;
            viewport.focus({preventScroll:true});
        }
    });
    button('Point table',tools,()=>tableTitle.focus());
    node('small','Tap to add. Drag a point or use its arrow keys to move by grid spaces. For values between ticks, use the table.',preview);

    const axes=node('details',null,editor);
    axes.open=!model;
    node('summary','Scales and labels',axes);
    const scales=node('div',null,axes);
    scales.className='studio-redraw-grid';
    function numberInput(parent,label,value,name,change=update) {
        const input=field(parent,label,value,change);
        input.setAttribute('aria-label',name);
        input.inputMode='decimal';
        input.required=true;
        input.autocomplete='off';
        input.parentElement.style.minWidth='0';
        return input;
    }
    function scale(key,value,example) {
        const group=node('div',null,scales);
        const label=field(group,key+' axis and units',value.label,update);
        label.placeholder=example;
        label.required=true;
        const fields=node('div',null,group);
        fields.style.cssText='display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,5.2rem),1fr));gap:.5rem';
        return {label,min:numberInput(fields,'From',value.min,key+' minimum'),
            max:numberInput(fields,'To',value.max,key+' maximum'),
            step:numberInput(fields,'Count by',value.step,key+' interval'),
            divisions:numberInput(fields,'Spaces',value.divisions,key+' spaces per interval')};
    }
    const x=scale('X',initial.x,'Time (s)'), y=scale('Y',initial.y,'Distance (m)');
    const clock=field(x.label.parentElement.parentElement,'Use clock times on X',!!initial.x.clockLabels,()=>{
        showClock();
        update();
    },{type:'checkbox'});
    clock.parentElement.prepend(clock);
    const clockFields=node('div',null,x.label.parentElement.parentElement);
    const times=field(clockFields,'Printed times, separated by commas',initial.x.clockLabels?.join(', ')??'',update);
    times.placeholder='09:00, 09:30, 10:00';
    const tail=numberInput(clockFields,'Extra spaces after the last time',initial.x.tail??0,'Extra spaces after the last time');
    node('small','Copy all printed times in order. Count the small spaces between two times in “Spaces”. Use the same clock format for point X values, such as 09:15 or 7:15am.',clockFields);
    function showClock() {
        clockFields.hidden=!clock.checked;
        for (const input of [x.min,x.max,x.step]) input.parentElement.hidden=clock.checked;
        for (const row of inputs) row.x.inputMode=clock.checked?'text':'decimal';
    }
    node('small','“Count by” is the difference between numbered ticks. “Spaces” is how many small spaces fit between them. Use 1 for no minor ticks.',axes);
    const options=node('div',null,axes);
    options.className='studio-fields';
    const title=field(options,'Graph title (optional)',initial.title,update);
    const showGrid=field(options,'Show grid',initial.grid,update,{type:'checkbox'});
    const markers=field(options,'Mark points',initial.markers,update,{type:'checkbox'});

    const trace=node('div',null,editor);
    trace.className='studio-review';
    trace.hidden=true;
    const tableTitle=node('h3','Points from left to right',editor);
    tableTitle.tabIndex=-1;
    node('small','Labels are optional. Enter values between ticks here. Press Enter to start the next row.',editor);
    const rows=node('div',null,editor);
    const controls=node('div',null,editor);
    controls.className='studio-actions';
    const add=button('Add point',controls,()=>{
        if (inputs.length>=pointLimit) return;
        remember();
        build([...values(),{x:'',y:'',label:''}]);
        inputs.at(-1).x.focus();
    });
    const history=[];
    const undo=button('Undo point change',controls,()=>{
        if (!history.length) return;
        build(history.pop());
        undo.disabled=!history.length;
    });
    undo.disabled=true;
    button('Compare images',controls,()=>{
        mode.tabIndex=-1;
        mode.focus({preventScroll:true});
        grid.scrollIntoView({block:'start'});
    });
    const lettering=node('details',null,editor);
    lettering.open=initial.points.some(p=>p.segmentLabel);
    node('summary','Segment labels',lettering);
    node('small','Enter one capital letter beside each labelled segment. Leave unlabelled segments blank. Use the point table for vertex names.',lettering);
    const segmentSettings=node('div',null,lettering);
    segmentSettings.className='studio-fields';
    const guides=node('details',null,editor);
    guides.open=initial.points.some(p=>p.guide);
    node('summary','Dashed guides to axes',guides);
    node('small','Add a dashed line only where it appears on the worksheet. Each line follows its point.',guides);
    const guideSettings=node('div',null,guides);
    guideSettings.className='studio-fields';
    const paste=node('details',null,editor);
    node('summary','Paste points from a spreadsheet',paste);
    const text=field(paste,'One row per point, with X, Y and an optional label',null,null,{rows:3});
    text.placeholder='0, 0, A\n4, 10, B';
    text.oninput=()=>{ pasteError.textContent=''; update(); };
    const pasteError=node('small',null,paste);
    pasteError.setAttribute('role','alert');
    button('Append rows',paste,()=>{
        try {
            const lines=text.value.trim().split(/\r?\n/);
            if (!text.value.trim() || lines.length+inputs.length>pointLimit)
                throw Error('Enter rows for up to '+pointLimit+' points in total.');
            const list=lines.map(line=>{
                const parts=line.split(line.includes('\t')?'\t':',').map(v=>v.trim());
                if (parts.length<2 || parts.length>3) throw Error('Separate each X, Y and optional label with commas or tabs.');
                const [x,y,label='']=parts;
                return {x,y,label};
            });
            const points=[...values(),...list];
            graphDraft({...read(),points});
            remember();
            pasteError.textContent=text.value='';
            build(points);
            paste.open=false;
            tableTitle.focus();
        } catch (error) { pasteError.textContent=error.message; }
    });
    button('Discard pasted rows',paste,()=>{
        pasteError.textContent=text.value='';
        paste.open=false;
        update();
        tableTitle.focus();
    });
    const oldAlt=model && graphSpec(model).alt!==item.diagram.alt?item.diagram.alt:'';
    const description=field(editor,'Student image description (optional)',oldAlt,update,{rows:2});
    description.maxLength=500;
    node('small','Describe the student image without revealing the answer. Leave blank to use the axis names.',editor);
    if (item.pin || item.parts?.some(p=>p.pin)) node('p','Changing the graph clears answer positions. You can place them again after applying.',editor);
    const status=node('p',null,dialog);
    status.setAttribute('role','status');
    const footer=node('div',null,dialog);
    footer.className='studio-actions';
    footer.style.cssText='position:sticky;bottom:0;z-index:1;justify-content:flex-end;margin:0;padding-block:.5rem;background:var(--stem-paper,#fff);border-top:1px solid var(--stem-border,#d6cbbb)';
    button('Cancel',footer,()=>dialog.close());
    const retry=button('Retry preview',footer,()=>update());
    const use=button('Apply line graph',footer,save);
    use.className='studio-primary';

    // Keep exact typed coordinates available for display-only drawings.
    // This is an optional change to the grid, separate from point Undo.
    const tickHelp=node('div');
    rows.after(tickHelp);
    tickHelp.setAttribute('role','group');
    tickHelp.setAttribute('aria-label','Plotting exercise ticks');
    tickHelp.style.cssText='border-inline-start:3px solid currentColor;padding-inline-start:.75rem';
    const tickNote=node('p',null,tickHelp);
    tickNote.id='studio-graph-ticks-'+(++tickId);
    tickNote.setAttribute('aria-live','polite');
    const tickTools=node('div',null,tickHelp);
    tickTools.className='studio-actions';
    const fields={x,y};
    let tickPlan,priorTicks;
    const addTicks=button('Add missing ticks',tickTools,()=>{
        if (!tickPlan || !valid() || tickPlan.snapshot!==JSON.stringify(read())) return update();
        priorTicks=tickPlan.changes.map(({key,spaces})=>{
            const input=fields[key].divisions;
            const before=input.value;
            input.value=spaces;
            return {input,before};
        });
        update();
        undoTicks.focus();
    });
    const editTicks=button('Edit scale',tickTools,()=>{
        if (editTicks.hidden) return;
        axes.open=true;
        fields[editTicks.dataset.axis].step.focus();
    });
    const undoTicks=button('Undo added ticks',tickTools,()=>{
        if (!priorTicks) return;
        for (const {input,before} of priorTicks) input.value=before;
        priorTicks=null;
        update();
        (addTicks.hidden?tableTitle:addTicks).focus();
    });
    // Never undo a teacher's later scale edits.
    scales.addEventListener('input',e=>{
        if (e.target!==x.label && e.target!==y.label) priorTicks=null;
    },true);
    function showTicks(chart) {
        const candidate=chart && chart.points.length<=12;
        const limit=candidate && graphPlotLimit(chart);
        const changes=candidate && !limit?graphTickPlan(chart):[];
        tickHelp.hidden=!limit && !changes.length && !priorTicks;
        tickPlan=null;
        addTicks.hidden=editTicks.hidden=true;
        undoTicks.hidden=!priorTicks;
        use.removeAttribute('aria-describedby');
        if (limit) {
            use.setAttribute('aria-describedby',tickNote.id);
            tickNote.textContent=limit.message;
            editTicks.dataset.axis=limit.key;
            editTicks.hidden=!!chart.x.clockLabels;
            return;
        }
        if (!changes.length) {
            tickNote.textContent=priorTicks?'Added minor ticks. Point values and labels are unchanged.':'';
            return;
        }
        use.setAttribute('aria-describedby',tickNote.id);
        const first=changes.map(c=>'Point '+(c.index+1)+' '+c.key.toUpperCase()+' ('+c.value+')');
        const problem=first.join(' and ')+(first.length===1?' is':' are')+' between ticks. ';
        const blocked=changes.find(c=>c.spaces===null);
        if (blocked) {
            tickNote.textContent=problem+'You can apply this image. For a plotting exercise, review the '+
                blocked.key.toUpperCase()+' interval or point values. Adding ticks alone would exceed the grid limits.';
            editTicks.dataset.axis=blocked.key;
            editTicks.hidden=false;
        } else {
            const plan=changes.map(c=>c.key.toUpperCase()+' to '+c.spaces).join(' and ');
            tickNote.textContent=problem+'You can apply this image. For a plotting exercise, set '+plan+
                ' spaces per interval. All current ticks and point values stay in place.';
            tickPlan={changes,snapshot:JSON.stringify(read())};
            addTicks.hidden=false;
        }
    }

    let inputs=[], draft, ready, drag, moving=false, blankRow=false;
    showClock();
    const traceState=model?null:traceControls({node,button,field,source,slot:trace,image,
        active:()=>dialog.open && valid(),blank:()=>!clock.checked && inputs.length===0 && !text.value.trim(),read,
        editScales:()=>{
            axes.open=true;
            x.label.focus();
        },
        accept:points=>{
            remember();
            build(points);
            mode.tabIndex=-1;
            mode.focus({preventScroll:true});
            grid.scrollIntoView({block:'start'});
        }
    });
    const queue=previewQueue(async spec=>{
        const {png}=await api('renderFigure',{id:spec.source,params:spec.params,preview:true});
        const check=new Image();
        check.src='data:image/png;base64,'+png;
        await Promise.all([image.decode(),check.decode()]);
        if (Math.abs(check.naturalWidth/check.naturalHeight-frame.width/frame.height)>0.005)
            throw Error('Unexpected graph dimensions.');
        return {spec,url:check.src};
    },({spec,url})=>{
        if (!dialog.open) return;
        rendered.alt=spec.alt;
        rendered.src=url;
        rendered.style.display='block';
        canvas.style.display='none';
        mode.textContent='Student graph';
        ready=spec;
        const same=model && spec.params.diagram===item.diagram.params.diagram && spec.alt===item.diagram.alt;
        use.disabled=!!same;
        status.textContent=same?'Current graph. Edit the scale or move a point to make a change.':
            'Compare both images before applying. Review the answers afterwards. You can restore the worksheet image later.';
    },()=>{
        if (!dialog.open) return;
        status.textContent='Could not display both images. Retry the preview or keep the current figure.';
        retry.hidden=false;
    },280);

    function values() {
        return inputs.map(({x,y,label,guide,letter})=>({x:x.value,y:y.value,label:label.value,guide:guide.value,
            ...(letter?.value?{segmentLabel:letter.value}:{})}));
    }
    function read() {
        const axis=fields=>Object.fromEntries(Object.entries(fields).map(([k,v])=>[k,v.value]));
        const integer=input=>/^[0-9]+$/.test(input.value.trim())?Number(input.value):NaN;
        const horizontal=clock.checked?{label:x.label.value,divisions:integer(x.divisions),
            clockLabels:times.value.split(',').map(t=>t.trim()),tail:integer(tail)}:axis(x);
        return {x:horizontal,y:axis(y),title:title.value,grid:showGrid.checked,markers:markers.checked,points:values()};
    }
    function remember(snapshot=values()) {
        history.push(snapshot);
        if (history.length>25) history.shift();
        undo.disabled=false;
    }
    function build(points) {
        rows.replaceChildren();
        guideSettings.replaceChildren();
        guides.hidden=!points.length;
        segmentSettings.replaceChildren();
        lettering.hidden=points.length<2;
        inputs=points.map(({x,y,label,guide,segmentLabel},i)=>{
            const row=node('div',null,rows);
            const name='Point '+(i+1);
            row.setAttribute('role','group');
            row.setAttribute('aria-label',name);
            row.style.cssText='display:grid;grid-template-columns:repeat(3,minmax(0,1fr)) auto;gap:.35rem;align-items:end';
            const value=clock.checked?graphTime(draft?.x??initial.x,x):x;
            const a=numberInput(row,'X',value,name+' X'), b=numberInput(row,'Y',y,name+' Y');
            if (clock.checked) a.inputMode='text';
            const tag=field(row,'Label',label,update);
            tag.setAttribute('aria-label',name+' label');
            tag.parentElement.style.minWidth='0';
            const line=field(guideSettings,name,guide,value=>{
                const prior=values();
                prior[i].guide=guide??'';
                remember(prior);
                guide=value;
                update();
            },
                {choices:{'':'No guides',x:'Down to X',y:'Left to Y',both:'Both axes'}});
            line.setAttribute('aria-label',name+' guides');
            const letter=i?field(segmentSettings,'Points '+i+' to '+(i+1),segmentLabel??'',value=>{
                const prior=values();
                prior[i].segmentLabel=segmentLabel??'';
                remember(prior);
                segmentLabel=value;
                update();
            }):null;
            letter?.setAttribute('aria-label','Segment '+i+' label');
            const remove=button('×',row,()=>{
                if (letter?.value.trim() || inputs[i+1]?.letter?.value.trim()) {
                    lettering.open=true;
                    status.textContent='Clear the labels on segments touching point '+(i+1)+' before removing it.';
                    (letter?.value.trim()?letter:inputs[i+1].letter).focus();
                    return;
                }
                remember();
                build(values().filter((_,j)=>i!==j));
                (inputs[Math.min(i,inputs.length-1)]?.x || add).focus();
            });
            remove.setAttribute('aria-label','Remove point '+(i+1));
            remove.style.cssText='margin:0 0 .65rem;min-width:44px;font-size:1.2rem';
            row.onkeydown=e=>{
                if (e.key!=='Enter' || e.target===remove || e.isComposing) return;
                e.preventDefault();
                if (inputs[i+1]) inputs[i+1].x.focus();
                else add.click();
            };
            return {x:a,y:b,label:tag,guide:line,letter};
        });
        add.disabled=points.length>=pointLimit;
        update();
    }

    function update() {
        queue.cancel();
        traceState?.refresh();
        use.disabled=retry.hidden=true;
        ready=draft=null;
        canvas.style.display='block';
        rendered.style.display='none';
        mode.textContent='Sketch';
        handles.replaceChildren();
        const raw=read();
        raw.points.forEach((p,i)=>{
            inputs[i].guide.parentElement.firstChild.textContent='Point '+(i+1)+(p.label.trim()?' · '+p.label.trim():'');
        });
        const last=raw.points.at(-1);
        blankRow=last && !last.x.trim() && !last.y.trim();
        if (blankRow) raw.points.pop();
        add.disabled=!!blankRow || inputs.length>=pointLimit;
        try {
            const result=graphDraft(raw);
            draft=result.model;
            draw(canvas,result.drawing);
            drawHandles();
            if (text.value.trim()) throw Error('Append or discard the pasted rows before applying.');
            if (blankRow) throw Error('Enter point '+inputs.length+' in the table or tap the graph.');
            const spec=graphSpec(raw);
            showTicks(draft);
            description.placeholder=spec.alt;
            if (description.value.trim()) spec.alt=description.value.trim();
            if (spec.alt.length>500) throw Error('Shorten the image description to 500 characters.');
            status.textContent='Rendering the student graph…';
            queue.schedule(spec);
        } catch (error) {
            showTicks();
            status.textContent=error.message;
            if (!draft) {
                canvas.getContext('2d').clearRect(0,0,frame.width,frame.height);
                mode.textContent='Check the graph settings';
            }
        }
    }

    function pointAt(event) {
        const box=board.getBoundingClientRect();
        const a=(event.clientX-box.left)*frame.width/box.width;
        const b=(event.clientY-box.top)*frame.height/box.height;
        const pad=10*frame.width/box.width;
        if (!drag && (a<frame.left-pad || a>frame.right+pad || b<frame.top-pad || b>frame.bottom+pad)) return;
        return graphSnap(draft,a,b);
    }
    // A lost capture may still lead to a click on the common ancestor
    // of the point and the background. Never add a point for that drag.
    let startedOnPoint=false;
    board.addEventListener('pointerdown',e=>{
        if (e.isPrimary) startedOnPoint=!!e.target.closest('button');
    },true);
    board.onclick=e=>{
        if (startedOnPoint && e.detail) return;
        if (moving || !draft || e.target.closest('button') || draft.points.length>=pointLimit) return;
        const p=pointAt(e);
        if (!p) return;
        if (draft.points.some(q=>q.x===p.x)) {
            status.textContent='There is already a point at this X. Move it or choose a different X.';
            return;
        }
        const label=blankRow?inputs.at(-1).label.value:'';
        const guide=blankRow?inputs.at(-1).guide.value:'';
        const segmentLabel=blankRow?inputs.at(-1).letter?.value:'';
        const next=draft.points.find(q=>q.x>p.x);
        if (next && (next.segmentLabel || segmentLabel)) {
            lettering.open=true;
            status.textContent='Clear the segment label before inserting a point here.';
            return;
        }
        const points=[...draft.points,{...p,label,guide,segmentLabel}].sort((a,b)=>a.x-b.x);
        try { graphDraft({...draft,points}); }
        catch (error) { status.textContent=error.message; return; }
        remember();
        build(points);
    };
    function moved(i,point) {
        const raw=read();
        if (blankRow) raw.points.pop();
        Object.assign(raw.points[i],point,{x:graphTime(draft.x,point.x)});
        try { return graphDraft(raw); }
        catch (error) { status.textContent=error.message; }
    }
    function move(i,point) {
        if (!moved(i,point)) return;
        remember();
        inputs[i].x.value=graphTime(draft.x,point.x);
        inputs[i].y.value=point.y;
        update();
        handles.children[i]?.focus({preventScroll:true});
    }
    // On narrow screens a later button can cover the centers of several
    // neighbors. Choose by distance, keeping the original touch offset so
    // a vertical drag stays on the intended X tick.
    function nearest(event) {
        let best=Infinity, target;
        Array.from(handles.children).forEach((handle,i)=>{
            const r=handle.getBoundingClientRect();
            const dx=r.left+r.width/2-event.clientX, dy=r.top+r.height/2-event.clientY;
            const distance=dx*dx+dy*dy;
            if (distance<best) {
                best=distance;
                target={i,dx,dy};
            }
        });
        return target;
    }
    function drawHandles() {
        draft.points.forEach((p,i)=>{
            const handle=button('',handles,e=>{
                if (!moving) inputs[e.detail?nearest(e).i:i].x.focus();
            });
            handle.setAttribute('aria-label','Move point '+(i+1)+(p.label?' '+p.label:'')+' at '+graphTime(draft.x,p.x)+', '+p.y);
            handle.title='Drag or use arrow keys. Select to edit values.';
            handle.style.cssText='position:absolute;transform:translate(-50%,-50%);width:32px;height:32px;min-block-size:32px;margin:0;padding:0;touch-action:none;cursor:grab;background:transparent;border:none';
            function position(point,element=handle) {
                const [a,b]=graphPixel(draft,point);
                element.style.left=a/frame.width*100+'%';
                element.style.top=b/frame.height*100+'%';
            }
            position(p);
            if (!draft.markers && draft.points.length<2) handle.style.border='1px dashed #12569b';
            handle.onkeydown=e=>{
                if (!draft || !['ArrowLeft','ArrowRight','ArrowUp','ArrowDown'].includes(e.key)) return;
                e.preventDefault();
                const key=['ArrowLeft','ArrowRight'].includes(e.key)?'x':'y';
                const axis=draft[key];
                const sign=['ArrowLeft','ArrowDown'].includes(e.key)?-1:1;
                const value=Number((p[key]+sign*axis.step/axis.divisions).toFixed(3));
                if (value>=axis.min && value<=axis.max) move(i,{...p,[key]:value});
            };
            handle.onpointerdown=e=>{
                if (drag || e.button!==0 || !e.isPrimary) return;
                moving=false;
                drag={...nearest(e),id:e.pointerId,x:e.clientX,y:e.clientY};
                handle.setPointerCapture(e.pointerId);
            };
            handle.onpointermove=e=>{
                if (drag?.id!==e.pointerId || (!moving && Math.hypot(e.clientX-drag.x,e.clientY-drag.y)<4)) return;
                moving=true;
                const point=pointAt({clientX:e.clientX+drag.dx,clientY:e.clientY+drag.dy});
                const result=moved(drag.i,point);
                drag.point=result?point:null;
                if (!result) return;
                queue.cancel();
                ready=null;
                use.disabled=true;
                mode.textContent='Sketch';
                canvas.style.display='block';
                rendered.style.display='none';
                draw(canvas,result.drawing);
                position(point,handles.children[drag.i]);
                status.textContent='Point '+(drag.i+1)+' at '+graphTime(draft.x,point.x)+', '+point.y;
            };
            handle.onpointerup=e=>{
                if (drag?.id!==e.pointerId) return;
                const {point,i:chosen}=drag;
                drag=null;
                if (point) move(chosen,point);
                else if (moving) update();
                if (moving) setTimeout(()=>{ moving=false; },0);
            };
            handle.onpointercancel=handle.onlostpointercapture=e=>{
                if (drag?.id!==e.pointerId) return;
                drag=null;
                moving=false;
                update();
            };
        });
    }

    async function save() {
        if (!ready || use.disabled || !dialog.open) return;
        const stale='Question changed. Cancel and reopen the graph.';
        if (!valid()) { status.textContent=stale; return; }
        const spec=ready;
        use.disabled=editor.inert=true;
        status.textContent='Saving graph…';
        try {
            const {id}=await api('renderFigure',{id:spec.source,params:spec.params});
            if (!dialog.open || ready!==spec) return;
            if (!valid()) { status.textContent=stale; return; }
            if (typeof id!=='string' || !/^studio-[a-f0-9]{64}$/.test(id)) throw Error('Could not save the graph. Please try again.');
            dialog.close();
            apply(crop,{...spec,id});
        } catch (error) {
            if (!dialog.open) return;
            status.textContent=error.message;
            use.disabled=editor.inert=false;
        }
    }
    dialog.onclose=()=>{
        queue.cancel();
        dialog.remove();
    };
    dialog.showModal();
    build(initial.points);
    // Compare raw fields, including invalid or unappended input. Drawing,
    // tracing and Undo can also change them without firing an input event.
    const snapshot=()=>JSON.stringify([read(),text.value,description.value]);
    const initialFields=snapshot();
    protectDialogChanges(dialog,()=>snapshot()!==initialFields || traceState?.changed() ||
        (drag?.point && (drag.point.x!==draft.points[drag.i].x || drag.point.y!==draft.points[drag.i].y)),status);
}
