import {canMatchNumbers,numberedPins} from './stemstudio-number-markers.js?v=3';

export const canPin=part=>['number','string','numfunc'].includes(part.type);

// Use the same two-decimal anchors as stemStudioFigureHtml. Test
// against the decimal midpoint before rounding so 1.005 rounds up in JS too.
export function pinHundredths(value) {
    if (typeof value==='string' && /^[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?$/.test(value.trim()))
        value=Number(value);
    if (!Number.isFinite(value) || value<0 || value>100) return null;
    const lower=Math.floor(value*100);
    return value>=(lower+0.5)/100 ? lower+1 : lower;
}

// Offer the reader's response spaces only on their actual page crop. A
// teacher reviews the mapping before a mixed layout can change the draft.
// No keys are read here. Match stemStudioResponseSpaces for the geometry.
export function worksheetPins(item) {
    const layout=item.responseLayout, parts=item.type==='multipart'?item.parts:[item];
    if (!item.worksheetImport || !layout?.cropId || item.diagram?.id!==layout.cropId ||
        item.diagram.source || !Array.isArray(parts) || !Array.isArray(layout.fields) ||
        layout.fields.length!==parts.length || !Number.isInteger(layout.owner) || layout.owner<0 ||
        layout.owner>parts.length || parts.some(part=>!part || part.pin)) return;
    const valid=b=>Array.isArray(b) && b.length===4 && b.every(n=>Number.isInteger(n) && n>=0 && n<=1000) &&
        b[0]<b[2] && b[1]<b[3];
    if (!valid(layout.figureBox)) return;
    const [l,t,r,b]=layout.figureBox;
    const spaces=[],pins=Array(parts.length).fill(null);
    for (const [i,field] of layout.fields.entries()) {
        const box=field?.box;
        if (Array.isArray(box) && !box.length) continue;
        if (!valid(box) || (layout.owner && layout.owner!==i+1) ||
            box[0]<l || box[1]<t || box[2]>r || box[3]>b ||
            spaces.some(p=>box[0]<p[2] && box[2]>p[0] && box[1]<p[3] && box[3]>p[1])) return;
        spaces.push(box);
        if (!canPin(parts[i]) || !['label','value'].includes(field.kind)) continue;
        const x=pinHundredths(50*(box[0]+box[2]-2*l)/(r-l))/100;
        const y=pinHundredths(50*(box[1]+box[3]-2*t)/(b-t))/100;
        const width=pinHundredths(100*(box[2]-box[0])/(r-l))/100;
        pins[i]=width>=12 && width<=60?{x,y,width}:{x,y};
    }
    if (pins.some(Boolean)) return pins;
}

const clamp=n=>pinHundredths(Math.min(100,Math.max(0,n)))/100;

// Pin numbers always identify the original grading index. Written responses
// and other controls that need more room stay in their native layout below.
export function answerPositions({root,node,field,button,board,img,item,parts,review,clear,invalidateDraft,
    active,api,renderEngineCheck}) {
    const indices=parts.map((_,i)=>i).filter(i=>canPin(parts[i]));
    const missing=()=>parts.findIndex(part=>canPin(part) && !part.pin);
    const mixed=indices.length!==parts.length;
    let current=missing()===-1?indices[0]:missing();
    const status=node('p');
    status.className='studio-pin-status';
    status.setAttribute('role','status');
    const prompt=node('div');
    prompt.className='studio-pin-prompt';
    const hint=node('p','Tap the image or enter percentages. Drag a marker or move it with arrow keys (1%, or 5% with Shift). Set width to 12–60% or leave it blank for automatic sizing.');
    if (mixed) hint.textContent+=' Written responses and other controls stay below the image.';
    const selectors=node('div');
    selectors.className='studio-fields studio-pin-fields';
    // Pinned answers use part numbers. Keep the printed identifier alongside that number.
    function partName(i) {
        const printed=parts[i].prompt?.match(/^([A-Z]|\d{1,2}) ___$/)?.[1];
        return String(i+1)+(printed && printed!==String(i+1)?' ('+printed+')':'');
    }
    const partChoice=field(selectors,'Place answer',String(current),v=>select(Number(v)),
        {choices:Object.fromEntries(indices.map(i=>[i,'Part '+partName(i)]))});
    // Choosing which part to edit does not change the worksheet or its verified key.
    partChoice.addEventListener('input',event=>event.stopPropagation());
    const pos=['x','y'].map((axis,i)=>{
        const input=field(selectors,i?'Top (%)':'Left (%)','',v=>{
            if (v==='' || !Number.isFinite(Number(v))) return;
            const pin=parts[current].pin || {x:50,y:50};
            move({...pin,[axis]:Number(v)});
        },{type:'number',max:100,step:0.01});
        input.addEventListener('input',event=>event.stopPropagation());
        input.addEventListener('blur',()=>{input.value=parts[current].pin?.[axis]??'';});
        return input;
    });
    const width=field(selectors,'Width (%)','',v=>{
        const pin=parts[current].pin;
        if (!pin) return;
        if (!width.validity.valid) {
            width.setAttribute('aria-invalid','true');
            status.textContent='Choose a width from 12% to 60%. The last valid width is still in use.';
            return;
        }
        width.removeAttribute('aria-invalid');
        const size=v===''?undefined:Number(v);
        if (pin.width===size) return select(current);
        if (size===undefined) delete pin.width;
        else pin.width=size;
        review();
        select(current);
        invalidateDraft();
    },{type:'number',min:12,max:60,step:0.01});
    width.placeholder='Auto';
    width.title='12–60% of the figure. Clear to use automatic width.';
    width.addEventListener('input',event=>event.stopPropagation());
    width.onblur=()=>{
        width.removeAttribute('aria-invalid');
        width.value=parts[current].pin?.width??'';
        select(current);
    };
    const actions=node('div');
    actions.className='studio-actions';
    board.after(status,prompt,selectors,actions,hint);
    const ids=()=>parts.map(part=>part.type==='string' && !part.pin &&
        part.prompt?.trim().match(/^(?:(?:label|marker|part)\s+)?(\d{1,2})[.:)]?\s+___$/i)?.[1]);
    const suggest=button('Suggest pins from printed numbers',actions,()=>{
        if (!active() || !img.complete || !img.naturalWidth || !canMatchNumbers(ids())) return;
        const printed=ids(),pins=numberedPins(img,printed);
        if (!pins) {
            status.textContent='Could not match every number clearly. Tap the image to place each answer or leave the answers below.';
            return;
        }
        reviewSuggestions(suggest,pins,printed);
    });
    const scanned=button('Review scanned blanks…',actions,()=>{
        if (!active() || !img.complete || !img.naturalWidth) return;
        const pins=worksheetPins(item);
        if (pins) reviewSuggestions(scanned,pins);
    });
    scanned.setAttribute('aria-haspopup','dialog');
    function reviewSuggestions(trigger,pins,printed) {
        const snapshot=JSON.stringify(item);
        const positions=pins.flatMap((pin,i)=>pin?[i]:[]);
        const title=printed?'Review suggested pins':'Review scanned blanks';
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-number-review';
        dialog.setAttribute('aria-label',title);
        dialog.onclose=()=>{
            dialog.remove();
            if (trigger.isConnected && !trigger.hidden) trigger.focus({preventScroll:true});
        };
        node('h2',title,dialog);
        node('p',printed?'Check that each ring surrounds the matching printed number. Look for repeated or rotated numbers, especially 6 and 9. The answers and points stay the same.':
            'Each ring marks a possible writing space. Check the part number and prompt against the worksheet. The answers and points stay the same.',dialog);
        const tools=node('div',null,dialog);
        tools.className='studio-actions';
        const zoom=button('Zoom in',tools,()=>{
            const enlarged=map.classList.toggle('enlarged');
            zoom.textContent=enlarged?'Fit image':'Zoom in';
            highlight();
        });
        const inspect=field(tools,'Check position','all',null,{choices:{all:'All suggested pins',
            ...Object.fromEntries(positions.map(i=>['p'+i,'Part '+(i+1)+(printed?' · printed '+printed[i]:'')]))}});
        for (const type of ['input','change']) inspect.addEventListener(type,event=>event.stopPropagation());
        inspect.onchange=highlight;
        const region=node('div',null,dialog);
        region.className='studio-number-map';
        region.tabIndex=0;
        region.setAttribute('role','region');
        region.setAttribute('aria-label',printed?'Printed numbers and suggested answer positions':'Worksheet image and suggested answer positions');
        const map=node('div',null,region);
        const image=img.cloneNode(false);
        map.append(image);
        const rings=pins.map((pin,i)=>{
            if (!pin) return null;
            const ring=node('span',null,map);
            ring.style.left=pin.x+'%';
            ring.style.top=pin.y+'%';
            ring.dataset.marker=printed?printed[i]:String(i+1);
            ring.setAttribute('aria-hidden','true');
            return ring;
        });
        function highlight() {
            rings.forEach((ring,i)=>{if (ring) ring.hidden=inspect.value!=='all' && inspect.value!=='p'+i;});
            if (!printed) describe();
            if (inspect.value!=='all') rings[Number(inspect.value.slice(1))].scrollIntoView({block:'nearest',inline:'nearest'});
        }
        const summary=node('p',null,dialog);
        function describe() {
            const shown=positions.filter(i=>inspect.value==='all' || inspect.value==='p'+i);
            summary.textContent=shown.map(i=>'Part '+(i+1)+' · '+parts[i].prompt).join('\n');
        }
        if (printed) summary.textContent=printed.map((number,i)=>'Part '+(i+1)+' → '+number).join(' · ');
        else {
            summary.style.whiteSpace='pre-wrap';
            summary.setAttribute('role','status');
            describe();
            if (positions.length<parts.length)
                node('p','Staying below the image · '+pins.flatMap((pin,i)=>pin?[]:[i+1]).join(', '),dialog);
        }
        const confirmed=field(dialog,printed?'I checked every suggested pin against the printed numbers':
            'I checked the answer positions and where each part belongs',false,null,{type:'checkbox'});
        for (const type of ['input','change']) confirmed.addEventListener(type,event=>event.stopPropagation());
        const footer=node('div',null,dialog);
        footer.className='studio-actions';
        button('Cancel',footer,()=>dialog.close());
        const use=button('Use suggested pins',footer,()=>{
            if (!confirmed.checked || !dialog.open) return;
            if (!active() || !board.isConnected || snapshot!==JSON.stringify(item) ||
                image.src!==img.src || !img.complete || !img.naturalWidth || !image.complete || !image.naturalWidth) {
                summary.textContent='The image or question changed. Cancel and reopen the review.';
                confirmed.checked=false;
                confirmed.disabled=use.disabled=true;
                return;
            }
            review();
            for (const i of positions) parts[i].pin=pins[i];
            if (positions.length<parts.length) item.diagram.allowPartialPins=true;
            else delete item.diagram.allowPartialPins;
            select(positions[0]);
            invalidateDraft();
            dialog.close();
            partChoice.focus();
        });
        use.className='studio-primary';
        use.disabled=true;
        confirmed.onchange=()=>{use.disabled=!confirmed.checked;};
        dialog.showModal();
    }
    suggest.setAttribute('aria-haspopup','dialog');
    const center=button('Place at center',actions,()=>{
        move({x:50,y:50});
        pins.focus(current);
    });
    const next=button('',actions,()=>{
        select(missing());
        partChoice.focus();
    });
    // A writing space includes its width. Keep prompts, answers, variants
    // and grading rules attached to their original part numbers.
    function swapTargets(first) {
        const location=i=>{
            const pin=parts[i].pin;
            const x=pinHundredths(pin?.x),y=pinHundredths(pin?.y);
            return x===null || y===null ? null : x+','+y;
        };
        const at=location(first);
        return at===null?[]:indices.filter(i=>{
            const other=location(i);
            return other!==null && other!==at;
        });
    }
    const swap=button('Swap positions…',actions,()=>{
        const first=current, others=swapTargets(first);
        if (!active() || !others.length) return;
        const snapshot=JSON.stringify(item);
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-redraw';
        dialog.setAttribute('aria-label','Swap answer positions');
        dialog.onclose=()=>{
            dialog.remove();
            if (swap.isConnected) swap.focus({preventScroll:true});
        };
        const heading=node('h2','Swap answer positions',dialog);
        heading.tabIndex=-1;
        heading.autofocus=true;
        node('p','Swap the location and width of two blanks. Each part keeps its question, answers and points.',dialog);
        const grid=node('div',null,dialog);
        grid.className='studio-redraw-grid';
        const choicesPanel=node('div',null,grid);
        choicesPanel.style.minWidth='0';
        node('strong','Part '+partName(first)+' · '+parts[first].prompt,choicesPanel);
        const choices=others.length===1?{}:{'':'Choose another part'};
        for (const i of others) choices['p'+i]='Part '+partName(i)+' · '+parts[i].prompt;
        const target=field(choicesPanel,'Swap with',others.length===1?'p'+others[0]:'',null,{choices});
        const after=field(choicesPanel,'Preview swapped positions',true,null,{type:'checkbox'});
        const answers=field(choicesPanel,'Show teacher answers',false,null,{type:'checkbox'});
        const picture=node('div',null,grid);
        picture.style.minWidth='0';
        const zoom=button('Zoom in',picture,()=>{
            const enlarged=map.classList.toggle('enlarged');
            zoom.textContent=enlarged?'Fit image':'Zoom in';
            fit();
            region.focus();
            if (enlarged) map.querySelector('span')?.scrollIntoView({block:'nearest',inline:'center'});
        });
        const region=node('div',null,picture);
        region.className='studio-number-map';
        region.setAttribute('role','region');
        region.setAttribute('aria-label','Answer positions');
        region.tabIndex=0;
        region.style.padding='2.3rem 1rem 1rem';
        const map=node('div',null,region);
        const image=img.cloneNode(false);
        image.removeAttribute('id');
        image.loading='eager';
        map.append(image);
        function fit() {
            const height=34*image.naturalWidth/image.naturalHeight;
            map.style.maxWidth=map.classList.contains('enlarged')?'':height+'dvh';
            map.style.marginInline='auto';
        }
        const summary=node('div',null,choicesPanel);
        summary.setAttribute('role','status');
        summary.setAttribute('aria-atomic','true');
        const footer=node('div',null,dialog);
        footer.className='studio-actions';
        button('Cancel',footer,()=>dialog.close());
        const apply=button('Apply swap',footer,()=>{
            const second=choice();
            if (!dialog.open || second===undefined || apply.disabled) return;
            if (!valid()) return changed();
            review();
            const a=parts[first],b=parts[second];
            [a.pin,b.pin]=[b.pin,a.pin];
            select(first);
            status.textContent='Swapped positions of parts '+partName(first)+' and '+partName(second)+'. '+status.textContent;
            invalidateDraft();
            dialog.close();
        });
        apply.className='studio-primary';
        function choice() { return others.find(i=>'p'+i===target.value); }
        function valid() {
            return active() && board.isConnected && snapshot===JSON.stringify(item) &&
                img.src===image.src && img.complete && img.naturalWidth && image.complete && image.naturalWidth;
        }
        function changed() {
            summary.textContent='Check the question and image, then reopen the comparison.';
            apply.disabled=true;
        }
        function key(part) {
            if (item.variants || part.variants) return 'Review the saved value and answer pairs';
            const values=part.type==='string'?[part.blankanswer,part.blankalt1,part.blankalt2]:
                [part.type==='number'?part.number:part.expression];
            return values.filter(v=>v!=null && String(v).trim()).join(' or ') || 'No answer set';
        }
        function refresh() {
            apply.disabled=true;
            if (!image.complete) return;
            if (!valid()) return changed();
            fit();
            const second=choice(),swapped=second!==undefined && after.checked;
            after.disabled=second===undefined;
            apply.disabled=!swapped;
            summary.replaceChildren();
            map.querySelectorAll('span').forEach(ring=>ring.remove());
            node('strong',swapped?'After swap':'Current positions',summary);
            for (const i of [first,second]) {
                if (i===undefined) continue;
                const destination=i===first?second:first;
                const pin=parts[swapped?destination:i].pin;
                const ring=node('span',null,map);
                ring.setAttribute('aria-hidden','true');
                ring.dataset.marker=String(i+1);
                ring.style.left=pin.x+'%';
                ring.style.top=pin.y+'%';
                node('div','Part '+partName(i)+' · '+pin.x+'% left, '+pin.y+'% top'+
                    (answers.checked?' · '+key(parts[i]):''),summary);
            }
        }
        for (const control of [target,after,answers]) control.onchange=refresh;
        image.onload=refresh;
        image.onerror=changed;
        refresh();
        dialog.showModal();
    });
    swap.setAttribute('aria-haspopup','dialog');
    const leave=button('Leave unplaced answers below',actions,()=>{
        item.diagram.allowPartialPins=true;
        review();
        select(current);
        partChoice.focus();
        invalidateDraft();
    });
    const remove=button('Move this answer below',actions,()=>{
        delete parts[current].pin;
        if (parts.some(p=>p.pin)) item.diagram.allowPartialPins=true;
        else delete item.diagram.allowPartialPins;
        review();
        select(current);
        partChoice.focus();
        invalidateDraft();
    });
    const below=button('Move all answers below the image',actions,()=>{
        clear();
        select(indices[0]);
        partChoice.focus();
        invalidateDraft();
    });
    // Preview on a detached surface so trying an answer cannot edit the
    // original question, clear an approval, or enter draft undo history.
    const preview=button('Preview answer placement',actions,async()=>{
        if (!active()) return;
        const snapshot=JSON.stringify(item);
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-pin-preview';
        dialog.setAttribute('aria-label','Preview answer placement');
        dialog.onclose=()=>{
            dialog.remove();
            if (preview.isConnected) preview.focus({preventScroll:true});
        };
        const heading=node('h2','Preview answer placement',dialog);
        heading.tabIndex=-1;
        heading.autofocus=true;
        node('p','Check that every blank is visible and the image gives away no answers. Entries here are discarded when you close the preview.',dialog);
        const content=node('div','Preparing the student view…',dialog);
        content.setAttribute('aria-busy','true');
        button('Close preview',dialog,()=>dialog.close());
        dialog.showModal();
        try {
            const {check}=await api('previewItem',{item});
            if (!dialog.open) return;
            if (!active() || snapshot!==JSON.stringify(item)) {
                content.textContent='This question changed. Close the preview and try again.';
                return;
            }
            content.replaceChildren();
            renderEngineCheck(content,check,item);
        } catch (error) {
            content.textContent='Could not open the student view. '+error.message;
        } finally {
            content.removeAttribute('aria-busy');
        }
    });
    preview.setAttribute('aria-haspopup','dialog');
    function move({x,y},advance=false) {
        const pin=parts[current].pin;
        x=clamp(x);
        y=clamp(y);
        if (pin?.x===x && pin?.y===y) return;
        parts[current].pin={...pin,x,y};
        review();
        const unplaced=missing();
        if (unplaced===-1) {
            if (mixed) item.diagram.allowPartialPins=true;
            else delete item.diagram.allowPartialPins;
        }
        select(advance && unplaced!==-1 ? unplaced : current);
        invalidateDraft();
    }
    function select(index) {
        current=index;
        partChoice.value=String(index);
        const pin=parts[index].pin;
        const remaining=indices.filter(i=>!parts[i].pin).length;
        const placed=indices.length-remaining;
        const label=parts.length===1?'Answer':'Part '+partName(index);
        const progress=parts.length===1?'':mixed?placed+' on the image · ':placed+' of '+indices.length+' placed · ';
        const incomplete=placed>0 && placed<parts.length && item.diagram.allowPartialPins!==true;
        let guidance=pin?label+' selected at '+pin.x+'% left, '+pin.y+'% top.':
            parts.length===1?'Place the answer on the image.':'Place part '+partName(index)+' on the image.';
        if (!placed) guidance+=' Answers currently appear below the image.';
        else if (incomplete) guidance+=' '+(remaining?remaining+' remaining. Place them or choose to leave them below.':
            'Confirm that other responses should stay below the image.');
        else if (placed<parts.length) guidance+=' '+(parts.length-placed)+' below the image.';
        status.textContent=progress+guidance;
        prompt.textContent=parts.length>1?(parts[index].prompt||''):'';
        suggest.hidden=!!placed || !canMatchNumbers(ids());
        scanned.hidden=!!placed || !worksheetPins(item);
        center.hidden=!!pin;
        swap.hidden=!pin || !swapTargets(index).length;
        leave.hidden=!incomplete;
        remove.hidden=!pin || parts.length===1;
        next.hidden=!pin || !remaining;
        if (!next.hidden) next.textContent='Select unplaced part '+partName(missing());
        below.disabled=!placed;
        preview.disabled=!placed || incomplete;
        width.disabled=!pin;
        pins.refresh(index);
        if (document.activeElement!==width) width.value=pin?.width??'';
        if (document.activeElement!==pos[0]) pos[0].value=pin?.x??'';
        if (document.activeElement!==pos[1]) pos[1].value=pin?.y??'';
    }
    const pins=pinBoard({node,button,board,img,parts,select,move});
    board.parentElement?.querySelector('[data-figure-scope]')?.addEventListener('change',()=>select(current));
    board.closest('fieldset')?.addEventListener('input',event=>{
        if (event.target.tagName!=='TEXTAREA') return;
        indices.forEach((i,n)=>partChoice.options[n].textContent='Part '+partName(i));
        select(current);
    });
    select(current);
}

// Share one placement surface between a saved card and a new question.
// The caller owns the selected answer and decides when to commit changes.
export function pinBoard({node,button,board,img,parts,select,move}) {
    let current;
    const widthGuide=node('span',null,board);
    widthGuide.className='studio-pin-width';
    widthGuide.setAttribute('aria-hidden','true');
    function showWidth(at) {
        const size=parts[current].pin?.width;
        widthGuide.hidden=!size;
        if (!size) return;
        widthGuide.style.width=size+'%';
        widthGuide.style.left=Math.max(0,Math.min(at.x-size/2,100-size))+'%';
        widthGuide.style.top=at.y+'%';
    }

    function refresh(index) {
        current=index;
        showWidth(parts[index].pin);
        for (const [i,mark] of markers.entries()) {
            if (!mark) continue;
            const at=parts[i].pin;
            mark.hidden=!at;
            if (!at) continue;
            mark.style.left=at.x+'%';
            mark.style.top=at.y+'%';
            mark.setAttribute('aria-pressed',String(index===i));
            mark.setAttribute('aria-description',at.x+'% left, '+at.y+'% top. '+
                (at.width?at.width+'% wide. ':'')+'Arrow keys move 1%. Shift and arrow keys move 5%.');
        }
    }
    const arrows={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]};
    const markers=parts.map((part,i)=>{
        if (!canPin(part)) return null;
        const mark=button(String(i+1),board,()=>select(i));
        mark.setAttribute('aria-label','Answer '+(i+1));
        mark.addEventListener('keydown',e=>{
            if (e.ctrlKey || e.altKey || e.metaKey || !Object.hasOwn(arrows,e.key)) return;
            e.preventDefault();
            const [dx,dy]=arrows[e.key];
            const step=e.shiftKey?5:1;
            select(i);
            move({x:Number(part.pin.x)+dx*step,y:Number(part.pin.y)+dy*step});
            mark.scrollIntoView({block:'nearest',inline:'nearest'});
        });
        mark.onpointerdown=e=>{
            if (!e.isPrimary || e.button!==0) return;
            e.preventDefault();
            mark.setPointerCapture(e.pointerId);
            mark.focus({preventScroll:true});
            select(i);
            const rect=board.getBoundingClientRect();
            const origin=part.pin;
            const preview=event=>{
                const dx=event.clientX-e.clientX, dy=event.clientY-e.clientY;
                if (Math.hypot(dx,dy)<(e.pointerType==='touch'?6:3)) return origin;
                return {x:clamp(Number(origin.x)+100*dx/rect.width),y:clamp(Number(origin.y)+100*dy/rect.height)};
            };
            mark.onpointermove=event=>{
                if (event.pointerId!==e.pointerId) return;
                const point=preview(event);
                mark.style.left=point.x+'%';
                mark.style.top=point.y+'%';
                if (current===i) showWidth(point);
            };
            mark.onpointercancel=mark.onlostpointercapture=mark.onpointerup=event=>{
                if (event.pointerId!==e.pointerId) return;
                mark.onpointermove=mark.onpointercancel=mark.onlostpointercapture=mark.onpointerup=null;
                select(i);
                const point=event.type==='pointerup'?preview(event):origin;
                if (point!==origin) move(point);
            };
        };
        return mark;
    });
    // A drag can lose capture over the picture. Firefox can then send
    // a click to the board even though the gesture began on a marker.
    let startedOnMarker=false;
    board.addEventListener('pointerdown',e=>{
        if (e.isPrimary) startedOnMarker=!!e.target.closest('button');
    },true);
    board.onclick=event=>{
        if (startedOnMarker && event.detail) return;
        if (event.target!==img && event.target!==board) return;
        const rect=board.getBoundingClientRect();
        if (!rect.width || !rect.height) return;
        move({x:100*(event.clientX-rect.left)/rect.width,y:100*(event.clientY-rect.top)/rect.height},true);
    };
    return {refresh,focus:index=>markers[index].focus()};
}
