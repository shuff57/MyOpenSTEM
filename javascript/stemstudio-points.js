const alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ';

export function pointsPrompt(item) {
    const pairs=item.targets.map(([x,y],i)=>item.labels[i]+' ('+x+', '+y+')');
    return 'Plot '+pairs.join(', ')+'.';
}

export function newPointQuestion() {
    const item={type:'figurepoints',labels:'ABC',min:0,max:6,
        targets:[[1,3,1],[2,5,2],[4,4,1]],scoring:'point',points:1};
    item.prompt=pointsPrompt(item);
    return item;
}

export function validPoints(item) {
    if (!item || !globalThis.FigurePoints.valid(item) || item.diagram!=null || item.figure ||
        (item.variants && (!Array.isArray(item.variants) || item.variants.length)) ||
        item.pin || !['all','point','axis'].includes(item.scoring) ||
        !Array.isArray(item.targets) || item.targets.length!==item.labels.length) return false;
    const inside=v=>Number.isInteger(v) && v>=item.min && v<=item.max;
    for (const pair of item.targets) {
        if (!Array.isArray(pair) || pair.length!==3 || !inside(pair[0]) || !inside(pair[1]) ||
            !Number.isInteger(pair[2]) || pair[2]<1 || pair[2]>100) return false;
    }
    return true;
}

// Same two weighted coordinates per point as figurepointscredit in the grader.
function trialScore(item,answer) {
    let earned=0, total=0;
    item.targets.forEach(([x,y,weight],i)=>{
        total+=2*weight;
        if (!answer[i]) return;
        const correct=Number(answer[i][0]===x)+Number(answer[i][1]===y);
        if (correct===2 || item.scoring==='axis') earned+=correct*weight;
    });
    if (item.scoring==='all') return earned===total?100:0;
    // A missed axis on a weight-1 point can cost less than 0.05%.
    return Math.round(10000*earned/total)/100;
}

function el(host,tag,text,cls) {
    const node=document.createElement(tag);
    if (text) node.textContent=text;
    if (cls) node.className=cls;
    if (tag==='button') node.type='button';
    host.append(node);
    return node;
}

function select(host,label,options,value,name=label) {
    const field=el(el(host,'label',label),'select');
    field.setAttribute('aria-label',name);
    for (const [key,text] of options) el(field,'option',String(text)).value=key;
    field.value=value;
    return field;
}

function range(first,last) {
    return Array.from({length:last-first+1},(_,i)=>[i+first,i+first]);
}

function styles() {
    if (document.querySelector('style[data-point-editor]')) return;
    const style=el(document.head,'style');
    style.dataset.pointEditor='';
    style.textContent=`
.studio-points { min-width:0; overflow-wrap:anywhere; line-height:1.45 }
.studio-points [hidden] { display:none!important }
.studio-points .pt-row { display:flex; align-items:center; flex-wrap:wrap; gap:.5rem; margin:.5rem 0 }
.studio-points .pt-top { justify-content:space-between }
.studio-points .pt-work { display:flex; flex-wrap:wrap; gap:1rem }
.studio-points .pt-plot { flex:1.4 1 24rem; min-width:0 }
.studio-points .pt-settings { flex:1 1 18rem; min-width:0 }
.studio-points .pt-settings label { display:block; min-width:0; margin:0; font-size:.93rem }
.studio-points .pt-settings select { display:block; width:100%; min-width:0; font:inherit;
  box-sizing:border-box; padding:.4rem; margin-top:.2rem; min-height:44px }
.studio-points .pt-settings .pt-negative { display:flex; gap:.4rem; align-items:center; min-height:44px; cursor:pointer }
.studio-points .pt-negative input { width:1.15rem; height:1.15rem; flex:none; margin:0 }
.studio-points .pt-settings button,.studio-points .pt-top button,.studio-points .pt-trial button {
  min-height:44px; white-space:normal; max-width:100%; cursor:pointer }
.studio-points .pt-settings button:disabled { cursor:default }
.studio-points .pt-target { border-top:1px solid var(--stem-border,#bbc9cd); padding:.45rem 0 }
.studio-points .pt-target .pt-row { align-items:flex-end; gap:.4rem; margin:.2rem 0 }
.studio-points .pt-target label { flex:1 1 3.3rem }
.studio-points .pt-target label:nth-child(2) { flex-basis:4.5rem }
.studio-points .pt-target label select { padding-inline:.35rem }
.studio-points .pt-target button { flex:1 1 5rem; padding:.3rem }
.studio-points .pt-target strong { font-variant-numeric:tabular-nums }
.studio-points .pt-note { margin:.4rem 0 .7rem; font-size:.92rem }
.studio-points .pt-warning:not(:empty) { color:#7b3617; background:#fff0df; padding:.5rem; border-radius:6px }
.studio-points .pt-trial { max-width:560px; margin:auto }
`;
}

export function pointEditor(host,item,changed,promptInput,pointsInput) {
    const api=globalThis.FigurePoints;
    styles();
    const root=el(host,'div','','studio-points');
    const top=el(root,'div','','pt-row pt-top');
    const heading=el(top,'strong');
    const toggle=el(top,'button');
    const work=el(root,'div','','pt-work');
    const plot=el(work,'div','','pt-plot');
    const settings=el(work,'div','','pt-settings');
    const bounds=el(settings,'div','','pt-row');
    const maximum=select(bounds,'Grid maximum',range(2,10),item.max);
    const wrap=el(bounds,'label','','pt-negative');
    const negative=el(wrap,'input');
    negative.type='checkbox';
    negative.checked=item.min<0;
    wrap.append('Include negative coordinates');
    const warning=el(settings,'div','','pt-warning');
    warning.setAttribute('role','alert');
    const scoring=select(settings,'Scoring',[
        ['all','All or nothing'],['point','By point'],['axis','By coordinate']
    ],item.scoring);
    const guidance=el(settings,'p','','pt-note');
    const rounding=el(settings,'div','','pt-warning');
    rounding.setAttribute('role','status');
    pointsInput?.addEventListener('input',refresh);
    const overlap=el(settings,'div','','pt-warning');
    overlap.setAttribute('aria-live','polite');
    const targets=el(settings,'div');
    const add=el(settings,'button','Add point');
    const note=el(settings,'p','','pt-note');
    const generated=promptInput && el(settings,'button','Use targets as prompt');
    let student=false, rows=[], lastPrompt=pointsPrompt(item);
    let automatic=(promptInput?.value??item.prompt)===lastPrompt;

    function promptStatus() {
        note.textContent=automatic?'The prompt follows changes to the targets.':
            'Custom prompt kept. Check it against the targets.';
        if (generated) generated.disabled=automatic;
    }
    if (promptInput) {
        promptInput.addEventListener('input',()=>{
            automatic=false;
            promptStatus();
        });
        generated.onclick=()=>{
            if (promptInput.value.trim() && promptInput.value!==lastPrompt &&
                !confirm('Replace your question with the current targets?')) return;
            automatic=true;
            item.prompt=promptInput.value=lastPrompt;
            promptStatus();
            changed();
            promptInput.focus();
        };
    }

    function refresh() {
        const total=item.targets.reduce((sum,t)=>sum+t[2],0);
        const all=item.scoring==='all';
        guidance.textContent=all?'Every point must be correct. Weights are ignored.':
            (item.scoring==='axis'?'Each coordinate earns half its point’s share.':
                'Both coordinates must match for a point to count.')+' Weights set each point’s share.';
        // The course total rounds to tenths after question scores round to hundredths.
        const smallest=Math.min(...item.targets.map(t=>t[2])) / total / (item.scoring==='axis'?2:1);
        const recommended=Math.ceil(.1/smallest);
        rounding.textContent=!all && item.points>0 && item.points*smallest<.055 ?
            'A small deduction can round to full credit in the course total. Use at least '+recommended+
            ' points in MyOpenSTEM for a minimum deduction of 0.1, or make the weights more even.' : '';
        const groups=new Map();
        rows.forEach(({summary,weight},i)=>{
            const [x,y,w]=item.targets[i];
            const key=x+', '+y;
            groups.set(key,(groups.get(key)||'')+item.labels[i]);
            summary.textContent=item.labels[i]+' ('+x+', '+y+')'+(all?'':' · '+Math.round(1000*w/total)/10+'%');
            weight.disabled=all || rows.length===1;
        });
        overlap.textContent=Array.from(groups,([pair,names])=>names.length<2?'':
            Array.from(names).join(', ')+' share ('+pair+').').filter(Boolean).join(' ');
        add.disabled=rows.length>=12;
        promptStatus();
    }
    function save() {
        warning.textContent='';
        if ((promptInput?.value??item.prompt)!==lastPrompt) automatic=false;
        lastPrompt=pointsPrompt(item);
        if (automatic) {
            item.prompt=lastPrompt;
            if (promptInput) promptInput.value=lastPrompt;
        }
        refresh();
        changed();
    }

    function render(index=0) {
        plot.replaceChildren();
        heading.textContent=student?'Student preview':'Model answer · Move points to set targets';
        toggle.textContent=student?'Back to model answer':'Try as a student';
        settings.hidden=student;
        const {labels,min,max}=item;
        if (!student) {
            const initial=api.encode(item.targets.map(([x,y])=>[x,y]));
            const board=api.mount(plot,{labels,min,max},{initial,teacher:true,onChange:points=>{
                points.forEach(([x,y],i)=>{
                    item.targets[i][0]=x;
                    item.targets[i][1]=y;
                });
                save();
            }});
            board.choose(index);
            return;
        }
        const board=api.mount(plot,{labels,min,max},{onChange:()=>{ report.textContent=''; }});
        const trial=el(plot,'div','','pt-trial');
        const check=el(trial,'button','Check trial score');
        const report=el(trial,'p');
        report.setAttribute('role','status');
        check.onclick=()=>{
            report.textContent='Trial score '+trialScore(item,board.read())+'%. Your model answer is unchanged.';
        };
    }
    toggle.onclick=()=>{ student=!student; render(); };
    maximum.onchange=negative.onchange=()=>{
        const max=Number(maximum.value), min=negative.checked?-max:0;
        const outside=Array.from(item.labels).filter((_,i)=>item.targets[i].slice(0,2).some(v=>v<min || v>max));
        if (outside.length) {
            maximum.value=item.max;
            negative.checked=item.min<0;
            warning.textContent='Grid unchanged. Move '+outside.join(', ')+' inside '+min+' to '+max+' first.';
            return;
        }
        item.min=min;
        item.max=max;
        render();
        save();
    };
    scoring.onchange=()=>{ item.scoring=scoring.value; save(); };

    function rebuild(index) {
        buildRows();
        render(index);
        save();
        rows[index].letter.focus();
    }
    function buildRows() {
        targets.replaceChildren();
        rows=Array.from(item.labels,(name,i)=>{
            const block=el(targets,'div','','pt-target');
            const summary=el(block,'strong');
            const controls=el(block,'div','','pt-row');
            const letters=Array.from(alphabet).filter(l=>l===name || !item.labels.includes(l));
            const letter=select(controls,'Letter',letters.map(l=>[l,l]),name,'Letter for '+name);
            const weight=select(controls,'Weight',range(1,100),item.targets[i][2],'Weight for '+name);
            const remove=el(controls,'button','Remove '+name);
            remove.disabled=item.labels.length===1;
            letter.onchange=()=>{
                item.labels=item.labels.replace(name,letter.value);
                rebuild(i);
            };
            weight.onchange=()=>{ item.targets[i][2]=Number(weight.value); save(); };
            remove.onclick=()=>{
                item.labels=item.labels.replace(name,'');
                item.targets.splice(i,1);
                rebuild(Math.min(i,item.labels.length-1));
            };
            return {letter,summary,weight};
        });
    }
    add.onclick=()=>{
        const name=Array.from(alphabet).find(l=>!item.labels.includes(l));
        // Pick an unused location when possible, including on a crowded small grid.
        let next=[0,0,1];
        search: for (let x=item.min;x<=item.max;x++) {
            for (let y=item.min;y<=item.max;y++) {
                if (!item.targets.some(t=>t[0]===x && t[1]===y)) {
                    next=[x,y,1];
                    break search;
                }
            }
        }
        item.labels+=name;
        item.targets.push(next);
        rebuild(item.labels.length-1);
    };
    buildRows();
    render();
    refresh();
}
