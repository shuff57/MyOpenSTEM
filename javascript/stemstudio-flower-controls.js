// Shared teacher controls for the offline book editor and MyOpenSTEM.
// Only the drawing model creates geometry. The preview never contains the
// teacher's hints, answer keys, editing controls or selection highlights.
let nextEditor=0;
const copy=value=>JSON.parse(JSON.stringify(value));
const key=JSON.stringify;
const number=text=>/^[1-9][0-9]*$/.test(text) ? Number(text) : NaN;

function styles(doc) {
    if (doc.getElementById('flower-editor-style')) return;
    const style=doc.createElement('style');
    style.id='flower-editor-style';
    style.textContent=`
.flower-editor-host{width:100%;max-width:100%;min-width:0}
.flower-editor{container-type:inline-size;width:100%;min-width:0;max-width:100%;font:15px/1.4 system-ui,sans-serif;color:#173e37;overflow-wrap:anywhere;text-align:left}
.flower-editor *{box-sizing:border-box;min-width:0}
.flower-editor [hidden]{display:none!important}
.flower-editor :is(button,input,select){font:inherit;color:#173e37;background:white;min-height:42px;min-width:0;max-width:100%;margin:0;
    padding:7px 10px;border:1px solid #91ada5;border-radius:9px;white-space:normal;line-height:1.25;box-shadow:none}
.flower-editor :is(input,select){font-size:16px;width:100%;font-variant-numeric:tabular-nums}
.flower-editor button{width:auto;font-weight:650;cursor:pointer;font-size:14px}
.flower-editor button:enabled:hover{background:#e1f3eb;color:#104638}
.flower-editor button[aria-pressed=true]{background:#125f50;border-color:#125f50;color:white}
.flower-editor button:disabled{opacity:.55;cursor:default}
.flower-editor :is(input,button,select):focus-visible,.flower-editor [tabindex]:focus-visible{outline:3px solid #1365b2;outline-offset:2px}
.flower-editor :is(input,select)[aria-invalid=true]{border:2px solid #ac441c;background:#fff6ef;color:#8a3515}
.flower-editor .fe-layout{display:grid;gap:12px;align-items:start;grid-template-columns:minmax(0,1fr)}
.flower-editor .fe-view{border:1px solid #ccded6;background:white;border-radius:15px;overflow:hidden}
.flower-editor .fe-actions{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.flower-editor .fe-actions button{flex:1 1 auto;padding:6px 8px}
.flower-editor .fe-tabs{margin-bottom:10px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px}
.flower-editor .fe-tabs button{padding-inline:4px}
.flower-editor .fe-tools{padding:8px;background:#eef5f1}
.flower-editor .fe-tools button{min-height:40px}
.flower-editor .fe-screen{overflow:auto;position:relative;overscroll-behavior:contain;aspect-ratio:820/780;background:#fff;scroll-behavior:auto;isolation:isolate}
.flower-editor .flower-stage{position:relative;aspect-ratio:820/780;width:100%;max-width:none}
.flower-editor .fe-zoom .flower-stage{width:200%}
.flower-editor .flower-stage img{display:block;position:absolute;inset:0;width:100%;height:100%;max-height:none;max-width:none;
    object-fit:contain;user-select:none;-webkit-user-drag:none;pointer-events:none}
.flower-editor .fe-outdated img{opacity:.42}
.flower-editor .fe-layer{position:absolute;inset:0;pointer-events:none}
.flower-editor .fe-layer .fe-handle{position:absolute;transform:translate(-50%,-50%);margin:0;padding:0;border:0;min-width:44px;min-height:44px;
    width:44px;height:44px;pointer-events:auto;touch-action:pinch-zoom;user-select:none;-webkit-user-select:none;border-radius:50%;
    cursor:grab;display:grid;place-items:center}
.flower-editor .fe-layer .fe-handle:active{cursor:grabbing}
.flower-editor .fe-layer .fe-handle span{display:grid;place-items:center;width:28px;height:28px;font:700 18px/1 system-ui,sans-serif;
    border-radius:50%;background:#095b51;color:white;border:2px solid white;box-shadow:0 0 0 1px #064f47,0 2px 6px #07382a40;pointer-events:none}
.flower-editor .fe-layer .fe-handle:is(:hover,:focus-visible,.fe-active) span{background:#154f9f;box-shadow:0 0 0 5px #82bcf6aa}
.flower-editor .fe-ring{border:3px solid #056bba;box-shadow:0 0 0 3px white,0 0 0 7px #56aeec55;pointer-events:none;
    position:absolute;transform:translate(-50%,-50%);width:10%;min-width:22px;aspect-ratio:1;border-radius:50%}
.flower-editor .fe-caption{padding:9px 11px;font-size:13px;color:#2b574e;background:#eef5f1}
.flower-editor .fe-caption button{font-size:13px;padding:5px 7px;min-height:38px;margin:5px 0 0}
.flower-editor .flower-status{font-weight:650}
.flower-editor .fe-error{color:#883713;background:#fff4e8;border:1px solid #ecc495;border-radius:9px;padding:9px 10px;margin:8px 0}
.flower-editor .fe-intro{font-size:14px;color:#3e5f57;margin-bottom:8px}
.flower-editor .fe-control,.flower-editor .fe-row{padding:10px 3px;border-bottom:1px solid #d6e4df}
.flower-editor .fe-row:focus-within,.flower-editor .fe-control:focus-within{background:#f3faf7}
.flower-editor .fe-control label,.flower-editor .fe-row label{margin:0;display:flex;align-items:center;flex-wrap:wrap;gap:5px;
    line-height:1.3;color:inherit;font-size:15px;font-weight:650}
.flower-editor .fe-control label span{font-size:13px;color:#48635c;font-weight:500;margin-left:auto}
.flower-editor .fe-step{display:grid;grid-template-columns:44px minmax(0,1fr) 44px;gap:7px;margin-top:7px}
.flower-editor .fe-step button{font-size:20px}
.flower-editor .fe-step input,.flower-editor .fe-row input[type=text]{text-align:center}
.flower-editor .fe-panel .fe-hint{font-size:13px;line-height:1.35;color:#435e58;margin-top:5px}
.flower-editor .fe-options{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(96px,100%),1fr));gap:5px}
.flower-editor .fe-options button{font-size:13px;padding-inline:4px}
.flower-editor .fe-row{display:grid;align-items:center;grid-template-columns:minmax(0,1fr) 48px auto;gap:6px}
.flower-editor .fe-row label{cursor:pointer;flex-wrap:nowrap;min-height:44px}
.flower-editor .fe-row input[type=checkbox]{display:block;appearance:auto;min-height:20px;width:20px;height:20px;
    padding:0;flex-shrink:0;accent-color:#125f50}
.flower-editor .fe-row input[type=text]{padding:5px 2px}
.flower-editor .fe-row label span{min-width:0}
.flower-editor .fe-row button{font-size:13px;padding-inline:8px}
.flower-editor .fe-row.fe-fixed{grid-template-columns:minmax(0,1fr) auto}
.flower-editor .fe-fixed label{grid-column:1/-1;cursor:default;min-height:28px;gap:7px}
.flower-editor .fe-fixed strong{background:#e2f1ea;border-radius:9px;font-size:15px;padding:4px 7px;flex-shrink:0}
.flower-editor .fe-fixed select{padding-inline:6px 24px;text-overflow:ellipsis;white-space:nowrap}
.flower-editor .fe-fixed span{font-weight:500;white-space:normal;overflow-wrap:anywhere}
.flower-editor .fe-row .fe-problem,.flower-editor .fe-control .fe-problem{grid-column:1/-1;font-size:13px;color:#933914;font-weight:600}
.flower-editor .fe-custom{padding-top:10px}
.flower-editor .fe-count{font-weight:650;font-size:14px;margin-top:8px}
@container (min-width:650px){
 .flower-editor .fe-layout{grid-template-columns:minmax(0,1.35fr) minmax(270px,1fr);gap:16px}
 .flower-editor .fe-view{position:sticky;top:5px;max-width:650px;width:100%;margin-inline:auto}
 .flower-editor .fe-list{max-height:min(54vh,530px);overflow-y:auto;padding:0 5px 4px}
 .flower-editor .fe-row{gap:9px}
}
@container (max-width:268px){
 .flower-editor .fe-layer .fe-handle span{width:23px;height:23px;font-size:16px}
}
@container (max-width:256px){
 .flower-editor .fe-row:not(.fe-fixed){grid-template-columns:minmax(0,1fr) auto}
 .flower-editor .fe-row:not(.fe-fixed) label{grid-column:1/-1;min-height:30px}
 .flower-editor .fe-step{grid-template-columns:38px minmax(0,1fr) 38px;gap:4px}
}
@media (forced-colors:active){.flower-editor .fe-ring{border-color:Highlight}.flower-editor button[aria-pressed=true]{outline:2px solid Highlight}}
`;
    doc.head.appendChild(style);
}

export function flowerEditor({host,api,initial,rows=null,render,change}) {
    const doc=host.ownerDocument, win=doc.defaultView;
    const id='flower-edit-'+(++nextEditor)+'-';
    const fixed=rows!==null;
    const parts=Object.entries(api.flowerParts);
    const controls=api.flowerControls;
    const names=new Map(parts), inputs=new Map(), pins=new Map(), entries=[];
    const known=part=>names.has(part);
    const initialError='The printed numbers and saved drawing disagree. Check the source before trying again.';
    let block='';
    if (fixed) {
        if (!Array.isArray(rows) || !rows.length || rows.length>parts.length) {
            rows=[];
            block='Check the number of labels in the source. Each flower part can be used once.';
        } else {
            rows=rows.map(r=>({number:r?.number,name:typeof r?.name==='string'?r.name:'',part:r?.part??null}));
            if (rows.some(r=>!Number.isInteger(r.number) || r.number<1 || r.number>99) ||
                new Set(rows.map(r=>r.number)).size!==rows.length)
                block='Each printed number must be unique and between 1 and 99. Check the source labels.';
            else if (Object.entries(initial.labels).some(([p,n])=>!rows.some(r=>r.number===n && r.part===p)))
                block=initialError;
        }
    }
    const base={values:Object.fromEntries(controls.map(c=>[c.key,String(initial.settings[c.key])])),
        fields:fixed?rows.map(r=>r.part??''):parts.map(([p])=>Object.hasOwn(initial.labels,p)?String(initial.labels[p]):null)};
    let data=copy(base), recent=copy(initial.settings);
    const undoStack=[], redoStack=[];
    let disposed=false, drag=null, typing=null, page=fixed?'numbers':'shape', zoom=false;
    let chosen=null, activeKey='', preview=null, failure='', revision=0, timer, decoding;
    let state={value:null,ready:false,dirty:false,error:''};
    const listeners=[];
    function listen(el,type,handler,capture=false) {
        el.addEventListener(type,handler,capture);
        listeners.push(()=>el.removeEventListener(type,handler,capture));
    }
    function add(parent,tag,cls,text) {
        const el=doc.createElement(tag);
        if (cls) el.className=cls;
        if (text!=null) el.textContent=text;
        parent.appendChild(el);
        return el;
    }
    function button(parent,text,fn,label) {
        const b=add(parent,'button','',text);
        b.type='button';
        if (label) b.setAttribute('aria-label',label);
        listen(b,'click',()=>{if (!disposed && !drag) fn();});
        return b;
    }
    function show(el,text) {
        if (el.textContent!==text) el.textContent=text;
        el.hidden=!text;
    }
    function field(parent,caption,key) {
        const input=add(parent,'input');
        input.type='text';
        input.autocomplete='off';
        input.inputMode='numeric';
        input.id=id+key;
        input.setAttribute('aria-label',caption);
        listen(input,'blur',()=>{typing=null;});
        listen(input,'keydown',event=>{
            if (event.key==='Enter') {event.preventDefault(); typing=null; input.select();}
        });
        return input;
    }
    styles(doc);
    // Supply a flex basis for the parent-owned host. Without a width, inline
    // containment can collapse a flex item around the entire editor to zero.
    const ownHostStyle=!host.classList.contains('flower-editor-host');
    host.classList.add('flower-editor-host');
    const root=add(host,'div','flower-editor');
    const layout=add(root,'div','fe-layout');
    const view=add(layout,'div','fe-view');
    const toolbar=add(view,'div','fe-actions fe-tools');
    const undo=button(toolbar,'Undo',()=>history(undoStack,redoStack),'Undo flower edit');
    const redo=button(toolbar,'Redo',()=>history(redoStack,undoStack),'Redo flower edit');
    const zoomButton=button(toolbar,'Zoom in',()=>setZoom(!zoom));
    const screen=add(view,'div','fe-screen');
    screen.setAttribute('role','region');
    screen.setAttribute('aria-label','Flower drawing');
    const stage=add(screen,'div','flower-stage');
    const layer=add(stage,'div','fe-layer');
    const ring=add(stage,'div','fe-ring');
    ring.hidden=true;
    const caption=add(view,'div','fe-caption');
    const status=add(caption,'div','flower-status');
    status.setAttribute('role','status');
    const note=add(caption,'div');
    const retry=button(caption,'Retry preview',()=>refresh(true,true));
    const back=button(caption,'Back to match',()=>{
        const entry=entries[chosen];
        const target=entry.input.disabled?entry.mark:entry.input;
        target.focus({preventScroll:true});
        target.scrollIntoView({block:'center'});
        back.hidden=true;
    });
    back.hidden=true;
    const panel=add(layout,'div','fe-panel');
    const tabs=add(panel,'div','fe-tabs');
    const shapeTab=button(tabs,'Shape',()=>tab('shape'));
    const labelsTab=button(tabs,fixed?'Match numbers':'Numbers',()=>tab('numbers'));
    const problem=add(panel,'div','fe-error');
    problem.setAttribute('role','status');
    const shape=add(panel,'div'), labels=add(panel,'div');
    shape.id=id+'shape';
    labels.id=id+'labels';
    shapeTab.setAttribute('aria-controls',shape.id);
    labelsTab.setAttribute('aria-controls',labels.id);
    const explanation={
        span:'Spread the petals farther apart.',
        height:'Raise or lower both anthers.',
        width:'Widen the ovary around the ovules.'
    };
    add(shape,'div','fe-intro','Drag a handle or adjust a value. Switch to numbers to see the clean drawing.');

    function validation(parent,input) {
        const error=add(parent,'div','fe-problem');
        error.id=input.id+'-error';
        input.setAttribute('aria-describedby',error.id);
        return error;
    }
    function check(entry,message) {
        show(entry.error,message);
        entry.input.setAttribute('aria-invalid',String(!!message));
    }
    for (const c of controls) {
        const box=add(shape,'div','fe-control');
        const label=add(box,'label','',c.label);
        add(label,'span','',c.min+'–'+c.max);
        const step=add(box,'div','fe-step');
        const minus=button(step,'−',()=>adjust(c,-1),'Decrease '+c.label);
        const input=field(step,c.label,c.key);
        input.dataset.setting=c.key;
        label.htmlFor=input.id;
        const plus=button(step,'+',()=>adjust(c,1),'Increase '+c.label);
        const hint=add(box,'div','fe-hint',explanation[c.key]);
        hint.id=input.id+'-hint';
        const error=validation(box,input);
        input.setAttribute('aria-describedby',hint.id+' '+error.id);
        inputs.set(c.key,{input,plus,minus,error});
        const pin=add(layer,'div','fe-handle');
        pin.tabIndex=0;
        pin.dataset.handle=c.key;
        pin.setAttribute('role','slider');
        pin.setAttribute('aria-label',c.label+' handle');
        pin.setAttribute('aria-orientation',c.key==='height'?'vertical':'horizontal');
        pin.setAttribute('aria-describedby',hint.id);
        pin.setAttribute('aria-valuemin',String(c.min));
        pin.setAttribute('aria-valuemax',String(c.max));
        pin.title=c.label;
        add(pin,'span','',c.key==='height'?'↕':'↔');
        pins.set(c.key,pin);
        listen(input,'input',()=>edit(next=>next.values[c.key]=input.value,input));
        for (const el of [pin,input]) {
            listen(el,'focus',()=>describe(c));
            listen(el,'keydown',event=>{
                if (event.altKey || event.ctrlKey || event.metaKey || drag) return;
                const amount={ArrowUp:1,ArrowDown:-1,...(el===pin?{ArrowLeft:-1,ArrowRight:1}:{})}[event.key];
                if (amount) adjust(c,amount*(event.shiftKey?5:1));
                else if (el===pin && (event.key==='Home' || event.key==='End'))
                    edit(next=>next.values[c.key]=String(event.key==='Home'?c.min:c.max));
                else return;
                event.preventDefault();
            });
        }
        listen(pin,'pointerdown',begin);
        listen(pin,'pointermove',e=>move(e));
        // A quick drag can otherwise start a fling and swallow the next tap
        // in Chromium. Preserve pinch zoom and ordinary scrolling elsewhere.
        listen(pin,'touchmove',e=>{
            if (drag && e.cancelable && e.touches.length===1) e.preventDefault();
        },{passive:false});
        listen(pin,'pointerup',e=>finish(e,false));
        for (const type of ['pointercancel','lostpointercapture']) listen(pin,type,e=>finish(e,true));
    }
    const reset=add(shape,'div','fe-custom');
    button(reset,'Reset shape',()=>edit(next=>{for (const c of controls) next.values[c.key]=String(c.initial);}));
    add(labels,'div','fe-intro',fixed?
        'Choose the flower part for each printed number. The hints stay private. Check the matches against your source.':
        'Select the parts to number. Use each number once, from 1 to 99. Leave all parts off for a plain drawing.');
    function unused(fields) {
        let n=1;
        while (fields.includes(String(n))) n++;
        return String(n);
    }
    if (!fixed) {
        const options=add(labels,'div','fe-options');
        button(options,'Number all',()=>edit(next=>{
            next.fields.forEach((v,i)=>{if (v===null) next.fields[i]=unused(next.fields);});
        }));
        button(options,'Renumber',()=>edit(next=>{
            let n=0;
            next.fields=next.fields.map(v=>v===null?null:String(++n));
        }),'Renumber selected parts in list order');
        button(options,'Clear numbers',()=>edit(next=>next.fields.fill(null)));
    }
    const count=add(labels,'div','fe-count');
    const list=add(labels,'div','fe-list');
    const partAt=i=>fixed?data.fields[i]:parts[i][0];
    const numberAt=i=>fixed?rows[i].number:number(data.fields[i]);
    for (let i=0;i<data.fields.length;i++) {
        const row=add(list,'div',fixed?'fe-row fe-fixed':'fe-row');
        const label=add(row,'label');
        let input, mark;
        const name=fixed?'number '+rows[i].number:parts[i][1];
        if (fixed) {
            add(label,'strong','',String(rows[i].number));
            const hint=add(label,'span','',rows[i].name);
            hint.id=id+'hint-'+i;
            input=add(row,'select');
            input.id=id+'part-'+i;
            label.htmlFor=input.id;
            input.dataset.number=String(rows[i].number);
            input.setAttribute('aria-label','Part for '+name);
            add(input,'option','','Choose part…').value='';
            for (const [part,title] of parts) add(input,'option','',title).value=part;
            listen(input,'change',()=>{chosen=i; edit(next=>next.fields[i]=input.value);});
        } else {
            mark=add(label,'input');
            mark.type='checkbox';
            add(label,'span','',name);
            mark.setAttribute('aria-label','Label '+name);
            input=field(row,name+' number','num-'+i);
            input.dataset.part=parts[i][0];
            listen(mark,'change',()=>{
                chosen=i;
                edit(next=>next.fields[i]=mark.checked?unused(next.fields):null);
            });
            listen(input,'input',()=>{chosen=i; edit(next=>next.fields[i]=input.value,input);});
        }
        listen(input,'focus',()=>locate(i));
        const find=button(row,'Show',()=>{
            locate(i);
            if (root.clientWidth<650) {
                back.textContent='Back to '+name;
                back.hidden=false;
                back.focus({preventScroll:true});
            }
            view.scrollIntoView({block:'nearest'});
        },'Show '+name+' on drawing');
        const error=validation(row,input);
        if (fixed) input.setAttribute('aria-describedby',id+'hint-'+i+' '+error.id);
        entries.push({input,mark,find,error});
    }
    function remember(old) {
        undoStack.push(old);
        if (undoStack.length>60) undoStack.shift();
        redoStack.length=0;
    }
    function edit(fn,field=null) {
        if (drag || disposed || block) return;
        const next=copy(data);
        fn(next);
        if (key(data)===key(next)) return;
        if (!field || field!==typing) remember(data);
        typing=field;
        data=next;
        refresh();
    }
    function history(from,to) {
        if (!from.length) return;
        const button=from===undoStack?undo:redo;
        const focus=doc.activeElement===button;
        to.push(data);
        data=from.pop();
        typing=null;
        refresh();
        if (focus && button.disabled) (button===undo?redo:undo).focus({preventScroll:true});
    }
    function bound(c,n) {
        return Math.max(c.min,Math.min(c.max,Math.round(n)));
    }
    function adjust(c,d) {
        edit(next=>next.values[c.key]=String(bound(c,recent[c.key]+c.step*d)));
    }
    function begin(e) {
        if (disposed || block || drag || e.button!==0 || !e.isPrimary) return;
        const box=stage.getBoundingClientRect();
        if (!box.width || !box.height) return;
        // On a small phone the invisible touch targets can overlap at the
        // narrowest petal spread. Prefer the visibly closest handle.
        const distance=h=>Math.hypot(box.left+h.x*box.width/820-e.clientX,box.top+h.y*box.height/780-e.clientY);
        const h=api.flowerHandles({settings:recent,labels:{}}).sort((a,b)=>distance(a)-distance(b))[0];
        const pin=pins.get(h.key);
        const c=controls.find(control=>control.key===h.key);
        // A second pointer, a cancelled scroll or a closed dialog must never
        // leave an edit half-applied. Begin only after acquiring capture.
        try {pin.setPointerCapture(e.pointerId);} catch {return;}
        e.preventDefault();
        typing=null;
        drag={id:e.pointerId,x:e.clientX,y:e.clientY,box,c,h,pin,base:data,start:recent[c.key]};
        pin.focus({preventScroll:true});
        pin.classList.add('fe-active');
        refresh();
    }
    function move(e) {
        if (!drag || e.pointerId!==drag.id) return;
        const {c,h,box,start,x,y}=drag;
        const dx=(e.clientX-x)*820/box.width, dy=(e.clientY-y)*780/box.height;
        const delta=Math.round((dx*h.dx+dy*h.dy)/(h.dx*h.dx+h.dy*h.dy));
        const value=delta?String(bound(c,start+delta)):drag.base.values[c.key];
        if (data.values[c.key]===value) return;
        data=copy(data);
        data.values[c.key]=value;
        refresh();
    }
    function release() {
        const {pin,id}=drag;
        drag=null;
        pin.classList.remove('fe-active');
        if (pin.hasPointerCapture(id)) pin.releasePointerCapture(id);
    }
    function finish(e,cancel) {
        if (!drag || (e && e.pointerId!==drag.id)) return;
        if (!cancel) move(e);
        if (disposed || !drag) return;
        const old=drag.base;
        release();
        if (cancel) data=old;
        else if (key(old)!==key(data)) remember(old);
        refresh(true);
    }
    listen(win,'keydown',e=>{
        if (!drag) return;
        if (e.key==='Escape') {
            e.preventDefault();
            e.stopPropagation();
            finish(null,true);
        } else if (e.key==='Tab') finish(null,true);
    },true);
    listen(win,'blur',()=>finish(null,true));
    listen(doc,'visibilitychange',()=>{if (doc.hidden) finish(null,true);});
    function describe(c) {
        show(note,c.label+' · '+recent[c.key]+' of '+c.max+'. '+explanation[c.key]);
    }
    function position(el,x,y) {
        el.style.left=(100*x/820)+'%';
        el.style.top=(100*y/780)+'%';
    }
    function focusArea(x,y) {
        if (!zoom) return;
        screen.scrollLeft=stage.offsetWidth*x/820-screen.clientWidth/2;
        screen.scrollTop=stage.offsetHeight*y/780-screen.clientHeight/2;
    }
    function locate(i) {
        if (chosen!==i) back.hidden=true;
        chosen=i;
        if (page!=='numbers' || i===null || !known(partAt(i)) || block) {
            ring.hidden=true;
            show(note,'');
            return;
        }
        const target=partAt(i);
        const [x,y]=api.flowerLabels({settings:recent,labels:{}})[target];
        position(ring,x,y);
        ring.hidden=false;
        focusArea(x,y);
        const n=numberAt(i);
        const printed=!entries[i].error.textContent && n>=1 && n<=99;
        show(note,names.get(target)+(printed?' · '+n:' · position only')+'.');
    }
    function setZoom(on) {
        zoom=on;
        screen.tabIndex=zoom?0:-1;
        screen.setAttribute('aria-label',zoom?'Zoomed flower drawing. Use arrow keys to pan.':'Flower drawing');
        screen.classList.toggle('fe-zoom',zoom);
        zoomButton.textContent=zoom?'Fit drawing':'Zoom in';
        if (zoom) {
            focusArea(410,390);
            if (page==='numbers') locate(chosen);
        }
    }
    function tab(to) {
        page=to;
        back.hidden=true;
        shape.hidden=layer.hidden=page!=='shape';
        labels.hidden=page!=='numbers';
        shapeTab.setAttribute('aria-pressed',String(!shape.hidden));
        labelsTab.setAttribute('aria-pressed',String(!labels.hidden));
        if (zoom) focusArea(410,390);
        locate(chosen);
    }
    function sync() {
        const values=data.values, assignments=data.fields;
        const pairs={}, duplicates=new Map();
        let invalidShape='', invalidLabels='';
        for (const c of controls) {
            const entry=inputs.get(c.key);
            const v=number(values[c.key]);
            const valid=Number.isInteger(v) && v>=c.min && v<=c.max;
            const message=valid?'':'Use a whole number from '+c.min+' to '+c.max+'.';
            if (valid) recent[c.key]=v;
            else invalidShape=invalidShape || c.label+' needs a value from '+c.min+' to '+c.max+'.';
            if (entry.input.value!==values[c.key]) entry.input.value=values[c.key];
            entry.minus.disabled=block!=='' || (valid && v===c.min);
            entry.plus.disabled=block!=='' || (valid && v===c.max);
            check(entry,message);
        }
        for (const v of assignments) if (v) duplicates.set(v,(duplicates.get(v)||0)+1);
        entries.forEach((entry,i)=>{
            const v=assignments[i], selected=v!==null;
            const p=partAt(i), n=numberAt(i);
            if (entry.mark) entry.mark.checked=selected;
            entry.input.disabled=!selected || !!block;
            if (entry.input.value!==(v??'')) entry.input.value=v??'';
            entry.find.disabled=!known(p) || !!block;
            let message='';
            if (selected && !known(p)) message='Choose a part.';
            else if (selected && (!Number.isInteger(n) || n<1 || n>99)) message='Use a whole number from 1 to 99.';
            else if (selected && duplicates.get(v)>1) message=fixed?
                names.get(p)+' is already matched. Choose a different part.':
                'Number '+n+' is repeated. Choose a different number.';
            if (message) invalidLabels='Check the highlighted numbers. The preview omits incomplete or repeated matches.';
            else if (selected && !block) pairs[p]=n;
            check(entry,message);
        });
        show(count,Object.keys(pairs).length+' of '+entries.length+(fixed?' matched':' numbered'));
        for (const {key,x,y} of api.flowerHandles({settings:recent,labels:{}})) {
            const pin=pins.get(key);
            pin.setAttribute('aria-valuenow',String(recent[key]));
            position(pin,x,y);
        }
        if (page==='numbers') locate(chosen);
        else {
            const focused=drag?.c || controls.find(c=>pins.get(c.key)===doc.activeElement || inputs.get(c.key).input===doc.activeElement);
            if (focused) describe(focused);
            else show(note,'');
        }
        undo.disabled=!undoStack.length || !!drag;
        redo.disabled=!redoStack.length || !!drag;
        if (block) root.querySelectorAll('input,button,select').forEach(el=>el.disabled=true);
        return {value:{settings:{...recent},labels:pairs},invalid:block || invalidShape || invalidLabels,allow:!block && !invalidShape};
    }
    function supersede() {
        revision++;
        win.clearTimeout(timer);
        if (decoding) decoding.removeAttribute('src');
        decoding=null;
    }
    // The renderer may be backed by asynchronous WASM or a private server.
    // Both that step and decoding can finish out of order, even A → B → A.
    async function draw(value,token,request) {
        if (disposed || request!==revision) return;
        try {
            const spec=api.flowerSpec(value);
            const url=await render(spec.params);
            if (disposed || request!==revision) return;
            if (!url || typeof url!=='string') throw Error();
            const img=new win.Image();
            img.alt=spec.alt;
            img.draggable=false;
            decoding=img;
            img.src=url;
            await img.decode();
            if (disposed || request!==revision) return;
            if (!img.naturalWidth || !img.naturalHeight) throw Error();
            if (preview) preview.img.replaceWith(img);
            else stage.insertBefore(img,layer);
            preview={img,key:token};
        } catch {
            if (disposed || request!==revision) return;
            failure='Drawing unavailable. Retry the preview or undo your edit.';
        }
        decoding=null;
        refresh();
    }
    function refresh(immediate=false,force=false) {
        if (disposed) return;
        const {value,invalid,allow}=sync();
        const token=allow && !drag?key(value):'';
        const exact=!!token && preview?.key===token;
        if (token!==activeKey || force) {
            supersede();
            activeKey=token;
            failure='';
            if (token && !exact) {
                const request=revision;
                timer=win.setTimeout(()=>draw(value,token,request),immediate?0:130);
            }
        }
        const ready=exact && !invalid;
        const dirty=key(data)!==key(base);
        const pending=!!token && !exact && !failure;
        stage.classList.toggle('fe-outdated',!exact);
        screen.setAttribute('aria-busy',String(pending));
        retry.hidden=!failure;
        show(problem,invalid);
        show(status,drag?'Release to preview. Escape cancels.':failure || (pending?'Updating preview…':
            ready?'Preview ready':exact?'Partial preview · check numbers':'Check settings to preview'));
        state={value:ready?value:null,ready,dirty,error:failure || invalid};
        change(copy(state));
    }
    tab(page);
    refresh(true);
    return {
        getState:()=>copy(state),
        destroy() {
            if (disposed) return;
            disposed=true;
            supersede();
            if (drag) release();
            for (const remove of listeners) remove();
            root.remove();
            if (ownHostStyle) host.classList.remove('flower-editor-host');
            preview=null;
            state={...state,ready:false,value:null};
        }
    };
}
