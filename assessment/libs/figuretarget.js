function figuretargetStart(id,qn) {
    const root=document.getElementById(id);
    const box=document.getElementById('qn'+qn);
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
    const marker=button(plane,'',()=>{});
    marker.setAttribute('aria-label','Move marker with arrow keys');
    marker.style.cssText='position:absolute;width:44px;height:44px;min-width:0;min-height:0;padding:0;border:none;margin:0;transform:translate(-50%,-50%);background:transparent;touch-action:none;cursor:grab';
    const dot=create('span',marker);
    dot.style.cssText='display:block;width:12px;height:12px;box-sizing:border-box;background:white;border:4px solid #ae1454;border-radius:50%;margin:auto;box-shadow:0 0 0 2px white,0 0 0 3px #111';
    const live=create('p',root);
    live.setAttribute('role','status');
    const locked=()=>box.disabled || box.readOnly;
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
    function paint(pos) {
        marker.hidden=!pos;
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
        live.textContent=pos?pos[0]+'% across, '+pos[1]+'% down. Arrow keys move 1%. Shift moves 5%.':
            box.value?'Enter two numbers from 0 to 100 separated by a comma.':'Tap the image or place a marker at the center.';
    }
    function write(x,y) {
        if (locked()) return;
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
    new MutationObserver(update).observe(box,{attributes:true,attributeFilter:['disabled','readonly']});
    img.onclick=e=>{
        const r=img.getBoundingClientRect();
        write(100*(e.clientX-r.left)/r.width,100*(e.clientY-r.top)/r.height);
    };
    marker.onkeydown=e=>{
        const pos=pair();
        const delta={ArrowUp:[0,-1],ArrowDown:[0,1],ArrowLeft:[-1,0],ArrowRight:[1,0]}[e.key];
        if (!pos || !delta || e.altKey || e.ctrlKey || e.metaKey) return;
        e.preventDefault();
        const step=e.shiftKey?5:1;
        write(pos[0]+delta[0]*step,pos[1]+delta[1]*step);
        marker.scrollIntoView({block:'nearest',inline:'nearest'});
    };
    marker.onpointerdown=e=>{
        const pos=pair();
        if (!pos || locked() || !e.isPrimary || e.button!==0) return;
        marker.setPointerCapture(e.pointerId);
        const r=img.getBoundingClientRect();
        const to=event=>[clamp(pos[0]+100*(event.clientX-e.clientX)/r.width),
            clamp(pos[1]+100*(event.clientY-e.clientY)/r.height)];
        marker.onpointermove=event=>{if (e.pointerId===event.pointerId) paint(to(event));};
        marker.onlostpointercapture=marker.onpointercancel=marker.onpointerup=event=>{
            if (event.pointerId!==e.pointerId) return;
            marker.onpointermove=marker.onlostpointercapture=marker.onpointercancel=marker.onpointerup=null;
            if (event.type==='pointerup' && !locked()) write(...to(event));
            else update();
        };
    };
    update();
}
if (typeof window!=='undefined') window.figuretargetStart=figuretargetStart;
