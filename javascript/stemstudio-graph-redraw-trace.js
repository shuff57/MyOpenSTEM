import {readyWorksheetPixels} from './stemstudio-raster.js?v=3';
import {graphScan,scaledTrace} from './stemstudio-graph-scan.js?v=5';
import {levelGraph,projectPhoto} from './stemstudio-graph-level.js?v=2';
import {lightGraph} from './stemstudio-graph-light.js?v=1';
import {graphDraft,graphSpec} from './stemstudio-graph-redraw-model.js?v=2';
import {traceMarks} from './stemstudio-graph-redraw-mark.js?v=3';

let traceInstance=0;

// The visible guide and scanner use the same transform and source crop.
// A private draft always retains the unmodified worksheet, never this canvas.
function alignGraph(image,input) {
    const raster=levelGraph(input);
    if (!raster) return;
    const guide=image.ownerDocument.createElement('canvas');
    guide.width=raster.width;
    guide.height=raster.height;
    const ctx=guide.getContext('2d',{alpha:false});
    if (!ctx) return;
    if (raster.projection) {
        const copy=image.ownerDocument.createElement('canvas');
        copy.width=input.width;
        copy.height=input.height;
        const source=copy.getContext('2d',{alpha:false});
        if (!source) return;
        source.fillStyle='white';
        source.fillRect(0,0,input.width,input.height);
        source.drawImage(image,0,0,input.width,input.height);
        const pixels=source.getImageData(0,0,input.width,input.height);
        const shown=ctx.createImageData(guide.width,guide.height);
        projectPhoto(raster,pixels.data,shown.data,4);
        ctx.putImageData(shown,0,0);
    } else {
        ctx.fillStyle='white';
        ctx.fillRect(0,0,guide.width,guide.height);
        ctx.setTransform(...raster.matrix);
        ctx.drawImage(image,0,0,input.width,input.height);
    }
    return {raster,guide};
}

// This review canvas never replaces the worksheet image. Show the suggested
// vertices on the original crop, including any move to the nearest grid tick.
function compare(canvas,image,trace,proposal,axes,visible,selected,cursor) {
    const ctx=canvas.getContext('2d');
    const {width,height}=canvas;
    ctx.fillStyle='white';
    ctx.fillRect(0,0,width,height);
    ctx.drawImage(image,0,0,width,height);
    if (!visible || !trace) return;
    const {left,right,top,bottom}=trace.frame;
    const px=Math.max(1,width/400);
    ctx.save();
    ctx.lineWidth=1.5*px;
    ctx.strokeStyle='#007566';
    ctx.setLineDash([4*px,3*px]);
    ctx.strokeRect(left,top,right-left,bottom-top);
    ctx.setLineDash([]);
    // Project the teacher's major and minor ticks as short marks so an
    // arrowhead or extra margin beyond a printed end tick is easy to spot.
    if (axes) {
        ctx.lineWidth=px;
        ctx.beginPath();
        for (const id of ['x','y']) {
            const a=axes[id];
            const steps=Math.round((a.max-a.min)*a.divisions/a.step);
            for (let i=0;i<=steps;i++) {
                const reach=px*(i%a.divisions?3:6);
                if (id==='x') {
                    const x=left+(right-left)*i/steps;
                    ctx.moveTo(x,bottom-reach);
                    ctx.lineTo(x,bottom+reach);
                } else {
                    const y=bottom-(bottom-top)*i/steps;
                    ctx.moveTo(left-reach,y);
                    ctx.lineTo(left+reach,y);
                }
            }
        }
        ctx.stroke();
    }
    if (selected) {
        ctx.lineWidth=2*px;
        ctx.strokeStyle='#aa4e00';
        ctx.beginPath();
        ctx.moveTo(selected==='right'?right:left,selected==='bottom'?bottom:top);
        ctx.lineTo(selected==='left'?left:right,selected==='top'?top:bottom);
        ctx.stroke();
    }
    const points=proposal?proposal.points.map(p=>({
        x:left+(p.x-proposal.x.min)/(proposal.x.max-proposal.x.min)*(right-left),
        y:bottom-(p.y-proposal.y.min)/(proposal.y.max-proposal.y.min)*(bottom-top)
    })):trace.points;
    ctx.strokeStyle='#ac1858';
    ctx.beginPath();
    for (const [i,p] of points.entries()) {
        if (i) ctx.lineTo(p.x,p.y);
        else ctx.moveTo(p.x,p.y);
    }
    ctx.stroke();
    for (const p of points) {
        ctx.beginPath();
        ctx.arc(p.x,p.y,4*px,0,Math.PI*2);
        ctx.fill();
        ctx.stroke();
    }
    if (cursor) {
        const {x,y}=cursor;
        ctx.beginPath();
        ctx.arc(x,y,9*px,0,2*Math.PI);
        ctx.moveTo(x-15*px,y);
        ctx.lineTo(x+15*px,y);
        ctx.moveTo(x,y-15*px);
        ctx.lineTo(x,y+15*px);
        ctx.lineWidth=3*px;
        ctx.strokeStyle='white';
        ctx.stroke();
        ctx.lineWidth=1.5*px;
        ctx.strokeStyle='#15448c';
        ctx.stroke();
    }
    ctx.restore();
}

// On an undecipherable crop the inset rectangle is only a starting handle.
// It must be aligned and explicitly confirmed before a single mark is used.
function initialFrame({width,height}) {
    const x=Math.min(Math.floor(width/10),Math.floor((width-51)/2));
    const y=Math.min(Math.floor(height/10),Math.floor((height-36)/2));
    return {left:x,right:width-1-x,top:y,bottom:height-1-y};
}

// Offer a trace only on an empty graph. Transcribed rows, pending pasted
// values and labels always take precedence over an automatic suggestion.
export function traceControls({node,button,field,source,slot,image,active,blank,read,editScales,accept}) {
    let refresh=()=>{}, changed=()=>false;
    image.decode().then(async()=>{
        if (!active()) return;
        const input=await readyWorksheetPixels(image);
        if (!input || input.width<51 || input.height<36 || !active()) return;
        const adjusted=lightGraph(input);
        const analysis=adjusted || input;
        const aligned=alignGraph(image,analysis);
        const raster=aligned?.raster || analysis;
        const detected=graphScan(raster,aligned?raster.frame:null);
        const original=detected || {frame:aligned?raster.frame:initialFrame(raster),points:[]};
        const sourceTools=node('div',null,source);
        sourceTools.className='studio-actions';
        sourceTools.style.gap='.4rem';
        sourceTools.append(source.querySelector('.studio-zoom'));
        const show=button('Trace worksheet line',sourceTools,()=>{
            if (!active() || !blank()) return;
            slot.hidden=false;
            refresh();
            title.focus({preventScroll:true});
            slot.scrollIntoView({block:'start'});
        });
        show.style.paddingInline='.45rem';
        const title=node('h3',null,slot);
        title.tabIndex=-1;
        const pictureName=aligned?'Straightened worksheet':'Original worksheet';
        if (adjusted)
            node('p','Adjusted for uneven light while tracing. Check faint marks and shadows against the original.',slot);
        if (aligned) {
            const tilt=Math.abs(raster.angle).toFixed(1);
            const correction=raster.projection?' using the spacing of the printed ticks':
                Number(tilt)>0?' (tilt '+tilt+'°)':'';
            node('p','Straightened for tracing'+correction+'. Check the frame and ticks against the original image. The original stays unchanged.',slot);
        }
        node('p',detected?
            'Match both scales before using any points. The dashed frame marks the axis limits. Check each bend and add any missing dots, including those along straight segments.':
            'No single line detected. Set both scales, align the dashed frame to the printed ticks and mark the bends yourself.',slot);
        const grid=node('div',null,slot);
        grid.className='studio-redraw-grid';
        const picture=node('div',null,grid);
        picture.style.minWidth='0';
        const view=node('div',null,picture);
        view.className='studio-figure-window';
        view.setAttribute('role','region');
        view.setAttribute('aria-label','Worksheet trace');
        const canvas=node('canvas',null,view);
        canvas.width=raster.width;
        canvas.height=raster.height;
        canvas.style.cssText='display:block;width:100%;height:auto';
        canvas.setAttribute('role','img');
        canvas.setAttribute('aria-label',pictureName+' with the proposed axis frame and line');
        const actions=node('div',null,picture);
        actions.className='studio-actions';
        const scale=node('div',null,grid);
        const x=node('p',null,scale), y=node('p',null,scale);
        let proposal,signature,axes,issue,visible=true,edge='right',trace=original;
        const alignment=node('details',null,picture);
        alignment.open=!detected;
        const summary=node('summary','Adjust axis frame',alignment);
        node('small','Align each edge with its end tick, excluding arrowheads. Positions count pixels from the left and top. Choose an edge field, then type a position or tap the image.',alignment);
        const positions=node('div',null,alignment);
        positions.style.cssText='display:grid;grid-template-columns:repeat(2,minmax(0,1fr));align-items:end;gap:.25rem .6rem';
        const across=id=>id==='left' || id==='right';
        const limit=id=>(across(id)?raster.width:raster.height)-1;
        const inputs={};
        for (const [id,label] of [['left','Left (X min)'],['right','Right (X max)'],['bottom','Bottom (Y min)'],['top','Top (Y max)']]) {
            const box=field(positions,label,original.frame[id],()=>{ edge=id; refresh(); },
                {type:'number',min:0,max:limit(id),step:1});
            box.inputMode='numeric';
            box.required=true;
            box.onfocus=()=>{edge=id; draw();};
            inputs[id]=box;
        }
        const frame=()=>Object.fromEntries(Object.entries(inputs).map(([id,box])=>[id,box.valueAsNumber]));
        const frameButtons=node('div',null,alignment);
        frameButtons.className='studio-actions';
        const place=button('Place right edge on image',frameButtons,()=>{
            visible=true;
            draw();
            canvas.focus();
        });
        function reset() {
            for (const id of Object.keys(inputs)) inputs[id].value=original.frame[id];
            edge='right';
            trace=original;
            refresh();
        }
        button('Reset frame',frameButtons,reset);
        const begin=button('Confirm frame and trace',frameButtons,()=>{
            if (!active() || !blank() || begin.disabled) return;
            alignment.open=false;
            marks.begin(trace.points);
        });
        begin.className='studio-primary';
        const marks=traceMarks({node,button,field,picture,canvas,changed:()=>refresh(),draw});
        // Only a changed frame or actual marks need protection. Inspecting a
        // detected line, moving the cursor and undoing every mark are clean.
        changed=()=>{
            const bounds=frame(), points=marks.points;
            return Object.keys(bounds).some(id=>bounds[id]!==original.frame[id]) ||
                (points!==null && (points.length!==original.points.length ||
                    points.some((p,i)=>p.x!==original.points[i].x || p.y!==original.points[i].y)));
        };
        function setPixel(value) {
            inputs[edge].value=Math.max(0,Math.min(limit(edge),Math.round(value)));
            refresh();
        }
        canvas.onclick=event=>{
            if (!visible) return;
            const rect=canvas.getBoundingClientRect();
            const p={x:(event.clientX-rect.left)*raster.width/rect.width,
                y:(event.clientY-rect.top)*raster.height/rect.height};
            if (alignment.open) setPixel(across(edge)?p.x:p.y);
            else if (marks.enabled()) marks.click(p,6*raster.width/rect.width);
        };
        canvas.onkeydown=event=>{
            if (!visible) return;
            if (!alignment.open) {
                if (marks.enabled()) marks.key(event);
                return;
            }
            const step=event.shiftKey?10:1;
            const current=Number(inputs[edge].value)||0;
            const target={ArrowLeft:current-step,ArrowRight:current+step,ArrowDown:current+step,
                ArrowUp:current-step,Home:0,End:limit(edge)}[event.key];
            if (!Number.isFinite(target)) return;
            event.preventDefault();
            setPixel(target);
        };
        alignment.ontoggle=()=>draw();
        function draw() {
            const selected=alignment.open && visible?edge:null;
            marks.configure(trace?.frame,axes,visible && !alignment.open);
            const editing=!alignment.open && visible && marks.enabled();
            adjust.hidden=alignment.open || editing;
            adjust.textContent=marks.points!==null?'Confirm axis frame':'Mark or correct points';
            title.textContent=marks.points!==null || !detected?'Trace the worksheet line':'Check the suggested line';
            place.textContent='Place '+edge+' edge on image';
            overlay.textContent=visible?'Hide trace':'Show trace';
            canvas.tabIndex=selected || editing?0:-1;
            canvas.style.cursor=selected || editing?'crosshair':'';
            canvas.setAttribute('role',selected?'slider':editing?'button':'img');
            canvas.setAttribute('aria-label',selected?'Move '+edge+' edge in pixels':
                editing?marks.label:visible?pictureName+' with the proposed axis frame and line':pictureName);
            for (const key of ['aria-valuemin','aria-valuemax','aria-valuenow','aria-valuetext','aria-orientation']) canvas.removeAttribute(key);
            if (selected) {
                const position=Math.max(0,Math.min(limit(edge),Number(inputs[edge].value)||0));
                canvas.setAttribute('aria-orientation',across(edge)?'horizontal':'vertical');
                canvas.setAttribute('aria-valuemin','0');
                canvas.setAttribute('aria-valuemax',String(limit(edge)));
                canvas.setAttribute('aria-valuenow',String(position));
                canvas.setAttribute('aria-valuetext',position+' pixels from the '+(across(edge)?'left':'top'));
            }
            compare(canvas,aligned?.guide || image,trace,proposal,axes,visible,selected,editing?marks.cursor:null);
            if (editing && marks.cursor && view.classList.contains('studio-enlarged')) {
                const x=marks.cursor.x*canvas.clientWidth/raster.width;
                const y=marks.cursor.y*canvas.clientHeight/raster.height;
                if (x<view.scrollLeft+20 || x>view.scrollLeft+view.clientWidth-20) view.scrollLeft=x-view.clientWidth/2;
                if (y<view.scrollTop+20 || y>view.scrollTop+view.clientHeight-20) view.scrollTop=y-view.clientHeight/2;
            }
        }
        const overlay=button('Hide trace',actions,()=>{
            visible=!visible;
            draw();
        });
        const zoom=button('Zoom trace',actions,()=>{
            const large=view.classList.toggle('studio-enlarged');
            canvas.style.width=large?'max(180%,760px)':'100%';
            view.tabIndex=large?0:-1;
            zoom.textContent=large?'Fit trace':'Zoom trace';
            if (large) view.focus({preventScroll:true});
        });
        const adjust=button('Mark or correct points',actions,()=>{
            alignment.open=true;
            visible=true;
            draw();
            summary.focus();
        });
        button('Edit scales',scale,editScales);
        const note=node('p',null,scale);
        note.setAttribute('role','status');
        const inspect=button('Review point',scale,()=>{
            if (!active() || !blank() || !issue || signature!==fingerprint() || begin.disabled) return;
            visible=true;
            alignment.open=false;
            marks.begin(trace.points,issue.index);
        });
        inspect.hidden=true;
        const axisNote=node('p','The line touches the bottom axis. Check whether it ends there or continues flat along the axis. Mark any missing endpoint before using these points.',scale);
        axisNote.id='studio-trace-endpoint-'+(++traceInstance);
        axisNote.style.cssText='padding:.55rem .7rem;border-inline-start:3px solid #a45800;background:#fff0ce;color:#543800';
        const check=field(scale,'I checked both scales, tick spacing and the traced line.',false,()=>{
            add.disabled=!check.checked || !proposal;
        },{type:'checkbox'});
        check.parentElement.prepend(check);
        check.parentElement.style.minHeight='44px';
        const buttons=node('div',null,scale);
        buttons.className='studio-actions';
        button('Cancel trace',buttons,()=>{
            slot.hidden=true;
            alignment.open=!detected;
            marks.close();
            reset();
            show.focus();
        });
        const fingerprint=()=>JSON.stringify([read(),frame(),marks.points]);
        const add=button('Use suggested points',buttons,()=>{
            if (!proposal || !check.checked || !active() || !blank() || signature!==fingerprint()) {
                refresh();
                return;
            }
            const points=proposal.points;
            slot.hidden=true;
            marks.close();
            alignment.open=!detected;
            reset();
            accept(points);
        });
        const describe=axis=>axis.label+' from '+axis.min+' to '+axis.max+', counting by '+axis.step+
            ' with '+axis.divisions+(axis.divisions===1?' space':' spaces')+' per interval.';
        refresh=()=>{
            show.hidden=!blank();
            if (show.hidden) slot.hidden=true;
            proposal=null;
            issue=null;
            inspect.hidden=true;
            check.checked=false;
            axisNote.hidden=true;
            check.removeAttribute('aria-describedby');
            check.disabled=add.disabled=begin.disabled=true;
            add.textContent=marks.points===null && detected?'Use suggested points':'Use traced points';
            if (slot.hidden || !active()) return;
            visible=true;
            axes=null;
            signature=fingerprint();
            x.textContent=y.textContent='';
            try {
                const bounds=frame();
                const {left,right,top,bottom}=bounds;
                if (Object.values(inputs).some(box=>!box.validity.valid) || right-left<50 || bottom-top<35) {
                    trace=null;
                    throw Error('Enter whole pixel positions inside the image. Allow at least 50 pixels across and 35 down.');
                }
                if (marks.points!==null) trace={frame:bounds,points:marks.points};
                else if (Object.keys(bounds).some(id=>bounds[id]!==trace?.frame[id]))
                    trace=(detected && graphScan(raster,bounds)) || {frame:bounds,points:[]};
                const {model}=graphDraft(read());
                axes=model;
                if (!model.x.label || !model.y.label) throw Error('Enter both axis labels and any printed units, then match the scales.');
                x.textContent='X · '+describe(model.x);
                y.textContent='Y · '+describe(model.y);
                begin.disabled=false;
                marks.configure(bounds,axes,visible && !alignment.open);
                if ((!detected || marks.points!==null) && !marks.enabled())
                    throw Error('Align each edge with its end tick and confirm the frame to mark points.');
                if (marks.points===null && !trace.points.length)
                    throw Error('Could not trace one line in this frame. Reset the frame or confirm it to mark points yourself.');
                if (marks.pendingMove) throw Error('Place the selected point or choose “Add a point” to leave it where it is.');
                if (trace.points.length<2) throw Error('Mark at least two points, including the start and end of the line.');
                if (trace.points.some(p=>p.x<left || p.x>right || p.y<top || p.y>bottom))
                    throw Error('A point lies outside the new frame. Move or remove it, or adjust the frame.');
                const points=scaledTrace(trace,model);
                const candidate={...model,points};
                graphSpec(candidate);
                proposal=candidate;
                if (points.some(p=>p.y===model.y.min)) {
                    axisNote.hidden=false;
                    check.setAttribute('aria-describedby',axisNote.id);
                }
                note.textContent=(marks.points!==null?'Traced':'Suggested')+' grid points · '+points.map(p=>'('+p.x+', '+p.y+')').join(' → ')+
                    '. Edit labels or positions in the table before applying.';
                check.disabled=false;
            } catch (error) {
                note.textContent=error.message;
                if (error.issue) {
                    issue=error.issue;
                    const {index,key,lo,hi,shared}=issue;
                    note.textContent=shared?'Points '+index+' and '+(index+1)+' share an X tick. Adjust the scale or move a point.':
                        'Point '+(index+1)+' falls between tick marks '+lo+' and '+hi+' on the '+key+' axis. Check the scale, add subdivisions or move the point.';
                    inspect.textContent='Review point '+(index+1);
                    inspect.hidden=false;
                }
            }
            draw();
        };
        refresh();
    }).catch(()=>{
        // Missing or blocked image readback cannot prevent a manual redraw.
        slot.hidden=true;
    });
    return {refresh:()=>refresh(),changed:()=>changed()};
}
