import {scanLine} from './stemstudio-line-scan.js?v=1';
import {readyWorksheetPixels} from './stemstudio-raster.js?v=3';
import {outlineStyles} from './stemstudio-outline-controls.js?v=1';
import {previewQueue,zoomControl} from './stemstudio-figure-preview.js?v=6';
import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';

const limit=12;
const picture=id=>typeof id==='string' && /^studio-[a-f0-9]{64}$/.test(id);
const round=v=>Math.round(v*10)/10;
const clamp=(v,min,max)=>Math.max(min,Math.min(max,v));
const arrows={none:'None',start:'Start',end:'End',both:'Both ends'};
const styles={solid:'Solid',dashed:'Dashed',dotted:'Dotted'};
const step={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]};
const distance=(a,b)=>Math.hypot(a[0]-b[0],a[1]-b[1]);

// Never flatten annotations, move answer boxes or replace a prior redraw.
// Only a standalone raster crop with a reversible identity is eligible.
export function canTraceLines(item) {
    const crop=item?.diagram;
    return item?.worksheetImport===true && picture(crop?.id) &&
        Object.keys(crop).every(key=>key==='id' || key==='alt') &&
        !item.pin && !item.sketch &&
        (!item.parts || (Array.isArray(item.parts) && item.parts.every(p=>p && !p.pin && !p.sketch))) &&
        (!item.responseLayout || (Array.isArray(item.responseLayout.fields) &&
            item.responseLayout.fields.every(f=>f && !f.box?.length)));
}

// Bind only typed names to endpoints, with space for a few characters near
// each end. Moving the endpoint later keeps its name on that same node.
function endpointLabels(nodes,segments,lines,{width,height}) {
    const labels=[],boxes=[];
    for (const [i,{from,to}] of segments.entries()) for (const first of [true,false]) {
        const node=first?from:to;
        const text=lines[i][first?'nameA':'nameB']??'';
        if (typeof text!=='string' || text.length>8 || /[\p{C}\p{Zl}\p{Zp}<>]/u.test(text))
            throw Error('Use up to eight plain characters for each endpoint name.');
        if (!text.trim()) continue;
        const [x,y]=nodes[node],[u,v]=nodes[first?to:from];
        const direction=Math.atan2(y-v,x-u);
        const size=clamp(Math.round(Math.min(width,height)/16),12,30);
        const w=size*.55*text.trim().length+3,h=size*.75+3;
        let placed=false;
        for (const turn of [0,1,-1,2,-2,3,-3,4,-4,5,-5,6,-6]) {
            const angle=direction+turn*Math.PI/8;
            const dx=Math.cos(angle),dy=Math.sin(angle);
            const distance=Math.min(w/Math.abs(dx),h/Math.abs(dy))+size*.45;
            const a=x+distance*dx,b=y+distance*dy;
            if (a<w || a>width-w || b<h || b>height-h ||
                boxes.some(box=>Math.abs(a-box.a)<w+box.w && Math.abs(b-box.b)<h+box.h)) continue;
            if (segments.some(s=>{
                const [l,t]=nodes[s.from],[r,k]=nodes[s.to];
                return Math.max(l,r)>=a-w && Math.min(l,r)<=a+w && Math.max(t,k)>=b-h && Math.min(t,k)<=b+h &&
                    Math.abs((r-l)*(b-t)-(k-t)*(a-l))<=Math.abs(r-l)*h+Math.abs(k-t)*w;
            })) continue;
            boxes.push({a,b,w,h});
            labels.push({node,text:text.trim(),offset:[round(a-x),round(b-y+size*.34)],size,halo:true});
            placed=true;
            break;
        }
        if (!placed) throw Error('No room for the name at '+node+'. Shorten it or adjust the endpoint.');
    }
    return labels;
}

// A crossing is not a joint. Every segment has independent editable nodes.
// Pass only the teacher's explicit line choices to the verSHion renderer.
export function lineParameters(size,lines) {
    const {width,height}=size;
    if (![width,height].every(n=>Number.isInteger(n) && n>=100 && n<=1600) ||
        !Array.isArray(lines) || !lines.length || lines.length>limit) throw Error('Use 1 to '+limit+' lines.');
    const nodes={},segments=[];
    const valid=p=>Array.isArray(p) && p.length===2 && [0,1].every(i=>Number.isFinite(p[i]) &&
        p[i]>=0 && p[i]<=(i?height:width));
    for (const [i,line] of lines.entries()) {
        const {start,end,label,style,arrows:heads,width:weight}=line;
        if (!valid(start) || !valid(end)) throw Error('Place both ends inside the picture.');
        if (distance(start,end)<6) throw Error('Place the two ends farther apart.');
        if (!Number.isFinite(weight) || weight<1 || weight>10 ||
            typeof style!=='string' || !Object.hasOwn(styles,style) ||
            typeof heads!=='string' || !Object.hasOwn(arrows,heads)) throw Error('Check the line settings.');
        if (typeof label!=='string' || label.length>32 || /[\p{C}\p{Zl}\p{Zp}<>]/u.test(label))
            throw Error('Use a plain line label of up to 32 characters.');
        for (const prior of lines.slice(0,i)) {
            if ((distance(start,prior.start)<3 && distance(end,prior.end)<3) ||
                (distance(start,prior.end)<3 && distance(end,prior.start)<3))
                throw Error('This line already exists. Edit the existing line instead.');
        }
        const from='A'+(i+1),to='B'+(i+1);
        nodes[from]=start.map(round);
        nodes[to]=end.map(round);
        const segment={from,to,width:round(weight),style,arrows:heads};
        if (label.trim()) segment.label=label.trim();
        segments.push(segment);
    }
    const labels=endpointLabels(nodes,segments,lines,size);
    return {width,height,font:'Sans',diagram:JSON.stringify(labels.length?{nodes,segments,labels}:{nodes,segments})};
}

export function offerLineTrace({root,node,button,field,api,imageUrl,item,actions,active,apply}) {
    if (!canTraceLines(item)) return;
    const launch=button('Trace straight lines',actions,open);
    launch.setAttribute('aria-haspopup','dialog');
    launch.title='Pick printed strokes or mark two ends. Check each line against the scan.';
    function open() {
        if (!active() || !canTraceLines(item)) return;
        const crop=item.diagram, initial=JSON.stringify(item);
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-redraw studio-line-trace';
        dialog.setAttribute('aria-label','Trace straight lines');
        node('style',outlineStyles+'.studio-line-trace button[aria-pressed=true]{background:#17574d;color:white}'+
            '.studio-line-trace [hidden]{display:none}.studio-line-trace .studio-geometry{min-width:0}',dialog);
        const top=node('div',null,dialog);
        top.className='studio-section-heading';
        node('h2','Trace lines',top);
        button('Cancel',top,()=>dialog.close());
        const body=node('div',null,dialog);
        const current=()=>dialog.open && active() && item.diagram===crop && JSON.stringify(item)===initial;
        function check() {
            if (!current()) throw Error('The question changed. Close this window and reopen the current image.');
        }
        const actionsFor=parent=>{
            const row=node('div',null,parent);
            row.className='studio-actions';
            return row;
        };
        const statusFor=parent=>{
            const el=node('p',null,parent);
            el.setAttribute('role','status');
            return el;
        };

        let size,pixels,previewReady=false,manual=false,first=null,work=null,edit=-1,drag=null,showCursor=false;
        let lines=[],cursor=[0,0];
        const past=[],future=[];
        node('p','Pick a line away from crossings and text, or mark both ends.',body);
        const grid=node('div',null,body);
        grid.className='trace-shape-grid';
        const source=node('section',null,grid);
        node('h3','Worksheet',source);
        const mode=actionsFor(source);
        const find=button('Pick a line',mode,()=>setMode(false));
        const place=button('Place two ends',mode,()=>setMode(true));
        const notice=statusFor(source);
        notice.textContent='Opening the worksheet image…';
        const viewport=node('div',null,source);
        viewport.className='trace-shape-window';
        viewport.setAttribute('role','region');
        viewport.setAttribute('aria-label','Original worksheet image');
        const board=node('div',null,viewport);
        board.className='trace-shape-board';
        const photo=node('img',null,board);
        photo.className='trace-shape-source';
        photo.draggable=false;
        photo.alt='Original worksheet';
        const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
        svg.classList.add('trace-shape-ink');
        svg.setAttribute('aria-hidden','true');
        svg.setAttribute('preserveAspectRatio','none');
        board.append(svg);
        const hit=button('',board,choose);
        hit.className='trace-shape-hit';
        hit.setAttribute('aria-description','Arrow keys move the crosshair. Shift moves ten pixels. Press Enter to select.');
        hit.addEventListener('keydown',e=>moveKey(e));
        hit.addEventListener('focus',()=>{showCursor=true;paint();});
        hit.addEventListener('blur',()=>{showCursor=false;paint();});
        const pins=['start','end'].map((name,i)=>{
            const pin=button('',board,e=>{if (!e.detail) coordinates[name][0].focus();});
            pin.className='trace-shape-pin';
            pin.setAttribute('aria-label','Move '+name+' of line');
            pin.setAttribute('aria-description','Drag or use arrow keys. Hold Shift for ten pixels. Enter edits coordinates.');
            node('span',i?'B':'A',pin);
            pin.addEventListener('keydown',e=>moveKey(e,name));
            pin.addEventListener('pointerdown',e=>{
                if (drag || !work || e.button!==0) return;
                pin.setPointerCapture(e.pointerId);
                drag={name,id:e.pointerId,origin:work[name],offset:position(e)};
            });
            pin.addEventListener('pointermove',e=>moveDrag(e));
            pin.addEventListener('pointerup',e=>finishDrag(e));
            for (const type of ['pointercancel','lostpointercapture']) pin.addEventListener(type,e=>finishDrag(e,true));
            return pin;
        });
        const tools=actionsFor(source);
        const zoom=button('Zoom in',tools,()=>{
            const large=board.style.width!=='200%';
            board.style.width=large?'200%':'100%';
            zoom.textContent=large?'Fit image':'Zoom in';
            center(work?.start || cursor);
        });
        let guides=true;
        const guide=button('Hide trace',tools,()=>{
            guides=!guides;
            guide.textContent=guides?'Hide trace':'Show trace';
            paint();
        });
        const resetFirst=button('Restart line',tools,()=>setMode(true));
        const aim=node('small',null,source);
        aim.setAttribute('role','status');
        const target=node('section',null,grid);
        const editing=node('div',null,target);
        const heading=node('h3',null,editing);
        node('p','Drag A or B, use arrow keys or enter pixels from the top left. Only names you type will print.',editing);
        const fields=node('div',null,editing);
        fields.className='studio-geometry';
        const coordinates={};
        for (const [key,letter] of [['start','A'],['end','B']]) {
            coordinates[key]=['X','Y'].map((axis,i)=>{
                const input=field(fields,letter+' '+axis,'',null,{type:'number',step:.1});
                input.required=true;
                input.addEventListener('input',()=>{
                    if (work && input.validity.valid) {
                        work[key][i]=input.valueAsNumber;
                        paint();
                    }
                });
                return input;
            });
        }
        const nameA=field(fields,'Name at A','',null);
        const nameB=field(fields,'Name at B','',null);
        nameA.maxLength=nameB.maxLength=8;
        const label=field(fields,'Line label','',null);
        label.maxLength=32;
        const style=field(fields,'Line style','solid',null,{choices:styles});
        const ends=field(fields,'Arrowheads','none',null,{choices:arrows});
        const weight=field(fields,'Width in pixels',2,null,{type:'number',min:1,max:10,step:.1});
        weight.required=true;
        const error=statusFor(editing);
        const candidate=actionsFor(editing);
        const discard=button('Discard line',candidate,()=>{clearWork();refresh();hit.focus();});
        const accept=button('Keep line',candidate,keep);
        const saved=node('div',null,target);
        const count=node('h3',null,saved);
        const selection=field(saved,'Kept line','',null,{choices:{}});
        const operations=actionsFor(saved);
        const change=button('Edit line',operations,()=>prepare(structuredClone(lines[selection.value]),Number(selection.value)));
        const remove=button('Remove line',operations,()=>{
            replace(lines.filter((_,i)=>i!==Number(selection.value)));
            (lines.length?selection:undo).focus();
        });
        const undo=button('Undo',operations,()=>restore(past,future));
        const redo=button('Redo',operations,()=>restore(future,past));
        const result=node('div',null,saved);
        result.className='trace-shape-preview';
        const image=node('img');
        image.alt='Editable drawing preview';
        zoomControl(result,image,node,button);
        const message=statusFor(saved);
        const retry=button('Retry preview',saved,preview);
        const finish=node('div',null,body);
        node('p','Only kept lines and labels appear in the new drawing. Keep the original if anything important is missing.',finish);
        const alt=field(finish,'Image description for students','',null,{rows:2});
        alt.maxLength=500;
        alt.required=true;
        const reviewed=field(finish,'I checked the drawing and description against the worksheet.',false,null,{type:'checkbox'});
        const footer=statusFor(finish);
        const save=button('Apply line drawing',actionsFor(finish),commit);
        reviewed.addEventListener('change',ready);
        alt.addEventListener('input',()=>{reviewed.checked=false;ready();});

        function center([x,y]) {
            if (!size) return;
            viewport.scrollLeft=x/size.width*board.clientWidth-viewport.clientWidth/2;
            viewport.scrollTop=y/size.height*board.clientHeight-viewport.clientHeight/2;
        }
        function inside(point) {
            return point.map((v,i)=>round(clamp(v,0,i?size.height:size.width)));
        }
        function position(e) {
            const r=photo.getBoundingClientRect();
            return inside([(e.clientX-r.left)*size.width/r.width,(e.clientY-r.top)*size.height/r.height]);
        }
        function paint() {
            svg.replaceChildren();
            if (!size) return;
            function stroke(a,b,color) {
                const path=document.createElementNS(svg.namespaceURI,'path');
                path.setAttribute('d','M'+a.join(' ')+' L'+b.join(' '));
                path.setAttribute('stroke',color);
                path.setAttribute('stroke-width','3');
                path.setAttribute('vector-effect','non-scaling-stroke');
                svg.append(path);
            }
            function cross([x,y],color) {
                const r=10*size.width/Math.max(1,photo.clientWidth);
                stroke([x-r,y],[x+r,y],color);
                stroke([x,y-r],[x,y+r],color);
            }
            svg.style.visibility=guides?'visible':'hidden';
            lines.forEach((s,i)=>{ if (i!==edit) stroke(s.start,s.end,'#0071cd'); });
            if (work) stroke(work.start,work.end,'#b84404');
            if (first) cross(first,'#b84404');
            if (showCursor && !work) cross(cursor,'#007c57');
            pins.forEach((button,i)=>{
                button.hidden=!work || !guides;
                if (!work) return;
                const [x,y]=work[i?'end':'start'];
                button.style.left=100*x/size.width+'%';
                button.style.top=100*y/size.height+'%';
                button.setAttribute('aria-description','X '+x+', Y '+y+'. Arrow keys move, Shift moves ten pixels. Enter edits coordinates.');
            });
            // Blur fires between touch-down and click. Keep the row's height so
            // controls below the board cannot move away from a finger mid-tap.
            aim.style.visibility=work || showCursor?'visible':'hidden';
            aim.textContent=work?
                'A ('+work.start.join(', ')+'), B ('+work.end.join(', ')+')':
                'Crosshair X '+cursor[0]+', Y '+cursor[1]+'. Use arrows, Shift for 10, Enter to select.';
        }
        function moveKey(e,name) {
            if (!size || !Object.hasOwn(step,e.key) || drag) return;
            e.preventDefault();
            e.stopPropagation();
            const origin=name?work[name]:cursor;
            const next=inside(origin.map((v,i)=>v+(e.shiftKey?10:1)*step[e.key][i]));
            if (name) move(name,next);
            else { cursor=next;paint(); }
            center(next);
        }
        function move(name,point) {
            work[name]=point;
            coordinates[name].forEach((el,i)=>el.value=point[i]);
            paint();
        }
        function moveDrag(e) {
            if (!drag || e.pointerId!==drag.id) return;
            const here=position(e);
            move(drag.name,inside(drag.origin.map((v,i)=>v+here[i]-drag.offset[i])));
        }
        function finishDrag(e,cancel=false) {
            if (!drag || e.pointerId!==drag.id) return;
            if (cancel) move(drag.name,drag.origin);
            else moveDrag(e);
            drag=null;
        }
        function setMode(next) {
            if (work || !size) return;
            first=null;
            manual=next;
            refresh();
            hit.focus();
        }
        function choose(e) {
            if (!current() || !size || work) return;
            if (e.detail) cursor=position(e);
            if (!guides) guide.click();
            if (manual) {
                if (!first) { first=[...cursor];refresh();return; }
                if (distance(first,cursor)<6) {
                    notice.textContent='Place the second end farther from A.';
                    return;
                }
                prepare({start:first,end:[...cursor],width:Math.max(1,Math.round(Math.max(size.width,size.height)/240))});
                return;
            }
            const factors=[pixels.width/size.width,pixels.height/size.height];
            const line=scanLine(pixels,cursor.map((v,i)=>v*factors[i]));
            if (!line) {
                notice.textContent='No clear single line here. Pick another stretch of ink or choose Place two ends.';
                paint();
                return;
            }
            prepare({start:inside(line.start.map((v,i)=>v/factors[i])),end:inside(line.end.map((v,i)=>v/factors[i])),
                width:round(clamp(line.width/factors[0],1,10))});
        }
        function prepare(line,index=-1) {
            if (work || !line) return;
            work=line;
            edit=index;
            first=null;
            if (!guides) guide.click();
            for (const [name,boxes] of Object.entries(coordinates)) {
                boxes.forEach((input,i)=>{
                    input.max=i?size.height:size.width;
                    input.value=line[name][i];
                });
            }
            nameA.value=line.nameA??'';
            nameB.value=line.nameB??'';
            label.value=line.label??'';
            style.value=line.style??'solid';
            ends.value=line.arrows??'none';
            weight.value=line.width;
            heading.textContent=index>=0?'Edit line '+(index+1):manual?'Check both ends':'Suggested line';
            discard.textContent=index>=0?'Cancel edit':'Discard line';
            accept.textContent=index>=0?'Keep changes':'Keep line';
            error.textContent='';
            refresh();
            center(work.start);
            pins[0].focus();
        }
        function clearWork() {
            first=work=drag=null;
            edit=-1;
        }
        function keep() {
            if (!work || drag) return;
            for (const el of fields.querySelectorAll('input')) if (!el.reportValidity()) return;
            const next=lines.slice();
            next[edit<0?next.length:edit]={...work,nameA:nameA.value.trim(),nameB:nameB.value.trim(),
                label:label.value.trim(),style:style.value,
                arrows:ends.value,width:weight.valueAsNumber};
            try { lineParameters(size,next); }
            catch (err) {error.textContent=err.message;return;}
            clearWork();
            replace(next);
            (lines.length<limit?hit:selection).focus();
        }
        function replace(next) {
            past.push(lines);
            if (past.length>50) past.shift();
            future.length=0;
            lines=next;
            preview();
        }
        function restore(source,other) {
            if (!source.length || work || first) return;
            other.push(lines);
            lines=source.pop();
            preview();
            (source.length?(source===past?undo:redo):(source===past?redo:undo)).focus();
        }
        function refresh() {
            const full=lines.length>=limit;
            editing.hidden=!work;
            saved.hidden=!!work || (!lines.length && !future.length && !past.length);
            finish.hidden=!!work || !lines.length;
            hit.disabled=!size || !!work || full;
            hit.setAttribute('aria-label',manual?(first?'Place end B':'Place end A'):'Pick a printed line');
            resetFirst.hidden=!first;
            zoom.disabled=guide.disabled=!size;
            find.disabled=!pixels || !!work || full;
            place.disabled=!size || !!work || full;
            find.setAttribute('aria-pressed',String(!manual));
            place.setAttribute('aria-pressed',String(manual));
            if (size) notice.textContent=work?'Check A and B before keeping this line.':
                full?'All '+limit+' lines are in use. Edit or remove an existing line.':
                first?'End A placed. Select end B.':manual?(pixels?'':'Automatic matching unavailable. ')+'Select end A.':
                'Pick a straight section of a line.';
            count.textContent=lines.length===1?'1 kept line':lines.length+' kept lines';
            selection.parentElement.hidden=!lines.length;
            change.disabled=remove.disabled=!lines.length || !!first;
            undo.disabled=!past.length || !!first;
            redo.disabled=!future.length || !!first;
            result.hidden=!previewReady;
            ready();
            paint();
        }
        function ready() {
            reviewed.disabled=!previewReady || !!first || !!work;
            save.disabled=reviewed.disabled || !reviewed.checked || !alt.value.trim() || !alt.validity.valid;
            footer.textContent=first?'Complete or restart the pending line.':!alt.value.trim()?
                'Add a description for students.':!reviewed.checked?'Confirm the drawing and description to apply.':'';
        }

        // Render only kept geometry. The crop and unconfirmed lines never
        // leave the browser. A late response cannot re-enable an old preview.
        const queue=previewQueue(async params=>{
            check();
            const {png}=await api('renderFigure',{id:'geometry-diagram',params,preview:true});
            check();
            const sample=new Image();
            sample.src='data:image/png;base64,'+png;
            await sample.decode();
            check();
            return sample.src;
        },src=>{
            image.src=src;
            previewReady=true;
            result.hidden=false;
            message.textContent='Editable drawing preview. Compare it with the worksheet.';
            ready();
        },()=>{
            if (!current()) {
                message.textContent='The question changed. Close this window and reopen the current image.';
                return;
            }
            message.textContent='Preview unavailable. Retry or keep your original image.';
            retry.hidden=false;
        },250);
        function preview() {
            queue.cancel();
            previewReady=false;
            reviewed.checked=false;
            retry.hidden=true;
            selection.replaceChildren();
            lines.forEach((s,i)=>{
                const name=s.label || (s.nameA || s.start.join(', '))+' to '+(s.nameB || s.end.join(', '));
                node('option',(i+1)+' · '+name,selection).value=i;
            });
            selection.value=String(lines.length-1);
            message.textContent=lines.length?'Rendering kept lines…':'Keep a line to preview the drawing.';
            if (lines.length) queue.schedule(lineParameters(size,lines));
            refresh();
        }
        async function commit() {
            if (save.disabled || body.inert || !previewReady || !reviewed.checked || first || work) return;
            try {
                check();
                const description=alt.value.trim();
                if (!description || description.length>500) throw Error('Describe the drawing in up to 500 characters.');
                const params=lineParameters(size,lines);
                body.inert=true;
                footer.textContent='Saving the drawing…';
                const {id}=await api('renderFigure',{id:'geometry-diagram',params});
                check();
                if (!picture(id)) throw Error('Could not save this drawing. The worksheet image is unchanged.');
                dialog.close();
                apply(crop,{id,source:'geometry-diagram',params,alt:description});
            } catch (err) {
                body.inert=false;
                if (!current()) save.disabled=true;
                footer.textContent=err.message;
            }
        }

        dialog.addEventListener('keydown',event=>{
            if (drag && event.key==='Escape') {
                event.preventDefault();
                move(drag.name,drag.origin);
                drag=null;
            }
        });
        protectDialogChanges(dialog,()=>!!(lines.length || first || work || alt.value),notice);
        dialog.addEventListener('close',()=>{
            queue.cancel();
            dialog.remove();
        },{once:true});
        preview();
        dialog.showModal();
        photo.onload=async()=>{
            if (!dialog.open) return;
            const w=photo.naturalWidth,h=photo.naturalHeight;
            const scale=Math.max(100/Math.min(w,h),Math.min(1,960/Math.max(w,h)));
            if (Math.max(w,h)*scale>1600 || w*h>16000000) {
                notice.textContent='Crop more closely around the drawing, then try again.';
                return;
            }
            pixels=await readyWorksheetPixels(photo);
            if (!dialog.open) return;
            size={width:Math.round(w*scale),height:Math.round(h*scale)};
            svg.setAttribute('viewBox','0 0 '+size.width+' '+size.height);
            manual=!pixels;
            cursor=[Math.round(size.width/2),Math.round(size.height/2)];
            refresh();
        };
        photo.onerror=()=>{notice.textContent='Could not open this image. Close and reopen the worksheet.';};
        photo.src=imageUrl(crop.id);
    }
    return launch;
}
