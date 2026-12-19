// The editor and learner use the same image dimensions. Target zones never
// enter the learner script, including when replaying a saved submission.
import '../assessment/libs/figuretarget.js?v=1';

let instance=0;
const limit=(n,a,b)=>Math.min(b,Math.max(a,Math.round(n)));
const config={
    x:['Across (%)',0,100],y:['Down (%)',0,100],
    rx:['Horizontal radius (%)',1,50],ry:['Vertical radius (%)',1,50],
    credit:['Credit (%)',1,100]
};
const shapes={oval:'Oval',rectangle:'Rectangle'};

function containsPoint(zone,[x,y]) {
    const dx=Math.abs(x-zone.x),dy=Math.abs(y-zone.y);
    if (zone.shape==='rectangle') return dx<=zone.rx && dy<=zone.ry;
    return (dx/zone.rx)**2+(dy/zone.ry)**2<=1+1e-10;
}

export function targetEditor({item,src,create,apply,root,node,field,button,saveLabel,saveDraft}) {
    const modal=node('dialog',null,root);
    modal.className='studio-figure-file studio-markup studio-target';
    modal.setAttribute('aria-label','Grade a location');
    const heading=node('div',null,modal);
    heading.className='studio-section-heading';
    node('h2',create?'New location question':'Edit target areas',heading);
    button('Cancel',heading,()=>modal.close());
    modal.onclose=()=>modal.remove();
    const prompt=field(modal,'Question for students',create?'':item.prompt,null,{rows:2});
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
        hint.textContent=resize?'Tap the image or drag the corner to resize the '+shape.value+'. Arrow keys adjust the size.':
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
    const alt=field(left,'Image description for students',item.targetImage.alt??'',v=>img.alt=v,{rows:2});
    alt.maxLength=500;
    img.alt=alt.value;
    img.src=src;
    const right=node('div',null,grid);
    const choose=field(right,'Target area','',v=>{current=Number(v);refresh();},{choices:{}});
    const shape=field(right,'Area shape','oval',value=>{
        if (value==='rectangle') zones[current].shape=value;
        else delete zones[current].shape;
        showShape();
    },{choices:shapes});
    const fields=node('div',null,right);
    fields.className='target-fields';
    let current=0;
    const zones=structuredClone(item.zones);
    const inputs={};
    const status=node('p','',modal);
    status.setAttribute('role','status');
    for (const [key,[name,min,max]] of Object.entries(config)) {
        const input=field(fields,name,'',()=>{
            if (!input.validity.valid || !input.value) return;
            zones[current][key]=input.valueAsNumber;
            paint();
        },{type:'number',min,max,step:1});
        input.required=true;
        input.onblur=()=>{
            if (!input.validity.valid) status.textContent='Enter a whole number from '+min+' to '+max+'.';
        };
        inputs[key]=input;
    }
    const actions=node('div',null,right);
    actions.className='studio-actions';
    const add=button('Add area',actions,()=>{
        zones.push({x:50,y:50,rx:10,ry:10,credit:100});
        current=zones.length-1;
        refresh();
        mode(false);
        handle.focus();
    });
    const remove=button('Remove area',actions,()=>{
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
        modal.close();
        callback({...item,prompt:prompt.value.trim(),zones,targetImage:{id:item.targetImage.id,alt:alt.value.trim()}});
    }
    if (saveDraft) button('Save in draft',footer,()=>finish(saveDraft));
    const save=button(saveLabel || (create?'Add location question':'Apply target areas'),footer,()=>finish(apply));
    save.className='studio-primary';
    if (create && !saveLabel) node('p','Adds a separate question. Your original stays in the draft.',modal);
    function validate() {
        if (!img.naturalWidth) {status.textContent='Wait for the image or check the original.';return false;}
        if (!prompt.value.trim()) {status.textContent='Write a question first.';prompt.focus();return false;}
        if (!alt.value.trim()) {status.textContent='Describe the image first.';alt.focus();return false;}
        for (const input of Object.values(inputs)) {
            if (!input.reportValidity()) return false;
        }
        if (!zones.some(z=>z.credit===100)) {status.textContent='Give at least one area 100% credit.';return false;}
        status.textContent='';
        return true;
    }
    function paint() {
        board.querySelectorAll('.target-zone').forEach(el=>el.remove());
        zones.forEach((z,i)=>{
            const area=node('div',null,board);
            area.className='target-zone';
            if (i===current) area.classList.add('target-current');
            if (z.shape==='rectangle') area.style.borderRadius='0';
            Object.assign(area.style,{left:z.x+'%',top:z.y+'%',width:2*z.rx+'%',height:2*z.ry+'%'});
            choose.options[i].textContent='Area '+(i+1)+' · '+shapes[z.shape??'oval']+' · '+z.credit+'%';
        });
        const z=zones[current];
        previous.hidden=next.hidden=zones.length===1;
        const label='Area '+(current+1)+' of '+zones.length+' · '+z.credit+'% credit';
        if (summary.textContent!==label) summary.textContent=label;
        // Use the corner with space for the full handle travel near an edge.
        handle.style.left=(z.x+(sizing?direction(z.x)*z.rx:0))+'%';
        handle.style.top=(z.y+(sizing?direction(z.y)*z.ry:0))+'%';
        const dimensions=z.shape==='rectangle' ? 'Half-width '+z.rx+'%, half-height '+z.ry+'%' :
            'Horizontal radius '+z.rx+'%, vertical radius '+z.ry+'%';
        handle.setAttribute('aria-description',shapes[z.shape??'oval']+'. '+(sizing ?
            dimensions+'. Use arrow keys to resize.' : z.x+'% across, '+z.y+'% down. Use arrow keys to move.'));
        status.textContent='';
    }
    function showShape() {
        shape.value=zones[current].shape??'oval';
        const rectangle=shape.value==='rectangle';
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
            inputs.rx.value=z.rx=limit((x-z.x)*direction(z.x),1,50);
            inputs.ry.value=z.ry=limit((y-z.y)*direction(z.y),1,50);
        } else {
            inputs.x.value=z.x=limit(x,0,100);
            inputs.y.value=z.y=limit(y,0,100);
        }
        paint();
    }
    img.onclick=e=>{
        const rect=img.getBoundingClientRect();
        move(100*(e.clientX-rect.left)/rect.width,100*(e.clientY-rect.top)/rect.height);
    };
    handle.onkeydown=e=>{
        const dir={ArrowRight:[1,0],ArrowLeft:[-1,0],ArrowDown:[0,1],ArrowUp:[0,-1]}[e.key];
        if (!dir || e.altKey || e.ctrlKey || e.metaKey) return;
        e.preventDefault();
        const by=e.shiftKey?5:1;
        const [x,y]=position();
        move(x+dir[0]*by,y+dir[1]*by);
        handle.scrollIntoView({block:'nearest',inline:'nearest'});
    };
    handle.onpointerdown=e=>{
        if (!e.isPrimary || e.button!==0) return;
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
    refresh();
    modal.showModal();
}
