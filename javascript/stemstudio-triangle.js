// Teacher-only controls. Send only the starting geometry and visibility
// option to a learner. The assessment server owns authoritative scoring.
const measures={
    area:'Area', height:'Height', offset:'Horizontal position', perimeter:'Perimeter'
};
const inRange=(n,min,max)=>Number.isFinite(n) && n>=min && n<=max && n===Math.round(n*100)/100;
const integer=(n,min,max)=>Number.isInteger(n) && n>=min && n<=max;
const fields=(value,keys)=>value && typeof value==='object' && !Array.isArray(value) &&
    Object.keys(value).length===keys.length && keys.every(k=>Object.hasOwn(value,k));
const position=(point,base)=>inRange(point.offset,-base,2*base) && inRange(point.height,0,2*base);

// Title, prompt and assignment points are validated by the enclosing editor.
export function validTriangle(item) {
    if (!item || typeof item!=='object' || (Object.hasOwn(item,'type') && item.type!=='figuretriangle') ||
        typeof item.partial!=='boolean' ||
        (Object.hasOwn(item,'showMeasurements') && typeof item.showMeasurements!=='boolean')) return false;
    const {triangle,solution,criteria}=item;
    if (!fields(triangle,['base','offset','height']) || !integer(triangle.base,1,100) ||
        !position(triangle,triangle.base) || !fields(solution,['offset','height']) || !position(solution,triangle.base) ||
        !Array.isArray(criteria) || criteria.length<1 || criteria.length>4) return false;
    const seen=new Set();
    for (const rule of criteria) {
        if (!fields(rule,['measure','tolerance','weight']) || typeof rule.measure!=='string' ||
            !Object.hasOwn(measures,rule.measure) || seen.has(rule.measure) ||
            !inRange(rule.tolerance,0,10000) || !integer(rule.weight,1,100)) return false;
        seen.add(rule.measure);
    }
    return true;
}

const cents=n=>Math.floor(n*100+.50000001);
function measurement(base,{offset,height},measure) {
    if (measure==='area') return cents(base*height/2);
    if (measure==='perimeter') return cents(base+Math.hypot(offset,height)+Math.hypot(base-offset,height));
    return cents(measure==='offset'?offset:height);
}
function matches(item,point,rule) {
    const value=p=>measurement(item.triangle.base,p,rule.measure);
    return Math.abs(value(point)-value(item.solution))<=cents(rule.tolerance);
}

export function triangleCredit(item,point) {
    if (!validTriangle(item) || !fields(point,['offset','height']) || !position(point,item.triangle.base)) return 0;
    let total=0, earned=0;
    for (const rule of item.criteria) {
        total+=rule.weight;
        if (matches(item,point,rule)) earned+=rule.weight;
    }
    return item.partial ? 100*earned/total : earned===total?100:0;
}

function installStyles() {
    if (document.querySelector('style[data-triangle-editor]')) return;
    const css=document.createElement('style');
    css.dataset.triangleEditor='';
    css.textContent=`
.studio-triangle-editor { font:1rem/1.45 system-ui,sans-serif; color:inherit; min-width:0; overflow-wrap:anywhere; }
.studio-triangle-editor [hidden] { display:none!important }
.studio-triangle-editor .tri-work { display:flex; gap:1rem; flex-wrap:wrap; justify-content:center; }
.studio-triangle-editor .tri-drawing { flex:1.4 1 24rem; min-width:0; max-width:670px; }
.studio-triangle-editor .tri-grading { flex:1 1 19rem; min-width:0; }
.studio-triangle-editor .tri-actions,.studio-triangle-editor .tri-row {
  display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; margin:.55rem 0; }
.studio-triangle-editor .tri-actions button { flex:1 1 auto; min-height:44px; cursor:pointer;
  font:inherit; border:1px solid #68847d; border-radius:8px; padding:.45rem .65rem; color:inherit; background:transparent; }
.studio-triangle-editor .tri-actions button[aria-pressed=true] {
  background:#175b4e; color:white; border-color:#175b4e; }
.studio-triangle-editor .tri-row>label { display:flex; flex-direction:column; flex:1 1 7.5rem; min-width:0;
  font-size:.92rem; gap:.35rem; margin:0; }
.studio-triangle-editor .tri-row { align-items:flex-end }
.studio-triangle-editor .tri-row input { width:100%; min-width:0; box-sizing:border-box; min-height:44px;
  padding:.45rem; font:1rem system-ui,sans-serif; border:1px solid #80938d; border-radius:6px; }
.studio-triangle-editor .tri-toggle { display:flex; gap:.55rem; align-items:center; min-height:44px; margin:0; cursor:pointer; }
.studio-triangle-editor .tri-toggle input { width:1.15rem; height:1.15rem; margin:0; flex:none; accent-color:#175b4e; }
.studio-triangle-editor .tri-rule { border-top:1px solid #97aba7; padding:.28rem 0; }
.studio-triangle-editor .tri-rule strong { display:block; font-variant-numeric:tabular-nums; }
.studio-triangle-editor .tri-note { margin:.45rem 0; font-size:.94rem; }
.studio-triangle-editor .tri-error { color:#902e15; background:#fff1e9; padding:.6rem; border-radius:6px; }
.studio-triangle-editor [aria-invalid=true] { outline:2px solid #b2431d }
.studio-triangle-editor :focus-visible { outline:3px solid #157466; outline-offset:2px; }`;
    document.head.append(css);
}

export function triangleEditor(parent,item,changed,onPending=()=>{}) {
    installStyles();
    function add(host,tag,text,cls) {
        const el=document.createElement(tag);
        if (cls) el.className=cls;
        if (text) el.textContent=text;
        host.append(el);
        return el;
    }
    function button(host,text,run) {
        const b=add(host,'button',text);
        b.type='button';
        b.onclick=run;
        return b;
    }
    function toggle(host,text,checked,run) {
        const label=add(host,'label','','tri-toggle');
        const input=add(label,'input');
        input.type='checkbox';
        input.checked=checked;
        label.append(text);
        input.onchange=()=>run(input);
        return input;
    }
    const root=add(parent,'section','','studio-triangle-editor');
    root.setAttribute('aria-label','Triangle grading');
    // The enclosing draft must not see trial answers as author edits.
    for (const event of ['input','change']) root.addEventListener(event,e=>e.stopPropagation());
    let widget, destroyed=false;
    function destroy() {
        destroyed=true;
        widget?.destroy();
        root.remove();
    }
    if (!validTriangle(item)) {
        add(root,'p','Check the saved triangle settings before editing.','tri-error').setAttribute('role','alert');
        return {destroy,valid:()=>false};
    }
    const modes=add(root,'div','','tri-actions');
    const start=button(modes,'Starting drawing',()=>switchMode('triangle'));
    const key=button(modes,'Model answer',()=>switchMode('solution'));
    const trial=button(modes,'Try as student',()=>switchMode('trial'));
    const hint=add(root,'p','','tri-note');
    const workspace=add(root,'div','','tri-work');
    const drawing=add(workspace,'div','','tri-drawing');
    const host=add(drawing,'div');
    const numbers=add(drawing,'div','','tri-row');
    const error=add(drawing,'p','','tri-error');
    error.setAttribute('role','alert');
    error.hidden=true;
    const restore=button(drawing,'Restore previous value',()=>{
        const field=root.querySelector('[aria-invalid=true]');
        if (field) restoreField(field);
    });
    restore.hidden=true;
    const feedback=add(drawing,'p','','tri-note');
    feedback.setAttribute('role','status');
    const actions=add(drawing,'div','','tri-actions');
    const grading=add(workspace,'div','','tri-grading');
    let mode='triangle',attempt;
    const point=()=>mode==='trial'?attempt:item[mode];
    const coords=({offset,height})=>({offset,height});
    const valid=()=>!destroyed && validTriangle(item) && !root.querySelector('[aria-invalid=true]');
    const showError=text=>{
        restore.hidden=error.hidden=!text;
        error.textContent=text;
        const pending=Boolean(text) && mode!=='trial';
        if (root.hasAttribute('data-unsaved-settings')!==pending) {
            root.toggleAttribute('data-unsaved-settings',pending);
            onPending();
        }
    };
    function notify() {
        if (mode!=='trial') changed();
    }
    const readers=new WeakMap();
    function restoreField(input) {
        input.value=readers.get(input)();
        input.oninput();
        input.focus();
    }
    function number(host,text,min,max,step,read,write) {
        const label=add(host,'label',text);
        const input=add(label,'input');
        Object.assign(input,{type:'number',required:true,min,max,step,value:read()});
        readers.set(input,read);
        input.onkeydown=event=>{
            if (event.key==='Escape' && input.hasAttribute('aria-invalid')) {
                event.preventDefault();
                restoreField(input);
            }
        };
        input.oninput=()=>{
            const value=input.valueAsNumber;
            const low=Number(input.min), high=Number(input.max);
            const ok=step===1 ? integer(value,low,high) : inRange(value,low,high);
            input.removeAttribute('aria-invalid');
            input.setCustomValidity('');
            const reason=ok ? write(value) :
                'Enter '+(step===1?'a whole number':'a number with up to two decimals')+' from '+low+' to '+high+'.';
            if (reason) {
                input.setAttribute('aria-invalid','true');
                input.setCustomValidity(reason);
            }
            showError(root.querySelector('[aria-invalid=true]')?.validationMessage||'');
            feedback.textContent='';
        };
        return input;
    }
    function editPoint(prop,n) {
        const p=point();
        if (p[prop]===n) return;
        p[prop]=n;
        widget?.set(coords(p));
        updateTargets();
        notify();
    }
    const base=number(numbers,'Base length AC',1,100,1,()=>item.triangle.base,n=>{
        if (item.triangle.base===n) return;
        if (!position(item.triangle,n) || !position(item.solution,n))
            return 'Choose a longer base or move B closer to A in both drawings first.';
        item.triangle.base=n;
        draw();
        updateTargets();
        notify();
    });
    const x=number(numbers,'B horizontal position',-100,200,.01,()=>point().offset,v=>editPoint('offset',v));
    const y=number(numbers,'B height',0,200,.01,()=>point().height,v=>editPoint('height',v));
    function updatePosition() {
        x.min=-item.triangle.base;
        x.max=y.max=2*item.triangle.base;
        x.value=point().offset;
        y.value=point().height;
        for (const field of [x,y]) {
            field.removeAttribute('aria-invalid');
            field.setCustomValidity('');
        }
        showError(root.querySelector('[aria-invalid=true]')?.validationMessage||'');
    }
    function draw() {
        widget?.destroy();
        host.replaceChildren();
        const {base}=item.triangle;
        updatePosition();
        widget=null;
        if (!window.FigureTriangle?.mount) {
            add(host,'p','Drawing unavailable. Enter the coordinates of B below.','tri-note');
            return;
        }
        const config={base,...coords(point())};
        if (mode==='trial' && item.showMeasurements===false) config.showMeasurements=false;
        const mounted=window.FigureTriangle.mount(host,config,p=>{
            if (destroyed || widget!==mounted || !position(p,base)) return;
            const old=point();
            if (old.offset===p.offset && old.height===p.height) return;
            Object.assign(old,coords(p));
            updatePosition();
            updateTargets();
            feedback.textContent='';
            notify();
        });
        widget=mounted;
    }
    button(actions,'Check answer',()=>{
        if (!valid()) return;
        const score=triangleCredit(item,attempt);
        const failed=item.criteria.filter(r=>!matches(item,attempt,r)).map(r=>measures[r.measure].toLowerCase());
        feedback.textContent='Practice score · '+Number(score.toFixed(2))+'%'+
            (failed.length?' · Check '+failed.join(' and ')+'.':' · All measurements match.');
    });
    button(actions,'Reset attempt',()=>{
        attempt=coords(item.triangle);
        draw();
        feedback.textContent='';
    });
    add(grading,'strong','What earns credit?');
    add(grading,'p','Choose what to grade. Targets follow the model answer. Tolerance is the allowed difference after rounding to hundredths. Shares divide the available credit.','tri-note');
    toggle(grading,'Require all selected measurements',!item.partial,input=>{
        item.partial=!input.checked;
        updateTargets();
        notify();
    });
    toggle(grading,'Show area and perimeter to students',item.showMeasurements!==false,input=>{
        item.showMeasurements=input.checked;
        notify();
    });
    const rows=[];
    for (const [measure,name] of Object.entries(measures)) {
        const section=add(grading,'div','','tri-rule');
        const get=()=>item.criteria.find(rule=>rule.measure===measure);
        toggle(section,'Grade '+name.toLowerCase(),!!get(),input=>{
            if (!input.checked && item.criteria.length===1) {
                input.checked=true;
                feedback.textContent='Keep at least one measurement. Select another before removing this one.';
                return;
            }
            if (input.checked) item.criteria.push({measure,tolerance:0,weight:1});
            else item.criteria=item.criteria.filter(rule=>rule.measure!==measure);
            feedback.textContent='';
            refresh();
            updateTargets();
            notify();
        });
        const target=add(section,'strong');
        const fields=add(section,'div','','tri-row');
        let weight;
        function refresh() {
            fields.replaceChildren();
            if (!get()) return;
            function edit(prop,value) {
                if (get()[prop]===value) return;
                get()[prop]=value;
                updateTargets();
                notify();
            }
            number(fields,name+' tolerance',0,10000,.01,()=>get().tolerance,v=>edit('tolerance',v));
            weight=number(fields,name+' shares',1,100,1,()=>get().weight,v=>edit('weight',v));
        }
        refresh();
        rows.push(()=>{
            const rule=get();
            target.hidden=fields.hidden=!rule;
            if (!rule) return;
            const sum=item.criteria.reduce((total,r)=>total+r.weight,0);
            if (!item.partial && weight.hasAttribute('aria-invalid')) {
                weight.removeAttribute('aria-invalid');
                weight.setCustomValidity('');
                weight.value=rule.weight;
            }
            weight.parentElement.hidden=!item.partial;
            weight.disabled=!item.partial;
            const value=measurement(item.triangle.base,item.solution,measure)/100;
            target.textContent='Target '+value+(rule.measure==='area'?' square units':' units')+
                (item.partial?' · '+Number((100*rule.weight/sum).toFixed(2))+'% credit':' · Required');
        });
    }
    const warning=add(grading,'p','','tri-note');
    function updateTargets() {
        for (const refresh of rows) refresh();
        const startingScore=triangleCredit(item,coords(item.triangle));
        warning.textContent=startingScore>0?
            'The starting drawing already earns '+(startingScore===100?'full credit':Number(startingScore.toFixed(2))+'% credit')+
            '. Change the start or grading rules if students should earn less initially.':'';
        showError(root.querySelector('[aria-invalid=true]')?.validationMessage||'');
    }
    function switchMode(next) {
        if (!valid()) {
            root.querySelector('[aria-invalid=true]')?.focus();
            return;
        }
        mode=next;
        start.setAttribute('aria-pressed',String(next==='triangle'));
        key.setAttribute('aria-pressed',String(next==='solution'));
        trial.setAttribute('aria-pressed',String(next==='trial'));
        feedback.textContent='';
        if (next==='trial') attempt=coords(item.triangle);
        actions.hidden=next!=='trial';
        grading.hidden=base.parentElement.hidden=next==='trial';
        hint.textContent=next==='trial'?'Move B, then check your answer. This practice does not change the assignment.':
            next==='solution'?'Move B to a correct position. Only the selected measurements will be graded.':
            'Set the drawing students will see first. Move B or enter its horizontal distance from A and its height. A negative position is left of A.';
        draw();
        updateTargets();
    }
    switchMode('triangle');
    return {destroy,valid,root};
}
