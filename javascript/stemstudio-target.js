// The editor and learner use the same image dimensions. Target zones never
// enter the learner script, including when replaying a saved submission.
import '../assessment/libs/figuretarget.js?v=6';

let instance=0;
const limit=(n,a,b)=>Math.min(b,Math.max(a,Math.round(n)));
const config={
    x:['Across (%)',0,100],y:['Down (%)',0,100],
    rx:['Horizontal radius (%)',1,50],ry:['Vertical radius (%)',1,50],
    credit:['Credit (%)',1,100]
};
const shapes={oval:'Oval',rectangle:'Rectangle',band:'Horizontal band'};

// A full-width rectangle gives the same score at every x coordinate.
const shapeOf=z=>z.shape==='rectangle' && z.x===50 && z.rx===50 ? 'band' : z.shape??'oval';

function containsPoint(zone,[x,y]) {
    const dx=Math.abs(x-zone.x),dy=Math.abs(y-zone.y);
    if (zone.shape==='rectangle') return dx<=zone.rx && dy<=zone.ry;
    return (dx/zone.rx)**2+(dy/zone.ry)**2<=1+1e-10;
}

export function targetEditor({item,src,create,apply,root,node,field,button,saveLabel,saveDraft,reviewArt=false,checkQuestion}) {
    const modal=node('dialog',null,root);
    modal.className='studio-figure-file studio-markup studio-target';
    modal.setAttribute('aria-label','Grade a location');
    const heading=node('div',null,modal);
    heading.className='studio-section-heading';
    const title=node('h2',create?'New location question':reviewArt?'Check the new scoring areas':'Edit target areas',heading);
    if (reviewArt) {
        title.tabIndex=-1;
        title.autofocus=true;
        node('p',reviewArt==='previous'?
            'These areas came from the previous image. Check every position and credit level. Cancel leaves the question out.':
            'The new drawing starts with one area at the center. Set the correct areas again. Cancel to return to the drawing settings.',modal);
    }
    button('Cancel',heading,()=>modal.close());
    const prompt=field(modal,'Question for students',create?'':item.prompt,()=>status.textContent='',{rows:2});
    prompt.maxLength=2000;
    prompt.placeholder='For example, mark a chloroplast.';
    const editor=node('div',null,modal);
    node('p','Students place one marker. Where areas overlap, the highest score wins. Check the drawing and description for answer clues.',editor);
    const grid=node('div',null,editor);
    grid.className='mark-grid';
    const left=node('div',null,grid);
    let sizing=false;
    const modes=node('div',null,left);
    modes.className='studio-actions';
    const center=button('Move center',modes,()=>mode(false));
    const size=button('Resize area',modes,()=>mode(true));
    const hint=node('p',null,left);
    function mode(resize) {
        sizing=resize;
        center.setAttribute('aria-pressed',String(!resize));
        size.setAttribute('aria-pressed',String(resize));
        hint.textContent=shape.value==='band' ? (resize?
            'Use up and down to set the band height. Horizontal position does not count.':
            'Set the level with a tap or the up and down arrows. Only height counts. Students can turn on Level line.') : resize?'Tap the image or drag the corner to resize the '+shape.value+'. Arrow keys adjust the size.':
            'Tap the image or drag the center. Arrow keys move 1%. Shift moves 5%.';
        handle.setAttribute('aria-label',resize?'Resize target area':'Move target center');
        board.classList.toggle('target-resize',resize);
        paint();
    }
    // Keep credit labels outside the drawing. A badge on every area
    // can cover an entire row of small cells at phone widths.
    const nav=node('div',null,left);
    nav.className='target-navigation';
    const previous=button('‹',nav,()=>step(-1));
    previous.setAttribute('aria-label','Previous scoring area');
    const summary=node('span',null,nav);
    summary.setAttribute('aria-live','polite');
    const next=button('›',nav,()=>step(1));
    next.setAttribute('aria-label','Next scoring area');
    function step(by) {
        if (!checkArea()) return;
        current=(current+by+zones.length)%zones.length;
        refresh();
        if (viewport.classList.contains('mark-zoom')) handle.scrollIntoView({block:'nearest',inline:'nearest'});
    }
    const viewport=node('div',null,left);
    viewport.className='mark-viewport';
    const board=node('div',null,viewport);
    board.className='mark-board';
    const img=node('img',null,board);
    img.className='target-image';
    const alt=field(left,'Image description for students',item.targetImage.alt??'',v=>{
        img.alt=v;
        status.textContent='';
    },{rows:2});
    alt.maxLength=500;
    img.alt=alt.value;
    img.src=src;
    const right=node('div',null,grid);
    const choose=field(right,'Target area','',v=>{
        if (!checkArea()) {choose.value=String(current);return;}
        current=Number(v);
        refresh();
    },{choices:{}});
    const shape=field(right,'Area shape','oval',value=>{
        if (!checkArea()) {shape.value=activeShape;return;}
        const z=zones[current];
        if (value==='band') {
            prior.set(z,{x:z.x,rx:z.rx});
            z.x=50;
            z.rx=50;
        } else if (activeShape==='band') {
            Object.assign(z,prior.get(z)??{x:50,rx:10});
        }
        inputs.rx.value=z.rx;
        inputs.x.value=z.x;
        if (value!=='oval') zones[current].shape='rectangle';
        else delete zones[current].shape;
        showShape(value);
    },{choices:shapes});
    const fields=node('div',null,right);
    fields.className='target-fields';
    let current=0;
    const zones=structuredClone(item.zones);
    const prior=new WeakMap();
    let activeShape;
    const inputs={};
    const status=node('p','',modal);
    status.setAttribute('role','status');
    const issue=node('p','',right);
    issue.id='target_error_'+(++instance);
    issue.className='studio-error';
    issue.setAttribute('role','alert');
    const restore=button('Restore previous value',right,()=>{
        const key=invalidKey();
        if (!key) return;
        inputs[key].value=zones[current][key];
        showIssue();
        inputs[invalidKey() || key].focus();
    });
    issue.hidden=restore.hidden=true;
    // An incomplete number is held only by its input. Never refresh the
    // fields or move the drawing over it without an explicit correction.
    const invalidKey=()=>Object.keys(inputs).find(key=>!inputs[key].validity.valid);
    function showIssue() {
        status.textContent='';
        const key=invalidKey();
        for (const [name,input] of Object.entries(inputs)) {
            if (input.validity.valid) input.removeAttribute('aria-invalid');
            else input.setAttribute('aria-invalid','true');
            if (name===key) input.setAttribute('aria-describedby',issue.id);
            else input.removeAttribute('aria-describedby');
        }
        issue.hidden=restore.hidden=!key;
        if (!key) {issue.textContent='';return;}
        const input=inputs[key];
        const name=input.labels[0].firstChild.textContent;
        issue.textContent=name+' needs a whole number from '+input.min+' to '+input.max+
            '. The previous value was '+zones[current][key]+'%.';
    }
    function checkArea() {
        if (!checkNumbers()) return false;
        if (!pendingTicks()) return true;
        ticks.open=true;
        const action=place.disabled?discard:place;
        action.focus();
        action.scrollIntoView({block:'nearest'});
        tickWarning.textContent='Apply height or discard tick edits before continuing.';
        return false;
    }
    function checkNumbers() {
        const key=invalidKey();
        if (!key) return true;
        showIssue();
        inputs[key].focus();
        return false;
    }
    for (const [key,[name,min,max]] of Object.entries(config)) {
        let previous;
        const input=field(fields,name,'',()=>{
            // Typing 101 passes through 1 and 10. Keep the value from the
            // start of the edit, not one of those temporary positions.
            if (input.validity.valid) zones[current][key]=input.valueAsNumber;
            else if (previous!==undefined) zones[current][key]=previous;
            showIssue();
            paint();
        },{type:'number',min,max,step:1});
        input.required=true;
        input.onfocus=()=>{previous=zones[current][key];};
        input.onblur=()=>{previous=undefined;};
        inputs[key]=input;
    }
    // Calibrate a vertical, evenly spaced instrument from two printed ticks.
    // Only the resulting center is a grading rule. No readings or guide
    // positions are copied into a question or sent to the student.
    const ticks=node('details',null,right);
    node('summary','Set height from two ticks',ticks);
    node('p','For an evenly spaced vertical scale, enter two printed values and their distances down the image. Or choose a tick button, then tap that mark. Only the applied height is saved.',ticks);
    let picking;
    const marks=['First','Second'].map(name=>{
        const row=node('div',null,ticks);
        row.className='target-fields';
        const value=field(row,name+' value','',suggest,{type:'number',step:'any'});
        const down=field(row,name+' tick position (%)','',suggest,{type:'number',min:0,max:100,step:'any'});
        const rule=node('div',null,board);
        rule.hidden=true;
        rule.setAttribute('aria-hidden','true');
        rule.style.cssText='position:absolute;left:0;right:0;border-top:2px dashed #2452a4;pointer-events:none;transform:translateY(-1px);z-index:1';
        const pick=button('Pick '+name.toLowerCase()+' tick',ticks,()=>{
            if (picking===down) return stopPicking();
            stopPicking();
            picking=down;
            handle.style.pointerEvents='none';
            pick.setAttribute('aria-pressed','true');
            hint.textContent='Tap the '+name.toLowerCase()+' tick. Choose the same button again to cancel.';
            board.scrollIntoView({block:'center'});
        });
        return {value,down,rule,pick};
    });
    const reading=field(ticks,'Target reading','',suggest,{type:'number',step:'any'});
    // Both hosts share this editor. Studio's numeric field defaults are
    // for course points, not signed measurements.
    const tickFields=[...marks.flatMap(m=>[m.value,m.down]),reading];
    for (const input of [marks[0].value,marks[1].value,reading]) {
        input.removeAttribute('min');
        input.removeAttribute('max');
    }
    let applied=tickFields.map(input=>input.value);
    const pendingTicks=()=>tickFields.some((input,i)=>input.validity.badInput || input.value!==applied[i]);
    const matching=()=>zones.filter((z,i)=>i!==current && shapeOf(z)==='band' && z.y===zones[current].y);
    const together=node('label',null,ticks);
    const link=node('input',null,together);
    link.type='checkbox';
    link.checked=true;
    link.style.cssText='width:1.3rem;height:1.3rem;min-height:0';
    node('span','Move matching bands together',together);
    const related=node('p','',ticks);
    const estimate=node('p','',ticks);
    estimate.setAttribute('role','status');
    const place=button('Apply height',ticks,()=>{
        const y=suggest();
        if (y===undefined || activeShape!=='band' || !checkNumbers()) return;
        applied=tickFields.map(input=>input.value);
        const others=link.checked?matching():[];
        stopPicking();
        mode(false);
        for (const z of others) z.y=limit(y,0,100);
        move(50,y);
        ticks.open=false;
        handle.scrollIntoView({block:'nearest'});
        handle.focus({preventScroll:true});
    });
    const discard=button('Discard tick edits',ticks,()=>{
        stopPicking();
        tickFields.forEach((input,i)=>{input.value=applied[i];});
        ticks.open=false;
        suggest();
        ticks.querySelector('summary').focus();
    });
    const tickWarning=node('p','',ticks);
    tickWarning.setAttribute('role','alert');
    function stopPicking() {
        if (!picking) return;
        picking=undefined;
        handle.style.pointerEvents='';
        for (const m of marks) m.pick.setAttribute('aria-pressed','false');
        mode(sizing);
    }
    function suggest() {
        place.disabled=true;
        discard.disabled=!pendingTicks();
        tickWarning.textContent='';
        for (const m of marks) {
            m.rule.hidden=!ticks.open || ticks.hidden || !Number.isFinite(m.down.valueAsNumber) || !m.down.validity.valid;
            if (!m.rule.hidden) m.rule.style.top=m.down.valueAsNumber+'%';
        }
        const [a,b]=marks;
        const [lo,hi,y1,y2,r]=[a.value,b.value,a.down,b.down,reading].map(input=>input.valueAsNumber);
        if (![lo,hi,y1,y2,r].every(Number.isFinite) || !a.down.validity.valid || !b.down.validity.valid) {
            estimate.textContent='Enter all five values. Tick positions range from 0% at the top to 100% at the bottom.';
            return;
        }
        if (lo===hi || y1===y2 || r<Math.min(lo,hi) || r>Math.max(lo,hi) || !Number.isFinite(hi-lo)) {
            estimate.textContent='Use two different values at different heights and a reading between them.';
            return;
        }
        const y=y1+(r-lo)/(hi-lo)*(y2-y1);
        estimate.textContent='Center at '+Math.round(y)+'% down (nearest whole percent). Check the band height before saving.';
        place.disabled=false;
        return y;
    }
    ticks.ontoggle=()=>{
        if (!ticks.open) stopPicking();
        suggest();
        if (ticks.open && pendingTicks()) tickWarning.textContent='Apply height or discard tick edits before continuing.';
    };
    const actions=node('div',null,right);
    actions.className='studio-actions';
    const add=button('Add area',actions,()=>{
        if (!checkArea()) return;
        zones.push({x:50,y:50,rx:10,ry:10,credit:100});
        current=zones.length-1;
        refresh();
        mode(false);
        handle.focus();
    });
    const remove=button('Remove area',actions,()=>{
        if (!checkArea()) return;
        zones.splice(current,1);
        current=Math.min(current,zones.length-1);
        refresh();
        choose.focus();
    });
    const zoom=button('Zoom in',actions,()=>{
        zoom.textContent=viewport.classList.toggle('mark-zoom')?'Fit image':'Zoom in';
        handle.scrollIntoView({block:'nearest',inline:'nearest'});
    });
    const handle=button('',board,()=>{});
    handle.className='mark-handle';
    handle.setAttribute('aria-label','Move target center');
    const preview=node('div',null,modal);
    preview.hidden=true;
    let reviewed;
    const confirmation=reviewArt && field(modal,'I checked the scoring areas on the new drawing',false,value=>{
        reviewed=value?snapshot():null;
    },{type:'checkbox'});
    if (reviewArt) {
        for (const input of [prompt,alt]) input.addEventListener('input',()=>{confirmation.checked=false;});
    }
    modal.append(status);
    const footer=node('div',null,modal);
    footer.className='studio-actions';
    const test=button('Try as student',footer,()=>{
        if (!preview.hidden) {
            editor.hidden=false;preview.hidden=true;preview.replaceChildren();
            prompt.disabled=false;test.textContent='Try as student';status.textContent='';
            return;
        }
        if (!validate()) return;
        stopPicking();
        editor.hidden=true;preview.hidden=false;
        prompt.disabled=true;test.textContent='Edit target areas';
        const id='target_trial_'+(++instance);
        const parent=node('div',null,preview);
        parent.id=id;
        parent.append(img.cloneNode());
        const answer=field(preview,'Across, down (%)','',()=>status.textContent='');
        answer.id='qn'+id;
        window.figuretargetStart(id,id,'');
        button('Check location',preview,()=>{
            const pos=answer.value.split(',').map(Number);
            const valid=/^\s*\d{1,3}(?:\.\d)?\s*,\s*\d{1,3}(?:\.\d)?\s*$/.test(answer.value) &&
                pos.every(n=>n<=100);
            const score=Math.max(0,...zones.filter(z=>containsPoint(z,pos)).map(z=>z.credit));
            status.textContent=valid?'Practice score · '+score+'%':'Place a marker first.';
            status.scrollIntoView({block:'nearest'});
        });
        parent.scrollIntoView({block:'nearest'});
    });
    function finish(callback) {
        if (!validate()) return;
        if (reviewArt && (!confirmation.checked || reviewed!==snapshot())) {
            confirmation.checked=false;
            status.textContent='Check and confirm the new scoring areas before applying.';
            confirmation.focus();
            return;
        }
        // A host may have the original question for this exact drawing.
        // Keep all edits in the dialog if its review needs a correction.
        const problem=checkQuestion?.({prompt:prompt.value.trim(),zones},{draftOnly:callback===saveDraft});
        if (problem) {
            status.textContent=problem;
            status.tabIndex=-1;
            status.focus();
            return;
        }
        modal.close();
        callback({...item,prompt:prompt.value.trim(),zones,targetImage:{...item.targetImage,alt:alt.value.trim()}});
    }
    if (saveDraft) button('Save in draft',footer,()=>finish(saveDraft));
    const save=button(saveLabel || (create?'Add location question':'Apply target areas'),footer,()=>finish(apply));
    save.className='studio-primary';
    if (create && !saveLabel) node('p','Adds a separate question. Your original stays in the draft.',modal);
    function validate() {
        if (!checkArea()) return false;
        if (!img.naturalWidth) {status.textContent='Wait for the image or check the original.';return false;}
        if (!prompt.value.trim()) {status.textContent='Write a question first.';prompt.focus();return false;}
        if (!alt.value.trim()) {status.textContent='Describe the image first.';alt.focus();return false;}
        if (!zones.some(z=>z.credit===100)) {status.textContent='Give at least one area 100% credit.';return false;}
        status.textContent='';
        return true;
    }
    function paint() {
        if (reviewArt && confirmation.checked && reviewed!==snapshot()) confirmation.checked=false;
        board.querySelectorAll('.target-zone').forEach(el=>el.remove());
        zones.forEach((z,i)=>{
            const area=node('div',null,board);
            area.className='target-zone';
            if (i===current) area.classList.add('target-current');
            if (z.shape==='rectangle') area.style.borderRadius='0';
            Object.assign(area.style,{left:z.x+'%',top:z.y+'%',width:2*z.rx+'%',height:2*z.ry+'%'});
            choose.options[i].textContent='Area '+(i+1)+' · '+shapes[shapeOf(z)]+' · '+z.credit+'%';
        });
        const z=zones[current];
        previous.hidden=next.hidden=zones.length===1;
        const label='Area '+(current+1)+' of '+zones.length+' · '+z.credit+'% credit';
        if (summary.textContent!==label) summary.textContent=label;
        // Use the corner with space for the full handle travel near an edge.
        handle.style.left=(z.x+(sizing && activeShape!=='band'?direction(z.x)*z.rx:0))+'%';
        handle.style.top=(z.y+(sizing?direction(z.y)*z.ry:0))+'%';
        if (activeShape==='band') {
            const peers=matching();
            together.hidden=related.hidden=!peers.length;
            related.textContent=peers.length?'Other bands at this height give '+peers.map(z=>z.credit+'%').join(', ')+
                ' credit. Uncheck to apply the reading to this band alone.':'';
            handle.setAttribute('aria-description','Horizontal band. '+z.y+'% down, half-height '+z.ry+'%. Use up and down arrows.');
            status.textContent='';
            return;
        }
        const dimensions=z.shape==='rectangle' ? 'Half-width '+z.rx+'%, half-height '+z.ry+'%' :
            'Horizontal radius '+z.rx+'%, vertical radius '+z.ry+'%';
        handle.setAttribute('aria-description',shapes[shapeOf(z)]+'. '+(sizing ?
            dimensions+'. Use arrow keys to resize.' : z.x+'% across, '+z.y+'% down. Use arrow keys to move.'));
        status.textContent='';
    }
    function showShape(value=shapeOf(zones[current])) {
        stopPicking();
        link.checked=true;
        ticks.hidden=value!=='band';
        ticks.open=false;
        suggest();
        shape.value=activeShape=value;
        const rectangle=value!=='oval';
        for (const name of ['x','rx']) {
            inputs[name].disabled=value==='band';
            inputs[name].labels[0].hidden=value==='band';
        }
        // The two hosts use either a text node or a span before the input.
        inputs.rx.labels[0].firstChild.textContent=rectangle?'Half-width (%)':config.rx[0];
        inputs.ry.labels[0].firstChild.textContent=rectangle?'Half-height (%)':config.ry[0];
        mode(sizing);
    }
    function refresh() {
        choose.replaceChildren(...zones.map((z,i)=>new Option('Area '+(i+1),i)));
        choose.value=String(current);
        for (const [key,input] of Object.entries(inputs)) input.value=zones[current][key];
        add.disabled=zones.length>=8;
        remove.disabled=zones.length===1;
        showShape();
    }
    function direction(n) { return n>50 ? -1 : 1; }
    function position() {
        const z=zones[current];
        return sizing?[z.x+direction(z.x)*z.rx,z.y+direction(z.y)*z.ry]:[z.x,z.y];
    }
    function move(x,y) {
        const z=zones[current];
        if (sizing) {
            if (activeShape!=='band') inputs.rx.value=z.rx=limit((x-z.x)*direction(z.x),1,50);
            inputs.ry.value=z.ry=limit((y-z.y)*direction(z.y),1,50);
        } else {
            if (activeShape!=='band') inputs.x.value=z.x=limit(x,0,100);
            inputs.y.value=z.y=limit(y,0,100);
        }
        paint();
    }
    img.onclick=e=>{
        if (picking && ticks.open ? !checkNumbers() : !checkArea()) return;
        const rect=img.getBoundingClientRect();
        if (picking && ticks.open) {
            const down=picking;
            down.value=limit(1000*(e.clientY-rect.top)/rect.height,0,1000)/10;
            stopPicking();
            suggest();
            down.focus();
            return;
        }
        if (activeShape==='band' && sizing) {
            const z=zones[current];
            inputs.ry.value=z.ry=limit(Math.abs(100*(e.clientY-rect.top)/rect.height-z.y),1,50);
            paint();
            return;
        }
        move(100*(e.clientX-rect.left)/rect.width,100*(e.clientY-rect.top)/rect.height);
    };
    handle.onkeydown=e=>{
        const dir={ArrowRight:[1,0],ArrowLeft:[-1,0],ArrowDown:[0,1],ArrowUp:[0,-1]}[e.key];
        if (!dir || e.altKey || e.ctrlKey || e.metaKey) return;
        e.preventDefault();
        if (!checkArea()) return;
        const by=e.shiftKey?5:1;
        const [x,y]=position();
        move(x+dir[0]*by,y+dir[1]*by);
        handle.scrollIntoView({block:'nearest',inline:'nearest'});
    };
    handle.onpointerdown=e=>{
        if (!e.isPrimary || e.button!==0) return;
        if (!checkArea()) {e.preventDefault();return;}
        const [x,y]=position(),rect=img.getBoundingClientRect();
        handle.setPointerCapture(e.pointerId);
        handle.onpointermove=event=>{
            if (event.pointerId===e.pointerId)
                move(x+100*(event.clientX-e.clientX)/rect.width,y+100*(event.clientY-e.clientY)/rect.height);
        };
        handle.onpointerup=handle.onpointercancel=handle.onlostpointercapture=event=>{
            if (event.pointerId!==e.pointerId) return;
            if (event.type==='pointerup') handle.onpointermove(event);
            else move(x,y);
            handle.onpointerup=handle.onpointermove=handle.onpointercancel=handle.onlostpointercapture=null;
        };
    };
    // View controls and practice attempts are disposable. Only the author's
    // numbers, geometry and text should trigger a warning on departure.
    const snapshot=()=>JSON.stringify([prompt.value,alt.value,
        zones.map(({x,y,rx,ry,credit,shape='oval'})=>[x,y,rx,ry,credit,shape])]);
    const original=snapshot();
    const dirty=()=>pendingTicks() || invalidKey() || snapshot()!==original;
    modal.oncancel=event=>{
        if (!dirty()) return;
        event.preventDefault();
        status.textContent='Unsaved changes. Keep editing or choose Cancel to discard them.';
        status.scrollIntoView({block:'nearest'});
    };
    function beforeLeave(event) {
        if (!modal.open || !dirty()) return;
        event.preventDefault();
        event.returnValue='';
    }
    modal.onclose=()=>{
        window.removeEventListener('beforeunload',beforeLeave);
        modal.remove();
    };
    refresh();
    modal.showModal();
    window.addEventListener('beforeunload',beforeLeave);
}
