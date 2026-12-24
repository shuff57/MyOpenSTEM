function figuretargetStart(id,qn) {
    figuretargetAttach(document.getElementById(id),document.getElementById('qn'+qn));
}
function figuretargetAttach(root,box) {
    if (!root || !box || root.dataset.ready) return;
    root.dataset.ready='1';
    const img=root.querySelector('img');
    const create=(tag,parent,text)=>{
        const el=document.createElement(tag);
        if (text) el.textContent=text;
        parent.appendChild(el);
        return el;
    };
    const button=(parent,label,action)=>{
        const b=create('button',parent,label);
        b.type='button';
        b.style.cssText='min-height:44px;padding:6px 12px;font:inherit;border-radius:8px;cursor:pointer';
        b.onclick=action;
        return b;
    };
    const tools=create('div',root);
    tools.style.cssText='display:flex;gap:6px;flex-wrap:wrap;margin:8px 0';
    const viewport=create('div',root);
    viewport.style.cssText='overflow:auto;max-height:65vh';
    const plane=create('div',viewport);
    plane.style.cssText='position:relative;overflow:hidden;line-height:0;cursor:crosshair';
    plane.appendChild(img);
    img.draggable=false;
    // A reading aid for any drawing. Only the learner's own position
    // determines the line. Turning it on or off never changes a submission.
    const levelGuide=create('span',plane);
    levelGuide.setAttribute('aria-hidden','true');
    levelGuide.style.cssText='position:absolute;left:0;right:0;pointer-events:none;border-top:2px dashed #ae1454;transform:translateY(-1px);box-shadow:0 0 0 1px #fff';
    levelGuide.hidden=true;
    const guide=button(tools,'Level line',()=>{
        guide.setAttribute('aria-pressed',String(guide.getAttribute('aria-pressed')!=='true'));
        guide.style.boxShadow=guide.getAttribute('aria-pressed')==='true'?'inset 0 0 0 2px currentColor':'';
        paint(pair());
    });
    guide.setAttribute('aria-pressed','false');
    guide.setAttribute('aria-description','Show a horizontal line through your marker to line it up with scale marks.');
    const marker=button(plane,'',event=>{
        // Keyboard and assistive activations have no pointer click count.
        // A tap or the click after a drag must not change movement precision.
        if (event.detail===0) toggleFine();
    });
    marker.setAttribute('aria-label','Move marker with arrow keys');
    marker.setAttribute('aria-description','Press Space to toggle fine controls. Shift and an arrow move 5%.');
    marker.style.cssText='position:absolute;width:44px;height:44px;min-width:0;min-height:0;padding:0;border:none;margin:0;transform:translate(-50%,-50%);background:transparent;touch-action:none;cursor:grab';
    const dot=create('span',marker);
    dot.style.cssText='display:block;width:12px;height:12px;box-sizing:border-box;background:white;border:4px solid #ae1454;border-radius:50%;margin:auto;box-shadow:0 0 0 2px white,0 0 0 3px #111';
    const nudges=create('div',root);
    nudges.setAttribute('role','group');
    nudges.setAttribute('aria-label','Move by 0.1%');
    nudges.style.cssText='align-items:center;justify-content:center;flex-wrap:wrap;gap:4px;margin-top:6px';
    const live=create('p',root);
    live.setAttribute('role','status');
    live.setAttribute('aria-atomic','true');
    const locked=()=>globalThis.FigureLocks?.locked(box) ?? (box.matches(':disabled') || box.readOnly);
    const clamp=n=>Math.max(0,Math.min(100,Math.round(n*10)/10));
    const pair=()=>{
        const coords=box.value.trim().split(',').map(s=>s.trim());
        return coords.length===2 && coords.every(s=>s.length<=5 &&
            /^\d{1,3}(\.\d)?/.exec(s)?.[0]===s && Number(s)<=100) ? coords.map(Number) : null;
    };
    const center=button(tools,'Place at center',()=>{write(50,50);marker.focus();});
    const clear=button(tools,'Clear answer',()=>{write();center.focus();});
    const zoom=button(tools,'Zoom in',()=>{
        const wide=plane.style.width==='';
        plane.style.width=wide?'max(180%,760px)':'';
        zoom.textContent=wide?'Fit to width':'Zoom in';
        if (wide && pair()) marker.scrollIntoView({block:'nearest',inline:'center'});
    });
    let fine=false;
    const precision=button(tools,'Fine controls',toggleFine);
    function toggleFine() {
        if (locked() || !pair()) return;
        fine=!fine;
        update();
        marker.focus();
    }
    const directions={
        ArrowLeft:[-1,0,'←','left'], ArrowUp:[0,-1,'↑','up'],
        ArrowDown:[0,1,'↓','down'], ArrowRight:[1,0,'→','right']
    };
    function move(delta,step) {
        const pos=pair();
        if (!pos || locked()) return;
        write(pos[0]+delta[0]*step,pos[1]+delta[1]*step);
        marker.scrollIntoView({block:'nearest',inline:'nearest'});
    }
    for (const delta of Object.values(directions)) {
        const nudge=button(nudges,delta[2],()=>move(delta,0.1));
        nudge.style.minWidth='44px';
        nudge.setAttribute('aria-label','Nudge '+delta[3]+' by 0.1%');
        nudge.title=nudge.getAttribute('aria-label');
    }
    function paint(pos) {
        marker.hidden=!pos;
        levelGuide.hidden=!pos || guide.getAttribute('aria-pressed')!=='true';
        if (pos) levelGuide.style.top=pos[1]+'%';
        if (pos) {
            marker.style.left=pos[0]+'%';
            marker.style.top=pos[1]+'%';
        }
    }
    function update() {
        const pos=pair();
        paint(pos);
        marker.disabled=center.disabled=locked();
        clear.disabled=locked() || !box.value;
        precision.disabled=locked() || !pos;
        if (precision.disabled) fine=false;
        precision.setAttribute('aria-pressed',String(fine));
        nudges.style.display=fine?'flex':'none';
        live.textContent=pos?pos[0]+'% across, '+pos[1]+'% down.'+
            (locked()?'':' Arrow keys move '+(fine?'0.1':'1')+'%. Shift moves 5%. Space toggles fine controls.'):
            box.value?'Enter two numbers from 0 to 100 separated by a comma, with at most one decimal place each.':'Tap the image or place a marker at the center.';
    }
    function write(x,y) {
        if (locked()) return;
        const pos=pair();
        if (x!==undefined && pos && clamp(x)===pos[0] && clamp(y)===pos[1]) {
            paint(pos);
            return;
        }
        const next=x===undefined?'':clamp(x)+','+clamp(y);
        if (box.value!==next) {
            box.value=next;
            for (const type of ['input','change']) box.dispatchEvent(new Event(type,{bubbles:true}));
        }
        update();
    }
    /* The engine already applied autosaves, including an intentional clear. */
    box.addEventListener('input',()=>{
        // Normalize pasted tabs and nonbreaking spaces before the engine records the field.
        if (!locked() && /[^\S ]/u.test(box.value)) box.value=box.value.replace(/[^\S ]/gu,' ');
        update();
    });
    box.addEventListener('change',update);
    if (globalThis.FigureLocks) globalThis.FigureLocks.watch(box,update);
    else new MutationObserver(update).observe(box,{attributes:true,attributeFilter:['disabled','readonly']});
    function place(e,r) {
        if (!r.width || !r.height || e.clientX<r.left || e.clientX>r.right ||
            e.clientY<r.top || e.clientY>r.bottom) return;
        write(100*(e.clientX-r.left)/r.width,100*(e.clientY-r.top)/r.height);
    }
    img.onclick=e=>place(e,img.getBoundingClientRect());
    marker.onkeydown=nudges.onkeydown=e=>{
        const delta=directions[e.key];
        if (!delta || e.altKey || e.ctrlKey || e.metaKey) return;
        e.preventDefault();
        e.stopPropagation();
        move(delta,e.shiftKey?5:fine?0.1:1);
    };
    marker.onpointerdown=e=>{
        const pos=pair();
        if (!pos || locked() || !e.isPrimary || e.button!==0) return;
        const r=img.getBoundingClientRect();
        if (!r.width || !r.height) return;
        marker.setPointerCapture(e.pointerId);
        const original=box.value;
        const current=()=>!locked() && box.value===original;
        // The 44px drag handle covers nearby scale marks. Taps outside the
        // dot place a new point, while drags retain their original grip.
        const d=dot.getBoundingClientRect();
        const onDot=Math.hypot(e.clientX-d.left-d.width/2,e.clientY-d.top-d.height/2)<=d.width/2;
        let dragging=false;
        const isDrag=event=>dragging || Math.hypot(event.clientX-e.clientX,event.clientY-e.clientY)>3;
        const to=event=>[clamp(pos[0]+100*(event.clientX-e.clientX)/r.width),
            clamp(pos[1]+100*(event.clientY-e.clientY)/r.height)];
        marker.onpointermove=event=>{
            if (e.pointerId!==event.pointerId || !current() || !isDrag(event)) return;
            dragging=true;
            paint(to(event));
        };
        marker.onlostpointercapture=marker.onpointercancel=marker.onpointerup=event=>{
            if (event.pointerId!==e.pointerId) return;
            marker.onpointermove=marker.onlostpointercapture=marker.onpointercancel=marker.onpointerup=null;
            if (event.type!=='pointerup' || !current()) update();
            else if (isDrag(event)) write(...to(event));
            else if (!onDot) place(e,r);
        };
    };
    update();
}
if (typeof window!=='undefined') {
    window.figuretargetStart=figuretargetStart;
    window.figuretargetAttach=figuretargetAttach;
}
