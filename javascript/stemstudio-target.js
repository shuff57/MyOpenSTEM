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
        hint.textContent=resize?'Tap or drag the corner of the box to fit the oval. Arrow keys adjust the size.':
            'Tap the image or drag the center. Arrow keys move 1%. Shift moves 5%.';
        handle.setAttribute('aria-label',resize?'Resize target area':'Move target center');
        board.classList.toggle('target-resize',resize);
        paint();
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
            const score=Math.max(0,...zones.filter(z=>
                ((pos[0]-z.x)/z.rx)**2+((pos[1]-z.y)/z.ry)**2<=1+1e-10).map(z=>z.credit));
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
            Object.assign(area.style,{left:z.x+'%',top:z.y+'%',width:2*z.rx+'%',height:2*z.ry+'%'});
            node('span',(i+1)+' · '+z.credit+'%',area);
            choose.options[i].textContent='Area '+(i+1)+' · '+z.credit+'%';
        });
        const z=zones[current];
        // Use the corner with space for the full radius, even near an edge.
        handle.style.left=(z.x+(sizing?direction(z.x)*z.rx:0))+'%';
        handle.style.top=(z.y+(sizing?direction(z.y)*z.ry:0))+'%';
        handle.setAttribute('aria-description',sizing?
            'Horizontal radius '+z.rx+'%, vertical radius '+z.ry+'%. Use arrow keys to resize.':
            z.x+'% across, '+z.y+'% down. Use arrow keys to move.');
        status.textContent='';
    }
    function refresh() {
        choose.replaceChildren(...zones.map((z,i)=>new Option('Area '+(i+1),i)));
        choose.value=String(current);
        for (const [key,input] of Object.entries(inputs)) input.value=zones[current][key];
        add.disabled=zones.length>=8;
        remove.disabled=zones.length===1;
        paint();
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
    mode(false);
    modal.showModal();
}
